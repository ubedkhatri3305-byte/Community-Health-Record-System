<?php
require_once __DIR__ . '/_config.php';
require_once 'token_helper.php';
ensure_logged_in();
ensure_role('doctor');
ensure_token_schema($mysqli);

$doctor_id   = (int)$_SESSION['user_id'];
$search_date = $_GET['date'] ?? date('Y-m-d');
$current_running_token = get_running_token($mysqli, $doctor_id, $search_date);

/* ================= DOCTOR INFO ================= */
$dinfo = $mysqli->prepare("SELECT name FROM users WHERE id=?");
$dinfo->bind_param("i", $doctor_id);
$dinfo->execute();
$doctor = $dinfo->get_result()->fetch_assoc();

/* ===============================================================
   APPOINTMENTS FOR SELECTED DATE
   – Use rescheduled_date if set (appointment moved to new date),
     otherwise use appt_date.
   – The original date row must NOT appear if rescheduled.
   =============================================================== */
$stmt = $mysqli->prepare("
    SELECT a.*, u.name AS patient_name
    FROM appointments a
    JOIN users u ON u.id = a.patient_id
    WHERE a.doctor_id = ?
      AND (
          (a.rescheduled_date IS NULL AND a.appt_date = ?)
          OR
          (a.rescheduled_date IS NOT NULL AND a.rescheduled_date = ?)
      )
    ORDER BY
        CASE WHEN a.token_number IS NULL THEN 1 ELSE 0 END ASC,
        a.token_number ASC,
        a.id ASC
");
$stmt->bind_param("iss", $doctor_id, $search_date, $search_date);
$stmt->execute();
$appointments = $stmt->get_result();

/* ================= LEAVES ================= */
$lstmt = $mysqli->prepare("SELECT leave_date FROM doctor_leaves WHERE doctor_id=?");
$lstmt->bind_param("i", $doctor_id);
$lstmt->execute();
$lres   = $lstmt->get_result();
$leaves = [];
while ($l = $lres->fetch_assoc()) {
    $leaves[] = $l['leave_date'];
}

/* ================= ALL APPOINTMENTS FOR CALENDAR ================= */
$cal_stmt = $mysqli->prepare("
    SELECT a.*, u.name AS patient_name
    FROM appointments a
    JOIN users u ON u.id = a.patient_id
    WHERE a.doctor_id = ?
");
$cal_stmt->bind_param("i", $doctor_id);
$cal_stmt->execute();
$cal_res    = $cal_stmt->get_result();
$cal_events = [];
while ($r = $cal_res->fetch_assoc()) {
    $date     = !empty($r['rescheduled_date']) ? $r['rescheduled_date'] : (!empty($r['appt_date']) ? $r['appt_date'] : date('Y-m-d'));
    $raw_time = !empty($r['rescheduled_time']) ? $r['rescheduled_time'] : (!empty($r['appt_time']) ? $r['appt_time'] : '09:00:00');
    $time     = substr($raw_time, 0, 8);
    $status   = $r['status'] ?: 'pending';
    $color    = '#2563eb';
    if ($status === 'accepted')    $color = '#16a34a';
    if ($status === 'rejected')    $color = '#dc2626';
    if ($status === 'rescheduled') $color = '#d97706';
    $cal_events[] = [
        'id'        => (int)$r['id'],
        'title'     => ($r['patient_name'] ?? 'Patient') . ' (' . substr($time, 0, 5) . ')',
        'start'     => $date . 'T' . $time,
        'color'     => $color,
        'extendedProps' => [
            'patient_id'   => (int)$r['patient_id'],
            'patient_name' => $r['patient_name'] ?? 'Patient',
            'status'       => $status,
            'time'         => substr($time, 0, 5),
            'date'         => $date,
            'reason'       => $r['reason'] ?? '',
            'is_leave'     => false
        ]
    ];
}
?>
<!DOCTYPE html>
<html>
<head>
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Doctor Dashboard - CHR</title>

<meta name="theme-color" content="#3b99ae">
<link rel="manifest" href="manifest.json">
<link rel="stylesheet" href="assets/css/styles.css">
<script src="assets/js/pwa-prompt.js" defer></script>
<script src="https://cdn.jsdelivr.net/npm/fullcalendar@6.1.11/index.global.min.js"></script>

<style>
.btn-sm {
  padding: 6px 14px;
  font-size: 0.85rem;
  width: auto;
  display: inline-flex;
}

/* ================= FULLCALENDAR MASTER STYLES ================= */
#calendar-wrap {
  margin-top: 18px;
  background: white;
  border-radius: var(--radius-lg);
  border: 1px solid var(--card-border);
  box-shadow: var(--shadow);
  padding: 24px;
}

#calendar {
  min-height: 580px;
  font-family: inherit;
}

