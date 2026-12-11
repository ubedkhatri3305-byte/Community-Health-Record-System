<?php
require_once __DIR__ . '/_config.php';
ensure_logged_in();
ensure_role('laboratory');

$lab_id = $_SESSION['user_id'];
$user = current_user($mysqli);

/* ================= HANDLE ACCEPT / REJECT ================= */
if (isset($_GET['action']) && isset($_GET['appt_id'])) {
    $action = $_GET['action'];
    $appt_id = (int)$_GET['appt_id'];
    
    if (in_array($action, ['accepted', 'rejected'])) {
        $stmt = $mysqli->prepare("UPDATE lab_appointments SET status = ? WHERE id = ? AND lab_id = ?");
        $stmt->bind_param("sii", $action, $appt_id, $lab_id);
        if ($stmt->execute()) {
            $get_pt = $mysqli->prepare("SELECT patient_id, test_name FROM lab_appointments WHERE id = ?");
            $get_pt->bind_param("i", $appt_id);
            $get_pt->execute();
            if ($pt_row = $get_pt->get_result()->fetch_assoc()) {
                $msg = "Your lab appointment for " . $pt_row['test_name'] . " has been " . $action . " by the laboratory.";
                $notif = $mysqli->prepare("INSERT INTO notifications (user_id, message) VALUES (?, ?)");
                $notif->bind_param("is", $pt_row['patient_id'], $msg);
                $notif->execute();
            }
        }
        header("Location: laboratory_dashboard.php");
        exit;
    }
}

