<?php
/**
 * Shared validation & doctor profile photo upload helpers.
 */

function ensure_doctor_pic_schema(mysqli $mysqli): void {
    static $checked = false;
    if ($checked || (function_exists('chr_schema_is_ready') && chr_schema_is_ready('doctor_pic_v1'))) return;
    $checked = true;

    $col = $mysqli->query("SHOW COLUMNS FROM doctor_profiles LIKE 'profile_pic'");
    if ($col && $col->num_rows === 0) {
        @$mysqli->query("ALTER TABLE doctor_profiles ADD COLUMN profile_pic LONGTEXT NULL DEFAULT NULL");
    } elseif ($col && ($row = $col->fetch_assoc())) {
        if (stripos($row['Type'] ?? '', 'varchar') !== false) {
            @$mysqli->query("ALTER TABLE doctor_profiles MODIFY COLUMN profile_pic LONGTEXT NULL DEFAULT NULL");
        }
    }
    if (function_exists('chr_mark_schema_ready')) {
        chr_mark_schema_ready('doctor_pic_v1');
    }
}

function upload_doctor_photo(array $file, string $prefix = 'doc'): ?string {
    if (empty($file) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    if ($file['error'] !== UPLOAD_ERR_OK) {
        throw new Exception("Photo upload failed (code " . (int)$file['error'] . ").");
    }
    if (($file['size'] ?? 0) > 5 * 1024 * 1024) {
        throw new Exception("Doctor photo must be under 5 MB.");
    }

    $ext = strtolower(pathinfo($file['name'] ?? '', PATHINFO_EXTENSION));
    $mimeMap = [
        'jpg'  => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'png'  => 'image/png',
        'webp' => 'image/webp',
        'gif'  => 'image/gif',
    ];
    if (!isset($mimeMap[$ext])) {
        throw new Exception("Invalid photo format. Allowed: JPG, PNG, WEBP, GIF.");
    }

    $dir = __DIR__ . '/uploads/doctors';
    $canWriteDisk = (is_dir($dir) && is_writable($dir)) || (!is_dir($dir) && is_writable(__DIR__));

    if ($canWriteDisk) {
        if (!is_dir($dir)) {
            @mkdir($dir, 0777, true);
        }
        if (is_dir($dir) && is_writable($dir)) {
            $filename = $prefix . '_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
            $dest = $dir . '/' . $filename;
            if (@move_uploaded_file($file['tmp_name'], $dest)) {
                return 'uploads/doctors/' . $filename;
            }
        }
    }

    // Fallback for read-only filesystems (e.g. Vercel): store as base64 data URI in DB
    $bytes = @file_get_contents($file['tmp_name']);
    if ($bytes === false) {
        throw new Exception("Could not read uploaded doctor photo.");
    }
    return 'data:' . $mimeMap[$ext] . ';base64,' . base64_encode($bytes);
}

function validate_strong_password(string $password): ?string {
    if (strlen($password) < 8) {
        return "Password must be at least 8 characters long.";
    }
    if (!preg_match('/[A-Z]/', $password)) {
        return "Password must include at least 1 uppercase letter (A-Z).";
    }
    if (!preg_match('/[a-z]/', $password)) {
        return "Password must include at least 1 lowercase letter (a-z).";
    }
    if (!preg_match('/[0-9]/', $password)) {
        return "Password must include at least 1 number (0-9).";
    }
    if (!preg_match('/[^A-Za-z0-9]/', $password)) {
        return "Password must include at least 1 special character (!@#$%^&*).";
    }
    return null;
}

function get_country_phone_rules(): array {
    return [
        '+91'  => ['label' => '🇮🇳 India (+91)',         'digits' => '10',      'regex' => '/^[6-9]\d{9}$/',   'example' => '9876543210'],
        '+1'   => ['label' => '🇺🇸 USA / Canada (+1)',   'digits' => '10',      'regex' => '/^\d{10}$/',       'example' => '4155550199'],
        '+44'  => ['label' => '🇬🇧 UK (+44)',            'digits' => '10',      'regex' => '/^\d{10}$/',       'example' => '7911123456'],
        '+971' => ['label' => '🇦🇪 UAE (+971)',          'digits' => '9',       'regex' => '/^\d{9}$/',        'example' => '501234567'],
        '+966' => ['label' => '🇸🇦 Saudi Arabia (+966)', 'digits' => '9',       'regex' => '/^\d{9}$/',        'example' => '501234567'],
        '+61'  => ['label' => '🇦🇺 Australia (+61)',     'digits' => '9',       'regex' => '/^\d{9}$/',        'example' => '412345678'],
        '+65'  => ['label' => '🇸🇬 Singapore (+65)',     'digits' => '8',       'regex' => '/^\d{8}$/',        'example' => '81234567'],
        '+49'  => ['label' => '🇩🇪 Germany (+49)',       'digits' => '10-11',   'regex' => '/^\d{10,11}$/',    'example' => '15123456789'],
    ];
}

function validate_country_phone(string $countryCode, string $rawNumber): array {
    $rules = get_country_phone_rules();
    if (!isset($rules[$countryCode])) {
        return ['ok' => false, 'error' => 'Please select a valid country code.'];
    }
    $digits = preg_replace('/\D+/', '', $rawNumber);
    $rule = $rules[$countryCode];
    if (!preg_match($rule['regex'], $digits)) {
        return [
            'ok' => false,
            'error' => "Invalid mobile number for {$rule['label']}. Expected {$rule['digits']} digits (e.g. {$rule['example']})."
        ];
    }
    return [
        'ok' => true,
        'formatted' => $countryCode . ' ' . $digits
    ];
}
