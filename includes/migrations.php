<?php
/**
 * Schemaversionierung. Ersetzt die früheren AUTO-PATCH-Blöcke, die bei
 * jedem Request ein CREATE/ALTER TABLE versucht haben.
 *
 * Neue Migration: einen Eintrag am Ende von migrations() anhängen und
 * SCHEMA_VERSION erhöhen. Migrationen laufen genau einmal, in Reihenfolge.
 */

const SCHEMA_VERSION = 28;

/**
 * MySQL-Fehlercodes, die "war schon da" bedeuten. Sie sind kein
 * Migrationsfehler, sondern der Normalfall auf einer Datenbank, die vor
 * der Schemadatei entstanden ist. Alles andere ist ein echter Fehler.
 */
const MIGRATION_BENIGN_ERRORS = [
    1050, // Tabelle existiert bereits
    1060, // Spaltenname doppelt
    1061, // Schluesselname doppelt
    1091, // Kann nicht loeschen: Spalte/Schluessel existiert nicht
];

/**
 * Die Nachfuellanweisung aus Migration 20.
 *
 * Sie schreibt fuer jede bereits bezahlte Rechnung eine Zeile ins
 * Zahlungsjournal. Ohne sie stuende der ganze Bestand nach der Migration
 * als "nichts eingegangen" da, und die Auswertung saehe ueber Nacht
 * anders aus als am Vortag.
 *
 * Als eigene Funktion, weil drei Tests dieselbe Anweisung ausfuehren,
 * um den Zustand einer echten Datenbank nachzustellen. Sie holten sie
 * vorher als migrations()[20][1] - und als der Fremdschluessel einen
 * eigenen Schritt bekam, zeigte dieser Index auf etwas anderes.
 */
function migration_20_nachfuellen(): string
{
    return "INSERT INTO payments (finance_id, amount, paid_at, note, source)
            SELECT f.id, f.amount,
                   COALESCE(f.due_date, f.record_date, DATE(f.created_at)),
                   'Bestand aus der Zeit vor den Teilzahlungen.', 'status'
              FROM finances f
             WHERE f.type = 'INCOME'
               AND f.status = 'Bezahlt'
               AND f.amount > 0
               AND NOT EXISTS (SELECT 1 FROM payments p WHERE p.finance_id = f.id)";
}

function run_migrations(PDO $pdo): void
{
    // Der Normalfall zuerst: die Tabelle steht und die Version stimmt.
    // Diese Funktion laeuft bei JEDEM Seitenaufruf - auch bei jedem
    // Poll alle 60 Sekunden -, und vorher stand ein CREATE TABLE davor,
    // also eine Schemaanweisung pro Anfrage. Jetzt kostet der Normalfall
    // genau eine Abfrage; der Rest laeuft nur, wenn wirklich etwas fehlt.
    $current = 0;
    try {
        $stmt = $pdo->prepare("SELECT v FROM settings WHERE k = 'schema_version'");
        $stmt->execute();
        $current = (int) ($stmt->fetchColumn() ?: 0);

        if ($current >= SCHEMA_VERSION) {
            return;
        }
    } catch (PDOException $e) {
        // settings gibt es noch nicht - Erstinstallation. $current bleibt 0.
    }

    // settings ist die einzige Tabelle, die vor allem anderen da sein muss –
    // sie trägt die Versionsnummer.
    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS settings ('
        . 'k VARCHAR(100) NOT NULL PRIMARY KEY, v TEXT NOT NULL'
        . ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );

    $failed = false;

    foreach (migrations() as $version => $steps) {
        if ($version <= $current) {
            continue;
        }
        foreach ($steps as $sql) {
            try {
                if (is_callable($sql)) {
                    $sql($pdo);
                } else {
                    $pdo->exec($sql);
                }
            } catch (PDOException $e) {
                $code = isset($e->errorInfo[1]) ? (int) $e->errorInfo[1] : 0;

                if (in_array($code, MIGRATION_BENIGN_ERRORS, true)) {
                    // Spalte, Tabelle oder Index existiert bereits – bei einer
                    // aus AUTO-PATCH-Zeiten gewachsenen Datenbank der Normalfall.
                    // Nur zur Information protokollieren und weitermachen.
                    error_log(
                        'Migration ' . $version . ': Schritt bereits angewendet'
                        . ' (Code ' . $code . '): ' . $e->getMessage()
                    );
                    continue;
                }

                // Echter Fehler (Rechte, Lock, Datenträger voll). Früher wurde
                // auch dieser Fall verschluckt und die Version trotzdem
                // gestempelt – die Migration lief dann nie wieder, obwohl das
                // Schema unvollständig blieb (z. B. logs.ip, von dem der
                // Login-Pfad abhängt), und der Administrator war ausgesperrt.
                // Deshalb: laut protokollieren und die Version nicht stempeln,
                // damit der nächste Request es erneut versucht.
                $failed = true;
                error_log(
                    'Migration ' . $version . ' FEHLGESCHLAGEN (Code ' . $code
                    . '): ' . $e->getMessage()
                    . ' – Schritt: ' . (is_callable($sql) ? 'Rückruf' : $sql)
                );
            }
        }
    }

    if ($failed) {
        // Version bewusst nicht stempeln: beim nächsten Request wird erneut
        // migriert. Die bereits erfolgreichen Schritte laufen dann in einen
        // der gutartigen Codes oben und stören nicht.
        return;
    }

    $pdo->prepare(
        "INSERT INTO settings (k, v) VALUES ('schema_version', ?) "
        . 'ON DUPLICATE KEY UPDATE v = VALUES(v)'
    )->execute([(string) SCHEMA_VERSION]);
}

/**
 * Ein Schritt ist entweder eine SQL-Anweisung oder ein Rückruf, der das
 * PDO-Objekt bekommt. Rückrufe sind für Schritte gedacht, die sich nicht
 * als eine Anweisung schreiben lassen – etwa eine Rückfüllung, die je Zeile
 * einen Wert berechnet und auf MySQL 5.7 wie auf 8 laufen soll.
 *
 * @return array<int, array<int, string|callable>> Version => Schritte
 */
