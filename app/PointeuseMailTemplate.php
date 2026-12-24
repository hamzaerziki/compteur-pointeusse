<?php
// app/PointeuseMailTemplate.php
// Designed HTML + plain-text templates for pointeuse alert emails.

function pointeuse_mail_e($v): string {
    return htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function pointeuse_mail_shell(string $icon, string $heading, string $accent, string $softBg, string $border, string $contentHtml, array $cfg): string {
    $brand = pointeuse_mail_e($cfg['smtp']['from_name'] ?? 'Monitoring Compteurs / Pointeuses');
    $date = date('d/m/Y H:i:s');
    return '<!DOCTYPE html><html lang="fr"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>' . pointeuse_mail_e($heading) . '</title></head>'
        . '<body style="margin:0;padding:0;background:#eef2f7;font-family:Segoe UI,Arial,Helvetica,sans-serif;color:#1e293b;">'
        . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#eef2f7;padding:28px 12px;">'
        . '<tr><td align="center">'
        . '<table role="presentation" width="620" cellpadding="0" cellspacing="0" style="width:100%;max-width:620px;background:#ffffff;border-radius:14px;overflow:hidden;box-shadow:0 8px 28px rgba(15,23,42,.10);">'
        . '<tr><td style="background:#0f172a;padding:20px 28px;border-bottom:4px solid ' . $accent . ';">'
        . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr>'
        . '<td style="color:#f8fafc;font-size:16px;font-weight:700;letter-spacing:.2px;">&#128202; ' . $brand . '</td>'
        . '<td align="right" style="color:#94a3b8;font-size:12px;">' . $date . '</td>'
        . '</tr></table></td></tr>'
        . '<tr><td style="padding:28px 28px 10px;">'
        . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:' . $softBg . ';border:1px solid ' . $border . ';border-left:6px solid ' . $accent . ';border-radius:10px;">'
        . '<tr><td style="padding:20px 22px;">'
        . '<div style="font-size:28px;line-height:1;margin-bottom:10px;">' . $icon . '</div>'
        . '<div style="color:' . $accent . ';font-size:20px;font-weight:800;letter-spacing:.2px;">' . pointeuse_mail_e($heading) . '</div>'
        . '</td></tr></table></td></tr>'
        . '<tr><td style="padding:10px 28px 26px;font-size:15px;line-height:1.65;color:#334155;">' . $contentHtml . '</td></tr>'
        . '<tr><td style="background:#f8fafc;border-top:1px solid #e2e8f0;padding:16px 28px;color:#64748b;font-size:12px;line-height:1.5;">'
        . 'Message automatique du syst&egrave;me de supervision &middot; ' . $brand . '<br>'
        . 'En cas de question, r&eacute;pondez &agrave; cet e-mail ou contactez l&rsquo;&eacute;quipe informatique.'
        . '</td></tr>'
        . '</table></td></tr></table></body></html>';
}

function pointeuse_mail_info_table(array $dev, array $cfg): string {
    $ip = pointeuse_mail_e($dev['ip'] ?? '');
    $port = pointeuse_mail_e($dev['port'] ?? 4370);
    $machine = pointeuse_mail_e($dev['machineNo'] ?? '');
    $name = pointeuse_mail_e($dev['name'] ?? '');
    $rows = [
        ['Pointeuse', $name],
        ['Adresse', $ip . ':' . $port],
        ['N&deg; machine', $machine !== '' ? $machine : '—'],
        ['Heure du serveur', date('d/m/Y H:i:s')],
        ['Boutique / destinataire', pointeuse_mail_e($cfg['alerts']['admin_email'] ?? 'h.erziki@safari.ma')],
    ];
    $out = '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin-top:22px;border:1px solid #e2e8f0;border-radius:10px;overflow:hidden;font-size:13px;">';
    foreach ($rows as $i => $r) {
        $bg = $i % 2 === 0 ? '#ffffff' : '#f8fafc';
        $out .= '<tr style="background:' . $bg . ';">'
            . '<td style="padding:10px 14px;color:#64748b;font-weight:600;width:42%;border-bottom:1px solid #e2e8f0;">' . $r[0] . '</td>'
            . '<td style="padding:10px 14px;color:#0f172a;font-weight:600;border-bottom:1px solid #e2e8f0;">' . $r[1] . '</td>'
            . '</tr>';
    }
    return $out . '</table>';
}

function pointeuse_mail_offline(array $dev, array $cfg, ?string $detail = null): array {
    $name = (string)($dev['name'] ?? '');
    $ip = (string)($dev['ip'] ?? '');
    $port = (int)($dev['port'] ?? 4370);
    $subject = '[ALERTE] Pointeuse hors ligne - ' . $name . ' (' . $ip . ':' . $port . ')';
    $detailClean = trim((string)($detail ?? ''));

    $detailHtml = $detailClean !== ''
        ? '<div style="margin-top:16px;padding:12px 14px;background:#fff1f2;border:1px solid #fecdd3;border-radius:8px;font-size:13px;color:#9f1239;"><strong>D&eacute;tail technique :</strong> ' . pointeuse_mail_e($detailClean) . '</div>'
        : '';
    $content = '<p style="margin:0 0 14px;">Bonjour,</p>'
        . '<p style="margin:0 0 16px;"><strong style="color:#b91c1c;">Alerte : votre pointeuse ' . pointeuse_mail_e($name) . ' (' . pointeuse_mail_e($ip) . ':' . $port . ') est hors ligne / non connect&eacute;e.</strong></p>'
        . '<p style="margin:0 0 12px;">Merci de v&eacute;rifier rapidement les points suivants :</p>'
        . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#fef2f2;border:1px solid #fecaca;border-radius:10px;">'
        . '<tr><td style="padding:14px 18px;font-size:14px;line-height:1.9;color:#7f1d1d;">'
        . '<div><strong>&#128293; Alimentation :</strong> le c&acirc;ble d&rsquo;alimentation est-il bien branch&eacute; et la pointeuse s&rsquo;allume-t-elle ?</div>'
        . '<div><strong>&#128246; R&eacute;seau :</strong> le c&acirc;ble Ethernet (RJ45) est-il bien connect&eacute; &agrave; la pointeuse et au switch ?</div>'
        . '<div><strong>&#9888;&#65039; Voyant :</strong> v&eacute;rifiez le voyant r&eacute;seau / alimentation sur l&rsquo;appareil.</div>'
        . '</td></tr></table>'
        . $detailHtml
        . '<p style="margin:16px 0 0;color:#475569;font-size:14px;">L&rsquo;&eacute;quipe informatique est &eacute;galement inform&eacute;e et suit cette alerte.</p>'
        . pointeuse_mail_info_table($dev, $cfg);
    $html = pointeuse_mail_shell('&#128680;', 'ALERTE &mdash; POINTEUSE HORS LIGNE', '#dc2626', '#fef2f2', '#fecaca', $content, $cfg);

    $text = "Bonjour,\n\nALERTE : votre pointeuse {$name} ({$ip}:{$port}) est hors ligne / non connectee.\n\n"
        . "Merci de verifier :\n"
        . " - que le cable d'alimentation est branche et que la pointeuse s'allume ;\n"
        . " - que le cable Ethernet (RJ45) est bien connecte a la pointeuse et au switch.\n\n";
    if ($detailClean !== '') $text .= "Detail technique: {$detailClean}\n\n";
    $text .= "L'equipe informatique est egalement informee.\n\n"
        . "Pointeuse: {$name}\nAdresse: {$ip}:{$port}\n"
        . (!empty($dev['machineNo']) ? "N° machine: {$dev['machineNo']}\n" : '')
        . "Date: " . date('Y-m-d H:i:s') . "\n\nCordialement,\n" . ($cfg['smtp']['from_name'] ?? 'Monitoring Compteurs/Pointeuses');
    return ['subject'=>$subject, 'html'=>$html, 'text'=>$text];
}

function pointeuse_mail_recovery(array $dev, array $cfg): array {
    $name = (string)($dev['name'] ?? '');
    $ip = (string)($dev['ip'] ?? '');
    $port = (int)($dev['port'] ?? 4370);
    $subject = '[POINTEUSE EN LIGNE] ' . $name . ' - reconnectee';
    $content = '<p style="margin:0 0 14px;">Bonjour,</p>'
        . '<p style="margin:0 0 16px;"><strong style="color:#047857;">&#9989; Merci ! La pointeuse ' . pointeuse_mail_e($name) . ' (' . pointeuse_mail_e($ip) . ':' . $port . ') fonctionne de nouveau et est connect&eacute;e.</strong></p>'
        . '<p style="margin:0;color:#475569;font-size:14px;">Le contr&ocirc;le automatique a confirm&eacute; que l&rsquo;&eacute;quipement r&eacute;pond de nouveau normalement. Aucune action n&rsquo;est n&eacute;cessaire.</p>'
        . pointeuse_mail_info_table($dev, $cfg);
    $html = pointeuse_mail_shell('&#9989;', 'RETOUR EN LIGNE &mdash; POINTEUSE CONNECTEE', '#059669', '#ecfdf5', '#a7f3d0', $content, $cfg);
    $text = "Bonjour,\n\nMerci ! La pointeuse {$name} ({$ip}:{$port}) fonctionne de nouveau et est connectee.\n\n"
        . "Pointeuse: {$name}\nAdresse: {$ip}:{$port}\nDate: " . date('Y-m-d H:i:s')
        . "\n\nCordialement,\n" . ($cfg['smtp']['from_name'] ?? 'Monitoring Compteurs/Pointeuses');
    return ['subject'=>$subject, 'html'=>$html, 'text'=>$text];
}

function monitor_mail_batch(string $kind, array $items, array $cfg, ?string $date = null, string $label = 'POINTEUSE', int $defaultPort = 4370): array {
    $date = $date ?: date('Y-m-d H:i:s');
    $isRecovery = $kind === 'recovery';
    $isSummary = $kind === 'summary';
    $accent = $isRecovery ? '#059669' : ($isSummary ? '#2563eb' : '#dc2626');
    $softBg = $isRecovery ? '#ecfdf5' : ($isSummary ? '#eff6ff' : '#fef2f2');
    $border = $isRecovery ? '#a7f3d0' : ($isSummary ? '#bfdbfe' : '#fecaca');
    $icon = $isRecovery ? '&#9989;' : ($isSummary ? '&#128202;' : '&#128680;');
    $plural = strtoupper($label) . 'S';
    $heading = $isRecovery ? 'RETOUR EN LIGNE &mdash; ' . $plural : ($isSummary ? 'ETAT HORAIRE &mdash; ' . $plural : 'ALERTE &mdash; ' . $plural . ' HORS LIGNE');
    $subject = $isRecovery
        ? '[RETOUR] ' . ucfirst(strtolower($label)) . '(s) de nouveau en ligne - ' . count($items) . ' device(s)'
        : ($isSummary ? '[' . strtoupper($label) . '-HORAIRE] Etat horaire' : '[ALERTE] ' . ucfirst(strtolower($label)) . '(s) hors ligne - ' . count($items) . ' device(s)');

    $rows = '';
    foreach ($items as $it) {
        $ok = !empty($it['ok']) || ($it['status'] ?? '') === 'ok';
        $badge = $ok ? '<span style="color:#047857;font-weight:700;">&#9989; OK</span>' : '<span style="color:#b91c1c;font-weight:700;">&#128680; KO</span>';
        $err = !empty($it['error']) ? '<div style="color:#9f1239;font-size:12px;margin-top:4px;">' . pointeuse_mail_e($it['error']) . '</div>' : '';
        $rows .= '<tr><td style="padding:12px 14px;border-bottom:1px solid #e2e8f0;">'
            . '<div style="font-weight:700;color:#0f172a;">' . $badge . ' &nbsp;' . pointeuse_mail_e($it['name'] ?? $it['id'] ?? '') . '</div>'
            . '<div style="font-size:12px;color:#64748b;margin-top:3px;">' . pointeuse_mail_e($it['ip'] ?? '') . ':' . pointeuse_mail_e($it['port'] ?? $defaultPort) . '</div>'
            . $err . '</td></tr>';
    }
    $low = strtolower($label);
    $content = '<p style="margin:0 0 14px;">Bonjour,</p>'
        . '<p style="margin:0 0 16px;">' . ($isRecovery ? 'Les ' . $low . 's suivantes sont de nouveau joignables :' : ($isSummary ? 'R&eacute;sultat du contr&ocirc;le horaire :' : 'Les ' . $low . 's suivantes sont hors ligne / injoignables :')) . '</p>'
        . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border:1px solid #e2e8f0;border-radius:10px;overflow:hidden;">' . $rows . '</table>'
        . '<p style="margin:16px 0 0;color:#64748b;font-size:13px;">Date : ' . pointeuse_mail_e($date) . ' &middot; Contr&ocirc;le automatique TCP (port ' . $defaultPort . ').</p>';
    $html = pointeuse_mail_shell($icon, $heading, $accent, $softBg, $border, $content, $cfg);

    $text = $isRecovery ? "Les {$low}s suivantes sont de nouveau joignables:\n\n"
        : ($isSummary ? "Verification horaire des {$low}s.\n\n" : "Des {$low}s sont hors ligne / injoignables.\n\n");
    foreach ($items as $it) {
        $text .= '- ' . ($it['name'] ?? $it['id'] ?? '') . ' | ' . ($it['ip'] ?? '') . ':' . ($it['port'] ?? $defaultPort)
            . (!empty($it['error']) ? ' | ' . $it['error'] : '') . "\n";
    }
    $text .= "\nDate: {$date}\n\nCordialement,\n" . ($cfg['smtp']['from_name'] ?? 'Monitoring Compteurs/Pointeuses');
    return ['subject'=>$subject, 'html'=>$html, 'text'=>$text];
}

function pointeuse_mail_batch(string $kind, array $items, array $cfg, ?string $date = null): array {
    return monitor_mail_batch($kind, $items, $cfg, $date, 'POINTEUSE', 4370);
}
