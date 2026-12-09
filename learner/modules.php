<?php
require_once '../includes/auth_check.php';
require_role('learner');
require_once '../includes/db_connect.php';
require_once '../includes/offline_courses.php';
require_once '../includes/course_image.php';
require_once '../includes/enrollment.php';
require_once '../includes/functions.php';
require_once '../includes/notifications.php';
require_once '../includes/course_completion.php';

$learner_id = (int) $_SESSION['user_id'];
offline_ensure_schema($conn);
$offline_notice = '';
$offline_error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'request_offline_download') {
    if (!offline_csrf_is_valid($_POST['csrf_token'] ?? null)) {
        http_response_code(403);
        $offline_error = 'Your session check expired. Refresh the page and try again.';
    } else {
        $requestedModule = (int) ($_POST['module_id'] ?? 0);
        $publishedStmt = mysqli_prepare($conn, "SELECT title FROM modules WHERE module_id = ? AND status = 'published'");
        mysqli_stmt_bind_param($publishedStmt, 'i', $requestedModule);
        mysqli_stmt_execute($publishedStmt);
        $publishedCourse = mysqli_stmt_get_result($publishedStmt)->fetch_assoc();
        mysqli_stmt_close($publishedStmt);
        if (!$publishedCourse) {
            $offline_error = 'That published course could not be found.';
        } elseif (!is_enrolled($conn, $learner_id, $requestedModule)) {
            $offline_error = 'Enroll in this course first.';
        } else {
            // Remember whether a request was already waiting, so repeat clicks don't notify the admins again.
            $priorStmt = mysqli_prepare($conn, "SELECT status FROM offline_course_requests WHERE module_id = ? AND learner_id = ?");
            mysqli_stmt_bind_param($priorStmt, 'ii', $requestedModule, $learner_id);
            mysqli_stmt_execute($priorStmt);
            $priorRow = mysqli_stmt_get_result($priorStmt)->fetch_assoc();
            mysqli_stmt_close($priorStmt);
            $wasPending = $priorRow && $priorRow['status'] === 'pending';
            $requestStmt = mysqli_prepare($conn,
                "INSERT INTO offline_course_requests (module_id, learner_id, status, requested_at, reviewed_at, reviewed_by, reviewer_note)
                 VALUES (?, ?, 'pending', NOW(), NULL, NULL, NULL)
                 ON DUPLICATE KEY UPDATE status = 'pending', requested_at = NOW(), reviewed_at = NULL, reviewed_by = NULL, reviewer_note = NULL"
            );
            mysqli_stmt_bind_param($requestStmt, 'ii', $requestedModule, $learner_id);
            if (mysqli_stmt_execute($requestStmt)) {
                if (!$wasPending) {
                    log_activity($conn, 'Requested offline course download', $publishedCourse['title']);
                    try {
                        $reqRow = mysqli_fetch_assoc(mysqli_query($conn, "SELECT request_id FROM offline_course_requests WHERE module_id = " . (int) $requestedModule . " AND learner_id = " . (int) $learner_id));
                        notify_offline_requested($conn, (string) $_SESSION['full_name'], $requestedModule, (int) ($reqRow['request_id'] ?? 0));
                    } catch (Throwable $e) { /* never block the request */ }
                }
                redirect_to('modules.php?offline_request=requested');
            } else {
                $offline_error = 'We could not submit the request. Please try again.';
            }
            mysqli_stmt_close($requestStmt);
        }
    }
}
if (($_GET['offline_request'] ?? '') === 'requested') {
    $offline_notice = 'Offline download request sent. You can save the course here after Admin approval.';
}

