<?php
require_once '../includes/db_connect.php';
require_once '../includes/functions.php';
start_session_once();

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $first_name     = clean_input($_POST['first_name'] ?? '');
    $last_name      = clean_input($_POST['last_name'] ?? '');
    $username       = clean_input($_POST['username'] ?? '');
    $contact_method = ($_POST['contact_method'] ?? 'email') === 'phone' ? 'phone' : 'email';
    $contact_raw    = trim($_POST['contact'] ?? '');
    $password       = $_POST['password'] ?? '';
    $confirm        = $_POST['confirm_password'] ?? '';
    $community      = clean_input($_POST['community'] ?? '');
    $security_q1    = trim($_POST['security_q1'] ?? '');
    $security_q2    = trim($_POST['security_q2'] ?? '');

    // Basic validation
    if (empty($first_name) || empty($last_name) || empty($password)) {
        $errors[] = "All required fields must be filled out.";
    }

    if (empty($username)) {
        $errors[] = "Please choose a username.";
    } elseif (!preg_match('/^[a-zA-Z0-9_]{3,30}$/', $username)) {
        $errors[] = "Username must be 3-30 characters and can only contain letters, numbers, and underscores.";
    }

    // Learners can register with either an email address or a phone number.
    $email = null;
    $phone = null;
    if (empty($contact_raw)) {
        $errors[] = ($contact_method === 'phone')
            ? "Please enter your phone number."
            : "Please enter your email address.";
    } elseif ($contact_method === 'phone') {
        $phone = normalize_ph_phone($contact_raw);
        if ($phone === false) {
            $errors[] = "Please enter a valid PH mobile number (e.g. 09171234567).";
        }
    } else {
        if (!filter_var($contact_raw, FILTER_VALIDATE_EMAIL)) {
            $errors[] = "Please enter a valid email address.";
        } else {
            $email = strtolower($contact_raw);
        }
    }

    if (strlen($password) < 8) {
        $errors[] = "Password must be at least 8 characters long.";
    }
    if ($password !== $confirm) {
        $errors[] = "Passwords do not match.";
    }

    if (empty($security_q1) || empty($security_q2)) {
        $errors[] = "Please answer both security questions — they let you recover your account if you lose access to your email.";
    }

    // Check if username/phone already exists
    if (empty($errors)) {
        $stmt = mysqli_prepare($conn, "SELECT user_id FROM users WHERE username = ?");
        mysqli_stmt_bind_param($stmt, "s", $username);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_store_result($stmt);
        if (mysqli_stmt_num_rows($stmt) > 0) {
            $errors[] = "This username is already taken.";
        }
        mysqli_stmt_close($stmt);
    }

    if (empty($errors)) {
        if ($contact_method === 'phone') {
            $stmt = mysqli_prepare($conn, "SELECT user_id FROM users WHERE phone = ?");
            mysqli_stmt_bind_param($stmt, "s", $phone);
        } else {
            $stmt = mysqli_prepare($conn, "SELECT user_id FROM users WHERE email = ?");
            mysqli_stmt_bind_param($stmt, "s", $email);
        }
        mysqli_stmt_execute($stmt);
        mysqli_stmt_store_result($stmt);
        if (mysqli_stmt_num_rows($stmt) > 0) {
            $errors[] = ($contact_method === 'phone')
                ? "An account with this phone number already exists."
                : "An account with this email address already exists.";
        }
        mysqli_stmt_close($stmt);
    }

    // Insert new learner account — verification is no longer required for
    // login, so the account is active immediately. A real welcome/
    // verification email is still sent in the background when possible,
    // and the security question answers are stored for password-reset
    // recovery in case the learner loses access to that email.
    if (empty($errors)) {
        $hashed_password = password_hash($password, PASSWORD_DEFAULT);
        $role = 'learner'; // public registration is always a learner account
        $full_name = trim($first_name . ' ' . $last_name);
        $security_a1_hash = hash_security_answer($security_q1);
        $security_a2_hash = hash_security_answer($security_q2);

        $stmt = mysqli_prepare($conn,
            "INSERT INTO users (full_name, username, email, phone, password, role, community, is_verified, security_q1_answer, security_q2_answer)
             VALUES (?, ?, ?, ?, ?, ?, ?, 1, ?, ?)"
        );
        mysqli_stmt_bind_param($stmt, "sssssssss", $full_name, $username, $email, $phone, $hashed_password, $role, $community, $security_a1_hash, $security_a2_hash);

        if (mysqli_stmt_execute($stmt)) {
            mysqli_stmt_close($stmt);
            if (!empty($email)) {
                send_verification_email($email, $full_name);
            }
            redirect_to('login.php?registered=1');
        } else {
            $errors[] = "Registration failed. Please try again.";
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Create Account - KOMPYUTECH</title>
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
            padding: 4rem 4rem;
            display: flex;
            flex-direction: column;
            justify-content: center;
            overflow-y: auto;
        }

        .brand-header {
            display: flex;
            align-items: center;
            gap: 0.5rem;
            margin-bottom: 2.5rem;
            font-size: 1.5rem;
            font-weight: 700;
            letter-spacing: 1px;
            text-shadow: 0 2px 4px rgba(0,0,0,0.5);
        }

        .form-header h2 { font-size: 2.3rem; font-weight: 600; margin-bottom: 1.75rem; text-shadow: 0 2px 4px rgba(0,0,0,0.3); }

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

        .name-row { display: flex; gap: 1rem; }
        .name-row .input-group { flex: 1; }

        .input-group { margin-bottom: 1.25rem; }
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
            padding: 14px 24px;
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

        #confirmHint {
            display: none;
            font-size: 0.85rem;
            margin-top: 0.4rem;
            margin-left: 1.2rem;
            text-shadow: 0 1px 2px rgba(0,0,0,0.5);
        }
        #confirmHint.match { color: #86efac; }
        #confirmHint.mismatch { color: #fca5a5; }

        .method-toggle {
            display: flex;
            background: rgba(0, 0, 0, 0.25);
            border: 1px solid rgba(255, 255, 255, 0.2);
            border-radius: 50px;
            padding: 4px;
            margin-bottom: 1.25rem;
        }
        .method-toggle button {
            flex: 1;
            border: none;
            background: transparent;
            color: rgba(255, 255, 255, 0.7);
            font-family: inherit;
            font-size: 0.9rem;
            font-weight: 600;
            padding: 10px;
            border-radius: 50px;
            cursor: pointer;
            transition: background 0.2s, color 0.2s;
        }
        .method-toggle button.active {
            background: #ffffff;
            color: #0f172a;
        }

        .btn-primary {
            width: 100%;
            padding: 15px;
            background: #ffffff;
            color: #0f172a;
            border: none;
            border-radius: 50px;
            font-size: 1.1rem;
            font-weight: 700;
            cursor: pointer;
            margin-top: 0.75rem;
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
            .name-row { flex-direction: column; gap: 0; }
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
                <span class="small">Already have an account?</span>
                <span class="large">Log in <svg width="24" height="24" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"></path></svg></span>
            </a>
        </div>

        <div class="right-side">
            <div class="brand-header">
                <svg width="28" height="28" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.747 0 3.332.477 4.5 1.253v13C19.832 18.477 18.247 18 16.5 18c-1.746 0-3.332.477-4.5 1.253"></path></svg>
                KOMPYUTECH
            </div>

            <div class="form-header">
                <h2>Create an Account</h2>
            </div>

            <?php if (!empty($errors)): ?>
                <div class="alert-error">
                    <ul>
                        <?php foreach ($errors as $error): ?>
                            <li><?php echo $error; ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>

            <form id="registerForm" method="POST" action="register.php">
                <div class="name-row">
                    <div class="input-group">
                        <label for="firstNameInput">First Name</label>
                        <div class="input-wrapper">
                            <input type="text" name="first_name" id="firstNameInput" required>
                        </div>
                    </div>
                    <div class="input-group">
                        <label for="lastNameInput">Last Name</label>
                        <div class="input-wrapper">
                            <input type="text" name="last_name" id="lastNameInput" required>
                        </div>
                    </div>
                </div>

                <div class="input-group">
                    <label for="usernameInput">Username</label>
                    <div class="input-wrapper">
                        <input type="text" name="username" id="usernameInput" placeholder="Choose a username" pattern="[a-zA-Z0-9_]{3,30}" title="3-30 characters: letters, numbers, and underscores only" required>
                    </div>
                </div>

                <div class="input-group">
                    <div class="method-toggle">
                        <button type="button" id="toggleEmailBtn" class="active" onclick="setContactMethod('email')">Email</button>
                        <button type="button" id="togglePhoneBtn" onclick="setContactMethod('phone')">Phone</button>
                    </div>
                </div>

                <div class="input-group">
                    <label for="contactInput" id="contactLabel">Email Address</label>
                    <div class="input-wrapper">
                        <input type="email" name="contact" id="contactInput" placeholder="you@example.com" required>
                    </div>
                    <input type="hidden" name="contact_method" id="contactMethodInput" value="email">
                </div>

                <div class="input-group">
                    <label for="communityInput">Address</label>
                    <div class="input-wrapper">
                        <input type="text" name="community" id="communityInput">
                    </div>
                </div>

                <div class="input-group">
                    <label for="securityQ1Input">What is the name of the barangay or town where you grew up?</label>
                    <div class="input-wrapper">
                        <input type="text" name="security_q1" id="securityQ1Input" placeholder="Your answer" required>
                    </div>
                </div>

                <div class="input-group">
                    <label for="securityQ2Input">What was the name of your first school?</label>
                    <div class="input-wrapper">
                        <input type="text" name="security_q2" id="securityQ2Input" placeholder="Your answer" required>
                    </div>
                    <div style="font-size:0.8rem; opacity:0.8; margin-top:0.4rem; margin-left:1.2rem;">
                        These questions help you get back into your account if you ever lose access to your email.
                    </div>
                </div>

                <div class="input-group">
                    <label for="passwordInput">Password</label>
                    <div class="input-wrapper">
                        <input type="password" name="password" id="passwordInput" class="pass-has-toggle" placeholder="At least 8 characters" required minlength="8">
                        <button type="button" class="btn-toggle-pass" onclick="togglePassword('passwordInput', this)">SHOW</button>
                    </div>
                </div>

                <div class="input-group">
                    <label for="confirmPasswordInput">Confirm Password</label>
                    <div class="input-wrapper">
                        <input type="password" name="confirm_password" id="confirmPasswordInput" class="pass-has-toggle" placeholder="Re-enter password" required minlength="8">
                        <button type="button" class="btn-toggle-pass" onclick="togglePassword('confirmPasswordInput', this)">SHOW</button>
                    </div>
                    <div id="confirmHint"></div>
                </div>

                <button type="submit" class="btn-primary">Register</button>
            </form>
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

        function setContactMethod(method) {
            const input = document.getElementById('contactInput');
            const label = document.getElementById('contactLabel');
            const methodInput = document.getElementById('contactMethodInput');
            const emailBtn = document.getElementById('toggleEmailBtn');
            const phoneBtn = document.getElementById('togglePhoneBtn');

            methodInput.value = method;
            input.value = '';

            if (method === 'phone') {
                input.type = 'tel';
                input.placeholder = '09XXXXXXXXX';
                label.textContent = 'Phone Number';
                phoneBtn.classList.add('active');
                emailBtn.classList.remove('active');
            } else {
                input.type = 'email';
                input.placeholder = 'you@example.com';
                label.textContent = 'Email Address';
                emailBtn.classList.add('active');
                phoneBtn.classList.remove('active');
            }
        }
    </script>
</body>
</html>