<?php
function course_readiness_chip($moduleId, array $validation) {
    $pct = (int) $validation['completion'];
    return '<button type="button" class="rd-chip"'
        . ' data-rd-open="rd-' . (int) $moduleId . '"'
        . ' aria-label="View course completion: ' . $pct . ' percent"'
        . ' title="View course completion and missing requirements">'
        . htmlspecialchars((string) $pct, ENT_QUOTES, 'UTF-8') . '%'
        . '</button>';
}

/**
 * @param string $publishHtml Markup for the primary button shown when the course is ready
 *                            (admin: a POST form, facilitator: a link).
 */
function course_readiness_modal($moduleId, $title, array $validation, $publishHtml = '') {
    $id = 'rd-' . (int) $moduleId;
    $pct = (int) $validation['completion'];
    $ready = !empty($validation['ready']);
    $missing = (int) $validation['missing_count'];
    $details = $validation['details'] ?? [];
    $firstUrl = $details ? $details[0]['url'] : '';
    ob_start(); ?>
    <style>
        .rd-overlay { display:none; position:fixed; inset:0; z-index:1100; align-items:center; justify-content:center; padding:20px; background:rgba(15,23,42,.52); }
        .rd-overlay.open { display:flex; }
        .rd-modal { width:min(100%,560px); max-height:86vh; overflow:hidden; display:flex; flex-direction:column; background:#fff; border:1px solid #dbeafe; border-radius:10px; box-shadow:0 18px 45px rgba(15,23,42,.22); color:#0f172a; font-family:inherit; }
        .rd-head { display:flex; align-items:flex-start; justify-content:space-between; gap:16px; padding:20px 22px 14px; border-bottom:1px solid #e2e8f0; }
        .rd-head h3 { margin:0; font-size:18px; line-height:1.3; color:#0f172a; }
        .rd-head p { margin:5px 0 0; font-size:13px; color:#64748b; }
        .rd-head .rd-close { width:32px; height:32px; padding:0; border:0; border-radius:6px; background:#f1f5f9; color:#475569; font-size:20px; line-height:1; cursor:pointer; }
        .rd-head .rd-close:hover { background:#e2e8f0; color:#0f172a; }
        .rd-body { overflow-y:auto; padding:18px 22px 20px; }
        .rd-progress { display:flex; align-items:center; gap:12px; margin-bottom:14px; color:#0f172a; }
        .rd-bar { flex:1; height:10px; overflow:hidden; border-radius:999px; background:#e2e8f0; }
        .rd-bar span { display:block; height:100%; border-radius:inherit; background:#0284c7; }
        .rd-progress strong { min-width:42px; color:#1264a3; font-size:15px; text-align:right; }
        .rd-state { margin:0 0 10px; color:#1264a3; font-size:13px; font-weight:600; }
        .rd-list { list-style:none; margin:0; padding:0; }
        .rd-item { display:flex; align-items:center; justify-content:space-between; gap:16px; padding:14px 0; border-top:1px solid #eef2f7; }
        .rd-item strong { display:block; color:#0f172a; font-size:14px; line-height:1.4; }
        .rd-item p { margin:4px 0 0; color:#64748b; font-size:13px; line-height:1.45; }
        .btn-fix, .btn-fix-all { display:inline-block; flex-shrink:0; padding:8px 12px; border:0; border-radius:6px; background:#0284c7; color:#fff !important; font-size:13px; font-weight:600; line-height:1.2; text-decoration:none; white-space:nowrap; cursor:pointer; }
        .btn-fix:hover, .btn-fix-all:hover { background:#0369a1; }
        .rd-foot { display:flex; align-items:center; justify-content:space-between; gap:14px; flex-wrap:wrap; padding:14px 22px; border-top:1px solid #e2e8f0; background:#f8fafc; }
        .rd-note { flex:1 1 200px; color:#64748b; font-size:12.5px; }
        .rd-foot-actions { display:flex; align-items:center; gap:10px; }
        .rd-btn-ghost { padding:8px 12px; border:1px solid #cbd5e1; border-radius:6px; background:#fff; color:#334155; font-size:13px; font-weight:600; cursor:pointer; }
        .rd-btn-ghost:hover { background:#f1f5f9; }
        @media (max-width:560px) { .rd-overlay { padding:12px; align-items:flex-end; } .rd-item { align-items:flex-start; flex-direction:column; } .rd-foot-actions { width:100%; } .rd-foot-actions > * { flex:1; text-align:center; } }
    </style>
    <div class="rd-overlay" id="<?php echo $id; ?>" role="dialog" aria-modal="true" aria-labelledby="<?php echo $id; ?>-t" hidden>
        <div class="rd-modal <?php echo $ready ? 'is-ready' : 'is-blocked'; ?>">
            <div class="rd-head">
                <div>
                    <h3 id="<?php echo $id; ?>-t"><?php echo htmlspecialchars($title); ?></h3>
                    <p>Course completion</p>
                </div>
                <button type="button" class="rd-close" aria-label="Close">&times;</button>
            </div>
            <div class="rd-body">
                <div class="rd-progress">
                    <div class="rd-bar" role="progressbar" aria-valuenow="<?php echo $pct; ?>" aria-valuemin="0" aria-valuemax="100"><span style="width:<?php echo $pct; ?>%"></span></div>
                    <strong><?php echo $pct; ?>%</strong>
                </div>
                <?php if ($ready): ?>
                    <p class="rd-state rd-state-ok">&#10003; This course is ready to publish.</p>
                <?php else: ?>
                    <p class="rd-state"><?php echo $missing; ?> missing requirement<?php echo $missing === 1 ? '' : 's'; ?></p>
                    <ol class="rd-list">
                        <?php foreach ($details as $d): ?>
                            <li class="rd-item">
                                <div>
                                    <strong><?php echo htmlspecialchars($d['title']); ?></strong>
                                    <p><?php echo htmlspecialchars($d['explanation']); ?></p>
                                </div>
                                <a class="btn-fix" href="<?php echo htmlspecialchars($d['url']); ?>"><?php echo htmlspecialchars($d['action']); ?> &rarr;</a>
                            </li>
                        <?php endforeach; ?>
                    </ol>
                <?php endif; ?>
            </div>
            <div class="rd-foot">
                <span class="rd-note">Click an action to fix a missing requirement.</span>
                <div class="rd-foot-actions">
                    <button type="button" class="rd-btn-ghost rd-close">Close</button>
                    <?php if ($ready): ?>
                        <?php echo $publishHtml; ?>
                    <?php elseif ($firstUrl): ?>
                        <a class="btn-fix-all" href="<?php echo htmlspecialchars($firstUrl); ?>">Fix next issue</a>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
    <?php
    return ob_get_clean();
}

// Open / close behaviour. Print once per page, near the end of <body>.
// $autoOpenModuleId opens that course's modal on load (e.g. right after a blocked publish).
function course_readiness_script($autoOpenModuleId = 0) {
    $auto = (int) $autoOpenModuleId; ?>
<script>
(function () {
    function openModal(el) { if (el) { el.hidden = false; el.classList.add('open'); document.body.style.overflow = 'hidden'; } }
    function closeModals() {
        document.querySelectorAll('.rd-overlay.open').forEach(function (o) { o.classList.remove('open'); o.hidden = true; });
        document.body.style.overflow = '';
    }
    document.addEventListener('click', function (e) {
        var opener = e.target.closest('[data-rd-open]');
        if (opener) { openModal(document.getElementById(opener.getAttribute('data-rd-open'))); return; }
        var ov = e.target.closest('.rd-overlay');
        if (ov && (e.target === ov || e.target.closest('.rd-close'))) closeModals();
    });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape') closeModals(); });
    <?php if ($auto > 0): ?>openModal(document.getElementById('rd-<?php echo $auto; ?>'));<?php endif; ?>
})();
</script>
<?php
}
