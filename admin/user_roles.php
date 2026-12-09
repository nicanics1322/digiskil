<?php
require_once '../includes/auth_check.php';
require_role('admin');
require_once '../includes/db_connect.php';
require_once '../includes/functions.php';
require_once '../includes/notifications.php';

// Generates a random, readable temporary password to hand to a staff
// member after an admin-triggered reset (shown once, never stored in plain text).
function generate_temp_password() {
    $chars = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghjkmnpqrstuvwxyz23456789'; // no ambiguous chars
    $pass = '';
    for ($i = 0; $i < 10; $i++) {
        $pass .= $chars[random_int(0, strlen($chars) - 1)];
    }
    return $pass;
}

// Counts how many active admin accounts exist besides the given id, so
// the last remaining admin can never be demoted, suspended, or deleted
// and lock everyone out of the System section.
function other_active_admin_count($conn, $exclude_id) {
    $stmt = mysqli_prepare($conn,
        "SELECT COUNT(*) AS total FROM users WHERE role = 'admin' AND account_status = 'active' AND user_id != ?"
    );
    mysqli_stmt_bind_param($stmt, "i", $exclude_id);
    mysqli_stmt_execute($stmt);
    $total = (int) mysqli_stmt_get_result($stmt)->fetch_assoc()['total'];
    mysqli_stmt_close($stmt);
    return $total;
}

$errors = [];
$success_msg = '';
$temp_password_shown = null;
$current_admin_id = (int) $_SESSION['user_id'];

// ==================================================================
// HANDLE ACTIONS (GET: suspend / activate / delete)
// ==================================================================
if (isset($_GET['action']) && isset($_GET['id']) && in_array($_GET['action'], ['suspend', 'activate', 'delete'], true)) {
    $target_id = (int) $_GET['id'];
    $target = mysqli_fetch_assoc(mysqli_query($conn, "SELECT user_id, full_name, role FROM users WHERE user_id = $target_id"));

    // Safety: this page only ever acts on admin/facilitator accounts, even if the id is tampered with.
    if (!$target || !in_array($target['role'], ['admin', 'facilitator', 'learner'], true)) {
        redirect_to('user_roles.php');
    }

    // Safety: never let an admin suspend or delete their own account, or
    // remove the last active admin, from this page.
    $is_self = $target_id === $current_admin_id;
    $is_last_admin = $target['role'] === 'admin' && other_active_admin_count($conn, $target_id) === 0;

    if (($_GET['action'] === 'suspend' || $_GET['action'] === 'delete') && ($is_self || $is_last_admin)) {
        redirect_to('user_roles.php?blocked=1');
    }

    if ($_GET['action'] === 'suspend' || $_GET['action'] === 'activate') {
        $new_status = $_GET['action'] === 'suspend' ? 'suspended' : 'active';
        $stmt = mysqli_prepare($conn, "UPDATE users SET account_status = ? WHERE user_id = ?");
        mysqli_stmt_bind_param($stmt, "si", $new_status, $target_id);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
        log_activity($conn, ($new_status === 'suspended' ? 'Suspended' : 'Activated') . ' ' . $target['role'] . ' account',
            "{$target['full_name']} (ID {$target_id})");
        try {
            notify_account_event($conn, $target_id,
                $new_status === 'suspended' ? 'Account suspended' : 'Account reactivated',
                ucfirst($target['role']) . ' account of ' . $target['full_name'] . ' was ' . ($new_status === 'suspended' ? 'suspended' : 'reactivated') . '.',
                $new_status === 'active' ? 'Your account was reactivated.' : null);
        } catch (Throwable $e) { /* the change is saved */ }
        redirect_to("user_roles.php?view=$target_id");
    }

    if ($_GET['action'] === 'delete') {
        $stmt = mysqli_prepare($conn, "DELETE FROM users WHERE user_id = ?");
        mysqli_stmt_bind_param($stmt, "i", $target_id);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
        log_activity($conn, 'Deleted ' . $target['role'] . ' account', "{$target['full_name']} (ID {$target_id})");
        try { notify_account_event($conn, $target_id, 'Account deleted', ucfirst($target['role']) . ' account of ' . $target['full_name'] . ' was deleted.', null); } catch (Throwable $e) { /* already deleted */ }
        redirect_to('user_roles.php?deleted=1');
    }
}

