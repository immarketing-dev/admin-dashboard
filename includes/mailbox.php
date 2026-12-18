<?php
/**
 * Das Postfach: Abgleich, Lesen, Aktionen, Versand.
 *
 * Datenhaltung (Entscheidung "Mischform"): Ordner und Kopfzeilen stehen
 * als Spiegel in mail_folders/mail_messages - damit sind Liste, Widget
 * und Zähler schnell und brauchen keine Verbindung. Inhalte und Anhänge
 * bleiben auf dem Server und werden beim Öffnen geholt.
 *
 * Jede Aktion geht ZUERST an den Server und wird erst danach im Spiegel
 * nachgezogen. Andersherum zeigte das Panel bei einem Verbindungsfehler
 * etwas als gelöscht, das auf dem Handy noch da ist.
 *
 * Demo: kein Netz. Alles kommt aus den Tabellen, die Inhalte aus den
 * demo_*-Spalten, die nur der Seed füllt. Schreiben verhindert
 * demo_guard() schon vorher in mail.php.
 */

require_once __DIR__ . '/mail_konto.php';
require_once __DIR__ . '/mail_html.php';
require_once __DIR__ . '/html_sanitize.php';
require_once __DIR__ . '/mail_log.php';

/** Reihenfolge der Sonderordner in der Liste. */
const MAILBOX_ROLLEN = ['inbox', 'drafts', 'sent', 'junk', 'trash', 'archive'];

/** Je Lauf höchstens so viele Kopfzeilen holen - große Postfächer kommen in Stücken. */
const MAILBOX_STUECK = 500;

/** Abstand zwischen zwei automatischen Abgleichen (Sekunden). */
const MAILBOX_DROSSEL = 90;

/**
 * Größter Anhang, der geladen wird. Rohdaten, dekodierte Kopie und beim
 * Weiterleiten die Base64-Fassung liegen gleichzeitig im Speicher.
 */
const MAILBOX_ANHANG_LADEN_MAX = 25 * 1024 * 1024;

/** Inline-Bilder größer als das werden nicht eingebettet. */
const MAILBOX_INLINE_MAX = 2 * 1024 * 1024;

function mailbox_demo(): bool
{
    return function_exists('demo_mode') && demo_mode();
}

/** Anzeigename eines Ordners - Sonderordner in der Sprache des Panels. */
function mailbox_ordnername(array $f): string
{
    // t() statt te(): der Name wird bei der Ausgabe maskiert. Wörtlich
    // ausgeschrieben, damit check_i18n jeden Namen sieht.
    $rolle = $f['special_use'] ?? null;
    switch ($rolle) {
        case 'inbox':   return t('Posteingang');
        case 'drafts':  return t('Entwürfe');
        case 'sent':    return t('Gesendet');
        case 'junk':    return t('Spam');
        case 'trash':   return t('Papierkorb');
        case 'archive': return t('Archiv');
    }
    return (string) ($f['display_name'] !== '' ? $f['display_name'] : $f['name']);
}

function mailbox_ordner_icon(?string $rolle): string
{
    return [
        'inbox' => 'bi-inbox', 'drafts' => 'bi-pencil-square', 'sent' => 'bi-send',
        'junk' => 'bi-exclamation-octagon', 'trash' => 'bi-trash3', 'archive' => 'bi-archive',
    ][$rolle ?? ''] ?? 'bi-folder';
}

// ═══════════════════════════════════════════════════════════════════
// Abgleich
// ═══════════════════════════════════════════════════════════════════

/**
 * Gleicht Ordner und Kopfzeilen ab.
 *
 * @param bool     $nur_inbox  der schnelle Weg für Poll und Cron
 * @param int|null $erzwingen  Ordner-ID, die auch ohne erkennbare
 *                             Änderung vollständig abgeglichen wird
 *                             (der gerade geöffnete - Flags, die ein
 *                             anderes Gerät setzt, ändern nicht immer die
 *                             Zähler)
 * @return array{ok:bool, meldung:string, neu:int}
 */
function mailbox_sync(PDO $pdo, bool $nur_inbox = false, int $max = MAILBOX_STUECK, ?int $erzwingen = null): array
{
    if (mailbox_demo()) {
        return ['ok' => true, 'meldung' => 'Demo', 'neu' => 0];
    }
    if (!mailbox_eingerichtet()) {
        return ['ok' => false, 'meldung' => 'Kein Postfach eingerichtet.', 'neu' => 0];
    }
    $neu = 0;
    try {
        $c = mailbox_verbinden();
        mailbox_ordner_abgleichen($pdo, $c);

        $sql = 'SELECT * FROM mail_folders WHERE selectable = 1';
        if ($nur_inbox) {
            $sql .= " AND special_use = 'inbox'";
        }
        $ordner_fehler = [];
        foreach ($pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC) as $f) {
            // Ein Ordner, der STATUS oder SELECT verweigert, hält die
            // übrigen nicht auf. Nur ein Verbindungsfehler bricht ab.
            try {
                $neu += mailbox_ordner_sync($pdo, $c, $f, $max, (int) $f['id'] === $erzwingen);
            } catch (ImapException $e) {
                if (!$c->istVerbunden()) {
                    throw $e;
                }
                $ordner_fehler[] = $f['name'] . ': ' . $e->getMessage();
            }
        }
        if ($ordner_fehler) {
            error_log('Mail-Abgleich, Ordner übersprungen: ' . implode('; ', $ordner_fehler));
        }
        $c->logout();
        mailbox_status_merken($pdo, '');
        return ['ok' => true, 'meldung' => $neu . ' neue Kopfzeile(n).', 'neu' => $neu];
    } catch (Throwable $e) {
        mailbox_status_merken($pdo, $e->getMessage());
        return ['ok' => false, 'meldung' => $e->getMessage(), 'neu' => $neu];
    }
}

