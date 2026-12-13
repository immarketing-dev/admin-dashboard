<?php
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

require_once __DIR__ . '/vendor/autoload.php';

require_once 'config.php';
require_once __DIR__ . '/includes/logging.php';
require_once __DIR__ . '/includes/uptime.php';
require_once __DIR__ . '/includes/mail_log.php';
require_once 'includes/mail_templates.php';
require_once 'includes/auth.php';
require_once 'includes/task_budget.php';
require_once 'includes/filter_state.php';
require_once 'includes/task_members.php';
require_once 'includes/task_links.php';
require_once 'includes/portal_notify.php';
require_once 'includes/users.php';
require_once 'includes/upload_helper.php';
require_once 'includes/view_mode.php';

/**
 * Erreichbarkeit der Kundenwebsites - fuer den Punkt neben dem
 * Projekttitel.
 *
 * Hier stand checkUptime(), die je Projekt EINZELN und NACHEINANDER
 * abfragte, mit fuenf Sekunden Zeitgrenze. Bei zwanzig Projekten mit
 * hinterlegter Adresse waren das im schlechtesten Fall hundert Sekunden
 * Ladezeit - fuer einen farbigen Punkt. Ausserdem fehlte der
 * Demo-Riegel: dort haette der Server ohne Anmeldung beliebige Adressen
 * abgerufen.
 *
 * uptime_messen() gibt dieselbe Auskunft in einem Durchgang: alle
 * Adressen gleichzeitig, hoechstens sechs Sekunden fuer alle zusammen,
 * und mit dem Riegel.
 *
 * @param array<int, ?string> $websites task_id => Adresse
 * @return array<int, ?bool>  task_id => online, null ohne Adresse
 */
function projekt_websites_pruefen(array $websites): array {
    $abzufragen = [];
    foreach ($websites as $task_id => $adresse) {
        $adresse = trim((string) $adresse);
        if ($adresse === '') continue;
        // Ohne Schema nimmt curl die Adresse nicht an.
        if (!preg_match("~^(?:f|ht)tps?://~i", $adresse)) {
            $adresse = 'https://' . $adresse;
        }
        $abzufragen[$task_id] = ['url_link' => $adresse];
    }

    $ergebnis = uptime_messen($abzufragen);

    $aus = [];
    foreach ($websites as $task_id => $adresse) {
        $aus[$task_id] = isset($ergebnis[$task_id])
            ? (bool) $ergebnis[$task_id]['online']
            : null;
    }
    return $aus;
}

// ==========================================
// PROJEKTDATEIEN ALS ZIP
// ==========================================
// Alle Dateien eines Projekts oder eine Auswahl in einem Archiv.
// Reines Lesen, deshalb ein GET - wie der Belegexport in finances.php.
//   tasks?assets_zip=12            alle Dateien von Projekt 12
//   tasks?assets_zip=12&ids=3,7    nur diese (sofern sie zu Projekt 12 gehoeren)
if (isset($_GET['assets_zip'])) {
    require_once __DIR__ . '/includes/asset_archive.php';
    $zip_task_id = (int) $_GET['assets_zip'];

    $zt = $pdo->prepare('SELECT title FROM tasks WHERE id = ? AND deleted_at IS NULL');
    $zt->execute([$zip_task_id]);
    $zip_titel = $zt->fetchColumn();

    $zip_dateien = $zip_titel !== false
        ? projektdateien_auswahl($pdo, $zip_task_id, projektdateien_ids_lesen($_GET['ids'] ?? ''))
        : [];

    if (!$zip_dateien) {
        http_response_code(404);
        header('Content-Type: text/plain; charset=utf-8');
        echo t('Keine Dateien gefunden.');
        exit();
    }

    @set_time_limit(300);
    $zip_vermisst = [];
    $zip_archiv   = projektdateien_archiv($zip_dateien, __DIR__, $zip_vermisst);

    if ($zip_archiv === null) {
        // Ohne die Erweiterung zip laedt die Oberflaeche die Dateien
        // einzeln; hierher kommt nur, wer die Adresse von Hand aufruft -
        // oder wenn keine der Dateien mehr auf der Platte liegt.
        http_response_code(projektdateien_zip_moeglich() ? 404 : 501);
        header('Content-Type: text/plain; charset=utf-8');
        echo projektdateien_zip_moeglich()
            ? t('Keine Dateien gefunden.')
            : t('Diese Installation kann keine ZIP-Archive erzeugen (PHP-Erweiterung zip fehlt).');
        exit();
    }

    if ($zip_vermisst) {
        log_event($pdo, 'ASSET_EXPORT', count($zip_vermisst) . " Datei(en) fehlten beim ZIP-Export von Projekt $zip_task_id auf der Platte.");
    }

    while (ob_get_level() > 0) { ob_end_clean(); }
    $zip_name = projektdateien_archiv_dateiname((string) $zip_titel);
    header('Content-Type: application/zip');
    header('Content-Disposition: attachment; filename="' . preg_replace('/[^\x20-\x7E]/', '_', $zip_name) . '"'
         . "; filename*=UTF-8''" . rawurlencode($zip_name));
    header('Content-Length: ' . filesize($zip_archiv));
    header('Cache-Control: private, no-store, max-age=0');
    header('X-Content-Type-Options: nosniff');
    readfile($zip_archiv);
    @unlink($zip_archiv);
    exit();
}

