<?php
require_once '../includes/auth_check.php';
require_role('facilitator');
require_once '../includes/db_connect.php';

$view_id = isset($_GET['view']) ? (int) $_GET['view'] : 0;

// ======================================================================
// MODE: DETAIL VIEW  (?view=<learner_id>)
// ======================================================================
if ($view_id > 0):

    $learner_stmt = mysqli_prepare($conn,
        "SELECT user_id, full_name, username, email, phone, community, account_status, created_at
         FROM users
         WHERE user_id = ? AND role = 'learner'"
    );
    mysqli_stmt_bind_param($learner_stmt, "i", $view_id);
    mysqli_stmt_execute($learner_stmt);
    $learner = mysqli_stmt_get_result($learner_stmt)->fetch_assoc();
    mysqli_stmt_close($learner_stmt);

    if (!$learner) {
        redirect_to('learner_progress.php');
    }

    // Every published course, every competency in it, whether this learner is
    // ENROLLED in that course, and their status for each competency.
    //   not enrolled            -> "Not Enrolled" (the course is not part of their progress)
    //   enrolled, no record     -> "Not Started"
    //   enrolled, in_progress   -> "In Progress"
    //   enrolled, mastered      -> "Mastered"
    $progress_stmt = mysqli_prepare($conn,
        "SELECT m.module_id, m.title AS module_title, m.difficulty_level,
                c.competency_id, c.title AS competency_title, c.display_order,
                (e.learner_id IS NOT NULL) AS is_enrolled,
                lcp.status
         FROM modules m
         JOIN competencies c ON c.module_id = m.module_id
         LEFT JOIN enrollments e
                ON e.module_id = m.module_id AND e.learner_id = ?
         LEFT JOIN learner_competency_progress lcp
                ON lcp.competency_id = c.competency_id AND lcp.learner_id = ?
         WHERE m.status = 'published'
         ORDER BY m.display_order ASC, m.created_at DESC, c.display_order ASC"
    );
    mysqli_stmt_bind_param($progress_stmt, "ii", $view_id, $view_id);
    mysqli_stmt_execute($progress_stmt);
    $progress_rows = mysqli_stmt_get_result($progress_stmt)->fetch_all(MYSQLI_ASSOC);
    mysqli_stmt_close($progress_stmt);

    // Group the flat rows into courses so each course can show its own
    // mini progress bar.
    $courses = [];
    foreach ($progress_rows as $row) {
        $mid = $row['module_id'];
        $is_enrolled = !empty($row['is_enrolled']);
        if (!isset($courses[$mid])) {
            $courses[$mid] = [
                'title' => $row['module_title'],
                'difficulty_level' => $row['difficulty_level'],
                'enrolled' => $is_enrolled,
                'competencies' => [],
                'mastered' => 0,
                'in_progress' => 0,
                'total' => 0,
            ];
        }
        // Skills of a course the learner is not enrolled in are not counted.
        if (!$is_enrolled) continue;

        $status = $row['status'] ?: 'not_started';
        $courses[$mid]['competencies'][] = [
            'title' => $row['competency_title'],
            'status' => $status,
        ];
        $courses[$mid]['total']++;
        if ($status === 'mastered') $courses[$mid]['mastered']++;
        if ($status === 'in_progress') $courses[$mid]['in_progress']++;
    }

    // Show the courses the learner is enrolled in first.
    uasort($courses, function ($a, $b) { return (int) $b['enrolled'] <=> (int) $a['enrolled']; });

    $certificates_stmt = mysqli_prepare($conn,
        "SELECT c.certificate_code, c.issued_at, m.title AS module_title
         FROM module_certificates c
         JOIN modules m ON c.module_id = m.module_id
         WHERE c.learner_id = ?
         ORDER BY c.issued_at DESC"
    );
    mysqli_stmt_bind_param($certificates_stmt, "i", $view_id);
    mysqli_stmt_execute($certificates_stmt);
    $certificate_rows = mysqli_stmt_get_result($certificates_stmt)->fetch_all(MYSQLI_ASSOC);
    mysqli_stmt_close($certificates_stmt);

    $status_badge = function ($status) {
        $map = [
            'mastered'    => ['badge-published', 'Mastered'],
            'in_progress' => ['badge-draft', 'In Progress'],
            'not_started' => ['badge-archived', 'Not Started'],
            'not_enrolled' => ['badge-archived', 'Not Enrolled'],
        ];
        [$class, $label] = $map[$status] ?? ['badge-archived', ucfirst(str_replace('_', ' ', $status))];
        return "<span class=\"badge $class\">$label</span>";
    };

