<?php
/**
 * Rendert documents.php wirklich - gegen den SQLite-Spiegel.
 * Aufruf: php tools/test_documents_render.php
 *
 * test_documents.php prueft die Fachlogik. Ob die Seite selbst laeuft -
 * Liste, Detail in jedem Status, Unterschriftenzeile, Schrittleiste,
 * Protokoll - sieht nur ein echter Durchlauf. Ersetzt werden wie in
 * test_tasks_render.php nur die Zeilen, die MySQL oder eine Sitzung
 * braeuchten.
 *
 * Mit SHOT=1 landet jedes Markup zusaetzlich als _shot_doc_<name>.html
 * im Wurzelverzeichnis (fuer Screenshots; nicht einchecken).
 */
require_once __DIR__ . '/lib_sqlite_mirror.php';

$wurzel = dirname(__DIR__);
$fehler = 0;

define('COMPANY_SHORT', 'Testfirma');
define('COMPANY_NAME',  'Testfirma GmbH');
define('COLOR_PRIMARY', '#149ddd');
define('COLOR_SIDEBAR', '#040b14');
define('DEMO_MODE',     false);
define('APP_NAME',      'Testpanel');
define('ADMIN_EMAIL',   'admin@example.test');
define('MAIN_WEBSITE',  'https://example.test');
define('SUPPORT_EMAIL', 'support@example.test');

$EINSTELLUNGEN = [];
function setting(string $key, string $default = ''): string {
    global $EINSTELLUNGEN;
    return $EINSTELLUNGEN[$key] ?? $default;
}
function asset(string $pfad): string { return $pfad; }
function csrf_token(): string { return 'testtoken'; }
function csrf_field(): string { return ''; }
function csrf_check(): void {}
function mail_versenden(array $opt): array { return ['ok' => true, 'error' => '']; }

$_SESSION = ['admin_id' => 1, 'admin_role' => 'admin', 'admin_name' => 'Test'];

require_once $wurzel . '/includes/demo.php';
require_once $wurzel . '/includes/i18n.php';
require_once $wurzel . '/includes/logging.php';
require_once $wurzel . '/includes/mail_log.php';
require_once $wurzel . '/includes/upload_helper.php';
require_once $wurzel . '/includes/users.php';
require_once $wurzel . '/includes/documents.php';

$pdo = new SqliteSpiegelPDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
foreach (nach_sqlite(file_get_contents($wurzel . '/install/schema.sql')) as $anweisung) {
    $pdo->exec($anweisung);
}

/** Fuehrt documents.php aus und gibt das Markup zurueck. */
function seite_rendern(PDO $pdo, array $get): string
{
    $wurzel = dirname(__DIR__);
    $quelle = file_get_contents($wurzel . '/documents.php');
    $quelle = preg_replace(
        '/^require_once .*(config\.php|auth\.php|logging\.php|mail_log\.php|upload_helper\.php|documents\.php).*$/m',
        '// (im Test ersetzt)',
        $quelle
    );
    $quelle = str_replace("require 'includes/", "require '" . $wurzel . "/includes/", $quelle);
    // dok_zurueck() steht auf oberster Ebene - beim zweiten Rendern
    // faellt die Definition weg (gleich viele Leerzeilen, damit
    // Zeilennummern in Fehlermeldungen stimmen).
    if (function_exists('dok_zurueck')) {
        $quelle = preg_replace_callback(
            '/^function dok_zurueck\(.*?\n\}\n/ms',
            fn($m) => str_repeat("\n", substr_count($m[0], "\n")),
            $quelle,
            1
        );
    }

    $_GET = $get;
    $_POST = [];
    $_SERVER['REQUEST_METHOD'] = 'GET';
    $_SERVER['SCRIPT_NAME'] = '/documents.php';
    $_SERVER['REQUEST_URI'] = '/documents';
    $_SERVER['QUERY_STRING'] = http_build_query($get);

    $tmp = tempnam(sys_get_temp_dir(), 'dok') . '.php';
    file_put_contents($tmp, $quelle);
    $ausfuehren = static function (string $datei, PDO $pdo): string {
        ob_start();
        try { include $datei; } catch (Throwable $e) { ob_end_clean(); throw $e; }
        return (string) ob_get_clean();
    };
    try { return $ausfuehren($tmp, $pdo); } finally { @unlink($tmp); }
}