/** Ordnerliste vom Server in den Spiegel; verschwundene Ordner fallen weg. */
function mailbox_ordner_abgleichen(PDO $pdo, ImapClient $c): void
{
    $vorhanden = [];
    foreach ($pdo->query('SELECT id, name FROM mail_folders')->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $vorhanden[$r['name']] = (int) $r['id'];
    }
    $gesehen = [];
    $ins = $pdo->prepare('INSERT INTO mail_folders (name, display_name, special_use, hier_delim, selectable) VALUES (?,?,?,?,?)');
    $upd = $pdo->prepare('UPDATE mail_folders SET display_name = ?, special_use = ?, hier_delim = ?, selectable = ? WHERE id = ?');
    foreach ($c->listFolders() as $f) {
        $werte = [mailbox_db_text($f['display'], 255), $f['special'] ?? null, (string) ($f['delimiter'] ?? '.'), !empty($f['selectable']) ? 1 : 0];
        if (isset($vorhanden[$f['name']])) {
            $upd->execute(array_merge($werte, [$vorhanden[$f['name']]]));
        } else {
            try {
                $ins->execute(array_merge([$f['name']], $werte));
            } catch (PDOException $e) {
                if (!mailbox_ist_doppelt($e)) throw $e;
            }
        }
        $gesehen[$f['name']] = true;
    }
    $del = $pdo->prepare('DELETE FROM mail_folders WHERE id = ?');
    foreach ($vorhanden as $name => $id) {
        if (!isset($gesehen[$name])) {
            $pdo->prepare('DELETE FROM mail_messages WHERE folder_id = ?')->execute([$id]);
            $del->execute([$id]);
        }
    }
}

/**
 * Einen Ordner abgleichen. Gibt die Zahl neu eingetragener Mails zurück.
 *
 * STATUS kostet keinen SELECT. Hat sich nichts geändert (gleiche
 * uidvalidity, uidnext, Anzahl, ungelesen) und fehlt im Spiegel nichts,
 * bleibt der Ordner zu - das ist der Normalfall bei jedem Poll.
 */
function mailbox_ordner_sync(PDO $pdo, ImapClient $c, array $f, int $max, bool $erzwingen): int
{
    $id = (int) $f['id'];
    $st = $c->status($f['name']);

    if ((int) $st['uidvalidity'] !== (int) $f['uidvalidity']) {
        // Neue uidvalidity: alle UIDs des Ordners sind ungültig.
        $pdo->prepare('DELETE FROM mail_messages WHERE folder_id = ?')->execute([$id]);
        $f['uidnext'] = 0;
    }
    $im_spiegel = (int) $pdo->query('SELECT COUNT(*) FROM mail_messages WHERE folder_id = ' . $id)->fetchColumn();

    $unveraendert = (int) $st['uidvalidity'] === (int) $f['uidvalidity']
        && (int) $st['uidnext'] === (int) $f['uidnext']
        && (int) $st['messages'] === (int) $f['total']
        && (int) $st['unseen'] === (int) $f['unseen']
        && $im_spiegel === (int) $st['messages'];

    $neu = 0;
    if (!$unveraendert || $erzwingen) {
        $c->select($f['name'], true);
        $server = (int) $st['messages'] > 0 ? $c->uidSearch('ALL') : [];
        $server_set = array_flip($server);

        $spiegel = [];
        foreach ($pdo->query('SELECT uid, is_seen, is_flagged, is_answered, is_draft FROM mail_messages WHERE folder_id = ' . $id)->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $spiegel[(int) $r['uid']] = $r;
        }

        // Weg auf dem Server → weg im Spiegel.
        $weg = array_diff_key($spiegel, $server_set);
        if ($weg) {
            mailbox_spiegel_loeschen($pdo, $id, array_keys($weg));
        }

        // Neu auf dem Server → Kopfzeilen holen, neueste zuerst.
        $fehlend = array_values(array_diff($server, array_keys($spiegel)));
        rsort($fehlend);
        $fehlend = array_slice($fehlend, 0, $max);
        foreach (array_chunk($fehlend, 100) as $stueck) {
            foreach ($c->fetchHeaders(implode(',', $stueck)) as $m) {
                // Je Mail abgefangen: ein gleichzeitiger Lauf hat sie schon
                // eingetragen (UNIQUE), oder sie ist trotz Säuberung nicht
                // speicherbar. Beides darf den Rest nicht aufhalten.
                try {
                    mailbox_spiegel_eintragen($pdo, $id, (int) $st['uidvalidity'], $m);
                    $neu++;
                } catch (PDOException $e) {
                    if (!mailbox_ist_doppelt($e)) {
                        error_log('Mail UID ' . (int) ($m['uid'] ?? 0) . ' nicht gespiegelt: ' . $e->getMessage());
                    }
                }
            }
        }

        // Flags der schon bekannten Mails.
        $bekannt = array_keys(array_intersect_key($spiegel, $server_set));
        if ($bekannt) {
            $upd = $pdo->prepare('UPDATE mail_messages SET is_seen = ?, is_flagged = ?, is_answered = ?, is_draft = ? WHERE folder_id = ? AND uid = ?');
            foreach ($c->fetchFlags('1:*') as $uid => $flags) {
                if (!isset($spiegel[$uid])) continue;
                $w = mailbox_flagwerte($flags);
                $alt = $spiegel[$uid];
                if ((int) $alt['is_seen'] !== $w[0] || (int) $alt['is_flagged'] !== $w[1]
                    || (int) $alt['is_answered'] !== $w[2] || (int) $alt['is_draft'] !== $w[3]) {
                    $upd->execute([$w[0], $w[1], $w[2], $w[3], $id, $uid]);
                }
            }
        }
    }

    $pdo->prepare('UPDATE mail_folders SET uidvalidity = ?, uidnext = ?, total = ?, unseen = ?, synced_at = ? WHERE id = ?')
        ->execute([(int) $st['uidvalidity'], (int) $st['uidnext'], (int) $st['messages'], (int) $st['unseen'], date('Y-m-d H:i:s'), $id]);
    return $neu;
}

/** Verletzung eines UNIQUE-Schlüssels (MySQL 1062, SQLite 19)? */
function mailbox_ist_doppelt(PDOException $e): bool
{
    $code = (int) ($e->errorInfo[1] ?? 0);
    return $code === 1062 || $code === 19 || ($e->errorInfo[0] ?? '') === '23000';
}

/** @return int[] [seen, flagged, answered, draft] */
function mailbox_flagwerte(array $flags): array
{
    $f = array_map('strtolower', $flags);
    return [
        in_array('\\seen', $f, true) ? 1 : 0,
        in_array('\\flagged', $f, true) ? 1 : 0,
        in_array('\\answered', $f, true) ? 1 : 0,
        in_array('\\draft', $f, true) ? 1 : 0,
    ];
}