// ---------- SELF-ENROLL ----------
enrollment_ensure_schema($conn);
$enroll_error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'enroll_self') {
    $target = (int) ($_POST['module_id'] ?? 0);
    $ok_course = mysqli_prepare($conn, "SELECT title FROM modules WHERE module_id = ? AND status = 'published'");
    mysqli_stmt_bind_param($ok_course, 'i', $target);
    mysqli_stmt_execute($ok_course);
    $found = mysqli_fetch_assoc(mysqli_stmt_get_result($ok_course));
    mysqli_stmt_close($ok_course);
    if (!enroll_csrf_ok($_POST['csrf'] ?? '')) {
        $enroll_error = 'Your session check expired. Refresh the page and try again.';
    } elseif (!$found) {
        $enroll_error = 'That course is not available.';
    } else {
        enroll_learner($conn, $learner_id, $target, null);
        log_activity($conn, 'Self-enrolled', 'Course "' . $found['title'] . '"');
        redirect_to('modules.php?enrolled=' . $target);
    }
}
$enrolled_ids = [];
$er = mysqli_query($conn, "SELECT module_id FROM enrollments WHERE learner_id = $learner_id");
while ($row = mysqli_fetch_assoc($er)) $enrolled_ids[(int) $row['module_id']] = true;
$enroll_csrf = enroll_csrf_token();

// ---------- FETCH ALL PUBLISHED COURSES ----------
$courses_stmt = mysqli_prepare($conn,
    "SELECT m.*,
            (SELECT COUNT(*) FROM competencies c WHERE c.module_id = m.module_id) AS competency_count,
            (SELECT COUNT(*)
               FROM learner_competency_progress lcp
               JOIN competencies c2 ON lcp.competency_id = c2.competency_id
              WHERE c2.module_id = m.module_id
                AND lcp.learner_id = ?
                AND lcp.status = 'mastered') AS mastered_count,
            (SELECT r.status FROM offline_course_requests r
              WHERE r.module_id = m.module_id AND r.learner_id = ? ORDER BY r.requested_at DESC LIMIT 1) AS offline_request_status,
            (SELECT r.reviewer_note FROM offline_course_requests r
              WHERE r.module_id = m.module_id AND r.learner_id = ? ORDER BY r.requested_at DESC LIMIT 1) AS offline_request_note
     FROM modules m
     WHERE m.status = 'published'
     ORDER BY m.display_order ASC, m.created_at DESC"
);
mysqli_stmt_bind_param($courses_stmt, "iii", $learner_id, $learner_id, $learner_id);
mysqli_stmt_execute($courses_stmt);
$courses = mysqli_stmt_get_result($courses_stmt);
$courses_list = mysqli_fetch_all($courses, MYSQLI_ASSOC);
mysqli_stmt_close($courses_stmt);

// ---------- FOR EACH COURSE, FETCH ITS COMPETENCIES + THIS LEARNER'S PROGRESS ----------
foreach ($courses_list as &$course) {
    $comp_stmt = mysqli_prepare($conn,
        "SELECT c.*,
                (SELECT COUNT(*) FROM lessons l WHERE l.competency_id = c.competency_id) AS lesson_count,
                lcp.status AS progress_status
         FROM competencies c
         LEFT JOIN learner_competency_progress lcp
                ON lcp.competency_id = c.competency_id AND lcp.learner_id = ?
         WHERE c.module_id = ?
         ORDER BY c.display_order ASC, c.competency_id ASC"
    );
    mysqli_stmt_bind_param($comp_stmt, "ii", $learner_id, $course['module_id']);
    mysqli_stmt_execute($comp_stmt);
    $comp_result = mysqli_stmt_get_result($comp_stmt);
    $course['competencies'] = mysqli_fetch_all($comp_result, MYSQLI_ASSOC);
    mysqli_stmt_close($comp_stmt);

    // Overall course status, derived from its competencies' progress.
    $completion = learner_course_completion($conn, $learner_id, (int) $course['module_id']);
    $total     = (int) $completion['total_competencies'];
    $mastered  = (int) $completion['completed_competencies'];
    $course['pct'] = (int) $completion['percentage'];

    $any_in_progress = false;
    foreach ($course['competencies'] as $comp) {
        if (($comp['progress_status'] ?? null) === 'in_progress') {
            $any_in_progress = true;
            break;
        }
    }

    if ($completion['completed']) {
        $course['overall_status'] = 'completed';
    } elseif ($mastered > 0 || $any_in_progress) {
        $course['overall_status'] = 'in_progress';
    } else {
        $course['overall_status'] = 'not_started';
    }
}
unset($course);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>My Courses - DigiSkil</title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="../assets/css/learner.css?v=<?php echo filemtime('../assets/css/learner.css'); ?>">
    <link rel="stylesheet" href="../assets/css/offline-course.css?v=<?php echo filemtime('../assets/css/offline-course.css'); ?>">
    <link rel="manifest" href="../manifest.webmanifest">
    <link rel="apple-touch-icon" href="../assets/img/digiskil-offline-icon-192.png">
    <link rel="stylesheet" href="../assets/css/pwa.css?v=<?php echo filemtime('../assets/css/pwa.css'); ?>">
