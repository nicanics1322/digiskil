<?php
require_once '../includes/auth_check.php';
require_role('facilitator');
require_once '../includes/db_connect.php';
require_once '../includes/youtube_api.php';
require_once '../includes/functions.php';
require_once '../includes/course_log.php';

// ==================================================================
// MATERIALS UPLOAD HELPERS (lifted as-is from the old learning_materials.php)
// ==================================================================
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

// If no competency_id is given (e.g., clicked "Lesson Management" from the
// sidebar directly), show a picker instead of silently redirecting away.
if (!isset($_GET['competency_id']) && !isset($_POST['competency_id'])) {
    // Optional ?q= search, same pattern as courses.php, so this stays usable
    // as the number of courses/competencies grows.
    $q = trim($_GET['q'] ?? '');

    if ($q !== '') {
        $like = "%$q%";
        $stmt = mysqli_prepare($conn,
            "SELECT c.competency_id, c.title AS competency_title, c.display_order,
                    m.module_id, m.title AS module_title,
                    (SELECT COUNT(*) FROM lessons l WHERE l.competency_id = c.competency_id) AS lesson_count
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
                    (SELECT COUNT(*) FROM lessons l WHERE l.competency_id = c.competency_id) AS lesson_count
             FROM competencies c
             JOIN modules m ON c.module_id = m.module_id
             ORDER BY m.title ASC, c.display_order ASC"
        )->fetch_all(MYSQLI_ASSOC);
    }

    // Group flat rows by course, so facilitators scan one course at a time
    // instead of one long mixed-course table (mirrors courses.php).
    $picker_courses = [];
    foreach ($picker_rows as $row) {
        $mid = $row['module_id'];
        if (!isset($picker_courses[$mid])) {
            $picker_courses[$mid] = [
                'title' => $row['module_title'],
                'competencies' => [],
                'lesson_total' => 0,
            ];
        }
        $picker_courses[$mid]['competencies'][] = $row;
        $picker_courses[$mid]['lesson_total'] += (int) $row['lesson_count'];
    }
    ?>
    <!DOCTYPE html>
    <html lang="en">
    <head>
        <meta charset="UTF-8">
        <title>Lesson Management - DigiSkil</title>
        <link rel="stylesheet" href="../assets/css/style.css">
        <link rel="stylesheet" href="../assets/css/admin.css?v=course-builder-layout-20260928">
    </head>
    <body>
    <?php include '_sidebar.php'; ?>
        <h1>Lesson Management</h1>
        <p class="welcome-text">Pick a course below, then a skill inside it, to manage that skill's lessons.</p>

        <div class="dashboard-panel" style="margin-bottom:24px;">
            <form method="GET" action="manage_lessons.php" style="display:flex; gap:12px; align-items:center; flex-wrap:wrap;">
                <input type="text" name="q" class="panel-search-input" style="max-width:320px;"
                       placeholder="Search by course or skill name"
                       value="<?php echo htmlspecialchars($q); ?>">
                <button type="submit" class="btn-secondary" style="margin:0;">Search</button>
                <?php if ($q !== ''): ?>
                    <a href="manage_lessons.php" class="cancel-link">Clear</a>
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
                        create a course, then add competencies to it before adding lessons.
                    </p>
                <?php endif; ?>
            </div>
        <?php else: ?>
            <?php foreach ($picker_courses as $mid => $course): ?>
            <div class="dashboard-panel" style="margin-bottom:20px;">
                <h2 style="display:flex; align-items:center; justify-content:space-between;">
                    <span><?php echo htmlspecialchars($course['title']); ?></span>
                    <span class="badge badge-draft"><?php echo $course['lesson_total']; ?> lesson<?php echo $course['lesson_total'] === 1 ? '' : 's'; ?> total</span>
                </h2>
                <table class="admin-table">
                    <thead>
                        <tr>
                            <th>Skill</th>
                            <th>Lessons</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($course['competencies'] as $row): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($row['competency_title']); ?></td>
                            <td>
                                <?php if ((int) $row['lesson_count'] === 0): ?>
                                    <span class="badge badge-warning">0</span>
                                <?php else: ?>
                                    <?php echo (int) $row['lesson_count']; ?>
                                <?php endif; ?>
                            </td>
                            <td class="action-links">
                                <a href="manage_lessons.php?competency_id=<?php echo $row['competency_id']; ?>">Manage Lessons</a>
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

// Fetch the parent competency + its parent course, for breadcrumb and context
$comp_result = mysqli_query($conn,
    "SELECT c.*, m.module_id, m.title AS module_title
     FROM competencies c
     JOIN modules m ON c.module_id = m.module_id
     WHERE c.competency_id = $competency_id"
);
$competency = mysqli_fetch_assoc($comp_result);

if (!$competency) {
    redirect_to('courses.php');
}

$errors = [];
$success_msg = '';
$log_module_id = (int) $competency['module_id'];
$log_skill = $competency['title'];
$activity_marker = '[ACTIVITY: SOCIAL_MEDIA_ACCOUNT_ORDER]';

function get_uploaded_lesson_body(&$errors, $fallback_body) {
    if (!isset($_FILES['lesson_file']) || $_FILES['lesson_file']['error'] === UPLOAD_ERR_NO_FILE) {
        return $fallback_body;
    }
    if ($_FILES['lesson_file']['error'] !== UPLOAD_ERR_OK) {
        $errors[] = 'Lesson file upload failed.';
        return $fallback_body;
    }
    if ($_FILES['lesson_file']['size'] > 1024 * 1024) {
        $errors[] = 'Lesson file is too large. Maximum size is 1 MB.';
        return $fallback_body;
    }
    $extension = strtolower(pathinfo($_FILES['lesson_file']['name'], PATHINFO_EXTENSION));
    if (!in_array($extension, ['txt', 'md'], true)) {
        $errors[] = 'Lesson file must be a .txt or .md file.';
        return $fallback_body;
    }
    $uploaded_body = file_get_contents($_FILES['lesson_file']['tmp_name']);
    if ($uploaded_body === false || trim($uploaded_body) === '') {
        $errors[] = 'The uploaded lesson file is empty.';
        return $fallback_body;
    }
    return $uploaded_body;
}

// ---------- HANDLE ADD NEW LESSON ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'add') {
    $title         = clean_input($_POST['title']);
    $content_type  = clean_input($_POST['content_type']);
    $content_body  = get_uploaded_lesson_body($errors, $_POST['content_body']);
    $content_body  = str_replace($activity_marker, '', $content_body);
    if (isset($_POST['enable_social_media_activity'])) {
        $content_body .= "\n\n" . $activity_marker;
    }
    $media_url     = clean_input($_POST['media_url']);

    $yt_error = lesson_youtube_error($conn, $content_type, $media_url);   // YouTube Data API check
    if ($yt_error !== null) { $errors[] = $yt_error; }
    if (empty($title) || !empty($errors)) {
        if (empty($title)) {
            $errors[] = "Lesson title is required.";
        }
    } else {
        // next display order = current lesson count + 1
        $order_result = mysqli_query($conn, "SELECT COUNT(*) AS total FROM lessons WHERE competency_id = $competency_id");
        $next_order = mysqli_fetch_assoc($order_result)['total'] + 1;

        $stmt = mysqli_prepare($conn,
            "INSERT INTO lessons (competency_id, title, content_type, content_body, media_url, display_order)
             VALUES (?, ?, ?, ?, ?, ?)"
        );
        mysqli_stmt_bind_param($stmt, "issssi", $competency_id, $title, $content_type, $content_body, $media_url, $next_order);
        if (mysqli_stmt_execute($stmt)) {
            $success_msg = "Lesson added successfully.";
            log_course_change($conn, $log_module_id, 'added', 'lesson', $title, 'Skill "' . $log_skill . '"');
            if (isset($_POST['go_next'])) {
                mysqli_stmt_close($stmt);
                redirect_to("manage_quizzes.php?competency_id=$competency_id");
            }
        } else {
            $errors[] = "Failed to add lesson.";
        }
        mysqli_stmt_close($stmt);
    }
}

