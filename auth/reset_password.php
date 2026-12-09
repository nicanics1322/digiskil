<?php
require_once '../includes/db_connect.php';
require_once '../includes/functions.php';
start_session_once();

$errors = [];
$token = trim($_POST['token'] ?? $_GET['token'] ?? '');
$account = null;

if (empty($token)) {
    $errors[] = "Missing or invalid reset link.";
} else {
    $stmt = mysqli_prepare($conn, "SELECT user_id, reset_token_expires_at FROM users WHERE reset_token = ?");
    mysqli_stmt_bind_param($stmt, "s", $token);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    $account = $result ? mysqli_fetch_assoc($result) : null;
    mysqli_stmt_close($stmt);

    if (!$account) {
        $errors[] = "This reset link is invalid. It may have already been used.";
    } elseif (strtotime($account['reset_token_expires_at']) < time()) {
        $errors[] = "This reset link has expired. Please request a new one.";
        $account = null;
    }
}

$success = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $account) {
    $password = $_POST['password'] ?? '';
    $confirm  = $_POST['confirm_password'] ?? '';

    if (strlen($password) < 8) {
        $errors[] = "Password must be at least 8 characters long.";
    }
    if ($password !== $confirm) {
        $errors[] = "Passwords do not match.";
    }

    if (empty($errors)) {
        $hashed_password = password_hash($password, PASSWORD_DEFAULT);
        $stmt = mysqli_prepare($conn,
            "UPDATE users SET password = ?, reset_token = NULL, reset_token_expires_at = NULL WHERE user_id = ?"
        );
        mysqli_stmt_bind_param($stmt, "si", $hashed_password, $account['user_id']);
        if (mysqli_stmt_execute($stmt)) {
            $success = true;
        } else {
            $errors[] = "Something went wrong updating your password. Please try again.";
        }
        mysqli_stmt_close($stmt);
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reset Password - KOMPYUTECH</title>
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

        .main-container {
            display: flex;
            width: 100%;
            z-index: 2;
        }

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

        .btn-toggle-pass {
            position: absolute;
            right: 8px;
            top: 50%;
            transform: translateY(-50%);
            background: rgba(0, 0, 0, 0.4);
            border: 1px solid rgba(255, 255, 255, 0.3);
            color: #ffffff;
            cursor: pointer;
            font-size: 0.75rem;
            font-weight: 700;
            letter-spacing: 0.5px;
            padding: 7px 14px;
            border-radius: 20px;
            z-index: 5;
            transition: background 0.2s;
        }
        .btn-toggle-pass:hover { background: rgba(0, 0, 0, 0.6); }

        .pass-has-toggle { padding-right: 84px; }

        input[type="password"]::-ms-reveal,
        input[type="password"]::-ms-clear { display: none; }

        .input-wrapper input:-webkit-autofill,
        .input-wrapper input:-webkit-autofill:hover,
        .input-wrapper input:-webkit-autofill:focus {
            -webkit-text-fill-color: #ffffff;
            -webkit-box-shadow: 0 0 0px 1000px rgba(0, 0, 0, 0.35) inset;
            box-shadow: 0 0 0px 1000px rgba(0, 0, 0, 0.35) inset;
            caret-color: #ffffff;
            transition: background-color 9999s ease-in-out 0s;
        }

        #confirmHint {
            display: none;
            font-size: 0.85rem;
            margin-top: 0.4rem;
            margin-left: 1.2rem;
            text-shadow: 0 1px 2px rgba(0,0,0,0.5);
        }
        #confirmHint.match { color: #86efac; }
        #confirmHint.mismatch { color: #fca5a5; }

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
                <h2>Reset Password</h2>
                <?php if (!$success): ?>
                    <p>Choose a new password for your account.</p>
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

            <?php if ($success): ?>
                <div class="alert-success">
                    Your password has been reset. You can now log in with your new password.
                </div>
                <div class="form-footer">
                    <a href="login.php">Go to Log In</a>
                </div>
            <?php elseif ($account): ?>
                <form id="resetForm" method="POST" action="reset_password.php">
                    <input type="hidden" name="token" value="<?php echo htmlspecialchars($token); ?>">

                    <div class="input-group">
                        <label for="passwordInput">New Password</label>
                        <div class="input-wrapper">
                            <input type="password" name="password" id="passwordInput" class="pass-has-toggle" placeholder="At least 8 characters" required minlength="8">
                            <button type="button" class="btn-toggle-pass" onclick="togglePassword('passwordInput', this)">SHOW</button>
                        </div>
                    </div>

                    <div class="input-group">
                        <label for="confirmPasswordInput">Confirm New Password</label>
                        <div class="input-wrapper">
                            <input type="password" name="confirm_password" id="confirmPasswordInput" class="pass-has-toggle" placeholder="Re-enter password" required minlength="8">
                            <button type="button" class="btn-toggle-pass" onclick="togglePassword('confirmPasswordInput', this)">SHOW</button>
                        </div>
                        <div id="confirmHint"></div>
                    </div>

                    <button type="submit" class="btn-primary">Reset Password</button>
                </form>
            <?php else: ?>
                <div class="form-footer">
                    <a href="forgot_password.php">Request a new reset link</a>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <script>
        function togglePassword(inputId, btn) {
            const input = document.getElementById(inputId);
            if (input.type === 'password') {
                input.type = 'text';
                btn.textContent = 'HIDE';
            } else {
                input.type = 'password';
                btn.textContent = 'SHOW';
            }
        }

        const pwd = document.getElementById('passwordInput');
        const confirmPwd = document.getElementById('confirmPasswordInput');
        const hint = document.getElementById('confirmHint');

        if (pwd && confirmPwd) {
            function checkMatch() {
                if (!confirmPwd.value) {
                    hint.style.display = 'none';
                    return;
                }
                hint.style.display = 'block';
                if (pwd.value === confirmPwd.value) {
                    hint.textContent = 'Passwords match.';
                    hint.className = 'match';
                } else {
                    hint.textContent = 'Passwords do not match.';
                    hint.className = 'mismatch';
                }
            }

            pwd.addEventListener('input', checkMatch);
            confirmPwd.addEventListener('input', checkMatch);
        }
    </script>
</body>
</html>