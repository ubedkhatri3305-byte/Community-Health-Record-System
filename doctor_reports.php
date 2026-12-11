<?php
require_once __DIR__ . '/api/_private/config.php';
ensure_logged_in();
ensure_role('doctor');

$doctor_id = $_SESSION['user_id'];
$user = current_user($mysqli);

/* ================= GET ALL PATIENTS FOR THIS DOCTOR ================= */
$stmt = $mysqli->prepare("
    SELECT 
        u.id,
        u.name,
        u.email,
        u.phone,
        COUNT(DISTINCT lr.id) as total_reports
    FROM users u
    JOIN appointments a ON u.id = a.patient_id
    LEFT JOIN lab_reports lr ON u.id = lr.patient_id
    WHERE a.doctor_id = ?
    GROUP BY u.id, u.name, u.email, u.phone
    ORDER BY u.name ASC
");
$stmt->bind_param("i", $doctor_id);
$stmt->execute();
$patients = $stmt->get_result();
?>

<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Patient Reports - Doctor View</title>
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
        
        .search-box {
            margin: 20px 0;
        }
        
        .search-box input {
            max-width: 400px;
        }
        
        .grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(320px, 1fr));
            gap: 20px;
            margin-top: 20px;
        }
        
        .patient-card {
            background: var(--card);
            backdrop-filter: blur(12px);
            border-radius: var(--radius-lg);
            border: 1px solid rgba(255,255,255,0.95);
            padding: 20px;
            box-shadow: var(--shadow);
            transition: all 0.25s ease;
            cursor: pointer;
            border-left: 4px solid var(--primary);
        }
        
        .patient-card:hover {
            box-shadow: var(--shadow-md);
            transform: translateY(-3px);
        }
        
        .patient-name {
            font-size: 18px;
            font-weight: 700;
            color: var(--primary-dark);
            margin-bottom: 10px;
        }
        
        .patient-info {
            font-size: 13px;
            color: var(--text-muted);
            margin: 6px 0;
        }
        
        .patient-info strong {
            color: var(--text-secondary);
        }
        
        .report-count {
            display: inline-block;
            background: var(--primary-light);
            color: var(--primary-dark);
            padding: 6px 12px;
            border-radius: var(--radius-full);
            font-weight: 700;
            font-size: 13px;
            margin-top: 10px;
        }
        
        .btn {
            width: auto;
            padding: 10px 18px;
            font-size: 14px;
        }
        
        .btn-primary {
            background: var(--primary-gradient);
            color: white;
        }
        
        .btn-primary:hover {
            filter: brightness(1.06);
        }
        
        .modal {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0,0,0,0.5);
            z-index: 1000;
            overflow-y: auto;
        }
        
        .modal-content {
            background: white;
            margin: 20px auto;
            padding: 30px;
            border-radius: 10px;
            max-width: 600px;
            box-shadow: 0 10px 40px rgba(0,0,0,0.2);
        }
        
        .modal-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 20px;
            border-bottom: 2px solid #e5e7eb;
            padding-bottom: 15px;
        }
        
        .modal-header h3 {
            margin: 0;
            color: #1f2937;
        }
        
        .close-btn {
            background: none;
            border: none;
            font-size: 28px;
            cursor: pointer;
            color: #6b7280;
        }
        
        .close-btn:hover {
            color: #1f2937;
        }
        
        .report-list {
            margin-top: 20px;
        }
        
        .report-item {
            background: #f9fafb;
            padding: 16px;
            margin-bottom: 12px;
            border-radius: 8px;
            border-left: 4px solid #10b981;
        }
        
        .report-test {
            font-size: 16px;
            font-weight: bold;
            color: #1f2937;
            margin-bottom: 8px;
        }
        
        .report-file {
            margin: 10px 0;
        }
        
        .report-file a {
            color: #3b82f6;
            text-decoration: none;
            font-weight: 600;
        }
        
        .report-file a:hover {
            text-decoration: underline;
        }
        
        .empty-state {
            text-align: center;
            padding: 40px;
            color: #6b7280;
            background: white;
            border-radius: 10px;
        }
        
        .empty-state-icon {
            font-size: 48px;
            margin-bottom: 15px;
        }
        
        @media (max-width: 768px) {
            .grid {
                grid-template-columns: 1fr;
            }
            
            .modal-content {
                margin: 10px;
                padding: 20px;
            }
        }
    </style>
</head>

<body>

