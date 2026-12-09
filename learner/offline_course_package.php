<?php
require_once '../includes/functions.php';
start_session_once();
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, private');
if (!is_logged_in()) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'error' => 'Sign in while online to access this course package.']);
    exit;
}
if (current_user_role() !== 'learner') {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => 'This course package is for learner accounts.']);
    exit;
}
require_once '../includes/db_connect.php';
require_once '../includes/offline_courses.php';

offline_ensure_schema($conn);
$learnerId = (int) $_SESSION['user_id'];
$moduleId = (int) ($_GET['module_id'] ?? 0);
if ($moduleId <= 0) {
    http_response_code(400);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok' => false, 'error' => 'Invalid course.']);
    exit;
}

$accessStmt = mysqli_prepare($conn,
    "SELECT m.module_id, m.title, m.description, m.difficulty_level, m.image_url, r.status AS request_status
     FROM modules m JOIN offline_course_requests r ON r.module_id = m.module_id
     WHERE m.module_id = ? AND m.status = 'published' AND r.learner_id = ? AND r.status = 'approved'
     LIMIT 1"
);
mysqli_stmt_bind_param($accessStmt, 'ii', $moduleId, $learnerId);
mysqli_stmt_execute($accessStmt);
$module = mysqli_stmt_get_result($accessStmt)->fetch_assoc();
mysqli_stmt_close($accessStmt);
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, private');
if (!$module) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => 'This course is not published or Admin has not approved your offline download request.']);
    exit;
}

// No readiness re-check here: a course can only be published when it is complete
// (see course_publish_requirements() in includes/offline_courses.php), so an
// approved request on a published course is always packaged as-is.

$base = offline_base_path();
$assetsByUrl = [];
$versionAnswerKeys = [];
$course = [
    'moduleId' => $moduleId,
    'title' => $module['title'],
    'description' => $module['description'] ?? '',
    'difficulty' => $module['difficulty_level'] ?? '',
    'imageUrl' => '',
    'downloadedAt' => gmdate('c'),
    'basePath' => $base,
    'offlineUrl' => offline_project_url('offline.html') . '?course=' . $moduleId,
    'syncUrl' => offline_project_url('learner/offline_sync.php'),
    'csrfToken' => offline_csrf_token(),
    'competencies' => [],
    'assets' => [],
    'completedLessonIds' => [],
];
$banner = offline_local_upload_asset($module['image_url'] ?? '');
if ($banner && strpos($banner['mime'], 'image/') === 0) {
    $course['imageUrl'] = $banner['url'];
    $assetsByUrl[$banner['url']] = $banner;
}

$doneStmt = mysqli_prepare($conn,
    "SELECT llp.lesson_id FROM learner_lesson_progress llp
     JOIN lessons l ON l.lesson_id = llp.lesson_id
     JOIN competencies c ON c.competency_id = l.competency_id
     WHERE llp.learner_id = ? AND c.module_id = ?"
);
mysqli_stmt_bind_param($doneStmt, 'ii', $learnerId, $moduleId);
mysqli_stmt_execute($doneStmt);
foreach (mysqli_fetch_all(mysqli_stmt_get_result($doneStmt), MYSQLI_ASSOC) as $done) {
    $course['completedLessonIds'][] = (int) $done['lesson_id'];
}
mysqli_stmt_close($doneStmt);

$compStmt = mysqli_prepare($conn,
    "SELECT competency_id, title, description, display_order FROM competencies
     WHERE module_id = ? ORDER BY display_order ASC, competency_id ASC"
);
mysqli_stmt_bind_param($compStmt, 'i', $moduleId);
mysqli_stmt_execute($compStmt);
$competencies = mysqli_fetch_all(mysqli_stmt_get_result($compStmt), MYSQLI_ASSOC);
mysqli_stmt_close($compStmt);

