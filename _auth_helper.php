<?php
if (basename($_SERVER['SCRIPT_FILENAME'] ?? '') === basename(__FILE__)) {
    http_response_code(404);
    exit;
}

function chr_ensure_login_attempts_table(mysqli $mysqli): void {
    static $checked = false;
    if ($checked || (function_exists('chr_schema_is_ready') && chr_schema_is_ready('login_attempts_v1'))) return;
    $checked = true;
    @$mysqli->query("
        CREATE TABLE IF NOT EXISTS login_attempts (
            id INT AUTO_INCREMENT PRIMARY KEY,
            email_hash CHAR(64) NOT NULL,
            role VARCHAR(32) NOT NULL,
            ip_address VARCHAR(64) NOT NULL,
            attempted_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_email_role (email_hash, role, attempted_at),
            INDEX idx_ip (ip_address, attempted_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");
    if (function_exists('chr_mark_schema_ready')) {
        chr_mark_schema_ready('login_attempts_v1');
    }
}

function chr_client_ip(): string {
    if (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
        $parts = explode(',', $_SERVER['HTTP_X_FORWARDED_FOR']);
        return trim($parts[0]);
    }
    return $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
}

function chr_check_login_throttle(mysqli $mysqli, string $email, string $role): ?string {
    chr_ensure_login_attempts_table($mysqli);
    $emailHash = hash('sha256', strtolower(trim($email)));
    $ip = chr_client_ip();

    $cntAcct = 0;
    $s1 = @$mysqli->prepare("SELECT COUNT(*) AS c FROM login_attempts WHERE email_hash = ? AND role = ? AND attempted_at >= (NOW() - INTERVAL 15 MINUTE)");
    if ($s1) {
        $s1->bind_param("ss", $emailHash, $role);
        $s1->execute();
        $cntAcct = (int)($s1->get_result()->fetch_assoc()['c'] ?? 0);
    }

    $cntIp = 0;
    $s2 = @$mysqli->prepare("SELECT COUNT(*) AS c FROM login_attempts WHERE ip_address = ? AND attempted_at >= (NOW() - INTERVAL 15 MINUTE)");
    if ($s2) {
        $s2->bind_param("s", $ip);
        $s2->execute();
        $cntIp = (int)($s2->get_result()->fetch_assoc()['c'] ?? 0);
    }

    $max = max($cntAcct, $cntIp);
    if ($max >= 10) {
        error_log("CHR login lockout email_hash=$emailHash role=$role ip=$ip");
        return "Too many login attempts. Please try again later.";
    }
    if ($max >= 5) {
        usleep(450000);
    }
    return null;
}

function chr_record_login_failure(mysqli $mysqli, string $email, string $role): void {
    chr_ensure_login_attempts_table($mysqli);
    $emailHash = hash('sha256', strtolower(trim($email)));
    $ip = chr_client_ip();
    $s = @$mysqli->prepare("INSERT INTO login_attempts (email_hash, role, ip_address) VALUES (?, ?, ?)");
    if ($s) {
        $s->bind_param("sss", $emailHash, $role, $ip);
        $s->execute();
    }
    error_log("CHR login failure email_hash=$emailHash role=$role ip=$ip");
}

function chr_clear_login_failures(mysqli $mysqli, string $email, string $role): void {
    chr_ensure_login_attempts_table($mysqli);
    $emailHash = hash('sha256', strtolower(trim($email)));
    $s = @$mysqli->prepare("DELETE FROM login_attempts WHERE email_hash = ? AND role = ?");
    if ($s) {
        $s->bind_param("ss", $emailHash, $role);
        $s->execute();
    }
}

function chr_authenticate_login(mysqli $mysqli, string $email, string $password, string $role): array {
    $throttleErr = chr_check_login_throttle($mysqli, $email, $role);
    if ($throttleErr !== null) {
        return ['ok' => false, 'error' => $throttleErr];
    }

    ensure_session_version_schema($mysqli);

    if ($role === 'hospital' || $role === 'laboratory') {
        $stmt = $mysqli->prepare("SELECT id, name, password, session_version FROM hospitals WHERE email=? AND type=? LIMIT 1");
        $stmt->bind_param("ss", $email, $role);
    } else {
        $stmt = $mysqli->prepare("SELECT id, name, password, session_version FROM users WHERE email=? AND role=? LIMIT 1");
        $stmt->bind_param("ss", $email, $role);
    }

    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();

    // Dummy bcrypt check when user not found to equalize timing
    $dummyHash = '$2y$10$usesomesillystringfore7hnbRJHxXVLeakoG8K30oukPsA.ztMG';
    $valid = $row ? password_verify($password, $row['password']) : password_verify($password, $dummyHash);

    if (!$row || !$valid) {
        chr_record_login_failure($mysqli, $email, $role);
        return ['ok' => false, 'error' => 'Invalid email or password.'];
    }

    chr_clear_login_failures($mysqli, $email, $role);

    if (session_status() === PHP_SESSION_ACTIVE) {
        @session_regenerate_id(true);
    }
    $_SESSION['user_id'] = (int)$row['id'];
    $_SESSION['role'] = $role;
    $_SESSION['name'] = $row['name'];
    $_SESSION['session_version'] = (int)($row['session_version'] ?? 1);
    $_SESSION['_issued_at'] = time();

    return ['ok' => true, 'role' => $role];
}
