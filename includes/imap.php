<?php
/**
 * IMAP-Client für das Postfach des Panels.
 *
 * ext-imap ist seit PHP 8.4 nicht mehr im Kern und weder lokal noch bei
 * IONOS verfügbar; ein Composer-Paket (webklex/php-imap) zöge Laravel-,
 * Carbon- und Symfony-Pakete ins eingecheckte vendor/. Deshalb spricht
 * dieser Client das Protokoll (RFC 3501) selbst - über
 * stream_socket_client, nur mit dem, was PHP mitbringt.
 *
 * Bewusst klein gehalten: nur die Befehle, die das Panel braucht
 * (LOGIN, CAPABILITY, LIST, STATUS, SELECT/EXAMINE, UID SEARCH/FETCH/
 * STORE/COPY/MOVE/EXPUNGE, APPEND, LOGOUT). Die MIME-Zerlegung macht
 * der Server (BODYSTRUCTURE); includes/mime.php übersetzt sie nur.
 *
 * ── Fehler ─────────────────────────────────────────────────────────
 * Jeder Netz- oder Protokollfehler wird zur ImapException. Die Meldung
 * enthält den Befehlsnamen und die Antwort des Servers, aber nie die
 * Argumente - beim LOGIN stünde dort sonst das Passwort, und
 * Fehlermeldungen landen im Protokoll und auf dem Bildschirm.
 * Nach einem Lese- oder Schreibfehler ist der Zustand der Verbindung
 * unbekannt (halbe Antwort im Puffer); sie wird deshalb geschlossen,
 * statt den nächsten Befehl auf Datenmüll laufen zu lassen.
 *
 * ── Zeitlimit ──────────────────────────────────────────────────────
 * Verbindungsaufbau und jedes einzelne Lesen sind begrenzt (Vorgabe
 * 10 s). Ein hängender Mailserver darf keinen Seitenaufruf blockieren -
 * das Dashboard fragt den Server zwar nur gedrosselt, aber dann soll
 * eine Störung als Meldung enden und nicht als weißes Fenster.
 *
 * ── Namen ──────────────────────────────────────────────────────────
 * Keine Funktion heißt imap_* - ext-imap belegt diesen Präfix, und
 * eine Kollision wäre ein fataler Fehler auf jedem Server, der die
 * Erweiterung doch geladen hat. Einzige Ausnahme ist
 * imap_sonderrolle(), die es in ext-imap nicht gibt (geprüft gegen
 * die Funktionsliste von ext-imap 8.x).
 */

require_once __DIR__ . '/mime.php';

class ImapException extends RuntimeException
{
}

final class ImapClient
{
    /** @var resource|null */
    private $stream = null;
    private int $zaehler = 0;
    /** @var string[]|null null = noch nicht bekannt, bei Bedarf CAPABILITY senden */
    private ?array $caps = null;

    public function __construct(
        private string $host,
        private int $port,
        private string $security,
        private int $timeout = 10
    ) {
        if (!in_array($security, ['ssl', 'starttls', 'none'], true)) {
            throw new ImapException('Unbekannte Verschlüsselung: ' . $security);
        }
        if ($this->timeout < 1) {
            $this->timeout = 1;
        }
    }

    public function __destruct()
    {
        $this->schliessen();
    }

    /**
     * Steht die Verbindung noch? Nach einem Lese- oder Schreibfehler
     * schließt der Client sie selbst; ein NO auf einen einzelnen Befehl
     * (etwa SELECT auf einen gesperrten Ordner) lässt sie offen. Der
     * Abgleich unterscheidet damit "Ordner überspringen" von "abbrechen".
     */
    public function istVerbunden(): bool
    {
        return is_resource($this->stream) && !feof($this->stream);
    }

    // =================================================================
    // Verbindung und Anmeldung
    // =================================================================

    public function connect(): void
    {
        // Klartext nur zum eigenen Rechner: 'none' gibt es für den
        // Testserver. Ein Passwort unverschlüsselt über das Internet zu
        // schicken, wäre genau der Fehler, den niemand bemerkt.
        if ($this->security === 'none' && !in_array(strtolower($this->host), ['127.0.0.1', 'localhost', '::1', '[::1]'], true)) {
            throw new ImapException('Unverschlüsselte IMAP-Verbindung ist nur zu localhost erlaubt.');
        }
        $this->schliessen();
        $this->caps = null;
        $this->zaehler = 0;

        $kontext = stream_context_create(['ssl' => [
            'peer_name'         => $this->host,
            'verify_peer'       => true,
            'verify_peer_name'  => true,
            'SNI_enabled'       => true,
        ]]);
        $schema = $this->security === 'ssl' ? 'ssl' : 'tcp';
        $fehlerNr = 0;
        $fehlerText = '';
        $s = @stream_socket_client(
            $schema . '://' . $this->host . ':' . $this->port,
            $fehlerNr,
            $fehlerText,
            $this->timeout,
            STREAM_CLIENT_CONNECT,
            $kontext
        );
        if ($s === false) {
            throw new ImapException('Keine Verbindung zum IMAP-Server ' . $this->host . ':' . $this->port
                . ($fehlerText !== '' ? ' (' . $this->textKuerzen($fehlerText) . ')' : ''));
        }
        stream_set_timeout($s, $this->timeout);
        $this->stream = $s;

        $gruss = $this->antwortLesen();
        if (preg_match('/^\* (OK|PREAUTH)\b/i', $gruss) !== 1) {
            $this->schliessen();
            throw new ImapException('IMAP-Server verweigert die Verbindung: ' . $this->textKuerzen($gruss));
        }
        $this->codeAuswerten(substr($gruss, 5));

        if ($this->security === 'starttls') {
            $this->befehl(['STARTTLS']);
            $methode = STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT;
            if (defined('STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT')) {
                $methode |= STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT;
            }
            if (@stream_socket_enable_crypto($this->stream, true, $methode) !== true) {
                $this->schliessen();
                throw new ImapException('STARTTLS fehlgeschlagen (Zertifikat oder TLS-Version).');
            }
            // Fähigkeiten vor TLS gelten nicht mehr (RFC 3501 6.2.1).
            $this->caps = null;
        }
    }

