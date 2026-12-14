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

/**
 * Checks whether credentials belong to the single hidden administrator
 * (configured via ADMIN_EMAIL / ADMIN_PASSWORD env vars or single admin row).
 * Returns null if not an admin login attempt, or ['ok' => bool, 'error' => string].
 */
function chr_try_admin_login(mysqli $mysqli, string $email, string $password): ?array {
    $emailTrim = trim($email);
    if ($emailTrim === '' || $password === '') {
        return null;
    }

    $envEmail = trim((string)(getenv('ADMIN_EMAIL') ?: ($_ENV['ADMIN_EMAIL'] ?? '')));
    $envPass  = (string)(getenv('ADMIN_PASSWORD') ?: ($_ENV['ADMIN_PASSWORD'] ?? ''));
    $envHash  = (string)(getenv('ADMIN_PASSWORD_HASH') ?: ($_ENV['ADMIN_PASSWORD_HASH'] ?? ''));

    $isEnvAdminEmail = ($envEmail !== '' && strcasecmp($emailTrim, $envEmail) === 0);

    ensure_session_version_schema($mysqli);
    $stmt = @$mysqli->prepare("SELECT id, name, email, password, session_version FROM users WHERE email = ? AND role = 'admin' LIMIT 1");
    $dbAdmin = null;
    if ($stmt) {
        $stmt->bind_param("s", $emailTrim);
        $stmt->execute();
        $dbAdmin = $stmt->get_result()->fetch_assoc();
    }

    if (!$isEnvAdminEmail && !$dbAdmin) {
        return null;
    }

    $throttleErr = chr_check_login_throttle($mysqli, $emailTrim, 'admin');
    if ($throttleErr !== null) {
        return ['ok' => false, 'error' => $throttleErr];
    }

    $valid = false;
    if ($isEnvAdminEmail) {
        if ($envHash !== '' && password_verify($password, $envHash)) {
            $valid = true;
        } elseif ($envPass !== '' && hash_equals($envPass, $password)) {
            $valid = true;
        }
    }
    if (!$valid && $dbAdmin && password_verify($password, $dbAdmin['password'])) {
        $valid = true;
    }

    if (!$valid) {
        chr_record_login_failure($mysqli, $emailTrim, 'admin');
        return ['ok' => false, 'error' => 'Invalid email or password.'];
    }

    chr_clear_login_failures($mysqli, $emailTrim, 'admin');

    if (!$dbAdmin) {
        // Ensure single admin row exists in users table
        $existingAny = @$mysqli->query("SELECT id, name, session_version FROM users WHERE role = 'admin' LIMIT 1");
        $anyRow = $existingAny ? $existingAny->fetch_assoc() : null;
        $hash = password_hash($password, PASSWORD_DEFAULT);
        if ($anyRow) {
            $adminId = (int)$anyRow['id'];
            $adminName = $anyRow['name'] ?: 'System Admin';
            $sessVer = (int)($anyRow['session_version'] ?? 1);
            $upd = $mysqli->prepare("UPDATE users SET email = ?, password = ? WHERE id = ?");
            $upd->bind_param("ssi", $emailTrim, $hash, $adminId);
            $upd->execute();
        } else {
            $ins = $mysqli->prepare("INSERT INTO users (name, email, password, role, session_version) VALUES ('System Admin', ?, ?, 'admin', 1)");
            $ins->bind_param("ss", $emailTrim, $hash);
            $ins->execute();
            $adminId = (int)$ins->insert_id;
            $adminName = 'System Admin';
            $sessVer = 1;
        }
    } else {
        $adminId = (int)$dbAdmin['id'];
        $adminName = $dbAdmin['name'] ?: 'System Admin';
        $sessVer = (int)($dbAdmin['session_version'] ?? 1);
    }

    if (session_status() === PHP_SESSION_ACTIVE) {
        @session_regenerate_id(true);
    }
    $_SESSION['user_id'] = $adminId;
    $_SESSION['role'] = 'admin';
    $_SESSION['name'] = $adminName;
    $_SESSION['session_version'] = $sessVer;
    $_SESSION['_issued_at'] = time();

    return ['ok' => true, 'role' => 'admin'];
}
