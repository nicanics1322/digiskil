<?php
require_once '../includes/db_connect.php';
require_once '../includes/functions.php';
start_session_once();

$errors = [];
$success = false;
$step = 'identify'; // identify -> answer -> set_password -> done
$account = null;
$questions = get_security_questions();

$action = $_POST['action'] ?? 'identify';

// ---- Step 1: identify the account ----
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $action === 'identify') {
    $identifier = trim($_POST['identifier'] ?? '');

    if (empty($identifier)) {
        $errors[] = "Please enter your username, email, or phone number.";
    } else {
        $stmt = mysqli_prepare($conn,
            "SELECT user_id, security_q1_answer, security_q2_answer FROM users WHERE username = ? OR email = ? OR phone = ?"
        );
        mysqli_stmt_bind_param($stmt, "sss", $identifier, $identifier, $identifier);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);
        $account = $result ? mysqli_fetch_assoc($result) : null;
        mysqli_stmt_close($stmt);

        if (!$account) {
            $errors[] = "No account found matching that username, email, or phone number.";
        } elseif (empty($account['security_q1_answer']) || empty($account['security_q2_answer'])) {
            $errors[] = "This account doesn't have security questions set up. Please use the email reset option instead.";
            $account = null;
        } else {
            $step = 'answer';
            // Clear any leftover verified flag from a previous attempt.
            unset($_SESSION['security_reset_verified_user_id']);
        }
    }
}

// ---- Step 2: verify both security question answers ----
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $action === 'verify_answers') {
    $user_id = (int) ($_POST['user_id'] ?? 0);
    $answer1 = $_POST['security_q1'] ?? '';
    $answer2 = $_POST['security_q2'] ?? '';

    $stmt = mysqli_prepare($conn, "SELECT user_id, security_q1_answer, security_q2_answer FROM users WHERE user_id = ?");
    mysqli_stmt_bind_param($stmt, "i", $user_id);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    $account = $result ? mysqli_fetch_assoc($result) : null;
    mysqli_stmt_close($stmt);

    if (!$account) {
        $errors[] = "Something went wrong. Please start again.";
        $step = 'identify';
    } else {
        $step = 'answer';

        if (!verify_security_answer($answer1, $account['security_q1_answer']) ||
            !verify_security_answer($answer2, $account['security_q2_answer'])) {
            $errors[] = "One or both answers don't match what we have on file.";
        } else {
            // Both answers correct — mark this user as verified for this
            // session, and only now advance to the password step.
            $_SESSION['security_reset_verified_user_id'] = $account['user_id'];
            $step = 'set_password';
        }
    }
}

