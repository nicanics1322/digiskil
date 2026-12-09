<?php
require_once '../includes/auth_check.php';
require_role('admin');
require_once '../includes/db_connect.php';
require_once '../includes/course_log.php';
require_once '../includes/functions.php';

// Where uploaded files physically live, and the relative web path used in links.
define('MATERIALS_UPLOAD_DIR', __DIR__ . '/../uploads/materials/');
define('MATERIALS_WEB_PATH', '../uploads/materials/');
define('MATERIALS_ALLOWED_EXT', ['pdf', 'doc', 'docx', 'ppt', 'pptx', 'xls', 'xlsx', 'zip', 'png', 'jpg', 'jpeg', 'txt', 'mp4', 'webm']);
define('MATERIALS_MAX_BYTES', 10 * 1024 * 1024); // 10 MB

// Saves an uploaded file into the materials upload folder.
// Returns ['ok' => true, 'stored_name' => ..., 'original_name' => ...] or ['ok' => false, 'error' => ...].
function handle_material_upload($file) {
    if (!isset($file) || $file['error'] === UPLOAD_ERR_NO_FILE) {
        return ['ok' => false, 'error' => 'No file was selected.'];
    }
    if ($file['error'] !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'error' => 'File upload failed (error code ' . $file['error'] . ').'];
    }
    if ($file['size'] > MATERIALS_MAX_BYTES) {
        return ['ok' => false, 'error' => 'File is too large. Max size is 10 MB.'];
    }

    $original_name = $file['name'];
    $ext = strtolower(pathinfo($original_name, PATHINFO_EXTENSION));
    if (!in_array($ext, MATERIALS_ALLOWED_EXT, true)) {
        return ['ok' => false, 'error' => 'File type not allowed. Accepted: ' . implode(', ', MATERIALS_ALLOWED_EXT) . '.'];
    }

    if (!is_dir(MATERIALS_UPLOAD_DIR)) {
        mkdir(MATERIALS_UPLOAD_DIR, 0755, true);
    }

    $stored_name = 'mat_' . bin2hex(random_bytes(8)) . '.' . $ext;
    $dest = MATERIALS_UPLOAD_DIR . $stored_name;

    if (!move_uploaded_file($file['tmp_name'], $dest)) {
        return ['ok' => false, 'error' => 'Could not save the uploaded file to the server.'];
    }

    return ['ok' => true, 'stored_name' => $stored_name, 'original_name' => $original_name];
}

// Deletes a previously stored material file from disk, if it exists.
function delete_material_file($stored_name) {
    if (empty($stored_name)) {
        return;
    }
    $path = MATERIALS_UPLOAD_DIR . $stored_name;
    if (is_file($path)) {
        unlink($path);
    }
}

