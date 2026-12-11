<?php
require_once __DIR__ . '/api/_private/config.php';

header('Content-Type: application/json');

if (empty($_SESSION['user_id'])) {
    echo json_encode(['ok' => false, 'notifications' => []]);
    exit;
}

$user_id  = (int)$_SESSION['user_id'];
$after_id = max(0, (int)($_GET['after_id'] ?? 0));

$stmt = $mysqli->prepare("
    SELECT id, message, created_at
    FROM notifications
    WHERE user_id = ?
      AND seen = 0
      AND id > ?
    ORDER BY id ASC
    LIMIT 20
");
$stmt->bind_param("ii", $user_id, $after_id);
$stmt->execute();
$res = $stmt->get_result();

$items = [];
while ($row = $res->fetch_assoc()) {
    $items[] = [
        'id'         => (int)$row['id'],
        'message'    => (string)$row['message'],
        'created_at' => (string)$row['created_at'],
    ];
}

echo json_encode([
    'ok'            => true,
    'user_id'       => $user_id,
    'notifications' => $items,
]);
