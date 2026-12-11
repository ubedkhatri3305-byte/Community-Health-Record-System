<?php
require_once __DIR__ . '/api/_private/config.php';
ensure_logged_in();
ensure_role('patient');

$user = current_user($mysqli);

/* ================= LAB APPOINTMENTS ================= */
$stmt = $mysqli->prepare("
    SELECT la.*, h.name AS lab_name
    FROM lab_appointments la
    JOIN hospitals h ON la.lab_id = h.id
    WHERE la.patient_id = ?
    ORDER BY la.id DESC
");
$stmt->bind_param("i", $user['id']);
$stmt->execute();
$lab_appts = $stmt->get_result();
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>My Lab Appointments - CHR</title>
<meta name="theme-color" content="#3b99ae">
<link rel="manifest" href="manifest.json">
<link rel="icon" type="image/png" href="assets/images/logo.png">
<link rel="stylesheet" href="assets/css/styles.css">
<script src="assets/js/pwa-prompt.js" defer></script>
</head>
<body>

<div class="container">

<div class="topbar">
    <div class="brand">Lab Appointments</div>
    <div>
        <a href="lab_booking.php">ðŸ§ª Book Lab Test</a>
        <a href="dashboard_patient.php">â¬… Back to Dashboard</a>
        <a href="logout.php">Logout</a>
    </div>
</div>

<div class="card">
    <h3 class="header-title">ðŸ§ª Your Lab Appointments</h3>

    <?php if ($lab_appts->num_rows === 0): ?>
        <p style="color:var(--text-muted);font-size:14px;">No lab appointments yet.</p>
    <?php else: ?>
        <?php while ($l = $lab_appts->fetch_assoc()): ?>
        <div class="row" style="padding:12px;border-bottom:1px solid #e7f2f6;">
            <div>
                <b style="color:var(--primary-dark);"><?= htmlspecialchars($l['lab_name']) ?></b><br>
                <span style="font-size:13px;color:var(--text-secondary);">
                    <?= htmlspecialchars($l['test_name']) ?> &bull; ðŸ“… <?= htmlspecialchars($l['appointment_date']) ?>
                </span>
            </div>
            <div>
                <span class="badge badge-<?= htmlspecialchars($l['status']) ?>">
                    <?= ucfirst($l['status']) ?>
                </span>
            </div>
        </div>
        <?php endwhile; ?>
    <?php endif; ?>
</div>

</div>

</body>
</html>