// ---------- HANDLE EDIT LESSON ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'edit') {
    $lesson_id    = (int) $_POST['lesson_id'];
    $title        = clean_input($_POST['title']);
    $content_type = clean_input($_POST['content_type']);
    $content_body = get_uploaded_lesson_body($errors, $_POST['content_body']);
    $content_body = str_replace($activity_marker, '', $content_body);
    if (isset($_POST['enable_social_media_activity'])) {
        $content_body .= "\n\n" . $activity_marker;
    }
    $media_url    = clean_input($_POST['media_url']);

    $yt_error = lesson_youtube_error($conn, $content_type, $media_url);   // YouTube Data API check
    if ($yt_error !== null) { $errors[] = $yt_error; }
    if (empty($title) || !empty($errors)) {
        if (empty($title)) {
            $errors[] = "Lesson title is required.";
        }
    } else {
        $old_lesson = mysqli_fetch_assoc(mysqli_query($conn, "SELECT title FROM lessons WHERE lesson_id = $lesson_id"));
        $stmt = mysqli_prepare($conn,
            "UPDATE lessons SET title = ?, content_type = ?, content_body = ?, media_url = ? WHERE lesson_id = ?"
        );
        mysqli_stmt_bind_param($stmt, "ssssi", $title, $content_type, $content_body, $media_url, $lesson_id);
        if (mysqli_stmt_execute($stmt)) {
            $success_msg = "Lesson updated successfully.";
            $renamed = ($old_lesson && $old_lesson['title'] !== $title) ? ' (renamed from "' . $old_lesson['title'] . '")' : '';
            log_course_change($conn, $log_module_id, 'edited', 'lesson', $title, 'Skill "' . $log_skill . '"' . $renamed);
        } else {
            $errors[] = "Failed to update lesson.";
        }
        mysqli_stmt_close($stmt);
    }
}

