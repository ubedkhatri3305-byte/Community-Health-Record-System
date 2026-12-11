<?php
require_once __DIR__ . '/api/_private/config.php';
require_once 'token_helper.php';
ensure_logged_in();
ensure_role('patient');
ensure_token_schema($mysqli);

$user = current_user($mysqli);

/* ================= DELETE APPOINTMENT ================= */
if (isset($_GET['delete'])) {
    $id = (int)$_GET['delete'];

    $stmt = $mysqli->prepare("
        DELETE FROM appointments
        WHERE id=? AND patient_id=?
    ");
    $stmt->bind_param("ii", $id, $user['id']);
    $stmt->execute();

    header("Location: my_doctor_appointments.php");
    exit;
}

/* ================= DOCTOR APPOINTMENTS ================= */
$stmt = $mysqli->prepare("
    SELECT
        a.*,
        u.name AS doctor_name,
        h.name AS doctor_hospital,
        COALESCE(drt.running_token, 0) AS running_token
    FROM appointments a
    JOIN users u ON u.id = a.doctor_id
    JOIN hospitals h ON h.id = u.hospital_id
    LEFT JOIN doctor_running_tokens drt
        ON drt.doctor_id = a.doctor_id
       AND drt.token_date = COALESCE(a.rescheduled_date, a.appt_date)
    WHERE a.patient_id = ?
    ORDER BY
        CASE WHEN COALESCE(a.rescheduled_date, a.appt_date) = CURDATE() AND a.status = 'accepted' THEN 0 ELSE 1 END ASC,
        COALESCE(a.rescheduled_date, a.appt_date) DESC,
        a.id DESC
");
$stmt->bind_param("i", $user['id']);
$stmt->execute();
$appts = $stmt->get_result();
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>My Doctor Appointments - CHR</title>
<meta name="theme-color" content="#3b99ae">
<link rel="manifest" href="manifest.json">
<link rel="icon" type="image/png" href="assets/images/logo.png">
<link rel="stylesheet" href="assets/css/styles.css">
<script src="assets/js/pwa-prompt.js" defer></script>
</head>
<body>

<div class="container">

<div class="topbar">
    <div class="brand">Doctor Appointments</div>
    <div>
        <a href="appointments.php">ðŸ“… Book Appointment</a>
        <a href="dashboard_patient.php">â¬… Back to Dashboard</a>
        <a href="logout.php">Logout</a>
    </div>
</div>

<div class="card">
    <h3 class="header-title">ðŸ©º Your Doctor Appointments &amp; Live Token</h3>

    <?php if ($appts->num_rows === 0): ?>
        <p style="color:var(--text-muted);font-size:14px;">No doctor appointments yet.</p>
    <?php else: ?>
        <?php while ($a = $appts->fetch_assoc()):
            $isRescheduled = !empty($a['rescheduled_date']);
            $statusClass = 'badge-' . ($a['status'] ?? 'pending');
        ?>
        <div class="row" style="padding:14px 12px;border-bottom:1px solid #e7f2f6;align-items:flex-start;gap:12px;flex-wrap:wrap;">
            <div style="flex:1;min-width:240px;">
                <b style="font-size:15px;color:var(--primary-dark);">Dr. <?= htmlspecialchars($a['doctor_name']) ?></b><br>
                <small style="color:var(--text-secondary);"><?= htmlspecialchars($a['doctor_hospital']) ?></small><br>

                <?php if ($isRescheduled): ?>
                    <div class="badge-rescheduled" style="padding:8px 12px;border-radius:8px;margin-top:6px;display:inline-block;">
                        <strong>ðŸ”„ Doctor rescheduled your appointment</strong><br>
                        <span style="text-decoration:line-through;font-size:12px;opacity:0.8;">
                            Was: <?= htmlspecialchars($a['appt_date']) ?>
                        </span><br>
                        <b>New Date: <?= htmlspecialchars($a['rescheduled_date']) ?></b>
                        <?php if (!empty($a['reschedule_msg'])): ?>
                            <br><small><?= htmlspecialchars($a['reschedule_msg']) ?></small>
                        <?php endif; ?>
                    </div>
                <?php else: ?>
                    <div style="font-size:13px;color:var(--text-secondary);margin-top:4px;">
                        <strong>Date:</strong> <?= htmlspecialchars($a['appt_date']) ?>
                    </div>
                <?php endif; ?>

                <?php if (!empty($a['reason'])): ?>
                    <div style="font-size:12px;color:var(--text-muted);margin-top:3px;">Reason: <?= htmlspecialchars($a['reason']) ?></div>
                <?php endif; ?>

                <div style="margin-top:8px;display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
                    <span class="badge <?= $statusClass ?>">
                        <?= ucfirst($a['status']) ?>
                    </span>
                    <?php if (($a['status'] ?? '') === 'accepted' && !empty($a['token_number'])): ?>
                        <span class="badge" style="background:var(--primary-light);color:var(--primary-dark);border:1px solid #bfe3ed;font-weight:800;">
                            ðŸŽ« Your Token: #<?= (int)$a['token_number'] ?>
                        </span>
                    <?php endif; ?>
                </div>

                <?php if (($a['status'] ?? '') === 'accepted' && !empty($a['token_number'])):
                    $yourTok = (int)$a['token_number'];
                    $runTok  = (int)($a['running_token'] ?? 0);
                    if ($runTok === 0) {
                        $turnText = 'Queue not started yet';
                    } elseif ($runTok === $yourTok) {
                        $turnText = 'ðŸ”” Now Serving Your Token!';
                    } elseif ($yourTok - $runTok === 1) {
                        $turnText = 'â° ~15 mins away (You are next!)';
                    } elseif ($yourTok > $runTok) {
                        $turnText = 'â³ ' . ($yourTok - $runTok) . ' patient(s) ahead';
                    } else {
                        $turnText = 'âœ… Completed / Passed';
                    }
                ?>
                <div class="token-live-box" data-token-appt-id="<?= (int)$a['id'] ?>">
                    <div>
                        <span style="font-size:12px;color:var(--text-secondary);font-weight:600;">Running Token:</span>
                        <strong style="font-size:15px;color:var(--primary-dark);margin-left:4px;" class="js-running-token">#<?= $runTok ?></strong>
                    </div>
                    <div style="font-size:12px;font-weight:700;color:var(--primary-hover);" class="js-turn-status">
                        <?= htmlspecialchars($turnText) ?>
                    </div>
                </div>
                <?php endif; ?>
            </div>

            <div>
                <a class="delete-btn"
                   href="?delete=<?= (int)$a['id'] ?>"
                   onclick="return confirm('Delete appointment?')">
                   Delete
                </a>
            </div>
        </div>
        <?php endwhile; ?>
    <?php endif; ?>
</div>

</div>

<script>
function refreshRunningTokens() {
    fetch('get_running_tokens.php')
        .then(r => r.json())
        .then(data => {
            if (!data || !data.ok || !Array.isArray(data.tokens)) return;
            data.tokens.forEach(item => {
                const boxes = document.querySelectorAll('[data-token-appt-id="' + item.id + '"]');
                boxes.forEach(box => {
                    const runEl = box.querySelector('.js-running-token');
                    const stEl = box.querySelector('.js-turn-status');
                    if (runEl) runEl.textContent = '#' + item.running_token;
                    if (stEl) {
                        if (item.running_token === 0) {
                            stEl.textContent = 'Queue not started yet';
                        } else if (item.running_token === item.token_number) {
                            stEl.textContent = 'ðŸ”” Now Serving Your Token!';
                        } else if (item.token_number - item.running_token === 1) {
                            stEl.textContent = 'â° ~15 mins away (You are next!)';
                        } else if (item.token_number > item.running_token) {
                            stEl.textContent = 'â³ ' + (item.token_number - item.running_token) + ' patient(s) ahead';
                        } else {
                            stEl.textContent = 'âœ… Completed / Passed';
                        }
                    }
                });
            });
        })
        .catch(() => {});
}
setInterval(refreshRunningTokens, 10000);
</script>

</body>
</html>
