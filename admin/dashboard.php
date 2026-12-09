<?php
require_once '../includes/auth_check.php';
require_role('admin');
require_once '../includes/db_connect.php';

$total_learners = (int) mysqli_fetch_assoc(mysqli_query($conn,
    "SELECT COUNT(*) AS total FROM users WHERE role = 'learner'"))['total'];

$total_facilitators = (int) mysqli_fetch_assoc(mysqli_query($conn,
    "SELECT COUNT(*) AS total FROM users WHERE role = 'facilitator'"))['total'];

$total_modules = (int) mysqli_fetch_assoc(mysqli_query($conn,
    "SELECT COUNT(*) AS total FROM modules"))['total'];

$total_competencies = (int) mysqli_fetch_assoc(mysqli_query($conn,
    "SELECT COUNT(*) AS total FROM competencies"))['total'];

$total_certificates = (int) mysqli_fetch_assoc(mysqli_query($conn,
    "SELECT COUNT(*) AS total FROM certificates"))['total'];

$total_mastered = (int) mysqli_fetch_assoc(mysqli_query($conn,
    "SELECT COUNT(*) AS total FROM learner_competency_progress WHERE status = 'mastered'"))['total'];

$recent_users = mysqli_query($conn,
    "SELECT full_name, username, community, created_at
     FROM users
     WHERE role = 'learner'
     ORDER BY created_at DESC
     LIMIT 5"
);

$recent_certs = mysqli_query($conn,
    "SELECT c.certificate_code, c.issued_at,
            u.full_name,
            comp.title AS competency_title
     FROM certificates c
     JOIN users u ON c.learner_id = u.user_id
     JOIN competencies comp ON c.competency_id = comp.competency_id
     ORDER BY c.issued_at DESC
     LIMIT 5"
);

$learner_q = trim($_GET['q'] ?? '');
$learner_search_results = [];
if ($learner_q !== '') {
    $like = "%$learner_q%";
    $stmt = mysqli_prepare($conn,
        "SELECT user_id, full_name, username, community, account_status, created_at,
                (SELECT COUNT(*) FROM learner_competency_progress lcp
                  WHERE lcp.learner_id = users.user_id AND lcp.status = 'mastered') AS mastered_count
         FROM users
         WHERE role = 'learner' AND (full_name LIKE ? OR username LIKE ? OR community LIKE ?)
         ORDER BY full_name ASC
         LIMIT 10"
    );
    mysqli_stmt_bind_param($stmt, 'sss', $like, $like, $like);
    mysqli_stmt_execute($stmt);
    $learner_search_results = mysqli_stmt_get_result($stmt)->fetch_all(MYSQLI_ASSOC);
    mysqli_stmt_close($stmt);
}

