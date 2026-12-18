<?php
/**
 * Rendert mail.php wirklich - gegen den SQLite-Spiegel, im Demo-Modus.
 * Aufruf: php tools/test_mail_render.php
 *
 * Die Demo hat keinen Mailserver; mailbox.php liest dort alles aus der
 * Datenbank. Damit laeuft der ECHTE Quelltext der Seite ohne Netz durch:
 * Liste, Lesebereich, Schreiben, Antworten, Weiterleiten, Entwurf. Ein
 * Dreher in der Vorbelegung waere im Browser eine weisse Seite, und kein
 * anderer Test saehe ihn.
 *
 * Wichtigster Fall: Skript aus einer Mail darf im srcdoc des iframes
 * nicht auftauchen, und das iframe darf kein allow-scripts tragen.
 *
 * Ein zweiter Lauf (Kindprozess, ohne Demo und ohne Postfach) prueft den
 * Hinweis "noch kein Postfach eingerichtet".
 */

require_once __DIR__ . '/lib_sqlite_mirror.php';

$wurzel = dirname(__DIR__);
$leer   = ($argv[1] ?? '') === '--leer';

define('APP_NAME',      'Testpanel');
define('BASE_URL',      'https://panel.example.com');
define('COMPANY_NAME',  'Testfirma GmbH');
define('COMPANY_SHORT', 'Testfirma');
define('COLOR_PRIMARY', '#149ddd');
define('COLOR_SIDEBAR', '#040b14');
define('ADMIN_EMAIL',   'admin@example.com');
define('SUPPORT_EMAIL', 'support@example.com');
define('MAIN_WEBSITE',  'https://example.com');
define('DEMO_MODE',     !$leer);
define('SSO_ENABLED',   false);
define('SMTP_HOST',     '');
define('SMTP_PORT',     587);
define('SMTP_USER',     '');
define('SMTP_PASS',     '');

$EINSTELLUNGEN = [];
function setting(string $key, string $default = ''): string { return $GLOBALS['EINSTELLUNGEN'][$key] ?? $default; }
function asset(string $pfad): string { return $pfad; }
function csrf_token(): string { return 'testtoken'; }
function csrf_field(): string { return ''; }
function csrf_check(): void {}

require_once $wurzel . '/includes/migrations.php';
require_once $wurzel . '/includes/logging.php';
require_once $wurzel . '/includes/demo.php';
require_once $wurzel . '/includes/i18n.php';
require_once $wurzel . '/includes/users.php';

$_SESSION = ['admin_id' => 1, 'admin_email' => 'admin@example.com', 'admin_role' => 'admin'];

$pdo = new SqliteSpiegelPDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
foreach (nach_sqlite(file_get_contents($wurzel . '/install/schema.sql')) as $a) $pdo->exec($a);
$pdo->exec("INSERT INTO users (id, email, password_hash, name, role, is_active) VALUES (1, 'admin@example.com', 'x', 'Test', 'admin', 1)");
$pdo->exec("INSERT INTO contacts (name, email) VALUES ('Lena Hofmann', 'l.hofmann@hofmann.example')");

$EINSTELLUNGEN['mailbox_signature'] = '<p>Gruss<br>Testfirma</p>';

