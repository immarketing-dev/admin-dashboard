<?php
/**
 * Dokumente und Vertraege zur elektronischen Unterschrift.
 *
 * Erstellen (aus Vorlage, im Editor oder als PDF), pruefen und sperren,
 * fuer die eigene Firma unterschreiben, an Kontakte senden, Status und
 * Protokoll verfolgen. Die Fachlogik steht in includes/documents.php;
 * hier stehen nur Formulare, Weiterleitungen und Darstellung.
 *
 * Rechte: Verwaltung und Mitarbeit sehen die Seite (users.php). Fuer die
 * Firma unterschreiben darf nur die Verwaltung.
 */
require_once 'config.php';
require_once __DIR__ . '/includes/logging.php';
require_once __DIR__ . '/includes/mail_log.php';
require_once 'includes/upload_helper.php';
require_once 'includes/auth.php';
require_once __DIR__ . '/includes/documents.php';

$dok_wer = trim((string) ($_SESSION['admin_name'] ?? '')) ?: t('Verwaltung');
$dok_user_id = log_user_id();
// Ohne Rolle in der Sitzung ist das der Demo-Modus - dort darf jeder
// alles sehen, geschrieben wird ohnehin nichts.
$dok_darf_signieren = aktuelle_rolle() === 'admin' || (aktuelle_rolle() === '' && demo_mode());

/** Leitet mit einer Meldung zurueck - zur Liste oder zum Dokument. */
function dok_zurueck(int $id, string $text = '', string $typ = 'success'): void
{
    if ($text !== '') {
        $_SESSION['dok_meldung'] = ['typ' => $typ, 'text' => $text];
    }
    header('Location: documents' . ($id > 0 ? '?id=' . $id : ''));
    exit();
}

// =====================================================================
// POST
// =====================================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    csrf_check();
    demo_guard();
    $aktion = (string) $_POST['action'];
    $id = (int) ($_POST['doc_id'] ?? 0);

    // ── Neues Dokument ───────────────────────────────────────────────
    if ($aktion === 'create') {
        $quelle = (string) ($_POST['quelle'] ?? 'tpl:blank');
        $body = '';
        $template_id = null;
        $art = (string) ($_POST['kind'] ?? 'other');
        $source = 'editor';
        $detail = '';

        if ($quelle === 'upload') {
            $source = 'upload';
            $detail = t('PDF-Upload');
        } elseif (strpos($quelle, 'own:') === 0) {
            $st = $pdo->prepare('SELECT * FROM document_templates WHERE id = ? AND deleted_at IS NULL');
            $st->execute([(int) substr($quelle, 4)]);
            if ($v = $st->fetch(PDO::FETCH_ASSOC)) {
                $body = (string) $v['body'];
                $template_id = (int) $v['id'];
                $detail = t('Vorlage: %s', $v['name']);
            }
        } else {
            $vorlagen = dok_vorlagen_eingebaut();
            $schluessel = substr($quelle, 4);
            $v = $vorlagen[$schluessel] ?? $vorlagen['blank'];
            $opts = array_values(array_intersect(array_keys($v['optionen']), (array) ($_POST['opts'] ?? [])));
            $body = doc_vorlage_optionen_anwenden($v['text'], $opts);
            $detail = t('Vorlage: %s', $v['name']);
        }

        try {
            $neu = dok_anlegen($pdo, [
                'title' => (string) ($_POST['title'] ?? ''), 'kind' => $art, 'source' => $source, 'body' => $body,
                'template_id' => $template_id, 'task_id' => ((int) ($_POST['task_id'] ?? 0)) ?: null,
                'language' => (string) ($_POST['language'] ?? 'de'), 'message' => (string) ($_POST['message'] ?? ''),
                'expires_at' => (string) ($_POST['expires_at'] ?? ''), 'admin_signature_required' => !empty($_POST['admin_sign']),
                'created_by' => $dok_user_id, 'actor' => $dok_wer, 'detail' => $detail,
                'contact_ids' => array_map('intval', (array) ($_POST['contact_ids'] ?? [])),
            ]);
        } catch (InvalidArgumentException $e) {
            dok_zurueck(0, t('Bitte einen Titel angeben.'), 'danger');
        }
        log_event($pdo, 'DOCUMENT_CREATED', "Dokument #$neu angelegt.");

        if ($source === 'upload' && !empty($_FILES['pdf']['tmp_name']) && ($_FILES['pdf']['error'] ?? 1) === UPLOAD_ERR_OK) {
            $fehler = dok_upload_speichern($pdo, $neu, (string) $_FILES['pdf']['tmp_name'], (string) $_FILES['pdf']['name'], $dok_wer);
            if ($fehler !== null) dok_zurueck($neu, $fehler, 'danger');
        }
        dok_zurueck($neu, t('Dokument angelegt.'));
    }

    // ── Eigene Vorlage loeschen ──────────────────────────────────────
    if ($aktion === 'delete_template') {
        dok_vorlage_loeschen($pdo, (int) ($_POST['template_id'] ?? 0));
        dok_zurueck(0, t('Vorlage gelöscht.'));
    }

    $doc = dok_laden($pdo, $id);
    if ($doc === null) {
        dok_zurueck(0, t('Dokument nicht gefunden.'), 'danger');
    }

    switch ($aktion) {
        case 'save':
            dok_bearbeiten($pdo, $id, [
                'title' => (string) ($_POST['title'] ?? ''), 'kind' => (string) ($_POST['kind'] ?? ''),
                'body' => isset($_POST['body']) ? str_replace("\r\n", "\n", (string) $_POST['body']) : null,
                'message' => (string) ($_POST['message'] ?? ''), 'expires_at' => (string) ($_POST['expires_at'] ?? ''),
                'language' => (string) ($_POST['language'] ?? ''), 'task_id' => ((int) ($_POST['task_id'] ?? 0)) ?: null,
                'admin_signature_required' => !empty($_POST['admin_sign']),
            ], $dok_wer);
            dok_zurueck($id, t('Gespeichert.'));

        case 'fill_placeholders':
            $n = dok_platzhalter_fuellen($pdo, $id, (array) ($_POST['ph'] ?? []), $dok_wer);
            dok_zurueck($id, t('%d Platzhalter eingesetzt.', $n));

        case 'add_signer':
            $ok = dok_unterzeichner_hinzufuegen($pdo, $id, (int) ($_POST['contact_id'] ?? 0), $dok_wer,
                                                ($_POST['role'] ?? '') === 'cc' ? 'cc' : 'signer');
            dok_zurueck($id, $ok ? t('Empfänger hinzugefügt.') : t('Empfänger konnte nicht hinzugefügt werden.'), $ok ? 'success' : 'danger');

        case 'remove_signer':
            dok_unterzeichner_entfernen($pdo, $id, (int) ($_POST['signer_id'] ?? 0), $dok_wer);
            dok_zurueck($id, t('Empfänger entfernt.'));

        case 'upload_pdf':
            if (empty($_FILES['pdf']['tmp_name']) || ($_FILES['pdf']['error'] ?? 1) !== UPLOAD_ERR_OK) {
                dok_zurueck($id, t('Bitte eine PDF-Datei auswählen.'), 'danger');
            }
            $fehler = dok_upload_speichern($pdo, $id, (string) $_FILES['pdf']['tmp_name'], (string) $_FILES['pdf']['name'], $dok_wer);
            dok_zurueck($id, $fehler ?? t('PDF gespeichert.'), $fehler === null ? 'success' : 'danger');

        case 'lock':
            $erg = dok_sperren($pdo, $id, $dok_wer);
            if ($erg['ok']) log_event($pdo, 'DOCUMENT_LOCKED', "Dokument {$doc['doc_number']} gesperrt.");
            dok_zurueck($id, $erg['ok'] ? t('Dokument gesperrt. Der Inhalt ist jetzt unveränderlich.') : $erg['fehler'], $erg['ok'] ? 'success' : 'danger');

        case 'unlock':
            $ok = dok_entsperren($pdo, $id, $dok_wer);
            dok_zurueck($id, $ok ? t('Dokument wieder als Entwurf geöffnet.') : t('Entsperren ist nicht mehr möglich.'), $ok ? 'success' : 'danger');

        case 'admin_sign':
            if (!$dok_darf_signieren) {
                dok_zurueck($id, t('Für die Firma unterschreiben darf nur die Verwaltung.'), 'danger');
            }
            $st = $pdo->prepare("SELECT id FROM document_signers WHERE document_id = ? AND party = 'admin'");
            $st->execute([$id]);
            $sid = (int) $st->fetchColumn();
            $erg = dok_unterschreiben($pdo, $sid, [
                'typed_name' => (string) ($_POST['typed_name'] ?? ''), 'signatur' => (string) ($_POST['signatur'] ?? ''),
                'zustimmung' => !empty($_POST['zustimmung']), 'doc_sha256' => (string) ($_POST['doc_sha256'] ?? ''),
                'consent_text' => dok_zustimmungstext($doc), 'ip' => log_client_ip(),
                'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? null, 'user_id' => $dok_user_id, 'actor' => $dok_wer,
            ]);
            if ($erg['ok']) log_event($pdo, 'DOCUMENT_SIGNED', "Dokument {$doc['doc_number']} für die Firma unterschrieben.");
            dok_zurueck($id, $erg['ok'] ? t('Unterschrift gespeichert.') : $erg['fehler'], $erg['ok'] ? 'success' : 'danger');

        case 'send':
            $erg = dok_senden($pdo, $id, $dok_wer);
            if (!$erg['ok']) dok_zurueck($id, $erg['fehler'], 'danger');
            log_event($pdo, 'DOCUMENT_SENT', "Dokument {$doc['doc_number']} zur Unterschrift gesendet.");
            $text = !empty($erg['abgeschlossen'])
                ? t('Gesendet und abgeschlossen: alle Unterschriften liegen vor. Das fertige PDF ging an alle Empfänger.')
                : t('Zur Unterschrift freigegeben. %d E-Mail(s) verschickt.', $erg['gesendet']);
            if ($erg['ohne_mail']) {
                $text .= ' ' . t('Ohne E-Mail (abbestellt, keine Adresse oder Versand aus): %s – bitte den Portallink selbst schicken.', implode(', ', $erg['ohne_mail']));
            }
            dok_zurueck($id, $text, $erg['ohne_mail'] ? 'warning' : 'success');

        case 'new_version':
            $neu = dok_neue_version($pdo, $id, $dok_wer, $dok_user_id);
            dok_zurueck((int) $neu ?: $id, $neu ? t('Neue Version als Entwurf angelegt.') : t('Keine neue Version möglich.'), $neu ? 'success' : 'danger');

        case 'delete':
            $ok = dok_loeschen($pdo, $id, $dok_wer);
            if ($ok) log_event($pdo, 'DOCUMENT_DELETED', "Dokument {$doc['doc_number']} gelöscht.");
            dok_zurueck($ok ? 0 : $id, $ok ? t('Dokument gelöscht.') : t('Dieses Dokument lässt sich nicht löschen.'), $ok ? 'success' : 'danger');

        case 'save_template':
            if ($doc['source'] !== 'editor' || trim((string) $doc['body']) === '') {
                dok_zurueck($id, t('Nur Editor-Dokumente lassen sich als Vorlage speichern.'), 'danger');
            }
            $name = trim((string) ($_POST['template_name'] ?? '')) ?: (string) $doc['title'];
            dok_vorlage_speichern($pdo, $name, (string) $doc['kind'], (string) $doc['body'], $dok_user_id);
            dok_zurueck($id, t('Als Vorlage gespeichert.'));
    }
    dok_zurueck($id);
}

