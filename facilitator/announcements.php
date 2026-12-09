<?php
require_once '../includes/auth_check.php';
require_role('facilitator');
require_once '../includes/db_connect.php';
require_once '../includes/functions.php';
require_once '../includes/enrollment.php';
require_once '../includes/announcement_audience.php';

enrollment_ensure_schema($conn);
announcement_ensure_schema($conn);

$facilitator_id = (int) $_SESSION['user_id'];
$errors = [];
$audience_options = [
    'all' => 'Everyone',
    'learner' => 'All Learners',
    'selected' => 'Selected Learners (choose who)',
    'facilitator' => 'Facilitators Only',
];
$form_title = '';
$form_message = '';
$form_audience = 'all';
$form_selected = [];      // learner_id => true (kept when the form is re-shown with an error)
$form_batch = '';

function ann_h($v) { return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8'); }

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'add') {
    $title_raw = $_POST['title'] ?? '';
    $message_raw = $_POST['message'] ?? '';
    $form_title = is_string($title_raw) ? trim($title_raw) : '';
    $form_message = is_string($message_raw) ? trim($message_raw) : '';
    $audience_raw = $_POST['audience'] ?? 'all';
    $form_audience = is_string($audience_raw) && isset($audience_options[$audience_raw]) ? $audience_raw : 'all';
    $batch_raw = $_POST['save_batch'] ?? '';
    $form_batch = is_string($batch_raw) ? trim($batch_raw) : '';

    $ids = [];
    if ($form_audience === 'selected') {
        $posted = array_unique(array_map('intval', (array) ($_POST['learner_ids'] ?? [])));
        foreach ($posted as $pid) if ($pid > 0) $form_selected[$pid] = true;
        if ($posted) {
            // Only real, active learners can be recipients.
            $in = implode(',', array_map('intval', $posted));
            $rs = mysqli_query($conn, "SELECT user_id FROM users WHERE role = 'learner' AND account_status = 'active' AND user_id IN ($in)");
            foreach ($rs->fetch_all(MYSQLI_ASSOC) as $r) $ids[] = (int) $r['user_id'];
        }
    }

    if ($form_title === '' || $form_message === '') {
        $errors[] = 'Title and message are both required.';
    } elseif ($form_audience === 'selected' && !$ids) {
        $errors[] = 'Pick at least one learner to send this announcement to.';
    } elseif (mb_strlen($form_batch) > 150) {
        $errors[] = 'Batch name is too long (150 characters max).';
    } else {
        try {
            mysqli_begin_transaction($conn);

            $stmt = mysqli_prepare($conn,
                'INSERT INTO announcements (title, message, audience, is_pinned, created_by) VALUES (?, ?, ?, 0, ?)');
            mysqli_stmt_bind_param($stmt, 'sssi', $form_title, $form_message, $form_audience, $facilitator_id);
            mysqli_stmt_execute($stmt);
            $announcement_id = (int) mysqli_insert_id($conn);
            mysqli_stmt_close($stmt);

            if ($form_audience === 'selected') {
                $rstmt = mysqli_prepare($conn, 'INSERT IGNORE INTO announcement_recipients (announcement_id, learner_id) VALUES (?, ?)');
                foreach ($ids as $lid) {
                    mysqli_stmt_bind_param($rstmt, 'ii', $announcement_id, $lid);
                    mysqli_stmt_execute($rstmt);
                }
                mysqli_stmt_close($rstmt);

                // Optional: remember this selection as a batch for next time.
                if ($form_batch !== '') {
                    $gstmt = mysqli_prepare($conn, 'SELECT group_id FROM learner_groups WHERE facilitator_id = ? AND group_name = ? LIMIT 1');
                    mysqli_stmt_bind_param($gstmt, 'is', $facilitator_id, $form_batch);
                    mysqli_stmt_execute($gstmt);
                    $g = mysqli_fetch_assoc(mysqli_stmt_get_result($gstmt));
                    mysqli_stmt_close($gstmt);
                    if ($g) {
                        $group_id = (int) $g['group_id'];
                    } else {
                        $gi = mysqli_prepare($conn, 'INSERT INTO learner_groups (facilitator_id, group_name) VALUES (?, ?)');
                        mysqli_stmt_bind_param($gi, 'is', $facilitator_id, $form_batch);
                        mysqli_stmt_execute($gi);
                        $group_id = (int) mysqli_insert_id($conn);
                        mysqli_stmt_close($gi);
                    }
                    $mstmt = mysqli_prepare($conn, 'INSERT IGNORE INTO group_members (group_id, learner_id) VALUES (?, ?)');
                    foreach ($ids as $lid) {
                        mysqli_stmt_bind_param($mstmt, 'ii', $group_id, $lid);
                        mysqli_stmt_execute($mstmt);
                    }
                    mysqli_stmt_close($mstmt);
                }
            }

            mysqli_commit($conn);
            // The announcement is saved; recording and telling people must never undo that.
            try {
                log_activity($conn, 'Posted announcement', '"' . $form_title . '" (audience: ' . $form_audience . ($form_audience === 'selected' ? ', ' . count($ids) . ' learner(s)' : '') . ')');
                announcement_notify($conn, $announcement_id, $form_title, $form_audience, 'facilitator');
            } catch (Throwable $e) { /* ignore */ }
            redirect_to('announcements.php?posted=1' . ($form_audience === 'selected' ? '&n=' . count($ids) : ''));
        } catch (Throwable $e) {
            try { mysqli_rollback($conn); } catch (Throwable $e2) {}
            $errors[] = 'The announcement could not be saved right now. Please try again.';
        }
    }
}