// ==================================================================
// AJAX: return one course's competencies + lessons as an HTML fragment
// (loaded into the "View Course" modal without a full page reload)
// ==================================================================
if (isset($_GET['ajax']) && $_GET['ajax'] === 'course_contents') {
    $ajax_module_id = (int) ($_GET['module_id'] ?? 0);

    $module_stmt = mysqli_prepare($conn, "SELECT module_id, title FROM modules WHERE module_id = ?");
    mysqli_stmt_bind_param($module_stmt, "i", $ajax_module_id);
    mysqli_stmt_execute($module_stmt);
    $ajax_module = mysqli_stmt_get_result($module_stmt)->fetch_assoc();
    mysqli_stmt_close($module_stmt);

    if (!$ajax_module) {
        http_response_code(404);
        echo '<p class="empty-note">Course not found.</p>';
        exit();
    }

    // One query for every competency + lesson in this course (LEFT JOIN keeps
    // competencies that have no lessons yet), grouped in PHP below.
    $rows_stmt = mysqli_prepare($conn,
        "SELECT c.competency_id, c.title AS competency_title,
                l.lesson_id, l.title AS lesson_title,
                (SELECT COUNT(*) FROM learning_materials lm WHERE lm.lesson_id = l.lesson_id) AS material_count
         FROM competencies c
         LEFT JOIN lessons l ON l.competency_id = c.competency_id
         WHERE c.module_id = ?
         ORDER BY c.display_order ASC, c.competency_id ASC, l.display_order ASC, l.lesson_id ASC"
    );
    mysqli_stmt_bind_param($rows_stmt, "i", $ajax_module_id);
    mysqli_stmt_execute($rows_stmt);
    $rows_result = mysqli_stmt_get_result($rows_stmt);

    $competencies = []; // competency_id => ['title' => ..., 'lessons' => [...]]
    while ($r = mysqli_fetch_assoc($rows_result)) {
        $cid = $r['competency_id'];
        if (!isset($competencies[$cid])) {
            $competencies[$cid] = ['title' => $r['competency_title'], 'lessons' => []];
        }
        if (!empty($r['lesson_id'])) {
            $competencies[$cid]['lessons'][] = [
                'lesson_id'      => $r['lesson_id'],
                'title'          => $r['lesson_title'],
                'material_count' => (int) $r['material_count'],
            ];
        }
    }
    mysqli_stmt_close($rows_stmt);
    ?>
    <div class="course-modal-title"><?php echo htmlspecialchars($ajax_module['title']); ?></div>

    <?php if (empty($competencies)): ?>
        <p class="empty-note">
            No competencies added yet for this course.
        </p>
    <?php else: ?>
        <div class="competency-accordion">
            <?php $comp_num = 1; foreach ($competencies as $cid => $comp): ?>
                <div class="accordion-item">
                    <button type="button" class="accordion-header" onclick="toggleAccordion(this)">
                        <span><strong>Competency <?php echo $comp_num; ?></strong> &mdash; <?php echo htmlspecialchars($comp['title']); ?></span>
                        <span class="accordion-meta">
                            <?php echo count($comp['lessons']); ?> lesson<?php echo count($comp['lessons']) === 1 ? '' : 's'; ?>
                            <i class="fa-solid fa-chevron-down"></i>
                        </span>
                    </button>
                    <div class="accordion-body">
                        <?php if (empty($comp['lessons'])): ?>
                            <p class="empty-note">No lessons added yet for this competency.</p>
                        <?php else: ?>
                            <ul class="lesson-list">
                                <?php foreach ($comp['lessons'] as $lesson): ?>
                                    <li class="lesson-list-item">
                                        <span class="lesson-name"><?php echo htmlspecialchars($lesson['title']); ?></span>
                                        <span class="lesson-material-count">
                                            <?php echo $lesson['material_count']; ?> Material<?php echo $lesson['material_count'] === 1 ? '' : 's'; ?>
                                        </span>
                                        <a href="learning_materials.php?lesson_id=<?php echo $lesson['lesson_id']; ?>" class="btn-manage-materials">Manage Materials</a>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        <?php endif; ?>
                        <a href="manage_lessons.php?competency_id=<?php echo $cid; ?>" class="btn-add-lesson">
                            <i class="fa-solid fa-plus"></i> Add Lesson
                        </a>
                    </div>
                </div>
            <?php $comp_num++; endforeach; ?>
        </div>
    <?php endif; ?>

    <div class="course-modal-actions">
        <a href="manage_competencies.php?module_id=<?php echo $ajax_module_id; ?>" class="btn-secondary">+ Add Competency</a>
        <button type="button" class="cancel-link" onclick="closeCourseModal()">Close</button>
    </div>
    <?php
    exit();
}

