<?php
require_once '../includes/auth_check.php';
require_role('learner');
require_once '../includes/db_connect.php';
require_once '../includes/enrollment.php';
require_once '../includes/functions.php';
require_once '../includes/course_completion.php';
require_once '../includes/notifications.php';
require_once '../includes/event_dispatcher.php';

$learner_id    = (int) $_SESSION['user_id'];
$competency_id = isset($_GET['competency_id']) ? (int) $_GET['competency_id'] : 0;
$next_competency = null;

if ($competency_id <= 0) {
    redirect_to('modules.php');
}

// ---------- FETCH THE COMPETENCY (+ PARENT MODULE) ----------
$comp_stmt = mysqli_prepare($conn,
    "SELECT c.*, m.title AS module_title
     FROM competencies c
     JOIN modules m ON c.module_id = m.module_id
     WHERE c.competency_id = ?"
);
mysqli_stmt_bind_param($comp_stmt, "i", $competency_id);
mysqli_stmt_execute($comp_stmt);
$competency = mysqli_fetch_assoc(mysqli_stmt_get_result($comp_stmt));
mysqli_stmt_close($comp_stmt);

if (!$competency) {
    redirect_to('modules.php');
}

// Identify the next competency in this course so a passed assessment can
// continue directly into the next learning sequence.
$next_stmt = mysqli_prepare($conn,
    "SELECT competency_id, title
       FROM competencies
      WHERE module_id = ?
        AND (display_order > ? OR (display_order = ? AND competency_id > ?))
      ORDER BY display_order ASC, competency_id ASC
      LIMIT 1"
);
$current_display_order = (int) $competency['display_order'];
mysqli_stmt_bind_param($next_stmt, 'iiii', $competency['module_id'], $current_display_order, $current_display_order, $competency_id);
mysqli_stmt_execute($next_stmt);
$next_competency = mysqli_stmt_get_result($next_stmt)->fetch_assoc();
mysqli_stmt_close($next_stmt);

// Only enrolled learners may open a course's lessons / quizzes.
require_enrollment($conn, $learner_id, (int) $competency['module_id']);

// ---------- FETCH THE ASSESSMENT FOR THIS COMPETENCY ----------
$assessment_stmt = mysqli_prepare($conn,
    "SELECT * FROM assessments WHERE competency_id = ? LIMIT 1"
);
mysqli_stmt_bind_param($assessment_stmt, "i", $competency_id);
mysqli_stmt_execute($assessment_stmt);
$assessment = mysqli_fetch_assoc(mysqli_stmt_get_result($assessment_stmt));
mysqli_stmt_close($assessment_stmt);

// No quiz has been built for this skill yet - nothing to take.
if (!$assessment) {
    ?>
    <!DOCTYPE html>
    <html lang="en">
    <head>
    <meta name="theme-color" content="#1264a3">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-title" content="DigiSkil">
    <link rel="manifest" href="../manifest.webmanifest">
    <link rel="apple-touch-icon" href="../assets/img/digiskil-offline-icon-192.png">
    <link rel="stylesheet" href="../assets/css/pwa.css?v=<?php echo filemtime('../assets/css/pwa.css'); ?>">

        <meta charset="UTF-8">
        <title><?php echo htmlspecialchars($competency['title']); ?> - DigiSkil</title>
        <link rel="stylesheet" href="../assets/css/style.css">
        <link rel="stylesheet" href="../assets/css/learner.css?v=<?php echo filemtime('../assets/css/learner.css'); ?>">
        <link rel="stylesheet" href="../assets/css/admin.css">
    </head>
    <body>
    <?php include '_header.php'; ?>
        <div class="lesson-breadcrumb">
            <a href="modules.php">&larr; My Courses</a>
            <span class="lesson-breadcrumb-sep">/</span>
            <span><?php echo htmlspecialchars($competency['module_title']); ?></span>
        </div>
        <div class="page-header">
            <h1><?php echo htmlspecialchars($competency['title']); ?></h1>
        </div>
        <div class="empty-state">
            <p>The quiz for this skill hasn't been set up yet. Check back soon.</p>
            <a href="lesson.php?competency_id=<?php echo $competency_id; ?>" class="btn-lesson-nav prev" style="display:inline-block;margin-top:10px;">&larr; Back to Lessons</a>
        </div>
    <?php include '_footer.php'; ?>
    </body>
    </html>
    <?php
    exit();
}

