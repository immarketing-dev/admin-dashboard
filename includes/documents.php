<?php
/**
 * Dokumente und Vertraege mit Unterschrift im Kundenportal - Fachlogik.
 *
 * Ablauf eines Dokuments:
 *
 *   draft ──sperren──> locked ──senden──> sent ──alle unterschrieben──> completed
 *     ^                  │                  └──einer lehnt ab──> declined
 *     └───entsperren─────┘ (nur solange niemand unterschrieben hat)
 *
 * Unveraenderbarkeit: beim Sperren entsteht das PDF, das unterschrieben
 * wird, und sein SHA-256 (documents.base_sha256). Jede Unterschrift
 * schickt diesen Hash mit; der Server vergleicht ihn mit der Datenbank
 * UND mit der Datei auf der Platte. Danach aendert sich am Inhalt nichts
 * mehr - eine Korrektur heisst "neue Version".
 *
 * Beweissicherung: jede Aktion landet in document_events. Jede Zeile
 * traegt den Hash ihrer Vorgaengerin; wer eine Zeile nachtraeglich
 * aendert oder loescht, bricht die Kette, und dok_kette_pruefen() zeigt
 * die Stelle.
 *
 * Statuswechsel laufen atomar: UPDATE … WHERE status IN (…) und dann die
 * Zahl der getroffenen Zeilen. Zwei gleichzeitige Klicks auf
 * "Unterschreiben" ergeben so genau eine Unterschrift.
 *
 * Alle Funktionen hier sind ohne Sitzung und ohne Anfrage pruefbar
 * (tools/test_documents.php laeuft gegen den SQLite-Spiegel).
 */

require_once __DIR__ . '/doc_markup.php';
require_once __DIR__ . '/document_templates.php';
require_once __DIR__ . '/signature_image.php';
require_once __DIR__ . '/document_pdf.php';
require_once __DIR__ . '/numbering.php';
require_once __DIR__ . '/logging.php';
require_once __DIR__ . '/portal_notify.php';
require_once __DIR__ . '/admin_notify.php';
require_once __DIR__ . '/upload_helper.php';

/** Verzeichnis der Dokumentdateien, relativ zum Projekt. */
const DOK_VERZEICHNIS = 'uploads/documents';

/** Hash vor dem ersten Protokolleintrag. */
const DOK_KETTE_ANFANG = '0000000000000000000000000000000000000000000000000000000000000000';

/** Hoechstgroesse eines hochgeladenen PDFs. */
const DOK_MAX_UPLOAD = 20 * 1024 * 1024;

// ---------------------------------------------------------------------
// Bezeichnungen
// ---------------------------------------------------------------------

/** @return array<string, string> Art => Beschriftung */
function dok_arten(): array
{
    return [
        'nda'      => t('Geheimhaltungsvereinbarung (NDA)'),
        'contract' => t('Vertrag'),
        'dpa'      => t('Auftragsverarbeitung (AVV)'),
        'other'    => t('Sonstiges Dokument'),
    ];
}

function dok_status_label(string $status): string
{
    return [
        'draft'     => t('Entwurf'),
        'locked'    => t('Gesperrt'),
        'sent'      => t('Zur Unterschrift'),
        'completed' => t('Abgeschlossen'),
        'declined'  => t('Abgelehnt'),
        'revoked'   => t('Widerrufen'),
    ][$status] ?? $status;
}

function dok_unterzeichner_status_label(string $status): string
{
    return [
        'pending'  => t('Offen'),
        'viewed'   => t('Angesehen'),
        'signed'   => t('Unterschrieben'),
        'declined' => t('Abgelehnt'),
    ][$status] ?? $status;
}

/** Bootstrap-Icon fuer die Art eines Dokuments. */
function dok_art_icon(string $kind): string
{
    return [
        'nda'      => 'bi-shield-lock',
        'contract' => 'bi-file-earmark-text',
        'dpa'      => 'bi-database-lock',
    ][$kind] ?? 'bi-file-earmark';
}

/**
 * Die Parteien mehrerer Dokumente auf einmal: [doc_id => [Unterzeichner, ...]].
 * Nur Felder fuer die Anzeige - keine E-Mail, keine IP.
 */
function dok_parteien(PDO $pdo, array $doc_ids): array
{
    $doc_ids = array_values(array_unique(array_map('intval', $doc_ids)));
    if ($doc_ids === []) return [];
    $ph = implode(',', array_fill(0, count($doc_ids), '?'));
    $st = $pdo->prepare("SELECT id, document_id, party, role, status, name, typed_name, signed_at
                           FROM document_signers WHERE document_id IN ($ph)
                          ORDER BY document_id, CASE WHEN party = 'admin' THEN 0 ELSE 1 END, sort_order, id");
    $st->execute($doc_ids);
    $erg = [];
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $z) $erg[(int) $z['document_id']][] = $z;
    return $erg;
}

/**
 * Unterschriftenzeile: je Partei eine Linie mit Namen darunter.
 * $ich = signer_id der Person, die gerade schaut (Portal), sonst null.
 */
function dok_parteien_html(array $parteien, ?int $ich = null, bool $kompakt = false): string
{
    if ($parteien === []) return '';
    $html = '<div class="dok-parteien' . ($kompakt ? ' dok-parteien-kompakt' : '') . '">';
    foreach ($parteien as $p) {
        $cc = ($p['role'] ?? 'signer') === 'cc';
        $status = (string) $p['status'];
        $klasse = $cc ? 'is-cc' : 'is-' . $status;
        if ($ich !== null && (int) $p['id'] === $ich) $klasse .= ' is-me';
        $name = $p['party'] === 'admin' ? ((string) ($p['typed_name'] ?: $p['name'])) : (string) $p['name'];
        if ($name === '') $name = t('Eigene Firma');

        if ($cc) {
            $linie = '<i class="bi bi-eye" aria-hidden="true"></i>' . te('Zur Kenntnis');
        } elseif ($status === 'signed') {
            $linie = '<i class="bi bi-check2" aria-hidden="true"></i>'
                   . htmlspecialchars(!empty($p['signed_at']) ? date('d.m.Y', strtotime((string) $p['signed_at'])) : t('Unterschrieben'));
        } elseif ($status === 'declined') {
            $linie = '<i class="bi bi-x-lg" aria-hidden="true"></i>' . te('Abgelehnt');
        } elseif ($status === 'viewed') {
            $linie = '<i class="bi bi-eye" aria-hidden="true"></i>' . te('Angesehen');
        } else {
            $linie = '<span class="visually-hidden">' . te('Offen') . '</span>';
        }
        $rolle = $p['party'] === 'admin' ? t('Für die Firma') : ($cc ? t('Erhält eine Kopie') : t('Unterschreibt'));

        $html .= '<div class="dok-partei ' . $klasse . '">'
               . '<div class="dok-partei-linie">' . $linie . '</div>'
               . '<div class="dok-partei-name" title="' . htmlspecialchars($name) . '"'
               . (str_contains($klasse, 'is-me') ? ' data-ich="(' . te('Sie') . ')"' : '') . '>' . htmlspecialchars($name) . '</div>'
               . ($kompakt ? '' : '<div class="dok-partei-rolle">' . htmlspecialchars($rolle) . '</div>')
               . '</div>';
    }
    return $html . '</div>';
}

/**
 * Was als Naechstes zu tun ist - fuer Liste und Detail im Panel.
 * @return array{0: string, 1: string} [Icon, Text]
 */
function dok_naechster_schritt(array $doc, array $parteien): array
{
    $kontakte = array_filter($parteien, static fn($p) => $p['party'] === 'contact');
    $admin_offen = (bool) array_filter($parteien, static fn($p) => $p['party'] === 'admin' && $p['status'] !== 'signed');
    $wartend = array_map(static fn($p) => (string) $p['name'], array_filter($parteien,
        static fn($p) => ($p['role'] ?? 'signer') === 'signer' && in_array($p['status'], ['pending', 'viewed'], true)));
    switch ($doc['status']) {
        case 'draft':
            if ($kontakte === []) return ['bi-person-plus', t('Empfänger hinzufügen')];
            return ['bi-lock', t('Text prüfen und sperren')];
        case 'locked':
            if ($admin_offen) return ['bi-pen', t('Für die Firma unterschreiben')];
            return ['bi-send', t('Bereit zum Senden')];
        case 'sent':
            return ['bi-hourglass-split', $wartend ? t('Wartet auf %s', implode(', ', $wartend)) : t('Wird abgeschlossen')];
        case 'completed':
            return ['bi-patch-check', !empty($doc['completed_at'])
                ? t('Abgeschlossen am %s', date('d.m.Y', strtotime((string) $doc['completed_at'])))
                : t('Abgeschlossen')];
        case 'declined':
            $wer = array_map(static fn($p) => (string) $p['name'], array_filter($parteien, static fn($p) => $p['status'] === 'declined'));
            return ['bi-x-octagon', $wer ? t('Abgelehnt von %s', implode(', ', $wer)) : t('Abgelehnt')];
    }
    return ['bi-info-circle', ''];
}

