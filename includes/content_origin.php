<?php
require_once __DIR__ . '/functions.php';

function content_origin_tabs() {
    return ['lessons' => 'Lessons', 'quizzes' => 'Quizzes', 'logs' => 'Logs'];
}

// Returns ['tab' => 'lessons', 'label' => 'Lessons', 'url' => 'course_content.php?tab=lessons&open=3'] or null.
function content_origin($module_id = 0) {
    start_session_once();
    $tabs = content_origin_tabs();

    if (isset($_GET['from']) && isset($tabs[$_GET['from']])) {
        $_SESSION['content_origin'] = $_GET['from'];
        $_SESSION['content_origin_module'] = (int) ($_GET['open'] ?? $module_id);
    } else {
        // Same-site referrer inside the editor family keeps the origin; anything else clears it.
        $family = ['manage_lessons.php', 'manage_quizzes.php', 'learning_materials.php', 'manage_practice.php'];
        $ref = $_SERVER['HTTP_REFERER'] ?? '';
        $host = parse_url($ref, PHP_URL_HOST);
        $same_site = $host !== null && $host !== false && strcasecmp($host, $_SERVER['HTTP_HOST'] ?? '') === 0;
        if (!$same_site || !in_array(basename((string) parse_url($ref, PHP_URL_PATH)), $family, true)) {
            unset($_SESSION['content_origin'], $_SESSION['content_origin_module']);
        }
    }

    $tab = $_SESSION['content_origin'] ?? null;
    if (!$tab || !isset($tabs[$tab])) return null;
    $open = (int) ($_SESSION['content_origin_module'] ?: $module_id);
    return [
        'tab' => $tab,
        'label' => $tabs[$tab],
        'url' => 'course_content.php?tab=' . $tab . ($tab !== 'logs' && $open ? '&open=' . $open : ''),
    ];
}