function pruefe(PDO $pdo, array $get, string $name): ?string
{
    global $fehler;
    $gesammelt = [];
    set_error_handler(function ($nr, $text, $datei, $zeile) use (&$gesammelt) {
        $gesammelt[] = "$text (Zeile $zeile)";
        return true;
    });
    try {
        $html = seite_rendern($pdo, $get);
    } catch (Throwable $e) {
        restore_error_handler();
        echo "FEHLER [$name]: " . $e->getMessage() . ' in ' . basename($e->getFile()) . ':' . $e->getLine() . "\n";
        $fehler++;
        return null;
    }
    restore_error_handler();
    foreach ($gesammelt as $m) { echo "FEHLER [$name]: $m\n"; $fehler++; }
    if (getenv('SHOT')) {
        file_put_contents(dirname(__DIR__) . '/_shot_doc_' . preg_replace('/\W+/', '_', $name) . '.html', $html);
    }
    return $html;
}
function enthaelt(?string $html, string $text, string $name): void
{
    global $fehler;
    if ($html === null) return;
    if (strpos($html, $text) === false) { echo "FEHLER [$name]: erwartet, aber nicht gefunden: $text\n"; $fehler++; }
}
function enthaelt_nicht(?string $html, string $text, string $name): void
{
    global $fehler;
    if ($html === null) return;
    if (strpos($html, $text) !== false) { echo "FEHLER [$name]: darf nicht vorkommen: $text\n"; $fehler++; }
}

// 1. Leer
$html = pruefe($pdo, [], 'leer');
enthaelt($html, 'Noch keine Dokumente vorhanden.', 'leer');
enthaelt($html, 'data-bs-target="#newDocModal"', 'leer: Anlegen-Knopf');
$html = pruefe($pdo, ['status' => 'sent'], 'leer gefiltert');
enthaelt($html, 'Keine Dokumente mit diesem Status.', 'leer gefiltert');

