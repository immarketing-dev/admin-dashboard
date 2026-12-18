<?php
ob_start();

// 1. NAMESPACES (Ganz oben!)
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

// 2. Composer-Autoloader (stellt PHPMailer\PHPMailer\PHPMailer bereit)
require_once __DIR__ . '/vendor/autoload.php';

// 3. Zentrale Config laden (ob_end_clean verhindert, dass PHPMailer-Warnings die Session brechen)
ob_end_clean();
require_once 'config.php';
require_once __DIR__ . '/includes/logging.php';
require_once __DIR__ . '/includes/mail_log.php';
require_once 'includes/mail_templates.php';
require_once 'includes/auth.php';
require_once 'includes/filter_state.php';
require_once 'includes/view_mode.php';

// ==========================================
// AKTIONEN VERARBEITEN & LOGGEN
// ==========================================
require_once __DIR__ . '/includes/gdpr.php';

if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['action'])) {
    csrf_check();
    $action = $_POST['action'];

    // 1. Portal Token generieren
    // Datenauskunft nach Art. 15 DSGVO. Als POST, damit sie in der
    // Demo gar nicht erst laeuft - und weil ein Ausleiten des
    // gesamten Datenbestands zu einer Person kein Seitenaufruf ist,
    // den man versehentlich verlinkt.
    if ($action === 'gdpr_export') {
        $kid   = (int) ($_POST['contact_id'] ?? 0);
        $daten = auskunft_daten($pdo, $kid);

        if ($daten === null) {
            // filter_redirect statt header(): sonst faellt die Liste
            // nach der Weiterleitung auf ihren Ausgangszustand zurueck.
            filter_redirect('contacts', ['msg' => 'notfound']);
        }

        log_event($pdo, 'GDPR_EXPORT', 'Datenauskunft zu "'
            . ($daten['kontakt']['name'] ?? $kid) . '" erstellt ('
            . auskunft_umfang($daten) . ' Datensaetze).');

        $inhalt = auskunft_json($daten);
        header('Content-Type: application/json; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . auskunft_dateiname($daten) . '"');
        header('Content-Length: ' . strlen($inhalt));
        // Kein Zwischenspeicher: die Datei enthaelt personenbezogene
        // Daten und hat in keinem Proxy etwas verloren.
        header('Cache-Control: no-store, private');
        echo $inhalt;
        exit();
    }

    if ($action === 'generate_token') {
        $token      = bin2hex(random_bytes(16));
        $contact_id = (int)$_POST['contact_id'];
        
        $pdo->prepare("UPDATE contacts SET portal_token = ? WHERE id = ?")->execute([$token, $contact_id]);
        
        // Name für das Logbuch holen
        $stmt = $pdo->prepare("SELECT name FROM contacts WHERE deleted_at IS NULL AND id = ?");
        $stmt->execute([$contact_id]);
        $c_name = $stmt->fetchColumn();
        
        log_event($pdo, 'PORTAL_CREATED', "Portal-Zugang für '".$c_name."' erstellt.");
    }
    
    // 2. Portal Mail & QR-Code senden (White-Label SMTP Config)
    elseif ($action === 'send_portal_mail') {
        $stmt = $pdo->prepare("SELECT * FROM contacts WHERE deleted_at IS NULL AND id = ?");
        $stmt->execute([(int)$_POST['contact_id']]);
        $c = $stmt->fetch();

        if ($c && $c['email'] && class_exists('PHPMailer\PHPMailer\PHPMailer')) {
            // BASE_URL aus config.php nutzen
            $portal_link = portal_link((string) $c['portal_token']);
            $mail = new PHPMailer(true);
            try {
                $mail->isSMTP();
                $mail->Host       = SMTP_HOST;
                $mail->SMTPAuth   = true;
                $mail->Username   = SMTP_USER;
                $mail->Password   = SMTP_PASS; 
                // Nach Port, wie an den übrigen Versandstellen: seit das Postfach
                // den Port liefert, kann hier 465 (SSL) stehen, und STARTTLS darauf
                // wartete bis zum PHPMailer-Zeitlimit von 300 s.
                $mail->SMTPSecure = (SMTP_PORT == 587) ? 'tls' : 'ssl';
                $mail->Timeout    = 15;
                $mail->Port       = SMTP_PORT;
                $mail->CharSet    = 'UTF-8';

                // Absender & Namen dynamisch
                $mail->setFrom(mail_absender(setting('admin_email', ADMIN_EMAIL)), setting('company_name', COMPANY_NAME));
                $mail->addAddress($c['email'], $c['name']);
                $mail->addReplyTo(setting('support_email', SUPPORT_EMAIL), setting('company_short', COMPANY_SHORT));

                $mail->isHTML(true);
                // Hier hing ein QR-Code von api.qrserver.com im Mailtext. Das
                // Bild trug den Portal-Link samt Token als Parameter - jedes
                // Oeffnen der Mail schickte den Zugang an einen fremden Dienst
                // (und dessen Protokolle). Der TOTP-QR in settings.php wird aus
                // genau diesem Grund im Browser erzeugt. Der Link steht als
                // Knopf in der Mail; einen QR-Code erzeugt das Kontaktfenster
                // weiterhin lokal zum Herunterladen.
                $_qr = '';

                // Wortlaut aus der Vorlage (Einstellungen > E-Mail-Vorlagen).
                // In der Sprache des Kontakts. $c kommt aus einem
                // SELECT * - das Feld steht also schon bereit.
                $_sprache = mail_sprache($c['language'] ?? null);
                $_m = mail_in_sprache($_sprache, fn() => mail_render('portal_access', [
                    'kunde'     => $c['name'],
                    'nachricht' => $_POST['mail_text'] ?? '',
                    'firma'     => setting('company_short', COMPANY_SHORT),
                ], $portal_link, $_qr));

                $mail->Subject = $_m['subject'];
                $mail->Body    = $_m['html'];
                $mail->AltBody = $_m['text'] . "\n\n" . $portal_link;
                $mail->send(); mailbox_gesendet_ablegen($mail);
                
                log_event($pdo, 'MAIL_SENT', "Portal-Link via E-Mail an ".$c['name']." gesendet.");
                mail_protokollieren($pdo, 'portal_access', $c['email'], $_m['subject'], true,
                    null, 'Kontakt: ' . $c['name']);
            } catch (Exception $e) {
                log_event($pdo, 'MAIL_ERROR', "SMTP Fehler beim Senden an ".$c['name'].": " . $mail->ErrorInfo);
                mail_protokollieren($pdo, 'portal_access', $c['email'], $_m['subject'], false,
                    $mail->ErrorInfo ?: $e->getMessage(), 'Kontakt: ' . $c['name']);
            }
        }
    }
    
    // 3. Kontakt Hinzufügen / Bearbeiten
    elseif ($action === 'add_contact' || $action === 'edit_contact') {
        $name = trim($_POST['name']);
        // Leer heisst "kein eigener Satz" und muss NULL werden, nicht 0:
        // eine 0 waere die Aussage "wird nicht berechnet" und wuerde den
        // Satz aus den Einstellungen ueberstimmen.
        $satz = trim($_POST['hourly_rate'] ?? '');
        $satz = ($satz === '') ? null : (float) str_replace(',', '.', $satz);

        // Leer heisst hier wirklich leer, nicht null: die Spalte traegt
        // eine Zeichenkette, und ein leerer Eintrag ist "keine Nummer
        // hinterlegt" - dieselbe Aussage, ohne Sonderfall beim Lesen.
        $vat_id = trim($_POST['vat_id'] ?? '');

        // Sprache des Kontakts. Leer heisst hier NULL und nicht '':
        // "keine Angabe" ist eine eigene Aussage - dann gilt die
        // Sprache des Panels, und zwar auch dann noch, wenn sie sich
        // spaeter aendert.
        $sprache = $_POST['language'] ?? '';
        $sprache = in_array($sprache, SPRACHEN, true) ? $sprache : null;

        $params = [$name, trim($_POST['company']), trim($_POST['email']), trim($_POST['phone']), trim($_POST['website']), trim($_POST['street']), trim($_POST['zip']), trim($_POST['city']), trim($_POST['country']), $_POST['contact_type'], $_POST['source'], trim($_POST['notes']), $satz, $vat_id, $sprache];

        if ($action === 'edit_contact') {
            // Die Kennung wandert ans Ende, VOR die WHERE-Bedingung.
            $params_upd = $params;
            $params_upd[] = (int) $_POST['contact_id'];
            $pdo->prepare("UPDATE contacts SET name=?, company=?, email=?, phone=?, website=?, street=?, zip=?, city=?, country=?, contact_type=?, source=?, notes=?, hourly_rate=?, vat_id=?, language=? WHERE id=?")->execute($params_upd);
            log_event($pdo, 'CONTACT_EDITED', "Kontakt '".$name."' wurde aktualisiert.");
        } else {
            $pdo->prepare("INSERT INTO contacts (name, company, email, phone, website, street, zip, city, country, contact_type, source, notes, hourly_rate, vat_id, language) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)")->execute($params);
            log_event($pdo, 'CONTACT_ADDED', "Neuer Kontakt '".$name."' wurde angelegt.");
        }
    }
    
    // 4. Portal-PIN zurücksetzen
    elseif ($action === 'reset_portal_pin') {
        $id = (int)$_POST['contact_id'];
        $pdo->prepare("UPDATE contacts SET portal_pin=NULL, portal_pin_attempts=0, portal_pin_locked_until=NULL WHERE id=?")->execute([$id]);
        log_event($pdo, 'PORTAL_PIN_RESET', "Portal-Zugangscode für Kontakt #$id zurückgesetzt.");
        filter_redirect('contacts', ['msg' => 'pin_reset']);
    }

    // 5. Kontakt Löschen
    elseif ($action === 'delete_contact') {
        $stmt = $pdo->prepare("SELECT name FROM contacts WHERE deleted_at IS NULL AND id = ?");
        $stmt->execute([(int)$_POST['contact_id']]);
        $del_name = $stmt->fetchColumn();

        // Papierkorb statt Sofortloeschung: der Datensatz verschwindet aus
        // allen Ansichten, bleibt aber 30 Tage wiederherstellbar.
        $pdo->prepare("UPDATE contacts SET deleted_at = NOW() WHERE id = ? AND deleted_at IS NULL")->execute([(int)$_POST['contact_id']]);
        
        if($del_name) {
            log_event($pdo, 'CONTACT_DELETED', "Kontakt '".$del_name."' wurde gelöscht.");
        }
    }
    
    filter_redirect('contacts');
}

// ==========================================
// FILTER & DATEN LADEN
// ==========================================
$search_query = isset($_GET['search']) ? trim($_GET['search']) : ''; 
$filter_type = isset($_GET['type']) ? $_GET['type'] : 'all';

$sql = "SELECT * FROM contacts WHERE deleted_at IS NULL AND 1=1";
$params = [];

if ($search_query !== '') {
    $sql .= " AND (name LIKE ? OR company LIKE ? OR email LIKE ? OR notes LIKE ?)";
    $params[] = "%$search_query%";
    $params[] = "%$search_query%";
    $params[] = "%$search_query%";
    $params[] = "%$search_query%";
}

if ($filter_type !== 'all') {
    $sql .= " AND contact_type = ?";
    $params[] = $filter_type;
}

$sql .= " ORDER BY created_at DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$contacts = $stmt->fetchAll(PDO::FETCH_ASSOC);

$ansicht = ansicht_lesen('contacts');

$page_title   = 'Kontakte';
$page_heading = 'CRM & Kontakte';
$current_page = basename($_SERVER['SCRIPT_NAME']);
$header_actions = ansicht_umschalter('contacts', $ansicht) . ' <button class="btn btn-primary btn-sm fw-bold" data-bs-toggle="modal" data-bs-target="#addContactModal" onclick="prepareAdd()"><i class="bi bi-person-plus-fill"></i> ' . te('Neu anlegen') . '</button>';
// QR-Code-Bibliothek wird nur hier gebraucht, daher hier statt in head.php.
$extra_head = '<script src="' . asset('assets/vendor/qrcode/qrcode.min.js') . '"
        integrity="sha384-3zSEDfvllQohrq0PHL1fOXJuC/jSOO34H46t6UQfobFOmxE5BpjjaIJY5F2/bMnU"
        crossorigin="anonymous" referrerpolicy="no-referrer"></script>';

require 'includes/head.php';
require 'includes/layout_start.php';
?>

    <div class="row mb-4">
        <div class="col-12">
            <form method="GET" action="contacts" class="filter-bar mb-0">
                <div class="input-group input-group-sm search-box">
                    <span class="input-group-text bg-surface border-end-0 text-muted"><i class="bi bi-search"></i></span>
                    <input type="text" name="search" class="form-control border-start-0 ps-0" placeholder="<?= te('Suche nach Name, Firma, E-Mail oder Notiz...') ?>" value="<?=htmlspecialchars($search_query)?>">
                </div>
                <select name="type" class="form-select form-select-sm w-auto" onchange="this.form.submit()">
                        <option value="all"><?= te('Alle Typen') ?></option>
                        <option value="Kunde" <?= $filter_type === 'Kunde' ? 'selected' : '' ?>><?= te('Kunden') ?></option>
                        <option value="Interessent" <?= $filter_type === 'Interessent' ? 'selected' : '' ?>><?= te('Interessenten') ?></option>
                        <option value="Geschäftspartner" <?= $filter_type === 'Geschäftspartner' ? 'selected' : '' ?>><?= te('Geschäftspartner') ?></option>
                </select>
                <button type="submit" class="btn btn-primary btn-sm" style="display: none;"><?= te('Filtern') ?></button>
                <?php if($search_query !== '' || $filter_type !== 'all'): ?>
                    <a href="contacts" class="btn btn-outline-secondary btn-sm" title="<?= te('Filter zurücksetzen') ?>"><i class="bi bi-x-circle"></i> Reset</a>
                <?php endif; ?>
            </form>
        </div>
    </div>

    <div class="row">
      <?php if(count($contacts) === 0): ?>
          <div class="col-12 text-center text-muted py-5">
              <i class="bi bi-inbox fs-1 d-block mb-2"></i>
              <p><?= te('Keine Kontakte für diese Suchkriterien gefunden.') ?></p>
          </div>
      <?php endif; ?>

      <?php if ($ansicht === 'list' && count($contacts) > 0): ?>
        <div class="col-12 mb-4">
          <div class="card list-view shadow-sm">
            <div class="table-responsive">
              <table class="table list-table align-middle mb-0">
                <thead>
                  <tr>
                    <th><?= te('Name') ?></th>
                    <th class="d-none d-md-table-cell"><?= te('Typ') ?></th>
                    <th class="d-none d-lg-table-cell"><?= te('E-Mail') ?></th>
                    <th class="d-none d-lg-table-cell"><?= te('Telefon') ?></th>
                    <th class="d-none d-xl-table-cell"><?= te('Ort') ?></th>
                    <th><?= te('Portal') ?></th>
                    <th class="text-end"><?= te('Aktionen') ?></th>
                  </tr>
                </thead>
                <tbody>
                <?php foreach ($contacts as $c):
                    // Gleiche Auswahl wie in der Kartenansicht: kein PIN-Hash,
                    // kein Token im Quelltext.
                    $_c_edit = array_intersect_key($c, array_flip(['id', 'name', 'company', 'email', 'phone', 'website',
                        'street', 'zip', 'city', 'country', 'contact_type', 'source', 'notes', 'hourly_rate', 'vat_id', 'language']));
                    $ct = $c['contact_type'] ?: 'Interessent';
                    if ($ct === 'Kunde') $ct_class = 'border-success text-success';
                    elseif ($ct === 'Geschäftspartner') $ct_class = 'border-warning text-warning';
                    else $ct_class = 'border-primary text-primary';
                    $_ort = trim(($c['zip'] ?? '') . ' ' . ($c['city'] ?? ''));
                ?>
                  <tr id="contact-<?= (int) $c['id'] ?>">
                    <td>
                      <div class="d-flex align-items-center gap-2">
                        <div class="contact-avatar contact-avatar-sm"><?= htmlspecialchars(strtoupper(substr($c['name'], 0, 1))) ?></div>
                        <div class="list-name-cell">
                          <button type="button" class="btn btn-link p-0 fw-bold text-start list-title" onclick='openEditModal(<?= json_encode($_c_edit, JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_HEX_AMP) ?>)'><?= htmlspecialchars($c['name']) ?></button>
                          <?php if (!empty($c['company'])): ?>
                            <small class="d-block text-muted"><?= htmlspecialchars($c['company']) ?></small>
                          <?php endif; ?>
                          <span class="badge bg-subtle border <?= $ct_class ?> d-md-none mt-1"><?= htmlspecialchars($ct) ?></span>
                        </div>
                      </div>
                    </td>
                    <td class="d-none d-md-table-cell"><span class="badge bg-subtle border <?= $ct_class ?>"><?= htmlspecialchars($ct) ?></span></td>
                    <td class="d-none d-lg-table-cell text-truncate list-mail-cell">
                      <?php if (!empty($c['email'])): ?>
                        <a href="mailto:<?= htmlspecialchars($c['email']) ?>" class="text-decoration-none"><?= htmlspecialchars($c['email']) ?></a>
                      <?php else: ?><span class="text-muted">–</span><?php endif; ?>
                    </td>
                    <td class="d-none d-lg-table-cell text-nowrap">
                      <?php if (!empty($c['phone'])): ?>
                        <a href="tel:<?= htmlspecialchars($c['phone']) ?>" class="text-decoration-none"><?= htmlspecialchars($c['phone']) ?></a>
                      <?php else: ?><span class="text-muted">–</span><?php endif; ?>
                    </td>
                    <td class="d-none d-xl-table-cell text-muted"><?= $_ort !== '' ? htmlspecialchars($_ort) : '–' ?></td>
                    <td>
                      <?php if (empty($c['portal_token'])): ?>
                        <form method="POST" class="d-inline"><?= csrf_field() ?><input type="hidden" name="action" value="generate_token"><input type="hidden" name="contact_id" value="<?= (int) $c['id'] ?>"><button type="submit" class="btn btn-sm btn-outline-primary text-nowrap" title="<?= te('Portal erstellen') ?>"><i class="bi bi-plus-lg"></i><span class="d-none d-sm-inline"> <?= te('Portal erstellen') ?></span></button></form>
                      <?php else:
                          $magic_url = portal_link((string) $c['portal_token']); ?>
                        <div class="btn-group btn-group-sm">
                          <button type="button" class="btn btn-outline-success" onclick='navigator.clipboard.writeText(<?= json_encode($magic_url, JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_HEX_AMP) ?>).then(()=>alert("Kopiert!"))' title="<?= te('Link kopieren') ?>" aria-label="<?= te('Link kopieren') ?>"><i class="bi bi-clipboard"></i></button>
                          <button type="button" class="btn btn-outline-info" onclick='openQR(<?= json_encode($magic_url, JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_HEX_AMP) ?>, <?= (int) $c['id'] ?>, <?= json_encode((string) $c['name'], JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_HEX_AMP) ?>)' data-bs-toggle="modal" data-bs-target="#qrModal" title="<?= te('QR & Mail') ?>" aria-label="<?= te('QR & Mail') ?>"><i class="bi bi-qr-code-scan"></i></button>
                        </div>
                      <?php endif; ?>
                    </td>
                    <td class="text-end text-nowrap">
                      <button type="button" class="btn-icon" onclick='openEditModal(<?= json_encode($_c_edit, JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_HEX_AMP) ?>)' title="<?= te('Bearbeiten') ?>" aria-label="<?= te('Bearbeiten') ?>"><i class="bi bi-pencil-square"></i></button>
                      <form method="POST" class="d-inline">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="gdpr_export">
                        <input type="hidden" name="contact_id" value="<?= (int) $c['id'] ?>">
                        <button type="submit" class="btn-icon" title="<?= te('Datenauskunft') ?>" aria-label="<?= te('Datenauskunft') ?>"><i class="bi bi-file-earmark-arrow-down"></i></button>
                      </form>
                      <form method="POST" class="d-inline" id="del_form_<?= (int) $c['id'] ?>">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="delete_contact">
                        <input type="hidden" name="contact_id" value="<?= (int) $c['id'] ?>">
                        <button type="button" class="btn-icon text-danger" data-confirmed="0" onclick="confirmDelete(this, <?= (int) $c['id'] ?>)" title="<?= te('Löschen') ?>" aria-label="<?= te('Löschen') ?>"><i class="bi bi-trash3-fill"></i></button>
                      </form>
                    </td>
                  </tr>
                <?php endforeach; ?>
                </tbody>
              </table>
            </div>
          </div>
        </div>
      <?php else: ?>
      <?php foreach($contacts as $c): ?>
          <div class="col-lg-4 col-md-6 mb-4">
            <div class="contact-card shadow-sm">
              <div class="card-actions">
                <?php
                  // Nur die Felder, die das Fenster wirklich fuellt. Vorher ging
                  // die ganze Zeile hinaus - samt PIN-Hash und Portal-Token, fuer
                  // jede Rolle im Quelltext lesbar. Eine 4-stellige PIN ist aus
                  // ihrem Hash offline in Minuten zurueckgerechnet.
                  $_c_edit = array_intersect_key($c, array_flip(['id', 'name', 'company', 'email', 'phone', 'website',
                      'street', 'zip', 'city', 'country', 'contact_type', 'source', 'notes', 'hourly_rate', 'vat_id', 'language']));
                ?>
                <button type="button" class="btn-icon" onclick='openEditModal(<?=json_encode($_c_edit, JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_HEX_AMP)?>)' title="<?= te('Bearbeiten') ?>">
                    <i class="bi bi-pencil-square" style="font-size:1.2rem;"></i>
                </button>
                
                <form method="POST" class="d-inline" id="del_form_<?= $c['id'] ?>">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="delete_contact">
                    <input type="hidden" name="contact_id" value="<?= $c['id'] ?>">
                    <button type="button" class="btn-icon text-danger" data-confirmed="0" onclick="confirmDelete(this, <?= $c['id'] ?>)" title="<?= te('Löschen') ?>">
                        <i class="bi bi-trash3-fill" style="font-size:1.2rem;"></i>
                    </button>
                </form>
              </div>
              
              <div class="mb-2">
                  <?php
                    $ct = $c['contact_type'] ?: 'Interessent';
                    if ($ct === 'Kunde') $ct_class = 'border-success text-success';
                    elseif ($ct === 'Geschäftspartner') $ct_class = 'border-warning text-warning';
                    else $ct_class = 'border-primary text-primary';
                  ?>
                  <span class="badge bg-subtle border <?= $ct_class ?>"><?= htmlspecialchars($ct) ?></span>
                  <?php if(!empty($c['source'])): ?>
                      <span class="badge bg-subtle text-muted border ms-1"><i class="bi bi-box-arrow-in-right"></i> <?=htmlspecialchars($c['source'])?></span>
                  <?php endif; ?>
              </div>

              <div class="d-flex align-items-center mb-3">
                  <div class="contact-avatar"><?=htmlspecialchars(strtoupper(substr($c['name'], 0, 1)))?></div>
                  <div>
                      <h3 style="font-size:18px; font-weight:700; margin:0; word-break: break-word;"><?=htmlspecialchars($c['name'])?></h3>
                      <?php if(!empty($c['company'])): ?>
                        <small class="text-muted fw-bold"><?=htmlspecialchars($c['company'])?></small>
                      <?php endif; ?>
                  </div>
              </div>
              
              <div class="small mb-3">
                  <?php if(!empty($c['email'])): ?>
                    <p class="mb-1 text-muted text-truncate"><i class="bi bi-envelope text-primary me-2" style="color: var(--color-primary) !important;"></i> <a href="mailto:<?=htmlspecialchars($c['email'])?>" class="text-decoration-none text-muted"><?=htmlspecialchars($c['email'])?></a></p>
                  <?php endif; ?>
                  
                  <?php if(!empty($c['phone'])): ?>
                      <p class="mb-1 text-muted"><i class="bi bi-telephone text-primary me-2" style="color: var(--color-primary) !important;"></i> <a href="tel:<?=htmlspecialchars($c['phone'])?>" class="text-decoration-none text-muted"><?=htmlspecialchars($c['phone'])?></a></p>
                  <?php endif; ?>
                  
                  <?php if(!empty($c['website'])): ?>
                      <p class="mb-1 text-muted text-truncate"><i class="bi bi-globe text-primary me-2" style="color: var(--color-primary) !important;"></i> <a href="<?=htmlspecialchars(strpos($c['website'], 'http') === 0 ? $c['website'] : 'https://' . $c['website'])?>" target="_blank" class="text-decoration-none"><?=htmlspecialchars($c['website'])?></a></p>
                  <?php endif; ?>
                  
                  <?php if(!empty($c['street']) || !empty($c['city'])): ?>
                      <p class="mb-1 text-muted mt-2 pt-2 border-top">
                          <i class="bi bi-geo-alt text-primary me-2" style="color: var(--color-primary) !important;"></i> 
                          <?=htmlspecialchars(trim($c['street'] . ', ' . $c['zip'] . ' ' . $c['city'] . ', ' . $c['country'], ', '))?>
                      </p>
                  <?php endif; ?>
              </div>

              <?php if(!empty($c['notes'])): ?>
                  <div class="bg-subtle p-2 rounded small text-muted mb-3 scroll-box-sm border">
                      <i class="bi bi-card-text me-1"></i> <?=nl2br(htmlspecialchars($c['notes']))?>
                  </div>
              <?php endif; ?>

              <div class="mt-auto d-grid gap-2">
                <?php
                  // Auskunft nach Art. 15 DSGVO. Steht bei jedem Kontakt,
                  // nicht nur bei denen mit Portalzugang: das Recht haengt
                  // nicht daran, ob jemand sich anmelden kann.
                ?>
                <form method="POST">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="gdpr_export">
                  <input type="hidden" name="contact_id" value="<?= (int) $c['id'] ?>">
                  <button type="submit" class="btn btn-sm btn-outline-secondary w-100"
                          title="<?= te('Alle gespeicherten Daten dieser Person als JSON-Datei') ?>">
                    <i class="bi bi-file-earmark-arrow-down me-1"></i><?= te('Datenauskunft') ?>
                  </button>
                </form>

                <?php if(empty($c['portal_token'])): ?>
                    <form method="POST"><?= csrf_field() ?><input type="hidden" name="action" value="generate_token"><input type="hidden" name="contact_id" value="<?=$c['id']?>"><button type="submit" class="btn btn-sm btn-outline-primary w-100 fw-bold"><?= te('Portal erstellen') ?></button></form>
                <?php else: 
                    $magic_url = portal_link((string) $c['portal_token']); ?>
                    
                    <div class="d-flex gap-2">
                        <button class="btn btn-sm btn-success shadow-sm flex-fill" onclick='navigator.clipboard.writeText(<?= json_encode($magic_url, JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_HEX_AMP) ?>).then(()=>alert("Kopiert!"))'><i class="bi bi-clipboard"></i> <?= te('Link kopieren') ?></button>
                        <button class="btn btn-sm btn-info text-white fw-bold shadow-sm flex-fill" onclick='openQR(<?= json_encode($magic_url, JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_HEX_AMP) ?>, <?= (int) $c['id'] ?>, <?= json_encode((string) $c['name'], JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_HEX_AMP) ?>)' data-bs-toggle="modal" data-bs-target="#qrModal"><i class="bi bi-qr-code-scan"></i> <?= te('QR & Mail') ?></button>
                    </div>
                    <?php if (!empty($c['portal_pin'])): ?>
                    <form method="POST" onsubmit="return confirm('Portal-Zugangscode von <?= htmlspecialchars($c['name'], ENT_QUOTES) ?> wirklich zurücksetzen?')">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="reset_portal_pin">
                        <input type="hidden" name="contact_id" value="<?= $c['id'] ?>">
                        <button type="submit" class="btn btn-sm btn-outline-warning w-100"><i class="bi bi-key me-1"></i><?= te('PIN zurücksetzen') ?></button>
                    </form>
                    <?php endif; ?>
                <?php endif; ?>
              </div>
            </div>
          </div>
      <?php endforeach; ?>
      <?php endif; /* Ende Karten-/Listenansicht */ ?>
    </div>

  <div class="modal fade" id="addContactModal" tabindex="-1" data-bs-backdrop="static" data-bs-keyboard="false">
    <div class="modal-dialog modal-lg">
      <div class="modal-content">
        <form method="POST">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="add_contact">
            <div class="modal-header bg-dark text-white"><h5 class="fw-bold m-0"><i class="bi bi-person-plus-fill me-2"></i><?= te('Neuen Kontakt anlegen') ?></h5><button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button></div>
            <div class="modal-body p-4 bg-subtle">
              <div class="row g-3 bg-surface p-3 rounded shadow-sm border mb-3">
                  <h6 class="fw-bold text-primary border-bottom pb-2"><?= te('Stammdaten') ?></h6>
                  <div class="col-md-6"><label class="form-label small fw-bold"><?= te('Name *') ?></label><input type="text" name="name" class="form-control form-control-sm" required></div>
                  <div class="col-md-6"><label class="form-label small fw-bold"><?= te('Firma') ?></label><input type="text" name="company" class="form-control form-control-sm"></div>
                  <div class="col-md-4"><label class="form-label small fw-bold">E-Mail</label><input type="email" name="email" class="form-control form-control-sm"></div>
                  <div class="col-md-4"><label class="form-label small fw-bold"><?= te('Telefon') ?></label><input type="text" name="phone" class="form-control form-control-sm"></div>
                  <div class="col-md-4"><label class="form-label small fw-bold"><?= te('Website') ?></label><input type="text" name="website" class="form-control form-control-sm" placeholder="www.seite.de"></div>
                  <div class="col-md-4"><label class="form-label small fw-bold"><?= te('Stundensatz') ?></label><input type="number" step="0.01" min="0" name="hourly_rate" class="form-control form-control-sm" placeholder="<?= te('leer = Voreinstellung') ?>"></div>
              </div>
              <div class="row g-3 bg-surface p-3 rounded shadow-sm border mb-3">
                  <h6 class="fw-bold text-primary border-bottom pb-2"><?= te('Adresse') ?></h6>
                  <div class="col-12"><label class="form-label small fw-bold"><?= te('Straße') ?></label><input type="text" name="street" class="form-control form-control-sm"></div>
                  <div class="col-md-4"><label class="form-label small fw-bold"><?= te('PLZ') ?></label><input type="text" name="zip" class="form-control form-control-sm"></div>
                  <div class="col-md-4"><label class="form-label small fw-bold"><?= te('Ort') ?></label><input type="text" name="city" class="form-control form-control-sm"></div>
                  <div class="col-md-4"><label class="form-label small fw-bold"><?= te('Land') ?></label><input type="text" name="country" class="form-control form-control-sm" value="Deutschland"></div>
                  <div class="col-md-4">
                    <label class="form-label small fw-bold"><?= te('Sprache') ?></label>
                    <select name="language" class="form-select form-select-sm">
                      <?php // Leer = wie das Panel. Der Kunde kann im Portal
                            // trotzdem umschalten; diese Angabe entscheidet, was
                            // ihm geschickt wird. ?>
                      <option value=""><?= te('wie das Panel') ?></option>
                      <?php foreach (SPRACHEN as $_sp): ?>
                        <option value="<?= htmlspecialchars($_sp) ?>"><?= htmlspecialchars(sprachname($_sp)) ?></option>
                      <?php endforeach; ?>
                    </select>
                  </div>
                  <div class="col-md-6"><label class="form-label small fw-bold"><?= te('USt-IdNr.') ?></label><input type="text" name="vat_id" class="form-control form-control-sm" maxlength="30" placeholder="DE123456789"></div>
              </div>
              <div class="row g-3 bg-surface p-3 rounded shadow-sm border">
                  <h6 class="fw-bold text-primary border-bottom pb-2"><?= te('Meta & CRM') ?></h6>
                  <div class="col-md-6"><label class="form-label small fw-bold"><?= te('Typ') ?></label><select name="contact_type" class="form-select form-select-sm"><option value="Kunde"><?= te('Kunde') ?></option><option value="Interessent"><?= te('Interessent') ?></option><option value="Geschäftspartner"><?= te('Geschäftspartner') ?></option></select></div>
                  <div class="col-md-6"><label class="form-label small fw-bold"><?= te('Quelle') ?></label><input name="source" class="form-control form-control-sm" value="Direktkontakt"></div>
                  <div class="col-12"><label class="form-label small fw-bold"><?= te('Interne Notizen') ?></label><textarea name="notes" class="form-control form-control-sm" rows="3"></textarea></div>
              </div>
            </div>
            <div class="modal-footer"><button type="submit" class="btn btn-primary px-4 fw-bold"><?= te('Speichern') ?></button></div>
        </form>
      </div>
    </div>
  </div>

  <div class="modal fade" id="editContactModal" tabindex="-1" data-bs-backdrop="static" data-bs-keyboard="false">
    <div class="modal-dialog modal-lg">
      <div class="modal-content">
        <div class="modal-header bg-dark text-white"><h5 class="fw-bold m-0"><i class="bi bi-pencil-square me-2"></i><?= te('Kontakt bearbeiten') ?></h5><button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button></div>
        <div class="modal-body p-4 bg-subtle">
            <form method="POST" id="editContactForm">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="edit_contact">
                <input type="hidden" name="contact_id" id="edit_id">
                
                <div class="row g-3 bg-surface p-3 rounded shadow-sm border mb-3">
                    <h6 class="fw-bold text-primary border-bottom pb-2"><?= te('Stammdaten') ?></h6>
                    <div class="col-md-6"><label class="form-label small fw-bold"><?= te('Name *') ?></label><input type="text" name="name" id="edit_name" class="form-control form-control-sm" required></div>
                    <div class="col-md-6"><label class="form-label small fw-bold"><?= te('Firma') ?></label><input type="text" name="company" id="edit_company" class="form-control form-control-sm"></div>
                    <div class="col-md-4"><label class="form-label small fw-bold">E-Mail</label><input type="email" name="email" id="edit_email" class="form-control form-control-sm"></div>
                    <div class="col-md-4"><label class="form-label small fw-bold"><?= te('Telefon') ?></label><input type="text" name="phone" id="edit_phone" class="form-control form-control-sm"></div>
                    <div class="col-md-4"><label class="form-label small fw-bold"><?= te('Website') ?></label><input type="text" name="website" id="edit_website" class="form-control form-control-sm"></div>
                    <div class="col-md-4"><label class="form-label small fw-bold"><?= te('Stundensatz') ?></label><input type="number" step="0.01" min="0" name="hourly_rate" id="edit_hourly_rate" class="form-control form-control-sm" placeholder="<?= te('leer = Voreinstellung') ?>"></div>
                </div>
                
                <div class="row g-3 bg-surface p-3 rounded shadow-sm border mb-3">
                    <h6 class="fw-bold text-primary border-bottom pb-2"><?= te('Adresse') ?></h6>
                    <div class="col-12"><label class="form-label small fw-bold"><?= te('Straße') ?></label><input type="text" name="street" id="edit_street" class="form-control form-control-sm"></div>
                    <div class="col-md-4"><label class="form-label small fw-bold"><?= te('PLZ') ?></label><input type="text" name="zip" id="edit_zip" class="form-control form-control-sm"></div>
                    <div class="col-md-4"><label class="form-label small fw-bold"><?= te('Ort') ?></label><input type="text" name="city" id="edit_city" class="form-control form-control-sm"></div>
                    <div class="col-md-4"><label class="form-label small fw-bold"><?= te('Land') ?></label><input type="text" name="country" id="edit_country" class="form-control form-control-sm"></div>
                  <div class="col-md-4">
                    <label class="form-label small fw-bold"><?= te('Sprache') ?></label>
                    <select name="language" id="edit_language" class="form-select form-select-sm">
                      <?php // Leer = wie das Panel. Der Kunde kann im Portal
                            // trotzdem umschalten; diese Angabe entscheidet, was
                            // ihm geschickt wird. ?>
                      <option value=""><?= te('wie das Panel') ?></option>
                      <?php foreach (SPRACHEN as $_sp): ?>
                        <option value="<?= htmlspecialchars($_sp) ?>"><?= htmlspecialchars(sprachname($_sp)) ?></option>
                      <?php endforeach; ?>
                    </select>
                  </div>
                    <div class="col-md-6"><label class="form-label small fw-bold"><?= te('USt-IdNr.') ?></label><input type="text" name="vat_id" id="edit_vat_id" class="form-control form-control-sm" maxlength="30"></div>
                </div>
                
                <div class="row g-3 bg-surface p-3 rounded shadow-sm border">
                    <h6 class="fw-bold text-primary border-bottom pb-2"><?= te('Meta & CRM') ?></h6>
                    <div class="col-md-6"><label class="form-label small fw-bold"><?= te('Typ') ?></label><select name="contact_type" id="edit_contact_type" class="form-select form-select-sm"><option value="Kunde"><?= te('Kunde') ?></option><option value="Interessent"><?= te('Interessent') ?></option><option value="Geschäftspartner"><?= te('Geschäftspartner') ?></option></select></div>
                    <div class="col-md-6"><label class="form-label small fw-bold"><?= te('Quelle') ?></label><input type="text" name="source" id="edit_source" class="form-control form-control-sm"></div>
                    <div class="col-12"><label class="form-label small fw-bold"><?= te('Interne Notizen') ?></label><textarea name="notes" id="edit_notes" class="form-control form-control-sm" rows="3"></textarea></div>
                </div>
            </form>
        </div>
        <div class="modal-footer d-flex justify-content-between bg-subtle">
            <button type="button" class="btn btn-outline-danger" id="modalDeleteBtn" data-confirmed="0" onclick="confirmDeleteFromEdit(this)"><i class="bi bi-trash3-fill"></i> <?= te('Löschen') ?></button>
            <button type="submit" form="editContactForm" class="btn btn-primary px-4 fw-bold"><?= te('Speichern') ?></button>
        </div>
      </div>
    </div>
  </div>

  <div class="modal fade" id="qrModal" tabindex="-1">
    <div class="modal-dialog"><div class="modal-content border-0 shadow">
        <div class="modal-header bg-dark text-white"><h6 class="modal-title fw-bold"><?= te('Portal-Zugang:') ?> <span id="qr_name" class="text-info"></span></h6><button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button></div>
        <div class="modal-body p-4 text-center bg-subtle">
            <div id="qrcode" class="mb-3 d-flex justify-content-center p-3 bg-surface rounded shadow-sm d-inline-block border"></div>
            <br>
            <button class="btn btn-outline-secondary btn-sm mb-4 fw-bold shadow-sm" onclick="downloadQR()"><i class="bi bi-download"></i> <?= te('QR-Code speichern (.png)') ?></button>
            
            <div class="card border-0 shadow-sm text-start">
                <div class="card-body">
                    <form method="POST" class="m-0">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="send_portal_mail">
                        <input type="hidden" name="contact_id" id="qr_id">
                        <label class="form-label small fw-bold text-primary" style="color: var(--color-primary) !important;"><?= te('Begleittext der E-Mail:') ?></label>
                        <textarea name="mail_text" class="form-control form-control-sm mb-3" rows="4"><?= te('Hier ist Ihr persönlicher Zugang zum Projekt-Portal. Dort können Sie jederzeit den Fortschritt Ihres Projekts oder Dienstleistung einsehen, mitwirken oder Feedback dalassen.') ?></textarea>
                        <button type="submit" class="btn btn-primary w-100 fw-bold"><i class="bi bi-send me-1"></i> <?= te('E-Mail mit Zugangslink senden') ?></button>
                    </form>
                </div>
            </div>
        </div>
    </div></div>
  </div>

  <script>
    // QR Code Logik
    function openQR(url, id, name) {
        document.getElementById('qr_name').innerText = name;
        document.getElementById('qr_id').value = id;
        document.getElementById('qrcode').innerHTML = "";
        new QRCode(document.getElementById('qrcode'), { text: url, width: 160, height: 160, colorDark : "#000000", colorLight : "#ffffff" });
    }
    
    function downloadQR() {
        const img = document.querySelector('#qrcode img');
        if(img) { const l = document.createElement('a'); l.href = img.src; l.download='Portal_QR.png'; l.click(); }
    }
    
    const editModal = new bootstrap.Modal(document.getElementById('editContactModal'));

    function prepareAdd() {
        document.querySelectorAll('#addContactModal input:not([type="hidden"]), #addContactModal textarea').forEach(el => el.value = '');
        document.querySelector('#addContactModal select[name="contact_type"]').value = 'Kunde';
        document.querySelector('#addContactModal input[name="country"]').value = 'Deutschland';
        document.querySelector('#addContactModal input[name="source"]').value = 'Direktkontakt';
    }

    function openEditModal(c) {
        document.getElementById('edit_id').value = c.id;
        document.getElementById('edit_name').value = c.name || '';
        document.getElementById('edit_company').value = c.company || '';
        document.getElementById('edit_email').value = c.email || '';
        document.getElementById('edit_phone').value = c.phone || '';
        document.getElementById('edit_website').value = c.website || '';
        // Leer lassen, wenn kein eigener Satz hinterlegt ist - sonst
        // stuende dort eine 0, und die bedeutet "wird nicht berechnet".
        document.getElementById('edit_hourly_rate').value = (c.hourly_rate === null || c.hourly_rate === undefined) ? '' : c.hourly_rate;
        document.getElementById('edit_street').value = c.street || '';
        document.getElementById('edit_zip').value = c.zip || '';
        document.getElementById('edit_city').value = c.city || '';
        document.getElementById('edit_country').value = c.country || '';
        document.getElementById('edit_vat_id').value = c.vat_id || '';
        // Leerer Wert = "wie das Panel"; die Auswahl hat genau dafuer
        // einen Eintrag mit leerem value.
        document.getElementById('edit_language').value = c.language || '';
        document.getElementById('edit_contact_type').value = c.contact_type || 'Kunde';
        document.getElementById('edit_source').value = c.source || '';
        document.getElementById('edit_notes').value = c.notes || '';
        
        let delBtn = document.getElementById('modalDeleteBtn');
        delBtn.dataset.confirmed = "0";
        delBtn.innerHTML = '<i class="bi bi-trash3-fill"></i> Löschen';
        delBtn.classList.replace('btn-danger', 'btn-outline-danger');
        
        editModal.show();
    }

    function confirmDelete(btn, id) {
        if(btn.dataset.confirmed === "1") {
            document.getElementById('del_form_' + id).submit();
        } else {
            btn.dataset.confirmed = "1";
            btn.classList.replace('text-danger', 'btn-danger');
            btn.classList.remove('btn-icon');
            btn.classList.add('btn', 'btn-sm', 'text-white', 'fw-bold', 'px-2');
            btn.innerHTML = <?= tjs('Sicher?') ?>;
            
            setTimeout(() => { 
                if(btn.parentNode) {
                    btn.dataset.confirmed = "0"; 
                    btn.innerHTML = '<i class="bi bi-trash3-fill" style="font-size:1.2rem;"></i>'; 
                    btn.classList.remove('btn', 'btn-sm', 'btn-danger', 'text-white', 'fw-bold', 'px-2');
                    btn.classList.add('btn-icon', 'text-danger');
                }
            }, 3000);
        }
    }

    function confirmDeleteFromEdit(btn) {
        if(btn.dataset.confirmed === "1") {
            let id = document.getElementById('edit_id').value;
            let form = document.createElement('form');
            form.method = 'POST';
            form.action = 'contacts';
            form.innerHTML = `<input type="hidden" name="action" value="delete_contact"><input type="hidden" name="contact_id" value="${id}">`;
            document.body.appendChild(form);
            form.submit();
        } else {
            btn.dataset.confirmed = "1";
            btn.classList.replace('btn-outline-danger', 'btn-danger');
            btn.innerHTML = <?= tjs('Sicher? Klick noch mal!') ?>;
            
            setTimeout(() => { 
                btn.dataset.confirmed = "0"; 
                btn.classList.replace('btn-danger', 'btn-outline-danger');
                btn.innerHTML = '<i class="bi bi-trash3-fill"></i> Löschen';
            }, 3000);
        }
    }

  </script>
<?php require 'includes/layout_end.php'; ?>