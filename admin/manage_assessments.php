<?php
require_once '../includes/auth_check.php';
require_role('admin');
require_once '../includes/db_connect.php';
require_once '../includes/functions.php';

// ============================================================
// UNIFIED LANDING PAGE for Quizzes + Practice Questions.
// Quizzes (graded, one per Competency) and Practice Questions
// (ungraded, per Lesson) stay separate features/tables — this
// page is just a shared entry point so admins don't have to
// hunt through two nearly-identical pickers in the sidebar.
// Detail editing still happens on manage_quizzes.php and
// manage_practice.php.
// ============================================================

$active_tab = ($_GET['tab'] ?? 'quiz') === 'practice' ? 'practice' : 'quiz';

// ---------- Quizzes: Module -> Competency (one assessment each) ----------
$quiz_rows = mysqli_query($conn,
    "SELECT c.competency_id, c.title AS competency_title,
            m.module_id, m.title AS module_title,
            (SELECT COUNT(*) FROM assessments a WHERE a.competency_id = c.competency_id) AS assessment_count,
            (SELECT a.assessment_id FROM assessments a WHERE a.competency_id = c.competency_id LIMIT 1) AS assessment_id
     FROM competencies c
     JOIN modules m ON c.module_id = m.module_id
     ORDER BY m.display_order ASC, m.title ASC, c.display_order ASC"
);
$quiz_modules = [];
while ($row = mysqli_fetch_assoc($quiz_rows)) {
    $mid = $row['module_id'];
    if (!isset($quiz_modules[$mid])) {
        $quiz_modules[$mid] = ['title' => $row['module_title'], 'competencies' => []];
    }
    $quiz_modules[$mid]['competencies'][] = [
        'competency_id'    => $row['competency_id'],
        'title'            => $row['competency_title'],
        'assessment_count' => (int) $row['assessment_count'],
        'assessment_id'    => $row['assessment_id'],
    ];
}

