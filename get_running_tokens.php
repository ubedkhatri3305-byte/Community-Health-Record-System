<?php
require_once __DIR__ . '/api/_private/config.php';
require_once 'token_helper.php';
ensure_logged_in();
ensure_role('patient');
ensure_token_schema($mysqli);

$patient_id = (int)$_SESSION['user_id'];

$stmt = $mysqli->prepare("
    SELECT
        a.id,
        a.doctor_id,
        u.name AS doctor_name,
        COALESCE(a.rescheduled_date, a.appt_date) AS effective_date,
        a.token_number,
        COALESCE(drt.running_token, 0) AS running_token
    FROM appointments a
    JOIN users u ON u.id = a.doctor_id
    LEFT JOIN doctor_running_tokens drt
        ON drt.doctor_id = a.doctor_id
       AND drt.token_date = COALESCE(a.rescheduled_date, a.appt_date)
    WHERE a.patient_id = ?
      AND a.status = 'accepted'
      AND a.token_number IS NOT NULL
      AND COALESCE(a.rescheduled_date, a.appt_date) >= CURDATE()
    ORDER BY effective_date ASC, a.token_number ASC
");
$stmt->bind_param("i", $patient_id);
$stmt->execute();
$res = $stmt->get_result();

$items = [];
while ($row = $res->fetch_assoc()) {
    $items[] = [
        'id' => (int)$row['id'],
        'doctor_name' => $row['doctor_name'],
        'effective_date' => $row['effective_date'],
        'token_number' => (int)$row['token_number'],
        'running_token' => (int)$row['running_token'],
    ];
}

header('Content-Type: application/json');
echo json_encode(['ok' => true, 'tokens' => $items]);
