<?php
require_once '../includes/auth_check.php';
require_role('admin');
require_once '../includes/db_connect.php';
require_once '../includes/functions.php';
require_once '../includes/notifications.php';

// Generates a random, readable temporary password to hand to a learner
// after an admin-triggered reset (shown once, never stored in plain text).
function generate_temp_password() {
    $chars = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghjkmnpqrstuvwxyz23456789'; // no ambiguous chars
    $pass = '';
    for ($i = 0; $i < 10; $i++) {
        $pass .= $chars[random_int(0, strlen($chars) - 1)];
    }
    return $pass;
}

$errors = [];
$success_msg = '';
$temp_password_shown = null;

// ==================================================================
// HANDLE ACTIONS (GET: suspend / activate / delete)
// ==================================================================
if (isset($_GET['action']) && isset($_GET['id']) && in_array($_GET['action'], ['suspend', 'activate', 'delete'], true)) {
    $target_id = (int) $_GET['id'];
    $target = mysqli_fetch_assoc(mysqli_query($conn, "SELECT user_id, full_name, role FROM users WHERE user_id = $target_id"));

    // Safety: this page only ever acts on learner accounts, even if the id is tampered with.
    if (!$target || $target['role'] !== 'learner') {
        redirect_to('manage_users.php');
    }

    if ($_GET['action'] === 'suspend' || $_GET['action'] === 'activate') {
        $new_status = $_GET['action'] === 'suspend' ? 'suspended' : 'active';
        $stmt = mysqli_prepare($conn, "UPDATE users SET account_status = ? WHERE user_id = ?");
        mysqli_stmt_bind_param($stmt, "si", $new_status, $target_id);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
        log_activity($conn, ucfirst($new_status === 'suspended' ? 'suspended' : 'activated') . ' learner account',
            "Learner: {$target['full_name']} (ID {$target_id})");
        try {
            notify_account_event($conn, $target_id,
                $new_status === 'suspended' ? 'Account suspended' : 'Account reactivated',
                'Learner account of ' . $target['full_name'] . ' was ' . ($new_status === 'suspended' ? 'suspended' : 'reactivated') . '.',
                $new_status === 'active' ? 'Your account was reactivated.' : null);
        } catch (Throwable $e) { /* the change is saved */ }
        redirect_to("manage_users.php?view=$target_id");
    }

    if ($_GET['action'] === 'delete') {
        mysqli_begin_transaction($conn);
        try {
            mysqli_query($conn, "DELETE FROM certificates WHERE learner_id = $target_id");
            mysqli_query($conn, "DELETE FROM learner_competency_progress WHERE learner_id = $target_id");
            mysqli_query($conn, "DELETE FROM users WHERE user_id = $target_id");
            mysqli_commit($conn);
        } catch (Exception $e) {
            mysqli_rollback($conn);
            redirect_to("manage_users.php?view=$target_id&delete_failed=1");
        }
        log_activity($conn, 'Deleted learner account', "Learner: {$target['full_name']} (ID {$target_id})");
        try { notify_account_event($conn, $target_id, 'Account deleted', 'Learner account of ' . $target['full_name'] . ' was deleted.', null); } catch (Throwable $e) { /* already deleted */ }
        redirect_to('manage_users.php?deleted=1');
    }
}