// ---------- SERVER-SIDE LOCK: every lesson in this skill must be completed before the quiz opens ----------
// This is what actually can't be bypassed — even by typing this page's URL directly.
$gate_lesson_ids_stmt = mysqli_prepare($conn, "SELECT lesson_id FROM lessons WHERE competency_id = ?");
mysqli_stmt_bind_param($gate_lesson_ids_stmt, "i", $competency_id);
mysqli_stmt_execute($gate_lesson_ids_stmt);
$gate_lesson_ids = array_map(
    fn($r) => (int) $r['lesson_id'],
    mysqli_fetch_all(mysqli_stmt_get_result($gate_lesson_ids_stmt), MYSQLI_ASSOC)
);
mysqli_stmt_close($gate_lesson_ids_stmt);

if (count($gate_lesson_ids) > 0) {
    $gate_placeholders = implode(',', array_fill(0, count($gate_lesson_ids), '?'));
    $gate_types = str_repeat('i', count($gate_lesson_ids));
    $gate_done_stmt = mysqli_prepare($conn,
        "SELECT COUNT(*) AS n FROM learner_lesson_progress WHERE learner_id = ? AND lesson_id IN ($gate_placeholders)"
    );
    mysqli_stmt_bind_param($gate_done_stmt, "i" . $gate_types, $learner_id, ...$gate_lesson_ids);
    mysqli_stmt_execute($gate_done_stmt);
    $gate_done_count = (int) mysqli_stmt_get_result($gate_done_stmt)->fetch_assoc()['n'];
    mysqli_stmt_close($gate_done_stmt);

    if ($gate_done_count < count($gate_lesson_ids)) {
        redirect_to('lesson.php?competency_id=' . $competency_id . '&locked=1');
    }
}

// ---------- ATTEMPT HISTORY + RETAKE COOLDOWN ----------
// After a FAILED attempt the learner must wait before retaking the quiz.
// Default is 10 minutes. To set a different wait for one quiz, add this
// column (optional): ALTER TABLE assessments ADD COLUMN retake_wait_minutes INT NOT NULL DEFAULT 10;
// then set it per quiz (0 = no waiting time).
$retake_wait_minutes = (isset($assessment['retake_wait_minutes']) && $assessment['retake_wait_minutes'] !== null)
    ? max(0, (int) $assessment['retake_wait_minutes'])
    : 10;

$prior_attempts     = 0;
$cooldown_remaining = 0;   // seconds left before the learner may start / submit again
$att_stmt = mysqli_prepare($conn,
    "SELECT passed, TIMESTAMPDIFF(SECOND, attempted_at, NOW()) AS secs_since
       FROM assessment_attempts
      WHERE learner_id = ? AND assessment_id = ?
      ORDER BY attempted_at DESC, attempt_id DESC"
);
mysqli_stmt_bind_param($att_stmt, 'ii', $learner_id, $assessment['assessment_id']);
mysqli_stmt_execute($att_stmt);
$att_rows = mysqli_fetch_all(mysqli_stmt_get_result($att_stmt), MYSQLI_ASSOC);
mysqli_stmt_close($att_stmt);
$prior_attempts = count($att_rows);

if ($prior_attempts > 0 && (int) $att_rows[0]['passed'] === 0 && $retake_wait_minutes > 0) {
    $cooldown_remaining = max(0, $retake_wait_minutes * 60 - (int) $att_rows[0]['secs_since']);
}