// ==================================================================
// PICKER: no lesson_id given -> show courses only (one row per course,
// not one row per lesson). Competencies/lessons are loaded into the
// "View Course" modal via AJAX above.
// ==================================================================
if (!isset($_GET['lesson_id']) && !isset($_POST['lesson_id'])) {
    $all_courses = mysqli_query($conn,
        "SELECT m.module_id, m.title AS module_title,
                (SELECT COUNT(*) FROM competencies c
                    WHERE c.module_id = m.module_id) AS competency_count,
                (SELECT COUNT(*) FROM lessons l
                    JOIN competencies c2 ON l.competency_id = c2.competency_id
                    WHERE c2.module_id = m.module_id) AS lesson_count
         FROM modules m
         ORDER BY m.display_order ASC, m.title ASC"
    );
    ?>
    <!DOCTYPE html>
    <html lang="en">
    <head>
        <meta charset="UTF-8">
        <title>Learning Materials - DigiSkil</title>
        <link rel="stylesheet" href="../assets/css/style.css">
        <link rel="stylesheet" href="../assets/css/admin.css">
        <style>
            /* Kept inline (not in admin.css) so this modal can't get stuck
               with a stale cached copy of the stylesheet. The competency
               list used to scroll in its own small box nested inside the
               modal — expanding a lower item could shift that inner
               scroll position and clip the row above it. Now the list
               grows naturally and the modal itself scrolls as one piece. */
            .competency-accordion {
                max-height: none !important;
                overflow: visible !important;
                padding-right: 0 !important;
            }
            .course-modal {
                max-height: calc(100vh - 80px) !important;
                overflow-y: auto !important;
            }
        </style>
    </head>
    <body>
    <?php include '_sidebar.php'; ?>
        <h1>Learning Materials</h1>
        <p class="welcome-text">Open a course below, then manage materials for the lessons inside it.</p>

        <div class="dashboard-panel">
            <?php if (mysqli_num_rows($all_courses) > 0): ?>
                <table class="admin-table">
                    <thead>
                        <tr>
                            <th>Course</th>
                            <th>Competencies</th>
                            <th>Lessons</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php while ($row = mysqli_fetch_assoc($all_courses)): ?>
                        <tr>
                            <td><strong><?php echo htmlspecialchars($row['module_title']); ?></strong></td>
                            <td><?php echo $row['competency_count']; ?></td>
                            <td><?php echo $row['lesson_count']; ?></td>
                            <td class="action-links">
                                <a href="#" onclick="openCourseModal(<?php echo (int) $row['module_id']; ?>); return false;">View Course</a>
                            </td>
                        </tr>
                        <?php endwhile; ?>
                    </tbody>
                </table>
            <?php else: ?>
                <p class="empty-note">
                    No courses exist yet. Go to
                    <a href="manage_modules.php">Training / Course Management</a>
                    and add a course before attaching materials to it.
                </p>
            <?php endif; ?>
        </div>

        <div id="courseModalOverlay" class="course-modal-overlay" onclick="if (event.target === this) closeCourseModal();">
            <div class="course-modal" role="dialog" aria-modal="true">
                <button type="button" class="course-modal-close" onclick="closeCourseModal()" aria-label="Close">&times;</button>
                <div id="courseModalBody" class="course-modal-body">
                    <p class="empty-note">Loading&hellip;</p>
                </div>
            </div>
        </div>

        <script>
            function openCourseModal(moduleId) {
                const overlay = document.getElementById('courseModalOverlay');
                const body = document.getElementById('courseModalBody');
                body.innerHTML = '<p class="empty-note">Loading&hellip;</p>';
                overlay.classList.add('active');
                document.body.style.overflow = 'hidden';

                fetch('learning_materials.php?ajax=course_contents&module_id=' + encodeURIComponent(moduleId))
                    .then(function (res) { return res.text(); })
                    .then(function (html) { body.innerHTML = html; })
                    .catch(function () {
                        body.innerHTML = '<p class="empty-note">Could not load this course. Please try again.</p>';
                    });
            }

            function closeCourseModal() {
                document.getElementById('courseModalOverlay').classList.remove('active');
                document.body.style.overflow = '';
            }

            function toggleAccordion(headerEl) {
                const item = headerEl.parentElement;
                const wasOpen = item.classList.contains('open');
                // Close any other open item first, so only one competency's
                // lesson list is ever expanded at a time.
                item.parentElement.querySelectorAll('.accordion-item.open').forEach(function (openItem) {
                    if (openItem !== item) openItem.classList.remove('open');
                });
                item.classList.toggle('open', !wasOpen);
                if (!wasOpen) {
                    item.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
                }
            }

            document.addEventListener('keydown', function (e) {
                if (e.key === 'Escape') closeCourseModal();
            });
        </script>
    <?php include '_footer.php'; ?>
    </body>
    </html>
    <?php
    exit();
}

$lesson_id = (int) ($_GET['lesson_id'] ?? $_POST['lesson_id']);

// Fetch the parent lesson + its competency + module, for breadcrumb and context
$lesson_result = mysqli_query($conn,
    "SELECT l.*, c.competency_id, c.title AS competency_title,
            m.module_id, m.title AS module_title
     FROM lessons l
     JOIN competencies c ON l.competency_id = c.competency_id
     JOIN modules m ON c.module_id = m.module_id
     WHERE l.lesson_id = $lesson_id"
);
$lesson = mysqli_fetch_assoc($lesson_result);

