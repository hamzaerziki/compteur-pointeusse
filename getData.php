<?php
require_once __DIR__ . "/function.php";

const COLOR_RED = "\033[31m";
const COLOR_GREEN = "\033[32m";
const COLOR_RESET = "\033[0m";

function printStatus($ok, $message) {
    $color = $ok ? COLOR_GREEN : COLOR_RED;
    $label = $ok ? "OK" : "KO";
    print($color . "[" . $label . "] " . $message . COLOR_RESET . "\n");
}

function generateRandomId() {
    $minId = 1;
    $maxId = 9999;
    return rand($minId, $maxId);
}

function insert($Boutiques) {
    $Date = date('Y-m-d H:i:s', strtotime('midnight'));
    $startTime = "2026-12-6%2000:00:00:00";
    $end_time = "2026-12-14%2000:00:00";
    $totalData = [];
    $koList = [];

    // Output directory (created up-front so the per-request debug dump can use it)
    $timestamp = date('Ymd_His');
    $baseDirectory = "C:/Users/Public/Desktop/COMPTEUR";
    $newDirectoryPath = "$baseDirectory/$timestamp";

    if (!file_exists($newDirectoryPath)) {
        mkdir($newDirectoryPath, 0777, true);
    }

    foreach ($Boutiques as $boutiqueCode => $boutiqueData) {
        $ipAddresses = is_array($boutiqueData['ip']) ? $boutiqueData['ip'] : [$boutiqueData['ip']];
        $boutiqueName = $boutiqueData['nom_boutique'];

        foreach ($ipAddresses as $ip) {
            $fetchedData = datafetch($startTime, $end_time, $ip, "Hour");
            $formattedData = $fetchedData !== false ? checkAndFormatData($boutiqueCode, $fetchedData) : false;

            if ($formattedData !== false) {
                foreach ($formattedData['info'] as $entry) {
                    $hour = $entry['start_time'];

                    if (isset($totalData[$boutiqueCode][$hour])) {
                        $totalData[$boutiqueCode][$hour]['EnteredSubtotal'] += $entry['EnteredSubtotal'];
                        $totalData[$boutiqueCode][$hour]['ExitedSubtotal'] += $entry['ExitedSubtotal'];
                    } else {
                        $totalData[$boutiqueCode][$hour] = [
                            'EnteredSubtotal' => $entry['EnteredSubtotal'],
                            'ExitedSubtotal' => $entry['ExitedSubtotal'],
                            'BoutiqueName' => $boutiqueName
                        ];
                    }
                }

                $entryCount = count($formattedData['info']);
                printStatus(true, $boutiqueCode . " (" . $boutiqueName . ") - " . $ip . " - found=" . $formattedData['found'] . ", " . $entryCount . " entrée(s) parsée(s)");

                // If the device reports records ("found" > 0) but none were
                // successfully parsed into entries, the raw response format
                // likely doesn't match the parser's assumptions. Dump it so
                // it can be inspected instead of silently losing the data.
                if ($formattedData['found'] > 0 && $entryCount === 0) {
                    if (!isset($debugDirectoryPath)) {
                        $debugDirectoryPath = "$newDirectoryPath/debug";
                        if (!file_exists($debugDirectoryPath)) {
                            mkdir($debugDirectoryPath, 0777, true);
                        }
                    }
                    $safeIp = str_replace([':', '.'], '_', $ip);
                    file_put_contents("$debugDirectoryPath/{$boutiqueCode}_{$safeIp}.txt", $fetchedData);
                }
            } else {
                printStatus(false, $boutiqueCode . " (" . $boutiqueName . ") - " . $ip);

                $koList[] = [
                    'boutiqueCode' => $boutiqueCode,
                    'boutiqueName' => $boutiqueName,
                    'ip' => $ip,
                    'startTime' => urldecode($startTime),
                    'endTime' => urldecode($end_time),
                ];
            }
        }
    }

    // Generate the output file
    $textFilePath = "$newDirectoryPath/compteurs.txt";
    $textContent = "";

    // Count the number of boutiques
    $boutiquesCount = count($totalData);
    print("Nombre de boutiques : " . $boutiquesCount . "\n");

    // Generate the file content
    foreach ($totalData as $boutiqueCode => $hours) {
        $boutiqueName = $hours[array_key_first($hours)]['BoutiqueName'] ?? $boutiqueCode;
        
        foreach ($hours as $hour => $subtotals) {
            if ($hour === 'BoutiqueName') continue;
            
            $hourValue = date('H', strtotime($hour));
            $dateValue = date('d/m/Y', strtotime($hour));
            
            $row = "CPBC1_\t" . $boutiqueCode . "\t" . $dateValue . "\t" . $hourValue . "\t" . 
                   $subtotals['EnteredSubtotal'] . "\t" . $subtotals['ExitedSubtotal'] . "\n";
            $textContent .= $row;
        }
    }

    // Write the file
    file_put_contents($textFilePath, $textContent);
    echo "Fichier généré avec succès à l'emplacement : " . $textFilePath . "\n";

    // Generate the KO file
    $koFilePath = "$newDirectoryPath/compteurs_KO.txt";
    $koContent = "BoutiqueCode\tBoutiqueName\tIP\tStartTime\tEndTime\n";

    foreach ($koList as $ko) {
        $koContent .= $ko['boutiqueCode'] . "\t" . $ko['boutiqueName'] . "\t" . $ko['ip'] . "\t" .
                      $ko['startTime'] . "\t" . $ko['endTime'] . "\n";
    }

    file_put_contents($koFilePath, $koContent);
    printStatus(count($koList) === 0, count($koList) . " compteur(s) KO. Détails : " . $koFilePath);
}


insert($Compteurs);