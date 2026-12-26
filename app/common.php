<?php
// app/common.php
require_once __DIR__ . '/Database.php';
require_once __DIR__ . '/Network.php';

function app_morocco_auto_offset(string $at = 'now'): int {
    $dt = new DateTimeImmutable($at, new DateTimeZone('UTC'));
    $y = (int)$dt->format('Y');
    $startBase = new DateTimeImmutable("{$y}-03-01 02:00:00", new DateTimeZone('UTC'));
    $start = $startBase->modify('+' . ((7 - (int)$startBase->format('N')) % 7 + 21) . ' days');
    $endBase = new DateTimeImmutable("{$y}-09-01 02:00:00", new DateTimeZone('UTC'));
    $end = $endBase->modify('+' . ((7 - (int)$endBase->format('N')) % 7 + 14) . ' days');
    return ($dt >= $start && $dt < $end) ? 1 : 0;
}

function app_morocco_auto_timezone(string $at = 'now'): string {
    return app_morocco_auto_offset($at) === 1 ? 'Etc/GMT-1' : 'Etc/GMT+0';
}

function app_load_config(): array {
    error_reporting(E_ALL & ~E_DEPRECATED & ~E_USER_DEPRECATED);
    $cfg = require __DIR__ . '/../config.php';
    $tz = (string)($cfg['timezone'] ?? 'auto');
    if ($tz === '' || strtolower($tz) === 'auto') {
        $tz = app_morocco_auto_timezone();
        $cfg['timezone'] = $tz;
    }
    date_default_timezone_set($tz);
    $cfg['timezone_label'] = 'Maroc AUTO';
    $cfg['timezone_offset'] = (new DateTime('now'))->format('P');
    $GLOBALS['APP_DB_FILE'] = $cfg['database']['file'] ?? (__DIR__ . '/data/monitor.sqlite');
    $GLOBALS['APP_CONFIG'] = $cfg;
    db_init($cfg);
    $saved = db_get_setting('config', []);
    if (is_array($saved) && !empty($saved)) $cfg = db_array_merge($cfg, $saved);
    $tz = (string)($cfg['timezone'] ?? 'auto');
    if ($tz === '' || strtolower($tz) === 'auto') $tz = app_morocco_auto_timezone();
    if ($tz !== date_default_timezone_get()) date_default_timezone_set($tz);
    $cfg['timezone'] = $tz;
    $cfg['timezone_label'] = 'Maroc AUTO';
    $cfg['timezone_offset'] = (new DateTime('now'))->format('P');
    $GLOBALS['APP_CONFIG'] = $cfg;
    return $cfg;
}

function ensure_dir(string $dir): void {
    if (!is_dir($dir)) mkdir($dir, 0777, true);
}

function app_log(string $message, ?string $file = null): void {
    $file = $file ?? (__DIR__ . '/logs/app.log');
    ensure_dir(dirname($file));
    $line = '[' . date('Y-m-d H:i:s') . '] ' . $message . PHP_EOL;
    if (@file_put_contents($file, $line, FILE_APPEND | LOCK_EX) === false) {
        @error_log($line, 3, 'php://stderr');
    }
}

function read_json_file(string $path, $default) {
    if (!file_exists($path)) return $default;
    $raw = file_get_contents($path);
    if ($raw === false || trim($raw) === '') return $default;
    // Strip UTF-8 BOM if present
    if (strncmp($raw, "\xEF\xBB\xBF", 3) === 0) $raw = substr($raw, 3);
    $data = json_decode($raw, true);
    return $data === null ? $default : $data;
}

function app_port_probe(string $host, int $port, int $timeout = 3): array {
    $start = microtime(true);
    $errno = 0; $errstr = '';
    $fp = @fsockopen($host, $port, $errno, $errstr, $timeout);
    $ms = (int)round((microtime(true) - $start) * 1000);
    if ($fp) { fclose($fp); return ['ok'=>true,'ms'=>$ms]; }
    return ['ok'=>false,'ms'=>$ms,'error'=>trim(($errstr ?: 'Connection failed') . ' (' . $errno . ')')];
}