.fc table {
  display: table !important;
  margin-top: 0 !important;
  border-radius: 0 !important;
  box-shadow: none !important;
  background: transparent !important;
  overflow: visible !important;
}

@media (max-width: 768px) {
  #calendar-wrap {
    padding: 12px 10px;
    overflow-x: auto;
  }
  #calendar {
    min-height: 420px;
    min-width: 310px;
  }
  .fc .fc-daygrid-day {
    min-height: 54px !important;
  }
  .fc .fc-daygrid-day-number {
    font-size: 0.78rem;
    padding: 3px 5px;
  }
  .fc-daygrid-event {
    font-size: 0.68rem;
    padding: 2px 4px;
  }
}

/* Header & Toolbar */
.fc .fc-toolbar.fc-header-toolbar {
  margin-bottom: 20px;
  display: flex;
  justify-content: space-between;
  align-items: center;
  flex-wrap: wrap;
  gap: 12px;
}

.fc .fc-toolbar-title {
  font-size: 1.35rem;
  font-weight: 800;
  color: var(--primary-dark);
  letter-spacing: -0.01em;
}

/* Toolbar Buttons */
.fc .fc-button {
  background: #f1f5f9;
  color: var(--text-main);
  border: 1px solid var(--card-border);
  border-radius: var(--radius-sm);
  padding: 7px 14px;
  font-weight: 600;
  font-size: 0.85rem;
  box-shadow: none;
  transition: all 0.2s ease;
  text-transform: capitalize;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  width: auto;
}

.fc .fc-button:hover {
  background: #e2e8f0;
  border-color: #cbd5e1;
  color: var(--text-main);
}

.fc .fc-button-primary:not(:disabled).fc-button-active,
.fc .fc-button-primary:not(:disabled):active,
.fc .fc-button.fc-today-button:active {
  background: var(--primary) !important;
  color: #ffffff !important;
  border-color: var(--primary) !important;
  box-shadow: 0 2px 8px rgba(37,99,235,0.3) !important;
}

.fc .fc-button-group {
  display: inline-flex;
  gap: 2px;
  background: #f1f5f9;
  padding: 3px;
  border-radius: 10px;
  border: 1px solid var(--card-border);
}

.fc .fc-button-group > .fc-button {
  border-radius: 7px;
  border: none;
  background: transparent;
  color: var(--text-secondary);
}

.fc .fc-button-group > .fc-button.fc-button-active {
  background: #ffffff !important;
  color: var(--primary) !important;
  font-weight: 700;
  box-shadow: 0 1px 3px rgba(0,0,0,0.08) !important;
}

/* Day Table Headers */
.fc .fc-col-header-cell {
  background: #f8fafc;
  padding: 10px 4px;
  font-weight: 700;
  font-size: 0.85rem;
  color: var(--text-secondary);
  border: 1px solid var(--card-border);
}

/* Grid Cells & Dates */
.fc-theme-standard td, .fc-theme-standard th {
  border-color: #eef2f6;
}

.fc .fc-daygrid-day {
  transition: background 0.15s ease;
}

.fc .fc-daygrid-day:hover {
  background: #f8fafc;
  cursor: pointer;
}

.fc .fc-daygrid-day-top {
  padding: 6px 8px;
  display: flex;
  justify-content: flex-end;
}

.fc .fc-daygrid-day-number {
  font-weight: 600;
  font-size: 0.88rem;
  color: var(--text-main);
  padding: 2px 6px;
  border-radius: 6px;
  text-decoration: none;
}

.fc .fc-daygrid-day.fc-day-today {
  background: rgba(37, 99, 235, 0.04) !important;
}

