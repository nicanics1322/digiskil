<?php

$autoload = __DIR__ . '/../vendor/autoload.php';
if (is_file($autoload)) {
    require_once $autoload;
}
require_once __DIR__ . '/mail_config.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

function start_session_once() {
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
}

function clean_input($data) {
    return htmlspecialchars(trim($data), ENT_QUOTES, 'UTF-8');
}

function redirect_to($url) {
    header("Location: " . $url);
    exit();
}

function is_logged_in() {
    start_session_once();
    return isset($_SESSION['user_id']);
}

function current_user_role() {
    start_session_once();
    return $_SESSION['user_role'] ?? null;
}

function generate_certificate_code() {
    $year = date('Y');
    $random = strtoupper(bin2hex(random_bytes(3)));
    return "DGS-{$year}-{$random}";
}

// Validates a PH mobile number (09XXXXXXXXX or +639XXXXXXXXX) and returns
// it normalized to +639XXXXXXXXX, or false if it doesn't match.
function normalize_ph_phone($raw) {
    $digits = preg_replace('/\D/', '', $raw);

    if (preg_match('/^0(9\d{9})$/', $digits, $m)) {
        return '+63' . $m[1];
    }
    if (preg_match('/^63(9\d{9})$/', $digits, $m)) {
        return '+63' . $m[1];
    }
    return false;
}

// Builds a configured PHPMailer instance ready to send.
// Returns null (and logs the error) if SMTP setup itself fails.
function get_mailer() {
    if (!class_exists('PHPMailer\\PHPMailer\\PHPMailer')) {
        error_log('PHPMailer is not installed. Email functions are disabled for local testing.');
        return null;
    }
    $mail = new PHPMailer(true);
    try {
        $mail->isSMTP();
        $mail->Host       = SMTP_HOST;
        $mail->SMTPAuth   = true;
        $mail->Username   = SMTP_USERNAME;
        $mail->Password   = SMTP_PASSWORD;
        $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Port       = SMTP_PORT;
        $mail->setFrom(SMTP_USERNAME, SMTP_FROM_NAME);
        return $mail;
    } catch (Exception $e) {
        error_log('PHPMailer setup failed: ' . $mail->ErrorInfo);
        return null;
    }
}

// Sends a real password reset link by email. Falls back to demo/on-screen
// behavior (returns false so the caller can display the link) if the
// account has no email, or if sending fails.
//
// Returns true if an email was actually sent, false otherwise.
function send_password_reset_link($email, $phone, $reset_link) {
    if (empty($email)) {
        return false; // no email on file — caller should fall back
    }

    $mail = get_mailer();
    if (!$mail) {
        return false;
    }

    try {
        $mail->addAddress($email);
        $mail->isHTML(false);
        $mail->Subject = 'Reset your KOMPYUTECH password';
        $mail->Body =
            "Hi,\n\n" .
            "We received a request to reset your KOMPYUTECH password.\n\n" .
            "Click this link to choose a new password (valid for 30 minutes):\n" .
            $reset_link . "\n\n" .
            "If you didn't request this, you can safely ignore this email.\n\n" .
            "- KOMPYUTECH";
        $mail->send();
        return true;
    } catch (Exception $e) {
        error_log('Password reset email failed: ' . $mail->ErrorInfo);
        return false;
    }
}

// Sends a real account verification email after registration.
// Returns true if sent, false otherwise.
function send_verification_email($email, $full_name) {
    if (empty($email)) {
        return false;
    }

    $mail = get_mailer();
    if (!$mail) {
        return false;
    }

    try {
        $mail->addAddress($email);
        $mail->isHTML(false);
        $mail->Subject = 'Welcome to KOMPYUTECH';
        $mail->Body =
            "Hi {$full_name},\n\n" .
            "Your KOMPYUTECH account has been created and is ready to use.\n\n" .
            "You can log in anytime at the KOMPYUTECH login page.\n\n" .
            "Tip: you also set up two security questions during registration. " .
            "If you ever lose access to this email, you can use those questions " .
            "to reset your password instead.\n\n" .
            "- KOMPYUTECH";
        $mail->send();
        return true;
    } catch (Exception $e) {
        error_log('Verification email failed: ' . $mail->ErrorInfo);
        return false;
    }
}

// ---- Security questions (password reset fallback) ----

// Fixed question text shown to every user. Keeping these fixed (rather than
// user-authored) keeps the registration form simple for lower-digital-literacy
// users, and picks answers that are memorable but not easily guessed by
// someone outside the household.
function get_security_questions() {
    return [
        'q1' => "What is the name of the barangay or town where you grew up?",
        'q2' => "What was the name of your first school?",
    ];
}

// Normalizes an answer before hashing/comparing so formatting differences
// (case, extra spaces) don't cause false mismatches.
function normalize_security_answer($answer) {
    return strtolower(trim($answer));
}

function hash_security_answer($answer) {
    return password_hash(normalize_security_answer($answer), PASSWORD_DEFAULT);
}

function verify_security_answer($answer, $hash) {
    if (empty($hash)) {
        return false;
    }
    return password_verify(normalize_security_answer($answer), $hash);
}

// ---- Activity logging (System > Activity Logs) ----

// Records a single action to the activity_logs table for the admin
// Activity Logs page. Creates the table on first use since this project
// has no separate migration file — every other table is assumed to
// already exist, but this one ships only with the code that reads it.
//
// $action  - short label, e.g. "Logged in", "Suspended learner account"
// $details - optional longer context, e.g. which record was affected
function log_activity($conn, $action, $details = '') {
    static $table_ready = false;
    if (!$table_ready) {
        mysqli_query($conn, "CREATE TABLE IF NOT EXISTS activity_logs (
            log_id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NULL,
            full_name VARCHAR(150) NOT NULL,
            role VARCHAR(20) NULL,
            action VARCHAR(150) NOT NULL,
            details TEXT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX (user_id),
            INDEX (created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $table_ready = true;
    }

    start_session_once();
    $user_id   = $_SESSION['user_id'] ?? null;
    $full_name = $_SESSION['full_name'] ?? 'System';
    $role      = $_SESSION['user_role'] ?? null;

    $stmt = mysqli_prepare($conn,
        "INSERT INTO activity_logs (user_id, full_name, role, action, details) VALUES (?, ?, ?, ?, ?)"
    );
    mysqli_stmt_bind_param($stmt, "issss", $user_id, $full_name, $role, $action, $details);
    mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);
}
?>