<?php
require_once __DIR__ . '/Database.php';

function network_ip_is_private(string $ip): bool {
    $ip = trim($ip);
    if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) === false) return false;
    if (strpos($ip, '127.') === 0) return true;
    if (strpos($ip, '10.') === 0) return true;
    if (strpos($ip, '192.168.') === 0) return true;
    if (preg_match('/^172\.(1[6-9]|2\d|3[01])\./', $ip)) return true;
    if (preg_match('/^100\.(6[4-9]|[7-9]\d|1[01]\d|12[0-7])\./', $ip)) return true;
    return false;
}

function network_path_for_ip(string $ip): string {
    return network_ip_is_private($ip) ? 'vpn' : 'public';
}

function network_tcp_probe(string $host, int $port, float $timeout = 1.5): array {
    $start = microtime(true);
    $sock = @fsockopen($host, $port, $errno, $errstr, $timeout);
    if ($sock) {
        $ms = (int)round((microtime(true) - $start) * 1000);
        fclose($sock);
        return ['ok'=>true, 'ms'=>$ms, 'error'=>null];
    }
    return ['ok'=>false, 'ms'=>(int)round((microtime(true) - $start) * 1000), 'error'=>trim((string)$errstr) ?: ("Socket error " . (int)$errno)];
}

function network_collect_targets(array $cfg): array {
    require_once ($cfg['compteur']['function_file'] ?? (__DIR__ . '/../function.php'));
    if (!isset($Compteurs) || !is_array($Compteurs)) {
        require ($cfg['compteur']['variables_file'] ?? (__DIR__ . '/../variables.php'));
    }
    $boutiques = $Compteurs ?? [];
    $boutiques = merge_custom_compteurs($boutiques, $cfg);
    $targets = [];
    foreach ($boutiques as $code => $data) {
        $ips = is_array($data['ip'] ?? null) ? $data['ip'] : [$data['ip'] ?? ''];
        foreach ($ips as $ip) {
            $ip = trim((string)$ip);
            if ($ip === '') continue;
            $parts = explode(':', $ip, 2);
            $host = $parts[0];
            $port = isset($parts[1]) && ctype_digit($parts[1]) ? (int)$parts[1] : 1100;
            $targets[] = [
                'type'=>'Compteur',
                'name'=>(string)($data['nom_boutique'] ?? $code),
                'code'=>(string)$code,
                'ip'=>$host,
                'port'=>$port,
                'path'=>network_path_for_ip($host),
            ];
        }
    }
    foreach (db_devices('pointeuse') as $dev) {
        $host = trim((string)($dev['ip'] ?? ''));
        if ($host === '') continue;
        $targets[] = [
            'type'=>'Pointeuse',
            'name'=>(string)($dev['name'] ?? ''),
            'code'=>(string)($dev['machine_no'] ?? ''),
            'ip'=>$host,
            'port'=>(int)($dev['port'] ?? 4370),
            'path'=>network_path_for_ip($host),
        ];
    }
    return $targets;
}

function network_diagnostics(array $cfg, int $samplePerPath = 4): array {
    $targets = network_collect_targets($cfg);
    $byPath = ['vpn'=>[], 'public'=>[]];
    foreach ($targets as $t) $byPath[$t['path']][] = $t;

    $results = [];
    foreach ($byPath as $path => $list) {
        $ok = 0;
        $checked = 0;
        $samples = [];
        $slice = array_slice($list, 0, $samplePerPath);
        foreach ($slice as $t) {
            $probe = network_tcp_probe($t['ip'], $t['port'], 1.5);
            $checked++;
            if ($probe['ok']) $ok++;
            $samples[] = [
                'type'=>$t['type'], 'name'=>$t['name'], 'ip'=>$t['ip'], 'port'=>$t['port'],
                'ok'=>$probe['ok'], 'ms'=>$probe['ms'], 'error'=>$probe['error'],
            ];
        }
        $results[$path] = [
            'configured'=>count($list),
            'checked'=>$checked,
            'ok'=>$ok,
            'samples'=>$samples,
        ];
    }

    $vpn = $results['vpn'];
    $pub = $results['public'];
    if ($vpn['checked'] > 0 && $vpn['ok'] === 0) {
        $conclusion = 'Reseau HQ / VPN site-a-site non joignable depuis ce conteneur. Connectez OpenVPN (LAN HQ) ou lancez le monitoring depuis le LAN HQ pour atteindre les IP privees des boutiques.';
        $state = 'vpn_off';
    } elseif ($pub['checked'] > 0 && $pub['ok'] === 0 && $vpn['ok'] > 0) {
        $conclusion = 'VPN HQ actif, mais les boutiques en IP publique / port forwarding sont injoignables. Verifiez le port forwarding ou le pare-feu operateur.';
        $state = 'public_off';
    } elseif ($vpn['ok'] > 0 || $pub['ok'] > 0) {
        $conclusion = 'Chemins reseau operationnels. Les appareils restants en KO sont probablement hors ligne ou sur un tunnel VPN site-a-site non route.';
        $state = 'ok';
    } else {
        $conclusion = 'Aucun chemin reseau joignable. Verifiez la connectivite du conteneur et les routes VPN.';
        $state = 'unknown';
    }

    return [
        'checked_at'=>date('Y-m-d H:i:s'),
        'state'=>$state,
        'conclusion'=>$conclusion,
        'vpn'=>$vpn,
        'public'=>$pub,
        'totals'=>[
            'vpn'=>count($byPath['vpn']),
            'public'=>count($byPath['public']),
        ],
    ];
}

function network_cache_path(): string {
    return (__DIR__ . '/data/network_check.json');
}

function network_cached_diagnostics(): ?array {
    $path = network_cache_path();
    if (!is_file($path)) return null;
    $data = json_decode((string)@file_get_contents($path), true);
    return is_array($data) ? $data : null;
}

function network_save_diagnostics(array $data): void {
    file_put_contents(network_cache_path(), json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
}

function network_path_is_down(string $path, int $maxAgeSeconds = 1200): bool {
    $diag = network_cached_diagnostics();
    if (!$diag) return false;
    $ts = !empty($diag['checked_at']) ? strtotime((string)$diag['checked_at']) : 0;
    if ($ts <= 0 || (time() - $ts) > $maxAgeSeconds) return false;
    $state = (string)($diag['state'] ?? '');
    return ($state === 'vpn_off' && $path === 'vpn')
        || ($state === 'public_off' && $path === 'public')
        || ($state === 'unknown');
}

function cron_heartbeat_path(): string {
    return __DIR__ . '/data/cron_heartbeat.json';
}

function cron_heartbeat_write(): void {
    file_put_contents(cron_heartbeat_path(), json_encode(['at'=>date('Y-m-d H:i:s'), 'ts'=>time()]));
}

function cron_heartbeat_status(int $maxAgeSeconds = 180): array {
    $path = cron_heartbeat_path();
    if (!is_file($path)) return ['ok'=>false, 'last_at'=>null, 'age_seconds'=>null];
    $data = json_decode((string)@file_get_contents($path), true);
    $ts = (int)($data['ts'] ?? 0);
    $age = $ts > 0 ? (time() - $ts) : null;
    return [
        'ok'=>$age !== null && $age <= $maxAgeSeconds,
        'last_at'=>$data['at'] ?? null,
        'age_seconds'=>$age,
    ];
}
