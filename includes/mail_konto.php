<?php
/**
 * Das eine Postfach des Panels: Zugangsdaten, Absender, Ablage im
 * Gesendet-Ordner.
 *
 * Diese Datei lädt config.php auf JEDER Seite - sie muss deshalb leicht
 * bleiben. Der IMAP-Client (includes/imap.php) wird erst geholt, wenn
 * wirklich eine Verbindung gebraucht wird.
 *
 * Seit es das Postfach gibt, gilt für den Versand eine Reihenfolge:
 *   1. Postfach aus den Einstellungen, wenn vollständig eingerichtet,
 *   2. sonst SMTP aus der .env (wie bisher),
 *   3. sonst nichts - dann meldet jeder Versandweg den Fehler.
 * config.php legt die SMTP_*-Konstanten danach fest. So erreichen auch
 * die alten PHPMailer-Blöcke das neue Konto, ohne umgebaut zu werden.
 */

require_once __DIR__ . '/secret.php';

/**
 * Serverwerte verbreiteter Anbieter - die Auswahl im Einstellungs-Reiter
 * trägt sie ein. Öffentliche Angaben der Anbieter, keine Zugangsdaten.
 * Gmail verlangt ein App-Passwort, das normale Passwort wird abgelehnt.
 */
const MAILBOX_ANBIETER = [
    'IONOS'  => ['imap_host' => 'imap.ionos.de',  'imap_port' => 993, 'imap_security' => 'ssl', 'smtp_host' => 'smtp.ionos.de',  'smtp_port' => 465],
    'Strato' => ['imap_host' => 'imap.strato.de', 'imap_port' => 993, 'imap_security' => 'ssl', 'smtp_host' => 'smtp.strato.de', 'smtp_port' => 465],
    'GMX'    => ['imap_host' => 'imap.gmx.net',   'imap_port' => 993, 'imap_security' => 'ssl', 'smtp_host' => 'mail.gmx.net',   'smtp_port' => 465],
    'WEB.DE' => ['imap_host' => 'imap.web.de',    'imap_port' => 993, 'imap_security' => 'ssl', 'smtp_host' => 'smtp.web.de',    'smtp_port' => 587],
    'Gmail'  => ['imap_host' => 'imap.gmail.com', 'imap_port' => 993, 'imap_security' => 'ssl', 'smtp_host' => 'smtp.gmail.com', 'smtp_port' => 465],
];

/** Erlaubte Werte für die IMAP-Verschlüsselung. 'none' gibt es nur in Tests. */
const MAILBOX_IMAP_SICHERHEIT = ['ssl', 'starttls'];

/**
 * Die Kontodaten aus den Einstellungen, Passwort entschlüsselt.
 * null, wenn kein vollständiges Konto da ist oder das Passwort sich nicht
 * entschlüsseln lässt (APP_KEY fehlt oder wurde geändert).
 */
function mailbox_konto(): ?array
{
    if (!function_exists('setting')) {
        return null;
    }
    $email = trim(setting('mailbox_email', ''));
    $host  = trim(setting('mailbox_imap_host', ''));
    $enc   = setting('mailbox_pass_enc', '');
    if ($email === '' || $host === '' || $enc === '') {
        return null;
    }
    $pass = secret_decrypt($enc);
    if ($pass === null) {
        return null;
    }
    $user = trim(setting('mailbox_user', ''));
    return [
        'name'          => setting('mailbox_name', ''),
        'email'         => $email,
        'user'          => $user !== '' ? $user : $email,
        'pass'          => $pass,
        'imap_host'     => $host,
        'imap_port'     => (int) setting('mailbox_imap_port', '993'),
        'imap_security' => setting('mailbox_imap_security', 'ssl'),
        'smtp_host'     => trim(setting('mailbox_smtp_host', '')),
        'smtp_port'     => (int) setting('mailbox_smtp_port', '465'),
        'signature'     => setting('mailbox_signature', ''),
    ];
}