$success_msg = '';
if (isset($_GET['posted'])) {
    $n = (int) ($_GET['n'] ?? 0);
    $success_msg = $n > 0
        ? 'Announcement sent to ' . $n . ' learner' . ($n === 1 ? '' : 's') . '.'
        : 'Announcement posted successfully.';
}

// ---------- Data for the recipient picker ----------
$learners = mysqli_query($conn,
    "SELECT user_id, full_name, username, community FROM users
      WHERE role = 'learner' AND account_status = 'active' ORDER BY full_name ASC")->fetch_all(MYSQLI_ASSOC);

$learner_courses = [];   // learner_id => [module_id,...]
$courses = mysqli_query($conn,
    "SELECT m.module_id, m.title, COUNT(e.learner_id) AS n
       FROM modules m JOIN enrollments e ON e.module_id = m.module_id
      GROUP BY m.module_id, m.title ORDER BY m.title ASC")->fetch_all(MYSQLI_ASSOC);
foreach (mysqli_query($conn, "SELECT module_id, learner_id FROM enrollments")->fetch_all(MYSQLI_ASSOC) as $r) {
    $learner_courses[(int) $r['learner_id']][] = (int) $r['module_id'];
}

$learner_groups = [];    // learner_id => [group_id,...]
$gstmt = mysqli_prepare($conn,
    "SELECT g.group_id, g.group_name, COUNT(gm.learner_id) AS n
       FROM learner_groups g LEFT JOIN group_members gm ON gm.group_id = g.group_id
      WHERE g.facilitator_id = ? GROUP BY g.group_id, g.group_name ORDER BY g.group_name ASC");
mysqli_stmt_bind_param($gstmt, 'i', $facilitator_id);
mysqli_stmt_execute($gstmt);
$groups = mysqli_stmt_get_result($gstmt)->fetch_all(MYSQLI_ASSOC);
mysqli_stmt_close($gstmt);
$mstmt = mysqli_prepare($conn,
    "SELECT gm.group_id, gm.learner_id FROM group_members gm
       JOIN learner_groups g ON g.group_id = gm.group_id WHERE g.facilitator_id = ?");
mysqli_stmt_bind_param($mstmt, 'i', $facilitator_id);
mysqli_stmt_execute($mstmt);
foreach (mysqli_stmt_get_result($mstmt)->fetch_all(MYSQLI_ASSOC) as $r) {
    $learner_groups[(int) $r['learner_id']][] = (int) $r['group_id'];
}
mysqli_stmt_close($mstmt);

$communities = [];
foreach ($learners as $l) {
    $c = trim((string) ($l['community'] ?? ''));
    if ($c !== '') $communities[$c] = true;
}
ksort($communities, SORT_NATURAL | SORT_FLAG_CASE);

// ---------- Announcements list ----------
// Announcements addressed to Facilitators, plus everything this Facilitator posted themselves.
$stmt = mysqli_prepare($conn,
    "SELECT a.*, u.full_name AS author_name
       FROM announcements a JOIN users u ON a.created_by = u.user_id
      WHERE a.audience IN ('all', 'facilitator') OR a.created_by = ?
      ORDER BY a.is_pinned DESC, a.created_at DESC");
$announcements_list = [];
if ($stmt) {
    mysqli_stmt_bind_param($stmt, 'i', $facilitator_id);
    if (mysqli_stmt_execute($stmt)) {
        $result = mysqli_stmt_get_result($stmt);
        if ($result) $announcements_list = mysqli_fetch_all($result, MYSQLI_ASSOC);
    }
    mysqli_stmt_close($stmt);
}

// Who received each "selected" announcement.
$recipients_by_ann = [];
$sel_ids = [];
foreach ($announcements_list as $a) if ($a['audience'] === 'selected') $sel_ids[] = (int) $a['announcement_id'];
if ($sel_ids) {
    $in = implode(',', $sel_ids);
    $rs = mysqli_query($conn,
        "SELECT ar.announcement_id, u.full_name FROM announcement_recipients ar
           JOIN users u ON u.user_id = ar.learner_id
          WHERE ar.announcement_id IN ($in) ORDER BY u.full_name ASC");
    foreach ($rs->fetch_all(MYSQLI_ASSOC) as $r) $recipients_by_ann[(int) $r['announcement_id']][] = $r['full_name'];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Announcements - DigiSkil</title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="../assets/css/admin.css">
    <style>
        .rp-box { border:1px solid #e2e8f0; border-radius:10px; padding:14px; margin-top:10px; background:#f8fafc; }
        .rp-toolbar { display:grid; grid-template-columns: 2fr 1fr 1fr 1fr; gap:10px; }
        .rp-toolbar input, .rp-toolbar select { width:100%; margin:0; }
        .rp-actions { display:flex; gap:8px; align-items:center; flex-wrap:wrap; margin:12px 0 8px; }
        /* Scoped + explicit so the form's generic "dark button, blue on hover" rules can't clash with them. */
        .stacked-form .rp-actions button.rp-btn {
            margin:0; padding:7px 12px; font-size:13px; line-height:1.2;
            background-color:#fff; color:#0f172a; border:1px solid #cbd5e1; border-radius:8px; cursor:pointer;
        }
        .stacked-form .rp-actions button.rp-btn:hover,
        .stacked-form .rp-actions button.rp-btn:focus-visible {
            background-color:#e0f2fe; color:#0f172a; border-color:#0284c7;
        }
        .stacked-form .rp-actions button.rp-btn:active { background-color:#bae6fd; color:#0f172a; }
        .rp-actions label { display:flex; align-items:center; gap:6px; margin:0; font-weight:normal; font-size:13px; }
        .rp-actions input[type=checkbox] { width:auto; margin:0; }
        .rp-count { margin-left:auto; font-size:13px; color:#475569; }
        .rp-count strong { color:#0f172a; }
        .rp-list { max-height:300px; overflow:auto; border:1px solid #e2e8f0; border-radius:8px; background:#fff; }
        .rp-row { display:flex; gap:10px; align-items:center; padding:8px 12px; margin:0; font-weight:normal; border-bottom:1px solid #f1f5f9; cursor:pointer; }
        .rp-row:hover { background:#f8fafc; }
        .rp-row input[type=checkbox] { width:auto; margin:0; flex:none; }
        .rp-user { color:#94a3b8; font-size:12px; }
        .rp-tag { margin-left:auto; font-size:11px; background:#e0f2fe; color:#075985; padding:2px 8px; border-radius:999px; }
        .rp-empty { padding:16px; text-align:center; color:#94a3b8; margin:0; display:none; }
        @media (max-width: 800px) { .rp-toolbar { grid-template-columns: 1fr 1fr; } .rp-toolbar input { grid-column: 1 / -1; } }
    </style>
</head>
<body>

<?php include '_sidebar.php'; ?>

    <h1>Announcements</h1>
    <p class="welcome-text">Post updates for everyone, all learners, or just the learners you choose, and view announcements shared with Facilitators.</p>

    <?php if (!empty($errors)): ?>
        <div class="error-box">
            <ul><?php foreach ($errors as $error): ?><li><?php echo ann_h($error); ?></li><?php endforeach; ?></ul>
        </div>
    <?php endif; ?>

    <?php if ($success_msg): ?>
        <div class="success-box"><?php echo ann_h($success_msg); ?></div>
    <?php endif; ?>

    <div class="dashboard-panel" style="margin-bottom:24px;">
        <h2>Post New Announcement</h2>
        <form method="POST" action="announcements.php" class="stacked-form">
            <input type="hidden" name="action" value="add">

            <label for="announcement-title">Title</label>
            <input id="announcement-title" type="text" name="title" required maxlength="150" value="<?php echo ann_h($form_title); ?>">

            <label for="announcement-message">Message</label>
            <textarea id="announcement-message" name="message" rows="4" required><?php echo ann_h($form_message); ?></textarea>

            <label for="announcement-audience">Send to</label>
            <select id="announcement-audience" name="audience">
                <?php foreach ($audience_options as $value => $label): ?>
                    <option value="<?php echo ann_h($value); ?>" <?php echo $form_audience === $value ? 'selected' : ''; ?>><?php echo ann_h($label); ?></option>
                <?php endforeach; ?>
            </select>
            <p class="field-hint">Facilitators can post, but only Admins can pin or manage all announcements.</p>

            <div id="rp-picker" style="display:none;">
                <div class="rp-box">
                    <div class="rp-toolbar">
                        <input type="text" id="rp-search" placeholder="Search by name or username" autocomplete="off">
                        <select id="rp-course">
                            <option value="">All courses</option>
                            <?php foreach ($courses as $c): ?>
                                <option value="<?php echo (int) $c['module_id']; ?>"><?php echo ann_h($c['title']); ?> (<?php echo (int) $c['n']; ?>)</option>
                            <?php endforeach; ?>
                        </select>
                        <select id="rp-group">
                            <option value="">All batches</option>
                            <?php foreach ($groups as $g): ?>
                                <option value="<?php echo (int) $g['group_id']; ?>"><?php echo ann_h($g['group_name']); ?> (<?php echo (int) $g['n']; ?>)</option>
                            <?php endforeach; ?>
                        </select>
                        <select id="rp-community">
                            <option value="">All communities</option>
                            <?php foreach (array_keys($communities) as $c): ?>
                                <option value="<?php echo ann_h($c); ?>"><?php echo ann_h($c); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="rp-actions">
                        <button type="button" class="rp-btn" id="rp-select-shown">Select all shown</button>
                        <button type="button" class="rp-btn" id="rp-unselect-shown">Unselect shown</button>
                        <button type="button" class="rp-btn" id="rp-clear">Clear all</button>
                        <label><input type="checkbox" id="rp-only"> Show selected only</label>
                        <span class="rp-count"><strong id="rp-selected">0</strong> selected &middot; <span id="rp-shown">0</span> shown of <?php echo count($learners); ?></span>
                    </div>

                    <div class="rp-list" id="rp-list">
                        <?php foreach ($learners as $l):
                            $lid = (int) $l['user_id'];
                            $lc = $learner_courses[$lid] ?? [];
                            $lg = $learner_groups[$lid] ?? [];
                            $comm = trim((string) ($l['community'] ?? ''));
                        ?>
                        <label class="rp-row"
                               data-search="<?php echo ann_h(mb_strtolower($l['full_name'] . ' ' . ($l['username'] ?? ''))); ?>"
                               data-courses=",<?php echo implode(',', $lc); ?>,"
                               data-groups=",<?php echo implode(',', $lg); ?>,"
                               data-community="<?php echo ann_h($comm); ?>">
                            <input type="checkbox" name="learner_ids[]" value="<?php echo $lid; ?>" <?php echo isset($form_selected[$lid]) ? 'checked' : ''; ?>>
                            <span><?php echo ann_h($l['full_name']); ?></span>
                            <span class="rp-user"><?php echo ann_h($l['username'] ?? ''); ?></span>
                            <?php if ($comm !== ''): ?><span class="rp-tag"><?php echo ann_h($comm); ?></span><?php endif; ?>
                        </label>
                        <?php endforeach; ?>
                        <p class="rp-empty" id="rp-empty">No learners match these filters.</p>
                    </div>
                    <?php if (!$learners): ?><p class="empty-note">There are no active learners yet.</p><?php endif; ?>

                    <label for="rp-batch" style="margin-top:14px;">Save this selection as a batch (optional)</label>
                    <input id="rp-batch" type="text" name="save_batch" maxlength="150" value="<?php echo ann_h($form_batch); ?>"
                           placeholder="e.g., Barangay Tangab – Batch 1">
                    <p class="field-hint">Saved batches show up in the Batch filter next time, and in Enrollments under &ldquo;enroll a whole group&rdquo;.</p>
                </div>
            </div>

            <button type="submit">Post Announcement</button>
        </form>
    </div>

    <div class="dashboard-panel">
        <h2>Announcements</h2>
        <?php if (count($announcements_list) === 0): ?>
            <p class="empty-note">No announcements to show yet. Post one above or check back later.</p>
        <?php else: ?>
            <?php foreach ($announcements_list as $announcement): ?>
                <?php
                $aid = (int) $announcement['announcement_id'];
                $is_sel = $announcement['audience'] === 'selected';
                $names = $recipients_by_ann[$aid] ?? [];
                $audience_label = $is_sel
                    ? 'Selected learners (' . count($names) . ')'
                    : ($audience_options[$announcement['audience']] ?? ucfirst($announcement['audience']));
                ?>
                <article style="margin-bottom:18px; padding-bottom:18px; border-bottom:1px solid #e2e8f0;">
                    <h2 style="margin-bottom:6px;">
                        <?php echo ann_h($announcement['title']); ?>
                        <?php if ((int) $announcement['is_pinned'] === 1): ?><span class="badge badge-draft" style="margin-left:8px;">Pinned</span><?php endif; ?>
                    </h2>
                    <p style="white-space:pre-wrap; color:#334155;"><?php echo ann_h($announcement['message']); ?></p>
                    <p style="color:#64748b; font-size:0.85rem; margin-top:6px;">
                        Audience: <?php echo ann_h($audience_label); ?> &middot;
                        Posted by <?php echo ann_h($announcement['author_name']); ?> &middot;
                        <?php echo ann_h(date('M j, Y g:i A', strtotime($announcement['created_at']))); ?>
                    </p>
                    <?php if ($is_sel && $names): ?>
                        <details style="margin-top:6px; font-size:0.85rem; color:#475569;">
                            <summary style="cursor:pointer;">View recipients</summary>
                            <p style="margin-top:6px;"><?php echo ann_h(implode(', ', $names)); ?></p>
                        </details>
                    <?php endif; ?>
                </article>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>

<script>
(function () {
    var audience = document.getElementById('announcement-audience');
    var picker   = document.getElementById('rp-picker');
    var search   = document.getElementById('rp-search');
    var course   = document.getElementById('rp-course');
    var group    = document.getElementById('rp-group');
    var comm     = document.getElementById('rp-community');
    var only     = document.getElementById('rp-only');
    var list     = document.getElementById('rp-list');
    var rows     = Array.prototype.slice.call(list.querySelectorAll('.rp-row'));
    var emptyMsg = document.getElementById('rp-empty');
    var elSel    = document.getElementById('rp-selected');
    var elShown  = document.getElementById('rp-shown');

    function box(row) { return row.querySelector('input[type=checkbox]'); }
    function isShown(row) { return row.style.display !== 'none'; }

    function matches(row) {
        var q = search.value.trim().toLowerCase();
        if (q && row.getAttribute('data-search').indexOf(q) === -1) return false;
        if (course.value && row.getAttribute('data-courses').indexOf(',' + course.value + ',') === -1) return false;
        if (group.value && row.getAttribute('data-groups').indexOf(',' + group.value + ',') === -1) return false;
        if (comm.value && row.getAttribute('data-community') !== comm.value) return false;
        if (only.checked && !box(row).checked) return false;
        return true;
    }
    function updateCounts() {
        var sel = 0, shown = 0;
        rows.forEach(function (r) { if (box(r).checked) sel++; if (isShown(r)) shown++; });
        elSel.textContent = sel;
        elShown.textContent = shown;
        emptyMsg.style.display = (shown === 0 && rows.length > 0) ? 'block' : 'none';
    }
    function applyFilters() {
        rows.forEach(function (r) { r.style.display = matches(r) ? 'flex' : 'none'; });
        updateCounts();
    }
    function setShown(state) {
        rows.forEach(function (r) { if (isShown(r)) box(r).checked = state; });
        updateCounts();
    }

    [search].forEach(function (el) { el.addEventListener('input', applyFilters); });
    [course, group, comm, only].forEach(function (el) { el.addEventListener('change', applyFilters); });
    list.addEventListener('change', updateCounts);   // ticking a box only updates the counter, rows don't jump around
    document.getElementById('rp-select-shown').addEventListener('click', function () { setShown(true); });
    document.getElementById('rp-unselect-shown').addEventListener('click', function () { setShown(false); });
    document.getElementById('rp-clear').addEventListener('click', function () {
        rows.forEach(function (r) { box(r).checked = false; });
        if (only.checked) applyFilters(); else updateCounts();
    });
    // Enter in the search box should filter, not submit the announcement.
    search.addEventListener('keydown', function (e) { if (e.key === 'Enter') e.preventDefault(); });

    function togglePicker() { picker.style.display = audience.value === 'selected' ? 'block' : 'none'; }
    audience.addEventListener('change', togglePicker);
    togglePicker();
    applyFilters();
})();
</script>

<?php include '_footer.php'; ?>
</body>
</html>