    public function login(string $user, string $pass): void
    {
        if (in_array('LOGINDISABLED', $this->capabilities(), true)) {
            throw new ImapException('Der IMAP-Server erlaubt keine Anmeldung über diese Verbindung (LOGINDISABLED).');
        }
        $this->caps = null;
        $this->befehl(['LOGIN ', $this->astring($user), ' ', $this->astring($pass)]);
    }

    /** Fähigkeiten in Großbuchstaben, z. B. ['IMAP4REV1', 'MOVE', 'UIDPLUS']. */
    public function capabilities(): array
    {
        if ($this->caps === null) {
            $this->befehl(['CAPABILITY']);
            if ($this->caps === null) {
                $this->caps = [];
            }
        }
        return $this->caps;
    }

    public function logout(): void
    {
        if ($this->stream === null) {
            return;
        }
        try {
            $this->befehl(['LOGOUT']);
        } catch (ImapException $e) {
            // Abmelden ist Höflichkeit; scheitert es, ist die Verbindung
            // ohnehin weg.
        }
        $this->schliessen();
    }

    // =================================================================
    // Ordner
    // =================================================================

    /**
     * Alle Ordner. 'name' ist der rohe Name (modifiziertes UTF-7) - nur
     * er taugt als Argument für weitere Befehle; 'display' ist der
     * vollständige Name in UTF-8. Jede Sonderrolle wird höchstens einmal
     * vergeben, damit der Abgleich eindeutig weiß, wohin z. B. Gesendetes
     * gehört.
     */
    public function listFolders(): array
    {
        $caps = $this->capabilities();
        $befehl = 'LIST "" "*"';
        if (in_array('SPECIAL-USE', $caps, true) && in_array('LIST-EXTENDED', $caps, true)) {
            $befehl .= ' RETURN (SPECIAL-USE)';
        }
        $antwort = $this->befehl([$befehl]);

        $ordner = [];
        $raenge = [];
        foreach ($antwort['untagged'] as $zeile) {
            [$typ, , $rest] = $this->untaggedZerlegen($zeile);
            if ($typ !== 'LIST') {
                continue;
            }
            $w = self::parse($rest);
            if (!is_array($w[0] ?? null) || !array_key_exists(2, $w) || !is_scalar($w[2])) {
                continue;
            }
            $flags = array_values(array_filter($w[0], 'is_string'));
            $name = (string)$w[2];
            if (strcasecmp($name, 'INBOX') === 0) {
                $name = 'INBOX';
            }
            $selectable = true;
            foreach ($flags as $f) {
                if (strcasecmp($f, '\Noselect') === 0 || strcasecmp($f, '\NonExistent') === 0) {
                    $selectable = false;
                }
            }
            $rolle = mail_sonderrolle_rang($name, $flags);
            $ordner[] = [
                'name'       => $name,
                'display'    => mail_utf7_decode($name),
                'delimiter'  => is_string($w[1]) ? $w[1] : '',
                'flags'      => $flags,
                'special'    => $rolle[0] ?? null,
                'selectable' => $selectable,
            ];
            $raenge[] = $rolle[1] ?? PHP_INT_MAX;
        }

        // Doppelte Rollen auflösen: der Ordner mit dem besten Rang
        // (Flag vor Namensliste, innerhalb der Liste deren Reihenfolge)
        // behält sie.
        $bester = [];
        foreach ($ordner as $i => $o) {
            if ($o['special'] === null || !$o['selectable']) {
                continue;
            }
            $r = $o['special'];
            if (!isset($bester[$r]) || $raenge[$i] < $raenge[$bester[$r]]) {
                $bester[$r] = $i;
            }
        }
        foreach ($ordner as $i => $o) {
            if ($o['special'] !== null && ($bester[$o['special']] ?? null) !== $i) {
                $ordner[$i]['special'] = null;
            }
        }
        return $ordner;
    }

    /** STATUS eines Ordners (roher Name; UTF-8 wird selbst kodiert). */
    public function status(string $folder): array
    {
        $antwort = $this->befehl(['STATUS ', $this->ordnerArg($folder), ' (MESSAGES UNSEEN UIDNEXT UIDVALIDITY)']);
        $werte = [];
        foreach ($antwort['untagged'] as $zeile) {
            [$typ, , $rest] = $this->untaggedZerlegen($zeile);
            if ($typ !== 'STATUS') {
                continue;
            }
            $w = self::parse($rest);
            $liste = is_array($w[1] ?? null) ? $w[1] : [];
            for ($i = 0; $i + 1 < count($liste); $i += 2) {
                if (is_string($liste[$i])) {
                    $werte[strtoupper($liste[$i])] = (int)$liste[$i + 1];
                }
            }
        }
        return [
            'messages'    => $werte['MESSAGES'] ?? 0,
            'unseen'      => $werte['UNSEEN'] ?? 0,
            'uidnext'     => $werte['UIDNEXT'] ?? 0,
            'uidvalidity' => $werte['UIDVALIDITY'] ?? 0,
        ];
    }

