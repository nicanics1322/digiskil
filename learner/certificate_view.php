<?php
require_once '../includes/auth_check.php';
require_once '../includes/db_connect.php';
require_once '../includes/functions.php';
require_once '../includes/course_completion.php';

// Learners can only view their own certificates; facilitators/admins can
// look up any certificate by code (e.g. to verify one shown to them).
$code = trim($_GET['code'] ?? '');
if ($code === '') {
    redirect_to('certificates.php');
}

// New learner certificates are course-level. Keep the legacy skill lookup for
// staff verification/history, but do not allow learners to access those rows.
$cert      = null;
$cert_kind = null;

if (current_user_role() !== 'learner') {
    $skill_stmt = mysqli_prepare($conn,
    "SELECT c.certificate_code, c.issued_at, u.user_id, u.full_name,
            comp.title AS subject_title, m.title AS parent_title
     FROM certificates c
     JOIN users u ON c.learner_id = u.user_id
     JOIN competencies comp ON c.competency_id = comp.competency_id
     JOIN modules m ON comp.module_id = m.module_id
     WHERE c.certificate_code = ?"
    );
    mysqli_stmt_bind_param($skill_stmt, "s", $code);
    mysqli_stmt_execute($skill_stmt);
    $cert = mysqli_fetch_assoc(mysqli_stmt_get_result($skill_stmt));
    mysqli_stmt_close($skill_stmt);
}

if ($cert) {
    $cert_kind = 'skill';
} else {
    $course_stmt = mysqli_prepare($conn,
        "SELECT mc.certificate_code, mc.issued_at, mc.module_id, u.user_id, u.full_name,
                m.title AS subject_title,
                GROUP_CONCAT(DISTINCT NULLIF(c.description, '') ORDER BY c.display_order SEPARATOR ' · ') AS competency_summary
         FROM module_certificates mc
         JOIN users u ON mc.learner_id = u.user_id
         JOIN modules m ON mc.module_id = m.module_id
         LEFT JOIN competencies c ON c.module_id = m.module_id
         WHERE mc.certificate_code = ?
         GROUP BY mc.certificate_code, mc.issued_at, mc.module_id, u.user_id, u.full_name, m.title"
    );
    mysqli_stmt_bind_param($course_stmt, "s", $code);
    mysqli_stmt_execute($course_stmt);
    $cert = mysqli_fetch_assoc(mysqli_stmt_get_result($course_stmt));
    mysqli_stmt_close($course_stmt);
    if ($cert) {
        $cert_kind = 'course';
    }
}

if (!$cert) {
    redirect_to('certificates.php?notfound=1');
}

// A learner may only see their own certificate. Facilitators/admins may
// look up any certificate (e.g. to verify one a learner shows them).
if (current_user_role() === 'learner' && (int) $cert['user_id'] !== (int) $_SESSION['user_id']) {
    redirect_to('certificates.php');
}

if ($cert_kind === 'skill' && current_user_role() === 'learner') {
    redirect_to('certificates.php?notfound=1');
}
if ($cert_kind === 'course' && !learner_course_is_complete($conn, (int) $cert['user_id'], (int) $cert['module_id'])) {
    redirect_to('certificates.php?notready=1');
}

$issued_date = date('F j, Y', strtotime($cert['issued_at']));

// Public verification link encoded in the QR code and printed on the certificate.
$is_https   = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
           || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
$app_base   = rtrim(str_replace('\\', '/', dirname(dirname($_SERVER['SCRIPT_NAME']))), '/');
$verify_url = ($is_https ? 'https' : 'http') . '://' . $_SERVER['HTTP_HOST'] . $app_base
            . '/verify.php?code=' . urlencode($cert['certificate_code']);
