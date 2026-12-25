<?php
// api.php - JSON API for React frontend
header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: no-referrer');
header('Cache-Control: no-store');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, X-CSRF-Token');
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { http_response_code(204); exit; }
set_time_limit(0);

require_once __DIR__ . '/app/common.php';
require_once __DIR__ . '/app/Auth.php';
require_once __DIR__ . '/app/compteur_health.php';
require_once __DIR__ . '/app/pointeuse_runner.php';
require_once __DIR__ . '/app/PointeuseTimeSync.php';
require_once __DIR__ . '/app/Mailer.php';

auth_start_session();
$cfg = app_load_config();
$action = $_GET['action'] ?? $_POST['action'] ?? 'status';
$mutatingActions = [
    'auth_setup','auth_login','auth_logout','settings_save','test_mail','run',
    'compteur_health','pointeuse_health','network_check','backup_now','prune_now','alerts_ack',
    'users_save','users_delete','roles_save','roles_delete','registry_save','registry_delete',
    'devices_manage_save','devices_manage_delete','store_emails_save','pointeuse_time_sync_run',
];
if (in_array($action, $mutatingActions, true)) {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') json_out(['ok'=>false, 'error'=>'Methode non autorisee.'], 405);
    $token = (string)($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    $expected = auth_csrf_token();
    if ($token === '' || $expected === '' || !hash_equals($expected, $token)) {
        json_out(['ok'=>false, 'error'=>'Jeton de securite invalide.', 'csrf_token'=>$expected], 403);
    }
}

function json_out($data, int $code = 200): void {
    http_response_code($code);
    echo json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}
function read_json_input(): array {
    $raw = file_get_contents('php://input');
    if (!$raw) return [];
    $d = json_decode($raw, true);
    return is_array($d) ? $d : [];
}
function configured_compteurs($compteurs): array {
    $out = [];
    foreach ((array)$compteurs as $code => $data) {
        $ips = is_array($data['ip'] ?? null) ? array_values($data['ip']) : [$data['ip'] ?? ''];
        $ips = array_values(array_filter(array_map('trim', $ips), fn($x) => $x !== ''));
        $out[] = [
            'code' => (string)$code,
            'name' => (string)($data['nom_boutique'] ?? $code),
            'ips' => $ips,
            'ip' => implode(' / ', $ips),
        ];
    }
    usort($out, fn($a, $b) => strcasecmp($a['name'] . $a['code'], $b['name'] . $b['code']));
    return $out;
}

function tail_lines($file, $n=200){
    if (!file_exists($file)) return [];
    $lines = @file($file, FILE_IGNORE_NEW_LINES);
    if (!$lines) return [];
    return array_map(function($line) {
        if (preg_match('//u', $line)) return $line;
        if (function_exists('iconv')) {
            $converted = @iconv('Windows-1252', 'UTF-8//IGNORE', $line);
            if ($converted !== false) return $converted;
        }
        return preg_replace('/[^\x09\x0A\x0D\x20-\x7E]/', '?', $line);
    }, array_slice($lines, -$n));
}

function dedupe_pointeuse_devices($devices): array {
    return app_dedupe_pointeuse_devices((array)$devices);
}

function api_check_new_pointeuse(array $dev, array $cfg): array {
    try {
        $key = trim((string)($dev['ip'] ?? '')) . ':' . (int)($dev['port'] ?? 4370) . '|' . trim((string)($dev['machineNo'] ?? ''));
        $quickCfg = $cfg;
        $quickCfg['pointeuse']['connect_timeout'] = min(3, (int)($cfg['pointeuse']['connect_timeout'] ?? 5));
        return pointeuse_health_run($quickCfg, $key);
    } catch (Throwable $e) {
        return ['error'=>$e->getMessage()];
    }
}

function api_check_new_compteur(string $code, string $ipPort, array $cfg): array {
    try {
        $key = strtoupper($code) . '|' . $ipPort;
        $quickCfg = $cfg;
        $quickCfg['hourly_check']['connect_timeout'] = min(3, (int)($cfg['hourly_check']['connect_timeout'] ?? ($cfg['compteur']['connect_timeout'] ?? 3)));
        return compteur_health_run($quickCfg, $key);
    } catch (Throwable $e) {
        return ['error'=>$e->getMessage()];
    }
}

function output_month_label(string $month): string {
    $names = ['Janvier','Fevrier','Mars','Avril','Mai','Juin','Juillet','Aout','Septembre','Octobre','Novembre','Decembre'];
    $parts = explode('-', $month);
    $m = isset($names[(int)($parts[1] ?? 1) - 1]) ? $names[(int)($parts[1] ?? 1) - 1] : $month;
    return $m . ' ' . ($parts[0] ?? '');
}

function output_folder_info(string $kind, string $folder, string $dir): array {
    $files = [];
    foreach (glob($dir . '/*') ?: [] as $f) {
        if (!is_file($f)) continue;
        $files[] = ['name'=>basename($f), 'size'=>filesize($f), 'modified_at'=>date('Y-m-d H:i:s', filemtime($f))];
    }
    usort($files, fn($a, $b) => strcmp($a['name'], $b['name']));
    return [
        'kind'=>$kind,
        'folder'=>$folder,
        'key'=>str_replace('/', '-', $folder),
        'label'=>$folder === 'latest' ? 'Derniere extraction (ERP)' : $folder,
        'created_at'=>date('Y-m-d H:i:s', filemtime($dir)),
        'files'=>$files,
    ];
}

$authStore = auth_load_store();
$currentUser = auth_current_user();
$needsSetup = empty($authStore['users']);
$publicActions = ['auth_status', 'auth_setup', 'auth_login', 'auth_logout', 'auth_me'];
$permissionMap = [
    'status'=>'view', 'pointeuse_devices'=>'view', 'db_stats'=>'view',
    'network_check'=>'view', 'export_csv'=>'view', 'output_list'=>'view', 'output_file'=>'view',
    'backup_now'=>'settings', 'backup_list'=>'settings', 'prune_now'=>'settings',
    'logs'=>'logs', 'alerts'=>'logs', 'alerts_ack'=>'logs', 'settings_get'=>'settings', 'settings_save'=>'settings', 'test_mail'=>'settings',
    'run'=>'run', 'compteur_health'=>'health', 'pointeuse_health'=>'health',
    'users_list'=>'manage_users', 'users_save'=>'manage_users', 'users_delete'=>'manage_users',
    'roles_list'=>'manage_users', 'roles_save'=>'manage_roles', 'roles_delete'=>'manage_roles',
    'registry_list'=>'view', 'registry_save'=>'run', 'registry_delete'=>'run',
    'devices_manage_list'=>'view', 'devices_manage_save'=>'run', 'devices_manage_delete'=>'run',
    'store_emails_list'=>'view', 'store_emails_save'=>'settings',
    'pointeuse_time_sync_status'=>'view', 'pointeuse_time_sync_run'=>'run',
];
$requirePermission = function(string $permission) use (&$currentUser, $needsSetup) {
    if ($needsSetup) json_out(['ok'=>false, 'error'=>'Initialisation administrateur requise.', 'needs_setup'=>true], 403);
    if (!auth_can($currentUser, $permission)) {
        json_out(['ok'=>false, 'error'=>$currentUser ? 'Acces refuse.' : 'Connexion requise.', 'auth_required'=>!$currentUser], $currentUser ? 403 : 401);
    }
};
if (!in_array($action, $publicActions, true)) {
    $requirePermission($permissionMap[$action] ?? 'view');
}

try {
    switch ($action) {
        case 'auth_status': {
            $store = auth_load_store();
            $user = auth_current_user();
            json_out([
                'ok'=>true,
                'authenticated'=>!!$user,
                'needs_setup'=>empty($store['users']),
                'user'=>$user,
                'permissions'=>auth_all_permissions(),
                'csrf_token'=>auth_csrf_token(),
            ]);
            break;
        }

        case 'auth_me': {
            json_out(['ok'=>true, 'user'=>auth_current_user()]);
            break;
        }

        case 'auth_setup': {
            $input = read_json_input();
            $result = auth_setup((string)($input['username'] ?? ''), (string)($input['name'] ?? ''), (string)($input['password'] ?? ''));
            if (empty($result['ok'])) json_out($result, 400);
            $result['csrf_token'] = auth_csrf_token();
            json_out($result);
            break;
        }

        case 'auth_login': {
            $input = read_json_input();
            $result = auth_login((string)($input['username'] ?? ''), (string)($input['password'] ?? ''));
            if (empty($result['ok'])) json_out($result, 401);
            $result['csrf_token'] = auth_csrf_token();
            json_out($result);
            break;
        }

        case 'auth_logout': {
            auth_logout();
            json_out(['ok'=>true]);
            break;
        }

        case 'status': {
            $compteurState = [
                'last_summary' => db_last_summary('compteur'),
                'devices' => db_device_states('compteur'),
                'runs' => db_recent_runs('compteur', 20),
            ];
            $healthState = [
                'last_summary' => db_last_summary('compteur_health'),
                'devices' => db_device_states('compteur'),
                'runs' => db_recent_runs('compteur_health', 24),
                'enabled' => !empty($cfg['hourly_check']['enabled']),
            ];
            $pointeuseDbStates = app_filter_removed_pointeuse_states(db_device_states('pointeuse'));
            $pointeuseState = [
                'last_summary' => db_last_summary('pointeuse'),
                'devices' => $pointeuseDbStates,
                'runs' => db_recent_runs('pointeuse', 20),
            ];
            $pointeuseHealthState = [
                'last_summary' => db_last_summary('pointeuse_health'),
                'devices' => $pointeuseDbStates,
                'runs' => db_recent_runs('pointeuse_health', 24),
                'enabled' => !empty($cfg['hourly_pointeuse_check']['enabled']),
            ];
            $pointeuseDevices = db_devices('pointeuse');
            if (empty($pointeuseDevices)) $pointeuseDevices = read_json_file($cfg['pointeuse']['devices_file'], []);
            if (empty($pointeuseDevices) && !empty($cfg['pointeuse']['default_devices_file'])) $pointeuseDevices = read_json_file($cfg['pointeuse']['default_devices_file'], []);
            // also load compteur definitions for context
            $compteurs = [];
            $vars = $cfg['compteur']['variables_file'] ?? (__DIR__ . '/variables.php');
            if (file_exists($vars)) {
                // variables.php defines $Compteurs
                $Compteurs = [];
                include $vars; // include (not once) in isolated scope? but it sets $Compteurs
                if (isset($Compteurs) && is_array($Compteurs)) $compteurs = $Compteurs;
                $compteurs = merge_custom_compteurs($compteurs, $cfg);
            }
            $smtp = $cfg['smtp'] ?? [];
            $smtpConfigured = !empty($smtp['host']) && !empty($smtp['from_email']) && !empty($smtp['to'])
                && !empty($smtp['password']) && ($smtp['password'] !== 'CHANGE_ME')
                && ($smtp['host'] !== 'smtp.example.com');
            json_out([
                'ok' => true,
                'now' => date('Y-m-d H:i:s'),
                'timezone' => $cfg['timezone'] ?? null,
                'clock' => [
                    'now' => date('Y-m-d H:i:s'),
                    'label' => $cfg['timezone_label'] ?? 'Maroc AUTO',
                    'offset' => date('P'),
                    'utc' => gmdate('Y-m-d H:i:s'),
                    'expected_offset' => sprintf('%+03d:00', app_morocco_auto_offset()),
                    'ok' => date('P') === sprintf('%+03d:00', app_morocco_auto_offset()),
                ],
                'database' => db_stats(),
                'smtp_configured' => $smtpConfigured,
                'monitor' => [
                    'cron' => cron_heartbeat_status(),
                    'network' => network_cached_diagnostics(),
                ],
                'compteur' => [
                    'last_summary' => $compteurState['last_summary'] ?? null,
                    'last_run_at' => $compteurState['last_summary']['run_at'] ?? null,
                    'devices' => $compteurState['devices'] ?? [],
                    'runs' => array_slice($compteurState['runs'] ?? [], 0, 20),
                    'configured' => configured_compteurs($compteurs),
                    'configured_count' => count($compteurs),
                    'health' => [
                    'last_summary' => $healthState['last_summary'] ?? null,
                    'last_run_at' => $healthState['last_summary']['run_at'] ?? null,
                    'devices' => $healthState['devices'] ?? [],
                    'runs' => array_slice($healthState['runs'] ?? [], 0, 24),
                    'enabled' => !empty($cfg['hourly_check']['enabled']),
                ],
            ],
            'pointeuse' => [
                    'last_summary' => $pointeuseHealthState['last_summary'] ?? $pointeuseState['last_summary'] ?? null,
                    'last_run_at' => ($pointeuseHealthState['last_summary'] ?? $pointeuseState['last_summary'] ?? [])['run_at'] ?? null,
                    'devices' => $pointeuseHealthState['devices'] ?? $pointeuseState['devices'] ?? [],
                    'runs' => array_slice($pointeuseHealthState['runs'] ?? $pointeuseState['runs'] ?? [], 0, 20),
                    'configured' => dedupe_pointeuse_devices($pointeuseDevices),
                    'health' => [
                        'last_summary' => $pointeuseHealthState['last_summary'] ?? null,
                        'last_run_at' => $pointeuseHealthState['last_summary']['run_at'] ?? null,
                        'devices' => $pointeuseHealthState['devices'] ?? [],
                        'runs' => array_slice($pointeuseHealthState['runs'] ?? [], 0, 24),
                        'enabled' => !empty($cfg['hourly_pointeuse_check']['enabled']),
                    ],
                ],
            ]);
            break;
        }

        case 'network_check': {
            $result = network_diagnostics($cfg);
            network_save_diagnostics($result);
            json_out(['ok'=>true, 'network'=>$result]);
            break;
        }

        case 'backup_now': {
            require_once __DIR__ . '/app/backup.php';
            $result = db_backup_run($cfg);
            $result['backups'] = db_backup_list();
            json_out($result);
            break;
        }

        case 'backup_list': {
            require_once __DIR__ . '/app/backup.php';
            json_out(['ok'=>true, 'backups'=>db_backup_list()]);
            break;
        }

        case 'prune_now': {
            require_once __DIR__ . '/app/backup.php';
            $keepDays = (int)($cfg['alerts']['retention_days'] ?? 30);
            json_out(app_prune_data($cfg, $keepDays));
            break;
        }

        case 'export_csv': {
            $kind = (string)($_GET['kind'] ?? 'devices');
            $rows = [];
            $filename = 'export-' . $kind . '-' . date('Ymd-His') . '.csv';
            if ($kind === 'devices') {
                $headers = ['Type','Code','Nom','IP','Port','Statut','Path','Dernier OK','Dernier KO','Dernier controle','Derniere erreur'];
                foreach (db_device_states('compteur') as $key => $s) {
                    $parts = explode('|', (string)$key, 2);
                    $ip = (string)($s['ip'] ?? $parts[1] ?? '');
                    $host = explode(':', $ip)[0];
                    $rows[] = ['Compteur', $parts[0], $s['boutiqueName'] ?? $s['last_seen_name'] ?? '', $ip, '', $s['status'] ?? '', network_path_for_ip($host), $s['last_ok_at'] ?? '', $s['last_ko_at'] ?? '', $s['last_check_at'] ?? '', $s['last_error'] ?? ''];
                }
                foreach (db_device_states('pointeuse') as $key => $s) {
                    $parts = explode('|', (string)$key, 2);
                    $hostPort = $parts[0];
                    $host = explode(':', $hostPort)[0];
                    $rows[] = ['Pointeuse', $parts[1] ?? '', $s['name'] ?? '', $host, $s['port'] ?? '', $s['status'] ?? '', network_path_for_ip($host), $s['last_ok_at'] ?? '', $s['last_ko_at'] ?? '', $s['last_check_at'] ?? '', $s['last_error'] ?? ''];
                }
            } elseif ($kind === 'runs') {
                $headers = ['Run ID','Type','Date','OK','KO','Total'];
                foreach (db_all('SELECT id, run_type, run_at, ok_count, ko_count, total_count FROM runs ORDER BY id DESC LIMIT 500') as $r) {
                    $rows[] = [$r['id'], $r['run_type'], $r['run_at'], $r['ok_count'], $r['ko_count'], $r['total_count']];
                }
            } elseif ($kind === 'alerts') {
                $headers = ['ID','Date','Type','Titre','Mail OK','Erreur mail'];
                foreach (db_alerts(500) as $a) {
                    $rows[] = [$a['id'] ?? '', $a['sent_at'] ?? $a['created_at'] ?? '', $a['run_type'] ?? '', $a['title'] ?? '', !empty($a['mail_ok']) ? 'oui' : 'non', $a['mail_error'] ?? ''];
                }
            } elseif ($kind === 'registry') {
                $headers = ['Type','Ville','Boutique','Installee','Reception','Probleme','Commentaire','Date prevue','IP','Port','N machine','Code'];
                $reg = db_registry_all();
                foreach (['pointeuses','compteurs'] as $bucket) {
                    foreach (($reg[$bucket] ?? []) as $item) {
                        $rows[] = [$bucket, $item['city'] ?? '', $item['store_name'] ?? '', !empty($item['installed']) ? 'oui' : 'non', !empty($item['receiving']) ? 'oui' : 'non', $item['problem'] ?? '', $item['comment'] ?? '', $item['planned_fix_date'] ?? '', $item['ip'] ?? '', $item['port'] ?? '', $item['machineNo'] ?? '', $item['code'] ?? ''];
                    }
                }
            } else {
                json_out(['ok'=>false, 'error'=>'Type d’export inconnu.'], 400);
            }
            header('Content-Type: text/csv; charset=utf-8');
            header('Content-Disposition: attachment; filename="' . $filename . '"');
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, $headers, ';');
            foreach ($rows as $r) fputcsv($out, $r, ';');
            fclose($out);
            exit;
        }

        case 'logs': {
            $log = $cfg['log_file'] ?? (__DIR__ . '/app/logs/app.log');
            $n = max(10, min(1000, (int)($_GET['n'] ?? 200)));
            json_out(['ok'=>true,'lines'=>tail_lines($log, $n), 'file'=>$log, 'alerts'=>db_alerts(100)]);
            break;
        }

        case 'alerts': {
            $n = max(1, min(1000, (int)($_GET['n'] ?? 100)));
            json_out(['ok'=>true,'alerts'=>db_alerts($n)]);
            break;
        }

        case 'alerts_ack': {
            $input = read_json_input();
            $id = (int)($input['id'] ?? $_GET['id'] ?? 0);
            if ($id <= 0) json_out(['ok'=>false, 'error'=>'Identifiant invalide.'], 400);
            $ok = db_alert_ack($id, (string)($currentUser['username'] ?? ''));
            json_out(['ok'=>$ok, 'id'=>$id]);
            break;
        }

        case 'db_stats': {
            json_out(['ok'=>true,'database'=>db_stats()]);
            break;
        }

        case 'settings_get': {
            $password = (string)($cfg['smtp']['password'] ?? '');
            $safeCfg = $cfg;
            $safeCfg['smtp']['password'] = '';
            $safeCfg['smtp']['password_set'] = ($password !== '' && $password !== 'CHANGE_ME');
            json_out([
                'ok'=>true,
                'config'=>$safeCfg,
                'has_local'=>file_exists(defined('APP_CONFIG_LOCAL_PATH') ? APP_CONFIG_LOCAL_PATH : (__DIR__ . '/config.local.php')),
                'in_database'=>!empty(db_get_setting('config', [])),
                'database'=>db_stats(),
            ]);
            break;
        }

        case 'settings_save': {
            $input = read_json_input();
            $localFile = defined('APP_CONFIG_LOCAL_PATH') ? APP_CONFIG_LOCAL_PATH : (__DIR__ . '/config.local.php');
            $local = file_exists($localFile) ? (require $localFile) : [];
            if (!is_array($local)) $local = [];
            $stored = db_get_setting('config', []);
            if (is_array($stored) && !empty($stored)) $local = $stored;

            $smtp = $local['smtp'] ?? [];
            $inSmtp = $input['smtp'] ?? [];
            $smtp['host'] = trim((string)($inSmtp['host'] ?? $smtp['host'] ?? ''));
            $smtp['port'] = (int)($inSmtp['port'] ?? $smtp['port'] ?? 587);
            $smtp['encryption'] = trim((string)($inSmtp['encryption'] ?? $smtp['encryption'] ?? 'tls'));
            $smtp['username'] = trim((string)($inSmtp['username'] ?? $smtp['username'] ?? ''));
            if (array_key_exists('password', $inSmtp) && (string)$inSmtp['password'] !== '') {
                $smtp['password'] = (string)$inSmtp['password'];
            } elseif (!isset($smtp['password'])) {
                $smtp['password'] = '';
            }
            $smtp['from_email'] = trim((string)($inSmtp['from_email'] ?? $smtp['from_email'] ?? ''));
            $smtp['from_name'] = trim((string)($inSmtp['from_name'] ?? $smtp['from_name'] ?? 'Monitoring Compteurs/Pointeuses'));
            $to = $inSmtp['to'] ?? ($smtp['to'] ?? []);
            if (is_string($to)) $to = preg_split('/[\r\n,;]+/', $to);
            $to = array_values(array_filter(array_map('trim', is_array($to)?$to:[]), fn($x)=>$x!==''));
            $smtp['to'] = $to;
            $smtp['timeout'] = max(5, (int)($inSmtp['timeout'] ?? $smtp['timeout'] ?? 20));

            $alerts = $local['alerts'] ?? [];
            $inAlerts = $input['alerts'] ?? [];
            $alerts['notify_recovery'] = (bool)($inAlerts['notify_recovery'] ?? $alerts['notify_recovery'] ?? true);
            $alerts['repeat_offline_minutes'] = max(1, (int)($inAlerts['repeat_offline_minutes'] ?? $alerts['repeat_offline_minutes'] ?? 180));

            $compteur = $local['compteur'] ?? [];
            $inC = $input['compteur'] ?? [];
            $compteur['enabled'] = (bool)($inC['enabled'] ?? $compteur['enabled'] ?? true);
            $compteur['days_back'] = max(1, (int)($inC['days_back'] ?? $compteur['days_back'] ?? 7));

            $hourly = $local['hourly_check'] ?? ($cfg['hourly_check'] ?? []);
            $inH = $input['hourly_check'] ?? [];
            $hourly['enabled'] = (bool)($inH['enabled'] ?? $hourly['enabled'] ?? true);
            $hourly['send_alerts'] = (bool)($inH['send_alerts'] ?? $hourly['send_alerts'] ?? true);
            $hourly['send_hourly_summary'] = (bool)($inH['send_hourly_summary'] ?? $hourly['send_hourly_summary'] ?? false);
            if (empty($hourly['state_file'])) $hourly['state_file'] = $cfg['hourly_check']['state_file'] ?? (__DIR__ . '/app/data/compteur_health_state.json');

            $hourlyPointeuse = $local['hourly_pointeuse_check'] ?? ($cfg['hourly_pointeuse_check'] ?? []);
            $inHP = $input['hourly_pointeuse_check'] ?? [];
            $hourlyPointeuse['enabled'] = (bool)($inHP['enabled'] ?? $hourlyPointeuse['enabled'] ?? true);
            $hourlyPointeuse['send_alerts'] = (bool)($inHP['send_alerts'] ?? $hourlyPointeuse['send_alerts'] ?? true);
            $hourlyPointeuse['send_hourly_summary'] = (bool)($inHP['send_hourly_summary'] ?? $hourlyPointeuse['send_hourly_summary'] ?? false);
            if (empty($hourlyPointeuse['state_file'])) $hourlyPointeuse['state_file'] = $cfg['hourly_pointeuse_check']['state_file'] ?? (__DIR__ . '/app/data/pointeuse_health_state.json');

            $pointeuse = $local['pointeuse'] ?? [];
            $inP = $input['pointeuse'] ?? [];
            $pointeuse['enabled'] = (bool)($inP['enabled'] ?? $pointeuse['enabled'] ?? true);
            $pointeuse['extract_on_check'] = (bool)($inP['extract_on_check'] ?? $pointeuse['extract_on_check'] ?? true);
            $pointeuse['days_back'] = max(1, (int)($inP['days_back'] ?? $pointeuse['days_back'] ?? 7));
            $pointeuse['connect_timeout'] = max(1, (int)($inP['connect_timeout'] ?? $pointeuse['connect_timeout'] ?? 5));

            $newLocal = $local;
            $newLocal['timezone'] = trim((string)($input['timezone'] ?? $local['timezone'] ?? $cfg['timezone'] ?? 'auto'));
            $newLocal['smtp'] = $smtp;
            $newLocal['alerts'] = $alerts;
            $newLocal['compteur'] = $compteur;
            $newLocal['hourly_check'] = $hourly;
            $newLocal['hourly_pointeuse_check'] = $hourlyPointeuse;
            $newLocal['pointeuse'] = $pointeuse;

            $export = "<?php\nreturn " . var_export($newLocal, true) . ";\n";
            $tmpFile = $localFile . '.tmp';
            if (@file_put_contents($tmpFile, $export) === false || !@rename($tmpFile, $localFile)) {
                @unlink($tmpFile);
                json_out(['ok'=>false,'error'=>"Impossible d'ecrire config.local.php"], 500);
            }
            db_set_setting('config', $newLocal);
            $saved = app_load_config();
            $saved['smtp']['password'] = '';
            $saved['smtp']['password_set'] = (($newLocal['smtp']['password'] ?? '') !== '' && ($newLocal['smtp']['password'] ?? '') !== 'CHANGE_ME');
            json_out(['ok'=>true,'message'=>'Configuration enregistree dans la base SQLite','config'=>$saved,'database'=>db_stats()]);
            break;
        }

        case 'test_mail': {
            // Save first if payload provided? no, just test current config
            $input = read_json_input();
            $useCfg = $cfg;
            // allow testing with unsaved password if provided
            if (!empty($input['smtp']) && is_array($input['smtp'])) {
                $useCfg['smtp'] = array_merge($useCfg['smtp'], $input['smtp']);
                if (empty($input['smtp']['password'])) $useCfg['smtp']['password'] = $cfg['smtp']['password'] ?? '';
                if (isset($input['smtp']['to']) && is_string($input['smtp']['to'])) {
                    $useCfg['smtp']['to'] = array_values(array_filter(array_map('trim', preg_split('/[\r\n,;]+/', $input['smtp']['to']))));
                }
            }
            $mailer = new Mailer($useCfg['smtp'] ?? []);
            $content = '<p style="margin:0 0 18px;">Bonjour ' . pointeuse_mail_e(pointeuse_mail_admin_name($useCfg)) . ',</p>'
                . '<p style="margin:0 0 18px;">Ceci est un test SMTP du syst&egrave;me de supervision.</p>'
                . pointeuse_mail_line('Serveur SMTP', (string)($useCfg['smtp']['host'] ?? ''))
                . pointeuse_mail_line('Fenêtre horaire', '10:00 - 22:00 (heure Maroc)');
            $html = pointeuse_mail_shell('Test SMTP', '&#128236;', '#1d4ed8', $content, $useCfg);
            $text = "Test SMTP\n\nBonjour " . pointeuse_mail_admin_name($useCfg) . ",\n\nCeci est un test SMTP du systeme de supervision.\n\n"
                . "Serveur SMTP: " . ($useCfg['smtp']['host'] ?? '') . "\n\nFenetre horaire: 10:00 - 22:00 (heure Maroc)\n\n"
                . ($useCfg['smtp']['from_name'] ?? 'Monitoring Compteurs/Pointeuses') . ' - ' . pointeuse_mail_date($useCfg);
            $res = $mailer->sendHtml('Test SMTP - Monitoring Compteurs/Pointeuses', $html, $text);
            json_out(['ok'=>!empty($res['ok']), 'result'=>$res]);
            break;
        }

        case 'compteur_health': {
            json_out(['ok'=>true, 'result'=>compteur_health_run($cfg)]);
            break;
        }

        case 'pointeuse_health': {
            json_out(['ok'=>true, 'result'=>pointeuse_health_run($cfg)]);
            break;
        }

        case 'run': {
            $input = read_json_input();
            $target = $_GET['target'] ?? ($input['target'] ?? 'all');
            if (!in_array($target, ['all','compteur','compteur_health','pointeuse','pointeuse_health'], true)) $target = 'all';
            $pick = function(array $names) use ($input) {
                foreach ($names as $name) {
                    if (!empty($_GET[$name])) return trim((string)$_GET[$name]);
                    if (!empty($input[$name])) return trim((string)$input[$name]);
                }
                return '';
            };
            $startDate = $pick(['start_date','date_from','start','from']);
            $endDate = $pick(['end_date','date_to','end','to']);
            $singleDate = $pick(['date']);
            if ($singleDate !== '' && $startDate === '' && $endDate === '') {
                $startDate = $singleDate;
                $endDate = $singleDate;
            }
            $php = PHP_BINARY ?: 'php';
            $script = __DIR__ . DIRECTORY_SEPARATOR . 'run.php';
            $flag = $target === 'compteur_health' ? '--compteur-health' : ($target === 'pointeuse_health' ? '--pointeuse-health' : '--' . $target);
            $cmd = escapeshellarg($php) . ' ' . escapeshellarg($script) . ' ' . escapeshellarg($flag);
            if ($startDate !== '') $cmd .= ' --start ' . escapeshellarg($startDate);
            if ($endDate !== '') $cmd .= ' --end ' . escapeshellarg($endDate);
            $descriptorspec = [1 => ['pipe','w'], 2 => ['pipe','w']];
            $proc = proc_open($cmd, $descriptorspec, $pipes, __DIR__);
            if (!is_resource($proc)) {
                app_log('run process failed: ' . $cmd);
                json_out(['ok'=>false,'error'=>'Impossible de lancer le traitement.'], 500);
            }
            $stdout = stream_get_contents($pipes[1]);
            $stderr = stream_get_contents($pipes[2]);
            foreach ($pipes as $p) if (is_resource($p)) fclose($p);
            $code = proc_close($proc);
            $parsed = json_decode((string)$stdout, true);
            if ($code !== 0) app_log('run ' . $target . ' exit=' . $code . ' stderr=' . substr((string)$stderr, 0, 2000));
            json_out(['ok'=>$code===0,'exit_code'=>$code,'target'=>$target,'start_date'=>$startDate,'end_date'=>$endDate,'result'=>$parsed]);
            break;
        }

        case 'pointeuse_devices': {
            $devices = db_devices('pointeuse');
            if (empty($devices)) $devices = read_json_file($cfg['pointeuse']['devices_file'], []);
            if (empty($devices) && !empty($cfg['pointeuse']['default_devices_file'])) $devices = read_json_file($cfg['pointeuse']['default_devices_file'], []);
            $tsState = read_json_file(pointeuse_time_sync_state_file($cfg), ['devices'=>[]]);
            json_out([
                'ok'=>true,
                'devices'=>dedupe_pointeuse_devices($devices),
                'time_sync'=>pointeuse_time_sync_settings($cfg),
                'time_sync_devices'=>$tsState['devices'] ?? [],
                'time_sync_last_run_at'=>$tsState['last_run_at'] ?? null,
            ]);
            break;
        }

        case 'users_list': {
            $store = auth_load_store();
            json_out(['ok'=>true,'users'=>auth_public_users($store),'roles'=>$store['roles'] ?? []]);
            break;
        }

        case 'users_save': {
            $input = read_json_input();
            $store = auth_load_store();
            $id = trim((string)($input['id'] ?? ''));
            $username = strtolower(trim((string)($input['username'] ?? '')));
            $name = trim((string)($input['name'] ?? ''));
            $role = (string)($input['role'] ?? 'viewer');
            $active = array_key_exists('active', $input) ? (bool)$input['active'] : true;
            $password = (string)($input['password'] ?? '');
            if (!preg_match('/^[a-z0-9._-]{3,40}$/', $username)) json_out(['ok'=>false,'error'=>"Nom d'utilisateur invalide."], 400);
            if ($name === '') $name = $username;
            $roleExists = false;
            foreach ($store['roles'] ?? [] as $r) if (($r['id'] ?? '') === $role) $roleExists = true;
            if (!$roleExists) json_out(['ok'=>false,'error'=>'Role invalide.'], 400);
            $existingIndex = null;
            foreach ($store['users'] ?? [] as $i => $u) {
                if (strtolower((string)($u['username'] ?? '')) === $username && (string)($u['id'] ?? '') !== $id) {
                    json_out(['ok'=>false,'error'=>'Nom d\'utilisateur deja utilise.'], 400);
                }
                if ($id !== '' && (string)($u['id'] ?? '') === $id) $existingIndex = $i;
            }
            if ($id !== '' && $existingIndex === null) json_out(['ok'=>false,'error'=>'Utilisateur introuvable.'], 404);
            if ($password !== '' && strlen($password) < 8) json_out(['ok'=>false,'error'=>'Le mot de passe doit contenir au moins 8 caracteres.'], 400);
            if ($existingIndex === null && $password === '') json_out(['ok'=>false,'error'=>'Mot de passe requis.'], 400);
            $activeAdmins = 0;
            foreach ($store['users'] ?? [] as $u) if (!empty($u['active']) && ($u['role'] ?? '') === 'admin') $activeAdmins++;
            if ($existingIndex !== null) {
                $old = $store['users'][$existingIndex];
                if (!empty($old['active']) && ($old['role'] ?? '') === 'admin' && (!$active || $role !== 'admin') && $activeAdmins <= 1) {
                    json_out(['ok'=>false,'error'=>'Au moins un administrateur actif doit rester.'], 400);
                }
                $user = $old;
            } else {
                $user = ['id'=>'u_'.bin2hex(random_bytes(6)), 'created_at'=>date('Y-m-d H:i:s'), 'last_login'=>null];
            }
            $user['username'] = $username;
            $user['name'] = $name;
            $user['role'] = $role;
            $user['active'] = $active;
            if ($password !== '') $user['password_hash'] = password_hash($password, PASSWORD_DEFAULT);
            if ($existingIndex === null) $store['users'][] = $user;
            else $store['users'][$existingIndex] = $user;
            auth_save_store($store);
            json_out(['ok'=>true,'user'=>auth_public_user($user, $store)]);
            break;
        }

        case 'users_delete': {
            $input = read_json_input();
            $id = trim((string)($input['id'] ?? ''));
            $store = auth_load_store();
            $index = null;
            $activeAdmins = 0;
            foreach ($store['users'] ?? [] as $i => $u) {
                if (!empty($u['active']) && ($u['role'] ?? '') === 'admin') $activeAdmins++;
                if ((string)($u['id'] ?? '') === $id) $index = $i;
            }
            if ($index === null) json_out(['ok'=>false,'error'=>'Utilisateur introuvable.'], 404);
            if ($id === ($currentUser['id'] ?? '')) json_out(['ok'=>false,'error'=>'Vous ne pouvez pas supprimer votre propre compte.'], 400);
            $target = $store['users'][$index];
            if (!empty($target['active']) && ($target['role'] ?? '') === 'admin' && $activeAdmins <= 1) {
                json_out(['ok'=>false,'error'=>'Au moins un administrateur actif doit rester.'], 400);
            }
            array_splice($store['users'], $index, 1);
            auth_save_store($store);
            json_out(['ok'=>true]);
            break;
        }

        case 'roles_list': {
            $store = auth_load_store();
            json_out(['ok'=>true,'roles'=>$store['roles'] ?? [],'permissions'=>auth_all_permissions()]);
            break;
        }

        case 'registry_list': {
            $path = $cfg['registry_file'] ?? (__DIR__ . '/app/data/device_registry.json');
            $data = db_registry_all();
            if (empty($data['pointeuses']) && empty($data['compteurs'])) {
                $data = read_json_file($path, ['pointeuses'=>[], 'compteurs'=>[]]);
            }
            if (!isset($data['pointeuses']) || !is_array($data['pointeuses'])) $data['pointeuses'] = [];
            if (!isset($data['compteurs']) || !is_array($data['compteurs'])) $data['compteurs'] = [];
            $compteurs = db_devices('pointeuse');
            if (empty($compteurs)) $compteurs = read_json_file($cfg['pointeuse']['devices_file'], []);
            if (empty($compteurs) && !empty($cfg['pointeuse']['default_devices_file'])) $compteurs = read_json_file($cfg['pointeuse']['default_devices_file'], []);
            json_out(['ok'=>true,'registry'=>$data,'configured_pointeuses'=>dedupe_pointeuse_devices($compteurs),'source'=>'sqlite']);
            break;
        }

        case 'registry_save': {
            $input = read_json_input();
            $path = $cfg['registry_file'] ?? (__DIR__ . '/app/data/device_registry.json');
            $data = read_json_file($path, ['pointeuses'=>[], 'compteurs'=>[]]);
            if (!isset($data['pointeuses']) || !is_array($data['pointeuses'])) $data['pointeuses'] = [];
            if (!isset($data['compteurs']) || !is_array($data['compteurs'])) $data['compteurs'] = [];
            $type = (string)($input['type'] ?? 'pointeuse');
            if (!in_array($type, ['pointeuse','compteur'], true)) json_out(['ok'=>false,'error'=>'Type invalide.'], 400);
            $bucket = $type === 'pointeuse' ? 'pointeuses' : 'compteurs';
            $id = trim((string)($input['id'] ?? ''));
            $storeName = trim((string)($input['store'] ?? ''));
            if ($storeName === '') json_out(['ok'=>false,'error'=>'Nom du magasin requis.'], 400);
            $city = trim((string)($input['city'] ?? ''));
            if ($id === '') {
                $base = preg_replace('/[^a-z0-9]+/', '-', strtolower($city . '-' . $storeName));
                $id = trim((string)$base, '-') ?: ('item_' . bin2hex(random_bytes(4)));
                $suffix = 2;
                foreach ($data[$bucket] as $item) if (($item['id'] ?? '') === $id) { $id = $base . '-' . $suffix; $suffix++; }
            }
            $item = [
                'id'=>$id, 'type'=>$type, 'city'=>$city, 'store'=>$storeName,
                'installed'=>(bool)($input['installed'] ?? false),
                'receiving'=>(bool)($input['receiving'] ?? false),
                'problem'=>trim((string)($input['problem'] ?? '')),
                'comment'=>trim((string)($input['comment'] ?? '')),
                'planned_fix_date'=>trim((string)($input['planned_fix_date'] ?? '')),
                'ip'=>trim((string)($input['ip'] ?? '')),
                'port'=>(int)($input['port'] ?? 4370),
                'machineNo'=>trim((string)($input['machineNo'] ?? '')),
                'code'=>trim((string)($input['code'] ?? '')),
                'source'=>(string)($input['source'] ?? 'ui'),
                'updated_at'=>date('Y-m-d H:i:s'),
                'updated_by'=>$currentUser['username'] ?? '',
            ];
            $found = false;
            foreach ($data[$bucket] as $i => $existing) {
                if (($existing['id'] ?? '') === $id) { $data[$bucket][$i] = $item; $found = true; break; }
            }
            if (!$found) $data[$bucket][] = $item;
            write_json_file($path, $data);
            db_registry_upsert($item);

            if ($type === 'pointeuse' && !empty($item['ip']) && !empty($item['installed'])) {
                $devPath = $cfg['pointeuse']['devices_file'];
                $devs = read_json_file($devPath, []);
                $dev = ['id'=>$id, 'name'=>$storeName, 'ip'=>$item['ip'], 'port'=>$item['port'] ?: 4370, 'machineNo'=>$item['machineNo']];
                $key = $dev['ip'] . ':' . $dev['port'] . '|' . $dev['machineNo'];
                $exists = false;
                foreach ($devs as $i => $d) {
                    $dk = ($d['ip'] ?? '') . ':' . (int)($d['port'] ?? 4370) . '|' . ($d['machineNo'] ?? '');
                    if ($dk === $key) { $devs[$i] = array_merge($d, $dev); $exists = true; break; }
                }
                if (!$exists) $devs[] = $dev;
                write_json_file($devPath, $devs);
                db_upsert_device([
                    'id'=>'pointeuse-' . md5($key),
                    'type'=>'pointeuse',
                    'code'=>$dev['machineNo'],
                    'name'=>$dev['name'],
                    'ip'=>$dev['ip'],
                    'port'=>$dev['port'],
                    'machine_no'=>$dev['machineNo'],
                    'enabled'=>true,
                    'payload'=>$dev,
                    'source'=>'registry_save',
                ]);
                api_check_new_pointeuse($dev, $cfg);
            }
            if ($type === 'compteur' && !empty($item['ip']) && !empty($item['installed'])) {
                $varsPath = $cfg['compteur']['variables_file'] ?? (__DIR__ . '/variables.php');
                $codesPath = $cfg['compteur']['custom_file'] ?? (__DIR__ . '/app/data/compteurs_custom.php');
                $custom = file_exists($codesPath) ? (require $codesPath) : [];
                if (!is_array($custom)) $custom = [];
                $code = $item['code'] !== '' ? $item['code'] : ('NEW' . strtoupper(bin2hex(random_bytes(2))));
                $custom[$code] = ['ip'=>$item['ip'], 'nom_boutique'=>$storeName];
                $export = "<?php\nreturn " . var_export($custom, true) . ";\n";
                @file_put_contents($codesPath, $export);
                db_upsert_device([
                    'id'=>'compteur-' . $code,
                    'type'=>'compteur',
                    'code'=>$code,
                    'name'=>$storeName,
                    'ip'=>$item['ip'],
                    'enabled'=>true,
                    'payload'=>$custom[$code],
                    'source'=>'registry_save',
                ]);
                $check = api_check_new_compteur($code, trim($item['ip']), $cfg);
                json_out(['ok'=>true,'item'=>$item,'check'=>['status'=>!empty($check['ok']) ? 'ok' : (!empty($check['ko']) ? 'ko' : null),'alerts_sent'=>count($check['alerts_sent'] ?? [])],'message'=>'Compteur ajoute et teste (TCP).','custom_file'=>$codesPath,'variables_file'=>$varsPath]);
            }
            json_out(['ok'=>true,'item'=>$item]);
            break;
        }

        case 'registry_delete': {
            $input = read_json_input();
            $path = $cfg['registry_file'] ?? (__DIR__ . '/app/data/device_registry.json');
            $data = read_json_file($path, ['pointeuses'=>[], 'compteurs'=>[]]);
            $type = (string)($input['type'] ?? 'pointeuse');
            $bucket = $type === 'pointeuse' ? 'pointeuses' : 'compteurs';
            $id = trim((string)($input['id'] ?? ''));
            $found = false;
            foreach ($data[$bucket] as $i => $item) {
                if (($item['id'] ?? '') !== $id) continue;
                array_splice($data[$bucket], $i, 1);
                $found = true;
                break;
            }
            db_registry_delete($type, $id);
            if ($found) write_json_file($path, $data);
            json_out(['ok'=>true]);
            break;
        }

        case 'devices_manage_list': {
            $c = $cfg['compteur'] ?? [];
            require_once ($c['function_file'] ?? (__DIR__ . '/function.php'));
            if (!isset($Compteurs) || !is_array($Compteurs)) {
                require ($c['variables_file'] ?? (__DIR__ . '/../variables.php'));
            }
            $boutiques = merge_custom_compteurs($Compteurs ?? [], $cfg);
            $defaultPort = (int)($c['port'] ?? 80);
            $healthStates = db_device_states('compteur');
            $compteurs = [];
            foreach ($boutiques as $code => $data) {
                $ip = trim((string)(is_array($data['ip'] ?? null) ? implode(' / ', $data['ip']) : ($data['ip'] ?? '')));
                [$host, $port] = compteur_target_host(explode(' / ', $ip)[0], $defaultPort);
                $firstIp = trim(explode(' / ', $ip)[0]);
                $hs = $healthStates[(string)$code . '|' . $firstIp] ?? [];
                $compteurs[] = [
                    'code'=>(string)$code,
                    'name'=>(string)($data['nom_boutique'] ?? $code),
                    'ip'=>$host,
                    'port'=>$port,
                    'source'=>!empty($data['source']) ? $data['source'] : 'variables.php',
                    'status'=>$hs['status'] ?? null,
                    'last_error'=>$hs['last_error'] ?? null,
                    'last_check_at'=>$hs['last_check_at'] ?? null,
                ];
            }
            usort($compteurs, fn($a, $b) => strcasecmp($a['name'] . $a['code'], $b['name'] . $b['code']));
            $devPath = $cfg['pointeuse']['devices_file'];
            $devs = db_devices('pointeuse');
            if (empty($devs)) $devs = read_json_file($devPath, []);
            if (empty($devs) && !empty($cfg['pointeuse']['default_devices_file'])) $devs = read_json_file($cfg['pointeuse']['default_devices_file'], []);
            $healthStates = app_filter_removed_pointeuse_states(db_device_states('pointeuse'));
            $pointeuses = [];
            foreach (dedupe_pointeuse_devices($devs) as $d) {
                $key = trim((string)($d['ip'] ?? '')) . ':' . (int)($d['port'] ?? 4370) . '|' . trim((string)($d['machineNo'] ?? ''));
                $hs = $healthStates[$key] ?? [];
                $pointeuses[] = [
                    'id'=>(string)($d['id'] ?? ''),
                    'name'=>(string)($d['name'] ?? ''),
                    'ip'=>(string)($d['ip'] ?? ''),
                    'port'=>(int)($d['port'] ?? 4370),
                    'machineNo'=>(string)($d['machineNo'] ?? ''),
                    'email'=>app_pointeuse_is_excluded($d, $cfg) ? null : app_store_email_for_pointeuse($d, $cfg),
                    'excluded'=>app_pointeuse_is_excluded($d, $cfg),
                    'status'=>$hs['status'] ?? null,
                    'last_error'=>$hs['last_error'] ?? null,
                    'last_check_at'=>$hs['last_check_at'] ?? null,
                ];
            }
            $tsState = read_json_file(pointeuse_time_sync_state_file($cfg), ['devices'=>[]]);
            json_out([
                'ok'=>true,
                'compteurs'=>$compteurs,
                'pointeuses'=>$pointeuses,
                'compteur_custom_file'=>$c['custom_file'] ?? (__DIR__ . '/app/data/compteurs_custom.php'),
                'pointeuse_devices_file'=>$devPath,
                'time_sync'=>pointeuse_time_sync_settings($cfg),
                'time_sync_devices'=>$tsState['devices'] ?? [],
            ]);
            break;
        }

        case 'devices_manage_save': {
            $input = read_json_input();
            $type = (string)($input['type'] ?? '');
            if (!in_array($type, ['compteur','pointeuse'], true)) json_out(['ok'=>false,'error'=>'Type invalide.'], 400);
            $name = trim((string)($input['name'] ?? ''));
            $ip = trim((string)($input['ip'] ?? ''));
            $port = (int)($input['port'] ?? ($type === 'compteur' ? 80 : 4370));
            if ($name === '' || $ip === '') json_out(['ok'=>false,'error'=>'Nom et IP sont obligatoires.'], 400);
            if ($port < 1 || $port > 65535) json_out(['ok'=>false,'error'=>'Port invalide (1-65535).'], 400);
            [$host, $parsedPort] = compteur_target_host($ip, $port);
            if (filter_var($host, FILTER_VALIDATE_IP) === false && filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME) === false) {
                json_out(['ok'=>false,'error'=>'Adresse IP / hote invalide.'], 400);
            }
            $probe = app_port_probe($host, $port, 3);
            if ($type === 'compteur') {
                $c = $cfg['compteur'] ?? [];
                $customPath = $c['custom_file'] ?? (__DIR__ . '/app/data/compteurs_custom.php');
                $custom = file_exists($customPath) ? (require $customPath) : [];
                if (!is_array($custom)) $custom = [];
                $code = strtoupper(trim((string)($input['code'] ?? '')));
                if ($code === '') json_out(['ok'=>false,'error'=>'Code compteur requis.'], 400);
                if (!preg_match('/^[A-Z0-9_-]{2,32}$/', $code)) json_out(['ok'=>false,'error'=>'Code compteur invalide.'], 400);
                $custom[$code] = [
                    'ip'=>$host . ':' . $port,
                    'port'=>$port,
                    'nom_boutique'=>$name,
                    'source'=>'ui',
                ];
                $tmp = $customPath . '.tmp';
                $export = "<?php\nreturn " . var_export($custom, true) . ";\n";
                if (@file_put_contents($tmp, $export) === false || !@rename($tmp, $customPath)) {
                    @unlink($tmp);
                    json_out(['ok'=>false,'error'=>'Impossible d\'ecrire la configuration compteur.'], 500);
                }
                db_upsert_device([
                    'id'=>'compteur-' . $code, 'type'=>'compteur', 'code'=>$code,
                    'name'=>$name, 'ip'=>$host, 'port'=>$port, 'enabled'=>true,
                    'payload'=>$custom[$code], 'source'=>'devices_manage',
                ]);
                $saved = ['type'=>$type, 'code'=>$code, 'name'=>$name, 'ip'=>$host, 'port'=>$port, 'source'=>'ui'];
                $check = api_check_new_compteur($code, $host . ':' . $port, $cfg);
                $saved['check'] = [
                    'status'=>!empty($check['ok']) ? 'ok' : (!empty($check['ko']) ? 'ko' : null),
                    'alerts_sent'=>count($check['alerts_sent'] ?? []),
                    'recoveries_sent'=>count($check['recoveries_sent'] ?? []),
                    'mail_results'=>$check['mail_results'] ?? [],
                ];
            } else {
                $devPath = $cfg['pointeuse']['devices_file'];
                $devs = read_json_file($devPath, []);
                if (!is_array($devs)) $devs = [];
                $id = trim((string)($input['id'] ?? ''));
                $machineNo = trim((string)($input['machineNo'] ?? ''));
                $dev = ['id'=>$id ?: ('dev_' . bin2hex(random_bytes(4))), 'name'=>$name, 'ip'=>$host, 'port'=>$port, 'machineNo'=>$machineNo];
                $normName = app_norm_store_key($name);
                $found = false;
                foreach ($devs as $i => $d) {
                    $dKey = trim((string)($d['ip'] ?? '')) . ':' . (int)($d['port'] ?? 4370) . '|' . trim((string)($d['machineNo'] ?? ''));
                    $dk = ($d['id'] ?? '') === $id && $id !== ''
                        || (trim((string)($d['ip'] ?? '')) === $host && (int)($d['port'] ?? 4370) === $port)
                        || ($normName !== '' && app_norm_store_key((string)($d['name'] ?? '')) === $normName);
                    if ($dk) {
                        if ($machineNo === '' && trim((string)($d['machineNo'] ?? '')) !== '') $dev['machineNo'] = $d['machineNo'];
                        if ($id === '' && !empty($d['id'])) $dev['id'] = $d['id'];
                        $devs[$i] = array_merge($d, $dev);
                        $found = true;
                        break;
                    }
                }
                if (!$found) $devs[] = $dev;
                $devs = app_dedupe_pointeuse_devices($devs);
                if (!write_json_file($devPath, $devs)) json_out(['ok'=>false,'error'=>'Impossible d\'ecrire la configuration pointeuse.'], 500);
                $key = $dev['ip'] . ':' . $dev['port'] . '|' . $dev['machineNo'];
                db_upsert_device([
                    'id'=>'pointeuse-' . md5($key), 'type'=>'pointeuse', 'code'=>$dev['machineNo'],
                    'name'=>$name, 'ip'=>$host, 'port'=>$port, 'machine_no'=>$dev['machineNo'], 'enabled'=>true,
                    'payload'=>$dev, 'source'=>'devices_manage',
                ]);
                foreach (db_devices('pointeuse') as $existing) {
                    $eKey = trim((string)($existing['ip'] ?? '')) . ':' . (int)($existing['port'] ?? 4370) . '|' . trim((string)($existing['machineNo'] ?? ''));
                    $eId = 'pointeuse-' . md5($eKey);
                    if ($eId === 'pointeuse-' . md5($key)) continue;
                    $eSameName = $normName !== '' && app_norm_store_key((string)($existing['name'] ?? '')) === $normName;
                    $eSameAddr = trim((string)($existing['ip'] ?? '')) === $host && (int)($existing['port'] ?? 4370) === $port;
                    if ($eSameName || $eSameAddr) db_delete_device('pointeuse', $eId);
                }
                $saved = ['type'=>$type] + $dev;
                $check = api_check_new_pointeuse($dev, $cfg);
                $saved['check'] = [
                    'status'=>!empty($check['ok']) ? 'ok' : (!empty($check['ko']) ? 'ko' : null),
                    'alerts_sent'=>count($check['alerts_sent'] ?? []),
                    'recoveries_sent'=>count($check['recoveries_sent'] ?? []),
                    'mail_results'=>$check['mail_results'] ?? [],
                ];
            }
            $extraMsg = !empty($saved['check']['status'])
                ? ' Statut immediat: ' . strtoupper($saved['check']['status']) . ($saved['check']['alerts_sent'] ? ' (alerte email envoyee)' : '') . '.'
                : '';
            json_out(['ok'=>true,'item'=>$saved,'probe'=>$probe,'message'=>'Appareil enregistre. Test port ' . $host . ':' . $port . ' : ' . ($probe['ok'] ? 'OUVERT (' . $probe['ms'] . ' ms)' : 'FERME') . $extraMsg]);
            break;
        }

        case 'devices_manage_delete': {
            $input = read_json_input();
            $type = (string)($input['type'] ?? '');
            if (!in_array($type, ['compteur','pointeuse'], true)) json_out(['ok'=>false,'error'=>'Type invalide.'], 400);
            if ($type === 'compteur') {
                $code = strtoupper(trim((string)($input['code'] ?? '')));
                if ($code === '') json_out(['ok'=>false,'error'=>'Code compteur requis.'], 400);
                $c = $cfg['compteur'] ?? [];
                $customPath = $c['custom_file'] ?? (__DIR__ . '/app/data/compteurs_custom.php');
                $custom = file_exists($customPath) ? (require $customPath) : [];
                if (!is_array($custom)) $custom = [];
                $custom[$code] = ['disabled'=>true, 'source'=>'ui'];
                if (!write_json_file($customPath, $custom)) json_out(['ok'=>false,'error'=>'Impossible d\'ecrire la configuration compteur.'], 500);
                db_delete_device('compteur', 'compteur-' . $code);
            } else {
                $id = trim((string)($input['id'] ?? ''));
                if ($id === '') json_out(['ok'=>false,'error'=>'Identifiant pointeuse requis.'], 400);
                $devPath = $cfg['pointeuse']['devices_file'];
                $devs = read_json_file($devPath, []);
                if (!is_array($devs)) $devs = [];
                $key = '';
                foreach ($devs as $i => $d) {
                    if (($d['id'] ?? '') !== $id) continue;
                    $key = ($d['ip'] ?? '') . ':' . (int)($d['port'] ?? 4370) . '|' . ($d['machineNo'] ?? '');
                    array_splice($devs, $i, 1);
                    break;
                }
                if (!write_json_file($devPath, $devs)) json_out(['ok'=>false,'error'=>'Impossible d\'ecrire la configuration pointeuse.'], 500);
                if ($key !== '') db_delete_device('pointeuse', 'pointeuse-' . md5($key));
                db_delete_device('pointeuse', $id);
            }
            json_out(['ok'=>true,'message'=>'Appareil supprime.']);
            break;
        }

        case 'store_emails_list': {
            $base = read_json_file($cfg['pointeuse']['store_emails_file'] ?? (__DIR__ . '/app/defaults/store_emails.json'), []);
            $overrides = read_json_file($cfg['pointeuse']['store_emails_override_file'] ?? (__DIR__ . '/app/data/store_emails_overrides.json'), []);
            $devs = db_devices('pointeuse');
            if (empty($devs)) $devs = read_json_file($cfg['pointeuse']['devices_file'], []);
            if (empty($devs) && !empty($cfg['pointeuse']['default_devices_file'])) $devs = read_json_file($cfg['pointeuse']['default_devices_file'], []);
            $resolved = [];
            foreach (dedupe_pointeuse_devices($devs) as $d) {
                $resolved[] = [
                    'id'=>(string)($d['id'] ?? ''),
                    'name'=>(string)($d['name'] ?? ''),
                    'ip'=>(string)($d['ip'] ?? ''),
                    'port'=>(int)($d['port'] ?? 4370),
                    'email'=>app_pointeuse_is_excluded($d, $cfg) ? null : app_store_email_for_pointeuse($d, $cfg),
                    'excluded'=>app_pointeuse_is_excluded($d, $cfg),
                ];
            }
            json_out([
                'ok'=>true,
                'stores'=>$base['stores'] ?? [],
                'device_overrides'=>array_merge($base['device_overrides'] ?? [], $overrides['device_overrides'] ?? []),
                'devices'=>$resolved,
                'admin_email'=>$cfg['alerts']['admin_email'] ?? 'h.erziki@safari.ma',
                'enabled'=>!empty($cfg['alerts']['pointeuse_store_notify']),
            ]);
            break;
        }

        case 'store_emails_save': {
            $input = read_json_input();
            $updates = $input['device_overrides'] ?? [];
            if (!is_array($updates)) json_out(['ok'=>false,'error'=>'Donnees invalides.'], 400);
            $path = $cfg['pointeuse']['store_emails_override_file'] ?? (__DIR__ . '/app/data/store_emails_overrides.json');
            $current = read_json_file($path, []);
            if (!is_array($current)) $current = [];
            $curOverrides = is_array($current['device_overrides'] ?? null) ? $current['device_overrides'] : [];
            foreach ($updates as $id => $email) {
                $id = trim((string)$id);
                $email = trim((string)$email);
                if ($id === '') continue;
                if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
                    json_out(['ok'=>false,'error'=>'Email invalide pour ' . $id . '.'], 400);
                }
                $curOverrides[$id] = $email === '' ? null : $email;
            }
            $current['device_overrides'] = $curOverrides;
            if (!write_json_file($path, $current)) json_out(['ok'=>false,'error'=>'Impossible d\'ecrire la configuration des emails.'], 500);
            app_log('[STORE-EMAILS] saved ' . count($updates) . ' overrides', $cfg['log_file'] ?? null);
            json_out(['ok'=>true,'message'=>'Emails boutiques enregistres.']);
            break;
        }

        case 'pointeuse_time_sync_status': {
            $state = read_json_file(pointeuse_time_sync_state_file($cfg), ['devices'=>[], 'runs'=>[]]);
            json_out([
                'ok'=>true,
                'settings'=>pointeuse_time_sync_settings($cfg),
                'devices'=>$state['devices'] ?? [],
                'last_run_at'=>$state['last_run_at'] ?? null,
                'last_summary'=>$state['last_summary'] ?? null,
                'server_time'=>date('Y-m-d H:i:s'),
                'timezone'=>app_morocco_auto_timezone(),
            ]);
            break;
        }

        case 'pointeuse_time_sync_run': {
            $input = read_json_input();
            $onlyIds = isset($input['id']) && $input['id'] !== '' ? [$input['id']] : null;
            $force = !empty($input['force']);
            json_out(pointeuse_time_sync_run($cfg, $onlyIds, $force));
            break;
        }

        case 'roles_save': {
            $input = read_json_input();
            $store = auth_load_store();
            $id = trim((string)($input['id'] ?? ''));
            $name = trim((string)($input['name'] ?? ''));
            $description = trim((string)($input['description'] ?? ''));
            $permsInput = $input['permissions'] ?? [];
            if (!is_array($permsInput)) $permsInput = [];
            $permissions = array_values(array_intersect(auth_all_permissions(), $permsInput));
            if ($name === '') json_out(['ok'=>false,'error'=>'Nom du role requis.'], 400);
            $index = null;
            foreach ($store['roles'] ?? [] as $i => $r) {
                if ((string)($r['id'] ?? '') === $id) $index = $i;
            }
            if ($index !== null && !empty($store['roles'][$index]['system'])) {
                json_out(['ok'=>false,'error'=>'Les roles systeme ne sont pas modifiables.'], 400);
            }
            if ($index === null) {
                $slug = preg_replace('/[^a-z0-9]+/', '-', strtolower($name));
                $slug = trim((string)$slug, '-');
                if ($slug === '') $slug = 'role';
                $id = $slug;
                $suffix = 2;
                foreach ($store['roles'] ?? [] as $r) {
                    if (($r['id'] ?? '') === $id) { $id = $slug . '-' . $suffix; $suffix++; }
                }
            }
            $role = ['id'=>$id, 'name'=>$name, 'description'=>$description, 'permissions'=>$permissions, 'system'=>false];
            if ($index === null) $store['roles'][] = $role;
            else $store['roles'][$index] = $role;
            auth_save_store($store);
            json_out(['ok'=>true,'role'=>$role]);
            break;
        }

        case 'roles_delete': {
            $input = read_json_input();
            $id = trim((string)($input['id'] ?? ''));
            $store = auth_load_store();
            $index = null;
            foreach ($store['roles'] ?? [] as $i => $r) if (($r['id'] ?? '') === $id) $index = $i;
            if ($index === null) json_out(['ok'=>false,'error'=>'Role introuvable.'], 404);
            if (!empty($store['roles'][$index]['system'])) json_out(['ok'=>false,'error'=>'Les roles systeme ne sont pas supprimables.'], 400);
            array_splice($store['roles'], $index, 1);
            foreach ($store['users'] ?? [] as &$u) if (($u['role'] ?? '') === $id) $u['role'] = 'viewer';
            unset($u);
            auth_save_store($store);
            json_out(['ok'=>true]);
            break;
        }

        case 'output_list': {
            require_once __DIR__ . '/app/backup.php';
            $root = $cfg['compteur']['output_dir'] ?? (__DIR__ . '/app/output/compteur');
            compteur_output_migrate($root);
            $latest = is_dir($root . '/latest') ? output_folder_info('compteur', 'latest', $root . '/latest') : null;
            $months = [];
            foreach (glob($root . '/20??-??', GLOB_ONLYDIR) ?: [] as $monthDir) {
                $month = basename($monthDir);
                if (!preg_match('/^\d{4}-\d{2}$/', $month)) continue;
                $days = [];
                foreach (glob($monthDir . '/20??-??-??', GLOB_ONLYDIR) ?: [] as $dayDir) {
                    $day = basename($dayDir);
                    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $day)) continue;
                    $days[] = output_folder_info('compteur', $month . '/' . $day, $dayDir);
                }
                usort($days, fn($a, $b) => strcmp($b['folder'], $a['folder']));
                if ($days) $months[] = ['name'=>$month, 'label'=>output_month_label($month), 'days'=>$days];
            }
            usort($months, fn($a, $b) => strcmp($b['name'], $a['name']));
            json_out(['ok'=>true, 'root'=>$root, 'latest'=>$latest, 'months'=>$months]);
            break;
        }

        case 'output_file': {
            $folder = (string)($_GET['folder'] ?? '');
            $file = basename((string)($_GET['file'] ?? ''));
            if (!preg_match('#^(latest|20\d{2}-\d{2}/20\d{2}-\d{2}-\d{2})$#', $folder)) json_out(['ok'=>false,'error'=>'Dossier invalide.'], 400);
            $root = $cfg['compteur']['output_dir'] ?? (__DIR__ . '/app/output/compteur');
            $path = rtrim($root, '/\\') . '/' . $folder . '/' . $file;
            if (!is_file($path)) json_out(['ok'=>false,'error'=>'Fichier introuvable.'], 404);
            $content = (string)file_get_contents($path);
            if (!empty($_GET['preview'])) {
                json_out(['ok'=>true, 'file'=>$file, 'folder'=>$folder, 'content'=>mb_substr($content, 0, 200000)]);
            }
            header('Content-Type: text/plain; charset=UTF-8');
            header('Content-Disposition: attachment; filename="compteur-' . str_replace('/', '-', $folder) . '-' . $file . '"');
            header('Content-Length: ' . strlen($content));
            echo $content;
            exit;
        }

        default:
            json_out(['ok'=>false,'error'=>'Unknown action','action'=>$action], 400);
    }
} catch (Throwable $e) {
    app_log('api ' . $action . ' error: ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
    json_out(['ok'=>false,'error'=>'Erreur interne du serveur.'], 500);
}
