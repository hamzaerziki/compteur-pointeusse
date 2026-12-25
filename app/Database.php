<?php
function db_path(?array $cfg = null): string {
    if ($cfg !== null && !empty($cfg['database']['file'])) return (string)$cfg['database']['file'];
    if (!empty($GLOBALS['APP_DB_FILE'])) return (string)$GLOBALS['APP_DB_FILE'];
    return __DIR__ . '/../app/data/monitor.sqlite';
}

function db_pdo(): PDO {
    static $pdo = null;
    if ($pdo instanceof PDO) return $pdo;
    $path = db_path();
    $dir = dirname($path);
    if (!is_dir($dir)) mkdir($dir, 0777, true);
    $pdo = new PDO('sqlite:' . $path, null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    $pdo->exec('PRAGMA journal_mode=WAL');
    $pdo->exec('PRAGMA foreign_keys=ON');
    $pdo->exec('PRAGMA busy_timeout=5000');
    db_init_schema($pdo);
    return $pdo;
}

function db_init_schema(PDO $pdo): void {
    $pdo->exec('CREATE TABLE IF NOT EXISTS meta (key TEXT PRIMARY KEY, value TEXT NOT NULL)');
    $pdo->exec('CREATE TABLE IF NOT EXISTS settings (key TEXT PRIMARY KEY, value TEXT NOT NULL, updated_at TEXT NOT NULL)');
    $pdo->exec('CREATE TABLE IF NOT EXISTS login_attempts (attempt_key TEXT PRIMARY KEY, failures INTEGER NOT NULL DEFAULT 0, locked_until INTEGER NOT NULL DEFAULT 0, updated_at TEXT NOT NULL)');
    $pdo->exec('CREATE TABLE IF NOT EXISTS roles (id TEXT PRIMARY KEY, name TEXT NOT NULL, description TEXT NOT NULL DEFAULT \'\', permissions TEXT NOT NULL, system INTEGER NOT NULL DEFAULT 0, sort_order INTEGER NOT NULL DEFAULT 0)');
    $pdo->exec('CREATE TABLE IF NOT EXISTS users (id TEXT PRIMARY KEY, username TEXT NOT NULL COLLATE NOCASE UNIQUE, name TEXT NOT NULL, password_hash TEXT NOT NULL, role TEXT NOT NULL, active INTEGER NOT NULL DEFAULT 1, created_at TEXT NOT NULL, last_login TEXT)');
    $pdo->exec('CREATE TABLE IF NOT EXISTS devices (id TEXT PRIMARY KEY, type TEXT NOT NULL, code TEXT, name TEXT, ip TEXT, port INTEGER, machine_no TEXT, enabled INTEGER NOT NULL DEFAULT 1, payload TEXT NOT NULL, source TEXT, updated_at TEXT NOT NULL)');
    $pdo->exec('CREATE INDEX IF NOT EXISTS idx_devices_type ON devices(type)');
    $pdo->exec('CREATE TABLE IF NOT EXISTS device_state (state_key TEXT PRIMARY KEY, type TEXT NOT NULL, status TEXT, last_check_at TEXT, last_ok_at TEXT, last_ko_at TEXT, last_alert_at TEXT, last_error TEXT, name TEXT, ip TEXT, port INTEGER, machine_no TEXT, payload TEXT NOT NULL, updated_at TEXT NOT NULL)');
    $pdo->exec('CREATE INDEX IF NOT EXISTS idx_device_state_type ON device_state(type)');
    $pdo->exec('CREATE TABLE IF NOT EXISTS runs (id INTEGER PRIMARY KEY AUTOINCREMENT, run_type TEXT NOT NULL, run_at TEXT NOT NULL, ok_count INTEGER NOT NULL DEFAULT 0, ko_count INTEGER NOT NULL DEFAULT 0, total_count INTEGER NOT NULL DEFAULT 0, payload TEXT NOT NULL, created_at TEXT NOT NULL, UNIQUE(run_type, run_at))');
    $pdo->exec('CREATE INDEX IF NOT EXISTS idx_runs_type_at ON runs(run_type, run_at DESC)');
    $pdo->exec('CREATE TABLE IF NOT EXISTS extraction_rows (id INTEGER PRIMARY KEY AUTOINCREMENT, run_id INTEGER NOT NULL, boutique_code TEXT NOT NULL, boutique_name TEXT, ip TEXT, slot TEXT, entered_subtotal INTEGER NOT NULL DEFAULT 0, exited_subtotal INTEGER NOT NULL DEFAULT 0, payload TEXT NOT NULL, FOREIGN KEY(run_id) REFERENCES runs(id) ON DELETE CASCADE)');
    $pdo->exec('CREATE INDEX IF NOT EXISTS idx_extraction_run ON extraction_rows(run_id)');
    $pdo->exec('CREATE TABLE IF NOT EXISTS attendance_rows (id INTEGER PRIMARY KEY AUTOINCREMENT, run_id INTEGER NOT NULL, device_id TEXT, device_name TEXT, ip TEXT, port INTEGER, user_id TEXT, timestamp TEXT, status TEXT, punch TEXT, source_file TEXT, created_at TEXT NOT NULL, FOREIGN KEY(run_id) REFERENCES runs(id) ON DELETE CASCADE)');
    $pdo->exec('CREATE INDEX IF NOT EXISTS idx_attendance_run ON attendance_rows(run_id)');
    $pdo->exec('CREATE TABLE IF NOT EXISTS alerts (id INTEGER PRIMARY KEY AUTOINCREMENT, run_type TEXT NOT NULL, kind TEXT NOT NULL, title TEXT NOT NULL, body TEXT NOT NULL, recipients TEXT NOT NULL, mail_ok INTEGER NOT NULL DEFAULT 0, mail_error TEXT, payload TEXT NOT NULL, sent_at TEXT NOT NULL, created_at TEXT NOT NULL)');
    $pdo->exec('CREATE INDEX IF NOT EXISTS idx_alerts_at ON alerts(sent_at DESC)');
    $pdo->exec('CREATE TABLE IF NOT EXISTS registry (id TEXT PRIMARY KEY, type TEXT NOT NULL, city TEXT, store_name TEXT, installed INTEGER NOT NULL DEFAULT 0, receiving INTEGER NOT NULL DEFAULT 0, problem TEXT, comment TEXT, planned_fix_date TEXT, ip TEXT, port INTEGER, machine_no TEXT, code TEXT, source TEXT, updated_at TEXT, updated_by TEXT, payload TEXT NOT NULL)');
    $pdo->exec('CREATE INDEX IF NOT EXISTS idx_registry_type ON registry(type)');
    $cols = $pdo->query('PRAGMA table_info(alerts)')->fetchAll();
    $names = array_column($cols, 'name');
    if (!in_array('acknowledged_at', $names, true)) $pdo->exec('ALTER TABLE alerts ADD COLUMN acknowledged_at TEXT');
    if (!in_array('acknowledged_by', $names, true)) $pdo->exec('ALTER TABLE alerts ADD COLUMN acknowledged_by TEXT');
}

function db_all(string $sql, array $params = []): array {
    $stmt = db_pdo()->prepare($sql);
    $stmt->execute(array_values($params));
    return $stmt->fetchAll();
}

function db_one(string $sql, array $params = []): ?array {
    $stmt = db_pdo()->prepare($sql);
    $stmt->execute(array_values($params));
    $row = $stmt->fetch();
    return $row === false ? null : $row;
}

function db_exec(string $sql, array $params = []): int {
    $stmt = db_pdo()->prepare($sql);
    $stmt->execute(array_values($params));
    return $stmt->rowCount();
}

function db_json($value): string {
    return json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}

function db_decode(?string $json, $default = null) {
    if ($json === null || $json === '') return $default;
    $data = json_decode($json, true);
    return $data === null ? $default : $data;
}

function db_read_json(string $path, $default) {
    if (!file_exists($path)) return $default;
    $raw = @file_get_contents($path);
    if ($raw === false || trim($raw) === '') return $default;
    if (strncmp($raw, "\xEF\xBB\xBF", 3) === 0) $raw = substr($raw, 3);
    $data = json_decode($raw, true);
    return $data === null ? $default : $data;
}

function db_array_merge(array $base, array $override): array {
    foreach ($override as $key => $value) {
        if (is_array($value) && isset($base[$key]) && is_array($base[$key]) && !array_is_list($value)) {
            $base[$key] = db_array_merge($base[$key], $value);
        } else {
            $base[$key] = $value;
        }
    }
    return $base;
}

function db_get_meta(string $key, ?string $default = null): ?string {
    $row = db_one('SELECT value FROM meta WHERE key = ?', [$key]);
    return $row ? (string)$row['value'] : $default;
}

function db_set_meta(string $key, string $value): void {
    db_exec('INSERT INTO meta(key, value) VALUES(?, ?) ON CONFLICT(key) DO UPDATE SET value = excluded.value', [$key, $value]);
}

function db_get_setting(string $key, $default = null) {
    $row = db_one('SELECT value FROM settings WHERE key = ?', [$key]);
    return $row ? db_decode((string)$row['value'], $default) : $default;
}

function db_set_setting(string $key, $value): void {
    db_exec('INSERT INTO settings(key, value, updated_at) VALUES(?, ?, ?) ON CONFLICT(key) DO UPDATE SET value = excluded.value, updated_at = excluded.updated_at', [$key, db_json($value), date('Y-m-d H:i:s')]);
}

function db_default_roles(): array {
    return [
        ['id'=>'admin', 'name'=>'Administrateur', 'description'=>'Acces complet a la plateforme.', 'permissions'=>['*'], 'system'=>true],
        ['id'=>'operator', 'name'=>'Operateur', 'description'=>'Peut lancer les extractions et les controles.', 'permissions'=>['view','run','health','logs'], 'system'=>true],
        ['id'=>'viewer', 'name'=>'Lecteur', 'description'=>'Lecture seule des tableaux de bord.', 'permissions'=>['view'], 'system'=>true],
    ];
}

function db_sync_roles(array $roles): void {
    $pdo = db_pdo();
    $pdo->beginTransaction();
    try {
        $pdo->exec('DELETE FROM roles');
        $stmt = $pdo->prepare('INSERT INTO roles(id, name, description, permissions, system, sort_order) VALUES(?, ?, ?, ?, ?, ?)');
        foreach (array_values($roles) as $i => $role) {
            $stmt->execute([
                (string)($role['id'] ?? ''),
                (string)($role['name'] ?? ''),
                (string)($role['description'] ?? ''),
                db_json($role['permissions'] ?? []),
                !empty($role['system']) ? 1 : 0,
                $i,
            ]);
        }
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}

function db_sync_users(array $users): void {
    $pdo = db_pdo();
    $pdo->beginTransaction();
    try {
        $pdo->exec('DELETE FROM users');
        $stmt = $pdo->prepare('INSERT INTO users(id, username, name, password_hash, role, active, created_at, last_login) VALUES(?, ?, ?, ?, ?, ?, ?, ?)');
        foreach ($users as $user) {
            $stmt->execute([
                (string)($user['id'] ?? ''),
                (string)($user['username'] ?? ''),
                (string)($user['name'] ?? $user['username'] ?? ''),
                (string)($user['password_hash'] ?? ''),
                (string)($user['role'] ?? 'viewer'),
                !empty($user['active']) ? 1 : 0,
                (string)($user['created_at'] ?? date('Y-m-d H:i:s')),
                $user['last_login'] ?? null,
            ]);
        }
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}

function db_upsert_device(array $device): void {
    db_exec('INSERT INTO devices(id, type, code, name, ip, port, machine_no, enabled, payload, source, updated_at) VALUES(?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?) ON CONFLICT(id) DO UPDATE SET type=excluded.type, code=excluded.code, name=excluded.name, ip=excluded.ip, port=excluded.port, machine_no=excluded.machine_no, enabled=excluded.enabled, payload=excluded.payload, source=excluded.source, updated_at=excluded.updated_at', [
        (string)($device['id'] ?? ''),
        (string)($device['type'] ?? 'pointeuse'),
        $device['code'] ?? null,
        (string)($device['name'] ?? ''),
        $device['ip'] ?? null,
        $device['port'] ?? null,
        $device['machine_no'] ?? null,
        !empty($device['enabled']) || !array_key_exists('enabled', $device) ? 1 : 0,
        db_json($device),
        $device['source'] ?? 'legacy',
        $device['updated_at'] ?? date('Y-m-d H:i:s'),
    ]);
}

function db_devices(string $type): array {
    $rows = db_all('SELECT payload FROM devices WHERE type = ? ORDER BY name, id', [$type]);
    $out = [];
    foreach ($rows as $row) {
        $item = db_decode((string)$row['payload'], []);
        if (is_array($item)) $out[] = $item;
    }
    return $out;
}

function db_delete_device(string $type, string $id): void {
    db_exec('DELETE FROM devices WHERE type = ? AND id = ?', [$type, $id]);
}

function db_upsert_device_state(string $type, string $key, array $state): void {
    $ip = $state['ip'] ?? null;
    if ($ip === null && strpos($key, ':') !== false) $ip = explode(':', $key, 2)[0];
    db_exec('INSERT INTO device_state(state_key, type, status, last_check_at, last_ok_at, last_ko_at, last_alert_at, last_error, name, ip, port, machine_no, payload, updated_at) VALUES(?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?) ON CONFLICT(state_key) DO UPDATE SET type=excluded.type, status=excluded.status, last_check_at=COALESCE(excluded.last_check_at, device_state.last_check_at), last_ok_at=COALESCE(excluded.last_ok_at, device_state.last_ok_at), last_ko_at=COALESCE(excluded.last_ko_at, device_state.last_ko_at), last_alert_at=COALESCE(excluded.last_alert_at, device_state.last_alert_at), last_error=excluded.last_error, name=COALESCE(excluded.name, device_state.name), ip=COALESCE(excluded.ip, device_state.ip), port=COALESCE(excluded.port, device_state.port), machine_no=COALESCE(excluded.machine_no, device_state.machine_no), payload=excluded.payload, updated_at=excluded.updated_at', [
        $key,
        $type,
        $state['status'] ?? null,
        $state['checked_at'] ?? $state['last_check_at'] ?? null,
        $state['last_ok_at'] ?? null,
        $state['last_ko_at'] ?? null,
        $state['last_alert_at'] ?? null,
        $state['last_error'] ?? null,
        $state['name'] ?? $state['last_seen_name'] ?? $state['boutiqueName'] ?? null,
        $ip,
        $state['port'] ?? null,
        $state['machineNo'] ?? null,
        db_json($state),
        $state['checked_at'] ?? $state['last_check_at'] ?? date('Y-m-d H:i:s'),
    ]);
}

function db_delete_device_state(string $type, string $key): void {
    db_exec('DELETE FROM device_state WHERE type = ? AND state_key = ?', [$type, $key]);
}

function db_device_states(string $type): array {
    $rows = db_all('SELECT state_key, payload FROM device_state WHERE type = ?', [$type]);
    $out = [];
    foreach ($rows as $row) {
        $state = db_decode((string)$row['payload'], []);
        if (is_array($state)) $out[(string)$row['state_key']] = $state;
    }
    return $out;
}

function db_record_run(string $type, array $summary, ?array $cfg = null): int {
    $runAt = (string)($summary['run_at'] ?? date('Y-m-d H:i:s'));
    $summary['run_at'] = $runAt;
    $summary['run_type'] = $type;
    $okCount = (int)($summary['ok_count'] ?? $summary['ok'] ?? 0);
    $koCount = (int)($summary['ko_count'] ?? $summary['ko'] ?? 0);
    if (!isset($summary['ok_count']) && isset($summary['ok']) && !is_array($summary['ok'])) $summary['ok_count'] = $okCount;
    if (!isset($summary['ko_count']) && isset($summary['ko']) && !is_array($summary['ko'])) $summary['ko_count'] = $koCount;
    $summary['ok_count'] = $okCount;
    $summary['ko_count'] = $koCount;
    $summary['total'] = (int)($summary['total'] ?? ($okCount + $koCount));
    $existing = db_one('SELECT id FROM runs WHERE run_type = ? AND run_at = ?', [$type, $runAt]);
    if ($existing) return (int)$existing['id'];
    db_exec('INSERT INTO runs(run_type, run_at, ok_count, ko_count, total_count, payload, created_at) VALUES(?, ?, ?, ?, ?, ?, ?)', [
        $type,
        $runAt,
        $okCount,
        $koCount,
        (int)$summary['total'],
        db_json($summary),
        date('Y-m-d H:i:s'),
    ]);
    return (int)db_pdo()->lastInsertId();
}

function db_record_states(string $type, array $states): void {
    foreach ($states as $key => $state) {
        if (is_array($state)) db_upsert_device_state($type, (string)$key, $state);
    }
}

function db_last_summary(string $type): ?array {
    $row = db_one('SELECT payload FROM runs WHERE run_type = ? ORDER BY run_at DESC, id DESC LIMIT 1', [$type]);
    return $row ? db_decode((string)$row['payload'], null) : null;
}

function db_recent_runs(string $type, int $limit = 20): array {
    $rows = db_all('SELECT payload FROM runs WHERE run_type = ? ORDER BY run_at DESC, id DESC LIMIT ' . max(1, min(1000, $limit)), [$type]);
    $out = [];
    foreach ($rows as $row) {
        $item = db_decode((string)$row['payload'], []);
        if (is_array($item)) $out[] = $item;
    }
    return $out;
}

function db_record_extraction_rows(int $runId, array $totalData): void {
    if ($runId <= 0 || empty($totalData)) return;
    $stmt = db_pdo()->prepare('INSERT INTO extraction_rows(run_id, boutique_code, boutique_name, ip, slot, entered_subtotal, exited_subtotal, payload) VALUES(?, ?, ?, ?, ?, ?, ?, ?)');
    foreach ($totalData as $code => $hours) {
        if (!is_array($hours)) continue;
        $name = $hours['BoutiqueName'] ?? $code;
        foreach ($hours as $slot => $values) {
            if ($slot === 'BoutiqueName' || !is_array($values)) continue;
            $stmt->execute([
                $runId,
                (string)$code,
                (string)$name,
                null,
                (string)$slot,
                (int)($values['EnteredSubtotal'] ?? 0),
                (int)($values['ExitedSubtotal'] ?? 0),
                db_json($values),
            ]);
        }
    }
}

function db_record_attendance_rows(int $runId, array $csvPaths): void {
    if ($runId <= 0) return;
    $stmt = db_pdo()->prepare('INSERT INTO attendance_rows(run_id, device_id, device_name, ip, port, user_id, timestamp, status, punch, source_file, created_at) VALUES(?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
    foreach ($csvPaths as $path) {
        if (!is_file($path)) continue;
        $fp = @fopen($path, 'r');
        if (!$fp) continue;
        $head = fgetcsv($fp);
        while (($row = fgetcsv($fp)) !== false) {
            $values = array_pad($row, 8, '');
            $stmt->execute([
                $runId,
                $values[0] ?? '',
                $values[1] ?? '',
                $values[2] ?? '',
                (int)($values[3] ?? 0),
                $values[4] ?? '',
                $values[5] ?? '',
                $values[6] ?? '',
                $values[7] ?? '',
                $path,
                date('Y-m-d H:i:s'),
            ]);
        }
        fclose($fp);
    }
}

function db_record_alert(string $type, string $kind, array $items, array $mailResult, ?array $cfg = null): void {
    if ($kind !== 'summary' && empty($items)) return;
    $recipientList = $mailResult['recipients'] ?? ($cfg['smtp']['to'] ?? []);
    if (is_string($recipientList)) $recipientList = preg_split('/[\s,;]+/', $recipientList) ?: [];
    $error = $mailResult['error'] ?? null;
    $subject = '[' . strtoupper($type) . '] ' . strtoupper($kind) . ' - ' . count($items) . ' device(s)';
    $body = '';
    foreach ($items as $item) {
        $body .= json_encode($item, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n";
    }
    db_exec('INSERT INTO alerts(run_type, kind, title, body, recipients, mail_ok, mail_error, payload, sent_at, created_at) VALUES(?, ?, ?, ?, ?, ?, ?, ?, ?, ?)', [
        $type,
        $kind,
        $subject,
        $body,
        db_json(array_values($recipientList)),
        !empty($mailResult['ok']) ? 1 : 0,
        $error,
        db_json(['items'=>$items, 'mail'=>$mailResult]),
        date('Y-m-d H:i:s'),
        date('Y-m-d H:i:s'),
    ]);
}

function db_record_mail_results(string $type, array $alerts, array $recoveries, array $mailResults, ?array $cfg = null): void {
    if (!empty($alerts)) db_record_alert($type, 'offline', $alerts, $mailResults['offline'] ?? [], $cfg);
    if (!empty($recoveries)) db_record_alert($type, 'recovery', $recoveries, $mailResults['recovery'] ?? [], $cfg);
    if (!empty($mailResults['summary'])) db_record_alert($type, 'summary', [], $mailResults['summary'], $cfg);
}

function db_alerts(int $limit = 100): array {
    $rows = db_all('SELECT * FROM alerts ORDER BY sent_at DESC, id DESC LIMIT ' . max(1, min(1000, $limit)));
    $out = [];
    foreach ($rows as $row) {
        $row['recipients'] = db_decode((string)$row['recipients'], []);
        $row['payload'] = db_decode((string)$row['payload'], []);
        $row['mail_ok'] = !empty($row['mail_ok']);
        $out[] = $row;
    }
    return $out;
}

function db_alert_ack(int $id, string $user): bool {
    $stmt = db_pdo()->prepare('UPDATE alerts SET acknowledged_at = ?, acknowledged_by = ? WHERE id = ?');
    $stmt->execute([date('Y-m-d H:i:s'), $user, $id]);
    return $stmt->rowCount() > 0;
}

function db_registry_upsert(array $item): void {
    db_exec('INSERT INTO registry(id, type, city, store_name, installed, receiving, problem, comment, planned_fix_date, ip, port, machine_no, code, source, updated_at, updated_by, payload) VALUES(?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?) ON CONFLICT(id) DO UPDATE SET type=excluded.type, city=excluded.city, store_name=excluded.store_name, installed=excluded.installed, receiving=excluded.receiving, problem=excluded.problem, comment=excluded.comment, planned_fix_date=excluded.planned_fix_date, ip=excluded.ip, port=excluded.port, machine_no=excluded.machine_no, code=excluded.code, source=excluded.source, updated_at=excluded.updated_at, updated_by=excluded.updated_by, payload=excluded.payload', [
        (string)($item['id'] ?? ''),
        (string)($item['type'] ?? 'pointeuse'),
        $item['city'] ?? '',
        $item['store'] ?? '',
        !empty($item['installed']) ? 1 : 0,
        !empty($item['receiving']) ? 1 : 0,
        $item['problem'] ?? '',
        $item['comment'] ?? '',
        $item['planned_fix_date'] ?? '',
        $item['ip'] ?? '',
        (int)($item['port'] ?? 0),
        $item['machineNo'] ?? '',
        $item['code'] ?? '',
        $item['source'] ?? 'ui',
        $item['updated_at'] ?? date('Y-m-d H:i:s'),
        $item['updated_by'] ?? '',
        db_json($item),
    ]);
}

function db_registry_all(): array {
    $rows = db_all('SELECT payload FROM registry ORDER BY city, store_name, id');
    $out = ['pointeuses'=>[], 'compteurs'=>[]];
    foreach ($rows as $row) {
        $item = db_decode((string)$row['payload'], []);
        if (!is_array($item)) continue;
        $type = (string)($item['type'] ?? 'pointeuse');
        $bucket = $type === 'compteur' ? 'compteurs' : 'pointeuses';
        $out[$bucket][] = $item;
    }
    return $out;
}

function db_registry_delete(string $type, string $id): void {
    db_exec('DELETE FROM registry WHERE id = ? AND type = ?', [$id, $type]);
}

function db_stats(): array {
    $tables = ['users','roles','devices','device_state','runs','extraction_rows','attendance_rows','alerts','registry'];
    $out = ['file'=>db_path(), 'tables'=>[]];
    foreach ($tables as $table) {
        $row = db_one('SELECT COUNT(*) AS n FROM ' . $table);
        $out['tables'][$table] = (int)($row['n'] ?? 0);
    }
    return $out;
}

function db_migrate_legacy(array $cfg): void {
    if (db_get_meta('legacy_migrated')) return;

    $roleCount = db_one('SELECT COUNT(*) AS n FROM roles');
    if (!$roleCount || (int)$roleCount['n'] === 0) db_sync_roles(db_default_roles());

    $authPath = __DIR__ . '/data/auth.json';
    if (file_exists($authPath)) {
        $auth = db_read_json($authPath, ['roles'=>[], 'users'=>[]]);
        if (!empty($auth['roles'])) db_sync_roles($auth['roles']);
        if (!empty($auth['users'])) db_sync_users($auth['users']);
    }

    $registryPath = $cfg['registry_file'] ?? (__DIR__ . '/data/device_registry.json');
    $registry = db_read_json($registryPath, ['pointeuses'=>[], 'compteurs'=>[]]);
    foreach (['pointeuses','compteurs'] as $bucket) {
        foreach (($registry[$bucket] ?? []) as $item) {
            if (is_array($item)) db_registry_upsert($item);
        }
    }

    foreach (db_devices_from_file($cfg['pointeuse']['devices_file'] ?? (__DIR__ . '/data/pointeuses.json')) as $dev) {
        db_upsert_device($dev);
    }

    $vars = $cfg['compteur']['variables_file'] ?? (__DIR__ . '/../variables.php');
    if (file_exists($vars)) {
        $Compteurs = [];
        include $vars;
        if (isset($Compteurs) && is_array($Compteurs)) {
            foreach ($Compteurs as $code => $data) {
                db_upsert_device([
                    'id'=>'compteur-' . $code,
                    'type'=>'compteur',
                    'code'=>(string)$code,
                    'name'=>$data['nom_boutique'] ?? $code,
                    'ip'=>is_array($data['ip'] ?? null) ? implode(',', $data['ip']) : ($data['ip'] ?? ''),
                    'source'=>'variables.php',
                ]);
            }
        }
    }

    $stateFiles = [
        ['type'=>'compteur', 'file'=>$cfg['compteur']['state_file'] ?? (__DIR__ . '/data/compteur_state.json')],
        ['type'=>'compteur_health', 'file'=>$cfg['hourly_check']['state_file'] ?? (__DIR__ . '/data/compteur_health_state.json')],
        ['type'=>'pointeuse', 'file'=>$cfg['pointeuse']['state_file'] ?? (__DIR__ . '/data/pointeuse_state.json')],
        ['type'=>'pointeuse_health', 'file'=>$cfg['hourly_pointeuse_check']['state_file'] ?? (__DIR__ . '/data/pointeuse_health_state.json')],
    ];
    foreach ($stateFiles as $entry) {
        $state = db_read_json($entry['file'], []);
        foreach (($state['devices'] ?? []) as $key => $deviceState) {
            if (is_array($deviceState)) db_upsert_device_state($entry['type'], (string)$key, $deviceState);
        }
        if (!empty($state['last_summary']) && is_array($state['last_summary'])) db_record_run($entry['type'], $state['last_summary'], $cfg);
        foreach (($state['runs'] ?? []) as $run) {
            if (is_array($run)) db_record_run($entry['type'], $run, $cfg);
        }
    }

    foreach (['compteur'=>($cfg['compteur']['output_dir'] ?? (__DIR__ . '/../app/output/compteur')), 'pointeuse'=>($cfg['pointeuse']['output_dir'] ?? (__DIR__ . '/../app/output/pointeuse'))] as $type => $dir) {
        foreach (glob(rtrim($dir, '/\\') . '/*/summary.json') ?: [] as $file) {
            $folder = basename(dirname($file));
            if (!preg_match('/^\d{8}_\d{6}$/', $folder)) continue;
            $summary = db_read_json($file, []);
            if (is_array($summary) && !empty($summary)) db_record_run($type, $summary, $cfg);
        }
    }

    $localFile = defined('APP_CONFIG_LOCAL_PATH') ? APP_CONFIG_LOCAL_PATH : (__DIR__ . '/../config.local.php');
    if (file_exists($localFile)) {
        $local = require $localFile;
        if (is_array($local)) db_set_setting('config', $local);
    }

    db_set_meta('legacy_migrated', date('Y-m-d H:i:s'));
}

function db_devices_from_file(string $path): array {
    $devices = db_read_json($path, []);
    $out = [];
    $seen = [];
    foreach ((array)$devices as $dev) {
        if (!is_array($dev)) continue;
        $ip = trim((string)($dev['ip'] ?? ''));
        $port = (int)($dev['port'] ?? 4370);
        $machineNo = (string)($dev['machineNo'] ?? '');
        $key = $ip . ':' . $port . '|' . $machineNo;
        if (isset($seen[$key])) continue;
        $seen[$key] = true;
        $out[] = [
            'id'=>'pointeuse-' . md5($key),
            'type'=>'pointeuse',
            'code'=>$machineNo,
            'name'=>$dev['name'] ?? $key,
            'ip'=>$ip,
            'port'=>$port,
            'machine_no'=>$machineNo,
            'enabled'=>true,
            'payload'=>$dev,
            'source'=>'pointeuses.json',
        ];
    }
    return $out;
}

function db_init(?array $cfg = null): void {
    $pdo = db_pdo();
    $roleCount = (int)($pdo->query('SELECT COUNT(*) AS n FROM roles')->fetch()['n'] ?? 0);
    if ($roleCount === 0) db_sync_roles(db_default_roles());
    db_migrate_legacy($cfg ?? ($GLOBALS['APP_CONFIG'] ?? []));
}