.fc .fc-daygrid-day.fc-day-today .fc-daygrid-day-number {
  background: var(--primary);
  color: #ffffff;
  font-weight: 700;
}

/* Events */
.fc-daygrid-event {
  margin: 2px 4px !important;
  padding: 3px 8px !important;
  border-radius: 6px !important;
  font-size: 0.8rem !important;
  font-weight: 600 !important;
  border: none !important;
  box-shadow: 0 1px 3px rgba(0,0,0,0.08);
  transition: transform 0.15s ease, box-shadow 0.15s ease;
  cursor: pointer;
}

.fc-daygrid-event:hover {
  transform: translateY(-1px);
  box-shadow: 0 4px 8px rgba(0,0,0,0.12);
}

.fc-daygrid-event-dot {
  display: none;
}

/* Calendar Legend */
.calendar-legend {
  display: flex;
  align-items: center;
  gap: 16px;
  flex-wrap: wrap;
  padding: 12px 16px;
  background: #f8fafc;
  border-radius: var(--radius);
  border: 1px solid var(--card-border);
  margin-bottom: 16px;
  font-size: 13px;
}

.legend-item {
  display: flex;
  align-items: center;
  gap: 6px;
  font-weight: 600;
  color: var(--text-secondary);
}

.legend-dot {
  width: 10px;
  height: 10px;
  border-radius: 50%;
}

.modal {
  display: none;
  position: fixed;
  inset: 0;
  background: rgba(15, 23, 42, 0.6);
  backdrop-filter: blur(4px);
  justify-content: center;
  align-items: center;
  z-index: 1000;
}

.modal-content {
  background: white;
  padding: 24px;
  border-radius: var(--radius-lg);
  width: 90%;
  max-width: 360px;
  box-shadow: var(--shadow-lg);
  border: 1px solid var(--card-border);
}
</style>
<link rel="icon" type="image/png" href="assets/images/logo.png">
</head>

<body>

<!-- DOCTOR MENU BAR DRAWER -->
<div class="sidebar-backdrop" id="sidebarBackdrop" onclick="toggleDoctorSidebar(false)"></div>
<aside class="patient-sidebar" id="doctorSidebar" aria-label="Doctor Menu">
  <div class="sidebar-header">
    <div style="font-weight:800;font-size:1.05rem;color:var(--primary-dark);">🩺 Dr. <?= htmlspecialchars($doctor['name'] ?? 'Doctor') ?></div>
    <button type="button" class="sidebar-close-btn" onclick="toggleDoctorSidebar(false)" aria-label="Close Menu">✕</button>
  </div>
  <nav class="sidebar-nav">
    <a href="doctor_prescriptions.php">💊 Prescriptions</a>
    <a href="doctor_reports.php">📋 Reports</a>
    <a href="notification.php">🔔 Notifications</a>
    <a href="edit_doctor_profile.php">✏️ Edit Profile</a>
    <a href="privacy_dpdp.php">🛡️ Privacy Policy</a>
    <a href="delete_account.php" style="color:#b91c1c;">🗑️ Delete Account</a>
    <a href="logout.php" class="sidebar-logout">🚪 Logout</a>
  </nav>
</aside>

<div class="container">

<!-- TOP -->
<div class="topbar">
  <div style="display:flex;align-items:center;gap:12px;">
    <button type="button" class="sidebar-toggle-btn" onclick="toggleDoctorSidebar(true)">☰ Menu</button>
    <div class="brand">Doctor Dashboard</div>
  </div>
  <div>
    <span>Dr. <?= htmlspecialchars($doctor['name'] ?? '') ?></span>
  </div>
</div>

<!-- HERO BANNER -->
<div class="hero-banner">
  <div class="hero-content">
    <span class="hero-badge">Doctor Care Portal</span>
    <h1>Compassionate Clinical Care</h1>
    <p>Review your daily consultation schedule, manage patient appointments, and issue digital prescriptions.</p>
    <div class="hero-actions">
      <a href="doctor_prescriptions.php" class="btn">💊 Prescriptions</a>
      <a href="doctor_reports.php" class="btn btn-gray">📋 Patient Reports</a>
    </div>
  </div>
  <div class="hero-media">
    <img src="assets/images/hero-medical.jpg" alt="Doctor consultation">
  </div>
