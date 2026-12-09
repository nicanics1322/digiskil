<?php
require_once '../includes/auth_check.php';
require_role('learner');
require_once '../includes/db_connect.php';
require_once '../includes/enrollment.php';
require_once '../includes/youtube_api.php';

$learner_id    = (int) $_SESSION['user_id'];
$competency_id = isset($_GET['competency_id']) ? (int) $_GET['competency_id'] : 0;

if ($competency_id <= 0) {
    redirect_to('modules.php');
}

// ---------- FETCH THE COMPETENCY (+ PARENT MODULE) ----------
$comp_stmt = mysqli_prepare($conn,
    "SELECT c.*, m.title AS module_title
     FROM competencies c
     JOIN modules m ON c.module_id = m.module_id
     WHERE c.competency_id = ?"
);
mysqli_stmt_bind_param($comp_stmt, "i", $competency_id);
mysqli_stmt_execute($comp_stmt);
$competency = mysqli_fetch_assoc(mysqli_stmt_get_result($comp_stmt));
mysqli_stmt_close($comp_stmt);

if (!$competency) {
    redirect_to('modules.php');
}

// Only enrolled learners may open a course's lessons / quizzes.
require_enrollment($conn, $learner_id, (int) $competency['module_id']);

// ---------- ENFORCE SEQUENTIAL COMPETENCY UNLOCKING WITHIN THE MODULE ----------
// A competency the learner has never touched is only reachable once the previous
// competency in the same module has been mastered — mirrors the "Locked" button
// state on modules.php, and stops the lock being bypassed by a direct URL.
// A competency the learner already started/mastered stays reachable either way.
$order_stmt = mysqli_prepare($conn,
    "SELECT c.competency_id, lcp.status AS progress_status
     FROM competencies c
     LEFT JOIN learner_competency_progress lcp
            ON lcp.competency_id = c.competency_id AND lcp.learner_id = ?
     WHERE c.module_id = ?
     ORDER BY c.display_order ASC, c.competency_id ASC"
);
mysqli_stmt_bind_param($order_stmt, "ii", $learner_id, $competency['module_id']);
mysqli_stmt_execute($order_stmt);
$module_competencies = mysqli_fetch_all(mysqli_stmt_get_result($order_stmt), MYSQLI_ASSOC);
mysqli_stmt_close($order_stmt);

$comp_position = -1;
foreach ($module_competencies as $idx => $mc) {
    if ((int) $mc['competency_id'] === $competency_id) {
        $comp_position = $idx;
        break;
    }
}

if ($comp_position > 0) {
    $this_status = $module_competencies[$comp_position]['progress_status'] ?: 'not_started';
    $prev_status = $module_competencies[$comp_position - 1]['progress_status'] ?: 'not_started';
    if ($this_status === 'not_started' && $prev_status !== 'mastered') {
        redirect_to('modules.php');
    }
}

// ---------- FETCH ALL LESSONS FOR THIS COMPETENCY ----------
$lessons_stmt = mysqli_prepare($conn,
    "SELECT * FROM lessons WHERE competency_id = ? ORDER BY display_order ASC, lesson_id ASC"
);
mysqli_stmt_bind_param($lessons_stmt, "i", $competency_id);
mysqli_stmt_execute($lessons_stmt);
$lessons = mysqli_fetch_all(mysqli_stmt_get_result($lessons_stmt), MYSQLI_ASSOC);
mysqli_stmt_close($lessons_stmt);

// ---------- WORK OUT WHICH LESSON STARTS ACTIVE (server-rendered fallback / first load) ----------
$requested_lesson_id = isset($_GET['lesson_id']) ? (int) $_GET['lesson_id'] : 0;
$current_index        = -1;

foreach ($lessons as $i => $l) {
    if ((int) $l['lesson_id'] === $requested_lesson_id) {
        $current_index = $i;
        break;
    }
}
if ($current_index === -1 && count($lessons) > 0) {
    $current_index = 0;
}

// ---------- MARK PROGRESS AS IN-PROGRESS ON FIRST VISIT ----------
// Never downgrade an already-mastered competency.
$progress_stmt = mysqli_prepare($conn,
    "SELECT progress_id, status FROM learner_competency_progress WHERE learner_id = ? AND competency_id = ?"
);
mysqli_stmt_bind_param($progress_stmt, "ii", $learner_id, $competency_id);
mysqli_stmt_execute($progress_stmt);
$progress = mysqli_fetch_assoc(mysqli_stmt_get_result($progress_stmt));
mysqli_stmt_close($progress_stmt);

if (!$progress) {
    $ins_stmt = mysqli_prepare($conn,
        "INSERT INTO learner_competency_progress (learner_id, competency_id, status) VALUES (?, ?, 'in_progress')"
    );
    mysqli_stmt_bind_param($ins_stmt, "ii", $learner_id, $competency_id);
    mysqli_stmt_execute($ins_stmt);
    mysqli_stmt_close($ins_stmt);
} elseif ($progress['status'] === 'not_started') {
    $upd_stmt = mysqli_prepare($conn, "UPDATE learner_competency_progress SET status = 'in_progress' WHERE progress_id = ?");
    mysqli_stmt_bind_param($upd_stmt, "i", $progress['progress_id']);
    mysqli_stmt_execute($upd_stmt);
    mysqli_stmt_close($upd_stmt);
}

// ---------- FETCH MATERIALS FOR *ALL* LESSONS AT ONCE, GROUPED BY LESSON ----------
// (needed up front since every lesson panel is rendered into the page for instant switching)
$materials_by_lesson = [];
if (count($lessons) > 0) {
    $lesson_ids = array_map(fn($l) => (int) $l['lesson_id'], $lessons);
    $placeholders = implode(',', array_fill(0, count($lesson_ids), '?'));
    $types = str_repeat('i', count($lesson_ids));

    $mat_stmt = mysqli_prepare($conn,
        "SELECT * FROM learning_materials WHERE lesson_id IN ($placeholders) ORDER BY display_order ASC, material_id ASC"
    );
    mysqli_stmt_bind_param($mat_stmt, $types, ...$lesson_ids);
    mysqli_stmt_execute($mat_stmt);
    $all_materials = mysqli_fetch_all(mysqli_stmt_get_result($mat_stmt), MYSQLI_ASSOC);
    mysqli_stmt_close($mat_stmt);

    foreach ($all_materials as $m) {
        $materials_by_lesson[(int) $m['lesson_id']][] = $m;
    }
}

// ---------- FETCH PRACTICE (GUIDED ACTIVITY) QUESTIONS FOR *ALL* LESSONS AT ONCE ----------
// Ungraded "Quick Check" questions shown right after a lesson's content.
$practice_by_lesson = [];
if (count($lessons) > 0) {
    $pq_stmt = mysqli_prepare($conn,
        "SELECT * FROM practice_questions WHERE lesson_id IN ($placeholders) ORDER BY display_order ASC, practice_question_id ASC"
    );
    mysqli_stmt_bind_param($pq_stmt, $types, ...$lesson_ids);
    mysqli_stmt_execute($pq_stmt);
    $all_practice_questions = mysqli_fetch_all(mysqli_stmt_get_result($pq_stmt), MYSQLI_ASSOC);
    mysqli_stmt_close($pq_stmt);

    foreach ($all_practice_questions as $pq) {
        $opt_result = mysqli_query($conn, "SELECT * FROM practice_question_options WHERE practice_question_id = {$pq['practice_question_id']}");
        $pq['options'] = mysqli_fetch_all($opt_result, MYSQLI_ASSOC);
        $practice_by_lesson[(int) $pq['lesson_id']][] = $pq;
    }
}

// ---------- FETCH THE ASSESSMENT TIED TO THIS COMPETENCY (may not exist yet) ----------
$assess_stmt = mysqli_prepare($conn, "SELECT a.* FROM assessments a WHERE a.competency_id = ? AND EXISTS (SELECT 1 FROM assessment_questions q WHERE q.assessment_id = a.assessment_id) LIMIT 1");
mysqli_stmt_bind_param($assess_stmt, "i", $competency_id);
mysqli_stmt_execute($assess_stmt);
$assessment = mysqli_fetch_assoc(mysqli_stmt_get_result($assess_stmt));
mysqli_stmt_close($assess_stmt);

// ---------- FETCH WHICH OF THESE LESSONS THIS LEARNER HAS ALREADY COMPLETED (persisted, server-side) ----------
$completed_lesson_ids = [];
if (count($lessons) > 0) {
    $done_stmt = mysqli_prepare($conn,
        "SELECT lesson_id FROM learner_lesson_progress WHERE learner_id = ? AND lesson_id IN ($placeholders)"
    );
    mysqli_stmt_bind_param($done_stmt, "i" . $types, $learner_id, ...$lesson_ids);
    mysqli_stmt_execute($done_stmt);
    foreach (mysqli_fetch_all(mysqli_stmt_get_result($done_stmt), MYSQLI_ASSOC) as $row) {
        $completed_lesson_ids[(int) $row['lesson_id']] = true;
    }
    mysqli_stmt_close($done_stmt);
}

