<?php
// Notification bell. Include once per page:
//   $bell_mode = 'floating' (admin/facilitator: fixed top-right) or 'inline' (learner top bar).
// Polls includes/notification_api.php every 15 s (paused while the tab is hidden), so new
// notifications and the unread badge update without a page refresh.
$bell_mode = $bell_mode ?? 'floating';
if (!defined('KT_BELL_RENDERED')):
define('KT_BELL_RENDERED', true);
?>
<style>
.kt-bell-wrap { position: relative; display: inline-block; }
/* Learner top bar: lift it above page cards/banners so the dropdown is never covered. */
.learner-topbar { position: relative; z-index: 100; }
.kt-bell-wrap.inline { position: relative; z-index: 101; }
.kt-bell-wrap.floating { position: fixed; top: 14px; right: 22px; z-index: 1200; }
.kt-bell-btn { position: relative; width: 40px; height: 40px; border-radius: 50%; border: 1px solid #dbe3ec; background: #fff; color: #334155; cursor: pointer; font-size: 17px; box-shadow: 0 1px 3px rgba(15,23,42,.12); }
.kt-bell-btn:hover { background: #f1f5f9; }
.kt-bell-badge { position: absolute; top: -5px; right: -5px; min-width: 18px; height: 18px; padding: 0 5px; border-radius: 9px; background: #dc2626; color: #fff; font-size: 11px; font-weight: 700; line-height: 18px; text-align: center; box-sizing: border-box; display: none; }
.kt-bell-menu { display: none; position: absolute; right: 0; top: 48px; width: 360px; max-width: calc(100vw - 24px); background: #fff; border: 1px solid #dbe3ec; border-radius: 12px; box-shadow: 0 12px 32px rgba(15,23,42,.18); overflow: hidden; text-align: left; }
.kt-bell-menu.open { display: block; }
.kt-bell-head { display: flex; justify-content: space-between; align-items: center; padding: 12px 14px; border-bottom: 1px solid #e2e8f0; font-weight: 600; color: #0f172a; font-size: 14px; }
.kt-bell-head button { border: 0; background: none; color: #0369a1; cursor: pointer; font-size: 12.5px; }
.kt-bell-list { max-height: 380px; overflow-y: auto; }
.kt-bell-item { display: block; padding: 11px 14px; border-bottom: 1px solid #f1f5f9; cursor: pointer; position: relative; }
.kt-bell-item:hover { background: #f8fafc; }
.kt-bell-item.unread { background: #eff6ff; border-left: 3px solid #0284c7; padding-left: 11px; }
.kt-bell-item .t { font-weight: 600; font-size: 13px; color: #0f172a; margin: 0 22px 2px 0; }
.kt-bell-item .m { font-size: 12.5px; color: #475569; margin: 0 0 3px; }
.kt-bell-item .d { font-size: 11.5px; color: #64748b; }
.kt-bell-item .x { position: absolute; top: 8px; right: 10px; border: 0; background: none; color: #94a3b8; cursor: pointer; font-size: 14px; }
.kt-bell-item .x:hover { color: #dc2626; }
.kt-bell-empty { padding: 26px 14px; text-align: center; color: #64748b; font-size: 13px; }
.kt-bell-foot { padding: 10px 14px; text-align: center; border-top: 1px solid #e2e8f0; background: #f8fafc; }
.kt-bell-foot a { color: #0369a1; font-size: 13px; text-decoration: none; font-weight: 600; }
@media (max-width: 700px) { .kt-bell-wrap.floating { top: 10px; right: 12px; } }
</style>
<div class="kt-bell-wrap <?php echo $bell_mode === 'inline' ? 'inline' : 'floating'; ?>" id="ktBell">
    <button type="button" class="kt-bell-btn" id="ktBellBtn" aria-label="Notifications" aria-haspopup="true" aria-expanded="false">
        <i class="fa-regular fa-bell"></i><span class="kt-bell-badge" id="ktBellBadge">0</span>
    </button>
    <div class="kt-bell-menu" id="ktBellMenu" role="menu">
        <div class="kt-bell-head"><span>Notifications</span><button type="button" id="ktBellReadAll">Mark all as read</button></div>
        <div class="kt-bell-list" id="ktBellList"><div class="kt-bell-empty">Loading…</div></div>
        <div class="kt-bell-foot"><a href="notifications.php">View all notifications</a></div>
    </div>
</div>
<script>
(function () {
    var API = '../includes/notification_api.php', POLL_MS = 15000;
    var btn = document.getElementById('ktBellBtn'), menu = document.getElementById('ktBellMenu');
    var badge = document.getElementById('ktBellBadge'), list = document.getElementById('ktBellList');
    var sig = '', timer = null;

    function post(action, id) {
        var body = new URLSearchParams({ action: action });
        if (id) body.set('notification_id', id);
        return fetch(API, { method: 'POST', credentials: 'same-origin', body: body }).then(function (r) { return r.json(); });
    }
    function setBadge(n) {
        badge.textContent = n > 99 ? '99+' : String(n);
        badge.style.display = n > 0 ? 'block' : 'none';
        document.title = (n > 0 ? '(' + n + ') ' : '') + document.title.replace(/^\(\d+\)\s*/, '');
    }
    function render(data) {
        setBadge(data.unread);
        sig = data.sig || sig;
        if (data.unchanged) return;
        list.textContent = '';
        if (!data.items || !data.items.length) {
            var e = document.createElement('div'); e.className = 'kt-bell-empty'; e.textContent = 'No notifications yet.'; list.appendChild(e); return;
        }
        data.items.forEach(function (n) {
            var row = document.createElement('div');
            row.className = 'kt-bell-item' + (n.is_read == 0 ? ' unread' : '');
            row.setAttribute('role', 'menuitem');
            var t = document.createElement('p'); t.className = 't'; t.textContent = n.title;
            var m = document.createElement('p'); m.className = 'm'; m.textContent = n.message;
            var d = document.createElement('div'); d.className = 'd'; d.textContent = n.created_label;
            var x = document.createElement('button'); x.type = 'button'; x.className = 'x'; x.title = 'Dismiss'; x.textContent = '×';
            x.addEventListener('click', function (ev) { ev.stopPropagation(); post('delete', n.notification_id).then(render); });
            row.append(t, m, d, x);
            row.addEventListener('click', function () {
                var go = function () { if (n.related_url) window.location.href = n.related_url; };
                if (n.is_read == 0) post('read', n.notification_id).then(function (r) { render(r); go(); }); else go();
            });
            list.appendChild(row);
        });
    }
    function poll(force) {
        if (document.hidden && !force) return;
        fetch(API + '?action=list' + (force ? '' : '&sig=' + encodeURIComponent(sig)), { credentials: 'same-origin', cache: 'no-store' })
            .then(function (r) { return r.ok ? r.json() : null; })
            .then(function (d) { if (d && d.ok) render(d); })
            .catch(function () {});
    }
    btn.addEventListener('click', function (ev) {
        ev.stopPropagation();
        var open = menu.classList.toggle('open');
        btn.setAttribute('aria-expanded', open ? 'true' : 'false');
        if (open) poll(true);
    });
    document.addEventListener('click', function (ev) { if (!menu.contains(ev.target)) { menu.classList.remove('open'); btn.setAttribute('aria-expanded', 'false'); } });
    document.getElementById('ktBellReadAll').addEventListener('click', function () { post('read_all').then(render); });
    document.addEventListener('visibilitychange', function () { if (!document.hidden) poll(true); });
    poll(true);
    timer = setInterval(function () { poll(false); }, POLL_MS);
})();
</script>
<?php endif; ?>