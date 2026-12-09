<?php
require_once '../includes/auth_check.php';
require_role('admin');
require_once '../includes/db_connect.php';
require_once '../includes/functions.php';
require_once '../includes/announcement_audience.php';
announcement_ensure_schema($conn);

$errors = [];
$success_msg = '';

// ---------- HANDLE ADD ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'add') {
    $title    = clean_input($_POST['title']);
    $message  = clean_input($_POST['message']);
    $audience = in_array($_POST['audience'] ?? '', ['all', 'learner', 'facilitator'], true) ? $_POST['audience'] : 'all';
    $pinned   = isset($_POST['is_pinned']) ? 1 : 0;

    if (empty($title) || empty($message)) {
        $errors[] = "Title and message are both required.";
    } else {
        $stmt = mysqli_prepare($conn,
            "INSERT INTO announcements (title, message, audience, is_pinned, created_by) VALUES (?, ?, ?, ?, ?)"
        );
        mysqli_stmt_bind_param($stmt, "sssii", $title, $message, $audience, $pinned, $_SESSION['user_id']);
        if (mysqli_stmt_execute($stmt)) {
            $new_announcement_id = (int) mysqli_insert_id($conn);
            $success_msg = "Announcement posted.";
            log_activity($conn, 'Posted announcement', '"' . $title . '" (audience: ' . $audience . ')');
            try { announcement_notify($conn, $new_announcement_id, $title, $audience, 'admin'); } catch (Throwable $e) { /* posting succeeded */ }
        } else {
            $errors[] = "Failed to post the announcement.";
        }
        mysqli_stmt_close($stmt);
    }
}

// ---------- HANDLE EDIT ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'edit') {
    $announcement_id = (int) $_POST['announcement_id'];
    $title    = clean_input($_POST['title']);
    $message  = clean_input($_POST['message']);
    $audience = in_array($_POST['audience'] ?? '', ['all', 'learner', 'facilitator'], true) ? $_POST['audience'] : 'all';
    $pinned   = isset($_POST['is_pinned']) ? 1 : 0;

    // An announcement a facilitator sent to chosen learners stays private; editing it must not make it public.
    $existing_row = mysqli_fetch_assoc(mysqli_query($conn, "SELECT audience FROM announcements WHERE announcement_id = $announcement_id"));
    if ($existing_row && $existing_row['audience'] === 'selected') {
        $audience = 'selected';
    }

    if (empty($title) || empty($message)) {
        $errors[] = "Title and message are both required.";
    } else {
        $stmt = mysqli_prepare($conn,
            "UPDATE announcements SET title = ?, message = ?, audience = ?, is_pinned = ? WHERE announcement_id = ?"
        );
        mysqli_stmt_bind_param($stmt, "sssii", $title, $message, $audience, $pinned, $announcement_id);
        if (mysqli_stmt_execute($stmt)) {
            $success_msg = "Announcement updated.";
            log_activity($conn, 'Edited announcement', '"' . $title . '" (ID ' . $announcement_id . ')');
        } else {
            $errors[] = "Failed to update the announcement.";
        }
        mysqli_stmt_close($stmt);
    }
}

// ---------- HANDLE PIN / UNPIN ----------
if (isset($_GET['toggle_pin']) && isset($_GET['id'])) {
    $announcement_id = (int) $_GET['id'];
    $row = mysqli_fetch_assoc(mysqli_query($conn, "SELECT is_pinned FROM announcements WHERE announcement_id = $announcement_id"));
    if ($row) {
        $new_pinned = $row['is_pinned'] ? 0 : 1;
        $stmt = mysqli_prepare($conn, "UPDATE announcements SET is_pinned = ? WHERE announcement_id = ?");
        mysqli_stmt_bind_param($stmt, "ii", $new_pinned, $announcement_id);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
        log_activity($conn, $new_pinned ? 'Pinned announcement' : 'Unpinned announcement', 'Announcement ID ' . $announcement_id);
    }
    redirect_to('announcements.php');
}

// ---------- HANDLE DELETE ----------
if (isset($_GET['delete']) && isset($_GET['id'])) {
    $announcement_id = (int) $_GET['id'];
    $gone = mysqli_fetch_assoc(mysqli_query($conn, "SELECT title FROM announcements WHERE announcement_id = $announcement_id"));
    mysqli_query($conn, "DELETE FROM announcement_recipients WHERE announcement_id = $announcement_id");
    $stmt = mysqli_prepare($conn, "DELETE FROM announcements WHERE announcement_id = ?");
    mysqli_stmt_bind_param($stmt, "i", $announcement_id);
    mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);
    if ($gone) log_activity($conn, 'Deleted announcement', '"' . $gone['title'] . '" (ID ' . $announcement_id . ')');
    redirect_to('announcements.php');
}

// ---------- FETCH ALL ANNOUNCEMENTS ----------
$announcements = mysqli_query($conn,
    "SELECT a.*, u.full_name AS author_name,
            (SELECT COUNT(*) FROM announcement_recipients ar WHERE ar.announcement_id = a.announcement_id) AS recipient_count
     FROM announcements a
     JOIN users u ON a.created_by = u.user_id
     ORDER BY a.is_pinned DESC, a.created_at DESC"
);