// ---------- HANDLE DELETE LESSON ----------
if (isset($_GET['delete']) && isset($_GET['id'])) {
    $lesson_id = (int) $_GET['id'];
    $gone = mysqli_fetch_assoc(mysqli_query($conn, "SELECT title FROM lessons WHERE lesson_id = $lesson_id"));
    if ($gone) log_course_change($conn, $log_module_id, 'removed', 'lesson', $gone['title'], 'Skill "' . $log_skill . '"');
    $stmt = mysqli_prepare($conn, "DELETE FROM lessons WHERE lesson_id = ?");
    mysqli_stmt_bind_param($stmt, "i", $lesson_id);
    mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);
    redirect_to("manage_lessons.php?competency_id=$competency_id");
}

// ---------- HANDLE REORDER LESSON (move up / move down) ----------
if (isset($_GET['move']) && isset($_GET['id'])) {
    $lesson_id = (int) $_GET['id'];
    $direction = $_GET['move'] === 'up' ? -1 : 1;

    // Get current lesson's order
    $current = mysqli_fetch_assoc(mysqli_query($conn, "SELECT display_order FROM lessons WHERE lesson_id = $lesson_id"));
    if ($current) {
        $current_order = $current['display_order'];
        $target_order = $current_order + $direction;

        // Find the lesson currently at the target order, and swap
        $swap_stmt = mysqli_prepare($conn,
            "SELECT lesson_id FROM lessons WHERE competency_id = ? AND display_order = ?"
        );
        mysqli_stmt_bind_param($swap_stmt, "ii", $competency_id, $target_order);
        mysqli_stmt_execute($swap_stmt);
        $swap_result = mysqli_stmt_get_result($swap_stmt);
        $swap_row = mysqli_fetch_assoc($swap_result);
        mysqli_stmt_close($swap_stmt);

        if ($swap_row) {
            $swap_id = $swap_row['lesson_id'];
            mysqli_query($conn, "UPDATE lessons SET display_order = $target_order WHERE lesson_id = $lesson_id");
            mysqli_query($conn, "UPDATE lessons SET display_order = $current_order WHERE lesson_id = $swap_id");
            $mv = mysqli_fetch_assoc(mysqli_query($conn, "SELECT title FROM lessons WHERE lesson_id = $lesson_id"));
            log_course_change($conn, $log_module_id, 'moved', 'lesson', $mv['title'] ?? '', 'Moved ' . ($direction < 0 ? 'up' : 'down') . ' in skill "' . $log_skill . '"');
        }
    }
    redirect_to("manage_lessons.php?competency_id=$competency_id");
}

// ==================================================================
// MATERIALS HANDLING (lifted from the old learning_materials.php).
// A lesson's materials panel is only ever opened/posted to from within
// this same competency's Lessons page, so every material action here
// redirects back to manage_lessons.php?competency_id=...&materials_for=...
// instead of to a separate page/URL.
// ==================================================================

// Confirms a lesson belongs to the competency currently open on this page,
// so materials can't be added/edited/deleted against a lesson from a
// different competency by tampering with the posted lesson_id.
function lesson_belongs_to_competency($conn, $lesson_id, $competency_id) {
    $stmt = mysqli_prepare($conn, "SELECT lesson_id FROM lessons WHERE lesson_id = ? AND competency_id = ?");
    mysqli_stmt_bind_param($stmt, "ii", $lesson_id, $competency_id);
    mysqli_stmt_execute($stmt);
    $row = mysqli_stmt_get_result($stmt)->fetch_assoc();
    mysqli_stmt_close($stmt);
    return (bool) $row;
}

