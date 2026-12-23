<?php
require_once __DIR__ . '/Database.php';

const AUTH_PERMISSIONS = ['view', 'run', 'health', 'logs', 'settings', 'manage_users', 'manage_roles'];
const AUTH_SESSION_TTL = 604800;

function auth_start_session(): void {
    if (session_status() === PHP_SESSION_NONE) {
        ini_set('session.gc_maxlifetime', (string)AUTH_SESSION_TTL);
        ini_set('session.cookie_lifetime', (string)AUTH_SESSION_TTL);
        ini_set('session.cache_expire', (string)(AUTH_SESSION_TTL / 60));
        $secure = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
        session_name('monitor_session');
        session_set_cookie_params([
            'lifetime' => AUTH_SESSION_TTL,
            'path' => '/',
            'secure' => $secure,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        session_start();
    }
    if (empty($_SESSION['csrf_token'])) $_SESSION['csrf_token'] = bin2hex(random_bytes(16));
    if (!empty($_SESSION['user_id'])) $_SESSION['last_activity'] = time();
}

function auth_csrf_token(): string {
    auth_start_session();
    return (string)($_SESSION['csrf_token'] ?? '');
}

function auth_store_path(): string {
    return db_path();
}

function auth_default_store(): array {
    return [
        'roles' => [
            ['id'=>'admin', 'name'=>'Administrateur', 'description'=>'Acces complet a la plateforme.', 'permissions'=>['*'], 'system'=>true],
            ['id'=>'operator', 'name'=>'Operateur', 'description'=>'Peut lancer les extractions et les controles.', 'permissions'=>['view','run','health','logs'], 'system'=>true],
            ['id'=>'viewer', 'name'=>'Lecteur', 'description'=>'Lecture seule des tableaux de bord.', 'permissions'=>['view'], 'system'=>true],
        ],
        'users' => [],
    ];
}

function auth_load_store(): array {
    $roles = [];
    foreach (db_all('SELECT id, name, description, permissions, system FROM roles ORDER BY sort_order, id') as $row) {
        $roles[] = [
            'id' => (string)$row['id'],
            'name' => (string)$row['name'],
            'description' => (string)$row['description'],
            'permissions' => db_decode((string)$row['permissions'], []),
            'system' => !empty($row['system']),
        ];
    }
    $users = [];
    foreach (db_all('SELECT id, username, name, password_hash, role, active, created_at, last_login FROM users ORDER BY created_at, username') as $row) {
        $users[] = [
            'id' => (string)$row['id'],
            'username' => (string)$row['username'],
            'name' => (string)$row['name'],
            'password_hash' => (string)$row['password_hash'],
            'role' => (string)$row['role'],
            'active' => !empty($row['active']),
            'created_at' => $row['created_at'] ?? null,
            'last_login' => $row['last_login'] ?? null,
        ];
    }
    if (empty($roles)) $roles = auth_default_store()['roles'];
    return ['roles' => $roles, 'users' => $users];
}

function auth_save_store(array $store): void {
    db_sync_roles($store['roles'] ?? auth_default_store()['roles']);
    db_sync_users($store['users'] ?? []);
}

function auth_all_permissions(): array {
    return AUTH_PERMISSIONS;
}

function auth_role_permissions(array $store, string $roleId): array {
    foreach ($store['roles'] ?? [] as $role) {
        if (($role['id'] ?? '') !== $roleId) continue;
        $perms = $role['permissions'] ?? [];
        if (in_array('*', $perms, true)) return auth_all_permissions();
        return array_values(array_intersect(auth_all_permissions(), $perms));
    }
    return [];
}

function auth_public_user(array $user, array $store): array {
    $roleId = (string)($user['role'] ?? '');
    $roleName = $roleId;
    foreach ($store['roles'] ?? [] as $role) {
        if (($role['id'] ?? '') === $roleId) { $roleName = $role['name'] ?? $roleId; break; }
    }
    return [
        'id' => (string)($user['id'] ?? ''),
        'username' => (string)($user['username'] ?? ''),
        'name' => (string)($user['name'] ?? $user['username'] ?? ''),
        'role' => $roleId,
        'role_name' => $roleName,
        'active' => !empty($user['active']),
        'last_login' => $user['last_login'] ?? null,
        'permissions' => auth_role_permissions($store, $roleId),
    ];
}

function auth_public_users(array $store): array {
    $out = [];
    foreach ($store['users'] ?? [] as $user) $out[] = auth_public_user($user, $store);
    return $out;
}

function auth_current_user(): ?array {
    if (session_status() !== PHP_SESSION_ACTIVE || empty($_SESSION['user_id'])) return null;
    if (!empty($_SESSION['last_activity']) && (time() - (int)$_SESSION['last_activity']) > AUTH_SESSION_TTL) {
        unset($_SESSION['user_id'], $_SESSION['last_activity']);
        return null;
    }
    $_SESSION['last_activity'] = time();
    $store = auth_load_store();
    foreach ($store['users'] ?? [] as $user) {
        if ((string)($user['id'] ?? '') === (string)$_SESSION['user_id'] && !empty($user['active'])) {
            return auth_public_user($user, $store);
        }
    }
    return null;
}

function auth_can(?array $user, string $permission): bool {
    return !!$user && in_array($permission, $user['permissions'] ?? [], true);
}

function auth_setup(string $username, string $name, string $password): array {
    $store = auth_load_store();
    if (!empty($store['users'])) return ['ok'=>false, 'error'=>'Un administrateur existe deja.'];
    $username = strtolower(trim($username));
    if (!preg_match('/^[a-z0-9._-]{3,40}$/', $username)) return ['ok'=>false, 'error'=>"Nom d'utilisateur invalide."];
    if (strlen($password) < 8) return ['ok'=>false, 'error'=>'Le mot de passe doit contenir au moins 8 caracteres.'];
    $user = [
        'id' => 'u_' . bin2hex(random_bytes(6)),
        'username' => $username,
        'name' => trim($name) !== '' ? trim($name) : $username,
        'password_hash' => password_hash($password, PASSWORD_DEFAULT),
        'role' => 'admin',
        'active' => true,
        'created_at' => date('Y-m-d H:i:s'),
        'last_login' => null,
    ];
    $store['users'][] = $user;
    auth_save_store($store);
    auth_start_session();
    session_regenerate_id(true);
    $_SESSION['csrf_token'] = bin2hex(random_bytes(16));
    $_SESSION['user_id'] = $user['id'];
    $_SESSION['last_activity'] = time();
    return ['ok'=>true, 'user'=>auth_public_user($user, $store)];
}

function auth_rate_key(): string {
    $ip = (string)($_SERVER['REMOTE_ADDR'] ?? 'unknown');
    $body = json_decode((string)file_get_contents('php://input'), true);
    $username = is_array($body) ? (string)($body['username'] ?? '') : (string)($_POST['username'] ?? '');
    return md5($ip . '|' . strtolower(trim($username)));
}

function auth_login_attempts(string $key): array {
    $row = db_one('SELECT failures, locked_until FROM login_attempts WHERE attempt_key = ?', [$key]);
    $failures = (int)($row['failures'] ?? 0);
    $lockedUntil = (int)($row['locked_until'] ?? 0);
    if ($lockedUntil > 0 && time() >= $lockedUntil) {
        db_exec('DELETE FROM login_attempts WHERE attempt_key = ?', [$key]);
        $failures = 0;
        $lockedUntil = 0;
    }
    return ['failures'=>$failures, 'locked_until'=>$lockedUntil];
}

function auth_login_failed(string $key): array {
    $state = auth_login_attempts($key);
    $failures = $state['failures'] + 1;
    $lockedUntil = $failures >= 5 ? (time() + 900) : 0;
    db_exec('INSERT INTO login_attempts(attempt_key, failures, locked_until, updated_at) VALUES(?, ?, ?, ?) ON CONFLICT(attempt_key) DO UPDATE SET failures=excluded.failures, locked_until=excluded.locked_until, updated_at=excluded.updated_at', [
        $key, $failures, $lockedUntil, date('Y-m-d H:i:s'),
    ]);
    return ['failures'=>$failures, 'locked_until'=>$lockedUntil];
}

function auth_login(string $username, string $password): array {
    $key = auth_rate_key();
    $state = auth_login_attempts($key);
    if ($state['locked_until'] > 0) {
        $mins = (int)ceil(($state['locked_until'] - time()) / 60);
        return ['ok'=>false, 'error'=>"Trop de tentatives. Reessayez dans $mins minute(s)."];
    }
    $store = auth_load_store();
    $username = strtolower(trim($username));
    foreach ($store['users'] ?? [] as &$user) {
        if (strtolower((string)($user['username'] ?? '')) !== $username) continue;
        if (empty($user['active'])) return ['ok'=>false, 'error'=>'Compte desactive.'];
        if (!password_verify($password, (string)($user['password_hash'] ?? ''))) {
            $fail = auth_login_failed($key);
            if ($fail['locked_until'] > 0) return ['ok'=>false, 'error'=>'Trop de tentatives. Reessayez dans 15 minutes.'];
            return ['ok'=>false, 'error'=>'Identifiants invalides.'];
        }
        db_exec('DELETE FROM login_attempts WHERE attempt_key = ?', [$key]);
        $user['last_login'] = date('Y-m-d H:i:s');
        auth_save_store($store);
        auth_start_session();
        session_regenerate_id(true);
        $_SESSION['csrf_token'] = bin2hex(random_bytes(16));
        $_SESSION['user_id'] = $user['id'];
        $_SESSION['last_activity'] = time();
        return ['ok'=>true, 'user'=>auth_public_user($user, $store)];
    }
    auth_login_failed($key);
    return ['ok'=>false, 'error'=>'Identifiants invalides.'];
}

function auth_logout(): void {
    auth_start_session();
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
    }
    session_destroy();
}