    /** SELECT (bzw. EXAMINE bei $readonly). */
    public function select(string $folder, bool $readonly = false): array
    {
        $antwort = $this->befehl([($readonly ? 'EXAMINE ' : 'SELECT '), $this->ordnerArg($folder)]);
        $erg = ['exists' => 0, 'uidvalidity' => 0, 'uidnext' => 0];
        foreach ($antwort['untagged'] as $zeile) {
            if (preg_match('/^\* (\d+) EXISTS/i', $zeile, $m)) {
                $erg['exists'] = (int)$m[1];
            } elseif (preg_match('/^\* OK \[UIDVALIDITY (\d+)\]/i', $zeile, $m)) {
                $erg['uidvalidity'] = (int)$m[1];
            } elseif (preg_match('/^\* OK \[UIDNEXT (\d+)\]/i', $zeile, $m)) {
                $erg['uidnext'] = (int)$m[1];
            }
        }
        return $erg;
    }

    // =================================================================
    // Suchen und Abrufen
    // =================================================================

    /** UID SEARCH; $criteria geht ROH an den Server - nur feste Kriterien übergeben. */
    public function uidSearch(string $criteria): array
    {
        if (preg_match('/[\r\n]/', $criteria)) {
            throw new ImapException('Suchkriterium mit Zeilenumbruch abgelehnt.');
        }
        return $this->sucheAuswerten($this->befehl(['UID SEARCH ' . $criteria]));
    }

    /** Volltextsuche; der Text geht als Literal, Umlaute damit unverfälscht. */
    public function uidSearchText(string $text): array
    {
        try {
            return $this->sucheAuswerten($this->befehl(['UID SEARCH CHARSET UTF-8 TEXT ', ['literal' => $text]]));
        } catch (ImapException $e) {
            // Server ohne UTF-8-Suche (BADCHARSET): reiner ASCII-Text geht
            // auch ohne Zeichensatzangabe.
            if ($this->stream !== null && preg_match('/^[\x20-\x7e]*$/', $text) && stripos($e->getMessage(), 'BADCHARSET') !== false) {
                return $this->sucheAuswerten($this->befehl(['UID SEARCH TEXT ', $this->astring($text)]));
            }
            throw $e;
        }
    }

    private function sucheAuswerten(array $antwort): array
    {
        $uids = [];
        foreach ($antwort['untagged'] as $zeile) {
            if (preg_match('/^\* SEARCH((?: \d+)*)/i', $zeile, $m)) {
                foreach (preg_split('/\s+/', trim($m[1]), -1, PREG_SPLIT_NO_EMPTY) as $u) {
                    $uids[] = (int)$u;
                }
            }
        }
        $uids = array_values(array_unique($uids));
        sort($uids);
        return $uids;
    }

    /**
     * Kopfzeilen für die Liste. BODY.PEEK, damit das Abrufen nichts als
     * gelesen markiert; BODYSTRUCTURE nur für has_attachments.
     */
    public function fetchHeaders(string $uidSet): array
    {
        $this->uidSetPruefen($uidSet);
        $antwort = $this->befehl(['UID FETCH ' . $uidSet
            . ' (UID FLAGS INTERNALDATE RFC822.SIZE ENVELOPE BODYSTRUCTURE BODY.PEEK[HEADER.FIELDS (REFERENCES)])']);

        $erg = [];
        foreach ($this->fetchAuswerten($antwort) as $d) {
            if (!isset($d['UID']) || !array_key_exists('ENVELOPE', $d)) {
                continue; // unaufgeforderte FLAGS-Meldung zu einer anderen Mail
            }
            $env = is_array($d['ENVELOPE']) ? array_values($d['ENVELOPE']) : [];
            $von = $this->adressen($env[2] ?? null);

            $refs = '';
            foreach ($d as $k => $v) {
                if (str_starts_with($k, 'BODY[HEADER.FIELDS') && is_string($v)) {
                    $refs = $this->kopfWert($v, 'References');
                }
            }

            $hatAnhang = false;
            if (is_array($d['BODYSTRUCTURE'] ?? null)) {
                $hatAnhang = mime_bodies(mime_structure_parse($d['BODYSTRUCTURE']))['attachments'] !== [];
            }

            $erg[] = [
                'uid'             => (int)$d['UID'],
                'flags'           => $this->flagListe($d['FLAGS'] ?? []),
                'size'            => (int)($d['RFC822.SIZE'] ?? 0),
                'date'            => $this->datum(is_string($d['INTERNALDATE'] ?? null) ? $d['INTERNALDATE'] : '', is_string($env[0] ?? null) ? $env[0] : ''),
                'subject'         => is_string($env[1] ?? null) ? mime_header_decode($env[1]) : '',
                'from_name'       => $von[0][0] ?? '',
                'from_email'      => $von[0][1] ?? '',
                'to'              => $this->adressen($env[5] ?? null),
                'cc'              => $this->adressen($env[6] ?? null),
                'reply_to'        => $this->adressen($env[4] ?? null),
                'message_id'      => is_string($env[9] ?? null) ? trim($env[9]) : '',
                'in_reply_to'     => is_string($env[8] ?? null) ? trim($env[8]) : '',
                'references'      => $refs,
                'has_attachments' => $hatAnhang,
            ];
        }
        usort($erg, fn($a, $b) => $a['uid'] <=> $b['uid']);
        return $erg;
    }