/* ================= LAB APPOINTMENTS ================= */
$stmt = $mysqli->prepare("
    SELECT 
        la.*,
        u.name AS patient_name,
        u.email AS patient_email,
        u.phone AS patient_phone,
        d.specialization
    FROM lab_appointments la
    JOIN users u ON u.id = la.patient_id
    LEFT JOIN doctor_profiles d ON u.id = d.doctor_id
    WHERE la.lab_id = ?
    ORDER BY la.id DESC
");
$stmt->bind_param("i", $lab_id);
$stmt->execute();
$lab_appointments = $stmt->get_result();

/* ================= LAB REPORTS ================= */
$stmt_reports = $mysqli->prepare("
    SELECT 
        lr.*,
        la.test_name,
        u.name AS patient_name,
        u.email AS patient_email,
        u.phone AS patient_phone
    FROM lab_reports lr
    JOIN lab_appointments la ON lr.appointment_id = la.id
    JOIN users u ON lr.patient_id = u.id
    WHERE lr.lab_id = ?
    ORDER BY lr.id DESC
");
$stmt_reports->bind_param("i", $lab_id);
$stmt_reports->execute();
$lab_reports = $stmt_reports->get_result();
?>

<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Laboratory Dashboard</title>
    <meta name="theme-color" content="#3b99ae">
    <link rel="manifest" href="manifest.json">
    <link rel="icon" type="image/png" href="assets/images/logo.png">
    <link rel="stylesheet" href="assets/css/styles.css">
    <script src="assets/js/pwa-prompt.js" defer></script>
    
    <style>
        .topbar h2 {
            margin: 0;
            font-size: 22px;
        }
        
        .grid-container {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(380px, 1fr));
            gap: 20px;
            margin-top: 20px;
        }
        
        .card h3 {
            margin: 0 0 15px 0;
            color: var(--primary-dark);
            font-size: 18px;
            border-bottom: 2px solid #e1eff4;
            padding-bottom: 10px;
        }
        
        .report-item,
        .appointment-item {
            background: rgba(255,255,255,0.85);
            padding: 16px;
            margin-bottom: 12px;
            border-radius: var(--radius);
            border: 1px solid #e1eff4;
            border-left: 4px solid var(--primary);
            transition: all 0.2s ease;
        }
        
        .report-item:hover,
        .appointment-item:hover {
            background: #ffffff;
            border-left-color: var(--primary-hover);
            box-shadow: var(--shadow-sm);
        }
        
        .patient-info {
            margin: 10px 0;
            font-size: 14px;
            color: var(--text-secondary);
        }
        
        .patient-info strong {
            color: var(--primary-dark);
        }
        
        .test-name {
            font-size: 16px;
            font-weight: 700;
            color: var(--primary-dark);
            margin-bottom: 8px;
        }
        
        .status-badge {
            display: inline-block;
            padding: 5px 12px;
            border-radius: var(--radius-full);
            font-size: 12px;
            font-weight: 700;
            margin-top: 8px;
        }
        
        .status-pending {
            background: var(--status-pending-bg);
            color: var(--status-pending-text);
        }
        
        .status-accepted {
            background: var(--status-accepted-bg);
            color: var(--status-accepted-text);
        }
        
        .status-completed {
            background: var(--primary-light);
            color: var(--primary-dark);
        }
        
        .action-buttons {
            display: flex;
            gap: 8px;
            margin-top: 12px;
            flex-wrap: wrap;
        }
        
        .btn {
            width: auto;
            padding: 8px 16px;
            font-size: 13px;
        }
        
        .btn-primary {
            background: var(--primary-gradient);
            color: white;
        }
        
        .btn-primary:hover {
            filter: brightness(1.06);
        }
        
        .btn-success {
            background: var(--accent-gradient);
            color: white;
        }
        
        .btn-info {
            background: linear-gradient(135deg, #38bdf8, #0ea5e9);
            color: white;
        }
        }
        
        .btn-danger {
            background: #ef4444;
            color: white;
        }
        
        .btn-danger:hover {
            background: #dc2626;
        }
        
        .empty-state {
            text-align: center;
            padding: 40px 20px;
            color: #6b7280;
        }
        
        .empty-state-icon {
            font-size: 48px;
            margin-bottom: 12px;
        }
        
        .file-link {
            color: #3b82f6;
            text-decoration: none;
            font-weight: 600;
        }
        
        .file-link:hover {
            text-decoration: underline;
        }
        
        .badge {
            display: inline-block;
            padding: 4px 8px;
            border-radius: 4px;
            background: #ede9fe;
            color: #6d28d9;
            font-size: 11px;
            font-weight: 600;
            margin-left: 8px;
        }
        
        @media (max-width: 768px) {
            .grid-container {
                grid-template-columns: 1fr;
            }
            
            .topbar {
                flex-direction: column;
                text-align: center;
            }
            
            .action-buttons {
                flex-direction: column;
            }
            
            .btn {
                width: 100%;
            }
        }
    </style>
</head>

<body>

<!-- LAB MENU BAR DRAWER -->
<div class="sidebar-backdrop" id="sidebarBackdrop" onclick="toggleLabSidebar(false)"></div>
<aside class="patient-sidebar" id="labSidebar" aria-label="Laboratory Menu">
    <div class="sidebar-header">
        <div style="font-weight:800;font-size:1.05rem;color:var(--primary-dark);">🔬 <?= htmlspecialchars($user['name']) ?></div>
        <button type="button" class="sidebar-close-btn" onclick="toggleLabSidebar(false)" aria-label="Close Menu">✕</button>
    </div>
    <nav class="sidebar-nav">
        <a href="notification.php">🔔 Notifications</a>
        <a href="edit_hospital_profile.php">⚙️ Settings</a>
        <a href="privacy_dpdp.php">🛡️ Privacy &amp; DPDP Rights</a>
        <a href="delete_account.php" style="color:#b91c1c;">🗑️ Delete Account</a>
        <a href="logout.php" class="sidebar-logout">🚪 Logout</a>
    </nav>
</aside>

<div class="container">
    
    <!-- 🔝 TOPBAR -->
    <div class="topbar">
        <div style="display:flex;align-items:center;gap:12px;">
            <button type="button" class="sidebar-toggle-btn" onclick="toggleLabSidebar(true)">☰ Menu</button>
            <img src="assets/images/logo.png" alt="CHR Logo" style="width:42px;height:42px;border-radius:10px;object-fit:cover;box-shadow:0 2px 8px rgba(0,0,0,0.2);border:1.5px solid rgba(255,255,255,0.4);">
            <div>
                <h2>Laboratory Dashboard</h2>
                <p style="margin: 3px 0 0; font-size: 14px; opacity: 0.9;">
                    Welcome, <?= htmlspecialchars($user['name']) ?>
                </p>
            </div>
        </div>
        <div>
            <span><?= htmlspecialchars($user['name']) ?></span>
        </div>
    </div>

    <!-- HERO BANNER -->
    <div class="hero-banner">
        <div class="hero-content">
            <span class="hero-badge">Laboratory Portal</span>
            <h1>Advanced Diagnostics</h1>
            <p>Manage incoming lab test bookings, update diagnostic schedules, and upload verified patient reports.</p>
        </div>
        <div class="hero-media">
            <img src="assets/images/service-diagnostics.jpg" alt="Diagnostic Imaging Suite">
        </div>
    </div>

    <!-- 📊 GRID LAYOUT -->
    <div class="grid-container">
        
        <!-- 📋 LAB APPOINTMENTS SECTION -->
        <div class="card">
            <h3>📅 Lab Appointments</h3>
            
            <?php if ($lab_appointments->num_rows === 0): ?>
                <div class="empty-state">
                    <div class="empty-state-icon">📭</div>
                    <p>No lab appointments yet</p>
                </div>
            <?php else: ?>
                <?php while ($appt = $lab_appointments->fetch_assoc()): ?>
                    <div class="appointment-item">
                        <div class="test-name">🧬 <?= htmlspecialchars($appt['test_name']) ?></div>
                        
                        <div class="patient-info">
                            <strong>Patient:</strong> <?= htmlspecialchars($appt['patient_name']) ?>
                        </div>
                        
                        <div class="patient-info">
                            <strong>📧 Email:</strong> <?= htmlspecialchars($appt['patient_email']) ?>
                        </div>
                        
                        <div class="patient-info">
                            <strong>📞 Phone:</strong> <?= htmlspecialchars($appt['patient_phone']) ?>
                        </div>
                        
                        <div class="patient-info">
                            <strong>📅 Appointment Date:</strong> <?= htmlspecialchars($appt['appointment_date']) ?>
                        </div>
                        
                        <span class="status-badge status-<?= $appt['status'] ?: 'pending' ?>">
                            <?= ucfirst($appt['status'] ?: 'pending') ?>
                        </span>
                        
                        <div class="action-buttons">
                            <?php if (empty($appt['status']) || $appt['status'] === 'pending'): ?>
                                <a href="laboratory_dashboard.php?action=accepted&appt_id=<?= $appt['id'] ?>" class="btn btn-success">
                                    ✔️ Accept
                                </a>
                                <a href="laboratory_dashboard.php?action=rejected&appt_id=<?= $appt['id'] ?>" class="btn btn-danger">
                                    ❌ Reject
                                </a>
                            <?php elseif ($appt['status'] === 'accepted'): ?>
                                <a href="upload_report.php?id=<?= $appt['id'] ?>" class="btn btn-primary">
                                    📤 Upload Report
                                </a>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endwhile; ?>
            <?php endif; ?>
        </div>

        <!-- 📄 LAB REPORTS SECTION -->
        <div class="card">
            <h3>📊 Lab Reports</h3>
            
            <?php if ($lab_reports->num_rows === 0): ?>
                <div class="empty-state">
                    <div class="empty-state-icon">📄</div>
                    <p>No reports uploaded yet</p>
                </div>
            <?php else: ?>
                <?php while ($report = $lab_reports->fetch_assoc()): ?>
                    <div class="report-item">
                        <div class="test-name">🔬 <?= htmlspecialchars($report['test_name']) ?></div>
                        
                        <div class="patient-info">
                            <strong>Patient:</strong> <?= htmlspecialchars($report['patient_name']) ?>
                        </div>
                        
                        <div class="patient-info">
                            <strong>📧 Email:</strong> <?= htmlspecialchars($report['patient_email']) ?>
                        </div>
                        
                        <div class="patient-info">
                            <strong>📞 Phone:</strong> <?= htmlspecialchars($report['patient_phone']) ?>
                        </div>
                        
                        <div class="patient-info">
                            <strong>📝 File:</strong> 
                            <a href="view_report.php?id=<?= (int)$report['id'] ?>" 
                               target="_blank" 
                               class="file-link">
                                📄 <?= htmlspecialchars(basename($report['report_file'])) ?>
                            </a>
                        </div>
                        
                        <span class="badge">✅ Completed</span>
                        
                        <div class="action-buttons">
                            <a href="view_report.php?id=<?= (int)$report['id'] ?>" 
                               target="_blank" 
                               class="btn btn-info">
                                👁️ View Report
                            </a>
                            <a href="download_report.php?id=<?= (int)$report['id'] ?>" 
                               download 
                               class="btn btn-primary">
                                ⬇️ Download
                            </a>
                        </div>
                    </div>
                <?php endwhile; ?>
            <?php endif; ?>
        </div>

    </div>

</div>

<script>
function toggleLabSidebar(open) {
    const sidebar = document.getElementById('labSidebar');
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
