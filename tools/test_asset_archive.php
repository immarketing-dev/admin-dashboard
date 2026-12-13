<?php
/**
 * Test fuer den gesammelten Download der Projektdateien.
 * Aufruf: php tools/test_asset_archive.php
 *
 * Die heiklen Stellen:
 *   - Die Kennungen kommen aus der Adresszeile. Eine Datei aus einem
 *     fremden Projekt darf nicht ins Archiv, nur weil ihre Kennung in
 *     der Liste steht.
 *   - Die Dateinamen kommen vom Kunden. Ein Schraegstrich oder ".." im
 *     Namen wuerde beim Entpacken ein Verzeichnis anlegen - schlimmstenfalls
 *     eines ausserhalb des Zielordners.
 *   - Gleichnamige Uploads duerfen sich im Archiv nicht ueberschreiben.
 *
 * Das Archiv selbst wird nur geprueft, wenn die Erweiterung zip da ist;
 * sonst muss projektdateien_archiv() sauber null liefern.
 */

require_once __DIR__ . '/lib_sqlite_mirror.php';
require_once __DIR__ . '/../includes/asset_archive.php';

$wurzel = dirname(__DIR__);
$pdo = new SqliteSpiegelPDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$pdo->exec('PRAGMA foreign_keys = ON');
foreach (nach_sqlite(file_get_contents($wurzel . '/install/schema.sql')) as $anweisung) {
    $pdo->exec($anweisung);
}

$checks = [];

// =====================================================================
// Kennungen aus der Anfrage
// =====================================================================
$checks['ids: Komma-Liste']           = projektdateien_ids_lesen('3,7,12') === [3, 7, 12];
$checks['ids: Array']                 = projektdateien_ids_lesen(['3', '7']) === [3, 7];
$checks['ids: Unsinn faellt weg']     = projektdateien_ids_lesen('3,abc,-1,0,1e3,7 ,') === [3, 7];
$checks['ids: doppelte einmal']       = projektdateien_ids_lesen('5,5,5') === [5];
$checks['ids: leer = alle']           = projektdateien_ids_lesen('') === [];
$checks['ids: kein Array im Array']   = projektdateien_ids_lesen([['1'], '2']) === [2];
$checks['ids: Obergrenze']            = count(projektdateien_ids_lesen(implode(',', range(1, 900)))) === PROJEKTDATEIEN_MAX;

// =====================================================================
// Auswahl bleibt im Projekt
// =====================================================================
$pdo->exec("INSERT INTO tasks (title, status) VALUES ('Eins', 'Offen')");
$eins = (int) $pdo->lastInsertId();
$pdo->exec("INSERT INTO tasks (title, status) VALUES ('Zwei', 'Offen')");
$zwei = (int) $pdo->lastInsertId();

$neu = function (int $task, string $name, string $pfad) use ($pdo): int {
    $pdo->prepare("INSERT INTO client_assets (task_id, file_name, file_path, uploaded_by) VALUES (?, ?, ?, 'client')")
        ->execute([$task, $name, $pfad]);
    return (int) $pdo->lastInsertId();
};
$a1 = $neu($eins, 'logo.png',  'uploads/client_assets/t_logo.png');
$a2 = $neu($eins, 'Logo.PNG',  'uploads/client_assets/t_logo2.png');
$a3 = $neu($eins, 'text.txt',  'uploads/client_assets/t_text.txt');
$b1 = $neu($zwei, 'fremd.pdf', 'uploads/client_assets/t_fremd.pdf');

$ids_von = fn(array $zeilen) => array_map('intval', array_column($zeilen, 'id'));

$alle = projektdateien_auswahl($pdo, $eins);
$checks['auswahl: alle eines Projekts']   = count($alle) === 3;
$checks['auswahl: nichts Fremdes']        = !in_array($b1, $ids_von($alle), true);

$teil = projektdateien_auswahl($pdo, $eins, [$a1, $b1]);
$checks['auswahl: fremde Kennung faellt weg'] = $ids_von($teil) === [$a1];

$checks['auswahl: Projekt 0 liefert nichts']  = projektdateien_auswahl($pdo, 0) === [];
$checks['auswahl: unbekanntes Projekt']       = projektdateien_auswahl($pdo, 9999) === [];

// =====================================================================
// Namen im Archiv
// =====================================================================
$checks['name: Schraegstrich']        = projektdateien_name_bereinigen('../../etc/passwd') === '_.._etc_passwd'
                                        || strpos(projektdateien_name_bereinigen('../../etc/passwd'), '/') === false;
