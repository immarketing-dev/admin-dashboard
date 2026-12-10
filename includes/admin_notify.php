<?php
/**
 * Mails an die eigene Adresse (Einstellungen → admin_email).
 *
 * Gegenstueck zu includes/portal_notify.php: dort geht Post an Kunden,
 * hier an den Betreiber - etwa wenn ein Kunde ein Dokument unterschrieben
 * oder abgelehnt hat. Ein Schalter in den Einstellungen
 * (notify_document_admin) stellt das ab; der Vorgang selbst bleibt davon
 * unberuehrt und steht weiter im Protokoll.
 */

if (!function_exists('mail_versenden')) {
    require_once __DIR__ . '/mailer.php';
}
require_once __DIR__ . '/mail_templates.php';

/**
 * Schickt eine Vorlage an die eigene Adresse.
 *
 * @param string $pfad Ziel der Schaltflaeche, relativ zur Website (z. B. "documents?id=3")
 * @return bool true, wenn verschickt
 */
function admin_benachrichtigen(PDO $pdo, string $vorlage, array $vars, string $pfad = '',
                               ?string $anhang = null, string $anhang_name = ''): bool
{
    if (setting('notify_document_admin', '1') !== '1') {
        return false;
    }
    $an = setting('admin_email', defined('ADMIN_EMAIL') ? ADMIN_EMAIL : '');
    if ($an === '') {
        return false;
    }
    $vars += ['firma' => setting('company_short', defined('COMPANY_SHORT') ? COMPANY_SHORT : '')];
    $link = $pfad !== '' ? rtrim(setting('main_website', defined('MAIN_WEBSITE') ? MAIN_WEBSITE : ''), '/') . '/' . ltrim($pfad, '/') : '';
    $m = mail_render($vorlage, $vars, $link);

    $erg = mail_versenden([
        'to'              => $an,
        'subject'         => $m['subject'],
        'body'            => $m['html'],
        'attachment'      => $anhang,
        'attachment_name' => $anhang_name,
        'pdo'             => $pdo,
        'template'        => $vorlage,
        'context'         => (string) ($vars['nummer'] ?? ''),
    ]);
    return !empty($erg['ok']);
}