function compteur_target_host(string $ip, int $defaultPort = 80): array {
    $ip = trim($ip);
    $port = $defaultPort;
    if (strpos($ip, ':') !== false) {
        [$host, $maybePort] = explode(':', $ip, 2);
        if (ctype_digit($maybePort)) { $port = (int)$maybePort; $ip = $host; }
    }
    return [$ip, $port];
}

function merge_custom_compteurs(array $boutiques, array $cfg): array {
    $customFile = $cfg['compteur']['custom_file'] ?? (__DIR__ . '/data/compteurs_custom.php');
    if (!file_exists($customFile)) return $boutiques;
    $custom = require $customFile;
    if (!is_array($custom)) return $boutiques;
    foreach ($custom as $code => $data) {
        if (!is_array($data)) continue;
        if (!empty($data['disabled'])) { unset($boutiques[$code]); continue; }
        $boutiques[$code] = $data;
    }
    return $boutiques;
}

function write_json_file(string $path, $data): bool {
    ensure_dir(dirname($path));
    $tmp = $path . '.tmp';
    if (@file_put_contents($tmp, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) === false) return false;
    if (!@rename($tmp, $path)) { @unlink($tmp); return false; }
    return true;
}

function slugify(string $s): string {
    $s = preg_replace('/[^A-Za-z0-9_\-]+/', '_', $s);
    $s = trim($s, '_');
    return $s !== '' ? $s : 'item';
}

function state_get(array &$state, string $key, $default = null) {
    return $state[$key] ?? $default;
}

function app_norm_store_key(string $s): string {
    $s = strtolower(trim($s));
    $s = strtr($s, ['é'=>'e','è'=>'e','ê'=>'e','ë'=>'e','à'=>'a','â'=>'a','ä'=>'a','î'=>'i','ï'=>'i','ô'=>'o','ö'=>'o','ù'=>'u','û'=>'u','ü'=>'u','ç'=>'c','œ'=>'oe','æ'=>'ae']);
    $s = preg_replace('/[^a-z0-9]+/', ' ', $s) ?? '';
    $s = trim(preg_replace('/\s+/', ' ', $s) ?? '');
    $repl = [
        'm avenue' => 'mavenue', 'm avenu' => 'mavenue', 'm avenu' => 'mavenue', 'm/ avenue' => 'mavenue', 'm/ avenu' => 'mavenue',
        'morocco mall' => 'moroccomall', 'morocco...' => 'moroccomall', 'morocco' => 'moroccomall', 'mmall' => 'moroccomall',
        'mega mall' => 'megamall', 'socco alto' => 'soccoalto', 'aeria mall' => 'aeriamall', 'aeriamall' => 'aeriamall',
        'arribat cent' => 'arribat center', 'arribat centre' => 'arribat center', 'carre eden' => 'carreeden',
        'step in' => 'stepin', 'el jadida' => 'jadida', 'eljadida' => 'jadida', 'kenit' => 'kenitra',
        'marjane marr' => 'marjane marrakech', 'tache' => 'tachfin', 'al mazar' => 'mazar',
    ];
    $s = strtr($s, $repl);
    return trim(preg_replace('/\s+/', ' ', $s) ?? '');
}

function app_pointeuse_is_excluded(array $dev, array $cfg): bool {
    $file = $cfg['pointeuse']['store_emails_file'] ?? (__DIR__ . '/defaults/store_emails.json');
    static $exclCache = [];
    if (!isset($exclCache[$file])) $exclCache[$file] = read_json_file($file, []);
    $entries = array_merge(
        $exclCache[$file]['excluded_stores'] ?? [],
        $cfg['alerts']['pointeuse_excluded_stores'] ?? []
    );
    $name = app_norm_store_key((string)($dev['name'] ?? ''));
    $id = strtolower(trim((string)($dev['id'] ?? '')));
    $email = strtolower(trim((string)(app_store_email_for_pointeuse($dev, $cfg) ?? '')));
    foreach ($entries as $entry) {
        $e = trim((string)$entry);
        if ($e === '') continue;
        if ($id !== '' && $id === strtolower($e)) return true;
        if ($email !== '' && $email === strtolower($e)) return true;
        $en = app_norm_store_key($e);
        if ($name !== '' && $en !== '' && $name === $en) return true;
    }
    return false;
}

