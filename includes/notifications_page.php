<?php
// Shared "View all notifications" body. The including page sets $notif_role and
// has already authenticated. Everything is scoped to the session user's id.
require_once __DIR__ . '/notifications.php';
notifications_ensure_schema($conn);
start_session_once();
$user_id = (int) $_SESSION['user_id'];

$filter = ($_GET['filter'] ?? 'all') === 'unread' ? 'unread' : 'all';
$page = max(1, (int) ($_GET['page'] ?? 1));
$per = 20;
$where = 'user_id = ?' . ($filter === 'unread' ? ' AND is_read = 0' : '');
$c = mysqli_prepare($conn, "SELECT COUNT(*) FROM notifications WHERE $where");
mysqli_stmt_bind_param($c, 'i', $user_id); mysqli_stmt_execute($c);
$total = (int) mysqli_stmt_get_result($c)->fetch_row()[0]; mysqli_stmt_close($c);
$pages = max(1, (int) ceil($total / $per)); $page = min($page, $pages); $off = ($page - 1) * $per;
$stmt = mysqli_prepare($conn, "SELECT notification_id, title, message, related_url, actor_name, actor_role, is_read, created_at
    FROM notifications WHERE $where ORDER BY created_at DESC, notification_id DESC LIMIT $per OFFSET $off");
mysqli_stmt_bind_param($stmt, 'i', $user_id); mysqli_stmt_execute($stmt);
$notifications = mysqli_stmt_get_result($stmt)->fetch_all(MYSQLI_ASSOC); mysqli_stmt_close($stmt);
$show_actor = ($notif_role ?? '') !== 'learner';
?>
<style>
.notification-row { display:flex; gap:14px; align-items:flex-start; padding:16px 0; border-bottom:1px solid #e2e8f0; }
.notification-row.unread { background:#eff6ff; margin:0 -12px; padding:16px 12px; border-radius:8px; }
.notification-row h3 { margin:0 0 5px; font-size:16px; color:#0f172a; }
.notification-row p { margin:0 0 5px; color:#475569; }
.notification-meta { color:#64748b; font-size:13px; }
.notification-actions { margin-left:auto; white-space:nowrap; }
.notification-actions button,.notification-actions a { border:0; background:none; color:#0369a1; cursor:pointer; text-decoration:none; margin-left:10px; font:inherit; }
.notif-toolbar { display:flex; gap:14px; align-items:center; flex-wrap:wrap; margin-bottom:16px; }
.notif-toolbar button,.notif-toolbar a { border:0; background:none; color:#0369a1; cursor:pointer; text-decoration:none; font:inherit; padding:0; }
.notif-toolbar .on { font-weight:700; color:#0f172a; }
</style>
<div class="notif-toolbar">
    <a href="notifications.php" class="<?php echo $filter === 'all' ? 'on' : ''; ?>">All</a>
    <a href="notifications.php?filter=unread" class="<?php echo $filter === 'unread' ? 'on' : ''; ?>">Unread</a>
    <form method="post"><input type="hidden" name="action" value="read_all"><button type="submit">Mark all as read</button></form>
    <form method="post" onsubmit="return confirm('Delete all notifications you have already read?');"><input type="hidden" name="action" value="clear_read"><button type="submit">Clear read</button></form>
</div>
<?php if (!$notifications): ?><p class="empty-note">No notifications<?php echo $filter === 'unread' ? ' unread' : ' yet'; ?>.</p><?php endif; ?>
<?php foreach ($notifications as $n): ?>
    <article class="notification-row <?php echo !$n['is_read'] ? 'unread' : ''; ?>">
        <i class="fa-solid fa-bell" style="color:#0284c7;margin-top:3px;"></i>
        <div><h3><?php echo htmlspecialchars($n['title']); ?></h3>
            <p><?php echo htmlspecialchars($n['message']); ?></p>
            <div class="notification-meta"><?php if ($show_actor && $n['actor_name']): ?>By <?php echo htmlspecialchars($n['actor_name']); ?> (<?php echo htmlspecialchars(ucfirst($n['actor_role'] ?: 'system')); ?>) · <?php endif; ?><?php echo date('M j, Y g:i A', strtotime($n['created_at'])); ?></div>
        </div>
        <div class="notification-actions">
            <?php if ($n['related_url']): ?><a href="<?php echo htmlspecialchars($n['related_url']); ?>">Open</a><?php endif; ?>
            <?php if (!$n['is_read']): ?><form method="post" style="display:inline"><input type="hidden" name="action" value="read"><input type="hidden" name="filter" value="<?php echo $filter; ?>"><input type="hidden" name="notification_id" value="<?php echo (int) $n['notification_id']; ?>"><button type="submit">Mark read</button></form><?php endif; ?>
            <form method="post" style="display:inline"><input type="hidden" name="action" value="delete"><input type="hidden" name="filter" value="<?php echo $filter; ?>"><input type="hidden" name="notification_id" value="<?php echo (int) $n['notification_id']; ?>"><button type="submit">Dismiss</button></form>
        </div>
    </article>
<?php endforeach; ?>
<?php if ($pages > 1): ?>
<div class="notif-toolbar" style="margin-top:14px">
    <?php if ($page > 1): ?><a href="?filter=<?php echo $filter; ?>&page=<?php echo $page - 1; ?>">‹ Newer</a><?php endif; ?>
    <span>Page <?php echo $page; ?> of <?php echo $pages; ?></span>
    <?php if ($page < $pages): ?><a href="?filter=<?php echo $filter; ?>&page=<?php echo $page + 1; ?>">Older ›</a><?php endif; ?>
</div>
<?php endif; ?>