// ==================================================================
// HANDLE EDIT PROFILE (POST)
// ==================================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'edit_profile') {
    $target_id   = (int) $_POST['user_id'];
    $full_name   = clean_input($_POST['full_name'] ?? '');
    $email_raw   = trim($_POST['email'] ?? '');
    $phone_raw   = trim($_POST['phone'] ?? '');
    $community   = clean_input($_POST['community'] ?? '');

    $email = null;
    $phone = null;

    if (empty($full_name)) {
        $errors[] = "Full name is required.";
    }

    if (!empty($email_raw)) {
        if (!filter_var($email_raw, FILTER_VALIDATE_EMAIL)) {
            $errors[] = "Please enter a valid email address.";
        } else {
            $email = strtolower($email_raw);
        }
    }

    if (!empty($phone_raw)) {
        $phone = normalize_ph_phone($phone_raw);
        if ($phone === false) {
            $errors[] = "Please enter a valid PH mobile number (e.g. 09171234567).";
        }
    }

    if (empty($email) && empty($phone)) {
        $errors[] = "The learner needs at least an email address or a phone number on file.";
    }

    if (empty($errors) && $email) {
        $stmt = mysqli_prepare($conn, "SELECT user_id FROM users WHERE email = ? AND user_id != ?");
        mysqli_stmt_bind_param($stmt, "si", $email, $target_id);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_store_result($stmt);
        if (mysqli_stmt_num_rows($stmt) > 0) {
            $errors[] = "Another account already uses this email address.";
        }
        mysqli_stmt_close($stmt);
    }

    if (empty($errors) && $phone) {
        $stmt = mysqli_prepare($conn, "SELECT user_id FROM users WHERE phone = ? AND user_id != ?");
        mysqli_stmt_bind_param($stmt, "si", $phone, $target_id);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_store_result($stmt);
        if (mysqli_stmt_num_rows($stmt) > 0) {
            $errors[] = "Another account already uses this phone number.";
        }
        mysqli_stmt_close($stmt);
    }

    if (empty($errors)) {
        $stmt = mysqli_prepare($conn,
            "UPDATE users SET full_name = ?, email = ?, phone = ?, community = ? WHERE user_id = ?"
        );
        mysqli_stmt_bind_param($stmt, "ssssi", $full_name, $email, $phone, $community, $target_id);
        if (mysqli_stmt_execute($stmt)) {
            $success_msg = "Profile updated successfully.";
            log_activity($conn, 'Updated learner profile', "Learner: {$full_name} (ID {$target_id})");
            try { notify_account_event($conn, $target_id, 'Profile updated', 'Profile of learner ' . $full_name . ' was updated.', 'Your profile details were updated by an administrator.'); } catch (Throwable $e) { /* saved */ }
        } else {
            $errors[] = "Failed to update profile.";
        }
        mysqli_stmt_close($stmt);
    }

    // Fall through to VIEW mode for this learner (whether the save succeeded or not,
    // except validation errors send them back to the edit form so nothing is lost).
    if (empty($errors)) {
        $_GET['view'] = $target_id;
    } else {
        $_GET['edit'] = $target_id;
        $_POST['_repopulate'] = true;
    }
}

// ==================================================================
// HANDLE PASSWORD RESET (POST)
// ==================================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'reset_password') {
    $target_id = (int) $_POST['user_id'];
    $target = mysqli_fetch_assoc(mysqli_query($conn, "SELECT user_id, role FROM users WHERE user_id = $target_id"));

    if (!$target || $target['role'] !== 'learner') {
        redirect_to('manage_users.php');
    }

    $new_password = generate_temp_password();
    $hashed = password_hash($new_password, PASSWORD_DEFAULT);

    $stmt = mysqli_prepare($conn, "UPDATE users SET password = ? WHERE user_id = ?");
    mysqli_stmt_bind_param($stmt, "si", $hashed, $target_id);
    if (mysqli_stmt_execute($stmt)) {
        $temp_password_shown = $new_password;
        $success_msg = "New temporary password generated. Share it with the learner securely — it will not be shown again.";
        log_activity($conn, 'Reset learner password', "Learner ID {$target_id}");
        try {
            $tn = mysqli_fetch_assoc(mysqli_query($conn, "SELECT full_name FROM users WHERE user_id = " . (int) $target_id));
            notify_account_event($conn, $target_id, 'Password reset', 'Password of learner ' . ($tn['full_name'] ?? ('#' . $target_id)) . ' was reset.', "Your password was reset by an administrator. If you did not expect this, contact your facilitator.");
        } catch (Throwable $e) { /* saved */ }
    } else {
        $errors[] = "Failed to reset password.";
    }
    mysqli_stmt_close($stmt);

    $_GET['view'] = $target_id;
}

// ==================================================================
// DETERMINE MODE: list / view / edit
// ==================================================================
$mode = 'list';
$target_id = null;

if (isset($_GET['edit'])) {
    $mode = 'edit';
    $target_id = (int) $_GET['edit'];
} elseif (isset($_GET['view'])) {
    $mode = 'view';
    $target_id = (int) $_GET['view'];
}

