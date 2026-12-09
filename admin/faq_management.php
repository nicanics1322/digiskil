<?php
require_once '../includes/auth_check.php';
require_role('admin');
require_once '../includes/db_connect.php';
require_once '../includes/functions.php';

$errors = [];
$success_msg = '';

// ---------- HANDLE ADD NEW FAQ ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'add') {
    $question = clean_input($_POST['question']);
    $answer   = trim($_POST['answer']);

    if (empty($question)) {
        $errors[] = "Question is required.";
    } elseif (empty($answer)) {
        $errors[] = "Answer is required.";
    } else {
        $order_result = mysqli_query($conn, "SELECT COUNT(*) AS total FROM faqs");
        $next_order = mysqli_fetch_assoc($order_result)['total'] + 1;

        $stmt = mysqli_prepare($conn,
            "INSERT INTO faqs (question, answer, display_order, created_by) VALUES (?, ?, ?, ?)"
        );
        mysqli_stmt_bind_param($stmt, "ssii", $question, $answer, $next_order, $_SESSION['user_id']);
        if (mysqli_stmt_execute($stmt)) {
            $success_msg = "FAQ added successfully.";
        } else {
            $errors[] = "Failed to add FAQ.";
        }
        mysqli_stmt_close($stmt);
    }
}

// ---------- HANDLE EDIT FAQ ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'edit') {
    $faq_id   = (int) $_POST['faq_id'];
    $question = clean_input($_POST['question']);
    $answer   = trim($_POST['answer']);

    if (empty($question)) {
        $errors[] = "Question is required.";
    } elseif (empty($answer)) {
        $errors[] = "Answer is required.";
    } else {
        $stmt = mysqli_prepare($conn, "UPDATE faqs SET question = ?, answer = ? WHERE faq_id = ?");
        mysqli_stmt_bind_param($stmt, "ssi", $question, $answer, $faq_id);
        if (mysqli_stmt_execute($stmt)) {
            $success_msg = "FAQ updated successfully.";
        } else {
            $errors[] = "Failed to update FAQ.";
        }
        mysqli_stmt_close($stmt);
    }
}

// ---------- HANDLE PUBLISH / UNPUBLISH ----------
if (isset($_GET['toggle_status']) && isset($_GET['id'])) {
    $faq_id = (int) $_GET['id'];
    $row = mysqli_fetch_assoc(mysqli_query($conn, "SELECT status FROM faqs WHERE faq_id = $faq_id"));
    if ($row) {
        $new_status = $row['status'] === 'published' ? 'draft' : 'published';
        $stmt = mysqli_prepare($conn, "UPDATE faqs SET status = ? WHERE faq_id = ?");
        mysqli_stmt_bind_param($stmt, "si", $new_status, $faq_id);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
    }
    redirect_to('faq_management.php');
}

// ---------- HANDLE REORDER (move up / move down) ----------
if (isset($_GET['move']) && isset($_GET['id'])) {
    $faq_id = (int) $_GET['id'];
    $direction = $_GET['move'] === 'up' ? -1 : 1;

    $current = mysqli_fetch_assoc(mysqli_query($conn, "SELECT display_order FROM faqs WHERE faq_id = $faq_id"));
    if ($current) {
        $current_order = $current['display_order'];
        $target_order = $current_order + $direction;

        $swap_stmt = mysqli_prepare($conn, "SELECT faq_id FROM faqs WHERE display_order = ?");
        mysqli_stmt_bind_param($swap_stmt, "i", $target_order);
        mysqli_stmt_execute($swap_stmt);
        $swap_row = mysqli_stmt_get_result($swap_stmt)->fetch_assoc();
        mysqli_stmt_close($swap_stmt);

        if ($swap_row) {
            $swap_id = $swap_row['faq_id'];
            mysqli_query($conn, "UPDATE faqs SET display_order = $target_order WHERE faq_id = $faq_id");
            mysqli_query($conn, "UPDATE faqs SET display_order = $current_order WHERE faq_id = $swap_id");
        }
    }
    redirect_to('faq_management.php');
}

// ---------- HANDLE DELETE ----------
if (isset($_GET['delete']) && isset($_GET['id'])) {
    $faq_id = (int) $_GET['id'];
    $stmt = mysqli_prepare($conn, "DELETE FROM faqs WHERE faq_id = ?");
    mysqli_stmt_bind_param($stmt, "i", $faq_id);
    mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);
    redirect_to('faq_management.php');
}

