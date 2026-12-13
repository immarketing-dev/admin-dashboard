<?php
/**
 * E-Mail-Vorlagen.
 *
 * Bis hierher standen die sieben Mails als HTML-Zeichenketten mitten in
 * tasks.php, contacts.php, tickets.php, calendar.php, quotes.php und
 * finances.php. Wer den Wortlaut ändern wollte, musste den Code ändern.
 *
 * Aufteilung:
 *   - Der Text jeder Vorlage (Betreff und Nachricht) ist bearbeitbar und
 *     liegt in der settings-Tabelle unter mailtpl_<schlüssel>_subject
 *     bzw. _body. Fehlt der Eintrag, gilt der Standard aus dieser Datei.
 *   - Der Rahmen — Kopfbereich, Farbe, Schaltfläche, Fußzeile, Signatur —
 *     ist einmal zentral gestaltet und gilt für alle Mails. So lässt sich
 *     der Wortlaut ändern, ohne das Tabellen-Layout zu zerlegen, das
 *     E-Mails brauchen, um in Outlook nicht auseinanderzufallen.
 *
 * Platzhalter werden als {{name}} geschrieben und beim Rendern ersetzt.
 * Im HTML-Teil werden die Werte maskiert, im Textteil nicht.
 */

/**
 * Alle bearbeitbaren Vorlagen mit ihren Standardtexten.
 *
 * 'vars' ist die Liste der Platzhalter, die der Editor als Hilfe anzeigt.
 * 'button' beschreibt die optionale Schaltfläche im Rahmen.
 */
// Wegen t(): die Vorgabetexte der Vorlagen gehen seit der
// Zweisprachigkeit durch die Uebersetzung. i18n.php prueft selbst mit
// function_exists(), ob setting() und demo_einstellung() da sind, und
// kommt auch ohne sie zurecht.
require_once __DIR__ . '/i18n.php';