// ==================================================================
// HANDLE CREATE ACCOUNT (POST)
// ==================================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'create') {
    $full_name = clean_input($_POST['full_name'] ?? '');
    $username  = clean_input($_POST['username'] ?? '');
    $email_raw = trim($_POST['email'] ?? '');
    $phone_raw = trim($_POST['phone'] ?? '');
    $community = clean_input($_POST['community'] ?? '');
    $role_input = $_POST['role'] ?? '';
    $role      = in_array($role_input, ['admin', 'learner'], true) ? $role_input : 'facilitator';
    $password  = $_POST['password'] ?? '';

    $email = null;
    $phone = null;

    if (empty($full_name)) {
        $errors[] = "Full name is required.";
    }

    if (empty($username)) {
        $errors[] = "Please choose a username.";
    } elseif (!preg_match('/^[a-zA-Z0-9_]{3,30}$/', $username)) {
        $errors[] = "Username must be 3-30 characters and can only contain letters, numbers, and underscores.";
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
        $errors[] = "The account needs at least an email address or a phone number on file.";
    }

    if (strlen($password) < 8) {
        $errors[] = "Password must be at least 8 characters long.";
    }

    if (empty($errors)) {
        $stmt = mysqli_prepare($conn, "SELECT user_id FROM users WHERE username = ?");
        mysqli_stmt_bind_param($stmt, "s", $username);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_store_result($stmt);
        if (mysqli_stmt_num_rows($stmt) > 0) {
            $errors[] = "This username is already taken.";
        }
        mysqli_stmt_close($stmt);
    }

    if (empty($errors) && $email) {
        $stmt = mysqli_prepare($conn, "SELECT user_id FROM users WHERE email = ?");
        mysqli_stmt_bind_param($stmt, "s", $email);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_store_result($stmt);
        if (mysqli_stmt_num_rows($stmt) > 0) {
            $errors[] = "Another account already uses this email address.";
        }
        mysqli_stmt_close($stmt);
    }

    if (empty($errors)) {
        $hashed = password_hash($password, PASSWORD_DEFAULT);
        $stmt = mysqli_prepare($conn,
            "INSERT INTO users (full_name, username, email, phone, password, role, community, is_verified)
             VALUES (?, ?, ?, ?, ?, ?, ?, 1)"
        );
        mysqli_stmt_bind_param($stmt, "sssssss", $full_name, $username, $email, $phone, $hashed, $role, $community);
        if (mysqli_stmt_execute($stmt)) {
            $new_id = mysqli_insert_id($conn);
            log_activity($conn, 'Created ' . $role . ' account', "{$full_name} (ID {$new_id})");
            try { notify_account_event($conn, $new_id, 'Account created', 'New ' . $role . ' account created for ' . $full_name . '.', null); } catch (Throwable $e) { /* created */ }
            mysqli_stmt_close($stmt);
            redirect_to("user_roles.php?created=1&view=$new_id");
        } else {
            $errors[] = "Failed to create account.";
        }
        mysqli_stmt_close($stmt);
    }

    if (!empty($errors)) {
        $_POST['_repopulate'] = true;
    }
}

