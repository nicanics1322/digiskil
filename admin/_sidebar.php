<?php

$current_page = basename($_SERVER['PHP_SELF']);

function nav_active($page, $current) {
    return $page === $current ? 'active' : '';
}

function nav_active_any($pages, $current) {
    return in_array($current, $pages, true) ? 'active' : '';
}
?>
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
<style>
/* Compact scale (sidebar-loaded so it applies to every admin/facilitator page) */
.admin-layout { --u: 0.78; --f: 0.88; }
@media (min-width: 1600px) { .admin-layout { --u: 0.88; --f: 0.94; } }
@media (min-width: 2200px) { .admin-layout { --u: 1;    --f: 1; } }

.admin-layout { font-size: calc(15px * var(--f)); }


.admin-layout .admin-sidebar { width: calc(260px * var(--u)); padding-bottom: calc(20px * var(--u)); }
.admin-layout .sidebar-brand { gap: calc(10px * var(--u)); padding: calc(22px * var(--u)) calc(20px * var(--u)); margin-bottom: calc(8px * var(--u)); }
.admin-layout .sidebar-brand i { font-size: calc(22px * var(--f)); }
.admin-layout .sidebar-brand h2 { font-size: calc(19px * var(--f)); }
.admin-layout .nav-section-label { padding: calc(16px * var(--u)) calc(20px * var(--u)) calc(6px * var(--u)); font-size: calc(12px * var(--f)); }
.admin-layout .admin-sidebar nav a { gap: calc(10px * var(--u)); padding: calc(11px * var(--u)) calc(20px * var(--u)); font-size: calc(15px * var(--f)); }
.admin-layout .admin-sidebar nav a i { width: calc(18px * var(--u)); font-size: calc(14px * var(--f)); }
.admin-layout .admin-sidebar nav a.logout-link { margin-top: calc(20px * var(--u)); padding-top: calc(16px * var(--u)); }


.admin-layout .admin-content { padding: calc(36px * var(--u)) calc(44px * var(--u)); min-width: 0; }
.admin-layout .admin-content h1 { font-size: calc(28px * var(--f)); line-height: 1.25; margin: 0 0 calc(6px * var(--u)); }
.admin-layout .welcome-text,
.admin-layout .dashboard-header p { font-size: calc(15px * var(--f)); margin-bottom: calc(25px * var(--u)); }
.admin-layout .breadcrumb { font-size: calc(14px * var(--f)); margin-bottom: calc(6px * var(--u)); }


.admin-layout .stat-grid { gap: calc(18px * var(--u)); margin-bottom: calc(36px * var(--u)); }
.admin-layout .stat-card { flex-basis: calc(170px * var(--u)); padding: calc(24px * var(--u)) calc(20px * var(--u)); border-radius: calc(10px * var(--u)); }
.admin-layout .stat-icon { font-size: calc(17px * var(--f)); margin-bottom: calc(10px * var(--u)); }
.admin-layout .stat-number { font-size: calc(36px * var(--f)); }
.admin-layout .stat-label { font-size: calc(14.5px * var(--f)); margin-top: calc(6px * var(--u)); }
.admin-layout .dashboard-columns { gap: calc(24px * var(--u)); }
.admin-layout .dashboard-panel { padding: calc(22px * var(--u)); border-radius: calc(10px * var(--u)); }
.admin-layout .dashboard-panel h2 { font-size: calc(19px * var(--f)); margin-bottom: calc(14px * var(--u)); }
.admin-layout .quick-actions-grid { gap: calc(16px * var(--u)); font-size: calc(13.5px * var(--f)); }
.admin-layout .panel-link { font-size: calc(14px * var(--f)); }


.admin-layout .admin-table { font-size: calc(14.5px * var(--f)); }
.admin-layout .admin-table th,
.admin-layout .admin-table td { padding: calc(11px * var(--u)) calc(10px * var(--u)); }
.admin-layout .admin-table th { font-size: calc(13.5px * var(--f)); }
.admin-layout .empty-note { font-size: calc(14.5px * var(--f)); }
.admin-layout .action-links a { font-size: calc(14.5px * var(--f)); margin-right: calc(12px * var(--u)); }
.admin-layout .badge { padding: calc(4px * var(--u)) calc(12px * var(--u)); font-size: calc(13px * var(--f)); }
.admin-layout .row-note { font-size: calc(12.5px * var(--f)); }
.admin-layout .btn-manage-materials { font-size: calc(13.5px * var(--f)); }
.admin-layout .competency-group { margin-bottom: calc(16px * var(--u)); }
.admin-layout .competency-group-heading { font-size: calc(13.5px * var(--f)); margin-bottom: calc(8px * var(--u)); }
.admin-layout .icon-btn { width: calc(32px * var(--u)); height: calc(32px * var(--u)); font-size: calc(14px * var(--f)); border-radius: calc(7px * var(--u)); }