function migrations(): array
{
    return [
        // Version 1 bringt eine Datenbank, die vor der Schemadatei
        // entstanden ist, auf den Stand von install/schema.sql.
        1 => [
            "ALTER TABLE tasks MODIFY COLUMN status "
            . "ENUM('Offen','In Bearbeitung','Erledigt','Storniert') "
            . "NOT NULL DEFAULT 'Offen'",

            "ALTER TABLE client_assets "
            . "ADD COLUMN uploaded_by VARCHAR(50) DEFAULT 'client'",

            "ALTER TABLE contacts "
            . 'ADD COLUMN portal_pin VARCHAR(255) DEFAULT NULL, '
            . 'ADD COLUMN portal_pin_attempts TINYINT UNSIGNED DEFAULT 0, '
            . 'ADD COLUMN portal_pin_locked_until DATETIME DEFAULT NULL',

            "ALTER TABLE milestone_comments "
            . 'ADD COLUMN admin_seen TINYINT(1) NOT NULL DEFAULT 0',

            "ALTER TABLE ticket_notes "
            . "ADD COLUMN author VARCHAR(20) NOT NULL DEFAULT 'admin', "
            . 'ADD COLUMN is_public TINYINT(1) NOT NULL DEFAULT 0',

            "ALTER TABLE support_tickets "
            . "ADD COLUMN priority ENUM('Niedrig','Mittel','Hoch','Kritisch') "
            . "NOT NULL DEFAULT 'Mittel'",

            "ALTER TABLE quotes "
            . "ADD COLUMN subject VARCHAR(255) NOT NULL DEFAULT '' AFTER quote_number, "
            . 'ADD COLUMN intro_text TEXT AFTER subject',
        ],

        // Version 2: der Login-Sperrzaehler bekommt eine eigene Spalte
        // statt LIKE auf die Log-Beschreibung zu matchen - die Beschreibung
        // enthaelt die vom Angreifer frei waehlbare E-Mail-Adresse und war
        // damit ueber das Login-Formular vergiftbar (siehe auth_login.php).
        2 => [
            'ALTER TABLE logs ADD COLUMN ip VARCHAR(45) DEFAULT NULL',
            'ALTER TABLE logs ADD INDEX idx_logs_lockout (action_type, ip, created_at)',
        ],

        // Version 3: Rechnungen bekommen eine gespeicherte Nummer.
        //
        // Bisher wurde 'RE-JJJJ-NNN' bei jeder PDF- oder Mail-Erzeugung aus
        // SELECT COUNT(*) neu berechnet und nirgends abgelegt. Damit trug
        // dieselbe Rechnung nach dem Loeschen einer anderen eine andere
        // Nummer als im bereits versendeten PDF, und zwei Rechnungen konnten
        // dieselbe tragen. Fuer eine Ausgangsrechnung verlangt Paragraf 14
        // UStG eine fortlaufende, einmalig vergebene Nummer.
        3 => [
            'ALTER TABLE finances ADD COLUMN invoice_number VARCHAR(50) DEFAULT NULL',

            // Rueckfuellung in zwei Schritten. Bewusst in PHP: eine
            // Fensterfunktion braeuchte MySQL 8, und die Variante mit
            // Sitzungsvariablen verhaelt sich je nach Server anders.
            static function (PDO $pdo): void {
                // Schritt 1: Rechnungen, deren Nummer bisher in 'title'
                // stand (so legt invoice.php sie an), behalten sie
                // unveraendert. Sie steht bereits auf versendeten PDFs -
                // eine Neuvergabe wuerde Belege und Datenbank entzweien.
                $pdo->exec(
                    "UPDATE finances SET invoice_number = title"
                    . " WHERE type = 'INCOME' AND invoice_number IS NULL"
                    . " AND title REGEXP '^RE-[0-9]{4}-[0-9]+$'"
                );

                // Schritt 2: alles Uebrige bekommt eine Nummer nach
                // Rechnungsdatum, bei Gleichstand nach ID - fortgesetzt
                // hinter der hoechsten im jeweiligen Jahr bereits
                // vergebenen Nummer, damit keine Kollision entsteht.
                $hoechste = [];
                foreach ($pdo->query(
                    "SELECT SUBSTRING(invoice_number, 4, 4) AS jahr,"
                    . " MAX(CAST(SUBSTRING_INDEX(invoice_number, '-', -1) AS UNSIGNED)) AS nr"
                    . " FROM finances WHERE invoice_number REGEXP '^RE-[0-9]{4}-[0-9]+$'"
                    . " GROUP BY jahr"
                )->fetchAll(PDO::FETCH_ASSOC) as $r) {
                    $hoechste[(string) $r['jahr']] = (int) $r['nr'];
                }

                $rows = $pdo->query(
                    "SELECT id, YEAR(COALESCE(record_date, created_at)) AS jahr"
                    . " FROM finances"
                    . " WHERE type = 'INCOME' AND invoice_number IS NULL"
                    . " ORDER BY COALESCE(record_date, created_at) ASC, id ASC"
                )->fetchAll(PDO::FETCH_ASSOC);

                $upd = $pdo->prepare('UPDATE finances SET invoice_number = ? WHERE id = ?');
                foreach ($rows as $r) {
                    $jahr = (string) $r['jahr'];
                    $hoechste[$jahr] = ($hoechste[$jahr] ?? 0) + 1;
                    $upd->execute([
                        'RE-' . $jahr . '-' . str_pad((string) $hoechste[$jahr], 3, '0', STR_PAD_LEFT),
                        (int) $r['id'],
                    ]);
                }
            },

            // Erst nach der Rueckfuellung: vorher waeren alle Zeilen NULL und
            // der Index brauchte nichts zu leisten, danach haelt er die
            // Einmaligkeit auch gegen zwei gleichzeitige Anlagen durch.
            'ALTER TABLE finances ADD UNIQUE KEY uq_fin_invoice_number (invoice_number)',
        ],

        // Version 4: Papierkorb statt Sofortloeschung.
        //
        // Loeschen war endgueltig. Bei einem Kontakt haengt daran mehr, als
        // im Moment des Klickens sichtbar ist - Projekte, Rechnungen,
        // Tickets, Portalzugang. Bewusst nur diese vier Tabellen: bei Logs,
        // Meilensteinen, Kommentaren und Dateien ist Loeschen billig und
        // ein Papierkorb nur Ballast.
        4 => [
            'ALTER TABLE contacts ADD COLUMN deleted_at DATETIME DEFAULT NULL',
            'ALTER TABLE contacts ADD INDEX idx_contacts_deleted (deleted_at)',
            'ALTER TABLE tasks ADD COLUMN deleted_at DATETIME DEFAULT NULL',
            'ALTER TABLE tasks ADD INDEX idx_tasks_deleted (deleted_at)',
            'ALTER TABLE finances ADD COLUMN deleted_at DATETIME DEFAULT NULL',
            'ALTER TABLE finances ADD INDEX idx_finances_deleted (deleted_at)',
            'ALTER TABLE quotes ADD COLUMN deleted_at DATETIME DEFAULT NULL',
            'ALTER TABLE quotes ADD INDEX idx_quotes_deleted (deleted_at)',
        ],

        // Version 5: ein Projekt kann mehrere Beteiligte haben.
        //
        // Bisher gehoerte ein Projekt genau einem Kontakt (tasks.contact_id),
        // und das Portal zeigte genau dessen Projekte. Damit liess sich nicht
        // gemeinsam an einem Projekt arbeiten. tasks.contact_id bleibt als
        // Hauptansprechpartner bestehen - bestehende Auswertungen und die
        // Rechnungszuordnung haengen daran.
        //
        // Der Zugang bleibt bewusst pro Person: eigener Link, eigene PIN,
        // eigene Sperre. Ein geteiltes Geheimnis liesse sich nicht einzeln
        // entziehen, und jede Handlung braucht einen Namen.
        5 => [
            'CREATE TABLE IF NOT EXISTS task_contacts ('
            . ' id INT AUTO_INCREMENT PRIMARY KEY,'
            . ' task_id INT NOT NULL,'
            . ' contact_id INT NOT NULL,'
            . " role VARCHAR(20) NOT NULL DEFAULT 'member',"
            . ' added_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,'
            . ' UNIQUE KEY uq_task_contact (task_id, contact_id),'
            . ' KEY idx_tc_contact (contact_id),'
            . ' CONSTRAINT fk_tc_task FOREIGN KEY (task_id) REFERENCES tasks(id) ON DELETE CASCADE,'
            . ' CONSTRAINT fk_tc_contact FOREIGN KEY (contact_id) REFERENCES contacts(id) ON DELETE CASCADE'
            . ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',

            // Jeder bestehende Hauptansprechpartner wird Mitglied, damit sich
            // am sichtbaren Bestand nichts aendert.
            'INSERT IGNORE INTO task_contacts (task_id, contact_id, role)'
            . " SELECT id, contact_id, 'owner' FROM tasks WHERE contact_id IS NOT NULL",
        ],

        // Version 6: gemeinsam an einem Projekt arbeiten.
        //
        // Bisher gab es Kommentare nur je Meilenstein - fuer eine Frage, die
        // nicht an einem Schritt haengt, war kein Platz, und niemand sah, auf
        // wen gerade gewartet wird.
        6 => [
            // Diskussion auf Projektebene. author_contact_id ist NULL, wenn
            // der Eintrag aus dem Panel kommt; author_name haelt den Namen
            // fest, damit ein spaeter geloeschter Kontakt den Verlauf nicht
            // unlesbar macht.
            'CREATE TABLE IF NOT EXISTS project_comments ('
            . ' id INT AUTO_INCREMENT PRIMARY KEY,'
            . ' task_id INT NOT NULL,'
            . ' author_contact_id INT DEFAULT NULL,'
            . ' author_name VARCHAR(255) NOT NULL,'
            . ' message TEXT NOT NULL,'
            . ' admin_seen TINYINT(1) NOT NULL DEFAULT 0,'
            . ' created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,'
            . ' KEY idx_pc_task (task_id, created_at),'
            . ' CONSTRAINT fk_pc_task FOREIGN KEY (task_id) REFERENCES tasks(id) ON DELETE CASCADE,'
            . ' CONSTRAINT fk_pc_contact FOREIGN KEY (author_contact_id) REFERENCES contacts(id) ON DELETE SET NULL'
            . ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',

            // Auf wen wartet dieser Schritt? Leer heisst: nicht festgelegt,
            // so wie alle bestehenden Meilensteine.
            "ALTER TABLE task_milestones ADD COLUMN waiting_on VARCHAR(20) NOT NULL DEFAULT ''",
        ],

        // Version 7: wer war es?
        //
        // Solange ein Projekt genau einem Kontakt gehoerte, genuegte
        // 'client' als Absender - es gab ja nur einen. Seit mehrere
        // Beteiligte moeglich sind (Migration 5), sagt 'client' nichts mehr:
        // im Portal stand bei jedem Kommentar "Sie", auch wenn ihn jemand
        // anderes geschrieben hatte.
        //
        // Der Name wird neben der Kontakt-ID gespeichert, nicht statt ihr:
        // wird der Kontakt spaeter geloescht, bleibt der Verlauf lesbar.
        7 => [
            'ALTER TABLE client_assets'
            . ' ADD COLUMN uploaded_by_contact_id INT DEFAULT NULL,'
            . " ADD COLUMN uploaded_by_name VARCHAR(255) NOT NULL DEFAULT ''",
            'ALTER TABLE client_assets ADD CONSTRAINT fk_ca_uploader'
            . ' FOREIGN KEY (uploaded_by_contact_id) REFERENCES contacts(id) ON DELETE SET NULL',

            'ALTER TABLE tasks'
            . ' ADD COLUMN feedback_by_contact_id INT DEFAULT NULL,'
            . " ADD COLUMN feedback_by_name VARCHAR(255) NOT NULL DEFAULT '',"
            . ' ADD COLUMN feedback_at DATETIME DEFAULT NULL',
            'ALTER TABLE tasks ADD CONSTRAINT fk_tasks_feedback_by'
            . ' FOREIGN KEY (feedback_by_contact_id) REFERENCES contacts(id) ON DELETE SET NULL',

            // Bestehende Kunden-Uploads dem Hauptansprechpartner zuordnen -
            // damals gab es nur ihn, die Zuordnung ist also richtig.
            'UPDATE client_assets ca'
            . ' JOIN tasks t ON t.id = ca.task_id'
            . ' JOIN contacts c ON c.id = t.contact_id'
            . " SET ca.uploaded_by_contact_id = c.id, ca.uploaded_by_name = c.name"
            . " WHERE ca.uploaded_by = 'client' AND ca.uploaded_by_contact_id IS NULL",

            'UPDATE tasks t JOIN contacts c ON c.id = t.contact_id'
            . ' SET t.feedback_by_contact_id = c.id, t.feedback_by_name = c.name'
            . " WHERE t.client_feedback IS NOT NULL AND t.client_feedback != ''"
            . ' AND t.feedback_by_contact_id IS NULL',
        ],

        // Version 8: Rechnungen bekommen ihre Positionen.
        //
        // Bis hierher nahm invoice.php sie per POST entgegen, druckte sie
        // ins PDF und warf sie weg - in finances stand nur ein Betrag.
        // Eine Rechnung liess sich damit nicht korrigieren, ihr PDF nicht
        // neu erzeugen und die Umsatzsteuer nicht auswerten. Das PDF war
        // der einzige Ort, an dem die Aufstellung ueberhaupt existierte.
        //
        // Dasselbe Format wie bei den Angeboten (quotes.items), damit die
        // Umwandlung Angebot -> Rechnung die Positionen uebernehmen kann.
        8 => [
            'ALTER TABLE finances'
            . ' ADD COLUMN items JSON DEFAULT NULL,'
            . " ADD COLUMN tax_type VARCHAR(30) NOT NULL DEFAULT 'kleinunternehmer',"
            . ' ADD COLUMN net_amount DECIMAL(10,2) DEFAULT NULL,'
            . ' ADD COLUMN tax_amount DECIMAL(10,2) DEFAULT NULL',

            // Bestandsrechnungen behalten ihren Betrag; Positionen gibt es
            // fuer sie nicht mehr, die stehen nur in ihrem PDF. net_amount
            // bleibt deshalb NULL statt gleich amount gesetzt zu werden -
            // eine erfundene Nettosumme waere schlimmer als gar keine, weil
            // sie sich in einer Auswertung nicht von einer echten
            // unterscheiden liesse.
        ],

        // Version 9: erfasste Zeit wird abrechenbar.
        //
        // Der Timer laeuft seit Langem, aber time_entries kannte weder
        // einen Preis noch ein Kennzeichen "abgerechnet". Die Minuten
        // mussten von Hand zusammengezaehlt und als Position abgetippt
        // werden - und ob eine Stunde schon auf einer Rechnung stand,
        // wusste niemand ausser dem, der sie geschrieben hatte.
        9 => [
            'ALTER TABLE contacts ADD COLUMN hourly_rate DECIMAL(10,2) DEFAULT NULL',
            'ALTER TABLE tasks     ADD COLUMN hourly_rate DECIMAL(10,2) DEFAULT NULL',

            'ALTER TABLE time_entries'
            . ' ADD COLUMN billed_at DATETIME DEFAULT NULL,'
            . ' ADD COLUMN invoice_id INT DEFAULT NULL',

            // ON DELETE SET NULL und nicht CASCADE: wird eine Rechnung
            // endgueltig geloescht, sind die Stunden trotzdem geleistet
            // worden. Sie werden dann wieder abrechenbar, statt
            // klammheimlich mitgeloescht zu werden.
            'ALTER TABLE time_entries ADD CONSTRAINT fk_time_invoice'
            . ' FOREIGN KEY (invoice_id) REFERENCES finances(id) ON DELETE SET NULL',

            'CREATE INDEX idx_time_unbilled ON time_entries (task_id, billed_at)',
        ],

        // Version 10: Rechnungen, die sich selbst melden und sich selbst
        // wiederholen.
        //
        // Zwei Dinge, die das Panel bisher wusste, aber nicht tat:
        //
        //  - Es markierte offene Rechnungen als ueberfaellig und zeigte
        //    den Zaehler in der Seitenleiste. Gesagt hat es das nur dir,
        //    nie dem Kunden - obwohl die Vorlage 'payment_reminder' in
        //    includes/mail_templates.php fertig dastand und an keiner
        //    einzigen Stelle aufgerufen wurde.
        //  - is_recurring war ein Etikett. Der Schalter hiess "Monatliche
        //    Fixkosten", setzte eine 1 und wurde als Filter, Abzeichen und
        //    CSV-Spalte gelesen. Erzeugt hat er nie etwas; ein
        //    Wartungsvertrag wurde jeden Monat von Hand abgetippt.
        //
        // is_recurring bleibt bestehen und wird nicht umgedeutet: der
        // Filter, das Abzeichen und die CSV-Spalte haengen daran. Neu ist
        // recurrence daneben - und zwar bewusst LEER fuer alle
        // Bestandszeilen. Wuerde die Migration die vorhandenen
        // is_recurring=1 auf 'monthly' setzen, faenge eine Installation
        // nach dem Einspielen unaufgefordert an, Rechnungen anzulegen.
        // Das ist nichts, was ein Schemaschritt still entscheiden darf.
        10 => [
            'ALTER TABLE finances'
            . ' ADD COLUMN reminder_count INT NOT NULL DEFAULT 0,'
            . ' ADD COLUMN last_reminder_at DATETIME DEFAULT NULL',

            // recurrence: '' (keine), 'monthly', 'quarterly', 'yearly'.
            // Bewusst kein ENUM - ein weiteres Intervall waere sonst ein
            // ALTER TABLE statt eines Eintrags in einer Liste im Code.
            'ALTER TABLE finances'
            . " ADD COLUMN recurrence VARCHAR(20) NOT NULL DEFAULT '',"
            . ' ADD COLUMN next_run DATE DEFAULT NULL,'
            . ' ADD COLUMN recurring_parent_id INT DEFAULT NULL',

            // ON DELETE SET NULL, nicht CASCADE: wird die Vorlage
            // geloescht, sind die daraus entstandenen Rechnungen trotzdem
            // gestellt worden. Sie verlieren nur ihre Herkunft.
            'ALTER TABLE finances ADD CONSTRAINT fk_fin_recurring_parent'
            . ' FOREIGN KEY (recurring_parent_id) REFERENCES finances(id) ON DELETE SET NULL',

            // Der Cron-Lauf fragt genau danach: was ist heute faellig?
            'CREATE INDEX idx_fin_next_run ON finances (next_run, recurrence)',
        ],

        // Version 11: an einer Ausgabe haengt ihr Beleg.
        //
        // finances kannte genau ein Dateifeld: invoice_pdf_path, und das
        // ist die selbst erzeugte Ausgangsrechnung. An einer Ausgabe hing
        // nichts. Der Serverrechnung, der Softwarelizenz, dem Bahnticket
        // fehlte das Dokument - es lag woanders, und zur Steuer wurde es
        // wieder zusammengesucht.
        //
        // Eigene Spalte statt Mitbenutzung von invoice_pdf_path: die
        // beiden bedeuten Verschiedenes. invoice_pdf_path ist das, was
        // das Panel selbst erzeugt hat und jederzeit neu erzeugen kann;
        // receipt_path ist ein fremdes Dokument, das es nur einmal gibt.
        // Sie zu vermengen hiesse, beim Neuerzeugen eines Rechnungs-PDFs
        // einen Beleg zu ueberschreiben.
        11 => [
            'ALTER TABLE finances ADD COLUMN receipt_path VARCHAR(255) DEFAULT NULL',
        ],

        // Version 12: ein Weg zurueck ins eigene Panel.
        //
        // Es gab keinen. Kein "Passwort vergessen", nichts im Anmeldebild
        // ausser E-Mail und Passwort. Wer sein Passwort verlor, brauchte
        // Zugriff auf die Datenbank - bei einer Installation, die jemand
        // bei einem Massenhoster betreibt, ist das der Punkt, an dem das
        // Panel aufgegeben wird.
        //
        // Eigene Tabelle statt zweier Spalten an users, aus demselben
        // Grund, aus dem sso_tokens eine eigene hat: ein Token ist ein
        // Vorgang mit Anfang, Ende und Verbrauch, kein Merkmal eines
        // Benutzers. So laesst sich ausserdem sehen, dass ueberhaupt
        // zurueckgesetzt wurde.
        //
        // Gespeichert wird der HASH des Tokens, nicht das Token. Wer die
        // Datenbank liest - ein Backup, ein Auszug, eine Einschleusung -
        // haette sonst einen gueltigen Anmeldeweg in der Hand. Ein
        // einfaches SHA-256 genuegt hier, anders als beim Passwort:
        // das Token ist selbst schon 256 Bit Zufall und nicht zu raten.
        12 => [
            'CREATE TABLE IF NOT EXISTS password_resets ('
            . ' id INT AUTO_INCREMENT PRIMARY KEY,'
            . ' user_id INT NOT NULL,'
            . ' token_hash CHAR(64) NOT NULL,'
            . ' expires_at DATETIME NOT NULL,'
            . ' used_at DATETIME DEFAULT NULL,'
            . ' created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,'
            . ' UNIQUE KEY uq_reset_token (token_hash),'
            . ' KEY idx_reset_user (user_id, used_at),'
            . ' CONSTRAINT fk_reset_user FOREIGN KEY (user_id)'
            . '   REFERENCES users(id) ON DELETE CASCADE'
            . ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
        ],

        // Version 13: was verschickt wurde, steht nachher irgendwo.
        //
        // Das Panel verschickt neun Sorten Mail. Nirgends stand
        // hinterher, was wann an wen ging und ob der Server es
        // angenommen hat. Bei "ich habe nie ein Angebot bekommen" gab es
        // nichts nachzusehen.
        //
        // Nicht in logs: dort steht ein Satz Freitext ohne Empfaenger,
        // ohne Betreff, ohne Ergebnis - und die Tabelle wird nach
        // log_retention_days geleert. Fuer einen Versandnachweis ist
        // beides falsch.
        13 => [
            'CREATE TABLE IF NOT EXISTS mail_log ('
            . ' id INT AUTO_INCREMENT PRIMARY KEY,'
            . " template VARCHAR(50) NOT NULL DEFAULT '',"
            . ' recipient VARCHAR(255) NOT NULL,'
            . " subject VARCHAR(255) NOT NULL DEFAULT '',"
            . " status VARCHAR(20) NOT NULL DEFAULT 'sent',"
            . ' error TEXT,'
            . ' context VARCHAR(255) DEFAULT NULL,'
            . ' created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,'
            . ' KEY idx_mail_created (created_at),'
            . ' KEY idx_mail_status (status, created_at)'
            . ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
        ],

        // Version 14: aus einem angenommenen Angebot wird ein Projekt.
        //
        // Es gab "Angebot zu Rechnung", aber nicht "Angebot zu Projekt" -
        // wer den Auftrag bekam, tippte die Positionen ein zweites Mal
        // ab, diesmal als Meilensteine.
        //
        // Die Spalte zeigt vom Angebot auf das entstandene Projekt und
        // verhindert damit das versehentliche zweite: dann stuende
        // dieselbe Arbeit doppelt in der Liste, und beide Haelften
        // waeren halb gepflegt.
        //
        // ON DELETE SET NULL: wird das Projekt geloescht, bleibt das
        // Angebot gueltig und laesst sich erneut umwandeln.
        14 => [
            'ALTER TABLE quotes ADD COLUMN converted_task_id INT DEFAULT NULL',
            'ALTER TABLE quotes ADD CONSTRAINT fk_quotes_task'
            . ' FOREIGN KEY (converted_task_id) REFERENCES tasks(id) ON DELETE SET NULL',
        ],

        // Version 15: der Monitor bekommt ein Gedaechtnis.
        //
        // index.php fragte bei jedem Dashboardaufruf alle URLs
        // gleichzeitig ab und warf das Ergebnis danach weg. Kein
        // Verlauf, keine Quote, keine Nachricht bei Ausfall - ein
        // Kundenserver konnte drei Tage weg sein, und wer in der Zeit
        // nicht hinsah, erfuhr es nicht.
        //
        // Mit dem Verlauf wird zweierlei moeglich: eine Quote, und der
        // Vergleich mit der vorigen Messung. Erst der macht einen
        // Ausfall ueberhaupt meldbar - ohne ihn kaeme entweder bei jeder
        // Messung eine Mail oder gar keine.
        15 => [
            'CREATE TABLE IF NOT EXISTS url_checks ('
            . ' id INT AUTO_INCREMENT PRIMARY KEY,'
            . ' url_id INT NOT NULL,'
            . " status VARCHAR(10) NOT NULL DEFAULT 'online',"
            . ' http_code INT NOT NULL DEFAULT 0,'
            . ' response_ms INT NOT NULL DEFAULT 0,'
            . ' error VARCHAR(255) DEFAULT NULL,'
            . ' checked_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,'
            . ' KEY idx_checks_url (url_id, id),'
            . ' KEY idx_checks_time (checked_at),'
            . ' CONSTRAINT fk_checks_url FOREIGN KEY (url_id)'
            . '   REFERENCES monitored_urls(id) ON DELETE CASCADE'
            . ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
        ],

        // Version 16: ein zweiter Faktor.
        //
        // Die Anmeldung war sorgfaeltig gebaut - Sperre nach fuenf
        // Versuchen, bcrypt mit festgenagelten Kosten, ein Dummy-Hash
        // gegen Zeitunterschiede - und hat seit Version 12 einen Weg
        // zurueck. Der zweite Faktor fehlte.
        //
        // totp_confirmed_at getrennt vom Geheimnis: eingerichtet ist
        // nicht dasselbe wie bestaetigt. Erst ein eingetippter Code
        // beweist, dass die App das Geheimnis wirklich hat - griffe die
        // Einrichtung sofort, sperrte ein Fehler beim Abscannen den
        // Benutzer aus.
        16 => [
            'ALTER TABLE users'
            . ' ADD COLUMN totp_secret VARCHAR(64) DEFAULT NULL,'
            . ' ADD COLUMN totp_confirmed_at DATETIME DEFAULT NULL',

            // Ersatzcodes sind kein Beiwerk: ein zweiter Faktor, der
            // beim Verlust des Telefons aussperrt, tauscht ein
            // Aussperrungsproblem gegen ein anderes. Gehasht wie
            // Passwoerter, weil sie welche sind.
            'CREATE TABLE IF NOT EXISTS totp_backup_codes ('
            . ' id INT AUTO_INCREMENT PRIMARY KEY,'
            . ' user_id INT NOT NULL,'
            . ' code_hash VARCHAR(255) NOT NULL,'
            . ' used_at DATETIME DEFAULT NULL,'
            . ' created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,'
            . ' KEY idx_backup_user (user_id, used_at),'
            . ' CONSTRAINT fk_backup_user FOREIGN KEY (user_id)'
            . '   REFERENCES users(id) ON DELETE CASCADE'
            . ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
        ],

        // Version 17: was eine elektronische Rechnung zusaetzlich braucht.
        //
        // Die Positionen liegen seit Version 8 strukturiert vor
        // (finances.items als JSON, dazu tax_type, net_amount,
        // tax_amount) - genau der Bestand, aus dem sich eine XRechnung
        // erzeugen laesst. Was fehlte, waren drei Angaben, die ein PDF
        // nicht braucht und eine maschinenlesbare Rechnung sehr wohl:
        //
        //  - Die Umsatzsteuer-Identifikationsnummer des Kunden. Bei
        //    einer Rechnung zwischen Unternehmen gehoert sie hinein.
        //  - Die Kaeufer-Referenz je Rechnung. Bei oeffentlichen
        //    Auftraggebern ist das die Leitweg-ID, sonst die
        //    Bestellnummer des Kunden - ohne sie weist eine
        //    XRechnung-Pruefung die Datei ab.
        //
        // Die Anschrift des Ausstellers steht in settings und braucht
        // keine Migration - wohl aber Eingabefelder: sie wurde von der
        // PDF-Erzeugung gelesen, aber nirgends gespeichert.
        17 => [
            'ALTER TABLE contacts ADD COLUMN vat_id VARCHAR(30) DEFAULT NULL',
            'ALTER TABLE finances ADD COLUMN buyer_reference VARCHAR(80) DEFAULT NULL',
        ],

        // Version 18: mehrere Benutzer, mit Rollen.
        //
        // Die README versprach ein Panel "for freelancers and small
        // agencies". users hatte vier Spalten: id, email,
        // password_hash, created_at. Kein Name, keine Rolle, kein
        // Zustand - und eine Oberflaeche zum Anlegen eines zweiten
        // Benutzers gab es nicht. logs hielt fest, DASS etwas geschah,
        // nie durch wen.
        //
        // Der bestehende Benutzer wird Verwaltung: bei einer
        // Installation, die bis hierher mit einem Konto lief, ist genau
        // das die richtige Rolle. Sie steht als Standard in der Spalte,
        // damit auch eine Zeile, die diese Migration verpasst, nicht
        // ohne Rolle dasteht.
        18 => [
            'ALTER TABLE users'
            . " ADD COLUMN name VARCHAR(255) NOT NULL DEFAULT '',"
            . " ADD COLUMN role VARCHAR(20) NOT NULL DEFAULT 'admin',"
            . ' ADD COLUMN is_active TINYINT(1) NOT NULL DEFAULT 1',

            // Wer war es? Die Frage liess sich bisher nicht stellen.
            // ON DELETE SET NULL: ein geloeschter Benutzer soll seine
            // Spuren nicht mitnehmen - dann fehlte die halbe
            // Nachvollziehbarkeit.
            'ALTER TABLE logs ADD COLUMN user_id INT DEFAULT NULL',
            'ALTER TABLE logs ADD CONSTRAINT fk_logs_user'
            . ' FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL',

            // Erfasste Zeit gehoert jemandem. Ohne das ist der
            // Stundenzettel eine Summe ohne Urheber, und aus "erfasste
            // Zeit" wird nie eine Auslastung.
            'ALTER TABLE time_entries ADD COLUMN user_id INT DEFAULT NULL',
            'ALTER TABLE time_entries ADD CONSTRAINT fk_time_user'
            . ' FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL',

            // Wer ist fuer dieses Projekt zustaendig?
            'ALTER TABLE tasks ADD COLUMN assigned_user_id INT DEFAULT NULL',
            'ALTER TABLE tasks ADD CONSTRAINT fk_tasks_user'
            . ' FOREIGN KEY (assigned_user_id) REFERENCES users(id) ON DELETE SET NULL',

            'CREATE INDEX idx_time_user ON time_entries (user_id, created_at)',
        ],

        // Version 19: die Sprache eines Kontakts.
        //
        // Das Portal liess den Kunden seine Sprache schon waehlen -
        // aber in seiner Sitzung, nicht als Angabe am Kontakt. Fuer
        // eine Seite reicht das; fuer eine Mail nicht. Beim Versand
        // gibt es keine Sitzung, und so ging jede Rechnung und jede
        // Erinnerung auf Deutsch hinaus, auch an einen Empfaenger, der
        // sein Portal auf Englisch liest.
        //
        // NULL heisst "wie das Panel": wer nichts einstellt, bekommt
        // das bisherige Verhalten.
        19 => [
            'ALTER TABLE contacts ADD COLUMN language VARCHAR(5) DEFAULT NULL',
        ],

        // Teilzahlungen. Eine Rechnung war bis hierher entweder offen
        // oder bezahlt; fuer eine Anzahlung, eine Rate oder einen um die
        // Bankgebuehr gekuerzten Betrag gab es keinen Zustand.
        //
        // Die letzte Anweisung ist der wichtige Teil: jede bereits
        // bezahlte Rechnung bekommt eine Zeile ueber ihren vollen
        // Betrag. Ohne sie stuende der Bestand nach dieser Migration mit
        // "nichts eingegangen" da, und die Auswertung zeigte ueber Nacht
        // andere Zahlen als am Vortag. Das Datum ist das der Rechnung -
        // wann wirklich gezahlt wurde, weiss rueckwirkend niemand mehr,
        // und ein erfundenes Datum waere schlimmer als ein
        // nachvollziehbares.
        20 => [
            "CREATE TABLE IF NOT EXISTS payments (
                id         INT AUTO_INCREMENT PRIMARY KEY,
                finance_id INT NOT NULL,
                amount     DECIMAL(10,2) NOT NULL,
                paid_at    DATE NOT NULL,
                note       VARCHAR(255) DEFAULT NULL,
                source     VARCHAR(20) NOT NULL DEFAULT 'manual',
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                KEY idx_payments_finance (finance_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

            // Der Fremdschluessel in einem eigenen Schritt. Eine ueber
            // Jahre gewachsene finances-Tabelle kann eine andere Engine,
            // Kollation oder Vorzeichenbehandlung haben, als die
            // Schemadatei vorsieht; dann lehnt MySQL den Verweis ab.
            // Stuende er in der CREATE-Anweisung, faellt mit ihm die
            // ganze Tabelle aus - und jede Seite, die das Zahlungsjournal
            // liest, laeuft auf einen Fehler. Getrennt bleibt schlimmsten-
            // falls eine Tabelle ohne Kaskade zurueck: beim endgueltigen
            // Loeschen einer Rechnung raeumt dann trash.php nicht mit
            // auf, alles andere laeuft.
            'ALTER TABLE payments ADD CONSTRAINT fk_payments_finance'
                . ' FOREIGN KEY (finance_id) REFERENCES finances(id) ON DELETE CASCADE',

            migration_20_nachfuellen(),
        ],

        // Das Budget eines Projekts. In Euro, weil ein Kunde einen Preis
        // vereinbart und keine Stundenzahl; die Stunden ergeben sich
        // daraus ueber den Satz.
        //
        // NULL heisst "kein Budget" und nicht "null Euro" - das eine ist
        // eine fehlende Angabe, das andere die Aussage, dass das Projekt
        // nichts kosten darf.
        21 => [
            'ALTER TABLE tasks ADD COLUMN budget_amount DECIMAL(10,2) DEFAULT NULL',
        ],

        // Die Rechnung, die aus einem Angebot entstanden ist.
        //
        // Bisher gab es dafuer keinen Vermerk, und der Knopf zum
        // Umwandeln richtete sich nach dem Zustand des Angebots: er zeigte
        // sich nur, solange es NICHT angenommen war. Sagte der Kunde im
        // Portal zu, verschwand damit der Knopf, mit dem man ihm die
        // Rechnung schreibt - der uebliche Ablauf war der einzige, der
        // nicht ging. Und ein zweites Absenden legte eine zweite Rechnung
        // mit eigener Nummer an, weil serverseitig nichts dagegen stand.
        //
        // Bestehende Angebote bleiben auf NULL: welche davon schon
        // abgerechnet sind, laesst sich nachtraeglich nicht zuverlaessig
        // feststellen, und eine geratene Zuordnung waere schlimmer als
        // keine.
        22 => [
            // Erst die Spalte, dann der Fremdschluessel. Scheitert der
            // zweite Schritt, steht die Spalte trotzdem - und sie ist
            // es, von der die Seiten abhaengen.
            'ALTER TABLE quotes ADD COLUMN converted_invoice_id INT DEFAULT NULL',
            'ALTER TABLE quotes ADD CONSTRAINT fk_quotes_invoice'
                . ' FOREIGN KEY (converted_invoice_id) REFERENCES finances(id) ON DELETE SET NULL',
        ],

        // Version 23: mehrere Zustaendige und Verknuepfungen zwischen
        // Projekten.
        //
        // tasks.assigned_user_id (Version 18) las und schrieb bis hierher
        // keine Seite. Ein Projekt hatte damit keinen Zustaendigen, und
        // mehr als einen schon gar nicht. task_users ist fuer Benutzer,
        // was task_contacts (Version 5) fuer Kontakte ist: eine Zeile je
        // Person, mit Rolle. 'lead' ist der Hauptzustaendige, hoechstens
        // einer je Projekt - durchgesetzt in includes/task_members.php,
        // nicht in der Tabelle.
        //
        // assigned_user_id bleibt und spiegelt den Lead: der Seed fuellt
        // die Spalte, und wer sie liest, soll den richtigen Wert sehen.
        // Bestehende Werte werden hier als Lead uebernommen.
        //
        // task_links ist gerichtet: task_id knuepft an linked_task_id an
        // (das Folgeprojekt zeigt auf das alte). Ein Paar steht genau
        // einmal; den Gegenverweis ersetzt includes/task_links.php beim
        // Speichern.
        23 => [
            'CREATE TABLE IF NOT EXISTS task_users ('
            . ' id INT AUTO_INCREMENT PRIMARY KEY,'
            . ' task_id INT NOT NULL,'
            . ' user_id INT NOT NULL,'
            . " role VARCHAR(20) NOT NULL DEFAULT 'member',"
            . ' added_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,'
            . ' UNIQUE KEY uq_task_user (task_id, user_id),'
            . ' KEY idx_tu_user (user_id),'
            . ' CONSTRAINT fk_tu_task FOREIGN KEY (task_id) REFERENCES tasks(id) ON DELETE CASCADE,'
            . ' CONSTRAINT fk_tu_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE'
            . ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',

            'INSERT IGNORE INTO task_users (task_id, user_id, role)'
            . " SELECT id, assigned_user_id, 'lead' FROM tasks WHERE assigned_user_id IS NOT NULL",

            'CREATE TABLE IF NOT EXISTS task_links ('
            . ' id INT AUTO_INCREMENT PRIMARY KEY,'
            . ' task_id INT NOT NULL,'
            . ' linked_task_id INT NOT NULL,'
            . " kind VARCHAR(20) NOT NULL DEFAULT 'related',"
            . " note VARCHAR(255) NOT NULL DEFAULT '',"
            . ' created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,'
            . ' UNIQUE KEY uq_task_link (task_id, linked_task_id),'
            . ' KEY idx_tl_linked (linked_task_id),'
            . ' CONSTRAINT fk_tl_task FOREIGN KEY (task_id) REFERENCES tasks(id) ON DELETE CASCADE,'
            . ' CONSTRAINT fk_tl_linked FOREIGN KEY (linked_task_id) REFERENCES tasks(id) ON DELETE CASCADE'
            . ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
        ],

        // Version 24: der Kunde darf abbestellen.
        //
        // Das Panel schickt kuenftig bei mehr als einem Anlass eine Mail
        // ins Portal - Projektantwort, Meilenstein-Kommentar, neue Datei,
        // neue Rechnung. Ohne einen Schalter am Empfaenger waere die
        // einzige Wahl "alle oder niemand", und die traefe der Absender,
        // nicht der Empfaenger.
        //
        // Vorgabe 1: bis hierher ging bei Meilenstein und Ticket eine
        // Mail hinaus. Ein Bestand, der nach dem Update stumm waere,
        // waere die schlechtere Ueberraschung.
        24 => [
            'ALTER TABLE contacts ADD COLUMN portal_notify TINYINT(1) NOT NULL DEFAULT 1',
        ],

        // Version 25: Dokumente und Vertraege mit Unterschrift im Portal.
        //
        // Vier Tabellen: eigene Vorlagen, die Dokumente selbst, je
        // Unterzeichner eine Zeile und ein Ereignisprotokoll, das nur
        // waechst. Jede Protokollzeile traegt den Hash ihrer
        // Vorgaengerin - eine nachtraeglich geaenderte oder geloeschte
        // Zeile bricht die Kette (siehe includes/documents.php).
        //
        // document_events.signer_id bewusst ohne Fremdschluessel: ein
        // ON DELETE SET NULL wuerde eine gehashte Zeile umschreiben.
        25 => [
            'CREATE TABLE IF NOT EXISTS document_templates ('
            . ' id INT AUTO_INCREMENT PRIMARY KEY,'
            . ' name VARCHAR(255) NOT NULL,'
            . " kind VARCHAR(30) NOT NULL DEFAULT 'other',"
            . ' body MEDIUMTEXT NOT NULL,'
            . " language VARCHAR(5) NOT NULL DEFAULT 'de',"
            . ' created_by INT DEFAULT NULL,'
            . ' created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,'
            . ' deleted_at DATETIME DEFAULT NULL,'
            . ' KEY idx_dt_deleted (deleted_at),'
            . ' CONSTRAINT fk_dt_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL'
            . ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',

            'CREATE TABLE IF NOT EXISTS documents ('
            . ' id INT AUTO_INCREMENT PRIMARY KEY,'
            . ' doc_number VARCHAR(30) NOT NULL,'
            . ' title VARCHAR(255) NOT NULL,'
            . " kind VARCHAR(30) NOT NULL DEFAULT 'other',"
            . " source VARCHAR(10) NOT NULL DEFAULT 'editor',"
            . ' template_id INT DEFAULT NULL,'
            . ' parent_id INT DEFAULT NULL,'
            . ' task_id INT DEFAULT NULL,'
            . ' body MEDIUMTEXT,'
            . ' content_snapshot MEDIUMTEXT,'
            . ' original_name VARCHAR(255) DEFAULT NULL,'
            . ' base_path VARCHAR(255) DEFAULT NULL,'
            . ' base_sha256 CHAR(64) DEFAULT NULL,'
            . ' final_path VARCHAR(255) DEFAULT NULL,'
            . ' final_sha256 CHAR(64) DEFAULT NULL,'
            . ' cert_path VARCHAR(255) DEFAULT NULL,'
            . ' cert_sha256 CHAR(64) DEFAULT NULL,'
            . " status VARCHAR(20) NOT NULL DEFAULT 'draft',"
            . ' admin_signature_required TINYINT(1) NOT NULL DEFAULT 0,'
            . ' sequential TINYINT(1) NOT NULL DEFAULT 0,'
            . " language VARCHAR(5) NOT NULL DEFAULT 'de',"
            . ' message TEXT,'
            . ' expires_at DATE DEFAULT NULL,'
            . ' locked_at DATETIME DEFAULT NULL,'
            . ' sent_at DATETIME DEFAULT NULL,'
            . ' completed_at DATETIME DEFAULT NULL,'
            . ' revoked_at DATETIME DEFAULT NULL,'
            . ' revoke_reason TEXT,'
            . ' created_by INT DEFAULT NULL,'
            . ' created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,'
            . ' deleted_at DATETIME DEFAULT NULL,'
            . ' UNIQUE KEY uq_doc_number (doc_number),'
            . ' KEY idx_documents_status (status),'
            . ' KEY idx_documents_deleted (deleted_at),'
            . ' CONSTRAINT fk_doc_template FOREIGN KEY (template_id) REFERENCES document_templates(id) ON DELETE SET NULL,'
            . ' CONSTRAINT fk_doc_parent FOREIGN KEY (parent_id) REFERENCES documents(id) ON DELETE SET NULL,'
            . ' CONSTRAINT fk_doc_task FOREIGN KEY (task_id) REFERENCES tasks(id) ON DELETE SET NULL,'
            . ' CONSTRAINT fk_doc_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL'
            . ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',

            'CREATE TABLE IF NOT EXISTS document_signers ('
            . ' id INT AUTO_INCREMENT PRIMARY KEY,'
            . ' document_id INT NOT NULL,'
            . " party VARCHAR(10) NOT NULL DEFAULT 'contact',"
            . ' user_id INT DEFAULT NULL,'
            . ' contact_id INT DEFAULT NULL,'
            . " role VARCHAR(10) NOT NULL DEFAULT 'signer',"
            . " label VARCHAR(100) NOT NULL DEFAULT '',"
            . ' sort_order INT NOT NULL DEFAULT 0,'
            . " name VARCHAR(255) NOT NULL DEFAULT '',"
            . ' email VARCHAR(255) DEFAULT NULL,'
            . " status VARCHAR(20) NOT NULL DEFAULT 'pending',"
            . ' viewed_at DATETIME DEFAULT NULL,'
            . ' signed_at DATETIME DEFAULT NULL,'
            . ' typed_name VARCHAR(255) DEFAULT NULL,'
            . ' signature_path VARCHAR(255) DEFAULT NULL,'
            . ' signature_sha256 CHAR(64) DEFAULT NULL,'
            . ' doc_sha256_at_signing CHAR(64) DEFAULT NULL,'
            . ' consent_text TEXT,'
            . ' ip VARCHAR(45) DEFAULT NULL,'
            . ' user_agent VARCHAR(500) DEFAULT NULL,'
            . ' pin_confirmed TINYINT(1) NOT NULL DEFAULT 0,'
            . ' decline_reason TEXT,'
            . ' reminded_at DATETIME DEFAULT NULL,'
            . ' reminder_count INT NOT NULL DEFAULT 0,'
            . ' created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,'
            . ' UNIQUE KEY uq_ds_contact (document_id, contact_id),'
            . ' KEY idx_ds_contact (contact_id),'
            . ' CONSTRAINT fk_ds_document FOREIGN KEY (document_id) REFERENCES documents(id) ON DELETE CASCADE,'
            . ' CONSTRAINT fk_ds_contact FOREIGN KEY (contact_id) REFERENCES contacts(id) ON DELETE SET NULL,'
            . ' CONSTRAINT fk_ds_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL'
            . ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',

            'CREATE TABLE IF NOT EXISTS document_events ('
            . ' id INT AUTO_INCREMENT PRIMARY KEY,'
            . ' document_id INT NOT NULL,'
            . ' signer_id INT DEFAULT NULL,'
            . ' event VARCHAR(30) NOT NULL,'
            . " actor VARCHAR(255) NOT NULL DEFAULT '',"
            . ' detail TEXT,'
            . ' ip VARCHAR(45) DEFAULT NULL,'
            . ' user_agent VARCHAR(500) DEFAULT NULL,'
            . ' doc_sha256 CHAR(64) DEFAULT NULL,'
            . ' created_at DATETIME NOT NULL,'
            . ' prev_hash CHAR(64) NOT NULL,'
            . ' event_hash CHAR(64) NOT NULL,'
            . ' KEY idx_de_document (document_id),'
            . ' CONSTRAINT fk_de_document FOREIGN KEY (document_id) REFERENCES documents(id) ON DELETE CASCADE'
            . ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
        ],

        // Version 26: Kunden entfernen Tickets nur noch aus ihrer Ansicht.
        //
        // "Loeschen" im Portal war ein DELETE auf das Ticket und alle
        // Notizen - auch die internen (is_public = 0), die der Kunde nie
        // zu sehen bekommt. Ein Klick des Kunden vernichtete damit Daten
        // des Verwalters. Jetzt setzt das Portal nur diesen Zeitpunkt;
        // das Ticket bleibt in tickets.php mit allen Notizen erhalten.
        26 => [
            'ALTER TABLE support_tickets ADD COLUMN portal_hidden_at DATETIME DEFAULT NULL',
        ],

        // Mail im Panel: Spiegel von Ordnern und Kopfzeilen des einen
        // Postfachs. Inhalte bleiben auf dem IMAP-Server.
        27 => [
            'CREATE TABLE IF NOT EXISTS mail_folders ('
            . ' id INT AUTO_INCREMENT PRIMARY KEY,'
            // utf8mb4_bin: IMAP-Ordnernamen sind case-sensitiv. Unter der
            // Tabellen-Collation fielen 'Archiv' und 'archiv' zusammen.
            . ' name VARCHAR(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,'
            . " display_name VARCHAR(255) NOT NULL DEFAULT '',"
            . ' special_use VARCHAR(20) DEFAULT NULL,'
            . " hier_delim VARCHAR(5) NOT NULL DEFAULT '.',"
            . ' selectable TINYINT(1) NOT NULL DEFAULT 1,'
            . ' uidvalidity BIGINT NOT NULL DEFAULT 0,'
            . ' uidnext BIGINT NOT NULL DEFAULT 0,'
            . ' total INT NOT NULL DEFAULT 0,'
            . ' unseen INT NOT NULL DEFAULT 0,'
            . ' synced_at DATETIME DEFAULT NULL,'
            . ' UNIQUE KEY uq_mf_name (name)'
            . ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',

            'CREATE TABLE IF NOT EXISTS mail_messages ('
            . ' id INT AUTO_INCREMENT PRIMARY KEY,'
            . ' folder_id INT NOT NULL,'
            . ' uid BIGINT NOT NULL,'
            . ' uidvalidity BIGINT NOT NULL,'
            . " message_id VARCHAR(255) NOT NULL DEFAULT '',"
            . " in_reply_to VARCHAR(255) NOT NULL DEFAULT '',"
            . ' refs TEXT,'
            . " from_name VARCHAR(255) NOT NULL DEFAULT '',"
            . " from_email VARCHAR(255) NOT NULL DEFAULT '',"
            . ' to_list TEXT,'
            . ' cc_list TEXT,'
            . ' reply_to TEXT,'
            . " subject VARCHAR(500) NOT NULL DEFAULT '',"
            . ' sent_at DATETIME DEFAULT NULL,'
            . ' size INT NOT NULL DEFAULT 0,'
            . ' is_seen TINYINT(1) NOT NULL DEFAULT 0,'
            . ' is_flagged TINYINT(1) NOT NULL DEFAULT 0,'
            . ' is_answered TINYINT(1) NOT NULL DEFAULT 0,'
            . ' is_draft TINYINT(1) NOT NULL DEFAULT 0,'
            . ' has_attachments TINYINT(1) NOT NULL DEFAULT 0,'
            . ' demo_body_html MEDIUMTEXT,'
            . ' demo_body_text MEDIUMTEXT,'
            . ' demo_attachments TEXT,'
            . ' UNIQUE KEY uq_mm_uid (folder_id, uidvalidity, uid),'
            . ' KEY idx_mm_list (folder_id, sent_at),'
            . ' KEY idx_mm_unseen (folder_id, is_seen, sent_at),'
            . ' CONSTRAINT fk_mm_folder FOREIGN KEY (folder_id) REFERENCES mail_folders(id) ON DELETE CASCADE'
            . ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
        ],

        // mail_folders.delimiter hieß wie der Client-Befehl DELIMITER.
        // phpMyAdmin und der mysql-Client lesen eine Zeile, die mit
        // "delimiter" beginnt, als Trennzeichenwechsel – der Import von
        // schema.sql und Demo-Dump brach mit #1064 ab. Wer Migration 27
        // schon hatte, bekommt die Spalte hier umbenannt.
        28 => [
            static function (PDO $pdo): void {
                $alt = $pdo->query("SHOW COLUMNS FROM mail_folders LIKE 'delimiter'");
                if ($alt !== false && $alt->fetch() !== false) {
                    $pdo->exec("ALTER TABLE mail_folders CHANGE `delimiter` hier_delim VARCHAR(5) NOT NULL DEFAULT '.'");
                }
            },
        ],
    ];
}