// ---------- Practice Questions: Module -> Competency -> Lesson ----------
$practice_rows = mysqli_query($conn,
    "SELECT l.lesson_id, l.title AS lesson_title,
            c.competency_id, c.title AS competency_title,
            m.module_id, m.title AS module_title,
            (SELECT COUNT(*) FROM practice_questions pq WHERE pq.lesson_id = l.lesson_id) AS practice_count
     FROM lessons l
     JOIN competencies c ON l.competency_id = c.competency_id
     JOIN modules m ON c.module_id = m.module_id
     ORDER BY m.display_order ASC, m.title ASC, c.display_order ASC, l.display_order ASC"
);
$practice_modules = [];
while ($row = mysqli_fetch_assoc($practice_rows)) {
    $mid = $row['module_id'];
    $cid = $row['competency_id'];
    if (!isset($practice_modules[$mid])) {
        $practice_modules[$mid] = [
            'title'          => $row['module_title'],
            'lesson_count'   => 0,
            'practice_count' => 0,
            'competencies'   => [],
        ];
    }
    if (!isset($practice_modules[$mid]['competencies'][$cid])) {
        $practice_modules[$mid]['competencies'][$cid] = [
            'title'   => $row['competency_title'],
            'lessons' => [],
        ];
    }
    $practice_modules[$mid]['competencies'][$cid]['lessons'][] = [
        'lesson_id'      => $row['lesson_id'],
        'title'          => $row['lesson_title'],
        'practice_count' => (int) $row['practice_count'],
    ];
    $practice_modules[$mid]['lesson_count']++;
    $practice_modules[$mid]['practice_count'] += (int) $row['practice_count'];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Quizzes &amp; Practice Questions - DigiSkil</title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="../assets/css/admin.css">
    <style>
        /* Kept inline (not in admin.css) so tab switching never breaks
           because of a stale/cached stylesheet. */
        .seg-tabs {
            display: inline-flex;
            gap: 2px;
            background: #f1f5f9;
            border-radius: 8px;
            padding: 3px;
            margin-bottom: 20px;
        }
        .seg-tab {
            border: none;
            background: none;
            font-family: inherit;
            font-size: 14px;
            font-weight: 600;
            color: #64748b;
            padding: 7px 16px;
            border-radius: 6px;
            cursor: pointer;
        }
        .seg-tab:hover {
            color: #0f172a;
        }
        .seg-tab.active {
            background: #fff;
            color: #0f172a;
            box-shadow: 0 1px 2px rgba(15, 23, 42, 0.1);
        }
        /* Overrides .competency-accordion's 55vh cap (that rule was built
           for a small popup elsewhere) so this page's longer lists scroll
           with the page instead of getting clipped inside a tiny box. */
        .competency-accordion {
            max-height: none !important;
            overflow: visible !important;
            padding-right: 0 !important;
        }
    </style>
</head>
<body>
<?php include '_sidebar.php'; ?>
    <h1>Quizzes &amp; Practice Questions</h1>
    <p class="welcome-text">Quizzes are graded mastery assessments (one per competency). Practice Questions are ungraded "Quick Checks" shown after a lesson.</p>

    <div class="dashboard-panel">

        <div class="seg-tabs">
            <button type="button" class="seg-tab <?php echo $active_tab === 'quiz' ? 'active' : ''; ?>" data-tab="quiz" onclick="switchTab('quiz')">Quizzes</button>
            <button type="button" class="seg-tab <?php echo $active_tab === 'practice' ? 'active' : ''; ?>" data-tab="practice" onclick="switchTab('practice')">Practice Questions</button>
        </div>

        <!-- ---------- QUIZ TAB ---------- -->
        <div id="tab-quiz" data-panel="quiz" style="display:<?php echo $active_tab === 'quiz' ? 'block' : 'none'; ?>;">
            <?php if (!empty($quiz_modules)): ?>
                <div class="competency-accordion practice-picker-accordion">
                    <?php foreach ($quiz_modules as $module): ?>
                        <div class="accordion-item">
                            <button type="button" class="accordion-header" onclick="toggleAccordion(this)">
                                <span><?php echo htmlspecialchars($module['title']); ?></span>
                                <span class="accordion-meta">
                                    <?php echo count($module['competencies']); ?> competenc<?php echo count($module['competencies']) === 1 ? 'y' : 'ies'; ?>
                                    <i class="fa-solid fa-chevron-down"></i>
                                </span>
                            </button>
                            <div class="accordion-body">
                                <ul class="lesson-list">
                                    <?php foreach ($module['competencies'] as $comp): ?>
                                        <li class="lesson-list-item">
                                            <span class="lesson-name"><?php echo htmlspecialchars($comp['title']); ?></span>
                                            <span class="lesson-material-count">
                                                <?php echo $comp['assessment_count'] > 0 ? 'Assessment set' : 'No assessment yet'; ?>
                                            </span>
                                            <a href="manage_quizzes.php?competency_id=<?php echo $comp['competency_id']; ?>" class="btn-manage-materials">Manage Assessment</a>
                                            <?php if ($comp['assessment_count'] > 0): ?>
                                                <a href="manage_quizzes.php?delete_assessment=1&id=<?php echo $comp['assessment_id']; ?>&competency_id=<?php echo $comp['competency_id']; ?>"
                                                   class="icon-btn danger" title="Delete this quiz"
                                                   onclick="return confirm('Delete this quiz and all its questions? This cannot be undone.');">
                                                    <i class="fa-solid fa-trash"></i>
                                                </a>
                                            <?php endif; ?>
                                        </li>
                                    <?php endforeach; ?>
                                </ul>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <p class="empty-note">
                    No competencies exist yet. Go to
                    <a href="manage_modules.php">Training / Course Management</a>,
                    create a course, then add competencies to it before adding a quiz.
                </p>
            <?php endif; ?>
        </div>

        <!-- ---------- PRACTICE TAB ---------- -->
        <div id="tab-practice" data-panel="practice" style="display:<?php echo $active_tab === 'practice' ? 'block' : 'none'; ?>;">
            <?php if (!empty($practice_modules)): ?>
                <div class="competency-accordion practice-picker-accordion">
                    <?php foreach ($practice_modules as $module): ?>
                        <div class="accordion-item">
                            <button type="button" class="accordion-header" onclick="toggleAccordion(this)">
                                <span><?php echo htmlspecialchars($module['title']); ?></span>
                                <span class="accordion-meta">
                                    <?php echo $module['lesson_count']; ?> lesson<?php echo $module['lesson_count'] === 1 ? '' : 's'; ?>,
                                    <?php echo $module['practice_count']; ?> practice Q<?php echo $module['practice_count'] === 1 ? '' : 's'; ?>
                                    <i class="fa-solid fa-chevron-down"></i>
                                </span>
                            </button>
                            <div class="accordion-body">
                                <?php foreach ($module['competencies'] as $comp): ?>
                                    <div class="competency-group">
                                        <p class="competency-group-heading"><?php echo htmlspecialchars($comp['title']); ?></p>
                                        <ul class="lesson-list">
                                            <?php foreach ($comp['lessons'] as $lesson): ?>
                                                <li class="lesson-list-item">
                                                    <span class="lesson-name"><?php echo htmlspecialchars($lesson['title']); ?></span>
                                                    <span class="lesson-material-count">
                                                        <?php echo $lesson['practice_count']; ?> Practice Q<?php echo $lesson['practice_count'] === 1 ? '' : 's'; ?>
                                                    </span>
                                                    <a href="manage_practice.php?lesson_id=<?php echo $lesson['lesson_id']; ?>" class="btn-manage-materials">Manage Practice Qs</a>
                                                </li>
                                            <?php endforeach; ?>
                                        </ul>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <p class="empty-note">
                    No lessons exist yet. Go to
                    <a href="manage_lessons.php">Lesson Management</a>
                    and add lessons before adding practice questions.
                </p>
            <?php endif; ?>
        </div>

    </div>
<?php include '_footer.php'; ?>
    <script>
        function toggleAccordion(headerEl) {
            headerEl.parentElement.classList.toggle('open');
        }

        function switchTab(tab) {
            document.querySelectorAll('.seg-tab').forEach(function (btn) {
                btn.classList.toggle('active', btn.dataset.tab === tab);
            });
            document.querySelectorAll('[data-panel]').forEach(function (panel) {
                panel.style.display = (panel.dataset.panel === tab) ? 'block' : 'none';
            });
            var url = new URL(window.location);
            url.searchParams.set('tab', tab);
            window.history.replaceState({}, '', url);
        }
    </script>
</body>
</html>