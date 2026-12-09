<?php
require_once '../includes/auth_check.php';
require_role('facilitator');
require_once '../includes/db_connect.php';
require_once '../includes/functions.php';
require_once '../includes/course_log.php';

// A module_id is required to know which course we're managing competencies for
if (!isset($_GET['module_id']) && !isset($_POST['module_id'])) {
    redirect_to('manage_modules.php');
}

$module_id = (int) ($_GET['module_id'] ?? $_POST['module_id']);

// Fetch the parent course so we can show its title and confirm it exists
$module_result = mysqli_query($conn, "SELECT * FROM modules WHERE module_id = $module_id");
$module = mysqli_fetch_assoc($module_result);

if (!$module) {
    redirect_to('manage_modules.php');
}

$errors = [];
$success_msg = '';

// ---------- HANDLE ADD NEW COMPETENCY ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'add') {
    $title       = clean_input($_POST['title']);
    $description = clean_input($_POST['description']);

    if (empty($title)) {
        $errors[] = "Competency title is required.";
    } else {
        $stmt = mysqli_prepare($conn,
            "INSERT INTO competencies (module_id, title, description) VALUES (?, ?, ?)"
        );
        mysqli_stmt_bind_param($stmt, "iss", $module_id, $title, $description);
        if (mysqli_stmt_execute($stmt)) {
            $success_msg = "Competency added successfully.";
            log_course_change($conn, $module_id, 'added', 'skill', $title);
        } else {
            $errors[] = "Failed to add competency.";
        }
        mysqli_stmt_close($stmt);
    }
}

// ---------- HANDLE ADD SEVERAL COMPETENCIES (one per line) ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'bulk_add') {
    $lines = preg_split('/\r\n|\r|\n/', (string) ($_POST['bulk_titles'] ?? ''));
    $added = 0;
    $stmt = mysqli_prepare($conn,
        "INSERT INTO competencies (module_id, title, description) VALUES (?, ?, '')"
    );
    foreach ($lines as $line) {
        $line = preg_replace('/^\s*(?:[-*\x{2022}]|\d+[.)])\s*/u', '', $line);
        $title = clean_input($line);
        if ($title === '') continue;
        mysqli_stmt_bind_param($stmt, "is", $module_id, $title);
        if (mysqli_stmt_execute($stmt)) $added++;
    }
    mysqli_stmt_close($stmt);
    if ($added > 0) {
        $success_msg = $added === 1 ? "1 competency added." : "$added competencies added.";
        log_course_change($conn, $module_id, 'added', 'skill', $added . ($added === 1 ? ' skill' : ' skills'), 'Added in bulk');
    } else {
        $errors[] = "Type at least one competency, one per line.";
    }
}

// ---------- HANDLE EDIT COMPETENCY ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'edit') {
    $competency_id = (int) $_POST['competency_id'];
    $title         = clean_input($_POST['title']);
    $description   = clean_input($_POST['description']);

    if (empty($title)) {
        $errors[] = "Competency title is required.";
    } else {
        $old_comp = mysqli_fetch_assoc(mysqli_query($conn, "SELECT title FROM competencies WHERE competency_id = $competency_id AND module_id = $module_id"));
        $stmt = mysqli_prepare($conn,
            "UPDATE competencies SET title = ?, description = ? WHERE competency_id = ?"
        );
        mysqli_stmt_bind_param($stmt, "ssi", $title, $description, $competency_id);
        if (mysqli_stmt_execute($stmt)) {
            $success_msg = "Competency updated successfully.";
            log_course_change($conn, $module_id, 'edited', 'skill', $title, ($old_comp && $old_comp['title'] !== $title) ? 'Renamed from "' . $old_comp['title'] . '"' : 'Details updated');
        } else {
            $errors[] = "Failed to update competency.";
        }
        mysqli_stmt_close($stmt);
    }
}