foreach ($competencies as $competency) {
    $competencyId = (int) $competency['competency_id'];
    $item = [
        'id' => $competencyId,
        'title' => $competency['title'],
        'description' => $competency['description'] ?? '',
        'lessons' => [],
        'assessment' => null,
    ];

    $lessonStmt = mysqli_prepare($conn,
        "SELECT lesson_id, title, content_type, content_body, media_url, display_order
         FROM lessons WHERE competency_id = ? ORDER BY display_order ASC, lesson_id ASC"
    );
    mysqli_stmt_bind_param($lessonStmt, 'i', $competencyId);
    mysqli_stmt_execute($lessonStmt);
    $lessons = mysqli_fetch_all(mysqli_stmt_get_result($lessonStmt), MYSQLI_ASSOC);
    mysqli_stmt_close($lessonStmt);

    foreach ($lessons as $lesson) {
        $lessonId = (int) $lesson['lesson_id'];
        $lessonPackage = [
            'id' => $lessonId,
            'title' => $lesson['title'],
            'contentType' => $lesson['content_type'],
            'body' => $lesson['content_body'] ?? '',
            'mediaUrl' => '',
            'mediaType' => '',
            'videos' => [],
            'materials' => [],
            'practiceQuestions' => [],
        ];

        $mainMedia = offline_local_upload_asset($lesson['media_url'] ?? '');
        if ($mainMedia) {
            $lessonPackage['mediaUrl'] = $mainMedia['url'];
            $lessonPackage['mediaType'] = $mainMedia['mime'];
            $assetsByUrl[$mainMedia['url']] = $mainMedia;
        }

        foreach (offline_lesson_video_assets($conn, $lesson) as $video) {
            $lessonPackage['videos'][] = $video;
            $assetsByUrl[$video['url']] = $video;
        }

        $materialStmt = mysqli_prepare($conn,
            "SELECT material_id, title, description, material_type, file_path, original_filename, external_url
             FROM learning_materials WHERE lesson_id = ? ORDER BY display_order ASC, material_id ASC"
        );
        mysqli_stmt_bind_param($materialStmt, 'i', $lessonId);
        mysqli_stmt_execute($materialStmt);
        $materials = mysqli_fetch_all(mysqli_stmt_get_result($materialStmt), MYSQLI_ASSOC);
        mysqli_stmt_close($materialStmt);
        foreach ($materials as $material) {
            $packedMaterial = [
                'id' => (int) $material['material_id'],
                'title' => $material['title'],
                'description' => $material['description'] ?? '',
                'type' => $material['material_type'],
                'url' => '',
                'filename' => $material['original_filename'] ?? '',
                'mime' => '',
                'onlineOnly' => false,
            ];
            if ($material['material_type'] === 'file' && !empty($material['file_path'])) {
                $asset = offline_local_upload_asset('uploads/materials/' . basename($material['file_path']));
                if ($asset) {
                    $packedMaterial['url'] = $asset['url'];
                    $packedMaterial['filename'] = $material['original_filename'] ?: $asset['filename'];
                    $packedMaterial['mime'] = $asset['mime'];
                    $assetsByUrl[$asset['url']] = $asset;
                }
            } elseif ($material['material_type'] === 'link' && !empty($material['external_url'])) {
                $packedMaterial['url'] = $material['external_url'];
                $packedMaterial['onlineOnly'] = true;
            }
            $lessonPackage['materials'][] = $packedMaterial;
        }

        $practiceStmt = mysqli_prepare($conn,
            "SELECT practice_question_id, question_text, display_order FROM practice_questions
             WHERE lesson_id = ? ORDER BY display_order ASC, practice_question_id ASC"
        );
        mysqli_stmt_bind_param($practiceStmt, 'i', $lessonId);
        mysqli_stmt_execute($practiceStmt);
        $practiceQuestions = mysqli_fetch_all(mysqli_stmt_get_result($practiceStmt), MYSQLI_ASSOC);
        mysqli_stmt_close($practiceStmt);
        foreach ($practiceQuestions as $question) {
            $questionId = (int) $question['practice_question_id'];
            $optionsStmt = mysqli_prepare($conn,
                "SELECT option_id, option_text, is_correct FROM practice_question_options
                 WHERE practice_question_id = ? ORDER BY option_id ASC"
            );
            mysqli_stmt_bind_param($optionsStmt, 'i', $questionId);
            mysqli_stmt_execute($optionsStmt);
            $question['options'] = mysqli_fetch_all(mysqli_stmt_get_result($optionsStmt), MYSQLI_ASSOC);
            mysqli_stmt_close($optionsStmt);
            $lessonPackage['practiceQuestions'][] = [
                'id' => $questionId,
                'text' => $question['question_text'],
                'options' => array_map(static function ($option) {
                    return ['id' => (int) $option['option_id'], 'text' => $option['option_text'], 'correct' => (int) $option['is_correct'] === 1];
                }, $question['options']),
            ];
        }
        $item['lessons'][] = $lessonPackage;
    }

    $assessmentStmt = mysqli_prepare($conn,
        "SELECT assessment_id, title, instructions, passing_score, max_attempts
         FROM assessments WHERE competency_id = ? LIMIT 1"
    );
    mysqli_stmt_bind_param($assessmentStmt, 'i', $competencyId);
    mysqli_stmt_execute($assessmentStmt);
    $assessment = mysqli_stmt_get_result($assessmentStmt)->fetch_assoc();
    mysqli_stmt_close($assessmentStmt);
    if ($assessment) {
        $assessmentId = (int) $assessment['assessment_id'];
        $assessmentPackage = [
            'id' => $assessmentId,
            'title' => $assessment['title'],
            'instructions' => $assessment['instructions'] ?? '',
            'passingScore' => (int) $assessment['passing_score'],
            'maxAttempts' => (int) $assessment['max_attempts'],
            'questions' => [],
        ];
        $questionStmt = mysqli_prepare($conn,
            "SELECT question_id, question_text, question_type, display_order
             FROM assessment_questions WHERE assessment_id = ? ORDER BY display_order ASC, question_id ASC"
        );
        mysqli_stmt_bind_param($questionStmt, 'i', $assessmentId);
        mysqli_stmt_execute($questionStmt);
        $assessmentQuestions = mysqli_fetch_all(mysqli_stmt_get_result($questionStmt), MYSQLI_ASSOC);
        mysqli_stmt_close($questionStmt);
        foreach ($assessmentQuestions as $question) {
            $questionId = (int) $question['question_id'];
            $optionsStmt = mysqli_prepare($conn,
                "SELECT option_id, option_text, is_correct FROM question_options WHERE question_id = ? ORDER BY option_id ASC"
            );
            mysqli_stmt_bind_param($optionsStmt, 'i', $questionId);
            mysqli_stmt_execute($optionsStmt);
            $options = mysqli_fetch_all(mysqli_stmt_get_result($optionsStmt), MYSQLI_ASSOC);
            mysqli_stmt_close($optionsStmt);
            foreach ($options as $option) {
                if ((int) $option['is_correct'] === 1) $versionAnswerKeys[] = [$questionId, (int) $option['option_id']];
            }
            $assessmentPackage['questions'][] = [
                'id' => $questionId,
                'text' => $question['question_text'],
                'type' => $question['question_type'],
                'options' => array_map(static fn($option) => ['id' => (int) $option['option_id'], 'text' => $option['option_text']], $options),
            ];
        }
        $item['assessment'] = $assessmentPackage;
    }
    $course['competencies'][] = $item;
}
$course['assets'] = array_values($assetsByUrl);

$versionData = $course;
$versionData['_answerKeySignature'] = $versionAnswerKeys;
unset($versionData['csrfToken'], $versionData['downloadedAt']);
$course['version'] = hash('sha256', json_encode($versionData, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

if (($_GET['mode'] ?? '') === 'version') {
    echo json_encode(['ok' => true, 'moduleId' => $moduleId, 'version' => $course['version'], 'title' => $course['title']]);
    exit;
}

echo json_encode(['ok' => true, 'course' => $course], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);