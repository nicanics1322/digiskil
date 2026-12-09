<?php
// Targeted announcements: a facilitator can send an announcement to specific learners.
//  - announcements.audience gains a 'selected' value
//  - announcement_recipients lists which learners can see a 'selected' announcement
// Created/upgraded lazily on first use (same pattern as includes/enrollment.php).

require_once __DIR__ . '/notifications.php';

function announcement_ensure_schema($conn) {
    static $done = false;
    if ($done) return;
    $done = true;

    try {
        $col = mysqli_query($conn, "SHOW COLUMNS FROM announcements LIKE 'audience'");
        $row = $col ? mysqli_fetch_assoc($col) : null;
        if ($row && stripos($row['Type'], "'selected'") === false) {
            mysqli_query($conn, "ALTER TABLE announcements
                MODIFY audience ENUM('all','learner','facilitator','selected') NOT NULL DEFAULT 'all'");
        }
    } catch (Throwable $e) {
        // surfaced later when a 'selected' announcement fails to save
    }

    $base = "CREATE TABLE IF NOT EXISTS announcement_recipients (
        announcement_id INT NOT NULL,
        learner_id INT NOT NULL,
        PRIMARY KEY (announcement_id, learner_id),
        KEY idx_ar_learner (learner_id)%s
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
    $fks = ",
        CONSTRAINT fk_ar_announcement FOREIGN KEY (announcement_id) REFERENCES announcements (announcement_id) ON DELETE CASCADE,
        CONSTRAINT fk_ar_learner FOREIGN KEY (learner_id) REFERENCES users (user_id) ON DELETE CASCADE";
    try {
        mysqli_query($conn, sprintf($base, $fks));
    } catch (Throwable $e) {
        try { mysqli_query($conn, sprintf($base, '')); } catch (Throwable $e2) {}
    }
}

// SQL condition (alias `a` = announcements) for "this learner may see this announcement".
function announcement_learner_filter_sql($learner_id) {
    $id = (int) $learner_id;
    return "(a.audience IN ('all','learner')
             OR (a.audience = 'selected' AND EXISTS (
                    SELECT 1 FROM announcement_recipients ar
                     WHERE ar.announcement_id = a.announcement_id AND ar.learner_id = $id)))";
}

// Tell the people an announcement is addressed to. Admins also get a copy of what a facilitator posts.
// $poster_role is the role of the person who posted it.
function announcement_notify($conn, $announcement_id, $title, $audience, $poster_role) {
    $announcement_id = (int) $announcement_id;
    $recipients = [];
    switch ($audience) {
        case 'learner':     $recipients = notification_users_by_role($conn, ['learner']); $label = 'all learners'; break;
        case 'facilitator': $recipients = notification_users_by_role($conn, ['facilitator']); $label = 'facilitators'; break;
        case 'selected':
            $ids = [];
            $rs = mysqli_query($conn, "SELECT learner_id FROM announcement_recipients WHERE announcement_id = $announcement_id");
            if ($rs) foreach ($rs->fetch_all(MYSQLI_ASSOC) as $r) $ids[] = (int) $r['learner_id'];
            $recipients = notification_users_by_ids($conn, $ids);
            $label = count($recipients) . ' selected learner' . (count($recipients) === 1 ? '' : 's');
            break;
        default:            $recipients = notification_users_by_role($conn, ['learner', 'facilitator', 'admin']); $label = 'everyone'; break;
    }
    if ($poster_role !== 'admin') $recipients += notification_users_by_role($conn, ['admin']);

    $title = trim((string) $title);
    $to_audience = 'New announcement: "' . mb_substr($title, 0, 150) . '".';
    $to_admin    = 'Announcement "' . mb_substr($title, 0, 150) . '" was posted for ' . $label . '.';
    return notify_audience($conn, $recipients, 'announcement', 'New announcement',
        ['learner' => $to_audience, 'facilitator' => $to_audience, 'admin' => $to_admin],
        ['learner' => 'announcements.php', 'facilitator' => 'announcements.php', 'admin' => 'announcements.php'],
        'ann:' . $announcement_id);
}