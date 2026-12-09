<?php
require_once '../includes/auth_check.php';
require_role('learner');
require_once '../includes/db_connect.php';
require_once '../includes/enrollment.php';
enrollment_ensure_schema($conn);
require_once '../includes/functions.php';

$learner_id = (int) $_SESSION['user_id'];
$errors  = [];
$success = null;

$user = mysqli_fetch_assoc(mysqli_query($conn,
    "SELECT * FROM users WHERE user_id = $learner_id"
));

// ==================== HANDLE: UPDATE PROFILE ====================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['form'] ?? '') === 'profile') {
    $full_name = clean_input($_POST['full_name'] ?? '');
    $email_raw = trim($_POST['email'] ?? '');
    $phone_raw = trim($_POST['phone'] ?? '');
    $community = clean_input($_POST['community'] ?? '');

    $email = null;
    $phone = null;

    if (empty($full_name)) {
        $errors[] = "Please enter your full name.";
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
            $errors[] = "Please enter a valid PH mobile number (e.g. 09XXXXXXXXX).";
        }
    }

    if (empty($email) && empty($phone)) {
        $errors[] = "Please provide at least an email address or a phone number.";
    }

    if (empty($errors) && $email) {
        $stmt = mysqli_prepare($conn, "SELECT user_id FROM users WHERE email = ? AND user_id != ?");
        mysqli_stmt_bind_param($stmt, "si", $email, $learner_id);
        mysqli_stmt_execute($stmt);
        if (mysqli_stmt_get_result($stmt)->num_rows > 0) {
            $errors[] = "Another account already uses this email address.";
        }
        mysqli_stmt_close($stmt);
    }

    if (empty($errors) && $phone) {
        $stmt = mysqli_prepare($conn, "SELECT user_id FROM users WHERE phone = ? AND user_id != ?");
        mysqli_stmt_bind_param($stmt, "si", $phone, $learner_id);
        mysqli_stmt_execute($stmt);
        if (mysqli_stmt_get_result($stmt)->num_rows > 0) {
            $errors[] = "Another account already uses this phone number.";
        }
        mysqli_stmt_close($stmt);
    }

    if (empty($errors)) {
        $stmt = mysqli_prepare($conn,
            "UPDATE users SET full_name = ?, email = ?, phone = ?, community = ? WHERE user_id = ?"
        );
        mysqli_stmt_bind_param($stmt, "ssssi", $full_name, $email, $phone, $community, $learner_id);
        if (mysqli_stmt_execute($stmt)) {
            mysqli_stmt_close($stmt);
            $_SESSION['full_name'] = $full_name;
            log_activity($conn, 'Updated own profile');
            redirect_to('profile.php?updated=1');
        } else {
            $errors[] = "We couldn't save your changes. Please try again.";
        }
    }

    // Re-fetch not needed on error — keep the submitted values on screen.
    $user = array_merge($user, [
        'full_name' => $full_name,
        'email'     => $email_raw,
        'phone'     => $phone_raw,
        'community' => $community,
    ]);
    $show_edit = true;
}

// ==================== HANDLE: CHANGE PASSWORD ====================
$password_errors  = [];
$password_success = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['form'] ?? '') === 'password') {
    $current_password = $_POST['current_password'] ?? '';
    $new_password      = $_POST['new_password'] ?? '';
    $confirm_password  = $_POST['confirm_password'] ?? '';

    if (!password_verify($current_password, $user['password'])) {
        $password_errors[] = "Your current password is incorrect.";
    }
    if (strlen($new_password) < 8) {
        $password_errors[] = "New password must be at least 8 characters.";
    }
    if ($new_password !== $confirm_password) {
        $password_errors[] = "New password and confirmation don't match.";
    }

    if (empty($password_errors)) {
        $hashed = password_hash($new_password, PASSWORD_DEFAULT);
        $stmt = mysqli_prepare($conn, "UPDATE users SET password = ? WHERE user_id = ?");
        mysqli_stmt_bind_param($stmt, "si", $hashed, $learner_id);
        if (mysqli_stmt_execute($stmt)) {
            mysqli_stmt_close($stmt);
            log_activity($conn, 'Changed own password');
            redirect_to('profile.php?password_updated=1');
        } else {
            $password_errors[] = "We couldn't update your password. Please try again.";
        }
    }
    $show_password_form = true;
}

