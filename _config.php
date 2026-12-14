<?php
// Defense in depth: fail closed if accessed directly via HTTP
if (basename($_SERVER['SCRIPT_FILENAME'] ?? '') === basename(__FILE__)) {
    http_response_code(404);
    exit;
}

// Ensure output buffering so cookies, headers, and redirects succeed cleanly,
// and inject global EN/HI/GU language switcher on HTML pages.
if (!defined('CHR_I18N_OB_STARTED')) {
    define('CHR_I18N_OB_STARTED', true);
    ob_start(function (string $buffer): string {
        if ($buffer !== '' && stripos($buffer, '</body>') !== false && stripos($buffer, 'chr-i18n.js') === false) {
            foreach (headers_list() as $h) {
                if (stripos($h, 'Content-Type:') === 0 && stripos($h, 'text/html') === false) {
                    return $buffer;
                }
            }
            $pos = strripos($buffer, '</body>');
            if ($pos !== false) {
                $tag = "\n<script src=\"assets/js/chr-fast-ui.js?v=2\" defer></script>\n<script src=\"assets/js/chr-i18n.js?v=4\" defer></script>\n";
                $buffer = substr_replace($buffer, $tag . substr($buffer, $pos), $pos);
            }
        }
        return $buffer;
    });
}

// Security Headers (F7, F8, F9)
@ini_set('expose_php', '0');
if (!headers_sent()) {
    @header_remove('X-Powered-By');
    header('X-Frame-Options: SAMEORIGIN');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: camera=(), microphone=(), payment=(), usb=(), magnetometer=(), geolocation=(self)');
    header("Content-Security-Policy-Report-Only: default-src 'self'; script-src 'self' https://unpkg.com https://cdn.jsdelivr.net; style-src 'self' 'unsafe-inline' https://unpkg.com https://cdn.jsdelivr.net https://fonts.googleapis.com; font-src 'self' https://fonts.gstatic.com; img-src 'self' data: blob: https://*.tile.openstreetmap.org; connect-src 'self' https://nominatim.openstreetmap.org; object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'self'");
}

// Set standard timezone (Asia/Kolkata +05:30) for consistent timestamps across all environments
date_default_timezone_set('Asia/Kolkata');

/* ================= SERVERLESS SESSION HANDLER ================= */
// On Vercel / Serverless, local filesystem sessions in /tmp are ephemeral and lost across invocations.
// We implement an HMAC-SHA256 signed stateless session handler when running in serverless environments.
$is_serverless = getenv('VERCEL') || getenv('AWS_LAMBDA_FUNCTION_NAME') || getenv('SERVERLESS') || !@is_writable(session_save_path());