</div>

<!-- MARK LEAVE -->
<div class="card">
<h3>🩺 Mark Leave</h3>

<form method="post" action="doctor_leave.php" style="display:flex;gap:10px;flex-wrap:wrap">
  <?= chr_csrf_field() ?>
  <input type="date" name="leave_date" required>
  <input type="text" name="reason" placeholder="Reason (optional)">
  <button class="btn">Mark Leave</button>
</form>
</div>

<!-- DATE SEARCH -->
<div class="card" style="display:flex;gap:10px;flex-wrap:wrap;align-items:center;">
<form method="get" style="display:flex;gap:10px;flex-wrap:wrap;align-items:center;">
  <input type="date" name="date" value="<?= htmlspecialchars($search_date) ?>">
  <button class="btn">Search</button>
  <a href="dashboard_doctor.php" class="btn btn-gray">Today</a>
</form>
<small style="color:gray;margin-left:5px;">
  Showing: <b><?= date('D, d M Y', strtotime($search_date)) ?></b>
  &nbsp;(rescheduled appointments appear on their new date)
</small>
</div>

<!-- LIVE RUNNING TOKEN CONTROL -->
<div class="card" style="margin-bottom:16px;border-left:4px solid var(--primary);">
  <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:14px;">
    <div>
      <h3 class="header-title" style="margin-bottom:4px;">🎫 Live Running Token (<?= date('d M Y', strtotime($search_date)) ?>)</h3>
      <div style="font-size:13px;color:var(--text-secondary);">
        Updating the running token automatically notifies the next patient (~15 mins before their turn) and the patient now being served.
      </div>
    </div>
    <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;">
      <div style="background:var(--primary-light);color:var(--primary-dark);padding:8px 16px;border-radius:var(--radius-full);font-weight:800;font-size:1.05rem;">
        Running: #<span id="runningTokenDisplay"><?= (int)$current_running_token ?></span>
      </div>
      <button type="button" class="btn btn-gray btn-sm" onclick="changeRunningToken(-1)">➖ Prev</button>
      <button type="button" class="btn btn-sm" onclick="changeRunningToken(1)">➕ Next Token</button>
      <input type="number" id="runningTokenInput" min="0" value="<?= (int)$current_running_token ?>" class="input" style="width:82px;margin-bottom:0;padding:7px 10px;">
      <button type="button" class="btn btn-success btn-sm" onclick="setRunningToken(document.getElementById('runningTokenInput').value)">Update</button>
    </div>
  </div>
  <div id="tokenUpdateMsg" style="font-size:12px;color:var(--accent);font-weight:600;margin-top:8px;display:none;"></div>
</div>

<!-- APPOINTMENTS -->
<div class="card">
<h3>Appointments</h3>

<?php if ($appointments->num_rows === 0): ?>
<p style="color:gray;">No appointments for this date.</p>
<?php endif; ?>

<?php while ($a = $appointments->fetch_assoc()):
    $isRescheduled = !empty($a['rescheduled_date']);
    $canEdit       = in_array($a['status'], ['pending', 'rescheduled']);
?>
<div class="card" id="appt-<?= $a['id'] ?>">

<!-- PATIENT -->
<b>
<a href="view_patient.php?patient_id=<?= $a['patient_id'] ?>" style="color:#2563eb;">
<?= htmlspecialchars($a['patient_name']) ?>
</a>
</b><br>

<!-- SHOW RESCHEDULED OR ORIGINAL DATE -->
<?php if ($isRescheduled): ?>
<div style="background:#fff7ed;color:#9a3412;padding:6px;border-radius:6px;margin:5px 0;">
  🔄 Rescheduled: Originally <s><?= $a['appt_date'] ?></s><br>
  <b>New Date: <?= $a['rescheduled_date'] ?></b>
</div>
<?php else: ?>
<b>Date:</b> <?= $a['appt_date'] ?><br>
<?php endif; ?>

<?php if (!empty($a['token_number'])): ?>
<div style="margin:6px 0;">
  <span class="badge" style="background:var(--primary-light);color:var(--primary-dark);border:1px solid #bfe3ed;font-weight:800;font-size:13px;">
    🎫 Token #<?= (int)$a['token_number'] ?>
  </span>