// ==================================================================
// HANDLE EDIT PROFILE / ROLE (POST)
// ==================================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'edit_profile') {
    $target_id = (int) $_POST['user_id'];
    $existing  = mysqli_fetch_assoc(mysqli_query($conn, "SELECT role FROM users WHERE user_id = $target_id"));

    $full_name = clean_input($_POST['full_name'] ?? '');
    $email_raw = trim($_POST['email'] ?? '');
    $phone_raw = trim($_POST['phone'] ?? '');
    $new_role_input = $_POST['role'] ?? '';
    $new_role  = in_array($new_role_input, ['admin', 'learner'], true) ? $new_role_input : 'facilitator';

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
        $errors[] = "The account needs at least an email address or a phone number on file.";
    }

    // Safety: block demoting the last active admin away from the admin role.
    if ($existing && $existing['role'] === 'admin' && $new_role !== 'admin'
        && ($target_id === $current_admin_id || other_active_admin_count($conn, $target_id) === 0)) {
        $errors[] = "This is the only active admin account, so its role can't be changed.";
        $new_role = 'admin';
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

    if (empty($errors)) {
        $stmt = mysqli_prepare($conn,
            "UPDATE users SET full_name = ?, email = ?, phone = ?, role = ? WHERE user_id = ?"
        );
        mysqli_stmt_bind_param($stmt, "ssssi", $full_name, $email, $phone, $new_role, $target_id);
        if (mysqli_stmt_execute($stmt)) {
            $success_msg = "Account updated successfully.";
            log_activity($conn, 'Updated ' . $new_role . ' account', "{$full_name} (ID {$target_id})");
            try {
                $role_changed = $existing && $existing['role'] !== $new_role;
                notify_account_event($conn, $target_id, $role_changed ? 'Account role changed' : 'Account updated',
                    $role_changed
                        ? 'The role of ' . $full_name . ' was changed from ' . $existing['role'] . ' to ' . $new_role . '.'
                        : ucfirst($new_role) . ' account of ' . $full_name . ' was updated.',
                    $role_changed ? 'Your account role was changed to ' . $new_role . '. Sign in again to see what you can access.'
                                  : 'Your account details were updated by an administrator.');
            } catch (Throwable $e) { /* saved */ }
        } else {
            $errors[] = "Failed to update account.";
        }
        mysqli_stmt_close($stmt);
    }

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
    $target = mysqli_fetch_assoc(mysqli_query($conn, "SELECT user_id, full_name, role FROM users WHERE user_id = $target_id"));

    if (!$target || !in_array($target['role'], ['admin', 'facilitator', 'learner'], true)) {
        redirect_to('user_roles.php');
    }

    $new_password = generate_temp_password();
    $hashed = password_hash($new_password, PASSWORD_DEFAULT);

    $stmt = mysqli_prepare($conn, "UPDATE users SET password = ? WHERE user_id = ?");
    mysqli_stmt_bind_param($stmt, "si", $hashed, $target_id);
    if (mysqli_stmt_execute($stmt)) {
        $temp_password_shown = $new_password;
        $success_msg = "New temporary password generated. Share it with them securely — it will not be shown again.";
        log_activity($conn, 'Reset ' . $target['role'] . ' password', "{$target['full_name']} (ID {$target_id})");
        try { notify_account_event($conn, $target_id, 'Password reset', 'Password of ' . $target['role'] . ' ' . $target['full_name'] . ' was reset.', "Your password was reset by an administrator. If you did not expect this, contact your facilitator."); } catch (Throwable $e) { /* saved */ }
    } else {
        $errors[] = "Failed to reset password.";
    }
    mysqli_stmt_close($stmt);

    $_GET['view'] = $target_id;
}

// ==================================================================
// DETERMINE MODE: list / create / view / edit
// ==================================================================
$mode = 'list';
$target_id = null;

if (isset($_GET['create'])) {
    $mode = 'create';
} elseif (isset($_GET['edit'])) {
    $mode = 'edit';
    $target_id = (int) $_GET['edit'];
} elseif (isset($_GET['view'])) {
    $mode = 'view';
    $target_id = (int) $_GET['view'];
}

