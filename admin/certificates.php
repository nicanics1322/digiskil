<?php
require_once '../includes/auth_check.php';
require_role('admin');
require_once '../includes/db_connect.php';
require_once '../includes/functions.php';
require_once '../includes/course_completion.php';
require_once '../includes/notifications.php';

$errors = [];
$success_msg = null;
$issued_code = null;

// ======================================================================
// HANDLE: manually issue a course certificate
// Manual issuance is allowed only after the authoritative whole-course check.
// ======================================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'issue') {
    $pair = explode(':', $_POST['pair'] ?? '');
    $learner_id = isset($pair[0]) ? (int) $pair[0] : 0;
    $module_id = isset($pair[1]) ? (int) $pair[1] : 0;

    if (!$learner_id || !$module_id || !learner_course_is_complete($conn, $learner_id, $module_id)) {
        $errors[] = 'That learner and course are not eligible. Every required competency, lesson, and assessment must be complete.';
    } else {
        $exists = mysqli_prepare($conn, "SELECT certificate_code FROM module_certificates WHERE learner_id = ? AND module_id = ? LIMIT 1");
        mysqli_stmt_bind_param($exists, 'ii', $learner_id, $module_id);
        mysqli_stmt_execute($exists);
        $already = mysqli_stmt_get_result($exists)->fetch_assoc();
        mysqli_stmt_close($exists);
        if ($already) {
            $errors[] = 'A course certificate already exists for this learner.';
        } else {
            $code = generate_certificate_code();
            $stmt = mysqli_prepare($conn, "INSERT INTO module_certificates (learner_id, module_id, certificate_code, issued_at) VALUES (?, ?, ?, NOW())");
            mysqli_stmt_bind_param($stmt, 'iis', $learner_id, $module_id, $code);
            if (mysqli_stmt_execute($stmt)) {
                $issued_code = $code;
                $success_msg = 'Course certificate issued.';
                $who = mysqli_fetch_assoc(mysqli_query($conn, "SELECT full_name FROM users WHERE user_id = " . (int) $learner_id));
                $what = mysqli_fetch_assoc(mysqli_query($conn, "SELECT title FROM modules WHERE module_id = " . (int) $module_id));
                log_activity($conn, 'Issued course certificate', ($who['full_name'] ?? 'Learner #' . $learner_id) . ' - ' . ($what['title'] ?? 'Course #' . $module_id) . ' (' . $code . ')');
                try { notify_certificate_issued($conn, $learner_id, (string) ($who['full_name'] ?? 'A learner'), $module_id, true); } catch (Throwable $e) { /* issued regardless */ }
            } else {
                $errors[] = 'Could not issue the course certificate. Please try again.';
            }
            mysqli_stmt_close($stmt);
        }
    }
}

// ======================================================================
// HANDLE: revoke a course certificate
// ======================================================================
if (isset($_GET['revoke_learner']) && isset($_GET['revoke_module'])) {
    $rl = (int) $_GET['revoke_learner'];
    $rm = (int) $_GET['revoke_module'];
    $who = mysqli_fetch_assoc(mysqli_query($conn, "SELECT full_name FROM users WHERE user_id = $rl"));
    $what = mysqli_fetch_assoc(mysqli_query($conn, "SELECT title FROM modules WHERE module_id = $rm"));
    $stmt = mysqli_prepare($conn, "DELETE FROM module_certificates WHERE learner_id = ? AND module_id = ?");
    mysqli_stmt_bind_param($stmt, "ii", $rl, $rm);
    mysqli_stmt_execute($stmt);
    $revoked = mysqli_stmt_affected_rows($stmt) > 0;
    mysqli_stmt_close($stmt);
    if ($revoked) {
        log_activity($conn, 'Revoked course certificate', ($who['full_name'] ?? 'Learner #' . $rl) . ' - ' . ($what['title'] ?? 'Course #' . $rm));
        try { notify_certificate_revoked($conn, $rl, (string) ($who['full_name'] ?? 'A learner'), $rm); } catch (Throwable $e) { /* revoked regardless */ }
    }
    redirect_to('certificates.php?revoked=1');
}

// ======================================================================
// SUMMARY STATS
// ======================================================================
$total_certificates = mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) AS total FROM module_certificates"))['total'];
$learners_certified = mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(DISTINCT learner_id) AS total FROM module_certificates"))['total'];
$courses_certified = mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(DISTINCT module_id) AS total FROM module_certificates"))['total'];

// Learners enrolled in complete courses but not yet holding a course certificate.
$pending = [];
$pendingResult = mysqli_query($conn,
    "SELECT e.learner_id, u.full_name, e.module_id, m.title AS module_title
       FROM enrollments e
       JOIN users u ON u.user_id = e.learner_id
       JOIN modules m ON m.module_id = e.module_id
       LEFT JOIN module_certificates mc ON mc.learner_id = e.learner_id AND mc.module_id = e.module_id
      WHERE m.status = 'published' AND mc.module_certificate_id IS NULL
      ORDER BY u.full_name ASC, m.title ASC"
);
while ($candidate = mysqli_fetch_assoc($pendingResult)) {
    if (learner_course_is_complete($conn, (int) $candidate['learner_id'], (int) $candidate['module_id'])) $pending[] = $candidate;
}