// ---------- HANDLE ADD NEW MATERIAL ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'add_material') {
    $material_lesson_id = (int) $_POST['lesson_id'];
    $title         = clean_input($_POST['title']);
    $description   = clean_input($_POST['description']);
    $material_type = $_POST['material_type'] === 'link' ? 'link' : 'file';
    $external_url  = clean_input($_POST['external_url'] ?? '');

    $file_path = null;
    $original_name = null;

    if (!lesson_belongs_to_competency($conn, $material_lesson_id, $competency_id)) {
        $errors[] = "Invalid lesson.";
    } elseif (empty($title)) {
        $errors[] = "Material title is required.";
    }

    if (empty($errors)) {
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
    }

    if (empty($errors)) {
        $order_result = mysqli_query($conn, "SELECT COUNT(*) AS total FROM learning_materials WHERE lesson_id = $material_lesson_id");
        $next_order = mysqli_fetch_assoc($order_result)['total'] + 1;
        $uploaded_by = $_SESSION['user_id'];

        $stmt = mysqli_prepare($conn,
            "INSERT INTO learning_materials
                (lesson_id, title, description, material_type, file_path, original_filename, external_url, uploaded_by, display_order)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)"
        );
        mysqli_stmt_bind_param($stmt, "issssssii",
            $material_lesson_id, $title, $description, $material_type, $file_path, $original_name, $external_url, $uploaded_by, $next_order
        );
        if (mysqli_stmt_execute($stmt)) {
            $success_msg = "Material added successfully.";
            log_course_change($conn, $log_module_id, 'added', 'material', $title, 'Skill "' . $log_skill . '"');
        } else {
            $errors[] = "Failed to add material.";
            if ($file_path) {
                delete_material_file($file_path);
            }
        }
        mysqli_stmt_close($stmt);
    }

    $materials_for = $material_lesson_id;
}

// ---------- HANDLE ADD MULTIPLE STEPS (screenshot + instruction, one panel, many at once) ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'add_steps') {
    $material_lesson_id = (int) $_POST['lesson_id'];
    $step_instructions = $_POST['step_instruction'] ?? [];
    $step_files        = $_FILES['step_image'] ?? null;
    $steps_added = 0;
    $step_errors = [];

    if (!lesson_belongs_to_competency($conn, $material_lesson_id, $competency_id)) {
        $errors[] = "Invalid lesson.";
    } elseif (!$step_files || !isset($step_files['name']) || !is_array($step_files['name'])) {
        $errors[] = "No steps were submitted.";
    } else {
        $order_result = mysqli_query($conn, "SELECT COUNT(*) AS total FROM learning_materials WHERE lesson_id = $material_lesson_id");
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
                $material_lesson_id, $title, $description, $upload['stored_name'], $upload['original_name'], $uploaded_by, $next_order
            );
            if (mysqli_stmt_execute($stmt)) {
                $steps_added++;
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

    $materials_for = $material_lesson_id;
}

// ---------- HANDLE EDIT MATERIAL ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'edit_material') {
    $material_lesson_id = (int) $_POST['lesson_id'];
    $material_id   = (int) $_POST['material_id'];
    $title         = clean_input($_POST['title']);
    $description   = clean_input($_POST['description']);
    $material_type = $_POST['material_type'] === 'link' ? 'link' : 'file';
    $external_url  = clean_input($_POST['external_url'] ?? '');

    $existing_result = mysqli_query($conn, "SELECT * FROM learning_materials WHERE material_id = $material_id");
    $existing = mysqli_fetch_assoc($existing_result);

    if (!lesson_belongs_to_competency($conn, $material_lesson_id, $competency_id)) {
        $errors[] = "Invalid lesson.";
    } elseif (!$existing) {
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
                log_course_change($conn, $log_module_id, 'edited', 'material', $title, 'Skill "' . $log_skill . '"');
                if ($old_file_to_delete) {
                    delete_material_file($old_file_to_delete);
                }
            } else {
                $errors[] = "Failed to update material.";
            }
            mysqli_stmt_close($stmt);
        }
    }

    $materials_for = $material_lesson_id;
}

// ---------- HANDLE DELETE MATERIAL ----------
if (isset($_GET['delete_material']) && isset($_GET['material_id'])) {
    $material_id = (int) $_GET['material_id'];
    $existing = mysqli_fetch_assoc(mysqli_query($conn, "SELECT file_path, lesson_id, title FROM learning_materials WHERE material_id = $material_id"));

    if ($existing && lesson_belongs_to_competency($conn, (int) $existing['lesson_id'], $competency_id)) {
        log_course_change($conn, $log_module_id, 'removed', 'material', $existing['title'], 'Skill "' . $log_skill . '"');
        $stmt = mysqli_prepare($conn, "DELETE FROM learning_materials WHERE material_id = ?");
        mysqli_stmt_bind_param($stmt, "i", $material_id);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);

        if (!empty($existing['file_path'])) {
            delete_material_file($existing['file_path']);
        }
        redirect_to("manage_lessons.php?competency_id=$competency_id&materials_for=" . (int) $existing['lesson_id']);
    }
    redirect_to("manage_lessons.php?competency_id=$competency_id");
}

