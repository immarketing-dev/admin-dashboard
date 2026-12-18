<?php
/**
 * Prueft Migration 28: mail_folders.delimiter heisst jetzt hier_delim.
 * Aufruf: php tools/test_migration_28.php
 *
 * phpMyAdmin und der mysql-Client lesen eine Zeile, die mit "delimiter"
 * beginnt, als Befehl zum Trennzeichenwechsel. Der Import von schema.sql
 * und Demo-Dump brach deshalb mit #1064 ab. Geprueft wird:
 *   - keine Zeile in schema.sql beginnt mit "delimiter",
 *   - Migration 27 legt schon die neue Spalte an,
 *   - Migration 28 benennt eine alte Spalte um und laesst eine neue in Ruhe.
 */
require_once __DIR__ . '/lib_sqlite_mirror.php';
require_once __DIR__ . '/../includes/migrations.php';

$wurzel = dirname(__DIR__);

/** SQLite kennt weder SHOW COLUMNS noch CHANGE – hier uebersetzt. */
final class Mig28PDO extends SqliteSpiegelPDO
{
    public function query(string $sql, ?int $mode = null, mixed ...$args): PDOStatement|false
    {
        if (preg_match("/^SHOW COLUMNS FROM (\\w+) LIKE '(\\w+)'$/", $sql, $m)) {
            $sql = "SELECT name FROM pragma_table_info('{$m[1]}') WHERE name = '{$m[2]}'";
        }
        return parent::query($sql);
    }

    public function exec(string $sql): int|false
    {
        if (preg_match('/^ALTER TABLE (\w+) CHANGE `(\w+)` (\w+) /', $sql, $m)) {
            $sql = "ALTER TABLE {$m[1]} RENAME COLUMN {$m[2]} TO {$m[3]}";
        }
        return parent::exec($sql);
    }
}

$neu = function (bool $altname) use ($wurzel): Mig28PDO {
    $pdo = new Mig28PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    foreach (nach_sqlite(file_get_contents($wurzel . '/install/schema.sql')) as $anweisung) {
        if ($altname) {
            $anweisung = str_replace('hier_delim ', 'delimiter ', $anweisung);
        }
        $pdo->exec($anweisung);
    }
    return $pdo;
};
$spalten = fn(PDO $pdo) => array_column($pdo->query("SELECT name FROM pragma_table_info('mail_folders')")->fetchAll(PDO::FETCH_ASSOC), 'name');
$lauf28 = function (PDO $pdo): void {
    foreach (migrations()[28] as $schritt) {
        $schritt($pdo);
    }
};

$checks = [];
$checks['Version ist mindestens 28']    = SCHEMA_VERSION >= 28;
$checks['Migration 28 ist eingetragen'] = isset(migrations()[28]);

$schema = (string) file_get_contents($wurzel . '/install/schema.sql');
$checks['schema.sql: keine Zeile beginnt mit "delimiter"'] = !preg_match('/^\s*delimiter\b/im', $schema);
$checks['schema.sql: Stand 28'] = strpos($schema, "('schema_version', '28')") !== false;

$m27 = implode("\n", array_filter(migrations()[27], 'is_string'));
$checks['Migration 27: neue Spalte'] = strpos($m27, ' hier_delim ') !== false && stripos($m27, ' delimiter ') === false;

$frisch = $neu(false);
$checks['frisch: hier_delim vorhanden'] = in_array('hier_delim', $spalten($frisch), true);
$lauf28($frisch);
$checks['frisch: Migration 28 aendert nichts'] = in_array('hier_delim', $spalten($frisch), true)
    && !in_array('delimiter', $spalten($frisch), true);

$alt = $neu(true);
$alt->exec("INSERT INTO mail_folders (name, delimiter) VALUES ('INBOX', '/')");
$checks['alt: Ausgangslage mit delimiter'] = in_array('delimiter', $spalten($alt), true);
$lauf28($alt);
$checks['alt: umbenannt'] = in_array('hier_delim', $spalten($alt), true) && !in_array('delimiter', $spalten($alt), true);
$checks['alt: Wert erhalten'] = $alt->query("SELECT hier_delim FROM mail_folders WHERE name = 'INBOX'")->fetchColumn() === '/';

// Kein Code fasst die alte Spalte noch an.
$treffer = [];
foreach (['includes/mailbox.php', 'includes/mail_konto.php', 'mail.php', 'tools/seed_demo_data.php'] as $datei) {
    if (preg_match('/mail_folders[^;]*\bdelimiter\b|\'delimiter\'\s*=>\s*\'\/\'\s*,\s*\'selectable\'/', (string) file_get_contents($wurzel . '/' . $datei))) {
        $treffer[] = $datei;
    }
}
$checks['kein SQL mit alter Spalte'] = !$treffer;

$fehler = 0;
foreach ($checks as $name => $ok) {
    echo ($ok ? '  ok   ' : '  FEHLER ') . $name . "\n";
    if (!$ok) $fehler++;
}
echo $fehler ? "\n$fehler Pruefung(en) fehlgeschlagen.\n" : "\nAlle " . count($checks) . " Pruefungen bestanden.\n";
exit($fehler ? 1 : 0);
