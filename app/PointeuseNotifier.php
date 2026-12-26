<?php
// app/PointeuseNotifier.php
require_once __DIR__ . '/common.php';
require_once __DIR__ . '/Mailer.php';
require_once __DIR__ . '/PointeuseMailTemplate.php';

function pointeuse_admin_recipients(array $cfg): array {
    $admin = trim((string)($cfg['alerts']['admin_email'] ?? 'h.erziki@safari.ma'));
    $smtpTo = $cfg['smtp']['to'] ?? [];
    if (is_string($smtpTo)) $smtpTo = preg_split('/[\s,;]+/', $smtpTo) ?: [];
    $list = [];
    foreach (array_merge([$admin], is_array($smtpTo) ? $smtpTo : []) as $email) {
        $email = trim((string)$email);
        if ($email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false) continue;
        $key = strtolower($email);
        if (!isset($list[$key])) $list[$key] = $email;
    }
    return array_values($list);
}

function pointeuse_store_recipient(array $dev, array $cfg): ?string {
    if (app_pointeuse_is_excluded($dev, $cfg)) return null;
    $email = trim((string)(app_store_email_for_pointeuse($dev, $cfg) ?? ''));
    return $email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) !== false ? $email : null;
}

function pointeuse_notify_recipients(array $dev, array $cfg): array {
    $list = [];
    foreach (array_merge(pointeuse_admin_recipients($cfg), [pointeuse_store_recipient($dev, $cfg)]) as $email) {
        if ($email === null) continue;
        $key = strtolower($email);
        if (!isset($list[$key])) $list[$key] = $email;
    }
    return array_values($list);
}

function pointeuse_send_status_mail(Mailer $mailer, array $dev, string $kind, array $cfg, ?string $error = null): array {
    $name = (string)($dev['name'] ?? $dev['id'] ?? 'Pointeuse');
    $storeEmail = pointeuse_store_recipient($dev, $cfg);
    $recipients = pointeuse_notify_recipients($dev, $cfg);
    $detail = trim((string)($error ?? $dev['error'] ?? ''));
    if ($kind === 'reminder') {
        $results = [];
        if ($storeEmail !== null) {
            $tplStore = pointeuse_mail_reminder($dev, $cfg, false, $detail);
            $results[] = $mailer->sendHtml($tplStore['subject'], $tplStore['html'], $tplStore['text'], [$storeEmail]);
        }
        $adminRecipients = pointeuse_admin_recipients($cfg);
        if (!empty($adminRecipients)) {
            $tplAdmin = pointeuse_mail_reminder($dev, $cfg, true, $detail);
            $results[] = $mailer->sendHtml($tplAdmin['subject'], $tplAdmin['html'], $tplAdmin['text'], $adminRecipients);
        }
        $ok = !empty($results);
        $err = null;
        foreach ($results as $r) {
            if (empty($r['ok'])) { $ok = false; $err = $err ?? ($r['error'] ?? 'send failed'); }
        }
        $result = ['ok'=>$ok, 'error'=>$err];
    } else {
        $tpl = $kind === 'recovery' ? pointeuse_mail_recovery($dev, $cfg) : pointeuse_mail_offline($dev, $cfg, $detail);
        $result = $mailer->sendHtml($tpl['subject'], $tpl['html'], $tpl['text'], $recipients);
    }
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
