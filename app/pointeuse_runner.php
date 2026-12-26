<?php
// app/pointeuse_runner.php
require_once __DIR__ . '/common.php';
require_once __DIR__ . '/Mailer.php';
require_once __DIR__ . '/PointeuseNotifier.php';
require_once __DIR__ . '/PointeuseTimeSync.php';
require_once __DIR__ . '/PointeuseMailTemplate.php';
require_once __DIR__ . '/ZKTecoClient.php';

function pointeuse_check_port(string $ip, int $port, int $timeout): array {
    return app_port_probe($ip, $port, $timeout);
}

function pointeuse_health_run(array $cfg, ?string $onlyKey = null): array {
    $p = $cfg['pointeuse'] ?? [];
    $h = $cfg['hourly_pointeuse_check'] ?? [];
    $log = $cfg['log_file'] ?? (__DIR__ . '/logs/app.log');
    if (empty($h['enabled'])) { app_log('[POINTEUSE-HEALTH] disabled', $log); return ['ok'=>true,'skipped'=>true]; }
    if (empty($p['enabled'])) { app_log('[POINTEUSE-HEALTH] pointeuse disabled', $log); return ['ok'=>true,'skipped'=>true]; }

    $devices = read_json_file($p['devices_file'], []);
    if (empty($devices) && !empty($p['default_devices_file'])) {
        $devices = read_json_file($p['default_devices_file'], []);
        if (!empty($devices)) {
            @write_json_file($p['devices_file'], $devices);
            app_log('[POINTEUSE-HEALTH] loaded default devices from ' . $p['default_devices_file'], $log);
        }
    }
    if (empty($devices)) {
        app_log('[POINTEUSE-HEALTH] no devices configured in ' . ($p['devices_file'] ?? ''), $log);
        return ['ok'=>false,'error'=>'No devices configured','devices'=>[]];
    }
    $deduped = app_dedupe_pointeuse_devices($devices);
    if (count($deduped) !== count($devices)) {
        @write_json_file($p['devices_file'], $deduped);
        app_log('[POINTEUSE-HEALTH] removed ' . (count($devices) - count($deduped)) . ' duplicate device(s)', $log);
    }
    $devices = $deduped;

    $unique = [];
    foreach ($devices as $dev) {
        $key = trim((string)($dev['ip'] ?? '')) . ':' . (int)($dev['port'] ?? 4370) . '|' . trim((string)($dev['machineNo'] ?? ''));
        if (!isset($unique[$key])) $unique[$key] = $dev;
    }
    $devices = array_values($unique);

    $stateFile = $h['state_file'] ?? (__DIR__ . '/data/pointeuse_health_state.json');
    $state = read_json_file($stateFile, ['devices'=>[], 'runs'=>[]]);
    $devicesState = &$state['devices'];
    alerts_merge_shared_flags('pointeuse', $devicesState);
    app_cleanup_removed_pointeuse_states($devicesState);
    $now = date('Y-m-d H:i:s');
    $inWindow = alerts_work_window_active($cfg, $now);
    $sendAlerts = !empty($h['send_alerts']);
    $sendSummary = !empty($h['send_hourly_summary']) && $inWindow;
    $suppressNetworkAlerts = !array_key_exists('suppress_when_network_down', $cfg['alerts'] ?? [])
        || !empty($cfg['alerts']['suppress_when_network_down']);
    $timeout = (int)($p['connect_timeout'] ?? 5);
    $tsCfg = pointeuse_time_sync_settings($cfg);
    $timeSyncEnabled = !empty($tsCfg['enabled']) && !empty($tsCfg['on_health']);
    $timeSyncFile = $tsCfg['state_file'];
    $timeSyncState = $timeSyncEnabled ? read_json_file($timeSyncFile, ['devices'=>[], 'runs'=>[]]) : null;

    $okList = [];
    $koList = [];
    $alerts = [];
    $reminders = [];
    $recoveries = [];
    $suppressed = 0;
    $mailResults = [];

    foreach ($devices as $dev) {
        $id = (string)($dev['id'] ?? $dev['machineNo'] ?? $dev['name'] ?? uniqid('dev_'));
        $name = $dev['name'] ?? $id;
        $ip = trim((string)($dev['ip'] ?? ''));
        $port = (int)($dev['port'] ?? 4370);
        $machineNo = (string)($dev['machineNo'] ?? '');
        $key = $ip . ':' . $port . '|' . $machineNo;
        if ($onlyKey !== null && $key !== $onlyKey) continue;
        $prev = $devicesState[$key] ?? ['status'=>null,'last_alert_at'=>null];
        $item = ['id'=>$id,'name'=>$name,'ip'=>$ip,'port'=>$port,'machineNo'=>$machineNo];

        if ($ip === '') {
            $item['error'] = 'missing IP';
            $koList[] = $item;
        } else {
            $check = pointeuse_check_port($ip, $port, $timeout);
            $item['ping_ms'] = $check['ms'] ?? null;
            if (!empty($check['ok'])) {
                $item['error'] = null;
                $okList[] = $item;
                if (alerts_should_send_recovery($prev, $cfg)) $recoveries[] = $item;
                $devicesState[$key] = array_merge($prev, [
                    'status'=>'ok','alerted'=>false,'name'=>$name,'checked_at'=>$now,'last_check_at'=>$now,
                    'last_ok_at'=>$now,'last_error'=>null,'ping_ms'=>$check['ms'] ?? null,
                ]);
                if ($timeSyncEnabled) {
                    $ts = pointeuse_time_sync_one($dev, $cfg, false, $timeSyncState, $timeSyncFile);
                    $item['time_sync'] = $ts;
                    $devicesState[$key]['time_sync'] = [
                        'device_time'=>$ts['device_time'], 'drift_seconds'=>$ts['drift_seconds'],
                        'action'=>$ts['action'], 'checked_at'=>$ts['checked_at'], 'error'=>$ts['error'] ?? null,
                    ];
                }
                app_log("[POINTEUSE-HEALTH][OK] $name ($ip:$port) ms={$check['ms']}", $log);
                continue;
            }
            $item['error'] = $check['error'] ?? 'unreachable';
            $koList[] = $item;
        }

        $shouldAlert = alerts_should_send_down($prev, $cfg, $inWindow);
        $devicesState[$key] = array_merge($prev, [
            'status'=>'ko','name'=>$name,'checked_at'=>$now,'last_check_at'=>$now,
            'last_ko_at'=>$now,'last_error'=>$item['error'],
        ]);
        if ($shouldAlert && $suppressNetworkAlerts && network_path_is_down(network_path_for_ip($ip))) {
            $shouldAlert = false;
            $suppressed++;
        }
        if ($shouldAlert) {
            $alerts[] = $item;
            $devicesState[$key]['last_alert_at'] = $now;
            $devicesState[$key]['alerted'] = true;
        } else {
            $shouldReminder = alerts_should_send_reminder($devicesState[$key], $cfg, $inWindow);
            if ($shouldReminder && $suppressNetworkAlerts && network_path_is_down(network_path_for_ip($ip))) {
                $shouldReminder = false;
                $suppressed++;
            }
            if ($shouldReminder) {
                $reminders[] = $item;
                $devicesState[$key]['last_alert_at'] = $now;
            }
        }
        app_log("[POINTEUSE-HEALTH][KO] $name ($ip:$port) err={$item['error']}" . ($shouldAlert || !empty($shouldReminder) ? '' : ' [alert suppressed]'), $log);
    }

    $summary = [
        'run_at'=>$now,
        'ok_count'=>count($okList),
        'ko_count'=>count($koList),
        'total'=>count($okList) + count($koList),
        'ok'=>$okList,
        'ko'=>$koList,
        'alerts_sent'=>$alerts,
        'reminders_sent'=>$reminders,
        'recoveries_sent'=>$recoveries,
        'alerts_suppressed'=>$suppressed,
    ];
    if ($onlyKey === null) {
        $state['last_run_at'] = $now;
        $state['last_summary'] = $summary;
        $runs = $state['runs'] ?? [];
        array_unshift($runs, ['run_at'=>$now,'ok'=>count($okList),'ko'=>count($koList),'total'=>$summary['total']]);
        $state['runs'] = array_slice($runs, 0, 168);
    }
    write_json_file($stateFile, $state);

    $mailer = new Mailer($cfg['smtp'] ?? []);
    $storeNotify = !empty($cfg['alerts']['pointeuse_store_notify']);
    if ($sendAlerts && !empty($alerts)) {
        if ($storeNotify) {
            $mailResults['offline'] = pointeuse_aggregate_mail_results(pointeuse_send_status_mails($mailer, $alerts, 'offline', $cfg, $log, 'POINTEUSE-HEALTH'));
        } else {
            $tpl = pointeuse_mail_batch('offline', $alerts, $cfg, $now);
            $mailResults['offline'] = $mailer->sendHtml($tpl['subject'], $tpl['html'], $tpl['text']);
            app_log('[POINTEUSE-HEALTH] Alert mail: ' . json_encode($mailResults['offline']), $log);
        }
    }
    if ($sendAlerts && !empty($reminders)) {
        if ($storeNotify) {
            $mailResults['reminder'] = pointeuse_aggregate_mail_results(pointeuse_send_status_mails($mailer, $reminders, 'reminder', $cfg, $log, 'POINTEUSE-HEALTH'));
        } else {
            $tpl = pointeuse_mail_batch('offline', $reminders, $cfg, $now);
            $mailResults['reminder'] = $mailer->sendHtml($tpl['subject'], $tpl['html'], $tpl['text'], pointeuse_admin_recipients($cfg));
            app_log('[POINTEUSE-HEALTH] Reminder mail: ' . json_encode($mailResults['reminder']), $log);
        }
    }
    if ($sendAlerts && !empty($recoveries)) {
        if ($storeNotify) {
            $mailResults['recovery'] = pointeuse_aggregate_mail_results(pointeuse_send_status_mails($mailer, $recoveries, 'recovery', $cfg, $log, 'POINTEUSE-HEALTH'));
        } else {
            $tpl = pointeuse_mail_batch('recovery', $recoveries, $cfg, $now);
            $mailResults['recovery'] = $mailer->sendHtml($tpl['subject'], $tpl['html'], $tpl['text']);
            app_log('[POINTEUSE-HEALTH] Recovery mail: ' . json_encode($mailResults['recovery']), $log);
        }
    }
    if ($sendSummary) {
        $all = [];
        foreach ($okList as $o) $all[] = array_merge($o, ['ok'=>true]);
        foreach ($koList as $k) $all[] = array_merge($k, ['ok'=>false]);
        $tpl = pointeuse_mail_batch('summary', $all, $cfg, $now);
        $tpl['subject'] = '[POINTEUSE-HORAIRE] Etat horaire - ' . count($okList) . ' OK / ' . count($koList) . ' KO';
        $mailResults['summary'] = $mailer->sendHtml($tpl['subject'], $tpl['html'], $tpl['text']);
        app_log('[POINTEUSE-HEALTH] Summary mail: ' . json_encode($mailResults['summary']), $log);
    }

    $summary['mail_results'] = $mailResults;
    if ($onlyKey === null) {
        $state['last_summary'] = $summary;
        write_json_file($stateFile, $state);
        db_record_run('pointeuse_health', $summary, $cfg);
    }
    db_record_states('pointeuse', $devicesState);
    db_record_mail_results('pointeuse_health', $alerts, $recoveries, $mailResults, $cfg);
    return $summary;
}

