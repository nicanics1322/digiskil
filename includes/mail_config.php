<?php
// Gmail SMTP configuration for PHPMailer.
//
// Setup:
// 1. Enable 2-Step Verification on the Gmail account you'll send from.
// 2. Generate an App Password at https://myaccount.google.com/apppasswords
//    (choose "Mail" as the app). Google gives you a 16-character code.
// 3. Paste that Gmail address and app password below.
// Do NOT use your normal Gmail login password — it will not work with SMTP.

define('SMTP_HOST', 'smtp.gmail.com');
define('SMTP_USERNAME', 'yourapp@gmail.com');       // <-- change this
define('SMTP_PASSWORD', 'xxxxxxxxxxxxxxxx');        // <-- change this (16-char app password, no spaces)
define('SMTP_PORT', 587);
define('SMTP_FROM_NAME', 'KOMPYUTECH');