$target_user = null;
if ($mode === 'view' || $mode === 'edit') {
    $target_user = mysqli_fetch_assoc(mysqli_query($conn,
        "SELECT * FROM users WHERE user_id = $target_id AND role = 'learner'"
    ));
    if (!$target_user) {
        redirect_to('manage_users.php');
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Learner Management - DigiSkil</title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="../assets/css/admin.css">
</head>
<body>

<?php include '_sidebar.php'; ?>

    <h1>Learner Management</h1>
    <p class="welcome-text">View, edit, and manage learner accounts.</p>

    <?php if (!empty($errors)): ?>
        <div class="error-box">
            <ul><?php foreach ($errors as $e) echo "<li>" . htmlspecialchars($e) . "</li>"; ?></ul>
        </div>
    <?php endif; ?>

    <?php if ($success_msg): ?>
        <div class="success-box">
            <?php echo htmlspecialchars($success_msg); ?>
            <?php if ($temp_password_shown): ?>
                <br>Temporary password: <code style="font-size:1.05em;"><?php echo htmlspecialchars($temp_password_shown); ?></code>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <?php if (isset($_GET['deleted'])): ?>
        <div class="success-box">Learner account deleted.</div>
    <?php endif; ?>

    <?php if (isset($_GET['delete_failed'])): ?>
        <div class="error-box">Could not delete this account. Please try again.</div>
    <?php endif; ?>

    <?php
    // ==============================================================
    // MODE: LIST
    // ==============================================================
    if ($mode === 'list'):
        $q = trim($_GET['q'] ?? '');
        $status_filter = $_GET['status'] ?? 'all';
        $sort = $_GET['sort'] ?? 'name_asc';

        $where = ["role = 'learner'"];
        $params = [];
        $types = '';

        if ($q !== '') {
            $where[] = "(full_name LIKE ? OR username LIKE ? OR email LIKE ? OR phone LIKE ?)";
            $like = "%$q%";
            $params = array_merge($params, [$like, $like, $like, $like]);
            $types .= 'ssss';
        }
        if ($status_filter === 'active' || $status_filter === 'suspended') {
            $where[] = "account_status = ?";
            $params[] = $status_filter;
            $types .= 's';
        }

        $order_dir = $sort === 'name_desc' ? 'DESC' : 'ASC';

        $sql = "SELECT user_id, full_name, username, email, phone, community, account_status, created_at,
                       (SELECT COUNT(*) FROM learner_competency_progress lcp
                         WHERE lcp.learner_id = users.user_id AND lcp.status = 'mastered') AS mastered_count
                FROM users
                WHERE " . implode(' AND ', $where) . "
                ORDER BY full_name $order_dir";

        $stmt = mysqli_prepare($conn, $sql);
        if ($types !== '') {
            mysqli_stmt_bind_param($stmt, $types, ...$params);
        }
        mysqli_stmt_execute($stmt);
        $learners = mysqli_stmt_get_result($stmt);
        $learner_count = mysqli_num_rows($learners);
    ?>
        <div class="dashboard-panel" style="margin-bottom:24px;">
            <form method="GET" action="manage_users.php" class="stacked-form" style="display:flex; gap:12px; align-items:flex-end; flex-wrap:wrap;">
                <div style="flex:1; min-width:220px;">
                    <label>Search</label>
                    <input type="text" name="q" placeholder="Name, username, email, or phone"
                           value="<?php echo htmlspecialchars($q); ?>">
                </div>
                <div style="min-width:180px;">
                    <label>Status</label>
                    <select name="status">
                        <option value="all" <?php echo $status_filter === 'all' ? 'selected' : ''; ?>>All</option>
                        <option value="active" <?php echo $status_filter === 'active' ? 'selected' : ''; ?>>Active</option>
                        <option value="suspended" <?php echo $status_filter === 'suspended' ? 'selected' : ''; ?>>Suspended</option>
                    </select>
                </div>
                <div style="min-width:180px;">
                    <label>Sort by Name</label>
                    <select name="sort">
                        <option value="name_asc" <?php echo $sort === 'name_asc' ? 'selected' : ''; ?>>A &rarr; Z</option>
                        <option value="name_desc" <?php echo $sort === 'name_desc' ? 'selected' : ''; ?>>Z &rarr; A</option>
                    </select>
                </div>
                <button type="submit">Filter</button>
                <?php if ($q !== '' || $status_filter !== 'all' || $sort !== 'name_asc'): ?>
                    <a href="manage_users.php" class="cancel-link">Clear</a>
                <?php endif; ?>
            </form>
        </div>

        <div class="dashboard-panel">
            <h2>Learners (<?php echo $learner_count; ?>)</h2>
            <?php if ($learner_count > 0): ?>
                <table class="admin-table">
                    <thead>
                        <tr>
                            <th>Name</th>
                            <th>Username</th>
                            <th>Contact</th>
                            <th>Community</th>
                            <th>Skills Mastered</th>
                            <th>Status</th>
                            <th>Registered</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php while ($row = mysqli_fetch_assoc($learners)): ?>
                        <tr>
                            <td><strong><?php echo htmlspecialchars($row['full_name']); ?></strong></td>
                            <td><?php echo htmlspecialchars($row['username']); ?></td>
                            <td><?php echo htmlspecialchars($row['email'] ?: $row['phone'] ?: '—'); ?></td>
                            <td><?php echo htmlspecialchars($row['community'] ?: '—'); ?></td>
                            <td><?php echo (int) $row['mastered_count']; ?></td>
                            <td>
                                <span class="badge <?php echo $row['account_status'] === 'active' ? 'badge-published' : 'badge-suspended'; ?>">
                                    <?php echo ucfirst($row['account_status']); ?>
                                </span>
                            </td>
                            <td><?php echo date('M d, Y', strtotime($row['created_at'])); ?></td>
                            <td class="action-links">
                                <a href="manage_users.php?view=<?php echo $row['user_id']; ?>">View</a>
                                <a href="manage_users.php?edit=<?php echo $row['user_id']; ?>">Edit</a>
                                <?php if ($row['account_status'] === 'active'): ?>
                                    <a href="manage_users.php?action=suspend&id=<?php echo $row['user_id']; ?>"
                                       onclick="return confirm('Suspend this learner? They will not be able to log in.');">Suspend</a>
                                <?php else: ?>
                                    <a href="manage_users.php?action=activate&id=<?php echo $row['user_id']; ?>"
                                       onclick="return confirm('Reactivate this learner?');">Activate</a>
                                <?php endif; ?>
                                <a href="manage_users.php?action=delete&id=<?php echo $row['user_id']; ?>"
                                   class="delete-link"
                                   onclick="return confirm('Delete this learner account? This also removes their progress and certificates, and cannot be undone.');">Delete</a>
                            </td>
                        </tr>
                        <?php endwhile; ?>
                    </tbody>
                </table>
            <?php else: ?>
                <p class="empty-note">No learners match your search.</p>
            <?php endif; ?>
        </div>
    <?php
    // ==============================================================
    // MODE: EDIT
    // ==============================================================
    elseif ($mode === 'edit'):
        $repop = isset($_POST['_repopulate']);
    ?>
        <p class="breadcrumb">
            <a href="manage_users.php">Learner Management</a> &raquo; Edit Profile
        </p>
        <div class="dashboard-panel">
            <h2>Edit Profile — <?php echo htmlspecialchars($target_user['full_name']); ?></h2>
            <form method="POST" action="manage_users.php" class="stacked-form">
                <input type="hidden" name="action" value="edit_profile">
                <input type="hidden" name="user_id" value="<?php echo $target_user['user_id']; ?>">

                <label>Full Name</label>
                <input type="text" name="full_name" required
                       value="<?php echo htmlspecialchars($repop ? ($_POST['full_name'] ?? '') : $target_user['full_name']); ?>">

                <label>Email</label>
                <input type="text" name="email" placeholder="learner@example.com"
                       value="<?php echo htmlspecialchars($repop ? ($_POST['email'] ?? '') : ($target_user['email'] ?? '')); ?>">

                <label>Phone</label>
                <input type="text" name="phone" placeholder="09XXXXXXXXX"
                       value="<?php echo htmlspecialchars($repop ? ($_POST['phone'] ?? '') : ($target_user['phone'] ?? '')); ?>">

                <label>Community / Address</label>
                <input type="text" name="community"
                       value="<?php echo htmlspecialchars($repop ? ($_POST['community'] ?? '') : ($target_user['community'] ?? '')); ?>">

                <button type="submit">Save Changes</button>
                <a href="manage_users.php?view=<?php echo $target_user['user_id']; ?>" class="cancel-link">Cancel</a>
            </form>
        </div>
    <?php
    // ==============================================================
    // MODE: VIEW
    // ==============================================================
    else:
        $progress = mysqli_query($conn,
            "SELECT lcp.status, comp.title AS competency_title, m.title AS module_title
             FROM learner_competency_progress lcp
             JOIN competencies comp ON lcp.competency_id = comp.competency_id
             JOIN modules m ON comp.module_id = m.module_id
             WHERE lcp.learner_id = " . (int) $target_user['user_id'] . "
             ORDER BY m.title ASC, comp.display_order ASC"
        );
        $progress_rows = mysqli_fetch_all($progress, MYSQLI_ASSOC);

        $certificates = mysqli_query($conn,
            "SELECT c.certificate_code, c.issued_at, m.title AS module_title
             FROM module_certificates c
             JOIN modules m ON c.module_id = m.module_id
             WHERE c.learner_id = " . (int) $target_user['user_id'] . "
             ORDER BY c.issued_at DESC"
        );
        $certificate_rows = mysqli_fetch_all($certificates, MYSQLI_ASSOC);
    ?>
        <p class="breadcrumb">
            <a href="manage_users.php">Learner Management</a> &raquo; <?php echo htmlspecialchars($target_user['full_name']); ?>
        </p>

        <div class="dashboard-panel" style="margin-bottom:24px;">
            <div class="profile-header-row">
                <h2><?php echo htmlspecialchars($target_user['full_name']); ?></h2>
                <span class="badge <?php echo $target_user['account_status'] === 'active' ? 'badge-published' : 'badge-suspended'; ?>">
                    <?php echo ucfirst($target_user['account_status']); ?>
                </span>
            </div>

            <div class="detail-grid">
                <div class="detail-item">
                    <span class="detail-label">Username</span>
                    <span class="detail-value"><?php echo htmlspecialchars($target_user['username']); ?></span>
                </div>
                <div class="detail-item">
                    <span class="detail-label">Email</span>
                    <span class="detail-value"><?php echo htmlspecialchars($target_user['email'] ?: '—'); ?></span>
                </div>
                <div class="detail-item">
                    <span class="detail-label">Phone</span>
                    <span class="detail-value"><?php echo htmlspecialchars($target_user['phone'] ?: '—'); ?></span>
                </div>
                <div class="detail-item">
                    <span class="detail-label">Community / Address</span>
                    <span class="detail-value"><?php echo htmlspecialchars($target_user['community'] ?: '—'); ?></span>
                </div>
                <div class="detail-item">
                    <span class="detail-label">Registered</span>
                    <span class="detail-value"><?php echo date('M d, Y', strtotime($target_user['created_at'])); ?></span>
                </div>
            </div>

            <div class="profile-actions">
                <a href="manage_users.php?edit=<?php echo $target_user['user_id']; ?>" class="btn-secondary">Edit Profile</a>
                <?php if ($target_user['account_status'] === 'active'): ?>
                    <a href="manage_users.php?action=suspend&id=<?php echo $target_user['user_id']; ?>"
                       class="btn-secondary"
                       onclick="return confirm('Suspend this learner? They will not be able to log in.');">Suspend Account</a>
                <?php else: ?>
                    <a href="manage_users.php?action=activate&id=<?php echo $target_user['user_id']; ?>"
                       class="btn-secondary"
                       onclick="return confirm('Reactivate this learner?');">Activate Account</a>
                <?php endif; ?>
                <form method="POST" action="manage_users.php?view=<?php echo $target_user['user_id']; ?>"
                      onsubmit="return confirm('Generate a new password for this learner? Their current password will stop working immediately.');">
                    <input type="hidden" name="action" value="reset_password">
                    <input type="hidden" name="user_id" value="<?php echo $target_user['user_id']; ?>">
                    <button type="submit" class="btn-secondary">Reset Password</button>
                </form>
                <a href="manage_users.php?action=delete&id=<?php echo $target_user['user_id']; ?>"
                   class="btn-danger"
                   onclick="return confirm('Delete this learner account? This also removes their progress and certificates, and cannot be undone.');">Delete Account</a>
            </div>
        </div>

        <div class="dashboard-panel" style="margin-bottom:24px;">
            <h2>Progress Summary</h2>
            <?php if (count($progress_rows) > 0): ?>
                <table class="admin-table">
                    <thead>
                        <tr>
                            <th>Course</th>
                            <th>Competency</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($progress_rows as $p): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($p['module_title']); ?></td>
                            <td><?php echo htmlspecialchars($p['competency_title']); ?></td>
                            <td>
                                <span class="badge <?php echo $p['status'] === 'mastered' ? 'badge-published' : 'badge-draft'; ?>">
                                    <?php echo ucfirst(str_replace('_', ' ', $p['status'])); ?>
                                </span>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php else: ?>
                <p class="empty-note">This learner hasn't started any competencies yet.</p>
            <?php endif; ?>
        </div>

        <div class="dashboard-panel">
            <h2>Certificates</h2>
            <?php if (count($certificate_rows) > 0): ?>
                <table class="admin-table">
                    <thead>
                        <tr>
                            <th>Course</th>
                            <th>Code</th>
                            <th>Issued</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($certificate_rows as $c): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($c['module_title']); ?></td>
                            <td><code><?php echo htmlspecialchars($c['certificate_code']); ?></code></td>
                            <td><?php echo date('M d, Y', strtotime($c['issued_at'])); ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php else: ?>
                <p class="empty-note">No certificates issued to this learner yet.</p>
            <?php endif; ?>
        </div>
    <?php endif; ?>

<?php include '_footer.php'; ?>
</body>
</html>