<?php
require_once __DIR__ . '/api/_private/config.php';
ensure_logged_in();
ensure_role('laboratory');

$lab_id = (int)$_SESSION['user_id'];
$appointment_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$msg = "";

if (!$appointment_id) {
    header("Location: laboratory_dashboard.php");
    exit;
}

/* FETCH APPOINTMENT */
$stmt = $mysqli->prepare("SELECT * FROM lab_appointments WHERE id=? AND lab_id=?");
$stmt->bind_param("ii", $appointment_id, $lab_id);
$stmt->execute();
$app = $stmt->get_result()->fetch_assoc();

if (!$app) {
    header("Location: laboratory_dashboard.php");
    exit;
}

/* UPLOAD REPORT */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    chr_verify_csrf();
    if (!empty($_FILES['report']['name'])) {
        if (!is_allowed_upload_extension($_FILES['report']['name'])) {
            $msg = "âŒ Invalid file type! Allowed: PDF, JPG, PNG, WEBP, GIF, DOC, DOCX, TXT.";
        } else {
            $safe_name = time() . "_" . preg_replace('/[^a-zA-Z0-9_\.-]/', '_', basename($_FILES['report']['name']));
            $file_bytes = @file_get_contents($_FILES['report']['tmp_name']);
            $file_mime = !empty($_FILES['report']['type']) ? $_FILES['report']['type'] : 'application/octet-stream';

            $upload_dir = __DIR__ . "/uploads/";
            if (is_dir($upload_dir) && is_writable($upload_dir)) {
                @move_uploaded_file($_FILES['report']['tmp_name'], $upload_dir . $safe_name);
            } else {
                $temp_dir = sys_get_temp_dir() . "/uploads/";
                if (!is_dir($temp_dir)) {
                    @mkdir($temp_dir, 0777, true);
                }
                @move_uploaded_file($_FILES['report']['tmp_name'], $temp_dir . $safe_name);
            }

            if ($file_bytes !== false && strlen($file_bytes) > 0) {
                try {
                    $checkCol = $mysqli->query("SHOW COLUMNS FROM `lab_reports` LIKE 'file_data'");
                    if ($checkCol && $checkCol->num_rows === 0) {
                        @$mysqli->query("ALTER TABLE `lab_reports` ADD COLUMN `file_data` LONGBLOB NULL DEFAULT NULL, ADD COLUMN `file_type` VARCHAR(100) NULL DEFAULT NULL");
                        $checkCol = $mysqli->query("SHOW COLUMNS FROM `lab_reports` LIKE 'file_data'");
                    }
                    $hasBlobCol = ($checkCol && $checkCol->num_rows > 0);

                if ($hasBlobCol && $file_bytes !== null && strlen($file_bytes) > 0) {
                    $stmt = $mysqli->prepare("
                        INSERT INTO lab_reports (appointment_id, patient_id, lab_id, report_file, file_data, file_type)
                        VALUES (?, ?, ?, ?, ?, ?)
                    ");
                    $null = NULL;
                    $stmt->bind_param(
                        "iiisbs",
                        $appointment_id,
                        $app['patient_id'],
                        $lab_id,
                        $safe_name,
                        $null,
                        $file_mime
                    );
                    $stmt->send_long_data(4, $file_bytes);
                    $stmt->execute();
                } else {
                    $stmt = $mysqli->prepare("
                        INSERT INTO lab_reports (appointment_id, patient_id, lab_id, report_file)
                        VALUES (?, ?, ?, ?)
                    ");
                    $stmt->bind_param(
                        "iiis",
                        $appointment_id,
                        $app['patient_id'],
                        $lab_id,
                        $safe_name
                    );
                    $stmt->execute();
                }

                // Send notification to patient
                $notif_msg = "Your lab report for " . ($app['test_name'] ?? 'test') . " is now available.";
                $notif = $mysqli->prepare("INSERT INTO notifications (user_id, message) VALUES (?, ?)");
                $notif->bind_param("is", $app['patient_id'], $notif_msg);
                @$notif->execute();

                header("Location: laboratory_dashboard.php");
                exit;
            } catch (Throwable $e) {
                $msg = "Database error: " . $e->getMessage();
            }
        } else {
            $msg = "File upload failed. Please try again.";
        }
        }
    } else {
        $msg = "Please choose a file to upload.";
    }
}
?>

<!DOCTYPE html>
<html>
<head>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Upload Lab Report - CHR</title>
    <meta name="theme-color" content="#3b99ae">
    <link rel="manifest" href="manifest.json">
    <link rel="stylesheet" href="assets/css/styles.css">
    <script src="assets/js/pwa-prompt.js" defer></script>
</head>

<body>

<div class="container">

    <div class="card">

        <div class="icon">ðŸ§ª</div>

        <h2>Upload Lab Report</h2>

        <?php if(!empty($msg)): ?>
            <div class="msg error" style="margin-bottom:14px;color:#dc2626;background:#fef2f2;padding:10px;border-radius:8px;">
                âŒ <?= htmlspecialchars($msg) ?>
            </div>
        <?php endif; ?>

        <form method="post" enctype="multipart/form-data">
            <?= chr_csrf_field() ?>

            <div class="file-box">
                <input type="file" name="report" required>
            </div>

            <button type="submit">Upload Report</button>

        </form>

        <div class="note">
            Supported: PDF, JPG, PNG
        </div>

        <a href="laboratory_dashboard.php">â† Back to Dashboard</a>

    </div>

</div>

</body>
</html>