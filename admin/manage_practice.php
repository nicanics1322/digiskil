<?php
require_once '../includes/auth_check.php';
require_role('admin');
require_once '../includes/db_connect.php';
require_once '../includes/functions.php';
require_once '../includes/gift_parser.php';

// ============================================================
// LANDING PICKER moved to manage_assessments.php (shared with
// Quizzes, under the "Practice Questions" tab). Reached directly
// (e.g. an old bookmark, or the sidebar) with no lesson_id, this
// just forwards there.
// ============================================================
if (!isset($_GET['lesson_id']) && !isset($_POST['lesson_id'])) {
    redirect_to('manage_assessments.php?tab=practice');
}

$lesson_id = (int) ($_GET['lesson_id'] ?? $_POST['lesson_id']);

// Fetch parent lesson + competency + course, for breadcrumb
$lesson_result = mysqli_query($conn,
    "SELECT l.*, c.competency_id, c.title AS competency_title, m.title AS module_title
     FROM lessons l
     JOIN competencies c ON l.competency_id = c.competency_id
     JOIN modules m ON c.module_id = m.module_id
     WHERE l.lesson_id = $lesson_id"
);
$lesson = mysqli_fetch_assoc($lesson_result);

if (!$lesson) {
    redirect_to('manage_practice.php');
}

$errors = [];
$success_msg = '';
$gift_text = '';
$gift_report = null;

// ============================================================
// HANDLE ADD QUESTION (with options)
// ============================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'add_question') {
    $question_text = clean_input($_POST['question_text']);
    $question_type = in_array($_POST['question_type'] ?? '', ['multiple_choice', 'identification', 'arranging'], true)
        ? $_POST['question_type']
        : 'multiple_choice';

    // Fields for each type (only the relevant ones get validated/used below)
    $options        = $_POST['option_text'] ?? [];
    $correct_index  = (int) ($_POST['correct_option'] ?? -1);
    $correct_answer = clean_input($_POST['correct_answer'] ?? '');
    $arrange_items  = array_values(array_filter(array_map('trim', $_POST['arrange_item'] ?? [])));

    if (empty($question_text)) {
        $errors[] = "Question text is required.";
    } elseif ($question_type === 'multiple_choice') {
        if (count(array_filter($options)) < 2) {
            $errors[] = "Please provide at least 2 answer options.";
        } elseif ($correct_index < 0 || empty($options[$correct_index])) {
            $errors[] = "Please mark which option is correct.";
        }
    } elseif ($question_type === 'identification') {
        if (empty($correct_answer)) {
            $errors[] = "Please provide the correct answer for the identification question.";
        }
    } elseif ($question_type === 'arranging') {
        if (count($arrange_items) < 2) {
            $errors[] = "Please provide at least 2 items to arrange.";
        }
    }

    if (empty($errors)) {
        $order_result = mysqli_query($conn, "SELECT COUNT(*) AS total FROM practice_questions WHERE lesson_id = $lesson_id");
        $next_order = mysqli_fetch_assoc($order_result)['total'] + 1;

        $stmt = mysqli_prepare($conn,
            "INSERT INTO practice_questions (lesson_id, question_text, question_type, display_order) VALUES (?, ?, ?, ?)"
        );
        mysqli_stmt_bind_param($stmt, "issi", $lesson_id, $question_text, $question_type, $next_order);
        mysqli_stmt_execute($stmt);
        $practice_question_id = mysqli_insert_id($conn);
        mysqli_stmt_close($stmt);

        if ($question_type === 'multiple_choice') {
            foreach ($options as $i => $opt_text) {
                $opt_text = clean_input($opt_text);
                if (empty($opt_text)) continue;
                $is_correct = ($i == $correct_index) ? 1 : 0;

                $opt_stmt = mysqli_prepare($conn,
                    "INSERT INTO practice_question_options (practice_question_id, option_text, is_correct) VALUES (?, ?, ?)"
                );
                mysqli_stmt_bind_param($opt_stmt, "isi", $practice_question_id, $opt_text, $is_correct);
                mysqli_stmt_execute($opt_stmt);
                mysqli_stmt_close($opt_stmt);
            }
        } elseif ($question_type === 'identification') {
            $opt_stmt = mysqli_prepare($conn,
                "INSERT INTO practice_question_options (practice_question_id, option_text, is_correct) VALUES (?, ?, 1)"
            );
            mysqli_stmt_bind_param($opt_stmt, "is", $practice_question_id, $correct_answer);
            mysqli_stmt_execute($opt_stmt);
            mysqli_stmt_close($opt_stmt);
        } elseif ($question_type === 'arranging') {
            foreach ($arrange_items as $i => $item_text) {
                $item_text  = clean_input($item_text);
                $order_num  = $i + 1;
                $opt_stmt = mysqli_prepare($conn,
                    "INSERT INTO practice_question_options (practice_question_id, option_text, correct_order) VALUES (?, ?, ?)"
                );
                mysqli_stmt_bind_param($opt_stmt, "isi", $practice_question_id, $item_text, $order_num);
                mysqli_stmt_execute($opt_stmt);
                mysqli_stmt_close($opt_stmt);
            }
        }

        $success_msg = "Practice question added successfully.";
    }
}

