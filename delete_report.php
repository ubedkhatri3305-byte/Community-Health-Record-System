<?php
require_once __DIR__ . '/api/_private/config.php';
ensure_logged_in();

$report_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$isAjax = (isset($_GET['ajax']) && $_GET['ajax'] == '1') || (!empty($_SERVER['HTTP_X_REQUESTED_WITH']));

if (!$report_id) {
    if ($isAjax) {
        header('Content-Type: application/json');
        echo json_encode(['ok' => false, 'error' => 'Invalid report ID']);
        exit;
    }
    header("Location: dashboard_patient.php");
    exit;
}

$deleted = false;
try {
    // Check if user is the patient who owns this report
    $stmt = $mysqli->prepare("
        SELECT lr.*, COALESCE(lr.patient_id, la.patient_id) AS owner_patient_id
        FROM lab_reports lr
        LEFT JOIN lab_appointments la ON lr.appointment_id = la.id
        WHERE lr.id = ?
    ");
    $stmt->bind_param("i", $report_id);
    $stmt->execute();
    $report = $stmt->get_result()->fetch_assoc();

    if ($report && (int)$report['owner_patient_id'] === (int)$_SESSION['user_id']) {
        // Delete the report file from both local uploads and temp uploads
        if (!empty($report['report_file'])) {
            $fname = basename($report['report_file']);
            if (file_exists("uploads/" . $fname)) {
                @unlink("uploads/" . $fname);
            }
            if (file_exists(sys_get_temp_dir() . "/uploads/" . $fname)) {
                @unlink(sys_get_temp_dir() . "/uploads/" . $fname);
            }
        }

        // Delete from database
        $del_stmt = $mysqli->prepare("DELETE FROM lab_reports WHERE id=?");
        $del_stmt->bind_param("i", $report_id);
        $del_stmt->execute();
        $deleted = true;
    }
} catch (Throwable $e) {
    // Silent catch
}

if ($isAjax) {
    header('Content-Type: application/json');
    echo json_encode(['ok' => $deleted]);
    exit;
}

header("Location: dashboard_patient.php?msg=" . urlencode("Report deleted successfully"));
exit;
?>