function mail_templates(): array
{
    return [
        'milestone' => [
            'label'   => 'Meilenstein abgeschlossen',
            'hint'    => 'Geht an den Projektkontakt, sobald ein Meilenstein abgehakt wird.',
            'vars'    => ['kunde', 'projekt', 'meilenstein', 'firma'],
            'subject' => t('Projektfortschritt: {{meilenstein}} | {{firma}}'),
            'body'    => t("Hallo {{kunde}},\n\nim Projekt „{{projekt}}“ ist ein weiterer Schritt geschafft:\n{{meilenstein}}\n\nDen aktuellen Stand können Sie jederzeit im Portal einsehen."),
            'button'  => t('Zum Projektportal'),
        ],

        'portal_access' => [
            'label'   => 'Portal-Zugang',
            'hint'    => 'Die Einladung mit Zugangslink, versendet aus den Kontakten.',
            'vars'    => ['kunde', 'nachricht', 'firma'],
            'subject' => t('Ihr Zugang zum Projekt-Portal | {{firma}}'),
            'body'    => t("Hallo {{kunde}},\n\n{{nachricht}}"),
            'button'  => t('Portal öffnen'),
        ],

        'ticket_reply' => [
            'label'   => 'Antwort auf eine Support-Anfrage',
            'hint'    => 'Geht an den Kunden, wenn Sie eine Anfrage öffentlich beantworten.',
            'vars'    => ['kunde', 'betreff', 'antwort', 'firma'],
            'subject' => t('{{firma}}: Neue Antwort auf Ihre Support-Anfrage'),
            'body'    => t("Hallo {{kunde}},\n\nzu Ihrer Anfrage „{{betreff}}“ gibt es eine Antwort:\n\n{{antwort}}"),
            'button'  => t('Anfrage im Portal ansehen'),
        ],

        // ── Aus dem Projekt heraus ──────────────────────────────────
        // Drei Anlaesse, bei denen das Panel dem Kunden von sich aus
        // schreibt. Feste Hex-Farben wie ueberall hier: Mailclients
        // loesen CSS-Variablen nicht auf, die Farbe fiele ganz aus.
        'project_reply' => [
            'label'   => 'Antwort in der Projekt-Diskussion',
            'hint'    => 'Geht an alle Beteiligten, wenn Sie im Austausch zu einem Projekt antworten.',
            'vars'    => ['kunde', 'projekt', 'nachricht', 'firma'],
            'subject' => t('{{firma}}: Neue Antwort zum Projekt „{{projekt}}“'),
            'body'    => t("Hallo {{kunde}},\n\nzum Projekt „{{projekt}}“ gibt es einen neuen Beitrag:\n\n{{nachricht}}"),
            'button'  => t('Projekt im Portal ansehen'),
        ],
        'milestone_comment' => [
            'label'   => 'Antwort zu einem Meilenstein',
            'hint'    => 'Geht an alle Beteiligten, wenn Sie einen Meilenstein-Kommentar beantworten.',
            'vars'    => ['kunde', 'projekt', 'meilenstein', 'nachricht', 'firma'],
            'subject' => t('{{firma}}: Neue Antwort zum Schritt „{{meilenstein}}“'),
            'body'    => t("Hallo {{kunde}},\n\nzum Schritt „{{meilenstein}}“ im Projekt „{{projekt}}“ gibt es eine Antwort:\n\n{{nachricht}}"),
            'button'  => t('Meilenstein im Portal ansehen'),
        ],
        'asset_upload' => [
            'label'   => 'Neue Datei im Projekt',
            'hint'    => 'Geht an alle Beteiligten, wenn Sie Dateien zu einem Projekt hochladen.',
            'vars'    => ['kunde', 'projekt', 'dateien', 'firma'],
            'subject' => t('{{firma}}: Neue Dateien im Projekt „{{projekt}}“'),
            'body'    => t("Hallo {{kunde}},\n\nzum Projekt „{{projekt}}“ liegen neue Dateien bereit:\n\n{{dateien}}"),
            'button'  => t('Dateien im Portal ansehen'),
        ],

        // ── Dokumente zur Unterschrift ──────────────────────────────
        'document_send' => [
            'label'   => 'Neues Dokument zur Unterschrift',
            'hint'    => 'Geht an jeden Empfänger, sobald Sie ein Dokument zur Unterschrift senden.',
            'vars'    => ['kunde', 'titel', 'nummer', 'nachricht', 'frist', 'firma'],
            'subject' => t('{{firma}}: Bitte unterschreiben – {{titel}}'),
            'body'    => t("Hallo {{kunde}},\n\nin Ihrem Portal liegt ein Dokument zur Unterschrift bereit:\n{{titel}} ({{nummer}})\n\n{{nachricht}}\n\nBitte unterschreiben bis: {{frist}}\n\nSie können das Dokument im Portal lesen, herunterladen und direkt elektronisch unterschreiben."),
            'button'  => t('Dokument im Portal ansehen'),
        ],
        'document_info' => [
            'label'   => 'Neues Dokument zur Kenntnis',
            'hint'    => 'Geht an Empfänger, die ein Dokument nur zur Kenntnis erhalten und nicht unterschreiben.',
            'vars'    => ['kunde', 'titel', 'nummer', 'nachricht', 'firma'],
            'subject' => t('{{firma}}: Neues Dokument – {{titel}}'),
            'body'    => t("Hallo {{kunde}},\n\nin Ihrem Portal liegt ein Dokument für Sie bereit:\n{{titel}} ({{nummer}})\n\n{{nachricht}}\n\nSie erhalten es zur Kenntnis, eine Unterschrift von Ihnen ist nicht erforderlich. Sobald alle Unterschriften vorliegen, bekommen Sie das fertige Dokument per E-Mail."),
            'button'  => t('Dokument im Portal ansehen'),
        ],
        'document_completed' => [
            'label'   => 'Dokument vollständig unterschrieben',
            'hint'    => 'Geht an alle Parteien, sobald alle unterschrieben haben – mit dem unterschriebenen PDF im Anhang.',
            'vars'    => ['kunde', 'titel', 'nummer', 'firma'],
            'subject' => t('{{firma}}: Unterschrieben – {{titel}}'),
            'body'    => t("Hallo {{kunde}},\n\ndas Dokument „{{titel}}“ ({{nummer}}) wurde von allen Parteien unterschrieben. Das unterschriebene PDF mit Signatur- und Prüfprotokoll finden Sie im Anhang und jederzeit im Portal."),
            'button'  => t('Im Portal ansehen'),
        ],
        'document_signed_admin' => [
            'label'   => 'Dokument unterschrieben (an Sie)',
            'hint'    => 'Geht an Ihre eigene Adresse, wenn ein Kunde im Portal unterschreibt.',
            'vars'    => ['kunde', 'titel', 'nummer', 'firma'],
            'subject' => t('Unterschrieben: {{titel}} ({{nummer}})'),
            'body'    => t("{{kunde}} hat das Dokument „{{titel}}“ ({{nummer}}) im Portal unterschrieben."),
            'button'  => t('Im Panel öffnen'),
        ],
        'document_declined_admin' => [
            'label'   => 'Dokument abgelehnt (an Sie)',
            'hint'    => 'Geht an Ihre eigene Adresse, wenn ein Kunde ein Dokument im Portal ablehnt.',
            'vars'    => ['kunde', 'titel', 'nummer', 'grund', 'firma'],
            'subject' => t('Abgelehnt: {{titel}} ({{nummer}})'),
            'body'    => t("{{kunde}} hat das Dokument „{{titel}}“ ({{nummer}}) im Portal abgelehnt.\n\nGrund: {{grund}}"),
            'button'  => t('Im Panel öffnen'),
        ],

        'event_invite' => [
            'label'   => 'Termineinladung',
            'hint'    => 'Die Einladung aus dem Kalender, mit Kalenderdatei im Anhang.',
            'vars'    => ['kunde', 'titel', 'datum', 'ort', 'beschreibung', 'firma'],
            'subject' => t('Einladung: {{titel}} am {{datum}}'),
            'body'    => t("Hallo {{kunde}},\n\nSie sind zu folgendem Termin eingeladen:\n\n{{titel}}\n{{datum}}\n{{ort}}\n\n{{beschreibung}}"),
            'button'  => t('Termin im Kalender speichern'),
        ],

        'password_reset' => [
            'label'   => 'Passwort zurücksetzen',
            'hint'    => 'Geht an Sie selbst, wenn Sie im Anmeldebild "Passwort vergessen" benutzen.',
            'vars'    => ['link', 'minuten', 'firma'],
            'subject' => t('Passwort zurücksetzen | {{firma}}'),
            'body'    => t("Sie haben angefordert, das Passwort für Ihr Admin-Panel zurückzusetzen.\n\nDer Link gilt {{minuten}} Minuten und lässt sich nur einmal verwenden:\n{{link}}\n\nHaben Sie das nicht angefordert, können Sie diese Nachricht ignorieren. Ihr bisheriges Passwort bleibt gültig, solange der Link nicht benutzt wird."),
            'button'  => t('Neues Passwort festlegen'),
        ],

        // Die folgenden drei füllen ein Formular vor, das Sie vor dem
        // Absenden noch bearbeiten. Der Rahmen gilt hier nicht — diese
        // Mails gehen als reiner Text hinaus.
        'quote_send' => [
            'label'     => 'Angebot versenden (Vorbelegung)',
            'hint'      => 'Füllt Betreff und Text im Versandfenster vor. Reiner Text, kein Rahmen.',
            'vars'      => ['kunde', 'nummer', 'betrag', 'anmerkungen', 'firma'],
            'subject'   => t('Angebot {{nummer}} für {{kunde}}'),
            'body'      => t("Sehr geehrte Damen und Herren,\n\nanbei erhalten Sie unser Angebot {{nummer}} über {{betrag}} €.\n\n{{anmerkungen}}\n\nBei Fragen stehe ich Ihnen gerne zur Verfügung.\n\nMit freundlichen Grüßen\n{{firma}}"),
            'plaintext' => true,
        ],

        'invoice_send' => [
            'label'     => 'Rechnung versenden (Vorbelegung)',
            'hint'      => 'Füllt Betreff und Text im Versandfenster vor. Reiner Text, kein Rahmen.',
            'vars'      => ['kunde', 'nummer', 'betrag', 'faellig', 'firma'],
            'subject'   => t('Rechnung {{nummer}}'),
            'body'      => t("Sehr geehrte Damen und Herren,\n\nanbei erhalten Sie unsere Rechnung {{nummer}} über {{betrag}} €, zahlbar bis {{faellig}}.\n\nMit freundlichen Grüßen\n{{firma}}"),
            'plaintext' => true,
        ],

        'payment_reminder' => [
            'label'     => 'Zahlungserinnerung (Vorbelegung)',
            'hint'      => 'Füllt Betreff und Text im Versandfenster vor. Reiner Text, kein Rahmen.',
            'vars'      => ['kunde', 'nummer', 'betrag', 'faellig', 'firma'],
            'subject'   => t('Zahlungserinnerung zu Rechnung {{nummer}}'),
            'body'      => t("Sehr geehrte Damen und Herren,\n\nunsere Rechnung {{nummer}} über {{betrag}} € war am {{faellig}} fällig und ist bislang nicht ausgeglichen.\n\nSollten Sie die Zahlung bereits veranlasst haben, betrachten Sie diese Nachricht bitte als gegenstandslos.\n\nMit freundlichen Grüßen\n{{firma}}"),
            'plaintext' => true,
        ],
    ];
}