/** Bootstrap-Klassen fuer ein Statusabzeichen. */
function dok_status_klasse(string $status): string
{
    return [
        'draft'     => 'bg-secondary',
        'locked'    => 'bg-info text-dark',
        'sent'      => 'bg-warning text-dark',
        'completed' => 'bg-success',
        'declined'  => 'bg-danger',
        'pending'   => 'bg-secondary',
        'viewed'    => 'bg-info text-dark',
        'signed'    => 'bg-success',
    ][$status] ?? 'bg-secondary';
}

/**
 * Der Wortlaut der Zustimmung. Er wird genau so gespeichert, wie ihn der
 * Unterzeichner gesehen hat - in seiner Sprache.
 */
function dok_zustimmungstext(array $doc): string
{
    return t('Ich habe das Dokument „%s“ (%s) gelesen und erkläre mit meiner elektronischen Unterschrift mein Einverständnis mit seinem Inhalt. Mir ist bekannt, dass mein Name, meine Unterschrift, der Zeitpunkt, meine IP-Adresse und der Hashwert des Dokuments als Nachweis gespeichert werden.',
        (string) $doc['title'], (string) $doc['doc_number']);
}

// ---------------------------------------------------------------------
// Hilfen
// ---------------------------------------------------------------------

/**
 * Die Uhr. Ein Test oder der Demo-Seed stellt sie ueber $GLOBALS['dok_uhr'];
 * im Betrieb ist es die Serverzeit. Der Zeitpunkt kommt bewusst aus PHP
 * und nicht aus NOW(): er geht in den Hash des Protokolls ein und muss
 * vorher feststehen.
 */
function dok_jetzt(): string
{
    return (string) ($GLOBALS['dok_uhr'] ?? date('Y-m-d H:i:s'));
}

/** Das Projektverzeichnis. Tests lenken es ueber $GLOBALS['dok_wurzel'] in ein Temp-Verzeichnis um. */
function dok_wurzel(): string
{
    return (string) ($GLOBALS['dok_wurzel'] ?? dirname(__DIR__));
}

/** Schreibt eine Datei unter uploads/documents/ und liefert den relativen Pfad. */
function dok_datei_schreiben(string $name, string $inhalt): string
{
    $verz = dok_wurzel() . '/' . DOK_VERZEICHNIS;
    if (!is_dir($verz)) {
        mkdir($verz, 0755, true);
    }
    $rel = DOK_VERZEICHNIS . '/' . $name;
    if (file_put_contents(dok_wurzel() . '/' . $rel, $inhalt, LOCK_EX) === false) {
        throw new RuntimeException('Datei konnte nicht geschrieben werden: ' . $rel);
    }
    return $rel;
}

function dok_datei_loeschen(?string $rel): void
{
    if ($rel === null || $rel === '' || strpos($rel, DOK_VERZEICHNIS . '/') !== 0 || strpos($rel, '..') !== false) {
        return;
    }
    $abs = dok_wurzel() . '/' . $rel;
    if (is_file($abs)) {
        @unlink($abs);
    }
}

/** Naechste freie Dokumentnummer, Format DOK-JJJJ-NNN. */
function dok_naechste_nummer(PDO $pdo, ?string $jahr = null): string
{
    $jahr = $jahr ?? substr(dok_jetzt(), 0, 4);
    $next = highest_number($pdo, 'documents', 'doc_number', 'DOK', $jahr) + 1;
    return 'DOK-' . $jahr . '-' . str_pad((string) $next, 3, '0', STR_PAD_LEFT);
}

/** Ein Dokument, sofern nicht geloescht. */
function dok_laden(PDO $pdo, int $id): ?array
{
    $st = $pdo->prepare('SELECT * FROM documents WHERE id = ? AND deleted_at IS NULL');
    $st->execute([$id]);
    $z = $st->fetch(PDO::FETCH_ASSOC);
    return $z ?: null;
}

