<?php
/**
 * Example database configuration for Justice Data Viz (Slice 0 fit test).
 *
 * DO NOT place real credentials in this repository or inside any web root.
 * On Hostinger, create this file outside the repo and outside public_html, e.g.:
 *   /home/<hostinger_user>/domains/test.justicedataviz.com/jdv-test-config.php
 * (sits beside public_html, never inside it; pass JDV_DB_CONFIG for CLI cron scripts).
 */
return [
    'host' => '127.0.0.1',
    'database' => 'CHANGE_ME_DB_NAME',
    'username' => 'CHANGE_ME_DB_USER',
    'password' => 'CHANGE_ME_DB_PASSWORD',
    'charset' => 'utf8mb4',
    'admin' => [
        'password_hash' => 'CHANGE_ME',
        'code_root' => 'CHANGE_ME',
        'data_dir' => 'CHANGE_ME',
        'pending_dir' => 'CHANGE_ME',
        'php_binary' => 'CHANGE_ME',
    ],
];
