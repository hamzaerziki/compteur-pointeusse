<?php
require_once __DIR__ . '/common.php';
require_once __DIR__ . '/Mailer.php';
require_once __DIR__ . '/PointeuseMailTemplate.php';

function compteur_health_run(array $cfg, ?string $onlyKey = null): array {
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
    alerts_merge_shared_flags('compteur', $devicesState);

    $now = date('Y-m-d H:i:s');
    $inWindow = alerts_work_window_active($cfg, $now);
    $sendAlerts = !empty($h['send_alerts']);
    $sendSummary = !empty($h['send_hourly_summary']) && $inWindow;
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
            if ($onlyKey !== null && $key !== $onlyKey) continue;

            [$host, $port] = compteur_target_host($ip, $defaultPort);
            $check = app_port_probe($host, $port, $timeout);
            $isOk = $check['ok'];

            $prev = $devicesState[$key] ?? ['status'=>null, 'last_alert_at'=>null, 'last_ok_at'=>null, 'last_ko_at'=>null];
            $item = ['boutiqueCode'=>$boutiqueCode, 'boutiqueName'=>$boutiqueName, 'ip'=>$ip, 'port'=>$port, 'ping_ms'=>$check['ms'] ?? null];

            if ($isOk) {
                $okList[] = $item;
                if (alerts_should_send_recovery($prev, $cfg)) {
                    $recoveries[] = $item;
                }
                $devicesState[$key] = array_merge($prev, [
                    'status'=>'ok',
                    'alerted'=>false,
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
                $shouldAlert = alerts_should_send_down($prev, $cfg, $inWindow);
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
                    $devicesState[$key]['alerted'] = true;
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
    if ($onlyKey === null) {
        $state['last_run_at'] = $now;
        $state['last_summary'] = $summary;
        $runs = $state['runs'] ?? [];
        array_unshift($runs, ['run_at'=>$now, 'ok'=>count($okList), 'ko'=>count($koList)]);
        $state['runs'] = array_slice($runs, 0, 168);
    }
    write_json_file($stateFile, $state);

    $mailer = new Mailer($cfg['smtp'] ?? []);
    $mapCompteur = function($items) {
        return array_map(function($x) {
            return [
                'name'=>(string)($x['boutiqueName'] ?? $x['boutiqueCode'] ?? ''),
                'ip'=>$x['ip'] ?? '', 'port'=>$x['port'] ?? 80,
                'error'=>$x['error'] ?? null, 'ok'=>!empty($x['ok']),
            ];
        }, $items);
    };
    if ($sendAlerts && !empty($alerts)) {
        $tpl = monitor_mail_batch('offline', $mapCompteur($alerts), $cfg, $now, 'COMPTEUR', 80);
        $mailResults['offline'] = $mailer->sendHtml($tpl['subject'], $tpl['html'], $tpl['text']);
        app_log('[COMPTEUR-HEALTH] Alert mail: ' . json_encode($mailResults['offline']), $log);
    }
    if ($sendAlerts && !empty($recoveries)) {
        $tpl = monitor_mail_batch('recovery', $mapCompteur($recoveries), $cfg, $now, 'COMPTEUR', 80);
        $mailResults['recovery'] = $mailer->sendHtml($tpl['subject'], $tpl['html'], $tpl['text']);
        app_log('[COMPTEUR-HEALTH] Recovery mail: ' . json_encode($mailResults['recovery']), $log);
    }
    if ($sendSummary) {
        $all = array_merge($mapCompteur($okList), $mapCompteur($koList));
        $tpl = monitor_mail_batch('summary', $all, $cfg, $now, 'COMPTEUR', 80);
        $tpl['subject'] = '[COMPTEUR-HORAIRE] Etat horaire - ' . count($okList) . ' OK / ' . count($koList) . ' KO';
        $mailResults['summary'] = $mailer->sendHtml($tpl['subject'], $tpl['html'], $tpl['text']);
        app_log('[COMPTEUR-HEALTH] Summary mail: ' . json_encode($mailResults['summary']), $log);
    }

    $summary['mail_results'] = $mailResults;
    if ($onlyKey === null) {
        $state['last_summary'] = $summary;
        write_json_file($stateFile, $state);
        $runId = db_record_run('compteur_health', $summary, $cfg);
    }
    db_record_states('compteur', $devicesState);
    db_record_mail_results('compteur_health', $alerts, $recoveries, $mailResults, $cfg);
    return $summary;
}

if (php_sapi_name() === 'cli' && realpath($_SERVER['argv'][0] ?? '') === realpath(__FILE__)) {
    $cfg = app_load_config();
    $res = compteur_health_run($cfg);
    echo json_encode($res, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL;
}