/**
 * Der Einstellungsschluessel einer gespeicherten Vorlage.
 *
 * Deutsch behaelt den Schluessel ohne Sprachkuerzel. Das ist kein
 * Schoenheitsfehler, sondern der Grund, warum diese Aenderung ohne
 * Migration auskommt: was ein Betreiber bisher angepasst hat, steht
 * dort und gilt weiter.
 */
function mail_template_key(string $key, string $feld, ?string $sprache = null): string
{
    $sprache = $sprache ?? lang();
    return 'mailtpl_' . $key . ($sprache === 'de' ? '' : '_' . $sprache) . '_' . $feld;
}

/**
 * Betreff einer Vorlage: gespeicherte Fassung, sonst Standard.
 *
 * Der Standard ist bereits uebersetzt - er geht in mail_templates()
 * durch t(). Wer nichts anpasst, bekommt seine Mail also in der
 * Sprache des Empfaengers, ohne etwas dafuer zu tun.
 */
function mail_template_subject(string $key): string
{
    $tpl = mail_templates()[$key] ?? null;
    if ($tpl === null) return '';
    return setting(mail_template_key($key, 'subject'), $tpl['subject']);
}

/** Nachrichtentext einer Vorlage: gespeicherte Fassung, sonst Standard. */
function mail_template_body(string $key): string
{
    $tpl = mail_templates()[$key] ?? null;
    if ($tpl === null) return '';
    return setting(mail_template_key($key, 'body'), $tpl['body']);
}