// =====================================================================
// DATEN
// =====================================================================
$meldung = $_SESSION['dok_meldung'] ?? null;
unset($_SESSION['dok_meldung']);

$detail_id = (int) ($_GET['id'] ?? 0);
$doc = $detail_id > 0 ? dok_laden($pdo, $detail_id) : null;

$kontakte = $pdo->query("SELECT id, name, company, email, portal_token FROM contacts WHERE deleted_at IS NULL ORDER BY name")->fetchAll(PDO::FETCH_ASSOC);
$projekte = $pdo->query("SELECT id, title FROM tasks WHERE deleted_at IS NULL AND status <> 'Erledigt' ORDER BY title")->fetchAll(PDO::FETCH_ASSOC);
$vorlagen = dok_vorlagen_eingebaut();
$eigene = dok_eigene_vorlagen($pdo);
$arten = dok_arten();

if ($doc !== null) {
    $signers = dok_unterzeichner($pdo, (int) $doc['id']);
    $events = dok_ereignisse($pdo, (int) $doc['id']);
    $kette = dok_kette_pruefen($pdo, (int) $doc['id']);
    $admin_signer = null;
    foreach ($signers as $s) if ($s['party'] === 'admin') $admin_signer = $s;
    $offen = dok_offene_platzhalter($pdo, $doc);
    $vorschau = $doc['source'] === 'editor' ? doc_markup_html(dok_vorschau_markup($pdo, $doc)) : '';
    // Noch offene Platzhalter in der Vorschau hervorheben. Das HTML ist
    // bereits maskiert; das Muster trifft nur Buchstaben, Ziffern und _.
    $vorschau = preg_replace('/\{\{([a-z][a-z0-9_]*)\}\}/', '<mark>{{$1}}</mark>', $vorschau);
    $beschriftung = dok_platzhalter_beschriftungen();
    $im_dokument = array_filter(array_map(static fn($s) => $s['contact_id'] !== null ? (int) $s['contact_id'] : null, $signers));
    $pdf_da = !empty($doc['base_path']) && is_file(__DIR__ . '/' . $doc['base_path']);
    $titel_seite = $doc['doc_number'];
} else {
    $filter = (string) ($_GET['status'] ?? 'all');
    $sql = "SELECT d.*
              FROM documents d
             WHERE d.deleted_at IS NULL AND (? = 'all' OR d.status = ?)
             ORDER BY d.created_at DESC, d.id DESC";
    $st = $pdo->prepare($sql);
    $st->execute([$filter, $filter]);
    $liste = $st->fetchAll(PDO::FETCH_ASSOC);
    $parteien = dok_parteien($pdo, array_column($liste, 'id'));
    $zahlen = $pdo->query("SELECT status, COUNT(*) AS n FROM documents WHERE deleted_at IS NULL GROUP BY status")->fetchAll(PDO::FETCH_KEY_PAIR);
    $titel_seite = t('Dokumente & Verträge');
}

$page_title   = $titel_seite;
$page_heading = 'Dokumente & Verträge';
$current_page = basename($_SERVER['SCRIPT_NAME']);
$extra_head   = '<link rel="stylesheet" href="' . asset('assets/css/signature.css') . '">'
              . '<script src="' . asset('assets/js/signature_pad.js') . '" defer></script>';
$header_actions = '
    <button class="btn btn-primary btn-sm fw-bold px-3" data-bs-toggle="modal" data-bs-target="#newDocModal">
      <i class="bi bi-plus-lg me-1"></i> ' . te('Neues Dokument') . '
    </button>';

require 'includes/head.php';
require 'includes/layout_start.php';
?>

<?php if ($meldung): ?>
  <div class="alert alert-<?= htmlspecialchars($meldung['typ']) ?> alert-dismissible fade show" role="alert">
    <?= htmlspecialchars($meldung['text']) ?>
    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="<?= te('Schließen') ?>"></button>
  </div>
<?php endif; ?>

