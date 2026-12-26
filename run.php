<?php
// run.php - main entry point
// Usage:
//   php run.php --all
//   php run.php --compteur
//   php run.php --pointeuse
//   php run.php --all --force-mail-test
require_once __DIR__ . '/app/common.php';
require_once __DIR__ . '/app/compteur_runner.php';
require_once __DIR__ . '/app/compteur_health.php';
require_once __DIR__ . '/app/pointeuse_runner.php';
require_once __DIR__ . '/app/PointeuseTimeSync.php';
require_once __DIR__ . '/app/Mailer.php';

function cli_option(array $args, string $name): ?string {
    foreach ($args as $i => $arg) {
        if ($arg === $name) return $args[$i + 1] ?? null;
        if (strpos($arg, $name . '=') === 0) return substr($arg, strlen($name) + 1);
    }
    return null;
}

$cfg = app_load_config();
$log = $cfg['log_file'] ?? (__DIR__ . '/app/logs/app.log');
ensure_dir(dirname($log));

$argvList = $_SERVER['argv'] ?? [];
$args = array_slice($argvList, 1);
$doCompteur = in_array('--compteur', $args, true) || in_array('--all', $args, true) || empty($args);
$doPointeuse = in_array('--pointeuse', $args, true) || in_array('--all', $args, true) || empty($args);
$testMail = in_array('--test-mail', $args, true);
$doHealth = in_array('--compteur-health', $args, true);
$doPointeuseHealth = in_array('--pointeuse-health', $args, true);
$doNetworkCheck = in_array('--network-check', $args, true);
$doTimeSync = in_array('--pointeuse-time-sync', $args, true);
$forceTimeSync = in_array('--force-time-sync', $args, true);
$singleDate = cli_option($args, '--date');
$startDate = cli_option($args, '--start') ?? cli_option($args, '--date-from');
$endDate = cli_option($args, '--end') ?? cli_option($args, '--date-to');
if ($singleDate !== null && $startDate === null && $endDate === null) {
    $startDate = $singleDate;
    $endDate = $singleDate;
}

if (empty($args)) {
    // default: run both
    $doCompteur = true; $doPointeuse = true;
}

app_log('========== RUN START ==========', $log);
app_log('Args: ' . implode(' ', $args), $log);
$results = ['started_at' => date('Y-m-d H:i:s')];

if ($testMail) {
    $mailer = new Mailer($cfg['smtp'] ?? []);
    $r = $mailer->send('Test SMTP - Compteur/Pointeuse Monitor', "Ceci est un test.\nDate: " . date('Y-m-d H:i:s') . "\n");
    $results['mail_test'] = $r;
    echo json_encode($results, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL;
    exit($r['ok'] ? 0 : 1);
}

if (in_array('--status-mail-once', $args, true) || in_array('--status-mail-once-dry-run', $args, true)) {
    require_once __DIR__ . '/app/StatusMailOnce.php';
    $dry = in_array('--status-mail-once-dry-run', $args, true);
    $r = status_mail_once_send($cfg, $dry);
    $results['status_mail_once'] = $r;
    foreach ($r['items'] as $it) {
        echo strtoupper($it['kind']) . ' | ' . $it['name'] . ' | ' . implode(', ', $it['to']) . ' | ' . ($it['ok'] ? 'OK' : 'FAIL ' . $it['error']) . ' | ' . $it['subject'] . "\n";
    }
    echo 'SUMMARY: ' . json_encode($r['groups']) . " sent={$r['sent']} failed={$r['failed']} dry_run=" . ($dry ? 'yes' : 'no') . "\n";
    exit($r['ok'] ? 0 : 1);
}

if ($doNetworkCheck) {
    $results['network_check'] = network_diagnostics($cfg);
    network_save_diagnostics($results['network_check']);
    echo json_encode($results, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL;
    exit(0);
}

if ($doTimeSync) {
    $results['pointeuse_time_sync'] = pointeuse_time_sync_run($cfg, null, $forceTimeSync);
    echo json_encode($results, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL;
    exit(0);
}

if ($doHealth) {
    try {
        $results['compteur_health'] = compteur_health_run($cfg);
    } catch (Throwable $e) {
        app_log('[COMPTEUR-HEALTH][FATAL] ' . $e->getMessage() . "\n" . $e->getTraceAsString(), $log);
        $results['compteur_health'] = ['ok'=>false,'error'=>$e->getMessage()];
    }
}
if ($doPointeuseHealth) {
    try {
        $results['pointeuse_health'] = pointeuse_health_run($cfg);
    } catch (Throwable $e) {
        app_log('[POINTEUSE-HEALTH][FATAL] ' . $e->getMessage() . "\n" . $e->getTraceAsString(), $log);
        $results['pointeuse_health'] = ['ok'=>false,'error'=>$e->getMessage()];
    }
}
if ($doCompteur) {
    try {
        $results['compteur'] = compteur_run($cfg, ['start_date'=>$startDate, 'end_date'=>$endDate]);
    } catch (Throwable $e) {
        app_log('[COMPTEUR][FATAL] ' . $e->getMessage() . "\n" . $e->getTraceAsString(), $log);
        $results['compteur'] = ['ok'=>false,'error'=>$e->getMessage()];
    }
}
if ($doPointeuse) {
    try {
        $results['pointeuse'] = pointeuse_run($cfg);
    } catch (Throwable $e) {
        app_log('[POINTEUSE][FATAL] ' . $e->getMessage() . "\n" . $e->getTraceAsString(), $log);
        $results['pointeuse'] = ['ok'=>false,'error'=>$e->getMessage()];
    }
}

$results['finished_at'] = date('Y-m-d H:i:s');
app_log('========== RUN END ==========', $log);
echo json_encode($results, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL;