</div>
<?php endif; ?>

<?php if (!empty($a['reason'])): ?>
<small style="color:gray;">Reason: <?= htmlspecialchars($a['reason']) ?></small><br>
<?php endif; ?>

Status:
<span id="status-<?= $a['id'] ?>" style="color:<?=
    $a['status']=='accepted' ? 'green' :
    ($a['status']=='rejected'    ? 'red' :
    ($a['status']=='rescheduled' ? '#b45309' : 'gray')) ?>;">
  <?= ucfirst($a['status']) ?>
</span>

<br><br>

<!-- ACTIONS -->
<div id="actions-<?= $a['id'] ?>" style="<?= $canEdit ? '' : 'display:none;' ?> margin-bottom:8px;">

<button class="btn" onclick="doAction(<?= $a['id'] ?>,'accepted')">✔ Accept</button>

<button class="btn btn-red" onclick="doAction(<?= $a['id'] ?>,'rejected')">✖ Reject</button>

<button class="btn" style="background:#d97706;" onclick="openModal(<?= $a['id'] ?>)">🔄 Reschedule</button>

</div>

<div style="display:flex; gap:8px; flex-wrap:wrap; align-items:center; margin-top:6px;">
  <a href="add_prescription.php?patient_id=<?= (int)$a['patient_id'] ?>&appointment_id=<?= (int)$a['id'] ?>" class="btn" style="background:linear-gradient(135deg, #0284c7, #0369a1); text-decoration:none; display:inline-flex; align-items:center; gap:5px; padding:6px 14px; font-size:13px; font-weight:600; border-radius:6px; color:#fff; box-shadow:0 1px 3px rgba(0,0,0,0.1);">
    💊 Prescribe Medicine
  </a>

  <!-- EDIT BUTTON (shown when accepted/rejected) -->
  <?php if (!$canEdit): ?>
  <div id="edit-toggle-<?= $a['id'] ?>" style="display:inline-block;">
    <button class="btn btn-gray" onclick="enableEdit(<?= $a['id'] ?>)" style="padding:6px 12px; font-size:12px;">✏ Edit Decision</button>
  </div>
  <?php endif; ?>
</div>

</div>
<?php endwhile; ?>

</div>

<!-- CALENDAR TOGGLE -->
<div style="margin-top:16px;">
  <button class="btn" onclick="toggleCalendar()" id="cal-btn" style="width:auto;display:inline-flex;padding:10px 22px;">
    📅 Show Calendar
  </button>
</div>

<!-- CALENDAR (hidden by default) -->
<div id="calendar-wrap" style="display:none;">
  <div class="calendar-legend">
    <span style="font-weight:700;color:var(--primary-dark);">Status Legend:</span>
    <span class="legend-item"><span class="legend-dot" style="background:#16a34a;"></span> Accepted</span>
    <span class="legend-item"><span class="legend-dot" style="background:#d97706;"></span> Rescheduled</span>
    <span class="legend-item"><span class="legend-dot" style="background:#2563eb;"></span> Pending</span>
    <span class="legend-item"><span class="legend-dot" style="background:#dc2626;"></span> Rejected</span>
    <span class="legend-item"><span class="legend-dot" style="background:#9333ea;"></span> Leave Day</span>
  </div>
  <div id="calendar"></div>
</div>

</div>

<!-- MODAL -->
<div class="modal" id="modal">
<div class="modal-content">

<h3>🔄 Reschedule</h3>

<form id="resForm">
  <label>New Date</label><br>
  <input type="date" name="new_date" id="res_date" required><br><br>
  <input type="hidden" name="new_time" value="00:00">
  <button class="btn">Save</button>
</form>

<br>
<button class="btn btn-red" onclick="closeModal()">Close</button>

</div>
</div>

