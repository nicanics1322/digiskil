<?php
require_once '../includes/auth_check.php';
require_role('facilitator');
require_once '../includes/db_connect.php';
require_once '../includes/functions.php';
require_once '../includes/course_image.php';
require_once '../includes/course_log.php';

$errors = [];
$success_msg = '';

// ---------- HANDLE ADD NEW COURSE ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'add') {
    $title       = clean_input($_POST['title']);
    $description = clean_input($_POST['description']);
    $level       = clean_input($_POST['difficulty_level']);
    $image_url   = clean_input($_POST['image_url'] ?? '');
    // One image source only: an uploaded file OR an image URL, never both (enforced here, not just in JS).
    $source_error = course_image_source_error($_FILES['course_image'] ?? null, $image_url);
    if ($source_error) {
        $errors[] = $source_error;
        $upload = ['ok' => true, 'path' => null, 'error' => null, 'none' => true];   // nothing is uploaded
    } else {
        $upload = handle_course_image_upload($_FILES['course_image'] ?? null);
        if (!$upload['ok']) $errors[] = $upload['error'];
    }
    if ($upload['path']) $image_url = $upload['path'];

    if (empty($title)) {
        $errors[] = "Course title is required.";
    } elseif (!empty($errors)) {
        // image problem - nothing saved
    } else {
        $new_module_id = 0;
        $stmt = mysqli_prepare($conn,
            "INSERT INTO modules (title, description, image_url, difficulty_level, created_by, status)
             VALUES (?, ?, ?, ?, ?, 'draft')"
        );
        mysqli_stmt_bind_param($stmt, "ssssi", $title, $description, $image_url, $level, $_SESSION['user_id']);
        if (mysqli_stmt_execute($stmt)) {
            $new_module_id = (int) mysqli_insert_id($conn);
            log_course_change($conn, $new_module_id, 'added', 'course', $title, 'Created as draft');
        } else {
            $errors[] = "Failed to create course.";
            if ($upload['path']) delete_course_image($upload['path']);
        }
        mysqli_stmt_close($stmt);
        if ($new_module_id > 0) {
            redirect_to('manage_competencies.php?module_id=' . $new_module_id . '&setup=1');
        }
    }
}

// ---------- HANDLE EDIT COURSE ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'edit') {
    $module_id   = (int) $_POST['module_id'];
    $title       = clean_input($_POST['title']);
    $description = clean_input($_POST['description']);
    $level       = clean_input($_POST['difficulty_level']);
    $image_url   = clean_input($_POST['image_url'] ?? '');
    $old_row     = mysqli_fetch_assoc(mysqli_query($conn, "SELECT title, description, difficulty_level, image_url FROM modules WHERE module_id = $module_id"));
    $old_image   = $old_row['image_url'] ?? '';
    // One image source only: an uploaded file OR an image URL, never both (enforced here, not just in JS).
    $source_error = course_image_source_error($_FILES['course_image'] ?? null, $image_url);
    if ($source_error) {
        $errors[] = $source_error;
        $upload = ['ok' => true, 'path' => null, 'error' => null, 'none' => true];   // nothing is uploaded
    } else {
        $upload = handle_course_image_upload($_FILES['course_image'] ?? null);
        if (!$upload['ok']) $errors[] = $upload['error'];
    }
    if ($upload['path'])                         $image_url = $upload['path'];
    elseif (!empty($_POST['remove_image']))      $image_url = '';
    elseif ($image_url === '')                   $image_url = $old_image;   // field left blank: keep the current banner

    if (empty($title)) {
        $errors[] = "Course title is required.";
    } elseif (!empty($errors)) {
        // image problem - nothing saved
    } else {
        $stmt = mysqli_prepare($conn,
            "UPDATE modules SET title = ?, description = ?, image_url = ?, difficulty_level = ? WHERE module_id = ?"
        );
        mysqli_stmt_bind_param($stmt, "ssssi", $title, $description, $image_url, $level, $module_id);
        if (mysqli_stmt_execute($stmt)) {
            $success_msg = "Course updated successfully.";
            $changes = [];
            if ($old_row && $old_row['title'] !== $title) $changes[] = 'renamed from "' . $old_row['title'] . '"';
            if ($old_image !== $image_url) $changes[] = $image_url === '' ? 'banner image removed' : 'banner image changed';
            $prev_val = ''; $new_val = '';
            if ($old_row && (string) $old_row['description'] !== (string) $description) {
                $changes[] = 'description updated';
                $prev_val = mb_substr((string) $old_row['description'], 0, 300);
                $new_val  = mb_substr((string) $description, 0, 300);
            }
            if ($old_row && (string) $old_row['difficulty_level'] !== (string) $level) $changes[] = 'difficulty changed to ' . $level;
            log_course_change($conn, $module_id, 'edited', 'course', $title, $changes ? implode('; ', $changes) : 'Details saved (no changes)', $prev_val, $new_val);
            if ($old_image !== $image_url) delete_course_image($old_image);
        } else {
            $errors[] = "Failed to update course.";
        }
        mysqli_stmt_close($stmt);
    }
}

