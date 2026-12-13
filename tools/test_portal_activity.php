<?php
/**
 * Portal-Aktivitäten der Startseite gegen den SQLite-Spiegel.
 * Aufruf: php tools/test_portal_activity.php
 *
 * Anlass: ein Kunde schrieb im Portal, und auf der Startseite erschien
 * nichts, obwohl das Abzeichen in der Seitenleiste hochzählte. Geprüft
 * wird deshalb vor allem, dass die Liste genau das zeigt, was die
 * Zähler (sidebar.php, ajax_poll.php) zählen - und dass das Ausblenden,
 * einzeln wie gesammelt, nur trifft, was es treffen soll.
 */
require_once __DIR__ . '/lib_sqlite_mirror.php';

$wurzel = dirname(__DIR__);
function csrf_field(): string { return ''; }
require_once $wurzel . '/includes/i18n.php';
require_once $wurzel . '/includes/portal_activity.php';

$fehler = 0; $ok = 0;
function pruefe(bool $bed, string $name): void
{
    global $fehler, $ok;
    if ($bed) { $ok++; echo "PASS  $name\n"; } else { $fehler++; echo "FAIL  $name\n"; }
}

$pdo = new SqliteSpiegelPDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
foreach (nach_sqlite(file_get_contents($wurzel . '/install/schema.sql')) as $a) $pdo->exec($a);

// Kunde Lena ist Hauptkontakt von Projekt A. Projekt B hat KEINEN
// Hauptkontakt, nur einen Beteiligten - genau dort ging bisher alles verloren.
$pdo->exec("INSERT INTO contacts (id, name) VALUES (1, 'Lena <Hofmann>'), (2, 'Marc')");
$pdo->exec("INSERT INTO tasks (id, title, contact_id) VALUES (10, 'Projekt A', 1), (11, 'Projekt B', NULL)");
$pdo->exec("INSERT INTO task_contacts (task_id, contact_id, role) VALUES (11, 2, 'partner')");

