<?php
/**
 * Test fuer den Upload in Stuecken im Kundenportal.
 * Aufruf: php tools/test_portal_upload.php
 *
 * Geprueft wird portal_chunk_annehmen() ohne Webserver: die "Stuecke"
 * sind gewoehnliche Dateien, so wie PHP sie nach einem Upload in tmp/
 * ablegen wuerde.
 */

// setting() kommt sonst aus config.php (braucht eine Datenbank).
$GLOBALS['test_settings'] = [];
function setting(string $key, string $default = ''): string
{
    return $GLOBALS['test_settings'][$key] ?? $default;
}

require_once __DIR__ . '/../includes/portal_upload.php';

$checks = [];
$dir = sys_get_temp_dir() . '/portal_upl_' . getmypid() . '/';
@mkdir($dir, 0755, true);

/** Legt ein "hochgeladenes" Stueck an und liefert den $_FILES-Eintrag. */
function stueck(string $dir, string $bytes): array
{
    $p = tempnam($dir, 'chk');
    file_put_contents($p, $bytes);
    return ['tmp_name' => $p, 'size' => strlen($bytes), 'error' => UPLOAD_ERR_OK];
}

// Ein echtes PNG, damit fileinfo etwas erkennt, danach aufgefuellt.
$png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==');
$inhalt = $png . str_repeat("\0", 3000);
$teile  = str_split($inhalt, 1024);
$id     = str_repeat('ab', 16);
$max    = 1024 * 1024;

// Ohne fileinfo weist validate_upload() jede Datei ab (absichtlich) -
// dann laufen die Pruefungen, die eine fertige Datei brauchen, nicht.
$probe = $dir . 'probe.png';
file_put_contents($probe, $png);
$hat_fileinfo = detect_mime_type($probe) !== null;
@unlink($probe);

// --- Normaler Ablauf ----------------------------------------------------
if ($hat_fileinfo) {
$offset = 0; $status = [];
foreach ($teile as $t) {
    $erg = portal_chunk_annehmen(
        ['upload_id' => $id, 'offset' => $offset, 'file_size' => strlen($inhalt), 'file_name' => 'bild.png'],
        stueck($dir, $t), 7, $dir, $max);
    $status[] = $erg['status'];
    $offset  += strlen($t);
}
$checks['Zwischenstuecke antworten NEXT'] = array_slice($status, 0, -1) === array_fill(0, count($teile) - 1, 'NEXT');
$checks['letztes Stueck antwortet DONE']  = end($status) === 'DONE';
$checks['fertige Datei ist vollstaendig'] = isset($erg['path']) && file_get_contents($erg['path']) === $inhalt;
$checks['Originalname wird zurueckgegeben'] = ($erg['name'] ?? '') === 'bild.png';
$checks['keine Teildatei bleibt liegen'] = glob(portal_partial_dir($dir) . '*.part') === [];
} else {
    echo "HINWEIS  fileinfo ist hier nicht geladen - der Abschluss einer Datei wird nicht geprueft.\n";
}

// --- Grenzen und Fehler ---------------------------------------------------
$basis = ['upload_id' => $id, 'offset' => 0, 'file_name' => 'bild.png'];
$checks['zu grosse Datei wird abgewiesen'] = portal_chunk_annehmen(
    ['file_size' => $max + 1] + $basis, stueck($dir, 'x'), 7, $dir, $max)['status'] === 'ERR_SIZE';
$checks['ungueltige upload_id wird abgewiesen'] = portal_chunk_annehmen(
    ['upload_id' => '../../etc', 'offset' => 0, 'file_size' => 10, 'file_name' => 'a.png'], stueck($dir, 'x'), 7, $dir, $max)['status'] === 'ERR_INPUT';
$checks['gesperrte Endung schon beim ersten Stueck'] = portal_chunk_annehmen(
    ['upload_id' => $id, 'offset' => 0, 'file_size' => 10, 'file_name' => 'shell.php'], stueck($dir, 'x'), 7, $dir, $max)['status'] === 'ERR_TYPE';
