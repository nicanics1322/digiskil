<?php
require_once '../includes/auth_check.php';
require_role('facilitator');
require_once '../includes/db_connect.php';
require_once '../includes/functions.php';
require_once '../includes/gift_parser.php';
require_once '../includes/course_log.php';

// ============================================================
// LANDING PICKER (same pattern as manage_lessons.php)
// Shown when no competency_id is in the URL, e.g. clicked
// "Quiz Management" directly from the sidebar.
// ============================================================
if (!isset($_GET['competency_id']) && !isset($_POST['competency_id'])) {
    // Optional ?q= search, same pattern as courses.php / manage_lessons.php.
    $q = trim($_GET['q'] ?? '');

    if ($q !== '') {
        $like = "%$q%";
        $stmt = mysqli_prepare($conn,
            "SELECT c.competency_id, c.title AS competency_title, c.display_order,
                    m.module_id, m.title AS module_title,
                    (SELECT COUNT(*) FROM assessments a WHERE a.competency_id = c.competency_id) AS assessment_count,
                    (SELECT a.assessment_id FROM assessments a WHERE a.competency_id = c.competency_id LIMIT 1) AS assessment_id
             FROM competencies c
             JOIN modules m ON c.module_id = m.module_id
             WHERE m.title LIKE ? OR c.title LIKE ?
             ORDER BY m.title ASC, c.display_order ASC"
        );
        mysqli_stmt_bind_param($stmt, "ss", $like, $like);
        mysqli_stmt_execute($stmt);
        $picker_rows = mysqli_stmt_get_result($stmt)->fetch_all(MYSQLI_ASSOC);
        mysqli_stmt_close($stmt);
    } else {
        $picker_rows = mysqli_query($conn,
            "SELECT c.competency_id, c.title AS competency_title, c.display_order,
                    m.module_id, m.title AS module_title,
                    (SELECT COUNT(*) FROM assessments a WHERE a.competency_id = c.competency_id) AS assessment_count,
                    (SELECT a.assessment_id FROM assessments a WHERE a.competency_id = c.competency_id LIMIT 1) AS assessment_id
             FROM competencies c
             JOIN modules m ON c.module_id = m.module_id
             ORDER BY m.title ASC, c.display_order ASC"
        )->fetch_all(MYSQLI_ASSOC);
    }

    // Group flat rows by course, so facilitators scan one course at a time
    // instead of one long mixed-course table (mirrors courses.php / manage_lessons.php).
    $picker_courses = [];
    foreach ($picker_rows as $row) {
        $mid = $row['module_id'];
        if (!isset($picker_courses[$mid])) {
            $picker_courses[$mid] = [
                'title' => $row['module_title'],
                'competencies' => [],
            ];
        }
        $picker_courses[$mid]['competencies'][] = $row;
    }
    ?>
    <!DOCTYPE html>
    <html lang="en">
    <head>
        <meta charset="UTF-8">
        <title>Quiz Management - DigiSkil</title>
        <link rel="stylesheet" href="../assets/css/style.css">
        <link rel="stylesheet" href="../assets/css/admin.css?v=course-question-list-20260928">
    </head>
    <body>
    <?php include '_sidebar.php'; ?>
        <h1>Quiz Management</h1>
        <p class="welcome-text">Pick a course below, then a skill inside it, to manage its mastery assessment.</p>

        <div class="dashboard-panel" style="margin-bottom:24px;">
            <form method="GET" action="manage_quizzes.php" style="display:flex; gap:12px; align-items:center; flex-wrap:wrap;">
                <input type="text" name="q" class="panel-search-input" style="max-width:320px;"
                       placeholder="Search by course or skill name"
                       value="<?php echo htmlspecialchars($q); ?>">
                <button type="submit" class="btn-secondary" style="margin:0;">Search</button>
                <?php if ($q !== ''): ?>
                    <a href="manage_quizzes.php" class="cancel-link">Clear</a>
                <?php endif; ?>
            </form>
        </div>

        <?php if (count($picker_courses) === 0): ?>
            <div class="dashboard-panel">
                <?php if ($q !== ''): ?>
                    <p class="empty-note">No courses or skills match "<?php echo htmlspecialchars($q); ?>".</p>
                <?php else: ?>
                    <p class="empty-note">
                        No competencies exist yet. Go to
                        <a href="courses.php">All Courses</a>,
                        create a course, then add competencies to it before adding assessments.
                    </p>
                <?php endif; ?>
            </div>
        <?php else: ?>
            <?php foreach ($picker_courses as $mid => $course):
                $course_missing = 0;
                foreach ($course['competencies'] as $c) {
                    if ((int) $c['assessment_count'] === 0) $course_missing++;
                }
            ?>
            <div class="dashboard-panel" style="margin-bottom:20px;">
                <h2 style="display:flex; align-items:center; justify-content:space-between;">
                    <span><?php echo htmlspecialchars($course['title']); ?></span>
                    <?php if ($course_missing > 0): ?>
                        <span class="badge badge-warning"><?php echo $course_missing; ?> skill<?php echo $course_missing === 1 ? '' : 's'; ?> without a quiz</span>
                    <?php else: ?>
                        <span class="badge badge-published">All skills have a quiz</span>
                    <?php endif; ?>
                </h2>
                <table class="admin-table">
                    <thead>
                        <tr>
                            <th>Skill</th>
                            <th>Assessments</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($course['competencies'] as $row): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($row['competency_title']); ?></td>
                            <td>
                                <?php if ((int) $row['assessment_count'] === 0): ?>
                                    <span class="badge badge-warning">0</span>
                                <?php else: ?>
                                    <?php echo (int) $row['assessment_count']; ?>
                                <?php endif; ?>
                            </td>
                            <td class="action-links">
                                <a href="manage_quizzes.php?competency_id=<?php echo $row['competency_id']; ?>">Manage Assessment</a>
                                <?php if ((int) $row['assessment_count'] > 0): ?>
                                    <a href="manage_quizzes.php?delete_assessment=1&id=<?php echo $row['assessment_id']; ?>&competency_id=<?php echo $row['competency_id']; ?>"
                                       class="delete-link"
                                       onclick="return confirm('Delete this quiz and all its questions? This cannot be undone.');">Delete</a>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php endforeach; ?>
        <?php endif; ?>
    <?php include '_footer.php'; ?>
    </body>
    </html>
    <?php
    exit();
}