if (isset($_GET['updated'])) {
    $success = "Your profile has been updated.";
}
if (isset($_GET['password_updated'])) {
    $password_success = true;
}

$show_edit          = $show_edit ?? (($_GET['edit'] ?? '') === '1');
$show_password_form = $show_password_form ?? (($_GET['edit'] ?? '') === 'password');

// ==================== TRAINING SUMMARY ====================
$stats_row = mysqli_fetch_assoc(mysqli_query($conn,
    "SELECT
        COUNT(DISTINCT m.module_id) AS total_modules,
        SUM(CASE WHEN lcp.status = 'mastered' THEN 1 ELSE 0 END) AS mastered_comp,
        COUNT(c.competency_id) AS total_comp
     FROM modules m
     LEFT JOIN competencies c ON c.module_id = m.module_id
     LEFT JOIN learner_competency_progress lcp
            ON lcp.competency_id = c.competency_id AND lcp.learner_id = $learner_id
     WHERE m.status = 'published' AND m.module_id IN (SELECT e.module_id FROM enrollments e WHERE e.learner_id = {$learner_id})"
));
$mastered_total     = (int) ($stats_row['mastered_comp'] ?? 0);
$total_competencies = (int) ($stats_row['total_comp'] ?? 0);

$cert_row = mysqli_fetch_assoc(mysqli_query($conn,
    "SELECT COUNT(*) AS total FROM certificates WHERE learner_id = $learner_id"
));
$certificate_total = (int) ($cert_row['total'] ?? 0);

$member_since = !empty($user['created_at']) ? date('F j, Y', strtotime($user['created_at'])) : null;
$initials = '';
foreach (explode(' ', trim($user['full_name'] ?? '')) as $part) {
    if ($part !== '') { $initials .= mb_strtoupper(mb_substr($part, 0, 1)); }
}
$initials = mb_substr($initials, 0, 2) ?: '?';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta name="theme-color" content="#1264a3">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-title" content="DigiSkil">
    <link rel="manifest" href="../manifest.webmanifest">
    <link rel="apple-touch-icon" href="../assets/img/digiskil-offline-icon-192.png">
    <link rel="stylesheet" href="../assets/css/pwa.css?v=<?php echo filemtime('../assets/css/pwa.css'); ?>">

    <meta charset="UTF-8">
    <title>My Profile - DigiSkil</title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="../assets/css/learner.css?v=<?php echo filemtime('../assets/css/learner.css'); ?>">
</head>
<body>

