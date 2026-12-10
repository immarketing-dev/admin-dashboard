<?php
/**
 * Datei-Uploads im Kundenportal - in Stuecken.
 *
 * Kunden sollen Dateien bis 1,5 GB (einstellbar) hochladen koennen. Eine
 * einzige POST-Anfrage dieser Groesse scheitert auf fast jedem Webspace
 * an upload_max_filesize/post_max_size, und die lassen sich dort selten
 * aendern. Der Browser zerlegt die Datei deshalb in Stuecke, die sicher
 * unter beiden Grenzen liegen; der Server haengt sie in einer
 * Teildatei aneinander und prueft erst die fertige Datei.
 *
 * Ablauf je Stueck (eine Anfrage):
 *   upload_id  - Zufallskennung des Browsers je Datei (Hex, 16-64 Zeichen)
 *   offset     - Byteposition des Stuecks; muss genau der bisherigen
 *                Laenge der Teildatei entsprechen
 *   file_size  - Gesamtgroesse, wird gegen das Limit geprueft
 *   file_name  - Originalname
 *   chunk      - das Stueck selbst ($_FILES)
 *
 * Antworten: NEXT (weiter), DONE (fertig, Datei liegt am Ziel) oder eine
 * Fehlerkennung ERR_*. Die Pruefung von Typ und Endung laeuft ueber
 * validate_upload() auf der zusammengesetzten Datei - fileinfo sieht
 * dabei den echten Inhalt, nicht nur das erste Stueck.
 */

require_once __DIR__ . '/upload_helper.php';

/** Vorgabe, wenn in den Einstellungen nichts steht: 1,5 GB. */
const PORTAL_UPLOAD_MB_STANDARD = 1536;
/** Spielraum des Einstellungsfelds. */
const PORTAL_UPLOAD_MB_MIN = 1;
const PORTAL_UPLOAD_MB_MAX = 10240;
/** Wunschgroesse eines Stuecks; der Server kann sie nach unten druecken. */
const PORTAL_CHUNK_WUNSCH = 8 * 1024 * 1024;
/** Liegengebliebene Teildateien werden nach dieser Zeit entfernt. */
const PORTAL_PARTIAL_MAX_ALTER = 86400;

/** Normalisiert einen Megabyte-Wert auf den erlaubten Bereich. */
function portal_upload_mb_normalisieren($wert): int
{
    $mb = (int) $wert;
    if ($mb <= 0) return PORTAL_UPLOAD_MB_STANDARD;
    return max(PORTAL_UPLOAD_MB_MIN, min(PORTAL_UPLOAD_MB_MAX, $mb));
}

/** Eingestelltes Limit in Megabyte. */
function portal_upload_max_mb(): int
{
    return portal_upload_mb_normalisieren(setting('portal_upload_max_mb', (string) PORTAL_UPLOAD_MB_STANDARD));
}

/** Eingestelltes Limit in Byte. */
function portal_upload_max_bytes(): int
{
    return portal_upload_max_mb() * 1024 * 1024;
}

/** "1,5 GB" bzw. "100 MB" - fuer Hinweise an den Kunden. */
function portal_groesse_lesbar(int $mb): string
{
    if ($mb >= 1024) {
        $gb = $mb / 1024;
        $text = (floor($gb) == $gb) ? (string) (int) $gb : number_format($gb, 1, ',', '');
        return $text . ' GB';
    }
    return $mb . ' MB';
}

/** Wandelt eine php.ini-Angabe wie "64M" oder "1G" in Byte um. 0 = unbegrenzt. */
function ini_bytes(string $wert): int
{
    $wert = trim($wert);
    if ($wert === '') return 0;
    $zahl = (int) $wert;
    switch (strtolower(substr($wert, -1))) {
        case 'g': $zahl *= 1024;
        // fallthrough
        case 'm': $zahl *= 1024;
        // fallthrough
        case 'k': $zahl *= 1024;
    }
    return $zahl;
}

/**
 * Groesse eines Stuecks: hoechstens die Wunschgroesse, und mit Abstand
 * unter upload_max_filesize und post_max_size (die Formularfelder und der
 * Multipart-Rahmen zaehlen bei post_max_size mit).
 */
function portal_chunk_bytes(?int $upload_max = null, ?int $post_max = null): int
{
    $upload_max = $upload_max ?? ini_bytes((string) ini_get('upload_max_filesize'));
    $post_max   = $post_max   ?? ini_bytes((string) ini_get('post_max_size'));

    $grenze = PORTAL_CHUNK_WUNSCH;
    if ($upload_max > 0) $grenze = min($grenze, $upload_max);
    if ($post_max > 0)   $grenze = min($grenze, $post_max - 64 * 1024);
    return max(256 * 1024, $grenze);
}

/** Verzeichnis der Teildateien (liegt unter dem gesperrten client_assets/). */
function portal_partial_dir(string $upload_dir): string
{
    return rtrim($upload_dir, '/') . '/.partial/';
}