// If editing, prefill the form
$edit_announcement = null;
if (isset($_GET['edit'])) {
    $edit_id = (int) $_GET['edit'];
    $edit_announcement = mysqli_fetch_assoc(mysqli_query($conn, "SELECT * FROM announcements WHERE announcement_id = $edit_id"));
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Announcements - DigiSkil</title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="../assets/css/admin.css">
</head>
<body>

<?php include '_sidebar.php'; ?>

    <h1>Announcements</h1>
    <p class="welcome-text">Post updates and reminders for your learners and facilitators.</p>

    <?php if (!empty($errors)): ?>
        <div class="error-box">
            <ul><?php foreach ($errors as $e) echo "<li>" . htmlspecialchars($e) . "</li>"; ?></ul>
        </div>
    <?php endif; ?>

    <?php if ($success_msg): ?>
        <div class="success-box"><?php echo htmlspecialchars($success_msg); ?></div>
    <?php endif; ?>

    <div class="dashboard-panel" style="margin-bottom:24px;">
        <h2><?php echo $edit_announcement ? 'Edit Announcement' : 'Post New Announcement'; ?></h2>
        <form method="POST" action="announcements.php" class="stacked-form">
            <input type="hidden" name="action" value="<?php echo $edit_announcement ? 'edit' : 'add'; ?>">
            <?php if ($edit_announcement): ?>
                <input type="hidden" name="announcement_id" value="<?php echo $edit_announcement['announcement_id']; ?>">
            <?php endif; ?>

            <label>Title</label>
            <input type="text" name="title" required
                   value="<?php echo $edit_announcement ? htmlspecialchars($edit_announcement['title']) : ''; ?>">

            <label>Message</label>
            <textarea name="message" rows="4" required><?php echo $edit_announcement ? htmlspecialchars($edit_announcement['message']) : ''; ?></textarea>

            <label>Audience</label>
            <?php $current_audience = $edit_announcement ? $edit_announcement['audience'] : 'all'; ?>
            <?php if ($current_audience === 'selected'): ?>
                <input type="hidden" name="audience" value="selected">
                <p class="field-hint" style="margin-top:0;">Sent to specific learners chosen by the facilitator. The audience can't be changed here.</p>
            <?php else: ?>
            <select name="audience">
                <?php
                $audiences = ['all' => 'Everyone', 'learner' => 'Learners Only', 'facilitator' => 'Facilitators Only'];
                foreach ($audiences as $val => $label) {
                    $selected = $val === $current_audience ? 'selected' : '';
                    echo "<option value=\"$val\" $selected>$label</option>";
                }
                ?>
            </select>
            <?php endif; ?>

            <label style="display:flex; align-items:center; gap:8px; margin-top:14px;">
                <input type="checkbox" name="is_pinned" value="1" style="width:auto;"
                       <?php echo ($edit_announcement && $edit_announcement['is_pinned']) ? 'checked' : ''; ?>>
                Pin to the top
            </label>

            <button type="submit"><?php echo $edit_announcement ? 'Update Announcement' : 'Post Announcement'; ?></button>
            <?php if ($edit_announcement): ?>
                <a href="announcements.php" class="cancel-link">Cancel</a>
            <?php endif; ?>
        </form>
    </div>

    <div class="dashboard-panel">
        <h2>All Announcements</h2>
        <?php if (mysqli_num_rows($announcements) > 0): ?>
            <table class="admin-table">
                <thead>
                    <tr>
                        <th>Title</th>
                        <th>Audience</th>
                        <th>Posted By</th>
                        <th>Posted</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php while ($a = mysqli_fetch_assoc($announcements)): ?>
                    <tr>
                        <td>
                            <?php if ($a['is_pinned']): ?><i class="fa-solid fa-thumbtack" style="color:#0284c7; margin-right:6px;"></i><?php endif; ?>
                            <strong><?php echo htmlspecialchars($a['title']); ?></strong>
                        </td>
                        <td><span class="badge badge-archived"><?php echo $a['audience'] === 'selected' ? 'Selected learners (' . (int) $a['recipient_count'] . ')' : ucfirst($a['audience']); ?></span></td>
                        <td><?php echo htmlspecialchars($a['author_name']); ?></td>
                        <td><?php echo date('M d, Y', strtotime($a['created_at'])); ?></td>
                        <td class="action-links">
                            <a href="announcements.php?edit=<?php echo $a['announcement_id']; ?>">Edit</a>
                            <a href="announcements.php?toggle_pin=1&id=<?php echo $a['announcement_id']; ?>">
                                <?php echo $a['is_pinned'] ? 'Unpin' : 'Pin'; ?>
                            </a>
                            <a href="announcements.php?delete=1&id=<?php echo $a['announcement_id']; ?>"
                               class="delete-link"
                               onclick="return confirm('Delete this announcement?');">Delete</a>
                        </td>
                    </tr>
                    <?php endwhile; ?>
                </tbody>
            </table>
        <?php else: ?>
            <p class="empty-note">No announcements posted yet. Use the form above to post your first one.</p>
        <?php endif; ?>
    </div>

<?php include '_footer.php'; ?>
</body>
</html>