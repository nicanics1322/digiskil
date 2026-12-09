<?php
require_once '../includes/auth_check.php';
require_role('learner');
require_once '../includes/db_connect.php';
require_once '../includes/enrollment.php';
enrollment_ensure_schema($conn);

$learner_id = (int) $_SESSION['user_id'];

// ---------- FETCH EVERY PUBLISHED MATERIAL, GROUPED BY MODULE ----------
$materials_result = mysqli_query($conn,
    "SELECT lm.material_id, lm.title, lm.material_type, lm.external_url, lm.file_path,
            c.competency_id, c.title AS competency_title,
            m.module_id, m.title AS module_title, m.display_order AS module_order
     FROM learning_materials lm
     JOIN lessons l ON lm.lesson_id = l.lesson_id
     JOIN competencies c ON l.competency_id = c.competency_id
     JOIN modules m ON c.module_id = m.module_id
     WHERE m.status = 'published' AND m.module_id IN (SELECT e.module_id FROM enrollments e WHERE e.learner_id = {$learner_id})
     ORDER BY m.display_order ASC, c.display_order ASC, lm.material_id DESC"
);
$materials_list = $materials_result ? mysqli_fetch_all($materials_result, MYSQLI_ASSOC) : [];

$groups = []; // module_id => ['title' => ..., 'items' => [...]]
foreach ($materials_list as $row) {
    $mid = $row['module_id'];
    if (!isset($groups[$mid])) {
        $groups[$mid] = ['title' => $row['module_title'], 'items' => []];
    }
    $groups[$mid]['items'][] = $row;
}
$total_resources = count($materials_list);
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
    <title>Resources - DigiSkil</title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="../assets/css/learner.css?v=<?php echo filemtime('../assets/css/learner.css'); ?>">
</head>
<body>

<?php include '_header.php'; ?>

    <div class="page-header">
        <h1>Resources</h1>
        <p>Every material shared across your courses, in one place.</p>
    </div>

    <?php if ($total_resources === 0): ?>
        <div class="empty-state">
            <p>No resources are available yet. Check back soon — your facilitator will let you know when new materials are added.</p>
        </div>
    <?php else: ?>

        <div class="course-toolbar">
            <div class="toolbar-field toolbar-field-grow">
                <label for="resourceSearch">Search</label>
                <input type="text" id="resourceSearch" class="toolbar-control" placeholder="Search by title or course...">
            </div>
            <div class="toolbar-field">
                <label for="resourceTypeFilter">Type</label>
                <select id="resourceTypeFilter" class="toolbar-control">
                    <option value="all">All types</option>
                    <option value="file">Files</option>
                    <option value="link">Links</option>
                </select>
            </div>
        </div>

        <p class="resource-count-label" id="resourceCountLabel"><?php echo $total_resources; ?> resource<?php echo $total_resources === 1 ? '' : 's'; ?> across <?php echo count($groups); ?> course<?php echo count($groups) === 1 ? '' : 's'; ?></p>

        <div id="resourceGroups">
            <?php $first = true; ?>
            <?php foreach ($groups as $group): ?>
                <details class="resource-group" <?php echo $first ? 'open' : ''; ?> data-group>
                    <summary class="resource-group-summary">
                        <span class="resource-group-title"><?php echo htmlspecialchars($group['title']); ?></span>
                        <span class="resource-group-count"><?php echo count($group['items']); ?></span>
                    </summary>
                    <div class="resource-list resource-list-grouped">
                        <?php foreach ($group['items'] as $r):
                            $href = '#';
                            if ($r['material_type'] === 'link' && $r['external_url']) {
                                $href = $r['external_url'];
                            } elseif ($r['file_path']) {
                                $href = '../uploads/materials/' . $r['file_path'];
                            }
                            $search_blob = mb_strtolower($r['title'] . ' ' . $group['title'] . ' ' . $r['competency_title']);
                        ?>
                            <a class="resource-item" href="<?php echo htmlspecialchars($href); ?>" target="_blank" rel="noopener"
                               data-type="<?php echo htmlspecialchars($r['material_type']); ?>"
                               data-search="<?php echo htmlspecialchars($search_blob); ?>">
                                <span class="resource-icon">
                                    <i class="fa-solid <?php echo $r['material_type'] === 'link' ? 'fa-link' : 'fa-paperclip'; ?>"></i>
                                </span>
                                <span>
                                    <div class="resource-info-title"><?php echo htmlspecialchars($r['title']); ?></div>
                                    <div class="resource-info-sub"><?php echo htmlspecialchars($r['competency_title']); ?></div>
                                </span>
                            </a>
                        <?php endforeach; ?>
                    </div>
                </details>
                <?php $first = false; ?>
            <?php endforeach; ?>
        </div>

        <p class="course-empty-filter" id="resourceEmptyFilter" style="display:none;">No resources match your search or filter.</p>

        <script>
        (function () {
            var searchBox  = document.getElementById('resourceSearch');
            var typeSelect = document.getElementById('resourceTypeFilter');
            var groups     = Array.prototype.slice.call(document.querySelectorAll('[data-group]'));
            var emptyMsg   = document.getElementById('resourceEmptyFilter');

            function applyFilters() {
                var term = searchBox.value.trim().toLowerCase();
                var type = typeSelect.value;
                var anyVisible = false;

                groups.forEach(function (group) {
                    var items = Array.prototype.slice.call(group.querySelectorAll('.resource-item'));
                    var groupHasMatch = false;

                    items.forEach(function (item) {
                        var matchesType = type === 'all' || item.dataset.type === type;
                        var matchesSearch = !term || item.dataset.search.indexOf(term) !== -1;
                        var show = matchesType && matchesSearch;
                        item.style.display = show ? '' : 'none';
                        if (show) groupHasMatch = true;
                    });

                    group.style.display = groupHasMatch ? '' : 'none';
                    if (groupHasMatch) {
                        anyVisible = true;
                        if (term) group.open = true;
                    }
                });

                emptyMsg.style.display = anyVisible ? 'none' : 'block';
            }

            searchBox.addEventListener('input', applyFilters);
            typeSelect.addEventListener('change', applyFilters);
        })();
        </script>

    <?php endif; ?>

<?php include '_footer.php'; ?>
</body>
</html>