if (!$lesson) {
    redirect_to('learning_materials.php');
}

$errors = [];
$success_msg = '';

// ---------- HANDLE ADD NEW MATERIAL ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'add') {
    $title         = clean_input($_POST['title']);
    $description   = clean_input($_POST['description']);
    $material_type = $_POST['material_type'] === 'link' ? 'link' : 'file';
    $external_url  = clean_input($_POST['external_url'] ?? '');

    $file_path = null;
    $original_name = null;

    if (empty($title)) {
        $errors[] = "Material title is required.";
    }

    if ($material_type === 'link') {
        if (empty($external_url) || !filter_var($external_url, FILTER_VALIDATE_URL)) {
            $errors[] = "Please enter a valid URL for the link material.";
        }
    } else {
        $upload = handle_material_upload($_FILES['material_file'] ?? null);
        if (!$upload['ok']) {
            $errors[] = $upload['error'];
        } else {
            $file_path = $upload['stored_name'];
            $original_name = $upload['original_name'];
        }
    }

    if (empty($errors)) {
        $order_result = mysqli_query($conn, "SELECT COUNT(*) AS total FROM learning_materials WHERE lesson_id = $lesson_id");
        $next_order = mysqli_fetch_assoc($order_result)['total'] + 1;
        $uploaded_by = $_SESSION['user_id'];

        $stmt = mysqli_prepare($conn,
            "INSERT INTO learning_materials
                (lesson_id, title, description, material_type, file_path, original_filename, external_url, uploaded_by, display_order)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)"
        );
        mysqli_stmt_bind_param($stmt, "issssssii",
            $lesson_id, $title, $description, $material_type, $file_path, $original_name, $external_url, $uploaded_by, $next_order
        );
        if (mysqli_stmt_execute($stmt)) {
            $success_msg = "Material added successfully.";
            log_course_change($conn, course_log_module_of_lesson($conn, $lesson_id), 'added', 'material', $title, 'Learning material added to lesson.', '', $title, mysqli_insert_id($conn));
        } else {
            $errors[] = "Failed to add material.";
            if ($file_path) {
                delete_material_file($file_path);
            }
        }
        mysqli_stmt_close($stmt);
    }
}

// ---------- HANDLE ADD MULTIPLE STEPS (screenshot + instruction, one page, many at once) ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'add_steps') {
    $step_instructions = $_POST['step_instruction'] ?? [];
    $step_files        = $_FILES['step_image'] ?? null;
    $steps_added = 0;
    $step_errors = [];

    if (!$step_files || !isset($step_files['name']) || !is_array($step_files['name'])) {
        $errors[] = "No steps were submitted.";
    } else {
        $order_result = mysqli_query($conn, "SELECT COUNT(*) AS total FROM learning_materials WHERE lesson_id = $lesson_id");
        $next_order = mysqli_fetch_assoc($order_result)['total'] + 1;
        $uploaded_by = $_SESSION['user_id'];
        $row_count = count($step_files['name']);

        for ($i = 0; $i < $row_count; $i++) {
            // Skip a blank row (no screenshot chosen and no instruction typed)
            if ($step_files['error'][$i] === UPLOAD_ERR_NO_FILE && empty(trim($step_instructions[$i] ?? ''))) {
                continue;
            }

            $single_file = [
                'name'     => $step_files['name'][$i],
                'type'     => $step_files['type'][$i],
                'tmp_name' => $step_files['tmp_name'][$i],
                'error'    => $step_files['error'][$i],
                'size'     => $step_files['size'][$i],
            ];
            $upload = handle_material_upload($single_file);
            if (!$upload['ok']) {
                $step_errors[] = "Step " . ($i + 1) . ": " . $upload['error'];
                continue;
            }

            $description = clean_input($step_instructions[$i] ?? '');
            $title = 'Step ' . $next_order;

            $stmt = mysqli_prepare($conn,
                "INSERT INTO learning_materials
                    (lesson_id, title, description, material_type, file_path, original_filename, uploaded_by, display_order)
                 VALUES (?, ?, ?, 'file', ?, ?, ?, ?)"
            );
            mysqli_stmt_bind_param($stmt, "issssii",
                $lesson_id, $title, $description, $upload['stored_name'], $upload['original_name'], $uploaded_by, $next_order
            );
            if (mysqli_stmt_execute($stmt)) {
                $steps_added++;
                log_course_change($conn, course_log_module_of_lesson($conn, $lesson_id), 'added', 'material', $title, 'Step material added to lesson.', '', $title, mysqli_insert_id($conn));
                $next_order++;
            } else {
                $step_errors[] = "Step " . ($i + 1) . ": failed to save.";
                delete_material_file($upload['stored_name']);
            }
            mysqli_stmt_close($stmt);
        }

        if ($steps_added === 0 && empty($step_errors)) {
            $errors[] = "Please add at least one screenshot before saving.";
        }
    }

    if ($steps_added > 0) {
        $success_msg = "$steps_added step" . ($steps_added > 1 ? 's' : '') . " added successfully.";
    }
    if (!empty($step_errors)) {
        $errors = array_merge($errors, $step_errors);
    }
}

