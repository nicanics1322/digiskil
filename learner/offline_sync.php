<?php
require_once '../includes/functions.php';
require_once '../includes/course_completion.php';
start_session_once();
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, private');
if (!is_logged_in()) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'error' => 'Sign in while online, then sync your saved work again.']);
    exit;
}
if (current_user_role() !== 'learner') {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => 'This sync endpoint is for learner accounts.']);
    exit;
}
require_once '../includes/db_connect.php';
require_once '../includes/offline_courses.php';
require_once '../includes/enrollment.php';

offline_ensure_schema($conn);
class OfflineSyncException extends Exception {}

function offline_json_response($status, $payload) {
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') offline_json_response(405, ['ok' => false, 'error' => 'POST required.']);
if (!offline_csrf_is_valid($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '')) offline_json_response(403, ['ok' => false, 'error' => 'Session expired. Sign in while online, then sync again.']);
$raw = file_get_contents('php://input');
if ($raw === false || strlen($raw) > 262144) offline_json_response(413, ['ok' => false, 'error' => 'Sync batch is too large.']);
$body = json_decode($raw, true);
if (!is_array($body) || !is_array($body['events'] ?? null)) offline_json_response(400, ['ok' => false, 'error' => 'Invalid sync request.']);
$moduleId = (int) ($body['moduleId'] ?? 0);
$events = array_slice($body['events'], 0, 50);
$learnerId = (int) $_SESSION['user_id'];
if ($moduleId <= 0 || !$events) offline_json_response(400, ['ok' => false, 'error' => 'No course or queued events were provided.']);

$approvedStmt = mysqli_prepare($conn,
    "SELECT request_id FROM offline_course_requests
     WHERE module_id = ? AND learner_id = ? AND status = 'approved' LIMIT 1"
);
mysqli_stmt_bind_param($approvedStmt, 'ii', $moduleId, $learnerId);
mysqli_stmt_execute($approvedStmt);
$approved = mysqli_stmt_get_result($approvedStmt)->fetch_assoc();
mysqli_stmt_close($approvedStmt);
if (!$approved) offline_json_response(403, ['ok' => false, 'error' => 'This course is not approved for offline synchronization.']);
// An approved download is not enough: progress is only accepted while the learner is still enrolled.
if (!is_enrolled($conn, $learnerId, $moduleId)) offline_json_response(403, ['ok' => false, 'error' => 'You are no longer enrolled in this course, so offline progress cannot be synced.']);

function offline_record_lesson_completion($conn, $learnerId, $moduleId, $lessonId) {
    $check = mysqli_prepare($conn,
        "SELECT l.lesson_id, l.title AS lesson_title, c.title AS competency_title
         FROM lessons l JOIN competencies c ON c.competency_id = l.competency_id
         WHERE l.lesson_id = ? AND c.module_id = ?"
    );
    mysqli_stmt_bind_param($check, 'ii', $lessonId, $moduleId);
    mysqli_stmt_execute($check);
    $lesson = mysqli_stmt_get_result($check)->fetch_assoc();
    mysqli_stmt_close($check);
    if (!$lesson) throw new OfflineSyncException('A lesson in the offline record no longer belongs to this course.');

    $stmt = mysqli_prepare($conn,
        "INSERT INTO learner_lesson_progress (learner_id, lesson_id, completed_at)
         VALUES (?, ?, NOW()) ON DUPLICATE KEY UPDATE completed_at = completed_at"
    );
    mysqli_stmt_bind_param($stmt, 'ii', $learnerId, $lessonId);
    if (!mysqli_stmt_execute($stmt)) {
        mysqli_stmt_close($stmt);
        throw new OfflineSyncException('Lesson progress could not be saved.');
    }
    $isNew = mysqli_stmt_affected_rows($stmt) === 1;
    mysqli_stmt_close($stmt);
    $competencyStmt = mysqli_prepare($conn,
        "SELECT competency_id FROM lessons WHERE lesson_id = ? LIMIT 1"
    );
    mysqli_stmt_bind_param($competencyStmt, 'i', $lessonId);
    mysqli_stmt_execute($competencyStmt);
    $competencyId = (int) mysqli_stmt_get_result($competencyStmt)->fetch_assoc()['competency_id'];
    mysqli_stmt_close($competencyStmt);
    $progressStmt = mysqli_prepare($conn,
        "SELECT progress_id, status FROM learner_competency_progress WHERE learner_id = ? AND competency_id = ? LIMIT 1"
    );
    mysqli_stmt_bind_param($progressStmt, 'ii', $learnerId, $competencyId);
    mysqli_stmt_execute($progressStmt);
    $progress = mysqli_stmt_get_result($progressStmt)->fetch_assoc();
    mysqli_stmt_close($progressStmt);
    if (!$progress) {
        $progressInsert = mysqli_prepare($conn,
            "INSERT INTO learner_competency_progress (learner_id, competency_id, status) VALUES (?, ?, 'in_progress')"
        );
        mysqli_stmt_bind_param($progressInsert, 'ii', $learnerId, $competencyId);
        mysqli_stmt_execute($progressInsert);
        mysqli_stmt_close($progressInsert);
    } elseif ($progress['status'] === 'not_started') {
        $progressUpdate = mysqli_prepare($conn, "UPDATE learner_competency_progress SET status = 'in_progress' WHERE progress_id = ?");
        mysqli_stmt_bind_param($progressUpdate, 'i', $progress['progress_id']);
        mysqli_stmt_execute($progressUpdate);
        mysqli_stmt_close($progressUpdate);
    }
    if ($isNew) log_activity($conn, 'Completed lesson offline', $lesson['lesson_title'] . ' — ' . $lesson['competency_title']);
    return ['type' => 'lesson_completed', 'lessonId' => $lessonId, 'saved' => true];
}

function offline_issue_course_certificate_if_complete($conn, $learnerId, $moduleId) {
    $completion = learner_course_completion($conn, $learnerId, $moduleId);
    if (!$completion['completed']) return null;

    $existsStmt = mysqli_prepare($conn, "SELECT certificate_code FROM module_certificates WHERE learner_id = ? AND module_id = ? LIMIT 1");
    mysqli_stmt_bind_param($existsStmt, 'ii', $learnerId, $moduleId);
    mysqli_stmt_execute($existsStmt);
    $exists = mysqli_stmt_get_result($existsStmt)->fetch_assoc();
    mysqli_stmt_close($existsStmt);
    if ($exists) return $exists['certificate_code'];

    $code = generate_certificate_code();
    $insert = mysqli_prepare($conn, "INSERT INTO module_certificates (learner_id, module_id, certificate_code, issued_at) VALUES (?, ?, ?, NOW())");
    mysqli_stmt_bind_param($insert, 'iis', $learnerId, $moduleId, $code);
    $ok = mysqli_stmt_execute($insert);
    mysqli_stmt_close($insert);
    if (!$ok) return null;
    log_activity($conn, 'Course certificate issued', 'Auto-issued ' . $code . ' after whole-course completion');
    try {
        $nameRow = mysqli_fetch_assoc(mysqli_query($conn, "SELECT full_name FROM users WHERE user_id = " . (int) $learnerId));
        notify_certificate_issued($conn, (int) $learnerId, (string) ($nameRow['full_name'] ?? 'A learner'), (int) $moduleId, false);
    } catch (Throwable $e) { /* certificate is issued regardless */ }
    return $code;
}

function offline_grade_quiz_and_apply($conn, $learnerId, $moduleId, $payload) {
    $assessmentId = (int) ($payload['assessmentId'] ?? 0);
    $competencyId = (int) ($payload['competencyId'] ?? 0);
    $answers = $payload['answers'] ?? [];
    if ($assessmentId <= 0 || $competencyId <= 0 || !is_array($answers) || count($answers) > 500) {
        throw new OfflineSyncException('The saved quiz attempt is invalid.');
    }

    $assessmentStmt = mysqli_prepare($conn,
        "SELECT a.assessment_id, a.title AS assessment_title, a.passing_score, a.max_attempts, c.title AS competency_title
         FROM assessments a JOIN competencies c ON c.competency_id = a.competency_id
         WHERE a.assessment_id = ? AND a.competency_id = ? AND c.module_id = ? LIMIT 1"
    );
    mysqli_stmt_bind_param($assessmentStmt, 'iii', $assessmentId, $competencyId, $moduleId);
    mysqli_stmt_execute($assessmentStmt);
    $assessment = mysqli_stmt_get_result($assessmentStmt)->fetch_assoc();
    mysqli_stmt_close($assessmentStmt);
    if (!$assessment) throw new OfflineSyncException('The saved quiz no longer matches this course.');

    $orderStmt = mysqli_prepare($conn,
        "SELECT competency_id FROM competencies WHERE module_id = ? ORDER BY display_order ASC, competency_id ASC"
    );
    mysqli_stmt_bind_param($orderStmt, 'i', $moduleId);
    mysqli_stmt_execute($orderStmt);
    $orderedCompetencies = mysqli_fetch_all(mysqli_stmt_get_result($orderStmt), MYSQLI_ASSOC);
    mysqli_stmt_close($orderStmt);
    $currentPosition = -1;
    foreach ($orderedCompetencies as $position => $orderedCompetency) {
        if ((int) $orderedCompetency['competency_id'] === $competencyId) { $currentPosition = $position; break; }
    }
    if ($currentPosition > 0) {
        $previousCompetencyId = (int) $orderedCompetencies[$currentPosition - 1]['competency_id'];
        $previousStmt = mysqli_prepare($conn,
            "SELECT status FROM learner_competency_progress WHERE learner_id = ? AND competency_id = ? LIMIT 1"
        );
        mysqli_stmt_bind_param($previousStmt, 'ii', $learnerId, $previousCompetencyId);
        mysqli_stmt_execute($previousStmt);
        $previous = mysqli_stmt_get_result($previousStmt)->fetch_assoc();
        mysqli_stmt_close($previousStmt);
        if (!$previous || $previous['status'] !== 'mastered') {
            throw new OfflineSyncException('Pass the previous skill quiz first. Your saved answer will stay on this device and can be synced after that skill is mastered.');
        }
    }

    $gateStmt = mysqli_prepare($conn,
        "SELECT COUNT(*) AS total,
                SUM(CASE WHEN llp.lesson_id IS NOT NULL THEN 1 ELSE 0 END) AS done
         FROM lessons l
         LEFT JOIN learner_lesson_progress llp ON llp.lesson_id = l.lesson_id AND llp.learner_id = ?
         WHERE l.competency_id = ?"
    );
    mysqli_stmt_bind_param($gateStmt, 'ii', $learnerId, $competencyId);
    mysqli_stmt_execute($gateStmt);
    $gate = mysqli_stmt_get_result($gateStmt)->fetch_assoc();
    mysqli_stmt_close($gateStmt);
    if ((int) $gate['total'] === 0 || (int) $gate['done'] < (int) $gate['total']) {
        throw new OfflineSyncException('Finish and sync all lessons in this skill before syncing its quiz.');
    }

    $questionsStmt = mysqli_prepare($conn,
        "SELECT aq.question_id, qo.option_id, qo.is_correct
         FROM assessment_questions aq
         LEFT JOIN question_options qo ON qo.question_id = aq.question_id
         WHERE aq.assessment_id = ? ORDER BY aq.display_order ASC, aq.question_id ASC, qo.option_id ASC"
    );
    mysqli_stmt_bind_param($questionsStmt, 'i', $assessmentId);
    mysqli_stmt_execute($questionsStmt);
    $result = mysqli_stmt_get_result($questionsStmt);
    $correctOptions = [];
    $questionIds = [];
    while ($row = mysqli_fetch_assoc($result)) {
        $qid = (int) $row['question_id'];
        $questionIds[$qid] = true;
        if ((int) ($row['is_correct'] ?? 0) === 1) $correctOptions[$qid] = (int) $row['option_id'];
    }
    mysqli_stmt_close($questionsStmt);
    $total = count($questionIds);
    if ($total === 0) throw new OfflineSyncException('This assessment has no questions.');

    $correct = 0;
    foreach ($answers as $questionKey => $optionValue) {
        $qid = (int) $questionKey;
        $optionId = (int) $optionValue;
        if (!isset($questionIds[$qid])) continue;
        if (isset($correctOptions[$qid]) && $correctOptions[$qid] === $optionId) $correct++;
    }
    $score = (int) round(($correct / $total) * 100);
    $passed = $score >= (int) $assessment['passing_score'];

    // Same attempt rules as the online quiz: max attempts is enforced (0 = unlimited) unless the
    // learner already passed, and every offline attempt is written to assessment_attempts.
    $countStmt = mysqli_prepare($conn,
        "SELECT COUNT(*) AS n, COALESCE(SUM(passed = 1), 0) AS ok FROM assessment_attempts WHERE learner_id = ? AND assessment_id = ?"
    );
    mysqli_stmt_bind_param($countStmt, 'ii', $learnerId, $assessmentId);
    mysqli_stmt_execute($countStmt);
    $attemptInfo = mysqli_stmt_get_result($countStmt)->fetch_assoc();
    mysqli_stmt_close($countStmt);
    $maxAttempts = max(0, (int) $assessment['max_attempts']);
    $hasPassedBefore = (int) $attemptInfo['ok'] > 0;
    if (!$hasPassedBefore) {
        $masteredStmt = mysqli_prepare($conn, "SELECT 1 FROM learner_competency_progress WHERE learner_id = ? AND competency_id = ? AND status = 'mastered' LIMIT 1");
        mysqli_stmt_bind_param($masteredStmt, 'ii', $learnerId, $competencyId);
        mysqli_stmt_execute($masteredStmt);
        $hasPassedBefore = (bool) mysqli_stmt_get_result($masteredStmt)->fetch_assoc();
        mysqli_stmt_close($masteredStmt);
    }
    if ($maxAttempts > 0 && (int) $attemptInfo['n'] >= $maxAttempts && !$hasPassedBefore) {
        throw new OfflineSyncException('No attempts left for this quiz (' . $maxAttempts . ' allowed). Contact your facilitator if you need another try.');
    }
    $passedInt = $passed ? 1 : 0;
    $attemptInsert = mysqli_prepare($conn, "INSERT INTO assessment_attempts (learner_id, assessment_id, score, passed) VALUES (?, ?, ?, ?)");
    mysqli_stmt_bind_param($attemptInsert, 'iidi', $learnerId, $assessmentId, $score, $passedInt);
    $attemptSaved = mysqli_stmt_execute($attemptInsert);
    mysqli_stmt_close($attemptInsert);
    if (!$attemptSaved) throw new OfflineSyncException('The quiz attempt could not be saved. Your saved work remains on this device; try again later.');

    $progressStmt = mysqli_prepare($conn,
        "SELECT progress_id, status FROM learner_competency_progress WHERE learner_id = ? AND competency_id = ? LIMIT 1"
    );
    mysqli_stmt_bind_param($progressStmt, 'ii', $learnerId, $competencyId);
    mysqli_stmt_execute($progressStmt);
    $progress = mysqli_stmt_get_result($progressStmt)->fetch_assoc();
    mysqli_stmt_close($progressStmt);
    if ($passed && $progress) {
        $update = mysqli_prepare($conn, "UPDATE learner_competency_progress SET status = 'mastered' WHERE progress_id = ?");
        mysqli_stmt_bind_param($update, 'i', $progress['progress_id']);
        mysqli_stmt_execute($update);
        mysqli_stmt_close($update);
    } elseif (!$progress) {
        $insert = mysqli_prepare($conn,
            "INSERT INTO learner_competency_progress (learner_id, competency_id, status) VALUES (?, ?, ?)"
        );
        $status = $passed ? 'mastered' : 'in_progress';
        mysqli_stmt_bind_param($insert, 'iis', $learnerId, $competencyId, $status);
        mysqli_stmt_execute($insert);
        mysqli_stmt_close($insert);
    }

    $courseCertificate = $passed ? offline_issue_course_certificate_if_complete($conn, $learnerId, $moduleId) : null;
    log_activity($conn, $passed ? 'Passed quiz offline' : 'Attempted quiz offline', $assessment['competency_title'] . ' (' . $score . '%)');

    return [
        'type' => 'quiz_submitted',
        'assessmentId' => $assessmentId,
        'competencyId' => $competencyId,
        'title' => $assessment['assessment_title'],
        'score' => $score,
        'correct' => $correct,
        'total' => $total,
        'passed' => $passed,
        'courseCertificateCode' => $courseCertificate,
    ];
}

$results = [];
foreach ($events as $event) {
    if (!is_array($event)) continue;
    $uuid = (string) ($event['syncUuid'] ?? '');
    $type = (string) ($event['type'] ?? '');
    $payload = $event['payload'] ?? [];
    if (!preg_match('/^[A-Za-z0-9-]{16,64}$/', $uuid) || !is_array($payload) || !in_array($type, ['lesson_completed', 'quiz_submitted'], true)) {
        $results[] = ['syncUuid' => $uuid, 'ok' => false, 'error' => 'Invalid queued event.'];
        continue;
    }
    $payloadJson = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($payloadJson === false || strlen($payloadJson) > 65536) {
        $results[] = ['syncUuid' => $uuid, 'ok' => false, 'error' => 'Queued event is too large.'];
        continue;
    }

    mysqli_begin_transaction($conn);
    try {
        $insertEvent = mysqli_prepare($conn,
            "INSERT IGNORE INTO offline_sync_events (sync_uuid, learner_id, module_id, event_type, payload_json)
             VALUES (?, ?, ?, ?, ?)"
        );
        mysqli_stmt_bind_param($insertEvent, 'siiss', $uuid, $learnerId, $moduleId, $type, $payloadJson);
        mysqli_stmt_execute($insertEvent);
        $isNew = mysqli_stmt_affected_rows($insertEvent) === 1;
        mysqli_stmt_close($insertEvent);
        if (!$isNew) {
            $existingStmt = mysqli_prepare($conn,
                "SELECT result_json FROM offline_sync_events WHERE sync_uuid = ? AND learner_id = ? AND module_id = ? LIMIT 1"
            );
            mysqli_stmt_bind_param($existingStmt, 'sii', $uuid, $learnerId, $moduleId);
            mysqli_stmt_execute($existingStmt);
            $existing = mysqli_stmt_get_result($existingStmt)->fetch_assoc();
            mysqli_stmt_close($existingStmt);
            mysqli_commit($conn);
            if ($existing) {
                $savedResult = json_decode($existing['result_json'] ?? '', true);
                $results[] = ['syncUuid' => $uuid, 'ok' => true, 'duplicate' => true, 'result' => $savedResult];
            } else {
                $results[] = ['syncUuid' => $uuid, 'ok' => false, 'error' => 'This sync identifier was already used by another account.'];
            }
            continue;
        }

        if ($type === 'lesson_completed') {
            $result = offline_record_lesson_completion($conn, $learnerId, $moduleId, (int) ($payload['lessonId'] ?? 0));
        } else {
            $result = offline_grade_quiz_and_apply($conn, $learnerId, $moduleId, $payload);
        }
        $resultJson = json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $updateEvent = mysqli_prepare($conn,
            "UPDATE offline_sync_events SET result_json = ?, synced_at = NOW() WHERE sync_uuid = ? AND learner_id = ?"
        );
        mysqli_stmt_bind_param($updateEvent, 'ssi', $resultJson, $uuid, $learnerId);
        mysqli_stmt_execute($updateEvent);
        mysqli_stmt_close($updateEvent);
        mysqli_commit($conn);
        $results[] = ['syncUuid' => $uuid, 'ok' => true, 'duplicate' => false, 'result' => $result];
    } catch (Throwable $e) {
        mysqli_rollback($conn);
        if ($e instanceof OfflineSyncException) {
            $message = $e->getMessage();
        } else {
            error_log('Offline course sync failed: ' . $e->getMessage());
            $message = 'A server error prevented this item from syncing. Your saved work remains on this device; try again later.';
        }
        $results[] = ['syncUuid' => $uuid, 'ok' => false, 'error' => $message];
    }
}

echo json_encode(['ok' => true, 'results' => $results], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);