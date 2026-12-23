<?php
// app/compteur_runner.php
require_once __DIR__ . '/common.php';
require_once __DIR__ . '/Mailer.php';

function compteur_resolve_period(array $cfg, array $options = []): array {
    $tzName = $cfg['timezone'] ?? 'Africa/Casablanca';
    try { $tz = new DateTimeZone($tzName); } catch (Throwable $e) { $tz = new DateTimeZone('UTC'); }

    $pick = function(array $names) use ($options) {
        foreach ($names as $name) {
            if (!empty($options[$name])) return trim((string)$options[$name]);
        }
        return '';
    };
    $startDate = $pick(['start_date','date_from','start','from']);
    $endDate = $pick(['end_date','date_to','end','to']);

    $valid = function($d) {
        return preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$d)
            && date('Y-m-d', strtotime((string)$d)) === (string)$d;
    };

    if ($startDate !== '' || $endDate !== '') {
        if ($startDate === '') $startDate = $endDate;
        if ($endDate === '') $endDate = $startDate;
        if (!$valid($startDate) || !$valid($endDate)) {
            throw new InvalidArgumentException('Dates invalides. Utilisez le format AAAA-MM-JJ.');
        }
        if (strtotime($startDate) > strtotime($endDate)) {
            throw new InvalidArgumentException('La date de debut doit etre avant la date de fin.');
        }
        $start = new DateTimeImmutable($startDate . ' 00:00:00', $tz);
        $end = (new DateTimeImmutable($endDate . ' 00:00:00', $tz))->modify('+1 day');
        return [
            'start' => $start,
            'end' => $end,
            'days_back' => $start->diff($end)->days,
            'mode' => 'custom',
        ];
    }

    $daysBack = max(1, (int)($cfg['compteur']['days_back'] ?? 7));
    $end = new DateTimeImmutable('today', $tz);
    $start = $end->modify('-' . $daysBack . ' days');
    return ['start'=>$start, 'end'=>$end, 'days_back'=>$daysBack, 'mode'=>'rolling'];
}