function pointeuse_run(array $cfg): array {
    $p = $cfg['pointeuse'] ?? [];
    $log = $cfg['log_file'] ?? (__DIR__ . '/logs/app.log');
    if (empty($p['enabled'])) { app_log('[POINTEUSE] disabled', $log); return ['ok'=>true,'skipped'=>true]; }

    $devices = read_json_file($p['devices_file'], []);
    if (empty($devices) && !empty($p['default_devices_file'])) {
        $devices = read_json_file($p['default_devices_file'], []);
        if (!empty($devices)) { @write_json_file($p['devices_file'], $devices); app_log('[POINTEUSE] loaded default devices from ' . $p['default_devices_file'], $log); }
    }
    if (empty($devices)) {
        app_log('[POINTEUSE] no devices configured in ' . ($p['devices_file'] ?? ''), $log);
        return ['ok'=>false,'error'=>'No devices configured','devices'=>[]];
    }
    $deduped = app_dedupe_pointeuse_devices($devices);
    if (count($deduped) !== count($devices)) {
        @write_json_file($p['devices_file'], $deduped);
        app_log('[POINTEUSE] removed ' . (count($devices) - count($deduped)) . ' duplicate device(s)', $log);
    }
    $devices = $deduped;

    $state = read_json_file($p['state_file'], ['devices' => [], 'runs' => []]);
    $devicesState = &$state['devices'];
    alerts_merge_shared_flags('pointeuse', $devicesState);
    app_cleanup_removed_pointeuse_states($devicesState);
    $now = date('Y-m-d H:i:s');
    $inWindow = alerts_work_window_active($cfg, $now);
    $timeout = (int)($p['connect_timeout'] ?? 5);
    $daysBack = max(1, (int)($p['days_back'] ?? 7));
    $cutoff = (new DateTime('today'))->modify('-'.$daysBack.' days')->format('Y-m-d 00:00:00');
    $tsCfg = pointeuse_time_sync_settings($cfg);
    $timeSyncEnabled = !empty($tsCfg['enabled']) && !empty($tsCfg['on_extract']);
    $timeSyncFile = $tsCfg['state_file'];
    $timeSyncState = $timeSyncEnabled ? read_json_file($timeSyncFile, ['devices'=>[], 'runs'=>[]]) : null;

    $alerts = [];
    $reminders = [];
    $recoveries = [];
    $results = [];
    $okCount = 0; $koCount = 0;

    foreach ($devices as $dev) {
        $id = (string)($dev['id'] ?? $dev['machineNo'] ?? $dev['name'] ?? uniqid('dev_'));
        $name = $dev['name'] ?? $id;
        $ip = $dev['ip'] ?? '';
        $port = (int)($dev['port'] ?? 4370);
        $machineNo = $dev['machineNo'] ?? '';
        $key = $ip . ':' . $port . '|' . $machineNo;

        if ($ip === '') {
            $results[] = ['id'=>$id,'name'=>$name,'ip'=>$ip,'port'=>$port,'status'=>'ko','error'=>'missing IP'];
            $koCount++; continue;
        }

        $check = pointeuse_check_port($ip, $port, $timeout);
        $prev = $devicesState[$key] ?? ['status'=>null,'last_alert_at'=>null];
        $entry = [
            'id'=>$id,'name'=>$name,'ip'=>$ip,'port'=>$port,'machineNo'=>$machineNo,
            'checked_at'=>$now,'ping_ms'=>$check['ms'] ?? null,
        ];

        if ($check['ok']) {
            $okCount++;
            $entry['status'] = 'ok';
            $entry['error'] = null;
            // attempt extraction
            $extract = ['ok'=>false,'skipped'=>true];
            if (!empty($p['extract_on_check'])) {
                $extract = pointeuse_extract_device($ip, $port, $timeout, $cutoff, $p['output_dir'], $id, $name, $log);
            }
            $entry['extract'] = $extract;
            if ($timeSyncEnabled) {
                $ts = pointeuse_time_sync_one($dev, $cfg, false, $timeSyncState, $timeSyncFile);
                $entry['time_sync'] = $ts;
            }

            if (alerts_should_send_recovery($prev, $cfg)) {
                $recoveries[] = ['id'=>$id,'name'=>$name,'ip'=>$ip,'port'=>$port];
            }
            $devicesState[$key] = array_merge($prev, [
                'status'=>'ok','alerted'=>false,'last_ok_at'=>$now,'last_check_at'=>$now,'checked_at'=>$now,'last_seen_name'=>$name,
                'last_error'=>null,'last_extract'=>$extract['summary'] ?? null,'name'=>$name,'ip'=>$ip,'port'=>$port,'machineNo'=>$machineNo,
            ]);
            if (!empty($entry['time_sync'])) {
                $ts = $entry['time_sync'];
                $devicesState[$key]['time_sync'] = [
                    'device_time'=>$ts['device_time'], 'drift_seconds'=>$ts['drift_seconds'],
                    'action'=>$ts['action'], 'checked_at'=>$ts['checked_at'], 'error'=>$ts['error'] ?? null,
                ];
            }
            app_log("[POINTEUSE][OK] $name ($ip:$port) ms={$check['ms']}", $log);
        } else {
            $koCount++;
            $entry['status'] = 'ko';
            $entry['error'] = $check['error'] ?? 'unreachable';
            $shouldAlert = alerts_should_send_down($prev, $cfg, $inWindow);
            $devicesState[$key] = array_merge($prev, [
                'status'=>'ko','last_ko_at'=>$now,'last_check_at'=>$now,'checked_at'=>$now,'last_seen_name'=>$name,'last_error'=>$entry['error'],'name'=>$name,'ip'=>$ip,'port'=>$port,'machineNo'=>$machineNo,
            ]);
            $suppressNetworkAlerts = !array_key_exists('suppress_when_network_down', $cfg['alerts'] ?? [])
                || !empty($cfg['alerts']['suppress_when_network_down']);
            if ($shouldAlert && $suppressNetworkAlerts && network_path_is_down(network_path_for_ip($ip))) {
                $shouldAlert = false;
            }
            if ($shouldAlert) {
                $alerts[] = ['id'=>$id,'name'=>$name,'ip'=>$ip,'port'=>$port,'error'=>$entry['error']];
                $devicesState[$key]['last_alert_at'] = $now;
                $devicesState[$key]['alerted'] = true;
            } else {
                $shouldReminder = alerts_should_send_reminder($devicesState[$key], $cfg, $inWindow);
                if ($shouldReminder && $suppressNetworkAlerts && network_path_is_down(network_path_for_ip($ip))) {
                    $shouldReminder = false;
                }
                if ($shouldReminder) {
                    $reminders[] = ['id'=>$id,'name'=>$name,'ip'=>$ip,'port'=>$port,'error'=>$entry['error']];
                    $devicesState[$key]['last_alert_at'] = $now;
                }
            }
            app_log("[POINTEUSE][KO] $name ($ip:$port) err={$entry['error']}" . ($shouldAlert || !empty($shouldReminder) ? '' : ' [alert suppressed]'), $log);
        }
        $results[] = $entry;
    }

    // save run summary
    $run = [
        'run_at'=>$now,'ok_count'=>$okCount,'ko_count'=>$koCount,'total'=>count($devices),
        'results'=>$results,
    ];
    $ts = date('Ymd_His');
    $outDir = rtrim($p['output_dir'], '/\\') . '/' . $ts;
    ensure_dir($outDir);
    write_json_file($outDir . '/summary.json', $run);

    $state['last_run_at'] = $now;
    $state['last_summary'] = ['run_at'=>$now,'ok_count'=>$okCount,'ko_count'=>$koCount,'total'=>count($devices),'output'=>$outDir];
    $runs = $state['runs'] ?? [];
    array_unshift($runs, $state['last_summary']);
    $state['runs'] = array_slice($runs, 0, 50);
    write_json_file($p['state_file'], $state);

    // Alerts
    $mailer = new Mailer($cfg['smtp'] ?? []);
    $mailResults = [];
    $storeNotify = !empty($cfg['alerts']['pointeuse_store_notify']);
    if (!empty($alerts)) {
        if ($storeNotify) {
            $mailResults['offline'] = pointeuse_aggregate_mail_results(pointeuse_send_status_mails($mailer, $alerts, 'offline', $cfg, $log, 'POINTEUSE'));
        } else {
            $tpl = pointeuse_mail_batch('offline', $alerts, $cfg, $now);
            $mailResults['offline'] = $mailer->sendHtml($tpl['subject'], $tpl['html'], $tpl['text']);
            app_log('[POINTEUSE] Alert mail offline: ' . json_encode($mailResults['offline']), $log);
        }
    }
    if (!empty($reminders)) {
        if ($storeNotify) {
            $mailResults['reminder'] = pointeuse_aggregate_mail_results(pointeuse_send_status_mails($mailer, $reminders, 'reminder', $cfg, $log, 'POINTEUSE'));
        } else {
            $tpl = pointeuse_mail_batch('offline', $reminders, $cfg, $now);
            $mailResults['reminder'] = $mailer->sendHtml($tpl['subject'], $tpl['html'], $tpl['text'], pointeuse_admin_recipients($cfg));
            app_log('[POINTEUSE] Reminder mail: ' . json_encode($mailResults['reminder']), $log);
        }
    }
    if (!empty($recoveries)) {
        if ($storeNotify) {
            $mailResults['recovery'] = pointeuse_aggregate_mail_results(pointeuse_send_status_mails($mailer, $recoveries, 'recovery', $cfg, $log, 'POINTEUSE'));
        } else {
            $tpl = pointeuse_mail_batch('recovery', $recoveries, $cfg, $now);
            $mailResults['recovery'] = $mailer->sendHtml($tpl['subject'], $tpl['html'], $tpl['text']);
            app_log('[POINTEUSE] Recovery mail: ' . json_encode($mailResults['recovery']), $log);
        }
    }

    $run['alerts_sent'] = $alerts;
    $run['reminders_sent'] = $reminders;
    $run['recoveries_sent'] = $recoveries;
    $run['mail_results'] = $mailResults;
    $run['output_dir'] = $outDir;

    $stableDir = rtrim($p['output_dir'], '/\\') . '/latest';
    $dailyDir = rtrim($p['output_dir'], '/\\') . '/daily/' . date('Y-m-d');
    ensure_dir($stableDir);
    ensure_dir($dailyDir);
    ensure_dir($stableDir . '/attendance');
    ensure_dir($dailyDir . '/attendance');
    $attendanceSrc = rtrim($p['output_dir'], '/\\') . '/attendance';
    foreach (glob($attendanceSrc . '/*.csv') ?: [] as $csvFile) {
        $csvName = basename($csvFile);
        @copy($csvFile, $stableDir . '/attendance/' . $csvName);
        @copy($csvFile, $dailyDir . '/attendance/' . $csvName);
    }
    $run['stable_dir'] = $stableDir;
    $run['daily_dir'] = $dailyDir;
    $run['stable_files'] = [
        'summary.json' => $stableDir . '/summary.json',
        'attendance' => $stableDir . '/attendance',
    ];
    foreach ([$outDir, $stableDir, $dailyDir] as $summaryDir) {
        write_json_file($summaryDir . '/summary.json', $run);
    }
    $state['last_summary']['stable_dir'] = $stableDir;
    $state['last_summary']['daily_dir'] = $dailyDir;
    write_json_file($p['state_file'], $state);
    $csvPaths = [];
    foreach ($results as $result) {
        if (!empty($result['extract']['file']) && is_string($result['extract']['file'])) $csvPaths[] = $result['extract']['file'];
    }
    $runId = db_record_run('pointeuse', $run, $cfg);
    db_record_attendance_rows($runId, $csvPaths);
    db_record_states('pointeuse', $devicesState);
    db_record_mail_results('pointeuse', $alerts, $recoveries, $mailResults, $cfg);
    return $run;
}

