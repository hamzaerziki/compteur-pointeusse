<?php
// app/StatusMailOnce.php - one-time information mails (never run by cron)
require_once __DIR__ . '/common.php';
require_once __DIR__ . '/Mailer.php';
require_once __DIR__ . '/PointeuseMailTemplate.php';

function status_mail_once_replacements(): array {
    return [
        'lacoste marjane californie' => ['LACOSTE Marjane Californie', 'lacoste.marjanecasa@safari.ma'],
        'gant moroccomall' => ['GANT Morocco Mall', 'gant.moroccomall@safari.ma'],
        'stepin mohammedia' => ['STEPIN Mohammedia', 'stepin.mohammedia@safari.ma'],
        'lacoste soccoalto' => ['LACOSTE Socco Alto', 'lacostesoccoalto@safari.ma'],
        'lacoste city mall' => ['LACOSTE City Mall', 'lacoste.tcc@safari.ma'],
        'lacoste outlet tetouan' => ['LACOSTE Outlet Tetouan', 'outlet.tetouan@safari.ma'],
        'stepin marjane agadir' => ['STEPIN Marjane Agadir', 'stepin.agadir@safari.ma'],
        'stepin marjane jadida' => ['STEPIN Marjane Eljadida', 'stepin.jadida@safari.ma'],
        'lacoste aeriamall' => ['LACOSTE Aeria Mall', 'lacoste.aeriamall@safari.ma'],
    ];
}

function status_mail_once_template(string $kind, string $name, array $cfg): array {
    $time = pointeuse_mail_date($cfg);
    $greet = pointeuse_mail_e($name);
    $info = pointeuse_mail_line('Pointeuse', $name) . pointeuse_mail_line('Heure', $time);
    if ($kind === 'replace') {
        $subject = '[POINTEUSE] Remplacement prochain de votre pointeuse - ' . $name;
        $content = '<p style="margin:0 0 18px;">Bonjour ' . $greet . ',</p>'
            . '<p style="margin:0 0 18px;">Votre pointeuse ne fonctionne pas actuellement.</p>'
            . $info
            . '<p style="margin:0 0 18px;">Elle sera r&eacute;par&eacute;e ou remplac&eacute;e tr&egrave;s prochainement par notre &eacute;quipe. Merci de ne pas intervenir sur le mat&eacute;riel.</p>'
            . '<p style="margin:0 0 6px;">Pour toute question, contactez le service informatique.</p>';
        $html = pointeuse_mail_shell('Remplacement De Votre Pointeuse', '&#128295;', '#1d4ed8', $content, $cfg);
        $text = "Remplacement De Votre Pointeuse\n\n"
            . "Bonjour {$name},\n\n"
            . "Votre pointeuse ne fonctionne pas actuellement.\n\n"
            . "Pointeuse: {$name}\nHeure: {$time}\n\n"
            . "Elle sera reparee ou remplacee tres prochainement par notre equipe. Merci de ne pas intervenir sur le materiel.\n\n"
            . "Pour toute question, contactez le service informatique.\n\n"
            . 'Monitoring';
        return ['subject'=>$subject, 'html'=>$html, 'text'=>$text];
    }
    if ($kind === 'reconnect') {
        $subject = '[POINTEUSE] Merci de reconnecter votre pointeuse - ' . $name;
        $content = '<p style="margin:0 0 18px;">Bonjour ' . $greet . ',</p>'
            . '<p style="margin:0 0 18px;">Votre pointeuse est actuellement hors ligne.</p>'
            . $info
            . '<p style="margin:0 0 8px;"><strong>Merci de v&eacute;rifier :</strong></p>'
            . '<div style="margin:0 0 18px;padding:14px 16px;background:#fef2f2;border:1px solid #fecaca;border-left:4px solid #dc2626;border-radius:4px;font-size:14px;line-height:1.8;color:#7f1d1d;">'
            . '<div>&#128293; Le c&acirc;ble d&rsquo;alimentation et la prise ;</div>'
            . '<div>&#128246; Le c&acirc;ble Ethernet (RJ45) et le voyant r&eacute;seau ;</div>'
            . '<div>&#128279; Puis reconnecter la pointeuse.</div>'
            . '</div>'
            . '<p style="margin:0 0 6px;">Si le probl&egrave;me persiste, pr&eacute;venez le service informatique.</p>';
        $html = pointeuse_mail_shell('Pointeuse Hors Ligne', '&#128680;', '#c00000', $content, $cfg);
        $text = "Pointeuse Hors Ligne\n\n"
            . "Bonjour {$name},\n\n"
            . "Votre pointeuse est actuellement hors ligne.\n\n"
            . "Pointeuse: {$name}\nHeure: {$time}\n\n"
            . "Merci de verifier :\n"
            . " - le cable d'alimentation et la prise ;\n"
            . " - le cable Ethernet (RJ45) et le voyant reseau ;\n"
            . " - puis de reconnecter la pointeuse.\n\n"
            . "Si le probleme persiste, prevenez le service informatique.\n\n"
            . 'Monitoring';
        return ['subject'=>$subject, 'html'=>$html, 'text'=>$text];
    }
    $subject = '[POINTEUSE EN LIGNE] Votre pointeuse fonctionne parfaitement - ' . $name;
    $content = '<p style="margin:0 0 18px;">Bonjour ' . $greet . ',</p>'
        . '<p style="margin:0 0 18px;color:#047857;"><strong>&#9989; Votre pointeuse est en ligne, connect&eacute;e et fonctionne parfaitement.</strong></p>'
        . $info
        . '<p style="margin:0 0 18px;">Merci de ne pas toucher, d&eacute;brancher ni &eacute;teindre la pointeuse, et de veiller &agrave; effectuer vos pointages (entr&eacute;e / sortie) &agrave; l&rsquo;heure habituelle.</p>'
        . '<p style="margin:0 0 6px;">En cas de probl&egrave;me, contactez le service informatique.</p>';
    $html = pointeuse_mail_shell('Pointeuse En Ligne', '&#9989;', '#0b7a3b', $content, $cfg);
    $text = "Pointeuse En Ligne\n\n"
        . "Bonjour {$name},\n\n"
        . "Votre pointeuse est en ligne, connectee et fonctionne parfaitement.\n\n"
        . "Pointeuse: {$name}\nHeure: {$time}\n\n"
        . "Merci de ne pas toucher, debrancher ni eteindre la pointeuse, et de veiller a effectuer vos pointages (entree / sortie) a l'heure habituelle.\n\n"
        . "En cas de probleme, contactez le service informatique.\n\n"
        . 'Monitoring';
    return ['subject'=>$subject, 'html'=>$html, 'text'=>$text];
}