$pdo->exec("INSERT INTO client_assets (id, task_id, file_name, file_path, uploaded_by, uploaded_by_name, dashboard_seen)
            VALUES (1, 11, 'plan.pdf', 'uploads/client_assets/x', 'client', 'Marc', 0),
                   (2, 10, 'admin.pdf', 'uploads/client_assets/y', 'admin', '', 0)");
$pdo->exec("INSERT INTO task_milestones (id, task_id, title, approved_at, approval_seen) VALUES (20, 11, 'Entwurf', '2026-12-01 10:00:00', 0)");
$pdo->exec("UPDATE tasks SET client_feedback = 'Sieht gut aus', feedback_seen = 0, feedback_by_name = 'Marc', feedback_at = '2026-12-02 09:00:00' WHERE id = 11");
// 25 Kommentare: bisher bei 20 abgeschnitten.
for ($i = 1; $i <= 25; $i++) {
    $pdo->exec("INSERT INTO milestone_comments (milestone_id, author, author_name, message, admin_seen) VALUES (20, 'client', 'Marc', 'Kommentar $i', 0)");
}
// Kommentar zu einem geloeschten Meilenstein.
$pdo->exec("INSERT INTO milestone_comments (id, milestone_id, author, author_name, message, admin_seen) VALUES (900, 999, 'client', 'Lena', 'verwaist', 0)");
// Eigene Antwort darf nicht erscheinen.
$pdo->exec("INSERT INTO milestone_comments (milestone_id, author, author_name, message, admin_seen) VALUES (20, 'admin', 'Wir', 'Antwort', 0)");
// Projekt-Diskussion: Kunde (erscheint) und wir selbst (erscheint nicht).
$pdo->exec("INSERT INTO project_comments (id, task_id, author_contact_id, author_name, message, admin_seen) VALUES (30, 10, 1, 'Lena <Hofmann>', 'Wann geht es los?', 0)");
$pdo->exec("INSERT INTO project_comments (id, task_id, author_contact_id, author_name, message, admin_seen) VALUES (31, 10, NULL, 'Wir', 'Montag', 0)");

$liste = portal_aktivitaeten($pdo);
$n     = portal_aktivitaeten_zaehlen($liste);
$keys  = array_column($liste, 'schluessel');

pruefe(in_array('upload:1', $keys, true), 'Upload in Projekt ohne Hauptkontakt erscheint');
pruefe(!in_array('upload:2', $keys, true), 'eigener Upload erscheint nicht');
pruefe(in_array('approval:20', $keys, true), 'Freigabe in Projekt ohne Hauptkontakt erscheint');
pruefe(in_array('feedback:11', $keys, true), 'Feedback in Projekt ohne Hauptkontakt erscheint');
pruefe($n['ms_comment'] === 26, 'alle 26 Kunden-Kommentare, keine Grenze bei 20 (ist ' . $n['ms_comment'] . ')');
pruefe(in_array('ms_comment:900', $keys, true), 'Kommentar zu geloeschtem Meilenstein erscheint');
pruefe(in_array('project_comment:30', $keys, true), 'Beitrag zur Projekt-Diskussion erscheint');
pruefe(!in_array('project_comment:31', $keys, true), 'eigener Diskussionsbeitrag erscheint nicht');

$upload = $liste[array_search('upload:1', $keys, true)];
pruefe($upload['kunde'] === 'Marc', 'Verfasser ist der Beteiligte, nicht der (fehlende) Hauptkontakt');
pruefe($upload['task_id'] === 11, 'Projektnummer fuer den Sprunglink');
$verwaist = $liste[array_search('ms_comment:900', $keys, true)];
pruefe($verwaist['titel'] === 'Gelöschter Meilenstein', 'verwaister Kommentar beschriftet');

// Liste und Zaehler muessen uebereinstimmen - sonst steht das Abzeichen
// auf einer Zahl, die man in der Kachel nicht findet.
$sidebar = (int) $pdo->query("SELECT (SELECT COUNT(*) FROM client_assets WHERE dashboard_seen=0 AND (uploaded_by IS NULL OR uploaded_by='client')) + (SELECT COUNT(*) FROM task_milestones WHERE approved_at IS NOT NULL AND approval_seen=0) + (SELECT COUNT(*) FROM tasks WHERE deleted_at IS NULL AND client_feedback IS NOT NULL AND client_feedback!='' AND feedback_seen=0)")->fetchColumn()
         + (int) $pdo->query("SELECT COUNT(*) FROM milestone_comments WHERE author='client' AND admin_seen=0")->fetchColumn()
         + (int) $pdo->query("SELECT COUNT(*) FROM project_comments WHERE author_contact_id IS NOT NULL AND admin_seen=0")->fetchColumn();
pruefe(count($liste) === $sidebar, "Kachel zeigt so viele wie die Seitenleiste zaehlt ($sidebar)");

// Darstellung: Werte maskiert, auch in den data-Attributen.
ob_start(); portal_aktivitaeten_rendern($liste); $html = ob_get_clean();
pruefe(strpos($html, 'data-pa-kunde="Lena &lt;Hofmann&gt;"') !== false, 'Kunde im data-Attribut maskiert');
pruefe(strpos($html, '<Hofmann>') === false, 'Kunde nie roh im Markup');
pruefe(strpos($html, 'href="tasks?highlight=11#task-11"') !== false, 'Link springt zum Projekt');
pruefe(substr_count($html, 'class="form-check-input pa-check') === count($liste), 'jede Zeile hat eine Auswahl');

// Ausblenden: gesammelt, mit Unsinn dazwischen.
$n_aus = portal_aktivitaeten_ausblenden($pdo, ['upload:1', 'project_comment:30', 'ms_comment:900',
    'tasks:10', 'upload:abc', "upload:1 OR 1=1", ['x'], 'feedback:0', 'upload:1']);
pruefe($n_aus === 3, "genau drei ausgeblendet (ist $n_aus)");
$nachher = array_column(portal_aktivitaeten($pdo), 'schluessel');
pruefe(!in_array('upload:1', $nachher, true) && !in_array('project_comment:30', $nachher, true), 'ausgeblendete sind weg');
pruefe(in_array('approval:20', $nachher, true) && in_array('feedback:11', $nachher, true), 'andere bleiben stehen');
pruefe((int) $pdo->query("SELECT admin_seen FROM project_comments WHERE id = 31")->fetchColumn() === 0, 'eigener Beitrag unberuehrt');
pruefe((int) $pdo->query("SELECT COUNT(*) FROM tasks")->fetchColumn() === 2, 'unbekannte Art loest nichts aus');

// Grenze: mehr als 500 Schluessel werden abgeschnitten.
$viele = [];
for ($i = 0; $i < 600; $i++) $viele[] = 'ms_comment:' . (100000 + $i);
pruefe(portal_aktivitaeten_ausblenden($pdo, $viele) === 0, '600 unbekannte Schluessel laufen ohne Fehler');

// Alle ausblenden.
portal_aktivitaeten_ausblenden($pdo, array_column(portal_aktivitaeten($pdo), 'schluessel'));
pruefe(portal_aktivitaeten($pdo) === [], 'Alle ausblenden leert die Liste');
ob_start(); portal_aktivitaeten_rendern([]); $leer = ob_get_clean();
pruefe(strpos($leer, 'Nichts Offenes aus dem Portal.') !== false, 'leerer Zustand');

echo "\n";
if ($fehler === 0) { echo "OK: $ok Pruefungen bestanden.\n"; exit(0); }
echo "FEHLGESCHLAGEN: $fehler von " . ($ok + $fehler) . "\n";
exit(1);
