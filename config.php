<?php
// config.php - default config. Create config.local.php (or use UI) to override.
$defaults = [
    'timezone' => 'auto',

    'database' => [
        'file' => __DIR__ . '/app/data/monitor.sqlite',
    ],

    // SMTP settings
    'smtp' => [
        'host' => 'smtp.example.com',
        'port' => 587, // 587 = STARTTLS, 465 = SSL, 25 = plain
        'encryption' => 'tls', // tls | ssl | none
        'username' => 'user@example.com',
        'password' => 'CHANGE_ME',
        'from_email' => 'user@example.com',
        'from_name' => 'Monitoring Compteurs/Pointeuses',
        'to' => [
            'h.erziki@safari.ma',
        ],
        'timeout' => 15,
    ],

    // Compteur extraction
    'compteur' => [
        'enabled' => true,
        // past 7 days ending "today" at 00:00:00
        'days_back' => 7,
        'granularity' => 'Hour',
        'output_dir' => __DIR__ . '/app/output/compteur',
        'state_file' => __DIR__ . '/app/data/compteur_state.json',
        // use the original compteur list from variables.php (NOT MODIFIED)
        'variables_file' => __DIR__ . '/variables.php',
        'function_file' => __DIR__ . '/function.php',
        'custom_file' => __DIR__ . '/app/data/compteurs_custom.php',
        'port' => 80,
        'connect_timeout' => 3,
    ],

    'hourly_check' => [
        'enabled' => true,
        'state_file' => __DIR__ . '/app/data/compteur_health_state.json',
        'send_alerts' => true,
        'send_hourly_summary' => false,
    ],

    'hourly_pointeuse_check' => [
        'enabled' => true,
        'state_file' => __DIR__ . '/app/data/pointeuse_health_state.json',
        'send_alerts' => true,
        'send_hourly_summary' => false,
    ],

    // Pointeuse monitoring / extraction
    'pointeuse' => [
        'enabled' => true,
        'devices_file' => __DIR__ . '/app/data/pointeuses.json',
        'default_devices_file' => __DIR__ . '/app/defaults/pointeuses.default.json',
        'store_emails_file' => __DIR__ . '/app/defaults/store_emails.json',
        'store_emails_override_file' => __DIR__ . '/app/data/store_emails_overrides.json',
        'output_dir' => __DIR__ . '/app/output/pointeuse',
        'state_file' => __DIR__ . '/app/data/pointeuse_state.json',
        'connect_timeout' => 5, // seconds for port check
        'extract_on_check' => true, // try to pull attendance when online
        'days_back' => 7,
        'time_sync' => [
            'enabled' => true,
            'max_drift_seconds' => 60,
            'cooldown_minutes' => 30,
            'verify_after_set' => true,
            'on_health' => true,
            'on_extract' => true,
            'state_file' => __DIR__ . '/app/data/pointeuse_time_sync_state.json',
        ],
    ],

    // Alerting
    'alerts' => [
        // pointeuse DOWN/UP notifications to admin + boutique email from pointeuse.store_emails_file
        'pointeuse_store_notify' => true,
        // one DOWN mail per outage (admin + store for pointeuse, admin only for compteur) + one UP mail on recovery
        'pointeuse_repeat_offline' => true,
        'pointeuse_repeat_offline_minutes' => 240,
        'compteur_repeat_offline' => false,
        'pointeuse_excluded_stores' => [],
        'admin_email' => 'h.erziki@safari.ma',
        'admin_name' => 'HAMZA ERZIKI',
        // DOWN alerts are sent immediately any hour; 4h "still down" pointeuse reminders only inside the work window (local Morocco time)
        'work_window' => [
            'enabled' => true,
            'start_hour' => 10,
            'end_hour' => 22,
        ],
        // send "recovered" email when device comes back online
        'notify_recovery' => true,
        'repeat_offline_minutes' => 60,
        'suppress_when_network_down' => true,
        'retention_days' => 30,
    ],

    // Installation follow-up registry (new stores / replacements / comments)
    'registry_file' => __DIR__ . '/app/data/device_registry.json',

    'log_file' => __DIR__ . '/app/logs/app.log',
];

// Local config locations (first found wins for loading; save uses canonical)
$localCandidates = [
    __DIR__ . '/config.local.php',
    __DIR__ . '/app/data/config.local.php',
];
$localFile = null;
foreach ($localCandidates as $candidate) {
    if (file_exists($candidate)) { $localFile = $candidate; break; }
}
if (!defined('APP_CONFIG_LOCAL_PATH')) {
    // Canonical save path: prefer existing, else root file, else data dir when present
    $savePath = $localFile ?? __DIR__ . '/config.local.php';
    if ($localFile === null && is_dir(__DIR__ . '/app/data')) {
        $savePath = __DIR__ . '/app/data/config.local.php';
    }
    define('APP_CONFIG_LOCAL_PATH', $savePath);
}

if ($localFile !== null) {
    $local = require $localFile;
    if (is_array($local)) {
        $merge = function($a, $b) use (&$merge) {
            foreach ($b as $k => $v) {
                if (is_array($v) && isset($a[$k]) && is_array($a[$k]) && array_keys($v) !== range(0, count($v)-1)) {
                    $a[$k] = $merge($a[$k], $v);
                } else {
                    $a[$k] = $v;
                }
            }
            return $a;
        };
        $defaults = $merge($defaults, $local);
    }
}
return $defaults;