// If editing, fetch that course's current data to prefill the form
$edit_course = null;
if (isset($_GET['edit'])) {
    $edit_id = (int) $_GET['edit'];
    $result = mysqli_query($conn, "SELECT * FROM modules WHERE module_id = $edit_id");
    $edit_course = mysqli_fetch_assoc($result);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Training / Course Management - DigiSkil</title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="../assets/css/admin.css">
    <style>
        .image-source { border:1px solid #e2e8f0; border-radius:10px; padding:14px 16px; background:#fff; }
        .image-source-option { transition:opacity .15s; }
        .image-source-option.is-off { opacity:.45; }
        .image-source-title { display:block; font-weight:600; font-size:14px; margin-bottom:6px; color:#0f172a; }
        .image-source-or { display:flex; align-items:center; gap:10px; margin:14px 0; color:#64748b; font-size:12px; font-weight:700; letter-spacing:.08em; }
        .image-source-or::before, .image-source-or::after { content:""; flex:1; height:1px; background:#e2e8f0; }
        .image-source-clear { margin-left:8px; background:none; border:0; padding:0; color:#1264a3; cursor:pointer; font-size:13px; text-decoration:underline; }
        .image-source-error { color:#b91c1c; font-size:13px; font-weight:600; margin:10px 0 0; }
    </style>
</head>
<body>

<?php include '_sidebar.php'; ?>

    <p class="breadcrumb"><a href="courses.php">&larr; Courses</a></p>
    <h1 style="margin-top:4px;"><?php echo $edit_course ? 'Edit course' : 'New course'; ?></h1>

    <?php if (!empty($errors)): ?>
        <div class="error-box">
            <ul><?php foreach ($errors as $e) echo "<li>$e</li>"; ?></ul>
        </div>
    <?php endif; ?>

    <?php if ($success_msg): ?>
        <div class="success-box"><?php echo $success_msg; ?></div>
    <?php endif; ?>

    <div class="dashboard-panel">
        <h2>Course details</h2>
        <form method="POST" action="manage_modules.php" class="stacked-form" enctype="multipart/form-data" id="course-form">
            <input type="hidden" name="action" value="<?php echo $edit_course ? 'edit' : 'add'; ?>">
            <?php if ($edit_course): ?>
                <input type="hidden" name="module_id" value="<?php echo $edit_course['module_id']; ?>">
            <?php endif; ?>

            <label>Course Title</label>
            <input type="text" name="title" required
                   value="<?php echo $edit_course ? htmlspecialchars($edit_course['title']) : ''; ?>">

            <label>Description</label>
            <textarea name="description" rows="3"><?php echo $edit_course ? htmlspecialchars($edit_course['description']) : ''; ?></textarea>

            <label>Course Image</label>
            <?php $current_img = $edit_course ? course_image_src($edit_course['image_url'] ?? '') : ''; ?>
            <?php if ($current_img !== ''): ?>
                <div style="margin-bottom:10px;">
                    <img src="<?php echo htmlspecialchars($current_img); ?>" alt="Current course image"
                         style="max-width:260px;max-height:150px;border-radius:8px;border:1px solid #e2e8f0;display:block;">
                    <label style="display:inline-flex;gap:6px;align-items:center;font-weight:normal;margin-top:6px;">
                        <input type="checkbox" name="remove_image" value="1"> Remove image
                    </label>
                </div>
            <?php endif; ?>
            <div class="image-source" id="image-source">
                <div class="image-source-option" id="image-opt-upload">
                    <span class="image-source-title">Upload Image</span>
                    <input type="file" name="course_image" id="course_image_file" accept="image/jpeg,image/png,image/gif,image/webp">
                    <button type="button" class="image-source-clear" id="course_image_clear" hidden>Remove selected file</button>
                    <p class="field-hint">JPG, PNG, GIF or WebP, up to 2 MB.</p>
                </div>

                <div class="image-source-or" aria-hidden="true">OR</div>

                <div class="image-source-option" id="image-opt-url">
                    <label for="course_image_url" class="image-source-title" style="font-weight:600;">Use Image URL</label>
                    <input type="text" name="image_url" id="course_image_url" placeholder="https://example.com/course-banner.jpg"
                           value="<?php echo ($edit_course && preg_match('#^(?:https?:)?//#i', $edit_course['image_url'] ?? '')) ? htmlspecialchars($edit_course['image_url']) : ''; ?>">
                </div>

                <p class="field-hint" id="image-source-note" style="margin-bottom:0;">Use one or the other: a course has a single image. Leave both empty to <?php echo $edit_course ? 'keep the current image' : 'use a default banner'; ?>.</p>
                <p class="image-source-error" id="image-source-error" role="alert" hidden>Please choose only one image source: upload an image or provide an image URL.</p>
            </div>

            <label>Difficulty Level</label>
            <select name="difficulty_level">
                <?php
                $levels = ['basic', 'intermediate', 'advanced'];
                $current_level = $edit_course ? $edit_course['difficulty_level'] : 'basic';
                foreach ($levels as $lvl) {
                    $selected = $lvl === $current_level ? 'selected' : '';
                    echo "<option value=\"$lvl\" $selected>" . ucfirst($lvl) . "</option>";
                }
                ?>
            </select>

            <button type="submit"><?php echo $edit_course ? 'Save' : 'Create &amp; add competencies'; ?></button>
            <?php if ($edit_course): ?>
                <a href="manage_modules.php" class="cancel-link">Cancel</a>
            <?php endif; ?>
        </form>
    </div>

<script>
(function () {
    var form    = document.getElementById('course-form');
    var file    = document.getElementById('course_image_file');
    var url     = document.getElementById('course_image_url');
    var clear   = document.getElementById('course_image_clear');
    var note    = document.getElementById('image-source-note');
    var err     = document.getElementById('image-source-error');
    var optUp   = document.getElementById('image-opt-upload');
    var optUrl  = document.getElementById('image-opt-url');
    if (!form || !file || !url) return;
    var defaultNote = note.textContent;

    // Only one image source can be active: picking a file turns the URL off,
    // typing a URL turns the upload off.
    function sync() {
        var hasFile = file.files && file.files.length > 0;
        var hasUrl  = url.value.trim() !== '';
        url.disabled  = hasFile;
        file.disabled = !hasFile && hasUrl;
        clear.hidden  = !hasFile;
        optUrl.classList.toggle('is-off', hasFile);
        optUp.classList.toggle('is-off', !hasFile && hasUrl);
        if (hasFile)     note.textContent = 'The image URL is turned off while a file is selected. Remove the selected file to use a URL instead.';
        else if (hasUrl) note.textContent = 'Upload is turned off while an image URL is entered. Clear the URL to upload a file instead.';
        else             note.textContent = defaultNote;
        err.hidden = true;
    }

    file.addEventListener('change', sync);
    url.addEventListener('input', sync);
    clear.addEventListener('click', function () { file.value = ''; sync(); });

    // Safety net: never let both go through (the server enforces this too).
    form.addEventListener('submit', function (e) {
        var hasFile = file.files && file.files.length > 0;
        var hasUrl  = url.value.trim() !== '';
        if (hasFile && hasUrl) {
            e.preventDefault();
            err.hidden = false;
            if (err.scrollIntoView) err.scrollIntoView({ block: 'nearest' });
        }
    });

    sync();
})();
</script>

<?php include '_footer.php'; ?>
</body>
</html>