// ---------- HANDLE EDIT MATERIAL ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'edit') {
    $material_id   = (int) $_POST['material_id'];
    $title         = clean_input($_POST['title']);
    $description   = clean_input($_POST['description']);
    $material_type = $_POST['material_type'] === 'link' ? 'link' : 'file';
    $external_url  = clean_input($_POST['external_url'] ?? '');

    $existing_result = mysqli_query($conn, "SELECT * FROM learning_materials WHERE material_id = $material_id");
    $existing = mysqli_fetch_assoc($existing_result);

    if (!$existing) {
        $errors[] = "Material not found.";
    } elseif (empty($title)) {
        $errors[] = "Material title is required.";
    } else {
        $file_path = $existing['file_path'];
        $original_name = $existing['original_filename'];
        $old_file_to_delete = null;

        if ($material_type === 'link') {
            if (empty($external_url) || !filter_var($external_url, FILTER_VALIDATE_URL)) {
                $errors[] = "Please enter a valid URL for the link material.";
            } else {
                // Switching to link (or already a link) — drop any stored file.
                if ($existing['material_type'] === 'file' && $existing['file_path']) {
                    $old_file_to_delete = $existing['file_path'];
                }
                $file_path = null;
                $original_name = null;
            }
        } else {
            // File type: a new upload replaces the old file; otherwise keep the existing one.
            if (isset($_FILES['material_file']) && $_FILES['material_file']['error'] !== UPLOAD_ERR_NO_FILE) {
                $upload = handle_material_upload($_FILES['material_file']);
                if (!$upload['ok']) {
                    $errors[] = $upload['error'];
                } else {
                    if ($existing['file_path']) {
                        $old_file_to_delete = $existing['file_path'];
                    }
                    $file_path = $upload['stored_name'];
                    $original_name = $upload['original_name'];
                }
            } elseif (empty($existing['file_path'])) {
                $errors[] = "Please upload a file, since this material was previously a link.";
            }
            $external_url = '';
        }

        if (empty($errors)) {
            $stmt = mysqli_prepare($conn,
                "UPDATE learning_materials
                 SET title = ?, description = ?, material_type = ?, file_path = ?, original_filename = ?, external_url = ?
                 WHERE material_id = ?"
            );
            mysqli_stmt_bind_param($stmt, "ssssssi",
                $title, $description, $material_type, $file_path, $original_name, $external_url, $material_id
            );
            if (mysqli_stmt_execute($stmt)) {
                $success_msg = "Material updated successfully.";
                log_course_change($conn, course_log_module_of_lesson($conn, $lesson_id), 'edited', 'material', $title, 'Learning material updated.', '', $title, $material_id);
                if ($old_file_to_delete) {
                    delete_material_file($old_file_to_delete);
                }
            } else {
                $errors[] = "Failed to update material.";
            }
            mysqli_stmt_close($stmt);
        }
    }
}