<!-- 📋 EVENT DETAILS MODAL -->
<div class="modal" id="eventModal">
  <div class="modal-content" style="max-width:380px;">
    <h3 id="evModalTitle" style="margin-top:0;margin-bottom:12px;color:var(--primary-dark);">Appointment Details</h3>
    <div id="evModalBody" style="margin:16px 0;font-size:14px;color:var(--text-secondary);line-height:1.6;"></div>
    <div style="display:flex;gap:8px;flex-wrap:wrap;">
      <a id="evModalPatientLink" href="#" class="btn" style="flex:1;background:#2563eb;color:#fff;padding:8px 12px;font-size:13px;text-decoration:none;border-radius:6px;">👤 Patient</a>
      <a id="evModalDateLink" href="#" class="btn" style="flex:1;background:#0d9488;color:#fff;padding:8px 12px;font-size:13px;text-decoration:none;border-radius:6px;">📅 Date View</a>
      <button onclick="closeEventModal()" class="btn btn-gray" style="flex:1;padding:8px 12px;font-size:13px;border-radius:6px;">Close</button>
    </div>
  </div>
</div>

<script>

let currentId = null;
let currentRunningToken = <?= (int)$current_running_token ?>;
const tokenSearchDate = <?= json_encode($search_date) ?>;

function changeRunningToken(delta) {
  setRunningToken(Math.max(0, currentRunningToken + delta));
}

function setRunningToken(val) {
  const num = Math.max(0, parseInt(val, 10) || 0);
  const fd = new FormData();
  fd.append('token_date', tokenSearchDate);
  fd.append('running_token', String(num));
  fd.append('ajax', '1');

  fetch('update_running_token.php', { method: 'POST', body: fd })
    .then(r => r.json())
    .then(data => {
      if (data && data.ok) {
        currentRunningToken = data.running_token;
        document.getElementById('runningTokenDisplay').textContent = currentRunningToken;
        document.getElementById('runningTokenInput').value = currentRunningToken;
        const msgEl = document.getElementById('tokenUpdateMsg');
        msgEl.textContent = '✅ Running token updated to #' + currentRunningToken + (data.notified > 0 ? ' (' + data.notified + ' patient notification sent)' : '');
        msgEl.style.display = 'block';
      }
    });
}

/* ================= ACCEPT / REJECT ================= */
function doAction(id, status) {
  fetch('update_appointment.php?id=' + id + '&s=' + status)
  .then(r => r.text())
  .then(resp => {

    if (resp.trim() !== 'success') {
      alert('Error: ' + resp);
      return;
    }
    if (status === 'accepted') {
      location.reload();
      return;
    }

    const colors = { accepted:'green', rejected:'red' };
    const el = document.getElementById('status-' + id);
    if (el) { el.textContent = status.charAt(0).toUpperCase() + status.slice(1); el.style.color = colors[status]; }

    document.getElementById('actions-' + id).style.display = 'none';

    /* Add edit toggle if not already there */
    const apptEl = document.getElementById('appt-' + id);
    if (apptEl && !document.getElementById('edit-toggle-' + id)) {
      const div = document.createElement('div');
      div.id = 'edit-toggle-' + id;
      div.innerHTML = '<button class="btn btn-gray" onclick="enableEdit(' + id + ')">✏ Edit Decision</button>';
      apptEl.appendChild(div);
    }
  });
}

/* ================= ENABLE EDIT ================= */
function enableEdit(id) {
  document.getElementById('actions-' + id).style.display = 'block';
  const t = document.getElementById('edit-toggle-' + id);
  if (t) t.style.display = 'none';
}

/* ================= RESCHEDULE MODAL ================= */
function openModal(id) {
  currentId = id;
  document.getElementById('modal').style.display = 'flex';
  /* Set minimum date to tomorrow */
  const tomorrow = new Date();
  tomorrow.setDate(tomorrow.getDate() + 1);
  document.getElementById('res_date').min = tomorrow.toISOString().split('T')[0];
}

function closeModal() {
  document.getElementById('modal').style.display = 'none';
  document.getElementById('resForm').reset();
  currentId = null;
}