<?php if ($detail_id > 0 && $doc === null): ?>
  <div class="alert alert-warning"><?= te('Dokument nicht gefunden.') ?> <a href="documents"><?= te('Zur Übersicht') ?></a></div>

<?php elseif ($doc === null): ?>
  <!-- ═════════════ LISTE ═════════════ -->
  <div class="filter-bar">
    <?php foreach (['all' => t('Alle'), 'draft' => dok_status_label('draft'), 'locked' => dok_status_label('locked'),
                    'sent' => dok_status_label('sent'), 'completed' => dok_status_label('completed'),
                    'declined' => dok_status_label('declined')] as $_k => $_l): ?>
      <a href="documents?status=<?= htmlspecialchars($_k) ?>" class="btn btn-sm <?= $filter === $_k ? 'btn-primary' : 'btn-outline-secondary' ?>">
        <?= htmlspecialchars($_l) ?>
        <?php if ($_k !== 'all' && !empty($zahlen[$_k])): ?><span class="badge bg-light text-dark ms-1"><?= (int) $zahlen[$_k] ?></span><?php endif; ?>
      </a>
    <?php endforeach; ?>
  </div>

  <div class="bg-surface rounded-3 shadow-sm border mb-4">
    <?php if (empty($liste)): ?>
      <div class="text-center py-5 text-muted">
        <i class="bi bi-pen" style="font-size:3rem;"></i>
        <h5 class="mt-3 fw-bold"><?= $filter === 'all' ? te('Noch keine Dokumente vorhanden.') : te('Keine Dokumente mit diesem Status.') ?></h5>
        <p class="small<?= $filter === 'all' ? '' : ' d-none' ?>"><?= te('Legen Sie eine NDA, einen Vertrag oder eine AVV an und lassen Sie sie im Kundenportal unterschreiben.') ?></p>
        <?php if ($filter === 'all'): ?>
          <button class="btn btn-primary btn-sm fw-bold px-3" data-bs-toggle="modal" data-bs-target="#newDocModal"><i class="bi bi-plus-lg me-1"></i><?= te('Neues Dokument') ?></button>
        <?php else: ?>
          <a href="documents" class="btn btn-outline-secondary btn-sm"><?= te('Alle Dokumente') ?></a>
        <?php endif; ?>
      </div>
    <?php else: ?>
    <div class="table-responsive">
      <table class="table table-hover align-middle mb-0 dok-tabelle">
        <thead class="bg-subtle small text-muted fw-bold">
          <tr>
            <th class="py-3 ps-3"><?= te('Dokument') ?></th>
            <th class="py-3"><?= te('Parteien') ?></th>
            <th class="py-3"><?= te('Stand') ?></th>
            <th class="py-3 pe-3 text-end"><?= te('Angelegt') ?></th>
          </tr>
        </thead>
        <tbody>
        <?php foreach ($liste as $d):
            $_p = $parteien[(int) $d['id']] ?? [];
            [$_ni, $_nt] = dok_naechster_schritt($d, $_p); ?>
          <tr style="cursor:pointer;" onclick="location.href='documents?id=<?= (int) $d['id'] ?>'">
            <td class="ps-3 py-3" style="min-width:240px;">
              <div class="d-flex align-items-center gap-3">
                <span class="dok-art dok-art-sm" title="<?= htmlspecialchars($arten[$d['kind']] ?? $d['kind']) ?>"><i class="bi <?= dok_art_icon($d['kind']) ?>" aria-hidden="true"></i></span>
                <div style="min-width:0;">
                  <a href="documents?id=<?= (int) $d['id'] ?>" class="fw-bold text-decoration-none" style="color:var(--text-strong);overflow-wrap:anywhere;"><?= htmlspecialchars($d['title']) ?></a>
                  <div class="text-muted small"><?= htmlspecialchars($d['doc_number']) ?>, <?= htmlspecialchars($arten[$d['kind']] ?? $d['kind']) ?><?= $d['source'] === 'upload' ? ', PDF' : '' ?></div>
                </div>
              </div>
            </td>
            <td style="min-width:220px;"><?= $_p ? dok_parteien_html($_p, null, true) : '<span class="text-muted small">' . te('Noch keine Empfänger.') . '</span>' ?></td>
            <td style="min-width:190px;">
              <span class="badge <?= htmlspecialchars(dok_status_klasse($d['status'])) ?>"><?= htmlspecialchars(dok_status_label($d['status'])) ?></span>
              <div class="small text-muted mt-1"><i class="bi <?= $_ni ?> me-1" aria-hidden="true"></i><?= htmlspecialchars($_nt) ?></div>
            </td>
            <td class="small text-muted text-nowrap text-end pe-3"><?= date('d.m.Y', strtotime($d['created_at'])) ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php endif; ?>
  </div>

  <?php if ($eigene): ?>
  <div class="bg-surface rounded-3 shadow-sm border p-3">
    <h6 class="fw-bold mb-2"><i class="bi bi-files me-1"></i><?= te('Eigene Vorlagen') ?></h6>
    <ul class="list-unstyled mb-0">
      <?php foreach ($eigene as $v): ?>
        <li class="d-flex justify-content-between align-items-center py-1 border-bottom">
          <span><?= htmlspecialchars($v['name']) ?> <span class="text-muted small">· <?= htmlspecialchars($arten[$v['kind']] ?? $v['kind']) ?></span></span>
          <form method="POST" class="m-0" onsubmit="return confirm(<?= htmlspecialchars(tjs('Vorlage löschen?'), ENT_QUOTES) ?>)">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="delete_template">
            <input type="hidden" name="template_id" value="<?= (int) $v['id'] ?>">
            <button class="btn btn-sm btn-outline-danger" title="<?= te('Löschen') ?>"><i class="bi bi-trash3"></i></button>
          </form>
        </li>
      <?php endforeach; ?>
    </ul>
  </div>
  <?php endif; ?>

