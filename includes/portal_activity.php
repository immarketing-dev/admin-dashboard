<?php
/**
 * Was Kunden im Portal getan haben — für die Startseite.
 *
 * Zwei Dinge sind hier zusammengelegt worden.
 *
 * ERSTENS die Herkunft: das Widget stand zweimal in index.php, einmal
 * für den Seitenaufbau und einmal für den AJAX-Abruf, der es alle paar
 * Sekunden ersetzt. Rund 130 Zeilen doppelt, Zeichen für Zeichen — eine
 * Änderung an einer Stelle wäre der anderen still davongelaufen, und
 * aufgefallen wäre es erst, wenn die Seite nach dem ersten Abruf anders
 * aussieht als beim Laden.
 *
 * ZWEITENS die Darstellung: eine gemeinsame Liste, nach Zeit sortiert,
 * statt vier fester Spalten.
 *
 * DRITTENS (2026-12) die Vollständigkeit. Die Liste verlor Einträge, die
 * die Seitenleiste mitzählte - das Abzeichen stand auf 3, die Kachel
 * sagte "Nichts Offenes":
 *   - Beiträge zur Projekt-Diskussion (project_comments) wurden gezählt,
 *     aber nie abgefragt.
 *   - Jede Abfrage verlangte per INNER JOIN einen Hauptkontakt am
 *     Projekt. Ein Projekt, das nur Beteiligte hat, verschluckte alles,
 *     was dort geschah.
 *   - Meilenstein-Kommentare waren auf 20 begrenzt, und Kommentare zu
 *     einem inzwischen gelöschten Meilenstein fielen ganz heraus.
 * Die Bedingungen hier stimmen deshalb mit den Zählern in
 * includes/sidebar.php und ajax_poll.php überein, und alles, was nur der
 * Beschriftung dient, hängt per LEFT JOIN daran.
 *
 * Die Kennungen der Arten (upload, approval, feedback, ms_comment,
 * project_comment) sind zugleich der Schlüssel beim Ausblenden.
 */

/**
 * Die Arten, in der Reihenfolge der Filterknöpfe.
 *
 * badge ist der gespeicherte Kennzeichen-Text (übersetzt über
 * datenwert()), label die Beschriftung des Filters.
 *
 * @return array<string, array{badge:string, label:string, farbe:string}>
 */
function portal_aktivitaet_arten(): array
{
    return [
        'upload'          => ['badge' => 'DATEI',          'label' => t('Dateien'),       'farbe' => 'text-primary'],
        'approval'        => ['badge' => 'BESTÄTIGT',      'label' => t('Freigaben'),     'farbe' => 'text-success'],
        'feedback'        => ['badge' => 'NEUES FEEDBACK', 'label' => t('Feedback'),      'farbe' => 'text-warning'],
        'ms_comment'      => ['badge' => 'KOMMENTAR',      'label' => t('Kommentare'),    'farbe' => 'text-info'],
        'project_comment' => ['badge' => 'NACHRICHT',      'label' => t('Nachrichten'),   'farbe' => 'text-info'],
    ];
}

/** Die Farbe des Kennzeichens je Art. */
function portal_aktivitaet_farbe(string $art): string
{
    return portal_aktivitaet_arten()[$art]['farbe'] ?? 'text-muted';
}

/**
 * Alle offenen Portal-Aktivitäten, neueste zuerst.
 *
 * @return array<int, array{art:string, id:int, schluessel:string, badge:string,
 *                          titel:string, zitat:string, projekt:string,
 *                          task_id:int, kunde:string, zeit:?string}>
 */
