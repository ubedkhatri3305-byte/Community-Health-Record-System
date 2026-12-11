<?php
require_once __DIR__ . '/api/_private/config.php';
ensure_logged_in();
require 'notify.php';

$user = current_user($mysqli);
$id   = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$isAjax = (isset($_GET['ajax']) && $_GET['ajax'] == '1') || (!empty($_SERVER['HTTP_X_REQUESTED_WITH']));

/* Fetch record â€” must belong to logged-in patient */
$stmt = $mysqli->prepare("SELECT file_path FROM records WHERE id=? AND user_id=?");
$stmt->bind_param('ii', $id, $user['id']);
$stmt->execute();
$rec = $stmt->get_result()->fetch_assoc();

$deleted = false;
if ($rec) {
    /* Remove attached file from disk */
    if ($rec['file_path'] && file_exists($rec['file_path'])) {
        @unlink($rec['file_path']);
    }
    $del = $mysqli->prepare("DELETE FROM records WHERE id=? AND user_id=?");
    $del->bind_param('ii', $id, $user['id']);
    $del->execute();
    $deleted = true;
}

if ($isAjax) {
    header('Content-Type: application/json');
    echo json_encode(['ok' => $deleted]);
    exit;
}

header("Location: dashboard_patient.php");
exit;
