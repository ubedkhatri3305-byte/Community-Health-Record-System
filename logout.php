<?php
require_once __DIR__ . '/api/_private/config.php';
if (!empty($_SESSION['user_id']) && !empty($_SESSION['role'])) {
    bump_session_version($mysqli, (int)$_SESSION['user_id'], (string)$_SESSION['role']);
}
$_SESSION = [];
session_unset();
session_destroy();
header("Location: index.php?msg=Logged+out");
exit;