// Still waiting: show a countdown instead of the quiz (blocks direct URLs and old open tabs too).
if ($cooldown_remaining > 0) {
    ?>
    <!DOCTYPE html>
    <html lang="en">
    <head>
        <meta charset="UTF-8">
        <title><?php echo htmlspecialchars($assessment['title']); ?> - DigiSkil</title>
        <link rel="stylesheet" href="../assets/css/style.css">
        <link rel="stylesheet" href="../assets/css/learner.css?v=<?php echo filemtime('../assets/css/learner.css'); ?>">
        <link rel="stylesheet" href="../assets/css/admin.css">
    </head>
    <body>
    <?php include '_header.php'; ?>
        <div class="lesson-breadcrumb">
            <a href="modules.php">&larr; My Courses</a>
            <span class="lesson-breadcrumb-sep">/</span>
            <span><?php echo htmlspecialchars($competency['module_title']); ?></span>
        </div>
        <div class="page-header">
            <h1><?php echo htmlspecialchars($assessment['title']); ?></h1>
            <p><?php echo htmlspecialchars($competency['title']); ?></p>
        </div>
        <div class="dashboard-panel" style="text-align:center;padding:34px 20px;">
            <h2>Take a short break before your next try</h2>
            <p>Use this time to review the lessons. You can retake the quiz in:</p>
            <div id="retake-countdown" style="font-size:44px;font-weight:700;margin:10px 0;">--:--</div>
            <p style="color:#888;font-size:13px;">The questions will be shuffled when you retake it.</p>
            <a href="lesson.php?competency_id=<?php echo $competency_id; ?>" class="btn-lesson-nav prev" style="display:inline-block;margin-top:10px;">&larr; Review Lessons</a>
            <a id="retake-now" href="assessment.php?competency_id=<?php echo $competency_id; ?>" class="btn-lesson-nav next"
               style="display:none;margin-top:10px;">Start Quiz</a>
        </div>
        <script>
            (function () {
                var left = <?php echo (int) $cooldown_remaining; ?>;
                var el = document.getElementById('retake-countdown');
                function pad(n) { return (n < 10 ? '0' : '') + n; }
                function tick() {
                    if (left <= 0) {
                        el.textContent = '00:00';
                        document.getElementById('retake-now').style.display = 'inline-block';
                        window.location.reload();
                        return;
                    }
                    el.textContent = pad(Math.floor(left / 60)) + ':' + pad(left % 60);
                    left--;
                    setTimeout(tick, 1000);
                }
                tick();
            })();
        </script>
    <?php include '_footer.php'; ?>
    </body>
    </html>
    <?php
    exit();
}

// ---------- MAX ATTEMPTS (0 = unlimited) ----------
// Enforced on the server for both viewing and submitting the quiz. A learner who already
// passed is never locked out of reviewing; only learners who have not passed run out of tries.
$max_attempts = max(0, (int) ($assessment['max_attempts'] ?? 0));
$already_passed = false;
foreach ($att_rows as $att_row) { if ((int) $att_row['passed'] === 1) { $already_passed = true; break; } }
if (!$already_passed) {
    $mastered_stmt = mysqli_prepare($conn, "SELECT 1 FROM learner_competency_progress WHERE learner_id = ? AND competency_id = ? AND status = 'mastered' LIMIT 1");
    mysqli_stmt_bind_param($mastered_stmt, 'ii', $learner_id, $competency_id);
    mysqli_stmt_execute($mastered_stmt);
    $already_passed = (bool) mysqli_stmt_get_result($mastered_stmt)->fetch_assoc();
    mysqli_stmt_close($mastered_stmt);
}
if ($max_attempts > 0 && $prior_attempts >= $max_attempts && !$already_passed) {
    ?>
    <!DOCTYPE html>
    <html lang="en">
    <head>
        <meta charset="UTF-8">
        <title><?php echo htmlspecialchars($assessment['title']); ?> - DigiSkil</title>
        <link rel="stylesheet" href="../assets/css/style.css">
        <link rel="stylesheet" href="../assets/css/learner.css?v=<?php echo filemtime('../assets/css/learner.css'); ?>">
        <link rel="stylesheet" href="../assets/css/admin.css">
    </head>
    <body>
    <?php include '_header.php'; ?>
        <div class="lesson-breadcrumb">
            <a href="modules.php">&larr; My Courses</a>
            <span class="lesson-breadcrumb-sep">/</span>
            <span><?php echo htmlspecialchars($competency['module_title']); ?></span>
        </div>
        <div class="page-header">
            <h1><?php echo htmlspecialchars($assessment['title']); ?></h1>
            <p><?php echo htmlspecialchars($competency['title']); ?></p>
        </div>
        <div class="dashboard-panel" style="text-align:center;padding:34px 20px;">
            <h2>No attempts left</h2>
            <p>You have used all <?php echo $max_attempts; ?> attempt<?php echo $max_attempts === 1 ? '' : 's'; ?> for this quiz. Please contact your facilitator if you need another try.</p>
            <a href="lesson.php?competency_id=<?php echo $competency_id; ?>" class="btn-lesson-nav prev" style="display:inline-block;margin-top:10px;">&larr; Back to Lessons</a>
        </div>
    <?php include '_footer.php'; ?>
    </body>
    </html>
    <?php
    exit();
}