$target_user = null;
if ($mode === 'view' || $mode === 'edit') {
    $target_user = mysqli_fetch_assoc(mysqli_query($conn,
        "SELECT * FROM users WHERE user_id = $target_id AND role IN ('admin', 'facilitator', 'learner')"
    ));
    if (!$target_user) {
        redirect_to('user_roles.php');
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>User Roles - DigiSkil</title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="../assets/css/admin.css?v=new-account-btn-20261204">
    <style>
        /* "+ New Account" button (kept here so this page works even if admin.css is cached) */
        .btn-new-account { display:inline-block; margin-left:auto; padding:11px 22px; background-color:#0284c7; color:#fff !important; border:none; border-radius:8px; font-family:inherit; font-size:15px; font-weight:600; line-height:normal; text-decoration:none !important; white-space:nowrap; cursor:pointer; }
        .btn-new-account:hover, .btn-new-account:visited:hover { background-color:#0369a1; color:#fff !important; }
        .btn-new-account:visited { color:#fff !important; }
    </style>
</head>
<body>

<?php include '_sidebar.php'; ?>

    <div class="dashboard-header">
        <h1>User Roles</h1>
        <p>Manage admin, facilitator, and student accounts and what role each one holds.</p>
    </div>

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

    <?php if (isset($_GET['created'])): ?>
        <div class="success-box">Account created successfully.</div>
    <?php endif; ?>

    <?php if (isset($_GET['deleted'])): ?>
        <div class="success-box">Account deleted.</div>
    <?php endif; ?>

    <?php if (isset($_GET['blocked'])): ?>
        <div class="error-box">That account can't be suspended or deleted — you can't act on your own account, and the last active admin must stay active.</div>
    <?php endif; ?>

    <?php
    // ==============================================================
    // MODE: LIST
    // ==============================================================
    if ($mode === 'list'):
        $q = trim($_GET['q'] ?? '');
        $role_filter = $_GET['role'] ?? 'all';

        $where = ["role IN ('admin', 'facilitator', 'learner')"];
        $params = [];
        $types = '';

        if ($q !== '') {
            $where[] = "(full_name LIKE ? OR username LIKE ? OR email LIKE ? OR phone LIKE ?)";
            $like = "%$q%";
            $params = array_merge($params, [$like, $like, $like, $like]);
            $types .= 'ssss';
        }
        if (in_array($role_filter, ['admin', 'facilitator', 'learner'], true)) {
            $where[] = "role = ?";
            $params[] = $role_filter;
            $types .= 's';
        }

        $sql = "SELECT user_id, full_name, username, email, phone, role, account_status, created_at
                FROM users
                WHERE " . implode(' AND ', $where) . "
                ORDER BY role ASC, created_at DESC";

        $stmt = mysqli_prepare($conn, $sql);
        if ($types !== '') {
            mysqli_stmt_bind_param($stmt, $types, ...$params);
        }
        mysqli_stmt_execute($stmt);
        $staff = mysqli_stmt_get_result($stmt)->fetch_all(MYSQLI_ASSOC);
        mysqli_stmt_close($stmt);

        $admin_count = mysqli_fetch_assoc(mysqli_query($conn,
            "SELECT COUNT(*) AS total FROM users WHERE role = 'admin'"))['total'];
        $facilitator_count = mysqli_fetch_assoc(mysqli_query($conn,
            "SELECT COUNT(*) AS total FROM users WHERE role = 'facilitator'"))['total'];
        $learner_count = mysqli_fetch_assoc(mysqli_query($conn,
            "SELECT COUNT(*) AS total FROM users WHERE role = 'learner'"))['total'];
    ?>
        <div class="stat-grid">
            <div class="stat-card">
                <span class="stat-number"><?php echo $admin_count; ?></span>
                <span class="stat-label">Admins</span>
            </div>
            <div class="stat-card">
                <span class="stat-number"><?php echo $facilitator_count; ?></span>
                <span class="stat-label">Facilitators</span>
            </div>
            <div class="stat-card">
                <span class="stat-number"><?php echo $learner_count; ?></span>
                <span class="stat-label">Students</span>
            </div>
        </div>

        <div class="dashboard-panel" style="margin-bottom:24px;">
            <form method="GET" action="user_roles.php" class="stacked-form" style="display:flex; gap:12px; align-items:flex-end; flex-wrap:wrap;">
                <div style="flex:1; min-width:220px;">
                    <label>Search</label>
                    <input type="text" name="q" placeholder="Name, username, email, or phone"
                           value="<?php echo htmlspecialchars($q); ?>">
                </div>
                <div style="min-width:180px;">
                    <label>Role</label>
                    <select name="role">
                        <option value="all" <?php echo $role_filter === 'all' ? 'selected' : ''; ?>>All roles</option>
                        <option value="admin" <?php echo $role_filter === 'admin' ? 'selected' : ''; ?>>Admin</option>
                        <option value="facilitator" <?php echo $role_filter === 'facilitator' ? 'selected' : ''; ?>>Facilitator</option>
                        <option value="learner" <?php echo $role_filter === 'learner' ? 'selected' : ''; ?>>Student</option>
                    </select>
                </div>
                <button type="submit">Filter</button>
                <?php if ($q !== '' || $role_filter !== 'all'): ?>
                    <a href="user_roles.php" class="cancel-link">Clear</a>
                <?php endif; ?>
                <a href="user_roles.php?create=1" class="btn-new-account">+ New Account</a>
            </form>
        </div>

        <div class="dashboard-panel">
            <h2>Accounts (<?php echo count($staff); ?>)</h2>
            <?php if (count($staff) > 0): ?>
                <table class="admin-table">
                    <thead>
                        <tr>
                            <th>Name</th>
                            <th>Contact</th>
                            <th>Role</th>
                            <th>Status</th>
                            <th>Added</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($staff as $s): ?>
                        <tr>
                            <td><strong><?php echo htmlspecialchars($s['full_name']); ?></strong><br>
                                <span style="color:#94a3b8; font-size:13px;"><?php echo htmlspecialchars($s['username']); ?></span>
                                <?php if ($s['user_id'] === $current_admin_id): ?>
                                    <span class="badge badge-published" style="margin-left:4px;">You</span>
                                <?php endif; ?>
                            </td>
                            <td><?php echo htmlspecialchars($s['email'] ?: ($s['phone'] ?: '—')); ?></td>
                            <td><?php echo $s['role'] === 'learner' ? 'Student' : ucfirst($s['role']); ?></td>
                            <td>
                                <span class="badge <?php echo $s['account_status'] === 'active' ? 'badge-published' : 'badge-suspended'; ?>">
                                    <?php echo ucfirst($s['account_status']); ?>
                                </span>
                            </td>
                            <td><?php echo date('M d, Y', strtotime($s['created_at'])); ?></td>
                            <td class="action-links">
                                <a href="user_roles.php?view=<?php echo $s['user_id']; ?>">View</a>
                                <a href="user_roles.php?edit=<?php echo $s['user_id']; ?>">Edit</a>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php else: ?>
                <p class="empty-note">No accounts match your search.</p>
            <?php endif; ?>
        </div>
    <?php
    // ==============================================================
    // MODE: CREATE
    // ==============================================================
    elseif ($mode === 'create'):
        $repop = isset($_POST['_repopulate']);
    ?>
        <p class="breadcrumb">
            <a href="user_roles.php">User Roles</a> &raquo; New Account
        </p>
        <div class="dashboard-panel">
            <h2>New Admin / Facilitator Account</h2>
            <form method="POST" action="user_roles.php" class="stacked-form">
                <input type="hidden" name="action" value="create">

                <label>Full Name</label>
                <input type="text" name="full_name" required
                       value="<?php echo htmlspecialchars($repop ? ($_POST['full_name'] ?? '') : ''); ?>">

                <label>Username</label>
                <input type="text" name="username" required
                       value="<?php echo htmlspecialchars($repop ? ($_POST['username'] ?? '') : ''); ?>">

                <label>Email</label>
                <input type="text" name="email" placeholder="name@example.com"
                       value="<?php echo htmlspecialchars($repop ? ($_POST['email'] ?? '') : ''); ?>">

                <label>Phone</label>
                <input type="text" name="phone" placeholder="09XXXXXXXXX"
                       value="<?php echo htmlspecialchars($repop ? ($_POST['phone'] ?? '') : ''); ?>">

                <label>Role</label>
                <select name="role" id="create_role" onchange="document.getElementById('create_community_field').style.display = this.value === 'learner' ? 'block' : 'none';">
                    <option value="facilitator" <?php echo (!$repop || ($_POST['role'] ?? '') === 'facilitator') ? 'selected' : ''; ?>>Facilitator</option>
                    <option value="admin" <?php echo ($repop && ($_POST['role'] ?? '') === 'admin') ? 'selected' : ''; ?>>Admin</option>
                    <option value="learner" <?php echo ($repop && ($_POST['role'] ?? '') === 'learner') ? 'selected' : ''; ?>>Student</option>
                </select>

                <div id="create_community_field" style="display:<?php echo ($repop && ($_POST['role'] ?? '') === 'learner') ? 'block' : 'none'; ?>;">
                    <label>Community / Address</label>
                    <input type="text" name="community"
                           value="<?php echo htmlspecialchars($repop ? ($_POST['community'] ?? '') : ''); ?>">
                </div>

                <label>Temporary Password</label>
                <input type="text" name="password" required placeholder="At least 8 characters">

                <button type="submit">Create Account</button>
                <a href="user_roles.php" class="cancel-link">Cancel</a>
            </form>
        </div>
    <?php
    // ==============================================================
    // MODE: EDIT
    // ==============================================================
    elseif ($mode === 'edit'):
        $repop = isset($_POST['_repopulate']);
        $is_last_admin = $target_user['role'] === 'admin'
            && ($target_user['user_id'] === $current_admin_id || other_active_admin_count($conn, $target_user['user_id']) === 0);
    ?>
        <p class="breadcrumb">
            <a href="user_roles.php">User Roles</a> &raquo; Edit <?php echo htmlspecialchars($target_user['full_name']); ?>
        </p>
        <div class="dashboard-panel">
            <h2>Edit Account — <?php echo htmlspecialchars($target_user['full_name']); ?></h2>
            <form method="POST" action="user_roles.php" class="stacked-form">
                <input type="hidden" name="action" value="edit_profile">
                <input type="hidden" name="user_id" value="<?php echo $target_user['user_id']; ?>">

                <label>Full Name</label>
                <input type="text" name="full_name" required
                       value="<?php echo htmlspecialchars($repop ? ($_POST['full_name'] ?? '') : $target_user['full_name']); ?>">

                <label>Email</label>
                <input type="text" name="email" placeholder="name@example.com"
                       value="<?php echo htmlspecialchars($repop ? ($_POST['email'] ?? '') : ($target_user['email'] ?? '')); ?>">

                <label>Phone</label>
                <input type="text" name="phone" placeholder="09XXXXXXXXX"
                       value="<?php echo htmlspecialchars($repop ? ($_POST['phone'] ?? '') : ($target_user['phone'] ?? '')); ?>">

                <label>Role</label>
                <select name="role" <?php echo $is_last_admin ? 'disabled' : ''; ?>>
                    <option value="facilitator" <?php echo $target_user['role'] === 'facilitator' ? 'selected' : ''; ?>>Facilitator</option>
                    <option value="admin" <?php echo $target_user['role'] === 'admin' ? 'selected' : ''; ?>>Admin</option>
                    <option value="learner" <?php echo $target_user['role'] === 'learner' ? 'selected' : ''; ?>>Student</option>
                </select>
                <?php if ($is_last_admin): ?>
                    <p class="empty-note">This is the only active admin account, so its role is locked.</p>
                    <input type="hidden" name="role" value="admin">
                <?php endif; ?>

                <button type="submit">Save Changes</button>
                <a href="user_roles.php?view=<?php echo $target_user['user_id']; ?>" class="cancel-link">Cancel</a>
            </form>
        </div>
    <?php
    // ==============================================================
    // MODE: VIEW
    // ==============================================================
    else:
        $is_self = $target_user['user_id'] === $current_admin_id;
        $is_last_admin = $target_user['role'] === 'admin' && other_active_admin_count($conn, $target_user['user_id']) === 0;
        $can_suspend_or_delete = !$is_self && !$is_last_admin;
    ?>
        <p class="breadcrumb">
            <a href="user_roles.php">User Roles</a> &raquo; <?php echo htmlspecialchars($target_user['full_name']); ?>
        </p>

        <div class="dashboard-panel">
            <h2>
                <?php echo htmlspecialchars($target_user['full_name']); ?>
                <span class="badge <?php echo $target_user['account_status'] === 'active' ? 'badge-published' : 'badge-suspended'; ?>" style="margin-left:8px;">
                    <?php echo ucfirst($target_user['account_status']); ?>
                </span>
                <span class="badge badge-archived" style="margin-left:4px;"><?php echo $target_user['role'] === 'learner' ? 'Student' : ucfirst($target_user['role']); ?></span>
            </h2>
            <p><strong>Username:</strong> <?php echo htmlspecialchars($target_user['username']); ?></p>
            <p><strong>Email:</strong> <?php echo htmlspecialchars($target_user['email'] ?: '—'); ?></p>
            <p><strong>Phone:</strong> <?php echo htmlspecialchars($target_user['phone'] ?: '—'); ?></p>
            <p><strong>Added:</strong> <?php echo date('M d, Y', strtotime($target_user['created_at'])); ?></p>

            <div class="action-links" style="margin-top:16px;">
                <a href="user_roles.php?edit=<?php echo $target_user['user_id']; ?>">Edit Account</a>
                <?php if ($can_suspend_or_delete): ?>
                    <?php if ($target_user['account_status'] === 'active'): ?>
                        <a href="user_roles.php?action=suspend&id=<?php echo $target_user['user_id']; ?>"
                           onclick="return confirm('Suspend this account? They will not be able to log in.');">Suspend Account</a>
                    <?php else: ?>
                        <a href="user_roles.php?action=activate&id=<?php echo $target_user['user_id']; ?>"
                           onclick="return confirm('Reactivate this account?');">Activate Account</a>
                    <?php endif; ?>
                    <a href="user_roles.php?action=delete&id=<?php echo $target_user['user_id']; ?>"
                       class="delete-link"
                       onclick="return confirm('Delete this account? This cannot be undone.');">Delete Account</a>
                <?php else: ?>
                    <span class="empty-note">
                        <?php echo $is_self ? "You can't suspend or delete your own account." : "This is the only active admin account, so it can't be suspended or deleted."; ?>
                    </span>
                <?php endif; ?>
            </div>

            <form method="POST" action="user_roles.php?view=<?php echo $target_user['user_id']; ?>" style="margin-top:16px;"
                  onsubmit="return confirm('Generate a new password for this account? The current password will stop working immediately.');">
                <input type="hidden" name="action" value="reset_password">
                <input type="hidden" name="user_id" value="<?php echo $target_user['user_id']; ?>">
                <button type="submit">Reset Password</button>
            </form>
        </div>
    <?php endif; ?>

<?php include '_footer.php'; ?>
</body>
</html>