/** Adressliste [[name, email], ...] als JSON für den Spiegel. */
function mailbox_adressen_json(array $liste): string
{
    $aus = [];
    $laenge = 2;
    foreach ($liste as $a) {
        $paar = [mailbox_db_text($a[0] ?? '', 255), mailbox_db_text($a[1] ?? '', 255)];
        $laenge += strlen((string) json_encode($paar, JSON_UNESCAPED_UNICODE)) + 1;
        // TEXT fasst 64 KB. Eine Rundmail an tausend Empfänger wird
        // gekürzt statt abgewiesen - die Liste dient nur der Anzeige.
        if ($laenge > 60000) break;
        $aus[] = $paar;
    }
    return (string) json_encode($aus, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
}

/** @return array<int,array{0:string,1:string}> */
function mailbox_adressen(?string $json): array
{
    $d = json_decode((string) $json, true);
    return is_array($d) ? $d : [];
}

/**
 * Zeichenkette für die Datenbank: gültiges UTF-8, auf Bytes gekürzt.
 * MySQL weist im Strict-Modus ungültiges UTF-8 (Spam mit 8-Bit-Bytes in
 * der Message-ID) und zu lange Werte ab - und eine einzige solche Mail
 * hielte sonst bei jedem Lauf den ganzen Abgleich an.
 */
function mailbox_db_text(?string $s, int $bytes): string
{
    $s = mb_scrub((string) $s, 'UTF-8');
    return strlen($s) > $bytes ? mb_strcut($s, 0, $bytes, 'UTF-8') : $s;
}

function mailbox_spiegel_eintragen(PDO $pdo, int $folder_id, int $uidvalidity, array $m): void
{
    $w = mailbox_flagwerte($m['flags'] ?? []);
    $pdo->prepare(
        'INSERT INTO mail_messages (folder_id, uid, uidvalidity, message_id, in_reply_to, refs, from_name, from_email,'
        . ' to_list, cc_list, reply_to, subject, sent_at, size, is_seen, is_flagged, is_answered, is_draft, has_attachments)'
        . ' VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)'
    )->execute([
        $folder_id, (int) $m['uid'], $uidvalidity,
        mailbox_db_text($m['message_id'] ?? '', 255),
        mailbox_db_text($m['in_reply_to'] ?? '', 255),
        mailbox_db_text($m['references'] ?? '', 60000),
        mailbox_db_text($m['from_name'] ?? '', 255),
        mailbox_db_text($m['from_email'] ?? '', 255),
        mailbox_adressen_json($m['to'] ?? []),
        mailbox_adressen_json($m['cc'] ?? []),
        mailbox_adressen_json($m['reply_to'] ?? []),
        mailbox_db_text($m['subject'] ?? '', 500),
        $m['date'] ?? null,
        (int) ($m['size'] ?? 0),
        $w[0], $w[1], $w[2], $w[3],
        !empty($m['has_attachments']) ? 1 : 0,
    ]);
}

function mailbox_spiegel_loeschen(PDO $pdo, int $folder_id, array $uids): void
{
    $st = $pdo->prepare('DELETE FROM mail_messages WHERE folder_id = ? AND uid = ?');
    foreach ($uids as $u) {
        $st->execute([$folder_id, (int) $u]);
    }
}

/** Liegt der letzte Abgleich länger als $sekunden zurück (oder gab es keinen)? */
function mailbox_abgleich_faellig(PDO $pdo, int $sekunden): bool
{
    $alt = $pdo->query('SELECT MIN(synced_at) FROM mail_folders WHERE selectable = 1')->fetchColumn();
    $uidnext_null = (int) $pdo->query('SELECT COUNT(*) FROM mail_folders WHERE selectable = 1 AND uidnext = 0')->fetchColumn();
    return !$alt || $uidnext_null > 0 || strtotime((string) $alt) < time() - $sekunden;
}

/** Letzten Fehler merken (leer = alles gut) - das Widget zeigt ihn dezent. */
function mailbox_status_merken(PDO $pdo, string $fehler): void
{
    try {
        $pdo->prepare("INSERT INTO settings (k,v) VALUES ('mailbox_sync_error',?) ON DUPLICATE KEY UPDATE v=?")
            ->execute([mb_substr($fehler, 0, 500), mb_substr($fehler, 0, 500)]);
    } catch (PDOException $e) {
        error_log('mailbox_status_merken: ' . $e->getMessage());
    }
}

function mailbox_letzter_fehler(PDO $pdo): string
{
    try {
        $st = $pdo->query("SELECT v FROM settings WHERE k = 'mailbox_sync_error'");
        return (string) ($st ? $st->fetchColumn() : '');
    } catch (PDOException $e) {
        return '';
    }
}

/**
 * Abgleich des Posteingangs, höchstens alle MAILBOX_DROSSEL Sekunden.
 *
 * Gerufen aus ajax_poll - jedes offene Browserfenster fragt minütlich.
 * Die Sperre ist ein bedingtes UPDATE: nur wer den Zeitstempel
 * tatsächlich weiterschiebt, gleicht ab. Zwei Fenster gleichzeitig
 * führen damit zu genau einem Abgleich.
 */
function mailbox_sync_gedrosselt(PDO $pdo): void
{
    if (mailbox_demo() || !mailbox_eingerichtet()) {
        return;
    }
    $jetzt = time();
    try {
        // Zeile anlegen, falls es sie nicht gibt. Ein Upsert wäre hier
        // falsch: er setzte den Zeitstempel zurück und hebelte die
        // Drossel aus. Existiert die Zeile, scheitert das INSERT - gewollt.
        try {
            $pdo->prepare("INSERT INTO settings (k,v) VALUES ('mailbox_last_sync', '0')")->execute();
        } catch (PDOException $e) {
            // Zeile existiert schon - der Normalfall.
        }
        $st = $pdo->prepare("UPDATE settings SET v = ? WHERE k = 'mailbox_last_sync' AND CAST(v AS UNSIGNED) < ?");
        $st->execute([(string) $jetzt, $jetzt - MAILBOX_DROSSEL]);
        if ($st->rowCount() !== 1) {
            return;
        }
    } catch (PDOException $e) {
        return;
    }
    mailbox_sync($pdo, true, 200);
}

// ═══════════════════════════════════════════════════════════════════
// Lesen
// ═══════════════════════════════════════════════════════════════════

/** Ordner in Anzeigereihenfolge, mit Anzeigename und Symbol. */
function mailbox_ordner(PDO $pdo): array
{
    $liste = $pdo->query('SELECT * FROM mail_folders WHERE selectable = 1')->fetchAll(PDO::FETCH_ASSOC);
    foreach ($liste as &$f) {
        $f['anzeige'] = mailbox_ordnername($f);
        $f['icon']    = mailbox_ordner_icon($f['special_use']);
        $rang = array_search($f['special_use'], MAILBOX_ROLLEN, true);
        $f['rang'] = $rang === false ? 99 : $rang;
    }
    unset($f);
    usort($liste, fn($a, $b) => [$a['rang'], mb_strtolower($a['anzeige'])] <=> [$b['rang'], mb_strtolower($b['anzeige'])]);
    return $liste;
}

function mailbox_ordner_holen(PDO $pdo, int $folder_id): ?array
{
    $st = $pdo->prepare('SELECT * FROM mail_folders WHERE id = ?');
    $st->execute([$folder_id]);
    $f = $st->fetch(PDO::FETCH_ASSOC);
    return $f ?: null;
}

function mailbox_ordner_rolle(PDO $pdo, string $rolle): ?array
{
    $st = $pdo->prepare('SELECT * FROM mail_folders WHERE special_use = ? LIMIT 1');
    $st->execute([$rolle]);
    $f = $st->fetch(PDO::FETCH_ASSOC);
    return $f ?: null;
}

/**
 * Eine Seite der Nachrichtenliste.
 * @param int[]|null $nur_uids  Treffer einer Server-Volltextsuche
 * @return array{mails:array, gesamt:int, seiten:int, seite:int}
 */
function mailbox_liste(PDO $pdo, int $folder_id, int $seite = 1, string $suche = '', int $pro_seite = 50, ?array $nur_uids = null): array
{
    $wo = ['folder_id = ?'];
    $p  = [$folder_id];
    $suche = trim($suche);
    if ($suche !== '') {
        $wo[] = '(subject LIKE ? OR from_name LIKE ? OR from_email LIKE ? OR to_list LIKE ?)';
        $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $suche) . '%';
        array_push($p, $like, $like, $like, $like);
    }
    if ($nur_uids !== null) {
        if ($nur_uids === []) {
            return ['mails' => [], 'gesamt' => 0, 'seiten' => 1, 'seite' => 1];
        }
        $wo[] = 'uid IN (' . implode(',', array_map('intval', $nur_uids)) . ')';
    }
    $where = implode(' AND ', $wo);
    $st = $pdo->prepare("SELECT COUNT(*) FROM mail_messages WHERE $where");
    $st->execute($p);
    $gesamt = (int) $st->fetchColumn();
    $seiten = max(1, (int) ceil($gesamt / $pro_seite));
    $seite  = max(1, min($seite, $seiten));
    $st = $pdo->prepare(
        "SELECT id, folder_id, uid, from_name, from_email, to_list, subject, sent_at, size, is_seen, is_flagged, is_answered, is_draft, has_attachments"
        . " FROM mail_messages WHERE $where ORDER BY sent_at DESC, uid DESC LIMIT " . (int) $pro_seite . ' OFFSET ' . (($seite - 1) * $pro_seite)
    );
    $st->execute($p);
    return ['mails' => $st->fetchAll(PDO::FETCH_ASSOC), 'gesamt' => $gesamt, 'seiten' => $seiten, 'seite' => $seite];
}