function mailbox_eingerichtet(): bool
{
    return mailbox_konto() !== null;
}

/**
 * Woher der Versand seine Zugangsdaten nimmt.
 * @return array{host:string,user:string,pass:string,port:int,from:string,from_name:string,quelle:string}
 */
function mail_smtp_werte(): array
{
    $konto = mailbox_konto();
    if ($konto !== null && $konto['smtp_host'] !== '') {
        return [
            'host' => $konto['smtp_host'], 'user' => $konto['user'], 'pass' => $konto['pass'],
            'port' => $konto['smtp_port'], 'from' => $konto['email'],
            'from_name' => $konto['name'], 'quelle' => 'mailbox',
        ];
    }
    $host = function_exists('env') ? (string) env('SMTP_HOST', '') : '';
    return [
        'host' => $host,
        'user' => function_exists('env') ? (string) env('SMTP_USER', '') : '',
        'pass' => function_exists('env') ? (string) env('SMTP_PASS', '') : '',
        'port' => function_exists('env') ? (int) env('SMTP_PORT', '587') : 587,
        'from' => '', 'from_name' => '',
        'quelle' => $host !== '' ? 'env' : 'none',
    ];
}

/**
 * Die Absenderadresse für einen Versand.
 *
 * IONOS weist Mails ab, deren From nicht zum angemeldeten Postfach
 * gehört. Bisher stand dort ADMIN_EMAIL oder SMTP_USER - mit dem Postfach
 * muss es dessen Adresse sein. Ohne Postfach bleibt alles wie es war.
 */
function mail_absender(string $bisher): string
{
    $konto = mailbox_konto();
    return $konto !== null ? $konto['email'] : $bisher;
}

/**
 * Eine eingeloggte IMAP-Verbindung zum Postfach.
 * @throws ImapException|RuntimeException
 */
function mailbox_verbinden(?array $konto = null): ImapClient
{
    require_once __DIR__ . '/imap.php';
    $konto = $konto ?? mailbox_konto();
    if ($konto === null) {
        throw new RuntimeException('Kein Postfach eingerichtet.');
    }
    $client = new ImapClient($konto['imap_host'], (int) $konto['imap_port'], (string) $konto['imap_security']);
    $client->connect();
    $client->login($konto['user'], $konto['pass']);
    return $client;
}

/**
 * Prüft IMAP- und SMTP-Anmeldung, ohne etwas zu speichern.
 * @return array{ok:bool, imap:string, smtp:string}  leere Meldung = gelungen
 */
function mailbox_konto_pruefen(array $konto): array
{
    $imap = '';
    try {
        $c = mailbox_verbinden($konto);
        $c->logout();
    } catch (Throwable $e) {
        $imap = $e->getMessage() !== '' ? $e->getMessage() : get_class($e);
    }

    $smtp = '';
    if (trim((string) $konto['smtp_host']) === '') {
        $smtp = 'Kein SMTP-Server angegeben.';
    } else {
        try {
            require_once __DIR__ . '/../vendor/autoload.php';
            $m = new PHPMailer\PHPMailer\PHPMailer(true);
            $m->isSMTP();
            $m->Host       = $konto['smtp_host'];
            $m->Port       = (int) $konto['smtp_port'];
            $m->SMTPAuth   = true;
            $m->Username   = $konto['user'];
            $m->Password   = $konto['pass'];
            $m->SMTPSecure = ((int) $konto['smtp_port'] === 587) ? 'tls' : 'ssl';
            $m->Timeout    = 10;
            if (!$m->smtpConnect()) {
                $smtp = 'Anmeldung am SMTP-Server fehlgeschlagen.';
            }
            $m->smtpClose();
        } catch (Throwable $e) {
            $smtp = $e->getMessage() !== '' ? $e->getMessage() : get_class($e);
        }
    }
    return ['ok' => $imap === '' && $smtp === '', 'imap' => $imap, 'smtp' => $smtp];
}