// ---------- FETCH ALL FAQS ----------
$faqs = mysqli_query($conn, "SELECT * FROM faqs ORDER BY display_order ASC, faq_id ASC")->fetch_all(MYSQLI_ASSOC);
$faq_count = count($faqs);

// If editing, prefill the form
$edit_faq = null;
if (isset($_GET['edit'])) {
    $edit_id = (int) $_GET['edit'];
    $result = mysqli_query($conn, "SELECT * FROM faqs WHERE faq_id = $edit_id");
    $edit_faq = mysqli_fetch_assoc($result);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Help / FAQs - DigiSkil</title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="../assets/css/admin.css">
</head>
<body>

<?php include '_sidebar.php'; ?>

    <h1>Help / FAQs</h1>
    <p class="welcome-text">Manage the questions learners and facilitators can look up for themselves.</p>

    <?php if (!empty($errors)): ?>
        <div class="error-box">
            <ul><?php foreach ($errors as $e) echo "<li>$e</li>"; ?></ul>
        </div>
    <?php endif; ?>

    <?php if ($success_msg): ?>
        <div class="success-box"><?php echo $success_msg; ?></div>
    <?php endif; ?>

    <div class="dashboard-panel" style="margin-bottom:24px;">
        <h2><?php echo $edit_faq ? 'Edit FAQ' : 'Add New FAQ'; ?></h2>
        <form method="POST" action="faq_management.php" class="stacked-form">
            <input type="hidden" name="action" value="<?php echo $edit_faq ? 'edit' : 'add'; ?>">
            <?php if ($edit_faq): ?>
                <input type="hidden" name="faq_id" value="<?php echo $edit_faq['faq_id']; ?>">
            <?php endif; ?>

            <label>Question</label>
            <input type="text" name="question" required
                   placeholder="e.g., I forgot my password. What do I do?"
                   value="<?php echo $edit_faq ? htmlspecialchars($edit_faq['question']) : ''; ?>">

            <label>Answer</label>
            <textarea name="answer" rows="5"
                      placeholder="Write a clear, plain-language answer."><?php echo $edit_faq ? htmlspecialchars($edit_faq['answer']) : ''; ?></textarea>

            <button type="submit"><?php echo $edit_faq ? 'Update FAQ' : 'Add FAQ'; ?></button>
            <?php if ($edit_faq): ?>
                <a href="faq_management.php" class="cancel-link">Cancel</a>
            <?php endif; ?>
        </form>
    </div>

    <div class="dashboard-panel">
        <h2>All FAQs (<?php echo $faq_count; ?>)</h2>
        <?php if ($faq_count === 0): ?>
            <p class="empty-note">No FAQs added yet. Use the form above to add the first one.</p>
        <?php else: ?>
            <table class="admin-table">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Question</th>
                        <th>Status</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php $i = 1; foreach ($faqs as $faq): ?>
                    <tr>
                        <td><?php echo $faq['display_order']; ?></td>
                        <td><?php echo htmlspecialchars($faq['question']); ?></td>
                        <td>
                            <span class="badge badge-<?php echo $faq['status']; ?>">
                                <?php echo ucfirst($faq['status']); ?>
                            </span>
                        </td>
                        <td class="action-links">
                            <?php if ($i > 1): ?>
                                <a href="faq_management.php?move=up&id=<?php echo $faq['faq_id']; ?>">▲</a>
                            <?php endif; ?>
                            <?php if ($i < $faq_count): ?>
                                <a href="faq_management.php?move=down&id=<?php echo $faq['faq_id']; ?>">▼</a>
                            <?php endif; ?>
                            <a href="faq_management.php?edit=<?php echo $faq['faq_id']; ?>">Edit</a>
                            <a href="faq_management.php?toggle_status=1&id=<?php echo $faq['faq_id']; ?>">
                                <?php echo $faq['status'] === 'published' ? 'Unpublish' : 'Publish'; ?>
                            </a>
                            <a href="faq_management.php?delete=1&id=<?php echo $faq['faq_id']; ?>"
                               class="delete-link"
                               onclick="return confirm('Delete this FAQ?');">Delete</a>
                        </td>
                    </tr>
                    <?php $i++; endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>

<?php include '_footer.php'; ?>
</body>
</html>