<div class="container">
    
    <!-- ðŸ” TOPBAR -->
    <div class="topbar">
        <div style="display:flex;align-items:center;gap:12px;">
            <img src="assets/images/logo.png" alt="CHR Logo" style="width:42px;height:42px;border-radius:10px;object-fit:cover;box-shadow:0 2px 8px rgba(0,0,0,0.2);border:1.5px solid rgba(255,255,255,0.4);">
            <div>
                <h2>ðŸ“‹ Patient Reports</h2>
                <p style="margin: 3px 0 0; font-size: 14px; opacity: 0.9;">
                    View your patients' lab reports
                </p>
            </div>
        </div>
        <div>
            <a href="dashboard_doctor.php">â† Back to Dashboard</a>
            <a href="logout.php">Logout</a>
        </div>
    </div>

    <!-- ðŸ” SEARCH -->
    <div class="search-box">
        <input 
            type="text" 
            id="searchInput" 
            placeholder="Search patient by name or email..."
            onkeyup="filterPatients()">
    </div>

    <!-- ðŸ‘¥ PATIENTS GRID -->
    <div class="grid" id="patientsGrid">
        <?php if ($patients->num_rows === 0): ?>
            <div style="grid-column: 1 / -1;">
                <div class="empty-state">
                    <div class="empty-state-icon">ðŸ‘¥</div>
                    <p>No patients found. Once you have accepted appointments, patients will appear here.</p>
                </div>
            </div>
        <?php else: ?>
            <?php while ($patient = $patients->fetch_assoc()): ?>
                <div class="patient-card" data-name="<?= strtolower($patient['name']) ?>" data-email="<?= strtolower($patient['email']) ?>">
                    <div class="patient-name">ðŸ‘¤ <?= htmlspecialchars($patient['name']) ?></div>
                    
                    <div class="patient-info">
                        <strong>ðŸ“§ Email:</strong> <?= htmlspecialchars($patient['email']) ?>
                    </div>
                    
                    <div class="patient-info">
                        <strong>ðŸ“ž Phone:</strong> <?= htmlspecialchars($patient['phone']) ?>
                    </div>
                    
                    <div class="report-count">
                        ðŸ“„ <?= $patient['total_reports'] ?> Report<?= $patient['total_reports'] !== 1 ? 's' : '' ?>
                    </div>
                    
                    <button class="btn btn-primary" style="margin-top: 12px; width: 100%;" 
                            onclick="viewPatientReports(<?= $patient['id'] ?>, '<?= htmlspecialchars($patient['name']) ?>')">
                        View Reports
                    </button>
                </div>
            <?php endwhile; ?>
        <?php endif; ?>
    </div>

</div>

<!-- ðŸ“‹ MODAL FOR REPORTS -->
<div id="reportsModal" class="modal">
    <div class="modal-content">
        <div class="modal-header">
            <h3 id="modalTitle">Patient Reports</h3>
            <button class="close-btn" onclick="closeModal()">&times;</button>
        </div>
        <div id="reportsList" class="report-list"></div>
    </div>
</div>

<script>
function filterPatients() {
    const input = document.getElementById('searchInput').value.toLowerCase();
    const cards = document.querySelectorAll('.patient-card');
    
    cards.forEach(card => {
        const name = card.dataset.name;
        const email = card.dataset.email;
        
        if (name.includes(input) || email.includes(input)) {
            card.style.display = '';
        } else {
            card.style.display = 'none';
        }
    });
}

function viewPatientReports(patientId, patientName) {
    const modal = document.getElementById('reportsModal');
    const reportsList = document.getElementById('reportsList');
    document.getElementById('modalTitle').textContent = `Reports for ${patientName}`;
    
    // Fetch reports via AJAX
    fetch('get_patient_reports.php?patient_id=' + patientId)
        .then(res => res.json())
        .then(data => {
            if (data.reports && data.reports.length > 0) {
                reportsList.innerHTML = '';
                data.reports.forEach(report => {
                    const viewUrl = report.view_url || ('view_report.php?id=' + report.id);
                    const downloadUrl = report.download_url || ('download_report.php?id=' + report.id);
                    reportsList.innerHTML += `
                        <div class="report-item">
                            <div class="report-test">ðŸ”¬ ${report.test_name}</div>
                            <div style="font-size: 12px; color: #6b7280; margin-bottom: 8px;">
                                ðŸ“… ${report.uploaded_at || 'Recently uploaded'} &bull; ðŸ“„ ${report.report_file}
                            </div>
                            <div class="report-file" style="display:flex;gap:10px;margin-top:10px;flex-wrap:wrap;">
                                <a href="${viewUrl}" target="_blank" class="btn" style="background:#2563eb;color:#fff;padding:6px 14px;font-size:13px;border-radius:6px;text-decoration:none;display:inline-flex;align-items:center;gap:4px;">
                                    ðŸ‘ï¸ View Report
                                </a>
                                <a href="${downloadUrl}" download="${report.report_file}" class="btn" style="background:#059669;color:#fff;padding:6px 14px;font-size:13px;border-radius:6px;text-decoration:none;display:inline-flex;align-items:center;gap:4px;">
                                    ðŸ“¥ Download Report
                                </a>
                            </div>
                        </div>
                    `;
                });
            } else {
                reportsList.innerHTML = '<div style="text-align: center; padding: 24px; color: #6b7280; font-size:14px;">No laboratory reports found for this patient.</div>';
            }
            modal.style.display = 'block';
        })
        .catch(err => {
            reportsList.innerHTML = '<div style="text-align: center; padding: 20px; color: #dc2626;">Error loading reports. Please try again.</div>';
            modal.style.display = 'block';
        });
}

function closeModal() {
    document.getElementById('reportsModal').style.display = 'none';
}

window.onclick = function(event) {
    const modal = document.getElementById('reportsModal');
    if (event.target === modal) {
        modal.style.display = 'none';
    }
}
</script>

</body>
</html>