function pointeuse_extract_device(string $ip, int $port, int $timeout, string $cutoff, string $outputDir, string $id, string $name, string $log): array {
    $client = new ZKTecoClient($ip, $port, $timeout);
    if (!$client->connect()) {
        $err = $client->lastError ?: 'connect failed';
        app_log("[POINTEUSE][EXTRACT][KO] $name ($ip:$port) $err", $log);
        return ['ok'=>false,'error'=>$err,'summary'=>['error'=>$err]];
    }
    try {
        $res = $client->getAttendance();
        $client->enableDevice();
        $client->disconnect();
    } catch (Throwable $e) {
        try { $client->disconnect(); } catch (Throwable $e2) {}
        app_log("[POINTEUSE][EXTRACT][KO] $name ($ip:$port) " . $e->getMessage(), $log);
        return ['ok'=>false,'error'=>$e->getMessage(),'summary'=>['error'=>$e->getMessage()]];
    }
    if (empty($res['ok'])) {
        return ['ok'=>false,'error'=>$res['error'] ?? 'unknown','summary'=>['error'=>$res['error'] ?? 'unknown']];
    }
    $logs = $res['logs'] ?? [];
    // filter last N days
    $filtered = [];
    foreach ($logs as $row) {
        $ts = $row['timestamp'] ?? '';
        if ($ts >= $cutoff) $filtered[] = $row;
    }
    // sort by timestamp
    usort($filtered, function($a,$b){ return strcmp($a['timestamp'] ?? '', $b['timestamp'] ?? ''); });

    $dir = rtrim($outputDir, '/\\') . '/attendance';
    ensure_dir($dir);
    $safe = slugify($name . '_' . $ip);
    $csv = $dir . '/' . $safe . '.csv';
    $fp = fopen($csv, 'w');
    fputcsv($fp, ['device_id','device_name','ip','port','user_id','timestamp','status','punch']);
    foreach ($filtered as $row) {
        fputcsv($fp, [$id,$name,$ip,$port,$row['user_id'] ?? '',$row['timestamp'] ?? '',$row['status'] ?? '',$row['punch'] ?? '']);
    }
    fclose($fp);
    $summary = ['ok'=>true,'total'=>count($logs),'filtered'=>count($filtered),'csv'=>$csv,'raw_size'=>$res['raw_size'] ?? null];
    app_log("[POINTEUSE][EXTRACT][OK] $name ($ip:$port) total=" . count($logs) . " filtered=" . count($filtered), $log);
    return ['ok'=>true,'summary'=>$summary,'file'=>$csv];
}

if (php_sapi_name() === 'cli' && realpath($_SERVER['argv'][0] ?? '') === realpath(__FILE__)) {
    $cfg = app_load_config();
    $res = pointeuse_run($cfg);
    echo json_encode($res, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL;
}