// ======================================================================
// COURSE CERTIFICATE LOG (search)
// ======================================================================
$q = trim($_GET['q'] ?? '');
$where = "1=1";
$params = [];
$types = '';
if ($q !== '') {
    $where = "(u.full_name LIKE ? OR m.title LIKE ? OR mc.certificate_code LIKE ?)";
    $like = "%$q%";
    $params = [$like, $like, $like];
    $types = 'sss';
}
$cert_stmt = mysqli_prepare($conn,
    "SELECT mc.certificate_code, mc.issued_at, u.user_id, u.full_name,
            mc.module_id, m.title AS module_title
       FROM module_certificates mc
       JOIN users u ON mc.learner_id = u.user_id
       JOIN modules m ON mc.module_id = m.module_id
      WHERE $where
      ORDER BY mc.issued_at DESC"
);
if ($types !== '') mysqli_stmt_bind_param($cert_stmt, $types, ...$params);
mysqli_stmt_execute($cert_stmt);
$certificate_rows = mysqli_stmt_get_result($cert_stmt)->fetch_all(MYSQLI_ASSOC);
mysqli_stmt_close($cert_stmt);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Certificates - DigiSkil</title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="../assets/css/admin.css">
    <style>
        .success-box {
            background-color: #e6f4ea;
            border-left: 4px solid #22c55e;
            color: #14532d;
            padding: 0.75rem 1rem;
            border-radius: 6px;
            font-size: 0.9rem;
            margin-bottom: 20px;
        }
    </style>
</head>
<body>

<?php include '_sidebar.php'; ?>

    <div class="dashboard-header">
        <h1>Certificates</h1>
        <p>Issue and manage Certificates of Competency earned by completing an entire course.</p>
    </div>

    <?php if (!empty($errors)): ?>
        <div class="alert-error">
            <ul style="margin:0; padding-left:18px;"><?php foreach ($errors as $e) echo "<li>" . htmlspecialchars($e) . "</li>"; ?></ul>
        </div>
    <?php endif; ?>

    <?php if ($success_msg): ?>
        <div class="success-box">
            <?php echo htmlspecialchars($success_msg); ?>
            <?php if ($issued_code): ?>
                <br>Certificate code: <code style="font-size:1.05em;"><?php echo htmlspecialchars($issued_code); ?></code>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <?php if (isset($_GET['revoked'])): ?>
        <div class="success-box">Certificate revoked.</div>
    <?php endif; ?>

    <div class="stat-grid">
        <div class="stat-card">
            <span class="stat-number"><?php echo $total_certificates; ?></span>
            <span class="stat-label">Certificates Issued</span>
        </div>
        <div class="stat-card">
            <span class="stat-number"><?php echo $learners_certified; ?></span>
            <span class="stat-label">Learners Certified</span>
        </div>
        <div class="stat-card">
            <span class="stat-number"><?php echo $courses_certified; ?></span>
            <span class="stat-label">Courses Certified</span>
        </div>
        <div class="stat-card">
            <span class="stat-number"><?php echo count($pending); ?></span>
            <span class="stat-label">Pending Issuance</span>
        </div>
    </div>

    <div class="dashboard-panel" style="margin-bottom:24px;">
        <h2>Issue a Certificate</h2>
        <?php if (count($pending) === 0): ?>
            <p class="empty-note">No learners are currently eligible for a course certificate.</p>
        <?php else: ?>
            <p class="welcome-text" style="margin-bottom:14px;">These learners have completed an entire course and can receive a Certificate of Competency.</p>
            <form method="POST" action="certificates.php" class="stacked-form" style="display:flex; gap:12px; align-items:flex-end; flex-wrap:wrap;">
                <input type="hidden" name="action" value="issue">
                <div style="flex:1; min-width:280px;">
                    <label>Learner &amp; Course</label>
                    <select name="pair" required>
                        <?php foreach ($pending as $p): ?>
                            <option value="<?php echo $p['learner_id']; ?>:<?php echo $p['module_id']; ?>">
                                <?php echo htmlspecialchars($p['full_name']); ?> &mdash;
                                <?php echo htmlspecialchars($p['module_title']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <button type="submit">Issue Certificate</button>
            </form>
        <?php endif; ?>
    </div>

    <div class="dashboard-panel">
        <h2>Certificate Log (<?php echo count($certificate_rows); ?>)</h2>
        <form method="GET" action="certificates.php" class="stacked-form" style="display:flex; gap:12px; align-items:flex-end; flex-wrap:wrap; margin-bottom:18px;">
            <div style="flex:1; min-width:220px;">
                <label>Search</label>
                <input type="text" name="q" placeholder="Learner, course, or certificate code"
                       value="<?php echo htmlspecialchars($q); ?>">
            </div>
            <button type="submit">Filter</button>
            <?php if ($q !== ''): ?>
                <a href="certificates.php" class="cancel-link">Clear</a>
            <?php endif; ?>
        </form>

        <?php if (count($certificate_rows) === 0): ?>
            <p class="empty-note">No certificates match your search.</p>
        <?php else: ?>
            <table class="admin-table">
                <thead>
                    <tr>
                        <th>Learner</th>
                        <th>Course</th>
                        <th>Code</th>
                        <th>Issued</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($certificate_rows as $c): ?>
                    <tr>
                        <td><a href="manage_users.php?view=<?php echo $c['user_id']; ?>"><?php echo htmlspecialchars($c['full_name']); ?></a></td>
                        <td><?php echo htmlspecialchars($c['module_title']); ?></td>
                        <td><code><?php echo htmlspecialchars($c['certificate_code']); ?></code></td>
                        <td><?php echo date('M d, Y', strtotime($c['issued_at'])); ?></td>
                        <td class="action-links">
                            <a href="certificates.php?revoke_learner=<?php echo $c['user_id']; ?>&revoke_module=<?php echo $c['module_id']; ?>"
                               class="delete-link"
                               onclick="return confirm('Revoke this certificate? This cannot be undone.');">Revoke</a>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>

<?php include '_footer.php'; ?>
</body>
</html>