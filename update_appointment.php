<?php
require_once __DIR__ . '/api/_private/config.php';
require_once 'token_helper.php';
ensure_logged_in();
ensure_role('doctor');
ensure_token_schema($mysqli);

$doctor_id = (int)$_SESSION['user_id'];
$id        = (int)($_GET['id'] ?? 0);
$status    = $_GET['s'] ?? '';

if (!$id) exit("invalid");

/* ================= FETCH CURRENT APPOINTMENT ================= */
$check = $mysqli->prepare("SELECT status, appt_date, rescheduled_date, token_number FROM appointments WHERE id=? AND doctor_id=?");
$check->bind_param("ii", $id, $doctor_id);
$check->execute();
$appt = $check->get_result()->fetch_assoc();

if (!$appt) exit("invalid");

/* ================= HANDLE RESCHEDULE ================= */
try {
    if ($status === 'reschedule') {

        $new_date = $_POST['new_date'] ?? '';
        $raw_time = trim($_POST['new_time'] ?? '');

        if (!$new_date) exit("missing date");

        // Format safely for MySQL TIME column (H:i:s)
        $new_time = (!empty($raw_time) && strtotime($raw_time)) ? date('H:i:s', strtotime($raw_time)) : '10:00:00';

        $stmt = $mysqli->prepare("
            UPDATE appointments 
            SET rescheduled_date = ?,
                rescheduled_time = ?,
                reschedule_msg   = 'Doctor rescheduled your appointment',
                status           = 'rescheduled',
                token_number     = NULL,
                token_notified   = 0
            WHERE id = ? AND doctor_id = ?
        ");
        $stmt->bind_param("ssii", $new_date, $new_time, $id, $doctor_id);
        $stmt->execute();

        $msg = "ðŸ”„ Your appointment has been rescheduled to $new_date by your doctor.";

/* ================= HANDLE ACCEPT / REJECT ================= */
} elseif (in_array($status, ['accepted', 'rejected'])) {

    /* Only allow changing if status is pending or rescheduled */
    if (!in_array($appt['status'], ['pending', 'rescheduled'])) {
        exit("locked");
    }

    if ($status === 'accepted') {
        $effective_date = !empty($appt['rescheduled_date']) ? $appt['rescheduled_date'] : $appt['appt_date'];
        $token_number = !empty($appt['token_number']) ? (int)$appt['token_number'] : 0;

        if ($token_number <= 0) {
            $tstmt = $mysqli->prepare("
                SELECT COALESCE(MAX(token_number), 0) + 1 AS next_token
                FROM appointments
                WHERE doctor_id = ?
                  AND COALESCE(rescheduled_date, appt_date) = ?
                  AND status = 'accepted'
            ");
            $tstmt->bind_param("is", $doctor_id, $effective_date);
            $tstmt->execute();
            $trow = $tstmt->get_result()->fetch_assoc();
            $token_number = (int)($trow['next_token'] ?? 1);
        }

        $stmt = $mysqli->prepare("
            UPDATE appointments 
            SET status = 'accepted',
                token_number = ?,
                token_notified = 0
            WHERE id = ? AND doctor_id = ?
        ");
        $stmt->bind_param("iii", $token_number, $id, $doctor_id);
        $stmt->execute();

        $msg = "âœ… Your appointment on $effective_date has been accepted! Your Token Number is #$token_number. You will be notified ~15 minutes before your turn.";
    } else {
        $stmt = $mysqli->prepare("
            UPDATE appointments 
            SET status = 'rejected',
                token_number = NULL,
                token_notified = 0
            WHERE id = ? AND doctor_id = ?
        ");
        $stmt->bind_param("ii", $id, $doctor_id);
        $stmt->execute();

        $msg = "âŒ Your appointment has been rejected by your doctor.";
    }

} else {
    exit("unknown action");
}

/* ================= SEND NOTIFICATION ================= */
$appt2 = $mysqli->prepare("SELECT patient_id FROM appointments WHERE id=?");
$appt2->bind_param("i", $id);
$appt2->execute();
$row = $appt2->get_result()->fetch_assoc();

if ($row) {
    $notif = $mysqli->prepare("INSERT INTO notifications (user_id, message) VALUES (?, ?)");
    $notif->bind_param("is", $row['patient_id'], $msg);
    $notif->execute();
}

echo "success";
} catch (Throwable $e) {
    exit("error: " . $e->getMessage());
}