/**
 * Fuehrt etwas in einer bestimmten Sprache aus.
 *
 * Fuer den Mailversand: dort gibt es keine Sitzung, aus der sich die
 * Sprache des Empfaengers ergaebe, und die Sprache des Panels ist die
 * des Absenders - nicht die des Lesers.
 *
 * Die vorige Sprache wird in jedem Fall wiederhergestellt, auch wenn
 * der Aufruf mit einer Ausnahme endet: sonst liefe die restliche
 * Seite in der Sprache des Empfaengers weiter.
 *
 * @template T
 * @param callable():T $tun
 * @return T
 */
function mail_in_sprache(?string $sprache, callable $tun)
{
    if ($sprache === null || $sprache === '' || $sprache === lang()) {
        return $tun();
    }

    $vorher = lang();
    sprache_setzen($sprache);
    try {
        return $tun();
    } finally {
        sprache_setzen($vorher);
    }
}

/**
 * Die Sprache eines Kontakts, oder null fuer "wie das Panel".
 *
 * Getrennt von der Abfrage der Kontaktdaten, weil die Aufrufer den
 * Kontakt meist ohnehin schon geladen haben - dann genuegt das Feld.
 */
function mail_sprache(?string $roh): ?string
{
    $roh = trim((string) $roh);
    return in_array($roh, SPRACHEN, true) ? $roh : null;
}

/**
 * Die Sprache, die der Vorlagen-Editor gerade bearbeitet.
 *
 * Anders als mail_sprache() gibt es hier kein "wie das Panel": eine
 * gespeicherte Fassung gehoert immer zu genau einer Sprache, sonst
 * wuesste beim Speichern niemand, welcher Schluessel gemeint ist.
 * Ohne Angabe ist es die Sprache, in der der Betreiber selbst arbeitet.
 */
function mail_editor_sprache(?string $roh): string
{
    return in_array($roh, SPRACHEN, true) ? $roh : lang();
}

/**
 * Ersetzt {{platzhalter}} durch Werte.
 *
 * $escape steuert die Maskierung: im HTML-Teil müssen die Werte maskiert
 * werden, im Textteil nicht. Nicht belegte Platzhalter verschwinden mitsamt
 * ihrer Zeile, damit keine leere „Ort:“-Zeile stehen bleibt.
 */
