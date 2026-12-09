<?php
require_once __DIR__ . '/includes/db_connect.php';
require_once __DIR__ . '/includes/functions.php';
start_session_once();

$code = strtoupper(trim($_GET['code'] ?? $_POST['code'] ?? ''));
$result = null;      // null = nothing searched yet
$throttled = false;

if ($code !== '') {
    $now = time();
    $_SESSION['verify_hits'] = array_filter($_SESSION['verify_hits'] ?? [], fn($t) => $t > $now - 60);
    if (count($_SESSION['verify_hits']) >= 15) {
        $throttled = true;
    } else {
        $_SESSION['verify_hits'][] = $now;
        if (preg_match('/^DGS-\d{4}-[A-F0-9]{6}$/', $code)) {
            $stmt = mysqli_prepare($conn,
                "SELECT 'skill' AS kind, u.full_name, comp.title AS subject, m.title AS course, c.issued_at
                   FROM certificates c
                   JOIN users u ON u.user_id = c.learner_id
                   JOIN competencies comp ON comp.competency_id = c.competency_id
                   JOIN modules m ON m.module_id = comp.module_id
                  WHERE c.certificate_code = ?
                 UNION ALL
                 SELECT 'course', u.full_name, m.title, NULL, mc.issued_at
                   FROM module_certificates mc
                   JOIN users u ON u.user_id = mc.learner_id
                   JOIN modules m ON m.module_id = mc.module_id
                  WHERE mc.certificate_code = ?");
            mysqli_stmt_bind_param($stmt, "ss", $code, $code);
            mysqli_stmt_execute($stmt);
            $result = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt)) ?: false;
            mysqli_stmt_close($stmt);
        } else {
            $result = false;
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Verify a Certificate - DigiSkil</title>
    <style>
        body{margin:0;font-family:system-ui,Segoe UI,Arial,sans-serif;background:#f1f5f9;color:#0f172a;}
        .wrap{max-width:560px;margin:48px auto;padding:0 16px;}
        .card{background:#fff;border-radius:12px;padding:28px;box-shadow:0 1px 4px rgba(0,0,0,.08);}
        h1{margin:0 0 6px;font-size:24px;color:#1264a3;} p.sub{margin:0 0 20px;color:#475569;}
        input[type=text]{width:100%;box-sizing:border-box;padding:12px;font-size:16px;border:1px solid #cbd5e1;border-radius:8px;letter-spacing:1px;text-transform:uppercase;}
        button{margin-top:12px;background:#1264a3;color:#fff;border:0;padding:12px 20px;font-size:15px;border-radius:8px;cursor:pointer;}
        .ok{margin-top:20px;border-left:5px solid #16a34a;background:#f0fdf4;padding:16px;border-radius:8px;}
        .bad{margin-top:20px;border-left:5px solid #dc2626;background:#fef2f2;padding:16px;border-radius:8px;}
        dl{margin:10px 0 0;} dt{font-size:12px;text-transform:uppercase;color:#64748b;margin-top:10px;} dd{margin:2px 0 0;font-size:17px;font-weight:600;}
        a{color:#1264a3;}
    </style>
</head>
<body>
<div class="wrap"><div class="card">
    <h1>Verify a Certificate</h1>
    <p class="sub">Enter the Certificate ID printed on a DigiSkil / KOMPYUTECH certificate.</p>
    <form method="GET" action="verify.php">
        <input type="text" name="code" placeholder="DGS-2026-A1B2C3" maxlength="20" required value="<?php echo htmlspecialchars($code); ?>">
        <button type="submit">Verify</button>
    </form>

    <?php if ($throttled): ?>
        <div class="bad">Too many lookups. Please wait a minute and try again.</div>
    <?php elseif ($result): ?>
        <div class="ok">
            <strong>&#10004; Valid certificate</strong>
            <dl>
                <dt>Awarded to</dt><dd><?php echo htmlspecialchars($result['full_name']); ?></dd>
                <dt><?php echo $result['kind'] === 'course' ? 'Course completed' : 'Skill mastered'; ?></dt><dd><?php echo htmlspecialchars($result['subject']); ?></dd>
                <?php if ($result['course']): ?><dt>Course</dt><dd><?php echo htmlspecialchars($result['course']); ?></dd><?php endif; ?>
                <dt>Issued</dt><dd><?php echo date('F j, Y', strtotime($result['issued_at'])); ?></dd>
                <dt>Certificate ID</dt><dd><?php echo htmlspecialchars($code); ?></dd>
            </dl>
        </div>
    <?php elseif ($result === false): ?>
        <div class="bad"><strong>&#10008; Not found.</strong> No certificate matches that ID. Check for typos, or it may have been revoked.</div>
    <?php endif; ?>
    <p style="margin:22px 0 0;font-size:13px;"><a href="auth/login.php">Back to login</a></p>
</div></div>
</body>
</html>