/** Volltextsuche auf dem Server; liefert UIDs. Demo: im Demo-Text. */
function mailbox_volltext(PDO $pdo, int $folder_id, string $text): array
{
    $f = mailbox_ordner_holen($pdo, $folder_id);
    if ($f === null || trim($text) === '') {
        return [];
    }
    if (mailbox_demo()) {
        $like = '%' . trim($text) . '%';
        $st = $pdo->prepare('SELECT uid FROM mail_messages WHERE folder_id = ? AND (demo_body_text LIKE ? OR subject LIKE ? OR from_name LIKE ?)');
        $st->execute([$folder_id, $like, $like, $like]);
        return array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN));
    }
    $c = mailbox_verbinden();
    $c->select($f['name'], true);
    $uids = $c->uidSearchText(trim($text));
    $c->logout();
    return $uids;
}

function mailbox_kopf(PDO $pdo, int $folder_id, int $uid): ?array
{
    $st = $pdo->prepare('SELECT * FROM mail_messages WHERE folder_id = ? AND uid = ?');
    $st->execute([$folder_id, $uid]);
    $m = $st->fetch(PDO::FETCH_ASSOC);
    return $m ?: null;
}

/**
 * Eine Mail zum Lesen: Kopf aus dem Spiegel, Inhalt vom Server.
 * Setzt \Seen (auf dem Server und im Spiegel).
 *
 * @return array{kopf:array, html:string, text:string, anhaenge:array, extern:int}|null
 */
