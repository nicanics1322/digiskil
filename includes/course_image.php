<?php
// Course banner images: uploaded to uploads/courses/ (served as static files only,
// see uploads/courses/.htaccess) or given as an external URL.

const COURSE_IMAGE_MAX_BYTES = 2 * 1024 * 1024;

// $file = $_FILES['course_image']. Returns ['ok'=>bool, 'path'=>?string, 'error'=>?string, 'none'=>bool].
// 'none' is true when nothing was chosen (not an error).
function handle_course_image_upload($file) {
    if (!$file || !isset($file['error']) || $file['error'] === UPLOAD_ERR_NO_FILE) {
        return ['ok' => true, 'path' => null, 'error' => null, 'none' => true];
    }
    if ($file['error'] === UPLOAD_ERR_INI_SIZE || $file['error'] === UPLOAD_ERR_FORM_SIZE) {
        return ['ok' => false, 'path' => null, 'error' => 'That image is too large (2 MB max).', 'none' => false];
    }
    if ($file['error'] !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'path' => null, 'error' => 'The image could not be uploaded. Please try again.', 'none' => false];
    }
    if ($file['size'] > COURSE_IMAGE_MAX_BYTES) {
        return ['ok' => false, 'path' => null, 'error' => 'That image is too large (2 MB max).', 'none' => false];
    }

    // Trust the file's real type, not its name.
    $info = @getimagesize($file['tmp_name']);
    $types = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_GIF => 'gif', IMAGETYPE_WEBP => 'webp'];
    if (!$info || !isset($types[$info[2]])) {
        return ['ok' => false, 'path' => null, 'error' => 'Please choose a JPG, PNG, GIF or WebP image.', 'none' => false];
    }

    $dir = __DIR__ . '/../uploads/courses';
    if (!is_dir($dir) && !@mkdir($dir, 0755, true)) {
        return ['ok' => false, 'path' => null, 'error' => 'The upload folder is not writable.', 'none' => false];
    }
    $htaccess = $dir . '/.htaccess';
    if (!is_file($htaccess)) {
        @file_put_contents($htaccess, "# Uploaded images are served as static files only - never executed.\n<FilesMatch \"\\.(php|phtml|php3|php4|php5|phar)\$\">\n    Require all denied\n</FilesMatch>\n");
    }

    $name = 'course_' . bin2hex(random_bytes(8)) . '.' . $types[$info[2]];
    if (!move_uploaded_file($file['tmp_name'], $dir . '/' . $name)) {
        return ['ok' => false, 'path' => null, 'error' => 'The image could not be saved. Please try again.', 'none' => false];
    }
    return ['ok' => true, 'path' => 'uploads/courses/' . $name, 'error' => null, 'none' => false];
}

// Delete a previously uploaded banner (never touches external URLs).
function delete_course_image($path) {
    if (!is_string($path) || strpos($path, 'uploads/courses/') !== 0 || strpos($path, '..') !== false) return;
    $full = __DIR__ . '/../' . $path;
    if (is_file($full)) @unlink($full);
}

// Turn the stored value into something an <img>/background-image on a page one
// folder deep (learner/, facilitator/, admin/) can load. External URLs pass through.
function course_image_src($stored) {
    $stored = trim((string) $stored);
    if ($stored === '') return '';
    if (preg_match('#^(?:https?:)?//#i', $stored)) return $stored;
    return '../' . ltrim(preg_replace('#^(?:\.\./)+#', '', $stored), '/');
}

// A course has ONE image: either an uploaded file OR an image URL, never both.
// $file = $_FILES['course_image'] (or null), $url = the already-cleaned URL field.
// Returns an error message, or '' when the choice is fine (including "neither",
// which means "use the default banner" / "keep the current one").
function course_image_source_error($file, $url) {
    $has_file = is_array($file) && isset($file['error']) && $file['error'] !== UPLOAD_ERR_NO_FILE;
    $url = trim((string) $url);
    if ($has_file && $url !== '') {
        return 'Please choose only one image source: upload an image or provide an image URL.';
    }
    if ($url !== '' && !preg_match('#^(?:https?:)?//\S+$#i', html_entity_decode($url, ENT_QUOTES, 'UTF-8'))) {
        return 'Please enter a valid image URL that starts with http:// or https://.';
    }
    return '';
}