$competency_id = (int) ($_GET['competency_id'] ?? $_POST['competency_id']);

// Fetch parent competency + course for breadcrumb
$comp_result = mysqli_query($conn,
    "SELECT c.*, m.module_id, m.title AS module_title
     FROM competencies c
     JOIN modules m ON c.module_id = m.module_id
     WHERE c.competency_id = $competency_id"
);
$competency = mysqli_fetch_assoc($comp_result);

if (!$competency) {
    redirect_to('manage_quizzes.php');
}

$errors = [];
$success_msg = '';
$gift_text = '';
$gift_report = null;   // summary of the last GIFT import, shown under the form

// ============================================================
// RULE: a skill needs at least one lesson before it can have a quiz.
// A quiz must test something the learner has been taught. This is
// enforced here on the server, so it also holds for direct links.
// ============================================================
$lesson_count = (int) mysqli_fetch_assoc(mysqli_query($conn,
    "SELECT COUNT(*) AS total FROM lessons WHERE competency_id = $competency_id"))['total'];
$quiz_locked = ($lesson_count === 0);
if ($quiz_locked && $_SERVER['REQUEST_METHOD'] === 'POST'
    && in_array($_POST['action'] ?? '', ['create_assessment', 'add_question', 'import_gift'], true)) {
    $errors[] = "This skill has no lessons yet. Add at least one lesson first, then you can create the quiz or import questions.";
    $_POST['action'] = ''; // stop the handlers below from running
}
$log_module_id = (int) $competency['module_id'];

// ============================================================
// HANDLE CREATE ASSESSMENT (one per competency, quiz-type)
// ============================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'create_assessment') {
    $title          = clean_input($_POST['title']);
    $passing_score  = (int) $_POST['passing_score'];
    $max_attempts   = (int) $_POST['max_attempts'];
    $instructions   = clean_input($_POST['instructions']);
    $range_error = null;
    if ($passing_score < 1 || $passing_score > 100) $range_error = "Passing score must be a whole number from 1 to 100.";
    elseif ($max_attempts < 0 || $max_attempts > 50) $range_error = "Max attempts must be 0 (unlimited) or a whole number from 1 to 50.";

    if (empty($title)) {
        $errors[] = "Assessment title is required.";
    } elseif ($range_error) {
        $errors[] = $range_error;
    } else {
        $stmt = mysqli_prepare($conn,
            "INSERT INTO assessments (competency_id, title, assessment_type, passing_score, max_attempts, instructions)
             VALUES (?, ?, 'quiz', ?, ?, ?)"
        );
        mysqli_stmt_bind_param($stmt, "isiis", $competency_id, $title, $passing_score, $max_attempts, $instructions);
        if (mysqli_stmt_execute($stmt)) {
            $success_msg = "Assessment created. Now add questions below.";
        } else {
            $errors[] = "Failed to create assessment.";
        }
        mysqli_stmt_close($stmt);
    }
}

