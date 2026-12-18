<?php
/**
 * E-Mail: das eine Postfach des Panels.
 *
 * Drei Spalten - Ordner, Liste, Lesebereich bzw. Schreiben. Listen und
 * Zähler kommen aus dem Spiegel (mail_folders/mail_messages), Inhalte
 * beim Öffnen vom Server. Siehe includes/mailbox.php.
 *
 * Nur für die Rolle admin (seitenrechte_vorgabe): es gibt ein einziges,
 * gemeinsames Postfach, und darin steht auch Privates.
 */
require_once 'config.php';
require_once __DIR__ . '/includes/logging.php';
require_once 'includes/auth.php';
require_once 'includes/mail_log.php';
require_once 'includes/mail_templates.php';
require_once 'includes/mailbox.php';
require_once 'includes/upload_helper.php';

$eingerichtet = mailbox_eingerichtet() || demo_mode();


// ═══════════════════════════════════════════════════════════════════
// Kleine GET-Endpunkte (nur Lesen)
// ═══════════════════════════════════════════════════════════════════

if (($_GET['ajax'] ?? '') === 'contacts') {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(mailbox_adressvorschlaege($pdo, (string) ($_GET['q'] ?? '')), JSON_UNESCAPED_UNICODE);
    exit();
}

if (($_GET['ajax'] ?? '') === 'template') {
    header('Content-Type: application/json; charset=utf-8');
    $key = (string) ($_GET['key'] ?? '');
    if (!isset(mail_templates()[$key])) {
        echo json_encode(['subject' => '', 'html' => '']);
        exit();
    }
    // Nur die Firma ist allgemein bekannt; {kunde} & Co. bleiben als
    // Platzhalter sichtbar stehen, damit man sie beim Schreiben ersetzt.
    $vars = ['firma' => setting('company_name', COMPANY_NAME)];
    echo json_encode([
        'subject' => mail_fill(mail_template_subject($key), $vars, false),
        'html'    => mail_text_to_html(mail_fill(mail_template_body($key), $vars, false)),
    ], JSON_UNESCAPED_UNICODE);
    exit();
}

if (isset($_GET['download'])) {
    $a = null;
    $grund = te('Anhang nicht gefunden.');
    try {
        $a = mailbox_anhang($pdo, (int) ($_GET['folder'] ?? 0), (int) ($_GET['uid'] ?? 0), (string) ($_GET['part'] ?? ''));
    } catch (Throwable $e) {
        error_log('Anhang: ' . $e->getMessage());
        $grund = htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8');
    }
    if ($a === null) {
        http_response_code(404);
        header('Content-Type: text/plain; charset=utf-8');
        exit(html_entity_decode($grund, ENT_QUOTES, 'UTF-8'));
    }
    // Immer als Download, nie im Browser angezeigt: eine HTML-Datei im
    // Anhang liefe sonst im Ursprung des Panels.
    $name = safe_filename($a['name']) ?: 'anhang';
    header('Content-Type: application/octet-stream');
    header('X-Content-Type-Options: nosniff');
    header("Content-Disposition: attachment; filename=\"" . str_replace('"', '', $name) . "\"; filename*=UTF-8''" . rawurlencode($a['name']));
    header('Content-Length: ' . strlen($a['daten']));
    echo $a['daten'];
    exit();
}

// ═══════════════════════════════════════════════════════════════════
// POST
// ═══════════════════════════════════════════════════════════════════

