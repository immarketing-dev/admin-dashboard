<?php
/**
 * Rendert contacts.php wirklich - gegen den SQLite-Spiegel.
 * Aufruf: php tools/test_contacts_render.php
 *
 * Geprueft werden beide Ansichten (Karten und Liste): dass sie ohne
 * Warnung laufen, Namen maskieren und keinen PIN-Hash oder Portal-Token
 * ins Markup schreiben. Ersetzt werden nur die Zeilen, die MySQL, eine
 * Sitzung oder den Mailer braeuchten - wie in test_tasks_render.php.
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

function setting(string $key, string $default = ''): string { return $default; }
function asset(string $pfad): string { return $pfad; }
function csrf_token(): string { return 'testtoken'; }
function csrf_field(): string { return ''; }
function csrf_check(): void {}

$_SESSION = ['admin_id' => 1, 'admin_role' => 'admin', 'admin_name' => 'Test'];
$_SERVER['HTTP_HOST'] = 'panel.example.test';

require_once $wurzel . '/includes/demo.php';
require_once $wurzel . '/includes/i18n.php';
require_once $wurzel . '/includes/logging.php';
require_once $wurzel . '/includes/mail_log.php';
require_once $wurzel . '/includes/mail_templates.php';
require_once $wurzel . '/includes/filter_state.php';
require_once $wurzel . '/includes/users.php';
require_once $wurzel . '/includes/portal_domain.php';

$pdo = new SqliteSpiegelPDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
foreach (nach_sqlite(file_get_contents($wurzel . '/install/schema.sql')) as $anweisung) {
    $pdo->exec($anweisung);
}

/** Fuehrt contacts.php aus und gibt das Markup zurueck. */
function seite_rendern(PDO $pdo, array $get): string
{
    $wurzel = dirname(__DIR__);
    $quelle = file_get_contents($wurzel . '/contacts.php');
    $quelle = preg_replace(
        '/^require_once .*(config\.php|auth\.php|autoload\.php|logging\.php|mail_log\.php|mail_templates\.php|filter_state\.php).*$/m',
        '// (im Test ersetzt)',
        $quelle
    );
    $quelle = str_replace("require 'includes/", "require '" . $wurzel . "/includes/", $quelle);
    $quelle = str_replace("require_once 'includes/", "require_once '" . $wurzel . "/includes/", $quelle);
    $quelle = str_replace("__DIR__ . '/includes/", "'" . $wurzel . "/includes/", $quelle);

    $_GET = $get;
    $_POST = [];
    $_SERVER['REQUEST_METHOD'] = 'GET';
    $_SERVER['SCRIPT_NAME'] = '/contacts.php';
    $_SERVER['REQUEST_URI'] = '/contacts';
    $_SERVER['QUERY_STRING'] = http_build_query($get);

    $tmp = tempnam(sys_get_temp_dir(), 'kon') . '.php';
    file_put_contents($tmp, $quelle);
    $ausfuehren = static function (string $datei, PDO $pdo): string {
        $stufe = ob_get_level();
        ob_start();
        try { include $datei; } catch (Throwable $e) { while (ob_get_level() > $stufe) ob_end_clean(); throw $e; }
        $html = '';
        while (ob_get_level() > $stufe) $html = ob_get_clean() . $html;
        return $html;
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

// 1. Leer, beide Ansichten
enthaelt(pruefe($pdo, [], 'leer'), 'Keine Kontakte für diese Suchkriterien gefunden.', 'leer');
$html = pruefe($pdo, ['view' => 'list'], 'leer liste');
enthaelt($html, 'Keine Kontakte für diese Suchkriterien gefunden.', 'leer liste: Hinweis');
enthaelt_nicht($html, 'list-table', 'leer liste: keine leere Tabelle');
$_COOKIE = [];

// 2. Daten
$pdo->exec("INSERT INTO contacts (name, company, email, phone, zip, city, contact_type, portal_token, portal_pin)
            VALUES ('Lena <b>Hofmann</b>', 'Hofmann & Partner', 'lena@example.test', '+49 89 1', '80331', 'München', 'Kunde', 'geheimertoken123', '\$2y\$10\$pinhashpinhash')");
$lena = (int) $pdo->lastInsertId();
$pdo->exec("INSERT INTO contacts (name, contact_type) VALUES ('Marc Krüger', 'Interessent')");
$marc = (int) $pdo->lastInsertId();

foreach (['cards' => 'karten', 'list' => 'liste'] as $art => $name) {
    $html = pruefe($pdo, ['view' => $art], $name);
    enthaelt($html, 'Lena &lt;b&gt;Hofmann&lt;/b&gt;', "$name: Name maskiert");
    enthaelt_nicht($html, '<b>Hofmann', "$name: Name nie roh");
    enthaelt_nicht($html, 'pinhash', "$name: kein PIN-Hash im Markup");
    enthaelt_nicht($html, '"portal_token"', "$name: kein Token-Feld im Bearbeiten-JSON");
    enthaelt($html, 'id="del_form_' . $marc . '"', "$name: Loeschen");
    enthaelt($html, 'value="gdpr_export"', "$name: Datenauskunft");
    enthaelt($html, 'value="generate_token"', "$name: Portal erstellen fuer Marc");
    enthaelt($html, "openQR(", "$name: QR fuer Lena");
    enthaelt($html, 'view-switch', "$name: Umschalter");
}
$_COOKIE = [];

$html = pruefe($pdo, ['view' => 'list'], 'liste');
enthaelt($html, 'list-table', 'liste: Tabelle');
enthaelt($html, 'id="contact-' . $lena . '"', 'liste: Zeile mit Kennung');
enthaelt($html, '80331 München', 'liste: Ort');
enthaelt($html, 'href="mailto:lena@example.test"', 'liste: Mail-Link');

$html = pruefe($pdo, ['view' => 'list', 'type' => 'Interessent'], 'liste filter');
enthaelt($html, 'id="contact-' . $marc . '"', 'liste filter: Marc');
enthaelt_nicht($html, 'id="contact-' . $lena . '"', 'liste filter: Lena nicht');
enthaelt($html, 'contacts?type=Interessent&amp;view=cards', 'liste filter: Umschalter behaelt Filter');

enthaelt(pruefe($pdo, [], 'liste gemerkt'), 'list-table', 'liste gemerkt: Cookie wirkt');
$_COOKIE = [];
enthaelt_nicht(pruefe($pdo, ['view' => '<x>'], 'unsinn'), 'list-table', 'unsinn: Karten als Vorgabe');

if ($fehler === 0) { echo "OK: contacts.php rendert Karten- und Listenansicht ohne Fehler.\n"; exit(0); }
echo "\nFEHLGESCHLAGEN: $fehler Beanstandung(en).\n";
exit(1);
