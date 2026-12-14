<?php
if (basename($_SERVER['SCRIPT_FILENAME'] ?? '') === basename(__FILE__)) {
    http_response_code(404);
    exit;
}

function ensure_dpdp_schema(mysqli $mysqli): void {
    static $checked = false;
    if ($checked || (function_exists('chr_schema_is_ready') && chr_schema_is_ready('dpdp_v2'))) return;
    $checked = true;

    $userCols = [
        'dpdp_consent'         => "TINYINT(1) NOT NULL DEFAULT 0",
        'dpdp_consent_at'      => "DATETIME NULL DEFAULT NULL",
        'dpdp_consent_version' => "VARCHAR(32) NULL DEFAULT 'DPDP-2023-v1'",
        'is_minor'             => "TINYINT(1) NOT NULL DEFAULT 0",
        'guardian_name'        => "VARCHAR(150) NULL DEFAULT NULL",
        'nominee_name'         => "VARCHAR(150) NULL DEFAULT NULL",
        'nominee_relation'     => "VARCHAR(80) NULL DEFAULT NULL",
        'nominee_contact'      => "VARCHAR(80) NULL DEFAULT NULL",
    ];

    foreach ($userCols as $col => $def) {
        $c = @$mysqli->query("SHOW COLUMNS FROM `users` LIKE '$col'");
        if ($c && $c->num_rows === 0) {
            @$mysqli->query("ALTER TABLE `users` ADD COLUMN `$col` $def");
        }
    }

    $hospCols = [
        'dpdp_consent'    => "TINYINT(1) NOT NULL DEFAULT 0",
        'dpdp_consent_at' => "DATETIME NULL DEFAULT NULL",
    ];
    foreach ($hospCols as $col => $def) {
        $c = @$mysqli->query("SHOW COLUMNS FROM `hospitals` LIKE '$col'");
        if ($c && $c->num_rows === 0) {
            @$mysqli->query("ALTER TABLE `hospitals` ADD COLUMN `$col` $def");
        }
    }

    @$mysqli->query("
        CREATE TABLE IF NOT EXISTS `dpdp_grievances` (
            `id` INT AUTO_INCREMENT PRIMARY KEY,
            `user_id` INT NOT NULL,
            `user_role` VARCHAR(32) NOT NULL,
            `category` VARCHAR(100) NOT NULL,
            `description` TEXT NOT NULL,
            `status` ENUM('open','in_review','resolved') NOT NULL DEFAULT 'open',
            `admin_note` TEXT NULL DEFAULT NULL,
            `updated_at` DATETIME NULL DEFAULT NULL,
            `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");

    foreach ([
        'admin_note' => "TEXT NULL DEFAULT NULL",
        'updated_at' => "DATETIME NULL DEFAULT NULL",
    ] as $col => $def) {
        $c = @$mysqli->query("SHOW COLUMNS FROM `dpdp_grievances` LIKE '$col'");
        if ($c && $c->num_rows === 0) {
            @$mysqli->query("ALTER TABLE `dpdp_grievances` ADD COLUMN `$col` $def");
        }
    }

    // Future-ready hospital subscription & payment system tables (disabled by default)
    @$mysqli->query("
        CREATE TABLE IF NOT EXISTS `subscription_plans` (
            `id` INT AUTO_INCREMENT PRIMARY KEY,
            `name` VARCHAR(100) NOT NULL,
            `price_inr` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            `duration_days` INT NOT NULL DEFAULT 30,
            `features` TEXT NULL DEFAULT NULL,
            `is_active` TINYINT(1) NOT NULL DEFAULT 1,
            `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");

    $planCnt = @$mysqli->query("SELECT COUNT(*) AS c FROM `subscription_plans`");
    if ($planCnt && ($pr = $planCnt->fetch_assoc()) && (int)$pr['c'] === 0) {
        @$mysqli->query("
            INSERT INTO `subscription_plans` (`name`, `price_inr`, `duration_days`, `features`, `is_active`) VALUES
            ('Free / Trial', 0.00, 30, 'Hospital profile, doctor management, token queue', 1),
            ('Standard Monthly', 999.00, 30, 'Unlimited doctors, lab reports, priority support', 1),
            ('Hospital Pro Annual', 9999.00, 365, 'All features + analytics + custom branding', 1)
        ");
    }

    @$mysqli->query("
        CREATE TABLE IF NOT EXISTS `hospital_subscriptions` (
            `id` INT AUTO_INCREMENT PRIMARY KEY,
            `hospital_id` INT NOT NULL,
            `plan_name` VARCHAR(100) NOT NULL DEFAULT 'Free / Trial',
            `amount` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            `currency` VARCHAR(10) NOT NULL DEFAULT 'INR',
            `status` ENUM('trial','active','past_due','cancelled') NOT NULL DEFAULT 'trial',
            `payment_gateway` VARCHAR(40) NOT NULL DEFAULT 'manual',
            `payment_ref` VARCHAR(120) NULL DEFAULT NULL,
            `starts_at` DATE NULL DEFAULT NULL,
            `ends_at` DATE NULL DEFAULT NULL,
            `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY `uniq_hospital_sub` (`hospital_id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");

    @$mysqli->query("
        CREATE TABLE IF NOT EXISTS `billing_settings` (
            `setting_key` VARCHAR(64) PRIMARY KEY,
            `setting_value` VARCHAR(255) NOT NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");

    @$mysqli->query("
        INSERT IGNORE INTO `billing_settings` (`setting_key`, `setting_value`) VALUES
        ('subscriptions_enabled', '0'),
        ('payment_gateway', 'manual'),
        ('currency', 'INR')
    ");

    if (function_exists('chr_mark_schema_ready')) {
        chr_mark_schema_ready('dpdp_v2');
    }
}