$fehler  = '';
$compose_post = null; // Formular nach einem gescheiterten Versand erneut zeigen

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    demo_guard();
    $aktion = (string) ($_POST['action'] ?? '');
    $folder = (int) ($_POST['folder'] ?? 0);

    if ($aktion === 'mail_action') {
        $uids = array_map('intval', (array) ($_POST['uids'] ?? []));
        $r = mailbox_aktion($pdo, (string) ($_POST['aktion'] ?? ''), $folder, $uids, (int) ($_POST['target'] ?? 0) ?: null);
        if ($r['ok']) {
            log_event($pdo, 'MAIL_ACTION', (string) ($_POST['aktion'] ?? '') . ' (' . count($uids) . ')');
        }
        $zurueck = 'mail?folder=' . $folder . '&page=' . (int) ($_POST['page'] ?? 1);
        // Bleibt die Mail im Ordner (Flags), bleibt sie offen.
        if (in_array($_POST['aktion'] ?? '', ['flag', 'unflag', 'unseen', 'seen'], true) && !empty($_POST['open_uid'])) {
            $zurueck .= '&uid=' . (int) $_POST['open_uid'];
        }
        if (!$r['ok']) $zurueck .= '&err=' . urlencode($r['meldung']);
        header('Location: ' . $zurueck);
        exit();
    }

    if ($aktion === 'sync') {
        $r = mailbox_sync($pdo, false, MAILBOX_STUECK, $folder ?: null);
        header('Location: mail?folder=' . $folder . ($r['ok'] ? '' : '&err=' . urlencode($r['meldung'])));
        exit();
    }

    if ($aktion === 'send' || $aktion === 'save_draft') {
        $msg = [
            'to'          => (string) ($_POST['to'] ?? ''),
            'cc'          => (string) ($_POST['cc'] ?? ''),
            'bcc'         => (string) ($_POST['bcc'] ?? ''),
            'subject'     => trim((string) ($_POST['subject'] ?? '')),
            'html'        => (string) ($_POST['body'] ?? ''),
            'in_reply_to' => (string) ($_POST['in_reply_to'] ?? ''),
            'references'  => (string) ($_POST['references'] ?? ''),
            'entwurf_uid' => (int) ($_POST['draft_uid'] ?? 0),
            'anhaenge'    => [],
            'anhaenge_daten' => [],
        ];
        if (!empty($_POST['reply_uid'])) {
            $msg['antwort_auf'] = [(int) $_POST['reply_folder'], (int) $_POST['reply_uid']];
        }

        // Hochgeladene Anhänge. validate_upload() passt hier nicht: seine
        // MIME-Liste ist für Projektdateien gedacht, an eine Mail darf
        // alles. Die Datei bleibt im PHP-Temp und wird nie ausgeliefert.
        $summe = 0;
        $f = $_FILES['attachments'] ?? null;
        if (is_array($f) && is_array($f['name'])) {
            foreach ($f['name'] as $i => $n) {
                if ((int) $f['error'][$i] === UPLOAD_ERR_NO_FILE) continue;
                if ((int) $f['error'][$i] !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'][$i])) {
                    $fehler = te('Ein Anhang konnte nicht hochgeladen werden.') . ' ' . $n;
                    break;
                }
                $summe += (int) $f['size'][$i];
                $msg['anhaenge'][] = ['pfad' => $f['tmp_name'][$i], 'name' => basename(str_replace('\\', '/', (string) $n))];
            }
        }
        // Anhänge der weitergeleiteten Mail.
        if ($fehler === '' && !empty($_POST['fwd_uid'])) {
            foreach ((array) ($_POST['fwd_parts'] ?? []) as $teil) {
                try {
                    $a = mailbox_anhang($pdo, (int) $_POST['fwd_folder'], (int) $_POST['fwd_uid'], (string) $teil);
                } catch (Throwable $e) {
                    $a = null;
                }
                if ($a === null) {
                    $fehler = te('Ein Anhang der Originalmail konnte nicht geladen werden.');
                    break;
                }
                $summe += strlen($a['daten']);
                $msg['anhaenge_daten'][] = $a;
            }
        }
        if ($fehler === '' && $summe > MAIL_ANHANG_MAX) {
            $fehler = te('Die Anhänge sind zusammen zu groß (höchstens 20 MB).');
        }

        if ($fehler === '') {
            $r = $aktion === 'send' ? mailbox_senden($pdo, $msg) : mailbox_entwurf_speichern($pdo, $msg);
            if ($r['ok']) {
                log_event($pdo, $aktion === 'send' ? 'MAIL_SENT' : 'MAIL_DRAFT', mb_substr($msg['subject'], 0, 120));
                $ziel = mailbox_ordner_rolle($pdo, $aktion === 'send' ? 'inbox' : 'drafts');
                header('Location: mail?folder=' . (int) ($ziel['id'] ?? 0) . '&ok=' . ($aktion === 'send' ? 'sent' : 'draft'));
                exit();
            }
            $fehler = $r['meldung'];
        }
        $compose_post = $_POST;
    }
}

// ═══════════════════════════════════════════════════════════════════
// Anzeige vorbereiten
// ═══════════════════════════════════════════════════════════════════

$uid     = (int) ($_GET['uid'] ?? 0);
$compose = (string) ($_GET['compose'] ?? '');
if ($compose_post !== null) $compose = 'restore';
$seite   = max(1, (int) ($_GET['page'] ?? 1));
$suche   = trim((string) ($_GET['q'] ?? ''));
$voll    = !empty($_GET['full']);
if ($fehler === '' && isset($_GET['err'])) $fehler = (string) $_GET['err'];

// Abgleich beim Öffnen der Liste - nicht beim Lesen einer einzelnen
// Mail und nicht beim Schreiben, dort steht der Spiegel schon.
// Höchstens alle 30 Sekunden - Blättern und Suchen brauchen keinen
// neuen Abgleich. "Aktualisieren" gleicht immer ab (POST oben).
$sync_fehler = '';
if (session_status() === PHP_SESSION_ACTIVE) {
    // Ab hier wird die Sitzung nur noch gelesen. Freigeben, bevor es ins
    // Netz geht, sonst warten alle anderen Seiten auf den Mailserver.
    session_write_close();
}
if ($eingerichtet && !demo_mode() && $uid === 0 && $compose === '' && $_SERVER['REQUEST_METHOD'] === 'GET'
    && mailbox_abgleich_faellig($pdo, 30)) {
    $r = mailbox_sync($pdo, false, MAILBOX_STUECK, (int) ($_GET['folder'] ?? 0) ?: null);
    if (!$r['ok']) $sync_fehler = $r['meldung'];
}

$ordner = $eingerichtet ? mailbox_ordner($pdo) : [];
$folder_id = (int) ($_GET['folder'] ?? 0);
$aktuell = null;
foreach ($ordner as $o) {
    if ((int) $o['id'] === $folder_id) $aktuell = $o;
}
if ($aktuell === null && $ordner) {
    $aktuell = $ordner[0];
    $folder_id = (int) $aktuell['id'];
}

$liste = ['mails' => [], 'gesamt' => 0, 'seiten' => 1, 'seite' => 1];
if ($aktuell) {
    $nur = null;
    if ($voll && $suche !== '') {
        try {
            $nur = mailbox_volltext($pdo, $folder_id, $suche);
        } catch (Throwable $e) {
            $fehler = $e->getMessage();
            $nur = [];
        }
    }
    $liste = mailbox_liste($pdo, $folder_id, $seite, $nur === null ? $suche : '', 50, $nur);
}