.admin-layout .stacked-form label { margin-top: calc(14px * var(--u)); margin-bottom: calc(6px * var(--u)); font-size: calc(14.5px * var(--f)); }
.admin-layout .stacked-form input[type="text"],
.admin-layout .stacked-form textarea,
.admin-layout .stacked-form select { padding: calc(10px * var(--u)) calc(12px * var(--u)); font-size: calc(15px * var(--f)); border-radius: calc(8px * var(--u)); }
.admin-layout .stacked-form button { margin-top: calc(18px * var(--u)); padding: calc(11px * var(--u)) calc(22px * var(--u)); font-size: calc(15px * var(--f)); border-radius: calc(8px * var(--u)); }
.admin-layout .btn-secondary { margin-top: calc(18px * var(--u)); margin-right: calc(10px * var(--u)); padding: calc(11px * var(--u)) calc(22px * var(--u)); font-size: calc(15px * var(--f)); border-radius: calc(8px * var(--u)); }
.admin-layout .cancel-link { font-size: calc(14.5px * var(--f)); margin-left: calc(14px * var(--u)); }
.admin-layout .field-hint { font-size: calc(13px * var(--f)); margin-top: calc(6px * var(--u)); }
.admin-layout .success-box,
.admin-layout .error-box { font-size: calc(14px * var(--f)); padding: calc(10px * var(--u)) calc(14px * var(--u)); margin-bottom: calc(14px * var(--u)); }
</style>
<style>
    /* Kept inline (not in admin.css) so the sidebar can't stop sticking
       just because a browser is holding onto an old cached copy of the
       stylesheet — this loads fresh with every page. */
    .admin-sidebar {
        position: sticky !important;
        top: 0 !important;
        height: 100vh !important;
        max-height: 100vh !important;
        overflow-y: auto !important;
        align-self: flex-start !important;
    }
</style>

<?php $bell_mode = 'floating'; require_once __DIR__ . '/../includes/notification_bell.php'; ?>
<div class="admin-layout">
    <aside class="admin-sidebar">
        <div class="sidebar-brand">
            <i class="fa-solid fa-graduation-cap"></i>
            <h2>KOMPYUTECH</h2>
        </div>
        <nav class="sidebar-nav">

            <span class="nav-section-label">Overview</span>
            <a href="dashboard.php" class="<?php echo nav_active('dashboard.php', $current_page); ?>">
                <i class="fa-solid fa-chart-pie"></i> Dashboard
            </a>

            <span class="nav-section-label">Oversight</span>
            <a href="courses.php" class="<?php echo nav_active('courses.php', $current_page); ?>">
                <i class="fa-solid fa-book-open"></i> Courses
            </a>
            <a href="enrollments.php" class="<?php echo nav_active('enrollments.php', $current_page); ?>">
                <i class="fa-solid fa-user-plus"></i> Enrollments
            </a>
            <a href="offline_course_requests.php" class="<?php echo nav_active('offline_course_requests.php', $current_page); ?>">
                <i class="fa-solid fa-cloud-arrow-down"></i> Offline Requests
            </a>

            <span class="nav-section-label">Learners</span>
            <a href="manage_users.php" class="<?php echo nav_active('manage_users.php', $current_page); ?>">
                <i class="fa-solid fa-users"></i> Users
            </a>
            <a href="progress_monitoring.php" class="<?php echo nav_active('progress_monitoring.php', $current_page); ?>">
                <i class="fa-solid fa-chart-line"></i> Progress Monitoring
            </a>
            <a href="assessment_results.php" class="<?php echo nav_active('assessment_results.php', $current_page); ?>">
                <i class="fa-solid fa-clipboard-check"></i> Assessment Results
            </a>
            <a href="certificates.php" class="<?php echo nav_active('certificates.php', $current_page); ?>">
                <i class="fa-solid fa-award"></i> Certificates
            </a>
            <a href="../verify.php" target="_blank" rel="noopener">
                <i class="fa-solid fa-shield-halved"></i> Verify Page
            </a>

            <span class="nav-section-label">System</span>
            <a href="user_roles.php" class="<?php echo nav_active('user_roles.php', $current_page); ?>">
                <i class="fa-solid fa-user-shield"></i> Roles &amp; Access
            </a>
            <a href="announcements.php" class="<?php echo nav_active('announcements.php', $current_page); ?>">
                <i class="fa-solid fa-bullhorn"></i> Announcements
            </a>
            <a href="feedback.php" class="<?php echo nav_active('feedback.php', $current_page); ?>">
                <i class="fa-solid fa-comments"></i> Feedback
            </a>
            <a href="notifications.php" class="<?php echo nav_active('notifications.php', $current_page); ?>">
                <i class="fa-solid fa-bell"></i> Notifications
            </a>
            <a href="activity_logs.php" class="<?php echo nav_active('activity_logs.php', $current_page); ?>">
                <i class="fa-solid fa-clock-rotate-left"></i> Activity Logs
            </a>
            <a href="reports.php" class="<?php echo nav_active('reports.php', $current_page); ?>">
                <i class="fa-solid fa-file-lines"></i> Reports
            </a>

            <div class="sidebar-footer-link">
                <a href="../auth/logout.php" class="logout-link">
                    <i class="fa-solid fa-right-from-bracket"></i> Log Out
                </a>
            </div>
        </nav>
    </aside>
    <main class="admin-content">