<?php
/**
 * Prueft Migration 25 (Dokumente zur Unterschrift) gegen den SQLite-Spiegel.
 * Aufruf: php tools/test_migration_25.php
 *
 * Zwei Wege muessen zum selben Ergebnis fuehren: die Neuinstallation aus
 * install/schema.sql und das Update eines Bestands auf Stand 24.
 */
require_once __DIR__ . '/lib_sqlite_mirror.php';
require_once __DIR__ . '/../includes/migrations.php';

$wurzel = dirname(__DIR__);
$tabellen = ['document_templates', 'documents', 'document_signers', 'document_events'];

/** Spaltennamen einer Tabelle. */
function spalten(PDO $pdo, string $t): array
{
    return array_column($pdo->query("PRAGMA table_info($t)")->fetchAll(PDO::FETCH_ASSOC), 'name');
}

$checks = [];
// Mindestens diese Version - eine spaetere Migration darf diese
// Pruefung nicht brechen.
$checks['Version ist mindestens 25'] = SCHEMA_VERSION >= 25;
$checks['Migration 25 ist eingetragen'] = isset(migrations()[25]);

// --- Neuinstallation ------------------------------------------------------
$neu = new SqliteSpiegelPDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$neu->exec('PRAGMA foreign_keys = ON');
foreach (nach_sqlite(file_get_contents($wurzel . '/install/schema.sql')) as $a) $neu->exec($a);
foreach ($tabellen as $t) {
    $checks["Schemadatei legt $t an"] = spalten($neu, $t) !== [];
}

// --- Update von Stand 24 --------------------------------------------------
$alt = new SqliteSpiegelPDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$alt->exec('PRAGMA foreign_keys = ON');
foreach (nach_sqlite(file_get_contents($wurzel . '/install/schema.sql')) as $a) {
    // So sah das Schema auf Stand 24 aus: ohne die vier Tabellen.
    if (preg_match('/CREATE TABLE (IF NOT EXISTS )?`?(document_templates|documents|document_signers|document_events)\b/i', $a)) continue;
    $alt->exec($a);
}
$checks['Ausgangslage ohne documents'] = spalten($alt, 'documents') === [];
foreach (migrations()[25] as $anweisung) {
    foreach (nach_sqlite($anweisung) as $t) $alt->prepare($t)->execute();
}
foreach ($tabellen as $t) {
    $a = spalten($alt, $t);
    $n = spalten($neu, $t);
    sort($a);
    sort($n);
    $checks["Migration und Schemadatei gleich: $t"] = $a !== [] && $a === $n;
}

// --- Schluessel -----------------------------------------------------------
$neu->exec("INSERT INTO contacts (name, contact_type) VALUES ('K', 'Kunde')");
$neu->exec("INSERT INTO documents (doc_number, title, kind, source, status, language) VALUES ('DOK-2026-001', 'T', 'nda', 'editor', 'draft', 'de')");
$doppelt = false;
try {
    $neu->exec("INSERT INTO documents (doc_number, title, kind, source, status, language) VALUES ('DOK-2026-001', 'T2', 'nda', 'editor', 'draft', 'de')");
} catch (PDOException $e) {
    $doppelt = true;
}
$checks['Dokumentnummer eindeutig'] = $doppelt;

$neu->exec("INSERT INTO document_signers (document_id, party, contact_id, name, status) VALUES (1, 'contact', 1, 'K', 'pending')");
$doppelt = false;
try {
    $neu->exec("INSERT INTO document_signers (document_id, party, contact_id, name, status) VALUES (1, 'contact', 1, 'K', 'pending')");
} catch (PDOException $e) {
    $doppelt = true;
}
$checks['Kontakt nur einmal je Dokument'] = $doppelt;

$neu->exec("DELETE FROM contacts WHERE id = 1");
$checks['Kontakt geloescht: Unterzeichner bleibt (Nachweis)']
    = (int) $neu->query("SELECT COUNT(*) FROM document_signers WHERE contact_id IS NULL")->fetchColumn() === 1;
$neu->exec("DELETE FROM documents WHERE id = 1");
$checks['Dokument geloescht: Unterzeichner mit weg']
    = (int) $neu->query("SELECT COUNT(*) FROM document_signers")->fetchColumn() === 0;

$fail = 0;
foreach ($checks as $name => $ok) {
    echo ($ok ? 'PASS' : 'FAIL') . "  $name\n";
    if (!$ok) $fail = 1;
}
echo $fail === 0 ? 'OK: ' . count($checks) . " Pruefungen bestanden.\n" : "FEHLGESCHLAGEN.\n";
exit($fail);