</head>
<body>

<?php include '_header.php'; ?>

    <div class="page-header">
        <h1>My Courses</h1>
        <p>Browse the training courses available to you and pick up where you left off.</p>
    </div>

    <?php if (isset($_GET['not_enrolled'])): ?><div class="error-box">Enroll in that course first to open its lessons and quizzes.</div><?php endif; ?>
    <?php if (isset($_GET['enrolled'])): ?><div class="success-box">You are enrolled. Open the course's skills to start learning.</div><?php endif; ?>
    <?php if ($enroll_error): ?><div class="error-box"><?php echo htmlspecialchars($enroll_error); ?></div><?php endif; ?>
    <?php if ($offline_notice): ?><div class="success-box"><?php echo htmlspecialchars($offline_notice); ?></div><?php endif; ?>
    <?php if ($offline_error): ?><div class="error-box"><?php echo htmlspecialchars($offline_error); ?></div><?php endif; ?>
    <div id="offlinePageStatus" class="offline-page-status" aria-live="polite"></div>

    <?php if (count($courses_list) === 0): ?>
        <div class="empty-state">
            <p>No courses are available yet. Check back soon — your facilitator will let you know when new training is published.</p>
        </div>
    <?php else: ?>

        <div class="course-toolbar">
            <div class="toolbar-field">
                <label for="courseFilter">Show</label>
                <select id="courseFilter" class="toolbar-control">
                    <option value="all">All courses</option>
                    <option value="not_enrolled">Not enrolled yet</option>
                    <option value="not_started">Not started</option>
                    <option value="in_progress">In progress</option>
                    <option value="completed">Completed</option>
                </select>
            </div>

            <div class="toolbar-field toolbar-field-grow">
                <label for="courseSearch">Search</label>
                <input type="text" id="courseSearch" class="toolbar-control" placeholder="Type a course name...">
            </div>
        </div>

        <div class="course-grid" id="courseGrid">
            <?php foreach ($courses_list as $course): ?>
                <?php
                $has_image  = !empty($course['image_url']);
                $is_enrolled = isset($enrolled_ids[(int) $course['module_id']]);
                $panel_id   = 'skills-' . $course['module_id'];
                $pct        = $course['pct'];
                ?>
                <div class="course-card"
                     data-status="<?php echo $is_enrolled ? $course['overall_status'] : 'not_enrolled'; ?>"
                     data-title="<?php echo htmlspecialchars(mb_strtolower($course['title'])); ?>"
                     data-progress="<?php echo $pct; ?>">

                    <div class="course-banner <?php echo $has_image ? 'has-image' : 'no-image'; ?>"
                         <?php if ($has_image): ?>style="background-image: url('<?php echo htmlspecialchars(course_image_src($course['image_url'])); ?>');"<?php endif; ?>>
                        <span class="course-banner-badge"><?php echo ucfirst($course['difficulty_level']); ?></span>
                        <?php if (!$has_image): ?>
                            <i class="fa-solid fa-graduation-cap course-banner-icon"></i>
                        <?php endif; ?>
                    </div>

                    <div class="course-card-body">
                        <h3 class="course-card-title"><?php echo htmlspecialchars($course['title']); ?></h3>

                        <p class="course-card-desc"><?php echo htmlspecialchars($course['description']); ?></p>

                        <?php if ($is_enrolled): ?>
                        <div class="course-progress-track">
                            <div class="course-progress-fill" style="width: <?php echo $pct; ?>%;"></div>
                        </div>
                        <div class="course-progress-label"><?php echo $pct; ?>% complete</div>

                        <button type="button" class="btn-view-skills" data-toggle-target="<?php echo $panel_id; ?>" aria-expanded="false" aria-controls="<?php echo $panel_id; ?>">
                            <span>View the skills in this course</span>
                            <i class="fa-solid fa-chevron-down"></i>
                        </button>
                        <div class="offline-controls" data-module-id="<?php echo (int) $course['module_id']; ?>">
                            <?php if (($course['offline_request_status'] ?? '') === 'approved'): ?>
                                <button type="button" class="offline-download-button" data-module-id="<?php echo (int) $course['module_id']; ?>">Save course for offline use</button>
                                <a class="offline-open-link" href="../offline.html?course=<?php echo (int) $course['module_id']; ?>" hidden>Open offline course</a>
                                <p class="offline-course-message" aria-live="polite">Download after connecting to Wi-Fi. Keep the app open until all files are saved.</p>
                            <?php elseif (($course['offline_request_status'] ?? '') === 'pending'): ?>
                                <span class="offline-status-badge pending">Offline request pending Admin approval</span>
                            <?php else: ?>
                                <form method="post" class="offline-request-form">
                                    <input type="hidden" name="action" value="request_offline_download">
                                    <input type="hidden" name="module_id" value="<?php echo (int) $course['module_id']; ?>">
                                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars(offline_csrf_token()); ?>">
                                    <button type="submit" class="offline-request-button">Request offline access</button>
                                </form>
                            <?php endif; ?>
                            <?php if (!empty($course['offline_request_note'])): ?><p class="offline-course-message">Admin note: <?php echo htmlspecialchars($course['offline_request_note']); ?></p><?php endif; ?>
                        </div>
                        <?php else: ?>
                        <div class="course-progress-label" style="margin-top:12px;">Not enrolled yet</div>
                        <button type="button" class="btn-competency start course-details-btn" data-toggle-target="<?php echo $panel_id; ?>" aria-expanded="false" aria-controls="<?php echo $panel_id; ?>">
                            <i class="fa-solid fa-circle-info"></i> View course details
                        </button>
                        <?php endif; ?>
                    </div>

                    <?php if ($is_enrolled): ?>
                    <div class="skills-modal-overlay" id="<?php echo $panel_id; ?>" role="dialog" aria-modal="true" aria-label="Skills in <?php echo htmlspecialchars($course['title']); ?>">
                        <div class="skills-modal">
                            <div class="skills-modal-header">
                                <h3><?php echo htmlspecialchars($course['title']); ?></h3>
                                <button type="button" class="skills-modal-close" aria-label="Close">&times;</button>
                            </div>
                            <div class="skills-modal-body">
                                <?php if (count($course['competencies']) === 0): ?>
                                    <p class="no-competencies">This course doesn't have any skills added yet.</p>
                                <?php else: ?>
                                    <?php $prev_mastered = true; /* first skill in a course is always reachable */ ?>
                                    <?php foreach ($course['competencies'] as $comp):
                                        $status = $comp['progress_status'] ?: 'not_started';
                                        // Locked only if the learner never touched this one AND hasn't mastered the one before it.
                                        // Already-started/mastered skills stay reachable either way.
                                        $is_locked = ($status === 'not_started') && !$prev_mastered;

                                        $icon_class = $status === 'mastered' ? 'mastered' : ($status === 'in_progress' ? 'in-progress' : 'not-started');
                                        $icon = $status === 'mastered' ? 'fa-check' : ($status === 'in_progress' ? 'fa-spinner' : ($is_locked ? 'fa-lock' : 'fa-lock-open'));
                                        $btn_label = $status === 'mastered' ? 'Review' : ($status === 'in_progress' ? 'Continue' : 'Start');
                                        $btn_class = $status === 'mastered' ? 'review' : 'start';

                                        $prev_mastered = ($status === 'mastered');
                                    ?>
                                        <div class="competency-row">
                                            <div class="competency-info">
                                                <span class="competency-status-icon <?php echo $icon_class; ?>">
                                                    <i class="fa-solid <?php echo $icon; ?>"></i>
                                                </span>
                                                <div>
                                                    <div class="competency-title"><?php echo htmlspecialchars($comp['title']); ?></div>
                                                    <div class="competency-sub"><?php echo (int) $comp['lesson_count']; ?> lesson<?php echo $comp['lesson_count'] == 1 ? '' : 's'; ?></div>
                                                </div>
                                            </div>
                                            <?php if ($is_locked): ?>
                                                <span class="btn-competency locked" aria-disabled="true" title="Finish the previous competency first to unlock this one.">
                                                    <i class="fa-solid fa-lock"></i> Locked
                                                </span>
                                            <?php else: ?>
                                                <a href="lesson.php?competency_id=<?php echo $comp['competency_id']; ?>" class="btn-competency <?php echo $btn_class; ?>">
                                                    <?php echo $btn_label; ?>
                                                </a>
                                            <?php endif; ?>
                                        </div>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                    <?php else:
                        $skill_total  = count($course['competencies']);
                        $lesson_total = 0;
                        foreach ($course['competencies'] as $cc) { $lesson_total += (int) $cc['lesson_count']; }
                    ?>
                    <div class="skills-modal-overlay" id="<?php echo $panel_id; ?>" role="dialog" aria-modal="true" aria-label="About <?php echo htmlspecialchars($course['title']); ?>">
                        <div class="skills-modal course-intro">
                            <div class="skills-modal-header">
                                <h3><?php echo htmlspecialchars($course['title']); ?></h3>
                                <button type="button" class="skills-modal-close" aria-label="Close">&times;</button>
                            </div>

                            <div class="course-intro-body">
                                <div class="course-intro-meta">
                                    <span class="course-intro-chip level"><?php echo ucfirst($course['difficulty_level']); ?></span>
                                    <span class="course-intro-chip"><i class="fa-solid fa-layer-group"></i> <?php echo $skill_total; ?> skill<?php echo $skill_total === 1 ? '' : 's'; ?></span>
                                    <span class="course-intro-chip"><i class="fa-solid fa-book-open"></i> <?php echo $lesson_total; ?> lesson<?php echo $lesson_total === 1 ? '' : 's'; ?></span>
                                </div>

                                <h4 class="course-intro-heading">About this course</h4>
                                <p class="course-intro-text"><?php echo nl2br(htmlspecialchars($course['description'] ?: 'No description has been added yet.')); ?></p>

                                <?php if ($skill_total > 0): ?>
                                    <h4 class="course-intro-heading">What you will learn</h4>
                                    <ul class="course-intro-skills">
                                        <?php foreach ($course['competencies'] as $cc): ?>
                                            <li>
                                                <i class="fa-solid fa-circle-check"></i>
                                                <span class="skill-name"><?php echo htmlspecialchars($cc['title']); ?></span>
                                                <span class="skill-count"><?php echo (int) $cc['lesson_count']; ?> lesson<?php echo (int) $cc['lesson_count'] === 1 ? '' : 's'; ?></span>
                                            </li>
                                        <?php endforeach; ?>
                                    </ul>
                                <?php endif; ?>
                            </div>

                            <form method="post" class="enroll-form course-intro-footer">
                                <input type="hidden" name="action" value="enroll_self">
                                <input type="hidden" name="module_id" value="<?php echo (int) $course['module_id']; ?>">
                                <input type="hidden" name="csrf" value="<?php echo htmlspecialchars($enroll_csrf); ?>">

                                <p class="course-intro-note">
                                    Enrolling adds this course to <strong>My Courses</strong> and <strong>My Progress</strong>. You are not enrolled until you confirm.
                                </p>
                                <label class="course-intro-confirm">
                                    <input type="checkbox" class="enroll-confirm-check">
                                    <span>I want to enroll in this course.</span>
                                </label>
                                <div class="course-intro-actions">
                                    <button type="button" class="course-intro-btn secondary skills-modal-close">Not now</button>
                                    <button type="submit" class="course-intro-btn primary" disabled>
                                        <i class="fa-solid fa-circle-plus"></i> Enroll in this course
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </div>

        <p class="course-empty-filter" id="courseEmptyFilter" style="display:none;">No courses match your search or filter.</p>

        <script>
        (function () {
            var grid       = document.getElementById('courseGrid');
            var filterSel  = document.getElementById('courseFilter');
            var searchBox  = document.getElementById('courseSearch');
            var emptyMsg   = document.getElementById('courseEmptyFilter');
            var cards      = Array.prototype.slice.call(grid.querySelectorAll('.course-card'));

            // ---- Open/close the "View Skills" modal on a card ----
            function closeSkillsModal(overlay) {
                overlay.classList.remove('open');
                document.body.classList.remove('modal-open');
                grid.querySelectorAll('[data-toggle-target="' + overlay.id + '"]').forEach(function (t) {
                    t.setAttribute('aria-expanded', 'false');
                    t.classList.remove('open');
                });
            }

            grid.addEventListener('click', function (e) {
                var toggle = e.target.closest('[data-toggle-target]');
                if (toggle) {
                    e.preventDefault();
                    var overlay = document.getElementById(toggle.dataset.toggleTarget);
                    if (overlay) {
                        overlay.classList.add('open');
                        document.body.classList.add('modal-open');
                        toggle.setAttribute('aria-expanded', 'true');
                        toggle.classList.add('open');
                    }
                }
            });

            document.querySelectorAll('.skills-modal-overlay').forEach(function (overlay) {
                overlay.addEventListener('click', function (e) {
                    if (e.target === overlay || e.target.closest('.skills-modal-close')) {
                        closeSkillsModal(overlay);
                    }
                });
            });

            document.addEventListener('keydown', function (e) {
                if (e.key === 'Escape') {
                    var openModal = document.querySelector('.skills-modal-overlay.open');
                    if (openModal) closeSkillsModal(openModal);
                }
            });

            // ---- Enroll button stays disabled until the confirm box is ticked ----
            document.querySelectorAll('.enroll-confirm-check').forEach(function (box) {
                box.addEventListener('change', function () {
                    var btn = box.closest('form').querySelector('.course-intro-btn.primary');
                    if (btn) btn.disabled = !box.checked;
                });
            });

            // ---- Filter + search ----
            function applyFilters() {
                var filterVal = filterSel.value;
                var search    = searchBox.value.trim().toLowerCase();
                var visibleCount = 0;

                cards.forEach(function (card) {
                    var matchesFilter = filterVal === 'all' || card.dataset.status === filterVal;
                    var matchesSearch = card.dataset.title.indexOf(search) !== -1;
                    var show = matchesFilter && matchesSearch;
                    card.style.display = show ? '' : 'none';
                    if (show) visibleCount++;
                });

                emptyMsg.style.display = visibleCount === 0 ? 'block' : 'none';
            }

            filterSel.addEventListener('change', applyFilters);
            searchBox.addEventListener('input', applyFilters);
        })();
        </script>
    <?php endif; ?>

<?php include '_footer.php'; ?>
<script src="../assets/js/offline-store.js?v=<?php echo filemtime('../assets/js/offline-store.js'); ?>"></script>
<script src="../assets/js/offline-course.js?v=20260930-1500"></script>
</body>
</html>