endif;

// ======================================================================
// MODE: LIST  (default)
// ======================================================================
if ($view_id === 0):

    $q = trim($_GET['q'] ?? '');
    $module_filter = isset($_GET['module_id']) ? (int) $_GET['module_id'] : 0;

    // Which group of learners to list:
    //   enrolled      (default) - learners enrolled in a published course, with their progress
    //   not_enrolled  - learners who only registered and are not enrolled in any course yet
    $show = (($_GET['show'] ?? '') === 'not_enrolled') ? 'not_enrolled' : 'enrolled';
    if ($show === 'not_enrolled') {
        $module_filter = 0; // a course filter makes no sense for learners with no course
    }

    // Courses for the filter dropdown.
    $modules_list = mysqli_query($conn,
        "SELECT module_id, title FROM modules WHERE status = 'published' ORDER BY display_order ASC, created_at DESC"
    )->fetch_all(MYSQLI_ASSOC);

    // Denominator for "% complete": either total published competencies
    // overall, or just the ones in the selected course.
    if ($module_filter > 0) {
        $total_competencies = mysqli_fetch_assoc(mysqli_query($conn,
            "SELECT COUNT(*) AS total FROM competencies WHERE module_id = " . $module_filter))['total'];
    } else {
        $total_competencies = mysqli_fetch_assoc(mysqli_query($conn,
            "SELECT COUNT(*) AS total FROM competencies c
             JOIN modules m ON c.module_id = m.module_id
             WHERE m.status = 'published'"))['total'];
    }

    // Org-wide summary cards (always reflect everyone, not the search box).
    // Only learners enrolled in at least one published course are tracked here.
    // Learners who merely registered have no progress to show yet.
    $total_learners = mysqli_fetch_assoc(mysqli_query($conn,
        "SELECT COUNT(*) AS total FROM users u
         WHERE u.role = 'learner'
           AND EXISTS (SELECT 1 FROM enrollments e
                         JOIN modules m ON m.module_id = e.module_id AND m.status = 'published'
                        WHERE e.learner_id = u.user_id)"))['total'];

    $total_mastered_org = mysqli_fetch_assoc(mysqli_query($conn,
        "SELECT COUNT(*) AS total FROM learner_competency_progress WHERE status = 'mastered'"))['total'];

    // Registered learners who are not enrolled in any published course yet.
    $not_enrolled_count = mysqli_fetch_assoc(mysqli_query($conn,
        "SELECT COUNT(*) AS total FROM users u
         WHERE u.role = 'learner'
           AND NOT EXISTS (SELECT 1 FROM enrollments e
                             JOIN modules m ON m.module_id = e.module_id AND m.status = 'published'
                            WHERE e.learner_id = u.user_id)"))['total'];

    // "Not started yet" = enrolled in at least one published course, but no progress anywhere.
    $not_started_count = mysqli_fetch_assoc(mysqli_query($conn,
        "SELECT COUNT(*) AS total FROM users u
         WHERE u.role = 'learner'
           AND EXISTS (SELECT 1 FROM enrollments e
                         JOIN modules m ON m.module_id = e.module_id AND m.status = 'published'
                        WHERE e.learner_id = u.user_id)
           AND NOT EXISTS (SELECT 1 FROM learner_competency_progress lcp WHERE lcp.learner_id = u.user_id)"))['total'];

    // Overall completion = skills mastered / skills learners could master,
    // where "could master" = every skill of every published course a learner is enrolled in.
    $overall_possible = (int) mysqli_fetch_assoc(mysqli_query($conn,
        "SELECT COUNT(*) AS total
         FROM enrollments e
         JOIN modules m ON m.module_id = e.module_id AND m.status = 'published'
         JOIN competencies c ON c.module_id = m.module_id"))['total'];
    $overall_mastered = (int) mysqli_fetch_assoc(mysqli_query($conn,
        "SELECT COUNT(*) AS total
         FROM enrollments e
         JOIN modules m ON m.module_id = e.module_id AND m.status = 'published'
         JOIN competencies c ON c.module_id = m.module_id
         JOIN learner_competency_progress lcp
              ON lcp.learner_id = e.learner_id AND lcp.competency_id = c.competency_id
             AND lcp.status = 'mastered'"))['total'];
    $overall_rate = $overall_possible > 0
        ? round(($overall_mastered / $overall_possible) * 100)
        : 0;

    // Learner list with per-learner counts.
    $where = ["role = 'learner'"];
    $params = [];
    $types = '';

    if ($show === 'not_enrolled') {
        // Registered only: not enrolled in any published course.
        $where[] = "NOT EXISTS (SELECT 1 FROM enrollments e
                                  JOIN modules m ON m.module_id = e.module_id AND m.status = 'published'
                                 WHERE e.learner_id = users.user_id)";
    } else {
        // Hide learners who are not enrolled (registered only): they have no progress yet.
        // With a course selected, show only learners enrolled in that course.
        $where[] = "EXISTS (SELECT 1 FROM enrollments e
                              JOIN modules m ON m.module_id = e.module_id AND m.status = 'published'
                             WHERE e.learner_id = users.user_id"
                 . ($module_filter > 0 ? " AND e.module_id = " . $module_filter : "") . ")";
    }

    if ($q !== '') {
        $where[] = "(full_name LIKE ? OR username LIKE ? OR community LIKE ?)";
        $like = "%$q%";
        $params = array_merge($params, [$like, $like, $like]);
        $types .= 'sss';
    }

    $sql = "SELECT user_id, full_name, username, community, account_status, created_at
            FROM users
            WHERE " . implode(' AND ', $where) . "
            ORDER BY full_name ASC";

    $stmt = mysqli_prepare($conn, $sql);
    if ($types !== '') {
        mysqli_stmt_bind_param($stmt, $types, ...$params);
    }
    mysqli_stmt_execute($stmt);
    $learners = mysqli_stmt_get_result($stmt)->fetch_all(MYSQLI_ASSOC);
    mysqli_stmt_close($stmt);

    // Per-learner mastered / in-progress counts, scoped to the selected course if any.
    foreach ($learners as &$l) {
        if ($show !== 'enrolled') { break; } // not-enrolled learners have no progress to count
        $module_clause = $module_filter > 0 ? "AND c.module_id = " . $module_filter : "";

        // Only courses this learner is enrolled in are counted.
        $counts = mysqli_fetch_assoc(mysqli_query($conn,
            "SELECT
                SUM(CASE WHEN lcp.status = 'mastered' THEN 1 ELSE 0 END) AS mastered,
                SUM(CASE WHEN lcp.status = 'in_progress' THEN 1 ELSE 0 END) AS in_progress
             FROM learner_competency_progress lcp
             JOIN competencies c ON lcp.competency_id = c.competency_id
             JOIN modules m ON c.module_id = m.module_id
             JOIN enrollments e ON e.module_id = m.module_id AND e.learner_id = lcp.learner_id
             WHERE lcp.learner_id = " . (int) $l['user_id'] . "
               AND m.status = 'published' " . $module_clause
        ));

        // Skills this learner can actually master = skills in their enrolled, published courses.
        $learner_total = mysqli_fetch_assoc(mysqli_query($conn,
            "SELECT COUNT(*) AS total
             FROM enrollments e
             JOIN modules m ON m.module_id = e.module_id AND m.status = 'published'
             JOIN competencies c ON c.module_id = m.module_id
             WHERE e.learner_id = " . (int) $l['user_id'] . " " . $module_clause
        ))['total'];

        $l['mastered'] = (int) ($counts['mastered'] ?? 0);
        $l['in_progress'] = (int) ($counts['in_progress'] ?? 0);
        $l['total'] = (int) $learner_total;
        $l['percent'] = $l['total'] > 0 ? round(($l['mastered'] / $l['total']) * 100) : 0;
    }
    unset($l);

endif;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Learner Progress - DigiSkil</title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="../assets/css/admin.css">
    <style>
        .learner-detail-panel { margin-bottom:24px; }
        .learner-detail-title { display:flex; align-items:center; gap:10px; margin:0 0 18px; color:#0f172a; }
        .learner-info-grid { display:grid; grid-template-columns:minmax(150px, 210px) minmax(0, 1fr); border-top:1px solid #e2e8f0; }
        .learner-info-row { display:contents; }
        .learner-info-label, .learner-info-value { padding:11px 0; border-bottom:1px solid #eef2f7; }
        .learner-info-label { color:#64748b; font-size:13px; font-weight:600; }
        .learner-info-value { min-width:0; color:#0f172a; font-size:14px; overflow-wrap:anywhere; }
        .learner-course-panel { margin-bottom:20px; }
        .learner-course-title { display:flex; align-items:baseline; gap:10px; flex-wrap:wrap; margin:0 0 16px; color:#0f172a; }
        .learner-course-mastery { color:#64748b; font-size:14px; font-weight:500; }
        .learner-competency-table { table-layout:fixed; }
        .learner-competency-table th:first-child, .learner-competency-table td:first-child { width:72%; }
        .learner-competency-table th:last-child, .learner-competency-table td:last-child { width:28%; }
        .learner-competency-table th, .learner-competency-table td, .learner-certificates-table th, .learner-certificates-table td { padding:13px 14px; vertical-align:middle; }
        .learner-competency-table td:first-child { color:#334155; overflow-wrap:anywhere; }
        @media (max-width:600px) { .learner-info-grid { grid-template-columns:1fr; } .learner-info-label { padding-bottom:2px; border-bottom:0; } .learner-info-value { padding-top:2px; } .learner-competency-table { table-layout:auto; } }
    </style>
</head>
<body>

<?php include '_sidebar.php'; ?>

<?php if ($view_id > 0): ?>

    <p class="breadcrumb">
        <a href="learner_progress.php">Learner Progress</a> &raquo; <?php echo htmlspecialchars($learner['full_name']); ?>
    </p>

    <div class="dashboard-panel learner-detail-panel">
        <h2 class="learner-detail-title">
            <?php echo htmlspecialchars($learner['full_name']); ?>
            <span class="badge <?php echo $learner['account_status'] === 'active' ? 'badge-published' : 'badge-suspended'; ?>" style="margin-left:8px;">
                <?php echo ucfirst($learner['account_status']); ?>
            </span>
        </h2>
        <div class="learner-info-grid">
            <div class="learner-info-row"><div class="learner-info-label">Username</div><div class="learner-info-value"><?php echo htmlspecialchars($learner['username']); ?></div></div>
            <div class="learner-info-row"><div class="learner-info-label">Email</div><div class="learner-info-value"><?php echo htmlspecialchars($learner['email'] ?: '—'); ?></div></div>
            <div class="learner-info-row"><div class="learner-info-label">Phone</div><div class="learner-info-value"><?php echo htmlspecialchars($learner['phone'] ?: '—'); ?></div></div>
            <div class="learner-info-row"><div class="learner-info-label">Community / Address</div><div class="learner-info-value"><?php echo htmlspecialchars($learner['community'] ?: '—'); ?></div></div>
            <div class="learner-info-row"><div class="learner-info-label">Registered</div><div class="learner-info-value"><?php echo date('M d, Y', strtotime($learner['created_at'])); ?></div></div>
            <div class="learner-info-row"><div class="learner-info-label">Account Status</div><div class="learner-info-value"><?php echo ucfirst($learner['account_status']); ?></div></div>
        </div>
    </div>

    <?php if (count($courses) === 0): ?>
        <div class="dashboard-panel">
            <p class="empty-note">There are no published courses yet, so there's nothing to track for this learner.</p>
        </div>
    <?php else: ?>
        <?php foreach ($courses as $course): ?>
            <?php if (!$course['enrolled']): ?>
            <div class="dashboard-panel learner-course-panel">
                <h2 class="learner-course-title">
                    <?php echo htmlspecialchars($course['title']); ?>
                    <?php echo $status_badge('not_enrolled'); ?>
                </h2>
                <p class="empty-note">This learner is not enrolled in this course, so no progress is tracked for it.</p>
            </div>
            <?php continue; endif; ?>
            <div class="dashboard-panel learner-course-panel">
                <h2 class="learner-course-title">
                    <?php echo htmlspecialchars($course['title']); ?>
                    <span class="learner-course-mastery">
                        (<?php echo $course['mastered']; ?> / <?php echo $course['total']; ?> skills mastered)
                    </span>
                </h2>
                <table class="admin-table learner-competency-table">
                    <thead>
                        <tr>
                            <th>Competency</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($course['competencies'] as $comp): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($comp['title']); ?></td>
                            <td><?php echo $status_badge($comp['status']); ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>

    <div class="dashboard-panel">
        <h2>Certificates</h2>
        <?php if (count($certificate_rows) > 0): ?>
            <table class="admin-table learner-certificates-table">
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

<?php else: ?>

    <div class="dashboard-header">
        <h1>Learner Progress</h1>
        <p>Monitor how your learners are moving through their courses and skills.</p>
    </div>

    <div class="stat-grid">
        <div class="stat-card">
            <span class="stat-number"><?php echo $total_learners; ?></span>
            <span class="stat-label">Enrolled Learners</span>
        </div>
        <div class="stat-card">
            <span class="stat-number"><?php echo $total_mastered_org; ?></span>
            <span class="stat-label">Skills Mastered</span>
        </div>
        <div class="stat-card">
            <span class="stat-number"><?php echo $not_started_count; ?></span>
            <span class="stat-label">Not Started Yet</span>
        </div>
        <a class="stat-card" href="learner_progress.php?show=not_enrolled" style="text-decoration:none; color:inherit;" title="See registered learners who are not enrolled yet">
            <span class="stat-number"><?php echo $not_enrolled_count; ?></span>
            <span class="stat-label">Not Enrolled Yet</span>
        </a>
        <div class="stat-card">
            <span class="stat-number"><?php echo $overall_rate; ?>%</span>
            <span class="stat-label">Overall Completion</span>
        </div>
    </div>

    <div class="dashboard-panel" style="margin-bottom:24px;">
        <form method="GET" action="learner_progress.php" class="stacked-form" style="display:flex; gap:12px; align-items:flex-end; flex-wrap:wrap;">
            <div style="flex:1; min-width:220px;">
                <label>Search</label>
                <input type="text" name="q" placeholder="Name, username, or community"
                       value="<?php echo htmlspecialchars($q); ?>">
            </div>
            <div style="min-width:190px;">
                <label>Show</label>
                <select name="show" onchange="document.getElementById('course-select').disabled = (this.value === 'not_enrolled');">
                    <option value="enrolled" <?php echo $show === 'enrolled' ? 'selected' : ''; ?>>Enrolled learners</option>
                    <option value="not_enrolled" <?php echo $show === 'not_enrolled' ? 'selected' : ''; ?>>Not enrolled yet</option>
                </select>
            </div>
            <div style="min-width:220px;">
                <label>Course</label>
                <select name="module_id" id="course-select" <?php echo $show === 'not_enrolled' ? 'disabled' : ''; ?>>
                    <option value="0">All published courses</option>
                    <?php foreach ($modules_list as $m): ?>
                        <option value="<?php echo $m['module_id']; ?>" <?php echo $module_filter === (int) $m['module_id'] ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($m['title']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <button type="submit">Filter</button>
            <?php if ($q !== '' || $module_filter > 0 || $show !== 'enrolled'): ?>
                <a href="learner_progress.php" class="cancel-link">Clear</a>
            <?php endif; ?>
        </form>
    </div>

    <div class="dashboard-panel">
        <h2><?php echo $show === 'not_enrolled' ? 'Not Enrolled Yet' : 'Learners'; ?> (<?php echo count($learners); ?>)</h2>
        <?php if ($show === 'not_enrolled'): ?>
            <p class="empty-note" style="margin-top:0;">These learners registered but are not enrolled in any course yet, so they have no progress. Enroll them so they can start learning.</p>
        <?php endif; ?>
        <?php if (count($learners) === 0): ?>
            <p class="empty-note"><?php
                if ($show === 'not_enrolled') {
                    echo $q === '' ? 'Every registered learner is enrolled in a course.' : 'No learners match your search.';
                } else {
                    echo ($q === '' && $module_filter === 0)
                        ? 'No learners are enrolled in a course yet.'
                        : 'No enrolled learners match your search.';
                }
            ?></p>
        <?php elseif ($show === 'not_enrolled'): ?>
            <table class="admin-table">
                <thead>
                    <tr>
                        <th>Name</th>
                        <th>Community</th>
                        <th>Registered</th>
                        <th>Account Status</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($learners as $l): ?>
                    <tr>
                        <td><strong><?php echo htmlspecialchars($l['full_name']); ?></strong><br>
                            <span style="color:#94a3b8; font-size:13px;"><?php echo htmlspecialchars($l['username']); ?></span>
                        </td>
                        <td><?php echo htmlspecialchars($l['community'] ?: '—'); ?></td>
                        <td><?php echo date('M d, Y', strtotime($l['created_at'])); ?></td>
                        <td>
                            <span class="badge <?php echo $l['account_status'] === 'active' ? 'badge-published' : 'badge-suspended'; ?>">
                                <?php echo ucfirst($l['account_status']); ?>
                            </span>
                        </td>
                        <td class="action-links">
                            <?php if ($l['account_status'] === 'active'): ?>
                                <a href="enrollments.php?q=<?php echo urlencode($l['username']); ?>">Enroll</a>
                            <?php else: ?>
                                <span style="color:#94a3b8;">—</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php elseif ($total_competencies === 0): ?>
            <p class="empty-note">No published courses yet, so there's nothing to measure progress against.</p>
        <?php else: ?>
            <table class="admin-table">
                <thead>
                    <tr>
                        <th>Name</th>
                        <th>Community</th>
                        <th>In Progress</th>
                        <th>Mastered</th>
                        <th>Completion</th>
                        <th>Status</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($learners as $l): ?>
                    <tr>
                        <td><strong><?php echo htmlspecialchars($l['full_name']); ?></strong><br>
                            <span style="color:#94a3b8; font-size:13px;"><?php echo htmlspecialchars($l['username']); ?></span>
                        </td>
                        <td><?php echo htmlspecialchars($l['community'] ?: '—'); ?></td>
                        <td><?php echo $l['in_progress']; ?></td>
                        <?php if ($l['total'] === 0): ?>
                        <td>—</td>
                        <td><span style="font-size:13.5px; color:#94a3b8;">No skills yet</span></td>
                        <?php else: ?>
                        <td><?php echo $l['mastered']; ?> / <?php echo $l['total']; ?></td>
                        <td>
                            <div style="background:#e2e8f0; border-radius:6px; width:100px; height:10px; overflow:hidden; display:inline-block; vertical-align:middle;">
                                <div style="background:#0284c7; width:<?php echo $l['percent']; ?>%; height:100%;"></div>
                            </div>
                            <span style="margin-left:8px; font-size:13.5px; color:#64748b;"><?php echo $l['percent']; ?>%</span>
                        </td>
                        <?php endif; ?>
                        <td>
                            <span class="badge <?php echo $l['account_status'] === 'active' ? 'badge-published' : 'badge-suspended'; ?>">
                                <?php echo ucfirst($l['account_status']); ?>
                            </span>
                        </td>
                        <td class="action-links">
                            <a href="learner_progress.php?view=<?php echo $l['user_id']; ?>">View</a>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>

<?php endif; ?>

<?php include '_footer.php'; ?>
</body>
</html>