$checks['Luecke im Ablauf wird erkannt'] = portal_chunk_annehmen(
    ['file_size' => 5000, 'offset' => 2048] + $basis, stueck($dir, 'xxxx'), 7, $dir, $max)['status'] === 'ERR_OFFSET';
$checks['Stueck ueber das Dateiende hinaus'] = portal_chunk_annehmen(
    ['file_size' => 2] + $basis, stueck($dir, 'xxxx'), 7, $dir, $max)['status'] === 'ERR_CHUNK';

// Inhalt passt nicht zur Endung: erst die fertige Datei verraet es.
$falsch = portal_chunk_annehmen(
    ['upload_id' => str_repeat('cd', 16), 'offset' => 0, 'file_size' => 11, 'file_name' => 'bild.png'],
    stueck($dir, 'kein Bild!!'), 7, $dir, $max);
$checks['falscher Inhalt wird am Ende abgewiesen'] = $falsch['status'] === 'ERR_TYPE';
$checks['abgewiesene Teildatei wird entfernt'] = glob(portal_partial_dir($dir) . '*.part') === [];

// Zwei Kunden mit derselben upload_id kommen sich nicht in die Quere.
portal_chunk_annehmen(['file_size' => 2048] + $basis, stueck($dir, str_repeat('a', 1024)), 1, $dir, $max);
$fremd = portal_chunk_annehmen(['file_size' => 2048, 'offset' => 1024] + $basis, stueck($dir, str_repeat('b', 1024)), 2, $dir, $max);
$checks['Teildateien sind je Kunde getrennt'] = $fremd['status'] === 'ERR_OFFSET';

// --- Aufraeumen alter Teildateien ----------------------------------------
$alt = portal_partial_dir($dir) . '9_' . str_repeat('ef', 16) . '.part';
file_put_contents($alt, 'x');
touch($alt, time() - PORTAL_PARTIAL_MAX_ALTER - 10);
portal_partial_aufraeumen(portal_partial_dir($dir));
$checks['alte Teildateien werden entfernt'] = !file_exists($alt);

// --- Einstellung und Stueckgroesse ----------------------------------------
$checks['Vorgabe ist 1,5 GB'] = portal_upload_max_mb() === 1536;
$GLOBALS['test_settings']['portal_upload_max_mb'] = '500';
$checks['Einstellung wird gelesen'] = portal_upload_max_bytes() === 500 * 1024 * 1024;
$checks['Obergrenze wird eingehalten'] = portal_upload_mb_normalisieren('999999') === PORTAL_UPLOAD_MB_MAX;
$checks['Unsinn faellt auf die Vorgabe'] = portal_upload_mb_normalisieren('abc') === PORTAL_UPLOAD_MB_STANDARD;
$checks['lesbare Groesse in GB'] = portal_groesse_lesbar(1536) === '1,5 GB' && portal_groesse_lesbar(2048) === '2 GB';
$checks['lesbare Groesse in MB'] = portal_groesse_lesbar(100) === '100 MB';
$checks['ini_bytes versteht M und G'] = ini_bytes('64M') === 64 * 1048576 && ini_bytes('1G') === 1073741824;
$checks['Stueck bleibt unter upload_max_filesize'] = portal_chunk_bytes(2 * 1048576, 8 * 1048576) === 2 * 1048576;
$checks['Stueck bleibt unter post_max_size'] = portal_chunk_bytes(64 * 1048576, 4 * 1048576) < 4 * 1048576;
$checks['Stueck hoechstens 8 MB'] = portal_chunk_bytes(0, 0) === PORTAL_CHUNK_WUNSCH;

// --- Aufraeumen -------------------------------------------------------------
$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
foreach ($it as $f) { $f->isDir() ? @rmdir($f->getPathname()) : @unlink($f->getPathname()); }
@rmdir($dir);

$fail = 0;
foreach ($checks as $name => $ok) {
    echo ($ok ? 'PASS' : 'FAIL') . "  $name\n";
    if (!$ok) $fail = 1;
}
echo $fail === 0
    ? 'OK: ' . count($checks) . " Pruefungen bestanden.\n"
    : "FEHLGESCHLAGEN.\n";
exit($fail);