// ---------- SERVER-SIDE LESSON SEQUENCE GATE ----------
// The sidebar and JavaScript improve navigation, but they are not the security
// boundary. Learners may revisit completed lessons, or open the first lesson
// that is not yet complete; direct URLs cannot skip ahead of that point.
$first_incomplete_index = count($lessons);
foreach ($lessons as $i => $lesson_row) {
    if (!isset($completed_lesson_ids[(int) $lesson_row['lesson_id']])) {
        $first_incomplete_index = $i;
        break;
    }
}
if ($current_index > $first_incomplete_index && $first_incomplete_index < count($lessons)) {
    $redirect_lesson_id = (int) $lessons[$first_incomplete_index]['lesson_id'];
    redirect_to('lesson.php?competency_id=' . $competency_id . '&lesson_id=' . $redirect_lesson_id . '&locked=1');
}

// Resolves a lesson's media_url (stored web-root-relative, e.g. "/uploads/lessons/x.mp4")
// into a path that works from inside /learner/.
function resolve_media_src($media_url) {
    if (empty($media_url)) return '';
    if (preg_match('#^https?://#i', $media_url)) return $media_url;
    if ($media_url[0] === '/') return '..' . $media_url;
    return $media_url;
}

// Converts a YouTube watch/share URL into its embeddable form. Returns null if
// the URL isn't a recognizable YouTube link (so callers can fall back to <video>).
function youtube_embed_src($url) {
    if (preg_match('#(?:youtube\.com/watch\?v=|youtu\.be/)([A-Za-z0-9_-]{6,})#i', $url, $m)) {
        // enablejsapi=1 lets the lesson-lock script track watch progress via the YouTube IFrame API.
        return 'https://www.youtube.com/embed/' . $m[1] . '?enablejsapi=1&rel=0';
    }
    return null;
}

// Extracts a YouTube video ID from a watch/share/embed URL, or null if not YouTube.
function youtube_video_id($url) {
    if (preg_match('#(?:youtube\.com/(?:watch\?v=|embed/)|youtu\.be/)([A-Za-z0-9_-]{6,})#i', $url, $m)) {
        return $m[1];
    }
    return null;
}

// Returns true if a stored file's extension looks like a displayable image.
function is_image_file($filename) {
    $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
    return in_array($ext, ['png', 'jpg', 'jpeg', 'gif', 'webp'], true);
}

// Returns true if a stored file's extension looks like a playable video.
function is_video_file($filename) {
    $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
    return in_array($ext, ['mp4', 'webm', 'ogg', 'ogv', 'mov'], true);
}

// Returns true if a stored file's extension looks like a playable audio clip.
function is_audio_file($filename) {
    $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
    return in_array($ext, ['mp3', 'wav', 'ogg', 'm4a'], true);
}

// Returns true if a stored file's extension is a PDF.
function is_pdf_file($filename) {
    return strtolower(pathinfo($filename, PATHINFO_EXTENSION)) === 'pdf';
}

