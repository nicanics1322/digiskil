<?php
require_once '../includes/db_connect.php';
require_once '../includes/functions.php';
start_session_once();

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';

    if (!empty($username) && !empty($password)) {
        $stmt = $conn->prepare("SELECT user_id, full_name, username, password, role, is_verified, account_status FROM users WHERE username = ?");
        if ($stmt) {
            $stmt->bind_param("s", $username);
            $stmt->execute();
            $result = $stmt->get_result();

            if ($user = $result->fetch_assoc()) {
                if (password_verify($password, $user['password'])) {
                  if (($user['account_status'] ?? 'active') === 'suspended') {
                    $error = "This account has been suspended. Please contact the administrator.";
                  } else {
                    $_SESSION['user_id'] = $user['user_id'];
                    $_SESSION['full_name'] = $user['full_name'];
                    $_SESSION['user_role'] = $user['role'];

                    log_activity($conn, 'Logged in');

                    switch ($user['role']) {
                        case 'admin':
                            header("Location: ../admin/dashboard.php");
                            break;
                        case 'facilitator':
                            header("Location: ../facilitator/dashboard.php");
                            break;
                        default:
                            header("Location: ../learner/dashboard.php");
                            break;
                    }
                    exit;
                  }
                } else {
                    $error = "Invalid username/password";
                }
            } else {
                $error = "Invalid username/password";
            }
            $stmt->close();
        } else {
            $error = "Database query execution error.";
        }
    } else {
        $error = "Please fill in all required fields.";
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sign In - KOMPYUTECH</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; font-family: 'Inter', sans-serif; }
        
        body {
            min-height: 100vh;
            display: flex;
            background: url('https://images.unsplash.com/photo-1522071820081-009f0129c71c?q=80&w=2070') center/cover no-repeat;
            color: #ffffff;
            transition: opacity 0.2s;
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

        .form-header h2 { font-size: 2.5rem; font-weight: 600; margin-bottom: 2rem; text-shadow: 0 2px 4px rgba(0,0,0,0.3); }

        .alert-error {
            background: rgba(239, 68, 68, 0.3);
            border: 1px solid rgba(239, 68, 68, 0.5);
            color: #fca5a5;
            padding: 12px 20px;
            border-radius: 50px;
            margin-bottom: 20px;
            font-size: 0.9rem;
            text-align: center;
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

        #passwordInput { padding-right: 84px; }

        /* Hide native browser reveal/clear icons so they don't clash with our own toggle */
        input[type="password"]::-ms-reveal,
        input[type="password"]::-ms-clear { display: none; }

        /* Neutralize the browser's autofill highlight so it matches our own field styling */
        .input-wrapper input:-webkit-autofill,
        .input-wrapper input:-webkit-autofill:hover,
        .input-wrapper input:-webkit-autofill:focus {
            -webkit-text-fill-color: #ffffff;
            -webkit-box-shadow: 0 0 0px 1000px rgba(0, 0, 0, 0.35) inset;
            box-shadow: 0 0 0px 1000px rgba(0, 0, 0, 0.35) inset;
            caret-color: #ffffff;
            transition: background-color 9999s ease-in-out 0s;
        }

        /* Password Hint Styling */
        #pwd-hint {
            display: none;
            font-size: 0.85rem;
            color: rgba(255, 255, 255, 0.8);
            margin-top: 0.5rem;
            margin-left: 1.2rem;
            text-shadow: 0 1px 2px rgba(0,0,0,0.5);
            animation: fadeIn 0.2s ease-in-out;
        }
        @keyframes fadeIn {
            from { opacity: 0; transform: translateY(-3px); }
            to { opacity: 1; transform: translateY(0); }
        }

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
            margin-top: 1rem;
            transition: background 0.3s, transform 0.1s;
        }
        .btn-primary:hover { background: #f1f5f9; }
        .btn-primary:active { transform: scale(0.98); }
        .btn-primary:disabled { opacity: 0.7; cursor: not-allowed; }

        .form-options {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-top: 1.5rem;
            font-size: 0.9rem;
            padding: 0 1rem;
            text-shadow: 0 1px 2px rgba(0,0,0,0.5);
        }
        .form-options label { display: flex; align-items: center; gap: 8px; cursor: pointer; opacity: 0.9; }
        .form-options a { color: #ffffff; text-decoration: none; opacity: 0.9; }
        .form-options a:hover { opacity: 1; text-decoration: underline; }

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

            <a href="register.php" class="signup-widget">
                <span class="small">Don't have an account?</span>
                <span class="large">Sign up <svg width="24" height="24" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"></path></svg></span>
            </a>
        </div>

        <div class="right-side">
            <div class="brand-header">
                <svg width="28" height="28" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.747 0 3.332.477 4.5 1.253v13C19.832 18.477 18.247 18 16.5 18c-1.746 0-3.332.477-4.5 1.253"></path></svg>
                KOMPYUTECH
            </div>

            <div class="form-header">
                <h2>Sign In</h2>
            </div>

            <?php if (!empty($_GET['registered'])): ?>
                <div class="alert-error" style="background: rgba(34, 197, 94, 0.25); border-color: rgba(34, 197, 94, 0.5); color: #bbf7d0;">
                    Account created. You can log in now.
                </div>
            <?php endif; ?>

            <div id="messageArea" class="alert-error" style="display: <?php echo !empty($error) ? 'block' : 'none'; ?>;">
                <?php echo $error; ?>
            </div>

            <form id="loginForm" action="login.php" method="POST">
                <div class="input-group">
                    <label for="usernameInput">Username</label>
                    <div class="input-wrapper">
                        <input type="text" name="username" id="usernameInput" placeholder="Username" required>
                    </div>
                </div>

                <div class="input-group">
                    <label for="passwordInput">Password</label>
                    <div class="input-wrapper">
                        <input type="password" id="passwordInput" name="password" placeholder="••••••••" 
                               onfocus="document.getElementById('pwd-hint').style.display='block';" 
                               onblur="document.getElementById('pwd-hint').style.display='none';" 
                               required>
                        <button type="button" class="btn-toggle-pass" onclick="togglePassword()">SHOW</button>
                    </div>
                </div>

                <button type="submit" id="submitBtn" class="btn-primary">
                    <span class="btn-text">Log In</span>
                </button>

                <div class="form-options">
                    <label>
                        <input type="checkbox" name="remember">
                        Remember me
                    </label>
                    <a href="forgot_password.php">Forgot Password?</a> &middot; <a href="../verify.php">Verify a certificate</a>
                </div>
            </form>
        </div>
    </div>

    <script>
        function togglePassword() {
            const passInput = document.getElementById('passwordInput');
            const toggleBtn = document.querySelector('.btn-toggle-pass');
            if (passInput.type === 'password') {
                passInput.type = 'text';
                toggleBtn.textContent = 'HIDE';
            } else {
                passInput.type = 'password';
                toggleBtn.textContent = 'SHOW';
            }
        }

        document.getElementById('loginForm').addEventListener('submit', () => {
            const submitButton = document.getElementById('submitBtn');

            submitButton.disabled = true;
            submitButton.querySelector('.btn-text').textContent = 'Authenticating...';

            document.body.style.pointerEvents = 'none';
            document.body.style.opacity = '0.85';
            document.body.style.cursor = 'wait';

            // Let the browser submit the form normally — no need to intercept it.
        });
    </script>
</body>
</html>