/* ================= EVENT DETAILS MODAL ================= */
function openEventModal(event) {
  const props = event.extendedProps || {};
  if (props.is_leave) {
    document.getElementById('evModalTitle').textContent = '🚫 Doctor Leave Day';
    document.getElementById('evModalBody').innerHTML = `
      <div style="background:#fef2f2;border:1px solid #fecaca;padding:12px;border-radius:8px;color:#991b1b;">
        <strong>Date:</strong> ${props.date}<br>
        <span>You have marked this entire day as off-duty / leave.</span>
      </div>
    `;
    document.getElementById('evModalPatientLink').style.display = 'none';
    document.getElementById('evModalDateLink').href = '?date=' + props.date;
    document.getElementById('eventModal').style.display = 'flex';
    return;
  }

  const statusColors = {
    accepted: '#16a34a',
    rejected: '#dc2626',
    rescheduled: '#d97706',
    pending: '#2563eb'
  };

  const stColor = statusColors[props.status] || '#475569';
  document.getElementById('evModalTitle').textContent = '👤 ' + (props.patient_name || 'Appointment');
  document.getElementById('evModalBody').innerHTML = `
    <div style="background:#f8fafc;border:1px solid #e2e8f0;padding:12px;border-radius:8px;">
      <div style="margin-bottom:6px;">
        <strong>📅 Date:</strong> ${props.date} &bull; <strong>🕐 Time:</strong> ${props.time}
      </div>
      <div style="margin-bottom:6px;">
        <strong>Status:</strong> <span style="font-weight:700;color:${stColor};text-transform:capitalize;">● ${props.status}</span>
      </div>
      ${props.reason ? `<div><strong>Reason:</strong> ${props.reason}</div>` : ''}
    </div>
  `;

  document.getElementById('evModalPatientLink').style.display = 'inline-flex';
  document.getElementById('evModalPatientLink').href = 'view_patient.php?patient_id=' + props.patient_id;
  document.getElementById('evModalDateLink').href = '?date=' + props.date;
  document.getElementById('eventModal').style.display = 'flex';
}

function closeEventModal() {
  document.getElementById('eventModal').style.display = 'none';
}

window.addEventListener('click', function(event) {
  const modal = document.getElementById('modal');
  const evModal = document.getElementById('eventModal');
  if (event.target === modal) closeModal();
  if (event.target === evModal) closeEventModal();
});

/* ================= RESCHEDULE ================= */
document.getElementById('resForm').onsubmit = function(e) {
  e.preventDefault();
  if (!currentId) return;

  const data = new FormData(this);

  fetch('update_appointment.php?id=' + currentId + '&s=reschedule', {
    method: 'POST',
    body: data
  })
  .then(r => r.text())
  .then(resp => {
    closeModal();
    if (resp.trim() === 'success') {
      location.reload();
    } else {
      alert('Error: ' + resp);
    }
  });
};

/* ================= CALENDAR ================= */
const events = <?= json_encode($cal_events) ?>;

<?php foreach ($leaves as $ld): ?>
events.push({
  title: '🚫 Leave Day',
  start: '<?= $ld ?>',
  color: '#9333ea',
  allDay: true,
  extendedProps: {
    is_leave: true,
    date: '<?= $ld ?>'
  }
});
<?php endforeach; ?>

let calendarInstance = null;
let calendarReady    = false;

function toggleCalendar() {
  const wrap = document.getElementById('calendar-wrap');
  const btn  = document.getElementById('cal-btn');

  if (wrap.style.display === 'none') {
    wrap.style.display = 'block';
    btn.innerHTML      = '📅 Hide Calendar';

    /* Initialise once, then update size on every reveal */
    if (!calendarReady) {
      calendarInstance = new FullCalendar.Calendar(document.getElementById('calendar'), {
        initialView: 'dayGridMonth',
        height: 'auto',
        headerToolbar: {
          left:   'prev,next today',
          center: 'title',
          right:  'dayGridMonth,timeGridWeek,timeGridDay'
        },
        buttonText: {
          today: 'Today',
          month: 'Month',
          week:  'Week',
          day:   'Day'
        },
        events: events,
        eventClick: function(info) {
          info.jsEvent.preventDefault();
          openEventModal(info.event);
        },
        dateClick: function(info) {
          window.location.href = '?date=' + info.dateStr;
        }
      });
      calendarInstance.render();
      calendarReady = true;
    }

    // Force layout update after container transitions from display:none
    setTimeout(() => {
      if (calendarInstance) {
        calendarInstance.updateSize();
      }
    }, 100);
  } else {
    wrap.style.display = 'none';
    btn.innerHTML      = '📅 Show Calendar';
  }
}
function toggleDoctorSidebar(open) {
  const sidebar = document.getElementById('doctorSidebar');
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
</script>

</body>
</html>