<?php include '_header.php'; ?>

    <div class="page-header">
        <h1>My Profile</h1>
        <p>Your account details and training summary.</p>
    </div>

    <?php if ($success): ?>
        <div class="form-alert form-alert-success"><?php echo htmlspecialchars($success); ?></div>
    <?php endif; ?>
    <?php if ($password_success): ?>
        <div class="form-alert form-alert-success">Your password has been changed.</div>
    <?php endif; ?>

    <div class="profile-layout">

        <div class="profile-card">
            <div class="profile-card-top">
                <div class="profile-avatar"><?php echo htmlspecialchars($initials); ?></div>
                <div>
                    <div class="profile-name"><?php echo htmlspecialchars($user['full_name']); ?></div>
                    <div class="profile-role">Learner<?php echo $member_since ? ' &middot; Member since ' . htmlspecialchars($member_since) : ''; ?></div>
                </div>
            </div>

            <?php if (!$show_edit): ?>
                <div class="detail-grid">
                    <div class="detail-item">
                        <span class="detail-label">Username</span>
                        <span class="detail-value"><?php echo htmlspecialchars($user['username']); ?></span>
                    </div>
                    <div class="detail-item">
                        <span class="detail-label">Email</span>
                        <span class="detail-value"><?php echo htmlspecialchars($user['email'] ?: '—'); ?></span>
                    </div>
                    <div class="detail-item">
                        <span class="detail-label">Phone</span>
                        <span class="detail-value"><?php echo htmlspecialchars($user['phone'] ?: '—'); ?></span>
                    </div>
                    <div class="detail-item">
                        <span class="detail-label">Community / Address</span>
                        <span class="detail-value"><?php echo htmlspecialchars($user['community'] ?: '—'); ?></span>
                    </div>
                </div>

                <div class="profile-actions">
                    <a href="profile.php?edit=1" class="btn-view-skills" style="width:auto; display:inline-flex; padding:10px 18px;">Edit Profile</a>
                    <a href="profile.php?edit=password" class="btn-view-skills" style="width:auto; display:inline-flex; padding:10px 18px;">Change Password</a>
                </div>

            <?php else: ?>

                <?php if (!empty($errors)): ?>
                    <div class="form-alert form-alert-error">
                        <?php foreach ($errors as $e): ?><div><?php echo htmlspecialchars($e); ?></div><?php endforeach; ?>
                    </div>
                <?php endif; ?>

                <form method="POST" action="profile.php" class="profile-form">
                    <input type="hidden" name="form" value="profile">

                    <label for="full_name">Full Name</label>
                    <input type="text" id="full_name" name="full_name" class="toolbar-control"
                           value="<?php echo htmlspecialchars($user['full_name']); ?>" required>

                    <label for="email">Email</label>
                    <input type="email" id="email" name="email" class="toolbar-control"
                           value="<?php echo htmlspecialchars($user['email'] ?? ''); ?>" placeholder="you@example.com">

                    <label for="phone">Phone</label>
                    <input type="text" id="phone" name="phone" class="toolbar-control"
                           value="<?php echo htmlspecialchars($user['phone'] ?? ''); ?>" placeholder="09XXXXXXXXX">

                    <label for="community">Community / Address</label>
                    <input type="text" id="community" name="community" class="toolbar-control"
                           value="<?php echo htmlspecialchars($user['community'] ?? ''); ?>">

                    <div class="profile-actions">
                        <button type="submit" class="btn-competency start">Save Changes</button>
                        <a href="profile.php" class="btn-competency review">Cancel</a>
                    </div>
                </form>
            <?php endif; ?>

            <?php if ($show_password_form): ?>
                <hr class="profile-divider">

                <?php if (!empty($password_errors)): ?>
                    <div class="form-alert form-alert-error">
                        <?php foreach ($password_errors as $e): ?><div><?php echo htmlspecialchars($e); ?></div><?php endforeach; ?>
                    </div>
                <?php endif; ?>

                <form method="POST" action="profile.php" class="profile-form">
                    <input type="hidden" name="form" value="password">

                    <label for="current_password">Current Password</label>
                    <input type="password" id="current_password" name="current_password" class="toolbar-control" required>

                    <label for="new_password">New Password</label>
                    <input type="password" id="new_password" name="new_password" class="toolbar-control" minlength="8" required>

                    <label for="confirm_password">Confirm New Password</label>
                    <input type="password" id="confirm_password" name="confirm_password" class="toolbar-control" minlength="8" required>

                    <div class="profile-actions">
                        <button type="submit" class="btn-competency start">Update Password</button>
                        <a href="profile.php" class="btn-competency review">Cancel</a>
                    </div>
                </form>
            <?php endif; ?>
        </div>

        <div class="profile-card profile-stats-card">
            <div class="profile-stats-title">Training Summary</div>
            <div class="profile-stat-row">
                <span class="profile-stat-label">Skills Mastered</span>
                <span class="profile-stat-value"><?php echo $mastered_total; ?> / <?php echo $total_competencies; ?></span>
            </div>
            <div class="profile-stat-row">
                <span class="profile-stat-label">Certificates Earned</span>
                <span class="profile-stat-value"><?php echo $certificate_total; ?></span>
            </div>
            <a href="certificates.php" class="view-all-link profile-stats-link">View Certificates</a>
        </div>

    </div>

<?php include '_footer.php'; ?>
</body>
</html>