/** Alle Parteien eines Dokuments - die eigene Seite zuerst. */
function dok_unterzeichner(PDO $pdo, int $doc_id): array
{
    $st = $pdo->prepare("SELECT * FROM document_signers WHERE document_id = ?
                         ORDER BY CASE WHEN party = 'admin' THEN 0 ELSE 1 END, sort_order, id");
    $st->execute([$doc_id]);
    return $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
}

function dok_ereignisse(PDO $pdo, int $doc_id): array
{
    $st = $pdo->prepare('SELECT * FROM document_events WHERE document_id = ? ORDER BY id');
    $st->execute([$doc_id]);
    return $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
}

/**
 * Sperrt die Dokumentzeile fuer die laufende Transaktion.
 *
 * Ein UPDATE ohne Wirkung genuegt dafuer - auf MySQL haelt es die
 * Zeilensperre bis zum COMMIT, auf SQLite die Schreibsperre der ganzen
 * Datei. Damit haengen zwei gleichzeitige Protokolleintraege nicht
 * beide an denselben Vorgaenger.
 */
function dok_zeile_sperren(PDO $pdo, int $doc_id): void
{
    $pdo->prepare('UPDATE documents SET id = id WHERE id = ?')->execute([$doc_id]);
}

/** Fuehrt $tun in einer Transaktion aus, sofern nicht schon eine laeuft. */
function dok_transaktion(PDO $pdo, callable $tun)
{
    if ($pdo->inTransaction()) {
        return $tun();
    }
    $pdo->beginTransaction();
    try {
        $erg = $tun();
        $pdo->commit();
        return $erg;
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}

// ---------------------------------------------------------------------
// Protokoll als Hash-Kette
// ---------------------------------------------------------------------

/** Der Hash eines Protokolleintrags ueber alle seine Felder. */
function dok_ereignis_hash(array $e): string
{
    return hash('sha256', implode("\x1f", [
        (string) $e['prev_hash'],
        (string) (int) $e['document_id'],
        (string) ($e['signer_id'] === null || $e['signer_id'] === '' ? '' : (int) $e['signer_id']),
        (string) $e['event'],
        (string) $e['actor'],
        (string) ($e['detail'] ?? ''),
        (string) ($e['ip'] ?? ''),
        (string) ($e['user_agent'] ?? ''),
        (string) ($e['doc_sha256'] ?? ''),
        (string) $e['created_at'],
    ]));
}

/**
 * Haengt einen Eintrag an das Protokoll eines Dokuments.
 *
 * @param array{signer_id?: ?int, actor?: string, detail?: string, ip?: ?string, user_agent?: ?string, doc_sha256?: ?string} $opt
 */
function dok_ereignis(PDO $pdo, int $doc_id, string $ereignis, array $opt = []): void
{
    dok_transaktion($pdo, function () use ($pdo, $doc_id, $ereignis, $opt) {
        dok_zeile_sperren($pdo, $doc_id);
        $st = $pdo->prepare('SELECT event_hash FROM document_events WHERE document_id = ? ORDER BY id DESC LIMIT 1');
        $st->execute([$doc_id]);
        $vorher = (string) ($st->fetchColumn() ?: DOK_KETTE_ANFANG);

        $e = [
            'prev_hash'   => $vorher,
            'document_id' => $doc_id,
            'signer_id'   => $opt['signer_id'] ?? null,
            'event'       => substr($ereignis, 0, 30),
            'actor'       => mb_substr((string) ($opt['actor'] ?? ''), 0, 255),
            'detail'      => (string) ($opt['detail'] ?? ''),
            'ip'          => isset($opt['ip']) ? substr((string) $opt['ip'], 0, 45) : null,
            'user_agent'  => isset($opt['user_agent']) ? mb_substr((string) $opt['user_agent'], 0, 500) : null,
            'doc_sha256'  => $opt['doc_sha256'] ?? null,
            'created_at'  => dok_jetzt(),
        ];
        $e['event_hash'] = dok_ereignis_hash($e);

        $pdo->prepare('INSERT INTO document_events (document_id, signer_id, event, actor, detail, ip, user_agent,
                                                    doc_sha256, created_at, prev_hash, event_hash)
                       VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
            ->execute([$e['document_id'], $e['signer_id'], $e['event'], $e['actor'], $e['detail'], $e['ip'],
                       $e['user_agent'], $e['doc_sha256'], $e['created_at'], $e['prev_hash'], $e['event_hash']]);
    });
}

/**
 * Prueft die Kette eines Dokuments.
 *
 * @return array{ok: bool, anzahl: int, fehler_bei: ?int} fehler_bei = id des ersten falschen Eintrags
 */
function dok_kette_pruefen(PDO $pdo, int $doc_id): array
{
    $vorher = DOK_KETTE_ANFANG;
    $zeilen = dok_ereignisse($pdo, $doc_id);
    foreach ($zeilen as $e) {
        if ((string) $e['prev_hash'] !== $vorher || dok_ereignis_hash($e) !== (string) $e['event_hash']) {
            return ['ok' => false, 'anzahl' => count($zeilen), 'fehler_bei' => (int) $e['id']];
        }
        $vorher = (string) $e['event_hash'];
    }
    return ['ok' => true, 'anzahl' => count($zeilen), 'fehler_bei' => null];
}

// ---------------------------------------------------------------------
// Anlegen und Bearbeiten (nur im Entwurf)
// ---------------------------------------------------------------------

/**
 * Legt ein Dokument als Entwurf an.
 *
 * @param array{title: string, kind?: string, source?: string, body?: string, template_id?: ?int, task_id?: ?int,
 *              language?: string, message?: string, expires_at?: ?string, admin_signature_required?: bool,
 *              created_by?: ?int, actor?: string, contact_ids?: array<int,int>, parent_id?: ?int, detail?: string} $d
 */
function dok_anlegen(PDO $pdo, array $d): int
{
    $art = array_key_exists($d['kind'] ?? '', dok_arten()) ? $d['kind'] : 'other';
    $quelle = ($d['source'] ?? 'editor') === 'upload' ? 'upload' : 'editor';
    $sprache = in_array($d['language'] ?? '', SPRACHEN, true) ? $d['language'] : 'de';
    $titel = trim((string) $d['title']);
    if ($titel === '') {
        throw new InvalidArgumentException('Titel fehlt.');
    }

    return dok_transaktion($pdo, function () use ($pdo, $d, $art, $quelle, $sprache, $titel) {
        // Zwei gleichzeitige Anlagen bekaemen sonst dieselbe Nummer; der
        // eindeutige Schluessel faengt das, ein zweiter Versuch ebenso.
        for ($versuch = 0; ; $versuch++) {
            $nummer = dok_naechste_nummer($pdo);
            try {
                $pdo->prepare('INSERT INTO documents (doc_number, title, kind, source, template_id, parent_id, task_id, body,
                                                      status, admin_signature_required, language, message, expires_at, created_by)
                               VALUES (?, ?, ?, ?, ?, ?, ?, ?, \'draft\', ?, ?, ?, ?, ?)')
                    ->execute([$nummer, mb_substr($titel, 0, 255), $art, $quelle,
                               $d['template_id'] ?? null, $d['parent_id'] ?? null, $d['task_id'] ?? null,
                               $quelle === 'editor' ? (string) ($d['body'] ?? '') : null,
                               !empty($d['admin_signature_required']) ? 1 : 0, $sprache,
                               trim((string) ($d['message'] ?? '')), ($d['expires_at'] ?? null) ?: null,
                               $d['created_by'] ?? null]);
                break;
            } catch (PDOException $e) {
                if ($versuch >= 2) throw $e;
            }
        }
        $id = (int) $pdo->lastInsertId();

        dok_ereignis($pdo, $id, 'created', [
            'actor'  => (string) ($d['actor'] ?? ''),
            'detail' => (string) ($d['detail'] ?? $titel),
            'ip'     => log_client_ip(),
        ]);

        if (!empty($d['admin_signature_required'])) {
            dok_admin_partei_setzen($pdo, $id, true);
        }
        foreach (array_unique(array_map('intval', $d['contact_ids'] ?? [])) as $cid) {
            if ($cid > 0) dok_unterzeichner_hinzufuegen($pdo, $id, $cid, (string) ($d['actor'] ?? ''));
        }
        return $id;
    });
}

/**
 * Speichert ein hochgeladenes PDF als Grundlage eines Upload-Dokuments.
 *
 * Bytegenau, ohne jede Umwandlung. Prueft Typ, Groesse und den Anfang der
 * Datei - eine umbenannte Word-Datei waere sonst ein "PDF", das niemand
 * oeffnen kann.
 *
 * @return string|null Fehlermeldung oder null
 */
function dok_upload_speichern(PDO $pdo, int $id, string $tmp, string $original, string $actor = ''): ?string
{
    $doc = dok_laden($pdo, $id);
    if ($doc === null || $doc['status'] !== 'draft' || $doc['source'] !== 'upload') {
        return t('Das Dokument kann nicht mehr geändert werden.');
    }
    if (!is_file($tmp) || filesize($tmp) === 0) {
        return t('Bitte eine PDF-Datei auswählen.');
    }
    if (filesize($tmp) > DOK_MAX_UPLOAD) {
        return t('Die Datei ist größer als %d MB.', (int) (DOK_MAX_UPLOAD / 1048576));
    }
    if (strtolower(pathinfo($original, PATHINFO_EXTENSION)) !== 'pdf') {
        return t('Nur PDF-Dateien sind erlaubt.');
    }
    $kopf = (string) file_get_contents($tmp, false, null, 0, 1024);
    if (strpos($kopf, '%PDF-') === false) {
        return t('Die Datei ist kein gültiges PDF.');
    }
    $mime = detect_mime_type($tmp);
    if ($mime !== null && $mime !== 'application/pdf') {
        return t('Die Datei ist kein gültiges PDF.');
    }

    $inhalt = (string) file_get_contents($tmp);
    $rel = dok_datei_schreiben($id . '_base.pdf', $inhalt);
    $hash = hash('sha256', $inhalt);
    $name = mb_substr(preg_replace('/[^\p{L}\p{N} ._()-]/u', '_', basename($original)), 0, 200);

    $pdo->prepare("UPDATE documents SET base_path = ?, base_sha256 = ?, original_name = ?
                   WHERE id = ? AND status = 'draft' AND deleted_at IS NULL")
        ->execute([$rel, $hash, $name, $id]);
    dok_ereignis($pdo, $id, 'edited', ['actor' => $actor, 'detail' => 'PDF: ' . $name, 'doc_sha256' => $hash, 'ip' => log_client_ip()]);
    return null;
}

/** Rollen eines Empfaengers: unterschreibt oder erhaelt das Dokument nur zur Kenntnis. */
const DOK_ROLLEN = ['signer', 'cc'];

/**
 * Fuegt einen Kontakt als Empfaenger hinzu (nur im Entwurf).
 * $rolle 'signer' = muss unterschreiben, 'cc' = nur zur Kenntnis.
 */
function dok_unterzeichner_hinzufuegen(PDO $pdo, int $doc_id, int $contact_id, string $actor, string $rolle = 'signer'): bool
{
    if (!in_array($rolle, DOK_ROLLEN, true)) return false;
    $doc = dok_laden($pdo, $doc_id);
    if ($doc === null || $doc['status'] !== 'draft') return false;

    $st = $pdo->prepare('SELECT id, name, email FROM contacts WHERE id = ? AND deleted_at IS NULL');
    $st->execute([$contact_id]);
    $k = $st->fetch(PDO::FETCH_ASSOC);
    if (!$k) return false;

    $da = $pdo->prepare('SELECT 1 FROM document_signers WHERE document_id = ? AND contact_id = ?');
    $da->execute([$doc_id, $contact_id]);
    if ($da->fetchColumn()) return false;

    $n = $pdo->prepare("SELECT COUNT(*) FROM document_signers WHERE document_id = ? AND party = 'contact'");
    $n->execute([$doc_id]);
    $pdo->prepare("INSERT INTO document_signers (document_id, party, contact_id, role, sort_order, name, email, status)
                   VALUES (?, 'contact', ?, ?, ?, ?, ?, 'pending')")
        ->execute([$doc_id, $contact_id, $rolle, (int) $n->fetchColumn() + 1, (string) $k['name'], (string) ($k['email'] ?? '')]);
    dok_ereignis($pdo, $doc_id, 'signer_added', ['actor' => $actor,
                                                 'detail' => (string) $k['name'] . ($rolle === 'cc' ? ' (nur zur Kenntnis)' : ''),
                                                 'signer_id' => (int) $pdo->lastInsertId()]);
    return true;
}

/** Entfernt einen Kontakt-Unterzeichner (nur im Entwurf). */
function dok_unterzeichner_entfernen(PDO $pdo, int $doc_id, int $signer_id, string $actor): bool
{
    $doc = dok_laden($pdo, $doc_id);
    if ($doc === null || $doc['status'] !== 'draft') return false;
    $st = $pdo->prepare("SELECT name FROM document_signers WHERE id = ? AND document_id = ? AND party = 'contact'");
    $st->execute([$signer_id, $doc_id]);
    $name = $st->fetchColumn();
    if ($name === false) return false;
    $pdo->prepare('DELETE FROM document_signers WHERE id = ?')->execute([$signer_id]);
    dok_ereignis($pdo, $doc_id, 'signer_removed', ['actor' => $actor, 'detail' => (string) $name, 'signer_id' => $signer_id]);
    return true;
}

/** Legt die Partei "eigene Firma" an oder entfernt sie (nur im Entwurf). */
function dok_admin_partei_setzen(PDO $pdo, int $doc_id, bool $an): void
{
    $st = $pdo->prepare("SELECT id FROM document_signers WHERE document_id = ? AND party = 'admin'");
    $st->execute([$doc_id]);
    $vorhanden = $st->fetchColumn();
    if ($an && !$vorhanden) {
        $firma = function_exists('setting') ? setting('company_name', defined('COMPANY_NAME') ? COMPANY_NAME : '') : '';
        $pdo->prepare("INSERT INTO document_signers (document_id, party, role, label, sort_order, name, status)
                       VALUES (?, 'admin', 'signer', ?, 0, ?, 'pending')")
            ->execute([$doc_id, mb_substr($firma, 0, 100), $firma]);
    } elseif (!$an && $vorhanden) {
        $pdo->prepare("DELETE FROM document_signers WHERE id = ? AND status <> 'signed'")->execute([(int) $vorhanden]);
    }
    $pdo->prepare('UPDATE documents SET admin_signature_required = ? WHERE id = ?')->execute([$an ? 1 : 0, $doc_id]);
}

/**
 * Aendert die Angaben eines Entwurfs.
 *
 * @param array{title?: string, kind?: string, body?: string, message?: string, expires_at?: ?string,
 *              language?: string, task_id?: ?int, admin_signature_required?: bool} $d
 */
function dok_bearbeiten(PDO $pdo, int $id, array $d, string $actor): bool
{
    $doc = dok_laden($pdo, $id);
    if ($doc === null || $doc['status'] !== 'draft') return false;

    $titel = trim((string) ($d['title'] ?? $doc['title']));
    $art = array_key_exists($d['kind'] ?? '', dok_arten()) ? $d['kind'] : $doc['kind'];
    $sprache = in_array($d['language'] ?? '', SPRACHEN, true) ? $d['language'] : $doc['language'];
    $body = $doc['source'] === 'editor' ? (string) ($d['body'] ?? $doc['body']) : null;

    $pdo->prepare("UPDATE documents SET title = ?, kind = ?, body = ?, message = ?, expires_at = ?, language = ?, task_id = ?
                   WHERE id = ? AND status = 'draft' AND deleted_at IS NULL")
        ->execute([$titel !== '' ? mb_substr($titel, 0, 255) : $doc['title'], $art, $body,
                   trim((string) ($d['message'] ?? $doc['message'])),
                   array_key_exists('expires_at', $d) ? (($d['expires_at'] ?: null)) : $doc['expires_at'],
                   $sprache,
                   array_key_exists('task_id', $d) ? ($d['task_id'] ?: null) : $doc['task_id'],
                   $id]);
    if (array_key_exists('admin_signature_required', $d)) {
        dok_admin_partei_setzen($pdo, $id, (bool) $d['admin_signature_required']);
    }
    dok_ereignis($pdo, $id, 'edited', ['actor' => $actor, 'ip' => log_client_ip()]);
    return true;
}

// ---------------------------------------------------------------------
// Platzhalter
// ---------------------------------------------------------------------

/** Die Platzhalter, die sich selbst fuellen. */
const DOK_AUTO_PLATZHALTER = ['kunde', 'kunde_name', 'kunde_firma', 'kunde_ansprechpartner', 'kunde_adresse', 'firma', 'firma_adresse',
                              'datum', 'dokument_nr', 'projekt', 'titel'];

/**
 * Werte der automatischen Platzhalter.
 *
 * Die Kundenangaben kommen vom ersten Kontakt-Unterzeichner, und zwar
 * aus dem aktuellen Kontakt - nicht aus der Kopie in document_signers.
 *
 * @return array<string, string>
 */
function dok_platzhalter_werte(PDO $pdo, array $doc): array
{
    $st = $pdo->prepare("SELECT c.name, c.company, c.street, c.zip, c.city, c.country
                           FROM document_signers s
                           JOIN contacts c ON c.id = s.contact_id
                          WHERE s.document_id = ? AND s.party = 'contact'
                          ORDER BY s.sort_order, s.id LIMIT 1");
    $st->execute([(int) $doc['id']]);
    $k = $st->fetch(PDO::FETCH_ASSOC) ?: [];

    $zeilen = static fn(array $teile): string => implode("\n", array_filter(array_map('trim', $teile), static fn($z) => $z !== ''));
    $s = static fn(string $key, string $vorgabe = ''): string => function_exists('setting') ? setting($key, $vorgabe) : $vorgabe;

    $projekt = '';
    if (!empty($doc['task_id'])) {
        $p = $pdo->prepare('SELECT title FROM tasks WHERE id = ? AND deleted_at IS NULL');
        $p->execute([(int) $doc['task_id']]);
        $projekt = (string) ($p->fetchColumn() ?: '');
    }

    $name = (string) ($k['name'] ?? '');
    $firma_k = (string) ($k['company'] ?? '');
    return [
        'kunde'         => $firma_k !== '' ? $firma_k : $name,
        'kunde_name'    => $name,
        'kunde_firma'   => $firma_k,
        // Mit Firma steht die Person darunter; ohne Firma ist {{kunde}}
        // schon der Name - dann bleibt die Zeile leer und faellt weg.
        'kunde_ansprechpartner' => $firma_k !== '' ? $name : '',
        'kunde_adresse' => $zeilen([(string) ($k['street'] ?? ''), trim(($k['zip'] ?? '') . ' ' . ($k['city'] ?? '')), (string) ($k['country'] ?? '')]),
        'firma'         => $s('company_name', defined('COMPANY_NAME') ? COMPANY_NAME : ''),
        'firma_adresse' => $zeilen([$s('company_street'), trim($s('company_zip') . ' ' . $s('company_city'))]),
        'datum'         => date('d.m.Y', strtotime(dok_jetzt())),
        'dokument_nr'   => (string) $doc['doc_number'],
        'projekt'       => $projekt,
        'titel'         => (string) $doc['title'],
    ];
}

/** Platzhalter, die nach dem automatischen Fuellen noch offen sind. */
function dok_offene_platzhalter(PDO $pdo, array $doc): array
{
    if ($doc['source'] !== 'editor') return [];
    $nach = doc_platzhalter_ersetzen((string) $doc['body'], dok_platzhalter_werte($pdo, $doc));
    return doc_platzhalter_finden($nach);
}

/** Der Text, wie er nach dem Sperren aussaehe (fuer die Vorschau). */
function dok_vorschau_markup(PDO $pdo, array $doc): string
{
    if (!empty($doc['content_snapshot'])) return (string) $doc['content_snapshot'];
    return doc_platzhalter_ersetzen((string) $doc['body'], dok_platzhalter_werte($pdo, $doc));
}

/**
 * Setzt von Hand ausgefuellte Platzhalter dauerhaft in den Text ein.
 * Leere Werte bleiben unberuehrt; automatische Platzhalter sind nicht
 * betroffen - die fuellt das Sperren.
 *
 * @param array<string, string> $werte
 */
function dok_platzhalter_fuellen(PDO $pdo, int $id, array $werte, string $actor): int
{
    $doc = dok_laden($pdo, $id);
    if ($doc === null || $doc['status'] !== 'draft' || $doc['source'] !== 'editor') return 0;
    $erlaubt = [];
    foreach ($werte as $k => $v) {
        $v = trim((string) $v);
        if ($v !== '' && preg_match('/^[a-z][a-z0-9_]{0,40}$/', (string) $k) && !in_array($k, DOK_AUTO_PLATZHALTER, true)) {
            $erlaubt[$k] = mb_substr($v, 0, 2000);
        }
    }
    if ($erlaubt === []) return 0;
    $body = doc_platzhalter_ersetzen((string) $doc['body'], $erlaubt);
    $pdo->prepare("UPDATE documents SET body = ? WHERE id = ? AND status = 'draft'")->execute([$body, $id]);
    dok_ereignis($pdo, $id, 'edited', ['actor' => $actor, 'detail' => implode(', ', array_keys($erlaubt)), 'ip' => log_client_ip()]);
    return count($erlaubt);
}

// ---------------------------------------------------------------------
// Sperren, Entsperren, Senden
// ---------------------------------------------------------------------

/**
 * Prueft und sperrt einen Entwurf.
 *
 * @return array{ok: bool, fehler?: string, offen?: array<int,string>}
 */
function dok_sperren(PDO $pdo, int $id, string $actor): array
{
    $doc = dok_laden($pdo, $id);
    if ($doc === null || $doc['status'] !== 'draft') {
        return ['ok' => false, 'fehler' => t('Nur ein Entwurf lässt sich sperren.')];
    }
    $kontakte = array_filter(dok_unterzeichner($pdo, $id), static fn($s) => $s['party'] === 'contact');
    if ($kontakte === []) {
        return ['ok' => false, 'fehler' => t('Bitte mindestens einen Empfänger hinzufügen.')];
    }

    if ($doc['source'] === 'editor') {
        $offen = dok_offene_platzhalter($pdo, $doc);
        if ($offen !== []) {
            return ['ok' => false, 'fehler' => t('Es sind noch Platzhalter offen: %s', implode(', ', $offen)), 'offen' => $offen];
        }
        if (trim((string) $doc['body']) === '') {
            return ['ok' => false, 'fehler' => t('Das Dokument ist leer.')];
        }
        $doc['content_snapshot'] = doc_platzhalter_ersetzen((string) $doc['body'], dok_platzhalter_werte($pdo, $doc));
        $pdf = dok_pdf_basis($doc);
        $rel = dok_datei_schreiben($id . '_base.pdf', $pdf);
        $hash = hash('sha256', $pdf);
    } else {
        $rel = (string) $doc['base_path'];
        if ($rel === '' || !is_file(dok_wurzel() . '/' . $rel)) {
            return ['ok' => false, 'fehler' => t('Bitte zuerst ein PDF hochladen.')];
        }
        $hash = hash_file('sha256', dok_wurzel() . '/' . $rel);
        $doc['content_snapshot'] = null;
    }

    $st = $pdo->prepare("UPDATE documents SET status = 'locked', locked_at = ?, content_snapshot = ?, base_path = ?, base_sha256 = ?
                         WHERE id = ? AND status = 'draft' AND deleted_at IS NULL");
    $st->execute([dok_jetzt(), $doc['content_snapshot'], $rel, $hash, $id]);
    if ($st->rowCount() !== 1) {
        return ['ok' => false, 'fehler' => t('Das Dokument wurde inzwischen geändert.')];
    }
    dok_ereignis($pdo, $id, 'locked', ['actor' => $actor, 'doc_sha256' => $hash, 'ip' => log_client_ip()]);
    return ['ok' => true];
}

/** Zurueck in den Entwurf - nur, solange niemand unterschrieben hat. */
function dok_entsperren(PDO $pdo, int $id, string $actor): bool
{
    $doc = dok_laden($pdo, $id);
    if ($doc === null || $doc['status'] !== 'locked') return false;
    $n = $pdo->prepare("SELECT COUNT(*) FROM document_signers WHERE document_id = ? AND status = 'signed'");
    $n->execute([$id]);
    if ((int) $n->fetchColumn() > 0) return false;

    $st = $pdo->prepare("UPDATE documents SET status = 'draft', locked_at = NULL, content_snapshot = NULL,
                                base_path = CASE WHEN source = 'editor' THEN NULL ELSE base_path END,
                                base_sha256 = CASE WHEN source = 'editor' THEN NULL ELSE base_sha256 END
                         WHERE id = ? AND status = 'locked' AND deleted_at IS NULL");
    $st->execute([$id]);
    if ($st->rowCount() !== 1) return false;
    if ($doc['source'] === 'editor') dok_datei_loeschen($doc['base_path']);
    dok_ereignis($pdo, $id, 'unlocked', ['actor' => $actor, 'ip' => log_client_ip()]);
    return true;
}

/**
 * Gibt ein gesperrtes Dokument zur Unterschrift frei und benachrichtigt
 * die Empfaenger.
 *
 * @return array{ok: bool, fehler?: string, gesendet?: int, ohne_mail?: array<int,string>}
 */
function dok_senden(PDO $pdo, int $id, string $actor): array
{
    $doc = dok_laden($pdo, $id);
    if ($doc === null || $doc['status'] !== 'locked') {
        return ['ok' => false, 'fehler' => t('Nur ein gesperrtes Dokument lässt sich senden.')];
    }
    $alle = dok_unterzeichner($pdo, $id);
    foreach ($alle as $s) {
        if ($s['party'] === 'admin' && $s['status'] !== 'signed') {
            return ['ok' => false, 'fehler' => t('Bitte zuerst für die eigene Firma unterschreiben.')];
        }
    }
    $kontakte = array_values(array_filter($alle, static fn($s) => $s['party'] === 'contact'));
    if ($kontakte === []) {
        return ['ok' => false, 'fehler' => t('Bitte mindestens einen Empfänger hinzufügen.')];
    }
    // Irgendjemand muss unterschreiben - sonst gaebe es nichts abzuschliessen.
    if (!array_filter($alle, static fn($s) => $s['role'] === 'signer')) {
        return ['ok' => false, 'fehler' => t('Mindestens eine Partei muss unterschreiben – Sie selbst oder ein Empfänger.')];
    }
    // Unterschrieben wird im Portal - ohne Zugang dorthin kaeme der
    // Empfaenger nie an das Dokument.
    $ohne = $pdo->prepare("SELECT c.name FROM document_signers s JOIN contacts c ON c.id = s.contact_id
                            WHERE s.document_id = ? AND s.party = 'contact'
                              AND (c.portal_token IS NULL OR c.portal_token = '' OR c.deleted_at IS NOT NULL)");
    $ohne->execute([$id]);
    $ohne_zugang = $ohne->fetchAll(PDO::FETCH_COLUMN);
    if ($ohne_zugang) {
        return ['ok' => false, 'fehler' => t('Ohne Portalzugang: %s. Bitte zuerst unter Kontakte einen Zugang einrichten.', implode(', ', $ohne_zugang))];
    }

    $st = $pdo->prepare("UPDATE documents SET status = 'sent', sent_at = ? WHERE id = ? AND status = 'locked' AND deleted_at IS NULL");
    $st->execute([dok_jetzt(), $id]);
    if ($st->rowCount() !== 1) {
        return ['ok' => false, 'fehler' => t('Das Dokument wurde inzwischen geändert.')];
    }

    // Name und Adresse zum Zeitpunkt des Versands festhalten.
    $kopie = $pdo->prepare("UPDATE document_signers SET name = (SELECT c.name FROM contacts c WHERE c.id = document_signers.contact_id),
                                   email = (SELECT c.email FROM contacts c WHERE c.id = document_signers.contact_id)
                            WHERE document_id = ? AND party = 'contact' AND contact_id IS NOT NULL");
    $kopie->execute([$id]);

    dok_ereignis($pdo, $id, 'sent', ['actor' => $actor, 'doc_sha256' => $doc['base_sha256'], 'ip' => log_client_ip(),
                                     'detail' => implode(', ', array_column($kontakte, 'name'))]);

    // Haben schon alle Unterzeichner unterschrieben (z. B. nur Sie, die
    // Empfaenger sind zur Kenntnis), ist das Dokument sofort fertig. Dann
    // geht nur die Abschluss-Mail mit dem PDF hinaus, keine Einladung.
    if (dok_abschliessen($pdo, $id)) {
        return ['ok' => true, 'gesendet' => count($kontakte), 'ohne_mail' => [], 'abgeschlossen' => true];
    }
    $erg = dok_mail_versand($pdo, dok_laden($pdo, $id));
    return ['ok' => true, 'gesendet' => $erg['gesendet'], 'ohne_mail' => $erg['ohne']];
}

// ---------------------------------------------------------------------
// Portal: Liste, Ansehen, Unterschreiben, Ablehnen
// ---------------------------------------------------------------------

/**
 * Die Dokumente eines Kontakts im Portal - ohne Entwuerfe und ohne
 * Gesperrtes, das noch nicht verschickt wurde.
 */
function dok_portal_liste(PDO $pdo, int $contact_id): array
{
    $st = $pdo->prepare("SELECT d.id, d.doc_number, d.title, d.kind, d.source, d.status, d.message, d.expires_at,
                                d.sent_at, d.completed_at, d.base_sha256, d.content_snapshot, d.base_path,
                                d.final_path, d.cert_path, d.original_name,
                                s.id AS signer_id, s.status AS signer_status, s.role AS signer_role, s.signed_at, s.decline_reason
                           FROM document_signers s
                           JOIN documents d ON d.id = s.document_id
                          WHERE s.contact_id = ? AND s.party = 'contact' AND d.deleted_at IS NULL
                            AND d.status IN ('sent', 'completed', 'declined')
                          ORDER BY CASE WHEN d.status = 'sent' AND s.role = 'signer' AND s.status IN ('pending', 'viewed') THEN 0 ELSE 1 END,
                                   d.sent_at DESC, d.id DESC");
    $st->execute([$contact_id]);
    return $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
}

/**
 * Ein Unterzeichner samt Dokument - nur, wenn er diesem Kontakt gehoert.
 * Die Zugehoerigkeit steht in der Abfrage, nicht in einem Vergleich
 * danach.
 */
function dok_signer_fuer_kontakt(PDO $pdo, int $signer_id, int $contact_id): ?array
{
    $st = $pdo->prepare("SELECT s.*, d.status AS doc_status
                           FROM document_signers s
                           JOIN documents d ON d.id = s.document_id
                          WHERE s.id = ? AND s.contact_id = ? AND s.party = 'contact' AND d.deleted_at IS NULL");
    $st->execute([$signer_id, $contact_id]);
    $z = $st->fetch(PDO::FETCH_ASSOC);
    return $z ?: null;
}

/** Markiert ein Dokument als angesehen (einmal, beim ersten Oeffnen). */
function dok_als_angesehen(PDO $pdo, int $signer_id, string $actor): void
{
    if (function_exists('demo_mode') && demo_mode()) return;
    $st = $pdo->prepare("UPDATE document_signers SET status = 'viewed', viewed_at = ? WHERE id = ? AND status = 'pending'");
    $st->execute([dok_jetzt(), $signer_id]);
    if ($st->rowCount() !== 1) return;
    $d = $pdo->prepare('SELECT s.document_id, d.base_sha256 FROM document_signers s JOIN documents d ON d.id = s.document_id WHERE s.id = ?');
    $d->execute([$signer_id]);
    $z = $d->fetch(PDO::FETCH_ASSOC);
    if ($z) {
        dok_ereignis($pdo, (int) $z['document_id'], 'viewed', [
            'signer_id' => $signer_id, 'actor' => $actor, 'ip' => log_client_ip(),
            'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? null, 'doc_sha256' => $z['base_sha256'],
        ]);
    }
}

/**
 * Prueft die PIN ein zweites Mal - vor dem Unterschreiben.
 *
 * Derselbe Zaehler wie bei der Anmeldung im Portal: fuenf Fehlversuche,
 * dann 30 Minuten Sperre. Wer die Sitzung eines anderen erwischt hat,
 * kann so trotzdem nicht in dessen Namen unterschreiben.
 *
 * @return array{ok: bool, fehler?: string, gesperrt?: bool}
 */
function dok_pin_bestaetigen(PDO $pdo, int $contact_id, string $pin): array
{
    $st = $pdo->prepare('SELECT portal_pin, portal_pin_attempts, portal_pin_locked_until FROM contacts WHERE id = ? AND deleted_at IS NULL');
    $st->execute([$contact_id]);
    $k = $st->fetch(PDO::FETCH_ASSOC);
    if (!$k || empty($k['portal_pin'])) {
        return ['ok' => false, 'fehler' => t('Falscher Zugangscode.')];
    }
    if (!empty($k['portal_pin_locked_until']) && strtotime((string) $k['portal_pin_locked_until']) > time()) {
        return ['ok' => false, 'gesperrt' => true, 'fehler' => t('Zu viele Fehlversuche. Zugang für 30 Minuten gesperrt.')];
    }
    if (password_verify(trim($pin), (string) $k['portal_pin'])) {
        $pdo->prepare('UPDATE contacts SET portal_pin_attempts = 0, portal_pin_locked_until = NULL WHERE id = ?')->execute([$contact_id]);
        return ['ok' => true];
    }
    $versuche = (int) $k['portal_pin_attempts'] + 1;
    if ($versuche >= 5) {
        $pdo->prepare('UPDATE contacts SET portal_pin_attempts = ?, portal_pin_locked_until = ? WHERE id = ?')
            ->execute([$versuche, date('Y-m-d H:i:s', time() + 1800), $contact_id]);
        return ['ok' => false, 'gesperrt' => true, 'fehler' => t('Zu viele Fehlversuche. Zugang für 30 Minuten gesperrt.')];
    }
    $pdo->prepare('UPDATE contacts SET portal_pin_attempts = ? WHERE id = ?')->execute([$versuche, $contact_id]);
    return ['ok' => false, 'fehler' => t('Falscher Zugangscode. Noch %d Versuch(e).', 5 - $versuche)];
}

/**
 * Setzt eine Unterschrift.
 *
 * @param array{typed_name: string, signatur: string, zustimmung: bool, doc_sha256: string, consent_text: string,
 *              ip?: ?string, user_agent?: ?string, pin_confirmed?: bool, user_id?: ?int, actor?: string} $d
 * @return array{ok: bool, fehler?: string, abgeschlossen?: bool}
 */
function dok_unterschreiben(PDO $pdo, int $signer_id, array $d): array
{
    $st = $pdo->prepare('SELECT * FROM document_signers WHERE id = ?');
    $st->execute([$signer_id]);
    $s = $st->fetch(PDO::FETCH_ASSOC);
    $doc = $s ? dok_laden($pdo, (int) $s['document_id']) : null;
    if (!$s || !$doc) {
        return ['ok' => false, 'fehler' => t('Dokument nicht gefunden.')];
    }

    $erlaubt = $s['party'] === 'admin' ? ['locked', 'sent'] : ['sent'];
    if (!in_array($doc['status'], $erlaubt, true) || !in_array($s['status'], ['pending', 'viewed'], true)) {
        return ['ok' => false, 'fehler' => t('Dieses Dokument kann nicht mehr unterschrieben werden.')];
    }
    if ($s['party'] === 'contact' && !empty($doc['expires_at']) && $doc['expires_at'] < substr(dok_jetzt(), 0, 10)) {
        return ['ok' => false, 'fehler' => t('Die Frist zum Unterschreiben ist abgelaufen.')];
    }
    $name = trim(preg_replace('/\s+/u', ' ', (string) $d['typed_name']));
    if (mb_strlen($name) < 2) {
        return ['ok' => false, 'fehler' => t('Bitte geben Sie Ihren vollständigen Namen ein.')];
    }
    if (empty($d['zustimmung'])) {
        return ['ok' => false, 'fehler' => t('Bitte bestätigen Sie die Zustimmungserklärung.')];
    }

    // Der Hash aus dem Formular, aus der Datenbank und von der Platte
    // muessen uebereinstimmen. Weicht einer ab, wurde etwas anderes
    // gezeigt als das, was unterschrieben wuerde.
    $soll = (string) $doc['base_sha256'];
    $datei = dok_wurzel() . '/' . (string) $doc['base_path'];
    if ($soll === '' || !hash_equals($soll, (string) $d['doc_sha256'])
        || !is_file($datei) || !hash_equals($soll, (string) hash_file('sha256', $datei))) {
        return ['ok' => false, 'fehler' => t('Das Dokument stimmt nicht mehr mit der angezeigten Fassung überein. Bitte laden Sie die Seite neu.')];
    }

    $bild = signatur_pruefen((string) $d['signatur']);
    if (!$bild['ok']) {
        return ['ok' => false, 'fehler' => signatur_fehlertext($bild['fehler'])];
    }

    // Zufallsanteil im Namen: zwei gleichzeitige Anfragen schreiben so in
    // verschiedene Dateien, und die unterlegene loescht nur ihre eigene -
    // nicht das Bild, auf das die erfolgreiche Unterschrift zeigt.
    $rel = dok_datei_schreiben($doc['id'] . '_sig_' . $signer_id . '_' . bin2hex(random_bytes(8)) . '.png', $bild['png']);
    $bild_hash = hash('sha256', $bild['png']);
    $jetzt = dok_jetzt();

    $ok = dok_transaktion($pdo, function () use ($pdo, $s, $doc, $signer_id, $d, $name, $rel, $bild_hash, $soll, $jetzt) {
        dok_zeile_sperren($pdo, (int) $doc['id']);
        $u = $pdo->prepare("UPDATE document_signers
                               SET status = 'signed', signed_at = ?, typed_name = ?, signature_path = ?, signature_sha256 = ?,
                                   doc_sha256_at_signing = ?, consent_text = ?, ip = ?, user_agent = ?, pin_confirmed = ?,
                                   user_id = COALESCE(?, user_id)
                             WHERE id = ? AND role = 'signer' AND status IN ('pending', 'viewed')");
        $u->execute([$jetzt, mb_substr($name, 0, 255), $rel, $bild_hash, $soll, (string) $d['consent_text'],
                     $d['ip'] ?? null, isset($d['user_agent']) ? mb_substr((string) $d['user_agent'], 0, 500) : null,
                     !empty($d['pin_confirmed']) ? 1 : 0, $d['user_id'] ?? null, $signer_id]);
        if ($u->rowCount() !== 1) return false;

        dok_ereignis($pdo, (int) $doc['id'], 'signed', [
            'signer_id' => $signer_id, 'actor' => (string) ($d['actor'] ?? $name),
            'detail' => 'Name: ' . $name . '; Bild-SHA-256: ' . $bild_hash . (!empty($d['pin_confirmed']) ? '; PIN bestätigt' : ''),
            'ip' => $d['ip'] ?? null, 'user_agent' => $d['user_agent'] ?? null, 'doc_sha256' => $soll,
        ]);
        return true;
    });
    if (!$ok) {
        dok_datei_loeschen($rel);
        return ['ok' => false, 'fehler' => t('Dieses Dokument kann nicht mehr unterschrieben werden.')];
    }

    if ($s['party'] === 'contact') {
        dok_mail_admin($pdo, 'document_signed_admin', $doc, $name, '');
    }
    $fertig = dok_abschliessen($pdo, (int) $doc['id']);
    return ['ok' => true, 'abgeschlossen' => $fertig];
}

/**
 * Lehnt ein Dokument ab. Das ganze Dokument gilt danach als abgelehnt -
 * ein Vertrag, dem eine Partei nicht zustimmt, kommt nicht zustande.
 *
 * @return array{ok: bool, fehler?: string}
 */
function dok_ablehnen(PDO $pdo, int $signer_id, string $grund, string $actor, ?string $ip = null, ?string $ua = null): array
{
    $st = $pdo->prepare("SELECT s.*, d.status AS doc_status FROM document_signers s JOIN documents d ON d.id = s.document_id
                          WHERE s.id = ? AND d.deleted_at IS NULL");
    $st->execute([$signer_id]);
    $s = $st->fetch(PDO::FETCH_ASSOC);
    if (!$s || $s['doc_status'] !== 'sent') {
        return ['ok' => false, 'fehler' => t('Dieses Dokument kann nicht mehr abgelehnt werden.')];
    }
    $grund = mb_substr(trim($grund), 0, 2000);
    $doc_id = (int) $s['document_id'];

    $ok = dok_transaktion($pdo, function () use ($pdo, $signer_id, $doc_id, $grund, $actor, $ip, $ua) {
        dok_zeile_sperren($pdo, $doc_id);
        $u = $pdo->prepare("UPDATE document_signers SET status = 'declined', decline_reason = ?, ip = ?, user_agent = ?
                             WHERE id = ? AND role = 'signer' AND status IN ('pending', 'viewed')");
        $u->execute([$grund, $ip, $ua !== null ? mb_substr($ua, 0, 500) : null, $signer_id]);
        if ($u->rowCount() !== 1) return false;
        $pdo->prepare("UPDATE documents SET status = 'declined' WHERE id = ? AND status = 'sent'")->execute([$doc_id]);
        dok_ereignis($pdo, $doc_id, 'declined', ['signer_id' => $signer_id, 'actor' => $actor, 'detail' => $grund,
                                                 'ip' => $ip, 'user_agent' => $ua]);
        return true;
    });
    if (!$ok) {
        return ['ok' => false, 'fehler' => t('Dieses Dokument kann nicht mehr abgelehnt werden.')];
    }
    dok_mail_admin($pdo, 'document_declined_admin', dok_laden($pdo, $doc_id), $actor, $grund);
    return ['ok' => true];
}

/**
 * Schliesst ab, sobald alle unterschrieben haben: finales PDF bzw.
 * Signaturprotokoll, Hash, Status, Mail an alle.
 *
 * Laeuft nach jeder Unterschrift und tut nichts, solange noch jemand
 * fehlt. Der Statuswechsel ist atomar - zwei gleichzeitig letzte
 * Unterschriften schliessen genau einmal ab.
 */
function dok_abschliessen(PDO $pdo, int $doc_id): bool
{
    $doc = dok_laden($pdo, $doc_id);
    if ($doc === null || $doc['status'] !== 'sent') return false;
    $signers = dok_unterzeichner($pdo, $doc_id);
    $pflicht = array_filter($signers, static fn($s) => $s['role'] === 'signer');
    if ($pflicht === [] || count(array_filter($pflicht, static fn($s) => $s['status'] === 'signed')) !== count($pflicht)) {
        return false;
    }

    $kette = dok_kette_pruefen($pdo, $doc_id);
    // Firma der Kontakte fuer die Signaturseite (aktueller Stand des Kontakts).
    $fa = $pdo->prepare('SELECT company FROM contacts WHERE id = ? AND deleted_at IS NULL');
    foreach ($signers as &$_s) {
        if ($_s['party'] === 'contact' && $_s['contact_id'] !== null) {
            $fa->execute([(int) $_s['contact_id']]);
            $_s['company'] = (string) ($fa->fetchColumn() ?: '');
        }
    }
    unset($_s);
    $pdf = dok_pdf_abschluss($doc, $signers, dok_ereignisse($pdo, $doc_id), $kette['ok'], dok_wurzel());
    $upload = $doc['source'] === 'upload';
    // Zufallsanteil im Namen wie bei den Unterschriftsbildern: schliessen
    // zwei gleichzeitig letzte Unterschriften ab, schreibt jede ihre eigene
    // Datei. Mit festem Namen konnte die unterlegene Anfrage das PDF der
    // erfolgreichen ueberschreiben - der gespeicherte SHA-256 passte dann
    // nicht mehr zur Datei, und genau dieser Hash ist der Nachweis.
    $name = $doc_id . ($upload ? '_certificate_' : '_final_') . bin2hex(random_bytes(8)) . '.pdf';
    $rel = dok_datei_schreiben($name, $pdf);
    $hash = hash('sha256', $pdf);

    $sql = $upload
        ? "UPDATE documents SET status = 'completed', completed_at = ?, cert_path = ?, cert_sha256 = ? WHERE id = ? AND status = 'sent'"
        : "UPDATE documents SET status = 'completed', completed_at = ?, final_path = ?, final_sha256 = ? WHERE id = ? AND status = 'sent'";
    $st = $pdo->prepare($sql);
    $st->execute([dok_jetzt(), $rel, $hash, $doc_id]);
    if ($st->rowCount() !== 1) {
        // Ein anderer Abschluss war schneller - nur die eigene Datei weg.
        dok_datei_loeschen($rel);
        return false;
    }
    dok_ereignis($pdo, $doc_id, 'completed', ['actor' => 'System', 'doc_sha256' => $hash,
        'detail' => ($upload ? 'Signaturprotokoll' : 'Finales PDF') . ', SHA-256 ' . $hash]);

    if (function_exists('log_event')) {
        log_event($pdo, 'DOCUMENT_COMPLETED', "Dokument {$doc['doc_number']} von allen Parteien unterschrieben.");
    }
    dok_mail_abschluss($pdo, dok_laden($pdo, $doc_id));
    return true;
}

// ---------------------------------------------------------------------
// Weitere Aktionen im Panel
// ---------------------------------------------------------------------

/** Papierkorb - nicht fuer Unterschriebenes und nicht waehrend des Unterschreibens. */
function dok_loeschen(PDO $pdo, int $id, string $actor): bool
{
    $st = $pdo->prepare("UPDATE documents SET deleted_at = ? WHERE id = ? AND deleted_at IS NULL AND status IN ('draft', 'locked', 'declined')");
    $st->execute([dok_jetzt(), $id]);
    if ($st->rowCount() !== 1) return false;
    dok_ereignis($pdo, $id, 'deleted', ['actor' => $actor, 'ip' => log_client_ip()]);
    return true;
}

/** Neue Version: eine Kopie als Entwurf, mit Verweis auf das Original. */
function dok_neue_version(PDO $pdo, int $id, string $actor, ?int $user_id): ?int
{
    $doc = dok_laden($pdo, $id);
    if ($doc === null || $doc['status'] === 'draft') return null;
    $kontakte = [];
    foreach (dok_unterzeichner($pdo, $id) as $s) {
        if ($s['party'] === 'contact' && $s['contact_id'] !== null) $kontakte[] = (int) $s['contact_id'];
    }
    $neu = dok_anlegen($pdo, [
        'title' => $doc['title'], 'kind' => $doc['kind'], 'source' => $doc['source'], 'body' => (string) $doc['body'],
        'template_id' => $doc['template_id'], 'task_id' => $doc['task_id'], 'language' => $doc['language'],
        'message' => (string) $doc['message'], 'admin_signature_required' => (bool) $doc['admin_signature_required'],
        'created_by' => $user_id, 'actor' => $actor, 'contact_ids' => $kontakte, 'parent_id' => $id,
        'detail' => 'Neue Version von ' . $doc['doc_number'],
    ]);
    if ($doc['source'] === 'upload' && !empty($doc['base_path']) && is_file(dok_wurzel() . '/' . $doc['base_path'])) {
        $inhalt = (string) file_get_contents(dok_wurzel() . '/' . $doc['base_path']);
        $rel = dok_datei_schreiben($neu . '_base.pdf', $inhalt);
        $pdo->prepare('UPDATE documents SET base_path = ?, base_sha256 = ?, original_name = ? WHERE id = ?')
            ->execute([$rel, hash('sha256', $inhalt), $doc['original_name'], $neu]);
    }
    return $neu;
}

/** Eigene Vorlagen. */
function dok_eigene_vorlagen(PDO $pdo): array
{
    return $pdo->query('SELECT id, name, kind, body, language FROM document_templates WHERE deleted_at IS NULL ORDER BY name')
               ->fetchAll(PDO::FETCH_ASSOC) ?: [];
}

function dok_vorlage_speichern(PDO $pdo, string $name, string $art, string $body, ?int $user_id): int
{
    $art = array_key_exists($art, dok_arten()) ? $art : 'other';
    $pdo->prepare('INSERT INTO document_templates (name, kind, body, created_by) VALUES (?, ?, ?, ?)')
        ->execute([mb_substr(trim($name), 0, 255), $art, $body, $user_id]);
    return (int) $pdo->lastInsertId();
}

function dok_vorlage_loeschen(PDO $pdo, int $id): bool
{
    $st = $pdo->prepare('UPDATE document_templates SET deleted_at = ? WHERE id = ? AND deleted_at IS NULL');
    $st->execute([dok_jetzt(), $id]);
    return $st->rowCount() === 1;
}

// ---------------------------------------------------------------------
// Mails
// ---------------------------------------------------------------------

/**
 * Neue Dokumente an die Empfaenger. Jeder bekommt seine eigene Mail mit
 * seinem Portallink - und nur, wer nicht abbestellt hat.
 *
 * @return array{gesendet: int, ohne: array<int,string>} ohne = Namen ohne Mail
 */
function dok_mail_versand(PDO $pdo, array $doc): array
{
    $gesendet = 0;
    $ohne = [];
    $frist = !empty($doc['expires_at']) ? date('d.m.Y', strtotime((string) $doc['expires_at'])) : '';
    foreach (dok_unterzeichner($pdo, (int) $doc['id']) as $s) {
        if ($s['party'] !== 'contact' || $s['contact_id'] === null) continue;
        $art = $s['role'] === 'cc' ? 'document_info' : 'document_send';
        $n = portal_benachrichtigen_kontakt($pdo, $art, (int) $s['contact_id'], [
            'titel' => (string) $doc['title'], 'nummer' => (string) $doc['doc_number'],
            'nachricht' => (string) $doc['message'], 'frist' => $frist,
        ]);
        if ($n > 0) {
            $gesendet++;
            dok_ereignis($pdo, (int) $doc['id'], 'mail', ['signer_id' => (int) $s['id'], 'actor' => 'System',
                                                         'detail' => $art . ' → ' . (string) $s['email']]);
        } else {
            $ohne[] = (string) $s['name'];
        }
    }
    return ['gesendet' => $gesendet, 'ohne' => $ohne];
}

/** Nach dem Abschluss: das Ergebnis an alle Parteien, als Anhang. */
function dok_mail_abschluss(PDO $pdo, array $doc): void
{
    $pfad = (string) ($doc['source'] === 'upload' ? $doc['cert_path'] : $doc['final_path']);
    $anhang = $pfad !== '' ? dok_wurzel() . '/' . $pfad : null;
    $anhang_name = $doc['doc_number'] . ($doc['source'] === 'upload' ? '_Signaturprotokoll.pdf' : '_signiert.pdf');
    $vars = ['titel' => (string) $doc['title'], 'nummer' => (string) $doc['doc_number'],
             '_anhang' => $anhang, '_anhang_name' => $anhang_name];

    foreach (dok_unterzeichner($pdo, (int) $doc['id']) as $s) {
        if ($s['party'] !== 'contact' || $s['contact_id'] === null) continue;
        if (portal_benachrichtigen_kontakt($pdo, 'document_completed', (int) $s['contact_id'], $vars) > 0) {
            dok_ereignis($pdo, (int) $doc['id'], 'mail', ['signer_id' => (int) $s['id'], 'actor' => 'System',
                                                         'detail' => 'document_completed → ' . (string) $s['email']]);
        }
    }
    admin_benachrichtigen($pdo, 'document_completed', $vars + ['kunde' => setting('company_short', defined('COMPANY_SHORT') ? COMPANY_SHORT : '')],
                          'documents?id=' . (int) $doc['id'], $anhang, $anhang_name);
}

/** Meldung an die eigene Adresse: unterschrieben oder abgelehnt. */
function dok_mail_admin(PDO $pdo, string $vorlage, ?array $doc, string $wer, string $grund): void
{
    if ($doc === null) return;
    admin_benachrichtigen($pdo, $vorlage, [
        'kunde' => $wer, 'titel' => (string) $doc['title'], 'nummer' => (string) $doc['doc_number'], 'grund' => $grund,
    ], 'documents?id=' . (int) $doc['id']);
}