function status_mail_once_collect(array $cfg): array {
    $replacements = status_mail_once_replacements();
    $storeCfg = read_json_file($cfg['pointeuse']['store_emails_file'] ?? (__DIR__ . '/defaults/store_emails.json'), []);
    $overrides = read_json_file($cfg['pointeuse']['store_emails_override_file'] ?? (__DIR__ . '/app/data/store_emails_overrides.json'), []);
    $byName = [];
    foreach (($storeCfg['stores'] ?? []) as $n => $email) {
        $email = trim((string)$email);
        if ($email !== '') $byName[app_norm_store_key((string)$n)] = $email;
    }
    $devs = read_json_file($cfg['pointeuse']['devices_file'] ?? '', []);
    if (!is_array($devs) || empty($devs)) $devs = read_json_file($cfg['pointeuse']['default_devices_file'] ?? (__DIR__ . '/defaults/pointeuses.default.json'), []);
    $devs = app_dedupe_pointeuse_devices(is_array($devs) ? $devs : []);

    $stateFile = $cfg['hourly_pointeuse_check']['state_file'] ?? ($cfg['pointeuse']['state_file'] ?? (__DIR__ . '/data/pointeuse_health_state.json'));
    $state = read_json_file($stateFile, ['devices'=>[]]);
    $states = is_array($state['devices'] ?? null) ? $state['devices'] : [];
    try {
        foreach (db_device_states('pointeuse') as $k => $shared) {
            if (!isset($states[$k])) $states[$k] = $shared;
        }
    } catch (Throwable $e) {
    }
    $byAddr = [];
    foreach ($states as $k => $s) {
        $addr = explode('|', (string)$k, 2)[0];
        if (!isset($byAddr[$addr])) $byAddr[$addr] = $s;
    }

    $groups = ['ok'=>[], 'replace'=>[], 'reconnect'=>[]];
    $seen = ['ok'=>[], 'replace'=>[], 'reconnect'=>[]];
    $add = function(string $kind, string $name, string $email) use (&$groups, &$seen): void {
        $e = strtolower(trim($email));
        if ($e === '' || filter_var($e, FILTER_VALIDATE_EMAIL) === false || isset($seen[$kind][$e])) return;
        $seen[$kind][$e] = true;
        $groups[$kind][] = ['name'=>$name, 'email'=>trim($email)];
    };

    $coveredReplace = [];
    foreach ($devs as $dev) {
        if (app_pointeuse_is_removed($dev)) continue;
        $name = trim((string)($dev['name'] ?? ''));
        $norm = app_norm_store_key($name);
        if (isset($replacements[$norm])) {
            $coveredReplace[$norm] = true;
            $add('replace', $replacements[$norm][0], $replacements[$norm][1]);
            continue;
        }
        if (app_pointeuse_is_excluded($dev, $cfg)) continue;
        $id = (string)($dev['id'] ?? '');
        $email = trim((string)($overrides[$id] ?? ($byName[$norm] ?? '')));
        if ($email === '') continue;
        $key = trim((string)($dev['ip'] ?? '')) . ':' . (int)($dev['port'] ?? 4370) . '|' . trim((string)($dev['machineNo'] ?? ''));
        $addr = trim((string)($dev['ip'] ?? '')) . ':' . (int)($dev['port'] ?? 4370);
        $st = $states[$key] ?? $byAddr[$addr] ?? [];
        $status = (string)($st['status'] ?? '');
        if ($status === 'ok') $add('ok', $name, $email);
        elseif ($status === 'ko') $add('reconnect', $name, $email);
    }
    foreach ($replacements as $norm => $info) {
        if (!isset($coveredReplace[$norm])) $add('replace', $info[0], $info[1]);
    }
    return $groups;
}

