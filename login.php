<?php
require_once __DIR__ . '/_config.php';
require_once __DIR__ . '/_auth_helper.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    chr_verify_csrf();

    $email    = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    $role     = $_POST['role'] ?? '';

    if (empty($email) || empty($password)) {
        header("Location: login.php?msg=" . urlencode("Please fill all fields"));
        exit;
    }

    $adminTry = chr_try_admin_login($mysqli, $email, $password);
    if ($adminTry !== null) {
        if ($adminTry['ok']) {
            chr_rotate_csrf();
            header("Location: dashboard_admin.php?lang_prompt=1");
            exit;
        }
        header("Location: login.php?msg=" . urlencode($adminTry['error']));
        exit;
    }

    if (empty($role)) {
        header("Location: login.php?msg=" . urlencode("Please fill all fields"));
        exit;
    }

    $authRes = chr_authenticate_login($mysqli, $email, $password, $role);
    if ($authRes['ok']) {
        chr_rotate_csrf();
        if ($role === 'hospital') {
            header("Location: hospital_dashboard.php?lang_prompt=1");
        } elseif ($role === 'laboratory') {
            header("Location: laboratory_dashboard.php?lang_prompt=1");
        } elseif ($role === 'doctor') {
            header("Location: dashboard_doctor.php?lang_prompt=1");
        } elseif ($role === 'admin') {
            header("Location: dashboard_admin.php?lang_prompt=1");
        } else {
            header("Location: dashboard_patient.php?lang_prompt=1");
        }
        exit;
    } else {
        header("Location: login.php?msg=" . urlencode($authRes['error']));
        exit;
    }
}

$msg = isset($_GET['msg']) ? urldecode($_GET['msg']) : '';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Login - Community Health Record System</title>
    <meta name="theme-color" content="#3b99ae">
    <link rel="manifest" href="manifest.json">
    <link rel="icon" type="image/png" href="assets/images/logo.png">
    <link rel="stylesheet" href="assets/css/styles.css">
    <script src="assets/js/pwa-prompt.js" defer></script>
</head>
<body>
<div class="center" style="min-height:100vh;padding:20px 0;">
    <div class="card form">
        <div class="logo">
            <img src="assets/images/logo.png" alt="Community Health Record System Logo">
        </div>
        <h2 style="margin-bottom:4px;">CHR Portal</h2>
        <p style="text-align:center;color:var(--text-muted);font-size:13px;margin-bottom:22px;">Community Health Record System</p>

        <?php if($msg): ?>
            <div class="msg error" style="margin-bottom:16px;">
                ❌ <?= htmlspecialchars($msg) ?>
            </div>
        <?php endif; ?>

        <form method="post">
            <?= chr_csrf_field() ?>
            <label style="font-size:13px;font-weight:600;color:var(--text-secondary);display:block;margin-bottom:5px;">Email Address</label>
            <input class="input" type="email" name="email" placeholder="name@example.com" required>
            
            <label style="font-size:13px;font-weight:600;color:var(--text-secondary);display:block;margin-bottom:5px;">Password</label>
            <input class="input" type="password" name="password" placeholder="••••••••" required>
            
            <label style="font-size:13px;font-weight:600;color:var(--text-secondary);display:block;margin-bottom:5px;">Account Role</label>
            <select class="input" name="role">
                <option value="">Select your role...</option>
                <option value="patient">👤 Patient</option>
                <option value="doctor">🩺 Doctor</option>
                <option value="hospital">🏥 Hospital</option>
                <option value="laboratory">🔬 Laboratory</option>
            </select>
            
            <button class="btn" type="submit" style="margin-top:8px;">Sign In to Portal</button>
        </form>

        <div style="border-top:1px solid var(--card-border);margin:20px 0 16px 0;"></div>

        <div style="display:flex;flex-direction:column;gap:8px;">
            <a class="link" href="register.php" style="margin-top:0;">👤 New Patient? Create Account &rarr;</a>
            <a class="link" href="hospital_add.php" style="margin-top:0;">🏥 Register Hospital or Laboratory &rarr;</a>
            <a class="link" href="register_doctor.php" style="margin-top:0;">🩺 Affiliated Doctor? Register &rarr;</a>
            <a class="link" href="privacy_dpdp.php" style="margin-top:0;">🛡️ Privacy Policy &rarr;</a>
        </div>
    </div>
</div>
</body>
</html>