// ============================================================
// HANDLE UPDATE ASSESSMENT SETTINGS
// ============================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'update_assessment') {
    $assessment_id = (int) $_POST['assessment_id'];
    $title         = clean_input($_POST['title']);
    $passing_score = (int) $_POST['passing_score'];
    $max_attempts  = (int) $_POST['max_attempts'];
    $instructions  = clean_input($_POST['instructions']);
    $range_error = null;
    if ($passing_score < 1 || $passing_score > 100) $range_error = "Passing score must be a whole number from 1 to 100.";
    elseif ($max_attempts < 0 || $max_attempts > 50) $range_error = "Max attempts must be 0 (unlimited) or a whole number from 1 to 50.";

    if ($range_error) {
        $errors[] = $range_error;
    } else {
    $stmt = mysqli_prepare($conn,
        "UPDATE assessments SET title = ?, passing_score = ?, max_attempts = ?, instructions = ? WHERE assessment_id = ?"
    );
    mysqli_stmt_bind_param($stmt, "siisi", $title, $passing_score, $max_attempts, $instructions, $assessment_id);
    mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);
    log_course_change($conn, $log_module_id, 'edited', 'quiz', $title, 'Quiz settings for skill "' . $competency['title'] . '" (passing ' . $passing_score . '%, attempts ' . $max_attempts . ')');
    $success_msg = "Assessment settings updated.";
    }
}

// ============================================================
// HANDLE ADD QUESTION (with options)
// ============================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'add_question') {
    $assessment_id = (int) $_POST['assessment_id'];
    $question_text = clean_input($_POST['question_text']);
    $question_type = clean_input($_POST['question_type']);
    $options       = $_POST['option_text'] ?? [];
    $correct_index = (int) ($_POST['correct_option'] ?? -1);

    if (empty($question_text)) {
        $errors[] = "Question text is required.";
    } elseif (count(array_filter($options)) < 2) {
        $errors[] = "Please provide at least 2 answer options.";
    } elseif ($correct_index < 0 || empty($options[$correct_index])) {
        $errors[] = "Please mark which option is correct.";
    } else {
        $order_result = mysqli_query($conn, "SELECT COUNT(*) AS total FROM assessment_questions WHERE assessment_id = $assessment_id");
        $next_order = mysqli_fetch_assoc($order_result)['total'] + 1;

        $stmt = mysqli_prepare($conn,
            "INSERT INTO assessment_questions (assessment_id, question_text, question_type, display_order)
             VALUES (?, ?, ?, ?)"
        );
        mysqli_stmt_bind_param($stmt, "issi", $assessment_id, $question_text, $question_type, $next_order);
        mysqli_stmt_execute($stmt);
        $question_id = mysqli_insert_id($conn);
        mysqli_stmt_close($stmt);

        foreach ($options as $i => $opt_text) {
            $opt_text = clean_input($opt_text);
            if (empty($opt_text)) continue;
            $is_correct = ($i == $correct_index) ? 1 : 0;

            $opt_stmt = mysqli_prepare($conn,
                "INSERT INTO question_options (question_id, option_text, is_correct) VALUES (?, ?, ?)"
            );
            mysqli_stmt_bind_param($opt_stmt, "isi", $question_id, $opt_text, $is_correct);
            mysqli_stmt_execute($opt_stmt);
            mysqli_stmt_close($opt_stmt);
        }
        log_course_change($conn, $log_module_id, 'added', 'question', $question_text, 'Quiz for skill "' . $competency['title'] . '"');
        $success_msg = "Question added successfully.";
    }
}

