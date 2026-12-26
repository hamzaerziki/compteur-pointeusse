<?php
// app/PointeuseMailTemplate.php
// Clean structured notification emails (title, greeting, labeled lines, signature).

function pointeuse_mail_e($v): string {
    return htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function pointeuse_mail_admin_name(array $cfg): string {
    $name = trim((string)($cfg['alerts']['admin_name'] ?? ''));
    if ($name !== '') return strtoupper($name);
    $email = trim((string)($cfg['alerts']['admin_email'] ?? 'h.erziki@safari.ma'));
    $local = explode('@', $email)[0] ?? 'HAMZA ERZIKI';
    return strtoupper(str_replace(['.', '_', '-'], ' ', $local));
}

function pointeuse_mail_date(array $cfg, ?string $date = null): string {
    return date('d/m/Y H:i', $date ? strtotime($date) : time());
}

function pointeuse_mail_shell(string $title, string $icon, string $accent, string $contentHtml, array $cfg, ?string $date = null): string {
    $brand = pointeuse_mail_e($cfg['smtp']['from_name'] ?? 'Monitoring Compteurs / Pointeuses');
    $sig = $brand . ' - ' . pointeuse_mail_date($cfg, $date);
    return '<!DOCTYPE html><html lang="fr"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"></head>'
        . '<body style="margin:0;padding:24px 12px;background:#f4f6f9;font-family:Segoe UI,Arial,Helvetica,sans-serif;color:#1f2937;">'
        . '<div style="max-width:620px;margin:0 auto;background:#ffffff;border:1px solid #e5e7eb;border-radius:8px;padding:28px 32px;">'
        . '<div style="font-size:22px;font-weight:700;color:' . $accent . ';border-left:5px solid ' . $accent . ';padding-left:12px;margin-bottom:22px;">' . $icon . ' ' . pointeuse_mail_e($title) . '</div>'
        . '<div style="font-size:15px;line-height:1.7;">' . $contentHtml . '</div>'
        . '<hr style="border:0;border-top:1px solid #e5e7eb;margin:26px 0 14px;">'
        . '<div style="font-size:12px;color:#6b7280;">' . $sig . '</div>'
        . '</div></body></html>';
}

function pointeuse_mail_line(string $label, string $value, string $accent = '#1f2937'): string {
    return '<div style="margin:0 0 14px;font-size:15px;line-height:1.5;">'
        . '<strong>' . pointeuse_mail_e($label) . ' :</strong> '
        . '<span style="color:' . $accent . ';font-weight:600;">' . pointeuse_mail_e($value) . '</span>'
        . '</div>';
}

function pointeuse_mail_info_table(array $dev, array $cfg, ?string $date = null): string {
    $ip = (string)($dev['ip'] ?? '');
    $port = (string)($dev['port'] ?? 4370);
    $name = (string)($dev['name'] ?? '');
    $machine = trim((string)($dev['machineNo'] ?? ''));
    return pointeuse_mail_line('Pointeuse', $name)
        . pointeuse_mail_line('Adresse IP', $ip . ':' . $port)
        . ($machine !== '' ? pointeuse_mail_line('N° machine', $machine) : '')
        . pointeuse_mail_line('Heure', pointeuse_mail_date($cfg, $date));
}

function pointeuse_mail_offline(array $dev, array $cfg, ?string $detail = null): array {
    $name = (string)($dev['name'] ?? '');
    $ip = (string)($dev['ip'] ?? '');
    $port = (int)($dev['port'] ?? 4370);
    $subject = '[ALERTE] Pointeuse hors ligne - ' . $name . ' (' . $ip . ':' . $port . ')';
    $detailClean = trim((string)($detail ?? ''));
    $greeting = pointeuse_mail_admin_name($cfg);
    $accent = '#c00000';

    $content = '<p style="margin:0 0 18px;">Bonjour ' . pointeuse_mail_e($greeting) . ',</p>'
        . '<p style="margin:0 0 18px;">Votre pointeuse est hors ligne / non connect&eacute;e.</p>'
        . pointeuse_mail_info_table($dev, $cfg)
        . '<div style="margin:18px 0;padding:14px 16px;background:#fef2f2;border:1px solid #fecaca;border-left:4px solid #dc2626;border-radius:4px;font-size:14px;line-height:1.8;color:#7f1d1d;">'
        . '<div><strong>&#128293; Alimentation :</strong> v&eacute;rifier le c&acirc;ble d&rsquo;alimentation.</div>'
        . '<div><strong>&#128246; R&eacute;seau :</strong> v&eacute;rifier le c&acirc;ble Ethernet (RJ45).</div>'
        . '</div>'
        . ($detailClean !== '' ? pointeuse_mail_line('Détail technique', $detailClean, '#b91c1c') : '');
    $html = pointeuse_mail_shell('Pointeuse Hors Ligne', '&#128680;', $accent, $content, $cfg);

    $text = "Pointeuse Hors Ligne\n\n"
        . "Bonjour {$greeting},\n\n"
        . "Votre pointeuse est hors ligne / non connectee.\n\n"
        . "Pointeuse: {$name}\n\n"
        . "Adresse IP: {$ip}:{$port}\n\n"
        . (!empty($dev['machineNo']) ? "N° machine: {$dev['machineNo']}\n\n" : '')
        . "Heure: " . pointeuse_mail_date($cfg) . "\n\n"
        . "A faire:\n"
        . " - Verifier le cable d'alimentation ;\n"
        . " - Verifier le cable Ethernet (RJ45).\n\n"
        . ($detailClean !== '' ? "Detail technique: {$detailClean}\n\n" : '')
        . ($cfg['smtp']['from_name'] ?? 'Monitoring Compteurs/Pointeuses') . ' - ' . pointeuse_mail_date($cfg);
    return ['subject'=>$subject, 'html'=>$html, 'text'=>$text];
}

function pointeuse_mail_recovery(array $dev, array $cfg): array {
    $name = (string)($dev['name'] ?? '');
    $ip = (string)($dev['ip'] ?? '');
    $port = (int)($dev['port'] ?? 4370);
    $subject = '[POINTEUSE EN LIGNE] ' . $name . ' - reconnectee';
    $greeting = pointeuse_mail_admin_name($cfg);
    $accent = '#0b7a3b';

    $content = '<p style="margin:0 0 18px;">Bonjour ' . pointeuse_mail_e($greeting) . ',</p>'
        . '<p style="margin:0 0 18px;color:#047857;"><strong>&#9989; La pointeuse est de nouveau en ligne et connect&eacute;e.</strong></p>'
        . pointeuse_mail_info_table($dev, $cfg);
    $html = pointeuse_mail_shell('Pointeuse En Ligne', '&#9989;', $accent, $content, $cfg);

    $text = "Pointeuse En Ligne\n\n"
        . "Bonjour {$greeting},\n\n"
        . "La pointeuse est de nouveau en ligne et connectee.\n\n"
        . "Pointeuse: {$name}\n\n"
        . "Adresse IP: {$ip}:{$port}\n\n"
        . (!empty($dev['machineNo']) ? "N° machine: {$dev['machineNo']}\n\n" : '')
        . "Heure: " . pointeuse_mail_date($cfg) . "\n\n"
        . ($cfg['smtp']['from_name'] ?? 'Monitoring Compteurs/Pointeuses') . ' - ' . pointeuse_mail_date($cfg);
    return ['subject'=>$subject, 'html'=>$html, 'text'=>$text];
}

function pointeuse_mail_reminder(array $dev, array $cfg, bool $forAdmin = false, ?string $detail = null): array {
    $name = (string)($dev['name'] ?? '');
    $subject = '[RAPPEL] Pointeuse toujours hors ligne - ' . $name;
    $detailClean = trim((string)($detail ?? ''));
    $greeting = pointeuse_mail_admin_name($cfg);
    $accent = '#c00000';
    $checklistHtml = '<div style="margin:18px 0;padding:14px 16px;background:#fef2f2;border:1px solid #fecaca;border-left:4px solid #dc2626;border-radius:4px;font-size:14px;line-height:1.8;color:#7f1d1d;">'
        . '<div><strong>&#128293; Alimentation :</strong> v&eacute;rifier le c&acirc;ble d&rsquo;alimentation et la prise.</div>'
        . '<div><strong>&#128246; R&eacute;seau :</strong> v&eacute;rifier le c&acirc;ble Ethernet (RJ45) et le voyant r&eacute;seau.</div>'
        . '<div><strong>&#128260; Routeur :</strong> red&eacute;marrer la box / le switch si le c&acirc;ble est correct.</div>'
        . '<div><strong>&#128222; Si le probl&egrave;me persiste :</strong> pr&eacute;venir le service informatique.</div>'
        . '</div>';
    $checklistText = "A verifier :\n"
        . " - Alimentation : verifier le cable d'alimentation et la prise ;\n"
        . " - Reseau : verifier le cable Ethernet (RJ45) et le voyant reseau ;\n"
        . " - Routeur : redemarrer la box / le switch si le cable est correct ;\n"
        . " - Si le probleme persiste : prevenir le service informatique.\n\n";

    $content = '<p style="margin:0 0 18px;">Bonjour ' . pointeuse_mail_e($greeting) . ',</p>'
        . '<p style="margin:0 0 18px;">La pointeuse <strong>' . pointeuse_mail_e($name) . '</strong> est <strong>toujours hors ligne</strong> apr&egrave;s notre dernier contr&ocirc;le.</p>'
        . ($forAdmin ? pointeuse_mail_info_table($dev, $cfg) : pointeuse_mail_line('Pointeuse', $name) . pointeuse_mail_line('Heure', pointeuse_mail_date($cfg)))
        . $checklistHtml
        . ($forAdmin && $detailClean !== '' ? pointeuse_mail_line('Détail technique', $detailClean, '#b91c1c') : '');
    $html = pointeuse_mail_shell('Pointeuse Toujours Hors Ligne', '&#128680;', $accent, $content, $cfg);

    $text = "Pointeuse Toujours Hors Ligne\n\n"
        . "Bonjour {$greeting},\n\n"
        . "La pointeuse {$name} est toujours hors ligne apres notre dernier controle.\n\n"
        . "Pointeuse: {$name}\n\n"
        . ($forAdmin
            ? "Adresse IP: " . (string)($dev['ip'] ?? '') . ':' . (string)($dev['port'] ?? 4370) . "\n\n"
            : '')
        . "Heure: " . pointeuse_mail_date($cfg) . "\n\n"
        . $checklistText
        . ($forAdmin && $detailClean !== '' ? "Detail technique: {$detailClean}\n\n" : '')
        . ($cfg['smtp']['from_name'] ?? 'Monitoring Compteurs/Pointeuses') . ' - ' . pointeuse_mail_date($cfg);
    return ['subject'=>$subject, 'html'=>$html, 'text'=>$text];
}

function monitor_mail_batch(string $kind, array $items, array $cfg, ?string $date = null, string $label = 'POINTEUSE', int $defaultPort = 4370): array {
    $date = $date ?: date('Y-m-d H:i:s');
    $isRecovery = $kind === 'recovery';
    $isSummary = $kind === 'summary';
    $accent = $isRecovery ? '#0b7a3b' : ($isSummary ? '#1d4ed8' : '#c00000');
    $icon = $isRecovery ? '&#9989;' : ($isSummary ? '&#128202;' : '&#128680;');
    $low = strtolower($label);
    $plural = $low . 's';
    $title = $isRecovery ? ucfirst($plural) . ' En Ligne' : ($isSummary ? 'Etat Horaire - ' . ucfirst($plural) : ucfirst($plural) . ' Hors Ligne');
    $subject = $isRecovery
        ? '[RETOUR] ' . ucfirst($low) . '(s) de nouveau en ligne - ' . count($items) . ' device(s)'
        : ($isSummary ? '[' . strtoupper($label) . '-HORAIRE] Etat horaire' : '[ALERTE] ' . ucfirst($low) . '(s) hors ligne - ' . count($items) . ' device(s)');

    $lines = '';
    $textLines = '';
    foreach ($items as $it) {
        $ok = !empty($it['ok']) || ($it['status'] ?? '') === 'ok';
        $name = (string)($it['name'] ?? $it['id'] ?? '');
        $addr = (string)($it['ip'] ?? '') . ':' . (string)($it['port'] ?? $defaultPort);
        $err = trim((string)($it['error'] ?? ''));
        $lines .= '<div style="margin:0 0 16px;font-size:15px;line-height:1.5;">'
            . '<strong>' . ($ok ? '&#9989;' : '&#128680;') . ' ' . pointeuse_mail_e($name) . '</strong><br>'
            . '<span style="color:#6b7280;font-size:13px;">' . pointeuse_mail_e($addr) . ($err !== '' ? ' &middot; ' . pointeuse_mail_e($err) : '') . '</span>'
            . '</div>';
        $textLines .= ($ok ? 'OK' : 'KO') . ' | ' . $name . ' | ' . $addr . ($err !== '' ? ' | ' . $err : '') . "\n\n";
    }
    $greeting = pointeuse_mail_admin_name($cfg);
    $intro = $isRecovery ? "Les {$plural} suivantes sont de nouveau joignables." : ($isSummary ? "Resultat du controle horaire des {$plural}." : "Les {$plural} suivantes sont hors ligne / injoignables.");
    $content = '<p style="margin:0 0 18px;">Bonjour ' . pointeuse_mail_e($greeting) . ',</p>'
        . '<p style="margin:0 0 18px;color:' . $accent . ';"><strong>' . pointeuse_mail_e($intro) . '</strong></p>'
        . $lines
        . (!$isRecovery && !$isSummary ? '<div style="margin:18px 0;padding:12px 14px;background:#fef2f2;border:1px solid #fecaca;border-left:4px solid #dc2626;border-radius:4px;font-size:14px;color:#7f1d1d;">'
            . '&#128293; Verifier l&rsquo;alimentation &nbsp;|&nbsp; &#128246; Verifier le c&acirc;ble Ethernet (RJ45).</div>' : '');
    $html = pointeuse_mail_shell($title, $icon, $accent, $content, $cfg, $date);

    $text = $title . "\n\n"
        . "Bonjour {$greeting},\n\n"
        . $intro . "\n\n"
        . $textLines
        . ($cfg['smtp']['from_name'] ?? 'Monitoring Compteurs/Pointeuses') . ' - ' . pointeuse_mail_date($cfg, $date);
    return ['subject'=>$subject, 'html'=>$html, 'text'=>$text];
}

function pointeuse_mail_batch(string $kind, array $items, array $cfg, ?string $date = null): array {
    return monitor_mail_batch($kind, $items, $cfg, $date, 'POINTEUSE', 4370);
}
