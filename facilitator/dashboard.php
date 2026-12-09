<?php
require_once '../includes/auth_check.php';
require_role('facilitator');
require_once '../includes/db_connect.php';
require_once '../includes/course_image.php';

$total_learners = (int) mysqli_fetch_assoc(mysqli_query($conn,
    "SELECT COUNT(*) AS total FROM users WHERE role = 'learner'"))['total'];

$total_mastered = (int) mysqli_fetch_assoc(mysqli_query($conn,
    "SELECT COUNT(*) AS total FROM learner_competency_progress WHERE status = 'mastered'"))['total'];

$total_in_progress = (int) mysqli_fetch_assoc(mysqli_query($conn,
    "SELECT COUNT(*) AS total FROM learner_competency_progress WHERE status = 'in_progress'"))['total'];

$not_started = (int) mysqli_fetch_assoc(mysqli_query($conn,
    "SELECT COUNT(*) AS total FROM users u
     WHERE u.role = 'learner'
       AND NOT EXISTS (SELECT 1 FROM learner_competency_progress lcp WHERE lcp.learner_id = u.user_id)"))['total'];

$dashboard_courses = mysqli_query($conn,
    "SELECT m.module_id, m.title, m.description, m.image_url, m.difficulty_level, m.status,
            (SELECT COUNT(*) FROM competencies c WHERE c.module_id = m.module_id) AS skill_count,
            (SELECT COUNT(*) FROM lessons l
             JOIN competencies c ON c.competency_id = l.competency_id
             WHERE c.module_id = m.module_id) AS lesson_count
     FROM modules m
     ORDER BY m.created_at DESC, m.display_order ASC
     LIMIT 4"
);

$display_name = trim($_SESSION['full_name'] ?? 'Facilitator');
$first_name = explode(' ', $display_name)[0] ?: 'Facilitator';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Facilitator Dashboard - DigiSkil</title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="../assets/css/admin.css">
    <style>
        body.facilitator-dashboard-page {
            background: #f1f5f9;
        }

        .facilitator-dashboard-page .admin-layout {
            min-height: 100vh;
            background: #f1f5f9;
        }

        .facilitator-dashboard-page .admin-sidebar {
            width: 238px;
            background: linear-gradient(180deg, #0f172a 0%, #1e293b 100%);
            color: #fff;
        }

        .facilitator-dashboard-page .sidebar-brand {
            padding: 22px 20px;
            border-bottom-color: rgba(255, 255, 255, 0.16);
        }

        .facilitator-dashboard-page .sidebar-brand i {
            color: #7dd3fc;
        }

        .facilitator-dashboard-page .sidebar-brand h2 {
            color: #fff;
            font-size: 17px;
            letter-spacing: 0.8px;
        }

        .facilitator-dashboard-page .nav-section-label {
            color: #bfdbfe;
        }

        .facilitator-dashboard-page .admin-sidebar nav a {
            color: #e0f2fe;
            border-left-color: transparent;
            transition: background-color 0.15s ease, color 0.15s ease;
        }

        .facilitator-dashboard-page .admin-sidebar nav a:hover {
            background: rgba(255, 255, 255, 0.1);
            color: #fff;
        }

        .facilitator-dashboard-page .admin-sidebar nav a.active {
            color: #fff;
            background: rgba(255, 255, 255, 0.16);
            border-left-color: #38bdf8;
            font-weight: 700;
        }

        .facilitator-dashboard-page .admin-content {
            min-width: 0;
            padding: 28px 34px 40px;
        }

        .fd-dashboard {
            max-width: 1500px;
            margin: 0 auto;
            color: #1e293b;
        }

        .fd-topbar {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 18px;
            margin-bottom: 24px;
        }

        .fd-search-form {
            display: flex;
            align-items: center;
            gap: 8px;
            width: min(100%, 510px);
        }

        .fd-search-box {
            display: flex;
            align-items: center;
            flex: 1;
            gap: 10px;
            min-width: 0;
            padding: 0 14px;
            border: 1px solid #e2e8f0;
            border-radius: 10px;
            background: #fff;
            color: #64748b;
            box-shadow: 0 2px 8px rgba(15, 23, 42, 0.045);
        }

        .fd-search-box input {
            width: 100%;
            min-width: 0;
            height: 42px;
            padding: 0;
            border: 0;
            outline: 0;
            background: transparent;
            color: #334155;
            font: inherit;
            font-size: 13px;
        }

        .fd-search-box input::placeholder {
            color: #64748b;
        }

        .fd-search-submit,
        .fd-primary-link {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            min-height: 42px;
            padding: 0 15px;
            border: 0;
            border-radius: 9px;
            background: #0284c7;
            color: #fff;
            font: inherit;
            font-size: 13px;
            font-weight: 700;
            text-decoration: none;
            white-space: nowrap;
            cursor: pointer;
            transition: background-color 0.15s ease, transform 0.15s ease;
        }

        .fd-search-submit:hover,
        .fd-primary-link:hover {
            background: #0369a1;
            color: #fff;
            transform: translateY(-1px);
        }

        .fd-user-chip {
            display: flex;
            align-items: center;
            gap: 10px;
            flex-shrink: 0;
            color: #334155;
        }

        .fd-user-avatar {
            display: grid;
            width: 38px;
            height: 38px;
            place-items: center;
            border: 1px solid #dbeafe;
            border-radius: 50%;
            background: #e0f2fe;
            color: #0369a1;
            font-size: 15px;
        }

        .fd-user-name {
            display: block;
            font-size: 13px;
            font-weight: 700;
            line-height: 1.25;
        }

        .fd-user-role {
            display: block;
            margin-top: 2px;
            color: #64748b;
            font-size: 11px;
        }

        .fd-welcome {
            display: flex;
            align-items: flex-end;
            justify-content: space-between;
            gap: 18px;
            margin: 0 0 22px;
        }

        .fd-welcome h1 {
            margin: 0 0 5px;
            color: #0f172a;
            font-size: clamp(25px, 3vw, 32px);
            font-weight: 750;
            letter-spacing: -0.035em;
            line-height: 1.15;
        }

        .fd-welcome p {
            margin: 0;
            color: #64748b;
            font-size: 14px;
            line-height: 1.5;
        }

        .fd-stats-grid {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 14px;
            margin-bottom: 20px;
        }

        .fd-stat-card {
            display: flex;
            align-items: center;
            gap: 13px;
            min-width: 0;
            padding: 17px 16px;
            border: 1px solid #e2e8f0;
            border-radius: 13px;
            background: #fff;
            box-shadow: 0 3px 12px rgba(15, 23, 42, 0.045);
        }

        .fd-stat-icon {
            display: grid;
            width: 42px;
            height: 42px;
            flex: 0 0 42px;
            place-items: center;
            border-radius: 12px;
            background: #e0f2fe;
            color: #0284c7;
            font-size: 16px;
        }

        .fd-stat-icon.blue { background: #dbeafe; color: #0369a1; }
        .fd-stat-icon.green { background: #e0f2fe; color: #0369a1; }
        .fd-stat-icon.gold { background: #eff6ff; color: #0369a1; }

        .fd-stat-value {
            display: block;
            color: #1e293b;
            font-size: 23px;
            font-weight: 750;
            line-height: 1.1;
        }

        .fd-stat-label {
            display: block;
            margin-top: 4px;
            color: #64748b;
            font-size: 11.5px;
            line-height: 1.25;
        }

        .fd-main-grid {
            display: grid;
            grid-template-columns: minmax(0, 1.8fr) minmax(260px, 0.82fr);
            align-items: start;
            gap: 19px;
        }

        .fd-primary-column,
        .fd-side-column {
            display: grid;
            min-width: 0;
            gap: 19px;
        }

        .fd-panel {
            min-width: 0;
            padding: 21px;
            border: 1px solid #e2e8f0;
            border-radius: 13px;
            background: #fff;
            box-shadow: 0 3px 12px rgba(15, 23, 42, 0.045);
        }

        .fd-panel-heading {
            display: flex;
            align-items: flex-end;
            justify-content: space-between;
            gap: 12px;
            margin-bottom: 16px;
        }

        .fd-panel-heading h2 {
            margin: 0;
            color: #0f172a;
            font-size: 17px;
            font-weight: 750;
        }

        .fd-panel-kicker {
            display: block;
            margin-bottom: 5px;
            color: #0369a1;
            font-size: 10px;
            font-weight: 800;
            letter-spacing: 0.1em;
            text-transform: uppercase;
        }

        .fd-view-all {
            color: #0284c7;
            font-size: 12px;
            font-weight: 700;
            text-decoration: none;
            white-space: nowrap;
        }

        .fd-view-all:hover { text-decoration: underline; }

        .fd-course-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 13px;
        }

        .fd-course-card {
            display: flex;
            min-width: 0;
            overflow: hidden;
            flex-direction: column;
            border: 1px solid #e2e8f0;
            border-radius: 11px;
            background: #fff;
            color: inherit;
            text-decoration: none;
            transition: transform 0.16s ease, border-color 0.16s ease, box-shadow 0.16s ease;
        }

        .fd-course-card:hover {
            transform: translateY(-2px);
            border-color: #bae6fd;
            box-shadow: 0 7px 18px rgba(2, 132, 199, 0.10);
        }

        .fd-course-art {
            position: relative;
            display: grid;
            min-height: 112px;
            overflow: hidden;
            place-items: center;
            background: linear-gradient(135deg, #0f172a, #0284c7);
            color: rgba(255, 255, 255, 0.9);
        }

        .fd-course-art::before,
        .fd-course-art::after {
            position: absolute;
            width: 130px;
            height: 130px;
            border: 1px solid rgba(255, 255, 255, 0.14);
            border-radius: 50%;
            content: "";
        }

        .fd-course-art::before { top: -80px; left: -24px; }
        .fd-course-art::after { right: -36px; bottom: -100px; width: 190px; height: 190px; }

        .fd-course-art > i {
            z-index: 1;
            font-size: 31px;
            opacity: 0.9;
        }

        .fd-course-art img {
            width: 100%;
            height: 112px;
            object-fit: cover;
        }

        .fd-course-status {
            position: absolute;
            z-index: 2;
            top: 10px;
            right: 10px;
            padding: 5px 8px;
            border: 1px solid rgba(255,255,255,0.5);
            border-radius: 20px;
            background: rgba(255,255,255,0.93);
            color: #0369a1;
            font-size: 10px;
            font-weight: 750;
            line-height: 1;
            text-transform: capitalize;
        }

        .fd-course-body {
            display: flex;
            flex: 1;
            flex-direction: column;
            padding: 13px 14px 14px;
        }

        .fd-course-title {
            display: -webkit-box;
            min-height: 40px;
            overflow: hidden;
            color: #1e293b;
            font-size: 14px;
            font-weight: 750;
            line-height: 1.4;
            -webkit-box-orient: vertical;
            -webkit-line-clamp: 2;
        }

        .fd-course-level {
            margin-top: 5px;
            color: #64748b;
            font-size: 11px;
            text-transform: capitalize;
        }

        .fd-course-meta {
            display: flex;
            flex-wrap: wrap;
            gap: 8px 14px;
            margin-top: 12px;
            color: #64748b;
            font-size: 11px;
        }

        .fd-course-meta span { display: inline-flex; align-items: center; gap: 5px; }
        .fd-course-meta i { color: #0369a1; }

        .fd-course-link {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            margin-top: 14px;
            color: #0284c7;
            font-size: 11px;
            font-weight: 750;
        }

        .fd-empty-state {
            grid-column: 1 / -1;
            padding: 25px 18px;
            border: 1px dashed #cbd5e1;
            border-radius: 10px;
            color: #64748b;
            font-size: 13px;
            text-align: center;
        }

        .fd-groups-table-wrap { overflow-x: auto; }
        .fd-groups-table { width: 100%; border-collapse: collapse; }
        .fd-groups-table th,
        .fd-groups-table td {
            padding: 12px 10px;
            border-bottom: 1px solid #f1f5f9;
            font-size: 13px;
            text-align: left;
            white-space: nowrap;
        }
        .fd-groups-table th {
            color: #64748b;
            font-size: 10px;
            font-weight: 800;
            letter-spacing: 0.08em;
            text-transform: uppercase;
        }
        .fd-groups-table td { color: #334155; }
        .fd-groups-table tr:last-child td { border-bottom: 0; }
        .fd-group-name { font-weight: 700; }
        .fd-member-count {
            display: inline-flex;
            min-width: 28px;
            justify-content: center;
            padding: 4px 8px;
            border-radius: 18px;
            background: #e0f2fe;
            color: #0284c7;
            font-size: 11px;
            font-weight: 750;
        }
        .fd-table-action {
            color: #0284c7;
            font-size: 12px;
            font-weight: 700;
            text-decoration: none;
        }
        .fd-table-action:hover { text-decoration: underline; }

        .fd-profile-card {
            position: relative;
            overflow: hidden;
            padding: 21px;
            border-radius: 13px;
            background: linear-gradient(145deg, #0284c7 0%, #0f172a 100%);
            color: #fff;
            box-shadow: 0 8px 20px rgba(2, 132, 199, 0.18);
        }

        .fd-profile-card::after {
            position: absolute;
            right: -55px;
            bottom: -78px;
            width: 180px;
            height: 180px;
            border: 1px solid rgba(255,255,255,0.14);
            border-radius: 50%;
            content: "";
        }

        .fd-profile-top {
            position: relative;
            z-index: 1;
            display: flex;
            align-items: center;
            gap: 13px;
            margin-bottom: 16px;
        }

        .fd-profile-avatar {
            display: grid;
            width: 54px;
            height: 54px;
            flex: 0 0 54px;
            place-items: center;
            border: 2px solid rgba(255,255,255,0.58);
            border-radius: 50%;
            background: rgba(255,255,255,0.17);
            font-size: 21px;
        }

        .fd-profile-name {
            margin: 0;
            color: #fff;
            font-size: 16px;
            font-weight: 750;
            line-height: 1.25;
            overflow-wrap: anywhere;
        }

        .fd-profile-role {
            display: inline-block;
            margin-top: 5px;
            color: #e0f2fe;
            font-size: 11px;
        }

        .fd-profile-copy {
            position: relative;
            z-index: 1;
            margin: 0 0 17px;
            color: #e0f2fe;
            font-size: 12px;
            line-height: 1.55;
        }

        .fd-profile-link {
            position: relative;
            z-index: 1;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 9px 12px;
            border-radius: 8px;
            background: #fff;
            color: #0369a1;
            font-size: 12px;
            font-weight: 750;
            text-decoration: none;
        }

        .fd-profile-link:hover { background: #f0f9ff; color: #0f172a; }

        .fd-tools-list { display: grid; gap: 4px; }
        .fd-tool-link {
            display: flex;
            align-items: center;
            gap: 11px;
            padding: 10px 7px;
            border-bottom: 1px solid #f1f5f9;
            color: #334155;
            text-decoration: none;
            transition: color 0.15s ease, transform 0.15s ease;
        }
        .fd-tool-link:last-child { border-bottom: 0; }
        .fd-tool-link:hover { color: #0284c7; transform: translateX(2px); }
        .fd-tool-icon {
            display: grid;
            width: 34px;
            height: 34px;
            flex: 0 0 34px;
            place-items: center;
            border-radius: 10px;
            background: #e0f2fe;
            color: #0284c7;
            font-size: 13px;
        }
        .fd-tool-title { display: block; font-size: 12px; font-weight: 750; }
        .fd-tool-description { display: block; margin-top: 2px; color: #64748b; font-size: 10px; line-height: 1.35; }

        @media (max-width: 1120px) {
            .fd-stats-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
            .fd-main-grid { grid-template-columns: minmax(0, 1.35fr) minmax(250px, 0.9fr); }
            .facilitator-dashboard-page .admin-content { padding-right: 24px; padding-left: 24px; }
        }

        @media (max-width: 900px) {
            .fd-main-grid { grid-template-columns: 1fr; }
            .fd-side-column { grid-template-columns: repeat(2, minmax(0, 1fr)); align-items: start; }
        }

        @media (max-width: 800px) {
            .facilitator-dashboard-page .admin-sidebar {
                width: 100%;
                height: auto;
                max-height: none;
                position: relative;
                overflow: visible;
            }
            .facilitator-dashboard-page .admin-content { padding: 22px 18px 32px; }
        }

        @media (max-width: 620px) {
            .fd-topbar,
            .fd-welcome { align-items: stretch; flex-direction: column; }
            .fd-topbar { gap: 13px; }
            .fd-search-form { width: 100%; }
            .fd-user-chip { align-self: flex-end; }
            .fd-welcome { gap: 14px; }
            .fd-welcome .fd-primary-link { align-self: flex-start; }
            .fd-course-grid,
            .fd-side-column { grid-template-columns: 1fr; }
            .fd-panel { padding: 16px; }
            .fd-stats-grid { gap: 10px; }
            .fd-stat-card { align-items: flex-start; flex-direction: column; gap: 10px; padding: 13px; }
            .fd-stat-value { font-size: 20px; }
            .fd-stat-label { font-size: 10.5px; }
        }

        @media (max-width: 390px) {
            .fd-stats-grid { grid-template-columns: 1fr 1fr; }
            .fd-search-submit { padding: 0 11px; }
            .fd-search-submit span { display: none; }
        }
    </style>
</head>
<body class="facilitator-dashboard-page">

<?php include '_sidebar.php'; ?>

    <div class="fd-dashboard">
        <div class="fd-topbar">
            <form class="fd-search-form" method="GET" action="courses.php" role="search">
                <label class="fd-search-box">
                    <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
                    <input type="search" name="q" placeholder="Search courses and training" aria-label="Search courses and training">
                </label>
                <button class="fd-search-submit" type="submit">
                    <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i><span>Search</span>
                </button>
            </form>
            <div class="fd-user-chip" aria-label="Signed in as <?php echo htmlspecialchars($display_name, ENT_QUOTES, 'UTF-8'); ?>">
                <span class="fd-user-avatar"><i class="fa-solid fa-user-tie" aria-hidden="true"></i></span>
                <span>
                    <span class="fd-user-name"><?php echo htmlspecialchars($display_name, ENT_QUOTES, 'UTF-8'); ?></span>
                    <span class="fd-user-role">Facilitator</span>
                </span>
            </div>
        </div>

        <header class="fd-welcome">
            <div>
                <h1>Welcome back, <?php echo htmlspecialchars($first_name, ENT_QUOTES, 'UTF-8'); ?></h1>
                <p>Manage your courses, support learners, and keep track of progress.</p>
            </div>
            <a class="fd-primary-link" href="manage_modules.php">
                <i class="fa-solid fa-plus" aria-hidden="true"></i> Create a course
            </a>
        </header>

        <section class="fd-stats-grid" aria-label="Learner overview">
            <article class="fd-stat-card">
                <span class="fd-stat-icon"><i class="fa-solid fa-user-graduate" aria-hidden="true"></i></span>
                <span><strong class="fd-stat-value"><?php echo $total_learners; ?></strong><span class="fd-stat-label">Learners</span></span>
            </article>
            <article class="fd-stat-card">
                <span class="fd-stat-icon blue"><i class="fa-solid fa-chart-line" aria-hidden="true"></i></span>
                <span><strong class="fd-stat-value"><?php echo $total_in_progress; ?></strong><span class="fd-stat-label">Skills in progress</span></span>
            </article>
            <article class="fd-stat-card">
                <span class="fd-stat-icon green"><i class="fa-solid fa-circle-check" aria-hidden="true"></i></span>
                <span><strong class="fd-stat-value"><?php echo $total_mastered; ?></strong><span class="fd-stat-label">Skills mastered</span></span>
            </article>
            <article class="fd-stat-card">
                <span class="fd-stat-icon gold"><i class="fa-solid fa-hourglass-start" aria-hidden="true"></i></span>
                <span><strong class="fd-stat-value"><?php echo $not_started; ?></strong><span class="fd-stat-label">Learners not started</span></span>
            </article>
        </section>

        <div class="fd-main-grid">
            <div class="fd-primary-column">
                <section class="fd-panel">
                    <div class="fd-panel-heading">
                        <div>
                            <span class="fd-panel-kicker">Training library</span>
                            <h2>Recently added courses</h2>
                        </div>
                        <a class="fd-view-all" href="courses.php">View all courses <i class="fa-solid fa-arrow-right" aria-hidden="true"></i></a>
                    </div>
                    <div class="fd-course-grid">
                        <?php if ($dashboard_courses && mysqli_num_rows($dashboard_courses) > 0): ?>
                            <?php while ($course = mysqli_fetch_assoc($dashboard_courses)):
                                $course_status = strtolower($course['status'] ?? 'draft');
                                $course_status_class = preg_replace('/[^a-z0-9_-]/', '', $course_status);
                            ?>
                                <a class="fd-course-card" href="manage_competencies.php?module_id=<?php echo (int) $course['module_id']; ?>">
                                    <div class="fd-course-art">
                                        <?php if (!empty($course['image_url'])): ?>
                                            <img src="<?php echo htmlspecialchars(course_image_src($course['image_url']), ENT_QUOTES, 'UTF-8'); ?>" alt="">
                                        <?php else: ?>
                                            <i class="fa-solid fa-book-open" aria-hidden="true"></i>
                                        <?php endif; ?>
                                        <span class="fd-course-status"><?php echo htmlspecialchars(ucfirst($course_status), ENT_QUOTES, 'UTF-8'); ?></span>
                                    </div>
                                    <div class="fd-course-body">
                                        <span class="fd-course-title"><?php echo htmlspecialchars($course['title'], ENT_QUOTES, 'UTF-8'); ?></span>
                                        <span class="fd-course-level"><?php echo htmlspecialchars(ucfirst($course['difficulty_level'] ?? 'Course'), ENT_QUOTES, 'UTF-8'); ?></span>
                                        <span class="fd-course-meta">
                                            <span><i class="fa-solid fa-layer-group" aria-hidden="true"></i><?php echo (int) $course['skill_count']; ?> skills</span>
                                            <span><i class="fa-solid fa-book-open" aria-hidden="true"></i><?php echo (int) $course['lesson_count']; ?> lessons</span>
                                        </span>
                                        <span class="fd-course-link">Manage course <i class="fa-solid fa-arrow-right" aria-hidden="true"></i></span>
                                    </div>
                                </a>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <div class="fd-empty-state">
                                No courses have been created yet. <a href="manage_modules.php">Create your first course</a> to get started.
                            </div>
                        <?php endif; ?>
                    </div>
                </section>

            </div>

            <aside class="fd-side-column" aria-label="Facilitator tools">
                <section class="fd-profile-card">
                    <div class="fd-profile-top">
                        <span class="fd-profile-avatar"><i class="fa-solid fa-user-tie" aria-hidden="true"></i></span>
                        <span>
                            <h2 class="fd-profile-name"><?php echo htmlspecialchars($display_name, ENT_QUOTES, 'UTF-8'); ?></h2>
                            <span class="fd-profile-role">Kompyutech facilitator</span>
                        </span>
                    </div>
                    <p class="fd-profile-copy">Your teaching workspace for building courses, sharing announcements, and helping learners reach their goals.</p>
                    <a href="learner_progress.php" class="fd-profile-link">View learner progress <i class="fa-solid fa-arrow-right" aria-hidden="true"></i></a>
                </section>

                <section class="fd-panel">
                    <div class="fd-panel-heading">
                        <div>
                            <span class="fd-panel-kicker">Workspace</span>
                            <h2>Quick access</h2>
                        </div>
                    </div>
                    <nav class="fd-tools-list" aria-label="Quick access links">
                        <a class="fd-tool-link" href="learner_progress.php">
                            <span class="fd-tool-icon"><i class="fa-solid fa-chart-line" aria-hidden="true"></i></span>
                            <span><span class="fd-tool-title">Learner progress</span><span class="fd-tool-description">Review course and skill progress</span></span>
                        </a>
                        <a class="fd-tool-link" href="courses.php">
                            <span class="fd-tool-icon"><i class="fa-solid fa-book-open" aria-hidden="true"></i></span>
                            <span><span class="fd-tool-title">All courses</span><span class="fd-tool-description">Manage lessons, materials, and quizzes</span></span>
                        </a>
                        <a class="fd-tool-link" href="assessment_results.php">
                            <span class="fd-tool-icon"><i class="fa-solid fa-clipboard-check" aria-hidden="true"></i></span>
                            <span><span class="fd-tool-title">Assessment results</span><span class="fd-tool-description">Check learner quiz outcomes</span></span>
                        </a>
                        <a class="fd-tool-link" href="feedback.php">
                            <span class="fd-tool-icon"><i class="fa-solid fa-comment-dots" aria-hidden="true"></i></span>
                            <span><span class="fd-tool-title">Feedback</span><span class="fd-tool-description">Contact the admin team</span></span>
                        </a>
                    </nav>
                </section>
            </aside>
        </div>
    </div>

<?php include '_footer.php'; ?>
</body>
</html>