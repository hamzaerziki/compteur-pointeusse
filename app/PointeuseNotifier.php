<?php
// app/PointeuseNotifier.php
require_once __DIR__ . '/common.php';
require_once __DIR__ . '/Mailer.php';

function pointeuse_notify_recipients(array $dev, array $cfg): array {
    $admin = trim((string)($cfg['alerts']['admin_email'] ?? 'h.erziki@safari.ma'));
    $smtpTo = $cfg['smtp']['to'] ?? [];
    if (is_string($smtpTo)) $smtpTo = preg_split('/[\s,;]+/', $smtpTo) ?: [];
    $store = app_pointeuse_is_excluded($dev, $cfg) ? null : app_store_email_for_pointeuse($dev, $cfg);
    $list = [];
    foreach (array_merge([$admin], is_array($smtpTo) ? $smtpTo : [], [$store]) as $email) {
        $email = trim((string)$email);
        if ($email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false) continue;
        $key = strtolower($email);
        if (!isset($list[$key])) $list[$key] = $email;
    }
    return array_values($list);
}

function pointeuse_send_status_mail(Mailer $mailer, array $dev, string $kind, array $cfg, ?string $error = null): array {
    $name = (string)($dev['name'] ?? $dev['id'] ?? 'Pointeuse');
    $ip = (string)($dev['ip'] ?? '');
    $port = (int)($dev['port'] ?? 4370);
    $machineNo = (string)($dev['machineNo'] ?? '');
    $excluded = app_pointeuse_is_excluded($dev, $cfg);
    $storeEmail = $excluded ? null : app_store_email_for_pointeuse($dev, $cfg);
    $recipients = pointeuse_notify_recipients($dev, $cfg);
    $now = date('Y-m-d H:i:s');
    $detail = trim((string)($error ?? $dev['error'] ?? ''));
    $info = "Pointeuse: {$name}\nAdresse: {$ip}:{$port}" . ($machineNo !== '' ? "\nN° machine: {$machineNo}" : '') . "\nDate: {$now}";

    if ($kind === 'recovery') {
        $subject = '[POINTEUSE EN LIGNE] ' . $name . ' - reconnectee';
        $body = "Bonjour,\n\nMerci ! La pointeuse {$name} ({$ip}:{$port}) fonctionne de nouveau et est connectee.\n\n"
            . $info . "\n\nCordialement,\nMonitoring Compteurs/Pointeuses";
    } else {
        $subject = '[POINTEUSE HORS LIGNE] ' . $name . ' - ' . $ip . ':' . $port;
        $body = "Bonjour,\n\n"
            . "Alerte : votre pointeuse {$name} ({$ip}:{$port}) est hors ligne / non connectee."
            . ($detail !== '' ? "\nDetail technique: {$detail}" : '')
            . "\n\nMerci de verifier que le cable d'alimentation est branche et que le cable Ethernet (RJ45) est bien connecte a la pointeuse et au switch."
            . "\nL'equipe informatique est egalement informee.\n\n"
            . $info . "\n\nCordialement,\nMonitoring Compteurs/Pointeuses";
    }

    $result = $mailer->send($subject, $body, $recipients);
    $result['recipients'] = $recipients;
    $result['store_email'] = $storeEmail;
    $result['device'] = $name;
    $result['kind'] = $kind;
    return $result;
}

function pointeuse_send_status_mails(Mailer $mailer, array $items, string $kind, array $cfg, string $log, string $tag): array {
    if (empty($cfg['alerts']['pointeuse_store_notify'])) return [];
    $results = [];
    foreach ($items as $item) {
        $r = pointeuse_send_status_mail($mailer, $item, $kind, $cfg, $item['error'] ?? null);
        $results[] = $r;
        app_log('[' . $tag . '][STORE-MAIL][' . strtoupper($kind) . '] ' . $r['device'] . ' -> ' . implode(', ', $r['recipients']) . ' : ' . ($r['ok'] ? 'OK' : ($r['error'] ?? 'ERROR')), $log);
    }
    return $results;
}

function pointeuse_aggregate_mail_results(array $results): array {
    if (!$results) return [];
    $ok = true; $error = null; $recipients = [];
    foreach ($results as $r) {
        if (empty($r['ok'])) { $ok = false; $error = $error ?? ($r['error'] ?? 'send failed'); }
        foreach ($r['recipients'] ?? [] as $email) {
            $k = strtolower($email);
            if (!isset($recipients[$k])) $recipients[$k] = $email;
        }
    }
    return ['ok'=>$ok, 'error'=>$error, 'recipients'=>array_values($recipients), 'count'=>count($results), 'details'=>$results];
}