function status_mail_once_send(array $cfg, bool $dryRun = false): array {
    $groups = status_mail_once_collect($cfg);
    $admin = trim((string)($cfg['alerts']['admin_email'] ?? 'h.erziki@safari.ma'));
    $mailer = $dryRun ? null : new Mailer($cfg['smtp'] ?? []);
    $log = $cfg['log_file'] ?? (__DIR__ . '/logs/app.log');
    $items = [];
    $ok = 0;
    $failed = 0;
    foreach ($groups as $kind => $list) {
        foreach ($list as $entry) {
            $tpl = status_mail_once_template($kind, $entry['name'], $cfg);
            $to = [$entry['email']];
            if ($admin !== '' && filter_var($admin, FILTER_VALIDATE_EMAIL) !== false && strtolower($admin) !== strtolower($entry['email'])) {
                $to[] = $admin;
            }
            if ($dryRun) {
                $r = ['ok'=>true, 'dry_run'=>true];
            } else {
                $r = $mailer->sendHtml($tpl['subject'], $tpl['html'], $tpl['text'], $to);
            }
            if (!empty($r['ok'])) $ok++; else $failed++;
            $items[] = ['kind'=>$kind, 'name'=>$entry['name'], 'to'=>$to, 'subject'=>$tpl['subject'], 'ok'=>!empty($r['ok']), 'error'=>$r['error'] ?? null];
            app_log('[STATUS-MAIL-ONCE][' . strtoupper($kind) . '] ' . $entry['name'] . ' -> ' . implode(', ', $to) . ' : ' . (!empty($r['ok']) ? 'OK' : ($r['error'] ?? 'ERROR')), $log);
        }
    }
    return ['ok'=>$failed === 0, 'sent'=>$ok, 'failed'=>$failed, 'dry_run'=>$dryRun, 'groups'=>['ok'=>count($groups['ok']), 'replace'=>count($groups['replace']), 'reconnect'=>count($groups['reconnect'])], 'items'=>$items];
}