// ---------- FETCH QUESTIONS + OPTIONS ----------
$questions = [];
$q_stmt = mysqli_prepare($conn,
    "SELECT * FROM assessment_questions WHERE assessment_id = ? ORDER BY display_order ASC, question_id ASC"
);
mysqli_stmt_bind_param($q_stmt, "i", $assessment['assessment_id']);
mysqli_stmt_execute($q_stmt);
$q_result = mysqli_stmt_get_result($q_stmt);
while ($q = mysqli_fetch_assoc($q_result)) {
    $opt_stmt = mysqli_prepare($conn, "SELECT * FROM question_options WHERE question_id = ?");
    mysqli_stmt_bind_param($opt_stmt, "i", $q['question_id']);
    mysqli_stmt_execute($opt_stmt);
    $q['options'] = mysqli_stmt_get_result($opt_stmt)->fetch_all(MYSQLI_ASSOC);
    mysqli_stmt_close($opt_stmt);
    $questions[] = $q;
}
mysqli_stmt_close($q_stmt);

// ---------- QUESTION ORDER: reshuffle on every retake ----------
// First attempt: the order set by the facilitator. Any later attempt: questions
// (and their answer choices) are shuffled. The shuffled order is sent back with the
// submission, so the answer review shows the same numbering the learner saw.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['quiz_order'])) {
    $submitted_order = array_map('intval', explode(',', (string) $_POST['quiz_order']));
    $by_id = [];
    foreach ($questions as $q) $by_id[(int) $q['question_id']] = $q;
    $ordered = [];
    foreach ($submitted_order as $qid) {
        if (isset($by_id[$qid])) { $ordered[] = $by_id[$qid]; unset($by_id[$qid]); }
    }
    foreach ($by_id as $q) $ordered[] = $q;
    $questions = $ordered;
} elseif ($prior_attempts > 0) {
    shuffle($questions);
    foreach ($questions as &$shuffle_q) {
        if (($shuffle_q['question_type'] ?? '') !== 'true_false') {   // keep True / False in their natural order
            shuffle($shuffle_q['options']);
        }
    }
    unset($shuffle_q);
}

// ---------- QUIZ-SUBMITTED EVENT HANDLERS ----------
// Named handlers registered on the 'quiz_submitted' event below.
// Each receives the same event data and reports back a short message
// (used as console evidence that it ran).

