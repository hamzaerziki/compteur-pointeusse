<?php
require_once __DIR__ . '/common.php';
require_once __DIR__ . '/Mailer.php';

function compteur_health_run(array $cfg): array {
    $h = $cfg['hourly_check'] ?? [];
    $c = $cfg['compteur'] ?? [];
    $log = $cfg['log_file'] ?? (__DIR__ . '/logs/app.log');
    if (empty($h['enabled'])) { app_log('[COMPTEUR-HEALTH] disabled', $log); return ['ok'=>true,'skipped'=>true]; }
    if (empty($c['enabled'])) { app_log('[COMPTEUR-HEALTH] compteur disabled', $log); return ['ok'=>true,'skipped'=>true]; }

    require_once ($c['function_file'] ?? (__DIR__ . '/function.php'));
    if (!isset($Compteurs) || !is_array($Compteurs)) {
        require ($c['variables_file'] ?? (__DIR__ . '/../variables.php'));
    }
    $boutiques = $Compteurs ?? [];
$boutiques = merge_custom_compteurs($boutiques, $cfg);

    $stateFile = $h['state_file'] ?? (__DIR__ . '/data/compteur_health_state.json');
    $state = read_json_file($stateFile, ['devices'=>[], 'runs'=>[]]);
    $devicesState = &$state['devices'];

    $now = date('Y-m-d H:i:s');
    $repeatMinutes = (int)($cfg['alerts']['repeat_offline_minutes'] ?? 180);
    $notifyRecovery = !empty($cfg['alerts']['notify_recovery']);
    $sendAlerts = !empty($h['send_alerts']);
    $sendSummary = !empty($h['send_hourly_summary']);
    $suppressNetworkAlerts = !array_key_exists('suppress_when_network_down', $cfg['alerts'] ?? [])
        || !empty($cfg['alerts']['suppress_when_network_down']);
    $defaultPort = (int)($c['port'] ?? 80);
    $timeout = (int)($h['connect_timeout'] ?? ($c['connect_timeout'] ?? 3));

    $okList = [];
    $koList = [];
    $alerts = [];
    $recoveries = [];
    $suppressed = [];
    $mailResults = [];

    foreach ($boutiques as $boutiqueCode => $boutiqueData) {
        $ipAddresses = is_array($boutiqueData['ip'] ?? null) ? $boutiqueData['ip'] : [$boutiqueData['ip'] ?? ''];
        $boutiqueName = $boutiqueData['nom_boutique'] ?? $boutiqueCode;
        foreach ($ipAddresses as $ip) {
            $ip = trim((string)$ip);
            if ($ip === '') continue;
            $key = $boutiqueCode . '|' . $ip;

            [$host, $port] = compteur_target_host($ip, $defaultPort);
            $check = app_port_probe($host, $port, $timeout);
            $isOk = $check['ok'];

            $prev = $devicesState[$key] ?? ['status'=>null, 'last_alert_at'=>null, 'last_ok_at'=>null, 'last_ko_at'=>null];
            $item = ['boutiqueCode'=>$boutiqueCode, 'boutiqueName'=>$boutiqueName, 'ip'=>$ip, 'port'=>$port, 'ping_ms'=>$check['ms'] ?? null];

            if ($isOk) {
                $okList[] = $item;
                if (($prev['status'] ?? null) === 'ko' && $notifyRecovery) {
                    $recoveries[] = $item;
                }
                $devicesState[$key] = array_merge($prev, [
                    'status'=>'ok',
                    'last_check_at'=>$now,
                    'checked_at'=>$now,
                    'last_ok_at'=>$now,
                    'last_seen_name'=>$boutiqueName,
                    'last_error'=>null,
                    'ping_ms'=>$check['ms'] ?? null,
                    'boutiqueCode'=>$boutiqueCode,
                    'boutiqueName'=>$boutiqueName,
                    'ip'=>$ip,
                    'port'=>$port,
                ]);
                app_log("[COMPTEUR-HEALTH][OK] $boutiqueCode ($boutiqueName) $host:$port ping=" . ($check['ms'] ?? '-') . 'ms', $log);
            } else {
                $error = 'Port ' . $host . ':' . $port . ' injoignable (' . ($check['error'] ?? 'timeout') . ')';
                $koList[] = $item;
                $shouldAlert = ($prev['status'] ?? null) !== 'ko';
                if (!$shouldAlert) {
                    $lastAlert = !empty($prev['last_alert_at']) ? strtotime($prev['last_alert_at']) : 0;
                    $shouldAlert = $lastAlert === 0 || (time() - $lastAlert) >= $repeatMinutes * 60;
                }
                $devicesState[$key] = array_merge($prev, [
                    'status'=>'ko',
                    'last_check_at'=>$now,
                    'checked_at'=>$now,
                    'last_ko_at'=>$now,
                    'last_seen_name'=>$boutiqueName,
                    'last_error'=>$error,
                    'today_entries'=>null,
                    'ping_ms'=>null,
                    'boutiqueCode'=>$boutiqueCode,
                    'boutiqueName'=>$boutiqueName,
                    'ip'=>$ip,
                    'port'=>$port,
                ]);
                $path = network_path_for_ip($host);
                if ($shouldAlert && $suppressNetworkAlerts && network_path_is_down($path)) {
                    $shouldAlert = false;
                    $suppressed[] = $item + ['path'=>$path, 'reason'=>'network_down'];
                }
                if ($shouldAlert) {
                    $alerts[] = $item;
                    $devicesState[$key]['last_alert_at'] = $now;
                }
                app_log("[COMPTEUR-HEALTH][KO] $boutiqueCode ($boutiqueName) $ip" . ($shouldAlert ? '' : ' [alert suppressed]'), $log);
            }
        }
    }

    $summary = [
        'run_at'=>$now,
        'ok_count'=>count($okList),
        'ko_count'=>count($koList),
        'total'=>count($okList)+count($koList),
        'ok'=>$okList,
        'ko'=>$koList,
        'alerts_sent'=>$alerts,
        'recoveries_sent'=>$recoveries,
        'alerts_suppressed'=>count($suppressed),
    ];
    $state['last_run_at'] = $now;
    $state['last_summary'] = $summary;
    $runs = $state['runs'] ?? [];
    array_unshift($runs, ['run_at'=>$now, 'ok'=>count($okList), 'ko'=>count($koList)]);
    $state['runs'] = array_slice($runs, 0, 168);
    write_json_file($stateFile, $state);

    $mailer = new Mailer($cfg['smtp'] ?? []);
    if ($sendAlerts && !empty($alerts)) {
        $subject = '[COMPTEUR-HORAIRE] Hors ligne - ' . count($alerts) . ' device(s)';
        $body = "Verification horaire des compteurs.\n\nDate: $now\n\nHors ligne:\n";
        foreach ($alerts as $a) $body .= "- {$a['boutiqueCode']} | {$a['boutiqueName']} | {$a['ip']}\n";
        $mailResults['offline'] = $mailer->send($subject, $body);
        app_log('[COMPTEUR-HEALTH] Alert mail: ' . json_encode($mailResults['offline']), $log);
    }
    if ($sendAlerts && !empty($recoveries)) {
        $subject = '[COMPTEUR-HORAIRE] Retour en ligne - ' . count($recoveries) . ' device(s)';
        $body = "Verification horaire des compteurs.\n\nDate: $now\n\nDe nouveau en ligne:\n";
        foreach ($recoveries as $r) $body .= "- {$r['boutiqueCode']} | {$r['boutiqueName']} | {$r['ip']}\n";
        $mailResults['recovery'] = $mailer->send($subject, $body);
        app_log('[COMPTEUR-HEALTH] Recovery mail: ' . json_encode($mailResults['recovery']), $log);
    }
    if ($sendSummary) {
        $subject = '[COMPTEUR-HORAIRE] Etat horaire - ' . count($okList) . ' OK / ' . count($koList) . ' KO';
        $body = "Verification horaire des compteurs.\n\nDate: $now\nOK: " . count($okList) . "\nKO: " . count($koList) . "\n\n";
        foreach ($okList as $o) $body .= "- OK | {$o['boutiqueCode']} | {$o['boutiqueName']} | {$o['ip']} | port={$o['port']} | ping=" . ($o['ping_ms'] ?? '-') . "ms\n";
        foreach ($koList as $k) $body .= "- KO | {$k['boutiqueCode']} | {$k['boutiqueName']} | {$k['ip']}\n";
        $mailResults['summary'] = $mailer->send($subject, $body);
        app_log('[COMPTEUR-HEALTH] Summary mail: ' . json_encode($mailResults['summary']), $log);
    }

    $summary['mail_results'] = $mailResults;
    $runId = db_record_run('compteur_health', $summary, $cfg);
    db_record_states('compteur', $devicesState);
    db_record_mail_results('compteur_health', $alerts, $recoveries, $mailResults, $cfg);
    return $summary;
}

if (php_sapi_name() === 'cli' && realpath($_SERVER['argv'][0] ?? '') === realpath(__FILE__)) {
    $cfg = app_load_config();
    $res = compteur_health_run($cfg);
    echo json_encode($res, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL;
}
