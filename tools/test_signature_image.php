<?php
/**
 * Test fuer die Pruefung gezeichneter Unterschriften (includes/signature_image.php).
 * Aufruf: php tools/test_signature_image.php  (mit -d extension=gd auch der GD-Weg)
 *
 * Das Bild kommt vom Unterzeichner, also von aussen. Abgewiesen werden
 * muss alles, was kein sauberes PNG in vernuenftiger Groesse ist - vor
 * allem angehaengte Daten hinter IEND und fremde Chunks, in denen sich
 * etwas verstecken liesse.
 */
require_once __DIR__ . '/lib_test_png.php';
require_once __DIR__ . '/../includes/signature_image.php';

if (!function_exists('t')) {
    function t(string $s, ...$a): string { return $a ? vsprintf($s, $a) : $s; }
}

$gd = function_exists('imagecreatefromstring');
$checks = [];

$png = test_png_signatur();
$ok = signatur_pruefen(test_png_data_url($png));
$checks['gueltige Unterschrift wird angenommen'] = $ok['ok'] === true && $ok['breite'] === 600 && $ok['hoehe'] === 200;
$checks['Ergebnis ist wieder ein PNG'] = isset($ok['png']) && signatur_png_struktur($ok['png']) !== null;

$checks['falscher Typ'] = signatur_pruefen('data:image/svg+xml;base64,' . base64_encode('<svg/>'))['fehler'] === 'format';
$checks['JPEG-Praefix'] = signatur_pruefen('data:image/jpeg;base64,' . base64_encode($png))['fehler'] === 'format';
$checks['kaputtes Base64'] = signatur_pruefen('data:image/png;base64,***')['fehler'] === 'format';
$checks['leere Daten'] = signatur_pruefen('data:image/png;base64,')['fehler'] === 'format';
$checks['zu gross'] = signatur_pruefen('data:image/png;base64,' . str_repeat('A', 500000))['fehler'] === 'gross';

$checks['Daten hinter IEND'] = signatur_pruefen(test_png_data_url($png . '<?php echo 1; ?>'))['fehler'] === 'format';

// Ein fremder Chunk (tEXt) mit gueltiger Pruefsumme vor IEND.
$ohne_iend = substr($png, 0, -12);
$mit_text = $ohne_iend . test_png_chunk('tEXt', "Comment\0<script>") . test_png_chunk('IEND', '');
$checks['fremder Chunk'] = signatur_pruefen(test_png_data_url($mit_text))['fehler'] === 'format';

// Ein Byte im IDAT kippen - Pruefsumme stimmt nicht mehr.
$kaputt = $png;
$kaputt[60] = chr(ord($kaputt[60]) ^ 0xFF);
$checks['falsche Pruefsumme'] = signatur_pruefen(test_png_data_url($kaputt))['fehler'] === 'format';

$checks['zu klein'] = signatur_pruefen(test_png_data_url(test_png_signatur(40, 15)))['fehler'] === 'masse';
$checks['zu breit'] = signatur_pruefen(test_png_data_url(test_png_signatur(1600, 100, 0, true)))['fehler'] === 'masse';

// Zeilensprung: IHDR mit interlace=1 (Pruefsumme passend neu berechnet).
$ihdr = test_png_chunk('IHDR', pack('NNCCCCC', 600, 200, 8, 0, 0, 0, 1));
$inter = substr($png, 0, 8) . $ihdr . substr($png, 8 + 25);
$checks['Zeilensprung wird abgewiesen'] = signatur_pruefen(test_png_data_url($inter))['fehler'] === 'format';

$checks['Fehlertexte vorhanden'] = signatur_fehlertext('leer') !== '' && signatur_fehlertext('unbekannt') !== '';

if ($gd) {
    $checks['GD: leeres Feld wird erkannt'] = signatur_pruefen(test_png_data_url(test_png_signatur(600, 200, 0, true)))['fehler'] === 'leer';
    $checks['GD: neu kodiert ohne Zusatzdaten'] = strpos($ok['png'], 'tEXt') === false;
} else {
    echo "HINWEIS: ohne gd - die Leer-Erkennung wird nicht geprueft (php -d extension=gd).\n";
}

$fail = 0;
foreach ($checks as $name => $r) {
    echo ($r ? 'PASS' : 'FAIL') . "  $name\n";
    if (!$r) $fail = 1;
}
echo $fail === 0 ? 'OK: ' . count($checks) . " Pruefungen bestanden.\n" : "FEHLGESCHLAGEN.\n";
exit($fail);