function mailbox_nachricht(PDO $pdo, int $folder_id, int $uid): ?array
{
    $kopf = mailbox_kopf($pdo, $folder_id, $uid);
    $f = mailbox_ordner_holen($pdo, $folder_id);
    if ($kopf === null || $f === null) {
        return null;
    }

    if (mailbox_demo()) {
        $html = (string) $kopf['demo_body_html'];
        $text = (string) $kopf['demo_body_text'];
        $anh  = [];
        foreach (mailbox_adressen($kopf['demo_attachments']) as $i => $a) {
            $anh[] = ['section' => 'demo' . $i, 'name' => (string) ($a['name'] ?? $a[0] ?? 'datei'), 'size' => (int) ($a['size'] ?? 0), 'type' => (string) ($a['type'] ?? 'application/octet-stream')];
        }
        $b = $html !== '' ? mail_html_bereinigen($html) : ['html' => mail_text_als_html($text), 'extern' => 0];
        return ['kopf' => $kopf, 'html' => $b['html'], 'text' => $text, 'anhaenge' => $anh, 'extern' => $b['extern']];
    }

    require_once __DIR__ . '/mime.php';
    $c = mailbox_verbinden();
    $c->select($f['name'], false);
    $baum = $c->fetchStructure($uid);
    $teile = mime_bodies($baum);

    $holen = function (?array $knoten) use ($c, $uid): string {
        if ($knoten === null) return '';
        $roh = $c->fetchPart($uid, $knoten['section']);
        return mime_to_utf8(mime_decode_transfer($roh, (string) $knoten['encoding']), $knoten['params']['charset'] ?? null);
    };
    $html = $holen($teile['html']);
    $text = $holen($teile['text']);

    // Inline-Bilder als data:-URL - die CSP lässt nur 'self' und data: zu.
    $cid = [];
    foreach ($teile['inline'] as $k) {
        if (empty($k['id']) || (int) $k['size'] > MAILBOX_INLINE_MAX || strtolower((string) $k['type']) !== 'image') continue;
        $daten = mime_decode_transfer($c->fetchPart($uid, $k['section']), (string) $k['encoding']);
        $cid[trim((string) $k['id'], '<>')] = 'data:image/' . strtolower((string) $k['subtype']) . ';base64,' . base64_encode($daten);
    }

    $anh = [];
    foreach ($teile['attachments'] as $k) {
        $anh[] = [
            'section' => (string) $k['section'],
            'name'    => (string) ($k['filename'] ?? 'anhang'),
            'size'    => (int) $k['size'],
            'type'    => strtolower($k['type'] . '/' . $k['subtype']),
        ];
    }

    if (empty($kopf['is_seen'])) {
        $c->store([$uid], '+', ['\\Seen']);
        $pdo->prepare('UPDATE mail_messages SET is_seen = 1 WHERE id = ?')->execute([(int) $kopf['id']]);
        $pdo->prepare('UPDATE mail_folders SET unseen = CASE WHEN unseen > 0 THEN unseen - 1 ELSE 0 END WHERE id = ?')->execute([$folder_id]);
        $kopf['is_seen'] = 1;
    }
    $c->logout();

    $b = $html !== '' ? mail_html_bereinigen($html, $cid) : ['html' => mail_text_als_html($text), 'extern' => 0];
    return ['kopf' => $kopf, 'html' => $b['html'], 'text' => $text !== '' ? $text : mailbox_html_zu_text($html), 'anhaenge' => $anh, 'extern' => $b['extern']];
}

/** Für Zitate und Text-Alternativen. */
function mailbox_html_zu_text(string $html): string
{
    $t = preg_replace('#<(br|/p|/div|/tr|/h[1-6]|/li)[^>]*>#i', "\n", $html) ?? $html;
    $t = preg_replace('#<(style|script)[^>]*>.*?</\1>#is', '', $t) ?? $t;
    $t = html_entity_decode(strip_tags($t), ENT_QUOTES, 'UTF-8');
    return trim(preg_replace("/\n{3,}/", "\n\n", $t) ?? $t);
}

/**
 * Ein Anhang zum Herunterladen. Die Abschnittsnummer muss zu einem
 * Anhang dieser Mail gehören - sonst könnte man über die Adresse
 * beliebige Teile abrufen (harmlos, aber nicht gewollt).
 *
 * @return array{name:string, type:string, daten:string}|null
 */
function mailbox_anhang(PDO $pdo, int $folder_id, int $uid, string $section): ?array
{
    $kopf = mailbox_kopf($pdo, $folder_id, $uid);
    $f = mailbox_ordner_holen($pdo, $folder_id);
    if ($kopf === null || $f === null || !preg_match('/^(\d+(\.\d+)*|demo\d+)$/', $section)) {
        return null;
    }
    if (mailbox_demo()) {
        $liste = mailbox_adressen($kopf['demo_attachments']);
        $i = (int) substr($section, 4);
        if (strpos($section, 'demo') !== 0 || !isset($liste[$i])) return null;
        $a = $liste[$i];
        return ['name' => (string) ($a['name'] ?? 'datei.txt'), 'type' => 'text/plain', 'daten' => (string) ($a['content'] ?? '')];
    }
    require_once __DIR__ . '/mime.php';
    $c = mailbox_verbinden();
    $c->select($f['name'], true);
    $teile = mime_bodies($c->fetchStructure($uid));
    foreach (array_merge($teile['attachments'], $teile['inline']) as $k) {
        if ((string) $k['section'] === $section) {
            if ((int) $k['size'] > MAILBOX_ANHANG_LADEN_MAX) {
                $c->logout();
                throw new RuntimeException('Der Anhang ist zu groß, um ihn über das Panel zu laden - bitte im Mailprogramm öffnen.');
            }
            $daten = mime_decode_transfer($c->fetchPart($uid, $section), (string) $k['encoding']);
            $c->logout();
            return [
                'name'  => (string) ($k['filename'] ?? 'anhang'),
                'type'  => strtolower($k['type'] . '/' . $k['subtype']),
                'daten' => $daten,
            ];
        }
    }
    $c->logout();
    return null;
}

/** Die neuesten ungelesenen im Posteingang - für Widget und Poll. */
function mailbox_ungelesen(PDO $pdo, int $limit = 8): array
{
    $inbox = mailbox_ordner_rolle($pdo, 'inbox');
    if ($inbox === null) {
        return ['anzahl' => 0, 'mails' => [], 'folder_id' => 0];
    }
    $st = $pdo->prepare(
        'SELECT uid, from_name, from_email, subject, sent_at, has_attachments FROM mail_messages'
        . ' WHERE folder_id = ? AND is_seen = 0 ORDER BY sent_at DESC, uid DESC LIMIT ' . max(1, $limit)
    );
    $st->execute([(int) $inbox['id']]);
    $mails = $st->fetchAll(PDO::FETCH_ASSOC);
    // Die Zahl kommt vom Server (STATUS), wie in der Seitenleiste. Der
    // Spiegel ist bei großen Postfächern erst zum Teil gefüllt und zählte
    // dann weniger - das Abzeichen spränge nach dem ersten Poll.
    return ['anzahl' => max((int) $inbox['unseen'], count($mails)), 'mails' => $mails, 'folder_id' => (int) $inbox['id']];
}

// ═══════════════════════════════════════════════════════════════════
// Aktionen
// ═══════════════════════════════════════════════════════════════════

const MAILBOX_AKTIONEN = ['seen', 'unseen', 'flag', 'unflag', 'move', 'spam', 'delete', 'empty_trash'];

/**
 * @param int[] $uids
 * @return array{ok:bool, meldung:string}
 */