// ============================================================
// HANDLE GIFT IMPORT (upload a .gift / .txt file, or paste GIFT text)
// Valid questions are saved in one transaction. Questions the quiz
// engine can't grade (short answer, matching, numerical, essay,
// multiple-correct, partial credit, 5+ options) are listed, not saved.
// ============================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'import_gift') {
    $assessment_id = (int) ($_POST['assessment_id'] ?? 0);
    $raw = '';

    if (isset($_FILES['gift_file']) && $_FILES['gift_file']['error'] !== UPLOAD_ERR_NO_FILE) {
        $f = $_FILES['gift_file'];
        $ext = strtolower(pathinfo($f['name'], PATHINFO_EXTENSION));
        if ($f['error'] !== UPLOAD_ERR_OK) {
            $errors[] = 'The file could not be uploaded. Please try again.';
        } elseif (!in_array($ext, ['gift', 'txt', 'docx'], true)) {
            $errors[] = 'Please upload a .docx, .gift or .txt file.';
        } elseif ($f['size'] > ($ext === 'docx' ? 2 * 1024 * 1024 : 512 * 1024)) {
            $errors[] = 'That file is too large (' . ($ext === 'docx' ? '2 MB' : '512 KB') . ' max).';
        } elseif ($ext === 'docx') {
            // Word document: pull out the text, then it goes through the same GIFT parser as a .txt file.
            $docx = gift_docx_to_text($f['tmp_name']);
            if ($docx['error'] !== null) {
                $errors[] = $docx['error'];
            } else {
                $raw = $docx['text'];
            }
        } else {
            $raw = (string) file_get_contents($f['tmp_name']);
        }
    } else {
        $raw = (string) ($_POST['gift_text'] ?? '');
    }

    if (empty($errors) && trim($raw) === '') {
        $errors[] = 'Upload a GIFT file or paste GIFT text first.';
    }

    if (empty($errors)) {
        if (!mb_check_encoding($raw, 'UTF-8')) {
            $raw = mb_convert_encoding($raw, 'UTF-8', 'Windows-1252');   // GIFT files are meant to be UTF-8; Notepad "ANSI" is the usual culprit
        }
        $gift_text = $raw;
        $parsed = gift_parse($raw);

        $own = mysqli_prepare($conn, 'SELECT assessment_id FROM assessments WHERE assessment_id = ? AND competency_id = ?');
        mysqli_stmt_bind_param($own, 'ii', $assessment_id, $competency_id);
        mysqli_stmt_execute($own);
        $belongs = mysqli_stmt_get_result($own)->num_rows === 1;
        mysqli_stmt_close($own);

        if (!$belongs) {
            $errors[] = 'This assessment does not belong to the selected competency.';
        } elseif (count($parsed['questions']) === 0) {
            $gift_report = ['imported' => 0, 'skipped' => $parsed['skipped']];
            $errors[] = 'No importable questions were found.';
        } else {
            $c = mysqli_query($conn, "SELECT COUNT(*) AS total FROM assessment_questions WHERE assessment_id = $assessment_id");
            $next_order = (int) mysqli_fetch_assoc($c)['total'] + 1;

            $qs = mysqli_prepare($conn, 'INSERT INTO assessment_questions (assessment_id, question_text, question_type, display_order) VALUES (?, ?, ?, ?)');
            $os = mysqli_prepare($conn, 'INSERT INTO question_options (question_id, option_text, is_correct) VALUES (?, ?, ?)');
            $saved = $qs && $os && mysqli_begin_transaction($conn);

            if ($saved) {
                foreach ($parsed['questions'] as $q) {
                    $qt = clean_input($q['question_text']);
                    $type = $q['question_type'];
                    mysqli_stmt_bind_param($qs, 'issi', $assessment_id, $qt, $type, $next_order);
                    if (!mysqli_stmt_execute($qs)) { $saved = false; break; }
                    $qid = mysqli_insert_id($conn);
                    foreach ($q['options'] as $o) {
                        $ot = clean_input(mb_substr($o['text'], 0, 250));
                        $ok = $o['correct'] ? 1 : 0;
                        mysqli_stmt_bind_param($os, 'isi', $qid, $ot, $ok);
                        if (!mysqli_stmt_execute($os)) { $saved = false; break 2; }
                    }
                    $next_order++;
                }
                if ($saved && mysqli_commit($conn)) {
                    $n = count($parsed['questions']);
                    $gift_report = ['imported' => $n, 'skipped' => $parsed['skipped']];
                    $success_msg = $n . ' question' . ($n === 1 ? '' : 's') . ' imported from GIFT.'
                                 . (count($parsed['skipped']) ? ' ' . count($parsed['skipped']) . ' skipped (see below).' : '');
                    log_course_change($conn, $log_module_id, 'imported', 'question', $n . ' questions (GIFT)',
                        'Quiz for skill "' . $competency['title'] . '"' . (count($parsed['skipped']) ? '; ' . count($parsed['skipped']) . ' unsupported skipped' : ''));
                    $gift_text = '';
                } else {
                    mysqli_rollback($conn);
                    $saved = false;
                }
            }
            if ($qs) mysqli_stmt_close($qs);
            if ($os) mysqli_stmt_close($os);
            if (!$saved) $errors[] = 'The import could not be saved. No questions were added; please try again.';
        }
    }
}

