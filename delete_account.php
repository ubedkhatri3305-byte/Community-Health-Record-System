<?php
require_once __DIR__ . '/_config.php';
require_once __DIR__ . '/_dpdp_helper.php';
ensure_logged_in();

$uid  = (int)($_SESSION['user_id'] ?? 0);
$role = (string)($_SESSION['role'] ?? 'patient');
$user = current_user($mysqli);
$userName = $user['name'] ?? ($_SESSION['name'] ?? 'User');

$dashboardUrl = ($role === 'doctor') ? 'dashboard_doctor.php'
    : (($role === 'hospital') ? 'hospital_dashboard.php'
    : (($role === 'laboratory') ? 'laboratory_dashboard.php'
    : (($role === 'admin') ? 'dashboard_admin.php'
    : 'dashboard_patient.php')));

$err = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    chr_verify_csrf();
    $confirmWord = strtoupper(trim($_POST['confirm_delete'] ?? ''));
    $ack = !empty($_POST['ack_permanent']);

    if ($confirmWord !== 'DELETE' || !$ack) {
        $err = 'Please check the confirmation box and type DELETE to permanently delete your account.';
    } else {
        $mysqli->begin_transaction();
        try {
            if ($role === 'patient') {
                $queries = [
                    "DELETE FROM records WHERE user_id = ?",
                    "DELETE FROM appointments WHERE patient_id = ?",
                    "DELETE FROM lab_appointments WHERE patient_id = ?",
                    "DELETE FROM lab_reports WHERE patient_id = ?",
                    "DELETE FROM prescriptions WHERE patient_id = ?",
                    "DELETE FROM notifications WHERE user_id = ?",
                    "DELETE FROM user_locations WHERE user_id = ?",
                    "DELETE FROM dpdp_grievances WHERE user_id = ?",
                ];
                foreach ($queries as $sql) {
                    $s = @$mysqli->prepare($sql);
                    if ($s) {
                        $s->bind_param("i", $uid);
                        $s->execute();
                    }
                }
                $del = $mysqli->prepare("DELETE FROM users WHERE id = ?");
                $del->bind_param("i", $uid);
                $del->execute();
            } elseif ($role === 'doctor') {
                $queries = [
                    "DELETE FROM appointments WHERE doctor_id = ?",
                    "DELETE FROM doctor_leaves WHERE doctor_id = ?",
                    "DELETE FROM doctor_profiles WHERE doctor_id = ?",
                    "DELETE FROM doctor_running_tokens WHERE doctor_id = ?",
                    "DELETE FROM prescriptions WHERE doctor_id = ?",
                    "DELETE FROM notifications WHERE user_id = ?",
                    "DELETE FROM user_locations WHERE user_id = ?",
                    "DELETE FROM dpdp_grievances WHERE user_id = ?",
                ];
                foreach ($queries as $sql) {
                    $s = @$mysqli->prepare($sql);
                    if ($s) {
                        $s->bind_param("i", $uid);
                        $s->execute();
                    }
                }
                $del = $mysqli->prepare("DELETE FROM users WHERE id = ?");
                $del->bind_param("i", $uid);
                $del->execute();
            } elseif ($role === 'hospital') {
                // Unlink affiliated doctors from this hospital
                $unlink = @$mysqli->prepare("UPDATE users SET hospital_id = NULL WHERE hospital_id = ?");
                if ($unlink) {
                    $unlink->bind_param("i", $uid);
                    $unlink->execute();
                }
                $queries = [
                    "DELETE FROM lab_appointments WHERE lab_id = ?",
                    "DELETE FROM lab_reports WHERE lab_id = ?",
                    "DELETE FROM notifications WHERE user_id = ?",
                    "DELETE FROM dpdp_grievances WHERE user_id = ?",
                ];
                foreach ($queries as $sql) {
                    $s = @$mysqli->prepare($sql);
                    if ($s) {
                        $s->bind_param("i", $uid);
                        $s->execute();
                    }
                }
                $del = $mysqli->prepare("DELETE FROM hospitals WHERE id = ?");
                $del->bind_param("i", $uid);
                $del->execute();
            } elseif ($role === 'laboratory') {
                $queries = [
                    "DELETE FROM lab_appointments WHERE lab_id = ?",
                    "DELETE FROM lab_reports WHERE lab_id = ?",
                    "DELETE FROM notifications WHERE user_id = ?",
                    "DELETE FROM dpdp_grievances WHERE user_id = ?",
                ];
                foreach ($queries as $sql) {
                    $s = @$mysqli->prepare($sql);
                    if ($s) {
                        $s->bind_param("i", $uid);
                        $s->execute();
                    }
                }
                $del = $mysqli->prepare("DELETE FROM hospitals WHERE id = ?");
                $del->bind_param("i", $uid);
                $del->execute();
            } else {
                // Admin or other role in users table
                $s = @$mysqli->prepare("DELETE FROM notifications WHERE user_id = ?");
                if ($s) {
                    $s->bind_param("i", $uid);
                    $s->execute();
                }
                $del = $mysqli->prepare("DELETE FROM users WHERE id = ?");
                $del->bind_param("i", $uid);
                $del->execute();
            }

            $mysqli->commit();

            $_SESSION = [];
            if (session_status() === PHP_SESSION_ACTIVE) {
                @session_unset();
                @session_destroy();
            }
            @setcookie('chr_sess', '', ['expires' => time() - 3600, 'path' => '/', 'secure' => chr_is_https(), 'httponly' => true, 'samesite' => 'Lax']);
            @setcookie(session_name(), '', ['expires' => time() - 3600, 'path' => '/']);

            header("Location: index.php?msg=" . urlencode("Account and all associated data permanently deleted."));
            exit;
        } catch (Throwable $e) {
            $mysqli->rollback();
            error_log("Delete account error uid=$uid role=$role: " . $e->getMessage());
            $err = "Unable to delete account right now. Please try again.";
        }
    }
}
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Delete Account - Community Health Record System</title>
  <link rel="icon" type="image/png" href="assets/images/logo.png">
  <link rel="stylesheet" href="assets/css/styles.css">