function mailbox_aktion(PDO $pdo, string $aktion, int $folder_id, array $uids, ?int $ziel_id = null): array
{
    if (!in_array($aktion, MAILBOX_AKTIONEN, true)) {
        return ['ok' => false, 'meldung' => 'Unbekannte Aktion.'];
    }
    $f = mailbox_ordner_holen($pdo, $folder_id);
    if ($f === null) {
        return ['ok' => false, 'meldung' => 'Ordner nicht gefunden.'];
    }
    $uids = array_values(array_unique(array_filter(array_map('intval', $uids), fn($u) => $u > 0)));

    // Papierkorb leeren: die UIDs kommen erst in der Verbindung unten vom
    // Server, nicht aus dem Spiegel - der ist bei großen Ordnern womöglich
    // erst zum Teil abgeglichen, und "geleert" hieße dann nur "die
    // neuesten 500 gelöscht".
    $leeren = $aktion === 'empty_trash';
    if ($leeren) {
        if ($f['special_use'] !== 'trash') {
            return ['ok' => false, 'meldung' => 'Nur der Papierkorb lässt sich leeren.'];
        }
        $aktion = 'delete';
    } elseif ($uids === []) {
        return ['ok' => true, 'meldung' => ''];
    }

    // Löschen im Papierkorb ist endgültig; anderswo heißt es "in den Papierkorb".
    $ziel = null;
    if ($aktion === 'delete' && $f['special_use'] !== 'trash') {
        $ziel = mailbox_ordner_rolle($pdo, 'trash');
        if ($ziel === null) {
            return ['ok' => false, 'meldung' => 'Kein Papierkorb-Ordner auf dem Server gefunden.'];
        }
        $aktion = 'move';
    } elseif ($aktion === 'spam') {
        $ziel = mailbox_ordner_rolle($pdo, 'junk');
        if ($ziel === null) {
            return ['ok' => false, 'meldung' => 'Kein Spam-Ordner auf dem Server gefunden.'];
        }
        $aktion = 'move';
    } elseif ($aktion === 'move') {
        $ziel = $ziel_id ? mailbox_ordner_holen($pdo, $ziel_id) : null;
        if ($ziel === null || (int) $ziel['id'] === $folder_id) {
            return ['ok' => false, 'meldung' => 'Zielordner ungültig.'];
        }
    }

    try {
        $c = mailbox_verbinden();
        $c->select($f['name'], false);
        if ($leeren) {
            $uids = $c->uidSearch('ALL');
            if ($uids === []) {
                $c->logout();
                $pdo->prepare('DELETE FROM mail_messages WHERE folder_id = ?')->execute([$folder_id]);
                return ['ok' => true, 'meldung' => ''];
            }
        }
        switch ($aktion) {
            case 'seen':   $c->store($uids, '+', ['\\Seen']);    break;
            case 'unseen': $c->store($uids, '-', ['\\Seen']);    break;
            case 'flag':   $c->store($uids, '+', ['\\Flagged']); break;
            case 'unflag': $c->store($uids, '-', ['\\Flagged']); break;
            case 'move':   $c->move($uids, $ziel['name']);       break;
            case 'delete': $c->delete($uids);                    break;
        }
        $c->logout();
    } catch (Throwable $e) {
        return ['ok' => false, 'meldung' => $e->getMessage()];
    }

    // Erst jetzt den Spiegel nachziehen.
    $in = implode(',', $uids);
    switch ($aktion) {
        case 'seen':   $pdo->exec("UPDATE mail_messages SET is_seen = 1 WHERE folder_id = $folder_id AND uid IN ($in)"); break;
        case 'unseen': $pdo->exec("UPDATE mail_messages SET is_seen = 0 WHERE folder_id = $folder_id AND uid IN ($in)"); break;
        case 'flag':   $pdo->exec("UPDATE mail_messages SET is_flagged = 1 WHERE folder_id = $folder_id AND uid IN ($in)"); break;
        case 'unflag': $pdo->exec("UPDATE mail_messages SET is_flagged = 0 WHERE folder_id = $folder_id AND uid IN ($in)"); break;
        case 'move':
        case 'delete':
            mailbox_spiegel_loeschen($pdo, $folder_id, $uids);
            break;
    }
    // Zähler und Zielordner beim nächsten Abgleich frisch: uidnext 0
    // zwingt den Ordner auf, auch wenn STATUS gleich aussieht.
    $pdo->prepare('UPDATE mail_folders SET uidnext = 0 WHERE id = ?')->execute([$folder_id]);
    if ($ziel !== null) {
        $pdo->prepare('UPDATE mail_folders SET uidnext = 0 WHERE id = ?')->execute([(int) $ziel['id']]);
    }
    return ['ok' => true, 'meldung' => ''];
}

// ═══════════════════════════════════════════════════════════════════
// Schreiben
// ═══════════════════════════════════════════════════════════════════

/**
 * Adressfeld "Max <max@x.de>, y@z.de; ..." zerlegen.
 * @return array{0:array<int,array{0:string,1:string}>, 1:string[]}  [gültige, ungültige]
 */
function mailbox_adressfeld(string $feld): array
{
    $gut = [];
    $schlecht = [];
    foreach (preg_split('/[,;]+(?=(?:[^"]*"[^"]*")*[^"]*$)/', $feld) ?: [] as $teil) {
        $teil = trim($teil);
        if ($teil === '') continue;
        $name = '';
        $mail = $teil;
        if (preg_match('/^(.*)<([^>]+)>$/', $teil, $m)) {
            $name = trim(trim($m[1]), '"');
            $mail = trim($m[2]);
        }
        if (filter_var($mail, FILTER_VALIDATE_EMAIL)) {
            $gut[] = [$name, $mail];
        } else {
            $schlecht[] = $teil;
        }
    }
    return [$gut, $schlecht];
}

/**
 * Baut die PHPMailer-Nachricht aus den Formularwerten.
 *
 * @param array{to:string,cc?:string,bcc?:string,subject:string,html:string,
 *              anhaenge?:array<int,array{pfad:string,name:string}>,
 *              anhaenge_daten?:array<int,array{name:string,daten:string,type:string}>,
 *              in_reply_to?:string, references?:string} $msg
 * @return array{0:?PHPMailer\PHPMailer\PHPMailer, 1:string}  [Mailer, Fehler]
 */
