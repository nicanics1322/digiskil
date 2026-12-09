<?php
/**
 * YouTube Data API v3 integration (videos.list).
 *
 * Used when staff add or edit a video lesson: the pasted link is verified with YouTube and the
 * real title, channel, thumbnail and duration are fetched. Results are cached in the
 * youtube_video_cache table (7 days) to save API quota and so learners' pages never wait on YouTube.
 *
 * Nothing here ever echoes the API key.
 */
require_once __DIR__ . '/youtube_config.php';

const YOUTUBE_CACHE_DAYS = 7;

// 11-character video id from watch / youtu.be / embed / shorts / live links, or null if it is not YouTube.
function youtube_extract_id($url) {
    $url = trim((string) $url);
    if ($url === '') return null;
    if (preg_match('#(?:youtube(?:-nocookie)?\.com/(?:watch\?(?:[^\#]*&)?v=|embed/|shorts/|live/|v/)|youtu\.be/)([A-Za-z0-9_-]{11})(?![A-Za-z0-9_-])#i', $url, $m)) {
        return $m[1];
    }
    return null;
}

function youtube_api_key() {
    $key = defined('YOUTUBE_API_KEY') ? trim((string) YOUTUBE_API_KEY) : '';
    if ($key === '') $key = trim((string) getenv('YOUTUBE_API_KEY'));
    return $key;
}

// ISO 8601 duration (PT1H2M3S) -> seconds.  Live streams report P0D -> 0.
function youtube_parse_duration($iso) {
    if (!preg_match('/^P(?:(\d+)D)?(?:T(?:(\d+)H)?(?:(\d+)M)?(?:(\d+)S)?)?$/', (string) $iso, $m)) return 0;
    return ((int) ($m[1] ?? 0)) * 86400 + ((int) ($m[2] ?? 0)) * 3600 + ((int) ($m[3] ?? 0)) * 60 + (int) ($m[4] ?? 0);
}

function youtube_format_duration($seconds) {
    $seconds = (int) $seconds;
    if ($seconds <= 0) return '';
    $h = intdiv($seconds, 3600); $m = intdiv($seconds % 3600, 60); $s = $seconds % 60;
    return $h > 0 ? sprintf('%d:%02d:%02d', $h, $m, $s) : sprintf('%d:%02d', $m, $s);
}

// One HTTPS GET. Returns [http_status, body, error_code|null].  Tests can replace it with
// $GLOBALS['YOUTUBE_HTTP_OVERRIDE'] = function ($url) { return [200, '{...}', null]; };
function youtube_http_get($url) {
    if (isset($GLOBALS['YOUTUBE_HTTP_OVERRIDE']) && is_callable($GLOBALS['YOUTUBE_HTTP_OVERRIDE'])) {
        return call_user_func($GLOBALS['YOUTUBE_HTTP_OVERRIDE'], $url);
    }
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 8, CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_FOLLOWLOCATION => false, CURLOPT_HTTPHEADER => ['Accept: application/json'],
        ]);
        $body = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $errno = curl_errno($ch);
        // (no curl_close(): the handle is released automatically, and curl_close() is deprecated in PHP 8.5)
        if ($body === false) {
            // 60/77 = could not verify the HTTPS certificate (a common fresh-XAMPP problem on Windows).
            return [0, '', in_array($errno, [60, 77, 58, 83], true) ? 'ssl' : 'network'];
        }
        return [$status, (string) $body, null];
    }
    if (ini_get('allow_url_fopen')) {
        $ctx = stream_context_create(['http' => ['timeout' => 8, 'ignore_errors' => true, 'header' => "Accept: application/json\r\n"]]);
        $body = @file_get_contents($url, false, $ctx);
        if ($body === false) return [0, '', 'network'];
        $status = 0;
        foreach (($http_response_header ?? []) as $h) if (preg_match('#^HTTP/\S+\s+(\d{3})#', $h, $mm)) $status = (int) $mm[1];
        return [$status, $body, null];
    }
    return [0, '', 'network'];
}