$admin_name = trim($_SESSION['full_name'] ?? 'Administrator');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Dashboard - DigiSkil</title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="../assets/css/admin.css">
    <style>
        body.admin-dashboard-page { background: #f1f5f9; }
        .admin-dashboard-page .admin-layout { min-height: 100vh; background: #f1f5f9; }
        .admin-dashboard-page .admin-content { min-width: 0; padding: 28px 34px 40px; }
        .ad-dashboard { max-width: 1500px; margin: 0 auto; color: #1e293b; }

        .ad-topbar {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 18px;
            margin-bottom: 22px;
        }
        .ad-search-form {
            display: flex;
            align-items: center;
            gap: 8px;
            width: min(100%, 530px);
        }
        .ad-search-box {
            display: flex;
            flex: 1;
            align-items: center;
            gap: 10px;
            min-width: 0;
            padding: 0 14px;
            border: 1px solid #e2e8f0;
            border-radius: 10px;
            background: #fff;
            color: #64748b;
            box-shadow: 0 2px 8px rgba(15, 23, 42, 0.04);
        }
        .ad-search-box input {
            width: 100%;
            min-width: 0;
            height: 42px;
            padding: 0;
            border: 0;
            outline: 0;
            background: transparent;
            color: #1e293b;
            font: inherit;
            font-size: 13px;
        }
        .ad-search-box input::placeholder { color: #94a3b8; }
        .ad-search-button,
        .ad-primary-link {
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
        .ad-search-button:hover,
        .ad-primary-link:hover { background: #0369a1; color: #fff; transform: translateY(-1px); }
        .ad-user-chip { display: flex; align-items: center; gap: 10px; flex-shrink: 0; }
        .ad-user-avatar {
            display: grid;
            width: 38px;
            height: 38px;
            place-items: center;
            border: 1px solid #bae6fd;
            border-radius: 50%;
            background: #e0f2fe;
            color: #0369a1;
            font-size: 15px;
        }
        .ad-user-name { display: block; color: #1e293b; font-size: 13px; font-weight: 700; line-height: 1.25; }
        .ad-user-role { display: block; margin-top: 2px; color: #64748b; font-size: 11px; }

        .ad-welcome {
            display: flex;
            align-items: flex-end;
            justify-content: space-between;
            gap: 18px;
            margin-bottom: 21px;
        }
        .ad-welcome h1 {
            margin: 0 0 5px;
            color: #0f172a;
            font-size: clamp(25px, 3vw, 32px);
            font-weight: 750;
            letter-spacing: -0.035em;
            line-height: 1.15;
        }
        .ad-welcome p { margin: 0; color: #64748b; font-size: 14px; line-height: 1.5; }

        .ad-search-results {
            margin-bottom: 20px;
            padding: 20px;
            border: 1px solid #e2e8f0;
            border-radius: 13px;
            background: #fff;
            box-shadow: 0 3px 12px rgba(15, 23, 42, 0.04);
        }
        .ad-panel-heading {
            display: flex;
            align-items: flex-end;
            justify-content: space-between;
            gap: 12px;
            margin-bottom: 15px;
        }
        .ad-panel-heading h2 { margin: 0; color: #1e293b; font-size: 17px; font-weight: 750; }
        .ad-eyebrow {
            display: block;
            margin-bottom: 5px;
            color: #0284c7;
            font-size: 10px;
            font-weight: 800;
            letter-spacing: 0.1em;
            text-transform: uppercase;
        }
        .ad-view-all { color: #0369a1; font-size: 12px; font-weight: 700; text-decoration: none; white-space: nowrap; }
        .ad-view-all:hover { text-decoration: underline; }
        .ad-table-wrap { overflow-x: auto; }
        .ad-results-table { min-width: 680px; }
        .ad-empty { padding: 18px; border-radius: 9px; background: #f8fafc; color: #64748b; font-size: 13px; }

        .ad-metric-grid {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 14px;
            margin-bottom: 20px;
        }
        .ad-metric-card {
            display: flex;
            align-items: center;
            gap: 13px;
            min-width: 0;
            padding: 17px 16px;
            border: 1px solid #e2e8f0;
            border-radius: 13px;
            background: #fff;
            box-shadow: 0 3px 12px rgba(15, 23, 42, 0.04);
        }
        .ad-metric-icon {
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
        .ad-metric-icon.sky { background: #dbeafe; color: #1d4ed8; }
        .ad-metric-icon.slate { background: #f1f5f9; color: #475569; }
        .ad-metric-value { display: block; color: #0f172a; font-size: 23px; font-weight: 750; line-height: 1.1; }
        .ad-metric-label { display: block; margin-top: 4px; color: #64748b; font-size: 11.5px; line-height: 1.25; }

        .ad-main-grid {
            display: grid;
            grid-template-columns: minmax(0, 1.8fr) minmax(250px, 0.82fr);
            align-items: start;
            gap: 19px;
        }
        .ad-primary-column,
        .ad-side-column { display: grid; min-width: 0; gap: 19px; }
        .ad-panel {
            min-width: 0;
            padding: 21px;
            border: 1px solid #e2e8f0;
            border-radius: 13px;
            background: #fff;
            box-shadow: 0 3px 12px rgba(15, 23, 42, 0.04);
        }
        .ad-admin-card {
            padding: 21px;
            border-radius: 13px;
            background: linear-gradient(145deg, #0369a1, #0f172a);
            color: #fff;
            box-shadow: 0 8px 20px rgba(2, 132, 199, 0.16);
        }
        .ad-admin-avatar {
            display: grid;
            width: 54px;
            height: 54px;
            margin-bottom: 15px;
            place-items: center;
            border: 2px solid rgba(255,255,255,0.58);
            border-radius: 50%;
            background: rgba(255,255,255,0.17);
            color: #fff;
            font-size: 20px;
        }
        .ad-admin-card h2 { margin: 0; color: #fff; font-size: 17px; font-weight: 750; overflow-wrap: anywhere; }
        .ad-admin-role { display: block; margin-top: 4px; color: #dbeafe; font-size: 11px; }
        .ad-admin-copy { margin: 14px 0 17px; color: #e0f2fe; font-size: 12px; line-height: 1.55; }
        .ad-admin-link {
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
        .ad-admin-link:hover { background: #e0f2fe; color: #0f172a; }

        .ad-quick-list { display: grid; gap: 4px; }
        .ad-quick-link {
            display: flex;
            align-items: center;
            gap: 11px;
            padding: 10px 7px;
            border-bottom: 1px solid #f1f5f9;
            color: #334155;
            text-decoration: none;
            transition: color 0.15s ease, transform 0.15s ease;
        }
        .ad-quick-link:last-child { border-bottom: 0; }
        .ad-quick-link:hover { color: #0369a1; transform: translateX(2px); }
        .ad-quick-icon {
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
        .ad-quick-title { display: block; font-size: 12px; font-weight: 750; }
        .ad-quick-description { display: block; margin-top: 2px; color: #64748b; font-size: 10px; line-height: 1.35; }

        @media (max-width: 1120px) {
            .ad-main-grid { grid-template-columns: minmax(0, 1.35fr) minmax(240px, 0.9fr); }
            .ad-metric-grid { grid-template-columns: repeat(3, minmax(0, 1fr)); }
            .admin-dashboard-page .admin-content { padding-right: 24px; padding-left: 24px; }
        }
        @media (max-width: 900px) {
            .ad-main-grid { grid-template-columns: 1fr; }
            .ad-side-column { grid-template-columns: repeat(2, minmax(0, 1fr)); align-items: start; }
        }
        @media (max-width: 800px) {
            .admin-dashboard-page .admin-content { padding: 22px 18px 32px; }
        }
        @media (max-width: 620px) {
            .ad-topbar, .ad-welcome { align-items: stretch; flex-direction: column; }
            .ad-topbar { gap: 13px; }
            .ad-search-form { width: 100%; }
            .ad-user-chip { align-self: flex-end; }
            .ad-welcome { gap: 14px; }
            .ad-welcome .ad-primary-link { align-self: flex-start; }
            .ad-side-column { grid-template-columns: 1fr; }
            .ad-metric-grid { gap: 10px; }
            .ad-metric-card { align-items: flex-start; flex-direction: column; gap: 10px; padding: 13px; }
            .ad-metric-value { font-size: 20px; }
            .ad-metric-label { font-size: 10.5px; }
            .ad-panel { padding: 16px; }
        }
        @media (max-width: 390px) {
            .ad-metric-grid { grid-template-columns: 1fr 1fr; }
            .ad-search-button { padding: 0 11px; }
            .ad-search-button span { display: none; }
        }
    </style>
</head>
<body class="admin-dashboard-page">

<?php include '_sidebar.php'; ?>

    <div class="ad-dashboard">
        <div class="ad-topbar">
            <form method="GET" action="dashboard.php" class="ad-search-form" role="search">
                <label class="ad-search-box">
                    <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
                    <input type="search" name="q" placeholder="Search learner by name, username, or community"
                           aria-label="Search learners" value="<?php echo htmlspecialchars($learner_q, ENT_QUOTES, 'UTF-8'); ?>">
                </label>
                <button class="ad-search-button" type="submit"><i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i><span>Search</span></button>
            </form>
            <div class="ad-user-chip" aria-label="Signed in as <?php echo htmlspecialchars($admin_name, ENT_QUOTES, 'UTF-8'); ?>">
                <span class="ad-user-avatar"><i class="fa-solid fa-user-shield" aria-hidden="true"></i></span>
                <span><span class="ad-user-name"><?php echo htmlspecialchars($admin_name, ENT_QUOTES, 'UTF-8'); ?></span><span class="ad-user-role">Administrator</span></span>
            </div>
        </div>

        <header class="ad-welcome">
            <div>
                <h1>Admin dashboard</h1>
                <p>Monitor platform activity, manage learning content, and support your community.</p>
            </div>
            <a class="ad-primary-link" href="courses.php"><i class="fa-solid fa-book-open" aria-hidden="true"></i> Manage courses</a>
        </header>

        <?php if ($learner_q !== ''): ?>
            <section class="ad-search-results">
                <div class="ad-panel-heading">
                    <div><span class="ad-eyebrow">Learner directory</span><h2>Search results for “<?php echo htmlspecialchars($learner_q, ENT_QUOTES, 'UTF-8'); ?>”</h2></div>
                    <a class="ad-view-all" href="dashboard.php">Clear search</a>
                </div>
                <?php if (count($learner_search_results) > 0): ?>
                    <div class="ad-table-wrap">
                        <table class="admin-table ad-results-table">
                            <thead><tr><th>Name</th><th>Username</th><th>Community</th><th>Skills mastered</th><th>Status</th><th>Registered</th><th>Actions</th></tr></thead>
                            <tbody>
                                <?php foreach ($learner_search_results as $row): ?>
                                    <tr>
                                        <td><strong><?php echo htmlspecialchars($row['full_name'], ENT_QUOTES, 'UTF-8'); ?></strong></td>
                                        <td><?php echo htmlspecialchars($row['username'], ENT_QUOTES, 'UTF-8'); ?></td>
                                        <td><?php echo htmlspecialchars($row['community'] ?: '—', ENT_QUOTES, 'UTF-8'); ?></td>
                                        <td><?php echo (int) $row['mastered_count']; ?></td>
                                        <td><span class="badge <?php echo $row['account_status'] === 'active' ? 'badge-published' : 'badge-suspended'; ?>"><?php echo htmlspecialchars(ucfirst($row['account_status']), ENT_QUOTES, 'UTF-8'); ?></span></td>
                                        <td><?php echo date('M d, Y', strtotime($row['created_at'])); ?></td>
                                        <td class="action-links"><a href="manage_users.php?view=<?php echo (int) $row['user_id']; ?>">View profile</a></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php else: ?>
                    <p class="ad-empty">No learners match “<?php echo htmlspecialchars($learner_q, ENT_QUOTES, 'UTF-8'); ?>”.</p>
                <?php endif; ?>
            </section>
        <?php endif; ?>

        <section class="ad-metric-grid" aria-label="Platform overview">
            <article class="ad-metric-card"><span class="ad-metric-icon"><i class="fa-solid fa-user-graduate" aria-hidden="true"></i></span><span><strong class="ad-metric-value"><?php echo $total_learners; ?></strong><span class="ad-metric-label">Learners</span></span></article>
            <article class="ad-metric-card"><span class="ad-metric-icon sky"><i class="fa-solid fa-chalkboard-user" aria-hidden="true"></i></span><span><strong class="ad-metric-value"><?php echo $total_facilitators; ?></strong><span class="ad-metric-label">Facilitators</span></span></article>
            <article class="ad-metric-card"><span class="ad-metric-icon slate"><i class="fa-solid fa-book-open" aria-hidden="true"></i></span><span><strong class="ad-metric-value"><?php echo $total_modules; ?></strong><span class="ad-metric-label">Courses</span></span></article>
            <article class="ad-metric-card"><span class="ad-metric-icon"><i class="fa-solid fa-layer-group" aria-hidden="true"></i></span><span><strong class="ad-metric-value"><?php echo $total_competencies; ?></strong><span class="ad-metric-label">Competencies</span></span></article>
            <article class="ad-metric-card"><span class="ad-metric-icon sky"><i class="fa-solid fa-circle-check" aria-hidden="true"></i></span><span><strong class="ad-metric-value"><?php echo $total_mastered; ?></strong><span class="ad-metric-label">Skills mastered</span></span></article>
            <article class="ad-metric-card"><span class="ad-metric-icon slate"><i class="fa-solid fa-certificate" aria-hidden="true"></i></span><span><strong class="ad-metric-value"><?php echo $total_certificates; ?></strong><span class="ad-metric-label">Certificates issued</span></span></article>
        </section>

        <div class="ad-main-grid">
            <div class="ad-primary-column">
                <section class="ad-panel">
                    <div class="ad-panel-heading">
                        <div><span class="ad-eyebrow">New learners</span><h2>Recent registrations</h2></div>
                        <a class="ad-view-all" href="manage_users.php">View all learners <i class="fa-solid fa-arrow-right" aria-hidden="true"></i></a>
                    </div>
                    <?php if ($recent_users && mysqli_num_rows($recent_users) > 0): ?>
                        <div class="ad-table-wrap">
                            <table class="admin-table">
                                <thead><tr><th>Name</th><th>Username</th><th>Community</th><th>Registered</th></tr></thead>
                                <tbody>
                                    <?php while ($row = mysqli_fetch_assoc($recent_users)): ?>
                                        <tr>
                                            <td><strong><?php echo htmlspecialchars($row['full_name'], ENT_QUOTES, 'UTF-8'); ?></strong></td>
                                            <td><?php echo htmlspecialchars($row['username'], ENT_QUOTES, 'UTF-8'); ?></td>
                                            <td><?php echo htmlspecialchars($row['community'] ?: '—', ENT_QUOTES, 'UTF-8'); ?></td>
                                            <td><?php echo date('M d, Y', strtotime($row['created_at'])); ?></td>
                                        </tr>
                                    <?php endwhile; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php else: ?>
                        <p class="ad-empty">No learner registrations yet.</p>
                    <?php endif; ?>
                </section>

                <section class="ad-panel">
                    <div class="ad-panel-heading">
                        <div><span class="ad-eyebrow">Recognition</span><h2>Recently issued certificates</h2></div>
                        <a class="ad-view-all" href="certificates.php">View certificates <i class="fa-solid fa-arrow-right" aria-hidden="true"></i></a>
                    </div>
                    <?php if ($recent_certs && mysqli_num_rows($recent_certs) > 0): ?>
                        <div class="ad-table-wrap">
                            <table class="admin-table">
                                <thead><tr><th>Learner</th><th>Skill</th><th>Code</th><th>Issued</th></tr></thead>
                                <tbody>
                                    <?php while ($row = mysqli_fetch_assoc($recent_certs)): ?>
                                        <tr>
                                            <td><strong><?php echo htmlspecialchars($row['full_name'], ENT_QUOTES, 'UTF-8'); ?></strong></td>
                                            <td><?php echo htmlspecialchars($row['competency_title'], ENT_QUOTES, 'UTF-8'); ?></td>
                                            <td><code><?php echo htmlspecialchars($row['certificate_code'], ENT_QUOTES, 'UTF-8'); ?></code></td>
                                            <td><?php echo date('M d, Y', strtotime($row['issued_at'])); ?></td>
                                        </tr>
                                    <?php endwhile; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php else: ?>
                        <p class="ad-empty">No certificates issued yet.</p>
                    <?php endif; ?>
                </section>
            </div>

            <aside class="ad-side-column" aria-label="Administrator tools">
                <section class="ad-admin-card">
                    <span class="ad-admin-avatar"><i class="fa-solid fa-user-shield" aria-hidden="true"></i></span>
                    <h2><?php echo htmlspecialchars($admin_name, ENT_QUOTES, 'UTF-8'); ?></h2>
                    <span class="ad-admin-role">System administrator</span>
                    <p class="ad-admin-copy">Your workspace for managing courses, users, progress, and platform reports.</p>
                    <a class="ad-admin-link" href="reports.php">Open reports <i class="fa-solid fa-arrow-right" aria-hidden="true"></i></a>
                </section>

                <section class="ad-panel">
                    <div class="ad-panel-heading"><div><span class="ad-eyebrow">Workspace</span><h2>Quick access</h2></div></div>
                    <nav class="ad-quick-list" aria-label="Quick access links">
                        <a class="ad-quick-link" href="manage_users.php"><span class="ad-quick-icon"><i class="fa-solid fa-users" aria-hidden="true"></i></span><span><span class="ad-quick-title">Learner management</span><span class="ad-quick-description">Find and manage learner accounts</span></span></a>
                        <a class="ad-quick-link" href="courses.php"><span class="ad-quick-icon"><i class="fa-solid fa-book-open" aria-hidden="true"></i></span><span><span class="ad-quick-title">Course management</span><span class="ad-quick-description">Build and organize course content</span></span></a>
                        <a class="ad-quick-link" href="progress_monitoring.php"><span class="ad-quick-icon"><i class="fa-solid fa-chart-line" aria-hidden="true"></i></span><span><span class="ad-quick-title">Progress monitoring</span><span class="ad-quick-description">Review learner outcomes</span></span></a>
                        <a class="ad-quick-link" href="assessment_results.php"><span class="ad-quick-icon"><i class="fa-solid fa-clipboard-check" aria-hidden="true"></i></span><span><span class="ad-quick-title">Assessment results</span><span class="ad-quick-description">See quiz and mastery results</span></span></a>
                    </nav>
                </section>
            </aside>
        </div>
    </div>

<?php include '_footer.php'; ?>
</body>
</html>