<?php else: ?>
  <!-- ═════════════ DETAIL ═════════════ -->
  <?php $st_doc = $doc['status']; $ist_entwurf = $st_doc === 'draft'; ?>
  <div class="mb-3"><a href="documents" class="small text-decoration-none"><i class="bi bi-arrow-left me-1"></i><?= te('Alle Dokumente') ?></a></div>

  <div class="bg-surface rounded-3 shadow-sm border p-3 p-md-4 mb-4">
    <div class="d-flex flex-wrap justify-content-between gap-3 align-items-start">
      <div class="d-flex gap-3 align-items-start" style="min-width:0;">
        <span class="dok-art" title="<?= htmlspecialchars($arten[$doc['kind']] ?? $doc['kind']) ?>"><i class="bi <?= dok_art_icon($doc['kind']) ?>" aria-hidden="true"></i></span>
        <div style="min-width:0;">
          <h3 class="fw-bold mb-1" style="overflow-wrap:anywhere;font-size:1.45rem;"><?= htmlspecialchars($doc['title']) ?></h3>
          <div class="text-muted small">
            <?= htmlspecialchars($doc['doc_number']) ?>, <?= htmlspecialchars($arten[$doc['kind']] ?? $doc['kind']) ?><?= $doc['source'] === 'upload' ? ', ' . te('PDF-Upload') : '' ?>
            <span class="badge <?= htmlspecialchars(dok_status_klasse($st_doc)) ?> ms-1"><?= htmlspecialchars(dok_status_label($st_doc)) ?></span>
            <?php if (!empty($doc['parent_id'])): ?>
              <a class="ms-2" href="documents?id=<?= (int) $doc['parent_id'] ?>"><i class="bi bi-arrow-return-left me-1" aria-hidden="true"></i><?= te('Vorgängerversion') ?></a>
            <?php endif; ?>
          </div>
          <?php if (!empty($doc['base_sha256'])): ?>
            <div class="sig-hash mt-2" title="<?= te('SHA-256 des Dokuments') ?>">SHA-256: <?= htmlspecialchars($doc['base_sha256']) ?></div>
          <?php endif; ?>
        </div>
      </div>
      <div class="d-flex flex-wrap gap-2">
        <?php if ($pdf_da): ?>
          <a class="btn btn-sm btn-outline-secondary" href="file?type=document&amp;id=<?= (int) $doc['id'] ?>" target="_blank" rel="noopener"><i class="bi bi-file-earmark-pdf me-1"></i><?= te('PDF') ?></a>
        <?php endif; ?>
        <?php if ($st_doc === 'completed'): ?>
          <a class="btn btn-sm btn-success" href="file?type=document_final&amp;id=<?= (int) $doc['id'] ?>" target="_blank" rel="noopener">
            <i class="bi bi-patch-check me-1"></i><?= $doc['source'] === 'upload' ? te('Signaturprotokoll') : te('Unterschriebenes PDF') ?>
          </a>
        <?php endif; ?>
        <?php if ($ist_entwurf): ?>
          <form method="POST" class="m-0"><?= csrf_field() ?>
            <input type="hidden" name="action" value="lock"><input type="hidden" name="doc_id" value="<?= (int) $doc['id'] ?>">
            <button class="btn btn-sm btn-primary fw-bold" <?= $offen ? 'disabled' : '' ?> title="<?= te('PDF erzeugen, SHA-256 berechnen und den Inhalt einfrieren') ?>"><i class="bi bi-lock me-1"></i><?= te('Prüfen & sperren') ?></button>
          </form>
        <?php endif; ?>
        <?php if ($st_doc === 'locked'): ?>
          <?php if ($admin_signer && $admin_signer['status'] !== 'signed' && $dok_darf_signieren): ?>
            <button class="btn btn-sm btn-primary fw-bold" data-bs-toggle="modal" data-bs-target="#signModal"><i class="bi bi-pen me-1"></i><?= te('Für die Firma unterschreiben') ?></button>
          <?php endif; ?>
          <form method="POST" class="m-0" onsubmit="return confirm(<?= htmlspecialchars(tjs('Jetzt an alle Empfänger zur Unterschrift senden?'), ENT_QUOTES) ?>)"><?= csrf_field() ?>
            <input type="hidden" name="action" value="send"><input type="hidden" name="doc_id" value="<?= (int) $doc['id'] ?>">
            <button class="btn btn-sm btn-success fw-bold" <?= ($admin_signer && $admin_signer['status'] !== 'signed') ? 'disabled' : '' ?>><i class="bi bi-send me-1"></i><?= te('Zur Unterschrift senden') ?></button>
          </form>
          <form method="POST" class="m-0"><?= csrf_field() ?>
            <input type="hidden" name="action" value="unlock"><input type="hidden" name="doc_id" value="<?= (int) $doc['id'] ?>">
            <button class="btn btn-sm btn-outline-secondary"><i class="bi bi-unlock me-1"></i><?= te('Entsperren') ?></button>
          </form>
        <?php endif; ?>
        <?php if (in_array($st_doc, ['sent', 'completed', 'declined', 'locked'], true)): ?>
          <form method="POST" class="m-0" onsubmit="return confirm(<?= htmlspecialchars(tjs('Eine Kopie als neuen Entwurf anlegen?'), ENT_QUOTES) ?>)"><?= csrf_field() ?>
            <input type="hidden" name="action" value="new_version"><input type="hidden" name="doc_id" value="<?= (int) $doc['id'] ?>">
            <button class="btn btn-sm btn-outline-secondary"><i class="bi bi-files me-1"></i><?= te('Neue Version') ?></button>
          </form>
        <?php endif; ?>
        <?php if (in_array($st_doc, ['draft', 'locked', 'declined'], true)): ?>
          <form method="POST" class="m-0" onsubmit="return confirm(<?= htmlspecialchars(tjs('Dokument löschen?'), ENT_QUOTES) ?>)"><?= csrf_field() ?>
            <input type="hidden" name="action" value="delete"><input type="hidden" name="doc_id" value="<?= (int) $doc['id'] ?>">
            <button class="btn btn-sm btn-outline-danger" title="<?= te('Löschen') ?>"><i class="bi bi-trash3"></i></button>
          </form>
        <?php endif; ?>
      </div>
    </div>
    <?php
      $_reihe = ['draft' => t('Entwurf'), 'locked' => t('Gesperrt'), 'sent' => t('Gesendet'), 'completed' => t('Abgeschlossen')];
      $_pos = array_search($st_doc === 'declined' ? 'completed' : $st_doc, array_keys($_reihe), true);
      if ($st_doc === 'declined') $_reihe['completed'] = t('Abgelehnt');
      [$_ni, $_nt] = dok_naechster_schritt($doc, $signers);
    ?>
    <ol class="dok-schritte mt-4" aria-label="<?= te('Ablauf') ?>">
      <?php $_i = 0; foreach ($_reihe as $_k => $_l):
        $_cls = $_i < $_pos || $st_doc === 'completed' ? 'is-done'
              : ($_i === $_pos ? ($st_doc === 'declined' ? 'is-failed' : 'is-current') : '');
        $_i++; ?>
        <li class="<?= $_cls ?>"<?= str_contains($_cls, 'current') ? ' aria-current="step"' : '' ?>><?= htmlspecialchars($_l) ?></li>
      <?php endforeach; ?>
    </ol>
    <?php if ($_nt !== '' && !in_array($st_doc, ['completed', 'declined'], true)): ?>
      <div class="dok-weiter mt-3"><i class="bi <?= $_ni ?>" aria-hidden="true"></i><span><strong><?= te('Nächster Schritt:') ?></strong> <?= htmlspecialchars($_nt) ?></span></div>
    <?php endif; ?>
    <?php if ($st_doc === 'locked' && $admin_signer && $admin_signer['status'] !== 'signed'): ?>
      <div class="alert alert-info small mt-3 mb-0">
        <i class="bi bi-info-circle me-1"></i>
        <?= $dok_darf_signieren
              ? te('Sie haben angegeben, vor dem Versand selbst zu unterschreiben. Erst danach lässt sich das Dokument senden.')
              : te('Vor dem Versand muss die Verwaltung für die Firma unterschreiben.') ?>
      </div>
    <?php endif; ?>
    <?php if (!empty($doc['message']) && !$ist_entwurf): ?>
      <div class="small text-muted mt-3"><strong><?= te('Nachricht an die Empfänger:') ?></strong> <?= nl2br(htmlspecialchars($doc['message'])) ?></div>
    <?php endif; ?>
  </div>

  <div class="row g-4">
    <div class="col-lg-8">

    <?php if ($ist_entwurf): ?>
      <!-- Angaben und Editor -->
      <form method="POST" class="bg-surface rounded-3 shadow-sm border p-3 p-md-4 mb-4" id="docForm">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="save">
        <input type="hidden" name="doc_id" value="<?= (int) $doc['id'] ?>">
        <div class="row g-3">
          <div class="col-md-8">
            <label class="form-label small fw-bold" for="d_title"><?= te('Titel') ?></label>
            <input type="text" class="form-control" id="d_title" name="title" value="<?= htmlspecialchars($doc['title']) ?>" required maxlength="255">
          </div>
          <div class="col-md-4">
            <label class="form-label small fw-bold" for="d_kind"><?= te('Art') ?></label>
            <select class="form-select" id="d_kind" name="kind">
              <?php foreach ($arten as $_k => $_l): ?><option value="<?= htmlspecialchars($_k) ?>" <?= $doc['kind'] === $_k ? 'selected' : '' ?>><?= htmlspecialchars($_l) ?></option><?php endforeach; ?>
            </select>
          </div>
          <div class="col-md-4">
            <label class="form-label small fw-bold" for="d_exp"><?= te('Unterschreiben bis') ?></label>
            <input type="date" class="form-control" id="d_exp" name="expires_at" value="<?= htmlspecialchars((string) $doc['expires_at']) ?>">
          </div>
          <div class="col-md-4">
            <label class="form-label small fw-bold" for="d_lang"><?= te('Sprache von Signatur- und Prüfseite') ?></label>
            <select class="form-select" id="d_lang" name="language">
              <?php foreach (SPRACHEN as $_s): ?><option value="<?= $_s ?>" <?= $doc['language'] === $_s ? 'selected' : '' ?>><?= htmlspecialchars(sprachname($_s)) ?></option><?php endforeach; ?>
            </select>
          </div>
          <div class="col-md-4">
            <label class="form-label small fw-bold" for="d_task"><?= te('Projekt (optional)') ?></label>
            <select class="form-select" id="d_task" name="task_id">
              <option value="0">—</option>
              <?php foreach ($projekte as $p): ?><option value="<?= (int) $p['id'] ?>" <?= (int) $doc['task_id'] === (int) $p['id'] ? 'selected' : '' ?>><?= htmlspecialchars($p['title']) ?></option><?php endforeach; ?>
            </select>
          </div>
          <div class="col-12">
            <label class="form-label small fw-bold" for="d_msg"><?= te('Nachricht an die Empfänger (optional)') ?></label>
            <textarea class="form-control" id="d_msg" name="message" rows="2"><?= htmlspecialchars((string) $doc['message']) ?></textarea>
          </div>
          <div class="col-12">
            <div class="form-check">
              <input class="form-check-input" type="checkbox" name="admin_sign" id="d_admin" value="1" <?= (int) $doc['admin_signature_required'] === 1 ? 'checked' : '' ?>>
              <label class="form-check-label" for="d_admin"><?= te('Wir unterschreiben vor dem Versand für die Firma') ?></label>
            </div>
          </div>

          <?php if ($doc['source'] === 'editor'): ?>
          <div class="col-12">
            <label class="form-label small fw-bold" for="d_body"><?= te('Text') ?></label>
            <div class="doc-toolbar btn-toolbar gap-1 mb-2" role="toolbar" aria-label="<?= te('Formatierung') ?>">
              <button type="button" class="btn btn-sm btn-outline-secondary" data-ins="## |" title="<?= te('Überschrift') ?>"><i class="bi bi-type-h2"></i></button>
              <button type="button" class="btn btn-sm btn-outline-secondary" data-wrap="**" title="<?= te('Fett') ?>"><i class="bi bi-type-bold"></i></button>
              <button type="button" class="btn btn-sm btn-outline-secondary" data-wrap="*" title="<?= te('Kursiv') ?>"><i class="bi bi-type-italic"></i></button>
              <button type="button" class="btn btn-sm btn-outline-secondary" data-ins="- |" title="<?= te('Aufzählung') ?>"><i class="bi bi-list-ul"></i></button>
              <button type="button" class="btn btn-sm btn-outline-secondary" data-ins="1. |" title="<?= te('Nummerierte Liste') ?>"><i class="bi bi-list-ol"></i></button>
              <button type="button" class="btn btn-sm btn-outline-secondary" data-ins="&#10;---&#10;|" title="<?= te('Seitenumbruch') ?>"><i class="bi bi-file-break"></i></button>
              <select class="form-select form-select-sm w-auto" id="phInsert" aria-label="<?= te('Platzhalter einfügen') ?>">
                <option value=""><?= te('Platzhalter einfügen …') ?></option>
                <?php foreach (DOK_AUTO_PLATZHALTER as $_p): ?><option value="<?= $_p ?>">{{<?= $_p ?>}}</option><?php endforeach; ?>
              </select>
            </div>
            <textarea class="form-control doc-editor" id="d_body" name="body" rows="22" spellcheck="true"><?= htmlspecialchars((string) $doc['body']) ?></textarea>
            <div class="form-text"><?= te('Format: # Überschrift, **fett**, *kursiv*, „- “ für Aufzählungen, „1. “ für Nummerierungen, --- für einen Seitenumbruch. {{kunde}}, {{firma}}, {{datum}} usw. werden beim Sperren automatisch gefüllt, alle übrigen Platzhalter fragen wir ab.') ?></div>
          </div>
          <?php endif; ?>
        </div>
        <div class="d-flex flex-wrap gap-2 mt-3">
          <button class="btn btn-primary fw-bold"><i class="bi bi-save me-1"></i><?= te('Speichern & Vorschau') ?></button>
        </div>
      </form>

      <?php if ($doc['source'] === 'upload'): ?>
      <form method="POST" enctype="multipart/form-data" class="bg-surface rounded-3 shadow-sm border p-3 p-md-4 mb-4">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="upload_pdf"><input type="hidden" name="doc_id" value="<?= (int) $doc['id'] ?>">
        <h6 class="fw-bold"><?= te('PDF-Datei') ?></h6>
        <?php if ($pdf_da): ?>
          <p class="small mb-2"><i class="bi bi-file-earmark-pdf me-1"></i><?= htmlspecialchars((string) $doc['original_name']) ?></p>
        <?php endif; ?>
        <p class="small text-muted"><?= te('Das PDF bleibt unverändert. Nach dem Abschluss entsteht ein separates Signaturprotokoll, das über den SHA-256-Hashwert fest mit dieser Datei verbunden ist.') ?></p>
        <div class="input-group">
          <input type="file" name="pdf" accept="application/pdf,.pdf" class="form-control" required>
          <button class="btn btn-outline-primary"><?= $pdf_da ? te('Ersetzen') : te('Hochladen') ?></button>
        </div>
      </form>
      <?php endif; ?>
    <?php endif; ?>

    <?php if ($doc['source'] === 'editor'): ?>
      <div class="bg-surface rounded-3 shadow-sm border p-3 p-md-4 mb-4">
        <h6 class="fw-bold mb-3"><i class="bi <?= $ist_entwurf ? 'bi-eye' : 'bi-lock' ?> me-1"></i><?= $ist_entwurf ? te('Vorschau') : te('Inhalt (gesperrt)') ?></h6>
        <div class="dok-blatt-scroll">
          <div class="dok-blatt">
            <div class="dok-blatt-kopf"><span><?= htmlspecialchars($doc['doc_number']) ?></span><span><?= htmlspecialchars(setting('company_name', defined('COMPANY_NAME') ? COMPANY_NAME : '')) ?></span></div>
            <div class="doc-content"><?= $vorschau ?></div>
            <div class="mt-4 pt-3"><?= dok_parteien_html($signers) ?></div>
          </div>
        </div>
      </div>
    <?php elseif (!$ist_entwurf && $pdf_da): ?>
      <div class="bg-surface rounded-3 shadow-sm border p-3 p-md-4 mb-4">
        <h6 class="fw-bold"><?= te('Hochgeladenes PDF') ?></h6>
        <p class="small mb-0"><a href="file?type=document&amp;id=<?= (int) $doc['id'] ?>" target="_blank" rel="noopener"><i class="bi bi-file-earmark-pdf me-1"></i><?= htmlspecialchars((string) $doc['original_name']) ?></a></p>
      </div>
    <?php endif; ?>

    <!-- Protokoll -->
    <div class="bg-surface rounded-3 shadow-sm border p-3 p-md-4 mb-4">
      <div class="d-flex justify-content-between flex-wrap gap-2 mb-3">
        <h6 class="fw-bold mb-0"><i class="bi bi-clock-history me-1"></i><?= te('Protokoll') ?></h6>
        <?php if ($kette['ok']): ?>
          <span class="badge bg-success"><i class="bi bi-shield-check me-1"></i><?= te('Protokoll intakt') ?> (<?= (int) $kette['anzahl'] ?>)</span>
        <?php else: ?>
          <span class="badge bg-danger"><i class="bi bi-shield-exclamation me-1"></i><?= te('Protokoll beschädigt ab Eintrag #%d', (int) $kette['fehler_bei']) ?></span>
        <?php endif; ?>
      </div>
      <?php $_zi = ['created' => ['bi-plus-lg', 't-primary'], 'edited' => ['bi-pencil', ''], 'locked' => ['bi-lock', 't-info'],
                    'unlocked' => ['bi-unlock', ''], 'sent' => ['bi-send', 't-primary'], 'viewed' => ['bi-eye', 't-info'],
                    'signed' => ['bi-pen', 't-success'], 'declined' => ['bi-x-lg', 't-danger'], 'completed' => ['bi-patch-check', 't-success'],
                    'mail' => ['bi-envelope', ''], 'deleted' => ['bi-trash3', 't-danger'], 'signer_added' => ['bi-person-plus', ''],
                    'signer_removed' => ['bi-person-dash', '']]; ?>
      <ul class="dok-zeit">
        <?php foreach (array_reverse($events) as $e): [$_ic, $_ton] = $_zi[$e['event']] ?? ['bi-dot', '']; ?>
          <li>
            <span class="dok-zeit-icon <?= $_ton ?>"><i class="bi <?= $_ic ?>" aria-hidden="true"></i></span>
            <div class="d-flex justify-content-between flex-wrap gap-2">
              <span><strong><?= htmlspecialchars(dok_ereignis_label($e['event'])) ?></strong><?php if ($e['actor'] !== ''): ?> <span class="text-muted"><?= te('von %s', $e['actor']) ?></span><?php endif; ?></span>
              <span class="dok-zeit-meta text-nowrap"><?= date('d.m.Y H:i:s', strtotime($e['created_at'])) ?><?= !empty($e['ip']) ? ', ' . htmlspecialchars($e['ip']) : '' ?></span>
            </div>
            <?php if (trim((string) $e['detail']) !== ''): ?><div class="dok-zeit-meta" style="overflow-wrap:anywhere;"><?= htmlspecialchars($e['detail']) ?></div><?php endif; ?>
          </li>
        <?php endforeach; ?>
      </ul>
    </div>
    </div>

    <div class="col-lg-4">
      <?php if ($ist_entwurf && $offen): ?>
      <!-- Offene Platzhalter -->
      <form method="POST" class="bg-surface rounded-3 shadow-sm border p-3 mb-4">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="fill_placeholders"><input type="hidden" name="doc_id" value="<?= (int) $doc['id'] ?>">
        <h6 class="fw-bold"><i class="bi bi-input-cursor-text me-1"></i><?= te('Platzhalter ausfüllen') ?></h6>
        <p class="small text-muted"><?= te('Erst wenn alle Platzhalter gefüllt sind, lässt sich das Dokument sperren.') ?></p>
        <?php foreach ($offen as $_p): ?>
          <?php if (in_array($_p, DOK_AUTO_PLATZHALTER, true)) continue; ?>
          <label class="form-label small fw-bold mb-1" for="ph_<?= htmlspecialchars($_p) ?>"><?= htmlspecialchars($beschriftung[$_p] ?? $_p) ?></label>
          <textarea class="form-control form-control-sm mb-2" rows="1" id="ph_<?= htmlspecialchars($_p) ?>" name="ph[<?= htmlspecialchars($_p) ?>]" placeholder="{{<?= htmlspecialchars($_p) ?>}}"></textarea>
        <?php endforeach; ?>
        <button class="btn btn-sm btn-primary fw-bold"><?= te('Einsetzen') ?></button>
      </form>
      <?php endif; ?>

      <!-- Parteien -->
      <div class="bg-surface rounded-3 shadow-sm border p-3 mb-4">
        <h6 class="fw-bold mb-3"><i class="bi bi-people me-1"></i><?= te('Parteien') ?></h6>
        <?php if (!$signers): ?><p class="small text-muted mb-2"><?= te('Noch keine Empfänger.') ?></p><?php endif; ?>
        <?php foreach ($signers as $s): ?>
          <div class="dok-signer">
            <div class="d-flex justify-content-between gap-2">
              <div class="d-flex gap-2" style="min-width:0;">
                <span class="dok-signer-avatar" aria-hidden="true"><?php if ($s['party'] === 'admin'): ?><i class="bi bi-building"></i><?php else: ?><?= htmlspecialchars(mb_strtoupper(mb_substr((string) $s['name'], 0, 1))) ?><?php endif; ?></span>
                <div style="min-width:0;">
                <div class="fw-bold small" style="overflow-wrap:anywhere;">
                  <?= htmlspecialchars($s['party'] === 'admin' ? ($s['typed_name'] ?: $s['name']) : $s['name']) ?>
                </div>
                <div class="text-muted small" style="overflow-wrap:anywhere;"><?= $s['party'] === 'admin' ? te('Für die eigene Firma') : htmlspecialchars((string) $s['email']) ?></div>
                </div>
              </div>
              <?php if ($s['role'] === 'cc'): ?>
                <span class="badge bg-secondary-subtle text-secondary-emphasis align-self-start"><?= te('Zur Kenntnis') ?><?= $s['status'] === 'viewed' ? ' · ' . te('Angesehen') : '' ?></span>
              <?php else: ?>
              <span class="badge <?= htmlspecialchars(dok_status_klasse($s['status'])) ?> align-self-start"><?= htmlspecialchars(dok_unterzeichner_status_label($s['status'])) ?></span>
              <?php endif; ?>
            </div>
            <?php
              $_k = null;
              foreach ($kontakte as $_kk) if ((int) $_kk['id'] === (int) $s['contact_id']) $_k = $_kk;
            ?>
            <?php if ($s['party'] === 'contact' && $_k !== null && empty($_k['portal_token']) && in_array($st_doc, ['draft', 'locked'], true)): ?>
              <div class="small text-danger mt-1"><i class="bi bi-exclamation-triangle me-1"></i><?= te('Kein Portalzugang – bitte unter Kontakte einrichten.') ?></div>
            <?php endif; ?>
            <div class="small text-muted mt-1">
              <?php if ($s['viewed_at']): ?><div><?= te('Angesehen:') ?> <?= date('d.m.Y H:i', strtotime($s['viewed_at'])) ?></div><?php endif; ?>
              <?php if ($s['signed_at']): ?><div><?= te('Unterschrieben:') ?> <?= date('d.m.Y H:i:s', strtotime($s['signed_at'])) ?><?= $s['ip'] ? ' · ' . htmlspecialchars($s['ip']) : '' ?></div><?php endif; ?>
              <?php if ($s['status'] === 'declined'): ?><div class="text-danger"><?= te('Grund:') ?> <?= htmlspecialchars((string) $s['decline_reason']) ?: '—' ?></div><?php endif; ?>
            </div>
            <?php if ($s['status'] === 'signed' && $s['signature_path']): ?>
              <div class="dok-signer-sig"><img src="file?type=document_sig&amp;id=<?= (int) $s['id'] ?>" alt="<?= te('Unterschrift') ?>"></div>
            <?php endif; ?>
            <?php if ($ist_entwurf && $s['party'] === 'contact'): ?>
              <form method="POST" class="mt-1"><?= csrf_field() ?>
                <input type="hidden" name="action" value="remove_signer"><input type="hidden" name="doc_id" value="<?= (int) $doc['id'] ?>">
                <input type="hidden" name="signer_id" value="<?= (int) $s['id'] ?>">
                <button class="btn btn-link btn-sm text-danger p-0"><?= te('Entfernen') ?></button>
              </form>
            <?php endif; ?>
          </div>
        <?php endforeach; ?>

        <?php if ($ist_entwurf): ?>
          <form method="POST" class="mt-2"><?= csrf_field() ?>
            <input type="hidden" name="action" value="add_signer"><input type="hidden" name="doc_id" value="<?= (int) $doc['id'] ?>">
            <label class="form-label small fw-bold" for="add_c"><?= te('Empfänger hinzufügen') ?></label>
            <div class="input-group input-group-sm">
              <select class="form-select" name="contact_id" id="add_c" required>
                <option value=""><?= te('Kontakt wählen …') ?></option>
                <?php foreach ($kontakte as $k): if (in_array((int) $k['id'], $im_dokument, true)) continue; ?>
                  <option value="<?= (int) $k['id'] ?>"><?= htmlspecialchars($k['name'] . ($k['company'] ? ' (' . $k['company'] . ')' : '')) ?></option>
                <?php endforeach; ?>
              </select>
              <button class="btn btn-outline-primary" aria-label="<?= te('Empfänger hinzufügen') ?>"><i class="bi bi-plus-lg"></i></button>
            </div>
            <div class="d-flex gap-3 mt-2 small" role="radiogroup" aria-label="<?= te('Rolle des Empfängers') ?>">
              <div class="form-check m-0">
                <input class="form-check-input" type="radio" name="role" id="add_r_s" value="signer" checked>
                <label class="form-check-label" for="add_r_s"><?= te('Unterschreibt') ?></label>
              </div>
              <div class="form-check m-0">
                <input class="form-check-input" type="radio" name="role" id="add_r_c" value="cc">
                <label class="form-check-label" for="add_r_c"><?= te('Nur zur Kenntnis') ?></label>
              </div>
            </div>
            <div class="form-text"><?= te('Mehrere Empfänger unterschreiben in beliebiger Reihenfolge. „Nur zur Kenntnis“ sieht und lädt das Dokument im Portal, ohne zu unterschreiben.') ?></div>
          </form>
        <?php endif; ?>
      </div>

      <?php if ($ist_entwurf && $doc['source'] === 'editor'): ?>
      <form method="POST" class="bg-surface rounded-3 shadow-sm border p-3 mb-4"><?= csrf_field() ?>
        <input type="hidden" name="action" value="save_template"><input type="hidden" name="doc_id" value="<?= (int) $doc['id'] ?>">
        <label class="form-label small fw-bold" for="tpl_name"><?= te('Als eigene Vorlage speichern') ?></label>
        <div class="input-group input-group-sm">
          <input type="text" class="form-control" id="tpl_name" name="template_name" placeholder="<?= htmlspecialchars($doc['title']) ?>" maxlength="255">
          <button class="btn btn-outline-secondary"><i class="bi bi-files"></i></button>
        </div>
      </form>
      <?php endif; ?>

      <div class="small text-muted px-1">
        <i class="bi bi-info-circle me-1"></i><?= te('Einfache elektronische Signatur (eIDAS Art. 3 Nr. 10). Ausreichend für formfreie Verträge, NDAs und die AVV (Textform). Nicht ausreichend, wo das Gesetz die Schriftform verlangt – etwa für Befristungen im Arbeitsvertrag, Kündigungen von Arbeitsverhältnissen oder Bürgschaften von Nichtkaufleuten.') ?>
      </div>
    </div>
  </div>

  <?php if ($st_doc === 'locked' && $admin_signer && $admin_signer['status'] !== 'signed' && $dok_darf_signieren): ?>
  <!-- Unterschrift fuer die Firma -->
  <div class="modal fade sig-modal" id="signModal" tabindex="-1" aria-labelledby="signModalTitle" aria-hidden="true">
    <div class="modal-dialog modal-fullscreen-sm-down modal-dialog-scrollable">
      <form method="POST" class="modal-content" data-sig-form>
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="admin_sign">
        <input type="hidden" name="doc_id" value="<?= (int) $doc['id'] ?>">
        <input type="hidden" name="doc_sha256" value="<?= htmlspecialchars((string) $doc['base_sha256']) ?>">
        <input type="hidden" name="signatur" value="" data-sig-output>
        <div class="modal-header">
          <h5 class="modal-title fw-bold" id="signModalTitle"><?= te('Für die Firma unterschreiben') ?></h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?= te('Schließen') ?>"></button>
        </div>
        <div class="modal-body">
          <p class="small mb-1"><?= htmlspecialchars($doc['doc_number'] . ' · ' . $doc['title']) ?></p>
          <div class="sig-hash mb-3">SHA-256: <?= htmlspecialchars((string) $doc['base_sha256']) ?></div>
          <label class="form-label fw-bold" for="a_name"><?= te('Ihr vollständiger Name') ?></label>
          <input type="text" class="form-control mb-3" id="a_name" name="typed_name" value="<?= htmlspecialchars($dok_wer) ?>" autocomplete="name" data-sig-required data-sig-min="2" maxlength="255">
          <div class="d-flex justify-content-between align-items-center mb-1">
            <span class="form-label fw-bold mb-0"><?= te('Unterschrift') ?></span>
            <button type="button" class="btn btn-outline-secondary sig-btn btn-sm" data-sig-clear><i class="bi bi-eraser me-1"></i><?= te('Löschen') ?></button>
          </div>
          <div class="sig-pad"><canvas class="sig-canvas" style="touch-action:none;" aria-label="<?= te('Zeichenfeld für die Unterschrift') ?>"></canvas><div class="sig-baseline"></div></div>
          <div class="small text-muted mt-1" data-sig-empty><?= te('Mit Maus, Finger oder Stift im Feld unterschreiben.') ?></div>
          <div class="small text-muted sig-rotate-hint"><i class="bi bi-phone-landscape me-1"></i><?= te('Tipp: Für mehr Platz das Gerät drehen.') ?></div>
          <div class="form-check mt-3">
            <input class="form-check-input" type="checkbox" name="zustimmung" value="1" id="a_ok" data-sig-required>
            <label class="form-check-label small" for="a_ok"><?= htmlspecialchars(dok_zustimmungstext($doc)) ?></label>
          </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-outline-secondary sig-btn" data-bs-dismiss="modal"><?= te('Abbrechen') ?></button>
          <button type="submit" class="btn btn-primary sig-btn" data-sig-submit disabled><i class="bi bi-pen me-1"></i><?= te('Unterschreiben') ?></button>
        </div>
      </form>
    </div>
  </div>
  <?php endif; ?>