// ---- Step 3: set the new password (only reachable if verified in session) ----
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $action === 'set_password') {
    $user_id = (int) ($_POST['user_id'] ?? 0);
    $verified_id = $_SESSION['security_reset_verified_user_id'] ?? null;

    if (!$verified_id || $verified_id !== $user_id) {
        // Someone tried to jump straight to this step without passing
        // the security questions — send them back to the start.
        $errors[] = "Your session expired or the security questions weren't verified. Please start again.";
        $step = 'identify';
    } else {
        $step = 'set_password';
        $new_password = $_POST['password'] ?? '';
        $confirm = $_POST['confirm_password'] ?? '';

        if (strlen($new_password) < 8) {
            $errors[] = "Password must be at least 8 characters long.";
        }
        if ($new_password !== $confirm) {
            $errors[] = "Passwords do not match.";
        }

        if (empty($errors)) {
            $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);
            $stmt = mysqli_prepare($conn, "UPDATE users SET password = ? WHERE user_id = ?");
            mysqli_stmt_bind_param($stmt, "si", $hashed_password, $verified_id);
            if (mysqli_stmt_execute($stmt)) {
                $success = true;
                $step = 'done';
                unset($_SESSION['security_reset_verified_user_id']);
            } else {
                $errors[] = "Something went wrong updating your password. Please try again.";
            }
            mysqli_stmt_close($stmt);
        } else {
            $account = ['user_id' => $user_id];
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Account Recovery - KOMPYUTECH</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; font-family: 'Inter', sans-serif; }

        body {
            min-height: 100vh;
            display: flex;
            background: url('https://images.unsplash.com/photo-1522071820081-009f0129c71c?q=80&w=2070') center/cover no-repeat;
            color: #ffffff;
            overflow-x: hidden;
        }

        .bg-overlay {
            position: absolute;
            top: 0; left: 0; right: 0; bottom: 0;
            background: rgba(15, 23, 42, 0.4);
            z-index: 1;
        }

        .main-container { display: flex; width: 100%; z-index: 2; }

        .left-side {
            flex: 1.2;
            padding: 5rem 4rem;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
        }

        .hero-text h1 {
            font-size: 4rem;
            font-weight: 700;
            line-height: 1.1;
            margin-bottom: 1.5rem;
            text-shadow: 0 4px 12px rgba(0,0,0,0.4);
        }

        .signup-widget {
            background: rgba(255, 255, 255, 0.15);
            backdrop-filter: blur(12px);
            border: 1px solid rgba(255, 255, 255, 0.2);
            padding: 1.5rem 2rem;
            border-radius: 24px;
            width: max-content;
            display: flex;
            flex-direction: column;
            text-decoration: none;
            color: #ffffff;
            transition: background 0.3s;
        }
        .signup-widget:hover { background: rgba(255, 255, 255, 0.25); }
        .signup-widget span.small { font-size: 0.9rem; opacity: 0.8; margin-bottom: 0.25rem; }
        .signup-widget span.large { font-size: 1.5rem; font-weight: 600; display: flex; align-items: center; gap: 0.5rem; }

        .right-side {
            flex: 1;
            background: rgba(25, 30, 45, 0.15);
            backdrop-filter: blur(10px);
            -webkit-backdrop-filter: blur(10px);
            border-left: 1px solid rgba(255, 255, 255, 0.1);
            padding: 5rem 4rem;
            display: flex;
            flex-direction: column;
            justify-content: center;
        }

        .brand-header {
            display: flex;
            align-items: center;
            gap: 0.5rem;
            margin-bottom: 3rem;
            font-size: 1.5rem;
            font-weight: 700;
            letter-spacing: 1px;
            text-shadow: 0 2px 4px rgba(0,0,0,0.5);
        }

        .form-header h2 { font-size: 2.5rem; font-weight: 600; margin-bottom: 0.75rem; text-shadow: 0 2px 4px rgba(0,0,0,0.3); }
        .form-header p { opacity: 0.85; margin-bottom: 2rem; font-size: 0.95rem; text-shadow: 0 1px 2px rgba(0,0,0,0.5); }

        .alert-error {
            background: rgba(239, 68, 68, 0.3);
            border: 1px solid rgba(239, 68, 68, 0.5);
            color: #fca5a5;
            padding: 12px 20px;
            border-radius: 20px;
            margin-bottom: 20px;
            font-size: 0.9rem;
        }
        .alert-error ul { list-style: none; }
        .alert-error li { padding: 2px 0; }

        .alert-success {
            background: rgba(34, 197, 94, 0.25);
            border: 1px solid rgba(34, 197, 94, 0.5);
            color: #bbf7d0;
            padding: 16px 20px;
            border-radius: 20px;
            margin-bottom: 20px;
            font-size: 0.9rem;
            line-height: 1.5;
        }

        .input-group { margin-bottom: 1.5rem; }
        .input-group label {
            display: block;
            font-size: 0.9rem;
            font-weight: 500;
            margin-bottom: 0.5rem;
            margin-left: 1rem;
            opacity: 0.9;
            text-shadow: 0 1px 2px rgba(0,0,0,0.5);
        }

        .input-wrapper { position: relative; }
        .input-wrapper input {
            width: 100%;
            padding: 16px 24px;
            background: rgba(0, 0, 0, 0.25);
            border: 1px solid rgba(255, 255, 255, 0.2);
            border-radius: 50px;
            font-size: 1rem;
            color: #ffffff;
            outline: none;
            transition: all 0.3s;
        }
        .input-wrapper input::placeholder { color: rgba(255, 255, 255, 0.6); }
        .input-wrapper input:focus { background: rgba(0, 0, 0, 0.4); border-color: rgba(255, 255, 255, 0.6); }

        .btn-primary {
            width: 100%;
            padding: 16px;
            background: #ffffff;
            color: #0f172a;
            border: none;
            border-radius: 50px;
            font-size: 1.1rem;
            font-weight: 700;
            cursor: pointer;
            margin-top: 0.5rem;
            transition: background 0.3s, transform 0.1s;
        }
        .btn-primary:hover { background: #f1f5f9; }
        .btn-primary:active { transform: scale(0.98); }

        .form-footer {
            margin-top: 1.5rem;
            font-size: 0.9rem;
            text-align: center;
            text-shadow: 0 1px 2px rgba(0,0,0,0.5);
        }
        .form-footer a { color: #ffffff; font-weight: 600; text-decoration: none; }
        .form-footer a:hover { text-decoration: underline; }

        @media (max-width: 968px) {
            .main-container { flex-direction: column; }
            .left-side, .right-side { padding: 3rem 2rem; }
            .right-side { border-left: none; border-top: 1px solid rgba(255, 255, 255, 0.1); }
            .hero-text h1 { font-size: 3rem; }
        }
    </style>
</head>
<body>

    <div class="bg-overlay"></div>

    <div class="main-container">
        <div class="left-side">
            <div style="height: 50px;"></div>
            <div class="hero-text">
                <h1>Empowering<br>communities<br>through digital skills</h1>
            </div>
            <a href="login.php" class="signup-widget">
                <span class="small">Remembered it after all?</span>
                <span class="large">Back to Log in <svg width="24" height="24" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"></path></svg></span>
            </a>
        </div>

        <div class="right-side">
            <div class="brand-header">
                <svg width="28" height="28" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.747 0 3.332.477 4.5 1.253v13C19.832 18.477 18.247 18 16.5 18c-1.746 0-3.332.477-4.5 1.253"></path></svg>
                KOMPYUTECH
            </div>

            <div class="form-header">
                <h2>Account Recovery</h2>
                <?php if ($step === 'identify'): ?>
                    <p>No access to your email? Answer your security questions instead.</p>
                <?php elseif ($step === 'answer'): ?>
                    <p>Answer both questions to continue.</p>
                <?php elseif ($step === 'set_password'): ?>
                    <p>Verified! Now choose a new password.</p>
                <?php endif; ?>
            </div>

            <?php if (!empty($errors)): ?>
                <div class="alert-error">
                    <ul>
                        <?php foreach ($errors as $error): ?>
                            <li><?php echo htmlspecialchars($error); ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>

            <?php if ($step === 'done' && $success): ?>
                <div class="alert-success">
                    Your password has been reset. You can now log in with your new password.
                </div>
                <div class="form-footer">
                    <a href="login.php">Go to Log In</a>
                </div>

            <?php elseif ($step === 'set_password' && !empty($account['user_id'])): ?>
                <form method="POST" action="security_reset.php">
                    <input type="hidden" name="action" value="set_password">
                    <input type="hidden" name="user_id" value="<?php echo (int) $account['user_id']; ?>">

                    <div class="input-group">
                        <label for="passwordInput">New Password</label>
                        <div class="input-wrapper">
                            <input type="password" name="password" id="passwordInput" placeholder="At least 8 characters" required minlength="8">
                        </div>
                    </div>

                    <div class="input-group">
                        <label for="confirmPasswordInput">Confirm New Password</label>
                        <div class="input-wrapper">
                            <input type="password" name="confirm_password" id="confirmPasswordInput" placeholder="Re-enter password" required minlength="8">
                        </div>
                    </div>

                    <button type="submit" class="btn-primary">Reset Password</button>
                </form>

            <?php elseif ($step === 'answer' && $account): ?>
                <form method="POST" action="security_reset.php">
                    <input type="hidden" name="action" value="verify_answers">
                    <input type="hidden" name="user_id" value="<?php echo (int) $account['user_id']; ?>">

                    <div class="input-group">
                        <label for="q1"><?php echo htmlspecialchars($questions['q1']); ?></label>
                        <div class="input-wrapper">
                            <input type="text" name="security_q1" id="q1" placeholder="Your answer" required>
                        </div>
                    </div>

                    <div class="input-group">
                        <label for="q2"><?php echo htmlspecialchars($questions['q2']); ?></label>
                        <div class="input-wrapper">
                            <input type="text" name="security_q2" id="q2" placeholder="Your answer" required>
                        </div>
                    </div>

                    <button type="submit" class="btn-primary">Verify Answers</button>
                </form>

            <?php else: ?>
                <form method="POST" action="security_reset.php">
                    <input type="hidden" name="action" value="identify">
                    <div class="input-group">
                        <label for="identifierInput">Username, Email, or Phone</label>
                        <div class="input-wrapper">
                            <input type="text" name="identifier" id="identifierInput" placeholder="Enter your username, email, or phone" required>
                        </div>
                    </div>
                    <button type="submit" class="btn-primary">Continue</button>
                </form>
            <?php endif; ?>

            <div class="form-footer">
                <a href="login.php">Back to Log In</a>
                &nbsp;&middot;&nbsp;
                <a href="forgot_password.php">Use email reset instead</a>
            </div>
        </div>
    </div>

</body>
</html>