// ---------- HANDLE DELETE ----------
if (isset($_GET['delete']) && isset($_GET['id'])) {
    $competency_id = (int) $_GET['id'];
    $gone = mysqli_fetch_assoc(mysqli_query($conn, "SELECT title,
            (SELECT COUNT(*) FROM lessons l WHERE l.competency_id = competencies.competency_id) AS lessons
        FROM competencies WHERE competency_id = $competency_id AND module_id = $module_id"));
    if ($gone) log_course_change($conn, $module_id, 'removed', 'skill', $gone['title'], 'Also removed its ' . (int) $gone['lessons'] . ' lesson(s) and quiz');
    $stmt = mysqli_prepare($conn, "DELETE FROM competencies WHERE competency_id = ?");
    mysqli_stmt_bind_param($stmt, "i", $competency_id);
    mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);
    redirect_to("manage_competencies.php?module_id=$module_id");
}

// ---------- FETCH ALL COMPETENCIES FOR THIS MODULE ----------
$competencies = mysqli_query($conn,
    "SELECT c.*,
            (SELECT COUNT(*) FROM lessons l WHERE l.competency_id = c.competency_id) AS lesson_count,
            (SELECT COUNT(*) FROM assessments a WHERE a.competency_id = c.competency_id) AS assessment_count,
            (SELECT COUNT(*) FROM assessment_questions aq
             JOIN assessments a ON a.assessment_id = aq.assessment_id
             WHERE a.competency_id = c.competency_id) AS question_count
     FROM competencies c
     WHERE c.module_id = $module_id
     ORDER BY c.display_order ASC, c.competency_id ASC"
);

$edit_competency = null;
if (isset($_GET['edit'])) {
    $edit_id = (int) $_GET['edit'];
    $result = mysqli_query($conn, "SELECT * FROM competencies WHERE competency_id = $edit_id");
    $edit_competency = mysqli_fetch_assoc($result);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Competencies - <?php echo htmlspecialchars($module['title']); ?> - DigiSkil</title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="../assets/css/admin.css?v=course-builder-layout-20260928">
    <style>
        .cp-head { margin-bottom:calc(4px * var(--u, 1)); }
        .cp-head h1 { margin:calc(4px * var(--u, 1)) 0 0; }
        .cp-add { display: flex; gap:calc(10px * var(--u, 1)); align-items: center; flex-wrap: wrap; }
        .cp-add input[type="text"] { flex: 1; min-width:calc(240px * var(--u, 1)); padding:calc(11px * var(--u, 1)) calc(14px * var(--u, 1)); border:1px solid #cbd5e1;
            border-radius:calc(8px * var(--u, 1)); font: inherit; font-size:calc(15px * var(--f, 1)); box-sizing: border-box; }
        .cp-add input[type="text"]:focus, .cp-more textarea:focus { outline: none; border-color: #0284c7; box-shadow: 0 0 0 3px rgba(2,132,199,.15); }
        .cp-btn { padding:calc(11px * var(--u, 1)) calc(22px * var(--u, 1)); background: #0f172a; color: #fff; border: 0; border-radius:calc(8px * var(--u, 1)); font: inherit;
            font-size:calc(15px * var(--f, 1)); font-weight: 500; cursor: pointer; }
        .cp-btn:hover { background: #0284c7; }
        .cp-more { margin-top:calc(12px * var(--u, 1)); }
        .cp-more summary { cursor: pointer; color: #64748b; font-size:calc(14px * var(--f, 1)); list-style: none; width: fit-content; }
        .cp-more summary::-webkit-details-marker { display: none; }
        .cp-more summary:hover { color: #0284c7; }
        .cp-more textarea { width: 100%; margin-top:calc(10px * var(--u, 1)); padding:calc(11px * var(--u, 1)) calc(14px * var(--u, 1)); border:1px solid #cbd5e1; border-radius:calc(8px * var(--u, 1));
            font: inherit; font-size:calc(14.5px * var(--f, 1)); box-sizing: border-box; }
        .cp-more .cp-btn { margin-top:calc(10px * var(--u, 1)); }
        .cp-cancel { color: #64748b; font-size:calc(14px * var(--f, 1)); text-decoration: none; margin-left:calc(4px * var(--u, 1)); }
        .cp-list { list-style: none; margin: 0; padding: 0; }
        .cp-row { display: flex; align-items: center; gap:calc(16px * var(--u, 1)); padding:calc(14px * var(--u, 1)) calc(4px * var(--u, 1)); border-top:1px solid #f1f5f9; }
        .cp-row:first-child { border-top: 0; }
        .cp-num { width:calc(28px * var(--u, 1)); height:calc(28px * var(--u, 1)); border-radius: 50%; background: #f1f5f9; color: #475569; font-size:calc(13px * var(--f, 1));
            font-weight: 600; display: inline-flex; align-items: center; justify-content: center; flex: none; }
        .cp-title { flex: 1; min-width: 0; font-weight: 500; color: #0f172a; }
        .cp-title small { display: block; color: #94a3b8; font-weight: 400; font-size:calc(13px * var(--f, 1)); margin-top:2px;
            white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .cp-pill { display: inline-flex; align-items: center; gap:calc(6px * var(--u, 1)); padding:calc(6px * var(--u, 1)) calc(12px * var(--u, 1)); border-radius:999px; font-size:calc(13.5px * var(--f, 1));
            font-weight: 500; text-decoration: none; border:1px solid #e2e8f0; color: #334155; background: #fff; }
        .cp-pill:hover { border-color: #0284c7; color: #0284c7; }
        .cp-pill b { font-weight: 600; }
        .cp-pill.empty { background: #fffbeb; border-color: #fde68a; color: #92400e; }
        .cp-pill.ok b { color: #15803d; }
        .cp-icon { color: #94a3b8; padding:calc(6px * var(--u, 1)); border-radius:calc(6px * var(--u, 1)); text-decoration: none; }
        .cp-icon:hover { color: #0284c7; background: #f1f5f9; }
        .cp-icon.del:hover { color: #dc2626; background: #fef2f2; }
        .cp-empty { color: #94a3b8; text-align: center; padding:calc(28px * var(--u, 1)) 0 calc(8px * var(--u, 1)); margin: 0; }
        @media (max-width: 720px) { .cp-row { flex-wrap: wrap; } .cp-title { flex-basis: calc(100% - 50px); } }
    </style>
</head>
<body>

<?php include '_sidebar.php'; include '_builder_steps.php'; ?>

    <div class="cp-head">
        <p class="breadcrumb"><a href="courses.php">&larr; Courses</a></p>
        <h1><?php echo htmlspecialchars($module['title']); ?></h1>
    </div>

    <?php builder_header($conn, $module_id, 1); ?>

    <?php if (!empty($errors)): ?>
        <div class="error-box">
            <ul><?php foreach ($errors as $e) echo "<li>$e</li>"; ?></ul>
        </div>
    <?php endif; ?>

    <?php if ($success_msg): ?>
        <div class="success-box"><?php echo $success_msg; ?></div>
    <?php elseif (isset($_GET['setup'])): ?>
        <div class="success-box">Course created. Add its competencies below.</div>
    <?php endif; ?>

    <div class="dashboard-panel" style="margin-bottom:24px;">
        <form method="POST" action="manage_competencies.php">
            <input type="hidden" name="action" value="<?php echo $edit_competency ? 'edit' : 'add'; ?>">
            <input type="hidden" name="module_id" value="<?php echo $module_id; ?>">
            <?php if ($edit_competency): ?>
                <input type="hidden" name="competency_id" value="<?php echo $edit_competency['competency_id']; ?>">
            <?php endif; ?>

            <div class="cp-add">
                <input type="text" name="title" required <?php echo $edit_competency ? '' : 'autofocus'; ?>
                       placeholder="Competency, e.g. Can send an email with an attachment"
                       value="<?php echo $edit_competency ? htmlspecialchars($edit_competency['title']) : ''; ?>">
                <button type="submit" class="cp-btn"><?php echo $edit_competency ? 'Save' : 'Add'; ?></button>
                <?php if ($edit_competency): ?>
                    <a href="manage_competencies.php?module_id=<?php echo $module_id; ?>" class="cp-cancel">Cancel</a>
                <?php endif; ?>
            </div>

            <details class="cp-more" <?php echo ($edit_competency && trim((string) $edit_competency['description']) !== '') ? 'open' : ''; ?>>
                <summary>+ Description</summary>
                <textarea name="description" rows="2" placeholder="What the learner must be able to do"><?php echo $edit_competency ? htmlspecialchars($edit_competency['description']) : ''; ?></textarea>
            </details>
        </form>

        <?php if (!$edit_competency): ?>
        <details class="cp-more">
            <summary>+ Add several at once</summary>
            <form method="POST" action="manage_competencies.php">
                <input type="hidden" name="action" value="bulk_add">
                <input type="hidden" name="module_id" value="<?php echo $module_id; ?>">
                <textarea name="bulk_titles" rows="5" placeholder="One competency per line"></textarea>
                <button type="submit" class="cp-btn">Add all</button>
            </form>
        </details>
        <?php endif; ?>
    </div>

    <div class="dashboard-panel">
        <?php if (mysqli_num_rows($competencies) > 0): ?>
            <ul class="cp-list">
                <?php $n = 0; while ($comp = mysqli_fetch_assoc($competencies)): $n++;
                    $lc = (int) $comp['lesson_count'];
                    $qc = (int) $comp['question_count'];
                ?>
                <li class="cp-row">
                    <span class="cp-num"><?php echo $n; ?></span>
                    <div class="cp-title">
                        <?php echo htmlspecialchars($comp['title']); ?>
                        <?php if (trim((string) $comp['description']) !== ''): ?>
                            <small><?php echo htmlspecialchars($comp['description']); ?></small>
                        <?php endif; ?>
                    </div>
                    <a class="cp-pill <?php echo $lc > 0 ? 'ok' : 'empty'; ?>" href="manage_lessons.php?competency_id=<?php echo $comp['competency_id']; ?>">
                        Lessons <b><?php echo $lc; ?></b>
                    </a>
                    <a class="cp-pill <?php echo $qc > 0 ? 'ok' : 'empty'; ?>" href="manage_quizzes.php?competency_id=<?php echo $comp['competency_id']; ?>">
                        Quiz <b><?php echo $qc; ?></b>
                    </a>
                    <a class="cp-icon" title="Edit" href="manage_competencies.php?module_id=<?php echo $module_id; ?>&edit=<?php echo $comp['competency_id']; ?>">
                        <i class="fa-solid fa-pen"></i>
                    </a>
                    <a class="cp-icon del" title="Delete"
                       href="manage_competencies.php?module_id=<?php echo $module_id; ?>&delete=1&id=<?php echo $comp['competency_id']; ?>"
                       onclick="return confirm('Delete this competency? This will also delete its lessons and assessments.');">
                        <i class="fa-solid fa-trash"></i>
                    </a>
                </li>
                <?php endwhile; ?>
            </ul>
        <?php else: ?>
            <p class="cp-empty">No competencies yet.</p>
        <?php endif; ?>
    </div>

<?php include '_footer.php'; ?>
</body>
</html>