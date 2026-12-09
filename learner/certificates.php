<?php
require_once '../includes/auth_check.php';
require_role('learner');
require_once '../includes/db_connect.php';
require_once '../includes/functions.php';
require_once '../includes/course_completion.php';

$learner_id = (int) $_SESSION['user_id'];

$course_stmt = mysqli_prepare($conn,
    "SELECT mc.certificate_code, mc.issued_at,
            m.title AS title, NULL AS subtitle, 'course' AS kind
     FROM module_certificates mc
     JOIN modules m ON mc.module_id = m.module_id
     WHERE mc.learner_id = ?"
);
mysqli_stmt_bind_param($course_stmt, "i", $learner_id);
mysqli_stmt_execute($course_stmt);
$course_certs = mysqli_stmt_get_result($course_stmt)->fetch_all(MYSQLI_ASSOC);
mysqli_stmt_close($course_stmt);

// Learners receive one certificate per completed course. Historical skill-level
// rows remain preserved in the database but are no longer presented as new awards.
$certificates = $course_certs;
usort($certificates, function ($a, $b) {
    return strtotime($b['issued_at']) <=> strtotime($a['issued_at']);
});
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
    <title>My Certificates - DigiSkil</title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="../assets/css/learner.css?v=<?php echo filemtime('../assets/css/learner.css'); ?>">
    <link rel="stylesheet" href="../assets/css/admin.css">
    <style>
        .cert-card-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(280px, 1fr));
            gap: 18px;
        }
        .cert-card {
            background: #fff;
            border: 1px solid #e2e8f0;
            border-radius: 10px;
            padding: 20px;
            position: relative;
            overflow: hidden;
        }
        .cert-card::before {
            content: "";
            position: absolute;
            top: 0; left: 0;
            width: 0; height: 0;
            border-style: solid;
            border-width: 46px 46px 0 0;
            border-color: #0f172a transparent transparent transparent;
        }
        .cert-card-icon {
            position: absolute;
            top: 6px; left: 6px;
            color: #fff;
            font-size: 13px;
        }
        .cert-card-title {
            font-weight: 700;
            color: #0f172a;
            margin: 10px 0 6px;
            font-size: 16px;
        }
        .cert-card-date {
            font-size: 13px;
            color: #64748b;
            margin-bottom: 14px;
        }
        .cert-card-link {
            display: inline-block;
            background: #0284c7;
            color: #fff;
            text-decoration: none;
            font-size: 13px;
            font-weight: 600;
            padding: 8px 16px;
            border-radius: 6px;
        }
        .cert-card-link:hover { background: #0369a1; }
        .cert-card-badge {
            display: inline-block;
            font-size: 11px;
            font-weight: 700;
            letter-spacing: 0.6px;
            text-transform: uppercase;
            padding: 3px 9px;
            border-radius: 999px;
            margin-bottom: 4px;
        }
        .cert-card-badge.course { background: #0f172a; color: #fff; }
        .cert-card-badge.skill  { background: #e0f2fe; color: #0369a1; }
        .cert-card-sub {
            font-size: 12px;
            color: #94a3b8;
            margin: -2px 0 8px;
        }
    </style>
</head>
<body>

<?php include '_header.php'; ?>

    <div class="page-header">
        <h1>My Certificates</h1>
        <p>Complete every required competency, lesson, and assessment in a course to earn its Certificate of Competency.</p>
    </div>

    <?php if (isset($_GET['notfound'])): ?>
        <div class="error-box">That certificate could not be found.</div>
    <?php endif; ?>

    <?php if (empty($certificates)): ?>
        <div class="empty-state">
            <p>You have not completed a full course yet. Finish all required lessons and assessments to earn a Certificate of Competency.</p>
            <a href="modules.php" class="btn-lesson-nav next" style="display:inline-block;margin-top:10px;">Go to My Courses</a>
        </div>
    <?php else: ?>
        <div class="cert-card-grid">
            <?php foreach ($certificates as $cert): ?>
                <div class="cert-card">
                    <i class="fa-solid fa-award cert-card-icon"></i>
                    <div class="cert-card-badge <?php echo $cert['kind']; ?>">
                        Certificate of Competency
                    </div>
                    <div class="cert-card-title"><?php echo htmlspecialchars($cert['title']); ?></div>
                    <?php if (!empty($cert['subtitle'])): ?>
                        <div class="cert-card-sub"><?php echo htmlspecialchars($cert['subtitle']); ?></div>
                    <?php endif; ?>
                    <div class="cert-card-date">Issued <?php echo date('F j, Y', strtotime($cert['issued_at'])); ?></div>
                    <a href="certificate_view.php?code=<?php echo urlencode($cert['certificate_code']); ?>" class="cert-card-link">View Certificate</a>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

<?php include '_footer.php'; ?>
</body>
</html>