function mail_fill(string $text, array $vars, bool $escape): string
{
    $ersetzt = preg_replace_callback('/\{\{\s*([a-z_]+)\s*\}\}/', function ($m) use ($vars, $escape) {
        $wert = (string) ($vars[$m[1]] ?? '');
        return $escape ? htmlspecialchars($wert, ENT_QUOTES, 'UTF-8') : $wert;
    }, $text);

    // Zeilen, die durch einen leeren Platzhalter komplett leer geworden
    // sind, fallen weg - aber nur, wenn sie vorher einen Platzhalter
    // enthielten. Eine bewusst gesetzte Leerzeile bleibt.
    $zeilenVorher = explode("\n", $text);
    $zeilenNachher = explode("\n", $ersetzt);
    $behalten = [];
    foreach ($zeilenNachher as $i => $zeile) {
        $vorher = $zeilenVorher[$i] ?? '';
        $hatPlatzhalter = strpos($vorher, '{{') !== false;
        if ($hatPlatzhalter && trim($zeile) === '') continue;
        $behalten[] = $zeile;
    }
    return implode("\n", $behalten);
}

/** Wandelt den Textteil in Absätze für den HTML-Rahmen. */
function mail_text_to_html(string $text): string
{
    $absaetze = preg_split("/\n{2,}/", trim($text));
    $out = '';
    foreach ($absaetze as $a) {
        $out .= '<p style="margin:0 0 16px;font-size:15px;line-height:1.7;color:#343a40;">'
              . nl2br(htmlspecialchars($a, ENT_QUOTES, 'UTF-8'))
              . "</p>\n";
    }
    return $out;
}

/**
 * Der gemeinsame Rahmen um jede HTML-Mail.
 *
 * Bewusst Tabellen und Inline-Styles: Outlook rendert mit der Word-Engine
 * und beherrscht weder Flexbox noch externe Stylesheets. Farben stehen als
 * feste Hex-Werte - Mailclients lösen CSS-Variablen nicht auf.
 */
function mail_frame(string $innerHtml, string $buttonLabel = '', string $buttonUrl = ''): string
{
    $primary = setting('color_primary', COLOR_PRIMARY);
    $dunkel  = setting('color_sidebar', COLOR_SIDEBAR);
    $firma   = setting('company_name', COMPANY_NAME);
    $website = setting('main_website', MAIN_WEBSITE);
    $fuss    = setting('mail_footer', $firma . ' · ' . $website);
    $signatur = setting('mail_signature', '');

    $e = fn($s) => htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');

    $logo = '';
    $logoRel = setting('company_logo', '');
    if ($logoRel !== '' && $website !== '') {
        // Absolute URL: relative Pfade zeigen im Postfach ins Leere.
        $logo = '<img src="' . $e(rtrim($website, '/') . '/' . ltrim($logoRel, '/'))
              . '" alt="' . $e($firma) . '" height="34" style="display:block;margin:0 auto;border:0;">';
    }
    if ($logo === '') {
        $logo = '<div style="font-size:20px;font-weight:700;color:#ffffff;">' . $e($firma) . '</div>';
    }

    $button = '';
    if ($buttonLabel !== '' && $buttonUrl !== '') {
        $button = '<table role="presentation" cellpadding="0" cellspacing="0" style="margin:8px auto 24px;">'
                . '<tr><td style="border-radius:8px;background:' . $e($primary) . ';">'
                . '<a href="' . $e($buttonUrl) . '" style="display:inline-block;padding:13px 32px;'
                . 'font-size:15px;font-weight:700;color:#ffffff;text-decoration:none;">'
                . $e($buttonLabel) . '</a></td></tr></table>';
    }

    $sigBlock = '';
    if (trim($signatur) !== '') {
        $sigBlock = '<p style="margin:24px 0 0;font-size:14px;line-height:1.7;color:#6c757d;">'
                  . nl2br($e($signatur)) . '</p>';
    }

    // lang aus der gerade gesetzten Sprache, nicht fest "de": ein
    // Vorleseprogramm liest den Text sonst mit deutscher Aussprache
    // vor, auch wenn Englisch darin steht.
    return '<!DOCTYPE html><html lang="' . $e(lang()) . '"><body style="margin:0;padding:0;background:#f4f6f9;'
         . 'font-family:Arial,Helvetica,sans-serif;">'
         . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" '
         . 'style="background:#f4f6f9;padding:32px 16px;"><tr><td align="center">'
         . '<table role="presentation" width="600" cellpadding="0" cellspacing="0" '
         . 'style="max-width:600px;width:100%;background:#ffffff;border-radius:12px;overflow:hidden;">'
         . '<tr><td style="background:' . $e($dunkel) . ';padding:26px 32px;text-align:center;">' . $logo . '</td></tr>'
         . '<tr><td style="padding:32px;">' . $innerHtml . $button . $sigBlock . '</td></tr>'
         . '<tr><td style="background:#f8f9fa;padding:18px 32px;text-align:center;border-top:1px solid #e9ecef;">'
         . '<p style="margin:0;font-size:12px;color:#adb5bd;">' . nl2br($e($fuss)) . '</p>'
         . '</td></tr></table></td></tr></table></body></html>';
}