<?php endif; ?>

<!-- ═════════════ NEUES DOKUMENT ═════════════ -->
<div class="modal fade" id="newDocModal" tabindex="-1" aria-labelledby="newDocTitle" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-fullscreen-sm-down modal-dialog-scrollable">
    <form method="POST" enctype="multipart/form-data" class="modal-content">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="create">
      <div class="modal-header">
        <h5 class="modal-title fw-bold" id="newDocTitle"><?= te('Neues Dokument') ?></h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?= te('Schließen') ?>"></button>
      </div>
      <div class="modal-body">
        <div class="row g-3">
          <div class="col-12">
            <label class="form-label small fw-bold" for="n_quelle"><?= te('Grundlage') ?></label>
            <select class="form-select" id="n_quelle" name="quelle">
              <optgroup label="<?= te('Vorlagen') ?>">
                <?php foreach ($vorlagen as $_k => $_v): ?>
                  <option value="tpl:<?= htmlspecialchars($_k) ?>" data-kind="<?= htmlspecialchars($_v['art']) ?>"
                          data-opts="<?= htmlspecialchars(json_encode($_v['optionen'], JSON_UNESCAPED_UNICODE)) ?>"
                          data-desc="<?= htmlspecialchars($_v['beschreibung']) ?>"><?= htmlspecialchars($_v['name']) ?></option>
                <?php endforeach; ?>
              </optgroup>
              <?php if ($eigene): ?>
              <optgroup label="<?= te('Eigene Vorlagen') ?>">
                <?php foreach ($eigene as $_v): ?>
                  <option value="own:<?= (int) $_v['id'] ?>" data-kind="<?= htmlspecialchars($_v['kind']) ?>" data-opts="{}" data-desc=""><?= htmlspecialchars($_v['name']) ?></option>
                <?php endforeach; ?>
              </optgroup>
              <?php endif; ?>
              <optgroup label="<?= te('Datei') ?>">
                <option value="upload" data-kind="contract" data-opts="{}" data-desc="<?= te('Ein fertiges PDF hochladen. Es bleibt unverändert; die Unterschriften stehen in einem separaten Signaturprotokoll.') ?>"><?= te('PDF hochladen') ?></option>
              </optgroup>
            </select>
            <div class="form-text" id="n_desc"></div>
            <div class="alert alert-warning small py-2 mt-2 mb-0" id="n_muster"><i class="bi bi-exclamation-triangle me-1"></i><?= te('Muster – keine Rechtsberatung, vor Verwendung prüfen lassen.') ?></div>
            <div id="n_opts" class="mt-2"></div>
            <div id="n_upload" class="mt-2 d-none">
              <input type="file" class="form-control" name="pdf" accept="application/pdf,.pdf">
            </div>
          </div>
          <div class="col-md-8">
            <label class="form-label small fw-bold" for="n_title"><?= te('Titel') ?></label>
            <input type="text" class="form-control" id="n_title" name="title" required maxlength="255">
          </div>
          <div class="col-md-4">
            <label class="form-label small fw-bold" for="n_kind"><?= te('Art') ?></label>
            <select class="form-select" id="n_kind" name="kind">
              <?php foreach ($arten as $_k => $_l): ?><option value="<?= htmlspecialchars($_k) ?>"><?= htmlspecialchars($_l) ?></option><?php endforeach; ?>
            </select>
          </div>
          <div class="col-12">
            <label class="form-label small fw-bold" for="n_contacts"><?= te('Empfänger') ?></label>
            <select class="form-select" id="n_contacts" name="contact_ids[]" multiple size="6">
              <?php foreach ($kontakte as $k): ?>
                <option value="<?= (int) $k['id'] ?>"><?= htmlspecialchars($k['name'] . ($k['company'] ? ' (' . $k['company'] . ')' : '') . (empty($k['portal_token']) ? ' – ' . t('ohne Portalzugang') : '')) ?></option>
              <?php endforeach; ?>
            </select>
            <div class="form-text"><?= te('Mehrfachauswahl mit Strg bzw. Cmd. Empfänger lassen sich später ändern.') ?></div>
          </div>
          <div class="col-md-4">
            <label class="form-label small fw-bold" for="n_task"><?= te('Projekt (optional)') ?></label>
            <select class="form-select" id="n_task" name="task_id">
              <option value="0">—</option>
              <?php foreach ($projekte as $p): ?><option value="<?= (int) $p['id'] ?>"><?= htmlspecialchars($p['title']) ?></option><?php endforeach; ?>
            </select>
          </div>
          <div class="col-md-4">
            <label class="form-label small fw-bold" for="n_exp"><?= te('Unterschreiben bis') ?></label>
            <input type="date" class="form-control" id="n_exp" name="expires_at">
          </div>
          <div class="col-md-4">
            <label class="form-label small fw-bold" for="n_lang"><?= te('Sprache von Signatur- und Prüfseite') ?></label>
            <select class="form-select" id="n_lang" name="language">
              <?php foreach (SPRACHEN as $_s): ?><option value="<?= $_s ?>"><?= htmlspecialchars(sprachname($_s)) ?></option><?php endforeach; ?>
            </select>
          </div>
          <div class="col-12">
            <label class="form-label small fw-bold" for="n_msg"><?= te('Nachricht an die Empfänger (optional)') ?></label>
            <textarea class="form-control" id="n_msg" name="message" rows="2"></textarea>
          </div>
          <div class="col-12">
            <div class="form-check">
              <input class="form-check-input" type="checkbox" name="admin_sign" id="n_admin" value="1" checked>
              <label class="form-check-label" for="n_admin"><?= te('Wir unterschreiben vor dem Versand für die Firma') ?></label>
            </div>
          </div>
          <div class="col-12">
            <div class="alert alert-info small mb-0">
              <i class="bi bi-info-circle me-1"></i><?= te('Einfache elektronische Signatur (eIDAS Art. 3 Nr. 10). Ausreichend für formfreie Verträge, NDAs und die AVV (Textform). Nicht ausreichend, wo das Gesetz die Schriftform verlangt – etwa für Befristungen im Arbeitsvertrag, Kündigungen von Arbeitsverhältnissen oder Bürgschaften von Nichtkaufleuten.') ?>
            </div>
          </div>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal"><?= te('Abbrechen') ?></button>
        <button type="submit" class="btn btn-primary fw-bold"><?= te('Anlegen') ?></button>
      </div>
    </form>
  </div>