$f = [];
foreach ([['INBOX', 'inbox'], ['Papierkorb', 'trash'], ['Entw&APw-rfe', 'drafts'], ['Gesendete Objekte', 'sent']] as [$n, $r]) {
    $pdo->prepare('INSERT INTO mail_folders (name, display_name, special_use, uidvalidity) VALUES (?,?,?,1)')->execute([$n, $n, $r]);
    $f[$r] = (int) $pdo->lastInsertId();
}
$ins = $pdo->prepare('INSERT INTO mail_messages (folder_id, uid, uidvalidity, message_id, from_name, from_email, to_list, cc_list, reply_to, subject, sent_at, is_seen, has_attachments, demo_body_html, demo_body_text, demo_attachments, refs)'
    . ' VALUES (?,?,1,?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
$ins->execute([$f['inbox'], 1, 'm1@x.example', 'Lena Hofmann', 'l.hofmann@hofmann.example',
    json_encode([['Test', 'hallo@testfirma.example'], ['Kollege', 'k@hofmann.example']]), json_encode([['Dritte', 'd@hofmann.example']]), '[]',
    'Unterlagen <Q4> & mehr', date('Y-m-d H:i:s'), 0, 1,
    '<p>Hallo <b>Welt</b></p><script>alert("x")</script><img src=x onerror="alert(1)"><a href="javascript:alert(1)">k</a>', 'Hallo Welt',
    json_encode([['name' => 'Liste.txt', 'size' => 20, 'content' => 'abc']]), '<m0@x.example>']);
$ins->execute([$f['trash'], 2, 'm2@x.example', 'Alt', 'alt@x.example', '[]', '[]', '[]', 'Weg damit', '2026-01-01 10:00:00', 1, 0, '', 'x', '[]', '']);
$ins->execute([$f['drafts'], 3, 'm3@x.example', 'Test', 'hallo@testfirma.example', json_encode([['Lena Hofmann', 'l.hofmann@hofmann.example']]), '[]', '[]', 'Entwurf Wartung', '2026-01-02 10:00:00', 1, 0, '<p>Angefangen</p>', '', '[]', '']);

function seite(PDO $pdo, array $get): string
{
    $wurzel = dirname(__DIR__);
    $q = file_get_contents($wurzel . '/mail.php');
    $q = preg_replace('/^require_once .*(config\.php|auth\.php).*$/m', '// (im Test ersetzt)', $q);
    $q = str_replace(["require 'includes/", "require_once 'includes/"], ["require '$wurzel/includes/", "require_once '$wurzel/includes/"], $q);
    $q = str_replace('__DIR__', var_export($wurzel, true), $q);
    $_GET = $get;
    $_POST = [];
    $_SERVER['REQUEST_METHOD'] = 'GET';
    $_SERVER['SCRIPT_NAME'] = '/mail.php';
    $_SERVER['REQUEST_URI'] = '/mail';
    $_SERVER['QUERY_STRING'] = http_build_query($get);
    $tmp = tempnam(sys_get_temp_dir(), 'mail') . '.php';
    file_put_contents($tmp, $q);
    ob_start();
    try {
        (static function (string $d, PDO $pdo) { include $d; })($tmp, $pdo);
    } finally {
        $html = (string) ob_get_clean();
        @unlink($tmp);
    }
    return $html;
}

$fehler = 0;
function pruefe(bool $ok, string $text): void {
    global $fehler;
    echo ($ok ? 'PASS  ' : 'FAIL  ') . $text . "\n";
    if (!$ok) $fehler++;
}
function rendern(PDO $pdo, array $get, string $name): string {
    global $fehler;
    $warn = [];
    set_error_handler(function ($nr, $t, $d, $z) use (&$warn) { $warn[] = "$t (Zeile $z)"; return true; });
    try {
        $html = seite($pdo, $get);
    } catch (Throwable $e) {
        restore_error_handler();
        echo "FAIL  [$name] " . get_class($e) . ': ' . $e->getMessage() . ' (' . basename($e->getFile()) . ':' . $e->getLine() . ")\n";
        $fehler++;
        return '';
    }
    restore_error_handler();
    pruefe($warn === [], "[$name] ohne Warnungen" . ($warn ? ': ' . implode('; ', array_slice($warn, 0, 3)) : ''));
    return $html;
}

if ($leer) {
    $GLOBALS['EINSTELLUNGEN'] = [];
    $h = rendern($pdo, [], 'ohne Postfach');
    pruefe(strpos($h, 'settings?tab=mailbox') !== false, 'ohne Postfach: Link zur Einrichtung');
    pruefe(strpos($h, '<div class="mail-wrap') === false, 'ohne Postfach: keine Ordnerspalten');
    exit($fehler === 0 ? 0 : 1);
}

// ── Liste ───────────────────────────────────────────────────────────
$h = rendern($pdo, ['folder' => $f['inbox']], 'Liste');
pruefe(strpos($h, 'Posteingang') !== false && strpos($h, 'Papierkorb') !== false, 'Ordnerspalte mit Sonderordnern');
pruefe(strpos($h, 'Unterlagen &lt;Q4&gt; &amp; mehr') !== false, 'Betreff maskiert in der Liste');
pruefe(strpos($h, 'mail-item unread') !== false, 'ungelesene Mail hervorgehoben');
pruefe(strpos($h, 'bi-paperclip') !== false, 'Anhangsymbol');

$h = rendern($pdo, ['folder' => $f['inbox'], 'q' => 'Unterlagen'], 'Suche');
pruefe(strpos($h, 'Unterlagen') !== false, 'Suche findet den Betreff');
$h = rendern($pdo, ['folder' => $f['inbox'], 'q' => 'gibtsnicht'], 'Suche ohne Treffer');
pruefe(strpos($h, 'Keine Treffer.') !== false, 'Suche ohne Treffer meldet das');

$h = rendern($pdo, ['folder' => $f['trash']], 'Papierkorb');
pruefe(strpos($h, 'value="empty_trash"') !== false, 'Papierkorb bietet "leeren" an');

// ── Lesen ───────────────────────────────────────────────────────────
$h = rendern($pdo, ['folder' => $f['inbox'], 'uid' => 1], 'Lesen');
preg_match('/<iframe class="mail-read-frame"([^>]*)>/', $h, $m);
$iframe = $m[1] ?? '';
pruefe($iframe !== '' && strpos($iframe, 'sandbox="allow-popups allow-popups-to-escape-sandbox"') !== false, 'iframe mit sandbox');
pruefe($iframe !== '' && strpos($iframe, 'allow-scripts') === false && strpos($iframe, 'allow-same-origin') === false, 'sandbox ohne allow-scripts und ohne allow-same-origin');
$srcdoc = html_entity_decode((string) (preg_match('/srcdoc="([^"]*)"/', $iframe, $s) ? $s[1] : ''), ENT_QUOTES, 'UTF-8');
pruefe(strpos($srcdoc, 'Hallo <b>Welt</b>') !== false, 'Inhalt der Mail im iframe');
pruefe(stripos($srcdoc, '<script') === false && stripos($srcdoc, 'onerror') === false && stripos($srcdoc, 'javascript:') === false, 'kein Skript, kein Ereignis, kein javascript: im iframe');
pruefe(strpos($h, 'download=1') !== false && strpos($h, 'Liste.txt') !== false, 'Anhang als Download-Link');
pruefe(strpos($h, 'compose=reply') !== false && strpos($h, 'compose=forward') !== false, 'Antworten und Weiterleiten angeboten');

// ── Schreiben ───────────────────────────────────────────────────────
$h = rendern($pdo, ['folder' => $f['inbox'], 'compose' => 'new'], 'Neu');
pruefe(strpos($h, 'id="mailBody"') !== false && strpos($h, 'Gruss') !== false, 'Neue Mail: Editor mit Signatur');
pruefe(strpos($h, 'ckeditor.js') !== false, 'CKEditor eingebunden');

$h = rendern($pdo, ['folder' => $f['inbox'], 'compose' => 'reply', 'src_folder' => $f['inbox'], 'src_uid' => 1], 'Antworten');
pruefe(strpos($h, 'l.hofmann@hofmann.example') !== false && strpos($h, 'value="Re: Unterlagen &lt;Q4&gt; &amp; mehr"') !== false, 'Antwort: Empfaenger und Re:-Betreff');
pruefe(strpos($h, 'name="in_reply_to" value="m1@x.example"') !== false, 'Antwort: In-Reply-To gesetzt');
pruefe(strpos($h, 'k@hofmann.example') === false, 'Antworten (nicht allen): keine weiteren Empfaenger');
$body = html_entity_decode((string) (preg_match('/<textarea name="body"[^>]*>(.*?)<\/textarea>/s', $h, $b) ? $b[1] : ''), ENT_QUOTES, 'UTF-8');
pruefe(strpos($body, '<blockquote>') !== false && stripos($body, '<script') === false, 'Zitat ohne Skript');

$h = rendern($pdo, ['folder' => $f['inbox'], 'compose' => 'replyall', 'src_folder' => $f['inbox'], 'src_uid' => 1], 'Allen antworten');
pruefe(strpos($h, 'k@hofmann.example') !== false && strpos($h, 'd@hofmann.example') !== false, 'Allen antworten: Mitempfaenger im Cc');

$h = rendern($pdo, ['folder' => $f['inbox'], 'compose' => 'forward', 'src_folder' => $f['inbox'], 'src_uid' => 1], 'Weiterleiten');
pruefe(strpos($h, 'value="Fwd: Unterlagen') !== false && strpos($h, 'name="fwd_parts[]" value="demo0"') !== false, 'Weiterleiten: Fwd:-Betreff und Anhang vorausgewaehlt');

$h = rendern($pdo, ['folder' => $f['drafts'], 'compose' => 'draft', 'src_folder' => $f['drafts'], 'src_uid' => 3], 'Entwurf');
pruefe(strpos($h, 'value="Entwurf Wartung"') !== false && strpos($h, 'name="draft_uid" value="3"') !== false, 'Entwurf fortsetzen');

$h = rendern($pdo, ['folder' => $f['drafts']], 'Entwuerfe-Liste');
pruefe(strpos($h, 'compose=draft') !== false, 'Entwuerfe oeffnen den Editor');

// ── Ohne Postfach (eigener Prozess: DEMO_MODE ist eine Konstante) ──
exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__FILE__) . ' --leer 2>&1', $aus, $code);
foreach ($aus as $z) echo $z . "\n";
if ($code !== 0) $fehler++;

echo $fehler === 0 ? "\nOK: mail.php rendert in allen Ansichten.\n" : "\n$fehler Pruefung(en) fehlgeschlagen.\n";
exit($fehler === 0 ? 0 : 1);