// ==========================================
// AKTIONEN (TIMER, CRUD & AJAX UPLOADS)
// ==========================================
if (isset($_POST['ajax_action'])) {
    csrf_check();
    $task_id = (int) ($_POST['task_id'] ?? 0);
    
    if ($_POST['ajax_action'] === 'start_timer') {
        $pdo->prepare("UPDATE tasks SET is_timer_running = 1, timer_start = NOW() WHERE id = ?")->execute([$task_id]);
        echo "STARTED"; exit();
    }
    
    if ($_POST['ajax_action'] === 'stop_timer') {
        $stmt = $pdo->prepare("SELECT timer_start FROM tasks WHERE deleted_at IS NULL AND id = ?"); $stmt->execute([$task_id]);
        $start = $stmt->fetchColumn();
        if ($start) {
            $minutes = round(abs(time() - strtotime($start)) / 60);
            if ($minutes > 0) {
                $pdo->prepare("INSERT INTO time_entries (task_id, duration_minutes, note, user_id) VALUES (?, ?, 'Timer', ?)")
                    ->execute([$task_id, $minutes, log_user_id()]);
            }
            $pdo->prepare("UPDATE tasks SET is_timer_running = 0, timer_start = NULL WHERE id = ?")->execute([$task_id]);
        }
        echo "STOPPED"; exit();
    }
    
    // AJAX Upload direkt aus dem Modal (Gibt HTML für die Liste zurück!)
    if ($_POST['ajax_action'] === 'admin_upload_asset') {
        $html_response = "";
        if (!empty($_FILES['admin_assets']['name'][0])) {
            $upload_dir = 'uploads/client_assets/';
            if (!is_dir($upload_dir)) mkdir($upload_dir, 0755, true);

            // Die Namen sammeln: eine Mail fuer den Vorgang, nicht eine
            // je Datei. Wer zehn Dateien in einem Zug hochlaedt, meint
            // eine Lieferung.
            $hochgeladen = [];

            foreach ($_FILES['admin_assets']['tmp_name'] as $key => $tmp_name) {
                $file_name = $_FILES['admin_assets']['name'][$key];
                $file_size = $_FILES['admin_assets']['size'][$key];
                if (!$tmp_name) continue;

                $err = validate_upload($tmp_name, $file_name, $file_size);
                if ($err) {
                    $html_response .= '<div class="text-danger small mb-1"><i class="bi bi-x-circle"></i> ' . $err . '</div>';
                    continue;
                }

                $safe_name = safe_filename($file_name);
                $path      = $upload_dir . $safe_name;

                if (move_uploaded_file($tmp_name, $path)) {
                    $pdo->prepare("INSERT INTO client_assets (task_id, file_name, file_path, dashboard_seen, uploaded_by) VALUES (?, ?, ?, 1, 'admin')")
                        ->execute([$task_id, $file_name, $path]);
                    $asset_id = $pdo->lastInsertId();
                    $hochgeladen[] = $file_name;

                    $badge          = '<span class="badge bg-primary me-2" style="font-size:9px; padding:3px 5px;">Admin</span>';
                    // Der Link geht ueber file.php: uploads/client_assets/ ist
                    // per .htaccess gesperrt, ein direkter Pfad lief ins Leere.
                    $_aid  = (int) $asset_id;
                    $_name = htmlspecialchars($file_name, ENT_QUOTES);
                    $html_response .= '<div class="asset-row d-flex justify-content-between align-items-center mb-1 bg-surface p-2 rounded border small shadow-sm" data-asset-id="' . $_aid . '" data-asset-name="' . $_name . '"><span class="text-truncate d-flex align-items-center" style="max-width: 70%;">' . $badge . ' <button type="button" class="btn btn-link p-0 text-start text-truncate text-reset asset-preview-link">' . $_name . '</button></span><div class="d-flex gap-2"><button type="button" class="btn btn-link text-secondary p-0 shadow-none asset-preview-link"><i class="bi bi-eye"></i></button><a href="file?type=asset&amp;id=' . $_aid . '&amp;dl=1" download><i class="bi bi-download"></i></a><button type="button" class="btn btn-link text-danger p-0 shadow-none" onclick="openDeleteAssetModal(' . $_aid . ')"><i class="bi bi-trash"></i></button></div></div>';
                }
            }
            log_event($pdo, 'ASSET_ADDED', "Admin hat neue Dateien zu Projekt #$task_id hochgeladen.");

            if ($hochgeladen) {
                $_t = $pdo->prepare("SELECT title FROM tasks WHERE deleted_at IS NULL AND id = ?");
                $_t->execute([$task_id]);
                portal_benachrichtigen($pdo, 'asset_upload', $task_id, [
                    'projekt' => (string) $_t->fetchColumn(),
                    'dateien' => implode("\n", $hochgeladen),
                ]);
            }
        }
        echo $html_response; exit();
    }

    if ($_POST['ajax_action'] === 'add_admin_ms_comment') {
        header('Content-Type: application/json');
        $ms_id  = (int)($_POST['milestone_id'] ?? 0);
        $msg    = trim($_POST['message'] ?? '');
        if (!$ms_id || $msg === '') { echo json_encode(['ok'=>false]); exit(); }
        $_cs = setting('company_short', COMPANY_SHORT);
        $pdo->prepare("INSERT INTO milestone_comments (milestone_id, author, author_name, message, admin_seen) VALUES (?, 'admin', ?, ?, 1)")
            ->execute([$ms_id, $_cs, $msg]);
        $new_id = (int)$pdo->lastInsertId();

        // Vor der Antwort an den Browser: portal_benachrichtigen() wirft
        // nicht, ein Mailfehler verschluckt die Rueckmeldung also nicht.
        $_ms = $pdo->prepare("SELECT m.title AS ms_titel, t.id AS task_id, t.title AS projekt
                                FROM task_milestones m
                                JOIN tasks t ON t.id = m.task_id
                               WHERE m.id = ? AND t.deleted_at IS NULL");
        $_ms->execute([$ms_id]);
        if ($_z = $_ms->fetch(PDO::FETCH_ASSOC)) {
            portal_benachrichtigen($pdo, 'milestone_comment', (int) $_z['task_id'], [
                'projekt'     => (string) $_z['projekt'],
                'meilenstein' => (string) $_z['ms_titel'],
                'nachricht'   => $msg,
            ]);
        }

        echo json_encode(['ok'=>true, 'id'=>$new_id, 'author_name'=>$_cs, 'message'=>$msg, 'created_at'=>date('d.m.Y H:i')]);
        exit();
    }
}

if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['action'])) {
    csrf_check();
    $action = $_POST['action'];
    
    // Auf wen wartet dieser Schritt? Leer heisst: nicht festgelegt.
    if ($action === 'set_waiting_on') {
        $ms_id = (int)($_POST['milestone_id'] ?? 0);
        $wert  = $_POST['waiting_on'] ?? '';
        if (!in_array($wert, ['', 'us', 'them'], true)) $wert = '';
        $pdo->prepare("UPDATE task_milestones SET waiting_on = ? WHERE id = ?")->execute([$wert, $ms_id]);
        log_event($pdo, 'MILESTONE_WAITING', "Zuständigkeit für Schritt $ms_id: " . ($wert ?: 'offen') . '.');
        filter_redirect('tasks');
    }

    // Antwort in der Projekt-Diskussion. author_contact_id bleibt NULL -
    // daran erkennt das Portal, dass der Beitrag von uns kommt.
    if ($action === 'add_project_reply') {
        $t_id = (int)($_POST['task_id'] ?? 0);
        $msg  = trim($_POST['message'] ?? '');
        if ($t_id > 0 && $msg !== '') {
            $pdo->prepare("INSERT INTO project_comments (task_id, author_contact_id, author_name, message, admin_seen)
                           VALUES (?, NULL, ?, ?, 1)")
                ->execute([$t_id, setting('company_short', COMPANY_SHORT), $msg]);
            log_event($pdo, 'PROJECT_REPLY', "Antwort im Austausch zu Projekt $t_id.");

            // Alle Beteiligten erfahren davon. Vorher stand die Antwort
            // im Portal und niemand wusste es - wer wartete, musste
            // zufaellig hineinschauen.
            $_t = $pdo->prepare("SELECT title FROM tasks WHERE deleted_at IS NULL AND id = ?");
            $_t->execute([$t_id]);
            portal_benachrichtigen($pdo, 'project_reply', $t_id, [
                'projekt'   => (string) $_t->fetchColumn(),
                'nachricht' => $msg,
            ]);
        }
        filter_redirect('tasks');
    }

    // Beim Aufruf der Seite gelten die Beitraege als gesehen.
    // ── Beteiligte am Projekt ───────────────────────────────────────
    // Seit Migration 5 kann ein Projekt mehrere Kontakte haben. Jeder
    // Beteiligte sieht es in seinem eigenen Portal - mit eigenem Link
    // und eigener PIN.
    // Das Fenster sendet die vollstaendige Auswahl, nicht einzelne
    // Aenderungen: mit Kaestchen gibt es kein "hinzufuegen" und
    // "entfernen" mehr, sondern nur noch einen Stand.
    if ($action === 'set_task_contacts') {
        $t_id = (int)($_POST['task_id'] ?? 0);
        if ($t_id > 0) {
            // Der Hauptansprechpartner steht am Projekt, nicht im Formular -
            // er laesst sich hier nicht abwaehlen.
            $h = $pdo->prepare("SELECT contact_id FROM tasks WHERE deleted_at IS NULL AND id = ?");
            $h->execute([$t_id]);
            $haupt = (int)$h->fetchColumn();

            $vorher = $pdo->prepare("SELECT COUNT(*) FROM task_contacts WHERE task_id = ?");
            $vorher->execute([$t_id]);
            $anzahl_vorher = (int)$vorher->fetchColumn();

            task_members_abgleichen($pdo, $t_id, $haupt, (array)($_POST['member_ids'] ?? []));

            // Zustaendige im selben Fenster, zweiter Reiter. Der Lead
            // steht am Projekt (assigned_user_id) und laesst sich hier
            // nicht abwaehlen - wie der Hauptansprechpartner.
            $l = $pdo->prepare("SELECT assigned_user_id FROM tasks WHERE deleted_at IS NULL AND id = ?");
            $l->execute([$t_id]);
            task_users_abgleichen($pdo, $t_id, (int) $l->fetchColumn(), (array) ($_POST['user_ids'] ?? []));

            $nachher = $pdo->prepare("SELECT COUNT(*) FROM task_contacts WHERE task_id = ?");
            $nachher->execute([$t_id]);
            log_event($pdo, 'TASK_CONTACTS_SET',
                "Beteiligte an Projekt $t_id gesetzt: $anzahl_vorher → " . (int)$nachher->fetchColumn() . " Person(en).");
        }
        filter_redirect('tasks');
    }

    if ($action === 'add_manual_time') {
        $mins = (int)$_POST['minutes'];
        $t_id = (int) ($_POST['task_id'] ?? 0);
        if($mins > 0 && $t_id > 0) {
            log_event($pdo, 'TIME_MANUAL', "Zeit manuell erfasst: $mins Minuten für Projekt $t_id.");
            $pdo->prepare("INSERT INTO time_entries (task_id, duration_minutes, note, user_id) VALUES (?, ?, 'Manuell nachgetragen', ?)")
                ->execute([$t_id, $mins, log_user_id()]);
        }
    }
    elseif ($action === 'edit_task') {
        $title = trim($_POST['title']);
        $task_id = (int) ($_POST['task_id'] ?? 0);
        
        $pdo->prepare("UPDATE tasks SET title=?, category=?, description=?, contact_id=?, start_date=?, deadline=?, budget_amount=? WHERE id=?")
            ->execute([$title, trim($_POST['category']), trim($_POST['description']), $_POST['contact_id'] ?: null, $_POST['start_date'] ?: null, $_POST['deadline'] ?: null, budget_eingabe($_POST['budget_amount'] ?? null), $task_id]);
            
        // Beteiligte abgleichen - dieselbe Funktion wie im Fenster
        // "Beteiligte am Projekt", damit beide Wege dasselbe tun.
        task_members_abgleichen($pdo, (int)$task_id, (int)($_POST['contact_id'] ?? 0),
                                (array)($_POST['member_ids'] ?? []));

        $zust_vorher = (int) $pdo->query("SELECT COUNT(*) FROM task_users WHERE task_id = " . (int) $task_id)->fetchColumn();
        task_users_abgleichen($pdo, (int) $task_id, (int) ($_POST['lead_user_id'] ?? 0), (array) ($_POST['user_ids'] ?? []));
        $zust_nachher = (int) $pdo->query("SELECT COUNT(*) FROM task_users WHERE task_id = " . (int) $task_id)->fetchColumn();
        if ($zust_vorher !== $zust_nachher) {
            log_event($pdo, 'TASK_USERS_SET', "Zuständige an Projekt $task_id gesetzt: $zust_vorher → $zust_nachher Person(en).");
        }

        $links_vorher = (int) $pdo->query("SELECT COUNT(*) FROM task_links WHERE task_id = " . (int) $task_id)->fetchColumn();
        task_links_abgleichen($pdo, (int) $task_id, task_links_aus_formular($_POST));
        $links_nachher = (int) $pdo->query("SELECT COUNT(*) FROM task_links WHERE task_id = " . (int) $task_id)->fetchColumn();
        if ($links_vorher !== $links_nachher) {
            log_event($pdo, 'TASK_LINKS_SET', "Verknüpfungen von Projekt $task_id gesetzt: $links_vorher → $links_nachher.");
        }

        // Fallback Upload (Falls jemand ohne JS hochlädt)
        if (!empty($_FILES['admin_assets']['name'][0])) {
            $upload_dir = 'uploads/client_assets/';
            if (!is_dir($upload_dir)) mkdir($upload_dir, 0755, true);
            $hochgeladen = [];

            foreach ($_FILES['admin_assets']['tmp_name'] as $key => $tmp_name) {
                $file_name = basename($_FILES['admin_assets']['name'][$key]);
                $file_size = $_FILES['admin_assets']['size'][$key];
                if ($tmp_name) {
                    // Auch dieser Fallback-Pfad (ohne JS) muss durch validate_upload()
                    // laufen - sonst waere er ein ungeprueftes Upload-Schlupfloch
                    // (z.B. fuer SVG mit eingebettetem Script) am MIME-/Endungs-Check
                    // vorbei, den der AJAX-Upload weiter oben in dieser Datei nutzt.
                    $err = validate_upload($tmp_name, $file_name, $file_size);
                    if ($err) continue;

                    $safe_name = safe_filename($file_name);
                    $path = $upload_dir . $safe_name;

                    if (move_uploaded_file($tmp_name, $path)) {
                        $pdo->prepare("INSERT INTO client_assets (task_id, file_name, file_path, dashboard_seen, uploaded_by) VALUES (?, ?, ?, 1, 'admin')")
                            ->execute([$task_id, $file_name, $path]);
                        $hochgeladen[] = $file_name;
                    }
                }
            }

            // Derselbe Hinweis wie beim Upload ueber JavaScript: eine
            // Mail fuer den Vorgang, nicht eine je Datei.
            if ($hochgeladen) {
                portal_benachrichtigen($pdo, 'asset_upload', (int) $task_id, [
                    'projekt' => $title,
                    'dateien' => implode("
", $hochgeladen),
                ]);
            }
        }
        
        log_event($pdo, 'TASK_EDITED', "Projekt '". $title ."' wurde aktualisiert.");
    }
    elseif ($action === 'add_task') {
        $title = trim($_POST['title']);
        $pdo->prepare("INSERT INTO tasks (title, category, description, status, contact_id, start_date, deadline, budget_amount) VALUES (?, ?, ?, 'In Bearbeitung', ?, ?, ?, ?)")
            ->execute([$title, trim($_POST['category']), trim($_POST['description']), $_POST['contact_id'] ?: null, $_POST['start_date'] ?: null, $_POST['deadline'] ?: null, budget_eingabe($_POST['budget_amount'] ?? null)]);
        $neu_id = (int) $pdo->lastInsertId();

        // Beteiligte, Zustaendige und Verknuepfungen gleich beim Anlegen.
        // Bis hierher fehlte der erste Aufruf: ein neues Projekt stand
        // nicht in task_contacts und war im Portal unsichtbar, bis jemand
        // es einmal bearbeitete.
        task_members_abgleichen($pdo, $neu_id, (int) ($_POST['contact_id'] ?? 0), (array) ($_POST['member_ids'] ?? []));
        task_users_abgleichen($pdo, $neu_id, (int) ($_POST['lead_user_id'] ?? 0), (array) ($_POST['user_ids'] ?? []));
        task_links_abgleichen($pdo, $neu_id, task_links_aus_formular($_POST));

        log_event($pdo, 'TASK_ADDED', "Neues Projekt '". $title ."' wurde angelegt.");
    }
    elseif ($action === 'delete_task') { 
        $stmt = $pdo->prepare("SELECT title FROM tasks WHERE deleted_at IS NULL AND id = ?");
        $stmt->execute([(int) $_POST['task_id']]);
        $del_title = $stmt->fetchColumn();

        // Papierkorb statt Sofortloeschung: der Datensatz verschwindet aus
        // allen Ansichten, bleibt aber 30 Tage wiederherstellbar.
        $pdo->prepare("UPDATE tasks SET deleted_at = NOW() WHERE id = ? AND deleted_at IS NULL")->execute([(int)$_POST['task_id']]); 
        if($del_title) {
            log_event($pdo, 'TASK_DELETED', "Projekt '". $del_title ."' wurde gelöscht.");
        }
    }
    elseif ($action === 'delete_asset') {
        $stmt = $pdo->prepare("SELECT file_name, file_path FROM client_assets WHERE id = ?"); $stmt->execute([(int) $_POST['asset_id']]);
        $file = $stmt->fetch(); 
        if($file) { 
            @unlink($file['file_path']); 
            $pdo->prepare("DELETE FROM client_assets WHERE id = ?")->execute([(int) $_POST['asset_id']]); 
            log_event($pdo, 'ASSET_DELETED', "Datei " . $file['file_name'] . " wurde gelöscht.");
        }
    }
    elseif ($action === 'add_milestone') {
        $pdo->prepare("INSERT INTO task_milestones (task_id, title) VALUES (?, ?)")->execute([(int) $_POST['task_id'], trim($_POST['milestone_title'])]);
        log_event($pdo, 'MILESTONE_ADDED', "Meilenstein '".trim($_POST['milestone_title'])."' zu Projekt #".(int)$_POST['task_id']." hinzugefügt.");
    }
    elseif ($action === 'toggle_milestone') {
        $ms_id = (int)$_POST['milestone_id'];

        // Aktuellen Zustand lesen, bevor wir toggeln
        $ms_row = $pdo->prepare("SELECT m.is_completed, m.title, m.task_id, t.title AS task_title, c.email AS c_email, c.name AS c_name, c.portal_token, c.language AS c_language
            FROM task_milestones m
            JOIN tasks t ON m.task_id = t.id
            LEFT JOIN contacts c ON t.contact_id = c.id
            WHERE m.id = ?");
        $ms_row->execute([$ms_id]);
        $ms = $ms_row->fetch(PDO::FETCH_ASSOC);

        $pdo->prepare("UPDATE task_milestones SET is_completed = NOT is_completed WHERE id = ?")->execute([$ms_id]);
        if ($ms) {
            $action_type = (int)$ms['is_completed'] === 0 ? 'MILESTONE_COMPLETED' : 'MILESTONE_REOPENED';
            log_event($pdo, $action_type, "Meilenstein '{$ms['title']}' in Projekt '{$ms['task_title']}' ".((int)$ms['is_completed']===0?'abgeschlossen':'wieder geöffnet').".");
        }

        // Nur bei Abschluss (0-1) und wenn im Dialog "Ja" gewaehlt wurde.
        // Frueher ging die Mail an tasks.contact_id - seit ein Projekt
        // mehrere Beteiligte haben kann, erfuhr der Rest nichts.
        if ($ms && (int)$ms['is_completed'] === 0 && ($_POST['notify_client'] ?? '0') === '1') {
            $anzahl = portal_benachrichtigen($pdo, 'milestone', (int) $ms['task_id'], [
                'projekt'     => (string) $ms['task_title'],
                'meilenstein' => (string) $ms['title'],
            ]);
            if ($anzahl > 0) {
                log_event($pdo, 'MILESTONE_MAIL',
                    "Meilenstein-E-Mail an $anzahl Beteiligte gesendet: {$ms['title']}");
            }
        }
    }
    elseif ($action === 'delete_milestone') {
        $ms_del = $pdo->prepare("SELECT title FROM task_milestones WHERE id=?");
        $ms_del->execute([(int)$_POST['milestone_id']]);
        $ms_del_title = $ms_del->fetchColumn();
        $pdo->prepare("DELETE FROM task_milestones WHERE id = ?")->execute([(int) $_POST['milestone_id']]);
        log_event($pdo, 'MILESTONE_DELETED', "Meilenstein '".($ms_del_title?:'#'.$_POST['milestone_id'])."' gelöscht.");
    }
    elseif ($action === 'update_task_status') { 
        $pdo->prepare("UPDATE tasks SET status = ? WHERE id = ?")->execute([$_POST['status'], (int) $_POST['task_id']]); 
        log_event($pdo, 'TASK_STATUS', "Task ID #".$_POST['task_id']." Status geändert auf: ".$_POST['status']);
    }
    
    filter_redirect('tasks');
}

// ==========================================
// FILTER & DATEN LADEN
// ==========================================
$search_query = isset($_GET['q']) ? trim($_GET['q']) : '';
$filter_status = isset($_GET['status']) ? $_GET['status'] : 'all';
$filter_category = isset($_GET['category']) ? $_GET['category'] : 'all';
$filter_contact = isset($_GET['contact']) ? $_GET['contact'] : 'all';
// Karten oder Liste - vor jeder Ausgabe, weil die Wahl als Cookie gespeichert wird.
$ansicht = ansicht_lesen('tasks');
$sort_by = isset($_GET['sort']) ? $_GET['sort'] : 'deadline_asc';
$filter_month = isset($_GET['start_month']) ? $_GET['start_month'] : 'all'; 
$filter_created = isset($_GET['created']) ? $_GET['created'] : 'all'; 
$filter_deadline = isset($_GET['deadline_filter']) ? $_GET['deadline_filter'] : 'all';
$filter_user = isset($_GET['user']) ? $_GET['user'] : 'all';

$available_months = $pdo->query("SELECT DISTINCT DATE_FORMAT(start_date, '%Y-%m') as ym FROM tasks WHERE deleted_at IS NULL AND start_date IS NOT NULL AND start_date != '0000-00-00' ORDER BY ym DESC")->fetchAll(PDO::FETCH_COLUMN);

$sql = "SELECT t.*, c.name AS contact_name, c.email AS contact_email, c.website AS contact_website, c.street, c.zip, c.city, c.company
        FROM tasks t LEFT JOIN contacts c ON t.contact_id = c.id WHERE t.deleted_at IS NULL AND 1=1";
$params = [];

if ($search_query !== '') { $sql .= " AND (t.title LIKE ? OR t.description LIKE ?)"; $params[] = "%$search_query%"; $params[] = "%$search_query%"; }
if ($filter_status !== 'all') { $sql .= " AND t.status = ?"; $params[] = $filter_status; }
if ($filter_category !== 'all') { $sql .= " AND t.category = ?"; $params[] = $filter_category; }
// Beteiligt heisst beteiligt: der Filter greift ueber task_contacts,
// nicht nur ueber den Hauptansprechpartner. Wer als Partner an einem
// Projekt mitwirkt, fand es hier sonst nie.
if ($filter_contact !== 'all') {
    $sql .= " AND EXISTS (SELECT 1 FROM task_contacts tc WHERE tc.task_id = t.id AND tc.contact_id = ?)";
    $params[] = (int) $filter_contact;
}
if ($filter_user !== 'all') {
    $sql .= " AND EXISTS (SELECT 1 FROM task_users tu WHERE tu.task_id = t.id AND tu.user_id = ?)";
    $params[] = (int) $filter_user;
}

if ($filter_month !== 'all') {
    $sql .= " AND DATE_FORMAT(t.start_date, '%Y-%m') = ?";
    $params[] = $filter_month;
}

// 'created' heisst der Parameter, gefiltert wird aber nach dem
// Startdatum - so steht es auch am Feld ("Start egal"). Der Name
// bleibt, weil er in gespeicherten Filtern und Lesezeichen steht.
if ($filter_created === '7') { $sql .= " AND t.start_date >= DATE_SUB(CURDATE(), INTERVAL 7 DAY) AND t.start_date <= CURDATE()"; }
if ($filter_created === '30') { $sql .= " AND t.start_date >= DATE_SUB(CURDATE(), INTERVAL 30 DAY) AND t.start_date <= CURDATE()"; }

if ($filter_deadline === 'overdue') { $sql .= " AND t.deadline IS NOT NULL AND t.deadline < CURDATE() AND t.status != 'Erledigt'"; }
if ($filter_deadline === '7') { $sql .= " AND t.deadline IS NOT NULL AND t.deadline BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 7 DAY)"; }
if ($filter_deadline === '30') { $sql .= " AND t.deadline IS NOT NULL AND t.deadline BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 30 DAY)"; }

$sql .= ($sort_by === 'newest') ? " ORDER BY t.created_at DESC" : " ORDER BY CASE WHEN t.status IN ('Erledigt','Storniert') THEN 1 ELSE 0 END, t.deadline ASC";

$stmt = $pdo->prepare($sql); $stmt->execute($params); $tasks = $stmt->fetchAll(PDO::FETCH_ASSOC);
$all_categories = $pdo->query("SELECT DISTINCT category FROM tasks WHERE deleted_at IS NULL AND category IS NOT NULL AND category != ''")->fetchAll(PDO::FETCH_COLUMN);
// Wert der erfassten Zeit je Projekt - die Zahl, gegen die das Budget
// steht. Eine Abfrage fuer die Seite, nicht eine je Karte.
$budget_verbrauch = budget_verbrauch_je_projekt($pdo, (float) setting('default_hourly_rate', '60'));

$all_contacts = $pdo->query("SELECT * FROM contacts WHERE deleted_at IS NULL ORDER BY name ASC")->fetchAll(PDO::FETCH_ASSOC);

// Projekt-Diskussion je Projekt - in einer Abfrage.
$project_talk = [];
if (!empty($tasks)) {
    $tids = array_column($tasks, 'id');
    $in2  = implode(',', array_fill(0, count($tids), '?'));
    $tst  = $pdo->prepare("SELECT * FROM project_comments WHERE task_id IN ($in2) ORDER BY created_at ASC");
    $tst->execute($tids);
    foreach ($tst->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $project_talk[$row['task_id']][] = $row;
    }
    // Als gesehen markieren, sobald die Seite sie zeigt.
    $pdo->prepare("UPDATE project_comments SET admin_seen = 1
                   WHERE admin_seen = 0 AND author_contact_id IS NOT NULL AND task_id IN ($in2)")
        ->execute($tids);
}

// Beteiligte je Projekt - in einer Abfrage, nicht je Karte einzeln.
$task_members = [];
if (!empty($tasks)) {
    $ids = array_column($tasks, 'id');
    $in  = implode(',', array_fill(0, count($ids), '?'));
    $mst = $pdo->prepare("SELECT tc.task_id, tc.contact_id, tc.role, c.name, c.company, c.contact_type,
                                 c.portal_token
                          FROM task_contacts tc
                          JOIN contacts c ON c.id = tc.contact_id
                          WHERE tc.task_id IN ($in) AND c.deleted_at IS NULL
                          ORDER BY tc.role = 'owner' DESC, c.name ASC");
    $mst->execute($ids);
    foreach ($mst->fetchAll(PDO::FETCH_ASSOC) as $m) {
        $task_members[$m['task_id']][] = $m;
    }
}

// Zustaendige je Projekt - eine Abfrage fuer die Seite.
$task_users = [];
if (!empty($tasks)) {
    $ids = array_column($tasks, 'id');
    $in  = implode(',', array_fill(0, count($ids), '?'));
    $ust = $pdo->prepare("SELECT tu.task_id, tu.user_id, tu.role, u.name, u.email, u.is_active
                          FROM task_users tu
                          JOIN users u ON u.id = tu.user_id
                          WHERE tu.task_id IN ($in)
                          ORDER BY tu.role = 'lead' DESC, u.name ASC");
    $ust->execute($ids);
    foreach ($ust->fetchAll(PDO::FETCH_ASSOC) as $u) {
        $u['name'] = benutzer_anzeige($u);
        unset($u['email']);
        $task_users[$u['task_id']][] = $u;
    }
}

// Verknuepfungen je Projekt, beide Richtungen.
$task_links = !empty($tasks) ? task_links_laden($pdo, array_column($tasks, 'id')) : [];

// Fuer die Fenster: alle Benutzer (auch abgeschaltete, damit eine
// bestehende Zuordnung sichtbar bleibt) und alle Projekte fuer die
// Verknuepfungsauswahl.
$alle_benutzer = benutzer_liste($pdo);
$alle_projekte = $pdo->query("SELECT id, title, start_date, contact_id, deleted_at FROM tasks
                              WHERE deleted_at IS NULL
                              ORDER BY start_date DESC, title ASC")->fetchAll(PDO::FETCH_ASSOC);
$kontakte_nach_id = array_column($all_contacts, null, 'id');

// Batch-Abfragen statt N+1 Queries pro Task
$task_ids = array_column($tasks, 'id');
$milestones_map = [];
$assets_map = [];
$time_map = [];
// Ausserhalb des Batch-Blocks, damit beides auch dann steht, wenn die
// Liste leer ist - die Kartenschleife greift sonst auf Undefiniertes zu.
$unbilled_map = [];

// Die naechste fortlaufende Rechnungsnummer fuer das Rechnungsfenster.
// Endgueltig vergeben wird sie in invoice.php; dieser Wert ist die
// Anzeige, damit im Browser keine zweite Nummernserie entsteht.
require_once __DIR__ . '/includes/numbering.php';
$next_inv_number = next_invoice_number($pdo);

if (!empty($task_ids)) {
    $ph = implode(',', array_fill(0, count($task_ids), '?'));

    $ms_stmt = $pdo->prepare("SELECT * FROM task_milestones WHERE task_id IN ($ph) ORDER BY created_at ASC");
    $ms_stmt->execute($task_ids);
    foreach ($ms_stmt->fetchAll() as $ms) {
        $milestones_map[$ms['task_id']][] = $ms;
    }

    $as_stmt = $pdo->prepare("SELECT * FROM client_assets WHERE task_id IN ($ph) ORDER BY uploaded_at DESC");
    $as_stmt->execute($task_ids);
    foreach ($as_stmt->fetchAll() as $a) {
        $assets_map[$a['task_id']][] = $a;
    }

    $te_stmt = $pdo->prepare("SELECT task_id, COALESCE(SUM(duration_minutes), 0) as total FROM time_entries WHERE task_id IN ($ph) GROUP BY task_id");
    $te_stmt->execute($task_ids);
    foreach ($te_stmt->fetchAll() as $t) {
        $time_map[$t['task_id']] = (int)$t['total'];
    }

    // Noch nicht abgerechnete Zeiten, getrennt von der Gesamtzeit: der
    // Rechnungsknopf uebernahm bisher ALLE erfassten Stunden, auch die
    // laengst bezahlten. Wer zweimal abrechnete, stellte beim zweiten Mal
    // die erste Rechnung gleich mit.
    $ub_stmt = $pdo->prepare(
        "SELECT task_id, id, duration_minutes FROM time_entries
          WHERE task_id IN ($ph) AND billed_at IS NULL
          ORDER BY created_at ASC, id ASC"
    );
    $ub_stmt->execute($task_ids);
    foreach ($ub_stmt->fetchAll(PDO::FETCH_ASSOC) as $z) {
        $tid = (int) $z['task_id'];
        if (!isset($unbilled_map[$tid])) $unbilled_map[$tid] = ['minuten' => 0, 'ids' => []];
        $unbilled_map[$tid]['minuten'] += (int) $z['duration_minutes'];
        $unbilled_map[$tid]['ids'][]    = (int) $z['id'];
    }

    // Batch-load milestone IDs for comment loading
    $all_ms_ids = [];
    foreach ($milestones_map as $ms_list) {
        foreach ($ms_list as $ms_item) { $all_ms_ids[] = (int)$ms_item['id']; }
    }
    $ms_comments_map = [];
    if (!empty($all_ms_ids)) {
        $ms_ph = implode(',', array_fill(0, count($all_ms_ids), '?'));
        try {
            $com_stmt = $pdo->prepare("SELECT * FROM milestone_comments WHERE milestone_id IN ($ms_ph) ORDER BY created_at ASC");
            $com_stmt->execute($all_ms_ids);
            foreach ($com_stmt->fetchAll(PDO::FETCH_ASSOC) as $com) {
                $ms_comments_map[$com['milestone_id']][] = $com;
            }
            // Mark all client comments as seen
            $pdo->prepare("UPDATE milestone_comments SET admin_seen=1 WHERE milestone_id IN ($ms_ph) AND author='client' AND admin_seen=0")
                ->execute($all_ms_ids);
        } catch (PDOException $e) {
            error_log('Meilenstein-Kommentare als gelesen zu markieren schlug fehl: '
                . $e->getMessage());
        }
    }
}

$now = new DateTime();
$now->setTime(0, 0, 0);

// Die Erreichbarkeit aller Kundenwebsites in EINEM Durchgang, vor der
// Schleife. Vorher fragte jede Runde einzeln ab und wartete bis zu
// fuenf Sekunden - bei zwanzig Projekten also bis zu hundert.
$website_status = projekt_websites_pruefen(
    array_column($tasks, 'contact_website', 'id')
);

foreach ($tasks as &$task) {
    $raw_milestones = $milestones_map[$task['id']] ?? [];
    foreach ($raw_milestones as &$ms_item) {
        $ms_item['comments'] = $ms_comments_map[$ms_item['id']] ?? [];
    }
    unset($ms_item);
    $task['milestones'] = $raw_milestones;
    $task['assets']     = $assets_map[$task['id']] ?? [];
    $task['tracked_minutes'] = $time_map[$task['id']] ?? 0;
    $total = count($task['milestones']); $done = 0; foreach($task['milestones'] as $m) if($m['is_completed']) $done++;
    $task['progress'] = $total > 0 ? round(($done / $total) * 100) : 0;
    $task['is_online'] = $website_status[$task['id']] ?? null;

    if (!empty($task['start_date']) && strpos($task['start_date'], '0000') === false) {
        $start_d = new DateTime($task['start_date']);
        $start_d->setTime(0, 0, 0);
        $diff_start = $now->diff($start_d);
        $diff_days_start = (int)$diff_start->format('%R%a'); 
        
        if ($diff_days_start == 0) {
            $task['start_text'] = t('Start: Heute');
        } elseif ($diff_days_start == -1) {
            $task['start_text'] = t('Start: Gestern');
        } elseif ($diff_days_start == 1) {
            $task['start_text'] = t('Start: Morgen');
        } elseif ($diff_days_start < -1) {
            $task['start_text'] = t('Start: vor %d T.', abs($diff_days_start));
        } else {
            $task['start_text'] = t('Start: in %d T.', $diff_days_start);
        }
    } else {
        $task['start_text'] = t('Start: unbekannt');
    }
    
    if ($task['deadline']) {
        $deadline = new DateTime($task['deadline']);
        $deadline->setTime(0, 0, 0);
        $diff = $now->diff($deadline);
        $task['days_until_deadline'] = (int)$diff->format('%R%a'); 
    } else {
        $task['days_until_deadline'] = null;
    }
}
unset($task);

// Aus includes/i18n.php, damit die Liste nicht mehrfach im
// Projekt steht. Uebersetzt wird sie an der Ausgabestelle mit
// datenwert().
$german_months = monatsnamen();

$page_title   = 'Aufgaben & Projekte';
$page_heading = 'Projekte & Aufgaben';
$current_page = basename($_SERVER['SCRIPT_NAME']);
$header_actions = '
      <div class="d-flex gap-2 align-items-center">
          ' . ansicht_umschalter('tasks', $ansicht) . '
          <a href="board" class="btn btn-outline-primary btn-sm fw-bold"><i class="bi bi-kanban"></i> <span class="btn-label">' . te('Boardansicht') . '</span></a>
          <button class="btn btn-primary btn-sm fw-bold" data-bs-toggle="modal" data-bs-target="#addTaskModal"><i class="bi bi-plus-lg"></i> ' . te('Neues Projekt') . '</button>
      </div>';
$extra_head = <<<'CSS'
  <style>
      .ms-comment-thread { background:var(--surface-subtle); border-radius:6px; padding:8px 10px; margin-top:6px; font-size:12px; }
      .ms-com-bubble { border-radius:6px; padding:5px 9px; margin-bottom:4px; max-width:100%; word-break:break-word; }
      .ms-com-bubble.client { background:var(--state-info-bg); border-left:3px solid var(--state-info-fg); }
      .ms-com-bubble.admin  { background:var(--state-success-bg); border-left:3px solid var(--state-success-fg); }
      .ms-com-meta { font-size:10px; color:var(--text-muted); margin-bottom:2px; }
      .ms-com-toggle { font-size:11px; color:var(--text-muted); cursor:pointer; text-decoration:none; }
      .ms-com-toggle:hover { color:var(--text-strong); text-decoration:underline; }
      .ms-reply-row { display:flex; gap:4px; margin-top:6px; }
      .waiting-select { width:auto; font-size:11px; padding:1px 18px 1px 6px; height:auto; }
      .proj-talk-admin .ms-comment-thread { max-height:240px; overflow-y:auto; }
      .ms-reply-row input { font-size:12px; }
      .task-card-cancelled { background-color: var(--surface-subtle) !important; border-top-color: var(--text-faint) !important; opacity: 0.75; }
      .task-card-cancelled:hover { opacity: 1; }
  </style>
CSS;

require 'includes/head.php';
require 'includes/layout_start.php';
?>

    <?php
    $active_filters = array_filter([
        $filter_status   !== 'all',
        $filter_contact  !== 'all',
        $filter_category !== 'all',
        $filter_month    !== 'all',
        $filter_created  !== 'all',
        $filter_deadline !== 'all',
        $filter_user     !== 'all',
    ]);
    $active_filter_count = count($active_filters);
    $any_filter_active   = $active_filter_count > 0 || $search_query !== '';
    ?>
    <div class="row mb-4">
        <div class="col-12">
            <form method="GET" action="tasks" class="filter-bar filter-bar-stacked">

                <!-- Search bar + mobile collapse toggle -->
                <div class="d-flex gap-2 align-items-center">
                    <div class="input-group">
                        <span class="input-group-text bg-surface"><i class="bi bi-search text-muted"></i></span>
                        <input type="text" name="q" class="form-control border-start-0 ps-0" placeholder="<?= te('Suche...') ?>" value="<?=htmlspecialchars($search_query)?>">
                    </div>
                    <button type="button"
                            class="btn btn-outline-secondary d-md-none position-relative"
                            data-bs-toggle="collapse"
                            data-bs-target="#taskFiltersCollapse"
                            aria-expanded="<?= $active_filter_count > 0 ? 'true' : 'false' ?>">
                        <i class="bi bi-sliders"></i> <?= te('Filter') ?>
                        <?php if($active_filter_count > 0): ?>
                            <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-primary" style="font-size:10px;"><?=$active_filter_count?></span>
                        <?php endif; ?>
                    </button>
                </div>

                <!-- Filter selects: collapse on mobile, always visible on md+ -->
                <div class="collapse d-md-block <?= $active_filter_count > 0 ? 'show' : '' ?>" id="taskFiltersCollapse">
                    <div class="d-flex flex-wrap gap-2 align-items-center mt-2">

                        <div class="filter-field">
                            <select name="contact" class="form-select">
                                <option value="all"><?= te('Alle Beteiligten') ?></option>
                                <?php foreach($all_contacts as $c): ?>
                                    <option value="<?=$c['id']?>" <?= $filter_contact == $c['id'] ? 'selected' : '' ?>><?=htmlspecialchars($c['name'])?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="filter-field">
                            <select name="user" class="form-select">
                                <option value="all"><?= te('Alle Zuständigen') ?></option>
                                <?php foreach($alle_benutzer as $u): ?>
                                    <option value="<?=(int)$u['id']?>" <?= $filter_user == $u['id'] ? 'selected' : '' ?>><?=htmlspecialchars(benutzer_anzeige($u))?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="filter-field">
                            <select name="status" class="form-select">
                                <option value="all"><?= te('Alle Status') ?></option>
                                <option value="Offen" <?= $filter_status === 'Offen' ? 'selected' : '' ?>><?= te('Offen') ?></option>
                                <option value="In Bearbeitung" <?= $filter_status === 'In Bearbeitung' ? 'selected' : '' ?>><?= te('In Bearbeitung') ?></option>
                                <option value="Erledigt" <?= $filter_status === 'Erledigt' ? 'selected' : '' ?>><?= te('Erledigt') ?></option>
                                <option value="Storniert" <?= $filter_status === 'Storniert' ? 'selected' : '' ?>><?= te('Storniert') ?></option>
                            </select>
                        </div>

                        <div class="filter-field">
                            <select name="start_month" class="form-select">
                                <option value="all"><?= te('Startmonat egal') ?></option>
                                <?php
                                foreach($available_months as $ym):
                                    if(!$ym) continue;
                                    list($y, $m) = explode('-', $ym);
                                    $display = datenwert($german_months[$m]) . ' ' . $y;
                                ?>
                                    <option value="<?=htmlspecialchars($ym)?>" <?= $filter_month === $ym ? 'selected' : '' ?>><?= htmlspecialchars($display) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="filter-field">
                            <select name="created" class="form-select">
                                <option value="all"><?= te('Start egal') ?></option>
                                <option value="7" <?= $filter_created === '7' ? 'selected' : '' ?>><?= te('Letzte 7 Tage') ?></option>
                                <option value="30" <?= $filter_created === '30' ? 'selected' : '' ?>><?= te('Letzte 30 Tage') ?></option>
                            </select>
                        </div>

                        <div class="filter-field">
                            <select name="deadline_filter" class="form-select">
                                <option value="all"><?= te('Deadline egal') ?></option>
                                <option value="overdue" <?= $filter_deadline === 'overdue' ? 'selected' : '' ?>><?= te('Überfällig') ?></option>
                                <option value="7" <?= $filter_deadline === '7' ? 'selected' : '' ?>><?= te('Nächste 7 Tage') ?></option>
                                <option value="30" <?= $filter_deadline === '30' ? 'selected' : '' ?>><?= te('Nächste 30 Tage') ?></option>
                            </select>
                        </div>

                        <div class="d-flex gap-2">
                            <button type="submit" class="btn btn-dark px-3"><?= te('Filtern') ?></button>
                            <?php if($any_filter_active): ?>
                                <a href="tasks" class="btn btn-outline-secondary" title="<?= te('Filter zurücksetzen') ?>"><i class="bi bi-x-circle"></i></a>
                            <?php endif; ?>
                        </div>

                    </div>
                </div>

            </form>
        </div>
    </div>

    <?php if ($ansicht === 'list'): ?>
    <?php
      $_highlight = (int) ($_GET['highlight'] ?? 0);
      $_status_klassen = ['Offen'=>'status-offen','In Bearbeitung'=>'status-in-bearbeitung','Erledigt'=>'status-erledigt','Storniert'=>'status-storniert'];
    ?>
    <?php if(empty($tasks)): ?>
        <div class="text-center py-5 text-muted">
            <i class="bi bi-folder-x fs-1"></i>
            <p class="mt-2"><?= te('Keine Projekte gefunden, die diesen Kriterien entsprechen.') ?></p>
        </div>
    <?php else: ?>
    <div class="card border-0 shadow-sm mb-4 list-view">
      <div class="table-responsive">
        <table class="table table-hover align-middle mb-0 list-table">
          <thead>
            <tr>
              <th class="list-toggle-col"><span class="visually-hidden"><?= te('Aufgaben') ?></span></th>
              <th><?= te('Projekt') ?></th>
              <th class="d-none d-md-table-cell"><?= te('Kunde') ?></th>
              <th class="d-none d-lg-table-cell"><?= te('Zuständig') ?></th>
              <th><?= te('Status') ?></th>
              <th class="d-none d-md-table-cell"><?= te('Deadline') ?></th>
              <th class="d-none d-sm-table-cell"><?= te('Fortschritt') ?></th>
              <th class="d-none d-xl-table-cell text-end"><?= te('Zeit') ?></th>
              <th class="text-end"><span class="visually-hidden"><?= te('Aktionen') ?></span></th>
            </tr>
          </thead>
          <tbody>
          <?php foreach($tasks as $task):
              $_tid    = (int) $task['id'];
              $_aktiv  = !in_array($task['status'], ['Erledigt','Storniert'], true);
              $_ms     = $task['milestones'];
              $_fertig = count(array_filter($_ms, fn($m) => (int) $m['is_completed'] === 1));
              $_zust   = $task_users[$task['id']] ?? [];
              $_b      = budget_stand((float) ($task['budget_amount'] ?? 0), $budget_verbrauch[$task['id']]['wert'] ?? 0.0);
              $_h = intdiv((int) $task['tracked_minutes'], 60); $_m = (int) $task['tracked_minutes'] % 60;
          ?>
            <tr id="task-<?= $_tid ?>" class="<?= !$_aktiv ? 'list-row-done' : '' ?><?= $_highlight === $_tid ? ' task-card-highlight' : '' ?>">
              <td class="list-toggle-col">
                <?php if ($_ms): ?>
                  <button type="button" class="btn btn-link btn-sm p-0 text-muted list-toggle collapsed"
                          data-bs-toggle="collapse" data-bs-target="#ms_list_<?= $_tid ?>"
                          aria-expanded="false" aria-controls="ms_list_<?= $_tid ?>"
                          title="<?= te('Aufgaben anzeigen') ?>"><i class="bi bi-chevron-right"></i></button>
                <?php endif; ?>
              </td>
              <td class="list-title-cell">
                <button type="button" class="btn btn-link p-0 text-start fw-bold text-reset text-decoration-none list-title<?= !$_aktiv ? ' text-decoration-line-through text-muted' : '' ?>"
                        onclick='openEditModal(<?= json_encode($task, JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_HEX_AMP) ?>)'>
                  <?php if($task['is_online'] !== null): ?>
                    <span class="status-dot <?= $task['is_online'] ? 'dot-online' : 'dot-offline' ?>"></span>
                  <?php endif; ?>
                  <?= htmlspecialchars($task['title']) ?>
                </button>
                <?php if ((string) $task['category'] !== ''): ?>
                  <span class="badge bg-subtle text-primary ms-1"><?= htmlspecialchars((string) $task['category']) ?></span>
                <?php endif; ?>
                <div class="small text-muted d-md-none"><?= htmlspecialchars((string) ($task['contact_name'] ?? '')) ?></div>
              </td>
              <td class="d-none d-md-table-cell small">
                <?php $_mit = $task_members[$task['id']] ?? []; ?>
                <span role="button" data-bs-toggle="modal" data-bs-target="#membersModal"
                      onclick='openMembers(<?= $_tid ?>, <?= json_encode($task["title"], JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_HEX_AMP) ?>, "contacts")'>
                  <?= $task['contact_name'] ? htmlspecialchars((string) $task['contact_name']) : '<span class="text-muted">–</span>' ?>
                  <?php if (count($_mit) > 1): ?><span class="badge rounded-pill bg-subtle text-strong-c">+<?= count($_mit) - 1 ?></span><?php endif; ?>
                </span>
              </td>
              <td class="d-none d-lg-table-cell">
                <span role="button" class="assignees" data-bs-toggle="modal" data-bs-target="#membersModal"
                      onclick='openMembers(<?= $_tid ?>, <?= json_encode($task["title"], JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_HEX_AMP) ?>, "users")'
                      title="<?= htmlspecialchars($_zust ? t('Zuständig: %s', implode(', ', array_column($_zust, 'name'))) : t('Niemand zuständig')) ?>">
                  <?php if (!$_zust): ?><span class="text-muted small">–</span><?php endif; ?>
                  <?php foreach (array_slice($_zust, 0, 3) as $z): ?>
                    <span class="assignee-dot<?= $z['role'] === 'lead' ? ' is-lead' : '' ?><?= (int) $z['is_active'] !== 1 ? ' is-inactive' : '' ?>"><?= htmlspecialchars(mb_strtoupper(mb_substr($z['name'], 0, 1))) ?></span>
                  <?php endforeach; ?>
                  <?php if (count($_zust) > 3): ?><span class="assignee-more">+<?= count($_zust) - 3 ?></span><?php endif; ?>
                </span>
              </td>
              <td>
                <div class="dropdown">
                  <button class="status-badge <?= htmlspecialchars($_status_klassen[$task['status']] ?? 'status-offen') ?> dropdown-toggle" type="button" data-bs-toggle="dropdown"><?= htmlspecialchars(datenwert($task['status'])) ?></button>
                  <ul class="dropdown-menu shadow-sm">
                    <?php foreach (['Offen' => 'text-strong-c', 'In Bearbeitung' => 'text-strong-c', 'Erledigt' => 'text-success', 'Storniert' => 'text-secondary'] as $_st => $_farbe): ?>
                      <li><form method="POST" class="px-3 py-1 m-0"><?= csrf_field() ?><input type="hidden" name="action" value="update_task_status"><input type="hidden" name="task_id" value="<?= $_tid ?>"><input type="hidden" name="status" value="<?= htmlspecialchars($_st) ?>"><button type="submit" class="btn btn-sm btn-link <?= $_farbe ?> text-start p-0 text-decoration-none w-100"><?= htmlspecialchars(datenwert($_st)) ?></button></form></li>
                    <?php endforeach; ?>
                  </ul>
                </div>
              </td>
              <td class="d-none d-md-table-cell small text-nowrap">
                <?php if ($task['deadline']): ?>
                  <span class="<?= $task['days_until_deadline'] < 0 && $_aktiv ? 'text-danger fw-bold' : '' ?>" title="<?= htmlspecialchars(fmt_datum($task['deadline'])) ?>">
                    <?= htmlspecialchars(fmt_datum($task['deadline'])) ?>
                    <?php if ($_aktiv): ?>
                      <span class="d-block text-muted fw-normal" style="font-size:var(--text-2xs);">
                        <?= $task['days_until_deadline'] < 0 ? te('Überfällig (%d T.)', abs($task['days_until_deadline'])) : te('In %d T.', $task['days_until_deadline']) ?>
                      </span>
                    <?php endif; ?>
                  </span>
                <?php else: ?>
                  <span class="text-muted">–</span>
                <?php endif; ?>
              </td>
              <td class="d-none d-sm-table-cell list-progress-cell">
                <?php if ($_ms): ?>
                  <div class="d-flex align-items-center gap-2">
                    <div class="progress flex-grow-1" style="height:6px;" title="<?= te('%d von %d Aufgaben erledigt', $_fertig, count($_ms)) ?>">
                      <div class="progress-bar <?= $task['progress'] == 100 ? 'bg-success' : '' ?>" style="width:<?= (int) $task['progress'] ?>%;"></div>
                    </div>
                    <span class="small text-muted text-nowrap"><?= $_fertig ?>/<?= count($_ms) ?></span>
                  </div>
                <?php else: ?>
                  <span class="small text-muted">–</span>
                <?php endif; ?>
              </td>
              <td class="d-none d-xl-table-cell text-end small text-nowrap">
                <span class="<?= $task['is_timer_running'] ? 'text-danger fw-bold' : '' ?>"><?php if ($task['is_timer_running']): ?><span class="pulse-dot"></span> <?php endif; ?><?= $_h ?>:<?= str_pad((string) $_m, 2, '0', STR_PAD_LEFT) ?> h</span>
                <?php if ($_b['gesetzt']): ?>
                  <span class="d-block <?= $_b['stufe'] === 'ueber' ? 'text-danger' : ($_b['stufe'] === 'warnung' ? 'text-warning' : 'text-muted') ?>" style="font-size:var(--text-2xs);"
                        title="<?= te('%d %% des Budgets verbraucht', $_b['prozent']) ?>"><?= te('%d %% Budget', $_b['prozent']) ?></span>
                <?php endif; ?>
              </td>
              <td class="text-end text-nowrap">
                <button type="button" class="btn-icon p-1" onclick='openEditModal(<?= json_encode($task, JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_HEX_AMP) ?>)' title="<?= te('Bearbeiten') ?>"><i class="bi bi-pencil-square"></i></button>
                <button type="button" class="btn-icon text-danger p-1" onclick="openDeleteModal(<?= $_tid ?>)" title="<?= te('Löschen') ?>"><i class="bi bi-trash3-fill"></i></button>
              </td>
            </tr>
            <?php if ($_ms): ?>
            <tr class="list-subrow">
              <td colspan="9" class="p-0 border-0">
                <div class="collapse" id="ms_list_<?= $_tid ?>">
                  <div class="list-subrow-body">
                    <?php foreach ($_ms as $ms): ?>
                      <form method="POST" class="ms-toggle-form list-ms"
                            data-completing="<?= $ms['is_completed'] ? '0' : '1' ?>"
                            data-has-email="<?= !empty($task['contact_email']) ? '1' : '0' ?>">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="toggle_milestone">
                        <input type="hidden" name="milestone_id" value="<?= (int) $ms['id'] ?>">
                        <input type="hidden" name="notify_client" value="1" class="notify-input">
                        <button type="submit" class="btn btn-link p-0 shadow-none text-decoration-none" title="<?= $ms['is_completed'] ? te('Als offen markieren') : te('Als erledigt markieren') ?>">
                          <i class="bi <?= $ms['is_completed'] ? 'bi-check-circle-fill text-success' : 'bi-circle text-muted' ?>"></i>
                        </button>
                        <span class="<?= $ms['is_completed'] ? 'text-muted text-decoration-line-through' : '' ?>"><?= htmlspecialchars($ms['title']) ?></span>
                        <?php if (!$ms['is_completed'] && ($ms['waiting_on'] ?? '') !== ''): ?>
                          <span class="badge bg-subtle text-strong-c"><?= ($ms['waiting_on'] === 'them') ? te('wartet auf Kunde') : te('wartet auf uns') ?></span>
                        <?php endif; ?>
                        <?php if (count($ms['comments'])): ?>
                          <span class="small text-muted"><i class="bi bi-chat-left-text"></i> <?= count($ms['comments']) ?></span>
                        <?php endif; ?>
                      </form>
                    <?php endforeach; ?>
                  </div>
                </div>
              </td>
            </tr>
            <?php endif; ?>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
    <?php endif; ?>
    <?php else: ?>
    <div class="row align-items-stretch">
      <?php if(empty($tasks)): ?>
          <div class="col-12 text-center py-5 text-muted">
              <i class="bi bi-folder-x fs-1"></i>
              <p class="mt-2"><?= te('Keine Projekte gefunden, die diesen Kriterien entsprechen.') ?></p>
          </div>
      <?php endif; ?>
      <?php
        // Ein hervorzuhebendes Projekt, etwa nach der Umwandlung aus
        // einem Angebot. Nur eine Zahl - was nicht in der Liste steht,
        // hebt sich schlicht nicht hervor.
        $_highlight = (int) ($_GET['highlight'] ?? 0);
      ?>
      <?php foreach($tasks as $task):
          $h = floor($task['tracked_minutes'] / 60); $m = $task['tracked_minutes'] % 60;
          $completed_class = $task['status'] === 'Erledigt' ? 'task-card-completed' : '';
          $cancelled_style = $task['status'] === 'Storniert' ? ' style="background-color:var(--surface-subtle);border-top-color:var(--text-faint);opacity:0.75;"' : '';
          $ist_neu = $_highlight > 0 && (int) $task['id'] === $_highlight;
      ?>
          <div class="col-lg-6" id="task-<?= (int) $task['id'] ?>">
            <div class="task-card <?= $completed_class ?><?= $ist_neu ? ' task-card-highlight' : '' ?>"<?= $cancelled_style ?>>
              
              <div class="d-flex justify-content-between align-items-start mb-2 flex-wrap task-header-row">
                <div style="flex: 1; min-width: 0;"> 
                    <span class="badge bg-subtle text-primary mb-1"><?=htmlspecialchars((string) $task['category'])?></span>
                    
                    <h4 class="fw-bold mb-0">
                        <?php if($task['is_online'] !== null): ?>
                            <span class="status-dot <?= $task['is_online'] ? 'dot-online' : 'dot-offline' ?>"></span>
                        <?php endif; ?>
                        <span class="<?= in_array($task['status'], ['Erledigt','Storniert']) ? 'text-decoration-line-through text-muted' : '' ?>">
                            <?=htmlspecialchars($task['title'])?>
                        </span>
                    </h4>
                    
                    <div class="small mt-1 text-muted d-flex flex-wrap gap-3">
                        <?php
                          $mitglieder  = $task_members[$task['id']] ?? [];
                          $weitere     = max(0, count($mitglieder) - 1);
                          $hat_partner = count(array_filter($mitglieder, fn($m) => ($m['contact_type'] ?? '') === 'Geschäftspartner')) > 0;
                          // Der Tooltip nennt alle Beteiligten mit Typ - die Karte
                          // selbst zeigt nur den Hauptkontakt und einen Zaehler.
                          $mitglieder_tip = implode(', ', array_map(
                              fn($m) => $m['name'] . ' (' . datenwert($m['contact_type'] ?: 'Kunde') . ')', $mitglieder));
                        ?>
                        <?php if($task['contact_name']): ?>
                            <span role="button" data-bs-toggle="modal" data-bs-target="#membersModal"
                                  onclick='openMembers(<?= (int)$task["id"] ?>, <?= json_encode($task["title"], JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_HEX_AMP) ?>, "contacts")'
                                  title="<?= htmlspecialchars($mitglieder_tip) ?>">
                              <i class="bi bi-person"></i> <?=htmlspecialchars((string) $task['contact_name'])?><?php
                                if ($weitere > 0) echo ' <span class="badge rounded-pill bg-subtle text-strong-c" style="font-size:var(--text-2xs);">+' . $weitere
                                    . ($hat_partner ? ' <abbr class="text-decoration-none" title="' . te('Geschäftspartner beteiligt') . '">P</abbr>' : '') . '</span>';
                              ?>
                            </span>
                        <?php else: ?>
                            <span role="button" class="text-muted" data-bs-toggle="modal" data-bs-target="#membersModal"
                                  onclick='openMembers(<?= (int)$task["id"] ?>, <?= json_encode($task["title"], JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_HEX_AMP) ?>, "contacts")'>
                              <i class="bi bi-person-plus"></i> <?= te('Beteiligte') ?>
                            </span>
                        <?php endif; ?>

                        <?php $zust = $task_users[$task['id']] ?? []; ?>
                        <span role="button" class="assignees" data-bs-toggle="modal" data-bs-target="#membersModal"
                              onclick='openMembers(<?= (int)$task["id"] ?>, <?= json_encode($task["title"], JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_HEX_AMP) ?>, "users")'
                              title="<?= htmlspecialchars($zust ? t('Zuständig: %s', implode(', ', array_column($zust, 'name'))) : t('Niemand zuständig')) ?>">
                          <?php if(!$zust): ?>
                            <i class="bi bi-person-badge"></i> <span class="text-muted"><?= te('Zuständig') ?></span>
                          <?php else: ?>
                            <?php foreach(array_slice($zust, 0, 3) as $z): ?>
                              <span class="assignee-dot<?= $z['role'] === 'lead' ? ' is-lead' : '' ?><?= (int)$z['is_active'] !== 1 ? ' is-inactive' : '' ?>"><?= htmlspecialchars(mb_strtoupper(mb_substr($z['name'], 0, 1))) ?></span>
                            <?php endforeach; ?>
                            <?php if(count($zust) > 3): ?><span class="assignee-more">+<?= count($zust) - 3 ?></span><?php endif; ?>
                          <?php endif; ?>
                        </span>
                        
                        <span><i class="bi bi-calendar-event"></i> <?=$task['start_text']?></span>
                        
                        <?php if($task['deadline']): ?>
                            <?php $is_active = !in_array($task['status'], ['Erledigt','Storniert']); ?>
                            <span class="<?= $task['days_until_deadline'] < 0 && $is_active ? 'text-danger fw-bold' : '' ?>">
                                <i class="bi bi-alarm"></i>
                                <?php
                                    if($task['days_until_deadline'] < 0 && $is_active) {
                                        echo te('Überfällig (%d T.)', abs($task['days_until_deadline']));
                                    } else {
                                        echo te('In %d T.', $task['days_until_deadline']);
                                    }
                                ?>
                            </span>
                        <?php endif; ?>
                    </div>
                    <?php foreach($task_links[$task['id']] ?? [] as $l):
                        // Der Titel ist maskiert, das Muster stammt aus task_link_arten().
                        $ziel_link = '<a href="tasks?highlight=' . (int)$l['ziel_id'] . '" class="text-decoration-none'
                                   . ($l['status'] === 'Storniert' ? ' text-decoration-line-through text-muted' : '') . '">'
                                   . htmlspecialchars($l['titel']) . '</a>';
                    ?>
                        <div class="small text-muted task-link-line" title="<?= htmlspecialchars($l['note']) ?>">
                            <i class="bi bi-link-45deg"></i> <?= task_link_text($l['kind'], $l['richtung'], $ziel_link) ?>
                        </div>
                    <?php endforeach; ?>
                </div>
                
                <div class="d-flex align-items-center gap-2 mt-2 mt-sm-0">
                  <div class="dropdown">
                    <?php $_sc = ['Offen'=>'status-offen','In Bearbeitung'=>'status-in-bearbeitung','Erledigt'=>'status-erledigt','Storniert'=>'status-storniert'][$task['status']] ?? 'status-offen'; ?>
                    <button class="status-badge <?=$_sc?> dropdown-toggle" type="button" data-bs-toggle="dropdown"><?= htmlspecialchars(datenwert($task['status'])); ?></button>
                    <ul class="dropdown-menu dropdown-menu-end shadow-sm">
                      <li><form method="POST" class="px-3 py-1 m-0"><?= csrf_field() ?><input type="hidden" name="action" value="update_task_status"><input type="hidden" name="task_id" value="<?=$task['id']?>"><input type="hidden" name="status" value="Offen"><button type="submit" class="btn btn-sm btn-link text-strong-c text-start p-0 text-decoration-none w-100"><?= te('Offen') ?></button></form></li>
                      <li><form method="POST" class="px-3 py-1 m-0"><?= csrf_field() ?><input type="hidden" name="action" value="update_task_status"><input type="hidden" name="task_id" value="<?=$task['id']?>"><input type="hidden" name="status" value="In Bearbeitung"><button type="submit" class="btn-sm btn btn-link text-strong-c text-start p-0 text-decoration-none w-100"><?= te('In Bearbeitung') ?></button></form></li>
                      <li><form method="POST" class="px-3 py-1 m-0"><?= csrf_field() ?><input type="hidden" name="action" value="update_task_status"><input type="hidden" name="task_id" value="<?=$task['id']?>"><input type="hidden" name="status" value="Erledigt"><button type="submit" class="btn-sm btn btn-link text-success text-start p-0 text-decoration-none w-100"><?= te('Erledigt') ?></button></form></li>
                      <li><form method="POST" class="px-3 py-1 m-0"><?= csrf_field() ?><input type="hidden" name="action" value="update_task_status"><input type="hidden" name="task_id" value="<?=$task['id']?>"><input type="hidden" name="status" value="Storniert"><button type="submit" class="btn-sm btn btn-link text-secondary text-start p-0 text-decoration-none w-100"><?= te('Storniert') ?></button></form></li>
                    </ul>
                  </div>
                  
                  <button type="button" class="btn-icon p-1" onclick='openEditModal(<?= json_encode($task, JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_AMP|JSON_HEX_QUOT); ?>)' title="<?= te('Bearbeiten') ?>">
                      <i class="bi bi-pencil-square fs-5"></i>
                  </button>
                  
                  <button type="button" class="btn-icon text-danger p-1" title="<?= te('Löschen') ?>" onclick="openDeleteModal(<?= $task['id']; ?>)">
                      <i class="bi bi-trash3-fill fs-5"></i>
                  </button>
                </div>
              </div>

              <div class="task-content-scroll mt-2 border-top pt-2">
                  <div class="milestone-box">
                    <?php foreach($task['milestones'] as $ms): ?>
                        <?php $ms_com_count = count($ms['comments']); $ms_has_client = false; foreach($ms['comments'] as $c) if($c['author']==='client') { $ms_has_client=true; break; } ?>
                        <div class="border-bottom pb-1 pt-1">
                            <div class="d-flex justify-content-between align-items-center small">
                                <form method="POST" style="margin:0; display:flex; align-items:center;"
                                      class="ms-toggle-form"
                                      data-completing="<?= $ms['is_completed'] ? '0' : '1' ?>"
                                      data-has-email="<?= !empty($task['contact_email']) ? '1' : '0' ?>">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="toggle_milestone">
                                    <input type="hidden" name="milestone_id" value="<?=$ms['id']?>">
                                    <input type="hidden" name="notify_client" value="1" class="notify-input">
                                    <button type="submit" class="btn btn-link p-0 me-2 shadow-none text-decoration-none">
                                        <i class="bi <?=$ms['is_completed']?'bi-check-circle-fill text-success':'bi-circle text-muted'?>" style="font-size: 1.1rem;"></i>
                                    </button>
                                    <span class="<?= ($ms['is_completed'] || $task['status']==='Storniert') ? 'text-muted text-decoration-line-through' : '' ?>">
                                        <?=htmlspecialchars($ms['title'])?>
                                    </span>
                                </form>
                                <div class="d-flex align-items-center gap-1">
                                    <?php if(!$ms['is_completed']): ?>
                                    <form method="POST" class="m-0">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="set_waiting_on">
                                        <input type="hidden" name="milestone_id" value="<?=$ms['id']?>">
                                        <select name="waiting_on" class="form-select form-select-sm waiting-select"
                                                onchange="this.form.submit()" title="<?= te('Auf wen wartet dieser Schritt?') ?>">
                                            <option value=""     <?= ($ms['waiting_on'] ?? '') === ''     ? 'selected' : '' ?>>—</option>
                                            <option value="us"   <?= ($ms['waiting_on'] ?? '') === 'us'   ? 'selected' : '' ?>><?= te('wir') ?></option>
                                            <option value="them" <?= ($ms['waiting_on'] ?? '') === 'them' ? 'selected' : '' ?>><?= te('Kunde') ?></option>
                                        </select>
                                    </form>
                                    <?php endif; ?>
                                    <?php if($ms_com_count > 0): ?>
                                        <a class="ms-com-toggle" onclick="toggleMsComments(<?=$ms['id']?>)" title="<?= te('Kommentare anzeigen') ?>">
                                            <i class="bi bi-chat-dots<?=$ms_has_client?' text-primary':''?>"></i> <?=$ms_com_count?>
                                        </a>
                                    <?php endif; ?>
                                    <button type="button" class="btn btn-link text-danger p-0 shadow-none" onclick="openDeleteMilestoneModal(<?=$ms['id']?>)"><i class="bi bi-x fs-5"></i></button>
                                </div>
                            </div>
                            <div class="ms-comment-thread d-none" id="ms-thread-<?=$ms['id']?>">
                                <div id="ms-bubbles-<?=$ms['id']?>">
                                <?php foreach($ms['comments'] as $com): ?>
                                    <div class="ms-com-bubble <?=$com['author']==='client'?'client':'admin'?>">
                                        <div class="ms-com-meta"><?=htmlspecialchars($com['author_name'] ?? $com['author'])?> &bull; <?=date('d.m.Y H:i', strtotime($com['created_at']))?></div>
                                        <div><?=htmlspecialchars($com['message'])?></div>
                                    </div>
                                <?php endforeach; ?>
                                </div>
                                <div class="ms-reply-row">
                                    <input type="text" class="form-control form-control-sm" id="ms-reply-<?=$ms['id']?>" placeholder="<?= te('Antworten…') ?>">
                                    <button class="btn btn-sm btn-success" onclick="sendAdminComment(<?=$ms['id']?>)"><i class="bi bi-send"></i></button>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                    <form method="POST" class="mt-2"><?= csrf_field() ?><input type="hidden" name="action" value="add_milestone"><input type="hidden" name="task_id" value="<?=$task['id']?>"><div class="input-group input-group-sm"><input type="text" name="milestone_title" class="form-control border-light" placeholder="<?= te('Neuer Meilenstein...') ?>"><button class="btn btn-light border">+</button></div></form>
                  </div>
                  <?php $talk = $project_talk[$task['id']] ?? []; ?>
                  <div class="proj-talk-admin mt-2">
                    <a class="ms-com-toggle" onclick="toggleTalk(<?=$task['id']?>)">
                      <i class="bi bi-chat-square-text"></i>
                      <?= te('Austausch') ?><?= $talk ? ' (' . count($talk) . ')' : '' ?>
                    </a>
                    <div class="ms-comment-thread d-none" id="talk-<?=$task['id']?>">
                      <?php foreach($talk as $t): $vonUns = $t['author_contact_id'] === null; ?>
                        <div class="ms-com-bubble <?= $vonUns ? 'admin' : 'client' ?>">
                          <div class="ms-com-meta">
                            <?= htmlspecialchars($t['author_name']) ?>
                            · <?= date('d.m.Y H:i', strtotime($t['created_at'])) ?>
                          </div>
                          <?= nl2br(htmlspecialchars($t['message'])) ?>
                        </div>
                      <?php endforeach; ?>
                      <?php if(!$talk): ?>
                        <div class="text-muted" style="font-size:11px;"><?= te('Noch kein Austausch.') ?></div>
                      <?php endif; ?>
                      <form method="POST" class="ms-reply-row">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="add_project_reply">
                        <input type="hidden" name="task_id" value="<?=$task['id']?>">
                        <input type="text" name="message" class="form-control form-control-sm"
                               placeholder="<?= te('Antworten …') ?>" required>
                        <button class="btn btn-sm btn-primary"><i class="bi bi-send"></i></button>
                      </form>
                    </div>
                  </div>
              </div> 

              <div class="mt-auto border-top pt-3 w-100">
                  <div class="d-flex justify-content-between align-items-end mb-1">
                      <small class="text-muted fw-bold" style="font-size: 10px; text-transform: uppercase;"><?= te('Fortschritt') ?></small>
                      <span class="small fw-bold <?=$task['progress']==100?'text-success':''?>"><?=$task['progress']?>%</span>
                  </div>
                  <div class="progress mb-3" style="height:6px;">
                      <div class="progress-bar <?=$task['progress']==100?'bg-success':''?>" style="width:<?=$task['progress']?>%; <?=$task['progress']!=100?'background-color: var(--color-primary);':''?>"></div>
                  </div>

                  <?php
                    // Budget. Gemessen wird der Wert der erfassten Zeit gegen
                    // den vereinbarten Preis - die Frage ist, ob die Arbeit
                    // den Preis übersteigt, nicht ob schon abgerechnet wurde.
                    $_b = budget_stand((float) ($task['budget_amount'] ?? 0),
                                       $budget_verbrauch[$task['id']]['wert'] ?? 0.0);
                  ?>
                  <?php if($_b['gesetzt']): ?>
                  <div class="d-flex justify-content-between align-items-end mb-1">
                      <small class="text-muted fw-bold" style="font-size:10px;text-transform:uppercase;"><?= te('Budget') ?></small>
                      <span class="small fw-bold <?= $_b['stufe'] === 'ueber' ? 'text-danger' : ($_b['stufe'] === 'warnung' ? 'text-warning' : '') ?>">
                        <?= $_b['stufe'] === 'ueber'
                            ? te('%s € über dem Budget', number_format(-$_b['rest'], 2, ',', '.'))
                            : te('%s € von %s €',
                                 number_format($budget_verbrauch[$task['id']]['wert'] ?? 0, 2, ',', '.'),
                                 number_format((float) $task['budget_amount'], 2, ',', '.')) ?>
                      </span>
                  </div>
                  <div class="progress mb-3" style="height:6px;"
                       title="<?= te('%d %% des Budgets verbraucht', $_b['prozent']) ?>">
                      <div class="progress-bar <?= budget_farbe($_b['stufe']) ?>"
                           style="width:<?= min(100, $_b['prozent']) ?>%;"></div>
                  </div>
                  <?php endif; ?>

                  <div class="d-flex gap-2 mb-2">
                      <button class="btn btn-sm w-50 d-flex justify-content-center align-items-center gap-2 <?=$task['is_timer_running']?'btn-danger':'btn-light border'?>" data-bs-toggle="collapse" data-bs-target="#t_<?=$task['id']?>">
                        <span class="text-truncate"><?=$task['is_timer_running']?'<span class="pulse-dot"></span> Timer':te('Zeiterfassung')?></span>
                        <span class="badge <?=$task['is_timer_running']?'bg-surface text-danger':'bg-secondary'?>"><?=sprintf('%02dh %02dm', $h, $m)?></span>
                      </button>

                      <?php if (darf_sehen('invoice.php')): /* Rolle staff darf keine Rechnungen erzeugen */ ?>
                      <button class="btn btn-sm btn-dark invoice-btn w-50 d-flex justify-content-center align-items-center gap-2" 
                              data-id="<?= $task['id'] ?>" 
                              data-contact-id="<?= $task['contact_id'] ?>" 
                              data-task-title="<?= htmlspecialchars($task['title']) ?>" 
                              data-hours="<?= round((($unbilled_map[$task['id']]['minuten'] ?? 0) / 60), 2) ?>"
                              data-rate="<?= htmlspecialchars((string) ($task['hourly_rate'] ?? $task['contact_rate'] ?? setting('default_hourly_rate', '60'))) ?>"
                              data-time-ids="<?= htmlspecialchars(implode(',', $unbilled_map[$task['id']]['ids'] ?? [])) ?>" 
                              data-bs-toggle="modal" data-bs-target="#invoiceModal">
                          <i class="bi bi-receipt"></i> <?= te('Rechnung') ?>
                          <?php $_offen_h = round((($unbilled_map[$task['id']]['minuten'] ?? 0) / 60), 2); ?>
                          <?php if ($_offen_h > 0): ?>
                            <?php /* Wie viele Stunden noch nicht abgerechnet sind. Ohne die
                                     Zahl am Knopf ist nicht zu sehen, ob es ueberhaupt etwas
                                     abzurechnen gibt - und ob die letzte Abrechnung griff. */ ?>
                            <span class="badge bg-secondary"><?= $_offen_h ?> <?= te('Std') ?></span>
                          <?php endif; ?>
                      </button>
                      <?php endif; ?>
                  </div>

                  <div class="collapse <?=$task['is_timer_running']?'show':''?> mb-2" id="t_<?=$task['id']?>">
                      <div class="d-flex gap-2">
                        <?php if($task['is_timer_running']): ?>
                            <button class="btn btn-sm btn-danger w-100 fw-bold" onclick="toggleTimer(<?=$task['id']?>, 'stop_timer')"><?= te('Stop') ?></button>
                        <?php else: ?>
                            <button class="btn btn-sm btn-success w-50 fw-bold" onclick="toggleTimer(<?=$task['id']?>, 'start_timer')"><?= te('Start') ?></button>
                            <button class="btn btn-sm btn-outline-secondary w-50" data-bs-toggle="modal" data-bs-target="#manualTimeModal_<?= $task['id'] ?>"><?= te('Manuell') ?></button>
                        <?php endif; ?>
                      </div>
                  </div>

                  <?php if($task['client_feedback'] || count($task['assets']) > 0): ?>
                      <div class="d-flex gap-2 mt-2">
                          <?php if($task['client_feedback']): ?>
                              <button class="btn btn-sm btn-outline-warning text-strong-c w-50 d-flex justify-content-center align-items-center gap-2" data-bs-toggle="collapse" data-bs-target="#fb_<?=$task['id']?>">
                                  <i class="bi bi-chat-left-text"></i> Feedback
                              </button>
                          <?php endif; ?>
                          
                          <?php if(count($task['assets']) > 0): ?>
                              <button class="btn btn-sm btn-outline-info text-strong-c w-50 d-flex justify-content-center align-items-center gap-2" data-bs-toggle="collapse" data-bs-target="#up_<?=$task['id']?>">
                                  <i class="bi bi-paperclip"></i> <?= te('Uploads (') ?><?=count($task['assets'])?>)
                              </button>
                          <?php endif; ?>
                      </div>
                  <?php endif; ?>

                  <?php if($task['client_feedback']): ?>
                      <div class="collapse mt-2" id="fb_<?=$task['id']?>">
                          <div class="feedback-box scroll-box-sm mb-0">
                              <?php if(!empty($task['feedback_by_name'])): ?>
                                <div class="fw-bold text-strong-c" style="font-size:11px;">
                                  <i class="bi bi-person-fill me-1"></i><?= htmlspecialchars($task['feedback_by_name']) ?><?php
                                    if (!empty($task['feedback_at'])) echo ' · ' . date('d.m.Y H:i', strtotime($task['feedback_at']));
                                  ?>
                                </div>
                              <?php endif; ?>
                              <span class="text-muted"><?=nl2br(htmlspecialchars($task['client_feedback']))?></span>
                          </div>
                      </div>
                  <?php endif; ?>

                  <?php if(count($task['assets']) > 0): ?>
                      <div class="collapse mt-2" id="up_<?=$task['id']?>">
                          <div class="asset-list p-2 bg-subtle rounded border mb-0" data-task-id="<?=(int)$task['id']?>">
                              <div class="asset-toolbar d-flex align-items-center gap-2 mb-2">
                                  <input type="checkbox" class="form-check-input m-0 asset-select-all" title="<?= te('Alle auswählen') ?>" aria-label="<?= te('Alle auswählen') ?>">
                                  <span class="small text-muted asset-sel-count"><?= te('Alle auswählen') ?></span>
                                  <div class="ms-auto d-flex gap-1">
                                      <button type="button" class="btn btn-sm btn-outline-secondary py-0 px-2 asset-dl-selected d-none" title="<?= te('Auswahl herunterladen') ?>">
                                          <i class="bi bi-download"></i> <span class="asset-dl-selected-label"></span>
                                      </button>
                                      <button type="button" class="btn btn-sm btn-outline-primary py-0 px-2 asset-dl-all" title="<?= te('Alle Dateien herunterladen') ?>">
                                          <i class="bi bi-file-earmark-zip"></i> <?= te('Alle') ?>
                                      </button>
                                  </div>
                              </div>
                              <div class="scroll-box-sm">
                              <?php foreach($task['assets'] as $a):
                                  $uploaderBadge = (isset($a['uploaded_by']) && $a['uploaded_by'] === 'admin')
                                      ? '<span class="badge bg-primary me-2" style="font-size:8px; padding: 3px 5px;">' . te('Admin') . '</span>'
                                      : '<span class="badge bg-secondary me-2" style="font-size:8px; padding: 3px 5px;">' . te('Kunde') . '</span>';
                              ?>
                                  <div class="asset-row d-flex justify-content-between align-items-center mb-1 bg-surface p-1 px-2 rounded small shadow-sm"
                                       data-asset-id="<?=(int)$a['id']?>" data-asset-name="<?=htmlspecialchars($a['file_name'], ENT_QUOTES)?>">
                                      <span class="d-flex align-items-center gap-2 min-w-0 flex-grow-1">
                                          <input type="checkbox" class="form-check-input m-0 flex-shrink-0 asset-select" aria-label="<?= te('Datei auswählen') ?>">
                                          <?= $uploaderBadge ?>
                                          <button type="button" class="btn btn-link p-0 text-start text-truncate text-reset asset-preview-link" title="<?= te('Vorschau') ?>">
                                              <?=htmlspecialchars($a['file_name'])?>
                                          </button>
                                      </span>
                                      <div class="d-flex gap-2 flex-shrink-0 ms-2">
                                          <button type="button" class="btn btn-link text-secondary p-0 shadow-none asset-preview-link" title="<?= te('Vorschau') ?>"><i class="bi bi-eye"></i></button>
                                          <a href="file?type=asset&amp;id=<?=(int)$a['id']?>&amp;dl=1" download class="text-primary" title="<?= te('Herunterladen') ?>"><i class="bi bi-download"></i></a>
                                          <button type="button" class="btn btn-link text-danger p-0 shadow-none" onclick="openDeleteAssetModal(<?=(int)$a['id']?>)" title="<?= te('Löschen') ?>"><i class="bi bi-trash"></i></button>
                                      </div>
                                  </div>
                              <?php endforeach; ?>
                              </div>
                          </div>
                      </div>
                  <?php endif; ?>

              </div>
            </div>
          </div>
          
          <div class="modal fade" id="manualTimeModal_<?= $task['id'] ?>" tabindex="-1" data-bs-backdrop="static" data-bs-keyboard="false">
            <div class="modal-dialog modal-sm">
                <div class="modal-content">
                    <form method="POST">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="add_manual_time">
                        <input type="hidden" name="task_id" value="<?= $task['id'] ?>">
                        <div class="modal-header">
                            <h6><?= te('Zeit nachtragen') ?></h6>
                            <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                        </div>
                        <div class="modal-body">
                            <label class="form-label small"><?= te('Minuten eingeben:') ?></label>
                            <input type="number" name="minutes" class="form-control" placeholder="z.B. 45" required min="1">
                        </div>
                        <div class="modal-footer">
                            <button type="submit" class="btn btn-primary btn-sm w-100"><?= te('Speichern') ?></button>
                        </div>
                    </form>
                </div>
            </div>
          </div>

      <?php endforeach; ?>
    </div>
    <?php endif; /* Ende Karten-/Listenansicht */ ?>

  <div class="modal fade" id="addTaskModal" tabindex="-1" data-bs-backdrop="static" data-bs-keyboard="false">
    <div class="modal-dialog modal-lg">
      <div class="modal-content">
        <form method="POST">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="add_task">
          <div class="modal-header bg-dark text-white"><h5><?= te('Neues Projekt') ?></h5><button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button></div>
          <div class="modal-body">
            <div class="row g-3">
              <div class="col-md-8"><label class="form-label"><?= te('Titel *') ?></label><input type="text" name="title" class="form-control" required></div>
              <div class="col-md-4"><label class="form-label"><?= te('Kategorie') ?></label><input type="text" name="category" class="form-control"></div>

              <div class="col-12"><label class="form-label"><?= te('Kunde') ?></label>
                <select name="contact_id" id="a_contact" class="form-select"><option value=""><?= te('-- Ohne Kunde --') ?></option><?php foreach($all_contacts as $c): ?><option value="<?=$c['id']?>"><?=htmlspecialchars($c['name'])?></option><?php endforeach; ?></select>
              </div>
              <div class="col-12">
                <span class="form-label d-block"><?= te('Weitere Beteiligte') ?></span>
                <div id="a_members"><?= task_members_auswahl($all_contacts, 'a') ?></div>
              </div>

              <div class="col-12"><label class="form-label"><?= te('Hauptzuständig') ?></label>
                <select name="lead_user_id" id="a_lead" class="form-select"><option value=""><?= te('-- Niemand --') ?></option><?php foreach($alle_benutzer as $u): ?><option value="<?=(int)$u['id']?>" <?= (int)$u['id'] === (int)($_SESSION['admin_id'] ?? 0) ? 'selected' : '' ?>><?=htmlspecialchars(benutzer_anzeige($u))?></option><?php endforeach; ?></select>
              </div>
              <div class="col-12">
                <span class="form-label d-block"><?= te('Weitere Zuständige') ?></span>
                <div id="a_users"><?= task_users_auswahl($alle_benutzer, 'a') ?></div>
              </div>

              <div class="col-md-6"><label class="form-label"><?= te('Start') ?></label><input type="date" name="start_date" class="form-control"></div>
              <div class="col-md-6"><label class="form-label"><?= te('Deadline') ?></label><input type="date" name="deadline" class="form-control"></div>
              <div class="col-md-6"><label class="form-label" for="a_budget"><?= te('Budget') ?></label><div class="input-group"><input type="text" inputmode="decimal" name="budget_amount" id="a_budget" class="form-control" placeholder="<?= te('leer = keins') ?>"><span class="input-group-text">€</span></div></div>
              <div class="col-12"><label class="form-label"><?= te('Beschreibung') ?></label><textarea name="description" class="form-control" rows="4"></textarea></div>

              <div class="col-12">
                <a class="small text-decoration-none" data-bs-toggle="collapse" href="#a_links_box" role="button" aria-expanded="false"><i class="bi bi-link-45deg"></i> <?= te('Anknüpfen an ein anderes Projekt') ?></a>
                <div class="collapse mt-2" id="a_links_box"><div id="a_links"><?= task_links_auswahl($alle_projekte, $kontakte_nach_id, 'a') ?></div></div>
              </div>
            </div>
          </div>
          <div class="modal-footer"><button type="submit" class="btn btn-primary px-4 fw-bold"><?= te('Projekt anlegen') ?></button></div>
        </form>
      </div>
    </div>
  </div>

  <div class="modal fade" id="editTaskModal" tabindex="-1" data-bs-backdrop="static" data-bs-keyboard="false">
    <div class="modal-dialog modal-lg">
      <div class="modal-content">
        <div class="modal-header bg-dark text-white"><h5><?= te('Projekt bearbeiten') ?></h5><button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button></div>
        <div class="modal-body">
            <form method="POST" id="editTaskForm" enctype="multipart/form-data">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="edit_task">
                <input type="hidden" name="task_id" id="e_id">
                <div class="row g-3">
                    <div class="col-md-8"><label class="form-label"><?= te('Titel') ?></label><input type="text" name="title" id="e_title" class="form-control" required></div>
                    <div class="col-md-4"><label class="form-label"><?= te('Kategorie') ?></label><input type="text" name="category" id="e_cat" class="form-control"></div>
                    <div class="col-md-12"><label class="form-label text-warning fw-bold"><?= te('Feedback vom Portal') ?></label><div id="e_feedback" class="p-3 bg-subtle rounded border scroll-box-sm" style="min-height:80px;"></div></div>
                    <div class="col-md-12"><label class="form-label fw-bold"><?= te('Projekt-Dateien') ?></label><div id="e_assets" class="asset-list p-2 bg-subtle rounded border scroll-box-sm"></div></div>
                    
                    <div class="col-md-12 border-top pt-3 mt-2">
                        <label class="form-label fw-bold"><?= te('Eigene Dateien hinzufügen') ?></label>
                        <input type="file" id="adminAssetUpload" class="form-control form-control-sm border-primary" multiple>
                        <small class="text-muted" style="font-size:11px;"><?= te('Der Upload startet sofort nach der Auswahl. Die Dateien sind für den Kunden im Portal sofort sichtbar.') ?></small>
                        
                        <div class="progress mt-2 shadow-sm" id="adminUploadProgressContainer" style="display:none; height:15px; border-radius: 4px;">
                            <div id="adminUploadProgressBar" class="progress-bar progress-bar-striped progress-bar-animated bg-primary" style="width: 0%; font-size:10px; font-weight:bold;">0%</div>
                        </div>
                    </div>

                    <div class="col-12"><label class="form-label"><?= te('Kunde') ?></label><select name="contact_id" id="e_contact" class="form-select"><option value=""><?= te('-- Ohne Kunde --') ?></option><?php foreach($all_contacts as $c): ?><option value="<?=$c['id']?>"><?=htmlspecialchars($c['name'])?></option><?php endforeach; ?></select></div>
                    <div class="col-12">
                      <span class="form-label d-block"><?= te('Weitere Beteiligte') ?></span>
                      <div id="e_members"><?= task_members_auswahl($all_contacts, 'e') ?></div>
                      <div class="form-text">
                        <?php
                          // Der Verweis steckt im Satz, deshalb %s statt zweier
                          // Halbsaetze: eine Uebersetzung darf die Wortstellung
                          // aendern, ohne dass der Link an der falschen Stelle landet.
                          $_kontakte_link = '<a href="contacts" target="_blank" rel="noopener">'
                                          . te('Kontakte') . '</a>';
                        ?>
                        <?= t('Jeder Beteiligte sieht das Projekt in seinem eigenen Portal — dafür braucht er unter %s einen Portal-Zugang. Der Kunde oben ist immer dabei.', $_kontakte_link) ?>
                      </div>
                    </div>

                    <div class="col-12"><label class="form-label"><?= te('Hauptzuständig') ?></label>
                      <select name="lead_user_id" id="e_lead" class="form-select"><option value=""><?= te('-- Niemand --') ?></option><?php foreach($alle_benutzer as $u): ?><option value="<?=(int)$u['id']?>"><?=htmlspecialchars(benutzer_anzeige($u))?></option><?php endforeach; ?></select>
                    </div>
                    <div class="col-12">
                      <span class="form-label d-block"><?= te('Weitere Zuständige') ?></span>
                      <div id="e_users"><?= task_users_auswahl($alle_benutzer, 'e') ?></div>
                      <div class="form-text"><?= te('Zuständigkeit ist Information und Filter, keine Zugangsbeschränkung.') ?></div>
                    </div>
                    <div class="col-md-6"><label class="form-label"><?= te('Start') ?></label><input type="date" name="start_date" id="e_start" class="form-control"></div>
                    <div class="col-md-6"><label class="form-label"><?= te('Deadline') ?></label><input type="date" name="deadline" id="e_deadline" class="form-control"></div>
                    <div class="col-md-6">
                      <label class="form-label" for="e_budget"><?= te('Budget') ?></label>
                      <div class="input-group">
                        <input type="text" inputmode="decimal" name="budget_amount" id="e_budget" class="form-control" placeholder="<?= te('leer = keins') ?>">
                        <span class="input-group-text">€</span>
                      </div>
                      <div class="form-text"><?= te('Der vereinbarte Preis. Verglichen wird er mit dem Wert der erfassten Zeit.') ?></div>
                    </div>
                    <div class="col-12"><label class="form-label"><?= te('Beschreibung') ?></label><textarea name="description" id="e_desc" class="form-control" rows="4"></textarea></div>
                    <div class="col-12">
                      <a class="small text-decoration-none" data-bs-toggle="collapse" href="#e_links_box" role="button" aria-expanded="false" id="e_links_toggle"><i class="bi bi-link-45deg"></i> <?= te('Anknüpfen an ein anderes Projekt') ?></a>
                      <div class="collapse mt-2" id="e_links_box"><div id="e_links"><?= task_links_auswahl($alle_projekte, $kontakte_nach_id, 'e') ?></div></div>
                      <div class="form-text"><?= te('Was auf andere Projekte zeigt, wird dort ebenfalls angezeigt. Rückverweise von anderen Projekten ändern Sie dort.') ?></div>
                    </div>
                </div>
            </form>
        </div>
        <div class="modal-footer d-flex justify-content-between bg-subtle">
            <button type="button" class="btn btn-outline-danger fw-bold" onclick="triggerDeleteFromEdit()"><i class="bi bi-trash3-fill"></i> <?= te('Löschen') ?></button>
            <button type="submit" form="editTaskForm" class="btn btn-primary px-4 fw-bold"><?= te('Speichern') ?></button>
        </div>
      </div>
    </div>
  </div>

  <div class="modal fade" id="assetPreviewModal" tabindex="-1" aria-labelledby="assetPreviewTitle" aria-hidden="true">
      <div class="modal-dialog modal-xl modal-dialog-centered">
          <div class="modal-content border-0 shadow">
              <div class="modal-header py-2">
                  <h6 class="modal-title m-0 text-truncate" id="assetPreviewTitle"></h6>
                  <span class="small text-muted ms-3 flex-shrink-0" id="assetPreviewCounter"></span>
                  <button type="button" class="btn-close ms-2" data-bs-dismiss="modal" aria-label="<?= te('Schließen') ?>"></button>
              </div>
              <div class="modal-body p-0">
                  <div class="asset-preview-stage" id="assetPreviewStage"></div>
              </div>
              <div class="modal-footer p-2 d-flex justify-content-between bg-subtle">
                  <div class="d-flex gap-1">
                      <button type="button" class="btn btn-sm btn-outline-secondary" id="assetPreviewPrev" title="<?= te('Vorherige Datei') ?>"><i class="bi bi-chevron-left"></i></button>
                      <button type="button" class="btn btn-sm btn-outline-secondary" id="assetPreviewNext" title="<?= te('Nächste Datei') ?>"><i class="bi bi-chevron-right"></i></button>
                  </div>
                  <div class="d-flex gap-2">
                      <a class="btn btn-sm btn-outline-secondary" id="assetPreviewOpen" target="_blank" rel="noopener"><i class="bi bi-box-arrow-up-right me-1"></i><?= te('In neuem Tab öffnen') ?></a>
                      <a class="btn btn-sm btn-primary" id="assetPreviewDownload" download><i class="bi bi-download me-1"></i><?= te('Herunterladen') ?></a>
                  </div>
              </div>
          </div>
      </div>
  </div>

  <div class="modal fade" id="deleteAssetModal" tabindex="-1">
      <div class="modal-dialog modal-sm modal-dialog-centered">
          <div class="modal-content border-0 shadow">
              <form method="POST">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="delete_asset">
                  <input type="hidden" name="asset_id" id="delete_asset_id">
                  <div class="modal-header bg-danger text-white">
                      <h6 class="modal-title m-0"><i class="bi bi-exclamation-triangle-fill me-2"></i><?= te('Datei löschen') ?></h6>
                      <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                  </div>
                  <div class="modal-body text-center py-4">
                      <p class="mb-0 fw-bold"><?= te('Möchtest du diese Datei wirklich endgültig löschen?') ?></p>
                  </div>
                  <div class="modal-footer p-2 d-flex justify-content-between bg-subtle">
                      <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal"><?= te('Abbrechen') ?></button>
                      <button type="submit" class="btn btn-danger btn-sm px-3 fw-bold"><?= te('Ja, löschen') ?></button>
                  </div>
              </form>
          </div>
      </div>
  </div>

  <div class="modal fade" id="deleteMilestoneModal" tabindex="-1">
      <div class="modal-dialog modal-sm modal-dialog-centered">
          <div class="modal-content border-0 shadow">
              <form method="POST">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="delete_milestone">
                  <input type="hidden" name="milestone_id" id="delete_milestone_id">
                  <div class="modal-header bg-danger text-white">
                      <h6 class="modal-title m-0"><i class="bi bi-exclamation-triangle-fill me-2"></i><?= te('Meilenstein löschen') ?></h6>
                      <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                  </div>
                  <div class="modal-body text-center py-4">
                      <p class="mb-0 fw-bold"><?= te('Möchtest du diesen Meilenstein wirklich löschen?') ?></p>
                  </div>
                  <div class="modal-footer p-2 d-flex justify-content-between bg-subtle">
                      <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal"><?= te('Abbrechen') ?></button>
                      <button type="submit" class="btn btn-danger btn-sm px-3 fw-bold"><?= te('Ja, löschen') ?></button>
                  </div>
              </form>
          </div>
      </div>
  </div>

  <!-- MEILENSTEIN BENACHRICHTIGUNGS-MODAL -->
  <div class="modal fade" id="msNotifyModal" tabindex="-1" data-bs-backdrop="static">
      <div class="modal-dialog modal-sm modal-dialog-centered">
          <div class="modal-content border-0 shadow">
              <div class="modal-header border-0 pb-0">
                  <h6 class="modal-title fw-bold"><i class="bi bi-envelope-fill text-primary me-2"></i><?= te('Kunde benachrichtigen?') ?></h6>
              </div>
              <div class="modal-body text-center py-3">
                  <p class="mb-0 text-muted small"><?= te('Soll der Kunde per E-Mail über den abgeschlossenen Meilenstein informiert werden?') ?></p>
              </div>
              <div class="modal-footer p-2 d-flex gap-2 justify-content-center border-0 bg-subtle">
                  <button type="button" class="btn btn-primary btn-sm px-4 fw-bold" id="msNotifyYes"><i class="bi bi-send me-1"></i><?= te('Ja, senden') ?></button>
                  <button type="button" class="btn btn-outline-secondary btn-sm px-4" id="msNotifyNo"><?= te('Nein') ?></button>
              </div>
          </div>
      </div>
  </div>

  <div class="modal fade" id="deleteConfirmModal" tabindex="-1">
      <div class="modal-dialog modal-sm modal-dialog-centered">
          <div class="modal-content border-0 shadow">
              <form method="POST">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="delete_task">
                  <input type="hidden" name="task_id" id="delete_confirm_id">
                  <div class="modal-header bg-danger text-white">
                      <h6 class="modal-title m-0"><i class="bi bi-exclamation-triangle-fill me-2"></i><?= te('Projekt löschen') ?></h6>
                      <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                  </div>
                  <div class="modal-body text-center py-4">
                      <p class="mb-0 fw-bold"><?= te('Möchtest du dieses Projekt wirklich endgültig löschen?') ?></p>
                  </div>
                  <div class="modal-footer p-2 d-flex justify-content-between bg-subtle">
                      <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal"><?= te('Abbrechen') ?></button>
                      <button type="submit" class="btn btn-danger btn-sm px-3 fw-bold"><?= te('Ja, löschen') ?></button>
                  </div>
              </form>
          </div>
      </div>
  </div>
  
  <div class="modal fade" id="invoiceModal" tabindex="-1" data-bs-backdrop="static" data-bs-keyboard="false">
    <div class="modal-dialog modal-xl">
      <div class="modal-content border-0 shadow">
        <form action="invoice" method="POST" target="_blank">
          <?= csrf_field() ?>
          <input type="hidden" name="contact_id" id="inv_contact_id">
          
          <div class="modal-header bg-dark text-white"><h5><i class="bi bi-file-earmark-pdf me-2"></i> <?= te('Rechnung konfigurieren') ?></h5><button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button></div>
          <div class="modal-body p-4 bg-subtle">
            <div class="row mb-4">
              <div class="col-md-6">
                <div class="card border-0 shadow-sm p-3 h-100">
                  <h6 class="fw-bold text-primary mb-2"><?= te('Absender (Meine Daten)') ?></h6>
                  <input type="text" name="sender_name" class="form-control form-control-sm mb-1" value="<?= COMPANY_NAME ?>">
                  <input type="text" name="sender_street" class="form-control form-control-sm mb-1" placeholder="<?= te('Straße & Hausnr. (optional)') ?>">
                  <input type="text" name="sender_city" class="form-control form-control-sm mb-1" placeholder="<?= te('PLZ & Ort (optional)') ?>">
                  <input type="text" name="sender_email" class="form-control form-control-sm mb-1" value="<?= ADMIN_EMAIL ?>">
                  <input type="text" name="sender_website" class="form-control form-control-sm mb-1" value="<?= str_replace(['http://', 'https://', 'www.'], '', MAIN_WEBSITE) ?>">
                  <input type="text" name="sender_line1" class="form-control form-control-sm mb-1 border-info-subtle" placeholder="<?= te('Zusatzzeile 1 (z.B. Steuernummer)') ?>">
                  <input type="text" name="sender_line2" class="form-control form-control-sm mb-1 border-info-subtle" placeholder="<?= te('Zusatzzeile 2 (Optional)') ?>">
                </div>
              </div>
              <div class="col-md-6">
                <div class="card border-0 shadow-sm p-3 h-100">
                  <h6 class="fw-bold text-primary mb-2"><?= te('Empfänger (Kunde)') ?></h6>
                  
                  <select class="form-select form-select-sm mb-2" onchange="autoFillInv(this)">
                      <option value=""><?= te('-- Kunde aus CRM laden --') ?></option>
                      <?php foreach($all_contacts as $c): ?>
                          <option value="<?=$c['id']?>" data-name="<?=htmlspecialchars($c['company'] ?: $c['name'])?>" data-street="<?=htmlspecialchars((string) $c['street'])?>" data-city="<?=htmlspecialchars(trim($c['zip'] . ' ' . $c['city']))?>"><?=htmlspecialchars($c['name'])?></option>
                      <?php endforeach; ?>
                  </select>

                  <input type="text" name="client_name" id="inv_client_name" class="form-control form-control-sm mb-1" placeholder="<?= te('Name/Firma') ?>" required>
                  <input type="text" name="client_street" id="inv_client_street" class="form-control form-control-sm mb-1" placeholder="<?= te('Straße') ?>">
                  <input type="text" name="client_city" id="inv_client_city" class="form-control form-control-sm mb-1" placeholder="<?= te('PLZ & Ort') ?>">
                  <input type="text" name="client_country" value="Deutschland" class="form-control form-control-sm mb-1">
                  <input type="text" name="client_line1" class="form-control form-control-sm mb-1 border-info-subtle" placeholder="<?= te('Zusatzzeile 1 (z.B. Abteilung)') ?>">
                  <input type="text" name="client_line2" class="form-control form-control-sm mb-1 border-info-subtle" placeholder="<?= te('Zusatzzeile 2 (Optional)') ?>">
                </div>
              </div>
            </div>
            <div class="row mb-4">
              <div class="col-md-3"><label class="fw-bold small"><?= te('Rechnungsnummer') ?></label><input type="text" name="invoice_number" id="inv_number" class="form-control fw-bold text-primary" readonly></div>
              <div class="col-md-3"><label class="fw-bold small"><?= te('Datum') ?></label><input type="date" name="invoice_date" class="form-control" value="<?=date('Y-m-d')?>"></div>
              <div class="col-md-3"><label class="fw-bold small"><?= te('MwSt-Regel') ?></label><select name="tax_type" id="inv_tax" class="form-select" onchange="calcInv()"><option value="kleinunternehmer" selected><?= te('Kleinunternehmer (0%)') ?></option><option value="regel"><?= te('Regelbesteuerung (19%)') ?></option></select></div>
              <div class="col-md-3"><label class="fw-bold small"><?= te('Modalität') ?></label><select name="installments" class="form-select"><option value="1"><?= te('Einmalzahlung') ?></option><option value="2"><?= te('2 Raten') ?></option><option value="3"><?= te('3 Raten') ?></option><option value="abo"><?= te('Monatliches Abo') ?></option></select></div>
            </div>
            
            <div class="card border-0 shadow-sm mb-4">
                <div class="card-body">
                    <h6><?= te('Positionen') ?></h6>
                    <div id="invoice-items-container"></div>
                    <button type="button" class="btn btn-sm btn-outline-primary mt-2" onclick="addInvoiceRow('', 1, 60)"><?= te('+ Hinzufügen') ?></button>
                    
                    <div class="mt-4 pt-3 border-top">
                        <div class="row justify-content-end text-end g-2">
                            <div class="col-md-4 col-6 fw-bold"><?= te('Netto:') ?></div><div class="col-md-3 col-6" id="inv_netto">0,00 €</div>
                        </div>
                        <div class="row justify-content-end text-end g-2" id="inv_tax_row" style="display:none;">
                            <div class="col-md-4 col-6 fw-bold"><?= te('MwSt (19%):') ?></div><div class="col-md-3 col-6" id="inv_tax_val">0,00 €</div>
                        </div>
                        <div class="row justify-content-end text-end g-2 mt-1">
                            <div class="col-md-4 col-6 fw-bold text-primary fs-5"><?= te('Brutto:') ?></div><div class="col-md-3 col-6 fw-bold text-primary fs-5"><span id="inv_total">0,00</span> €</div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="row">
                <div class="col-md-6 mb-3"><label class="fw-bold small"><?= te('Bankverbindung (IBAN)') ?></label><input type="text" name="iban" class="form-control form-control-sm" placeholder="<?= te('DE12 3456...') ?>"></div>
                <div class="col-md-6 mb-3"><label class="fw-bold small"><?= te('PayPal / Notiz') ?></label><input type="text" name="paypal" class="form-control form-control-sm mb-2" placeholder="<?= te('PayPal Adresse (Optional)') ?>"><textarea name="notes" class="form-control form-control-sm" placeholder="<?= te('Z.B. Vielen Dank für das Vertrauen!') ?>" rows="2"></textarea></div>
            </div>
          </div>
          <div class="modal-footer"><button type="submit" class="btn btn-primary px-4 fw-bold" onclick="setTimeout(()=>window.location.reload(), 1500)"><?= te('PDF erstellen & verbuchen') ?></button></div>
        </form>
      </div>
    </div>
  </div>

  <script>
    // OPTISCHES FEEDBACK FÜR AUFKLAPP-MENÜS
    document.addEventListener('DOMContentLoaded', () => {
        document.querySelectorAll('.collapse').forEach(collapseEl => {
            collapseEl.addEventListener('show.bs.collapse', function () {
                let btn = document.querySelector('[data-bs-target="#' + this.id + '"]');
                if(btn) {
                    if(this.id.startsWith('fb_')) {
                        btn.classList.remove('btn-outline-warning');
                        btn.classList.add('btn-warning', 'text-dark', 'fw-bold');
                    }
                    if(this.id.startsWith('up_')) {
                        btn.classList.remove('btn-outline-info');
                        btn.classList.add('btn-info', 'text-dark', 'fw-bold');
                    }
                }
            });
            collapseEl.addEventListener('hide.bs.collapse', function () {
                let btn = document.querySelector('[data-bs-target="#' + this.id + '"]');
                if(btn) {
                    if(this.id.startsWith('fb_')) {
                        btn.classList.add('btn-outline-warning');
                        btn.classList.remove('btn-warning', 'fw-bold');
                    }
                    if(this.id.startsWith('up_')) {
                        btn.classList.add('btn-outline-info');
                        btn.classList.remove('btn-info', 'fw-bold');
                    }
                }
            });
        });
    });

    function toggleTimer(id, act) {
        const xhr = new XMLHttpRequest(); xhr.open("POST", "tasks", true); xhr.setRequestHeader("Content-Type", "application/x-www-form-urlencoded");
        xhr.onload = () => window.location.reload(); xhr.send("ajax_action="+act+"&task_id="+id);
    }
    
    const contactData = <?= json_encode(array_column($all_contacts, null, 'id')) ?>;
    
    const editModal = new bootstrap.Modal(document.getElementById('editTaskModal'));
    const deleteModal = new bootstrap.Modal(document.getElementById('deleteConfirmModal'));
    
    // NEU: Modals für Asset & Meilenstein initialisieren
    const deleteAssetModal = new bootstrap.Modal(document.getElementById('deleteAssetModal'));
    const deleteMilestoneModal = new bootstrap.Modal(document.getElementById('deleteMilestoneModal'));

    // ==========================================
    // PROJEKTDATEIEN: VORSCHAU, AUSWAHL, ZIP
    // ==========================================
    function escHtml(s) {
        return String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
    }

    const ASSET_ZIP_OK = <?= json_encode(class_exists('ZipArchive')) ?>;
    const ASSET_TXT = {
        auswahl:   <?= tjs('Alle auswählen') ?>,
        gewaehlt:  <?= tjs('%s ausgewählt') ?>,
        keine:     <?= tjs('Für diesen Dateityp gibt es keine Vorschau.') ?>,
        zaehler:   <?= tjs('%s von %s') ?>
    };
    const assetPreviewModal = new bootstrap.Modal(document.getElementById('assetPreviewModal'));
    let assetPreviewList = [];
    let assetPreviewIndex = 0;

    function assetUrl(id, dl) {
        return 'file?type=asset&id=' + encodeURIComponent(id) + (dl ? '&dl=1' : '');
    }

    function assetArt(name) {
        const endung = (String(name).split('.').pop() || '').toLowerCase();
        if (['png', 'jpg', 'jpeg', 'gif', 'webp'].includes(endung)) return 'bild';
        if (endung === 'pdf') return 'pdf';
        if (endung === 'txt') return 'text';
        return 'keine';
    }

    function assetRows(list) {
        return Array.from(list.querySelectorAll('.asset-row'));
    }

    function assetZeigen(index) {
        if (!assetPreviewList.length) return;
        assetPreviewIndex = (index + assetPreviewList.length) % assetPreviewList.length;
        const datei = assetPreviewList[assetPreviewIndex];
        const stage = document.getElementById('assetPreviewStage');
        const url = assetUrl(datei.id, false);

        document.getElementById('assetPreviewTitle').textContent = datei.name;
        document.getElementById('assetPreviewCounter').textContent = assetPreviewList.length > 1
            ? ASSET_TXT.zaehler.replace('%s', assetPreviewIndex + 1).replace('%s', assetPreviewList.length) : '';
        document.getElementById('assetPreviewDownload').href = assetUrl(datei.id, true);
        const open = document.getElementById('assetPreviewOpen');
        open.href = url;
        document.getElementById('assetPreviewPrev').disabled = assetPreviewList.length < 2;
        document.getElementById('assetPreviewNext').disabled = assetPreviewList.length < 2;

        stage.replaceChildren();
        const art = assetArt(datei.name);
        open.classList.toggle('d-none', art === 'keine');
        if (art === 'bild') {
            const img = document.createElement('img');
            img.className = 'asset-preview-img';
            img.alt = datei.name;
            img.src = url;
            stage.appendChild(img);
        } else if (art === 'pdf' || art === 'text') {
            const frame = document.createElement('iframe');
            frame.className = 'asset-preview-frame';
            frame.title = datei.name;
            frame.src = url;
            stage.appendChild(frame);
        } else {
            const leer = document.createElement('div');
            leer.className = 'asset-preview-empty text-center text-muted';
            leer.innerHTML = '<i class="bi bi-file-earmark display-4 d-block mb-2"></i>';
            leer.appendChild(document.createTextNode(ASSET_TXT.keine));
            stage.appendChild(leer);
        }
    }

    function assetAuswahlAktualisieren(list) {
        const boxen = Array.from(list.querySelectorAll('.asset-select'));
        if (!boxen.length) return;
        const gewaehlt = boxen.filter(b => b.checked).length;
        const alle = list.querySelector('.asset-select-all');
        if (alle) {
            alle.checked = gewaehlt === boxen.length;
            alle.indeterminate = gewaehlt > 0 && gewaehlt < boxen.length;
        }
        const zaehler = list.querySelector('.asset-sel-count');
        if (zaehler) zaehler.textContent = gewaehlt ? ASSET_TXT.gewaehlt.replace('%s', gewaehlt) : ASSET_TXT.auswahl;
        const knopf = list.querySelector('.asset-dl-selected');
        if (knopf) {
            knopf.classList.toggle('d-none', gewaehlt === 0);
            knopf.querySelector('.asset-dl-selected-label').textContent = gewaehlt;
        }
        assetRows(list).forEach(r => r.classList.toggle('is-selected', !!r.querySelector('.asset-select')?.checked));
    }

    // Mit ZIP-Erweiterung ein Archiv vom Server; ohne sie jede Datei
    // einzeln, kurz versetzt - sonst verwirft der Browser alle bis auf
    // den ersten Download.
    function assetsHerunterladen(list, nurAuswahl) {
        const rows = assetRows(list).filter(r => !nurAuswahl || r.querySelector('.asset-select')?.checked);
        if (!rows.length) return;
        const ids = rows.map(r => r.dataset.assetId);
        if (ids.length === 1) {
            window.location.href = assetUrl(ids[0], true);
            return;
        }
        if (ASSET_ZIP_OK) {
            let url = 'tasks?assets_zip=' + encodeURIComponent(list.dataset.taskId);
            if (nurAuswahl) url += '&ids=' + ids.map(encodeURIComponent).join(',');
            window.location.href = url;
            return;
        }
        ids.forEach((id, i) => setTimeout(() => {
            const a = document.createElement('a');
            a.href = assetUrl(id, true);
            a.download = '';
            document.body.appendChild(a);
            a.click();
            a.remove();
        }, i * 400));
    }

    document.addEventListener('click', e => {
        const vorschau = e.target.closest('.asset-preview-link');
        if (vorschau) {
            const row = vorschau.closest('.asset-row');
            const list = row.closest('.asset-list') || row.parentElement;
            const rows = assetRows(list);
            assetPreviewList = rows.map(r => ({ id: r.dataset.assetId, name: r.dataset.assetName }));
            assetZeigen(rows.indexOf(row));
            assetPreviewModal.show();
            return;
        }
        const alle = e.target.closest('.asset-dl-all');
        if (alle) { assetsHerunterladen(alle.closest('.asset-list'), false); return; }
        const auswahl = e.target.closest('.asset-dl-selected');
        if (auswahl) { assetsHerunterladen(auswahl.closest('.asset-list'), true); return; }
    });

    document.addEventListener('change', e => {
        const list = e.target.closest('.asset-list');
        if (!list) return;
        if (e.target.classList.contains('asset-select-all')) {
            list.querySelectorAll('.asset-select').forEach(b => { b.checked = e.target.checked; });
        }
        if (e.target.classList.contains('asset-select') || e.target.classList.contains('asset-select-all')) {
            assetAuswahlAktualisieren(list);
        }
    });

    document.getElementById('assetPreviewPrev').addEventListener('click', () => assetZeigen(assetPreviewIndex - 1));
    document.getElementById('assetPreviewNext').addEventListener('click', () => assetZeigen(assetPreviewIndex + 1));
    document.getElementById('assetPreviewModal').addEventListener('keydown', e => {
        if (e.key === 'ArrowLeft')  { e.preventDefault(); assetZeigen(assetPreviewIndex - 1); }
        if (e.key === 'ArrowRight') { e.preventDefault(); assetZeigen(assetPreviewIndex + 1); }
    });
    // Beim Schliessen leeren: ein PDF im iframe liefe sonst weiter, und
    // beim naechsten Oeffnen blitzte kurz die alte Datei auf.
    document.getElementById('assetPreviewModal').addEventListener('hidden.bs.modal', () => {
        document.getElementById('assetPreviewStage').replaceChildren();
    });

    // NEU: Funktionen zum Aufrufen der neuen Lösch-Modals
    function openDeleteAssetModal(id) {
        document.getElementById('delete_asset_id').value = id;
        deleteAssetModal.show();
    }

    function openDeleteMilestoneModal(id) {
        document.getElementById('delete_milestone_id').value = id;
        deleteMilestoneModal.show();
    }
    
    function openEditModal(task) {
        document.getElementById('e_id').value = task.id;
        document.getElementById('e_title').value = task.title;
        document.getElementById('e_cat').value = task.category;
        document.getElementById('e_desc').value = task.description;
        document.getElementById('e_contact').value = task.contact_id;
        
        let sd = task.start_date ? task.start_date.split(' ')[0] : '';
        let dd = task.deadline ? task.deadline.split(' ')[0] : '';
        document.getElementById('e_start').value = sd;
        document.getElementById('e_deadline').value = dd;
        // Ohne Budget bleibt das Feld leer - eine 0 darin waere die
        // Aussage, das Projekt duerfe nichts kosten.
        document.getElementById('e_budget').value =
            task.budget_amount ? String(task.budget_amount).replace('.', ',') : '';
        
        const feedbackEl = document.getElementById('e_feedback');
        if (task.client_feedback) {
            feedbackEl.textContent = task.client_feedback;
            feedbackEl.innerHTML = feedbackEl.innerHTML.replace(/\n/g, '<br>');
        } else {
            feedbackEl.textContent = <?= tjs('Kein Feedback.') ?>;
        }
        
        let assetHtml = '';
        if(task.assets.length > 0) {
            task.assets.forEach(a => {
                // Bei mehreren Beteiligten sagt "Kunde" nicht mehr, wer es war.
                // Name und Hochladender kommen aus dem Portal, also vom
                // Kunden - beides wird escaped, bevor es in innerHTML geht.
                // Vorher stand der Dateiname roh im Markup: ein Name
                // mit img-Tag und onerror-Attribut lief hier als Skript.
                const lader = (a.uploaded_by_name || '').trim();
                const id = parseInt(a.id, 10);
                let badge = (a.uploaded_by === 'admin')
                    ? '<span class="badge bg-primary me-2" style="font-size:9px; padding:3px 5px;">Admin</span>'
                    : '<span class="badge bg-secondary me-2" style="font-size:9px; padding:3px 5px;">' + escHtml(lader || 'Kunde') + '</span>';

                assetHtml += `<div class="asset-row d-flex justify-content-between align-items-center mb-1 bg-surface p-2 rounded border small shadow-sm" data-asset-id="${id}" data-asset-name="${escHtml(a.file_name)}"><span class="text-truncate d-flex align-items-center" style="max-width: 70%;">${badge} <button type="button" class="btn btn-link p-0 text-start text-truncate text-reset asset-preview-link">${escHtml(a.file_name)}</button></span><div class="d-flex gap-2"><button type="button" class="btn btn-link text-secondary p-0 shadow-none asset-preview-link"><i class="bi bi-eye"></i></button><a href="file?type=asset&id=${id}&dl=1" download><i class="bi bi-download"></i></a><button type="button" class="btn btn-link text-danger p-0 shadow-none" onclick="openDeleteAssetModal(${id})"><i class="bi bi-trash"></i></button></div></div>`;
            });
        } else { assetHtml = '<span class="small text-muted"><?= te('Keine Dokumente.') ?></span>'; }
        document.getElementById('e_assets').innerHTML = assetHtml;
        
        document.getElementById('adminAssetUpload').value = '';
        document.getElementById('adminUploadProgressContainer').style.display = 'none';
        
        // Beteiligte anhaken. Der Hauptkontakt wird mit angehakt und
        // gesperrt - er steht im Kundenfeld darueber und laesst sich hier
        // nicht abwaehlen.
        const mitglieder = (TASK_MEMBERS[task.id] || []).map(m => String(m.contact_id));
        const eMembers = document.getElementById('e_members');
        membersSetzen(eMembers, mitglieder, task.contact_id);
        membersFilterZuruecksetzen(eMembers);

        // Zustaendige: Lead ins Auswahlfeld, alle anderen anhaken.
        const zust  = TASK_USERS[task.id] || [];
        const lead  = (zust.find(function (z) { return z.role === 'lead'; }) || {}).user_id || '';
        document.getElementById('e_lead').value = lead ? String(lead) : '';
        const eUsers = document.getElementById('e_users');
        membersSetzen(eUsers, zust.map(function (z) { return String(z.user_id); }), lead, 'user_ids[]');
        membersFilterZuruecksetzen(eUsers);

        // Verknuepfungen: nur die eigenen (Richtung 'vor') sind hier
        // editierbar. Der Block klappt auf, wenn es welche gibt.
        const eigene = (TASK_LINKS[task.id] || []).filter(function (l) { return l.richtung === 'vor'; });
        linksSetzen(document.getElementById('e_links'), eigene, task.id);
        const box = document.getElementById('e_links_box');
        if (box) bootstrap.Collapse.getOrCreateInstance(box, { toggle: false })[eigene.length ? 'show' : 'hide']();

        editModal.show();
    }

    // AJAX Upload Logik
    document.getElementById('adminAssetUpload').addEventListener('change', function() {
        const files = this.files; 
        if(files.length === 0) return;

        const taskId = document.getElementById('e_id').value;
        if(!taskId) {
            alert(<?= tjs('Bitte speichern Sie das Projekt zuerst, bevor Sie Dateien hochladen!') ?>);
            this.value = '';
            return;
        }

        const fd = new FormData(); 
        fd.append('ajax_action', 'admin_upload_asset');
        fd.append('task_id', taskId);

        const MAX_SIZE = 100 * 1024 * 1024; // 100MB

        for(let f of files) {
            let ext = f.name.split('.').pop().toLowerCase();
            let forbidden = ['php', 'phtml', 'exe', 'sh', 'js', 'html', 'htm'];
            if(forbidden.includes(ext)) {
                alert(`Dateityp .${ext} ist aus Sicherheitsgründen nicht erlaubt!`);
                this.value = '';
                return;
            }
            if (f.size > MAX_SIZE) {
                alert(`Die Datei "${f.name}" ist zu groß (max. 100MB).`);
                this.value = ''; 
                return;
            }
            fd.append('admin_assets[]', f);
        }

        document.getElementById('adminUploadProgressContainer').style.display = 'flex';
        let pBar = document.getElementById('adminUploadProgressBar');
        pBar.classList.replace('bg-success', 'bg-primary');
        
        const xhr = new XMLHttpRequest();
        xhr.open('POST', 'tasks', true);
        
        xhr.upload.onprogress = (e) => { 
            if(e.lengthComputable) {
                let percent = Math.round((e.loaded / e.total) * 100);
                pBar.style.width = percent + '%';
                pBar.innerText = percent + '%';
            } 
        };

        xhr.onload = () => { 
            if(xhr.status === 200) {
                pBar.classList.replace('bg-primary', 'bg-success');
                pBar.innerText = <?= tjs('Upload erfolgreich!') ?>;
                
                let html = xhr.responseText.trim();
                let container = document.getElementById('e_assets');
                if(container.innerHTML.includes(<?= tjs('Keine Dokumente') ?>)) {
                    container.innerHTML = '';
                }
                container.innerHTML += html;
                
                setTimeout(() => {
                    document.getElementById('adminUploadProgressContainer').style.display = 'none';
                    pBar.style.width = '0%';
                    pBar.innerText = '';
                    document.getElementById('adminAssetUpload').value = '';
                }, 2000);

            } else {
                alert(<?= tjs('Fehler beim Upload!') ?>);
                document.getElementById('adminUploadProgressContainer').style.display = 'none';
            }
        };
        xhr.send(fd);
    });

    function openDeleteModal(id) {
        document.getElementById('delete_confirm_id').value = id;
        deleteModal.show();
    }

    function triggerDeleteFromEdit() {
        let id = document.getElementById('e_id').value;
        editModal.hide();
        openDeleteModal(id);
    }

    function addInvoiceRow(desc = '', qty = 1, price = 60) {
      const container = document.getElementById('invoice-items-container');
      const row = document.createElement('div'); row.className = 'row g-2 mb-2 pb-2 border-bottom inv-item-row';
      // Die Beschreibung kommt u. a. aus dem Projekttitel - escaped,
      // bevor sie in innerHTML geht.
      row.innerHTML = `<div class="col-7"><input type="text" name="item_desc[]" class="form-control form-control-sm" value="${escHtml(desc)}"></div><div class="col-2"><input type="number" step="0.01" name="item_qty[]" class="form-control form-control-sm inv-qty" value="${escHtml(qty)}" oninput="calcInv()"></div><div class="col-2"><input type="number" step="0.01" name="item_price[]" class="form-control form-control-sm inv-price" value="${escHtml(price)}" oninput="calcInv()"></div><div class="col-1"><button type="button" class="btn btn-sm btn-danger" onclick='this.parentElement.parentElement.remove(); calcInv();'>X</button></div>`;
      container.appendChild(row);
      calcInv();
    }

    function calcInv() {
        let netto = 0; 
        document.querySelectorAll('.inv-item-row').forEach(r => {
            netto += (parseFloat(r.querySelector('.inv-qty').value)||0) * (parseFloat(r.querySelector('.inv-price').value)||0);
        });
        let tax = (document.getElementById('inv_tax').value === 'regel') ? netto * 0.19 : 0;
        document.getElementById('inv_tax_row').style.display = tax > 0 ? 'flex' : 'none';
        document.getElementById('inv_netto').innerText = netto.toLocaleString('de-DE', {minimumFractionDigits:2}) + ' €';
        document.getElementById('inv_tax_val').innerText = tax.toLocaleString('de-DE', {minimumFractionDigits:2}) + ' €';
        document.getElementById('inv_total').innerText = (netto + tax).toLocaleString('de-DE', {minimumFractionDigits:2});
    }

    document.querySelectorAll('.invoice-btn').forEach(btn => {
      btn.addEventListener('click', function() {
          const cId = this.getAttribute('data-contact-id');

          // Die Nummer kommt vom Server. Frueher stand hier ein aus der
          // Uhrzeit gebauter Wert ("RE-20260904-193045") - eine zweite
          // Nummernserie neben der fortlaufenden aus finances.php. Fuer
          // Ausgangsrechnungen verlangt Paragraf 14 UStG genau eine,
          // fortlaufend und einmalig vergeben; dafuer gibt es
          // includes/numbering.php, das auf diesem Weg nie zum Zuge kam.
          // invoice.php prueft das Format noch einmal und vergibt
          // notfalls neu - dieser Wert hier ist nur die Anzeige.
          document.getElementById('inv_number').value = <?= tjs($next_inv_number ?? '') ?>;
          document.getElementById('inv_contact_id').value = cId || '';
          
          document.getElementById('inv_client_name').value = '';
          document.getElementById('inv_client_street').value = '';
          document.getElementById('inv_client_city').value = '';

          if(cId && contactData[cId]) {
              const c = contactData[cId];
              document.getElementById('inv_client_name').value = c.company || c.name;
              document.getElementById('inv_client_street').value = c.street || '';
              document.getElementById('inv_client_city').value = (c.zip || '') + " " + (c.city || '');
          }
          document.getElementById('invoice-items-container').innerHTML = '';

          // Der Stundensatz stand hier fest auf 60 - unabhaengig davon,
          // was mit dem Kunden vereinbart war. Jetzt kommt er aus dem
          // Projekt, sonst vom Kunden, sonst aus den Einstellungen.
          const stunden = this.getAttribute('data-hours');
          const satz    = this.getAttribute('data-rate') || '60';
          addInvoiceRow(<?= tjs('Service: ') ?> + this.getAttribute('data-task-title'), stunden, satz);

          // Welche Zeiterfassungen hier abgerechnet werden. invoice.php
          // vermerkt sie danach als abgerechnet, damit dieselbe Stunde
          // nicht ein zweites Mal auf einer Rechnung landet.
          const alt = document.getElementById('inv_time_ids');
          if (alt) alt.remove();
          const ids = this.getAttribute('data-time-ids') || '';
          if (ids) {
              const form = document.getElementById('inv_number').form;
              const box  = document.createElement('div');
              box.id = 'inv_time_ids';
              ids.split(',').forEach(id => {
                  const f = document.createElement('input');
                  f.type = 'hidden'; f.name = 'time_entry_ids[]'; f.value = id;
                  box.appendChild(f);
              });
              form.appendChild(box);
          }
      });
    });

    // MEILENSTEIN-BENACHRICHTIGUNGS-LOGIK
    const msNotifyModal = new bootstrap.Modal(document.getElementById('msNotifyModal'));
    let _pendingMsForm = null;
    const msNotifyEnabled = <?= setting('notify_milestone_email', '1') === '1' ? 'true' : 'false' ?>;

    document.querySelectorAll('.ms-toggle-form').forEach(form => {
        form.addEventListener('submit', function(e) {
            const completing  = this.dataset.completing === '1';
            const hasEmail    = this.dataset.hasEmail === '1';

            if (completing && hasEmail && msNotifyEnabled) {
                e.preventDefault();
                _pendingMsForm = this;
                msNotifyModal.show();
            }
            // Ohne E-Mail oder beim Rückgängigmachen: direkt submitten (notify_client bleibt 0)
            else if (!completing) {
                this.querySelector('.notify-input').value = '0';
            }
        });
    });

    document.getElementById('msNotifyYes').addEventListener('click', () => {
        if (_pendingMsForm) {
            _pendingMsForm.querySelector('.notify-input').value = '1';
            msNotifyModal.hide();
            _pendingMsForm.submit();
        }
    });

    document.getElementById('msNotifyNo').addEventListener('click', () => {
        if (_pendingMsForm) {
            _pendingMsForm.querySelector('.notify-input').value = '0';
            msNotifyModal.hide();
            _pendingMsForm.submit();
        }
    });

    function toggleMsComments(msId) {
        const thread = document.getElementById('ms-thread-' + msId);
        if (thread) thread.classList.toggle('d-none');
    }

    function sendAdminComment(msId) {
        const input = document.getElementById('ms-reply-' + msId);
        const msg   = input ? input.value.trim() : '';
        if (!msg) return;
        const fd = new FormData();
        fd.append('ajax_action', 'add_admin_ms_comment');
        fd.append('milestone_id', msId);
        fd.append('message', msg);
        fetch('tasks', { method: 'POST', body: fd })
            .then(r => r.json())
            .then(data => {
                if (!data.ok) return;
                const bubbles = document.getElementById('ms-bubbles-' + msId);
                const div = document.createElement('div');
                div.className = 'ms-com-bubble admin';
                div.innerHTML = '<div class="ms-com-meta">' + data.author_name + ' &bull; ' + data.created_at + '</div><div>' + data.message.replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;') + '</div>';
                bubbles.appendChild(div);
                input.value = '';
                // Update toggle count badge
                const thread = document.getElementById('ms-thread-' + msId);
                const toggleLink = thread.closest('.border-bottom').querySelector('.ms-com-toggle');
                if (toggleLink) {
                    const count = bubbles.querySelectorAll('.ms-com-bubble').length;
                    toggleLink.innerHTML = '<i class="bi bi-chat-dots"></i> ' + count;
                } else {
                    // No toggle link existed (no comments before) — add one
                    const actionsDiv = thread.closest('.border-bottom').querySelector('.d-flex.align-items-center.gap-1');
                    const a = document.createElement('a');
                    a.className = 'ms-com-toggle';
                    a.setAttribute('onclick', 'toggleMsComments(' + msId + ')');
                    a.innerHTML = '<i class="bi bi-chat-dots"></i> 1';
                    actionsDiv.insertBefore(a, actionsDiv.firstChild);
                }
            });
    }
  </script>

  <!-- ══════════ BETEILIGTE & ZUSTÄNDIGE ══════════ -->
  <div class="modal fade" id="membersModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
      <div class="modal-content">
        <div class="modal-header">
          <h6 class="modal-title m-0 fw-bold"><i class="bi bi-people me-2"></i><?= te('Beteiligte am Projekt') ?></h6>
          <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
        </div>
        <div class="modal-body">
          <div class="fw-bold text-strong-c mb-2" id="mm_title"></div>

          <ul class="nav nav-tabs nav-fill mb-3" role="tablist">
            <li class="nav-item" role="presentation"><button class="nav-link active" id="mm_tab_contacts" data-bs-toggle="tab" data-bs-target="#mm_pane_contacts" type="button" role="tab"><?= te('Beteiligte') ?></button></li>
            <li class="nav-item" role="presentation"><button class="nav-link" id="mm_tab_users" data-bs-toggle="tab" data-bs-target="#mm_pane_users" type="button" role="tab"><?= te('Zuständige') ?></button></li>
          </ul>

          <form method="POST" id="mm_form">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="set_task_contacts">
            <input type="hidden" name="task_id" id="mm_task_id">
            <div class="tab-content">
              <div class="tab-pane fade show active" id="mm_pane_contacts" role="tabpanel">
                <p class="text-muted small">
                  <?= te('Jeder Beteiligte sieht das Projekt in seinem eigenen Portal — mit eigenem Zugangslink und eigener PIN. So lässt sich einzeln entziehen, und jede Handlung im Portal trägt einen Namen.') ?>
                </p>
                <div id="mm_members"><?= task_members_auswahl($all_contacts, 'mm') ?></div>
                <div class="form-text mt-2">
                  <?php $_kontakte_link2 = '<a href="contacts">' . te('Kontakte') . '</a>'; ?>
                  <?= t('Ohne Portal-Zugang sieht die Person nichts — den Zugang vergeben Sie unter %s.', $_kontakte_link2) ?>
                </div>
              </div>
              <div class="tab-pane fade" id="mm_pane_users" role="tabpanel">
                <p class="text-muted small"><?= te('Wer intern an diesem Projekt arbeitet. Den Hauptzuständigen ändern Sie unter „Bearbeiten“.') ?></p>
                <div id="mm_users"><?= task_users_auswahl($alle_benutzer, 'mm') ?></div>
              </div>
            </div>
            <div class="d-flex justify-content-end gap-2 mt-3">
              <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal"><?= te('Abbrechen') ?></button>
              <button type="submit" class="btn btn-primary btn-sm fw-bold"><i class="bi bi-check-lg me-1"></i><?= te('Speichern') ?></button>
            </div>
          </form>
        </div>
      </div>
    </div>
  </div>

  <script>
  /* Beteiligte, Zustaendige und Verknuepfungen stehen bereits im
     Seitenquelltext - die Fenster bauen ihre Listen daraus, ohne
     weitere Anfrage. */
  const TASK_MEMBERS = <?= json_encode($task_members, JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_HEX_AMP) ?>;
  const TASK_USERS   = <?= json_encode($task_users,   JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_HEX_AMP) ?>;
  const TASK_LINKS   = <?= json_encode($task_links,   JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_HEX_AMP) ?>;

  /**
   * Setzt in einer Auswahlliste die Haken und sperrt den Hauptkontakt
   * bzw. den Lead. Gesperrt und nicht bloss angehakt: er haengt am
   * Projekt selbst, nicht an der Liste. Ein deaktiviertes Kaestchen
   * sendet nichts, er wird deshalb serverseitig ohnehin ergaenzt.
   *
   * feldname unterscheidet Kontakte (member_ids[]) und Benutzer
   * (user_ids[]) - dieselbe Liste, zwei Bedeutungen.
   */
  function membersSetzen(wurzel, ids, ownerId, feldname) {
      feldname = feldname || 'member_ids[]';
      wurzel.querySelectorAll('input[name="' + feldname + '"]').forEach(function (box) {
          const ist_owner = ownerId && box.value === String(ownerId);
          box.checked  = ist_owner || ids.includes(box.value);
          box.disabled = !!ist_owner;
          const zeile = box.closest('[data-member-row]');
          if (zeile) {
              zeile.classList.toggle('is-owner', !!ist_owner);
              const tag = zeile.querySelector('.member-owner-tag');
              if (tag) tag.hidden = !ist_owner;
          }
      });
  }

  /**
   * Baut die Zeilen der Verknuepfungsauswahl aus der Vorlage. Das eigene
   * Projekt wird in jeder Zeile ausgeblendet - man kann nicht an sich
   * selbst anknuepfen.
   */
  function linksSetzen(wurzel, links, eigeneId) {
      if (!wurzel) return;
      const picker = wurzel.querySelector('[data-link-picker]');
      const rows   = picker.querySelector('[data-link-rows]');
      rows.innerHTML = '';
      links.forEach(function (l) { linkZeile(picker, l, eigeneId); });
  }

  function linkZeile(picker, l, eigeneId) {
      const tpl  = picker.querySelector('[data-link-template]');
      const rows = picker.querySelector('[data-link-rows]');
      const frag = tpl.content.cloneNode(true);
      const row  = frag.querySelector('[data-link-row]');
      if (eigeneId) {
          const eigen = row.querySelector('select[name="link_task[]"] option[value="' + eigeneId + '"]');
          if (eigen) eigen.remove();
      }
      if (l) {
          row.querySelector('select[name="link_task[]"]').value = String(l.ziel_id);
          row.querySelector('select[name="link_kind[]"]').value = l.kind;
          row.querySelector('input[name="link_note[]"]').value  = l.note || '';
      }
      rows.appendChild(frag);
  }

  // "+ Verknuepfung" und "Entfernen" fuer jede Auswahl auf der Seite.
  document.addEventListener('click', function (e) {
      const add = e.target.closest('[data-link-add]');
      if (add) {
          const picker = add.closest('[data-link-picker]');
          const eigen  = picker.closest('form').querySelector('input[name="task_id"]');
          linkZeile(picker, null, eigen ? eigen.value : '');
          return;
      }
      const rem = e.target.closest('[data-link-remove]');
      if (rem) {
          const row = rem.closest('[data-link-row]');
          if (row) row.remove();
      }
  });

  function openMembers(taskId, titel, reiter) {
      document.getElementById('mm_title').textContent = titel;
      document.getElementById('mm_task_id').value = taskId;

      const leute = TASK_MEMBERS[taskId] || [];
      const owner = (leute.find(function (m) { return m.role === 'owner'; }) || {}).contact_id;
      membersSetzen(document.getElementById('mm_members'),
          leute.map(function (m) { return String(m.contact_id); }), owner, 'member_ids[]');
      membersFilterZuruecksetzen(document.getElementById('mm_members'));

      const zust = TASK_USERS[taskId] || [];
      const lead = (zust.find(function (z) { return z.role === 'lead'; }) || {}).user_id;
      membersSetzen(document.getElementById('mm_users'),
          zust.map(function (z) { return String(z.user_id); }), lead, 'user_ids[]');
      membersFilterZuruecksetzen(document.getElementById('mm_users'));

      const tab = document.getElementById(reiter === 'users' ? 'mm_tab_users' : 'mm_tab_contacts');
      if (tab) bootstrap.Tab.getOrCreateInstance(tab).show();
  }
  </script>

<script>
function toggleTalk(id) {
    var el = document.getElementById('talk-' + id);
    if (el) el.classList.toggle('d-none');
}
</script>

<script>
/* =====================================================================
   Beteiligten-Auswahl: Suchfeld und Hauptansprechpartner
   ---------------------------------------------------------------------
   Gilt fuer jede Liste mit data-member-picker - beide Fenster benutzen
   dieselbe, siehe includes/task_members.php.
   ===================================================================== */
(function () {
    /** Blendet aus, was nicht zum Suchwort passt. Rein im Browser. */
    function filtern(picker) {
        const feld = picker.querySelector('[data-member-filter]');
        const wort = (feld ? feld.value : '').trim().toLowerCase();
        let treffer = 0;

        picker.querySelectorAll('[data-member-row]').forEach(function (zeile) {
            // Auch die Firma zaehlt: man sucht oefter nach dem Unternehmen
            // als nach dem Namen der Person.
            const text  = zeile.textContent.toLowerCase();
            const box   = zeile.querySelector('input[type="checkbox"]');
            const passt = wort === '' || text.indexOf(wort) !== -1;
            if (passt) treffer++;
            // Wer angehakt ist, bleibt sichtbar - sonst verschwindet die
            // eigene Auswahl aus dem Blick, waehrend man weitersucht. Sie
            // zaehlt aber nicht als Treffer: sonst faende man bei einem
            // Suchwort ohne Treffer die eigene Auswahl vor und hielte sie
            // fuer das Ergebnis.
            zeile.hidden = !(passt || (box && box.checked));
        });

        // Eine Ueberschrift ohne sichtbare Zeile darunter verschwindet
        // mit - sonst stuende "Interessenten" ueber nichts.
        picker.querySelectorAll('[data-member-group]').forEach(function (kopf) {
            let el = kopf.nextElementSibling, sichtbar = false;
            while (el && !el.hasAttribute('data-member-group')) {
                if (el.hasAttribute('data-member-row') && !el.hidden) { sichtbar = true; break; }
                el = el.nextElementSibling;
            }
            kopf.hidden = !sichtbar;
        });

        const leer = picker.querySelector('.member-empty');
        if (leer) leer.hidden = !(wort !== '' && treffer === 0);
    }

    document.addEventListener('input', function (e) {
        if (e.target.matches('[data-member-filter]')) {
            filtern(e.target.closest('[data-member-picker]'));
        }
    });

    // Ein gerade abgehaktes Kaestchen darf nicht sofort verschwinden,
    // solange ein Suchwort steht - erst beim naechsten Tippen.
    document.addEventListener('change', function (e) {
        if (e.target.matches('[data-member-picker] input[type="checkbox"]')) {
            const zeile = e.target.closest('[data-member-row]');
            if (zeile) zeile.classList.toggle('is-checked', e.target.checked);
        }
    });

    /** Setzt das Suchfeld zurueck - beim Oeffnen eines Fensters. */
    window.membersFilterZuruecksetzen = function (wurzel) {
        if (!wurzel) return;
        const picker = wurzel.matches('[data-member-picker]')
            ? wurzel : wurzel.querySelector('[data-member-picker]');
        if (!picker) return;
        const feld = picker.querySelector('[data-member-filter]');
        if (feld) feld.value = '';
        filtern(picker);
        picker.querySelectorAll('[data-member-row]').forEach(function (zeile) {
            const box = zeile.querySelector('input[type="checkbox"]');
            zeile.classList.toggle('is-checked', !!(box && box.checked));
        });
        // Angehakte nach oben waere ein Sprung mitten im Lesen - die Liste
        // bleibt in ihrer Reihenfolge, nur der Anfang wird gezeigt.
        const liste = picker.querySelector('[data-member-list]');
        if (liste) liste.scrollTop = 0;
    };

    /* Wechselt im Bearbeiten-Fenster der Kunde, wandert die Sperre mit:
       der neue Hauptansprechpartner wird angehakt und festgesetzt, der
       alte wieder freigegeben. Ohne das bliebe ein Kaestchen gesperrt,
       das gar nicht mehr der Hauptkontakt ist. */
    const kundeFeld = document.getElementById('e_contact');
    if (kundeFeld) {
        kundeFeld.addEventListener('change', function () {
            const wurzel = document.getElementById('e_members');
            if (!wurzel) return;
            const ids = Array.from(wurzel.querySelectorAll('input[name="member_ids[]"]'))
                .filter(function (b) { return b.checked; })
                .map(function (b) { return b.value; });
            membersSetzen(wurzel, ids, this.value, 'member_ids[]');
        });
    }

    /* Dasselbe fuer den Lead - und fuer das Anlege-Fenster, das seine
       Felder mit a_ statt e_ benennt. */
    [['e_lead', 'e_users'], ['a_lead', 'a_users'], ['a_contact', 'a_members']].forEach(function (paar) {
        const feld = document.getElementById(paar[0]);
        if (!feld) return;
        const name = paar[1].endsWith('_users') ? 'user_ids[]' : 'member_ids[]';
        feld.addEventListener('change', function () {
            const wurzel = document.getElementById(paar[1]);
            if (!wurzel) return;
            const ids = Array.from(wurzel.querySelectorAll('input[name="' + name + '"]'))
                .filter(function (b) { return b.checked; })
                .map(function (b) { return b.value; });
            membersSetzen(wurzel, ids, this.value, name);
        });
        // Vorbelegung beim Laden (Anlege-Fenster: der Angemeldete ist Lead).
        if (feld.value) feld.dispatchEvent(new Event('change'));
    });
})();
</script>
<?php if ($_highlight > 0): ?>
<script>
  // Die hervorgehobene Karte in den sichtbaren Bereich holen. Kein
  // Sprungziel in der Adresse (#task-42): das scrollt vor dem Rendern
  // der Karten und landet daneben.
  (function () {
      var ziel = document.getElementById('task-<?= (int) $_highlight ?>');
      if (!ziel) return;
      ziel.scrollIntoView({ behavior: 'smooth', block: 'center' });
  })();
</script>
<?php endif; ?>

<?php require 'includes/layout_end.php'; ?>