</head>
<body>
<div class="center" style="min-height:100vh;padding:24px 14px;">
  <div class="card form" style="max-width:480px;border-top:4px solid #dc2626;">
    <h2 style="color:#991b1b;margin-bottom:6px;">🗑️ Delete Account</h2>
    <p style="text-align:center;color:var(--text-secondary);font-size:13.5px;margin-bottom:18px;">
      Signed in as <strong><?= htmlspecialchars($userName) ?></strong> (<?= htmlspecialchars(ucfirst($role)) ?>)
    </p>

    <?php if ($err): ?>
      <div class="msg error" style="margin-bottom:14px;">❌ <?= htmlspecialchars($err) ?></div>
    <?php endif; ?>

    <div style="background:#fef2f2;border:1px solid #fecaca;border-radius:10px;padding:12px 14px;font-size:13px;color:#7f1d1d;line-height:1.5;margin-bottom:16px;">
      <strong>Warning:</strong> Deleting your account will permanently erase your profile and all associated records from the database (appointments, reports, prescriptions, notifications, and DPDP grievances). This action cannot be undone.
    </div>

    <form method="post" onsubmit="return confirm('Are you sure you want to permanently delete your account and all data from the database?');">
      <?= chr_csrf_field() ?>
      <label style="display:flex;align-items:flex-start;gap:8px;font-size:13px;margin-bottom:12px;cursor:pointer;">
        <input type="checkbox" name="ack_permanent" value="1" required>
        <span>I understand that my account and database records will be permanently deleted.</span>
      </label>

      <label style="font-size:13px;font-weight:600;color:var(--text-secondary);display:block;margin-bottom:4px;">Type <code>DELETE</code> to confirm *</label>
      <input class="input" type="text" name="confirm_delete" placeholder="Type DELETE" required autocomplete="off">

      <button type="submit" class="btn btn-danger" style="width:100%;margin-top:6px;">Permanently Delete My Account</button>
    </form>

    <div style="margin-top:14px;text-align:center;">
      <a class="link" href="<?= htmlspecialchars($dashboardUrl) ?>">⬅ Back to Dashboard</a>
    </div>
  </div>
</div>
</body>
</html>