// ---------- HANDLE DELETE ----------
if (isset($_GET['delete']) && isset($_GET['id'])) {
    $material_id = (int) $_GET['id'];
    $existing = mysqli_fetch_assoc(mysqli_query($conn, "SELECT file_path, title, lesson_id FROM learning_materials WHERE material_id = $material_id"));

    $stmt = mysqli_prepare($conn, "DELETE FROM learning_materials WHERE material_id = ?");
    mysqli_stmt_bind_param($stmt, "i", $material_id);
    mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    if ($existing) log_course_change($conn, course_log_module_of_lesson($conn, (int) $existing['lesson_id']), 'removed', 'material', $existing['title'] ?: 'Learning material', 'Learning material deleted.', $existing['title'], '', $material_id);
    if ($existing && !empty($existing['file_path'])) {
        delete_material_file($existing['file_path']);
    }
    redirect_to("learning_materials.php?lesson_id=$lesson_id");
}

// ---------- HANDLE REORDER (move up / move down) ----------
if (isset($_GET['move']) && isset($_GET['id'])) {
    $material_id = (int) $_GET['id'];
    $direction = $_GET['move'] === 'up' ? -1 : 1;

    $current = mysqli_fetch_assoc(mysqli_query($conn, "SELECT display_order FROM learning_materials WHERE material_id = $material_id"));
    if ($current) {
        $current_order = $current['display_order'];
        $target_order = $current_order + $direction;

        $swap_stmt = mysqli_prepare($conn,
            "SELECT material_id FROM learning_materials WHERE lesson_id = ? AND display_order = ?"
        );
        mysqli_stmt_bind_param($swap_stmt, "ii", $lesson_id, $target_order);
        mysqli_stmt_execute($swap_stmt);
        $swap_result = mysqli_stmt_get_result($swap_stmt);
        $swap_row = mysqli_fetch_assoc($swap_result);
        mysqli_stmt_close($swap_stmt);

        if ($swap_row) {
            $swap_id = $swap_row['material_id'];
            mysqli_query($conn, "UPDATE learning_materials SET display_order = $target_order WHERE material_id = $material_id");
            mysqli_query($conn, "UPDATE learning_materials SET display_order = $current_order WHERE material_id = $swap_id");
        }
    }
    redirect_to("learning_materials.php?lesson_id=$lesson_id");
}

// ---------- FETCH ALL MATERIALS FOR THIS LESSON ----------
$materials = mysqli_query($conn,
    "SELECT * FROM learning_materials WHERE lesson_id = $lesson_id ORDER BY display_order ASC, material_id ASC"
);
$material_count = mysqli_num_rows($materials);

