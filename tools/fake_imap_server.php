<?php
/**
 * Nachgebauter IMAP-Server für die Tests des Postfachs.
 * Aufruf: php tools/fake_imap_server.php <port> <szenario.json>
 *
 * Einen Testzugang bei IONOS gibt es nicht; der Client wird deshalb
 * gegen dieses Drehbuch geprüft. Klartext auf 127.0.0.1, genau EIN
 * Client pro Lauf, danach beendet sich der Server. Port 0 lässt das
 * Betriebssystem einen freien Port wählen; sobald der Server lauscht,
 * schreibt er "BEREIT <port>" auf stdout - erst dann darf der Test
 * verbinden.
 *
 * Bewusst unabhängig von includes/imap.php: hätte der Server denselben
 * Parser wie der Client, würde ein Fehler darin auf beiden Seiten
 * gleich falsch und damit unsichtbar.
 *
 * Szenario (JSON):
 *   user, pass        Zugangsdaten für LOGIN
 *   move              bool, Fähigkeit MOVE anbieten (RFC 6851)
 *   special_use       bool, SPECIAL-USE anbieten und Flags in LIST zeigen
 *   uidplus           bool, UIDPLUS (UID EXPUNGE) anbieten
 *   literal_names     bool, Ordnernamen in LIST als Literale senden
 *   stumm             bool, Verbindung annehmen und nichts sagen (Zeitlimit-Test)
 *   log               Datei, in die jeder empfangene Befehl geschrieben wird
 *   folders           [{name (roh, UTF-7), delimiter, flags[], special ("\Sent"...),
 *                       uidvalidity, messages: [{uid, flags[], internaldate, size,
 *                       envelope (roher IMAP-Text), bodystructure (roher IMAP-Text),
 *                       header_references, parts {abschnitt: daten}, raw, text}]}]
 *
 * ENVELOPE und BODYSTRUCTURE stehen fertig im Drehbuch, statt hier aus
 * einer Mail berechnet zu werden: das wäre ein zweiter MIME-Parser, und
 * die Tests sollen gerade echte Serverantworten nachstellen.
 */

if (PHP_SAPI !== 'cli') {
    exit(1);
}

$port = (int)($argv[1] ?? 0);
$sz = json_decode((string)@file_get_contents($argv[2] ?? ''), true);
if (!is_array($sz)) {
    fwrite(STDERR, "Szenario fehlt oder ist kein JSON\n");
    exit(2);
}

$server = @stream_socket_server('tcp://127.0.0.1:' . $port, $nr, $text);
if ($server === false) {
    fwrite(STDERR, "Lauschen fehlgeschlagen: $text\n");
    exit(3);
}
$name = stream_socket_get_name($server, false);
echo 'BEREIT ' . substr($name, strrpos($name, ':') + 1) . "\n";
fflush(STDOUT);

$client = @stream_socket_accept($server, 20);
if ($client === false) {
    exit(4);
}
stream_set_timeout($client, 20);

if (!empty($sz['stumm'])) {
    // Nichts senden, bis der Client aufgibt (EOF) oder 15 s vergehen.
    $ende = time() + 15;
    while (time() < $ende && !feof($client)) {
        $r = [$client];
        $w = $e = null;
        if (@stream_select($r, $w, $e, 1) > 0 && fread($client, 1024) === '') {
            break;
        }
    }
    exit(0);
}

// ---------------------------------------------------------------------
// Zustand
// ---------------------------------------------------------------------
$ordner = [];
foreach ($sz['folders'] ?? [] as $f) {
    $msgs = [];
    foreach ($f['messages'] ?? [] as $m) {
        $msgs[] = $m;
    }
    usort($msgs, fn($a, $b) => $a['uid'] <=> $b['uid']);
    $max = 0;
    foreach ($msgs as $m) {
        $max = max($max, (int)$m['uid']);
    }
    $f['messages'] = $msgs;
    $f['uidnext'] = $f['uidnext'] ?? $max + 1;
    $ordner[$f['name']] = $f;
}
$angemeldet = false;
$gewaehlt = null;

function caps(array $sz, bool $angemeldet): string
{
    $c = 'IMAP4rev1 LITERAL-';
    if (!$angemeldet) {
        return $c . ' AUTH=PLAIN';
    }
    if (!empty($sz['uidplus'])) {
        $c .= ' UIDPLUS';
    }
    if (!empty($sz['move'])) {
        $c .= ' MOVE';
    }
    if (!empty($sz['special_use'])) {
        $c .= ' SPECIAL-USE LIST-EXTENDED';
    }
    return $c;
}

function senden($client, string $s): void
{
    fwrite($client, $s);
}

