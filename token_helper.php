<?php
/**
 * Ensures token-wise appointment columns and running token table exist.
 */
function ensure_token_schema(mysqli $mysqli): void {
    static $checked = false;
    if ($checked || (function_exists('chr_schema_is_ready') && chr_schema_is_ready('token_v1'))) return;
    $checked = true;

    $col1 = $mysqli->query("SHOW COLUMNS FROM appointments LIKE 'token_number'");
    if ($col1 && $col1->num_rows === 0) {
        @$mysqli->query("ALTER TABLE appointments ADD COLUMN token_number INT NULL DEFAULT NULL");
    }

    $col2 = $mysqli->query("SHOW COLUMNS FROM appointments LIKE 'token_notified'");
    if ($col2 && $col2->num_rows === 0) {
        @$mysqli->query("ALTER TABLE appointments ADD COLUMN token_notified TINYINT(1) NOT NULL DEFAULT 0");
    }

    @$mysqli->query("
        CREATE TABLE IF NOT EXISTS doctor_running_tokens (
            doctor_id INT NOT NULL,
            token_date DATE NOT NULL,
            running_token INT NOT NULL DEFAULT 0,
            updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (doctor_id, token_date)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");
    if (function_exists('chr_mark_schema_ready')) {
        chr_mark_schema_ready('token_v1');
    }
}

/**
 * Gets the current running token for a doctor on a given date.
 */
function get_running_token(mysqli $mysqli, int $doctor_id, string $date): int {
    ensure_token_schema($mysqli);
    $stmt = $mysqli->prepare("SELECT running_token FROM doctor_running_tokens WHERE doctor_id = ? AND token_date = ?");
    if (!$stmt) return 0;
    $stmt->bind_param("is", $doctor_id, $date);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    return $row ? (int)$row['running_token'] : 0;
}