function portal_aktivitaeten(PDO $pdo): array
{
    $aus  = [];
    $neu  = static function (string $art, array $z, string $titel, string $zitat, ?string $zeit) use (&$aus): void {
        $aus[] = [
            'art'        => $art,
            'id'         => (int) $z['id'],
            'schluessel' => $art . ':' . (int) $z['id'],
            'badge'      => portal_aktivitaet_arten()[$art]['badge'],
            'titel'      => $titel,
            'zitat'      => $zitat,
            'projekt'    => (string) ($z['task_title'] ?? ''),
            'task_id'    => (int) ($z['task_id'] ?? 0),
            // Wer es wirklich war - bei Projekten mit mehreren Beteiligten
            // ist das nicht der Hauptkontakt. Sonst der Hauptkontakt.
            'kunde'      => trim((string) ($z['autor'] ?? '')) !== ''
                                ? (string) $z['autor'] : (string) ($z['client_name'] ?? ''),
            'zeit'       => $zeit,
        ];
    };

    foreach ($pdo->query(
        "SELECT ca.id, ca.file_name, ca.uploaded_at, ca.uploaded_by_name AS autor,
                t.id AS task_id, t.title AS task_title, c.name AS client_name
           FROM client_assets ca
           LEFT JOIN tasks t ON ca.task_id = t.id
           LEFT JOIN contacts c ON t.contact_id = c.id
          WHERE ca.dashboard_seen = 0
            AND (ca.uploaded_by IS NULL OR ca.uploaded_by = 'client')"
    )->fetchAll(PDO::FETCH_ASSOC) as $z) {
        $neu('upload', $z, (string) $z['file_name'], '', $z['uploaded_at'] ?? null);
    }

    foreach ($pdo->query(
        "SELECT tm.id, tm.title, tm.approved_at,
                t.id AS task_id, t.title AS task_title, c.name AS client_name
           FROM task_milestones tm
           LEFT JOIN tasks t ON tm.task_id = t.id
           LEFT JOIN contacts c ON t.contact_id = c.id
          WHERE tm.approved_at IS NOT NULL AND tm.approval_seen = 0"
    )->fetchAll(PDO::FETCH_ASSOC) as $z) {
        $neu('approval', $z, (string) $z['title'], '', $z['approved_at'] ?? null);
    }

    foreach ($pdo->query(
        "SELECT t.id, t.id AS task_id, t.title AS task_title, t.client_feedback,
                t.feedback_at, t.feedback_by_name AS autor, c.name AS client_name
           FROM tasks t
           LEFT JOIN contacts c ON t.contact_id = c.id
          WHERE t.deleted_at IS NULL
            AND t.client_feedback IS NOT NULL AND t.client_feedback != ''
            AND t.feedback_seen = 0"
    )->fetchAll(PDO::FETCH_ASSOC) as $z) {
        $neu('feedback', $z, (string) $z['task_title'], (string) $z['client_feedback'], $z['feedback_at'] ?? null);
    }

    // milestone_comments und project_comments kamen mit Migration 6. In
    // einer noch nicht migrierten Datenbank darf die Kachel nicht die
    // ganze Seite mitreissen - dieselbe Ueberlegung wie in sidebar.php.
    try {
        foreach ($pdo->query(
            "SELECT mc.id, mc.message, mc.created_at, mc.author_name AS autor,
                    tm.title AS ms_title, t.id AS task_id, t.title AS task_title,
                    c.name AS client_name
               FROM milestone_comments mc
               LEFT JOIN task_milestones tm ON mc.milestone_id = tm.id
               LEFT JOIN tasks t ON tm.task_id = t.id
               LEFT JOIN contacts c ON t.contact_id = c.id
              WHERE mc.author = 'client' AND mc.admin_seen = 0"
        )->fetchAll(PDO::FETCH_ASSOC) as $z) {
            $titel = (string) ($z['ms_title'] ?? '');
            $neu('ms_comment', $z, $titel !== '' ? $titel : t('Gelöschter Meilenstein'),
                 (string) $z['message'], $z['created_at'] ?? null);
        }
    } catch (PDOException $e) {
        error_log('Portal-Aktivitäten, Kommentare: ' . $e->getMessage());
    }

    try {
        foreach ($pdo->query(
            "SELECT pc.id, pc.message, pc.created_at, pc.author_name AS autor,
                    t.id AS task_id, t.title AS task_title, c.name AS client_name
               FROM project_comments pc
               LEFT JOIN tasks t ON pc.task_id = t.id
               LEFT JOIN contacts c ON t.contact_id = c.id
              WHERE pc.author_contact_id IS NOT NULL AND pc.admin_seen = 0"
        )->fetchAll(PDO::FETCH_ASSOC) as $z) {
            $neu('project_comment', $z, (string) ($z['task_title'] ?? ''),
                 (string) $z['message'], $z['created_at'] ?? null);
        }
    } catch (PDOException $e) {
        error_log('Portal-Aktivitäten, Projekt-Diskussion: ' . $e->getMessage());
    }

    // Neueste zuerst. Ein Eintrag ohne Zeitstempel rutscht ans Ende,
    // statt sich zwischen die datierten zu mogeln.
    usort($aus, function ($a, $b) {
        $za = $a['zeit'] === null ? '' : (string) $a['zeit'];
        $zb = $b['zeit'] === null ? '' : (string) $b['zeit'];
        return strcmp($zb, $za);
    });

    return $aus;
}

/**
 * Wie viele offene Einträge je Art - für Toasts und Zähler.
 *
 * @return array<string, int>
 */
function portal_aktivitaeten_zaehlen(array $eintraege): array
{
    $n = array_fill_keys(array_keys(portal_aktivitaet_arten()), 0);
    foreach ($eintraege as $e) $n[$e['art']] = ($n[$e['art']] ?? 0) + 1;
    return $n;
}

/**
 * Blendet Einträge aus (setzt sie auf "gesehen").
 *
 * Nimmt Schlüssel der Form "art:id". Unbekannte Arten und Unsinn fallen
 * still heraus; mehr als 500 auf einmal werden nicht angenommen, damit
 * eine präparierte Anfrage keine riesige IN-Liste baut.
 *
 * @param array<int, mixed> $schluessel
 * @return int wie viele Einträge berührt wurden
 */