// Handler 1: persists the learner's mastery status for this competency.
function handle_update_progress(array $data) {
    global $conn;

    $progress_stmt = mysqli_prepare($conn,
        "SELECT progress_id, status FROM learner_competency_progress WHERE learner_id = ? AND competency_id = ?"
    );
    mysqli_stmt_bind_param($progress_stmt, "ii", $data['learner_id'], $data['competency_id']);
    mysqli_stmt_execute($progress_stmt);
    $progress = mysqli_fetch_assoc(mysqli_stmt_get_result($progress_stmt));
    mysqli_stmt_close($progress_stmt);

    if ($data['passed']) {
        if ($progress) {
            $upd = mysqli_prepare($conn,
                "UPDATE learner_competency_progress SET status = 'mastered' WHERE progress_id = ?"
            );
            mysqli_stmt_bind_param($upd, "i", $progress['progress_id']);
            mysqli_stmt_execute($upd);
            mysqli_stmt_close($upd);
        } else {
            $ins = mysqli_prepare($conn,
                "INSERT INTO learner_competency_progress (learner_id, competency_id, status) VALUES (?, ?, 'mastered')"
            );
            mysqli_stmt_bind_param($ins, "ii", $data['learner_id'], $data['competency_id']);
            mysqli_stmt_execute($ins);
            mysqli_stmt_close($ins);
        }
    } elseif (!$progress) {
        $ins = mysqli_prepare($conn,
            "INSERT INTO learner_competency_progress (learner_id, competency_id, status) VALUES (?, ?, 'in_progress')"
        );
        mysqli_stmt_bind_param($ins, "ii", $data['learner_id'], $data['competency_id']);
        mysqli_stmt_execute($ins);
        mysqli_stmt_close($ins);
    }

    return "Handler 1: Progress record updated \xe2\x80\x94 competency #{$data['competency_id']} is now '" .
        ($data['passed'] ? 'mastered' : 'in_progress') . "' for learner #{$data['learner_id']}";
}

// Handler 2: writes the attempt to the admin Activity Logs.
function handle_log_quiz_activity(array $data) {
    global $conn;

    log_activity($conn, $data['action'], $data['competency_title'] . " ({$data['score']}%)");

    return "Handler 2: Activity log entry recorded \xe2\x80\x94 \"{$data['action']}\" ({$data['score']}%)";
}

// Handler 5: after a passed assessment, issue one course certificate only
// when the shared course-completion helper confirms every competency is complete.
function handle_check_course_completion(array $data) {
    global $conn, $courseCertificateCode;

    if (!$data['passed']) return null;
    $moduleStmt = mysqli_prepare($conn, "SELECT module_id FROM competencies WHERE competency_id = ? LIMIT 1");
    mysqli_stmt_bind_param($moduleStmt, 'i', $data['competency_id']);
    mysqli_stmt_execute($moduleStmt);
    $moduleId = (int) (mysqli_stmt_get_result($moduleStmt)->fetch_assoc()['module_id'] ?? 0);
    mysqli_stmt_close($moduleStmt);
    if (!$moduleId) return null;

    $completion = learner_course_completion($conn, $data['learner_id'], $moduleId);
    if (!$completion['completed']) return null;

    $existsStmt = mysqli_prepare($conn, "SELECT certificate_code FROM module_certificates WHERE learner_id = ? AND module_id = ? LIMIT 1");
    mysqli_stmt_bind_param($existsStmt, 'ii', $data['learner_id'], $moduleId);
    mysqli_stmt_execute($existsStmt);
    $existing = mysqli_stmt_get_result($existsStmt)->fetch_assoc();
    mysqli_stmt_close($existsStmt);
    if ($existing) {
        $courseCertificateCode = $existing['certificate_code'];
        return null;
    }

    $code = generate_certificate_code();
    $insert = mysqli_prepare($conn, "INSERT INTO module_certificates (learner_id, module_id, certificate_code, issued_at) VALUES (?, ?, ?, NOW())");
    mysqli_stmt_bind_param($insert, 'iis', $data['learner_id'], $moduleId, $code);
    $ok = mysqli_stmt_execute($insert);
    mysqli_stmt_close($insert);
    if (!$ok) return null;

    log_activity($conn, 'Course certificate issued', 'Auto-issued ' . $code . ' after whole-course completion');
    try { notify_certificate_issued($conn, (int) $data['learner_id'], (string) ($_SESSION['full_name'] ?? 'A learner'), $moduleId, false); } catch (Throwable $e) { /* certificate is issued regardless */ }
    $courseCertificateCode = $code;
    return "Course completed — certificate {$code} issued";
}

$errors  = [];
$result  = null; // set after grading: ['score' => int, 'correct' => int, 'total' => int, 'passed' => bool]
$consoleLog = []; // messages returned by the quiz_submitted event handlers, for console evidence
$courseCertificateCode = null; // set by handle_check_course_completion() if a course certificate was just issued