// ============================================================
// HANDLE DELETE ALL QUESTIONS IN THIS ASSESSMENT
// ============================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete_all_questions') {
    $delete_assessment_id = (int) ($_POST['assessment_id'] ?? 0);
    $owner_stmt = mysqli_prepare($conn,
        'SELECT assessment_id FROM assessments WHERE assessment_id = ? AND competency_id = ?'
    );
    if (!$owner_stmt) {
        $errors[] = 'Could not verify this assessment. No questions were deleted.';
    } else {
        mysqli_stmt_bind_param($owner_stmt, 'ii', $delete_assessment_id, $competency_id);
        mysqli_stmt_execute($owner_stmt);
        $owner_result = mysqli_stmt_get_result($owner_stmt);
        $owner_row = $owner_result ? mysqli_fetch_assoc($owner_result) : null;
        mysqli_stmt_close($owner_stmt);

        if (!$owner_row) {
            $errors[] = 'This assessment does not belong to the selected competency. No questions were deleted.';
        } else {
            $delete_options_stmt = mysqli_prepare($conn,
                'DELETE FROM question_options WHERE question_id IN (SELECT question_id FROM assessment_questions WHERE assessment_id = ?)'
            );
            $delete_questions_stmt = mysqli_prepare($conn,
                'DELETE FROM assessment_questions WHERE assessment_id = ?'
            );

            if (!$delete_options_stmt || !$delete_questions_stmt) {
                if ($delete_options_stmt) mysqli_stmt_close($delete_options_stmt);
                if ($delete_questions_stmt) mysqli_stmt_close($delete_questions_stmt);
                $errors[] = 'Could not prepare the delete operation. No questions were deleted.';
            } elseif (!mysqli_begin_transaction($conn)) {
                mysqli_stmt_close($delete_options_stmt);
                mysqli_stmt_close($delete_questions_stmt);
                $errors[] = 'Could not start the delete operation. No questions were deleted.';
            } else {
                mysqli_stmt_bind_param($delete_options_stmt, 'i', $delete_assessment_id);
                $options_deleted = mysqli_stmt_execute($delete_options_stmt);
                mysqli_stmt_bind_param($delete_questions_stmt, 'i', $delete_assessment_id);
                $questions_deleted = $options_deleted && mysqli_stmt_execute($delete_questions_stmt);

                if ($questions_deleted && mysqli_commit($conn)) {
                    $success_msg = 'All questions and answer choices were deleted from this assessment.';
                    log_course_change($conn, $log_module_id, 'removed', 'question', 'All questions', 'Cleared the quiz for skill "' . $competency['title'] . '"');
                } else {
                    mysqli_rollback($conn);
                    $errors[] = 'The questions could not be deleted. The operation was rolled back.';
                }
                mysqli_stmt_close($delete_options_stmt);
                mysqli_stmt_close($delete_questions_stmt);
            }
        }
    }
}

// ============================================================
// HANDLE DELETE QUESTION
// ============================================================
if (isset($_GET['delete_question']) && isset($_GET['id'])) {
    $question_id = (int) $_GET['id'];
    $qrow = mysqli_fetch_assoc(mysqli_query($conn, "SELECT question_text FROM assessment_questions WHERE question_id = $question_id"));
    if ($qrow) log_course_change($conn, $log_module_id, 'removed', 'question', $qrow['question_text'], 'From quiz for skill "' . $competency['title'] . '"');
    $stmt = mysqli_prepare($conn, "DELETE FROM assessment_questions WHERE question_id = ?");
    mysqli_stmt_bind_param($stmt, "i", $question_id);
    mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);
    redirect_to("manage_quizzes.php?competency_id=$competency_id");
}

