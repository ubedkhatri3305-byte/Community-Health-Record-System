<?php
require_once __DIR__ . '/api/_private/config.php';
require_once 'token_helper.php';
ensure_logged_in();
ensure_role('doctor');
ensure_token_schema($mysqli);

$doctor_id     = (int)$_SESSION['user_id'];
$token_date    = !empty($_POST['token_date']) ? $_POST['token_date'] : date('Y-m-d');
$running_token = max(0, (int)($_POST['running_token'] ?? 0));

/* Doctor name for clear notification message */
$dstmt = $mysqli->prepare("SELECT name FROM users WHERE id = ?");
$dstmt->bind_param("i", $doctor_id);
$dstmt->execute();
$drow = $dstmt->get_result()->fetch_assoc();
$doctor_name = $drow ? $drow['name'] : 'Your Doctor';

/* Upsert current running token */
$up = $mysqli->prepare("
    INSERT INTO doctor_running_tokens (doctor_id, token_date, running_token)
    VALUES (?, ?, ?)
    ON DUPLICATE KEY UPDATE running_token = VALUES(running_token)
");
$up->bind_param("isi", $doctor_id, $token_date, $running_token);
$up->execute();

$notified = 0;

if ($running_token > 0) {
    /* 1) Notify next patient (~15 mins before their turn: token_number == running_token + 1) */
    $next_token = $running_token + 1;
    $qNext = $mysqli->prepare("
        SELECT id, patient_id, token_number
        FROM appointments
        WHERE doctor_id = ?
          AND COALESCE(rescheduled_date, appt_date) = ?
          AND status = 'accepted'
          AND token_number = ?
          AND token_notified = 0
    ");
    $qNext->bind_param("isi", $doctor_id, $token_date, $next_token);
    $qNext->execute();
    $resNext = $qNext->get_result();

    while ($row = $resNext->fetch_assoc()) {
        $msg = "â° Your turn is approaching (~15 minutes)! Dr. $doctor_name is currently serving Token #$running_token. Your Token is #{$row['token_number']}.";
        $ins = $mysqli->prepare("INSERT INTO notifications (user_id, message) VALUES (?, ?)");
        $ins->bind_param("is", $row['patient_id'], $msg);
        $ins->execute();

        $upd = $mysqli->prepare("UPDATE appointments SET token_notified = 1 WHERE id = ?");
        $upd->bind_param("i", $row['id']);
        $upd->execute();
        $notified++;
    }

    /* 2) Notify patient whose token is now being served (token_number == running_token) */
    $qNow = $mysqli->prepare("
        SELECT id, patient_id, token_number
        FROM appointments
        WHERE doctor_id = ?
          AND COALESCE(rescheduled_date, appt_date) = ?
          AND status = 'accepted'
          AND token_number = ?
          AND token_notified < 2
    ");
    $qNow->bind_param("isi", $doctor_id, $token_date, $running_token);
    $qNow->execute();
    $resNow = $qNow->get_result();

    while ($row = $resNow->fetch_assoc()) {
        $msg = "ðŸ”” Now Serving Your Token #$running_token! Please proceed to Dr. $doctor_name's consultation room.";
        $ins = $mysqli->prepare("INSERT INTO notifications (user_id, message) VALUES (?, ?)");
        $ins->bind_param("is", $row['patient_id'], $msg);
        $ins->execute();

        $upd = $mysqli->prepare("UPDATE appointments SET token_notified = 2 WHERE id = ?");
        $upd->bind_param("i", $row['id']);
        $upd->execute();
        $notified++;
    }

    /* 3) Notify other waiting patients (token_number > running_token + 1) of the live running token update */
    $qWait = $mysqli->prepare("
        SELECT id, patient_id, token_number
        FROM appointments
        WHERE doctor_id = ?
          AND COALESCE(rescheduled_date, appt_date) = ?
          AND status = 'accepted'
          AND token_number > ?
    ");
    $qWait->bind_param("isi", $doctor_id, $token_date, $next_token);
    $qWait->execute();
    $resWait = $qWait->get_result();

    while ($row = $resWait->fetch_assoc()) {
        $ahead = (int)$row['token_number'] - $running_token;
        $msg = "ðŸŽ« Live Queue Update: Dr. $doctor_name is now serving Token #$running_token. Your Token is #{$row['token_number']} ($ahead patient(s) ahead).";
        $ins = $mysqli->prepare("INSERT INTO notifications (user_id, message) VALUES (?, ?)");
        $ins->bind_param("is", $row['patient_id'], $msg);
        $ins->execute();
        $notified++;
    }
}

if (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) || (isset($_POST['ajax']) && $_POST['ajax'] == '1')) {
    header('Content-Type: application/json');
    echo json_encode([
        'ok' => true,
        'running_token' => $running_token,
        'notified' => $notified
    ]);
    exit;
}

header("Location: dashboard_doctor.php?date=" . urlencode($token_date));
exit;
