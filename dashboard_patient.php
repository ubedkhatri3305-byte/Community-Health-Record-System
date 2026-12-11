<?php
require_once __DIR__ . '/_config.php';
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

    header("Location: dashboard_patient.php");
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

$appt_rows = [];
$today_running_appts = [];
$today_str = date('Y-m-d');
while ($arow = $appts->fetch_assoc()) {
    $appt_rows[] = $arow;
    $eff_date = !empty($arow['rescheduled_date']) ? $arow['rescheduled_date'] : $arow['appt_date'];
    if ($eff_date === $today_str && ($arow['status'] ?? '') === 'accepted' && !empty($arow['token_number'])) {
        $today_running_appts[] = $arow;
    }
}

/* ================= HEALTH RECORDS ================= */
$stmt2 = $mysqli->prepare("
    SELECT id, title, record_date, file_path, created_at 
    FROM records 
    WHERE user_id = ? 
    ORDER BY created_at DESC 
    LIMIT 10
");
$stmt2->bind_param('i', $user['id']);
$stmt2->execute();
$records = $stmt2->get_result();

/* ================= LAB APPOINTMENTS ================= */
$stmt3 = $mysqli->prepare("
    SELECT la.*, h.name as lab_name
    FROM lab_appointments la
    JOIN hospitals h ON la.lab_id = h.id
    WHERE la.patient_id = ?
    ORDER BY la.id DESC
");
$stmt3->bind_param("i", $user['id']);
$stmt3->execute();
$lab_appts = $stmt3->get_result();

/* ================= LAB REPORTS ================= */
$stmt4 = $mysqli->prepare("
    SELECT lr.*, COALESCE(la.test_name, 'Medical Test') AS test_name
    FROM lab_reports lr
    LEFT JOIN lab_appointments la ON lr.appointment_id = la.id
    WHERE lr.patient_id = ?
    ORDER BY lr.id DESC
");
$stmt4->bind_param("i", $user['id']);
$stmt4->execute();
$reports = $stmt4->get_result();

/* ================= PRESCRIPTIONS ================= */
$stmt_presc = $mysqli->prepare("
    SELECT p.*, u.name as doctor_name
    FROM prescriptions p
    JOIN users u ON p.doctor_id = u.id
    WHERE p.patient_id = ? AND p.status = 'active' AND p.end_date >= CURDATE()
    ORDER BY p.id DESC
");
$stmt_presc->bind_param("i", $user['id']);
$stmt_presc->execute();
$prescriptions_list = $stmt_presc->get_result();
$active_presc_array = [];
while ($prow = $prescriptions_list->fetch_assoc()) {
    $active_presc_array[] = $prow;
}
?>

<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>CHR - Patient Dashboard</title>
<meta name="theme-color" content="#3b99ae">
<link rel="manifest" href="manifest.json">
<link rel="icon" type="image/png" href="assets/images/logo.png">
<link rel="stylesheet" href="assets/css/styles.css">
<script src="assets/js/pwa-prompt.js" defer></script>
</head>

<body>

<!-- SIDEBAR BACKDROP & DRAWER -->
<div class="sidebar-backdrop" id="sidebarBackdrop" onclick="togglePatientSidebar(false)"></div>
<aside class="patient-sidebar" id="patientSidebar" aria-label="Patient Sidebar">
    <div class="sidebar-header">
        <div style="font-weight:800;font-size:1.05rem;color:var(--primary-dark);">👤 <?= htmlspecialchars($user['name']) ?></div>
        <button type="button" class="sidebar-close-btn" onclick="togglePatientSidebar(false)" aria-label="Close Sidebar">✕</button>
    </div>

    <nav class="sidebar-nav">
        <a href="patient_prescriptions.php">💊 My Prescriptions</a>
        <a href="notification.php">🔔 Notifications</a>
        <a href="edit_patient_profile.php">✏️ Edit Profile</a>
        <a href="privacy_dpdp.php">🛡️ Privacy &amp; DPDP Rights</a>
        <a href="delete_account.php" style="color:#b91c1c;">🗑️ Delete Account</a>
        <a href="logout.php" class="sidebar-logout">🚪 Logout</a>
    </nav>

    <!-- PROFILE -->
    <div class="card" style="padding:16px;">
        <h3 class="header-title" style="margin-bottom:8px;">Profile</h3>
        <p style="font-size:13px;margin-bottom:4px;"><b>Email:</b> <?=htmlspecialchars($user['email'])?></p>
        <p style="font-size:13px;margin-bottom:4px;"><b>Phone:</b> <?=htmlspecialchars($user['phone'])?></p>
        <p style="font-size:13px;margin-bottom:0;"><b>Address:</b><br>
            <?=nl2br(htmlspecialchars($user['address']))?>
        </p>
    </div>

    <!-- RECENT RECORDS -->
    <div class="card" style="padding:16px;">
        <h3 class="header-title" style="margin-bottom:8px;">Recent Records</h3>
        <?php if ($records->num_rows === 0): ?>
            <p style="color:var(--text-muted);font-size:13px;margin:0;">No records added yet. Click &ldquo;Add Record&rdquo; to add one.</p>
        <?php else: ?>
            <?php while($r = $records->fetch_assoc()): ?>
                <div class="row" style="border-bottom:1px solid #e7f2f6;padding:8px 0;display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:6px;">
                    <div>
                        <strong style="font-size:13px;color:var(--primary-dark);"><?=htmlspecialchars($r['title'])?></strong>
                        <div style="font-size:11px;color:var(--text-secondary);">
                            📅 <?=htmlspecialchars($r['record_date'])?>
                        </div>
                    </div>
                    <div style="display:flex;gap:4px;align-items:center;flex-wrap:wrap;">
                        <a href="view_record.php?id=<?= $r['id'] ?>" class="btn" style="width:auto;padding:4px 9px;font-size:11px;box-shadow:none;">👁 Details</a>
                        <?php if(!empty($r['file_path'])): ?>
                            <a href="view_report.php?record_id=<?= $r['id'] ?>" target="_blank" class="btn btn-success" style="width:auto;padding:4px 9px;font-size:11px;box-shadow:none;">📄 File</a>
                            <a href="download_report.php?record_id=<?= $r['id'] ?>" class="btn btn-gray" style="width:auto;padding:4px 8px;font-size:11px;" title="Download">⬇</a>
                        <?php endif; ?>
                        <a href="delete_record.php?id=<?= $r['id'] ?>"
                           style="color:#ef4444;font-size:12px;font-weight:600;text-decoration:none;padding:3px 5px;"
                           onclick="return deleteSidebarItem(event, this, 'Delete this record?')">🗑</a>
                    </div>
                </div>
            <?php endwhile; ?>
        <?php endif; ?>
    </div>

    <!-- LAB REPORTS -->
    <div class="card" style="padding:16px;">
        <h3 class="header-title" style="margin-bottom:8px;">🧪 Lab Reports</h3>
        <?php if($reports->num_rows === 0): ?>
            <p style="color:var(--text-muted);font-size:13px;margin:0;">No lab reports uploaded yet.</p>
        <?php else: ?>
            <?php while($r = $reports->fetch_assoc()): ?>
                <div class="row" style="border-bottom:1px solid #e7f2f6;padding:8px 0;align-items:center;flex-wrap:wrap;gap:6px;">
                    <div>
                        <b style="font-size:13px;"><?=htmlspecialchars($r['test_name'])?></b><br>
                        <small style="color:var(--text-muted);font-size:11px;">
                            📅 <?= !empty($r['uploaded_at']) ? htmlspecialchars($r['uploaded_at']) : 'Recent' ?>
                        </small>
                    </div>
                    <div style="display:flex;gap:4px;align-items:center;flex-wrap:wrap;">
                        <a href="view_report.php?id=<?= (int)$r['id'] ?>" target="_blank" class="btn" style="width:auto;padding:4px 9px;font-size:11px;box-shadow:none;">👁️ View</a>
                        <a href="download_report.php?id=<?= (int)$r['id'] ?>" download class="btn btn-success" style="width:auto;padding:4px 9px;font-size:11px;box-shadow:none;">📥 Download</a>
                        <a href="delete_report.php?id=<?= $r['id'] ?>"
                           class="delete-btn"
                           onclick="return deleteSidebarItem(event, this, 'Delete this report?')">🗑</a>
                    </div>
                </div>
            <?php endwhile; ?>
        <?php endif; ?>
    </div>
</aside>

<div class="container">

<!-- TOPBAR -->
<div class="topbar">
    <div style="display:flex;align-items:center;gap:12px;">
        <button type="button" class="sidebar-toggle-btn" onclick="togglePatientSidebar(true)">☰ Menu</button>
        <div class="brand">CHR</div>
    </div>
    <div>
        <span>Hello, <?=htmlspecialchars($user['name'])?></span>
    </div>
</div>

<?php if (!empty($today_running_appts)): ?>
<!-- TODAY'S RUNNING APPOINTMENT (AUTOMATICALLY ON TOP) -->
<div class="card" style="margin-bottom:20px;border-left:5px solid var(--primary);background:linear-gradient(120deg, rgba(255,255,255,0.97) 0%, rgba(232,246,249,0.95) 100%);">
    <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:8px;margin-bottom:10px;">
        <h3 class="header-title" style="margin:0;">🎫 Today's Running Appointment &amp; Live Token</h3>
        <span class="badge badge-accepted">Live Queue &bull; <?= date('d M Y') ?></span>
    </div>
    <div style="display:flex;flex-direction:column;gap:10px;">
        <?php foreach ($today_running_appts as $ta):
            $yourTok = (int)$ta['token_number'];
            $runTok  = (int)($ta['running_token'] ?? 0);
            if ($runTok === 0) {
                $turnText = 'Queue not started yet';
            } elseif ($runTok === $yourTok) {
                $turnText = '🔔 Now Serving Your Token!';
            } elseif ($yourTok - $runTok === 1) {
                $turnText = '⏰ ~15 mins away (You are next!)';
            } elseif ($yourTok > $runTok) {
                $turnText = '⏳ ' . ($yourTok - $runTok) . ' patient(s) ahead';
            } else {
                $turnText = '✅ Completed / Passed';
            }
        ?>
        <div class="token-live-box" data-token-appt-id="<?= (int)$ta['id'] ?>" style="margin-top:0;">
            <div>
                <strong style="font-size:15px;color:var(--primary-dark);">🩺 Dr. <?= htmlspecialchars($ta['doctor_name']) ?></strong>
                <span style="font-size:12px;color:var(--text-secondary);margin-left:6px;">(<?= htmlspecialchars($ta['doctor_hospital']) ?>)</span>
            </div>
            <div style="display:flex;align-items:center;gap:12px;flex-wrap:wrap;">
                <span class="badge" style="background:var(--primary-gradient);color:#fff;font-size:13px;font-weight:800;padding:5px 13px;">
                    🎫 Your Token: #<?= $yourTok ?>
                </span>
                <div style="background:#ffffff;border:1px solid #bfe3ed;border-radius:var(--radius-full);padding:4px 13px;font-size:13px;">
                    <span style="color:var(--text-secondary);font-weight:600;">Running Token:</span>
                    <strong style="color:var(--primary-dark);margin-left:4px;" class="js-running-token">#<?= $runTok ?></strong>
                </div>
                <span style="font-size:13px;font-weight:700;color:var(--primary-hover);" class="js-turn-status">
                    <?= htmlspecialchars($turnText) ?>
                </span>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
</div>
<?php endif; ?>

<!-- HERO BANNER -->
<div class="hero-banner">
    <div class="hero-content">
        <span class="hero-badge">Patient Care Portal</span>
        <h1>Your Health, Our Priority</h1>
        <p>Compassionate care for you and your family. Manage your records, doctor appointments, lab tests, and prescriptions in one place.</p>
        <div class="hero-actions">
            <a href="appointments.php" class="btn">📅 Book Appointment</a>
            <a href="find_doctor.php" class="btn btn-gray">🩺 Find Doctor</a>
        </div>
    </div>
    <div class="hero-media">
        <img src="assets/images/hero-medical.jpg" alt="Doctor consulting with patient">
    </div>
</div>

<div class="flex-wrap" style="margin-top:18px;">

<!-- LEFT SIDE -->
<div style="flex:1;min-width:260px;">

<!-- QUICK ACTIONS -->
<div class="card">
    <h3 class="header-title">Quick Actions</h3>

    <div class="grid">
        <div class="card-small" style="background:#eff6ff;border:1px solid #bfdbfe;">
            <a href="patient_prescriptions.php">💊<h3 style="color:#1d4ed8;">Medicine Reminders</h3></a>
        </div>

        <div class="card-small">
            <a href="add_record.php">📁<h3>Add Record</h3></a>
        </div>

        <div class="card-small">
            <a href="map.php">🗺️<h3>Hospitals & Labs</h3></a>
        </div>

        <div class="card-small">
            <a href="find_doctor.php">🩺<h3>Find Doctor</h3></a>
        </div>

        <div class="card-small">
            <a href="appointments.php">📅<h3>Book Appointment</h3></a>
        </div>

        <div class="card-small">
            <a href="lab_booking.php">🧪<h3>Lab Test</h3></a>
        </div>
    </div>
</div>

<!-- FEATURED SERVICES -->
<div class="card" style="margin-top:14px;">
    <h3 class="header-title">Featured Services</h3>
    <div class="services-grid">
        <a href="lab_booking.php" class="service-card">
            <img src="assets/images/service-diagnostics.jpg" alt="Advanced Diagnostics">
            <h4>Advanced Diagnostics</h4>
            <p>Modern imaging &amp; laboratory test bookings.</p>
        </a>
        <a href="map.php" class="service-card">
            <img src="assets/images/service-care.jpg" alt="Specialized Care">
            <h4>Hospitals &amp; Care</h4>
            <p>Find nearby hospitals and specialized clinics.</p>
        </a>
    </div>
</div>

</div>

<!-- RIGHT SIDE -->
<div style="flex:1;min-width:320px;">

<!-- ACTIVE PRESCRIPTIONS & REMINDERS WIDGET -->
<div class="card" style="margin-bottom:14px;border-left:4px solid var(--primary);background:linear-gradient(135deg, #ffffff 0%, #f8fafc 100%);">
    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:10px;">
        <h3 class="header-title" style="margin:0;">💊 Active Prescriptions & Reminders</h3>
        <a href="patient_prescriptions.php" style="font-size:12px;font-weight:700;color:var(--primary);text-decoration:none;">View All &rarr;</a>
    </div>

    <?php if(empty($active_presc_array)): ?>
        <p style="color:var(--text-muted);font-size:13px;margin:0;">No active prescriptions scheduled. Consult a doctor to get personalized reminders.</p>
    <?php else: ?>
        <div style="display:flex;flex-direction:column;gap:10px;">
            <?php foreach(array_slice($active_presc_array, 0, 3) as $pr): ?>
                <div style="background:#f1f5f9;border-radius:8px;padding:10px 12px;display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:8px;">
                    <div>
                        <strong>💊 <?= htmlspecialchars($pr['medicine_name']) ?></strong> (<?= htmlspecialchars($pr['dosage']) ?>)<br>
                        <small style="color:var(--text-secondary);">Dr. <?= htmlspecialchars($pr['doctor_name']) ?></small>
                    </div>
                    <div style="display:flex;gap:4px;">
                        <?php if($pr['timing_morning']): ?>
                            <span style="background:#fef3c7;color:#92400e;padding:2px 6px;border-radius:4px;font-size:10px;font-weight:700;">🌅 <?= substr($pr['morning_time'],0,5) ?></span>
                        <?php endif; ?>
                        <?php if($pr['timing_afternoon']): ?>
                            <span style="background:#ffedd5;color:#9a3412;padding:2px 6px;border-radius:4px;font-size:10px;font-weight:700;">☀️ <?= substr($pr['afternoon_time'],0,5) ?></span>
                        <?php endif; ?>
                        <?php if($pr['timing_night']): ?>
                            <span style="background:#ede9fe;color:#5b21b6;padding:2px 6px;border-radius:4px;font-size:10px;font-weight:700;">🌙 <?= substr($pr['night_time'],0,5) ?></span>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
        <div style="margin-top:12px;text-align:right;">
            <a href="patient_prescriptions.php" class="btn" style="padding:6px 14px;font-size:12px;display:inline-block;">🔔 Manage Notification Times</a>
        </div>
    <?php endif; ?>
</div>

<!-- APPOINTMENTS PAGE LINKS -->
<div class="card">
    <h3 class="header-title">My Appointments</h3>
    <p style="font-size:13px;color:var(--text-secondary);margin-bottom:14px;">View and manage your doctor or lab appointments.</p>
    <div style="display:flex;gap:12px;flex-wrap:wrap;">
        <a href="my_doctor_appointments.php" class="btn" style="width:auto;flex:1;min-width:190px;">
            🩺 Doctor Appointments (<?= count($appt_rows) ?>)
        </a>
        <a href="my_lab_appointments.php" class="btn btn-gray" style="width:auto;flex:1;min-width:190px;">
            🧪 Lab Appointments (<?= (int)$lab_appts->num_rows ?>)
        </a>
    </div>
</div>

</div>

</div>
</div>

<!-- MEDICINE REMINDERS BACKGROUND ENGINE -->
<script>
const activeMedications = <?= json_encode($active_presc_array) ?>;

function checkPatientReminders() {
    if (!activeMedications || activeMedications.length === 0) return;
    if (!('Notification' in window) || Notification.permission !== 'granted') return;

    const now = new Date();
    const hh = String(now.getHours()).padStart(2, '0');
    const mm = String(now.getMinutes()).padStart(2, '0');
    const timeNow = `${hh}:${mm}`;
    const today = now.toISOString().slice(0, 10);

    activeMedications.forEach(med => {
        const slots = [];
        if (parseInt(med.timing_morning) === 1 && med.morning_time) {
            slots.push({ name: 'Morning', time: med.morning_time.slice(0, 5) });
        }
        if (parseInt(med.timing_afternoon) === 1 && med.afternoon_time) {
            slots.push({ name: 'Afternoon', time: med.afternoon_time.slice(0, 5) });
        }
        if (parseInt(med.timing_night) === 1 && med.night_time) {
            slots.push({ name: 'Night', time: med.night_time.slice(0, 5) });
        }

        slots.forEach(slot => {
            if (slot.time === timeNow) {
                const key = `chr_rem_${med.id}_${slot.name}_${today}`;
                if (!localStorage.getItem(key)) {
                    localStorage.setItem(key, '1');

                    // Audio Chime via Web Audio API
                    try {
                        const AudioContext = window.AudioContext || window.webkitAudioContext;
                        if (AudioContext) {
                            const ctx = new AudioContext();
                            const osc = ctx.createOscillator();
                            const gain = ctx.createGain();
                            osc.type = 'sine';
                            osc.frequency.setValueAtTime(587.33, ctx.currentTime);
                            osc.frequency.exponentialRampToValueAtTime(880.00, ctx.currentTime + 0.3);
                            gain.gain.setValueAtTime(0.3, ctx.currentTime);
                            gain.gain.exponentialRampToValueAtTime(0.001, ctx.currentTime + 0.8);
                            osc.connect(gain);
                            gain.connect(ctx.destination);
                            osc.start();
                            osc.stop(ctx.currentTime + 0.8);
                        }
                    } catch(e) {}

                    new Notification(`💊 Medicine Reminder: ${med.medicine_name}`, {
                        body: `It's time for your ${slot.name} dose (${med.dosage}) - ${med.intake_relation.replace('_', ' ')}.`,
                        tag: `med_${med.id}_${slot.name}`
                    });

                    // Log in server
                    const data = new FormData();
                    data.append('medicine', med.medicine_name);
                    data.append('dosage', med.dosage);
                    data.append('slot', slot.name);
                    fetch('api_reminder_log.php', { method: 'POST', body: data });
                }
            }
        });
    });
}

document.addEventListener('DOMContentLoaded', function() {
    checkPatientReminders();
    setInterval(checkPatientReminders, 30000);
});
</script>

<!-- SIDEBAR & LIVE TOKEN POLLING -->
<script>
function deleteSidebarItem(event, linkEl, confirmMsg) {
    if (event) event.preventDefault();
    if (!confirm(confirmMsg)) return false;
    const url = linkEl.getAttribute('href') + '&ajax=1';
    const row = linkEl.closest('.row');
    fetch(url, { headers: { 'X-Requested-With': 'XMLHttpRequest' } })
        .then(r => r.json())
        .then(data => {
            if (data && data.ok && row) {
                row.style.transition = 'opacity 0.2s ease';
                row.style.opacity = '0';
                setTimeout(() => row.remove(), 200);
            } else {
                alert('Could not delete item.');
            }
        })
        .catch(() => { window.location.href = linkEl.getAttribute('href'); });
    return false;
}

function togglePatientSidebar(open) {
    const sidebar = document.getElementById('patientSidebar');
    const backdrop = document.getElementById('sidebarBackdrop');
    if (!sidebar || !backdrop) return;
    if (open) {
        sidebar.classList.add('open');
        backdrop.classList.add('open');
    } else {
        sidebar.classList.remove('open');
        backdrop.classList.remove('open');
    }
}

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
                            stEl.textContent = '🔔 Now Serving Your Token!';
                            const k = 'chr_tok_now_' + item.id + '_' + item.running_token;
                            if (!localStorage.getItem(k) && window.chrShowNotification) {
                                localStorage.setItem(k, '1');
                                window.chrShowNotification('🔔 Now Serving Token #' + item.token_number, 'Please proceed to Dr. ' + item.doctor_name + "'s room.", 'dashboard_patient.php');
                            }
                        } else if (item.token_number - item.running_token === 1) {
                            stEl.textContent = '⏰ ~15 mins away (You are next!)';
                            const k = 'chr_tok_next_' + item.id + '_' + item.running_token;
                            if (!localStorage.getItem(k) && window.chrShowNotification) {
                                localStorage.setItem(k, '1');
                                window.chrShowNotification('⏰ Your Turn Is ~15 Minutes Away', 'Dr. ' + item.doctor_name + ' is serving Token #' + item.running_token + '. Your Token is #' + item.token_number + '.', 'dashboard_patient.php');
                            }
                        } else if (item.token_number > item.running_token) {
                            stEl.textContent = '⏳ ' + (item.token_number - item.running_token) + ' patient(s) ahead';
                        } else {
                            stEl.textContent = '✅ Completed / Passed';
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