    /** Nur Flags: [uid => string[]]. */
    public function fetchFlags(string $uidSet): array
    {
        $this->uidSetPruefen($uidSet);
        $antwort = $this->befehl(['UID FETCH ' . $uidSet . ' (UID FLAGS)']);
        $erg = [];
        foreach ($this->fetchAuswerten($antwort) as $d) {
            if (isset($d['UID']) && array_key_exists('FLAGS', $d)) {
                $erg[(int)$d['UID']] = $this->flagListe($d['FLAGS']);
            }
        }
        ksort($erg);
        return $erg;
    }

    /** Aufbau einer Mail als Baum (siehe mime_structure_parse()). */
    public function fetchStructure(int $uid): array
    {
        $antwort = $this->befehl(['UID FETCH ' . $this->uidPruefen($uid) . ' (UID BODYSTRUCTURE)']);
        foreach ($this->fetchAuswerten($antwort) as $d) {
            if ((int)($d['UID'] ?? 0) === $uid && is_array($d['BODYSTRUCTURE'] ?? null)) {
                return mime_structure_parse($d['BODYSTRUCTURE']);
            }
        }
        throw new ImapException('Nachricht ' . $uid . ' nicht gefunden.');
    }

    /**
     * Einen Teil roh holen (Transfer-Kodierung NICHT entfernt - das macht
     * mime_decode_transfer() mit der Kodierung aus der Struktur).
     * BODY.PEEK, damit erst das Panel entscheidet, wann \Seen gesetzt wird.
     */
    public function fetchPart(int $uid, string $section): string
    {
        // Der Abschnitt landet im Befehl: nur Nummern und die drei
        // Schlüsselwörter, sonst könnte er den Befehl erweitern.
        if (!preg_match('/^(?:\d+(?:\.\d+)*(?:\.(?:MIME|HEADER|TEXT))?|HEADER|TEXT|)$/i', $section)) {
            throw new ImapException('Unzulässiger Abschnitt.');
        }
        $antwort = $this->befehl(['UID FETCH ' . $this->uidPruefen($uid) . ' (UID BODY.PEEK[' . $section . '])']);
        $gesucht = 'BODY[' . strtoupper($section) . ']';
        foreach ($this->fetchAuswerten($antwort) as $d) {
            if ((int)($d['UID'] ?? 0) !== $uid) {
                continue;
            }
            if (array_key_exists($gesucht, $d)) {
                return is_string($d[$gesucht]) ? $d[$gesucht] : '';
            }
        }
        throw new ImapException('Teil ' . $section . ' der Nachricht ' . $uid . ' nicht gefunden.');
    }

    // =================================================================
    // Ändern
    // =================================================================

    /** Flags setzen ('+') oder entfernen ('-'). */
    public function store(array $uids, string $mode, array $flags): void
    {
        if ($mode !== '+' && $mode !== '-') {
            throw new ImapException('Unzulässiger Modus für STORE.');
        }
        $menge = $this->uidMenge($uids);
        if ($menge === '' || $flags === []) {
            return;
        }
        $this->befehl(['UID STORE ' . $menge . ' ' . $mode . 'FLAGS.SILENT (' . $this->flagsText($flags) . ')']);
    }

    /**
     * Verschieben. Ohne MOVE (RFC 6851) der klassische Weg: kopieren,
     * Original als gelöscht markieren, löschen. Ohne UIDPLUS bleibt dafür
     * nur das allgemeine EXPUNGE - das entfernt auch Mails, die ein
     * anderes Programm schon als \Deleted markiert, aber nicht gelöscht
     * hat. Das ist das Verhalten jedes klassischen Mailprogramms, und
     * solche Mails gelten nach IMAP-Verständnis bereits als gelöscht.
     */
    public function move(array $uids, string $target): void
    {
        $menge = $this->uidMenge($uids);
        if ($menge === '') {
            return;
        }
        if (in_array('MOVE', $this->capabilities(), true)) {
            $this->befehl(['UID MOVE ' . $menge . ' ', $this->ordnerArg($target)]);
            return;
        }
        $this->befehl(['UID COPY ' . $menge . ' ', $this->ordnerArg($target)]);
        $this->befehl(['UID STORE ' . $menge . ' +FLAGS.SILENT (\Deleted)']);
        $this->loeschenAusfuehren($menge);
    }

    /** Endgültig löschen (nicht: in den Papierkorb - das ist move()). */
    public function delete(array $uids): void
    {
        $menge = $this->uidMenge($uids);
        if ($menge === '') {
            return;
        }
        $this->befehl(['UID STORE ' . $menge . ' +FLAGS.SILENT (\Deleted)']);
        $this->loeschenAusfuehren($menge);
    }

    private function loeschenAusfuehren(string $menge): void
    {
        if (in_array('UIDPLUS', $this->capabilities(), true)) {
            $this->befehl(['UID EXPUNGE ' . $menge]);
        } else {
            $this->befehl(['EXPUNGE']);
        }
    }

    /**
     * Fertige Nachricht in einem Ordner ablegen (Gesendet, Entwürfe).
     * Zeilenenden werden zu CRLF - IMAP verlangt das, und PHPMailer oder
     * von Hand gebaute Nachrichten liefern nicht immer CRLF.
     */
    public function append(string $folder, string $rfc822, array $flags = []): void
    {
        $rfc822 = preg_replace("/\r?\n/", "\r\n", $rfc822) ?? $rfc822;
        $teile = ['APPEND ', $this->ordnerArg($folder), ' '];
        if ($flags !== []) {
            $teile[] = '(' . $this->flagsText($flags) . ') ';
        }
        $teile[] = ['literal' => $rfc822];
        $this->befehl($teile);
    }

