<?php
// Shared sidebar + top bar for learner-facing pages.
// Include this after auth_check.php + require_role('learner') so
// $_SESSION['full_name'] is guaranteed to be set.
$current_page = basename($_SERVER['PHP_SELF']);

function learner_nav_active($page, $current) {
    return $page === $current ? 'active' : '';
}

$learner_page_titles = [
    'dashboard.php'    => 'Dashboard',
    'modules.php'      => 'My Courses',
    'lesson.php'       => 'My Courses',
    'progress.php'     => 'My Progress',
    'assessments.php'  => 'Assessments',
    'announcements.php' => 'Announcements',
    'notifications.php' => 'Notifications',
    'certificates.php' => 'Certificates',
    'certificate_view.php' => 'Certificates',
    'profile.php'      => 'Settings',
    'feedback.php'     => 'Feedback',
    'faq.php'          => 'Help',
    'resources.php'    => 'Resources',
];
$learner_page_title = $learner_page_titles[$current_page] ?? 'Dashboard';

// Back button: shown on every page except the Dashboard (the home page).
// It returns to the page the learner came from; if that isn't known (opened directly, or
// arrived from the login page) it goes to the sensible parent page below instead.
$learner_back_parents = [
    'lesson.php'     => 'modules.php',
    'assessment.php' => 'assessments.php',
];
$learner_back_href = $learner_back_parents[$current_page] ?? 'dashboard.php';
$learner_show_back = $current_page !== 'dashboard.php';
// A quiz page always goes to the Assessments list, so "Back" can never reopen a quiz that was just submitted.
$learner_back_use_history = $current_page !== 'assessment.php';
?>
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
<style>
.learner-back-btn { display:inline-flex; align-items:center; gap:8px; flex-shrink:0; padding:7px 14px; border:1px solid #cbd5e1;
    border-radius:999px; background:#fff; color:#0f172a; font-size:14px; font-weight:600; line-height:1.2; text-decoration:none; cursor:pointer;
    transition:background-color .15s ease, border-color .15s ease; }
.learner-back-btn:hover, .learner-back-btn:focus-visible { background:#e0f2fe; border-color:#0284c7; color:#0f172a; }
.learner-back-btn i { font-size:12px; }
@media (max-width: 480px) { .learner-back-btn { padding:7px 11px; } .learner-back-btn span { display:none; } }
</style>

<div class="learner-layout">
    <aside class="learner-sidebar" id="learnerSidebar">
        <div class="learner-sidebar-brand">
            <i class="fa-solid fa-graduation-cap"></i>
            <span>KOMPYUTECH</span>
        </div>
        <nav class="learner-sidebar-nav">
            <a href="dashboard.php" class="<?php echo learner_nav_active('dashboard.php', $current_page); ?>">
                <i class="fa-solid fa-house"></i> Dashboard
            </a>
            <a href="modules.php" class="<?php echo learner_nav_active('modules.php', $current_page) ?: learner_nav_active('lesson.php', $current_page); ?>">
                <i class="fa-solid fa-book"></i> My Courses
            </a>
            <a href="progress.php" class="<?php echo learner_nav_active('progress.php', $current_page); ?>">
                <i class="fa-solid fa-chart-line"></i> My Progress
            </a>
            <a href="assessments.php" class="<?php echo learner_nav_active('assessments.php', $current_page); ?>">
                <i class="fa-solid fa-clipboard-check"></i> Assessments
            </a>
            <a href="certificates.php" class="<?php echo learner_nav_active('certificates.php', $current_page); ?>">
                <i class="fa-solid fa-certificate"></i> Certificates
            </a>
            <a href="announcements.php" class="<?php echo learner_nav_active('announcements.php', $current_page); ?>">
                <i class="fa-solid fa-bullhorn"></i> Announcements
            </a>
            <a href="feedback.php" class="<?php echo learner_nav_active('feedback.php', $current_page); ?>">
                <i class="fa-solid fa-comments"></i> Feedback
            </a>
            <a href="profile.php" class="<?php echo learner_nav_active('profile.php', $current_page); ?>">
                <i class="fa-solid fa-gear"></i> Settings
            </a>
        </nav>
        <div class="learner-sidebar-footer">
            <a href="../auth/logout.php" class="logout-link">
                <i class="fa-solid fa-right-from-bracket"></i> Log Out
            </a>
        </div>
    </aside>

    <div class="learner-main">
        <header class="learner-topbar">
            <button type="button" class="learner-menu-toggle" id="learnerMenuToggle" aria-label="Toggle menu">
                <i class="fa-solid fa-bars"></i>
            </button>
            <?php if ($learner_show_back): ?>
            <a href="<?php echo htmlspecialchars($learner_back_href); ?>" class="learner-back-btn" id="learnerBackBtn"
               data-history="<?php echo $learner_back_use_history ? '1' : '0'; ?>" aria-label="Go back">
                <i class="fa-solid fa-arrow-left" aria-hidden="true"></i><span>Back</span>
            </a>
            <script>
            (function () {
                var btn = document.getElementById('learnerBackBtn');
                if (!btn) return;
                btn.addEventListener('click', function (e) {
                    if (btn.getAttribute('data-history') !== '1') return;       // use the link as-is
                    try {
                        var ref = document.referrer ? new URL(document.referrer) : null;
                        if (ref && ref.origin === location.origin && history.length > 1
                            && ref.pathname !== location.pathname               // e.g. just submitted a form on this page
                            && ref.pathname.indexOf('/auth/') === -1) {         // e.g. just logged in
                            e.preventDefault();
                            history.back();
                        }
                    } catch (err) { /* fall back to the link */ }
                });
            })();
            </script>
            <?php endif; ?>
            <div class="learner-topbar-title"><?php echo htmlspecialchars($learner_page_title); ?></div>
            <div class="learner-topbar-actions">
                <button type="button" class="learner-icon-btn" aria-label="Search">
                    <i class="fa-solid fa-magnifying-glass"></i>
                </button>
                <?php $bell_mode = 'inline'; require_once __DIR__ . '/../includes/notification_bell.php'; ?>
                <a href="profile.php" class="learner-user-link <?php echo learner_nav_active('profile.php', $current_page); ?>">
                    <span class="learner-user-meta">
                        <span class="learner-user-name"><?php echo htmlspecialchars($_SESSION['full_name']); ?></span>
                        <span class="learner-user-role">Learner</span>
                    </span>
                    <span class="learner-user-avatar"><?php echo htmlspecialchars(mb_strtoupper(mb_substr($_SESSION['full_name'], 0, 1))); ?></span>
                </a>
            </div>
        </header>

        <main class="learner-content">