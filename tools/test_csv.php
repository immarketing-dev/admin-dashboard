<?php
/**
 * Test fuer die Entschaerfung der CSV-Exporte (includes/csv.php).
 * Aufruf: php tools/test_csv.php
 *
 * Die Gratwanderung: alles, was ein Tabellenprogramm als Formel liest,
 * bekommt einen Apostroph - aber ein negativer Betrag ist keine Formel und
 * muss eine Zahl bleiben, sonst rechnet die Buchhaltung mit Text.
 */
require_once __DIR__ . '/../includes/csv.php';

$checks = [];

foreach ([
    '=HYPERLINK("https://x";"Rechnung")' => 'Gleichheitszeichen',
    '+49 30 123'                         => 'Pluszeichen',
    '-2+3'                               => 'Minus mit Rechnung',
    '@SUM(A1:A9)'                        => 'At-Zeichen',
    "\t=1+1"                             => 'Tabulator',
    "\r=1+1"                             => 'Wagenruecklauf',
] as $wert => $was) {
    $checks["entschaerft: $was"] = csv_zelle($wert) === "'" . $wert;
}

foreach ([
    '-12,50'        => 'negativer Betrag mit Komma',
    '-12.50'        => 'negativer Betrag mit Punkt',
    '-7'            => 'negative ganze Zahl',
    '1234,56'       => 'positiver Betrag',
    'Hofmann GmbH'  => 'gewoehnlicher Text',
    'E-Mail an A=B' => 'Gleichheitszeichen mitten im Text',
    ''              => 'leere Zelle',
] as $wert => $was) {
    $checks["unveraendert: $was"] = csv_zelle($wert) === $wert;
}

$checks['Nicht-Text bleibt, wie er ist'] = csv_zelle(42) === 42 && csv_zelle(null) === null;
$checks['ganze Zeile']                   = csv_zeile(['=1', 'a', '-3,5']) === ["'=1", 'a', '-3,5'];

// Und in den drei Exporten tatsaechlich verwendet.
$wurzel = dirname(__DIR__);
foreach (['finances.php', 'reports.php', 'includes/receipts.php'] as $datei) {
    $code = (string) file_get_contents($wurzel . '/' . $datei);
    $roh  = preg_match_all('/fputcsv\(\s*\$\w+\s*,\s*\[/', $code);
    $checks["$datei: Datenzeilen gehen durch csv_zeile()"] = strpos($code, 'csv_zeile([') !== false;
    // Nur die Kopfzeile darf ohne csv_zeile() geschrieben werden.
    $checks["$datei: hoechstens die Kopfzeile roh"] = $roh <= 1;
}

$fehler = 0;
foreach ($checks as $name => $ok) {
    if (!$ok) {
        echo "FEHLER: $name\n";
        $fehler++;
    }
}
if ($fehler) {
    echo "\nFEHLGESCHLAGEN: $fehler von " . count($checks) . " Pruefungen.\n";
    exit(1);
}
echo 'OK: alle ' . count($checks) . " Pruefungen bestanden.\n";