function app_store_email_for_pointeuse(array $dev, array $cfg): ?string {
    $file = $cfg['pointeuse']['store_emails_file'] ?? (__DIR__ . '/defaults/store_emails.json');
    static $cache = [];
    if (!isset($cache[$file])) $cache[$file] = read_json_file($file, []);
    $map = $cache[$file];
    $overrideFile = $cfg['pointeuse']['store_emails_override_file'] ?? (__DIR__ . '/data/store_emails_overrides.json');
    if (is_file($overrideFile)) {
        $custom = read_json_file($overrideFile, []);
        if (is_array($custom)) {
            if (isset($custom['device_overrides']) && is_array($custom['device_overrides'])) {
                $map['device_overrides'] = array_merge($map['device_overrides'] ?? [], $custom['device_overrides']);
            }
            if (isset($custom['stores']) && is_array($custom['stores'])) {
                $map['stores'] = array_merge($map['stores'] ?? [], $custom['stores']);
            }
        }
    }
    $overrides = $map['device_overrides'] ?? [];
    $id = (string)($dev['id'] ?? '');
    if ($id !== '' && array_key_exists($id, $overrides)) {
        $v = $overrides[$id];
        return is_string($v) && $v !== '' ? $v : null;
    }
    $stores = $map['stores'] ?? [];
    $name = app_norm_store_key((string)($dev['name'] ?? ''));
    if ($name !== '' && isset($stores[$name])) return (string)$stores[$name];
    foreach ($stores as $storeName => $email) {
        if (app_norm_store_key((string)$storeName) === $name) return (string)$email;
    }
    $tokens = $name !== '' ? explode(' ', $name) : [];
    $best = null; $bestScore = 0;
    foreach ($stores as $storeName => $email) {
        $sn = app_norm_store_key((string)$storeName);
        $st = array_filter(explode(' ', $sn), fn($t) => strlen($t) > 2);
        if (!$st || !$tokens) continue;
        $hit = 0;
        foreach ($st as $t) if (in_array($t, $tokens, true)) $hit++;
        $score = $hit / count($st);
        if ($score > $bestScore && $score >= 0.75) { $bestScore = $score; $best = (string)$email; }
    }
    return $best;
}

function alerts_work_window_active(array $cfg, ?string $at = null): bool {
    $w = $cfg['alerts']['work_window'] ?? [];
    if (empty($w['enabled'])) return true;
    $start = (int)($w['start_hour'] ?? 10);
    $end = (int)($w['end_hour'] ?? 22);
    $hour = (int)(new DateTime($at ?? 'now'))->format('G');
    return $hour >= $start && $hour < $end;
}

function alerts_should_send_down(array $prev, array $cfg, bool $inWindow, bool $networkDown = false): bool {
    if (!empty($prev['alerted'])) return false;
    if ($networkDown && (!array_key_exists('suppress_when_network_down', $cfg['alerts'] ?? [])
        || !empty($cfg['alerts']['suppress_when_network_down']))) return false;
    return true;
}

function alerts_should_send_reminder(array $prev, array $cfg, bool $inWindow): bool {
    if (!$inWindow) return false;
    if (empty($cfg['alerts']['pointeuse_repeat_offline'])) return false;
    if (($prev['status'] ?? null) !== 'ko' || empty($prev['alerted'])) return false;
    $minutes = max(1, (int)($cfg['alerts']['pointeuse_repeat_offline_minutes'] ?? 240));
    $last = trim((string)($prev['last_alert_at'] ?? ''));
    if ($last === '') return true;
    try {
        return (new DateTime('now')) >= (new DateTime($last))->modify('+' . $minutes . ' minutes');
    } catch (Throwable $e) {
        return true;
    }
}