function protokollieren(array $sz, string $befehl): void
{
    if (!empty($sz['log'])) {
        file_put_contents($sz['log'], $befehl . "\n", FILE_APPEND);
    }
}

/** Ein ganzer Befehl inkl. synchroner Literale; null bei Verbindungsende. */
function befehlLesen($client): ?string
{
    $ganz = '';
    while (true) {
        $zeile = fgets($client);
        if ($zeile === false) {
            return null;
        }
        $ganz .= $zeile;
        if (preg_match('/\{(\d+)(\+?)\}\r\n$/', $zeile, $m)) {
            if ($m[2] === '') {
                fwrite($client, "+ Bereit\r\n");
            }
            $n = (int)$m[1];
            $daten = '';
            while (strlen($daten) < $n) {
                $t = fread($client, $n - strlen($daten));
                if ($t === false || $t === '') {
                    return null;
                }
                $daten .= $t;
            }
            $ganz .= $daten;
            continue;
        }
        // Nur das abschließende CRLF des Befehls entfernen - ein Literal
        // (APPEND) darf selbst auf CRLF enden.
        return str_ends_with($ganz, "\r\n") ? substr($ganz, 0, -2) : rtrim($ganz, "\n");
    }
}

/** Werte zerlegen: Atome, "quoted", {n}-Literale, (Listen), NIL → null. */
function zerlegen(string $s, int &$pos = 0, bool $tief = false): array
{
    $w = [];
    $len = strlen($s);
    while ($pos < $len) {
        $c = $s[$pos];
        if ($c === ' ' || $c === "\r" || $c === "\n") {
            $pos++;
        } elseif ($c === '(') {
            $pos++;
            $w[] = zerlegen($s, $pos, true);
        } elseif ($c === ')') {
            $pos++;
            if ($tief) {
                return $w;
            }
        } elseif ($c === '"') {
            $pos++;
            $t = '';
            while ($pos < $len && $s[$pos] !== '"') {
                if ($s[$pos] === '\\') {
                    $pos++;
                }
                $t .= $s[$pos] ?? '';
                $pos++;
            }
            $pos++;
            $w[] = $t;
        } elseif ($c === '{' && preg_match('/\G\{(\d+)\+?\}\r\n/', $s, $m, 0, $pos)) {
            $pos += strlen($m[0]);
            $w[] = substr($s, $pos, (int)$m[1]);
            $pos += (int)$m[1];
        } else {
            $start = $pos;
            while ($pos < $len && !in_array($s[$pos], [' ', '(', ')', "\r", "\n"], true)) {
                if ($s[$pos] === '[') {
                    $pos = strpos($s, ']', $pos) + 1;
                    continue;
                }
                $pos++;
            }
            $a = substr($s, $start, $pos - $start);
            $w[] = strtoupper($a) === 'NIL' ? null : $a;
        }
    }
    return $w;
}

function q(string $s): string
{
    return '"' . str_replace(['\\', '"'], ['\\\\', '\\"'], $s) . '"';
}

function lit(string $s): string
{
    return '{' . strlen($s) . "}\r\n" . $s;
}

/** UID-Menge auf die vorhandenen UIDs anwenden ("*" = größte UID). */
function uidsAus(string $menge, array $msgs): array
{
    $max = 0;
    foreach ($msgs as $m) {
        $max = max($max, (int)$m['uid']);
    }
    $treffer = [];
    foreach (explode(',', $menge) as $teil) {
        $ab = explode(':', $teil);
        $von = $ab[0] === '*' ? $max : (int)$ab[0];
        $bis = isset($ab[1]) ? ($ab[1] === '*' ? $max : (int)$ab[1]) : $von;
        if ($von > $bis) {
            [$von, $bis] = [$bis, $von];
        }
        foreach ($msgs as $m) {
            if ($m['uid'] >= $von && $m['uid'] <= $bis) {
                $treffer[(int)$m['uid']] = true;
            }
        }
    }
    return array_keys($treffer);
}

function hatFlag(array $m, string $flag): bool
{
    foreach ($m['flags'] ?? [] as $f) {
        if (strcasecmp($f, $flag) === 0) {
            return true;
        }
    }
    return false;
}

