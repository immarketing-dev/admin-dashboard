<?php
/**
 * Prueft und normalisiert das Bild einer gezeichneten Unterschrift.
 *
 * Das Bild kommt als Data-URL aus dem Browser - also vom Unterzeichner,
 * und damit von jemandem, dem der Server nichts glauben muss. Erlaubt ist
 * genau ein PNG in begrenzter Groesse. Mit GD wird es neu kodiert (auf
 * weissen Grund, ohne Metadaten); ohne GD muss es die strenge Pruefung
 * der Chunk-Struktur bestehen und wird so gespeichert.
 *
 * FPDF bindet das Ergebnis direkt ein - deshalb auch die Pruefung auf
 * Zeilensprung (Interlacing), den FPDF nicht lesen kann.
 */

const SIGNATUR_MAX_BYTES  = 300 * 1024;
const SIGNATUR_MAX_BREITE = 1500;
const SIGNATUR_MAX_HOEHE  = 600;

/**
 * Prueft eine Data-URL und liefert die PNG-Bytes.
 *
 * @return array{ok: bool, png?: string, breite?: int, hoehe?: int, fehler?: string}
 */
function signatur_pruefen(string $data_url): array
{
    $praefix = 'data:image/png;base64,';
    if (strncmp($data_url, $praefix, strlen($praefix)) !== 0) {
        return ['ok' => false, 'fehler' => 'format'];
    }
    $b64 = substr($data_url, strlen($praefix));
    // Base64 ist rund 4/3 der Bytes - zu lange Eingaben gar nicht erst dekodieren.
    if (strlen($b64) > (int) ceil(SIGNATUR_MAX_BYTES * 4 / 3) + 4) {
        return ['ok' => false, 'fehler' => 'gross'];
    }
    $png = base64_decode($b64, true);
    if ($png === false || $png === '') {
        return ['ok' => false, 'fehler' => 'format'];
    }
    if (strlen($png) > SIGNATUR_MAX_BYTES) {
        return ['ok' => false, 'fehler' => 'gross'];
    }

    $kopf = signatur_png_struktur($png);
    if ($kopf === null) {
        return ['ok' => false, 'fehler' => 'format'];
    }
    [$breite, $hoehe] = $kopf;
    if ($breite < 50 || $hoehe < 20 || $breite > SIGNATUR_MAX_BREITE || $hoehe > SIGNATUR_MAX_HOEHE) {
        return ['ok' => false, 'fehler' => 'masse'];
    }

    if (function_exists('imagecreatefromstring')) {
        $neu = signatur_neu_kodieren($png);
        if ($neu === null) {
            return ['ok' => false, 'fehler' => 'format'];
        }
        if ($neu['leer']) {
            return ['ok' => false, 'fehler' => 'leer'];
        }
        $png = $neu['png'];
    }

    return ['ok' => true, 'png' => $png, 'breite' => $breite, 'hoehe' => $hoehe];
}

/**
 * Laeuft die Chunks eines PNG ab und prueft sie.
 *
 * Erlaubt sind nur die Chunks, die ein Canvas erzeugt oder die ein Bild
 * zum Anzeigen braucht; jede Pruefsumme muss stimmen, IEND muss am Ende
 * stehen und danach darf nichts mehr kommen - kein angehaengtes Skript,
 * kein zweites Dokument.
 *
 * @return array{0:int,1:int}|null Breite und Hoehe, oder null
 */
function signatur_png_struktur(string $png): ?array
{
    if (strncmp($png, "\x89PNG\r\n\x1a\n", 8) !== 0) {
        return null;
    }
    $erlaubt = ['IHDR', 'PLTE', 'IDAT', 'IEND', 'tRNS', 'sRGB', 'gAMA', 'pHYs', 'cHRM', 'iCCP', 'sBIT'];
    $pos = 8;
    $len = strlen($png);
    $breite = $hoehe = 0;
    $erster = true;
    $idat = false;

    while ($pos + 12 <= $len) {
        $laenge = unpack('N', substr($png, $pos, 4))[1];
        $typ = substr($png, $pos + 4, 4);
        if ($laenge > $len - $pos - 12) {
            return null;
        }
        $daten = substr($png, $pos + 8, $laenge);
        $crc = unpack('N', substr($png, $pos + 8 + $laenge, 4))[1];
        if ((crc32($typ . $daten) & 0xFFFFFFFF) !== $crc) {
            return null;
        }
        if (!in_array($typ, $erlaubt, true)) {
            return null;
        }
        if ($erster) {
            if ($typ !== 'IHDR' || $laenge !== 13) return null;
            $k = unpack('Nbreite/Nhoehe/Ctiefe/Cfarbe/Ckompr/Cfilter/Czeilensprung', $daten);
            if ($k['zeilensprung'] !== 0 || $k['kompr'] !== 0 || $k['filter'] !== 0) return null;
            if (!in_array($k['farbe'], [0, 2, 3, 4, 6], true) || $k['tiefe'] > 8) return null;
            $breite = $k['breite'];
            $hoehe = $k['hoehe'];
            $erster = false;
        }
        if ($typ === 'IDAT') $idat = true;
        $pos += 12 + $laenge;
        if ($typ === 'IEND') {
            return ($pos === $len && $idat) ? [$breite, $hoehe] : null;
        }
    }
    return null;
}

/**
 * Kodiert das Bild mit GD neu: auf weissen Grund, als RGB-PNG ohne
 * Metadaten. Zaehlt dabei die dunklen Bildpunkte - ein leeres Feld (oder
 * ein einzelner Klick) ist keine Unterschrift.
 *
 * @return array{png: string, leer: bool}|null
 */
function signatur_neu_kodieren(string $png): ?array
{
    $bild = @imagecreatefromstring($png);
    if ($bild === false) {
        return null;
    }
    $b = imagesx($bild);
    $h = imagesy($bild);
    $ziel = imagecreatetruecolor($b, $h);
    imagefill($ziel, 0, 0, imagecolorallocate($ziel, 255, 255, 255));
    imagecopy($ziel, $bild, 0, 0, 0, 0, $b, $h);

    // Stichprobe jedes zweiten Punkts genuegt fuer "ist da etwas".
    $dunkel = 0;
    for ($y = 0; $y < $h; $y += 2) {
        for ($x = 0; $x < $b; $x += 2) {
            $rgb = imagecolorat($ziel, $x, $y);
            $hell = (($rgb >> 16) & 0xFF) + (($rgb >> 8) & 0xFF) + ($rgb & 0xFF);
            if ($hell < 600) $dunkel++;
        }
    }

    ob_start();
    imagepng($ziel, null, 9);
    $neu = (string) ob_get_clean();

    return ['png' => $neu, 'leer' => $dunkel < 30];
}

/** Lesbare Meldung zu einem Fehlercode von signatur_pruefen(). */
function signatur_fehlertext(string $code): string
{
    return [
        'format' => t('Die Unterschrift konnte nicht gelesen werden. Bitte erneut zeichnen.'),
        'gross'  => t('Die Unterschrift ist zu groß. Bitte erneut zeichnen.'),
        'masse'  => t('Das Zeichenfeld hat ein ungültiges Format.'),
        'leer'   => t('Bitte unterschreiben Sie im Zeichenfeld.'),
    ][$code] ?? t('Die Unterschrift konnte nicht gelesen werden. Bitte erneut zeichnen.');
}