// ---------------------------------------------------------------------------
// Lesson text -> learning cards.
// The stored lesson text is never changed: it is only parsed into sections
// (heading / intro / label-and-explanation items / example / checklist / table)
// and wrapped in cards. Anything it can't classify is shown as a plain paragraph.
// ---------------------------------------------------------------------------
function ll_e($s) { return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'); }

function ll_len($s) { return function_exists('mb_strlen') ? mb_strlen($s, 'UTF-8') : strlen($s); }

function ll_upper($s) { return function_exists('mb_strtoupper') ? mb_strtoupper($s, 'UTF-8') : strtoupper($s); }

// Picks a small Font Awesome icon from the words of a card title.
function ll_icon_for($text, $fallback) {
    $map = [
        'fa-clock'            => '/urgen|deadline|\bhours?\b|minutes?|immediately|expire|hurry|limited time|\btime\b/iu',
        'fa-link'             => '/\blinks?\b|hyperlink|\burls?\b|domain|website|click/iu',
        'fa-envelope'         => '/sender|e-?mail|inbox|address/iu',
        'fa-user'             => '/greeting|\bdear\b|\bname\b|personal/iu',
        'fa-key'              => '/password|passcode|\bpin\b|login|log in|credential|\botp\b/iu',
        'fa-paperclip'        => '/attachment|download|\bfiles?\b|install/iu',
        'fa-phone'            => '/\bcalls?\b|phone|\bsms\b|caller|voice/iu',
        'fa-money-bill-wave'  => '/bank|money|payment|\bpay\b|prize|reward|credit|\bcash\b|refund|\bfees?\b/iu',
        'fa-lock'             => '/secure|security|encrypt|https|\block|privacy|private/iu',
        'fa-shield-halved'    => '/protect|\bsafe|verify|report|block|antivirus|scan/iu',
        'fa-magnifying-glass' => '/check|inspect|hover|\blook|spot|examin|review/iu',
        'fa-ban'              => '/\bnever\b|don.?t|do not|\bavoid\b|\bstop\b/iu',
    ];
    foreach ($map as $icon => $re) {
        if (preg_match($re, $text)) return $icon;
    }
    return $fallback;
}

// What kind of section a heading introduces.
function ll_section_kind($heading) {
    if ($heading === null) return 'intro';
    if (preg_match('/checklist|\bactions?\b|\bsteps?\b|what (to|you can) do|how to (stay|protect|avoid|spot)/iu', $heading)) return 'checklist';
    if (preg_match('/red flags?|warning|\bwarn|watch (out )?for|beware|\bsigns?\b|danger|\brisks?\b/iu', $heading)) return 'flags';
    if (preg_match('/^\s*examples?\b/iu', $heading)) return 'example';
    if (preg_match('/\btips?\b|remember|reminder|takeaway|summary|\bnote\b/iu', $heading)) return 'tip';
    return 'default';
}

// "Label: explanation" -> [label, explanation]; otherwise null.
function ll_split_label($text) {
    $text = trim($text);
    if (preg_match('/^([^:\n]{2,48}?):\s+(.+)$/su', $text, $m) || preg_match('/^([^:\n]{2,48}):\s*()$/u', $text, $m)) {
        $label = trim($m[1]);
        $words = preg_split('/\s+/u', $label);
        if (count($words) <= 6 && !preg_match('/^https?$/i', $label)) {
            return [$label, trim($m[2])];
        }
    }
    return null;
}

function ll_paragraph($lines, $isLead) {
    $first = $lines[0];

    // Tip / Remember / Warning style one-liners become callouts.
    if (preg_match('/^(pro tip|tip|remember|reminder|note|important|warning|key takeaway)(\s*[:\x{2013}-]\s*)(.*)$/iu', $first, $m)) {
        $tone  = preg_match('/warning|important/i', $m[1]) ? 'warn' : 'tip';
        $icon  = $tone === 'warn' ? 'fa-triangle-exclamation' : 'fa-lightbulb';
        $rest  = array_merge([$m[3]], array_slice($lines, 1));
        $restH = implode('<br>', array_map('ll_e', array_filter($rest, function ($x) { return $x !== ''; })));
        return '<div class="ll-callout ll-callout-' . $tone . '"><span class="ll-callout-icon"><i class="fa-solid ' . $icon . '"></i></span>'
             . '<p><strong>' . ll_e($m[1] . trim($m[2])) . '</strong> ' . $restH . '</p></div>';
    }

    $htmlLines = array_map('ll_e', $lines);

    if ($isLead) {
        // Highlight the term being defined ("Phishing is when ...").
        $htmlLines[0] = preg_replace(
            '/^([\p{L}][\p{L}\s\-]{1,40}?)(\s+(?:is|are|means|refers to)\b)/u',
            '<strong class="ll-term">$1</strong>$2',
            $htmlLines[0], 1
        ) ?? $htmlLines[0];
        return '<div class="ll-lead"><span class="ll-lead-icon"><i class="fa-solid fa-book-open"></i></span><p>' . implode('<br>', $htmlLines) . '</p></div>';
    }

    return '<p class="ll-p">' . implode('<br>', $htmlLines) . '</p>';
}

function ll_render_group($group, $kind) {
    // Numbered list or checklist section -> numbered, tick-able steps.
    $allNum = true;
    foreach ($group as $g) { if ($g['mark'] !== 'num') { $allNum = false; break; } }

    if ($kind === 'checklist' || $allNum) {
        $out = '<ol class="ll-steps">';
        foreach ($group as $i => $g) {
            $out .= '<li tabindex="0" role="checkbox" aria-checked="false">'
                  . '<span class="ll-step-n"><em>' . ($i + 1) . '</em><i class="fa-solid fa-check"></i></span>'
                  . '<span class="ll-step-t">' . ll_e($g['text']) . '</span></li>';
        }
        return $out . '</ol>';
    }

    // Items shaped like "Label: explanation" -> cards.
    $parsed = [];
    $labelled = 0;
    foreach ($group as $g) {
        $sp = ll_split_label($g['text']);
        if ($sp) $labelled++;
        $parsed[] = ['g' => $g, 'sp' => $sp];
    }

    if ($labelled >= 2 && $labelled * 2 >= count($group)) {
        $cards = [];
        foreach ($parsed as $p) {
            $sp = $p['sp'];
            if ($sp && preg_match('/^(examples?|e\.g\.?|for example)$/iu', $sp[0])) {
                if (!empty($cards)) {
                    $cards[count($cards) - 1]['examples'][] = [$sp[0], $sp[1]];
                    continue;
                }
                $cards[] = ['label' => null, 'body' => '', 'examples' => [[$sp[0], $sp[1]]]];
                continue;
            }
            $cards[] = [
                'label'    => $sp ? $sp[0] : null,
                'body'     => $sp ? $sp[1] : $p['g']['text'],
                'examples' => [],
            ];
        }

        $tone = ($kind === 'flags') ? 'warn' : 'info';
        $out  = '<div class="ll-cards ll-tone-' . $tone . '">';
        foreach ($cards as $c) {
            $icon = ll_icon_for((string) $c['label'], $tone === 'warn' ? 'fa-triangle-exclamation' : 'fa-circle-info');
            $out .= '<article class="ll-card"><div class="ll-card-icon"><i class="fa-solid ' . $icon . '"></i></div><div class="ll-card-body">';
            if ($c['label'] !== null) $out .= '<h5 class="ll-card-title">' . ll_e($c['label']) . '</h5>';
            if ($c['body'] !== '')    $out .= '<p class="ll-card-text">' . ll_e($c['body']) . '</p>';
            foreach ($c['examples'] as $ex) {
                $out .= '<div class="ll-example"><span class="ll-example-tag"><i class="fa-solid fa-quote-left"></i> ' . ll_e($ex[0]) . '</span>'
                      . ($ex[1] !== '' ? '<p>' . ll_e($ex[1]) . '</p>' : '') . '</div>';
            }
            $out .= '</div></article>';
        }
        return $out . '</div>';
    }

    // Plain list (keeps the learner's own ticks/crosses if the author used them).
    $out = '<ul class="lesson-list ll-list">';
    foreach ($group as $g) {
        $cls = $g['mark'] === 'yes' ? ' class="ll-yes"' : ($g['mark'] === 'no' ? ' class="ll-no"' : '');
        $out .= '<li' . $cls . '>' . ll_e($g['text']) . '</li>';
    }
    return $out . '</ul>';
}

function ll_render_items($items, $kind, $isIntro) {
    $out = '';
    $n = count($items);
    $i = 0;
    $leadDone = false;
    while ($i < $n) {
        $it = $items[$i];

        if ($it['t'] === 'table') {
            $rows = $it['rows'];
            $out .= '<div class="lesson-table-wrap"><table class="lesson-table"><thead><tr>';
            foreach ($rows[0] as $cell) $out .= '<th>' . ll_e($cell) . '</th>';
            $out .= '</tr></thead><tbody>';
            for ($r = 1; $r < count($rows); $r++) {
                $out .= '<tr>';
                foreach ($rows[$r] as $cell) $out .= '<td>' . ll_e($cell) . '</td>';
                $out .= '</tr>';
            }
            $out .= '</tbody></table></div>';
            $i++;
            continue;
        }

        if ($it['t'] === 'p') {
            $lead = ($isIntro && !$leadDone);
            $out .= ll_paragraph($it['lines'], $lead);
            $leadDone = true;
            $i++;
            continue;
        }

        $group = [];
        while ($i < $n && $items[$i]['t'] === 'li') {
            $group[] = $items[$i];
            $i++;
        }
        $out .= ll_render_group($group, $kind);
    }
    return $out;
}

// Turns plain lesson text into structured HTML:
//  - "## " lines, emoji-led lines, ALL-CAPS lines and short title lines followed by a list
//    become section headings
//  - bullets / numbers / ticks become cards, numbered steps or a list
//  - "Examples:" items attach to the card above them as an example box
//  - "Tip:/Remember:/Warning:" lines become callouts
//  - a block where every line contains "|" becomes a comparison table
//  - everything else becomes a paragraph (line breaks kept)
function format_lesson_text($text) {
    $text = html_entity_decode((string) $text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    if (trim($text) === '') return '';

    $text = str_replace(["\r\n", "\r"], "\n", $text);
    $text = preg_replace('/\n{3,}/', "\n\n", $text);
    $blocks = preg_split('/\n[ \t]*\n/', trim($text));

    $md_heading_re    = '/^#{1,3}\s+/';
    $emoji_heading_re = '/^[\x{1F300}-\x{1FAFF}\x{2600}-\x{27BF}\x{2B00}-\x{2BFF}]/u';
    $list_re          = '/^(?:[-\x{2022}]|\d+[\.\)]|\x{2705}|\x{274C})\s*/u';

    // ---- 1) tokenise ----
    $tokens = [];
    foreach ($blocks as $block) {
        $lines = array_values(array_filter(
            array_map('trim', explode("\n", $block)),
            function ($l) { return $l !== ''; }
        ));
        if (empty($lines)) continue;

        $total = count($lines);
        $start = 0;
        if (preg_match($md_heading_re, $lines[0])) {
            $tokens[] = ['t' => 'h', 'text' => preg_replace($md_heading_re, '', $lines[0])];
            $start = 1;
        } elseif (!preg_match($list_re, $lines[0]) && preg_match($emoji_heading_re, $lines[0])) {
            $tokens[] = ['t' => 'h', 'text' => $lines[0]];
            $start = 1;
        }

        $remaining = array_slice($lines, $start);
        if (empty($remaining)) continue;

        // Table block
        if (count($remaining) > 1) {
            $isTable = true;
            foreach ($remaining as $l) { if (strpos($l, '|') === false) { $isTable = false; break; } }
            if ($isTable) {
                $tokens[] = ['t' => 'table', 'rows' => array_map(function ($l) {
                    return array_map('trim', explode('|', trim($l, "| \t")));
                }, $remaining)];
                continue;
            }
        }

        $para = [];
        $flush = function () use (&$para, &$tokens, $total, $start) {
            if (!empty($para)) {
                $tokens[] = ['t' => 'p', 'lines' => $para, 'solo' => ($total === 1 && $start === 0)];
                $para = [];
            }
        };

        foreach ($remaining as $l) {
            if (preg_match($list_re, $l, $m)) {
                $flush();
                $marker = trim($m[0]);
                $mark = 'dot';
                if (preg_match('/^\d/', $marker)) $mark = 'num';
                elseif ($marker === "\u{2705}") $mark = 'yes';
                elseif ($marker === "\u{274C}") $mark = 'no';
                $tokens[] = ['t' => 'li', 'text' => preg_replace($list_re, '', $l), 'mark' => $mark];
            } elseif (
                preg_match('/\p{Lu}/u', $l) && $l === ll_upper($l)
                && ll_len($l) >= 6 && ll_len($l) <= 70
                && count(preg_split('/\s+/u', $l)) >= 2
                && !preg_match('/[.!?]$/u', $l)
            ) {
                $flush();
                $tokens[] = ['t' => 'h', 'text' => rtrim($l, ': ')];
            } else {
                $para[] = $l;
            }
        }
        $flush();
    }

    // Short stand-alone title line right before a list -> heading (e.g. "Action Checklist").
    $count = count($tokens);
    for ($i = 0; $i < $count - 1; $i++) {
        $tk = $tokens[$i];
        if ($tk['t'] === 'p' && $tk['solo'] && count($tk['lines']) === 1 && $tokens[$i + 1]['t'] === 'li') {
            $line = $tk['lines'][0];
            if (count(preg_split('/\s+/u', $line)) <= 6 && !preg_match('/[.!?,;]$/u', $line)) {
                $tokens[$i] = ['t' => 'h', 'text' => rtrim($line, ': ')];
            }
        }
    }

    // ---- 2) group into sections ----
    $sections = [];
    $cur = ['h' => null, 'items' => []];
    foreach ($tokens as $tk) {
        if ($tk['t'] === 'h') {
            if ($cur['h'] !== null || !empty($cur['items'])) $sections[] = $cur;
            $cur = ['h' => $tk['text'], 'items' => []];
        } else {
            $cur['items'][] = $tk;
        }
    }
    if ($cur['h'] !== null || !empty($cur['items'])) $sections[] = $cur;

    // ---- 3) render ----
    $headIcons = [
        'checklist' => 'fa-list-check',
        'flags'     => 'fa-triangle-exclamation',
        'example'   => 'fa-quote-left',
        'tip'       => 'fa-lightbulb',
        'default'   => 'fa-bookmark',
    ];

    $html = '';
    foreach ($sections as $si => $sec) {
        $kind = ll_section_kind($sec['h']);
        $html .= '<section class="ll-section ll-' . $kind . '">';
        if ($sec['h'] !== null) {
            $html .= '<h4 class="lesson-heading"><span class="ll-h-icon"><i class="fa-solid ' . $headIcons[$kind] . '"></i></span><span>' . ll_e($sec['h']) . '</span></h4>';
        }
        $html .= ll_render_items($sec['items'], $kind, $sec['h'] === null && $si === 0);
        $html .= '</section>';
    }
    return $html;
}

// Returns the "Additional Materials" for a lesson that are actually playable videos —
// either an uploaded video file, or a link material pointing to YouTube. Used both to
// render them inline and (in the JS lesson-lock) to require they be finished, for
// lessons whose main content isn't itself a video (e.g. text lessons with a video attached).
function get_material_video_descriptors($materials) {
    $out = [];
    foreach ($materials as $m) {
        if ($m['material_type'] === 'file' && !empty($m['file_path']) && is_video_file($m['file_path'])) {
            $out[] = ['id' => (int) $m['material_id'], 'isYoutube' => false];
        } elseif ($m['material_type'] === 'link' && !empty($m['external_url']) && youtube_video_id($m['external_url'])) {
            $out[] = ['id' => (int) $m['material_id'], 'isYoutube' => true];
        }
    }
    return $out;
}

// Renders the inner content (video/pdf/interactive/text + materials) for one lesson.
// Used to build every lesson's panel up front so switching lessons is instant.
function render_lesson_body($lesson, $materials, $practice_questions = []) {
    global $conn;
    $content_type = $lesson['content_type'];
    $media_src    = resolve_media_src($lesson['media_url']);
    $activity_marker = '[ACTIVITY: SOCIAL_MEDIA_ACCOUNT_ORDER]';
    $lesson_body = str_replace($activity_marker, '', $lesson['content_body']);

    // Split out image-type materials so they render inline as illustrations,
    // instead of only appearing as download links under "Additional Materials".
    $image_materials = [];
    $other_materials = [];
    foreach ($materials as $m) {
        if ($m['material_type'] === 'file' && !empty($m['file_path']) && is_image_file($m['file_path'])) {
            $image_materials[] = $m;
        } else {
            $other_materials[] = $m;
        }
    }

    ob_start();
    ?>
    <?php if ($content_type === 'video'): ?>
        <?php $yt_src = youtube_embed_src($lesson['media_url']); ?>
        <?php if ($yt_src): ?>
            <div class="lesson-video-wrap">
                <iframe id="lessonYoutubeFrame" src="<?php echo htmlspecialchars($yt_src); ?>" allowfullscreen allow="autoplay; encrypted-media"></iframe>
            </div>
            <?php
            // Channel + length come from the YouTube Data API result cached when staff saved the lesson (no live call here).
            $yt_info = youtube_cached_info($conn, youtube_extract_id($lesson['media_url']));
            if ($yt_info):
                $yt_bits = array_filter([$yt_info['channel'], $yt_info['duration_text'] !== '' ? 'Video length ' . $yt_info['duration_text'] : '']);
            ?>
                <p class="lesson-video-meta" style="margin:8px 0 0; font-size:13px; color:#64748b;"><?php echo ll_e(implode(' · ', $yt_bits)); ?></p>
            <?php endif; ?>
        <?php elseif ($media_src): ?>
            <div class="lesson-video-wrap">
                <video id="lessonVideoEl" controls controlsList="nodownload" src="<?php echo htmlspecialchars($media_src); ?>"></video>
            </div>
        <?php endif; ?>
        <?php if (!empty($lesson_body)): ?>
            <div class="lesson-body-text"><?php echo format_lesson_text($lesson_body); ?></div>
        <?php endif; ?>

    <?php elseif ($content_type === 'pdf'): ?>
        <?php if ($media_src): ?>
            <div class="lesson-pdf-wrap">
                <iframe src="<?php echo htmlspecialchars($media_src); ?>"></iframe>
            </div>
            <a class="lesson-open-new-tab" href="<?php echo htmlspecialchars($media_src); ?>" target="_blank">Open PDF in a new tab &rarr;</a>
        <?php endif; ?>
        <?php if (!empty($lesson_body)): ?>
            <div class="lesson-body-text"><?php echo format_lesson_text($lesson_body); ?></div>
        <?php endif; ?>

    <?php elseif ($content_type === 'interactive'): ?>
        <?php if ($media_src): ?>
            <div class="lesson-interactive-wrap">
                <iframe src="<?php echo htmlspecialchars($media_src); ?>"></iframe>
            </div>
        <?php endif; ?>
        <?php if (!empty($lesson_body)): ?>
            <div class="lesson-body-text"><?php echo format_lesson_text($lesson_body); ?></div>
        <?php endif; ?>

    <?php else: ?>
        <div class="lesson-body-text"><?php echo format_lesson_text($lesson_body); ?></div>
    <?php endif; ?>

    <?php if (strpos($lesson['content_body'], $activity_marker) !== false): ?>
        <div class="lesson-practice social-media-order-activity">
            <h3>🧩 Interactive Activity</h3>
            <p>Put the steps in the correct order from 1 to 5.</p>
            <ol class="social-media-order-list">
                <li draggable="true" data-step="4">Create a password</li>
                <li draggable="true" data-step="1">Open Facebook</li>
                <li draggable="true" data-step="5">Verify the account</li>
                <li draggable="true" data-step="3">Enter your personal information</li>
                <li draggable="true" data-step="2">Tap “Create New Account”</li>
            </ol>
            <button type="button" class="btn-practice-check social-media-order-check">Check Order</button>
            <p class="practice-feedback social-media-order-feedback"></p>
        </div>
    <?php endif; ?>

    <?php if (count($image_materials) > 0): ?>
        <div class="lesson-steps">
            <?php $step_no = 1; foreach ($image_materials as $img): ?>
                <div class="lesson-step">
                    <span class="lesson-step-num">Step <?php echo $step_no++; ?></span>
                    <img class="lesson-step-img"
                         src="../uploads/materials/<?php echo htmlspecialchars($img['file_path']); ?>"
                         alt="<?php echo htmlspecialchars($img['title']); ?>"
                         onclick="window.open(this.src, '_blank')">
                    <?php if (!empty($img['description'])): ?>
                        <p class="lesson-step-desc"><?php echo nl2br(htmlspecialchars($img['description'])); ?></p>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <?php if (count($other_materials) > 0): ?>
        <div class="lesson-materials">
            <h3>Additional Materials</h3>
            <?php foreach ($other_materials as $m): ?>
                <?php
                    $mat_file_src = !empty($m['file_path']) ? '../uploads/materials/' . $m['file_path'] : '';
                    $mat_yt_id    = ($m['material_type'] === 'link' && !empty($m['external_url'])) ? youtube_video_id($m['external_url']) : null;
                    $is_playable_video = ($m['material_type'] === 'file' && $mat_file_src && is_video_file($m['file_path'])) || $mat_yt_id;
                    $is_playable_audio = $m['material_type'] === 'file' && $mat_file_src && is_audio_file($m['file_path']);
                    $is_embeddable_pdf = $m['material_type'] === 'file' && $mat_file_src && is_pdf_file($m['file_path']);
                ?>
                <div class="lesson-material-item">
                    <div class="lesson-material-item-head">
                        <i class="fa-solid <?php
                            echo $is_playable_video ? 'fa-circle-play' : ($is_playable_audio ? 'fa-volume-high' : ($is_embeddable_pdf ? 'fa-file-pdf' : ($m['material_type'] === 'link' ? 'fa-link' : 'fa-paperclip')));
                        ?>"></i>
                        <span class="lesson-material-title"><?php echo htmlspecialchars($m['title']); ?></span>
                        <?php if (!$is_playable_video && !$is_playable_audio): ?>
                            <?php if ($m['material_type'] === 'link' && $m['external_url']): ?>
                                <a class="lesson-material-openlink" href="<?php echo htmlspecialchars($m['external_url']); ?>" target="_blank">Open &rarr;</a>
                            <?php elseif ($mat_file_src): ?>
                                <a class="lesson-material-openlink" href="<?php echo htmlspecialchars($mat_file_src); ?>" target="_blank">Open &rarr;</a>
                            <?php endif; ?>
                        <?php endif; ?>
                    </div>
                    <?php if (!empty($m['description'])): ?>
                        <p class="lesson-material-desc"><?php echo nl2br(htmlspecialchars($m['description'])); ?></p>
                    <?php endif; ?>

                    <?php if ($mat_yt_id): ?>
                        <div class="lesson-material-video-wrap">
                            <iframe id="material-yt-<?php echo (int) $m['material_id']; ?>" src="https://www.youtube.com/embed/<?php echo htmlspecialchars($mat_yt_id); ?>?enablejsapi=1&rel=0" allowfullscreen></iframe>
                        </div>
                    <?php elseif ($is_playable_video): ?>
                        <div class="lesson-material-video-wrap">
                            <video id="material-video-<?php echo (int) $m['material_id']; ?>" controls controlsList="nodownload" src="<?php echo htmlspecialchars($mat_file_src); ?>"></video>
                        </div>
                    <?php elseif ($is_playable_audio): ?>
                        <audio class="lesson-material-audio" controls controlsList="nodownload" src="<?php echo htmlspecialchars($mat_file_src); ?>"></audio>
                    <?php elseif ($is_embeddable_pdf): ?>
                        <div class="lesson-material-pdf-wrap">
                            <iframe src="<?php echo htmlspecialchars($mat_file_src); ?>"></iframe>
                        </div>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <?php if (count($practice_questions) > 0): ?>
        <div class="lesson-practice">
            <h3>Quick Check</h3>
            <p class="lesson-practice-hint">Answer every question correctly to enable the Next Lesson button.</p>
            <?php foreach ($practice_questions as $pq): ?>
                <?php $qtype = $pq['question_type'] ?? 'multiple_choice'; ?>

                <?php if ($qtype === 'identification'): ?>
                    <?php
                        $correct_answer = '';
                        foreach ($pq['options'] as $opt) {
                            if ((int) $opt['is_correct'] === 1) { $correct_answer = $opt['option_text']; break; }
                        }
                    ?>
                    <div class="practice-question" data-correct-answer="<?php echo htmlspecialchars($correct_answer); ?>">
                        <p class="practice-question-text"><?php echo htmlspecialchars($pq['question_text']); ?></p>
                        <input type="text" class="practice-identification-input" placeholder="Type your answer">
                        <button type="button" class="btn-practice-check" onclick="checkIdentificationAnswer(this)">Check Answer</button>
                        <p class="practice-feedback"></p>
                    </div>

                <?php elseif ($qtype === 'arranging'): ?>
                    <?php
                        $arrange_items = $pq['options'];
                        shuffle($arrange_items);
                    ?>
                    <div class="practice-question arranging-question">
                        <p class="practice-question-text"><?php echo htmlspecialchars($pq['question_text']); ?></p>
                        <p class="lesson-practice-hint">Drag the items into the correct order.</p>
                        <ol class="arranging-list">
                            <?php foreach ($arrange_items as $item): ?>
                                <li draggable="true" data-order="<?php echo (int) $item['correct_order']; ?>">
                                    <?php echo htmlspecialchars($item['option_text']); ?>
                                </li>
                            <?php endforeach; ?>
                        </ol>
                        <button type="button" class="btn-practice-check" onclick="checkArrangingAnswer(this)">Check Order</button>
                        <p class="practice-feedback"></p>
                    </div>

                <?php else: ?>
                    <?php
                    $correct_option_id = 0;
                    foreach ($pq['options'] as $opt) {
                        if ((int) $opt['is_correct'] === 1) { $correct_option_id = (int) $opt['option_id']; break; }
                    }
                    ?>
                    <div class="practice-question" data-correct-option="<?php echo $correct_option_id; ?>">
                        <p class="practice-question-text"><?php echo htmlspecialchars($pq['question_text']); ?></p>
                        <?php foreach ($pq['options'] as $opt): ?>
                            <label class="practice-option-label">
                                <input type="radio" name="practice_<?php echo (int) $pq['practice_question_id']; ?>" value="<?php echo (int) $opt['option_id']; ?>">
                                <?php echo htmlspecialchars($opt['option_text']); ?>
                            </label>
                        <?php endforeach; ?>
                        <button type="button" class="btn-practice-check" onclick="checkPracticeAnswer(this)">Check Answer</button>
                        <p class="practice-feedback"></p>
                    </div>
                <?php endif; ?>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
    <?php
    return ob_get_clean();
}

$lesson_count = count($lessons);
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
    <title><?php echo htmlspecialchars($competency['title']); ?> - DigiSkil</title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="../assets/css/learner.css?v=<?php echo filemtime('../assets/css/learner.css'); ?>">
    <style>
        .lesson-course-panel {
            margin-top: 22px;
            padding: 22px;
            background: #fff;
            border: 1px solid #dbeafe;
            border-radius: 14px;
            box-shadow: 0 8px 24px rgba(15, 23, 42, 0.06);
        }
        .lesson-course-panel h3 {
            margin: 0 0 14px;
            color: #0f172a;
            font-size: 1rem;
            letter-spacing: .04em;
            text-transform: uppercase;
        }
        .lesson-course-list { display: grid; gap: 8px; }
        .lesson-course-item {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 12px 14px;
            color: #334155;
            text-decoration: none;
            border: 1px solid #e2e8f0;
            border-radius: 10px;
            background: #f8fafc;
            transition: border-color .15s ease, background .15s ease, transform .15s ease;
        }
        .lesson-course-item:hover { border-color: #38bdf8; transform: translateY(-1px); }
        .lesson-course-item.active { color: #075985; background: #e0f2fe; border-color: #38bdf8; }
        .lesson-course-item.done { color: #166534; background: #f0fdf4; border-color: #86efac; }
        .lesson-course-item.locked { color: #64748b; background: #f8fafc; cursor: not-allowed; opacity: .78; }
        .lesson-course-icon { width: 22px; text-align: center; color: #64748b; flex: 0 0 22px; }
        .lesson-course-item.done .lesson-course-icon { color: #16a34a; }
        .lesson-course-item.active .lesson-course-icon { color: #0284c7; }
        .lesson-course-copy { min-width: 0; }
        .lesson-course-title { display: block; font-weight: 700; }
        .lesson-course-status { display: block; margin-top: 3px; font-size: .82rem; color: #64748b; }
    </style>
</head>
<body>

<?php include '_header.php'; ?>

<?php
    // Header icon + category label for the lesson (visual only).
    $topic_label = html_entity_decode($competency['title'], ENT_QUOTES, 'UTF-8');
    $topic_text  = $topic_label . ' ' . $competency['module_title'];
    if (preg_match('/phish|scam|fraud|secur|passw|cyber|privacy|hack|safe/i', $topic_text))      $topic_icon = 'fa-shield-halved';
    elseif (preg_match('/e-?mail|gmail|inbox/i', $topic_text))                                 $topic_icon = 'fa-envelope';
    elseif (preg_match('/social|facebook|messenger|chat/i', $topic_text))                      $topic_icon = 'fa-comments';
    elseif (preg_match('/internet|browser|web|online|search/i', $topic_text))                  $topic_icon = 'fa-globe';
    elseif (preg_match('/file|folder|document|word|excel/i', $topic_text))                     $topic_icon = 'fa-file-lines';
    elseif (preg_match('/computer|device|keyboard|mouse|phone/i', $topic_text))                $topic_icon = 'fa-laptop';
    else                                                                                       $topic_icon = 'fa-book-open';
?>

    <div class="lesson-breadcrumb">
        <a href="modules.php">&larr; My Courses</a>
        <span class="lesson-breadcrumb-sep">/</span>
        <span><?php echo htmlspecialchars($competency['module_title']); ?></span>
    </div>

    <div class="page-header">
        <h1><?php echo htmlspecialchars($competency['title']); ?></h1>
        <p><?php echo htmlspecialchars($competency['description']); ?></p>
    </div>

    <?php if (isset($_GET['locked'])): ?>
        <div class="lesson-server-lock-notice">
            <i class="fa-solid fa-lock"></i>
            Finish all the lessons in this competency before you take the quiz.
        </div>
    <?php endif; ?>

    <?php if ($lesson_count === 0): ?>
        <div class="empty-state">
            <p>This skill doesn't have any lessons added yet. Check back soon.</p>
        </div>
    <?php else: ?>

        <div class="lesson-progress-wrap">
            <div class="lesson-progress-label" id="lessonProgressLabel"></div>
            <div class="lesson-progress-track">
                <div class="lesson-progress-fill" id="lessonProgressFill" style="width: 0%;"></div>
            </div>
        </div>

        <div class="lesson-layout">

            <aside class="lesson-nav" id="lessonNav">
                <?php foreach ($lessons as $i => $l): ?>
                    <a href="lesson.php?competency_id=<?php echo $competency_id; ?>&lesson_id=<?php echo $l['lesson_id']; ?>"
                       class="lesson-nav-item"
                       data-lesson-id="<?php echo (int) $l['lesson_id']; ?>"
                       data-index="<?php echo $i; ?>">
                        <span class="lesson-nav-num"><i class="fa-solid fa-check"></i><em><?php echo $i + 1; ?></em></span>
                        <span class="lesson-nav-title"><?php echo htmlspecialchars(html_entity_decode($l['title'], ENT_QUOTES, 'UTF-8')); ?></span>
                    </a>
                <?php endforeach; ?>
            </aside>

            <div class="lesson-main">
                <div class="lesson-content-card">
                    <header class="lesson-head">
                        <div class="lesson-head-icon"><i class="fa-solid <?php echo $topic_icon; ?>"></i></div>
                        <div class="lesson-head-text">
                            <div class="lesson-eyebrow">
                                <span class="lesson-eyebrow-num" id="lessonEyebrow">Lesson</span>
                                <span class="lesson-eyebrow-topic"><?php echo htmlspecialchars($topic_label); ?></span>
                            </div>
                            <h2 class="lesson-title" id="lessonTitle"></h2>
                        </div>
                    </header>
                    <div id="lessonBody"></div>
                </div>

                <p class="lesson-lock-hint" id="lessonLockHint" style="display:none;"></p>
                <div class="lesson-nav-buttons">
                    <button type="button" class="btn-lesson-nav prev" id="lessonPrevBtn">&larr; Previous</button>
                    <a class="btn-lesson-nav quiz" id="lessonQuizBtn"
                       href="<?php echo $assessment ? 'assessment.php?competency_id=' . $competency_id : '#'; ?>"
                       style="display:none;">Take the Quiz &rarr;</a>
                    <button type="button" class="btn-lesson-nav next" id="lessonNextBtn">Next Lesson &rarr;</button>
                </div>

                <section class="lesson-course-panel" aria-labelledby="courseLessonsHeading">
                    <h3 id="courseLessonsHeading">Course Lessons</h3>
                    <div class="lesson-course-list" id="courseLessonList">
                        <?php foreach ($lessons as $i => $l):
                            $lesson_done = isset($completed_lesson_ids[(int) $l['lesson_id']]);
                        ?>
                            <a href="lesson.php?competency_id=<?php echo $competency_id; ?>&lesson_id=<?php echo (int) $l['lesson_id']; ?>"
                               class="lesson-course-item<?php echo $i === $current_index ? ' active' : ''; ?><?php echo $lesson_done ? ' done' : ''; ?>"
                               data-index="<?php echo $i; ?>"
                               data-lesson-id="<?php echo (int) $l['lesson_id']; ?>"
                               aria-current="<?php echo $i === $current_index ? 'step' : 'false'; ?>">
                                <span class="lesson-course-icon"><i class="fa-solid <?php echo $lesson_done ? 'fa-check' : ($i === $current_index ? 'fa-arrow-right' : 'fa-lock'); ?>"></i></span>
                                <span class="lesson-course-copy">
                                    <span class="lesson-course-title">Lesson <?php echo $i + 1; ?>: <?php echo htmlspecialchars(html_entity_decode($l['title'], ENT_QUOTES, 'UTF-8')); ?></span>
                                    <span class="lesson-course-status"><?php echo $lesson_done ? 'Completed · Review lesson' : ($i === $current_index ? 'Current lesson' : 'Locked'); ?></span>
                                </span>
                            </a>
                        <?php endforeach; ?>
                    </div>
                </section>
            </div>
        </div>

        <script>
        // Ungraded "Quick Check" practice questions - global so inline onclick can reach it.
        function checkPracticeAnswer(btn) {
            var container = btn.closest('.practice-question');
            var correctId = container.dataset.correctOption;
            var selected  = container.querySelector('input[type="radio"]:checked');
            var feedback  = container.querySelector('.practice-feedback');

            if (!selected) {
                feedback.textContent = 'Choose an answer first.';
                feedback.className = 'practice-feedback';
                return;
            }

            if (selected.value === correctId) {
                feedback.textContent = 'Correct!';
                feedback.className = 'practice-feedback correct';
                markQuickCheckCorrect(container);
            } else {
                feedback.textContent = 'Not quite - review the lesson above and try again.';
                feedback.className = 'practice-feedback incorrect';
            }
        }

        // Marks a Quick Check question as solved and lets the lesson-lock gate know,
        // so it can re-check whether every Quick Check on this lesson is now correct.
        function markQuickCheckCorrect(container) {
            container.classList.add('answered-correct');
            if (typeof window.onQuickCheckAnswered === 'function') {
                window.onQuickCheckAnswered();
            }
        }

        // Identification-type Quick Check: learner types an answer, compared case/whitespace-insensitively.
        function checkIdentificationAnswer(btn) {
            var container = btn.closest('.practice-question');
            var correctAnswer = (container.dataset.correctAnswer || '').trim().toLowerCase();
            var input = container.querySelector('.practice-identification-input');
            var feedback = container.querySelector('.practice-feedback');
            var userAnswer = (input.value || '').trim().toLowerCase();

            if (!userAnswer) {
                feedback.textContent = 'Type your answer first.';
                feedback.className = 'practice-feedback';
                return;
            }

            if (userAnswer === correctAnswer) {
                feedback.textContent = 'Correct!';
                feedback.className = 'practice-feedback correct';
                markQuickCheckCorrect(container);
            } else {
                feedback.textContent = 'Not quite - review the lesson above and try again.';
                feedback.className = 'practice-feedback incorrect';
            }
        }

        // Arranging-type Quick Check: generic drag-and-drop ordering (any number of practice questions).
        function setupArrangingPracticeQuestions() {
            document.querySelectorAll('.arranging-question').forEach(function (q) {
                var list = q.querySelector('.arranging-list');
                if (!list) return;
                var dragged = null;
                list.querySelectorAll('li').forEach(function (item) {
                    item.addEventListener('dragstart', function () { dragged = item; item.classList.add('dragging'); });
                    item.addEventListener('dragend', function () { dragged = null; item.classList.remove('dragging'); });
                    item.addEventListener('dragover', function (event) {
                        event.preventDefault();
                        if (dragged && dragged !== item) list.insertBefore(dragged, item);
                    });
                });
            });
        }

        function checkArrangingAnswer(btn) {
            var container = btn.closest('.arranging-question');
            var list = container.querySelector('.arranging-list');
            var feedback = container.querySelector('.practice-feedback');
            var correct = Array.from(list.children).every(function (item, index) {
                return Number(item.dataset.order) === index + 1;
            });
            feedback.textContent = correct ? 'Correct!' : 'Not quite - try rearranging again.';
            feedback.className = 'practice-feedback ' + (correct ? 'correct' : 'incorrect');
            if (correct) markQuickCheckCorrect(container);
        }

        function setupSocialMediaOrderActivity() {
            document.querySelectorAll('.social-media-order-activity').forEach(function (activity) {
                var list = activity.querySelector('.social-media-order-list');
                var dragged = null;
                list.querySelectorAll('li').forEach(function (item) {
                    item.addEventListener('dragstart', function () { dragged = item; item.classList.add('dragging'); });
                    item.addEventListener('dragend', function () { dragged = null; item.classList.remove('dragging'); });
                    item.addEventListener('dragover', function (event) {
                        event.preventDefault();
                        if (dragged && dragged !== item) list.insertBefore(dragged, item);
                    });
                });
                activity.querySelector('.social-media-order-check').addEventListener('click', function () {
                    var correct = Array.from(list.children).every(function (item, index) {
                        return Number(item.dataset.step) === index + 1;
                    });
                    var feedback = activity.querySelector('.social-media-order-feedback');
                    feedback.textContent = correct ? 'Correct! Good job.' : 'Try again. Think about the correct process.';
                    feedback.className = 'practice-feedback social-media-order-feedback ' + (correct ? 'correct' : 'incorrect');
                });
            });
        }

        // ---------- LESSON LOCK: must finish the video (no skipping ahead) or scroll through
        // the content before Next Lesson / Take the Quiz becomes clickable. ----------
        var SEEK_TOLERANCE = 1.5; // seconds of forward "slack" allowed before we snap the video back
        var SCROLL_MARGIN  = 40;  // px from the bottom of the content that counts as "reached the end"

        // Lazily load the YouTube IFrame API (only needed if a lesson actually embeds YouTube).
        var ytApiPromise = null;
        function loadYoutubeApi() {
            if (window.YT && window.YT.Player) return Promise.resolve();
            if (ytApiPromise) return ytApiPromise;
            ytApiPromise = new Promise(function (resolve) {
                var prevReady = window.onYouTubeIframeAPIReady;
                window.onYouTubeIframeAPIReady = function () {
                    if (typeof prevReady === 'function') prevReady();
                    resolve();
                };
                var tag = document.createElement('script');
                tag.src = 'https://www.youtube.com/iframe_api';
                document.head.appendChild(tag);
            });
            return ytApiPromise;
        }

        // Watches a single <video> element or a YouTube iframe until it's actually finished —
        // snapping back any forward seek so the learner can't skip ahead. Calls onDone() once
        // when finished. Returns a teardown function. Shared by the main lesson video and any
        // video(s) attached under "Additional Materials".
        function watchVideoUntilEnd(el, isYoutube, onDone) {
            if (!el) { onDone(); return function () {}; }

            if (isYoutube) {
                var destroyed = false;
                var player = null;
                var maxWatched = 0;
                var pollId = null;

                loadYoutubeApi().then(function () {
                    if (destroyed) return;
                    player = new YT.Player(el, {
                        events: {
                            onReady: function () {
                                pollId = setInterval(function () {
                                    if (destroyed || !player || typeof player.getCurrentTime !== 'function') return;
                                    var t = player.getCurrentTime();
                                    var dur = player.getDuration() || 0;
                                    if (t > maxWatched + SEEK_TOLERANCE) {
                                        // Learner tried to skip ahead — snap back to the furthest point actually watched.
                                        player.seekTo(maxWatched, true);
                                    } else if (t > maxWatched) {
                                        maxWatched = t;
                                    }
                                    if (dur > 0 && maxWatched >= dur - 1) onDone();
                                }, 500);
                            },
                            onStateChange: function (e) {
                                if (e.data === YT.PlayerState.ENDED) onDone();
                            }
                        }
                    });
                });

                return function () {
                    destroyed = true;
                    if (pollId) clearInterval(pollId);
                };
            }

            var maxWatchedTime = 0;
            function onTimeUpdate() {
                if (el.currentTime > maxWatchedTime + SEEK_TOLERANCE) {
                    el.currentTime = maxWatchedTime;
                } else if (el.currentTime > maxWatchedTime) {
                    maxWatchedTime = el.currentTime;
                }
            }
            function onEnded() { onDone(); }

            el.addEventListener('timeupdate', onTimeUpdate);
            el.addEventListener('ended', onEnded);

            return function () {
                el.removeEventListener('timeupdate', onTimeUpdate);
                el.removeEventListener('ended', onEnded);
            };
        }

        (function () {
            var lessons = [
                <?php foreach ($lessons as $i => $l): ?>
                {
                    id: <?php echo (int) $l['lesson_id']; ?>,
                    title: <?php echo json_encode(html_entity_decode($l['title'], ENT_QUOTES, 'UTF-8')); ?>,
                    contentType: <?php echo json_encode($l['content_type']); ?>,
                    hasVideo: <?php echo ($l['content_type'] === 'video' && (youtube_embed_src($l['media_url']) || resolve_media_src($l['media_url']))) ? 'true' : 'false'; ?>,
                    isYoutube: <?php echo ($l['content_type'] === 'video' && youtube_embed_src($l['media_url'])) ? 'true' : 'false'; ?>,
                    serverCompleted: <?php echo isset($completed_lesson_ids[(int) $l['lesson_id']]) ? 'true' : 'false'; ?>,
                    materialVideos: <?php echo json_encode(get_material_video_descriptors($materials_by_lesson[(int) $l['lesson_id']] ?? [])); ?>,
                    body: <?php echo json_encode(render_lesson_body(
                        $l,
                        $materials_by_lesson[(int) $l['lesson_id']] ?? [],
                        $practice_by_lesson[(int) $l['lesson_id']] ?? []
                    )); ?>
                }<?php echo $i < $lesson_count - 1 ? ',' : ''; ?>
                <?php endforeach; ?>
            ];

            var hasAssessment = <?php echo $assessment ? 'true' : 'false'; ?>;
            var competencyId  = <?php echo $competency_id; ?>;
            var startIndex    = <?php echo max(0, $current_index); ?>;

            var navEl        = document.getElementById('lessonNav');
            var titleEl      = document.getElementById('lessonTitle');
            var bodyEl       = document.getElementById('lessonBody');
            var prevBtn      = document.getElementById('lessonPrevBtn');
            var nextBtn      = document.getElementById('lessonNextBtn');
            var quizBtn      = document.getElementById('lessonQuizBtn');
            var lockHintEl   = document.getElementById('lessonLockHint');
            var progressFill = document.getElementById('lessonProgressFill');
            var progressLbl  = document.getElementById('lessonProgressLabel');
            var navItems     = navEl.querySelectorAll('.lesson-nav-item');
            var courseNavItems = document.querySelectorAll('.lesson-course-item');

            var completed = new Set();
            var unlocked  = new Set(); // lesson indices whose "finish watching / view content" requirement is met
            lessons.forEach(function (lesson, i) {
                if (lesson.serverCompleted) {
                    completed.add(i);
                    unlocked.add(i);
                }
            });
            var currentIndex = startIndex;

            // Cleanup handles for the currently-active lesson's tracking (torn down on lesson switch).
            var activeTeardown = null;

            // =========================================================================
            // EVENT: 'lessonCompleted'
            //   USER ACTION (finishes the video/content AND answers every Quick Check)
            //     -> EVENT ('lessonCompleted', dispatched on document)
            //       -> MULTIPLE HANDLERS (save progress, update sidebar, show toast)
            //         -> ANONYMOUS/LAMBDA HANDLER (console analytics log)
            // =========================================================================

            // Builds the event data and fires the event. Called once per lesson, the
            // first time it becomes unlocked/completed.
            function dispatchLessonCompleted(index) {
                var lesson = lessons[index];
                var eventData = {
                    lessonId: lesson.id,
                    lessonTitle: lesson.title,
                    competencyId: competencyId,
                    lessonIndex: index,
                    completedAt: new Date().toISOString()
                };
                console.log('Event: Lesson completed ->', eventData);
                document.dispatchEvent(new CustomEvent('lessonCompleted', { detail: eventData }));
            }

            // Handler 1: persists the completed lesson server-side (existing behavior,
            // now wired up as a listener instead of a direct function call) so the
            // lock survives refresh and can't be bypassed by jumping straight to the quiz URL.
            function saveLessonProgressHandler(e) {
                console.log('Handler 1: Saving progress for lesson_id=' + e.detail.lessonId + ' ("' + e.detail.lessonTitle + '")');
                fetch('mark_lesson_progress.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                    body: 'lesson_id=' + encodeURIComponent(e.detail.lessonId)
                }).catch(function () { /* best-effort; client-side unlock still stands for this session */ });
            }

            // Handler 2: marks the lesson's entry in the sidebar navigation as "done".
            function updateNavDoneHandler(e) {
                console.log('Handler 2: Marking "' + e.detail.lessonTitle + '" as done in the lesson sidebar');
                var navItem = navEl.querySelector('.lesson-nav-item[data-index="' + e.detail.lessonIndex + '"]');
                if (navItem) navItem.classList.add('done');
                syncLessonLists();
            }

            // Handler 3: shows a brief on-screen confirmation toast to the learner.
            function showCompletionToastHandler(e) {
                console.log('Handler 3: Displaying completion toast for "' + e.detail.lessonTitle + '"');
                var toast = document.createElement('div');
                toast.className = 'lesson-complete-toast';
                toast.textContent = '✅ Lesson complete: ' + e.detail.lessonTitle;
                document.body.appendChild(toast);
                setTimeout(function () { toast.remove(); }, 2500);
            }

            document.addEventListener('lessonCompleted', saveLessonProgressHandler);
            document.addEventListener('lessonCompleted', updateNavDoneHandler);
            document.addEventListener('lessonCompleted', showCompletionToastHandler);

            // Anonymous/lambda handler: lightweight console "analytics" entry proving
            // the event reached a 4th, independently-registered listener.
            document.addEventListener('lessonCompleted', (e) => {
                console.log('Lambda: Learner finished "' + e.detail.lessonTitle + '" (lesson #' + (e.detail.lessonIndex + 1) + ') at ' + e.detail.completedAt);
            });

            function setLocked(isLocked, message) {
                nextBtn.classList.toggle('is-locked', isLocked);
                nextBtn.setAttribute('aria-disabled', isLocked ? 'true' : 'false');
                quizBtn.classList.toggle('is-locked', isLocked);
                quizBtn.setAttribute('aria-disabled', isLocked ? 'true' : 'false');
                if (isLocked && message) {
                    lockHintEl.textContent = message;
                    lockHintEl.style.display = 'block';
                } else {
                    lockHintEl.style.display = 'none';
                }
            }

            function markUnlocked(index) {
                var alreadyUnlocked = unlocked.has(index);
                completed.add(index);
                unlocked.add(index);
                syncLessonLists();
                if (index === currentIndex) setLocked(false);
                if (!alreadyUnlocked) dispatchLessonCompleted(index);
            }

            function lessonIsAvailable(index) {
                return unlocked.has(index)
                    || index === currentIndex
                    || (index === currentIndex + 1 && unlocked.has(currentIndex));
            }

            function syncLessonLists() {
                courseNavItems.forEach(function (item) {
                    var index = parseInt(item.dataset.index, 10);
                    var isDone = completed.has(index);
                    var isActive = index === currentIndex;
                    var isAvailable = lessonIsAvailable(index);
                    var icon = item.querySelector('.lesson-course-icon i');
                    var status = item.querySelector('.lesson-course-status');

                    item.classList.toggle('active', isActive);
                    item.classList.toggle('done', isDone);
                    item.classList.toggle('locked', !isAvailable && !isDone);
                    item.setAttribute('aria-current', isActive ? 'step' : 'false');
                    item.setAttribute('aria-disabled', isAvailable || isDone ? 'false' : 'true');
                    if (icon) icon.className = 'fa-solid ' + (isDone ? 'fa-check' : (isActive ? 'fa-arrow-right' : (isAvailable ? 'fa-arrow-right' : 'fa-lock')));
                    if (status) status.textContent = isDone ? 'Completed · Review lesson' : (isActive ? 'Current lesson' : (isAvailable ? 'Available · Start lesson' : 'Locked'));
                });
            }

            // Sets up whatever tracking the current lesson needs, and returns a teardown function.
            // A lesson only unlocks once BOTH parts are satisfied: the content requirement
            // (finish the video, finish any Additional Materials videos, or scroll through the
            // content) AND every Quick Check on the lesson has been answered correctly.
            function setupLessonGate(index) {
                if (unlocked.has(index)) {
                    setLocked(false);
                    return function () {};
                }

                var lesson = lessons[index];
                var contentDone = false;
                var quizDone = false;

                function contentLockMessage() {
                    if (lesson.hasVideo) {
                        return 'Watch the video until it is finished to enable the Next Lesson button.';
                    }
                    if (lesson.materialVideos && lesson.materialVideos.length > 0) {
                        return 'Watch all videos in the Additional Materials section until they are finished to enable the Next Lesson button.';
                    }
                    return 'Scroll to the end of the lesson content to enable the Next Lesson button.';
                }

                function refreshLock() {
                    if (contentDone && quizDone) {
                        markUnlocked(index);
                    } else if (!contentDone) {
                        setLocked(true, contentLockMessage());
                    } else {
                        setLocked(true, 'Answer every Quick Check question correctly to enable the Next Lesson button.');
                    }
                }

                function onContentDone() {
                    contentDone = true;
                    refreshLock();
                }

                var teardownContent;
                if (lesson.hasVideo) {
                    var el = lesson.isYoutube
                        ? document.getElementById('lessonYoutubeFrame')
                        : document.getElementById('lessonVideoEl');
                    teardownContent = watchVideoUntilEnd(el, lesson.isYoutube, onContentDone);
                } else if (lesson.materialVideos && lesson.materialVideos.length > 0) {
                    // No primary lesson video, but Additional Materials has one (or more) —
                    // require those to be finished instead of just scrolling past them.
                    var remaining = lesson.materialVideos.length;
                    function onOneMaterialDone() {
                        remaining--;
                        if (remaining <= 0) onContentDone();
                    }

                    var teardowns = lesson.materialVideos.map(function (mv) {
                        var mvEl = mv.isYoutube
                            ? document.getElementById('material-yt-' + mv.id)
                            : document.getElementById('material-video-' + mv.id);
                        return watchVideoUntilEnd(mvEl, mv.isYoutube, onOneMaterialDone);
                    });

                    teardownContent = function () {
                        teardowns.forEach(function (fn) { fn(); });
                    };
                } else {
                    // No video anywhere on this lesson: require scrolling through the content at least once.
                    function checkScrolled() {
                        var rect = bodyEl.getBoundingClientRect();
                        if (rect.bottom - SCROLL_MARGIN <= window.innerHeight || rect.height <= window.innerHeight) {
                            onContentDone();
                        }
                    }
                    window.addEventListener('scroll', checkScrolled, { passive: true });
                    window.addEventListener('resize', checkScrolled);
                    // Content might already fit on screen with nothing to scroll — check right away.
                    setTimeout(checkScrolled, 50);

                    teardownContent = function () {
                        window.removeEventListener('scroll', checkScrolled);
                        window.removeEventListener('resize', checkScrolled);
                    };
                }

                // Quick Check requirement: every practice question rendered for this lesson
                // must carry "answered-correct" before the lesson counts as done. A lesson
                // with no Quick Check questions satisfies this part automatically.
                var quizItems = bodyEl.querySelectorAll('.lesson-practice .practice-question');
                var teardownQuiz;
                if (quizItems.length === 0) {
                    quizDone = true;
                    teardownQuiz = function () {};
                } else {
                    function checkAllQuizSolved() {
                        var allSolved = Array.prototype.every.call(quizItems, function (item) {
                            return item.classList.contains('answered-correct');
                        });
                        if (allSolved && !quizDone) {
                            quizDone = true;
                            refreshLock();
                        }
                    }
                    window.onQuickCheckAnswered = checkAllQuizSolved;
                    teardownQuiz = function () {
                        if (window.onQuickCheckAnswered === checkAllQuizSolved) {
                            window.onQuickCheckAnswered = null;
                        }
                    };
                }

                refreshLock();

                return function () {
                    teardownContent();
                    teardownQuiz();
                };
            }

            function showLesson(index, pushState) {
                if (index < 0 || index >= lessons.length) return;
                if (index > currentIndex
                    && !unlocked.has(index)
                    && !(index === currentIndex + 1 && unlocked.has(currentIndex))) return;
                var lesson = lessons[index];

                if (activeTeardown) { activeTeardown(); activeTeardown = null; }

                titleEl.textContent = lesson.title;
                var eyebrowEl = document.getElementById('lessonEyebrow');
                if (eyebrowEl) eyebrowEl.textContent = 'Lesson ' + (index + 1);
                bodyEl.innerHTML = lesson.body;
                setupSocialMediaOrderActivity();
                setupArrangingPracticeQuestions();
                bodyEl.classList.remove('fade-in');
                void bodyEl.offsetWidth; // restart animation
                bodyEl.classList.add('fade-in');

                activeTeardown = setupLessonGate(index);

                navItems.forEach(function (item) {
                    var i = parseInt(item.dataset.index, 10);
                    item.classList.toggle('active', i === index);
                    item.classList.toggle('done', completed.has(i) && i !== index);
                });

                prevBtn.style.visibility = index === 0 ? 'hidden' : 'visible';

                var isLast = index === lessons.length - 1;
                nextBtn.style.display = isLast ? 'none' : 'inline-block';
                quizBtn.style.display = (isLast && hasAssessment) ? 'inline-block' : 'none';

                updateProgress(index);

                if (pushState !== false) {
                    var url = 'lesson.php?competency_id=' + competencyId + '&lesson_id=' + lesson.id;
                    window.history.replaceState({ index: index }, '', url);
                }

                currentIndex = index;
                syncLessonLists();

                var layout = document.querySelector('.lesson-layout');
                window.scrollTo({ top: layout.offsetTop - 20, behavior: 'smooth' });
            }

            function updateProgress(index) {
                var pct = Math.round(((index + 1) / lessons.length) * 100);
                progressFill.style.width = pct + '%';
                progressLbl.textContent = 'Lesson ' + (index + 1) + ' of ' + lessons.length;
            }

            navItems.forEach(function (item) {
                item.addEventListener('click', function (e) {
                    e.preventDefault();
                    var targetIndex = parseInt(item.dataset.index, 10);
                    // Revisit completed lessons freely, but only open the next sequential
                    // lesson or a lesson already completed on the server.
                    if (targetIndex > currentIndex
                        && !unlocked.has(targetIndex)
                        && !(targetIndex === currentIndex + 1 && unlocked.has(currentIndex))) return;
                    showLesson(targetIndex);
                });
            });

            courseNavItems.forEach(function (item) {
                item.addEventListener('click', function (e) {
                    e.preventDefault();
                    var targetIndex = parseInt(item.dataset.index, 10);
                    if (!lessonIsAvailable(targetIndex)) return;
                    showLesson(targetIndex);
                });
            });

            prevBtn.addEventListener('click', function () {
                showLesson(currentIndex - 1);
            });

            nextBtn.addEventListener('click', function () {
                if (!unlocked.has(currentIndex)) return;
                showLesson(currentIndex + 1);
            });

            quizBtn.addEventListener('click', function (e) {
                if (!unlocked.has(currentIndex)) e.preventDefault();
            });

            // Action Checklist steps can be ticked off by the learner (visual only).
            function toggleStep(li) {
                var done = li.classList.toggle('is-done');
                li.setAttribute('aria-checked', done ? 'true' : 'false');
            }
            bodyEl.addEventListener('click', function (e) {
                var li = e.target.closest ? e.target.closest('.ll-steps li') : null;
                if (li) toggleStep(li);
            });
            bodyEl.addEventListener('keydown', function (e) {
                if (e.key !== 'Enter' && e.key !== ' ') return;
                var li = e.target.closest ? e.target.closest('.ll-steps li') : null;
                if (li) { e.preventDefault(); toggleStep(li); }
            });

            showLesson(startIndex, false);
            syncLessonLists();
        })();
        </script>
    <?php endif; ?>

<?php include '_footer.php'; ?>
</body>
</html>