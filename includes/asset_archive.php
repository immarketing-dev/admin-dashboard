<?php
/**
 * Projektdateien gesammelt herunterladen.
 *
 * In tasks.php ging bisher jede Datei eines Projekts einzeln heraus: ein
 * Klick je Datei, und bei zwanzig Fotos vom Kunden zwanzig Klicks. Diese
 * Datei packt die Dateien eines Projekts - alle oder eine Auswahl - in ein
 * ZIP.
 *
 * Dieselbe Voraussetzung wie beim Belegarchiv (includes/receipts.php): die
 * Erweiterung zip ist verbreitet, aber nicht garantiert. Fehlt sie, laedt
 * die Oberflaeche die Dateien einzeln nacheinander, statt einen Knopf zu
 * zeigen, der nicht geht.
 */

require_once __DIR__ . '/file_access.php';

/** Hoechstens so viele Dateien in einem Archiv - eine Bremse gegen Unsinn. */
const PROJEKTDATEIEN_MAX = 500;

/** Kann diese Installation ein ZIP erzeugen? */
function projektdateien_zip_moeglich(): bool
{
    return class_exists('ZipArchive');
}

/**
 * Liest die Kennungen aus der Anfrage: "3,7,12" oder ein Array.
 *
 * Alles, was keine positive ganze Zahl ist, faellt weg. Eine leere Liste
 * bedeutet "alle Dateien des Projekts".
 *
 * @param mixed $roh
 * @return int[]
 */
function projektdateien_ids_lesen($roh): array
{
    if (is_string($roh)) {
        $roh = explode(',', $roh);
    }
    if (!is_array($roh)) {
        return [];
    }
    $ids = [];
    foreach ($roh as $wert) {
        if (!is_scalar($wert)) {
            continue;
        }
        $wert = trim((string) $wert);
        if ($wert === '' || !ctype_digit($wert)) {
            continue;
        }
        $id = (int) $wert;
        if ($id > 0) {
            $ids[$id] = $id;
        }
    }
    return array_slice(array_values($ids), 0, PROJEKTDATEIEN_MAX);
}

/**
 * Die Dateien eines Projekts, wahlweise nur die genannten.
 *
 * Die Projektnummer steht mit in der Abfrage: eine Kennung aus einem
 * anderen Projekt kommt so nicht ins Archiv, auch wenn sie in der Liste
 * steht. Reihenfolge wie auf der Seite, neueste zuerst.
 *
 * @param int[] $ids leer = alle
 * @return array<int, array{id: int, file_name: string, file_path: string, uploaded_by: ?string}>
 */
function projektdateien_auswahl(PDO $pdo, int $task_id, array $ids = []): array
{
    if ($task_id <= 0) {
        return [];
    }
    $sql   = 'SELECT id, file_name, file_path, uploaded_by FROM client_assets WHERE task_id = ?';
    $werte = [$task_id];
    if ($ids) {
        $sql  .= ' AND id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')';
        $werte = array_merge($werte, array_map('intval', $ids));
    }
    $sql .= ' ORDER BY uploaded_at DESC, id DESC LIMIT ' . PROJEKTDATEIEN_MAX;

    $stmt = $pdo->prepare($sql);
    $stmt->execute($werte);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

/**
 * Ein Name, der im Archiv gefahrlos steht.
 *
 * Der Dateiname kommt vom Kunden. Ein Schraegstrich darin wuerde beim
 * Entpacken ein Verzeichnis anlegen, ein "..", je nach Programm, eines
 * ausserhalb des Zielordners. Steuerzeichen und die unter Windows
 * verbotenen Zeichen fallen ebenfalls weg.
 */
function projektdateien_name_bereinigen(string $name): string
{
    $name = str_replace(['/', '\\'], '_', $name);
    $name = preg_replace('/[\x00-\x1F\x7F<>:"|?*]/u', '_', $name) ?? '';
    $name = trim($name, " .\t");
    // ".." mitten im Namen ist harmlos, aber zur Sicherheit auch weg.
    $name = str_replace('..', '_', $name);
    return $name !== '' ? $name : 'Datei';
}