/**
 * Name des Gesendet-Ordners auf dem Server, oder null.
 * Zuerst aus dem Spiegel (kein Netz), sonst einmal fragen.
 */
function mailbox_ordner_mit_rolle(ImapClient $c, string $rolle): ?string
{
    global $pdo;
    if ($pdo instanceof PDO) {
        try {
            $st = $pdo->prepare('SELECT name FROM mail_folders WHERE special_use = ? LIMIT 1');
            $st->execute([$rolle]);
            $name = $st->fetchColumn();
            if (is_string($name) && $name !== '') {
                return $name;
            }
        } catch (PDOException $e) {
            // Tabelle fehlt (vor Migration 27) - dann eben fragen.
        }
    }
    foreach ($c->listFolders() as $f) {
        if (($f['special'] ?? null) === $rolle) {
            return $f['name'];
        }
    }
    return null;
}

/**
 * Legt eine verschickte Mail im Gesendet-Ordner ab.
 *
 * IONOS speichert bei SMTP-Versand keine Kopie. Ohne diese Ablage stünde
 * im Postfach keine einzige Rechnung, die das Panel verschickt hat.
 *
 * Darf NIE den Versand als gescheitert erscheinen lassen: die Mail ist zu
 * diesem Zeitpunkt schon unterwegs. Fehler landen nur im Fehlerlog.
 *
 * Eine Verbindung wird für den ganzen Aufruf behalten - ein Cron-Lauf mit
 * zwanzig Mahnungen öffnet sonst zwanzig IMAP-Verbindungen.
 *
 * @param PHPMailer\PHPMailer\PHPMailer|string $mail  Versandobjekt nach send() oder fertige MIME-Nachricht
 */
function mailbox_gesendet_ablegen($mail): void
{
    static $verbindung = null, $ordner = null, $abgemeldet = false, $gescheitert = false;

    // $gescheitert: ist der Server einmal nicht erreichbar, kostete jede
    // weitere Mail eines Cron-Laufs erneut das volle Zeitlimit.
    if ($gescheitert || (function_exists('demo_mode') && demo_mode()) || !mailbox_eingerichtet()) {
        return;
    }
    try {
        $mime = is_string($mail) ? $mail : $mail->getSentMIMEMessage();
        if ($mime === '') {
            return;
        }
        if ($verbindung === null) {
            $verbindung = mailbox_verbinden();
            $ordner = mailbox_ordner_mit_rolle($verbindung, 'sent');
            if (!$abgemeldet) {
                $abgemeldet = true;
                register_shutdown_function(function () use (&$verbindung) {
                    try { if ($verbindung) $verbindung->logout(); } catch (Throwable $e) {}
                });
            }
        }
        if ($ordner === null) {
            error_log('Gesendet-Ordner nicht gefunden - Mail nicht abgelegt.');
            return;
        }
        $verbindung->append($ordner, $mime, ['\\Seen']);
    } catch (Throwable $e) {
        $verbindung = null;
        $gescheitert = true;
        error_log('Ablage im Gesendet-Ordner fehlgeschlagen: ' . $e->getMessage());
    }
}

/**
 * Spiegel und Abgleichszustand verwerfen - beim Entfernen des Postfachs
 * und wenn ein anderes Postfach eingetragen wird. Der Spiegel gehört zum
 * alten Konto; stehen bliebe dort eine fremde Ordnerliste.
 */
function mailbox_spiegel_leeren(PDO $pdo): void
{
    $pdo->exec('DELETE FROM mail_messages');
    $pdo->exec('DELETE FROM mail_folders');
    $st = $pdo->prepare('DELETE FROM settings WHERE k = ?');
    foreach (['mailbox_sync_error', 'mailbox_last_sync'] as $k) {
        $st->execute([$k]);
    }
}