$nachricht = null;
if ($uid > 0 && $aktuell) {
    try {
        $nachricht = mailbox_nachricht($pdo, $folder_id, $uid);
        if ($nachricht === null) $fehler = te('Diese Nachricht gibt es nicht mehr.');
    } catch (Throwable $e) {
        $fehler = te('Nachricht konnte nicht geladen werden:') . ' ' . $e->getMessage();
    }
}

// ── Schreiben vorbelegen ───────────────────────────────────────────
$konto = mailbox_konto();
$eigene = strtolower($konto['email'] ?? '');
$signatur = (string) ($konto['signature'] ?? setting('mailbox_signature', ''));
$form = null;
if ($compose !== '' && $eingerichtet) {
    $form = ['to' => '', 'cc' => '', 'bcc' => '', 'subject' => '', 'body' => '', 'in_reply_to' => '', 'references' => '',
             'reply_folder' => 0, 'reply_uid' => 0, 'draft_uid' => 0, 'fwd_folder' => 0, 'fwd_uid' => 0, 'fwd_anhaenge' => []];
    $sig_html = $signatur !== '' ? '<p>&nbsp;</p><p>--</p>' . html_bereinigen($signatur) : '';

    if ($compose === 'restore') {
        foreach (['to', 'cc', 'bcc', 'subject', 'body', 'in_reply_to', 'references'] as $k) $form[$k] = (string) ($compose_post[$k] ?? '');
        foreach (['reply_folder', 'reply_uid', 'draft_uid', 'fwd_folder', 'fwd_uid'] as $k) $form[$k] = (int) ($compose_post[$k] ?? 0);
        $form['body'] = html_bereinigen($form['body']);
    } elseif ($compose === 'new') {
        $form['to']   = (string) ($_GET['to'] ?? '');
        $form['body'] = '<p>&nbsp;</p>' . $sig_html;
    } else {
        $src = null;
        try {
            $src = mailbox_nachricht($pdo, (int) ($_GET['src_folder'] ?? 0), (int) ($_GET['src_uid'] ?? 0));
        } catch (Throwable $e) {
            $fehler = $e->getMessage();
        }
        if ($src) {
            $k = $src['kopf'];
            $original = $src['html'] !== '' ? html_bereinigen($src['html']) : mail_text_als_html($src['text']);
            $von = mail_adresse_text([(string) $k['from_name'], (string) $k['from_email']]);
            $betreff = (string) $k['subject'];
            $zitat_kopf = sprintf(te('Am %s schrieb %s:'), $k['sent_at'] ? date('d.m.Y H:i', strtotime($k['sent_at'])) : '', htmlspecialchars($von));

            if ($compose === 'reply' || $compose === 'replyall') {
                $antwort_an = mailbox_adressen($k['reply_to']) ?: [[(string) $k['from_name'], (string) $k['from_email']]];
                $to = array_map('mail_adresse_text', $antwort_an);
                $cc = [];
                if ($compose === 'replyall') {
                    foreach (array_merge(mailbox_adressen($k['to_list']), mailbox_adressen($k['cc_list'])) as $a) {
                        $m = strtolower($a[1]);
                        if ($m === $eigene || in_array($m, array_map(fn($x) => strtolower($x[1]), $antwort_an), true)) continue;
                        $cc[] = mail_adresse_text($a);
                    }
                }
                $form['to'] = implode(', ', $to);
                $form['cc'] = implode(', ', array_unique($cc));
                $form['subject'] = preg_match('/^(re|aw):/i', $betreff) ? $betreff : 'Re: ' . $betreff;
                $form['in_reply_to'] = (string) $k['message_id'];
                $form['references'] = trim((string) $k['refs']);
                $form['reply_folder'] = (int) $k['folder_id'];
                $form['reply_uid'] = (int) $k['uid'];
                $form['body'] = '<p>&nbsp;</p>' . $sig_html . '<p>' . $zitat_kopf . '</p><blockquote>' . $original . '</blockquote>';
            } elseif ($compose === 'forward') {
                $form['subject'] = preg_match('/^(fwd?|wg):/i', $betreff) ? $betreff : 'Fwd: ' . $betreff;
                $form['fwd_folder'] = (int) $k['folder_id'];
                $form['fwd_uid'] = (int) $k['uid'];
                $form['fwd_anhaenge'] = $src['anhaenge'];
                $form['body'] = '<p>&nbsp;</p>' . $sig_html . '<p>---------- ' . te('Weitergeleitete Nachricht') . ' ----------<br>'
                    . te('Von:') . ' ' . htmlspecialchars($von) . '<br>'
                    . te('Betreff:') . ' ' . htmlspecialchars($betreff) . '</p>' . $original;
            } elseif ($compose === 'draft') {
                $form['to'] = implode(', ', array_map('mail_adresse_text', mailbox_adressen($k['to_list'])));
                $form['cc'] = implode(', ', array_map('mail_adresse_text', mailbox_adressen($k['cc_list'])));
                $form['subject'] = $betreff;
                $form['body'] = $original;
                $form['draft_uid'] = (int) $k['uid'];
            }
        }
    }
}

$page_title   = 'E-Mail';
$page_heading = 'E-Mail';
$current_page = 'mail.php';
$header_actions = $eingerichtet
    ? '<a href="mail?compose=new&folder=' . $folder_id . '" class="btn btn-primary btn-sm"><i class="bi bi-pencil-square me-1"></i>' . te('Neue E-Mail') . '</a>'
    : '';