function compteur_run(array $cfg, array $options = []): array {
    $c = $cfg['compteur'];
    $log = $cfg['log_file'] ?? (__DIR__ . '/logs/app.log');
    if (empty($c['enabled'])) { app_log('[COMPTEUR] disabled', $log); return ['ok'=>true,'skipped'=>true]; }

    // Load original logic (defines datafetch/checkAndFormatData and $Compteurs via variables.php)
    require_once $c['function_file']; // also requires variables.php

    // $Compteurs comes from variables.php
    if (!isset($Compteurs) || !is_array($Compteurs)) {
        // try to load variables file directly
        require $c['variables_file'];
    }
    $boutiques = $Compteurs ?? [];
    $boutiques = merge_custom_compteurs($boutiques, $cfg);
    $state = read_json_file($c['state_file'], ['devices' => [], 'runs' => []]);
    $devicesState = &$state['devices'];

    $period = compteur_resolve_period($cfg, $options);
    $daysBack = $period['days_back'];
    $start = $period['start'];
    $end = $period['end'];
    $startStr = $start->format('Y-m-d') . '%2000:00:00';
    $endStr = $end->format('Y-m-d') . '%2000:00:00';
    $granularity = $c['granularity'] ?? 'Hour';

    $totalData = [];
    $koList = [];
    $okList = [];
    $alerts = [];
    $recoveries = [];
    $now = date('Y-m-d H:i:s');
    $repeatMinutes = (int)($cfg['alerts']['repeat_offline_minutes'] ?? 180);
    $notifyRecovery = !empty($cfg['alerts']['notify_recovery']);

    foreach ($boutiques as $boutiqueCode => $boutiqueData) {
        $ipAddresses = is_array($boutiqueData['ip']) ? $boutiqueData['ip'] : [$boutiqueData['ip']];
        $boutiqueName = $boutiqueData['nom_boutique'] ?? $boutiqueCode;

        foreach ($ipAddresses as $ip) {
            $deviceKey = $boutiqueCode . '|' . $ip;
            [$host, $port] = compteur_target_host((string)$ip, (int)($c['port'] ?? 80));
            $probe = app_port_probe($host, $port, (int)($c['connect_timeout'] ?? 3));
            $fetchedData = false;
            $formattedData = false;
            if ($probe['ok']) {
                $fetchedData = datafetch($startStr, $endStr, $ip, $granularity);
                $formattedData = $fetchedData !== false ? checkAndFormatData($boutiqueCode, $fetchedData) : false;
            }

            $prev = $devicesState[$deviceKey] ?? ['status' => null, 'last_alert_at' => null, 'last_ok_at' => null, 'last_ko_at' => null];
            $isOk = ($formattedData !== false);

            if ($isOk) {
                foreach (($formattedData['info'] ?? []) as $entry) {
                    $hour = $entry['start_time'];
                    if (!isset($totalData[$boutiqueCode][$hour])) {
                        $totalData[$boutiqueCode][$hour] = [
                            'EnteredSubtotal' => 0,
                            'ExitedSubtotal' => 0,
                            'BoutiqueName' => $boutiqueName
                        ];
                    }
                    $totalData[$boutiqueCode][$hour]['EnteredSubtotal'] += (int)$entry['EnteredSubtotal'];
                    $totalData[$boutiqueCode][$hour]['ExitedSubtotal'] += (int)$entry['ExitedSubtotal'];
                }
                $entryCount = count($formattedData['info'] ?? []);
                $okList[] = ['boutiqueCode'=>$boutiqueCode,'boutiqueName'=>$boutiqueName,'ip'=>$ip,'entries'=>$entryCount,'found'=>$formattedData['found'] ?? null];
                if ($prev['status'] === 'ko' && $notifyRecovery) {
                    $recoveries[] = ['boutiqueCode'=>$boutiqueCode,'boutiqueName'=>$boutiqueName,'ip'=>$ip];
                }
                $devicesState[$deviceKey] = array_merge($prev, [
                    'status' => 'ok',
                    'last_ok_at' => $now,
                    'last_check_at' => $now,
                    'checked_at' => $now,
                    'last_seen_name' => $boutiqueName,
                    'last_entries' => $entryCount,
                    'last_found' => $formattedData['found'] ?? null,
                    'last_error' => null,
                    'ip' => $ip,
                    'port' => $port,
                    'ping_ms' => $probe['ms'] ?? null,
                    'boutiqueCode' => $boutiqueCode,
                    'boutiqueName' => $boutiqueName,
                ]);
                app_log("[COMPTEUR][OK] $boutiqueCode ($boutiqueName) $ip entries=$entryCount", $log);

                // debug dump when found>0 but nothing parsed (same as original logic)
                if (($formattedData['found'] ?? 0) > 0 && $entryCount === 0) {
                    $debugDir = rtrim($c['output_dir'], '/\\') . '/debug';
                    ensure_dir($debugDir);
                    $safeIp = str_replace([':', '.'], '_', $ip);
                    file_put_contents($debugDir . "/{$boutiqueCode}_{$safeIp}_" . date('Ymd_His') . ".txt", $fetchedData);
                    app_log("[COMPTEUR][WARN] $boutiqueCode $ip found>0 but parsed 0 entries; dumped raw response", $log);
                }
            } else {
                $koList[] = ['boutiqueCode'=>$boutiqueCode,'boutiqueName'=>$boutiqueName,'ip'=>$ip,'startTime'=>urldecode($startStr),'endTime'=>urldecode($endStr)];
                $shouldAlert = false;
                if ($prev['status'] !== 'ko') {
                    $shouldAlert = true; // transition to ko
                } else {
                    $lastAlert = $prev['last_alert_at'] ? strtotime($prev['last_alert_at']) : 0;
                    if ($lastAlert === 0 || (time() - $lastAlert) >= $repeatMinutes * 60) $shouldAlert = true;
                }
                $devicesState[$deviceKey] = array_merge($prev, [
                    'status' => 'ko',
                    'last_ko_at' => $now,
                    'last_check_at' => $now,
                    'checked_at' => $now,
                    'last_error' => $probe['ok'] ? 'Offline/erreur extraction' : ('Port ' . $host . ':' . $port . ' injoignable (' . ($probe['error'] ?? 'timeout') . ')'),
                    'last_seen_name' => $boutiqueName,
                    'ip' => $ip,
                    'port' => $port,
                    'ping_ms' => $probe['ms'] ?? null,
                    'boutiqueCode' => $boutiqueCode,
                    'boutiqueName' => $boutiqueName,
                ]);
                $suppressNetworkAlerts = !array_key_exists('suppress_when_network_down', $cfg['alerts'] ?? [])
                    || !empty($cfg['alerts']['suppress_when_network_down']);
                if ($shouldAlert && $suppressNetworkAlerts && network_path_is_down(network_path_for_ip(explode(':', $ip)[0]))) {
                    $shouldAlert = false;
                }
                if ($shouldAlert) {
                    $alerts[] = ['boutiqueCode'=>$boutiqueCode,'boutiqueName'=>$boutiqueName,'ip'=>$ip];
                    $devicesState[$deviceKey]['last_alert_at'] = $now;
                }
                app_log("[COMPTEUR][KO] $boutiqueCode ($boutiqueName) $ip" . ($shouldAlert ? '' : ' [alert suppressed]'), $log);
            }
        }
    }

    // Write output (same format as original): one folder per day inside a month-year folder, plus latest for ERP
    $rootOut = rtrim($c['output_dir'], '/\\');
    $day = date('Y-m-d');
    $month = date('Y-m');
    $outDir = $rootOut . '/' . $month . '/' . $day;
    $stableDir = $rootOut . '/latest';
    ensure_dir($outDir);
    ensure_dir($stableDir);
    $textContent = "";
    ksort($totalData);
    foreach ($totalData as $boutiqueCode => $hours) {
        // sort hours
        $hoursSorted = $hours;
        uksort($hoursSorted, function($a,$b){ return strtotime($a) <=> strtotime($b); });
        foreach ($hoursSorted as $hour => $subtotals) {
            if ($hour === 'BoutiqueName') continue;
            $hourValue = date('H', strtotime($hour));
            $dateValue = date('d/m/Y', strtotime($hour));
            $textContent .= "CPBC1_\t" . $boutiqueCode . "\t" . $dateValue . "\t" . $hourValue . "\t" .
                   $subtotals['EnteredSubtotal'] . "\t" . $subtotals['ExitedSubtotal'] . "\n";
        }
    }
    $textFilePath = $outDir . '/compteurs.txt';
    file_put_contents($textFilePath, $textContent);

    $koFilePath = $outDir . '/compteurs_KO.txt';
    $koContent = "BoutiqueCode\tBoutiqueName\tIP\tStartTime\tEndTime\n";
    foreach ($koList as $ko) {
        $koContent .= $ko['boutiqueCode'] . "\t" . $ko['boutiqueName'] . "\t" . $ko['ip'] . "\t" .
                      $ko['startTime'] . "\t" . $ko['endTime'] . "\n";
    }
    file_put_contents($koFilePath, $koContent);

    // also write a JSON summary
    $summary = [
        'run_at' => $now,
        'period' => [
            'start' => urldecode($startStr),
            'end' => urldecode($endStr),
            'start_date' => $start->format('Y-m-d'),
            'end_date' => $end->modify('-1 day')->format('Y-m-d'),
            'days_back' => $daysBack,
            'mode' => $period['mode'],
        ],
        'ok_count' => count($okList),
        'ko_count' => count($koList),
        'boutiques_with_data' => count($totalData),
        'output_file' => $textFilePath,
        'ko_file' => $koFilePath,
        'ok' => $okList,
        'ko' => $koList,
    ];
    write_json_file($outDir . '/summary.json', $summary);

    // Update state
    $state['last_run_at'] = $now;
    $state['last_summary'] = $summary;
    $runs = $state['runs'] ?? [];
    array_unshift($runs, ['run_at'=>$now,'ok'=>count($okList),'ko'=>count($koList),'output'=>$textFilePath]);
    $state['runs'] = array_slice($runs, 0, 50);
    write_json_file($c['state_file'], $state);

    // Send alerts
    $mailer = new Mailer($cfg['smtp'] ?? []);
    $mailResults = [];
    if (!empty($alerts)) {
        $subject = "[ALERTE] Compteur(s) hors ligne - " . count($alerts) . " device(s)";
        $body = "Des compteurs sont hors ligne / injoignables lors de l'extraction.\n\n";
        $body .= "Date: $now\nPeriode: " . urldecode($startStr) . " -> " . urldecode($endStr) . "\n\n";
        foreach ($alerts as $a) {
            $body .= "- {$a['boutiqueCode']} | {$a['boutiqueName']} | {$a['ip']}\n";
        }
        $body .= "\nFichier KO: $koFilePath\nSortie: $outDir\n";
        $mailResults['offline'] = $mailer->send($subject, $body);
        app_log('[COMPTEUR] Alert mail offline: ' . json_encode($mailResults['offline']), $log);
    }
    if (!empty($recoveries)) {
        $subject = "[RETOUR] Compteur(s) de nouveau en ligne - " . count($recoveries) . " device(s)";
        $body = "Les compteurs suivants sont de nouveau joignables:\n\nDate: $now\n\n";
        foreach ($recoveries as $r) {
            $body .= "- {$r['boutiqueCode']} | {$r['boutiqueName']} | {$r['ip']}\n";
        }
        $mailResults['recovery'] = $mailer->send($subject, $body);
        app_log('[COMPTEUR] Recovery mail: ' . json_encode($mailResults['recovery']), $log);
    }

    $summary['alerts_sent'] = $alerts;
    $summary['recoveries_sent'] = $recoveries;
    $summary['mail_results'] = $mailResults;

    @copy($textFilePath, $stableDir . '/compteurs.txt');
    @copy($koFilePath, $stableDir . '/compteurs_KO.txt');
    $summary['stable_dir'] = $stableDir;
    $summary['daily_dir'] = $outDir;
    $summary['stable_files'] = [
        'compteurs.txt' => $stableDir . '/compteurs.txt',
        'compteurs_KO.txt' => $stableDir . '/compteurs_KO.txt',
        'summary.json' => $stableDir . '/summary.json',
    ];
    foreach ([$outDir, $stableDir] as $summaryDir) {
        write_json_file($summaryDir . '/summary.json', $summary);
    }
    $state['last_summary'] = $summary;
    write_json_file($c['state_file'], $state);
    $runId = db_record_run('compteur', $summary, $cfg);
    db_record_extraction_rows($runId, $totalData);
    db_record_states('compteur', $devicesState);
    db_record_mail_results('compteur', $alerts, $recoveries, $mailResults, $cfg);
    return $summary;
}

if (php_sapi_name() === 'cli' && realpath($_SERVER['argv'][0] ?? '') === realpath(__FILE__)) {
    $cfg = app_load_config();
    $res = compteur_run($cfg);
    echo json_encode($res, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL;
}