    // =================================================================
    // Antwortparser
    // =================================================================

    /**
     * Eine IMAP-Antwort (ohne "* " / Tag) in Werte zerlegen: Listen als
     * Arrays, NIL als null, quoted strings und Literale {n} als Strings,
     * Atome als Strings. Atome mit eckigen Klammern bleiben ganz
     * (BODY[HEADER.FIELDS (REFERENCES)] ist EIN Schlüssel, auch wenn
     * Leerzeichen und Klammern darin stehen). Öffentlich, damit Tests
     * und Fixtures denselben Parser nutzen wie der Betrieb.
     */
    public static function parse(string $s): array
    {
        $pos = 0;
        return self::parseListe($s, $pos, false);
    }

    private static function parseListe(string $s, int &$pos, bool $inKlammer): array
    {
        $werte = [];
        $len = strlen($s);
        while ($pos < $len) {
            $c = $s[$pos];
            if ($c === ' ' || $c === "\r" || $c === "\n" || $c === "\t") {
                $pos++;
                continue;
            }
            if ($c === ')') {
                $pos++;
                if ($inKlammer) {
                    return $werte;
                }
                continue; // überzählige Klammer: übergehen statt abbrechen
            }
            if ($c === '(') {
                $pos++;
                $werte[] = self::parseListe($s, $pos, true);
                continue;
            }
            if ($c === '"') {
                $werte[] = self::parseQuoted($s, $pos);
                continue;
            }
            if ($c === '{' && preg_match('/\G\{(\d+)\+?\}\r?\n/', $s, $m, 0, $pos)) {
                $pos += strlen($m[0]);
                $n = (int)$m[1];
                $werte[] = (string)substr($s, $pos, $n);
                $pos += $n;
                continue;
            }
            // Atom (inklusive [ ... ] am Stück)
            $start = $pos;
            while ($pos < $len) {
                $c = $s[$pos];
                if ($c === ' ' || $c === '(' || $c === ')' || $c === "\r" || $c === "\n" || $c === "\t") {
                    break;
                }
                if ($c === '[') {
                    $ende = strpos($s, ']', $pos);
                    $pos = $ende === false ? $len : $ende + 1;
                    continue;
                }
                $pos++;
            }
            if ($pos === $start) {
                $pos++;
                continue;
            }
            $atom = substr($s, $start, $pos - $start);
            $werte[] = strcasecmp($atom, 'NIL') === 0 ? null : $atom;
        }
        return $werte;
    }

    private static function parseQuoted(string $s, int &$pos): string
    {
        $pos++; // öffnendes "
        $erg = '';
        $len = strlen($s);
        while ($pos < $len) {
            $c = $s[$pos];
            if ($c === '\\' && $pos + 1 < $len) {
                $erg .= $s[$pos + 1];
                $pos += 2;
                continue;
            }
            if ($c === '"') {
                $pos++;
                return $erg;
            }
            $erg .= $c;
            $pos++;
        }
        return $erg;
    }

    // =================================================================
    // Befehle senden, Antworten lesen
    // =================================================================

    /**
     * Befehl mit eigenem Tag senden und bis zur getaggten Antwort lesen.
     * $teile: Strings gehen roh, ['literal' => $daten] als synchrones
     * Literal (erst {n} senden, auf "+" warten, dann die Daten) - das
     * versteht jeder Server, auch ohne LITERAL+.
     *
     * @return array{untagged:string[],text:string}
     */
    private function befehl(array $teile): array
    {
        if ($this->stream === null) {
            throw new ImapException('Keine Verbindung zum IMAP-Server.');
        }
        $tag = sprintf('A%04d', ++$this->zaehler);
        $name = strtoupper(strtok(is_string($teile[0] ?? null) ? $teile[0] : 'BEFEHL', ' '));
        if ($name === 'UID') {
            $name .= ' ' . strtoupper((string)strtok(' '));
        }
        $untagged = [];
        $puffer = $tag . ' ';
        foreach ($teile as $teil) {
            if (is_array($teil)) {
                $daten = (string)$teil['literal'];
                $this->schreiben($puffer . '{' . strlen($daten) . "}\r\n");
                $this->aufFortsetzungWarten($tag, $name, $untagged);
                $puffer = $daten;
            } else {
                $puffer .= $teil;
            }
        }
        $this->schreiben($puffer . "\r\n");

        while (true) {
            $zeile = $this->antwortLesen();
            if (str_starts_with($zeile, '* ')) {
                $this->untaggedMerken($zeile);
                $untagged[] = $zeile;
                continue;
            }
            if (str_starts_with($zeile, $tag . ' ')) {
                return ['untagged' => $untagged, 'text' => $this->tagAuswerten($zeile, $tag, $name)];
            }
            // "+" ohne Literal oder fremdes Tag: übergehen.
        }
    }

    private function aufFortsetzungWarten(string $tag, string $name, array &$untagged): void
    {
        while (true) {
            $zeile = $this->antwortLesen();
            if (str_starts_with($zeile, '+')) {
                return;
            }
            if (str_starts_with($zeile, '* ')) {
                $this->untaggedMerken($zeile);
                $untagged[] = $zeile;
                continue;
            }
            if (str_starts_with($zeile, $tag . ' ')) {
                $this->tagAuswerten($zeile, $tag, $name);
                // OK ohne "+" wäre ein Protokollfehler des Servers.
                throw new ImapException('IMAP-Server hat das Literal nicht angenommen (' . $name . ').');
            }
        }
    }

