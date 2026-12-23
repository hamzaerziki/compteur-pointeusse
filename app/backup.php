<?php
require_once __DIR__ . '/common.php';

function db_backup_run(array $cfg, int $keep = 14): array {
    $dir = (__DIR__ . '/data/backups');
    if (!is_dir($dir)) mkdir($dir, 0777, true);
    $target = $dir . '/monitor-' . date('Ymd-His') . '.sqlite';
    $pdo = db_pdo();
    $pdo->exec('VACUUM INTO ' . $pdo->quote($target));
    $size = filesize($target);
    $files = glob($dir . '/monitor-*.sqlite') ?: [];
    rsort($files);
    $deleted = 0;
    foreach (array_slice($files, max(1, $keep)) as $old) {
        if (@unlink($old)) $deleted++;
    }
    return ['ok'=>true, 'file'=>basename($target), 'size'=>$size, 'created_at'=>date('Y-m-d H:i:s'), 'deleted_old'=>$deleted];
}

function db_backup_list(): array {
    $dir = __DIR__ . '/data/backups';
    if (!is_dir($dir)) return [];
    $files = glob($dir . '/monitor-*.sqlite') ?: [];
    rsort($files);
    $out = [];
    foreach ($files as $f) {
        $out[] = [
            'file'=>basename($f),
            'size'=>filesize($f),
            'created_at'=>date('Y-m-d H:i:s', filemtime($f)),
        ];
    }
    return $out;
}

function compteur_output_migrate(string $root): array {
    if (!is_dir($root)) return ['moved'=>0, 'removed'=>0];
    $moved = 0; $removed = 0;
    $legacy = [];
    foreach (glob($root . '/20*', GLOB_ONLYDIR) ?: [] as $dir) {
        $name = basename($dir);
        if (preg_match('/^(\d{4})(\d{2})(\d{2})_\d{6}$/', $name, $m)) {
            $date = "{$m[1]}-{$m[2]}-{$m[3]}";
            $legacy[$date][] = ['dir'=>$dir, 'ts'=>filemtime($dir)];
        }
    }
    foreach (glob($root . '/daily/*', GLOB_ONLYDIR) ?: [] as $dir) {
        $date = basename($dir);
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            $legacy[$date][] = ['dir'=>$dir, 'ts'=>filemtime($dir)];
        }
    }
    foreach ($legacy as $date => $sources) {
        usort($sources, fn($a, $b) => $b['ts'] <=> $a['ts']);
        $target = $root . '/' . substr($date, 0, 7) . '/' . $date;
        ensure_dir($target);
        foreach (['compteurs.txt', 'compteurs_KO.txt', 'summary.json'] as $file) {
            $dest = $target . '/' . $file;
            if (is_file($dest)) continue;
            foreach ($sources as $s) {
                if (is_file($s['dir'] . '/' . $file)) {
                    @copy($s['dir'] . '/' . $file, $dest);
                    $moved++;
                    break;
                }
            }
        }
    }
    foreach ($legacy as $sources) {
        foreach ($sources as $s) {
            $files = glob($s['dir'] . '/*') ?: [];
            foreach ($files as $f) @unlink($f);
            if (@rmdir($s['dir'])) $removed++;
        }
    }
    @rmdir($root . '/daily');
    return ['moved'=>$moved, 'removed'=>$removed];
}

function app_prune_data(array $cfg, int $keepDays = 30): array {
    $keepDays = max(1, $keepDays);
    $cutoff = date('Y-m-d H:i:s', time() - $keepDays * 86400);
    $deleted = ['runs'=>0, 'alerts'=>0, 'output'=>0];

    $pdo = db_pdo();
    foreach (['runs'=>'run_at', 'alerts'=>'sent_at'] as $table => $column) {
        $stmt = $pdo->prepare("DELETE FROM $table WHERE $column IS NOT NULL AND $column < ?");
        $stmt->execute([$cutoff]);
        $deleted[$table] = $stmt->rowCount();
    }

    $root = $cfg['compteur']['output_dir'] ?? (__DIR__ . '/../app/output/compteur');
    compteur_output_migrate($root);
    $cutoffTs = time() - $keepDays * 86400;
    foreach (glob($root . '/20??-??/*', GLOB_ONLYDIR) ?: [] as $dayDir) {
        if (filemtime($dayDir) >= $cutoffTs) continue;
        foreach (glob($dayDir . '/*') ?: [] as $f) @unlink($f);
        @rmdir($dayDir);
        $deleted['output']++;
    }
    foreach (glob($root . '/20??-??', GLOB_ONLYDIR) ?: [] as $monthDir) {
        if (!(glob($monthDir . '/*', GLOB_ONLYDIR) ?: [])) @rmdir($monthDir);
    }
    return ['ok'=>true, 'keep_days'=>$keepDays, 'deleted'=>$deleted, 'run_at'=>date('Y-m-d H:i:s')];
}

if (php_sapi_name() === 'cli' && realpath($_SERVER['argv'][0] ?? '') === realpath(__FILE__)) {
    $cfg = app_load_config();
    $args = $_SERVER['argv'];
    if (in_array('--prune', $args, true)) {
        $keepDays = (int)($cfg['alerts']['retention_days'] ?? 30);
        echo json_encode(app_prune_data($cfg, $keepDays), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) . PHP_EOL;
    } else {
        echo json_encode(db_backup_run($cfg), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) . PHP_EOL;
    }
}