$verify_display = preg_replace('#^https?://#', '', strtok($verify_url, '?'));
$back_link = current_user_role() === 'learner' ? 'certificates.php' : '../facilitator/dashboard.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta name="theme-color" content="#1264a3">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-title" content="DigiSkil">
    <link rel="manifest" href="../manifest.webmanifest">
    <link rel="apple-touch-icon" href="../assets/img/digiskil-offline-icon-192.png">
    <link rel="stylesheet" href="../assets/css/pwa.css?v=<?php echo filemtime('../assets/css/pwa.css'); ?>">

    <meta charset="UTF-8">
    <title>Certificate - <?php echo htmlspecialchars($cert['subject_title']); ?></title>
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; font-family: 'Segoe UI', system-ui, -apple-system, sans-serif; }

        body {
            background: #f1f5f9;
            min-height: 100vh;
            padding: 32px 16px;
        }

        .cert-toolbar {
            max-width: 900px;
            margin: 0 auto 20px;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .cert-toolbar a {
            color: #0284c7;
            text-decoration: none;
            font-size: 14px;
            font-weight: 600;
        }

        .cert-toolbar button {
            background: #0284c7;
            color: #fff;
            border: none;
            padding: 10px 20px;
            border-radius: 6px;
            font-size: 14px;
            font-weight: 600;
            cursor: pointer;
        }

        .cert-toolbar button:hover { background: #0369a1; }

        .certificate {
            position: relative;
            max-width: 900px;
            margin: 0 auto;
            background: #ffffff;
            aspect-ratio: 1.414 / 1;
            overflow: hidden;
            box-shadow: 0 10px 40px rgba(15, 23, 42, 0.15);
            border: 1px solid #e2e8f0;
        }

        .cert-corner-tl {
            position: absolute;
            top: 0; left: 0;
            width: 0; height: 0;
            border-style: solid;
            border-width: 220px 220px 0 0;
            border-color: #0f172a transparent transparent transparent;
        }

        .cert-corner-tl::after {
            content: "";
            position: absolute;
            top: 0; left: 0;
            width: 0; height: 0;
            border-style: solid;
            border-width: 160px 160px 0 0;
            border-color: #0284c7 transparent transparent transparent;
        }

        .cert-corner-br {
            position: absolute;
            bottom: 0; right: 0;
            width: 0; height: 0;
            border-style: solid;
            border-width: 0 0 220px 220px;
            border-color: transparent transparent #0f172a transparent;
        }

        .cert-corner-br::after {
            content: "";
            position: absolute;
            bottom: 0; right: 0;
            width: 0; height: 0;
            border-style: solid;
            border-width: 0 0 160px 160px;
            border-color: transparent transparent #38bdf8 transparent;
        }

        .cert-body {
            position: relative;
            z-index: 1;
            height: 100%;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            text-align: center;
            padding: 44px 90px 130px;
        }

        /* ---- Verification seal + QR ---- */
        .cert-seal {
            position: absolute;
            z-index: 2;
            right: 44px;
            bottom: 22px;
            width: 96px;
            height: auto;
            filter: drop-shadow(0 3px 4px rgba(15, 23, 42, 0.25));
        }

        .cert-verify {
            position: absolute;
            z-index: 2;
            left: 48px;
            bottom: 32px;
            width: 325px;
            display: flex;
            align-items: center;
            gap: 12px;
            text-align: left;
        }

        .cert-qr {
            flex: 0 0 86px;
            width: 86px;
            height: 86px;
            padding: 5px;
            background: #fff;
            border: 1px solid #cbd5e1;
            border-radius: 6px;
        }

        .cert-qr svg { width: 100%; height: 100%; display: block; }

        .cert-verify-text { font-size: 10.5px; color: #64748b; line-height: 1.45; }
        .cert-verify-text b { display: block; font-size: 11.5px; color: #0f172a; letter-spacing: 1px; }
        .cert-verify-text .cert-verify-url { color: #0284c7; white-space: nowrap; }
        .cert-verify-text .cert-verify-id { color: #1e293b; font-weight: 700; letter-spacing: .5px; }

        .cert-eyebrow {
            font-size: 13px;
            letter-spacing: 3px;
            color: #64748b;
            font-weight: 600;
            margin-bottom: 18px;
        }

        .cert-title {
            font-size: 46px;
            font-weight: 800;
            color: #0f172a;
            letter-spacing: 1px;
            margin-bottom: 18px;
        }

        .cert-line {
            font-size: 15px;
            color: #475569;
            margin-bottom: 6px;
        }

        .cert-name {
            font-size: 34px;
            font-weight: 700;
            color: #0284c7;
            padding: 6px 0 10px;
            margin: 6px 0 14px;
            border-bottom: 2px solid #e0f2fe;
            display: inline-block;
            min-width: 60%;
        }

        .cert-course {
            font-size: 21px;
            font-weight: 700;
            color: #0f172a;
            margin: 10px 0 26px;
        }

        .cert-meta {
            display: flex;
            font-size: 13px;
            color: #64748b;
            margin-top: 10px;
        }

        .cert-meta div:first-child { margin-right: 40px; }

        .cert-meta strong { color: #1e293b; }

        .certificate { -webkit-print-color-adjust: exact; print-color-adjust: exact; }

        @media print {
            body { background: #fff; padding: 0; }
            .cert-toolbar { display: none; }
            .certificate { box-shadow: none; border: none; max-width: 100%; }
            @page { size: landscape; margin: 0; }
        }
    </style>
</head>
<body>

    <div class="cert-toolbar">
        <a href="<?php echo $back_link; ?>">&larr; Back</a>
        <button onclick="window.print()">Print / Save as PDF</button>
    </div>

    <div class="certificate">
        <div class="cert-corner-tl"></div>
        <div class="cert-corner-br"></div>
        <div class="cert-body">
            <div class="cert-eyebrow">KOMPYUTECH &middot; DIGITAL SKILLS TRAINING</div>
            <div class="cert-title">CERTIFICATE OF COMPETENCY</div>

            <div class="cert-line">This certifies that</div>
            <div class="cert-name"><?php echo htmlspecialchars($cert['full_name']); ?></div>

            <div class="cert-line">
                has successfully completed the course
            </div>
            <div class="cert-course"><?php echo htmlspecialchars($cert['subject_title']); ?></div>

            <?php if ($cert_kind === 'course' && !empty($cert['competency_summary'])): ?>
                <div class="cert-line" style="margin-top:-16px; margin-bottom:22px;">
                    and demonstrated competency in <strong><?php echo htmlspecialchars($cert['competency_summary']); ?></strong>
                </div>
            <?php endif; ?>

            <div class="cert-meta">
                <div>Issued on <strong><?php echo $issued_date; ?></strong></div>
                <div>Certificate ID: <strong><?php echo htmlspecialchars($cert['certificate_code']); ?></strong></div>
            </div>
        </div>

        <?php
        // Scalloped (starburst) edge for the seal, generated once.
        $seal_pts = [];
        for ($i = 0; $i < 48; $i++) {
            $r = ($i % 2 === 0) ? 58 : 54.5;
            $a = M_PI * 2 * $i / 48;
            $seal_pts[] = round(60 + $r * sin($a), 2) . ',' . round(60 - $r * cos($a), 2);
        }
        ?>
        <!-- Verification seal -->
        <svg class="cert-seal" viewBox="0 0 120 150" role="img" aria-label="Official verified seal">
            <defs>
                <linearGradient id="sealGold" x1="0" y1="0" x2="1" y2="1">
                    <stop offset="0" stop-color="#f8e08e"/>
                    <stop offset=".5" stop-color="#d4a62a"/>
                    <stop offset="1" stop-color="#a97c10"/>
                </linearGradient>
                <path id="sealArc" d="M60,60 m-37,0 a37,37 0 1,1 74,0 a37,37 0 1,1 -74,0"/>
            </defs>
            <!-- ribbon tails -->
            <polygon points="34,96 54,96 46,146 38,134 26,140" fill="#0284c7"/>
            <polygon points="66,96 86,96 94,140 82,134 74,146" fill="#38bdf8"/>
            <!-- badge -->
            <polygon points="<?php echo implode(' ', $seal_pts); ?>" fill="url(#sealGold)"/>
            <circle cx="60" cy="60" r="50" fill="none" stroke="#fff6cf" stroke-width="1" opacity=".9"/>
            <circle cx="60" cy="60" r="46" fill="#0f172a"/>
            <circle cx="60" cy="60" r="44" fill="none" stroke="url(#sealGold)" stroke-width="1"/>
            <text font-size="7.4" font-weight="700" fill="#f8e08e" letter-spacing="1.1" font-family="Segoe UI, Arial, sans-serif">
                <textPath href="#sealArc" startOffset="0" textLength="226" lengthAdjust="spacing">KOMPYUTECH &#8226; VERIFIED CERTIFICATE &#8226; </textPath>
            </text>
            <circle cx="60" cy="60" r="27" fill="#0284c7"/>
            <circle cx="60" cy="60" r="27" fill="none" stroke="url(#sealGold)" stroke-width="1.5"/>
            <path d="M47 61 l9 9 l18 -19" fill="none" stroke="#fff" stroke-width="5" stroke-linecap="round" stroke-linejoin="round"/>
        </svg>

        <!-- QR code + verification details -->
        <div class="cert-verify">
            <div class="cert-qr" id="certQr" aria-label="QR code to verify this certificate"></div>
            <div class="cert-verify-text">
                <b>SCAN TO VERIFY</b>
                Check authenticity at<br>
                <span class="cert-verify-url"><?php echo htmlspecialchars($verify_display); ?></span><br>
                ID: <span class="cert-verify-id"><?php echo htmlspecialchars($cert['certificate_code']); ?></span>
            </div>
        </div>
    </div>

    <script src="../assets/js/qrcode.js"></script>
    <script>
        (function () {
            try {
                var qr = qrcode(0, 'M');
                qr.addData(<?php echo json_encode($verify_url); ?>);
                qr.make();
                document.getElementById('certQr').innerHTML = qr.createSvgTag({ cellSize: 4, margin: 0, scalable: true });
            } catch (e) { /* the printed URL and ID still work without the QR */ }
        })();
    </script>

</body>
</html>