    /** Getaggte Antwort prüfen; NO/BAD → ImapException mit Servertext. */
    private function tagAuswerten(string $zeile, string $tag, string $name): string
    {
        $rest = substr($zeile, strlen($tag) + 1);
        $teile = explode(' ', $rest, 2);
        $status = strtoupper($teile[0]);
        $text = $teile[1] ?? '';
        if ($status !== 'OK') {
            throw new ImapException('IMAP-Befehl ' . $name . ' abgelehnt: ' . $this->textKuerzen($text !== '' ? $text : $status));
        }
        $this->codeAuswerten($text);
        return $text;
    }

    /** Antwortcode [CAPABILITY ...] auswerten, wo immer er steht. */
    private function codeAuswerten(string $text): void
    {
        if (preg_match('/^\s*(?:OK\s+)?\[CAPABILITY ([^\]]*)\]/i', $text, $m)) {
            $this->capsSetzen($m[1]);
        }
    }

    private function untaggedMerken(string $zeile): void
    {
        if (preg_match('/^\* CAPABILITY (.*)$/is', $zeile, $m)) {
            $this->capsSetzen($m[1]);
        } elseif (preg_match('/^\* (?:OK|PREAUTH) (.*)$/is', $zeile, $m)) {
            $this->codeAuswerten($m[1]);
        }
    }

    private function capsSetzen(string $liste): void
    {
        $this->caps = array_values(array_unique(array_map('strtoupper', preg_split('/\s+/', trim($liste), -1, PREG_SPLIT_NO_EMPTY))));
    }

    /** "* 12 FETCH (...)" → [typ, zahl|null, rest]. */
    private function untaggedZerlegen(string $zeile): array
    {
        if (preg_match('/^\* (?:(\d+) )?([A-Za-z][A-Za-z0-9\-]*)(?: (.*))?$/s', $zeile, $m)) {
            return [strtoupper($m[2]), $m[1] !== '' ? (int)$m[1] : null, $m[3] ?? ''];
        }
        return ['', null, ''];
    }

    /**
     * FETCH-Antworten je Nachricht zusammenführen (ein Server darf die
     * Daten einer Mail auf mehrere FETCH-Zeilen verteilen). Schlüssel in
     * Großbuchstaben, BODY[...]<n> ohne den Ursprung.
     */
    private function fetchAuswerten(array $antwort): array
    {
        $nachSeq = [];
        foreach ($antwort['untagged'] as $zeile) {
            [$typ, $seq, $rest] = $this->untaggedZerlegen($zeile);
            if ($typ !== 'FETCH' || $seq === null) {
                continue;
            }
            $w = self::parse($rest);
            $liste = is_array($w[0] ?? null) ? $w[0] : [];
            for ($i = 0; $i + 1 < count($liste); $i += 2) {
                if (!is_string($liste[$i])) {
                    continue;
                }
                $schluessel = strtoupper(preg_replace('/<\d+>$/', '', $liste[$i]) ?? $liste[$i]);
                $nachSeq[$seq][$schluessel] = $liste[$i + 1];
            }
        }
        return array_values($nachSeq);
    }

    /** Eine vollständige Antwort lesen, Literale {n} eingeschlossen. */
    private function antwortLesen(): string
    {
        $antwort = '';
        while (true) {
            $zeile = $this->zeileLesen();
            $antwort .= $zeile;
            if (preg_match('/\{(\d+)\+?\}\r?\n$/', $zeile, $m)) {
                $antwort .= $this->bytesLesen((int)$m[1]);
                continue;
            }
            break;
        }
        if (str_ends_with($antwort, "\r\n")) {
            return substr($antwort, 0, -2);
        }
        return rtrim($antwort, "\n");
    }

    private function zeileLesen(): string
    {
        $zeile = '';
        while (true) {
            $teil = fgets($this->stream, 65536);
            if ($teil === false || $teil === '') {
                $this->leseFehler();
            }
            $zeile .= $teil;
            if (str_ends_with($zeile, "\n")) {
                return $zeile;
            }
            $this->zeitPruefen();
        }
    }

    private function bytesLesen(int $n): string
    {
        $daten = '';
        while (strlen($daten) < $n) {
            $teil = fread($this->stream, min(65536, $n - strlen($daten)));
            if ($teil === false || $teil === '') {
                $this->leseFehler();
            }
            $daten .= $teil;
        }
        return $daten;
    }

    private function zeitPruefen(): void
    {
        if ($this->stream !== null && stream_get_meta_data($this->stream)['timed_out']) {
            $this->leseFehler();
        }
    }

    /** @return never */
    private function leseFehler(): void
    {
        $zeit = $this->stream !== null && stream_get_meta_data($this->stream)['timed_out'];
        $this->schliessen();
        throw new ImapException($zeit
            ? 'Zeitüberschreitung: der IMAP-Server antwortet nicht (' . $this->timeout . ' s).'
            : 'Verbindung vom IMAP-Server getrennt.');
    }

    private function schreiben(string $daten): void
    {
        if ($this->stream === null) {
            throw new ImapException('Keine Verbindung zum IMAP-Server.');
        }
        $gesamt = strlen($daten);
        $gesendet = 0;
        while ($gesendet < $gesamt) {
            $n = @fwrite($this->stream, substr($daten, $gesendet, 65536));
            if ($n === false || $n === 0) {
                $this->schliessen();
                throw new ImapException('Senden an den IMAP-Server fehlgeschlagen.');
            }
            $gesendet += $n;
        }
    }

    private function schliessen(): void
    {
        if ($this->stream !== null) {
            @fclose($this->stream);
            $this->stream = null;
        }
    }