/**
 * Rendert eine Vorlage.
 *
 * $extraHtml wird innerhalb des Rahmens hinter den Nachrichtentext
 * gesetzt – für Beiwerk, das keine Vorlage sein soll, etwa den QR-Code in
 * der Portal-Einladung. Es wird nicht maskiert und darf deshalb nur aus
 * dem Code stammen, nie aus einer Eingabe.
 *
 * @return array{subject:string, html:string, text:string}
 */
function mail_render(string $key, array $vars = [], string $buttonUrl = '', string $extraHtml = ''): array
{
    $tpl     = mail_templates()[$key] ?? null;
    $subject = mail_fill(mail_template_subject($key), $vars, false);
    $text    = mail_fill(mail_template_body($key), $vars, false);

    if ($tpl !== null && !empty($tpl['plaintext'])) {
        return ['subject' => $subject, 'html' => '', 'text' => $text];
    }

    $html = mail_frame(
        mail_text_to_html($text) . $extraHtml,
        $tpl['button'] ?? '',
        $buttonUrl
    );

    return ['subject' => $subject, 'html' => $html, 'text' => $text];
}

/** Beispielwerte für die Vorschau im Einstellungsbereich. */
function mail_preview_vars(): array
{
    // Die Beispieltexte laufen durch datenwert(): sonst zeigte die
    // Vorschau einer englischen Vorlage deutsche Beispieldaten - und
    // gerade die Vorschau soll ja zeigen, was ankommt.
    return [
        'kunde'        => datenwert('Max Mustermann'),
        'projekt'      => datenwert('Relaunch Landingpage'),
        'meilenstein'  => datenwert('Entwurf Startseite'),
        'firma'        => setting('company_short', COMPANY_SHORT),
        'nachricht'    => datenwert('anbei Ihr persönlicher Zugang zum Projektportal.'),
        'betreff'      => datenwert('Kontaktformular sendet nicht'),
        'antwort'      => datenwert('Die Ursache lag am SMTP-Zertifikat. Es ist erneuert, das Formular läuft wieder.'),
        'titel'        => datenwert('Abstimmung Startseite'),
        'datum'        => datenwert('12.09.2026, 10:00 Uhr'),
        'ort'          => datenwert('Online (Videokonferenz)'),
        'beschreibung' => datenwert('Wir gehen den Entwurf gemeinsam durch.'),
        // Fuer die Vorschau der Vorlage 'password_reset'.
        'link'         => 'https://admin.example.com/login?reset=…',
        'minuten'      => '60',
        'nummer'       => 'RE-2026-014',
        // Fuer die Dokumentvorlagen.
        'frist'        => '30.09.2026',
        'grund'        => datenwert('Die Laufzeit passt so nicht, bitte zwei statt fünf Jahre.'),
        'betrag'       => '1.240,00',
        'faellig'      => '20.09.2026',
        'anmerkungen'  => datenwert('Die Positionen sind wie besprochen aufgeteilt.'),
        // Fuer die Vorlage 'asset_upload': mehrere Namen, je Zeile einer.
        'dateien'      => datenwert("Entwurf-Startseite.pdf
Farbschema.png"),
    ];
}

/**
 * Vorlagen für die Verwendung im Browser.
 *
 * Die drei Vorbelegungen (Angebot, Rechnung, Zahlungserinnerung) füllen ein
 * Formular, das erst im Browser entsteht. Sie werden deshalb als JSON
 * mitgegeben und dort eingesetzt; die Ersetzung macht mailTplFill() in
 * assets/js/mail-templates.js.
 */
function mail_templates_json(array $keys): string
{
    $out = [];
    foreach ($keys as $k) {
        if (!isset(mail_templates()[$k])) continue;
        $out[$k] = [
            'subject' => mail_template_subject($k),
            'body'    => mail_template_body($k),
        ];
    }
    return json_encode($out, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE);
}