/** Entfernt Teildateien, deren letzter Schreibzugriff zu lange her ist. */
function portal_partial_aufraeumen(string $partial_dir, ?int $jetzt = null): int
{
    $jetzt = $jetzt ?? time();
    $weg = 0;
    foreach (glob($partial_dir . '*.part') ?: [] as $f) {
        $mtime = @filemtime($f);
        if ($mtime !== false && $jetzt - $mtime > PORTAL_PARTIAL_MAX_ALTER) {
            if (@unlink($f)) $weg++;
        }
    }
    return $weg;
}

/**
 * Nimmt ein Stueck entgegen.
 *
 * @param array $post   upload_id, offset, file_size, file_name
 * @param array $chunk  Eintrag aus $_FILES (tmp_name, size, error)
 * @return array ['status' => 'NEXT'|'DONE'|'ERR_*', 'name' => ..., 'path' => ...]
 */
function portal_chunk_annehmen(array $post, array $chunk, int $client_id, string $upload_dir,
                               int $max_bytes): array
{
    $upload_id = (string) ($post['upload_id'] ?? '');
    $offset    = (int) ($post['offset'] ?? -1);
    $gesamt    = (int) ($post['file_size'] ?? 0);
    $name      = basename(str_replace('\\', '/', (string) ($post['file_name'] ?? '')));

    if (!preg_match('/^[a-f0-9]{16,64}$/', $upload_id) || $name === '' || $gesamt <= 0 || $offset < 0) {
        return ['status' => 'ERR_INPUT'];
    }
    if ($gesamt > $max_bytes) {
        return ['status' => 'ERR_SIZE'];
    }

    // Endung vorab pruefen, damit niemand 1,5 GB hochlaedt, nur um am
    // Ende abgewiesen zu werden. Die eigentliche Pruefung (Inhalt) folgt
    // auf der fertigen Datei.
    $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
    $endungen = array_merge(...array_values(ALLOWED_MIME_TYPES));
    if (!in_array($ext, $endungen, true)) {
        return ['status' => 'ERR_TYPE'];
    }

    if (($chunk['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || empty($chunk['tmp_name'])) {
        return ['status' => 'ERR_CHUNK'];
    }
    $laenge = (int) ($chunk['size'] ?? 0);
    if ($laenge <= 0 || $offset + $laenge > $gesamt) {
        return ['status' => 'ERR_CHUNK'];
    }

    $partial_dir = portal_partial_dir($upload_dir);
    if (!is_dir($partial_dir) && !@mkdir($partial_dir, 0755, true) && !is_dir($partial_dir)) {
        return ['status' => 'ERR_WRITE'];
    }
    $teil = $partial_dir . $client_id . '_' . $upload_id . '.part';

    if ($offset === 0) {
        portal_partial_aufraeumen($partial_dir);
        // Platz fuer die ganze Datei muss da sein, sonst gar nicht anfangen.
        $frei = @disk_free_space($partial_dir);
        if ($frei !== false && $frei < $gesamt + 50 * 1024 * 1024) {
            return ['status' => 'ERR_SPACE'];
        }
        @unlink($teil);
    }

    clearstatcache(true, $teil);
    $bisher = is_file($teil) ? filesize($teil) : 0;
    if ($bisher !== $offset) {
        // Stueck fehlt oder doppelt - der Browser faengt neu an.
        return ['status' => 'ERR_OFFSET'];
    }

    $in  = @fopen($chunk['tmp_name'], 'rb');
    $out = @fopen($teil, 'ab');
    if (!$in || !$out) {
        if ($in) fclose($in);
        if ($out) fclose($out);
        return ['status' => 'ERR_WRITE'];
    }
    $kopiert = stream_copy_to_stream($in, $out);
    fclose($in);
    fclose($out);
    if ($kopiert !== $laenge) {
        @unlink($teil);
        return ['status' => 'ERR_WRITE'];
    }

    if ($offset + $laenge < $gesamt) {
        return ['status' => 'NEXT'];
    }

    // Fertig zusammengesetzt: jetzt den Inhalt pruefen.
    clearstatcache(true, $teil);
    if (validate_upload($teil, $name, (int) filesize($teil), $max_bytes) !== null) {
        @unlink($teil);
        return ['status' => 'ERR_TYPE'];
    }

    $ziel = rtrim($upload_dir, '/') . '/' . bin2hex(random_bytes(4)) . '_' . safe_filename($name);
    // rename statt move_uploaded_file: die Teildatei ist selbst kein
    // Upload mehr, sondern eine von uns geschriebene Datei.
    if (!@rename($teil, $ziel)) {
        @unlink($teil);
        return ['status' => 'ERR_WRITE'];
    }
    return ['status' => 'DONE', 'name' => $name, 'path' => $ziel];
}