    // =================================================================
    // Hilfen
    // =================================================================

    /**
     * String als IMAP-astring: druckbares ASCII als quoted string (mit
     * \" und \\), alles andere (Umlaute, Steuerzeichen) als Literal -
     * in einem quoted string sind 8-Bit-Zeichen und CR/LF nicht erlaubt.
     */
    private function astring(string $s): string|array
    {
        if (preg_match('/^[\x20-\x7e]*$/', $s) && strlen($s) <= 1024) {
            return '"' . str_replace(['\\', '"'], ['\\\\', '\\"'], $s) . '"';
        }
        return ['literal' => $s];
    }

    /** Ordnername als Argument; UTF-8 mit Nicht-ASCII wird zuerst UTF-7. */
    private function ordnerArg(string $folder): string|array
    {
        if (!preg_match('/^[\x20-\x7e]*$/', $folder) && mb_check_encoding($folder, 'UTF-8')) {
            $folder = mail_utf7_encode($folder);
        }
        return $this->astring($folder);
    }

    private function uidPruefen(int $uid): string
    {
        if ($uid < 1) {
            throw new ImapException('Unzulässige UID.');
        }
        return (string)$uid;
    }

    /** Roh übergebene UID-Mengen ("1:*", "4,7:9") dürfen nur das enthalten. */
    private function uidSetPruefen(string $uidSet): void
    {
        if (!preg_match('/^(?:\d+|\*)(?::(?:\d+|\*))?(?:,(?:\d+|\*)(?::(?:\d+|\*))?)*$/', $uidSet)) {
            throw new ImapException('Unzulässige UID-Menge.');
        }
    }

    /** [1,2,3,7] → "1:3,7". */
    private function uidMenge(array $uids): string
    {
        $zahlen = [];
        foreach ($uids as $u) {
            $u = (int)$u;
            if ($u > 0) {
                $zahlen[$u] = true;
            }
        }
        $zahlen = array_keys($zahlen);
        sort($zahlen);
        $teile = [];
        $i = 0;
        $n = count($zahlen);
        while ($i < $n) {
            $von = $zahlen[$i];
            while ($i + 1 < $n && $zahlen[$i + 1] === $zahlen[$i] + 1) {
                $i++;
            }
            $teile[] = $von === $zahlen[$i] ? (string)$von : $von . ':' . $zahlen[$i];
            $i++;
        }
        return implode(',', $teile);
    }

    /** Flags prüfen und als Text; nur Atome wie \Seen oder $Label1. */
    private function flagsText(array $flags): string
    {
        foreach ($flags as $f) {
            if (!is_string($f) || !preg_match('/^\\\\?[A-Za-z0-9$_.\-]+$/', $f)) {
                throw new ImapException('Unzulässiges Flag.');
            }
        }
        return implode(' ', $flags);
    }

    private function flagListe($roh): array
    {
        return is_array($roh) ? array_values(array_filter($roh, 'is_string')) : [];
    }

    /** Adressliste aus dem ENVELOPE → [[name, email], ...]; Gruppen-Marker übersprungen. */
    private function adressen($roh): array
    {
        $erg = [];
        if (!is_array($roh)) {
            return $erg;
        }
        foreach ($roh as $a) {
            if (!is_array($a)) {
                continue;
            }
            $a = array_values($a);
            $mailbox = is_string($a[2] ?? null) ? $a[2] : '';
            $host = is_string($a[3] ?? null) ? $a[3] : '';
            if ($host === '') {
                continue; // Beginn/Ende einer Gruppe (RFC 3501 7.4.2)
            }
            $name = is_string($a[0] ?? null) ? mime_header_decode($a[0]) : '';
            $erg[] = [$name, $mailbox . '@' . $host];
        }
        return $erg;
    }

    /** Wert einer Kopfzeile aus einem Kopfblock, entfaltet. */
    private function kopfWert(string $kopf, string $feld): string
    {
        $kopf = preg_replace('/\r?\n[ \t]+/', ' ', $kopf) ?? $kopf;
        if (preg_match('/^' . preg_quote($feld, '/') . ':[ \t]*(.*)$/mi', $kopf, $m)) {
            return trim(preg_replace('/\s+/', ' ', $m[1]) ?? $m[1]);
        }
        return '';
    }

    /**
     * INTERNALDATE ("17-Dec-2026 09:30:00 +0000") in die Zeitzone von
     * PHP als 'Y-m-d H:i:s'. INTERNALDATE ist der Eingang beim Server -
     * zuverlässiger als das Date des Absenders, dessen Uhr falsch gehen
     * kann; das dient nur als Rückfall.
     */
    private function datum(string $internal, string $envDate): string
    {
        $zone = new DateTimeZone(date_default_timezone_get());
        $d = DateTimeImmutable::createFromFormat('j-M-Y H:i:s O', trim($internal));
        if ($d === false && $envDate !== '') {
            $ts = strtotime(preg_replace('/\s*\([^)]*\)\s*$/', '', $envDate) ?? $envDate);
            $d = $ts !== false ? (new DateTimeImmutable('@' . $ts)) : false;
        }
        if ($d === false) {
            return '1970-01-01 00:00:00';
        }
        return $d->setTimezone($zone)->format('Y-m-d H:i:s');
    }

    private function textKuerzen(string $text): string
    {
        $text = trim(preg_replace('/[\x00-\x1F\x7F]+/', ' ', $text) ?? '');
        return mb_strlen($text) > 200 ? mb_substr($text, 0, 200) . '…' : $text;
    }
}

// =====================================================================
// Ordnernamen: modifiziertes UTF-7 (RFC 3501 5.1.3)
// =====================================================================

