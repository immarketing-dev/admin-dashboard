<?php
/**
 * Test fuer includes/secret.php und Migration 27.
 * Aufruf: php tools/test_secret.php
 *
 * Geprueft wird vor allem das, was bei einer Verschluesselung schiefgeht,
 * ohne dass es auffaellt: Speichern ohne Schluessel (still Klartext),
 * ein manipuliertes Chiffrat, das trotzdem "entschluesselt" wird, und ein
 * fremder Schluessel, der etwas liefert.
 */
require_once __DIR__ . '/lib_sqlite_mirror.php';
require_once __DIR__ . '/../includes/migrations.php';
require_once __DIR__ . '/../includes/secret.php';

$fehler = 0;
function pruefe(bool $ok, string $text): void {
    global $fehler;
    echo ($ok ? 'OK    ' : 'FEHLER') . "  $text\n";
    if (!$ok) $fehler++;
}

// --- ohne Schluessel ------------------------------------------------
putenv('APP_KEY=');
pruefe(!secret_key_vorhanden(), 'ohne APP_KEY: kein Schluessel');
$geworfen = false;
try { secret_encrypt('geheim'); } catch (RuntimeException $e) { $geworfen = true; }
pruefe($geworfen, 'ohne APP_KEY: Verschluesseln wirft statt Klartext zu liefern');

putenv('APP_KEY=' . base64_encode('zu kurz'));
pruefe(!secret_key_vorhanden(), 'zu kurzer Schluessel wird abgelehnt');

// --- mit Schluessel -------------------------------------------------
$k = secret_key_erzeugen();
pruefe(strlen(base64_decode($k)) === 32, 'erzeugter Schluessel hat 32 Byte');
putenv('APP_KEY=' . $k);
pruefe(secret_key_vorhanden(), 'mit APP_KEY: Schluessel vorhanden');

$pw = "p\"a\\ss wört§";
$c1 = secret_encrypt($pw);
$c2 = secret_encrypt($pw);
pruefe(strpos($c1, 'v1:') === 0, 'Format beginnt mit v1:');
pruefe(strpos($c1, $pw) === false, 'Chiffrat enthaelt den Klartext nicht');
pruefe($c1 !== $c2, 'zwei Verschluesselungen unterscheiden sich (frischer IV)');
pruefe(secret_decrypt($c1) === $pw, 'Rundreise liefert das Passwort');

putenv('APP_KEY=base64:' . $k);
pruefe(secret_decrypt($c1) === $pw, 'Praefix base64: wird akzeptiert');

$bin = base64_decode(substr($c1, 3));
$bin[strlen($bin) - 1] = chr(ord($bin[strlen($bin) - 1]) ^ 1);
pruefe(secret_decrypt('v1:' . base64_encode($bin)) === null, 'manipuliertes Chiffrat wird abgelehnt');
pruefe(secret_decrypt('klartext') === null, 'fremdes Format wird abgelehnt');
pruefe(secret_decrypt('v1:###') === null, 'kaputtes base64 wird abgelehnt');

putenv('APP_KEY=' . secret_key_erzeugen());
pruefe(secret_decrypt($c1) === null, 'anderer Schluessel liefert nichts');

// --- Migration 27 ---------------------------------------------------
$wurzel = dirname(__DIR__);
pruefe(SCHEMA_VERSION >= 27, 'Schemastand mindestens 27');
pruefe(isset(migrations()[27]), 'Migration 27 eingetragen');

$tabellen = function (PDO $pdo): array {
    return $pdo->query("SELECT name FROM sqlite_master WHERE type='table'")->fetchAll(PDO::FETCH_COLUMN);
};
$pdo = new SqliteSpiegelPDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
foreach (nach_sqlite(file_get_contents($wurzel . '/install/schema.sql')) as $a) $pdo->exec($a);
pruefe(in_array('mail_messages', $tabellen($pdo), true), 'Schemadatei legt mail_messages an');

// Weg von Stand 26: Schema ohne die beiden Tabellen, dann Migration.
$alt = new SqliteSpiegelPDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
foreach (nach_sqlite(file_get_contents($wurzel . '/install/schema.sql')) as $a) {
    if (preg_match('/CREATE TABLE IF NOT EXISTS mail_(folders|messages)/', $a)) continue;
    $alt->exec($a);
}
foreach (migrations()[27] as $a) foreach (nach_sqlite($a) as $t) $alt->exec($t);
pruefe(in_array('mail_folders', $tabellen($alt), true) && in_array('mail_messages', $tabellen($alt), true),
       'Migration 27 legt beide Tabellen an');
$alt->exec("INSERT INTO mail_folders (name) VALUES ('INBOX')");
$alt->exec("INSERT INTO mail_messages (folder_id, uid, uidvalidity) VALUES (1, 5, 9)");
$doppelt = false;
try { $alt->exec("INSERT INTO mail_messages (folder_id, uid, uidvalidity) VALUES (1, 5, 9)"); } catch (PDOException $e) { $doppelt = true; }
pruefe($doppelt, 'dieselbe UID im selben Ordner ist nur einmal moeglich');

echo $fehler === 0 ? "\nAlle Pruefungen bestanden.\n" : "\n$fehler Pruefung(en) fehlgeschlagen.\n";
exit($fehler === 0 ? 0 : 1);