// ---------- HANDLE REORDER MATERIAL (move up / move down) ----------
if (isset($_GET['move_material']) && isset($_GET['material_id'])) {
    $material_id = (int) $_GET['material_id'];
    $direction = $_GET['move_material'] === 'up' ? -1 : 1;

    $current = mysqli_fetch_assoc(mysqli_query($conn, "SELECT display_order, lesson_id FROM learning_materials WHERE material_id = $material_id"));
    if ($current && lesson_belongs_to_competency($conn, (int) $current['lesson_id'], $competency_id)) {
        $current_order = $current['display_order'];
        $target_order = $current_order + $direction;
        $material_lesson_id = (int) $current['lesson_id'];

        $swap_stmt = mysqli_prepare($conn,
            "SELECT material_id FROM learning_materials WHERE lesson_id = ? AND display_order = ?"
        );
        mysqli_stmt_bind_param($swap_stmt, "ii", $material_lesson_id, $target_order);
        mysqli_stmt_execute($swap_stmt);
        $swap_result = mysqli_stmt_get_result($swap_stmt);
        $swap_row = mysqli_fetch_assoc($swap_result);
        mysqli_stmt_close($swap_stmt);

        if ($swap_row) {
            $swap_id = $swap_row['material_id'];
            mysqli_query($conn, "UPDATE learning_materials SET display_order = $target_order WHERE material_id = $material_id");
            mysqli_query($conn, "UPDATE learning_materials SET display_order = $current_order WHERE material_id = $swap_id");
        }
        redirect_to("manage_lessons.php?competency_id=$competency_id&materials_for=$material_lesson_id");
    }
    redirect_to("manage_lessons.php?competency_id=$competency_id");
}

// ---------- FETCH ALL LESSONS FOR THIS COMPETENCY (with material counts) ----------
$lessons = mysqli_query($conn,
    "SELECT l.*,
            (SELECT COUNT(*) FROM learning_materials lm WHERE lm.lesson_id = l.lesson_id) AS material_count,
            (SELECT COUNT(*) FROM practice_questions pq WHERE pq.lesson_id = l.lesson_id) AS practice_count
     FROM lessons l
     WHERE l.competency_id = $competency_id
     ORDER BY l.display_order ASC, l.lesson_id ASC"
);
$lesson_count = mysqli_num_rows($lessons);

// If editing a lesson, prefill the lesson form
$edit_lesson = null;
if (isset($_GET['edit'])) {
    $edit_id = (int) $_GET['edit'];
    $result = mysqli_query($conn, "SELECT * FROM lessons WHERE lesson_id = $edit_id");
    $edit_lesson = mysqli_fetch_assoc($result);
}