/**
 * UTF-8 → modifiziertes UTF-7. Druckbares ASCII bleibt, '&' wird '&-',
 * alles andere wird als UTF-16BE in Base64 (mit ',' statt '/', ohne
 * Auffüllung) zwischen '&' und '-' geschrieben.
 */
function mail_utf7_encode(string $utf8): string
{
    $erg = '';
    $puffer = '';
    $leeren = function () use (&$erg, &$puffer): void {
        if ($puffer !== '') {
            $b64 = rtrim(base64_encode(mb_convert_encoding($puffer, 'UTF-16BE', 'UTF-8')), '=');
            $erg .= '&' . str_replace('/', ',', $b64) . '-';
            $puffer = '';
        }
    };
    if (!mb_check_encoding($utf8, 'UTF-8')) {
        $utf8 = mb_scrub($utf8, 'UTF-8');
    }
    foreach (mb_str_split($utf8, 1, 'UTF-8') as $zeichen) {
        $o = ord($zeichen[0]);
        if (strlen($zeichen) === 1 && $o >= 0x20 && $o <= 0x7e) {
            $leeren();
            $erg .= $zeichen === '&' ? '&-' : $zeichen;
        } else {
            $puffer .= $zeichen;
        }
    }
    $leeren();
    return $erg;
}

/** Modifiziertes UTF-7 → UTF-8. Unlesbare Abschnitte bleiben, wie sie sind. */
function mail_utf7_decode(string $utf7): string
{
    $erg = preg_replace_callback('/&([^-]*)-/', function (array $m): string {
        if ($m[1] === '') {
            return '&';
        }
        $b64 = str_replace(',', '/', $m[1]);
        if (!preg_match('/^[A-Za-z0-9+\/]+$/', $b64)) {
            return $m[0];
        }
        $bytes = base64_decode($b64 . str_repeat('=', (4 - strlen($b64) % 4) % 4), true);
        if ($bytes === false || $bytes === '' || strlen($bytes) % 2 !== 0) {
            return $m[0];
        }
        $text = @mb_convert_encoding($bytes, 'UTF-8', 'UTF-16BE');
        return is_string($text) && mb_check_encoding($text, 'UTF-8') ? $text : $m[0];
    }, $utf7) ?? $utf7;
    return mb_check_encoding($erg, 'UTF-8') ? $erg : mb_scrub($erg, 'UTF-8');
}

// =====================================================================
// Sonderordner
// =====================================================================

/**
 * Sonderrolle eines Ordners: 'inbox'|'drafts'|'sent'|'junk'|'trash'|
 * 'archive' oder null. Zuerst das SPECIAL-USE-Flag (RFC 6154), sonst
 * die Namensliste - IONOS-Postfächer ohne SPECIAL-USE heißen auf
 * Deutsch "Gesendete Objekte", "Papierkorb", "Spam", "Entwürfe".
 * $name darf roh (UTF-7) oder UTF-8 sein.
 */
function imap_sonderrolle(string $name, array $flags): ?string
{
    return mail_sonderrolle_rang($name, $flags)[0] ?? null;
}

/**
 * Wie imap_sonderrolle(), zusätzlich mit Rang (0 = per Flag, sonst
 * Position in der Namensliste + 1). listFolders() vergibt damit jede
 * Rolle nur einmal, wenn etwa "Gesendet" und "Gesendete Objekte"
 * nebeneinander existieren.
 *
 * @return array{0:string,1:int}|null
 */
function mail_sonderrolle_rang(string $name, array $flags): ?array
{
    if (strcasecmp($name, 'INBOX') === 0) {
        return ['inbox', 0];
    }
    $nachFlag = ['\\drafts' => 'drafts', '\\sent' => 'sent', '\\junk' => 'junk', '\\trash' => 'trash', '\\archive' => 'archive'];
    foreach ($flags as $f) {
        if (is_string($f) && isset($nachFlag[strtolower($f)])) {
            return [$nachFlag[strtolower($f)], 0];
        }
    }

    // Reihenfolge = Vorrang. Die deutschen IONOS-Namen zuerst: das
    // Panel ist für ein deutsches IONOS-Postfach gebaut, und dort ist
    // "Gesendete Objekte" der Ordner, den der Webmailer befüllt.
    static $liste = [
        'drafts'  => ['entwürfe', 'entwurf', 'drafts', 'draft'],
        'sent'    => ['gesendete objekte', 'gesendet', 'gesendete elemente', 'sent', 'sent items', 'sent messages', 'sent mail'],
        'trash'   => ['papierkorb', 'gelöschte objekte', 'gelöschte elemente', 'trash', 'deleted items', 'deleted messages', 'bin'],
        'junk'    => ['spam', 'junk', 'junk-e-mail', 'junk e-mail', 'junk email', 'junk-mail', 'unerwünscht', 'bulk mail'],
        'archive' => ['archiv', 'archive'],
    ];
    $kandidaten = [$name];
    if (str_contains($name, '&')) {
        $kandidaten[] = mail_utf7_decode($name);
    }
    foreach ($kandidaten as $k) {
        $k = mb_strtolower(trim($k), 'UTF-8');
        // Sonderordner unter INBOX (Courier, manche Hoster): INBOX.Sent
        $k = preg_replace('/^inbox[.\/]/', '', $k) ?? $k;
        foreach ($liste as $rolle => $namen) {
            $pos = array_search($k, $namen, true);
            if ($pos !== false) {
                return [$rolle, $pos + 1];
            }
        }
    }
    return null;
}
