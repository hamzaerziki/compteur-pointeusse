<?php
// app/PointeuseTimeSync.php
require_once __DIR__ . '/common.php';
require_once __DIR__ . '/ZKTecoClient.php';

function pointeuse_time_sync_settings(array $cfg): array {
    $defaults = [
        'enabled' => true,
        'max_drift_seconds' => 60,
        'cooldown_minutes' => 30,
        'verify_after_set' => true,
        'on_health' => true,
        'on_extract' => true,
        'state_file' => __DIR__ . '/data/pointeuse_time_sync_state.json',
    ];
    $custom = $cfg['pointeuse']['time_sync'] ?? [];
    return is_array($custom) ? array_merge($defaults, $custom) : $defaults;
}

function pointeuse_time_sync_state_file(array $cfg): string {
    return pointeuse_time_sync_settings($cfg)['state_file'];
}

function pointeuse_time_sync_devices(array $cfg): array {
    $p = $cfg['pointeuse'] ?? [];
    $devices = read_json_file($p['devices_file'] ?? '', []);
    if (empty($devices) && !empty($p['default_devices_file'])) {
        $devices = read_json_file($p['default_devices_file'], []);
    }
    $unique = [];
    foreach ((array)$devices as $dev) {
        $key = trim((string)($dev['ip'] ?? '')) . ':' . (int)($dev['port'] ?? 4370) . '|' . trim((string)($dev['machineNo'] ?? ''));
        if (!isset($unique[$key])) $unique[$key] = $dev;
    }
    return app_dedupe_pointeuse_devices(array_values($unique));
}

function pointeuse_time_sync_one(array $dev, array $cfg, bool $force = false, ?array &$state = null, ?string $stateFile = null): array {
    $ts = pointeuse_time_sync_settings($cfg);
    if (empty($ts['enabled']) && !$force) {
        return ['ok'=>true, 'action'=>'disabled', 'id'=>$dev['id'] ?? null];
    }
    $log = $cfg['log_file'] ?? (__DIR__ . '/logs/app.log');
    $stateFile = $stateFile ?: pointeuse_time_sync_state_file($cfg);
    $ownState = $state === null;
    if ($ownState) $state = read_json_file($stateFile, ['devices'=>[], 'runs'=>[]]);

    $id = (string)($dev['id'] ?? $dev['machineNo'] ?? $dev['name'] ?? '');
    $name = (string)($dev['name'] ?? $id);
    $ip = trim((string)($dev['ip'] ?? ''));
    $port = (int)($dev['port'] ?? 4370);
    $machineNo = (string)($dev['machineNo'] ?? '');
    $key = $ip . ':' . $port . '|' . $machineNo;
    $maxDrift = max(5, (int)($ts['max_drift_seconds'] ?? 60));
    $cooldown = max(0, (int)($ts['cooldown_minutes'] ?? 30));
    $timeout = (int)($cfg['pointeuse']['connect_timeout'] ?? 5);

    $result = [
        'id'=>$id, 'name'=>$name, 'ip'=>$ip, 'port'=>$port,
        'ok'=>false, 'action'=>'none', 'system_time'=>date('Y-m-d H:i:s'),
        'device_time'=>null, 'drift_seconds'=>null,
    ];
    $prev = $state['devices'][$key] ?? [];

    if ($ip === '') {
        $result['error'] = 'missing IP';
    } else {
        $probe = app_port_probe($ip, $port, $timeout);
        if (empty($probe['ok'])) {
            $result['error'] = $probe['error'] ?? 'unreachable';
        } else {
            $client = new ZKTecoClient($ip, $port, $timeout);
            $client->useSmallPackets(true);
            if (!$client->connect()) {
                $result['error'] = $client->lastError ?: 'connect failed';
            } else {
                try {
                    $now = new DateTime('now');
                    $get = $client->getDeviceTime();
                    if (empty($get['ok'])) {
                        $result['error'] = $get['error'] ?? 'get time failed';
                    } else {
                        $result['device_time'] = $get['device_time'];
                        $devTs = strtotime($get['device_time']);
                        $sysTs = $now->getTimestamp();
                        $drift = $sysTs - $devTs;
                        $result['drift_seconds'] = $drift;
                        if (abs($drift) <= $maxDrift) {
                            $result['ok'] = true;
                            $result['action'] = 'ok';
                        } else {
                            $lastSync = !empty($prev['last_sync_at']) ? strtotime($prev['last_sync_at']) : 0;
                            if (!$force && $cooldown > 0 && $lastSync > 0 && (time() - $lastSync) < $cooldown * 60) {
                                $result['ok'] = false;
                                $result['action'] = 'cooldown';
                                $result['error'] = 'sync throttled';
                            } else {
                                $set = $client->setDeviceTime($now);
                                if (empty($set['ok'])) {
                                    $result['error'] = $set['error'] ?? 'set time failed';
                                    $result['action'] = 'failed';
                                } else {
                                    $result['action'] = 'synced';
                                    $result['ok'] = true;
                                    if (!empty($ts['verify_after_set'])) {
                                        $check = $client->getDeviceTime();
                                        if (!empty($check['ok'])) {
                                            $newDrift = $now->getTimestamp() - strtotime($check['device_time']);
                                            $result['device_time'] = $check['device_time'];
                                            $result['drift_seconds'] = $newDrift;
                                            if (abs($newDrift) > max($maxDrift, 5)) {
                                                $result['ok'] = false;
                                                $result['action'] = 'failed';
                                                $result['error'] = 'verification drift ' . $newDrift . 's';
                                            }
                                        } else {
                                            $result['ok'] = false;
                                            $result['action'] = 'failed';
                                            $result['error'] = 'verification failed: ' . ($check['error'] ?? 'no reply');
                                        }
                                    }
                                    if ($result['ok']) {
                                        $state['devices'][$key]['last_sync_at'] = date('Y-m-d H:i:s');
                                    }
                                }
                            }
                        }
                    }
                    $client->enableDevice();
                } catch (Throwable $e) {
                    $result['error'] = $e->getMessage();
                    $result['ok'] = false;
                    if ($result['action'] === 'ok') $result['action'] = 'none';
                } finally {
                    $client->disconnect();
                }
            }
        }
    }

    $result['checked_at'] = date('Y-m-d H:i:s');
    $state['devices'][$key] = array_merge($prev, [
        'id'=>$id, 'name'=>$name, 'ip'=>$ip, 'port'=>$port,
        'checked_at'=>$result['checked_at'],
        'device_time'=>$result['device_time'],
        'system_time'=>$result['system_time'],
        'drift_seconds'=>$result['drift_seconds'],
        'action'=>$result['action'],
        'ok'=>$result['ok'],
        'error'=>$result['error'] ?? null,
    ]);
    if (!empty($result['error'])) {
        app_log("[POINTEUSE-TIME][{$result['action']}] $name ($ip:$port) " . $result['error'], $log);
    } elseif ($result['action'] === 'synced') {
        app_log("[POINTEUSE-TIME][SYNCED] $name ($ip:$port) drift={$result['drift_seconds']}s device={$result['device_time']} sys={$result['system_time']}", $log);
    }
    if ($ownState) write_json_file($stateFile, $state);
    return $result;
}