</div>

<script>
(function () {
    // Neues Dokument: Art, Beschreibung und Wahlabschnitte folgen der Vorlage.
    var q = document.getElementById('n_quelle');
    if (q) {
        var paint = function () {
            var o = q.options[q.selectedIndex];
            document.getElementById('n_kind').value = o.dataset.kind || 'other';
            document.getElementById('n_desc').textContent = o.dataset.desc || '';
            document.getElementById('n_muster').classList.toggle('d-none', q.value.indexOf('tpl:') !== 0 || q.value === 'tpl:blank');
            document.getElementById('n_upload').classList.toggle('d-none', q.value !== 'upload');
            var box = document.getElementById('n_opts');
            box.textContent = '';
            var opts = {};
            try { opts = JSON.parse(o.dataset.opts || '{}'); } catch (e) {}
            Object.keys(opts).forEach(function (k) {
                var d = document.createElement('div'); d.className = 'form-check';
                var i = document.createElement('input'); i.type = 'checkbox'; i.className = 'form-check-input';
                i.name = 'opts[]'; i.value = k; i.id = 'opt_' + k;
                var l = document.createElement('label'); l.className = 'form-check-label'; l.htmlFor = i.id; l.textContent = opts[k];
                d.appendChild(i); d.appendChild(l); box.appendChild(d);
            });
            var t = document.getElementById('n_title');
            if (!t.dataset.touched && q.value !== 'upload') t.value = o.textContent.trim();
        };
        document.getElementById('n_title').addEventListener('input', function () { this.dataset.touched = '1'; });
        q.addEventListener('change', paint);
        paint();
    }

    // Werkzeugleiste des Editors.
    var ta = document.getElementById('d_body');
    if (!ta) return;
    function einsetzen(vor, nach) {
        var a = ta.selectionStart, b = ta.selectionEnd, v = ta.value;
        var sel = v.slice(a, b);
        ta.value = v.slice(0, a) + vor + sel + nach + v.slice(b);
        ta.focus();
        ta.selectionStart = a + vor.length;
        ta.selectionEnd = a + vor.length + sel.length;
    }
    document.querySelectorAll('.doc-toolbar [data-wrap]').forEach(function (btn) {
        btn.addEventListener('click', function () { einsetzen(btn.dataset.wrap, btn.dataset.wrap); });
    });
    document.querySelectorAll('.doc-toolbar [data-ins]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var teile = btn.dataset.ins.split('|');
            // Blockformate beginnen am Zeilenanfang.
            var a = ta.selectionStart;
            var vor = (a > 0 && ta.value[a - 1] !== '\n' && teile[0].charAt(0) !== '\n') ? '\n' + teile[0] : teile[0];
            einsetzen(vor, teile[1] || '');
        });
    });
    var ph = document.getElementById('phInsert');
    ph.addEventListener('change', function () {
        if (ph.value) einsetzen('{{' + ph.value + '}}', '');
        ph.value = '';
    });
})();
</script>

<?php require 'includes/layout_end.php'; ?>