function mailbox_mailer_bauen(array $msg, bool $entwurf = false): array
{
    require_once __DIR__ . '/../vendor/autoload.php';
    $konto = mailbox_konto();
    if ($konto === null) {
        return [null, 'Kein Postfach eingerichtet.'];
    }
    $felder = [];
    foreach (['to', 'cc', 'bcc'] as $k) {
        [$gut, $schlecht] = mailbox_adressfeld((string) ($msg[$k] ?? ''));
        if ($schlecht) {
            return [null, 'Ungültige Adresse: ' . implode(', ', $schlecht)];
        }
        $felder[$k] = $gut;
    }
    if (!$felder['to'] && !$felder['cc'] && !$felder['bcc']) {
        return [null, $entwurf ? 'Für einen Entwurf bitte mindestens einen Empfänger angeben.' : 'Bitte mindestens einen Empfänger angeben.'];
    }

    try {
        return [mailbox_mailer_fuellen($konto, $felder, $msg), ''];
    } catch (Throwable $e) {
        // Etwa ein Zeilenumbruch in In-Reply-To aus dem Formular oder ein
        // unlesbarer Anhang - eine Meldung, kein HTTP 500.
        return [null, $e->getMessage()];
    }
}

/** @throws PHPMailer\PHPMailer\Exception */
function mailbox_mailer_fuellen(array $konto, array $felder, array $msg): PHPMailer\PHPMailer\PHPMailer
{
    $m = new PHPMailer\PHPMailer\PHPMailer(true);
    $m->isSMTP();
    $m->Host       = $konto['smtp_host'];
    $m->Port       = (int) $konto['smtp_port'];
    $m->SMTPAuth   = true;
    $m->Username   = $konto['user'];
    $m->Password   = $konto['pass'];
    $m->SMTPSecure = ((int) $konto['smtp_port'] === 587) ? 'tls' : 'ssl';
    $m->Timeout    = 15;
    $m->CharSet    = 'UTF-8';
    $m->setFrom($konto['email'], $konto['name']);
    foreach ($felder['to'] as $a)  $m->addAddress($a[1], $a[0]);
    foreach ($felder['cc'] as $a)  $m->addCC($a[1], $a[0]);
    foreach ($felder['bcc'] as $a) $m->addBCC($a[1], $a[0]);
    $m->Subject = (string) $msg['subject'];

    $html = html_bereinigen((string) $msg['html']);
    $m->isHTML(true);
    $m->Body    = '<!DOCTYPE html><html><head><meta charset="utf-8"></head><body style="font-family:Arial,Helvetica,sans-serif;font-size:14px;color:#222222">' . $html . '</body></html>';
    $m->AltBody = mailbox_html_zu_text($html);

    if (!empty($msg['in_reply_to'])) {
        $irt = '<' . trim((string) $msg['in_reply_to'], '<> ') . '>';
        $m->addCustomHeader('In-Reply-To', $irt);
        $refs = trim((string) ($msg['references'] ?? ''));
        $m->addCustomHeader('References', trim($refs . ' ' . $irt));
    }
    foreach ($msg['anhaenge'] ?? [] as $a) {
        $m->addAttachment($a['pfad'], $a['name']);
    }
    foreach ($msg['anhaenge_daten'] ?? [] as $a) {
        $m->addStringAttachment($a['daten'], $a['name'], 'base64', $a['type'] ?: 'application/octet-stream');
    }
    return $m;
}

/**
 * Verschickt eine Mail aus dem Formular, legt sie in "Gesendet" ab,
 * markiert das Original als beantwortet und räumt einen Entwurf weg.
 *
 * @param array $msg  wie mailbox_mailer_bauen(), zusätzlich
 *                    antwort_auf?: [folder_id, uid], entwurf_uid?: int
 * @return array{ok:bool, meldung:string}
 */
function mailbox_senden(PDO $pdo, array $msg): array
{
    [$m, $fehler] = mailbox_mailer_bauen($msg);
    if ($m === null) {
        return ['ok' => false, 'meldung' => $fehler];
    }
    $an = implode(', ', array_map(fn($a) => $a[0], $m->getToAddresses()));
    try {
        $m->send();
    } catch (Throwable $e) {
        if (function_exists('mail_protokollieren')) {
            mail_protokollieren($pdo, 'mailbox', $an, (string) $msg['subject'], false, $e->getMessage(), null);
        }
        return ['ok' => false, 'meldung' => $e->getMessage()];
    }
    if (function_exists('mail_protokollieren')) {
        mail_protokollieren($pdo, 'mailbox', $an, (string) $msg['subject'], true, null, null);
    }
    mailbox_gesendet_ablegen($m);

    // Nachgelagert und ohne Einfluss auf das Ergebnis: die Mail ist raus.
    try {
        if (!empty($msg['antwort_auf'])) {
            [$fid, $uid] = $msg['antwort_auf'];
            $f = mailbox_ordner_holen($pdo, (int) $fid);
            if ($f) {
                $c = mailbox_verbinden();
                $c->select($f['name'], false);
                $c->store([(int) $uid], '+', ['\\Answered']);
                $c->logout();
                $pdo->prepare('UPDATE mail_messages SET is_answered = 1 WHERE folder_id = ? AND uid = ?')->execute([(int) $fid, (int) $uid]);
            }
        }
        if (!empty($msg['entwurf_uid'])) {
            mailbox_entwurf_entfernen($pdo, (int) $msg['entwurf_uid']);
        }
    } catch (Throwable $e) {
        error_log('Nacharbeit nach Versand: ' . $e->getMessage());
    }
    $pdo->exec("UPDATE mail_folders SET uidnext = 0 WHERE special_use IN ('sent','drafts')");
    return ['ok' => true, 'meldung' => ''];
}

/**
 * Entwurf im Entwürfe-Ordner ablegen; ein vorheriger Stand wird ersetzt.
 * @return array{ok:bool, meldung:string}
 */
function mailbox_entwurf_speichern(PDO $pdo, array $msg): array
{
    $ordner = mailbox_ordner_rolle($pdo, 'drafts');
    if ($ordner === null) {
        return ['ok' => false, 'meldung' => 'Kein Entwürfe-Ordner auf dem Server gefunden.'];
    }
    [$m, $fehler] = mailbox_mailer_bauen($msg, true);
    if ($m === null) {
        return ['ok' => false, 'meldung' => $fehler];
    }
    try {
        $m->preSend();
        $c = mailbox_verbinden();
        $c->append($ordner['name'], $m->getSentMIMEMessage(), ['\\Draft', '\\Seen']);
        $c->logout();
        if (!empty($msg['entwurf_uid'])) {
            mailbox_entwurf_entfernen($pdo, (int) $msg['entwurf_uid']);
        }
    } catch (Throwable $e) {
        return ['ok' => false, 'meldung' => $e->getMessage()];
    }
    $pdo->prepare('UPDATE mail_folders SET uidnext = 0 WHERE id = ?')->execute([(int) $ordner['id']]);
    return ['ok' => true, 'meldung' => ''];
}