// ---------- HANDLE QUIZ SUBMISSION ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'submit_quiz') {

    if (count($questions) === 0) {
        $errors[] = "This quiz has no questions yet.";
    } else {
        $answers = $_POST['answer'] ?? []; // [question_id => option_id]
        $correct_count = 0;

        foreach ($questions as $q) {
            $chosen_option_id = isset($answers[$q['question_id']]) ? (int) $answers[$q['question_id']] : 0;
            foreach ($q['options'] as $opt) {
                if ((int) $opt['option_id'] === $chosen_option_id && (int) $opt['is_correct'] === 1) {
                    $correct_count++;
                    break;
                }
            }
        }

        $total = count($questions);
        $score = (int) round(($correct_count / $total) * 100);
        $passed = $score >= (int) $assessment['passing_score'];

        $result = [
            'score'   => $score,
            'correct' => $correct_count,
            'total'   => $total,
            'passed'  => $passed,
        ];

        // Save the attempt: this is what the retake waiting time and the results pages rely on.
        $passed_int = $passed ? 1 : 0;
        $att_ins = mysqli_prepare($conn,
            "INSERT INTO assessment_attempts (learner_id, assessment_id, score, passed) VALUES (?, ?, ?, ?)"
        );
        mysqli_stmt_bind_param($att_ins, 'iidi', $learner_id, $assessment['assessment_id'], $score, $passed_int);
        $attempt_saved = mysqli_stmt_execute($att_ins);
        mysqli_stmt_close($att_ins);
        if (!$attempt_saved) {
            // Do not grant progress or show a result for an attempt that was not recorded.
            error_log('assessment_attempts insert failed: ' . mysqli_error($conn));
            $errors[] = "Your attempt could not be saved, so it was not counted. Please try again.";
            $result = null;
        }

        if ($attempt_saved) {
        $quizEvent = new EventDispatcher();

        $quizEvent->on('quiz_submitted', 'handle_update_progress');   
        $quizEvent->on('quiz_submitted', 'handle_log_quiz_activity'); 

        $quizEvent->on('quiz_submitted', function ($data) {
            return "Handler 3: Confirmation prepared \xe2\x80\x94 you scored {$data['score']}% on \"{$data['competency_title']}\"";
        });

        $quizEvent->on('quiz_submitted', fn($data) => "Lambda: Course certificate eligibility " .
            ($data['passed'] ? 'will be checked after whole-course completion.' : 'not yet met — keep practicing.'));

        $quizEvent->on('quiz_submitted', 'handle_check_course_completion'); 
        $eventData = [
            'learner_id'       => $learner_id,
            'competency_id'    => $competency_id,
            'competency_title' => $competency['title'],
            'score'            => $score,
            'correct'          => $correct_count,
            'total'            => $total,
            'passed'           => $passed,
            'action'           => $passed ? "Passed quiz" : "Attempted quiz",
            'attempted_at'     => date('Y-m-d H:i:s'),
        ];

        $consoleLog = array_merge(
            ["Event: Learner submitted quiz for \"{$competency['title']}\""],
            $quizEvent->fire('quiz_submitted', $eventData)
        );
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title><?php echo htmlspecialchars($assessment['title']); ?> - DigiSkil</title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="../assets/css/learner.css?v=<?php echo filemtime('../assets/css/learner.css'); ?>">
    <link rel="stylesheet" href="../assets/css/admin.css">
    <style>
        .quiz-question-block { margin-bottom: 26px; padding-bottom: 22px; border-bottom: 1px solid #eee; }
        .quiz-question-block:last-of-type { border-bottom: none; margin-bottom: 0; padding-bottom: 0; }
        .quiz-question-title { font-weight: 600; margin-bottom: 12px; }
        .quiz-option-label { display: flex; align-items: center; gap: 10px; padding: 10px 14px; border: 1px solid #ddd; border-radius: 8px; margin-bottom: 8px; cursor: pointer; }
        .quiz-option-label:hover { background: #f7f9fc; }
        .quiz-option-label input { margin: 0; }
        .quiz-result-hero { text-align: center; padding: 30px 20px; }
        .quiz-result-score { font-size: 48px; font-weight: 700; margin: 6px 0; }
        .quiz-result-pass { color: #1a8f4c; }
        .quiz-result-fail { color: #c0392b; }
        .quiz-review-item.correct { border-left: 4px solid #1a8f4c; }
        .quiz-review-item.incorrect { border-left: 4px solid #c0392b; }
        .quiz-review-item { padding: 12px 16px; margin-bottom: 10px; background: #f7f9fc; border-radius: 6px; }
    </style>
</head>
<body>

<?php include '_header.php'; ?>

    <div class="lesson-breadcrumb">
        <a href="modules.php">&larr; My Courses</a>
        <span class="lesson-breadcrumb-sep">/</span>
        <span><?php echo htmlspecialchars($competency['module_title']); ?></span>
    </div>

    <div class="page-header">
        <h1><?php echo htmlspecialchars($assessment['title']); ?></h1>
        <p><?php echo htmlspecialchars($competency['title']); ?></p>
    </div>

    <?php if (!empty($errors)): ?>
        <div class="error-box">
            <ul><?php foreach ($errors as $e) echo "<li>" . htmlspecialchars($e) . "</li>"; ?></ul>
        </div>
    <?php endif; ?>

    <?php if ($result): ?>

        <!-- ================= RESULT SCREEN ================= -->
        <div class="dashboard-panel quiz-result-hero" style="margin-bottom:24px;">
            <?php if ($result['passed']): ?>
                <i class="fa-solid fa-circle-check quiz-result-pass" style="font-size:40px;"></i>
                <h2>You passed!</h2>
            <?php else: ?>
                <i class="fa-solid fa-circle-xmark quiz-result-fail" style="font-size:40px;"></i>
                <h2>Not quite there yet</h2>
            <?php endif; ?>

            <div class="quiz-result-score <?php echo $result['passed'] ? 'quiz-result-pass' : 'quiz-result-fail'; ?>">
                <?php echo $result['score']; ?>%
            </div>
            <p>You got <?php echo $result['correct']; ?> out of <?php echo $result['total']; ?> correct.
               A score of <?php echo (int) $assessment['passing_score']; ?>% or higher is needed to pass.</p>

            <?php if ($result['passed']): ?>
                <p>This skill is now marked as <strong>mastered</strong> on your dashboard.</p>
                <?php if ($courseCertificateCode): ?>
                    <p style="margin-top:6px;">You've completed every skill in <strong><?php echo htmlspecialchars($competency['module_title']); ?></strong> — your course certificate is ready!</p>
                    <a href="certificate_view.php?code=<?php echo urlencode($courseCertificateCode); ?>" class="btn-lesson-nav next" style="display:inline-block;margin-top:10px;">View My Certificate</a>
                <?php endif; ?>
                <?php if ($next_competency): ?>
                    <a href="lesson.php?competency_id=<?php echo (int) $next_competency['competency_id']; ?>" class="btn-lesson-nav next" style="display:inline-block;margin-top:10px;">
                        Proceed to Next Lesson &rarr;
                    </a>
                <?php endif; ?>
                <a href="modules.php" class="btn-lesson-nav next" style="display:inline-block;margin-top:10px;">Back to My Courses</a>
            <?php else: ?>
                <p>Review the lessons and try again when you're ready.<?php if ($retake_wait_minutes > 0): ?> You can retake the quiz after <?php echo $retake_wait_minutes; ?> minute<?php echo $retake_wait_minutes === 1 ? '' : 's'; ?>.<?php endif; ?></p>
                <a href="lesson.php?competency_id=<?php echo $competency_id; ?>" class="btn-lesson-nav prev" style="display:inline-block;margin-top:10px;">&larr; Review Lessons</a>
                <a href="assessment.php?competency_id=<?php echo $competency_id; ?>" class="btn-lesson-nav next" style="display:inline-block;margin-top:10px;">Retake Quiz</a>
            <?php endif; ?>
        </div>

        <div class="dashboard-panel">
            <h2>Answer Review</h2>
            <?php
            $answers = $_POST['answer'] ?? [];
            foreach ($questions as $i => $q):
                $chosen_id = isset($answers[$q['question_id']]) ? (int) $answers[$q['question_id']] : 0;
                $correct_text = '';
                $chosen_text  = '';
                $was_correct  = false;
                foreach ($q['options'] as $opt) {
                    if ((int) $opt['is_correct'] === 1) $correct_text = $opt['option_text'];
                    if ((int) $opt['option_id'] === $chosen_id) {
                        $chosen_text = $opt['option_text'];
                        $was_correct = (int) $opt['is_correct'] === 1;
                    }
                }
            ?>
                <div class="quiz-review-item <?php echo $was_correct ? 'correct' : 'incorrect'; ?>">
                    <strong>Q<?php echo $i + 1; ?>.</strong> <?php echo htmlspecialchars($q['question_text']); ?><br>
                    <span>Your answer: <?php echo htmlspecialchars($chosen_text ?: '(no answer)'); ?></span>
                    <?php if (!$was_correct): ?>
                        <br><span>Correct answer: <?php echo htmlspecialchars($correct_text); ?></span>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </div>

        <?php if (!empty($consoleLog)): ?>
        <script>
            // Console evidence: one quiz_submitted event, multiple handlers.
            // Open DevTools > Console to see each handler report in.
            <?php foreach ($consoleLog as $line): ?>
            console.log(<?php echo json_encode($line); ?>);
            <?php endforeach; ?>
        </script>
        <?php endif; ?>

    <?php elseif (count($questions) === 0): ?>

        <div class="empty-state">
            <p>This quiz doesn't have any questions yet. Check back soon.</p>
            <a href="lesson.php?competency_id=<?php echo $competency_id; ?>" class="btn-lesson-nav prev" style="display:inline-block;margin-top:10px;">&larr; Back to Lessons</a>
        </div>

    <?php else: ?>

        <!-- ================= QUIZ FORM ================= -->
        <?php if (!empty($assessment['instructions'])): ?>
            <div class="dashboard-panel" style="margin-bottom:24px;">
                <p><?php echo nl2br(htmlspecialchars($assessment['instructions'])); ?></p>
                <p style="color:#888;font-size:13px;margin-top:8px;">
                    Passing score: <?php echo (int) $assessment['passing_score']; ?>% &middot;
                    <?php echo count($questions); ?> question<?php echo count($questions) === 1 ? '' : 's'; ?>
                </p>
            </div>
        <?php endif; ?>

        <?php if ($prior_attempts > 0): ?>
            <div class="dashboard-panel" style="margin-bottom:24px;">
                <p><strong>Attempt <?php echo $prior_attempts + 1; ?>.</strong> The questions have been shuffled, so read each one carefully.</p>
            </div>
        <?php endif; ?>

        <div class="dashboard-panel">
            <form method="POST" action="assessment.php?competency_id=<?php echo $competency_id; ?>">
                <input type="hidden" name="action" value="submit_quiz">
                <input type="hidden" name="quiz_order" value="<?php echo htmlspecialchars(implode(',', array_column($questions, 'question_id'))); ?>">

                <?php foreach ($questions as $i => $q): ?>
                    <div class="quiz-question-block">
                        <div class="quiz-question-title">Q<?php echo $i + 1; ?>. <?php echo htmlspecialchars($q['question_text']); ?></div>
                        <?php foreach ($q['options'] as $opt): ?>
                            <label class="quiz-option-label">
                                <input type="radio" name="answer[<?php echo $q['question_id']; ?>]" value="<?php echo $opt['option_id']; ?>" required>
                                <span><?php echo htmlspecialchars($opt['option_text']); ?></span>
                            </label>
                        <?php endforeach; ?>
                    </div>
                <?php endforeach; ?>

                <button type="submit" class="btn-submit-quiz">Submit Quiz</button>
            </form>
        </div>

    <?php endif; ?>

<?php include '_footer.php'; ?>
</body>
</html>