function chr_is_https(): bool {
    if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') return true;
    if (!empty($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower($_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https') return true;
    if (!empty($_SERVER['SERVER_PORT']) && (int)$_SERVER['SERVER_PORT'] === 443) return true;
    if (getenv('VERCEL') || getenv('VERCEL_ENV')) return true;
    return false;
}

if (!class_exists('ServerlessCookieSessionHandler')) {
    class ServerlessCookieSessionHandler implements SessionHandlerInterface {
        private string $secret;
        private string $cookieName;

        public function __construct(string $secret, string $cookieName = 'chr_sess') {
            if ($secret === '') {
                throw new \InvalidArgumentException('Session secret must not be empty.');
            }
            $this->secret = $secret;
            $this->cookieName = $cookieName;
        }

        public function open(string $path, string $name): bool {
            return true;
        }

        public function close(): bool {
            return true;
        }

        public function read(string $id): string|false {
            if (!isset($_COOKIE[$this->cookieName])) {
                return '';
            }
            $raw = $_COOKIE[$this->cookieName];
            $parts = explode('.', $raw, 2);
            if (count($parts) !== 2) {
                return '';
            }
            [$dataB64, $signature] = $parts;
            $expected = hash_hmac('sha256', $dataB64, $this->secret);
            if (!hash_equals($expected, $signature)) {
                return '';
            }
            $decoded = base64_decode($dataB64);
            return $decoded !== false ? $decoded : '';
        }

        public function write(string $id, string $data): bool {
            if (headers_sent()) {
                return true;
            }
            $dataB64 = base64_encode($data);
            $signature = hash_hmac('sha256', $dataB64, $this->secret);
            $val = $dataB64 . '.' . $signature;
            $issuedAt = isset($_SESSION['_issued_at']) ? (int)$_SESSION['_issued_at'] : time();
            $absExpires = $issuedAt + 604800; // Absolute 7-day cap from login
            @setcookie(
                $this->cookieName,
                $val,
                [
                    'expires'  => $absExpires,
                    'path'     => '/',
                    'domain'   => '',
                    'secure'   => chr_is_https(),
                    'httponly' => true,
                    'samesite' => 'Lax'
                ]
            );
            return true;
        }

        public function destroy(string $id): bool {
            if (!headers_sent()) {
                @setcookie(
                    $this->cookieName,
                    '',
                    [
                        'expires'  => time() - 3600,
                        'path'     => '/',
                        'domain'   => '',
                        'secure'   => chr_is_https(),
                        'httponly' => true,
                        'samesite' => 'Lax'
                    ]
                );
            }
            unset($_COOKIE[$this->cookieName]);
            return true;
        }

        public function gc(int $max_lifetime): int|false {
            return 1;
        }
    }
}

if (session_status() === PHP_SESSION_NONE) {
    $isHttps = chr_is_https();
    @ini_set('session.cookie_httponly', '1');
    @ini_set('session.cookie_samesite', 'Lax');
    @ini_set('session.cookie_secure', $isHttps ? '1' : '0');
    @ini_set('session.use_strict_mode', '1');
    @ini_set('session.use_only_cookies', '1');

    if ($is_serverless) {
        $secret = getenv('SESSION_SECRET');
        if ($secret === false || trim((string)$secret) === '') {
            $secret = $_ENV['SESSION_SECRET'] ?? $_SERVER['SESSION_SECRET'] ?? '';
        }
        if (trim((string)$secret) === '') {
            error_log('CRITICAL: SESSION_SECRET environment variable is not set.');
            http_response_code(500);
            exit('Service temporarily unavailable.');
        }
        session_set_cookie_params([
            'lifetime' => 604800,
            'path'     => '/',
            'domain'   => '',
            'secure'   => $isHttps,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        session_set_save_handler(new ServerlessCookieSessionHandler($secret), true);
    } else {
        session_set_cookie_params([
            'lifetime' => 604800,
            'path'     => '/',
            'domain'   => '',
            'secure'   => $isHttps,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    }
    session_start();

    if (!empty($_SESSION['_issued_at']) && (time() - (int)$_SESSION['_issued_at']) > 604800) {
        $_SESSION = [];
        session_destroy();
        session_start();
    }
}

/* ================= DATABASE CONFIG ================= */
// Check for unified connection string (DATABASE_URL / MYSQL_URL / JAWSDB_URL)
$db_url = getenv('DATABASE_URL') ?: getenv('MYSQL_URL') ?: getenv('JAWSDB_URL');

if ($db_url) {
    $dbparts = parse_url($db_url);
    $DB_HOST = $dbparts['host'] ?? 'localhost';
    $DB_USER = $dbparts['user'] ?? 'root';
    $DB_PASS = $dbparts['pass'] ?? '';
    $DB_NAME = isset($dbparts['path']) ? ltrim($dbparts['path'], '/') : 'chr_db';
    $DB_PORT = isset($dbparts['port']) ? (int)$dbparts['port'] : 3306;
} else {
    // Check individual environment variables with fallbacks to local defaults
    $DB_HOST = getenv('DB_HOST') ?: getenv('MYSQLHOST') ?: getenv('MYSQL_HOST') ?: 'localhost';
    $DB_USER = getenv('DB_USER') ?: getenv('MYSQLUSER') ?: getenv('MYSQL_USER') ?: 'root';
    $DB_PASS = getenv('DB_PASS') !== false ? getenv('DB_PASS') : (getenv('MYSQLPASSWORD') !== false ? getenv('MYSQLPASSWORD') : (getenv('MYSQL_PASSWORD') !== false ? getenv('MYSQL_PASSWORD') : ''));
    $DB_NAME = getenv('DB_NAME') ?: getenv('MYSQLDATABASE') ?: getenv('MYSQL_DATABASE') ?: 'chr_db';
    $DB_PORT = (int)(getenv('DB_PORT') ?: getenv('MYSQLPORT') ?: getenv('MYSQL_PORT') ?: 3306);
}

$DB_SSL = getenv('DB_SSL') === 'true' || getenv('MYSQL_SSL') === 'true';

$mysqli = mysqli_init();
if (!$mysqli) {
    die("mysqli_init failed");
}

$mysqli->options(MYSQLI_OPT_CONNECT_TIMEOUT, 10);

$conn_error = '';

// Helper function to safely attempt real_connect without crashing on PHP 8.1+ exceptions
$attempt_connect = function($host, $user, $pass, $name, $port, $ssl) use ($mysqli, &$conn_error) {
    try {
        if ($ssl) {
            $mysqli->ssl_set(NULL, NULL, NULL, NULL, NULL);
            $res = @$mysqli->real_connect($host, $user, $pass, $name, $port, NULL, MYSQLI_CLIENT_SSL);
        } else {
            $res = @$mysqli->real_connect($host, $user, $pass, $name, $port);
        }
        if (!$res) {
            $conn_error = $mysqli->connect_error ?: "Unknown connection failure (errno " . $mysqli->connect_errno . ")";
        }
        return $res;
    } catch (Throwable $e) {
        $conn_error = $e->getMessage();
        return false;
    }
};

$connected = $attempt_connect($DB_HOST, $DB_USER, $DB_PASS, $DB_NAME, $DB_PORT, $DB_SSL);

// If failed due to database not existing yet (e.g. fresh TiDB cluster), try connecting to server root and creating database
if (!$connected && $DB_HOST !== 'localhost' && $DB_HOST !== '127.0.0.1') {
    if ($attempt_connect($DB_HOST, $DB_USER, $DB_PASS, null, $DB_PORT, $DB_SSL)) {
        @$mysqli->query("CREATE DATABASE IF NOT EXISTS `" . $mysqli->real_escape_string($DB_NAME) . "` DEFAULT CHARACTER SET utf8mb4");
        if (@$mysqli->select_db($DB_NAME)) {
            $connected = true;
            $conn_error = '';
        }
    }
}

// If failed and host was localhost or 127.0.0.1, try alternative local binding
if (!$connected && ($DB_HOST === 'localhost' || $DB_HOST === '127.0.0.1')) {
    $alt_host = ($DB_HOST === 'localhost') ? '127.0.0.1' : 'localhost';
    $connected = $attempt_connect($alt_host, $DB_USER, $DB_PASS, $DB_NAME, $DB_PORT, false);
    if ($connected) {
        $DB_HOST = $alt_host;
    }
}

if (!$connected || $mysqli->connect_errno) {
    $errRef = bin2hex(random_bytes(4));
    error_log("CHR DB connection failure [ref=$errRef] host=$DB_HOST user=$DB_USER err=" . ($conn_error ?: $mysqli->connect_error));

    $is_health = (isset($_SERVER['REQUEST_URI']) && strpos($_SERVER['REQUEST_URI'], 'health') !== false) ||
                 (isset($_SERVER['HTTP_USER_AGENT']) && stripos($_SERVER['HTTP_USER_AGENT'], 'health') !== false);

    http_response_code($is_health ? 200 : 503);
    ?>
    <!DOCTYPE html>
    <html lang="en">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>CHR - Service Unavailable</title>
        <link rel="icon" type="image/png" href="assets/images/logo.png">
        <link rel="stylesheet" href="assets/css/styles.css">
    </head>
    <body class="center" style="min-height:100vh;padding:20px 0;">
        <div class="card" style="max-width:480px;width:92%;margin:auto;padding:32px;text-align:center;">
            <div class="logo">
                <img src="assets/images/logo.png" alt="Community Health Record System Logo">
            </div>
            <h2 style="margin-bottom:8px;">Service Temporarily Unavailable</h2>
            <p style="color:var(--text-secondary);font-size:14px;margin-bottom:20px;">
                We are unable to connect to the database right now. Please try again in a few moments.
            </p>
            <button class="btn" onclick="location.reload()">🔄 Refresh / Retry</button>
        </div>
    </body>
    </html>
    <?php
    exit;
}

function chr_schema_flag_path(string $scope): string {
    global $DB_HOST, $DB_NAME;
    $sig = md5(($DB_HOST ?? '') . '|' . ($DB_NAME ?? '') . '|' . $scope);
    return rtrim(sys_get_temp_dir(), '/\\') . DIRECTORY_SEPARATOR . 'chr_schema_v2_' . $sig . '.ok';
}

function chr_schema_is_ready(string $scope): bool {
    return @is_file(chr_schema_flag_path($scope));
}

function chr_mark_schema_ready(string $scope): void {
    @file_put_contents(chr_schema_flag_path($scope), '1');
}

function initialize_chr_tables($mysqli) {
    if (chr_schema_is_ready('core_tables')) {
        return;
    }
    $tables = [
        "CREATE TABLE IF NOT EXISTS `users` (
          `id` int(11) NOT NULL AUTO_INCREMENT,
          `name` varchar(100) DEFAULT NULL,
          `email` varchar(100) DEFAULT NULL,
          `password` varchar(255) DEFAULT NULL,
          `role` enum('patient','doctor','admin','laboratory') DEFAULT 'patient',
          `phone` varchar(20) DEFAULT NULL,
          `address` text DEFAULT NULL,
          `location` varchar(100) DEFAULT NULL,
          `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
          `hospital` varchar(255) DEFAULT NULL,
          `hospital_id` int(11) DEFAULT NULL,
          `specialization` varchar(100) DEFAULT NULL,
          `qualification` varchar(100) DEFAULT NULL,
          PRIMARY KEY (`id`),
          UNIQUE KEY `email` (`email`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

        "CREATE TABLE IF NOT EXISTS `hospitals` (
          `id` int(11) NOT NULL AUTO_INCREMENT,
          `name` varchar(255) NOT NULL,
          `address` text DEFAULT NULL,
          `phone` varchar(20) DEFAULT NULL,
          `open_time` time NOT NULL DEFAULT '09:00:00',
          `close_time` time NOT NULL DEFAULT '18:00:00',
          `latitude` decimal(10,8) DEFAULT NULL,
          `longitude` decimal(11,8) DEFAULT NULL,
          `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
          `type` enum('hospital','laboratory') NOT NULL DEFAULT 'hospital',
          `email` varchar(255) NOT NULL,
          `password` varchar(255) NOT NULL,
          `city` varchar(100) DEFAULT NULL,
          PRIMARY KEY (`id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

        "CREATE TABLE IF NOT EXISTS `appointments` (
          `id` int(11) NOT NULL AUTO_INCREMENT,
          `patient_id` int(11) DEFAULT NULL,
          `doctor_id` int(11) DEFAULT NULL,
          `appt_date` date DEFAULT NULL,
          `appt_time` time DEFAULT NULL,
          `reason` text DEFAULT NULL,
          `status` enum('pending','accepted','rejected','rescheduled') DEFAULT 'pending',
          `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
          `reschedule_note` text DEFAULT NULL,
          `rescheduled_date` date DEFAULT NULL,
          `rescheduled_time` time DEFAULT NULL,
          `reschedule_msg` text DEFAULT NULL,
          PRIMARY KEY (`id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

        "CREATE TABLE IF NOT EXISTS `doctor_leaves` (
          `id` int(11) NOT NULL AUTO_INCREMENT,
          `doctor_id` int(11) NOT NULL,
          `leave_date` date NOT NULL,
          `reason` varchar(255) DEFAULT NULL,
          `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
          PRIMARY KEY (`id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

        "CREATE TABLE IF NOT EXISTS `doctor_profiles` (
          `doctor_id` int(11) NOT NULL,
          `qualification` varchar(100) DEFAULT NULL,
          `experience` int(11) DEFAULT NULL,
          `specialization` varchar(100) DEFAULT NULL,
          `address` text DEFAULT NULL,
          PRIMARY KEY (`doctor_id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

        "CREATE TABLE IF NOT EXISTS `lab_appointments` (
          `id` int(11) NOT NULL AUTO_INCREMENT,
          `patient_id` int(11) DEFAULT NULL,
          `lab_id` int(11) DEFAULT NULL,
          `test_name` varchar(100) DEFAULT NULL,
          `appointment_date` date DEFAULT NULL,
          `status` enum('pending','accepted','rejected') DEFAULT 'pending',
          `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
          PRIMARY KEY (`id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

        "CREATE TABLE IF NOT EXISTS `lab_reports` (
          `id` int(11) NOT NULL AUTO_INCREMENT,
          `appointment_id` int(11) DEFAULT NULL,
          `patient_id` int(11) DEFAULT NULL,
          `lab_id` int(11) DEFAULT NULL,
          `report_file` varchar(255) DEFAULT NULL,
          `file_data` mediumblob DEFAULT NULL,
          `file_type` varchar(100) DEFAULT NULL,
          `uploaded_at` timestamp NOT NULL DEFAULT current_timestamp(),
          PRIMARY KEY (`id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

        "CREATE TABLE IF NOT EXISTS `notifications` (
          `id` int(11) NOT NULL AUTO_INCREMENT,
          `user_id` int(11) DEFAULT NULL,
          `message` text DEFAULT NULL,
          `seen` tinyint(4) DEFAULT 0,
          `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
          PRIMARY KEY (`id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

        "CREATE TABLE IF NOT EXISTS `records` (
          `id` int(11) NOT NULL AUTO_INCREMENT,
          `user_id` int(11) NOT NULL,
          `title` varchar(255) NOT NULL,
          `description` text DEFAULT NULL,
          `record_date` date DEFAULT NULL,
          `file_path` varchar(255) DEFAULT NULL,
          `file_data` mediumblob DEFAULT NULL,
          `file_type` varchar(100) DEFAULT NULL,
          `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
          PRIMARY KEY (`id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

        "CREATE TABLE IF NOT EXISTS `user_locations` (
          `user_id` int(11) NOT NULL,
          `latitude` decimal(10,8) DEFAULT NULL,
          `longitude` decimal(11,8) DEFAULT NULL,
          `updated_at` timestamp NOT NULL DEFAULT current_timestamp(),
          PRIMARY KEY (`user_id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

        "CREATE TABLE IF NOT EXISTS `prescriptions` (
          `id` int(11) NOT NULL AUTO_INCREMENT,
          `doctor_id` int(11) NOT NULL,
          `patient_id` int(11) NOT NULL,
          `appointment_id` int(11) DEFAULT NULL,
          `medicine_name` varchar(255) NOT NULL,
          `dosage` varchar(100) NOT NULL,
          `timing_morning` tinyint(1) NOT NULL DEFAULT 1,
          `morning_time` time DEFAULT '08:00:00',
          `timing_afternoon` tinyint(1) NOT NULL DEFAULT 1,
          `afternoon_time` time DEFAULT '13:00:00',
          `timing_night` tinyint(1) NOT NULL DEFAULT 1,
          `night_time` time DEFAULT '20:00:00',
          `every_hours` int(11) DEFAULT NULL,
          `intake_relation` enum('after_meal','before_meal','with_meal','anytime') NOT NULL DEFAULT 'after_meal',
          `instructions` text DEFAULT NULL,
          `start_date` date NOT NULL,
          `duration_days` int(11) NOT NULL DEFAULT 7,
          `end_date` date NOT NULL,
          `status` enum('active','completed','stopped') NOT NULL DEFAULT 'active',
          `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
          PRIMARY KEY (`id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    ];

    // Suppress MySQLi exceptions during schema initialization
    $driver = new mysqli_driver();
    $orig_report = $driver->report_mode;
    $driver->report_mode = MYSQLI_REPORT_OFF;

    try {
        // Run CREATE TABLE queries if users or prescriptions table is not present
        $checkUsers = $mysqli->query("SHOW TABLES LIKE 'users'");
        $checkPresc = $mysqli->query("SHOW TABLES LIKE 'prescriptions'");
        if (!$checkUsers || $checkUsers->num_rows === 0 || !$checkPresc || $checkPresc->num_rows === 0) {
            foreach ($tables as $sql) {
                try {
                    $mysqli->query($sql);
                } catch (Throwable $e) {}
            }
        }

        // Safe column migrations: check if column exists before ALTER TABLE
        $migrations = [
            "users" => [
                "qualification"  => "ALTER TABLE users ADD COLUMN qualification varchar(100) DEFAULT NULL",
                "specialization" => "ALTER TABLE users ADD COLUMN specialization varchar(100) DEFAULT NULL",
                "hospital_id"    => "ALTER TABLE users ADD COLUMN hospital_id int(11) DEFAULT NULL",
                "medicine_reminders_enabled" => "ALTER TABLE users ADD COLUMN medicine_reminders_enabled tinyint(1) DEFAULT 1"
            ],
            "appointments" => [
                "rescheduled_date" => "ALTER TABLE appointments ADD COLUMN rescheduled_date date DEFAULT NULL",
                "rescheduled_time" => "ALTER TABLE appointments ADD COLUMN rescheduled_time time DEFAULT NULL",
                "reschedule_msg"   => "ALTER TABLE appointments ADD COLUMN reschedule_msg text DEFAULT NULL",
                "reschedule_note"  => "ALTER TABLE appointments ADD COLUMN reschedule_note text DEFAULT NULL"
            ],
            "prescriptions" => [
                "every_hours" => "ALTER TABLE prescriptions ADD COLUMN every_hours int(11) DEFAULT NULL"
            ],
            "lab_reports" => [
                "file_data" => "ALTER TABLE lab_reports ADD COLUMN file_data mediumblob DEFAULT NULL",
                "file_type" => "ALTER TABLE lab_reports ADD COLUMN file_type varchar(100) DEFAULT NULL"
            ],
            "records" => [
                "file_data" => "ALTER TABLE records ADD COLUMN file_data mediumblob DEFAULT NULL",
                "file_type" => "ALTER TABLE records ADD COLUMN file_type varchar(100) DEFAULT NULL"
            ]
        ];

        // Batch-check existing columns in a single query instead of 13 sequential SHOW COLUMNS roundtrips
        $existingCols = [];
        $colRes = @$mysqli->query("
            SELECT TABLE_NAME, COLUMN_NAME
            FROM information_schema.COLUMNS
            WHERE TABLE_SCHEMA = DATABASE()
              AND TABLE_NAME IN ('users', 'appointments', 'prescriptions', 'lab_reports', 'records')
        ");
        if ($colRes) {
            while ($cr = $colRes->fetch_assoc()) {
                $existingCols[$cr['TABLE_NAME'] . '.' . $cr['COLUMN_NAME']] = true;
            }
            foreach ($migrations as $table => $columns) {
                foreach ($columns as $col => $alterSql) {
                    if (empty($existingCols[$table . '.' . $col])) {
                        try { $mysqli->query($alterSql); } catch (Throwable $e) {}
                    }
                }
            }
        } else {
            foreach ($migrations as $table => $columns) {
                foreach ($columns as $col => $alterSql) {
                    try {
                        $check = $mysqli->query("SHOW COLUMNS FROM `$table` LIKE '$col'");
                        if ($check && $check->num_rows === 0) {
                            $mysqli->query($alterSql);
                        }
                    } catch (Throwable $e) {}
                }
            }
        }
        if ($checkUsers && $checkPresc) {
            chr_mark_schema_ready('core_tables');
        }
    } catch (Throwable $e) {
        // Silently handle any initialization issue
    } finally {
        $driver->report_mode = $orig_report;
    }
}

// Auto-initialize tables and ensure schema integrity on every connection
if ($connected) {
    initialize_chr_tables($mysqli);
}

$mysqli->set_charset("utf8mb4");
@$mysqli->query("SET time_zone = '+05:30'");

/* ================= AUTH & SESSION REVOCABILITY HELPERS ================= */

function ensure_session_version_schema(mysqli $mysqli): void {
    static $checked = false;
    if ($checked || chr_schema_is_ready('session_version')) return;
    $checked = true;
    $allOk = true;
    foreach (['users', 'hospitals'] as $tbl) {
        $c = @$mysqli->query("SHOW COLUMNS FROM `$tbl` LIKE 'session_version'");
        if (!$c) {
            $allOk = false;
            continue;
        }
        if ($c->num_rows === 0) {
            if (!@$mysqli->query("ALTER TABLE `$tbl` ADD COLUMN `session_version` INT NOT NULL DEFAULT 1")) {
                $allOk = false;
            }
        }
    }
    if ($allOk) {
        chr_mark_schema_ready('session_version');
    }
}

function bump_session_version(mysqli $mysqli, int $userId, string $role): void {
    ensure_session_version_schema($mysqli);
    $tbl = ($role === 'hospital' || $role === 'laboratory') ? 'hospitals' : 'users';
    $stmt = @$mysqli->prepare("UPDATE `$tbl` SET session_version = session_version + 1 WHERE id = ?");
    if ($stmt) {
        $stmt->bind_param("i", $userId);
        $stmt->execute();
    }
}

// Ensure user is logged in (and session not revoked)
function ensure_logged_in() {
    global $mysqli;
    if (!isset($_SESSION['user_id'])) {
        header("Location: index.php");
        exit;
    }
    if (isset($mysqli) && $mysqli instanceof mysqli && current_user($mysqli) === null) {
        $_SESSION = [];
        @session_destroy();
        header("Location: index.php");
        exit;
    }
}

// Ensure role access
function ensure_role($role) {
    if (!isset($_SESSION['role']) || $_SESSION['role'] !== $role) {
        header("Location: index.php?msg=Unauthorized");
        exit;
    }
}

// Get logged-in user (rejects revoked session_version)
function current_user($mysqli) {
    static $cache = [];
    if (!isset($_SESSION['user_id']) || !isset($_SESSION['role'])) {
        return null;
    }
    $cacheKey = $_SESSION['role'] . ':' . (int)$_SESSION['user_id'];
    if (array_key_exists($cacheKey, $cache)) {
        return $cache[$cacheKey];
    }
    ensure_session_version_schema($mysqli);

    if ($_SESSION['role'] === 'hospital' || $_SESSION['role'] === 'laboratory') {
        $stmt = @$mysqli->prepare(
            "SELECT id, name, email, type AS role, phone, address, open_time, close_time, latitude, longitude, session_version
             FROM hospitals
             WHERE id=? LIMIT 1"
        );
        if (!$stmt) {
            $stmt = @$mysqli->prepare(
                "SELECT id, name, email, type AS role, phone, address, session_version
                 FROM hospitals
                 WHERE id=? LIMIT 1"
            );
        }
    } else {
        $stmt = @$mysqli->prepare(
            "SELECT id, name, email, role, phone, address, session_version
             FROM users
             WHERE id=? LIMIT 1"
        );
    }

    if (!$stmt) {
        return $cache[$cacheKey] = null;
    }
    $stmt->bind_param("i", $_SESSION['user_id']);
    $stmt->execute();
    $u = $stmt->get_result()->fetch_assoc();
    if (!$u) return $cache[$cacheKey] = null;

    if (isset($_SESSION['session_version']) && (int)$_SESSION['session_version'] !== (int)($u['session_version'] ?? 1)) {
        return $cache[$cacheKey] = null;
    }
    return $cache[$cacheKey] = $u;
}

// Strict upload extension whitelist to block executable files (PHP, JS, HTML, etc.)
function is_allowed_upload_extension(string $filename): bool {
    $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
    return in_array($ext, ['pdf', 'jpg', 'jpeg', 'png', 'webp', 'gif', 'doc', 'docx', 'txt'], true);
}

// Ownership & role authorization helper for patient records/reports
function can_access_patient_data(int $patientId, ?int $labId = null): bool {
    $uid  = (int)($_SESSION['user_id'] ?? 0);
    $role = $_SESSION['role'] ?? '';
    if (!$uid) return false;
    if ($role === 'admin' || $role === 'doctor') return true;
    if ($role === 'patient' && $uid === $patientId) return true;
    if ($role === 'laboratory' && $labId !== null && $uid === $labId) return true;
    return false;
}

/* ================= CSRF PROTECTION HELPERS (F4) ================= */
function chr_csrf_token(): string {
    if (empty($_SESSION['_csrf_token'])) {
        $_SESSION['_csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['_csrf_token'];
}

function chr_csrf_field(): string {
    return '<input type="hidden" name="_csrf_token" value="' . htmlspecialchars(chr_csrf_token(), ENT_QUOTES, 'UTF-8') . '">';
}

function chr_rotate_csrf(): void {
    $_SESSION['_csrf_token'] = bin2hex(random_bytes(32));
}

function chr_verify_csrf(): void {
    $sessionTok = $_SESSION['_csrf_token'] ?? '';
    $postTok    = $_POST['_csrf_token'] ?? '';
    if ($sessionTok === '' || $postTok === '' || !hash_equals($sessionTok, $postTok)) {
        http_response_code(403);
        exit('Invalid or expired form token. Please go back, refresh, and try again.');
    }
}
