# DigiSkil / KOMPYUTECH LMS

DigiSkil is a PHP and MySQL learning management system for learners, facilitators, and administrators. It includes course management, competencies, lessons, assessments, learner progress, certificates, feedback, notifications, activity history, and approved offline course packages.

This repository is private because `database/digiskil_db.sql` contains application data, including user records and password hashes. Do not make this repository public or share the database export outside the authorized project team.

## Requirements

The project is designed for a local XAMPP installation on Windows.

Install the following:

- XAMPP with Apache, PHP, and MySQL/MariaDB
- A modern browser such as Chrome, Edge, or Firefox
- Git, if you want to clone the repository from GitHub
- Optional: a Google account and YouTube Data API v3 key for video metadata checks
- Optional: a Gmail account with an App Password for password-reset email delivery

The application does not include a Composer or npm project. No `composer install` or `npm install` command is required for the current source tree.

## Clone or download the project

### Clone with Git

Open Git Bash or PowerShell and run:

```bash
git clone https://github.com/nicanics1322/digiskil.git
```

Move or rename the cloned folder so it is located at:

```text
C:\xampp\htdocs\digiskil
```

### Download from GitHub

Open the repository on GitHub, choose **Code**, select **Download ZIP**, and extract the project to:

```text
C:\xampp\htdocs\digiskil
```

The web root should contain files such as `index.php`, `auth`, `admin`, `facilitator`, `learner`, `includes`, and `database`.

## Start XAMPP

1. Open the XAMPP Control Panel.
2. Start **Apache**.
3. Start **MySQL**.
4. Confirm that both services remain running.

If Apache cannot start, port 80 or 443 may already be in use. If MySQL cannot start, port 3306 may already be in use. Resolve the port conflict before continuing.

## Create the MySQL database

Open phpMyAdmin:

```text
http://localhost/phpmyadmin
```

Create a database named:

```text
digiskil_db
```

Use `utf8mb4` as the database character set and a compatible `utf8mb4_unicode_ci` or `utf8mb4_general_ci` collation when phpMyAdmin asks for one.

## Import the database export

1. In phpMyAdmin, select the `digiskil_db` database.
2. Open the **Import** tab.
3. Select `database/digiskil_db.sql` from this repository.
4. Keep the format set to SQL.
5. Start the import.
6. Wait for phpMyAdmin to show a successful import message.

The export contains the application tables and current project data. It may also contain existing users, course records, progress records, certificates, notifications, feedback, and activity logs. Import it only into the intended local database.

The repository also contains:

```text
database/migrations/20260929_offline_courses.sql
```

The main database export already includes the offline-course tables. If you are using a different database export, import this migration after the base schema, or allow the application to create the offline tables when the configured MySQL user has permission to create tables.

## Configure the database connection

Open:

```text
includes/db_connect.php
```

The default local configuration is:

```php
define('DB_HOST', '127.0.0.1');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_NAME', 'digiskil_db');
```

This works with the usual XAMPP configuration where the MySQL `root` account has no password. If you assigned a password to the MySQL account, update `DB_PASS` to match it. If you use another database name or host, update the corresponding constants.

Do not commit production database passwords, cloud credentials, or other secrets to GitHub. For a production deployment, move secrets into a protected configuration system instead of keeping them in source files.

## Optional email configuration

Password-reset email uses PHPMailer and Gmail SMTP configuration from:

```text
includes/mail_config.php
```

To enable real email delivery:

1. Enable two-step verification on the Gmail account.
2. Create a Gmail App Password.
3. Set `SMTP_USERNAME` to the sending Gmail address.
4. Set `SMTP_PASSWORD` to the Gmail App Password.
5. Keep port `587` and the STARTTLS configuration.

Do not use the normal Gmail account password. Do not commit a real App Password to GitHub. The application can still be used locally without configuring email, but password-reset email delivery will not be available.

## Optional YouTube API configuration

The application can check lesson videos and retrieve video metadata through YouTube Data API v3. The configuration file is:

```text
includes/youtube_config.php
```

To configure it:

1. Create or select a project in Google Cloud Console.
2. Enable **YouTube Data API v3**.
3. Create an API key.
4. Restrict the key to YouTube Data API v3 when possible.
5. Put the key in the local configuration file.

Leaving the key empty disables metadata checking. Lessons can still be saved and played, but the application will not verify YouTube video metadata. Never commit a real API key to a public repository.

## Open the application

After Apache and MySQL are running, open:

```text
http://localhost/digiskil/
```

The root `index.php` routes users to the appropriate login or application page. You can also open the login page directly:

```text
http://localhost/digiskil/auth/login.php
```

Use the accounts already present in the imported database, or create a new account through the registration page if registration is enabled for the imported data.

Do not publish or document real passwords in this README. If you need a clean development environment, create a new local administrator and learner account after importing the database, then change or disable the imported accounts.

## Main application areas

### Learner

Learners can use:

```text
http://localhost/digiskil/learner/dashboard.php
http://localhost/digiskil/learner/modules.php
http://localhost/digiskil/learner/progress.php
```

The learner area includes courses, lessons, competency progress, assessments, certificates, feedback, notifications, profile settings, and approved offline course access.

### Facilitator

Facilitators can use:

```text
http://localhost/digiskil/facilitator/dashboard.php
```

The facilitator area includes course creation, competencies, lessons, learning materials, practice questions, quizzes, enrollments, learner progress, assessment results, feedback, announcements, notifications, and course activity history.

### Administrator

Administrators can use:

```text
http://localhost/digiskil/admin/dashboard.php
```

The administrator area includes user management, courses, enrollments, assessments, reports, certificates, feedback, notifications, activity logs, offline course requests, and system-level course administration.

## Test the local installation

Run these checks after importing the database:

1. Open `http://localhost/digiskil/`.
2. Confirm the login page loads without a database connection error.
3. Sign in with a local account from the imported database.
4. Open the learner, facilitator, or administrator dashboard based on the account role.
5. Open a published course and verify that its competencies and lessons load.
6. Open a lesson and confirm that lesson content, videos, and Additional Materials load.
7. Complete a lesson and verify that progress is recorded.
8. Complete any required Quick Check questions and verify that the next lesson unlocks only when requirements are met.
9. Open the facilitator course activity page and confirm that activity records and filters load.
10. Test logout and sign in again.

For administrator or facilitator testing, also check course publishing, unpublishing, competency management, lesson management, assessment results, learner progress, and feedback workflows.

## Test offline learning

Offline learning requires an approved offline-course request.

1. Sign in as a learner.
2. Enroll in a published course if necessary.
3. Request offline access from **My Courses**.
4. Sign in as an administrator and approve the request from **Offline Course Requests**.
5. Return to the learner account.
6. Save the approved course for offline use.
7. Open the saved course through the offline-course link.
8. Confirm that lessons, saved materials, videos, practice questions, and progress behavior work as expected.
9. Reconnect to the internet and synchronize saved work.

The browser may require permission to store files locally. Do not clear site data while testing offline mode, because that can remove locally saved course packages and unsynchronized progress.

## Common problems

### “Local database connection failed”

Check that MySQL is running in XAMPP. Confirm that the database is named `digiskil_db` and that the values in `includes/db_connect.php` match the local MySQL account.

### “404 Not Found”

Confirm that the project folder is directly inside `C:\xampp\htdocs\digiskil`. The URL should match the folder name:

```text
http://localhost/digiskil/
```

If the folder is nested, such as `C:\xampp\htdocs\digiskil\digiskil`, move the inner project contents up one level or use the matching nested URL.

### Apache shows PHP source code instead of running it

Open the project through `http://localhost/`. Do not open PHP files with a `file:///` URL. Apache must process the PHP files.

### Images or uploaded materials do not load

Confirm that the `uploads` directory was copied, including its `courses` and `materials` subdirectories. Check that Apache can read the files and that the stored database paths match the copied files.

### Email does not send

Check `includes/mail_config.php`, use a Gmail App Password instead of the normal account password, and confirm that the PHP installation includes the PHPMailer files used by the project. Email is optional for local development.

### YouTube checks fail

Confirm that the YouTube Data API v3 is enabled, the API key is valid, and the key has not exceeded its quota. Leaving the key empty disables checks without preventing normal lesson playback.

### Changes are not visible

Clear the browser cache or use a private browser window. PHP changes are read on the next request, while JavaScript and CSS may be cached by the browser or service worker. Use a hard refresh such as `Ctrl+F5` and clear the service-worker cache if offline assets appear stale.

## Security notes

Treat the imported database as sensitive. It contains user information and authentication-related hashes. Do not use the imported production-like data on a public server without reviewing and anonymizing it.

Change or remove any imported accounts that should not exist in a development environment. Use separate development credentials for SMTP and YouTube API services. Rotate any credential that was ever committed to a repository, including a private repository, if it may have been exposed.

Do not expose phpMyAdmin, MySQL, or the XAMPP administration pages to the public internet. Use the project locally unless you have completed a separate production security review.

## Repository structure

```text
admin/                 Administrator pages
assets/                CSS, JavaScript, and images
auth/                  Login, registration, and password recovery
database/              Database export and migrations
facilitator/           Facilitator pages
includes/              Shared PHP functions and configuration
learner/               Learner pages
uploads/               Course images and learning materials
index.php              Application entry point
offline.html            Offline course player
manifest.webmanifest   Progressive web app metadata
offline-sw.js           Offline service worker
```

## Development workflow

Make changes in a local branch rather than directly on `main`:

```bash
git checkout -b feature/my-change
```

After testing locally:

```bash
git add .
git commit -m "Describe the change"
git push -u origin feature/my-change
```

Review the changes on GitHub before merging them into `main`. Keep database exports, credentials, and personal data out of public repositories.