function mailbox_entwurf_entfernen(PDO $pdo, int $uid): void
{
    $ordner = mailbox_ordner_rolle($pdo, 'drafts');
    if ($ordner === null || $uid <= 0) return;
    $c = mailbox_verbinden();
    $c->select($ordner['name'], false);
    $c->delete([$uid]);
    $c->logout();
    mailbox_spiegel_loeschen($pdo, (int) $ordner['id'], [$uid]);
}

/** Adressvorschläge aus den Kontakten (und bisherigen Absendern). */
function mailbox_adressvorschlaege(PDO $pdo, string $q, int $limit = 10): array
{
    $q = trim($q);
    if (mb_strlen($q) < 2) return [];
    $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q) . '%';
    $aus = [];
    $st = $pdo->prepare("SELECT name, email FROM contacts WHERE deleted_at IS NULL AND email IS NOT NULL AND email != '' AND (name LIKE ? OR email LIKE ? OR company LIKE ?) ORDER BY name LIMIT " . (int) $limit);
    $st->execute([$like, $like, $like]);
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $aus[strtolower($r['email'])] = ['name' => (string) $r['name'], 'email' => (string) $r['email']];
    }
    if (count($aus) < $limit) {
        $st = $pdo->prepare("SELECT from_name AS name, from_email AS email FROM mail_messages WHERE from_email != '' AND (from_name LIKE ? OR from_email LIKE ?) GROUP BY from_email, from_name LIMIT " . (int) $limit);
        $st->execute([$like, $like]);
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $k = strtolower($r['email']);
            if (!isset($aus[$k]) && count($aus) < $limit) $aus[$k] = ['name' => (string) $r['name'], 'email' => (string) $r['email']];
        }
    }
    return array_values($aus);
}

// ═══════════════════════════════════════════════════════════════════
// Dashboard-Widget
// ═══════════════════════════════════════════════════════════════════

/**
 * Inhalt des Widgets "Neue E-Mails" - EINE Quelle für beide Wege.
 *
 * index.php rendert die Kachel beim Laden, ajax_poll.php liefert sie
 * minütlich neu. Früher hatte jedes Widget ein PHP-Markup und ein
 * JS-Template, und jede Änderung am einen fiel nach Sekunden auf das
 * andere zurück. Hier baut der Server das HTML einmal; der Browser setzt
 * es nur ein.
 */
function mail_widget_html(PDO $pdo): string
{
    if (!mailbox_eingerichtet() && !mailbox_demo()) {
        return '<div class="text-center py-4 text-muted small"><i class="bi bi-inbox d-block mb-1" style="font-size:1.5rem"></i>'
            . te('Kein Postfach eingerichtet.')
            . ' <a href="settings?tab=mailbox">' . te('Jetzt einrichten') . '</a></div>';
    }
    $u = mailbox_ungelesen($pdo, 8);
    $html = '';
    $fehler = mailbox_demo() ? '' : mailbox_letzter_fehler($pdo);
    if ($fehler !== '') {
        $html .= '<div class="small text-muted mb-2" title="' . htmlspecialchars($fehler, ENT_QUOTES, 'UTF-8') . '"><i class="bi bi-wifi-off me-1"></i>'
            . te('Postfach nicht erreichbar') . '</div>';
    }
    if (!$u['mails']) {
        return $html . '<div class="text-muted small p-3 bg-subtle rounded-3 text-center border border-subtle-c">'
            . '<i class="bi bi-check2-all d-block mb-1" style="font-size:1.5rem;color:var(--text-faint);"></i>'
            . te('Keine ungelesenen E-Mails.') . '</div>';
    }
    $html .= '<div class="list-group scroll-container">';
    foreach ($u['mails'] as $m) {
        $wer = $m['from_name'] !== '' ? $m['from_name'] : $m['from_email'];
        $t = $m['sent_at'] ? strtotime($m['sent_at']) : false;
        $zeit = $t ? (date('Y-m-d', $t) === date('Y-m-d') ? date('H:i', $t) : date('d.m.', $t)) : '';
        $html .= '<a href="mail?folder=' . (int) $u['folder_id'] . '&amp;uid=' . (int) $m['uid'] . '"'
            . ' class="list-group-item list-group-item-action d-flex justify-content-between align-items-center py-2 border-0 border-bottom">'
            . '<div class="flex-grow-1 pe-3 list-row-main">'
            . '<h6 class="mb-1 fw-bold fs-6 text-strong-c text-truncate">' . htmlspecialchars($wer, ENT_QUOTES, 'UTF-8') . '</h6>'
            . '<p class="mb-0 text-muted small text-truncate" style="font-size:11px;">'
            . ($m['has_attachments'] ? '<i class="bi bi-paperclip me-1"></i>' : '')
            . htmlspecialchars($m['subject'] !== '' ? $m['subject'] : te('(kein Betreff)'), ENT_QUOTES, 'UTF-8') . '</p></div>'
            . '<div class="list-row-side small text-muted">' . htmlspecialchars($zeit) . '</div></a>';
    }
    return $html . '</div>';
}

// ═══════════════════════════════════════════════════════════════════
// Kleine Anzeigehilfen für mail.php
// ═══════════════════════════════════════════════════════════════════

/** Gesamtgrenze für ausgehende Anhänge. IONOS nimmt bis 50 MB, Kodierung kostet ein Drittel. */
const MAIL_ANHANG_MAX = 20 * 1024 * 1024;

function mail_groesse(int $b): string
{
    if ($b >= 1048576) return number_format($b / 1048576, 1, ',', '.') . ' MB';
    if ($b >= 1024)    return (int) round($b / 1024) . ' KB';
    return $b . ' B';
}

/** Heute nur die Uhrzeit, sonst das Datum - wie jedes Mailprogramm. */
function mail_datum(?string $d): string
{
    if (!$d) return '';
    $t = strtotime($d);
    if ($t === false) return '';
    return date('Y-m-d', $t) === date('Y-m-d') ? date('H:i', $t) : date('d.m.y', $t);
}

/** [name, email] als "Name <email>" bzw. nur die Adresse. */
function mail_adresse_text(array $a): string
{
    return ($a[0] ?? '') !== '' ? $a[0] . ' <' . $a[1] . '>' : (string) ($a[1] ?? '');
}
