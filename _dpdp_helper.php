<?php
if (basename($_SERVER['SCRIPT_FILENAME'] ?? '') === basename(__FILE__)) {
    http_response_code(404);
    exit;
}

function ensure_dpdp_schema(mysqli $mysqli): void {
    static $checked = false;
    if ($checked || (function_exists('chr_schema_is_ready') && chr_schema_is_ready('dpdp_v1'))) return;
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
            `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");
    if (function_exists('chr_mark_schema_ready')) {
        chr_mark_schema_ready('dpdp_v1');
    }
}