$checks['name: kein / und kein \\']   = strpbrk(projektdateien_name_bereinigen('a/b\\c.txt'), '/\\') === false;
$checks['name: kein ".."']            = strpos(projektdateien_name_bereinigen('../../x.png'), '..') === false;
$checks['name: Steuerzeichen']        = projektdateien_name_bereinigen("a\x00b\nc.pdf") === 'a_b_c.pdf';
$checks['name: Windows-Zeichen']      = projektdateien_name_bereinigen('a:b*c?.pdf') === 'a_b_c_.pdf';
$checks['name: Umlaute bleiben']      = projektdateien_name_bereinigen('Übersicht März.pdf') === 'Übersicht März.pdf';
$checks['name: leer wird "Datei"']    = projektdateien_name_bereinigen(' . ') === 'Datei';

$namen = projektdateien_archivnamen([
    ['id' => 1, 'file_name' => 'logo.png'],
    ['id' => 2, 'file_name' => 'Logo.png'],
    ['id' => 3, 'file_name' => 'logo.png'],
    ['id' => 4, 'file_name' => 'README'],
    ['id' => 5, 'file_name' => 'README'],
]);
$checks['eindeutig: erster unveraendert']       = $namen[1] === 'logo.png';
$checks['eindeutig: Gross/klein zaehlt gleich'] = $namen[2] === 'Logo (2).png';
$checks['eindeutig: dritter']                   = $namen[3] === 'logo (3).png';
$checks['eindeutig: ohne Endung']               = $namen[5] === 'README (2)';
$checks['eindeutig: alle verschieden']          = count(array_unique(array_map('mb_strtolower', $namen))) === 5;

$checks['archivname: Titel bereinigt'] = (bool) preg_match('/^Projektdateien_Relaunch_Hofmann_\d{4}-\d{2}-\d{2}\.zip$/',
                                         projektdateien_archiv_dateiname('Relaunch <Hofmann>'));
$checks['archivname: ohne Titel']      = (bool) preg_match('/^Projektdateien_\d{4}-\d{2}-\d{2}\.zip$/',
                                         projektdateien_archiv_dateiname('***'));

// =====================================================================
// Das Archiv
// =====================================================================
// Eine eigene Wurzel im Temp-Verzeichnis: das Repository bleibt sauber.
$test_wurzel = sys_get_temp_dir() . '/asset_archive_' . bin2hex(random_bytes(4));
mkdir($test_wurzel . '/uploads/client_assets', 0777, true);
file_put_contents($test_wurzel . '/uploads/client_assets/t_logo.png', 'PNG1');
file_put_contents($test_wurzel . '/uploads/client_assets/t_logo2.png', 'PNG2');
file_put_contents($test_wurzel . '/geheim.txt', 'GEHEIM');
// t_text.txt fehlt absichtlich.

$dateien = projektdateien_auswahl($pdo, $eins);
$dateien[] = ['id' => 99, 'file_name' => 'ausbruch.txt', 'file_path' => 'uploads/../geheim.txt', 'uploaded_by' => 'client'];

$vermisst = [];
$archiv = projektdateien_archiv($dateien, $test_wurzel, $vermisst);

if (!projektdateien_zip_moeglich()) {
    $checks['ohne zip: null statt Fehler'] = $archiv === null;
    echo "HINWEIS: Erweiterung zip fehlt - Archivinhalt nicht geprueft.\n";
} else {
    $checks['archiv: erzeugt'] = is_string($archiv) && is_file($archiv);
    $zip = new ZipArchive();
    $zip->open($archiv);
    $inhalt = [];
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $inhalt[$zip->getNameIndex($i)] = $zip->getFromIndex($i);
    }
    $zip->close();
    @unlink($archiv);

    // Neueste zuerst wie auf der Seite: der spaeter hochgeladene
    // "Logo.PNG" behaelt seinen Namen, der aeltere bekommt " (2)".
    $checks['archiv: beide Logos, verschieden benannt'] = ($inhalt['Logo.PNG'] ?? null) === 'PNG2'
                                                       && ($inhalt['logo (2).png'] ?? null) === 'PNG1';
    $checks['archiv: nichts von ausserhalb uploads/']   = !in_array('GEHEIM', $inhalt, true);
    $checks['archiv: genau zwei Dateien']               = count($inhalt) === 2;
    $checks['archiv: fehlende gemeldet']                = in_array('text.txt', $vermisst, true);
    $checks['archiv: Ausbruch gemeldet']                = in_array('ausbruch.txt', $vermisst, true);

    $leer = [];
    $checks['archiv: nur fehlende -> null'] = projektdateien_archiv(
        [['id' => 1, 'file_name' => 'weg.txt', 'file_path' => 'uploads/client_assets/weg.txt']],
        $test_wurzel, $leer) === null;
}
$checks['archiv: leere Liste -> null'] = projektdateien_archiv([], $test_wurzel) === null;

// Aufraeumen
foreach (['uploads/client_assets/t_logo.png', 'uploads/client_assets/t_logo2.png', 'geheim.txt'] as $f) {
    @unlink($test_wurzel . '/' . $f);
}
@rmdir($test_wurzel . '/uploads/client_assets');
@rmdir($test_wurzel . '/uploads');
@rmdir($test_wurzel);

// =====================================================================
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