function youtube_cache_ensure($conn) {
    static $done = false;
    if ($done) return;
    $done = true;
    mysqli_query($conn, "CREATE TABLE IF NOT EXISTS youtube_video_cache (
        video_id VARCHAR(20) NOT NULL PRIMARY KEY,
        title VARCHAR(255) NOT NULL,
        channel VARCHAR(150) NULL,
        thumbnail_url VARCHAR(255) NULL,
        duration_seconds INT NOT NULL DEFAULT 0,
        embeddable TINYINT(1) NOT NULL DEFAULT 1,
        privacy_status VARCHAR(20) NULL,
        is_live TINYINT(1) NOT NULL DEFAULT 0,
        fetched_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
}

function youtube_video_from_row(array $r) {
    return [
        'id' => $r['video_id'], 'title' => $r['title'], 'channel' => (string) $r['channel'],
        'thumbnail' => (string) $r['thumbnail_url'], 'duration_seconds' => (int) $r['duration_seconds'],
        'duration_text' => youtube_format_duration($r['duration_seconds']),
        'embeddable' => (bool) $r['embeddable'], 'privacy' => (string) $r['privacy_status'], 'live' => (bool) $r['is_live'],
    ];
}

// Cache-only read (never calls YouTube): used on learner pages. Returns the video array or null.
function youtube_cached_info($conn, $video_id) {
    if (!$video_id) return null;
    youtube_cache_ensure($conn);
    $stmt = mysqli_prepare($conn, "SELECT * FROM youtube_video_cache WHERE video_id = ?");
    if (!$stmt) return null;
    mysqli_stmt_bind_param($stmt, 's', $video_id);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);
    return $row ? youtube_video_from_row($row) : null;
}

/**
 * Look a video up (cache first, then the live API).
 * Success: ['ok'=>true, 'source'=>'cache'|'api'|'stale-cache', 'video'=>[...]]
 * Failure: ['ok'=>false, 'code'=>..., 'message'=>...]  with code one of
 *          bad_url, not_configured, not_found, quota, key_invalid, ssl, network, error
 */