function pointeuse_time_sync_run(array $cfg, ?array $onlyIds = null, bool $force = false): array {
    $ts = pointeuse_time_sync_settings($cfg);
    $stateFile = $ts['state_file'];
    $state = read_json_file($stateFile, ['devices'=>[], 'runs'=>[]]);
    $devices = pointeuse_time_sync_devices($cfg);
    if ($onlyIds !== null) {
        $ids = array_flip(array_map('strval', $onlyIds));
        $devices = array_values(array_filter($devices, function($d) use ($ids) {
            return isset($ids[(string)($d['id'] ?? '')]) || isset($ids[(string)($d['machineNo'] ?? '')]);
        }));
    }
    $items = [];
    $counts = ['checked'=>0, 'ok'=>0, 'drifted'=>0, 'synced'=>0, 'failed'=>0, 'skipped'=>0];
    foreach ($devices as $dev) {
        $r = pointeuse_time_sync_one($dev, $cfg, $force, $state, $stateFile);
        $items[] = $r;
        $counts['checked']++;
        if ($r['action'] === 'synced') $counts['synced']++;
        elseif ($r['action'] === 'failed') $counts['failed']++;
        elseif ($r['action'] === 'disabled' || $r['action'] === 'cooldown') $counts['skipped']++;
        elseif ($r['ok']) $counts['ok']++;
        if (abs((int)($r['drift_seconds'] ?? 0)) > (int)($ts['max_drift_seconds'] ?? 60)) $counts['drifted']++;
    }
    $now = date('Y-m-d H:i:s');
    $summary = ['run_at'=>$now, 'enabled'=>!empty($ts['enabled']), 'max_drift_seconds'=>(int)($ts['max_drift_seconds'] ?? 60), 'counts'=>$counts, 'items'=>$items];
    $state['last_run_at'] = $now;
    $state['last_summary'] = $summary;
    $runs = $state['runs'] ?? [];
    array_unshift($runs, ['run_at'=>$now, 'synced'=>$counts['synced'], 'failed'=>$counts['failed'], 'checked'=>$counts['checked']]);
    $state['runs'] = array_slice($runs, 0, 50);
    write_json_file($stateFile, $state);
    return $summary;
}
