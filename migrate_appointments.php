<?php
require_once __DIR__ . '/api/_private/config.php';
ensure_logged_in();
ensure_role('admin');

/* Run only by admin/developer â€“ add rescheduled columns if missing */
$queries = [
    "ALTER TABLE appointments ADD COLUMN IF NOT EXISTS rescheduled_date DATE NULL DEFAULT NULL",
    "ALTER TABLE appointments ADD COLUMN IF NOT EXISTS rescheduled_time TIME NULL DEFAULT NULL",
    "ALTER TABLE appointments ADD COLUMN IF NOT EXISTS reschedule_msg TEXT NULL DEFAULT NULL",
];

foreach ($queries as $q) {
    if ($mysqli->query($q)) {
        echo "âœ… OK: " . htmlspecialchars($q) . "<br>";
    } else {
        echo "âŒ Error on: " . htmlspecialchars($q) . "<br>Error: " . $mysqli->error . "<br>";
    }
}

/* Also add 'rescheduled' to status ENUM if not there */
$r = $mysqli->query("SHOW COLUMNS FROM appointments LIKE 'status'");
$col = $r->fetch_assoc();
echo "<br>Current status column type: <b>" . htmlspecialchars($col['Type']) . "</b><br>";

if (strpos($col['Type'], 'rescheduled') === false) {
    /* Add rescheduled to enum */
    $res = $mysqli->query("ALTER TABLE appointments MODIFY status ENUM('pending','accepted','rejected','rescheduled') NOT NULL DEFAULT 'pending'");
    if ($res) {
        echo "âœ… Added 'rescheduled' to status enum<br>";
    } else {
        echo "âŒ " . $mysqli->error . "<br>";
    }
} else {
    echo "âœ… 'rescheduled' already in status enum<br>";
}

echo "<br><b>Done.</b> <a href='dashboard_doctor.php'>Go to Doctor Dashboard</a>";