function youtube_lookup($conn, $video_id, $force_refresh = false) {
    if (!preg_match('/^[A-Za-z0-9_-]{11}$/', (string) $video_id)) {
        return ['ok' => false, 'code' => 'bad_url', 'message' => 'That does not look like a YouTube video link.'];
    }
    youtube_cache_ensure($conn);

    $stmt = mysqli_prepare($conn, "SELECT *, (fetched_at > (NOW() - INTERVAL " . (int) YOUTUBE_CACHE_DAYS . " DAY)) AS fresh FROM youtube_video_cache WHERE video_id = ?");
    mysqli_stmt_bind_param($stmt, 's', $video_id);
    mysqli_stmt_execute($stmt);
    $cached = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);
    if ($cached && $cached['fresh'] && !$force_refresh) {
        return ['ok' => true, 'source' => 'cache', 'video' => youtube_video_from_row($cached)];
    }

    $key = youtube_api_key();
    if ($key === '') {
        if ($cached) return ['ok' => true, 'source' => 'stale-cache', 'video' => youtube_video_from_row($cached)];
        return ['ok' => false, 'code' => 'not_configured', 'message' => 'YouTube checking is off. Add your API key in includes/youtube_config.php to turn it on.'];
    }

    $url = 'https://www.googleapis.com/youtube/v3/videos?' . http_build_query([
        'part' => 'snippet,contentDetails,status', 'id' => $video_id, 'key' => $key, 'fields' =>
        'items(id,snippet(title,channelTitle,liveBroadcastContent,thumbnails),contentDetails(duration),status(embeddable,privacyStatus))',
    ]);
    [$status, $body, $net_err] = youtube_http_get($url);

    if ($net_err !== null) {
        if ($cached) return ['ok' => true, 'source' => 'stale-cache', 'video' => youtube_video_from_row($cached)];
        return $net_err === 'ssl'
            ? ['ok' => false, 'code' => 'ssl', 'message' => 'This server could not verify YouTube\'s HTTPS certificate. On XAMPP, set curl.cainfo and openssl.cafile in php.ini to a cacert.pem file, then restart Apache.']
            : ['ok' => false, 'code' => 'network', 'message' => 'Could not reach YouTube right now. Check the internet connection and try again.'];
    }

    $data = json_decode($body, true);
    if ($status !== 200 || !is_array($data)) {
        $reason = is_array($data) ? (string) ($data['error']['errors'][0]['reason'] ?? '') : '';
        if (in_array($reason, ['quotaExceeded', 'dailyLimitExceeded', 'rateLimitExceeded', 'userRateLimitExceeded'], true)) {
            $res = ['ok' => false, 'code' => 'quota', 'message' => 'The daily YouTube quota was used up. Try again tomorrow; saving the lesson still works.'];
        } elseif ($status === 400 || $status === 403 || $reason !== '') {
            $res = ['ok' => false, 'code' => 'key_invalid', 'message' => 'YouTube rejected the API key. Check it in includes/youtube_config.php and make sure "YouTube Data API v3" is enabled for it.'];
        } else {
            $res = ['ok' => false, 'code' => 'error', 'message' => 'YouTube returned an unexpected answer. Please try again.'];
        }
        if ($cached) return ['ok' => true, 'source' => 'stale-cache', 'video' => youtube_video_from_row($cached)];
        return $res;
    }

    $item = $data['items'][0] ?? null;
    if (!$item) {
        // Deleted, private or never existed. Drop any old cache row so it is not reported as fine.
        $del = mysqli_prepare($conn, "DELETE FROM youtube_video_cache WHERE video_id = ?");
        mysqli_stmt_bind_param($del, 's', $video_id);
        mysqli_stmt_execute($del);
        mysqli_stmt_close($del);
        return ['ok' => false, 'code' => 'not_found', 'message' => 'That YouTube video could not be found. It may be deleted or private.'];
    }

    $thumbs = $item['snippet']['thumbnails'] ?? [];
    $thumb = $thumbs['medium']['url'] ?? ($thumbs['high']['url'] ?? ($thumbs['default']['url'] ?? ''));
    $video = [
        'video_id' => $video_id,
        'title' => mb_substr((string) ($item['snippet']['title'] ?? ''), 0, 255),
        'channel' => mb_substr((string) ($item['snippet']['channelTitle'] ?? ''), 0, 150),
        'thumbnail_url' => mb_substr((string) $thumb, 0, 255),
        'duration_seconds' => youtube_parse_duration($item['contentDetails']['duration'] ?? ''),
        'embeddable' => !empty($item['status']['embeddable']) ? 1 : 0,
        'privacy_status' => mb_substr((string) ($item['status']['privacyStatus'] ?? ''), 0, 20),
        'is_live' => (($item['snippet']['liveBroadcastContent'] ?? 'none') !== 'none') ? 1 : 0,
    ];
    $up = mysqli_prepare($conn, "INSERT INTO youtube_video_cache (video_id, title, channel, thumbnail_url, duration_seconds, embeddable, privacy_status, is_live, fetched_at)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())
        ON DUPLICATE KEY UPDATE title = VALUES(title), channel = VALUES(channel), thumbnail_url = VALUES(thumbnail_url),
            duration_seconds = VALUES(duration_seconds), embeddable = VALUES(embeddable), privacy_status = VALUES(privacy_status),
            is_live = VALUES(is_live), fetched_at = NOW()");
    mysqli_stmt_bind_param($up, 'ssssiisi', $video['video_id'], $video['title'], $video['channel'], $video['thumbnail_url'],
        $video['duration_seconds'], $video['embeddable'], $video['privacy_status'], $video['is_live']);
    mysqli_stmt_execute($up);
    mysqli_stmt_close($up);

    return ['ok' => true, 'source' => 'api', 'video' => youtube_video_from_row($video + ['video_id' => $video_id])];
}

/**
 * Used when a lesson is saved. Returns an error message ONLY when YouTube definitively says the
 * video is unusable (missing/private, or embedding disabled). If YouTube cannot be asked
 * (no key, offline, quota) the lesson is allowed through unchecked.
 */
function lesson_youtube_error($conn, $content_type, $media_url) {
    if ($content_type !== 'video') return null;
    $id = youtube_extract_id($media_url);
    if (!$id) return null;                        // not a YouTube link (e.g. an uploaded file path)
    $res = youtube_lookup($conn, $id);
    if (!$res['ok']) {
        return $res['code'] === 'not_found' ? $res['message'] . ' Check the link.' : null;
    }
    if (!$res['video']['embeddable']) {
        return 'The owner of this YouTube video does not allow it to be embedded, so learners could not watch it here. Please choose another video.';
    }
    return null;
}