/** Envelope/Struktur für per APPEND abgelegte Mails, schlicht aus dem Text. */
function appendNachricht(string $raw, int $uid, array $flags): array
{
    $kopf = explode("\r\n\r\n", $raw, 2)[0];
    $betreff = preg_match('/^Subject: (.*)$/mi', $kopf, $m) ? q(trim($m[1])) : 'NIL';
    return [
        'uid' => $uid, 'flags' => $flags, 'internaldate' => date('d-M-Y H:i:s O'), 'size' => strlen($raw),
        'envelope' => '(NIL ' . $betreff . ' NIL NIL NIL NIL NIL NIL NIL NIL)',
        'bodystructure' => '("text" "plain" ("charset" "utf-8") NIL NIL "8bit" ' . strlen($raw) . ' 1 NIL NIL NIL)',
        'raw' => $raw, 'parts' => [], 'text' => $raw,
    ];
}

// ---------------------------------------------------------------------
// Hauptschleife
// ---------------------------------------------------------------------
senden($client, '* OK [CAPABILITY ' . caps($sz, false) . "] Testserver bereit\r\n");

while (($zeile = befehlLesen($client)) !== null) {
    protokollieren($sz, $zeile);
    $pos = 0;
    $w = zerlegen($zeile, $pos);
    $tag = (string)($w[0] ?? '*');
    $cmd = strtoupper((string)($w[1] ?? ''));
    $args = array_slice($w, 2);
    if ($cmd === 'UID') {
        $cmd = 'UID ' . strtoupper((string)($args[0] ?? ''));
        $args = array_slice($args, 1);
    }
    $ok = fn(string $text = 'erledigt') => senden($client, "$tag OK $text\r\n");
    $no = fn(string $text) => senden($client, "$tag NO $text\r\n");
    $bad = fn(string $text) => senden($client, "$tag BAD $text\r\n");

    $brauchtLogin = !in_array($cmd, ['CAPABILITY', 'LOGIN', 'LOGOUT', 'NOOP', 'STARTTLS'], true);
    if ($brauchtLogin && !$angemeldet) {
        $bad('Bitte zuerst anmelden');
        continue;
    }
    $brauchtOrdner = str_starts_with($cmd, 'UID ') || $cmd === 'EXPUNGE';
    if ($brauchtOrdner && $gewaehlt === null) {
        $bad('Kein Ordner gewaehlt');
        continue;
    }
    $msgs = $gewaehlt !== null ? $ordner[$gewaehlt]['messages'] : [];

    switch ($cmd) {
        case 'CAPABILITY':
            senden($client, '* CAPABILITY ' . caps($sz, $angemeldet) . "\r\n");
            $ok();
            break;

        case 'NOOP':
            $ok();
            break;

        case 'STARTTLS':
            $bad('TLS gibt es im Testserver nicht');
            break;

        case 'LOGIN':
            if (($args[0] ?? null) === ($sz['user'] ?? '') && ($args[1] ?? null) === ($sz['pass'] ?? '')) {
                $angemeldet = true;
                $ok('[CAPABILITY ' . caps($sz, true) . '] angemeldet');
            } else {
                $no('[AUTHENTICATIONFAILED] Anmeldung fehlgeschlagen');
            }
            break;

        case 'LOGOUT':
            senden($client, "* BYE Auf Wiedersehen\r\n");
            $ok();
            fclose($client);
            exit(0);

        case 'LIST':
            foreach ($ordner as $f) {
                $flags = $f['flags'] ?? [];
                if (!empty($sz['special_use']) && !empty($f['special'])) {
                    $flags[] = $f['special'];
                }
                $n = !empty($sz['literal_names']) ? lit($f['name']) : q($f['name']);
                senden($client, '* LIST (' . implode(' ', $flags) . ') ' . q($f['delimiter'] ?? '/') . ' ' . $n . "\r\n");
            }
            $ok();
            break;

        case 'STATUS':
            $f = $ordner[$args[0] ?? ''] ?? null;
            if ($f === null) {
                $no('[NONEXISTENT] Ordner unbekannt');
                break;
            }
            $unseen = count(array_filter($f['messages'], fn($m) => !hatFlag($m, '\\Seen')));
            senden($client, '* STATUS ' . q($f['name']) . ' (MESSAGES ' . count($f['messages']) . ' UNSEEN ' . $unseen
                . ' UIDNEXT ' . $f['uidnext'] . ' UIDVALIDITY ' . $f['uidvalidity'] . ")\r\n");
            $ok();
            break;

        case 'SELECT':
        case 'EXAMINE':
            $f = $ordner[$args[0] ?? ''] ?? null;
            if ($f === null) {
                $gewaehlt = null;
                $no('[NONEXISTENT] Ordner unbekannt');
                break;
            }
            $gewaehlt = $f['name'];
            senden($client, "* FLAGS (\\Answered \\Flagged \\Deleted \\Seen \\Draft)\r\n");
            senden($client, '* ' . count($f['messages']) . " EXISTS\r\n* 0 RECENT\r\n");
            senden($client, '* OK [UIDVALIDITY ' . $f['uidvalidity'] . "] UIDs gueltig\r\n");
            senden($client, '* OK [UIDNEXT ' . $f['uidnext'] . "] naechste UID\r\n");
            $ok($cmd === 'SELECT' ? '[READ-WRITE] gewaehlt' : '[READ-ONLY] gewaehlt');
            break;

        case 'UID SEARCH':
            $treffer = $msgs;
            for ($i = 0; $i < count($args); $i++) {
                $k = strtoupper((string)$args[$i]);
                if ($k === 'CHARSET') {
                    $i++;
                } elseif ($k === 'ALL') {
                    // nichts einschränken
                } elseif ($k === 'SEEN' || $k === 'UNSEEN' || $k === 'FLAGGED' || $k === 'DELETED') {
                    $soll = $k !== 'UNSEEN';
                    $flag = ['SEEN' => '\\Seen', 'UNSEEN' => '\\Seen', 'FLAGGED' => '\\Flagged', 'DELETED' => '\\Deleted'][$k];
                    $treffer = array_filter($treffer, fn($m) => hatFlag($m, $flag) === $soll);
                } elseif ($k === 'UID') {
                    $erlaubt = uidsAus((string)$args[++$i], $msgs);
                    $treffer = array_filter($treffer, fn($m) => in_array((int)$m['uid'], $erlaubt, true));
                } elseif ($k === 'TEXT' || $k === 'BODY' || $k === 'SUBJECT') {
                    $such = (string)$args[++$i];
                    $treffer = array_filter($treffer, function ($m) use ($such) {
                        $heu = ($m['text'] ?? '') . ' ' . ($m['raw'] ?? '') . ' ' . implode(' ', $m['parts'] ?? []);
                        return mb_stripos($heu, $such, 0, 'UTF-8') !== false;
                    });
                }
            }
            $uids = array_map(fn($m) => $m['uid'], $treffer);
            senden($client, '* SEARCH' . ($uids ? ' ' . implode(' ', $uids) : '') . "\r\n");
            $ok();
            break;

        case 'UID FETCH':
            $uids = uidsAus((string)($args[0] ?? ''), $msgs);
            $items = is_array($args[1] ?? null) ? $args[1] : [$args[1] ?? ''];
            foreach ($msgs as $seqIdx => $m) {
                if (!in_array((int)$m['uid'], $uids, true)) {
                    continue;
                }
                $teile = ['UID ' . $m['uid']];
                $seen = false;
                foreach ($items as $it) {
                    $IT = strtoupper((string)$it);
                    if ($IT === 'UID') {
                        continue;
                    } elseif ($IT === 'FLAGS') {
                        $teile[] = 'FLAGS (' . implode(' ', $m['flags'] ?? []) . ')';
                    } elseif ($IT === 'INTERNALDATE') {
                        $teile[] = 'INTERNALDATE ' . q($m['internaldate'] ?? '01-Jan-2026 00:00:00 +0000');
                    } elseif ($IT === 'RFC822.SIZE') {
                        $teile[] = 'RFC822.SIZE ' . (int)($m['size'] ?? 0);
                    } elseif ($IT === 'ENVELOPE') {
                        $teile[] = 'ENVELOPE ' . ($m['envelope'] ?? 'NIL');
                    } elseif ($IT === 'BODYSTRUCTURE') {
                        $teile[] = 'BODYSTRUCTURE ' . ($m['bodystructure'] ?? 'NIL');
                    } elseif (preg_match('/^BODY(\.PEEK)?\[(.*)\]$/', $IT, $bm)) {
                        $abschnitt = $bm[2];
                        if (str_starts_with($abschnitt, 'HEADER.FIELDS')) {
                            $daten = $m['header_references'] ?? "\r\n";
                        } elseif ($abschnitt === '') {
                            $daten = $m['raw'] ?? implode("\r\n", $m['parts'] ?? []);
                        } else {
                            $daten = $m['parts'][$abschnitt] ?? null;
                        }
                        // Der Schlüssel der Antwort ist immer BODY[...], auch bei PEEK.
                        $teile[] = 'BODY[' . $abschnitt . '] ' . ($daten === null ? 'NIL' : lit($daten));
                        if ($bm[1] === '') {
                            $seen = true;
                        }
                    }
                }
                if ($seen && !hatFlag($m, '\\Seen')) {
                    $ordner[$gewaehlt]['messages'][$seqIdx]['flags'][] = '\\Seen';
                }
                senden($client, '* ' . ($seqIdx + 1) . ' FETCH (' . implode(' ', $teile) . ")\r\n");
            }
            $ok();
            break;

        case 'UID STORE':
            $uids = uidsAus((string)($args[0] ?? ''), $msgs);
            $art = strtoupper((string)($args[1] ?? ''));
            $flags = is_array($args[2] ?? null) ? $args[2] : [(string)($args[2] ?? '')];
            if (!preg_match('/^([+-]?)FLAGS(\.SILENT)?$/', $art, $am)) {
                $bad('STORE-Art unbekannt');
                break;
            }
            foreach ($ordner[$gewaehlt]['messages'] as $i => $m) {
                if (!in_array((int)$m['uid'], $uids, true)) {
                    continue;
                }
                $alt = $m['flags'] ?? [];
                if ($am[1] === '+') {
                    foreach ($flags as $f) {
                        if (!hatFlag(['flags' => $alt], $f)) {
                            $alt[] = $f;
                        }
                    }
                } elseif ($am[1] === '-') {
                    $alt = array_values(array_filter($alt, function ($x) use ($flags) {
                        foreach ($flags as $f) {
                            if (strcasecmp($x, $f) === 0) {
                                return false;
                            }
                        }
                        return true;
                    }));
                } else {
                    $alt = $flags;
                }
                $ordner[$gewaehlt]['messages'][$i]['flags'] = $alt;
                if (empty($am[2])) {
                    senden($client, '* ' . ($i + 1) . ' FETCH (UID ' . $m['uid'] . ' FLAGS (' . implode(' ', $alt) . "))\r\n");
                }
            }
            $ok();
            break;

        case 'UID COPY':
        case 'UID MOVE':
            if ($cmd === 'UID MOVE' && empty($sz['move'])) {
                $bad('MOVE wird nicht unterstuetzt');
                break;
            }
            $ziel = (string)($args[1] ?? '');
            if (!isset($ordner[$ziel])) {
                $no('[TRYCREATE] Zielordner unbekannt');
                break;
            }
            $uids = uidsAus((string)($args[0] ?? ''), $msgs);
            foreach ($msgs as $m) {
                if (in_array((int)$m['uid'], $uids, true)) {
                    $kopie = $m;
                    $kopie['uid'] = $ordner[$ziel]['uidnext']++;
                    // Kopien tragen \Deleted nicht mit - wie bei echten Servern
                    // ist das Flag am Original gemeint.
                    $kopie['flags'] = array_values(array_filter($kopie['flags'] ?? [], fn($f) => strcasecmp($f, '\\Deleted') !== 0));
                    $ordner[$ziel]['messages'][] = $kopie;
                }
            }
            if ($cmd === 'UID MOVE') {
                $neu = [];
                $seq = 1;
                foreach ($ordner[$gewaehlt]['messages'] as $m) {
                    if (in_array((int)$m['uid'], $uids, true)) {
                        senden($client, "* $seq EXPUNGE\r\n");
                    } else {
                        $neu[] = $m;
                        $seq++;
                    }
                }
                $ordner[$gewaehlt]['messages'] = $neu;
            }
            $ok();
            break;

        case 'EXPUNGE':
        case 'UID EXPUNGE':
            if ($cmd === 'UID EXPUNGE' && empty($sz['uidplus'])) {
                $bad('UID EXPUNGE braucht UIDPLUS');
                break;
            }
            $nur = $cmd === 'UID EXPUNGE' ? uidsAus((string)($args[0] ?? ''), $msgs) : null;
            $neu = [];
            $seq = 1;
            foreach ($ordner[$gewaehlt]['messages'] as $m) {
                $weg = hatFlag($m, '\\Deleted') && ($nur === null || in_array((int)$m['uid'], $nur, true));
                if ($weg) {
                    senden($client, "* $seq EXPUNGE\r\n");
                } else {
                    $neu[] = $m;
                    $seq++;
                }
            }
            $ordner[$gewaehlt]['messages'] = $neu;
            $ok();
            break;

        case 'APPEND':
            $ziel = (string)($args[0] ?? '');
            if (!isset($ordner[$ziel])) {
                $no('[TRYCREATE] Zielordner unbekannt');
                break;
            }
            $flags = is_array($args[1] ?? null) ? $args[1] : [];
            $raw = (string)end($args);
            $uid = $ordner[$ziel]['uidnext']++;
            $ordner[$ziel]['messages'][] = appendNachricht($raw, $uid, $flags);
            $ok(!empty($sz['uidplus']) ? '[APPENDUID ' . $ordner[$ziel]['uidvalidity'] . ' ' . $uid . '] abgelegt' : 'abgelegt');
            break;

        default:
            $bad('Befehl unbekannt');
    }
}
exit(0);