function alerts_should_send_recovery(array $prev, array $cfg): bool {
    if (empty($cfg['alerts']['notify_recovery'])) return false;
    return ($prev['status'] ?? null) === 'ko' && !empty($prev['alerted']);
}

function app_pointeuse_is_removed(array $dev): bool {
    $id = strtolower(trim((string)($dev['id'] ?? '')));
    $name = app_norm_store_key((string)($dev['name'] ?? ''));
    $key = trim((string)($dev['ip'] ?? '')) . ':' . (int)($dev['port'] ?? 4370) . '|' . trim((string)($dev['machineNo'] ?? ''));
    return in_array($id, ['p_35_137', 'p_28_133', 'p_11_112', 'p_2_104'], true)
        || in_array($name, ['m avenu'], true)
        || in_array($key, ['192.168.1.201:4370|137', '192.168.36.201:4370|112', '192.168.27.201:4370|104'], true);
}

function app_pointeuse_state_is_removed(string $key, array $state = []): bool {
    $parts = explode('|', $key, 2);
    [$host, $port] = array_pad(explode(':', $parts[0], 2), 2, '4370');
    return app_pointeuse_is_removed([
        'id'=>(string)($state['id'] ?? ''),
        'name'=>(string)($state['name'] ?? $state['last_seen_name'] ?? ''),
        'ip'=>$host,
        'port'=>(int)$port,
        'machineNo'=>$parts[1] ?? '',
    ]);
}

function app_filter_removed_pointeuse_states(array $states): array {
    $out = [];
    foreach ($states as $key => $state) {
        if (app_pointeuse_state_is_removed((string)$key, is_array($state) ? $state : [])) continue;
        $out[$key] = $state;
    }
    return $out;
}

function app_cleanup_removed_pointeuse_states(array &$states): void {
    foreach (array_keys($states) as $key) {
        if (!app_pointeuse_state_is_removed((string)$key, is_array($states[$key]) ? $states[$key] : [])) continue;
        unset($states[$key]);
        try { db_delete_device_state('pointeuse', (string)$key); } catch (Throwable $e) {}
    }
}

function app_dedupe_pointeuse_devices(array $devices): array {
    $out = [];
    $seen = [];
    foreach ($devices as $dev) {
        if (!is_array($dev) || app_pointeuse_is_removed($dev)) continue;
        $name = app_norm_store_key((string)($dev['name'] ?? ''));
        $addr = trim((string)($dev['ip'] ?? '')) . ':' . (int)($dev['port'] ?? 4370) . '|' . trim((string)($dev['machineNo'] ?? ''));
        $keys = array_filter([$name !== '' ? 'name:' . $name : '', $addr !== '|0' ? 'addr:' . $addr : '']);
        $keepIdx = null;
        foreach ($keys as $k) {
            if (isset($seen[$k])) { $keepIdx = $seen[$k]; break; }
        }
        if ($keepIdx !== null) {
            $existing = &$out[$keepIdx];
            if (trim((string)($existing['machineNo'] ?? '')) === '' && trim((string)($dev['machineNo'] ?? '')) !== '') {
                $existing['machineNo'] = $dev['machineNo'];
            }
            if (empty($existing['id']) && !empty($dev['id'])) $existing['id'] = $dev['id'];
            continue;
        }
        foreach ($keys as $k) $seen[$k] = count($out);
        $out[] = $dev;
    }
    return $out;
}

function alerts_merge_shared_flags(string $type, array &$devicesState): void {
    try {
        foreach (db_device_states($type) as $key => $shared) {
            if (!array_key_exists('alerted', $shared)) continue;
            if (isset($devicesState[$key])) {
                if (!array_key_exists('alerted', $devicesState[$key])) {
                    $devicesState[$key]['alerted'] = !empty($shared['alerted']);
                }
                if (!array_key_exists('last_alert_at', $devicesState[$key]) && !empty($shared['last_alert_at'])) {
                    $devicesState[$key]['last_alert_at'] = $shared['last_alert_at'];
                }
            }
        }
    } catch (Throwable $e) {
    }
}

