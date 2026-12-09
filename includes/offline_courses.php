<?php
// Shared helpers for Admin-approved offline course downloads and synchronization.
// The SQL migration is also shipped separately, while this lazy schema setup keeps
// fresh installs usable when the configured database user has CREATE privileges.

function offline_ensure_schema($conn) {
    static $ready = false;
    if ($ready) return;

    $requestSql = "CREATE TABLE IF NOT EXISTS offline_course_requests (
        request_id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
        module_id INT NOT NULL,
        learner_id INT NOT NULL,
        status ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
        requested_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        reviewed_at DATETIME NULL,
        reviewed_by INT NULL,
        reviewer_note VARCHAR(500) NULL,
        UNIQUE KEY uq_offline_request_module_learner (module_id, learner_id),
        KEY idx_offline_request_status (status),
        KEY idx_offline_request_learner (learner_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";

    $syncSql = "CREATE TABLE IF NOT EXISTS offline_sync_events (
        sync_uuid VARCHAR(64) NOT NULL PRIMARY KEY,
        learner_id INT NOT NULL,
        module_id INT NOT NULL,
        event_type VARCHAR(32) NOT NULL,
        payload_json MEDIUMTEXT NOT NULL,
        result_json MEDIUMTEXT NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        synced_at DATETIME NULL,
        KEY idx_offline_sync_learner (learner_id),
        KEY idx_offline_sync_module (module_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";

    $requestTable = mysqli_query($conn, "SHOW TABLES LIKE 'offline_course_requests'");
    $syncTable = mysqli_query($conn, "SHOW TABLES LIKE 'offline_sync_events'");
    $tablesExist = $requestTable && mysqli_num_rows($requestTable) > 0 && $syncTable && mysqli_num_rows($syncTable) > 0;
    if (!$tablesExist && (!mysqli_query($conn, $requestSql) || !mysqli_query($conn, $syncSql))) {
        throw new RuntimeException('Offline-course database tables could not be prepared. Import database/migrations/20260929_offline_courses.sql or grant table-creation permission to the database user.');
    }
    $ready = true;
}

function offline_csrf_token() {
    if (session_status() !== PHP_SESSION_ACTIVE) session_start();
    if (empty($_SESSION['offline_csrf_token'])) {
        $_SESSION['offline_csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['offline_csrf_token'];
}

function offline_csrf_is_valid($token) {
    if (session_status() !== PHP_SESSION_ACTIVE) session_start();
    return is_string($token) && !empty($_SESSION['offline_csrf_token'])
        && hash_equals($_SESSION['offline_csrf_token'], $token);
}

function offline_base_path() {
    $script = $_SERVER['SCRIPT_NAME'] ?? '/';
    $base = dirname(dirname($script));
    if ($base === DIRECTORY_SEPARATOR || $base === '.') return '';
    return rtrim(str_replace('\\', '/', $base), '/');
}

function offline_project_url($relativePath) {
    return offline_base_path() . '/' . ltrim($relativePath, '/');
}

// Resolve only files stored beneath this app's uploads directory. External URLs,
// traversal attempts, missing files, and arbitrary local paths are rejected.
function offline_local_upload_asset($path) {
    if (!is_string($path) || trim($path) === '') return null;
    $path = str_replace('\\', '/', trim($path));
    if (preg_match('#^(?:https?:)?//#i', $path)) return null;
    $path = preg_replace('#^(?:\.\./)+#', '', $path);
    $path = ltrim($path, '/');
    if (strpos($path, 'uploads/') !== 0 || strpos($path, '..') !== false) return null;

    $projectRoot = realpath(__DIR__ . '/..');
    $uploadsRoot = realpath(__DIR__ . '/../uploads');
    $real = realpath(__DIR__ . '/../' . $path);
    if (!$projectRoot || !$uploadsRoot || !$real || !is_file($real)) return null;
    if (strpos($real, $uploadsRoot . DIRECTORY_SEPARATOR) !== 0) return null;

    $relative = str_replace(DIRECTORY_SEPARATOR, '/', substr($real, strlen($projectRoot) + 1));
    $encoded = implode('/', array_map('rawurlencode', explode('/', $relative)));
    $extension = strtolower(pathinfo($real, PATHINFO_EXTENSION));
    $mime = 'application/octet-stream';
    if ($extension === 'mp4') $mime = 'video/mp4';
    elseif ($extension === 'webm') $mime = 'video/webm';
    elseif (in_array($extension, ['jpg','jpeg'], true)) $mime = 'image/jpeg';
    elseif ($extension === 'png') $mime = 'image/png';
    elseif ($extension === 'pdf') $mime = 'application/pdf';
    elseif ($extension === 'txt') $mime = 'text/plain';

    return [
        'url' => offline_project_url($encoded),
        'filename' => basename($real),
        'size' => filesize($real),
        'modified' => filemtime($real),
        'mime' => $mime,
        'extension' => $extension,
    ];
}

function offline_lesson_video_assets($conn, array $lesson) {
    $assets = [];
    $media = offline_local_upload_asset($lesson['media_url'] ?? '');
    if ($media && in_array($media['extension'], ['mp4','webm'], true)) {
        $media['title'] = $lesson['title'] . ' video tutorial';
        $assets[] = $media;
    }

    $lessonId = (int) ($lesson['lesson_id'] ?? 0);
    if ($lessonId <= 0) return $assets;
    $stmt = mysqli_prepare($conn,
        "SELECT title, file_path, original_filename FROM learning_materials
         WHERE lesson_id = ? AND material_type = 'file' AND file_path IS NOT NULL"
    );
    mysqli_stmt_bind_param($stmt, 'i', $lessonId);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    while ($row = mysqli_fetch_assoc($result)) {
        $asset = offline_local_upload_asset('uploads/materials/' . basename($row['file_path']));
        if ($asset && in_array($asset['extension'], ['mp4','webm'], true)) {
            $asset['title'] = $row['title'];
            $asset['original_filename'] = $row['original_filename'];
            $assets[] = $asset;
        }
    }
    mysqli_stmt_close($stmt);
    return $assets;
}

// PUBLISHING REQUIREMENTS (single source of truth)
// Competencies, lesson text, and valid per-competency quizzes/questions are mandatory.
// Videos, images, PDFs, links, and other learning materials remain available but are
// optional and must never block publishing.
// This check runs ONLY from the course publishing workflow (facilitator/courses.php).
// The Offline Requests page and the offline package download do NOT call it again:
// a published course is assumed to be complete.
// Returns ['ready' => bool, 'issues' => string[]].
function course_publish_requirements($conn, $moduleId) {
    return offline_course_readiness($conn, $moduleId);
}

function offline_course_readiness($conn, $moduleId) {
    $issues = [];
    $moduleId = (int) $moduleId;
    $stmt = mysqli_prepare($conn,
        "SELECT c.competency_id, c.title AS competency_title, c.description AS competency_description,
                l.lesson_id, l.title AS lesson_title, l.content_body
           FROM competencies c
           LEFT JOIN lessons l ON l.competency_id = c.competency_id
          WHERE c.module_id = ?
          ORDER BY c.display_order ASC, l.display_order ASC, l.lesson_id ASC"
    );
    mysqli_stmt_bind_param($stmt, 'i', $moduleId);
    mysqli_stmt_execute($stmt);
    $rows = mysqli_fetch_all(mysqli_stmt_get_result($stmt), MYSQLI_ASSOC);
    mysqli_stmt_close($stmt);

    if (!$rows) {
        $issues[] = 'Add at least one competency to this course.';
    }
    $seenLesson = [];
    $seenCompetency = [];
    foreach ($rows as $row) {
        $competencyId = (int) $row['competency_id'];
        if (!$competencyId) continue;
        $seenCompetency[$competencyId] = true;
        if (trim((string) $row['competency_title']) === '' && trim((string) $row['competency_description']) === '') {
            $issues[] = 'Competency #' . $competencyId . ' needs a valid title.';
        }
        if (empty($row['lesson_id'])) {
            $issues[] = 'Competency “' . ($row['competency_title'] ?: ('#' . $competencyId)) . '” has no lessons.';
            continue;
        }
        $lessonId = (int) $row['lesson_id'];
        if (isset($seenLesson[$lessonId])) continue;
        $seenLesson[$lessonId] = true;
        if (trim((string) $row['lesson_title']) === '' || trim((string) $row['content_body']) === '') {
            $lessonLabel = $row['lesson_title'] ?: ('#' . $lessonId);
            $issues[] = 'Lesson “' . $lessonLabel . '” needs a valid title and text content.';
        }
    }

    $assessStmt = mysqli_prepare($conn,
        "SELECT c.competency_id, c.title, a.assessment_id,
                COUNT(DISTINCT aq.question_id) AS question_count
           FROM competencies c
           LEFT JOIN assessments a ON a.competency_id = c.competency_id
           LEFT JOIN assessment_questions aq ON aq.assessment_id = a.assessment_id
          WHERE c.module_id = ?
          GROUP BY c.competency_id, c.title, a.assessment_id"
    );
    mysqli_stmt_bind_param($assessStmt, 'i', $moduleId);
    mysqli_stmt_execute($assessStmt);
    $assessResult = mysqli_stmt_get_result($assessStmt);
    $assessmentQuestions = [];
    while ($row = mysqli_fetch_assoc($assessResult)) {
        $cid = (int) $row['competency_id'];
        if (!isset($assessmentQuestions[$cid])) $assessmentQuestions[$cid] = 0;
        if (!empty($row['assessment_id'])) $assessmentQuestions[$cid] += (int) $row['question_count'];
    }
    mysqli_stmt_close($assessStmt);

    foreach ($seenCompetency as $competencyId => $_present) {
        $title = '';
        foreach ($rows as $row) if ((int) $row['competency_id'] === $competencyId) { $title = $row['competency_title']; break; }
        if (empty($assessmentQuestions[$competencyId])) {
            $issues[] = 'Competency “' . ($title ?: ('#' . $competencyId)) . '” needs a quiz with at least one valid question.';
        }
    }

    $optionsStmt = mysqli_prepare($conn,
        "SELECT c.title AS competency_title, aq.question_id,
                TRIM(aq.question_text) AS question_text,
                COUNT(qo.option_id) AS option_count,
                SUM(CASE WHEN qo.is_correct = 1 THEN 1 ELSE 0 END) AS correct_count
           FROM competencies c
           JOIN assessments a ON a.competency_id = c.competency_id
           JOIN assessment_questions aq ON aq.assessment_id = a.assessment_id
           LEFT JOIN question_options qo ON qo.question_id = aq.question_id
          WHERE c.module_id = ?
          GROUP BY c.title, aq.question_id, aq.question_text"
    );
    mysqli_stmt_bind_param($optionsStmt, 'i', $moduleId);
    mysqli_stmt_execute($optionsStmt);
    $optionRows = mysqli_fetch_all(mysqli_stmt_get_result($optionsStmt), MYSQLI_ASSOC);
    mysqli_stmt_close($optionsStmt);
    foreach ($optionRows as $optionRow) {
        if (trim((string) $optionRow['question_text']) === '' || (int) $optionRow['option_count'] < 2 || (int) $optionRow['correct_count'] < 1) {
            $issues[] = 'A quiz question in “' . $optionRow['competency_title'] . '” needs valid text, at least two answer choices, and one correct answer.';
        }
    }

    return ['ready' => count($issues) === 0, 'issues' => array_values(array_unique($issues))];
}

// Structured admin-facing companion to course_publish_requirements(). It deliberately
// calls the same authoritative validator first, then resolves each message to real
// entity IDs for direct navigation without changing publish behavior.
function course_publish_validation($conn, $moduleId) {
    $moduleId = (int) $moduleId;
    $check = course_publish_requirements($conn, $moduleId);
    $details = [];
    $competencies = [];
    $lessons = [];

    $stmt = mysqli_prepare($conn,
        "SELECT c.competency_id, c.title AS competency_title,
                l.lesson_id, l.title AS lesson_title
           FROM competencies c
           LEFT JOIN lessons l ON l.competency_id = c.competency_id
          WHERE c.module_id = ?
          ORDER BY c.display_order ASC, l.display_order ASC, l.lesson_id ASC"
    );
    mysqli_stmt_bind_param($stmt, 'i', $moduleId);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    while ($row = mysqli_fetch_assoc($result)) {
        $cid = (int) $row['competency_id'];
        if (!$cid) continue;
        $competencies[$cid] = ['id' => $cid, 'title' => $row['competency_title']];
        if (!empty($row['lesson_id'])) {
            $lid = (int) $row['lesson_id'];
            $lessons[$lid] = ['id' => $lid, 'title' => $row['lesson_title'], 'competency_id' => $cid];
        }
    }
    mysqli_stmt_close($stmt);

    $findCompetency = function ($title) use ($competencies) {
        foreach ($competencies as $item) if ($item['title'] === $title) return $item;
        return null;
    };
    $findLesson = function ($issue) use ($lessons) {
        foreach ($lessons as $item) {
            if (strpos($issue, 'Lesson “' . $item['title'] . '”') !== false) return $item;
        }
        return null;
    };

    foreach ($check['issues'] as $issue) {
        $item = [
            'type' => 'review', 'competency_id' => 0, 'lesson_id' => 0,
            'title' => 'Required course content', 'explanation' => $issue,
            'url' => 'manage_competencies.php?module_id=' . $moduleId,
            'action' => 'Review requirements'
        ];
        if (strpos($issue, 'Add at least one competency') === 0) {
            $item['type'] = 'competency';
            $item['title'] = 'Add a competency';
            $item['action'] = 'Add competency';
        } elseif (preg_match('/^Competency #([0-9]+) needs a valid title\.$/', $issue, $m)) {
            $item['type'] = 'competency';
            $item['title'] = 'Complete competency title';
            $item['action'] = 'Edit competency';
        } elseif (preg_match('/^Competency “(.*)” has no lessons\.$/u', $issue, $m)) {
            $comp = $findCompetency($m[1]);
            $item['type'] = 'lesson';
            $item['title'] = 'Add lessons to ' . $m[1];
            $item['action'] = 'Add lessons';
            if ($comp) {
                $item['competency_id'] = $comp['id'];
                $item['url'] = 'manage_lessons.php?competency_id=' . $comp['id'];
            }
        } elseif (preg_match('/^Competency “(.*)” needs a quiz/u', $issue, $m)) {
            $comp = $findCompetency($m[1]);
            $item['type'] = 'quiz';
            $item['title'] = 'Create a valid quiz for ' . $m[1];
            $item['action'] = 'Create quiz';
            if ($comp) {
                $item['competency_id'] = $comp['id'];
                $item['url'] = 'manage_quizzes.php?competency_id=' . $comp['id'];
            }
        } elseif (strpos($issue, 'quiz question in “') !== false) {
            if (preg_match('/quiz question in “(.*)”/', $issue, $m)) $comp = $findCompetency($m[1]);
            else $comp = null;
            $item['type'] = 'quiz';
            $item['title'] = 'Complete quiz question';
            $item['action'] = 'Fix quiz question';
            if ($comp) {
                $item['competency_id'] = $comp['id'];
                $item['url'] = 'manage_quizzes.php?competency_id=' . $comp['id'];
            }
        } else {
            $lesson = $findLesson($issue);
            if (!$lesson && preg_match('/^Lesson “#([0-9]+)”/', $issue, $m) && isset($lessons[(int) $m[1]])) {
                $lesson = $lessons[(int) $m[1]];
            }
            if ($lesson) {
                $item['type'] = 'lesson';
                $item['competency_id'] = $lesson['competency_id'];
                $item['lesson_id'] = $lesson['id'];
                $item['title'] = $lesson['title'] ?: 'Complete lesson content';
                $item['action'] = 'Edit lesson';
                $item['url'] = 'manage_lessons.php?competency_id=' . $lesson['competency_id'] . '&edit=' . $lesson['id'] . '#lesson-row-' . $lesson['id'];
            }
        }
        $details[] = $item;
    }

    // The percentage is deliberately based only on mandatory units:
    // competency presence, one lesson per competency/lesson content, and quiz readiness.
    $total = 1 + (count($competencies) * 2) + count($lessons);
    $completed = max(0, $total - count($details));
    $completion = $total > 0 ? (int) round(($completed / $total) * 100) : 0;
    if (!$details) $completion = 100;
    return [
        'ready' => (bool) $check['ready'],
        'issues' => $check['issues'],
        'details' => $details,
        'missing_count' => count($details),
        'completion' => min(100, max(0, $completion)),
        'total_requirements' => $total
    ];
}
?>