// ============================================================
// HANDLE GIFT IMPORT (upload a .gift / .txt file, or paste GIFT text)
// Practice questions support multiple choice and true/false (saved as
// multiple choice). Anything else is skipped and listed, not saved.
// ============================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'import_gift') {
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
            $raw = mb_convert_encoding($raw, 'UTF-8', 'Windows-1252');
        }
        $gift_text = $raw;
        $parsed = gift_parse($raw);

        if (count($parsed['questions']) === 0) {
            $gift_report = ['imported' => 0, 'skipped' => $parsed['skipped']];
            $errors[] = 'No importable questions were found.';
        } else {
            $c = mysqli_query($conn, "SELECT COUNT(*) AS total FROM practice_questions WHERE lesson_id = $lesson_id");
            $next_order = (int) mysqli_fetch_assoc($c)['total'] + 1;

            $qs = mysqli_prepare($conn, "INSERT INTO practice_questions (lesson_id, question_text, question_type, display_order) VALUES (?, ?, 'multiple_choice', ?)");
            $os = mysqli_prepare($conn, 'INSERT INTO practice_question_options (practice_question_id, option_text, is_correct) VALUES (?, ?, ?)');
            $saved = $qs && $os && mysqli_begin_transaction($conn);

            if ($saved) {
                foreach ($parsed['questions'] as $q) {
                    $qt = clean_input($q['question_text']);
                    mysqli_stmt_bind_param($qs, 'isi', $lesson_id, $qt, $next_order);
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
                    $success_msg = $n . ' practice question' . ($n === 1 ? '' : 's') . ' imported from GIFT.'
                                 . (count($parsed['skipped']) ? ' ' . count($parsed['skipped']) . ' skipped (see below).' : '');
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
// HANDLE DELETE QUESTION
// ============================================================
if (isset($_GET['delete_question']) && isset($_GET['id'])) {
    $practice_question_id = (int) $_GET['id'];
    $stmt = mysqli_prepare($conn, "DELETE FROM practice_questions WHERE practice_question_id = ?");
    mysqli_stmt_bind_param($stmt, "i", $practice_question_id);
    mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);
    redirect_to("manage_practice.php?lesson_id=$lesson_id");
}

// Fetch existing practice questions + options for this lesson
$questions = [];
$q_result = mysqli_query($conn,
    "SELECT * FROM practice_questions WHERE lesson_id = $lesson_id ORDER BY display_order ASC"
);
while ($q = mysqli_fetch_assoc($q_result)) {
    $opt_result = mysqli_query($conn, "SELECT * FROM practice_question_options WHERE practice_question_id = {$q['practice_question_id']}");
    $q['options'] = mysqli_fetch_all($opt_result, MYSQLI_ASSOC);
    $questions[] = $q;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Practice Questions - <?php echo htmlspecialchars($lesson['title']); ?> - DigiSkil</title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="../assets/css/admin.css">
</head>
<body>

<?php include '_sidebar.php'; ?>

    <p class="breadcrumb">
        <a href="manage_modules.php">Training / Course Management</a> &raquo;
        <a href="manage_competencies.php?module_id=<?php echo $lesson['competency_id']; ?>"><?php echo htmlspecialchars($lesson['module_title']); ?></a> &raquo;
        <a href="manage_lessons.php?competency_id=<?php echo $lesson['competency_id']; ?>"><?php echo htmlspecialchars($lesson['competency_title']); ?></a> &raquo;
        <a href="manage_assessments.php?tab=practice">Practice Questions</a>
    </p>
    <h1><?php echo htmlspecialchars($lesson['title']); ?></h1>
    <p class="welcome-text">These are ungraded "Quick Check" questions shown right after this lesson's content, before the learner moves on. They don't affect mastery — only the assessment does.</p>

    <?php if (!empty($errors)): ?>
        <div class="error-box">
            <ul><?php foreach ($errors as $e) echo "<li>$e</li>"; ?></ul>
        </div>
    <?php endif; ?>

    <?php if ($success_msg): ?>
        <div class="success-box"><?php echo $success_msg; ?></div>
    <?php endif; ?>

    <!-- Add question -->
    <div class="dashboard-panel" style="margin-bottom:24px;">
        <h2>Add Practice Question</h2>
        <form method="POST" action="manage_practice.php?lesson_id=<?php echo $lesson_id; ?>" class="stacked-form" id="addQuestionForm">
            <input type="hidden" name="action" value="add_question">
            <input type="hidden" name="lesson_id" value="<?php echo $lesson_id; ?>">

            <label>Question Type</label>
            <select name="question_type" id="question_type" onchange="toggleQuestionTypeFields()">
                <option value="multiple_choice">Multiple Choice</option>
                <option value="identification">Identification (learner types the answer)</option>
                <option value="arranging">Arranging (learner drags items into order)</option>
            </select>

            <label>Question Text</label>
            <textarea name="question_text" rows="2" required placeholder="e.g., Which button should you select to properly shut down the computer?"></textarea>

            <!-- MULTIPLE CHOICE fields -->
            <div class="qtype-fields qtype-multiple_choice">
                <label>Answer Options <span style="font-weight:normal;color:#888;">(select the radio button next to the correct one)</span></label>
                <?php for ($i = 0; $i < 4; $i++): ?>
                    <div class="option-row">
                        <input type="radio" name="correct_option" value="<?php echo $i; ?>">
                        <input type="text" name="option_text[]" placeholder="Option <?php echo $i + 1; ?><?php echo $i >= 2 ? ' (optional)' : ''; ?>">
                    </div>
                <?php endfor; ?>
            </div>

            <!-- IDENTIFICATION fields -->
            <div class="qtype-fields qtype-identification" style="display:none;">
                <label>Correct Answer <span style="font-weight:normal;color:#888;">(learner types this in; matching ignores capitalization and extra spaces)</span></label>
                <input type="text" name="correct_answer" placeholder="e.g., Compose">
            </div>

            <!-- ARRANGING fields -->
            <div class="qtype-fields qtype-arranging" style="display:none;">
                <label>Items, in the Correct Order <span style="font-weight:normal;color:#888;">(top = step 1; the learner will see them shuffled and must drag them back into this order)</span></label>
                <div class="arrangeItemsContainer">
                    <div class="arrange-item-row">
                        <span class="arrange-item-num">1</span>
                        <input type="text" name="arrange_item[]" placeholder="First correct item/step">
                    </div>
                    <div class="arrange-item-row">
                        <span class="arrange-item-num">2</span>
                        <input type="text" name="arrange_item[]" placeholder="Second correct item/step">
                    </div>
                </div>
                <button type="button" class="add-arrange-item-btn" onclick="addArrangeItemRow(this)">+ Add Another Item</button>
            </div>

            <button type="submit">Add Practice Question</button>
        </form>
    </div>

    <!-- Import from GIFT -->
    <div class="dashboard-panel" style="margin-bottom:24px;">
        <h2>Import from GIFT</h2>
        <p class="welcome-text" style="margin-bottom:14px;">
            Upload a <code>.docx</code> (Word) / <code>.gift</code> / <code>.txt</code> file (saved as UTF-8) or paste it below.
            Supported: multiple choice with one correct answer, true/false, and missing-word.
            Anything else is skipped and listed so nothing is lost silently.
        </p>
        <form method="POST" enctype="multipart/form-data" action="manage_practice.php?lesson_id=<?php echo $lesson_id; ?>" class="stacked-form">
            <input type="hidden" name="action" value="import_gift">
            <input type="hidden" name="lesson_id" value="<?php echo $lesson_id; ?>">

            <label for="gift-file">GIFT file (.docx, .gift or .txt)</label>
            <input type="file" id="gift-file" name="gift_file" accept=".docx,.gift,.txt,text/plain,application/vnd.openxmlformats-officedocument.wordprocessingml.document">
                <p class="field-hint">Word tip: write each question in GIFT format, one line per answer option, with an empty line between questions. Only the text is read; formatting, images and numbering are ignored.</p>

            <label for="gift-text">&hellip;or paste GIFT text</label>
            <textarea id="gift-text" name="gift_text" rows="8"
                      placeholder="::Q1:: Which part shows what the computer is doing? {=Monitor ~Keyboard ~Mouse}&#10;&#10;A mouse is an input device. {T}"><?php echo htmlspecialchars($gift_text, ENT_QUOTES, 'UTF-8'); ?></textarea>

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
    </div>

    <!-- Existing questions -->
    <div class="dashboard-panel">
        <h2>Practice Questions for This Lesson (<?php echo count($questions); ?>)</h2>
        <?php if (count($questions) > 0): ?>
            <?php foreach ($questions as $i => $q): ?>
                <?php $qtype = $q['question_type'] ?? 'multiple_choice'; ?>
                <div class="question-block">
                    <div class="question-header">
                        <strong>Q<?php echo $i + 1; ?>.</strong> <?php echo htmlspecialchars($q['question_text']); ?>
                        <span class="badge badge-draft" style="margin-left:8px;">
                            <?php echo ucfirst(str_replace('_', ' ', $qtype)); ?>
                        </span>
                        <a href="manage_practice.php?delete_question=1&id=<?php echo $q['practice_question_id']; ?>&lesson_id=<?php echo $lesson_id; ?>"
                           class="delete-link" style="float:right;font-size:12px;"
                           onclick="return confirm('Delete this practice question?');">Delete</a>
                    </div>

                    <?php if ($qtype === 'identification'): ?>
                        <?php
                            $answer = '';
                            foreach ($q['options'] as $opt) {
                                if ((int) $opt['is_correct'] === 1) { $answer = $opt['option_text']; break; }
                            }
                        ?>
                        <p>Correct answer: <strong><?php echo htmlspecialchars($answer); ?></strong></p>

                    <?php elseif ($qtype === 'arranging'): ?>
                        <?php
                            $items = $q['options'];
                            usort($items, fn($a, $b) => (int) $a['correct_order'] <=> (int) $b['correct_order']);
                        ?>
                        <ol class="option-list">
                            <?php foreach ($items as $item): ?>
                                <li><?php echo htmlspecialchars($item['option_text']); ?></li>
                            <?php endforeach; ?>
                        </ol>

                    <?php else: ?>
                        <ul class="option-list">
                            <?php foreach ($q['options'] as $opt): ?>
                                <li class="<?php echo $opt['is_correct'] ? 'correct-option' : ''; ?>">
                                    <?php echo htmlspecialchars($opt['option_text']); ?>
                                    <?php if ($opt['is_correct']): ?> <span class="correct-tag">✓ correct</span><?php endif; ?>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        <?php else: ?>
            <p class="empty-note">No practice questions added yet. Add the first one above.</p>
        <?php endif; ?>
    </div>

<script>
    function toggleQuestionTypeFields() {
        var type = document.getElementById('question_type').value;
        document.querySelectorAll('.qtype-fields').forEach(function (el) {
            el.style.display = el.classList.contains('qtype-' + type) ? 'block' : 'none';
        });
    }
    toggleQuestionTypeFields();

    function addArrangeItemRow(buttonEl) {
        var container = buttonEl.closest('.qtype-arranging').querySelector('.arrangeItemsContainer');
        var rows = container.querySelectorAll('.arrange-item-row');
        var newRow = rows[0].cloneNode(true);
        newRow.querySelector('input').value = '';
        newRow.querySelector('.arrange-item-num').textContent = rows.length + 1;
        container.appendChild(newRow);
    }
</script>

<?php include '_footer.php'; ?>
</body>
</html>