// ============================================================
// HANDLE DELETE ENTIRE ASSESSMENT
// ============================================================
if (isset($_GET['delete_assessment']) && isset($_GET['id'])) {
    $assessment_id = (int) $_GET['id'];
    $arow = mysqli_fetch_assoc(mysqli_query($conn, "SELECT title FROM assessments WHERE assessment_id = $assessment_id"));
    if ($arow) log_course_change($conn, $log_module_id, 'removed', 'quiz', $arow['title'], 'Deleted quiz and all its questions (skill "' . $competency['title'] . '")');
    $stmt = mysqli_prepare($conn, "DELETE FROM assessments WHERE assessment_id = ?");
    mysqli_stmt_bind_param($stmt, "i", $assessment_id);
    mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);
    redirect_to("manage_quizzes.php?competency_id=$competency_id");
}

// A quiz is created automatically with defaults, so the facilitator can go straight
// to adding questions. Settings can still be changed under "Quiz settings".
$existing = mysqli_query($conn, "SELECT assessment_id FROM assessments WHERE competency_id = $competency_id LIMIT 1");
if (!$quiz_locked && $existing && mysqli_num_rows($existing) === 0) {
    $auto_title  = $competency['title'] . ' Quiz';
    $auto_pass   = 80;
    $auto_tries  = 3;
    $auto_instr  = 'Answer all questions. You need 80% to pass.';
    $auto_stmt = mysqli_prepare($conn,
        "INSERT INTO assessments (competency_id, title, assessment_type, passing_score, max_attempts, instructions)
         VALUES (?, ?, 'quiz', ?, ?, ?)"
    );
    mysqli_stmt_bind_param($auto_stmt, "isiis", $competency_id, $auto_title, $auto_pass, $auto_tries, $auto_instr);
    mysqli_stmt_execute($auto_stmt);
    mysqli_stmt_close($auto_stmt);
}

// Fetch the assessment for this competency (one per competency, by design)
$assessment_result = mysqli_query($conn, "SELECT * FROM assessments WHERE competency_id = $competency_id LIMIT 1");
$assessment = mysqli_fetch_assoc($assessment_result);