function portal_aktivitaeten_ausblenden(PDO $pdo, array $schluessel): int
{
    // Tabelle und Spalte je Art. Fest im Code, nie aus der Anfrage -
    // die Art aus dem Formular waehlt nur einen dieser Eintraege aus.
    $spalten = [
        'upload'          => ['client_assets',      'dashboard_seen'],
        'approval'        => ['task_milestones',    'approval_seen'],
        'feedback'        => ['tasks',              'feedback_seen'],
        'ms_comment'      => ['milestone_comments', 'admin_seen'],
        'project_comment' => ['project_comments',   'admin_seen'],
    ];

    $je_art = [];
    foreach (array_slice($schluessel, 0, 500) as $s) {
        if (!is_string($s) || !preg_match('/^([a-z_]+):(\d{1,10})$/', $s, $m)) continue;
        if (!isset($spalten[$m[1]]) || (int) $m[2] <= 0) continue;
        $je_art[$m[1]][(int) $m[2]] = (int) $m[2];
    }

    $beruehrt = 0;
    foreach ($je_art as $art => $ids) {
        $ids = array_values($ids);
        try {
            [$tabelle, $spalte] = $spalten[$art];
            $platz = implode(',', array_fill(0, count($ids), '?'));
            $st = $pdo->prepare("UPDATE $tabelle SET $spalte = 1 WHERE id IN ($platz)");
            $st->execute($ids);
            $beruehrt += $st->rowCount();
        } catch (PDOException $e) {
            // Bleibt die Meldung stehen, klickt der Benutzer sie wieder
            // und wieder an, ohne zu erfahren warum - also wenigstens ins Log.
            error_log("Portal-Aktivitäten ($art) auszublenden schlug fehl: " . $e->getMessage());
        }
    }
    return $beruehrt;
}

/**
 * Gibt die Liste aus.
 *
 * Schreibt direkt, statt eine Zeichenkette zu liefern: der AJAX-Zweig
 * gibt sie unverändert weiter, und die Seite bettet sie ein.
 *
 * Jede Zeile trägt Art, Kunde und Schlüssel als data-Attribute: Filter
 * und Auswahl laufen im Browser und müssen nach jedem Neuzeichnen durch
 * den Live-Abruf wieder anwendbar sein.
 */
function portal_aktivitaeten_rendern(array $eintraege): void
{
    if ($eintraege === []) {
        ?>
        <div class="text-muted small text-center py-4 pa-leer">
            <i class="bi bi-check2-circle d-block mb-2" style="font-size:1.6rem;color:var(--text-faint);"></i>
            <?= te('Nichts Offenes aus dem Portal.') ?>
        </div>
        <?php
        return;
    }

    foreach ($eintraege as $e) {
        $ziel = $e['task_id'] > 0 ? 'tasks?highlight=' . $e['task_id'] . '#task-' . $e['task_id'] : 'tasks';
        ?>
        <div class="portal-activity-row portal-item-hover"
             data-pa-key="<?= htmlspecialchars($e['schluessel']) ?>"
             data-pa-art="<?= htmlspecialchars($e['art']) ?>"
             data-pa-kunde="<?= htmlspecialchars($e['kunde']) ?>">
            <input type="checkbox" class="form-check-input pa-check flex-shrink-0"
                   value="<?= htmlspecialchars($e['schluessel']) ?>"
                   aria-label="<?= te('Auswählen') ?>">

            <span class="portal-activity-badge <?= htmlspecialchars(portal_aktivitaet_farbe($e['art'])) ?>">
                <?= htmlspecialchars(datenwert($e['badge'])) ?>
            </span>

            <a href="<?= htmlspecialchars($ziel) ?>" class="portal-activity-main">
                <div class="portal-activity-title"><?= htmlspecialchars($e['titel']) ?></div>
                <?php if ($e['zitat'] !== ''): ?>
                    <div class="portal-activity-quote">
                        „<?= htmlspecialchars(mb_strimwidth($e['zitat'], 0, 120, '…')) ?>“
                    </div>
                <?php endif; ?>
                <div class="portal-activity-meta">
                    <i class="bi bi-person"></i> <?= htmlspecialchars($e['kunde'] !== '' ? $e['kunde'] : t('Unbekannt')) ?>
                    <?php if ($e['projekt'] !== '' && $e['projekt'] !== $e['titel']): ?>
                        · <?= htmlspecialchars($e['projekt']) ?>
                    <?php endif; ?>
                    <?php if (!empty($e['zeit'])): ?>
                        · <?= htmlspecialchars(fmt_datum($e['zeit'], 'datum_zeit')) ?>
                    <?php endif; ?>
                </div>
            </a>

            <form method="POST" class="portal-activity-dismiss">
                <?= csrf_field() ?>
                <input type="hidden" name="activity_type" value="<?= htmlspecialchars($e['art']) ?>">
                <input type="hidden" name="activity_id" value="<?= (int) $e['id'] ?>">
                <button type="submit" name="dismiss_portal_activity" class="btn-close"
                        style="font-size:.65rem;" title="<?= te('Ausblenden') ?>" aria-label="<?= te('Ausblenden') ?>"></button>
            </form>
        </div>
        <?php
    }
}