// ---------- DETERMINE WHICH LESSON'S MATERIALS PANEL (IF ANY) IS EXPANDED ----------
if (!isset($materials_for)) {
    $materials_for = isset($_GET['materials_for']) ? (int) $_GET['materials_for'] : 0;
}
$materials = [];
$material_count = 0;
$edit_material = null;
if ($materials_for && lesson_belongs_to_competency($conn, $materials_for, $competency_id)) {
    $materials_result = mysqli_query($conn,
        "SELECT * FROM learning_materials WHERE lesson_id = $materials_for ORDER BY display_order ASC, material_id ASC"
    );
    while ($m = mysqli_fetch_assoc($materials_result)) {
        $materials[] = $m;
    }
    $material_count = count($materials);

    if (isset($_GET['edit_material'])) {
        $edit_material_id = (int) $_GET['edit_material'];
        $em_result = mysqli_query($conn, "SELECT * FROM learning_materials WHERE material_id = $edit_material_id AND lesson_id = $materials_for");
        $edit_material = mysqli_fetch_assoc($em_result);
    }
} else {
    $materials_for = 0;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Lessons - <?php echo htmlspecialchars($competency['title']); ?> - DigiSkil</title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="../assets/css/admin.css?v=course-builder-layout-20260928">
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

    <?php include '_builder_steps.php'; builder_header($conn, (int) $competency['module_id'], 2, $competency_id); ?>

    <?php if (!empty($errors)): ?>
        <div class="error-box">
            <ul><?php foreach ($errors as $e) echo "<li>$e</li>"; ?></ul>
        </div>
    <?php endif; ?>

    <?php if ($success_msg): ?>
        <div class="success-box"><?php echo $success_msg; ?></div>
    <?php endif; ?>

    <details class="panel-toggle dashboard-panel" style="margin-bottom:24px;" <?php echo ($edit_lesson || $lesson_count === 0) ? 'open' : ''; ?>>
        <summary><?php echo $edit_lesson ? 'Edit Lesson' : 'Add New Lesson'; ?></summary>
        <form method="POST" action="manage_lessons.php" enctype="multipart/form-data" class="stacked-form">
            <input type="hidden" name="action" value="<?php echo $edit_lesson ? 'edit' : 'add'; ?>">
            <input type="hidden" name="competency_id" value="<?php echo $competency_id; ?>">
            <?php if ($edit_lesson): ?>
                <input type="hidden" name="lesson_id" value="<?php echo $edit_lesson['lesson_id']; ?>">
            <?php endif; ?>

            <label>Lesson Title</label>
            <input type="text" name="title" required
                   placeholder="e.g., How to attach a file to an email"
                   value="<?php echo $edit_lesson ? htmlspecialchars($edit_lesson['title']) : ''; ?>">

            <label>Content Type</label>
            <select name="content_type" id="content_type" onchange="toggleMediaField()">
                <?php
                $types = ['text' => 'Text', 'video' => 'Video', 'interactive' => 'Interactive', 'pdf' => 'PDF Document'];
                $current_type = $edit_lesson ? $edit_lesson['content_type'] : 'text';
                foreach ($types as $val => $label) {
                    $selected = $val === $current_type ? 'selected' : '';
                    echo "<option value=\"$val\" $selected>$label</option>";
                }
                ?>
            </select>

            <div id="media_url_field">
                <label>Media URL / File Path <span style="font-weight:normal;color:#888;">(for video or PDF content)</span></label>
                <input type="text" name="media_url" placeholder="e.g., /uploads/lessons/attach-file-demo.mp4"
                       value="<?php echo $edit_lesson ? htmlspecialchars($edit_lesson['media_url']) : ''; ?>">
                <?php include '../includes/youtube_widget.php'; ?>
            </div>

            <label>Lesson Content</label>
            <label>Upload Lesson Content <span style="font-weight:normal;color:#888;">(.txt or .md, maximum 1 MB; replaces the text below)</span></label>
            <input type="file" name="lesson_file" accept=".txt,.md,text/plain,text/markdown">
            <textarea name="content_body" rows="8"
                      placeholder="Write the step-by-step instructions here. Number each step clearly, e.g.,
1. Open Gmail and click Compose.
2. Click the paperclip icon.
3. Select the file and click Open."><?php echo $edit_lesson ? htmlspecialchars($edit_lesson['content_body']) : ''; ?></textarea>

            <label>
                <input type="checkbox" name="enable_social_media_activity" value="1" <?php echo $edit_lesson && strpos($edit_lesson['content_body'], $activity_marker) !== false ? 'checked' : ''; ?>>
                Enable Social Media account ordering activity
            </label>

            <button type="submit"><?php echo $edit_lesson ? 'Save Lesson' : 'Add Lesson'; ?></button>
            <?php if (!$edit_lesson): ?>
                <button type="submit" name="go_next" value="1" style="background:#fff;color:#0f172a;border:1px solid #cbd5e1;margin-left:10px;">Add &amp; go to quiz</button>
            <?php endif; ?>
            <?php if ($edit_lesson): ?>
                <a href="manage_lessons.php?competency_id=<?php echo $competency_id; ?>" class="cancel-link">Cancel</a>
            <?php endif; ?>
        </form>
    </details>

    <div class="dashboard-panel">
        <h2>Lessons (<?php echo $lesson_count; ?>)</h2>
        <?php if ($lesson_count > 0): ?>
            <table class="admin-table">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Title</th>
                        <th>Type</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php $i = 1; while ($lesson = mysqli_fetch_assoc($lessons)): ?>
                    <tr id="lesson-row-<?php echo $lesson['lesson_id']; ?>">
                        <td><?php echo $lesson['display_order']; ?></td>
                        <td><?php echo htmlspecialchars($lesson['title']); ?></td>
                        <td><span class="badge badge-draft"><?php echo ucfirst($lesson['content_type']); ?></span></td>
                        <td class="action-links">
                            <div class="lesson-actions">
                                <?php if ($i > 1): ?>
                                    <a class="lesson-action" title="Move this lesson up"
                                       href="manage_lessons.php?competency_id=<?php echo $competency_id; ?>&move=up&id=<?php echo $lesson['lesson_id']; ?>">
                                        Move up
                                    </a>
                                <?php endif; ?>
                                <?php if ($i < $lesson_count): ?>
                                    <a class="lesson-action" title="Move this lesson down"
                                       href="manage_lessons.php?competency_id=<?php echo $competency_id; ?>&move=down&id=<?php echo $lesson['lesson_id']; ?>">
                                        Move down
                                    </a>
                                <?php endif; ?>
                                <a class="lesson-action" title="Edit this lesson"
                                   href="manage_lessons.php?competency_id=<?php echo $competency_id; ?>&edit=<?php echo $lesson['lesson_id']; ?>">
                                    Edit
                                </a>
                                <?php $materials_active = $materials_for === (int) $lesson['lesson_id']; ?>
                                <a class="lesson-action <?php echo $materials_active ? 'active' : ''; ?>"
                                   title="<?php echo $materials_active ? 'Close' : 'Manage'; ?> materials for this lesson"
                                   href="<?php echo $materials_active
                                        ? "manage_lessons.php?competency_id=$competency_id#lesson-row-{$lesson['lesson_id']}"
                                        : "manage_lessons.php?competency_id=$competency_id&materials_for={$lesson['lesson_id']}#materials-panel-{$lesson['lesson_id']}"; ?>">
                                    <?php echo $materials_active ? 'Close materials' : 'Manage materials'; ?>
                                    (<?php echo (int) $lesson['material_count']; ?>)
                                </a>
                                <a class="lesson-action" title="Manage practice questions for this lesson"
                                   href="manage_practice.php?lesson_id=<?php echo $lesson['lesson_id']; ?>">
                                    Practice questions (<?php echo (int) $lesson['practice_count']; ?>)
                                </a>
                                <a class="lesson-action danger" title="Delete this lesson"
                                   href="manage_lessons.php?competency_id=<?php echo $competency_id; ?>&delete=1&id=<?php echo $lesson['lesson_id']; ?>"
                                   onclick="return confirm('Delete this lesson?');">
                                    Delete
                                </a>
                            </div>
                        </td>
                    </tr>
                    <?php if ($materials_for === (int) $lesson['lesson_id']): ?>
                    <tr class="materials-panel-row" id="materials-panel-<?php echo $lesson['lesson_id']; ?>">
                        <td colspan="4">
                            <div class="materials-panel">

                                <div class="dashboard-panel" style="margin-bottom:18px;">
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
                                                <?php $mi = 1; foreach ($materials as $m): ?>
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
                                                        <div class="lesson-actions">
                                                            <?php if ($mi > 1): ?>
                                                                <a class="lesson-action" title="Move this material up"
                                                                   href="manage_lessons.php?competency_id=<?php echo $competency_id; ?>&materials_for=<?php echo $lesson['lesson_id']; ?>&move_material=up&material_id=<?php echo $m['material_id']; ?>#materials-panel-<?php echo $lesson['lesson_id']; ?>">
                                                                    Move up
                                                                </a>
                                                            <?php endif; ?>
                                                            <?php if ($mi < $material_count): ?>
                                                                <a class="lesson-action" title="Move this material down"
                                                                   href="manage_lessons.php?competency_id=<?php echo $competency_id; ?>&materials_for=<?php echo $lesson['lesson_id']; ?>&move_material=down&material_id=<?php echo $m['material_id']; ?>#materials-panel-<?php echo $lesson['lesson_id']; ?>">
                                                                    Move down
                                                                </a>
                                                            <?php endif; ?>
                                                            <a class="lesson-action" title="Edit this material"
                                                               href="manage_lessons.php?competency_id=<?php echo $competency_id; ?>&materials_for=<?php echo $lesson['lesson_id']; ?>&edit_material=<?php echo $m['material_id']; ?>#materials-panel-<?php echo $lesson['lesson_id']; ?>">
                                                                Edit
                                                            </a>
                                                            <a class="lesson-action danger" title="Delete this material"
                                                               href="manage_lessons.php?competency_id=<?php echo $competency_id; ?>&materials_for=<?php echo $lesson['lesson_id']; ?>&delete_material=1&material_id=<?php echo $m['material_id']; ?>"
                                                               onclick="return confirm('Delete this material? This cannot be undone.');">
                                                                Delete
                                                            </a>
                                                        </div>
                                                    </td>
                                                </tr>
                                                <?php $mi++; endforeach; ?>
                                            </tbody>
                                        </table>
                                    <?php else: ?>
                                        <p class="empty-note">No materials added yet for this lesson. Add the first one below.</p>
                                    <?php endif; ?>
                                </div>

                                <details class="panel-toggle dashboard-panel" style="margin-bottom:18px;">
                                    <summary>Add Step-by-Step Screenshots</summary>
                                    <p class="welcome-text">Add this lesson's steps in order — a screenshot plus the instruction for that step. Add as many steps as you need, then save them all at once.</p>
                                    <form method="POST" action="manage_lessons.php" enctype="multipart/form-data" class="stacked-form" id="stepsForm-<?php echo $lesson['lesson_id']; ?>">
                                        <input type="hidden" name="action" value="add_steps">
                                        <input type="hidden" name="competency_id" value="<?php echo $competency_id; ?>">
                                        <input type="hidden" name="lesson_id" value="<?php echo $lesson['lesson_id']; ?>">

                                        <div class="stepsContainer">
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

                                        <button type="button" class="btn-secondary" onclick="addStepRow(this)">+ Add Another Step</button>
                                        <button type="submit">Save Steps</button>
                                    </form>
                                </details>

                                <details class="panel-toggle dashboard-panel" style="margin-bottom:18px;" <?php echo $edit_material ? 'open' : ''; ?>>
                                    <summary><?php echo $edit_material ? 'Edit Material' : 'Add Additional Material'; ?></summary>
                                    <p class="welcome-text">For handouts, references, and video tutorials. To make a course available offline, add a compressed local MP4 or WebM video to every lesson (maximum 10 MB per file on this hosting account).</p>
                                    <form method="POST" action="manage_lessons.php" enctype="multipart/form-data" class="stacked-form">
                                        <input type="hidden" name="action" value="<?php echo $edit_material ? 'edit_material' : 'add_material'; ?>">
                                        <input type="hidden" name="competency_id" value="<?php echo $competency_id; ?>">
                                        <input type="hidden" name="lesson_id" value="<?php echo $lesson['lesson_id']; ?>">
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
                                        <select name="material_type" class="material_type_select" onchange="toggleMaterialFields(this)">
                                            <?php $current_mtype = $edit_material ? $edit_material['material_type'] : 'file'; ?>
                                            <option value="file" <?php echo $current_mtype === 'file' ? 'selected' : ''; ?>>Uploaded File (PDF, DOCX, MP4, WebM, etc.)</option>
                                            <option value="link" <?php echo $current_mtype === 'link' ? 'selected' : ''; ?>>External Link / URL</option>
                                        </select>

                                        <div class="file_field">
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

                                        <div class="link_field">
                                            <label>External URL</label>
                                            <input type="text" name="external_url" placeholder="https://example.com/resource"
                                                   value="<?php echo $edit_material ? htmlspecialchars($edit_material['external_url']) : ''; ?>">
                                        </div>

                                        <button type="submit"><?php echo $edit_material ? 'Update Material' : 'Add Material'; ?></button>
                                        <?php if ($edit_material): ?>
                                            <a href="manage_lessons.php?competency_id=<?php echo $competency_id; ?>&materials_for=<?php echo $lesson['lesson_id']; ?>#materials-panel-<?php echo $lesson['lesson_id']; ?>" class="cancel-link">Cancel</a>
                                        <?php endif; ?>
                                    </form>
                                </details>

                                <p style="margin-top:14px;">
                                    <a href="manage_lessons.php?competency_id=<?php echo $competency_id; ?>" class="cancel-link">Close materials panel</a>
                                </p>
                            </div>
                        </td>
                    </tr>
                    <?php endif; ?>
                    <?php $i++; endwhile; ?>
                </tbody>
            </table>
        <?php else: ?>
            <p class="empty-note">No lessons added yet for this competency. Add the first one above.</p>
        <?php endif; ?>
    </div>

    <script>
        function toggleMediaField() {
            const type = document.getElementById('content_type').value;
            const field = document.getElementById('media_url_field');
            field.style.display = (type === 'video' || type === 'pdf') ? 'block' : 'none';
        }
        // Run once on page load to set correct initial state
        toggleMediaField();


        function toggleMaterialFields(selectEl) {
            const form = selectEl.closest('form');
            const type = selectEl.value;
            form.querySelector('.file_field').style.display = (type === 'file') ? 'block' : 'none';
            form.querySelector('.link_field').style.display = (type === 'link') ? 'block' : 'none';
        }
        document.querySelectorAll('.material_type_select').forEach(toggleMaterialFields);

        function addStepRow(buttonEl) {
            const container = buttonEl.closest('form').querySelector('.stepsContainer');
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
                    const stepsContainer = this.closest('.stepsContainer');
                    this.closest('.step-row').remove();
                    renumberStepRows(stepsContainer);
                };
                newRow.querySelector('.step-row-head').appendChild(removeLink);
            }

            container.appendChild(newRow);
        }

        function renumberStepRows(container) {
            const rows = container.querySelectorAll('.step-row');
            rows.forEach(function (row, i) {
                row.querySelector('.step-row-num').textContent = 'Step ' + (i + 1);
            });
        }
    </script>

<?php include '_footer.php'; ?>
</body>
</html>