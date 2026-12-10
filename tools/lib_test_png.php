<?php
/**
 * Erzeugt kleine PNG-Bilder ohne GD - fuer Tests und den Demo-Seed.
 *
 * Eine "Unterschrift" ist hier eine Wellenlinie auf weissem Grund, als
 * 8-Bit-Graustufenbild. Das reicht, um die Pruefung in
 * includes/signature_image.php und das Einbinden in FPDF zu testen, und
 * laeuft auch auf einem PHP ohne gd-Erweiterung.
 */

/** Ein PNG-Chunk samt Laenge und Pruefsumme. */
function test_png_chunk(string $typ, string $daten): string
{
    return pack('N', strlen($daten)) . $typ . $daten . pack('N', crc32($typ . $daten) & 0xFFFFFFFF);
}

/**
 * Graustufen-PNG mit einer Wellenlinie.
 *
 * @param float $phase verschiebt die Welle - so sehen zwei Unterschriften verschieden aus
 * @param bool  $leer  nur weisse Flaeche
 */
function test_png_signatur(int $breite = 600, int $hoehe = 200, float $phase = 0.0, bool $leer = false): string
{
    $roh = '';
    for ($y = 0; $y < $hoehe; $y++) {
        $roh .= "\0"; // Filter: keiner
        for ($x = 0; $x < $breite; $x++) {
            $welle = $hoehe / 2 + sin($x / 35 + $phase) * $hoehe / 4 + sin($x / 11 + $phase * 2) * $hoehe / 14;
            $roh .= (!$leer && abs($y - $welle) < 3 && $x > $breite * 0.08 && $x < $breite * 0.92) ? "\x10" : "\xff";
        }
    }
    return "\x89PNG\r\n\x1a\n"
        . test_png_chunk('IHDR', pack('NNCCCCC', $breite, $hoehe, 8, 0, 0, 0, 0))
        . test_png_chunk('IDAT', gzcompress($roh, 9))
        . test_png_chunk('IEND', '');
}

/** Dasselbe als Data-URL, wie sie der Browser schickt. */
function test_png_data_url(string $png): string
{
    return 'data:image/png;base64,' . base64_encode($png);
}