require 'includes/head.php';
require 'includes/layout_start.php';

$link = function (array $mehr = []) use ($folder_id, $seite, $suche, $voll): string {
    $p = array_merge(['folder' => $folder_id, 'page' => $seite > 1 ? $seite : null, 'q' => $suche !== '' ? $suche : null, 'full' => $voll ? 1 : null], $mehr);
    return 'mail?' . http_build_query(array_filter($p, fn($v) => $v !== null && $v !== ''));
};
?>
<style>
  .mail-wrap { display:grid; grid-template-columns: 210px minmax(260px, 380px) 1fr; gap:16px; min-height: calc(100vh - 170px); }
  .mail-col { background:var(--surface-card); border:1px solid var(--border-subtle); border-radius:10px; overflow:hidden; display:flex; flex-direction:column; min-width:0; }
  .mail-folders a { display:flex; align-items:center; gap:8px; padding:8px 14px; color:var(--text-body); text-decoration:none; font-size:var(--text-sm, 14px); }
  .mail-folders a.active { background:var(--accent-soft); color:var(--primary); font-weight:600; }
  .mail-folders a:hover { background:var(--bg-subtle, rgba(0,0,0,.03)); }
  .mail-list { overflow-y:auto; flex:1; }
  .mail-item { display:flex; gap:8px; padding:10px 12px; border-bottom:1px solid var(--border-subtle); text-decoration:none; color:var(--text-body); }
  .mail-item:hover { background:var(--bg-subtle, rgba(0,0,0,.03)); }
  .mail-item.active { background:var(--accent-soft); }
  .mail-item.unread .mail-from, .mail-item.unread .mail-subj { font-weight:700; color:var(--text-heading); }
  .mail-from, .mail-subj { white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
  .mail-subj { font-size:13px; }
  .mail-date { font-size:12px; color:var(--text-muted); white-space:nowrap; }
  .mail-read-frame { width:100%; flex:1; min-height:420px; border:0; background:#fff; }
  .mail-suggest { position:absolute; z-index:20; left:0; right:0; top:100%; max-height:240px; overflow-y:auto; }
  @media (max-width: 991px) {
    .mail-wrap { grid-template-columns: 1fr; }
    .mail-wrap.has-open .mail-col-folders, .mail-wrap.has-open .mail-col-list { display:none; }
    .mail-wrap:not(.has-open) .mail-col-read { display:none; }
    .mail-col-folders .mail-folders { display:flex; overflow-x:auto; }
  }
</style>

<?php if (isset($_GET['ok'])): ?>
  <div class="alert alert-success py-2 small"><?= $_GET['ok'] === 'sent' ? te('E-Mail wurde gesendet.') : te('Entwurf gespeichert.') ?></div>
<?php endif; ?>
<?php if ($fehler !== ''): ?>
  <div class="alert alert-danger py-2 small"><?= htmlspecialchars($fehler) ?></div>
<?php endif; ?>
<?php if ($sync_fehler !== ''): ?>
  <div class="alert alert-warning py-2 small"><i class="bi bi-wifi-off me-1"></i><?= te('Postfach nicht erreichbar - Anzeige aus dem letzten Abgleich.') ?> <span class="text-muted"><?= htmlspecialchars($sync_fehler) ?></span></div>
<?php endif; ?>

<?php if (!$eingerichtet): ?>
  <div class="text-center py-5 text-muted">
    <i class="bi bi-inbox display-4 d-block mb-3"></i>
    <p><?= te('Es ist noch kein Postfach eingerichtet.') ?></p>
    <a href="settings?tab=mailbox" class="btn btn-primary"><i class="bi bi-gear me-1"></i><?= te('Postfach einrichten') ?></a>
  </div>
<?php else: ?>

<div class="mail-wrap <?= ($nachricht || $form) ? 'has-open' : '' ?>">

  <!-- ── Ordner ── -->
  <div class="mail-col mail-col-folders">
    <nav class="mail-folders py-2" aria-label="<?= te('Ordner') ?>">
      <?php foreach ($ordner as $o): ?>
        <a href="mail?folder=<?= (int) $o['id'] ?>" class="<?= (int) $o['id'] === $folder_id ? 'active' : '' ?>">
          <i class="bi <?= htmlspecialchars($o['icon']) ?>"></i>
          <span class="flex-grow-1 text-truncate"><?= htmlspecialchars($o['anzeige']) ?></span>
          <?php if ((int) $o['unseen'] > 0 && $o['special_use'] !== 'trash'): ?>
            <span class="widget-count widget-count-primary"><?= (int) $o['unseen'] ?></span>
          <?php endif; ?>
        </a>
      <?php endforeach; ?>
    </nav>
    <?php if (!demo_mode()): ?>
    <form method="POST" class="px-3 pb-3 mt-auto">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="sync">
      <input type="hidden" name="folder" value="<?= $folder_id ?>">
      <button class="btn btn-outline-secondary btn-sm w-100"><i class="bi bi-arrow-repeat me-1"></i><?= te('Aktualisieren') ?></button>
    </form>
    <?php endif; ?>
  </div>

  <!-- ── Liste ── -->
  <div class="mail-col mail-col-list">
    <form method="GET" class="p-2 border-bottom d-flex gap-1">
      <input type="hidden" name="folder" value="<?= $folder_id ?>">
      <input type="search" name="q" value="<?= htmlspecialchars($suche) ?>" class="form-control form-control-sm" placeholder="<?= te('Suchen (Absender, Betreff)') ?>">
      <button class="btn btn-sm btn-outline-secondary" title="<?= te('Suchen') ?>"><i class="bi bi-search"></i></button>
      <button class="btn btn-sm btn-outline-secondary" name="full" value="1" title="<?= te('Volltext auf dem Server suchen') ?>"><i class="bi bi-file-text"></i></button>
    </form>

    <form method="POST" id="bulkForm" class="d-flex flex-column flex-grow-1" style="min-height:0">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="mail_action">
      <input type="hidden" name="folder" value="<?= $folder_id ?>">
      <input type="hidden" name="page" value="<?= (int) $liste['seite'] ?>">
      <div class="p-2 border-bottom d-flex flex-wrap gap-1 align-items-center small">
        <input type="checkbox" class="form-check-input me-1" id="mailAll" aria-label="<?= te('Alle auswählen') ?>">
        <button name="aktion" value="seen" class="btn btn-sm btn-light" title="<?= te('Als gelesen markieren') ?>"><i class="bi bi-envelope-open"></i></button>
        <button name="aktion" value="unseen" class="btn btn-sm btn-light" title="<?= te('Als ungelesen markieren') ?>"><i class="bi bi-envelope"></i></button>
        <button name="aktion" value="flag" class="btn btn-sm btn-light" title="<?= te('Markieren') ?>"><i class="bi bi-star"></i></button>
        <?php if (($aktuell['special_use'] ?? '') !== 'junk'): ?>
        <button name="aktion" value="spam" class="btn btn-sm btn-light" title="<?= te('Als Spam') ?>"><i class="bi bi-exclamation-octagon"></i></button>
        <?php endif; ?>
        <button name="aktion" value="delete" class="btn btn-sm btn-light" title="<?= te('Löschen') ?>"
          <?= ($aktuell['special_use'] ?? '') === 'trash' ? 'data-confirm="' . htmlspecialchars(te('Ausgewählte Mails endgültig löschen?'), ENT_QUOTES) . '"' : '' ?>><i class="bi bi-trash3"></i></button>
        <select name="target" class="form-select form-select-sm w-auto ms-auto" aria-label="<?= te('Verschieben nach') ?>" onchange="if(this.value){var b=document.createElement('input');b.type='hidden';b.name='aktion';b.value='move';this.form.appendChild(b);this.form.submit();}">
          <option value=""><?= te('Verschieben…') ?></option>
          <?php foreach ($ordner as $o): if ((int) $o['id'] === $folder_id) continue; ?>
            <option value="<?= (int) $o['id'] ?>"><?= htmlspecialchars($o['anzeige']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <?php if (($aktuell['special_use'] ?? '') === 'trash' && $liste['gesamt'] > 0): ?>
        <div class="p-2 border-bottom">
          <button name="aktion" value="empty_trash" class="btn btn-sm btn-outline-danger w-100" data-confirm="<?= htmlspecialchars(te('Papierkorb wirklich leeren? Das lässt sich nicht rückgängig machen.'), ENT_QUOTES) ?>"><i class="bi bi-trash3 me-1"></i><?= te('Papierkorb leeren') ?></button>
        </div>
      <?php endif; ?>

      <div class="mail-list">
        <?php if (!$liste['mails']): ?>
          <div class="text-center py-5 text-muted small"><?= $suche !== '' ? te('Keine Treffer.') : te('Keine Nachrichten in diesem Ordner.') ?></div>
        <?php endif; ?>
        <?php foreach ($liste['mails'] as $m):
          $ist_ausgang = in_array($aktuell['special_use'] ?? '', ['sent', 'drafts'], true);
          $wer = $ist_ausgang
              ? implode(', ', array_map(fn($a) => $a[0] !== '' ? $a[0] : $a[1], mailbox_adressen($m['to_list'])))
              : ($m['from_name'] !== '' ? $m['from_name'] : $m['from_email']);
          $href = ($aktuell['special_use'] ?? '') === 'drafts'
              ? 'mail?compose=draft&folder=' . $folder_id . '&src_folder=' . $folder_id . '&src_uid=' . (int) $m['uid']
              : $link(['uid' => (int) $m['uid']]);
        ?>
          <div class="mail-item <?= $m['is_seen'] ? '' : 'unread' ?> <?= (int) $m['uid'] === $uid ? 'active' : '' ?>">
            <input type="checkbox" class="form-check-input mt-1 mail-check" name="uids[]" value="<?= (int) $m['uid'] ?>" aria-label="<?= te('Auswählen') ?>">
            <a href="<?= htmlspecialchars($href) ?>" class="flex-grow-1 text-reset text-decoration-none" style="min-width:0">
              <div class="d-flex gap-2">
                <span class="mail-from flex-grow-1"><?= htmlspecialchars($wer !== '' ? $wer : te('(unbekannt)')) ?></span>
                <span class="mail-date"><?= htmlspecialchars(mail_datum($m['sent_at'])) ?></span>
              </div>
              <div class="d-flex gap-1 align-items-center">
                <span class="mail-subj flex-grow-1"><?= htmlspecialchars($m['subject'] !== '' ? $m['subject'] : te('(kein Betreff)')) ?></span>
                <?php if ($m['is_answered']): ?><i class="bi bi-reply text-muted" title="<?= te('Beantwortet') ?>"></i><?php endif; ?>
                <?php if ($m['has_attachments']): ?><i class="bi bi-paperclip text-muted" title="<?= te('Anhang') ?>"></i><?php endif; ?>
                <?php if ($m['is_flagged']): ?><i class="bi bi-star-fill text-warning" title="<?= te('Markiert') ?>"></i><?php endif; ?>
              </div>
            </a>
          </div>
        <?php endforeach; ?>
      </div>
      <?php if ($liste['seiten'] > 1): ?>
        <div class="p-2 border-top d-flex justify-content-between align-items-center small">
          <a class="btn btn-sm btn-light <?= $liste['seite'] <= 1 ? 'disabled' : '' ?>" href="<?= htmlspecialchars($link(['page' => $liste['seite'] - 1])) ?>"><i class="bi bi-chevron-left"></i></a>
          <span><?= (int) $liste['seite'] ?> / <?= (int) $liste['seiten'] ?> · <?= (int) $liste['gesamt'] ?></span>
          <a class="btn btn-sm btn-light <?= $liste['seite'] >= $liste['seiten'] ? 'disabled' : '' ?>" href="<?= htmlspecialchars($link(['page' => $liste['seite'] + 1])) ?>"><i class="bi bi-chevron-right"></i></a>
        </div>
      <?php endif; ?>
    </form>
  </div>

  <!-- ── Lesen / Schreiben ── -->
  <div class="mail-col mail-col-read">
  <?php if ($form !== null): ?>
    <form method="POST" enctype="multipart/form-data" class="p-3 d-flex flex-column gap-2" id="composeForm">
      <?= csrf_field() ?>
      <div class="d-flex align-items-center mb-1">
        <a href="mail?folder=<?= $folder_id ?>" class="btn btn-sm btn-light d-lg-none me-2"><i class="bi bi-arrow-left"></i></a>
        <h2 class="h6 mb-0 flex-grow-1"><?php
          switch ($compose) {
            case 'reply': case 'replyall': echo te('Antworten'); break;
            case 'forward': echo te('Weiterleiten'); break;
            case 'draft': echo te('Entwurf'); break;
            default: echo te('Neue E-Mail');
          }
        ?></h2>
      </div>
      <?php foreach (['in_reply_to', 'references', 'reply_folder', 'reply_uid', 'draft_uid', 'fwd_folder', 'fwd_uid'] as $h): ?>
        <input type="hidden" name="<?= $h ?>" value="<?= htmlspecialchars((string) $form[$h]) ?>">
      <?php endforeach; ?>
      <input type="hidden" name="folder" value="<?= $folder_id ?>">

      <?php foreach (['to' => te('An'), 'cc' => te('Cc'), 'bcc' => te('Bcc')] as $feld => $label): ?>
        <div class="position-relative <?= ($feld !== 'to' && $form[$feld] === '') ? 'd-none mail-ccbcc' : '' ?>">
          <div class="input-group input-group-sm">
            <span class="input-group-text" style="width:70px"><?= $label ?></span>
            <input type="text" class="form-control mail-addr" name="<?= $feld ?>" value="<?= htmlspecialchars($form[$feld]) ?>" autocomplete="off" <?= $feld === 'to' ? 'required' : '' ?>>
            <?php if ($feld === 'to'): ?>
              <button type="button" class="btn btn-outline-secondary" id="showCcBcc"><?= te('Cc/Bcc') ?></button>
            <?php endif; ?>
          </div>
          <div class="list-group mail-suggest d-none shadow-sm"></div>
        </div>
      <?php endforeach; ?>
      <div class="input-group input-group-sm">
        <span class="input-group-text" style="width:70px"><?= te('Betreff') ?></span>
        <input type="text" class="form-control" name="subject" id="mailSubject" value="<?= htmlspecialchars($form['subject']) ?>" maxlength="500">
        <div class="dropdown">
          <button type="button" class="btn btn-outline-secondary dropdown-toggle" data-bs-toggle="dropdown"><i class="bi bi-file-earmark-text me-1"></i><?= te('Vorlage') ?></button>
          <ul class="dropdown-menu dropdown-menu-end">
            <?php foreach (mail_templates() as $key => $t): ?>
              <li><a class="dropdown-item mail-tpl" href="#" data-key="<?= htmlspecialchars($key) ?>"><?= htmlspecialchars(datenwert($t['label'])) ?></a></li>
            <?php endforeach; ?>
          </ul>
        </div>
      </div>

      <textarea name="body" id="mailBody" class="form-control" rows="14"><?= htmlspecialchars($form['body']) ?></textarea>

      <?php if ($form['fwd_anhaenge']): ?>
        <div class="small">
          <div class="text-muted mb-1"><?= te('Anhänge der Originalmail') ?></div>
          <?php foreach ($form['fwd_anhaenge'] as $a): ?>
            <label class="me-3"><input type="checkbox" class="form-check-input me-1" name="fwd_parts[]" value="<?= htmlspecialchars($a['section']) ?>" checked> <?= htmlspecialchars($a['name']) ?> <span class="text-muted">(<?= mail_groesse((int) $a['size']) ?>)</span></label>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
      <div>
        <label class="form-label small text-muted mb-1" for="mailFiles"><i class="bi bi-paperclip"></i> <?= te('Anhänge (zusammen höchstens 20 MB)') ?></label>
        <input type="file" name="attachments[]" id="mailFiles" class="form-control form-control-sm" multiple>
        <?php if ($compose === 'restore'): ?><div class="form-text text-warning"><?= te('Bitte Anhänge erneut auswählen.') ?></div><?php endif; ?>
      </div>
      <div class="d-flex gap-2 mt-2">
        <button type="submit" name="action" value="send" class="btn btn-primary"><i class="bi bi-send me-1"></i><?= te('Senden') ?></button>
        <button type="submit" name="action" value="save_draft" class="btn btn-outline-secondary" formnovalidate><i class="bi bi-floppy me-1"></i><?= te('Entwurf speichern') ?></button>
        <a href="mail?folder=<?= $folder_id ?>" class="btn btn-link text-muted ms-auto" id="mailDiscard"><?= te('Verwerfen') ?></a>
      </div>
    </form>

  <?php elseif ($nachricht): $k = $nachricht['kopf']; ?>
    <div class="p-3 border-bottom">
      <div class="d-flex flex-wrap gap-1 mb-2">
        <a href="<?= htmlspecialchars($link()) ?>" class="btn btn-sm btn-light d-lg-none"><i class="bi bi-arrow-left"></i></a>
        <a href="mail?compose=reply&folder=<?= $folder_id ?>&src_folder=<?= $folder_id ?>&src_uid=<?= $uid ?>" class="btn btn-sm btn-outline-primary"><i class="bi bi-reply me-1"></i><?= te('Antworten') ?></a>
        <a href="mail?compose=replyall&folder=<?= $folder_id ?>&src_folder=<?= $folder_id ?>&src_uid=<?= $uid ?>" class="btn btn-sm btn-outline-secondary"><i class="bi bi-reply-all me-1"></i><?= te('Allen antworten') ?></a>
        <a href="mail?compose=forward&folder=<?= $folder_id ?>&src_folder=<?= $folder_id ?>&src_uid=<?= $uid ?>" class="btn btn-sm btn-outline-secondary"><i class="bi bi-forward me-1"></i><?= te('Weiterleiten') ?></a>
        <form method="POST" class="d-flex gap-1 ms-auto">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="mail_action">
          <input type="hidden" name="folder" value="<?= $folder_id ?>">
          <input type="hidden" name="uids[]" value="<?= $uid ?>">
          <input type="hidden" name="open_uid" value="<?= $uid ?>">
          <input type="hidden" name="page" value="<?= $seite ?>">
          <button name="aktion" value="unseen" class="btn btn-sm btn-light" title="<?= te('Als ungelesen markieren') ?>"><i class="bi bi-envelope"></i></button>
          <button name="aktion" value="<?= $k['is_flagged'] ? 'unflag' : 'flag' ?>" class="btn btn-sm btn-light" title="<?= te('Markieren') ?>"><i class="bi <?= $k['is_flagged'] ? 'bi-star-fill text-warning' : 'bi-star' ?>"></i></button>
          <?php if (($aktuell['special_use'] ?? '') !== 'junk'): ?>
          <button name="aktion" value="spam" class="btn btn-sm btn-light" title="<?= te('Als Spam') ?>"><i class="bi bi-exclamation-octagon"></i></button>
          <?php endif; ?>
          <button name="aktion" value="delete" class="btn btn-sm btn-light" title="<?= te('Löschen') ?>"
            <?= ($aktuell['special_use'] ?? '') === 'trash' ? 'data-confirm="' . htmlspecialchars(te('Diese Mail endgültig löschen?'), ENT_QUOTES) . '"' : '' ?>><i class="bi bi-trash3"></i></button>
        </form>
      </div>
      <h2 class="h5 mb-2"><?= htmlspecialchars($k['subject'] !== '' ? $k['subject'] : te('(kein Betreff)')) ?></h2>
      <div class="small">
        <div><strong><?= htmlspecialchars($k['from_name'] !== '' ? $k['from_name'] : $k['from_email']) ?></strong>
          <span class="text-muted">&lt;<?= htmlspecialchars($k['from_email']) ?>&gt;</span>
          <span class="text-muted float-end"><?= $k['sent_at'] ? htmlspecialchars(date('d.m.Y H:i', strtotime($k['sent_at']))) : '' ?></span></div>
        <?php if ($to = mailbox_adressen($k['to_list'])): ?>
          <div class="text-muted"><?= te('An:') ?> <?= htmlspecialchars(implode(', ', array_map('mail_adresse_text', $to))) ?></div>
        <?php endif; ?>
        <?php if ($cc = mailbox_adressen($k['cc_list'])): ?>
          <div class="text-muted"><?= te('Cc:') ?> <?= htmlspecialchars(implode(', ', array_map('mail_adresse_text', $cc))) ?></div>
        <?php endif; ?>
      </div>
      <?php if ($nachricht['anhaenge']): ?>
        <div class="mt-2 d-flex flex-wrap gap-2">
          <?php foreach ($nachricht['anhaenge'] as $a): ?>
            <a class="btn btn-sm btn-light border" href="mail?download=1&folder=<?= $folder_id ?>&uid=<?= $uid ?>&part=<?= urlencode($a['section']) ?>">
              <i class="bi bi-paperclip"></i> <?= htmlspecialchars($a['name']) ?> <span class="text-muted">(<?= mail_groesse((int) $a['size']) ?>)</span>
            </a>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
      <?php if ($nachricht['extern'] > 0): ?>
        <div class="small text-muted mt-2"><i class="bi bi-shield-check me-1"></i><?= sprintf(te('%d externe Bilder wurden blockiert (Schutz vor Zählpixeln).'), (int) $nachricht['extern']) ?></div>
      <?php endif; ?>
    </div>
    <?php /* sandbox ohne allow-scripts und ohne allow-same-origin: die
             Mail läuft in einem fremden, skriptlosen Ursprung. Popups
             erlaubt, damit Links in einem neuen Tab aufgehen. */ ?>
    <iframe class="mail-read-frame" sandbox="allow-popups allow-popups-to-escape-sandbox" referrerpolicy="no-referrer"
      title="<?= te('Nachricht') ?>"
      srcdoc="<?= htmlspecialchars('<!DOCTYPE html><html><head><meta charset="utf-8"><base target="_blank"><style>body{font-family:Arial,Helvetica,sans-serif;font-size:14px;color:#222;margin:16px;word-wrap:break-word}img{max-width:100%;height:auto}blockquote{border-left:3px solid #ccc;margin:0 0 0 4px;padding-left:10px;color:#555}</style></head><body>' . $nachricht['html'] . '</body></html>', ENT_QUOTES, 'UTF-8') ?>"></iframe>

  <?php else: ?>
    <div class="text-center py-5 text-muted my-auto">
      <i class="bi bi-envelope-open display-5 d-block mb-2"></i>
      <?= te('Wählen Sie eine Nachricht aus.') ?>
    </div>
  <?php endif; ?>
  </div>
</div>

<?php if ($form !== null): ?>
<script src="<?= asset('assets/vendor/ckeditor/ckeditor.js') ?>"></script>
<?php endif; ?>
<script>
(function () {
  // Bestätigung für endgültige Aktionen.
  document.querySelectorAll('[data-confirm]').forEach(function (b) {
    b.addEventListener('click', function (e) { if (!confirm(b.dataset.confirm)) e.preventDefault(); });
  });
  var alle = document.getElementById('mailAll');
  if (alle) alle.addEventListener('change', function () {
    document.querySelectorAll('.mail-check').forEach(function (c) { c.checked = alle.checked; });
  });

  var form = document.getElementById('composeForm');
  if (!form) return;
  var editor = null, geaendert = false;
  if (window.ClassicEditor) {
    ClassicEditor.create(document.getElementById('mailBody'), {
      toolbar: ['heading', '|', 'bold', 'italic', 'link', 'bulletedList', 'numberedList', 'blockQuote', '|', 'insertTable', 'undo', 'redo']
    }).then(function (ed) {
      editor = ed;
      ed.model.document.on('change:data', function () { geaendert = true; });
    }).catch(function () {});
  }
  form.addEventListener('input', function () { geaendert = true; });
  form.addEventListener('submit', function () { geaendert = false; if (editor) editor.updateSourceElement(); });
  window.addEventListener('beforeunload', function (e) { if (geaendert) { e.preventDefault(); e.returnValue = ''; } });

  var ccBtn = document.getElementById('showCcBcc');
  if (ccBtn) ccBtn.addEventListener('click', function () {
    document.querySelectorAll('.mail-ccbcc').forEach(function (el) { el.classList.remove('d-none'); });
    ccBtn.remove();
  });

  // Vorlagen: Text oben einfügen, Betreff nur, wenn noch leer.
  document.querySelectorAll('.mail-tpl').forEach(function (a) {
    a.addEventListener('click', function (e) {
      e.preventDefault();
      fetch('mail?ajax=template&key=' + encodeURIComponent(a.dataset.key), { credentials: 'same-origin' })
        .then(function (r) { return r.json(); })
        .then(function (t) {
          var s = document.getElementById('mailSubject');
          if (s.value.trim() === '') s.value = t.subject;
          if (editor) editor.setData(t.html + editor.getData());
          else document.getElementById('mailBody').value = t.html + document.getElementById('mailBody').value;
          geaendert = true;
        });
    });
  });

  // Adressvorschläge: das letzte Stück hinter dem Komma ergänzen.
  document.querySelectorAll('.mail-addr').forEach(function (inp) {
    var box = inp.closest('.position-relative').querySelector('.mail-suggest');
    var timer = null;
    inp.addEventListener('input', function () {
      clearTimeout(timer);
      var teile = inp.value.split(/[,;]/), letzt = teile[teile.length - 1].trim();
      if (letzt.length < 2) { box.classList.add('d-none'); return; }
      timer = setTimeout(function () {
        fetch('mail?ajax=contacts&q=' + encodeURIComponent(letzt), { credentials: 'same-origin' })
          .then(function (r) { return r.json(); })
          .then(function (liste) {
            box.textContent = '';
            liste.forEach(function (k) {
              var b = document.createElement('button');
              b.type = 'button';
              b.className = 'list-group-item list-group-item-action small py-1';
              b.textContent = (k.name ? k.name + ' ' : '') + '<' + k.email + '>';
              b.addEventListener('mousedown', function (e) {
                e.preventDefault();
                teile[teile.length - 1] = ' ' + (k.name ? '"' + k.name.replace(/"/g, '') + '" ' : '') + '<' + k.email + '>';
                inp.value = teile.join(',').replace(/^\s+/, '') + ', ';
                box.classList.add('d-none');
                inp.focus();
              });
              box.appendChild(b);
            });
            box.classList.toggle('d-none', liste.length === 0);
          });
      }, 200);
    });
    inp.addEventListener('blur', function () { setTimeout(function () { box.classList.add('d-none'); }, 150); });
  });
})();
</script>
<?php endif; ?>

<?php require 'includes/layout_end.php'; ?>