$questions = [];
if ($assessment) {
    $q_result = mysqli_query($conn,
        "SELECT * FROM assessment_questions WHERE assessment_id = {$assessment['assessment_id']} ORDER BY display_order ASC"
    );
    while ($q = mysqli_fetch_assoc($q_result)) {
        $opt_result = mysqli_query($conn, "SELECT * FROM question_options WHERE question_id = {$q['question_id']}");
        $q['options'] = mysqli_fetch_all($opt_result, MYSQLI_ASSOC);
        $questions[] = $q;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Quiz Management - <?php echo htmlspecialchars($competency['title']); ?> - DigiSkil</title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="../assets/css/admin.css?v=course-question-list-20260928">
</head>
<body>

<?php include '_sidebar.php'; ?>

    <?php
    // Back link: return to the Course Content tab (Lessons / Quizzes) the user came from, if any.
    require_once '../includes/content_origin.php';
    $origin = content_origin((int) $competency['module_id']);
    ?>
    <p class="breadcrumb">
        <?php if ($origin): ?>
            <a href="<?php echo htmlspecialchars($origin['url']); ?>">&larr; Back to <?php echo htmlspecialchars($origin['label']); ?></a>
            &middot; <a href="manage_competencies.php?module_id=<?php echo (int) $competency['module_id']; ?>"><?php echo htmlspecialchars($competency['module_title']); ?></a>
        <?php else: ?>
            <a href="manage_competencies.php?module_id=<?php echo (int) $competency['module_id']; ?>">&larr; <?php echo htmlspecialchars($competency['module_title']); ?></a>
        <?php endif; ?>
    </p>
    <h1 style="margin-top:4px;"><?php echo htmlspecialchars($competency['title']); ?></h1>

    <?php include '_builder_steps.php'; builder_header($conn, (int) $competency['module_id'], 3, $competency_id); ?>

    <?php if (!empty($errors)): ?>
        <div class="error-box">
            <ul><?php foreach ($errors as $e) echo "<li>$e</li>"; ?></ul>
        </div>
    <?php endif; ?>

    <?php if ($success_msg): ?>
        <div class="success-box"><?php echo $success_msg; ?></div>
    <?php endif; ?>

    <?php if ($quiz_locked): ?>
        <div class="dashboard-panel" style="margin-bottom:24px; border-left:4px solid #f59e0b;">
            <h2 style="margin-top:0;">Add a lesson first</h2>
            <p style="margin:0 0 10px;">This skill has no lessons yet. A quiz should test something learners have been taught, so add at least one lesson before creating a quiz or importing questions.</p>
            <p style="margin:0;"><a href="manage_lessons.php?competency_id=<?php echo (int) $competency_id; ?>">Go to lessons &rarr;</a></p>
        </div>
    <?php endif; ?>

    <?php if (!$assessment): ?>

        <?php if (!$quiz_locked): ?>
            <div class="error-box">Couldn't set up the quiz. Please reload the page.</div>
        <?php endif; ?>

    <?php else: ?>

        <!-- Assessment settings -->
        <details class="panel-toggle dashboard-panel" style="margin-bottom:24px;">
            <summary>Quiz settings</summary>
            <form method="POST" action="manage_quizzes.php?competency_id=<?php echo $competency_id; ?>" class="stacked-form">
                <input type="hidden" name="action" value="update_assessment">
                <input type="hidden" name="assessment_id" value="<?php echo $assessment['assessment_id']; ?>">

                <label>Title</label>
                <input type="text" name="title" required value="<?php echo htmlspecialchars($assessment['title']); ?>">

                <label>Passing Score (%)</label>
                <input type="number" min="1" max="100" step="1" name="passing_score" value="<?php echo $assessment['passing_score']; ?>" style="max-width:100px;">

                <label>Max Attempts <span style="font-weight:normal;color:#888;">(0 = unlimited)</span></label>
                <input type="number" min="0" max="50" step="1" name="max_attempts" value="<?php echo $assessment['max_attempts']; ?>" style="max-width:100px;">

                <label>Instructions for Learner</label>
                <textarea name="instructions" rows="3"><?php echo htmlspecialchars($assessment['instructions']); ?></textarea>

                <button type="submit">Save Settings</button>
            </form>
        </details>


        <?php if (!$quiz_locked): ?>
        <div class="dashboard-panel" style="margin-bottom:24px;">
            <h2>Import from GIFT</h2>
            <p class="welcome-text" style="margin-bottom:14px;">
                Add many questions at once from a file or pasted text.
                <a href="#gift-help" onclick="document.getElementById('gift-help').open=true;">See the format</a>
            </p>
            <form method="POST" enctype="multipart/form-data" action="manage_quizzes.php?competency_id=<?php echo $competency_id; ?>" class="stacked-form">
                <input type="hidden" name="action" value="import_gift">
                <input type="hidden" name="assessment_id" value="<?php echo (int) $assessment['assessment_id']; ?>">

                <label for="gift-file">Upload a file</label>
                <input type="file" id="gift-file" name="gift_file" accept=".docx,.gift,.txt,text/plain,application/vnd.openxmlformats-officedocument.wordprocessingml.document">
                <p class="field-hint">.docx, .gift or .txt</p>

                <label for="gift-text">Or paste your questions</label>
                <textarea id="gift-text" name="gift_text" rows="8"
                          placeholder="::Q1:: Which key copies selected text? {~Ctrl+V =Ctrl+C ~Ctrl+X}"><?php echo htmlspecialchars($gift_text, ENT_QUOTES, 'UTF-8'); ?></textarea>

                <button type="submit">Import Questions</button>
            </form>

            <?php if ($gift_report && count($gift_report['skipped']) > 0): ?>
                <div class="error-box" style="margin-top:16px;">
                    <strong>Skipped <?php echo count($gift_report['skipped']); ?> item<?php echo count($gift_report['skipped']) === 1 ? '' : 's'; ?>:</strong>
                    <ul>
                        <?php foreach ($gift_report['skipped'] as $sk): ?>
                            <li>#<?php echo (int) $sk['number']; ?> &ldquo;<?php echo htmlspecialchars($sk['preview']); ?>&rdquo; &mdash; <?php echo htmlspecialchars($sk['reason']); ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>

            <details id="gift-help" class="panel-toggle" style="margin-top:14px;">
                <summary>GIFT format cheat sheet</summary>
                <ul class="field-hint" style="margin:10px 0 0 18px;padding:0;">
                    <li>Works with multiple choice (one correct answer), true/false and missing-word questions.</li>
                    <li>Anything else is skipped and listed after the import, so nothing is lost silently.</li>
                    <li>Word files: put each answer on its own line and leave an empty line between questions. Only the text is read.</li>
                </ul>
<pre style="white-space:pre-wrap;font-size:13px;line-height:1.5;margin:10px 0 0;">// A comment line. Leave a blank line between questions.

// Multiple choice: = is the correct answer, ~ is a wrong one
::CPU:: What is the brain of the computer? {
=CPU
~Monitor
~Mouse
}

// True / False
::Mouse:: A mouse is an input device. {T}

// Missing word (the answers sit inside the sentence)
Files are saved with the {~.exe =.docx ~.mp3} extension in Word.

// To write a special character literally, put \ before it:  \= \~ \# \{ \}</pre>
            </details>
        </div>

        <!-- Add question -->
        <details class="panel-toggle dashboard-panel" style="margin-bottom:24px;" <?php echo count($questions) === 0 ? 'open' : ''; ?>>
            <summary>Add Question</summary>
            <form method="POST" action="manage_quizzes.php?competency_id=<?php echo $competency_id; ?>" class="stacked-form">
                <input type="hidden" name="action" value="add_question">
                <input type="hidden" name="assessment_id" value="<?php echo $assessment['assessment_id']; ?>">

                <label>Question Type</label>
                <select name="question_type">
                    <option value="multiple_choice">Multiple Choice</option>
                    <option value="true_false">True / False</option>
                </select>

                <label>Question Text</label>
                <textarea name="question_text" rows="2" required placeholder="e.g., Which icon do you click to attach a file in Gmail?"></textarea>

                <label>Answer Options <span style="font-weight:normal;color:#888;">(select the radio button next to the correct one)</span></label>
                <?php for ($i = 0; $i < 4; $i++): ?>
                    <div class="option-row">
                        <input type="radio" name="correct_option" value="<?php echo $i; ?>" <?php echo $i === 0 ? 'required' : ''; ?>>
                        <input type="text" name="option_text[]" placeholder="Option <?php echo $i + 1; ?><?php echo $i >= 2 ? ' (optional)' : ''; ?>">
                    </div>
                <?php endfor; ?>

                <button type="submit">Add Question</button>
            </form>
        </details>

        <?php endif; ?>

        <!-- Existing questions -->
        <div class="dashboard-panel">
            <div style="display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;margin-bottom:16px;">
                <h2 style="margin:0;">Questions (<?php echo count($questions); ?>)</h2>
                <?php if (count($questions) > 0): ?>
                    <form method="POST" action="manage_quizzes.php?competency_id=<?php echo (int) $competency_id; ?>" style="margin:0;"
                          onsubmit="return confirm('Delete all <?php echo count($questions); ?> questions and their answer choices from this assessment? This cannot be undone.');">
                        <input type="hidden" name="action" value="delete_all_questions">
                        <input type="hidden" name="assessment_id" value="<?php echo (int) $assessment['assessment_id']; ?>">
                        <button type="submit" style="background:#b91c1c;color:#fff;border:0;padding:9px 14px;border-radius:6px;cursor:pointer;">Delete All Questions</button>
                    </form>
                <?php endif; ?>
            </div>
            <?php if (count($questions) > 0): ?>
                <?php foreach ($questions as $i => $q): ?>
                    <div class="question-block">
                        <div class="question-header">
                            <div class="question-title">
                                <strong>Q<?php echo $i + 1; ?>.</strong>
                                <span><?php echo htmlspecialchars($q['question_text']); ?></span>
                            </div>
                            <a href="manage_quizzes.php?delete_question=1&id=<?php echo $q['question_id']; ?>&competency_id=<?php echo $competency_id; ?>"
                               class="question-delete"
                               onclick="return confirm('Delete this question?');">Delete</a>
                        </div>
                        <ul class="option-list">
                            <?php foreach ($q['options'] as $opt): ?>
                                <li class="<?php echo $opt['is_correct'] ? 'correct-option' : ''; ?>">
                                    <?php echo htmlspecialchars($opt['option_text']); ?>
                                    <?php if ($opt['is_correct']): ?> <span class="correct-tag">✓ correct</span><?php endif; ?>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php endforeach; ?>
            <?php else: ?>
                <p class="empty-note">No questions added yet. Add the first one above.</p>
            <?php endif; ?>
        </div>

    <?php endif; ?>

<?php include '_footer.php'; ?>
</body>
</html>