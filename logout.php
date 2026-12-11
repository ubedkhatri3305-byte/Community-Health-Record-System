<?php
require_once __DIR__ . '/private/config.php';
session_unset();
session_destroy();
header("Location: index.php?msg=Logged+out");
exit;