/**
 * Vergibt jedem Eintrag einen eindeutigen Namen im Archiv.
 *
 * Zwei Uploads heissen gern gleich ("IMG_0001.jpg" vom Handy, "logo.png"
 * in zwei Fassungen). ZipArchive wuerde den zweiten unter demselben Namen
 * ablegen, und beim Entpacken ueberschriebe er den ersten. Deshalb
 * bekommt der zweite " (2)" vor die Endung. Gross-/Kleinschreibung zaehlt
 * dabei nicht: Windows und macOS halten "Logo.png" und "logo.png" fuer
 * dieselbe Datei.
 *
 * @return array<int, string> id => Name im Archiv
 */
function projektdateien_archivnamen(array $dateien): array
{
    $vergeben = [];
    $namen    = [];
    foreach ($dateien as $d) {
        $name   = projektdateien_name_bereinigen((string) ($d['file_name'] ?? ''));
        $basis  = pathinfo($name, PATHINFO_FILENAME);
        $endung = pathinfo($name, PATHINFO_EXTENSION);
        $kandidat = $name;
        $n = 2;
        while (isset($vergeben[mb_strtolower($kandidat)])) {
            $kandidat = $basis . ' (' . $n . ')' . ($endung !== '' ? '.' . $endung : '');
            $n++;
        }
        $vergeben[mb_strtolower($kandidat)] = true;
        $namen[(int) $d['id']] = $kandidat;
    }
    return $namen;
}

/**
 * Der Name des Archivs selbst, aus dem Projekttitel.
 */
function projektdateien_archiv_dateiname(string $titel): string
{
    $titel = preg_replace('/[^A-Za-z0-9_\-äöüÄÖÜß]+/u', '_', $titel) ?? '';
    $titel = trim(mb_substr($titel, 0, 60), '_');
    return 'Projektdateien' . ($titel !== '' ? '_' . $titel : '') . '_' . date('Y-m-d') . '.zip';
}

/**
 * Packt die Dateien in ein ZIP und gibt den Pfad der temporaeren Datei
 * zurueck; der Aufrufer loescht sie nach dem Ausliefern.
 *
 * Fehlende Dateien ueberspringt der Lauf und meldet sie in $vermisst -
 * eine von Hand entfernte Datei soll nicht den Download der uebrigen
 * verhindern. Pfade ausserhalb von uploads/ kommen gar nicht erst hinein
 * (dieselbe Schranke wie in file.php).
 *
 * @param array<int, string> $vermisst wird gefuellt
 * @return string|null null, wenn zip fehlt oder keine Datei uebrig blieb
 */
function projektdateien_archiv(array $dateien, string $wurzel, array &$vermisst = []): ?string
{
    if (!projektdateien_zip_moeglich() || !$dateien) {
        return null;
    }

    $basis = realpath(rtrim($wurzel, '/\\') . '/uploads');
    if ($basis === false) {
        return null;
    }

    $ziel = tempnam(sys_get_temp_dir(), 'projekt');
    if ($ziel === false) {
        return null;
    }

    $zip = new ZipArchive();
    if ($zip->open($ziel, ZipArchive::OVERWRITE) !== true) {
        @unlink($ziel);
        return null;
    }

    $namen     = projektdateien_archivnamen($dateien);
    $enthalten = 0;
    foreach ($dateien as $d) {
        $pfad = str_replace('\\', '/', (string) ($d['file_path'] ?? ''));
        if (!datei_pfad_erlaubt($pfad)) {
            $vermisst[] = (string) ($d['file_name'] ?? $pfad);
            continue;
        }
        $echt = realpath(rtrim($wurzel, '/\\') . '/' . $pfad);
        if ($echt === false || strpos($echt, $basis . DIRECTORY_SEPARATOR) !== 0 || !is_file($echt)) {
            $vermisst[] = (string) ($d['file_name'] ?? $pfad);
            continue;
        }
        $zip->addFile($echt, $namen[(int) $d['id']]);
        $enthalten++;
    }

    $zip->close();

    if ($enthalten === 0) {
        @unlink($ziel);
        return null;
    }
    return $ziel;
}
