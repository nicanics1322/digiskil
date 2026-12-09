<?php
// Live YouTube check shown under the "Media URL" box of the lesson form (admin + facilitator).
// Include it inside <div id="media_url_field"> right after the media_url input.
?>
<style>
    #yt-check { display:none; margin-top:10px; font-size:14px; }
    #yt-check .yt-note { padding:9px 12px; border-radius:8px; border:1px solid #e2e8f0; background:#f8fafc; color:#475569; }
    #yt-check .yt-note.ok   { background:#f0fdf4; border-color:#bbf7d0; color:#166534; }
    #yt-check .yt-note.warn { background:#fffbeb; border-color:#fde68a; color:#92400e; }
    #yt-check .yt-note.bad  { background:#fef2f2; border-color:#fecaca; color:#991b1b; }
    #yt-check .yt-card { display:flex; gap:12px; align-items:flex-start; margin-top:8px; padding:10px; border:1px solid #e2e8f0; border-radius:10px; background:#fff; }
    #yt-check .yt-thumb { width:128px; max-width:34%; aspect-ratio:16/9; object-fit:cover; border-radius:6px; background:#e2e8f0; flex:none; }
    #yt-check .yt-title { display:block; font-weight:600; color:#0f172a; line-height:1.3; }
    #yt-check .yt-sub { display:block; margin-top:3px; color:#64748b; font-size:13px; }
    #yt-check .yt-use { margin:8px 0 0; padding:6px 12px; font-size:13px; border:1px solid #cbd5e1; border-radius:8px; background:#fff; color:#0f172a; cursor:pointer; }
    #yt-check .yt-use:hover { background:#e0f2fe; border-color:#0284c7; color:#0f172a; }
</style>
<div id="yt-check" aria-live="polite">
    <div class="yt-note" id="yt-note"></div>
    <div class="yt-card" id="yt-card" style="display:none;">
        <img class="yt-thumb" id="yt-thumb" alt="" width="128" height="72">
        <div>
            <span class="yt-title" id="yt-title"></span>
            <span class="yt-sub" id="yt-sub"></span>
            <button type="button" class="yt-use" id="yt-use">Use this title for the lesson</button>
        </div>
    </div>
</div>
<script>
(function () {
    var box = document.getElementById('yt-check');
    var field = document.getElementById('media_url_field');
    if (!box || !field) return;
    var input = field.querySelector('input[name="media_url"]');
    var form = input ? input.closest('form') : null;
    var note = document.getElementById('yt-note'), card = document.getElementById('yt-card');
    var thumb = document.getElementById('yt-thumb'), title = document.getElementById('yt-title');
    var sub = document.getElementById('yt-sub'), useBtn = document.getElementById('yt-use');
    var timer = null, seq = 0, lastTitle = '';

    function looksYoutube(v) { return /(?:youtube(?:-nocookie)?\.com\/|youtu\.be\/)/i.test(v); }
    function show(kind, text) { box.style.display = 'block'; note.className = 'yt-note ' + kind; note.textContent = text; }

    function check() {
        var url = input.value.trim();
        if (!looksYoutube(url)) { box.style.display = 'none'; return; }
        var mine = ++seq;
        card.style.display = 'none';
        show('', 'Checking with YouTube\u2026');
        fetch('../includes/youtube_lookup.php?url=' + encodeURIComponent(url), { credentials: 'same-origin', cache: 'no-store' })
            .then(function (r) { return r.json(); })
            .then(function (d) {
                if (mine !== seq) return;                                     // a newer check is running
                if (!d.ok) {
                    show(d.code === 'not_found' || d.code === 'bad_url' ? 'bad'
                         : (d.code === 'not_configured' ? '' : 'warn'), d.message || 'Could not check this video.');
                    return;
                }
                var v = d.video;
                lastTitle = v.title;
                title.textContent = v.title;
                sub.textContent = [v.channel, v.duration_text, v.live ? 'Live stream' : ''].filter(Boolean).join(' \u00b7 ');
                if (v.thumbnail) { thumb.src = v.thumbnail; thumb.style.visibility = 'visible'; } else { thumb.style.visibility = 'hidden'; }
                card.style.display = 'flex';
                if (!v.embeddable) show('bad', 'The owner turned off embedding for this video, so learners will not be able to play it here. Choose another video.');
                else if (v.privacy === 'private') show('warn', 'This video is private.');
                else show('ok', 'Found on YouTube and ready to play in the lesson.');
            })
            .catch(function () { if (mine === seq) show('warn', 'Could not run the YouTube check right now. You can still save the lesson.'); });
    }

    input.addEventListener('input', function () { clearTimeout(timer); timer = setTimeout(check, 600); });
    input.addEventListener('change', check);
    useBtn.addEventListener('click', function () {
        var t = form ? form.querySelector('input[name="title"]') : null;
        if (t && lastTitle) { t.value = lastTitle; t.dispatchEvent(new Event('input', { bubbles: true })); t.focus(); }
    });
    if (input.value.trim() !== '') check();                                  // editing an existing video lesson
})();
</script>