// 2. Daten: ein Entwurf ohne Empfaenger, eine gesendete NDA (Firma hat
// unterschrieben, Kundin offen, ein Empfaenger zur Kenntnis), ein
// abgeschlossener und ein abgelehnter Vertrag.
$pdo->exec("INSERT INTO users (id, email, password_hash, name, role) VALUES (1, 'k@example.test', 'x', 'Katrin', 'admin')");
$pdo->exec("INSERT INTO contacts (id, name, email, company, portal_token) VALUES
            (1, 'Lena Hofmann', 'lena@example.test', 'Hofmann <Studio>', '" . str_repeat('a', 64) . "'),
            (2, 'Tom Berger', 'tom@example.test', NULL, '" . str_repeat('b', 64) . "')");
$sha = str_repeat('ab', 32);
$pdo->exec("INSERT INTO documents (id, doc_number, title, kind, source, status, language, body, created_at) VALUES
            (1, 'DOK-2026-001', 'Entwurf ohne Empfänger', 'contract', 'editor', 'draft', 'de', '# Vertrag' || char(10) || char(10) || 'Zwischen {{kunde}} und uns.', '2026-06-10 09:00:00')");
$pdo->exec("INSERT INTO documents (id, doc_number, title, kind, source, status, language, body, content_snapshot, base_path, base_sha256, message, admin_signature_required, sent_at, created_at) VALUES
            (2, 'DOK-2026-002', 'Geheimhaltung <Relaunch>', 'nda', 'editor', 'sent', 'de', 'x', '# NDA' || char(10) || char(10) || 'Vertraulich.', 'uploads/documents/2_base.pdf', '$sha', 'Bitte bis Freitag.', 1, '2026-06-12 10:00:00', '2026-06-11 09:00:00'),
            (3, 'DOK-2026-003', 'AVV', 'dpa', 'editor', 'completed', 'de', 'x', '# AVV', 'uploads/documents/3_base.pdf', '$sha', '', 0, '2026-06-01 10:00:00', '2026-06-01 09:00:00'),
            (4, 'DOK-2026-004', 'Rahmenvertrag', 'contract', 'upload', 'declined', 'de', '', '', 'uploads/documents/4_base.pdf', '$sha', '', 0, '2026-06-05 10:00:00', '2026-06-05 09:00:00')");
$pdo->exec("UPDATE documents SET completed_at = '2026-06-02 11:00:00' WHERE id = 3");
$pdo->exec("INSERT INTO document_signers (document_id, party, contact_id, role, sort_order, name, typed_name, email, status, signed_at, decline_reason) VALUES
            (2, 'admin',   NULL, 'signer', 0, 'Testfirma GmbH', 'Max Admin', NULL, 'signed', '2026-06-12 09:55:00', NULL),
            (2, 'contact', 1,    'signer', 1, 'Lena Hofmann', NULL, 'lena@example.test', 'viewed', NULL, NULL),
            (2, 'contact', 2,    'cc',     2, 'Tom Berger', NULL, 'tom@example.test', 'pending', NULL, NULL),
            (3, 'contact', 1,    'signer', 1, 'Lena Hofmann', NULL, 'lena@example.test', 'signed', '2026-06-02 11:00:00', NULL),
            (4, 'contact', 2,    'signer', 1, 'Tom Berger', NULL, 'tom@example.test', 'declined', NULL, 'Laufzeit')");
foreach ([['created', 'Test', '', '2026-06-11 09:00:00'], ['signed', 'Max Admin', '', '2026-06-12 09:55:00'],
          ['sent', 'Test', 'Lena Hofmann, Tom Berger', '2026-06-12 10:00:00']] as [$_e, $_a, $_d, $_t]) {
    $GLOBALS['dok_uhr'] = $_t;
    dok_ereignis($pdo, 2, $_e, ['actor' => $_a, 'detail' => $_d]);
}

// 3. Liste
$html = pruefe($pdo, [], 'liste');
enthaelt($html, 'Geheimhaltung &lt;Relaunch&gt;', 'liste: Titel maskiert');
enthaelt($html, 'class="dok-parteien dok-parteien-kompakt"', 'liste: Unterschriftenzeile');
enthaelt($html, 'Wartet auf Lena Hofmann', 'liste: naechster Schritt gesendet');
enthaelt_nicht($html, 'Wartet auf Lena Hofmann, Tom Berger', 'liste: Kenntnis-Empfaenger wartet nicht');
enthaelt($html, 'Empfänger hinzufügen', 'liste: naechster Schritt Entwurf');
enthaelt($html, 'Abgeschlossen am 02.06.2026', 'liste: abgeschlossen mit Datum');
enthaelt($html, 'Abgelehnt von Tom Berger', 'liste: abgelehnt von');
enthaelt($html, 'bi-shield-lock', 'liste: Symbol fuer NDA');
$html = pruefe($pdo, ['status' => 'completed'], 'liste gefiltert');
enthaelt($html, 'AVV', 'liste gefiltert: Treffer');
enthaelt_nicht($html, 'Rahmenvertrag', 'liste gefiltert: nur der Status');

// 4. Detail je Status
$html = pruefe($pdo, ['id' => 1], 'detail entwurf');
enthaelt($html, 'aria-current="step"', 'detail entwurf: aktueller Schritt');
enthaelt($html, 'Nächster Schritt:', 'detail entwurf: naechster Schritt');
enthaelt($html, 'class="dok-blatt"', 'detail entwurf: Papierblatt');
enthaelt($html, 'name="role"', 'detail entwurf: Rollenauswahl');

$html = pruefe($pdo, ['id' => 2], 'detail gesendet');
enthaelt($html, 'is-signed', 'detail gesendet: Firma unterschrieben');
enthaelt($html, 'is-viewed', 'detail gesendet: Kundin angesehen');
enthaelt($html, 'is-cc', 'detail gesendet: Kenntnis-Empfaenger');
enthaelt($html, 'class="dok-zeit"', 'detail gesendet: Protokoll als Zeitleiste');
enthaelt($html, 'Bitte bis Freitag.', 'detail gesendet: Nachricht');
enthaelt_nicht($html, 'name="role"', 'detail gesendet: keine Empfaenger mehr hinzufuegen');

$html = pruefe($pdo, ['id' => 3], 'detail abgeschlossen');
enthaelt($html, 'document_final', 'detail abgeschlossen: unterschriebenes PDF');
enthaelt_nicht($html, 'aria-current="step"', 'detail abgeschlossen: alle Schritte erledigt');

$html = pruefe($pdo, ['id' => 4], 'detail abgelehnt');
enthaelt($html, 'is-failed', 'detail abgelehnt: letzter Schritt rot');
enthaelt($html, 'Laufzeit', 'detail abgelehnt: Grund');

$html = pruefe($pdo, ['id' => 999], 'detail fehlt');
enthaelt($html, 'Dokument nicht gefunden.', 'detail fehlt');

if ($fehler === 0) {
    echo "OK: documents.php rendert in allen geprueften Zustaenden ohne Fehler.\n";
    exit(0);
}
echo "\nFEHLGESCHLAGEN: $fehler Beanstandung(en).\n";
exit(1);
