<?php
/**
 * Prueft Migration 26 und die neue Regel fuer Tickets im Portal.
 * Aufruf: php tools/test_migration_26.php
 *
 * Bisher war "Loeschen" im Portal ein DELETE auf Ticket und Notizen -
 * auch auf die internen, die dem Verwalter gehoeren. Jetzt blendet das
 * Portal das Ticket nur aus (portal_hidden_at). Geprueft wird:
 *   - Schemadatei und Migration bringen die Spalte mit,
 *   - portal.php loescht nicht mehr, sondern setzt den Zeitpunkt,
 *   - ein ausgeblendetes Ticket ist fuer den Kunden weg,
 *   - eine neue Antwort per E-Mail holt es zurueck.
 */
require_once __DIR__ . '/lib_sqlite_mirror.php';
require_once __DIR__ . '/../includes/migrations.php';

$wurzel = dirname(__DIR__);
$neu = function () use ($wurzel, &$schnitt): SqliteSpiegelPDO {
    $pdo = new SqliteSpiegelPDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $pdo->exec('PRAGMA foreign_keys = ON');
    foreach (nach_sqlite(file_get_contents($wurzel . '/install/schema.sql')) as $anweisung) {
        if ($schnitt) {
            $anweisung = preg_replace('/\n\s*portal_hidden_at[^,\n]*,/', '', $anweisung);
        }
        $pdo->exec($anweisung);
    }
    return $pdo;
};
$spalten = fn(PDO $pdo) => array_column($pdo->query('PRAGMA table_info(support_tickets)')->fetchAll(PDO::FETCH_ASSOC), 'name');

$checks = [];
$checks['Version ist mindestens 26']    = SCHEMA_VERSION >= 26;
$checks['Migration 26 ist eingetragen'] = isset(migrations()[26]);

$schnitt = false;
$pdo = $neu();
$checks['Schemadatei bringt portal_hidden_at'] = in_array('portal_hidden_at', $spalten($pdo), true);

// Der Weg von Stand 25.
$schnitt = true;
$alt = $neu();
$checks['Ausgangslage hat die Spalte nicht'] = !in_array('portal_hidden_at', $spalten($alt), true);
foreach (migrations()[26] as $anweisung) {
    foreach (nach_sqlite($anweisung) as $t) {
        $alt->prepare($t)->execute();
    }
}
$checks['Migration legt die Spalte an'] = in_array('portal_hidden_at', $spalten($alt), true);

// ---------------------------------------------------------------------
// portal.php: kein DELETE mehr, Ausblenden in allen Abfragen beachtet
// ---------------------------------------------------------------------
$portal = (string) file_get_contents($wurzel . '/portal.php');
$i = strpos($portal, "'delete_portal_ticket'");
$block = $i === false ? '' : substr($portal, $i, (int) strpos($portal, 'exit();', $i) - $i);
$checks['Portal: kein DELETE auf Tickets']       = $block !== '' && stripos($block, 'DELETE FROM') === false;
$checks['Portal: setzt portal_hidden_at']        = strpos($block, 'portal_hidden_at = NOW()') !== false;

preg_match_all('/FROM support_tickets[^"]*WHERE[^"]*contact_id\s*=\s*\?[^"]*"/', $portal, $m);
$ohne = array_filter($m[0], fn($sql) => strpos($sql, 'portal_hidden_at IS NULL') === false);
$checks['Portal: jede Kundenabfrage blendet aus (' . count($m[0]) . ' Stellen)'] = count($m[0]) >= 5 && !$ohne;

// ---------------------------------------------------------------------
// Verhalten gegen die Datenbank
// ---------------------------------------------------------------------
$pdo->exec("INSERT INTO contacts (name, contact_type) VALUES ('Kundin', 'Kunde')");
$kunde = (int) $pdo->lastInsertId();
$pdo->exec("INSERT INTO support_tickets (contact_id, subject, message) VALUES ($kunde, 'Hilfe', 'Text')");
$tid = (int) $pdo->lastInsertId();
$pdo->exec("INSERT INTO ticket_notes (ticket_id, note, author, is_public) VALUES ($tid, 'intern', 'admin', 0)");

$pdo->prepare("UPDATE support_tickets SET portal_hidden_at = NOW(), status = 'Erledigt' WHERE id=?")->execute([$tid]);
$sichtbar = $pdo->prepare('SELECT COUNT(*) FROM support_tickets t WHERE t.contact_id=? AND t.portal_hidden_at IS NULL');
$sichtbar->execute([$kunde]);
$checks['ausgeblendet: im Portal weg']          = (int) $sichtbar->fetchColumn() === 0;
$checks['ausgeblendet: interne Notiz erhalten'] = (int) $pdo->query("SELECT COUNT(*) FROM ticket_notes WHERE ticket_id = $tid")->fetchColumn() === 1;

// Antwort per E-Mail holt es zurueck.
require_once $wurzel . '/includes/logging.php';
require_once $wurzel . '/includes/api_tickets.php';
$pdo->exec("UPDATE contacts SET email = 'kundin@example.test' WHERE id = $kunde");
ticket_aus_mail($pdo, ['from' => 'kundin@example.test', 'subject' => "Re: [#$tid] Hilfe", 'text' => 'Noch eine Frage']);
$zeile = $pdo->query("SELECT status, portal_hidden_at FROM support_tickets WHERE id = $tid")->fetch(PDO::FETCH_ASSOC);
$checks['Antwort: wieder sichtbar'] = $zeile['portal_hidden_at'] === null;
$checks['Antwort: wieder offen']    = $zeile['status'] === 'Offen';

$fail = 0;
foreach ($checks as $name => $ok) {
    echo ($ok ? 'PASS' : 'FAIL') . "  $name\n";
    if (!$ok) $fail++;
}
if ($fail) {
    echo "\nFEHLGESCHLAGEN: $fail Pruefung(en).\n";
    exit(1);
}
echo "OK: alle " . count($checks) . " Pruefungen bestanden.\n";