// If editing, prefill the form
$edit_material = null;
if (isset($_GET['edit'])) {
    $edit_id = (int) $_GET['edit'];
    $result = mysqli_query($conn, "SELECT * FROM learning_materials WHERE material_id = $edit_id");
    $edit_material = mysqli_fetch_assoc($result);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Materials - <?php echo htmlspecialchars($lesson['title']); ?> - DigiSkil</title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="../assets/css/admin.css">
</head>
<body>

<?php include '_sidebar.php'; ?>

    <p class="breadcrumb">
        <a href="manage_modules.php">Training / Course Management</a> &raquo;
        <a href="manage_competencies.php?module_id=<?php echo $lesson['module_id']; ?>"><?php echo htmlspecialchars($lesson['module_title']); ?></a> &raquo;
        <a href="manage_lessons.php?competency_id=<?php echo $lesson['competency_id']; ?>"><?php echo htmlspecialchars($lesson['competency_title']); ?></a> &raquo;
        Materials
    </p>
    <h1><?php echo htmlspecialchars($lesson['title']); ?></h1>
    <p class="welcome-text">Attach supplementary handouts, references, or downloads for learners going through this lesson.</p>

    <?php if (!empty($errors)): ?>
        <div class="error-box">
            <ul><?php foreach ($errors as $e) echo "<li>$e</li>"; ?></ul>
        </div>
    <?php endif; ?>

    <?php if ($success_msg): ?>
        <div class="success-box"><?php echo $success_msg; ?></div>
    <?php endif; ?>

    <div class="dashboard-panel" style="margin-bottom:24px;">
        <h2>Add Step-by-Step Screenshots</h2>
        <p class="welcome-text">Add this lesson's steps in order — a screenshot plus the instruction for that step. Add as many steps as you need, then save them all at once.</p>
        <form method="POST" action="learning_materials.php" enctype="multipart/form-data" class="stacked-form" id="stepsForm">
            <input type="hidden" name="action" value="add_steps">
            <input type="hidden" name="lesson_id" value="<?php echo $lesson_id; ?>">

            <div id="stepsContainer">
                <div class="step-row">
                    <div class="step-row-head">
                        <span class="step-row-num">Step 1</span>
                    </div>
                    <label>Screenshot</label>
                    <input type="file" name="step_image[]" accept="image/png,image/jpeg">
                    <label>Instruction / Description</label>
                    <textarea name="step_instruction[]" rows="2" placeholder="e.g., Go to gmail.com and click Create account."></textarea>
                </div>
            </div>

            <button type="button" class="btn-secondary" onclick="addStepRow()">+ Add Another Step</button>
            <button type="submit">Save Steps</button>
        </form>
    </div>

    <div class="dashboard-panel" style="margin-bottom:24px;">
        <h2><?php echo $edit_material ? 'Edit Material' : 'Add Additional Material'; ?></h2>
        <p class="welcome-text">For handouts, references, and video tutorials. To make a course available offline, add a compressed local MP4 or WebM video to every lesson (maximum 10 MB per file on this hosting account).</p>
        <form method="POST" action="learning_materials.php" enctype="multipart/form-data" class="stacked-form">
            <input type="hidden" name="action" value="<?php echo $edit_material ? 'edit' : 'add'; ?>">
            <input type="hidden" name="lesson_id" value="<?php echo $lesson_id; ?>">
            <?php if ($edit_material): ?>
                <input type="hidden" name="material_id" value="<?php echo $edit_material['material_id']; ?>">
            <?php endif; ?>

            <label>Material Title</label>
            <input type="text" name="title" required
                   placeholder="e.g., Email Attachment Cheat Sheet"
                   value="<?php echo $edit_material ? htmlspecialchars($edit_material['title']) : ''; ?>">

            <label>Description <span style="font-weight:normal;color:#888;">(optional)</span></label>
            <textarea name="description" rows="3"
                      placeholder="Briefly describe what this material covers."><?php echo $edit_material ? htmlspecialchars($edit_material['description']) : ''; ?></textarea>

            <label>Material Type</label>
            <select name="material_type" id="material_type" onchange="toggleMaterialFields()">
                <?php $current_type = $edit_material ? $edit_material['material_type'] : 'file'; ?>
                <option value="file" <?php echo $current_type === 'file' ? 'selected' : ''; ?>>Uploaded File (PDF, DOCX, MP4, WebM, etc.)</option>
                <option value="link" <?php echo $current_type === 'link' ? 'selected' : ''; ?>>External Link / URL</option>
            </select>

            <div id="file_field">
                <label>
                    File
                    <?php if ($edit_material && $edit_material['material_type'] === 'file' && $edit_material['file_path']): ?>
                        <span style="font-weight:normal;color:#888;">
                            (current: <?php echo htmlspecialchars($edit_material['original_filename']); ?> — upload a new one to replace it)
                        </span>
                    <?php else: ?>
                        <span style="font-weight:normal;color:#888;">(PDF, DOC, DOCX, PPT, PPTX, XLS, XLSX, ZIP, PNG, JPG, TXT, MP4, WebM — max 10MB)</span>
                    <?php endif; ?>
                </label>
                <input type="file" name="material_file" accept=".pdf,.doc,.docx,.ppt,.pptx,.xls,.xlsx,.zip,.png,.jpg,.jpeg,.txt,.mp4,.webm,video/mp4,video/webm">
            </div>

            <div id="link_field">
                <label>External URL</label>
                <input type="text" name="external_url" placeholder="https://example.com/resource"
                       value="<?php echo $edit_material ? htmlspecialchars($edit_material['external_url']) : ''; ?>">
            </div>

            <button type="submit"><?php echo $edit_material ? 'Update Material' : 'Add Material'; ?></button>
            <?php if ($edit_material): ?>
                <a href="learning_materials.php?lesson_id=<?php echo $lesson_id; ?>" class="cancel-link">Cancel</a>
            <?php endif; ?>
        </form>
    </div>

    <div class="dashboard-panel">
        <h2>Materials for This Lesson (<?php echo $material_count; ?>)</h2>
        <?php if ($material_count > 0): ?>
            <table class="admin-table">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Title</th>
                        <th>Type</th>
                        <th>File / Link</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php $i = 1; while ($m = mysqli_fetch_assoc($materials)): ?>
                    <tr>
                        <td><?php echo $m['display_order']; ?></td>
                        <td><?php echo htmlspecialchars($m['title']); ?></td>
                        <td>
                            <span class="badge <?php echo $m['material_type'] === 'file' ? 'badge-published' : 'badge-draft'; ?>">
                                <?php echo $m['material_type'] === 'file' ? 'File' : 'Link'; ?>
                            </span>
                        </td>
                        <td>
                            <?php if ($m['material_type'] === 'file' && $m['file_path']): ?>
                                <a href="<?php echo MATERIALS_WEB_PATH . htmlspecialchars($m['file_path']); ?>" target="_blank">
                                    <?php echo htmlspecialchars($m['original_filename']); ?>
                                </a>
                            <?php elseif ($m['material_type'] === 'link' && $m['external_url']): ?>
                                <a href="<?php echo htmlspecialchars($m['external_url']); ?>" target="_blank" rel="noopener">
                                    <?php echo htmlspecialchars($m['external_url']); ?>
                                </a>
                            <?php else: ?>
                                <span class="empty-note">Missing file</span>
                            <?php endif; ?>
                        </td>
                        <td class="action-links">
                            <?php if ($i > 1): ?>
                                <a href="learning_materials.php?lesson_id=<?php echo $lesson_id; ?>&move=up&id=<?php echo $m['material_id']; ?>">▲</a>
                            <?php endif; ?>
                            <?php if ($i < $material_count): ?>
                                <a href="learning_materials.php?lesson_id=<?php echo $lesson_id; ?>&move=down&id=<?php echo $m['material_id']; ?>">▼</a>
                            <?php endif; ?>
                            <a href="learning_materials.php?lesson_id=<?php echo $lesson_id; ?>&edit=<?php echo $m['material_id']; ?>">Edit</a>
                            <a href="learning_materials.php?lesson_id=<?php echo $lesson_id; ?>&delete=1&id=<?php echo $m['material_id']; ?>"
                               class="delete-link"
                               onclick="return confirm('Delete this material? This cannot be undone.');">Delete</a>
                        </td>
                    </tr>
                    <?php $i++; endwhile; ?>
                </tbody>
            </table>
        <?php else: ?>
            <p class="empty-note">No materials added yet for this lesson. Add the first one above.</p>
        <?php endif; ?>
    </div>

    <script>
        function toggleMaterialFields() {
            const type = document.getElementById('material_type').value;
            document.getElementById('file_field').style.display = (type === 'file') ? 'block' : 'none';
            document.getElementById('link_field').style.display = (type === 'link') ? 'block' : 'none';
        }
        toggleMaterialFields();

        function addStepRow() {
            const container = document.getElementById('stepsContainer');
            const rows = container.querySelectorAll('.step-row');
            const newRow = rows[0].cloneNode(true);

            // Clear whatever was in the cloned row
            newRow.querySelector('input[type="file"]').value = '';
            newRow.querySelector('textarea').value = '';

            const stepNum = rows.length + 1;
            newRow.querySelector('.step-row-num').textContent = 'Step ' + stepNum;

            // Add a "Remove" link to every row after the first
            if (!newRow.querySelector('.step-row-remove')) {
                const removeLink = document.createElement('a');
                removeLink.href = '#';
                removeLink.className = 'step-row-remove';
                removeLink.textContent = 'Remove';
                removeLink.onclick = function (e) {
                    e.preventDefault();
                    this.closest('.step-row').remove();
                    renumberStepRows();
                };
                newRow.querySelector('.step-row-head').appendChild(removeLink);
            }

            container.appendChild(newRow);
        }

        function renumberStepRows() {
            const rows = document.querySelectorAll('#stepsContainer .step-row');
            rows.forEach(function (row, i) {
                row.querySelector('.step-row-num').textContent = 'Step ' + (i + 1);
            });
        }
    </script>

<?php include '_footer.php'; ?>
</body>
</html>