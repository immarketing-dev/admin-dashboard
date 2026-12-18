<?php
/**
 * English translations.
 *
 * The German source text is the key — see includes/i18n.php for why. A
 * string that is missing here falls back to the German original, so the
 * interface is never empty and never shows a raw key.
 *
 * `php tools/check_i18n.php` reports three things: strings wrapped in t()
 * that have no entry here, entries here whose German source no longer
 * exists anywhere, and pairs whose printf placeholders do not match.
 *
 * Translation is staged, page by page. Sections below follow that order.
 */

return [

    // ── Navigation (includes/sidebar.php) ────────────────────────────
    'Übersicht'                => 'Overview',
    'Kalender'                 => 'Calendar',
    'Arbeit'                   => 'Work',
    'Projekte & Aufgaben'      => 'Projects & tasks',
    'Kanban Board'             => 'Kanban board',
    'Wiki / Wissen'            => 'Wiki / knowledge',
    'Geschäft'                 => 'Business',
    'Kontakte'                 => 'Contacts',
    'Angebote'                 => 'Quotes',
    'Finanzen'                 => 'Finances',
    'Support-Tickets'          => 'Support tickets',
    'System-Logs'              => 'System logs',
    'Papierkorb'               => 'Trash',
    'Einstellungen'            => 'Settings',
    'Logout'                   => 'Log out',
    'System'                   => 'System',
    'Seitenleiste einklappen'  => 'Collapse sidebar',
    '%d Anfrage(n), %d Portal-Vorgang/-Vorgänge'
                               => '%d enquiry/enquiries, %d portal item(s)',

    // ── Seitenkopf und globale Suche ─────────────────────────────────
    'Suchen'                   => 'Search',
    'Globale Suche'            => 'Global search',
    'Globale Suche öffnen'     => 'Open global search',
    'Globale Suche (Strg+K)'   => 'Global search (Ctrl+K)',
    'Strg K'                   => 'Ctrl K',
    'Suchbegriff'              => 'Search term',
    'Suche schließen'          => 'Close search',
    'Suchergebnisse'           => 'Search results',
    'Mindestens zwei Zeichen eingeben.'
                               => 'Enter at least two characters.',
    'Kontakte, Projekte, Rechnungen, Angebote, Tickets, Wiki …'
                               => 'Contacts, projects, invoices, quotes, tickets, wiki …',

    // ── Demo-Modus ───────────────────────────────────────────────────
    'Demo-Version'             => 'Demo version',
    'alle Daten sind erfunden, Änderungen werden nicht gespeichert.'
                               => 'every record is invented, and nothing you change is saved.',
    'Dies ist eine Demo-Version. Änderungen werden nicht gespeichert.'
                               => 'This is a demo. Nothing you change is saved.',
    'Zum Ansehen und Ausprobieren bleibt aber alles offen – Filter, Suche und jede Ansicht funktionieren.'
                               => 'Everything else stays open — filters, search and every view work as usual.',
    'dies ist ein Beispielportal. Alle Namen, Projekte und Beträge sind erfunden, Änderungen werden nicht gespeichert.'
                               => 'this is an example portal. Every name, project and amount is invented, and nothing you change is saved.',

    // ── Anmeldung (login.php) ────────────────────────────────────────
    'Login'                    => 'Sign in',
    'Erster Start – bitte ein Admin-Passwort festlegen.'
                               => 'First run — please set an administrator password.',
    'E-Mail-Adresse'           => 'E-mail address',
    'Passwort'                 => 'Password',
    'Neues Passwort'           => 'New password',
    'Passwort wiederholen'     => 'Repeat password',
    'Mindestens 12 Zeichen'    => 'At least 12 characters',
    'Passwort bestätigen'      => 'Confirm password',
    'Einloggen'                => 'Sign in',
    'Passwort setzen & einloggen'
                               => 'Set password and sign in',
    'Bitte eine gültige E-Mail-Adresse angeben.'
                               => 'Please enter a valid e-mail address.',
    'Das Passwort muss mindestens 12 Zeichen lang sein.'
                               => 'The password must be at least 12 characters long.',
    'Die Passwörter stimmen nicht überein.'
                               => 'The passwords do not match.',
    'E-Mail-Adresse oder Passwort ist falsch.'
                               => 'E-mail address or password is incorrect.',
    'Zu viele Fehlversuche. Bitte in %d Minuten erneut versuchen.'
                               => 'Too many failed attempts. Please try again in %d minutes.',

    // ── Statuswerte ──────────────────────────────────────────────────
    // Diese Zeichenketten stehen so in der Datenbank. Uebersetzt wird nur
    // die Anzeige - siehe includes/i18n.php.
    'Offen'                    => 'Open',
    'In Bearbeitung'           => 'In progress',
    'Erledigt'                 => 'Done',
    'Storniert'                => 'Cancelled',
    'Bezahlt'                  => 'Paid',
    'Überfällig'               => 'Overdue',
    'Morgen'                   => 'Tomorrow',
    // Kurzform auf den Terminchips der Startseite. Das Muster
    // wandert auch nach JavaScript, deshalb %d statt einer
    // zusammengesetzten Zeichenkette.
    'in %d T.'                 => 'in %dd',
    'Projekt Board'            => 'Project board',
    'Wiki & Snippets'          => 'Wiki & snippets',
    'CRM & Kontakte'           => 'CRM & contacts',
    'Finanz-Zentrale'          => 'Finances',
    'Auswertungen'             => 'Reports',
    'Support Zentrale'         => 'Support',
    'Kein Zugriff'             => 'No access',
    'Zu den Projekten'         => 'Go to projects',
    'Entwurf'                  => 'Draft',
    'Gesendet'                 => 'Sent',
    'Angenommen'               => 'Accepted',
    'Abgelehnt'                => 'Declined',
    'Rückfrage'                => 'Query',

    // Kontaktarten
    'Kunde'                    => 'Client',
    'Interessent'              => 'Prospect',
    'Geschäftspartner'         => 'Business partner',
    'Lieferant'                => 'Supplier',

    // Dringlichkeiten
    'Niedrig'                  => 'Low',
    'Mittel'                   => 'Medium',
    'Hoch'                     => 'High',
    'Kritisch'                 => 'Critical',

    // Terminarten und -zustaende
    'Termin'                   => 'Appointment',
    'Meeting'                  => 'Meeting',
    'Anruf'                    => 'Call',
    'Deadline'                 => 'Deadline',
    'Sonstiges'                => 'Other',
    'Geplant'                  => 'Planned',
    'Bestätigt'                => 'Confirmed',
    'Abgeschlossen'            => 'Completed',
    'Abgesagt'                 => 'Cancelled',

    // ── Spracheinstellung (settings.php) ─────────────────────────────
    'Sprache'                  => 'Language',
    'Sprache der Oberfläche'   => 'Interface language',
    'Deutsch'                  => 'German',
    'Englisch'                 => 'English',
    'Sprache speichern'        => 'Save language',
    'Gilt für das gesamte Panel. Das Kundenportal folgt der Sprache des jeweiligen Kontakts.'
                               => 'Applies to the whole panel. The client portal follows each contact\'s own language.',
    // ── Stufen 2 bis 6: Seiten ───────────────────────────────────────
    'Abbrechen'
        => 'Cancel',
    'Speichern'
        => 'Save',
    'Löschen'
        => 'Delete',
    'Bearbeiten'
        => 'Edit',
    '+ Hinzufügen'
        => '+ Add',
    'Schließen'
        => 'Close',
    'Öffnen'
        => 'Open',
    'Zurück'
        => 'Back',
    'Weiter'
        => 'Next',
    'Senden'
        => 'Send',
    'Antworten'
        => 'Reply',
    'Antwort senden'
        => 'Send reply',
    'Herunterladen'
        => 'Download',
    'Zurücksetzen'
        => 'Reset',
    'Filter zurücksetzen'
        => 'Clear filters',
    'Filtern'
        => 'Filter',
    'Alle'
        => 'All',
    'Aktion'
        => 'Action',
    'Aktionen'
        => 'Actions',
    'Details'
        => 'Details',
    'Name'
        => 'Name',
    'Name *'
        => 'Name *',
    'Titel'
        => 'Title',
    'Titel *'
        => 'Title *',
    'Typ'
        => 'Type',
    'Datum'
        => 'Date',
    'Datum *'
        => 'Date *',
    'Betrag'
        => 'Amount',
    'Betreff'
        => 'Subject',
    'Betreff *'
        => 'Subject *',
    'Nachricht'
        => 'Message',
    'Nachricht *'
        => 'Message *',
    'Beschreibung'
        => 'Description',
    'Inhalt'
        => 'Content',
    'Kategorie'
        => 'Category',
    'Kategorie *'
        => 'Category *',
    'Priorität'
        => 'Priority',
    'Notiz'
        => 'Note',
    'Notizen'
        => 'Notes',
    'Quelle'
        => 'Source',
    'Position'
        => 'Item',
    'Positionen'
        => 'Items',
    'Gesamt'
        => 'Total',
    'Zeitpunkt'
        => 'Time',
    'Zeitraum'
        => 'Period',
    'Seiten'
        => 'Pages',
    'Treffer'
        => 'results',
    'Ja'
        => 'Yes',
    'Nein'
        => 'No',
    'Später'
        => 'Later',
    'Start'
        => 'Start',
    'Stop'
        => 'Stop',
    'Läuft'
        => 'Running',
    'Manuell'
        => 'Manual',
    'Fix'
        => 'Fixed',
    '(optional)'
        => '(optional)',
    'Suchen...'
        => 'Search…',
    'Suche...'
        => 'Search…',
    'Heute'
        => 'Today',
    'Neueste'
        => 'Newest',
    'Neueste zuerst'
        => 'Newest first',
    'Fortschritt'
        => 'Progress',
    'Fortschritt ↑'
        => 'Progress ↑',
    'Fortschritt ↓'
        => 'Progress ↓',
    'Statistiken'
        => 'Statistics',
    'Steuer'
        => 'Tax',
    'Modalität'
        => 'Terms',
    'Adresse'
        => 'Address',
    'Straße'
        => 'Street',
    'Straße & Hausnr. (optional)'
        => 'Street and number (optional)',
    'PLZ'
        => 'Postcode',
    'PLZ & Ort'
        => 'Postcode and town',
    'PLZ & Ort (optional)'
        => 'Postcode and town (optional)',
    'Ort'
        => 'Town',
    'Ort / Adresse'
        => 'Location / address',
    'Land'
        => 'Country',
    'Firma'
        => 'Company',
    'Telefon'
        => 'Phone',
    'Website'
        => 'Website',
    'Name/Firma'
        => 'Name / company',
    'Stammdaten'
        => 'Master data',
    'Portal Aktivitäten'
        => 'Portal activity',
    'Kommentare anzeigen'
        => 'Show comments',
    'DATEI'
        => 'FILE',
    'BESTÄTIGT'
        => 'APPROVED',
    'NEUES FEEDBACK'
        => 'NEW FEEDBACK',
    'KOMMENTAR'
        => 'COMMENT',
    'Ausblenden'
        => 'Dismiss',
    'Neue Website-Anfragen'
        => 'New website enquiries',
    'Keine neuen Anfragen über die Website.'
        => 'No new enquiries from the website.',
    'Anfrage Details'
        => 'Enquiry details',
    'Anfrage löschen?'
        => 'Delete this enquiry?',
    'Die Nachricht unwiderruflich löschen?'
        => 'Delete this message permanently?',
    'Als Kontakt übernehmen'
        => 'Add as contact',
    'Offene Support-Tickets'
        => 'Open support tickets',
    'Keine offenen Support-Anfragen.'
        => 'No open support requests.',
    'Alle Tickets öffnen'
        => 'Open all tickets',
    'Laufende Projekte'
        => 'Active projects',
    'Aktuell keine laufenden Projekte.'
        => 'No active projects at the moment.',
    'Kein Projekt entspricht diesem Filter.'
        => 'No project matches this filter.',
    'offene Aufgaben'
        => 'open tasks',
    'Deadlines'
        => 'Deadlines',
    'Keine Deadlines'
        => 'No deadlines',
    'Termine'
        => 'Appointments',
    'Keine Termine'
        => 'No appointments',
    'System-Monitor'
        => 'System monitor',
    'Keine URLs im Monitor.'
        => 'No URLs monitored.',
    'URL hinzufügen'
        => 'Add URL',
    'URL zum Monitor hinzufügen'
        => 'Add a URL to the monitor',
    'URL entfernen?'
        => 'Remove this URL?',
    'Soll diese Domain aus der Überwachung entfernt werden?'
        => 'Remove this domain from monitoring?',
    'Status wird geprüft …'
        => 'Checking status …',
    'Webspace'
        => 'Web space',
    'Belegter Webspace'
        => 'Web space used',
    'von 200 GB belegt'
        => 'of 200 GB used',
    'Notizen leeren?'
        => 'Clear the notepad?',
    'Möchtest du den gesamten Text im Notizblock endgültig löschen?'
        => 'Permanently delete everything in the notepad?',
    'Wird automatisch gespeichert...'
        => 'Saved automatically…',
    'neue Website-Anfrage(n)!'
        => 'new website enquiry/enquiries.',
    'offene(s) Support-Ticket(s)!'
        => 'open support ticket(s).',
    'neue Datei(en) im Portal!'
        => 'new file(s) in the portal.',
    'abgesegnete(r) Meilenstein(e)!'
        => 'approved milestone(s).',
    'neues Kunden-Feedback!'
        => 'new client feedback.',
    'neue(r) Meilenstein-Kommentar(e)!'
        => 'new milestone comment(s).',
    'Kunde XYZ'
        => 'Client name',
    'Projekte'
        => 'Projects',
    'Neues Projekt'
        => 'New project',
    'Projekt anlegen'
        => 'Create project',
    'Projekt bearbeiten'
        => 'Edit project',
    'Projekt löschen'
        => 'Delete project',
    'Projekt / Name *'
        => 'Project / name *',
    'Möchtest du dieses Projekt wirklich endgültig löschen?'
        => 'Permanently delete this project?',
    'Keine Projekte gefunden, die diesen Kriterien entsprechen.'
        => 'No projects match these criteria.',
    'Meilensteine'
        => 'Milestones',
    'Neuer Meilenstein...'
        => 'New milestone…',
    'Meilenstein löschen'
        => 'Delete milestone',
    'Möchtest du diesen Meilenstein wirklich löschen?'
        => 'Delete this milestone?',
    'Auf wen wartet dieser Schritt?'
        => 'Who is this step waiting on?',
    'wir'
        => 'us',
    'Beteiligte'
        => 'Participants',
    'Beteiligte am Projekt'
        => 'Project participants',
    'Weitere Beteiligte'
        => 'Additional participants',
    'Projekt-Dateien'
        => 'Project files',
    'Eigene Dateien hinzufügen'
        => 'Add your own files',
    'Dateien / Bilder anhängen'
        => 'Attach files or images',
    'Datei löschen'
        => 'Delete file',
    'Möchtest du diese Datei wirklich endgültig löschen?'
        => 'Permanently delete this file?',
    'Der Upload startet sofort nach der Auswahl. Die Dateien sind für den Kunden im Portal sofort sichtbar.'
        => 'The upload starts as soon as you choose a file. Clients see it in the portal immediately.',
    'Feedback vom Portal'
        => 'Feedback from the portal',
    'Noch kein Austausch.'
        => 'No messages yet.',
    'Antworten …'
        => 'Reply …',
    'Antworten…'
        => 'Reply…',
    'Ihre Antwort…'
        => 'Your reply…',
    'Zeit nachtragen'
        => 'Add time',
    'Minuten eingeben:'
        => 'Enter minutes:',
    'Startdatum'
        => 'Start date',
    'Start egal'
        => 'Any start',
    'Startmonat egal'
        => 'Any month',
    'Deadline egal'
        => 'Any deadline',
    'Detaillierte Beschreibung…'
        => 'Detailed description…',
    'Beschreibung / Notizen'
        => 'Description / notes',
    'Soll der Kunde per E-Mail über den abgeschlossenen Meilenstein informiert werden?'
        => 'Notify the client by e-mail that this milestone is complete?',
    'Kunde benachrichtigen?'
        => 'Notify the client?',
    'Ja, senden'
        => 'Yes, send',
    'stornierte Aufgabe(n) — in Listenansicht anzeigen'
        => 'cancelled task(s) — show in list view',
    'In Liste bearbeiten'
        => 'Edit in list',
    'Keine Aufgaben in dieser Spalte'
        => 'No tasks in this column',
    'Status *'
        => 'Status *',
    'Neuen Kontakt anlegen'
        => 'Create contact',
    'Kontakt bearbeiten'
        => 'Edit contact',
    'Kontakt suchen...'
        => 'Search contacts…',
    'Kunden'
        => 'Clients',
    'Interessenten'
        => 'Prospects',
    'Alle Typen'
        => 'All types',
    'Suche nach Name, Firma, E-Mail oder Notiz...'
        => 'Search name, company, e-mail or note…',
    'Keine Kontakte für diese Suchkriterien gefunden.'
        => 'No contacts match this search.',
    'Keine Kontakte vorhanden.'
        => 'No contacts yet.',
    'Es gibt noch keine Kontakte mit Portalzugang.'
        => 'No contact has portal access yet.',
    'Portal erstellen'
        => 'Create portal',
    'Portal-Zugang:'
        => 'Portal access:',
    'PIN zurücksetzen'
        => 'Reset PIN',
    'Link kopieren'
        => 'Copy link',
    'Kundenprofil öffnen'
        => 'Open client profile',
    'QR & Mail'
        => 'QR and e-mail',
    'QR-Code speichern (.png)'
        => 'Save QR code (.png)',
    'E-Mail mit Zugangslink senden'
        => 'Send access link by e-mail',
    'Mailto'
        => 'Mailto',
    'Mailto öffnen'
        => 'Open mailto',
    'Hier ist Ihr persönlicher Zugang zum Projekt-Portal. Dort können Sie jederzeit den Fortschritt Ihres Projekts oder Dienstleistung einsehen, mitwirken oder Feedback dalassen.'
        => 'Here is your personal access to the project portal. You can follow your project at any time, take part, and leave feedback.',
    'Interne Notizen'
        => 'Internal notes',
    'Meta & CRM'
        => 'Meta and CRM',
    'Ja, entfernen'
        => 'Yes, remove',
    'Ja, löschen'
        => 'Yes, delete',
    'Ja, leeren'
        => 'Yes, clear',
    'Eintrag löschen?'
        => 'Delete this entry?',
    'Diesen Eintrag wirklich löschen?'
        => 'Really delete this entry?',
    'Einnahmen'
        => 'Income',
    'Ausgaben'
        => 'Expenses',
    'Saldo'
        => 'Balance',
    'Offene Forderung'
        => 'Outstanding',
    'Neuer Eintrag'
        => 'New entry',
    'Bezeichnung'
        => 'Description',
    'Bezeichnung *'
        => 'Description *',
    'Betrag (€) *'
        => 'Amount (€) *',
    'Kunde *'
        => 'Client *',
    'Kunde (CRM)'
        => 'Client (CRM)',
    'Kunde (aus Kontakten)'
        => 'Client (from contacts)',
    '-- Ohne Kunde --'
        => '— No client —',
    '-- Ohne Zuordnung --'
        => '— Unassigned —',
    '-- Kunde aus CRM laden --'
        => '— Load client from CRM —',
    'Oder: Freitext-Name'
        => 'Or: free-text name',
    'Manueller Name'
        => 'Manual name',
    'Alle Status'
        => 'All statuses',
    'Alle Kategorien'
        => 'All categories',
    'Fixkosten'
        => 'Recurring',
    'Monatliches Abo'
        => 'Monthly subscription',
    'Einmalzahlung'
        => 'One-off payment',
    '2 Raten'
        => '2 instalments',
    '3 Raten'
        => '3 instalments',
    'Diesen Monat'
        => 'This month',
    'Dieses Jahr'
        => 'This year',
    'Zeitraum: Aktuelles Jahr'
        => 'Period: current year',
    'Zeitraum: Gesamt'
        => 'Period: all time',
    'Letzte 7 Tage'
        => 'Last 7 days',
    'Letzte 30 Tage'
        => 'Last 30 days',
    'Nächste 7 Tage'
        => 'Next 7 days',
    'Nächste 14 Tage'
        => 'Next 14 days',
    'Nächste 30 Tage'
        => 'Next 30 days',
    'Monatsüberblick'
        => 'Monthly overview',
    'Summe der gefilterten Liste:'
        => 'Total of the filtered list:',
    'Keine Einträge für diese Filter gefunden.'
        => 'No entries match these filters.',
    'Rechnung'
        => 'Invoice',
    'Rechnung ansehen'
        => 'View invoice',
    'Rechnung konfigurieren'
        => 'Configure invoice',
    'Rechnungsnummer'
        => 'Invoice number',
    'Rechnungsfällig'
        => 'Invoice due',
    'Fällig am'
        => 'Due on',
    'Zahlbar bis'
        => 'Payable by',
    'Eingegangen'
        => 'Received',
    'Datum / Alter'
        => 'Date / age',
    'PDF erstellen & verbuchen'
        => 'Create PDF and post',
    'PDF generieren'
        => 'Generate PDF',
    'PDF generieren & anzeigen'
        => 'Generate and open PDF',
    'Rechnung per E-Mail senden'
        => 'Send invoice by e-mail',
    'Rechnung erfolgreich per E-Mail gesendet!'
        => 'Invoice sent by e-mail.',
    'Per E-Mail senden'
        => 'Send by e-mail',
    'Per E-Mail an Kunden senden'
        => 'Send to the client by e-mail',
    'Empfänger (Kunde)'
        => 'Recipient (client)',
    'Empfänger-E-Mail *'
        => 'Recipient e-mail *',
    'An (E-Mail) *'
        => 'To (e-mail) *',
    'An: E-Mail-Adresse'
        => 'To: e-mail address',
    'Begleittext der E-Mail:'
        => 'Message body:',
    'Absender'
        => 'Sender',
    'Absender (Meine Daten)'
        => 'Sender (your details)',
    'Bankverbindung (IBAN)'
        => 'Bank account (IBAN)',
    'DE12 3456...'
        => 'DE12 3456…',
    'PayPal / Notiz'
        => 'PayPal / note',
    'PayPal Adresse (Optional)'
        => 'PayPal address (optional)',
    'Zusatzzeile 1 (z.B. Abteilung)'
        => 'Extra line 1 (e.g. department)',
    'Zusatzzeile 1 (z.B. Steuernummer)'
        => 'Extra line 1 (e.g. tax number)',
    'Zusatzzeile 2 (Optional)'
        => 'Extra line 2 (optional)',
    '(erscheint im PDF)'
        => '(appears in the PDF)',
    'Netto:'
        => 'Net:',
    'Brutto:'
        => 'Gross:',
    'MwSt (19%):'
        => 'VAT (19%):',
    'MwSt-Regel'
        => 'VAT rule',
    'Kleinunternehmer (0%)'
        => 'Small business (0%)',
    'Kleinunternehmer (§19 UStG, keine MwSt.)'
        => 'Small business (§19 UStG, no VAT)',
    'Regelbesteuerung (19%)'
        => 'Standard rate (19%)',
    'Regelbesteuerung (19% MwSt.)'
        => 'Standard rate (19% VAT)',
    'Gesamt: 0,00 €'
        => 'Total: €0.00',
    'z.B. Vielen Dank für Ihr Vertrauen. Bitte überweisen Sie den Betrag bis zum oben genannten Datum.'
        => 'e.g. Thank you for your business. Please transfer the amount by the date shown above.',
    'z.B. Webdesign – Projektabschluss'
        => 'e.g. Web design — project completion',
    'z.B. Mustermann GmbH'
        => 'e.g. Example Ltd',
    'kunde@example.com'
        => 'client@example.com',
    'Neues Angebot'
        => 'New quote',
    'Angebots-Nr.'
        => 'Quote no.',
    'Noch keine Angebote vorhanden.'
        => 'No quotes yet.',
    'Angenommenes Volumen'
        => 'Accepted volume',
    'Gesendet / Offen'
        => 'Sent / open',
    'Gültig bis'
        => 'Valid until',
    'Einleitungstext'
        => 'Introduction',
    'Zu Rechnung konvertieren'
        => 'Convert to invoice',
    'Angebot erfolgreich als Rechnung verbucht!'
        => 'Quote posted as an invoice.',
    'Angebot per E-Mail senden'
        => 'Send quote by e-mail',
    'Angebot erfolgreich per E-Mail gesendet!'
        => 'Quote sent by e-mail.',
    'Das Angebot-PDF wird automatisch angehängt.'
        => 'The quote PDF is attached automatically.',
    'Notizen / Anmerkungen'
        => 'Notes and remarks',
    'z.B. Zahlungsbedingungen, Hinweise...'
        => 'e.g. payment terms, remarks…',
    'z.B. Hiermit unterbreiten wir Ihnen folgendes Angebot für das besprochene Projekt...'
        => 'e.g. We are pleased to offer you the following for the project we discussed…',
    'z.B. Webseitenentwicklung – Angebot für Ihr Projekt'
        => 'e.g. Website development — quote for your project',
    'Z.B. Vielen Dank für das Vertrauen!'
        => 'e.g. Thank you for your trust.',
    '– Kunde auswählen –'
        => '— Select a client —',
    'Neues Ticket anlegen'
        => 'Create ticket',
    'Ticket erstellen'
        => 'Create ticket',
    'Ticket wurde erfolgreich erstellt.'
        => 'Ticket created.',
    'Ticket löschen?'
        => 'Delete this ticket?',
    'Ticket und alle Notizen endgültig löschen?'
        => 'Permanently delete this ticket and all its notes?',
    'Keine Tickets gefunden.'
        => 'No tickets found.',
    'Alle Prioritäten'
        => 'All priorities',
    'Priorität ändern'
        => 'Change priority',
    'Kunde, Betreff oder Nachricht…'
        => 'Client, subject or message…',
    'Kurze Beschreibung des Problems'
        => 'Short description of the problem',
    'Nachricht des Kunden'
        => 'Client message',
    'Interne Notiz hinzufügen…'
        => 'Add an internal note…',
    '⚪ Niedrig'
        => '⚪ Low',
    '🟡 Mittel'
        => '🟡 Medium',
    '🟠 Hoch'
        => '🟠 High',
    '🔴 Kritisch'
        => '🔴 Critical',
    'z.B. CSS, Login, API'
        => 'e.g. CSS, login, API',
    'Wiki durchsuchen...'
        => 'Search the wiki…',
    'Keine Wiki-Einträge gefunden.'
        => 'No wiki entries found.',
    'Oben anpinnen'
        => 'Pin to top',
    'Tags (Kommagetrennt)'
        => 'Tags (comma separated)',
    'Angehängte Dateien'
        => 'Attached files',
    'Vorhandene Anhänge (Klick auf Mülleimer zum Löschen)'
        => 'Existing attachments (click the bin to delete)',
    'Hat Anhänge'
        => 'Has attachments',
    'Im Kundenportal freigeben'
        => 'Share in the client portal',
    'Artikel im Kundenportal freigeben'
        => 'Share this article in the client portal',
    'Wähle, welche Kunden diesen Artikel in ihrem Portal lesen können:'
        => 'Choose which clients can read this article in their portal:',
    'Freigaben speichern'
        => 'Save sharing',
    'Weise einem Kontakt zuerst ein Portal-Token zu (Kontakte-Seite).'
        => 'Give a contact portal access first (on the Contacts page).',
    'Neuer Termin'
        => 'New appointment',
    'Termin gespeichert!'
        => 'Appointment saved.',
    'Termin gespeichert.'
        => 'Appointment saved.',
    'Termin löschen?'
        => 'Delete this appointment?',
    'Termin und alle Einladungen löschen?'
        => 'Delete this appointment and all its invitations?',
    'Startzeit'
        => 'Start time',
    'Endzeit'
        => 'End time',
    'Farbe'
        => 'Colour',
    'Meeting-Link'
        => 'Meeting link',
    '(Zoom, Teams, Meet…)'
        => '(Zoom, Teams, Meet…)',
    'Büro, Online, Adresse...'
        => 'Office, online, address…',
    'Agenda, Infos, Themen...'
        => 'Agenda, notes, topics…',
    'Kontakte einladen'
        => 'Invite contacts',
    'Einladungen versenden?'
        => 'Send invitations?',
    'Einladung(en) wurden versendet.'
        => 'Invitation(s) sent.',
    'Einladungs-E-Mail mit ICS-Kalenderlink an'
        => 'Invitation e-mail with an ICS calendar link to',
    'Für jeden Kontakt wird ein ICS-Einladungslink generiert (öffnet direkt Outlook/Google Kalender).'
        => 'Each contact gets an ICS invitation link that opens straight in Outlook or Google Calendar.',
    'Ja, jetzt senden'
        => 'Yes, send now',
    'senden?'
        => 'send?',
    '— Kein Kontakt ausgewählt —'
        => '— No contact selected —',
    'z.B. Kundengespräch mit Firma XY'
        => 'e.g. Client meeting with Example Ltd',
    'Einträge gesamt'
        => 'Entries in total',
    'Fehlversuche (7 Tage)'
        => 'Failed attempts (7 days)',
    'Letzte Anmeldung'
        => 'Last sign-in',
    'IP-Adresse'
        => 'IP address',
    'In Beschreibung/IP suchen…'
        => 'Search description or IP…',
    'Logbuch ist leer'
        => 'The log is empty',
    'Logbuch leeren?'
        => 'Clear the log?',
    'Möchtest du alle bisherigen Einträge wirklich unwiderruflich löschen?'
        => 'Permanently delete every entry so far?',
    'Notiz speichern'
        => 'Save note',
    'Wiederherstellen'
        => 'Restore',
    'Endgültig löschen'
        => 'Delete permanently',
    'Verbleibend'
        => 'Remaining',
    'Gelöscht am'
        => 'Deleted on',
    'Eintrag'
        => 'entry',
    'Nichts gelöscht.'
        => 'Nothing deleted.',
    'URL / Domain *'
        => 'URL / domain *',
    // ── Kundenportal ─────────────────────────────────────────────────
    'Sprache wechseln'         => 'Switch language',
    'Dunkles Design umschalten' => 'Toggle dark mode',
    // ── Einstellungsseite ────────────────────────────────────────────
    'Einstellungen gespeichert.'
        => 'Settings saved.',
    'Darstellung'
        => 'Appearance',
    'Benachrichtigungen'
        => 'Notifications',
    'E-Mail-Vorlagen'
        => 'E-mail templates',
    'Dark Mode'
        => 'Dark mode',
    'Dark Mode aktivieren'
        => 'Enable dark mode',
    'Wird lokal im Browser gespeichert.'
        => 'Stored locally in your browser.',
    'Farben'
        => 'Colours',
    'Primärfarbe (Akzent)'
        => 'Primary colour (accent)',
    'Sidebar-Farbe'
        => 'Sidebar colour',
    'Farben speichern'
        => 'Save colours',
    'Unternehmensangaben'
        => 'Company details',
    'Vollständiger Name'
        => 'Full name',
    'Wird auf Rechnungen und im Footer verwendet.'
        => 'Used on invoices and in the footer.',
    'Kurzname'
        => 'Short name',
    'Wird im Seitentitel und Portal-Header verwendet.'
        => 'Used in the page title and the portal header.',
    'Admin-Panel URL'
        => 'Admin panel URL',
    'Wichtig für QR-Codes und Links.'
        => 'Important for QR codes and links.',
    'Hauptwebsite'
        => 'Main website',
    'Admin-E-Mail'
        => 'Admin e-mail',
    'Support-E-Mail'
        => 'Support e-mail',
    'Diese Werte überschreiben die Konstanten in'
        => 'These values override the constants in',
    'und werden sofort auf allen Seiten wirksam.'
        => 'and take effect immediately on every page.',
    'Bankverbindung'
        => 'Bank details',
    'Kontoinhaber'
        => 'Account holder',
    'Hinweis zur Zahlung'
        => 'Payment note',
    'z. B. Zahlbar innerhalb von 14 Tagen ohne Abzug.'
        => 'e.g. Payable within 14 days, no deductions.',
    'Firmenlogo (für Rechnungen)'
        => 'Company logo (for invoices)',
    'Firmenlogo'
        => 'Company logo',
    'Logo entfernen'
        => 'Remove logo',
    'Noch kein Logo hinterlegt. Ohne Logo erscheint nur der Firmenname auf Rechnungen.'
        => 'No logo yet. Without one, invoices show only the company name.',
    'Logo hochladen'
        => 'Upload logo',
    'PNG, JPG, GIF oder WebP · max. 2 MB · Empfehlung: transparenter Hintergrund, ca. 400×120 px'
        => 'PNG, JPG, GIF or WebP · max. 2 MB · recommended: transparent background, about 400×120 px',
    'Hochladen & speichern'
        => 'Upload and save',
    'Tab-Icon (Favicon)'
        => 'Tab icon (favicon)',
    'Favicon'
        => 'Favicon',
    'Favicon entfernen'
        => 'Remove favicon',
    'Noch kein Favicon hinterlegt. Browser zeigen dann das Standard-Icon.'
        => 'No favicon yet. Browsers will show their default icon.',
    'Favicon hochladen'
        => 'Upload favicon',
    'ICO oder PNG · max. 512 KB · Empfehlung: 32×32 px oder 64×64 px'
        => 'ICO or PNG · max. 512 KB · recommended: 32×32 px or 64×64 px',
    'E-Mail-Benachrichtigungen'
        => 'E-mail notifications',
    'Rahmen aller E-Mails'
        => 'Frame around every e-mail',
    'Kopfbereich, Farben und Logo kommen aus'
        => 'Header, colours and logo come from',
    'Signatur'
        => 'Signature',
    'Steht am Ende jeder Nachricht, vor der Fußzeile.'
        => 'Appears at the end of every message, above the footer.',
    'Fußzeile'
        => 'Footer',
    'Die kleine Zeile ganz unten. Leer lassen für Firmenname und Website.'
        => 'The small line at the very bottom. Leave empty for company name and website.',
    'Rahmen speichern'
        => 'Save frame',
    'Vorlagen'
        => 'Templates',
    'Von Ihnen angepasst'
        => 'Edited by you',
    'Auf Standard zurücksetzen'
        => 'Reset to default',
    'Platzhalter — anklicken zum Einfügen'
        => 'Placeholders — click to insert',
    'Vorlage speichern'
        => 'Save template',
    'Vorschau mit Beispieldaten'
        => 'Preview with example data',
    'Vorschau der E-Mail'
        => 'E-mail preview',
    'Betreff:'
        => 'Subject:',
    'Log-Einstellungen'
        => 'Log settings',
    'Log-Anzeigelimit'
        => 'Log display limit',
    'Maximale Anzahl Logs auf der Log-Seite (Standard: 200, max. 2000).'
        => 'Maximum number of entries on the log page (default 200, max 2000).',
    'Protokoll aufbewahren'
        => 'Keep the log for',
    // ── Datensicherung (settings.php, Reiter System) ─────────────────
    'Datensicherung'
        => 'Backups',
    'Datenauskunft'
        => 'Data export',
    // ── Mailvorlagen ─────────────────────────────────────────────────
    // Betreff, Text und Schaltflaeche. Die Schluessel tragen echte
    // Umbrueche, weil t() sie zur Laufzeit genauso bekommt.
    "Projektfortschritt: {{meilenstein}} | {{firma}}"
        => "Progress: {{meilenstein}} | {{firma}}",
    "Hallo {{kunde}},\n\nim Projekt „{{projekt}}“ ist ein weiterer Schritt geschafft:\n{{meilenstein}}\n\nDen aktuellen Stand können Sie jederzeit im Portal einsehen."
        => "Hello {{kunde}},\n\nanother step is done in the „{{projekt}}“ project:\n{{meilenstein}}\n\nYou can look at the current state in the portal at any time.",
    "Zum Projektportal"
        => "Go to the project portal",
    "Ihr Zugang zum Projekt-Portal | {{firma}}"
        => "Your access to the project portal | {{firma}}",
    "Hallo {{kunde}},\n\n{{nachricht}}"
        => "Hello {{kunde}},\n\n{{nachricht}}",
    "Portal öffnen"
        => "Open the portal",
    "{{firma}}: Neue Antwort auf Ihre Support-Anfrage"
        => "{{firma}}: a reply to your support request",
    "Hallo {{kunde}},\n\nzu Ihrer Anfrage „{{betreff}}“ gibt es eine Antwort:\n\n{{antwort}}"
        => "Hello {{kunde}},\n\nthere is a reply to your request „{{betreff}}“:\n\n{{antwort}}",
    "Anfrage im Portal ansehen"
        => "View the request in the portal",
    "Einladung: {{titel}} am {{datum}}"
        => "Invitation: {{titel}} on {{datum}}",
    "Hallo {{kunde}},\n\nSie sind zu folgendem Termin eingeladen:\n\n{{titel}}\n{{datum}}\n{{ort}}\n\n{{beschreibung}}"
        => "Hello {{kunde}},\n\nyou are invited to the following appointment:\n\n{{titel}}\n{{datum}}\n{{ort}}\n\n{{beschreibung}}",
    "Termin im Kalender speichern"
        => "Save to your calendar",
    "Passwort zurücksetzen | {{firma}}"
        => "Reset your password | {{firma}}",
    "Sie haben angefordert, das Passwort für Ihr Admin-Panel zurückzusetzen.\n\nDer Link gilt {{minuten}} Minuten und lässt sich nur einmal verwenden:\n{{link}}\n\nHaben Sie das nicht angefordert, können Sie diese Nachricht ignorieren. Ihr bisheriges Passwort bleibt gültig, solange der Link nicht benutzt wird."
        => "You asked to reset the password for your admin panel.\n\nThe link is valid for {{minuten}} minutes and works once:\n{{link}}\n\nIf this was not you, ignore this message. Your current password stays valid as long as the link goes unused.",
    "Neues Passwort festlegen"
        => "Set a new password",
    "Angebot {{nummer}} für {{kunde}}"
        => "Quote {{nummer}} for {{kunde}}",
    "Sehr geehrte Damen und Herren,\n\nanbei erhalten Sie unser Angebot {{nummer}} über {{betrag}} €.\n\n{{anmerkungen}}\n\nBei Fragen stehe ich Ihnen gerne zur Verfügung.\n\nMit freundlichen Grüßen\n{{firma}}"
        => "Dear Sir or Madam,\n\nplease find attached our quote {{nummer}} for {{betrag}} €.\n\n{{anmerkungen}}\n\nI am happy to answer any questions.\n\nKind regards\n{{firma}}",
    "Rechnung {{nummer}}"
        => "Invoice {{nummer}}",
    "Sehr geehrte Damen und Herren,\n\nanbei erhalten Sie unsere Rechnung {{nummer}} über {{betrag}} €, zahlbar bis {{faellig}}.\n\nMit freundlichen Grüßen\n{{firma}}"
        => "Dear Sir or Madam,\n\nplease find attached our invoice {{nummer}} for {{betrag}} €, payable by {{faellig}}.\n\nKind regards\n{{firma}}",
    "Zahlungserinnerung zu Rechnung {{nummer}}"
        => "Payment reminder for invoice {{nummer}}",
    "Sehr geehrte Damen und Herren,\n\nunsere Rechnung {{nummer}} über {{betrag}} € war am {{faellig}} fällig und ist bislang nicht ausgeglichen.\n\nSollten Sie die Zahlung bereits veranlasst haben, betrachten Sie diese Nachricht bitte als gegenstandslos.\n\nMit freundlichen Grüßen\n{{firma}}"
        => "Dear Sir or Madam,\n\nour invoice {{nummer}} for {{betrag}} € fell due on {{faellig}} and is still outstanding.\n\nIf you have already sent the payment, please disregard this message.\n\nKind regards\n{{firma}}",

    'wie das Panel'
        => 'same as the panel',
    'Nichts Offenes aus dem Portal.'
        => 'Nothing open from the portal.',
    // ── Zahlungsabgleich (finances.php) ──────────────────────────────
    'Kontoauszug'
        => 'Bank statement',
    'Kontoauszug abgleichen'
        => 'Match a bank statement',
    'Zahlungseingänge abgleichen'
        => 'Matching incoming payments',
    'Laden Sie den Kontoauszug als CAMT.053 (XML) oder als CSV-Export Ihrer Bank hoch. Das Panel schlägt vor, welcher Eingang zu welcher offenen Rechnung gehört — gebucht wird erst, was Sie danach ankreuzen.'
        => 'Upload the statement as CAMT.053 (XML) or as your bank\'s CSV export. The panel proposes which payment belongs to which open invoice - nothing is booked until you tick it.',
    'Die Datei wird nur gelesen und nicht gespeichert.'
        => 'The file is only read, never stored.',
    'Einlesen'
        => 'Read it',
    'Es wurde keine Datei übertragen.'
        => 'No file was uploaded.',
    'Die Datei ist größer als 8 MB. Kontoauszüge sind das nie.'
        => 'The file is larger than 8 MB. Bank statements never are.',
    '%1$d Zahlungseingänge aus der Datei (%2$s), %3$d offene Rechnungen.'
        => '%1$d incoming payments in the file (%2$s), %3$d open invoices.',
    'Gebucht wird nur, was Sie ankreuzen.'
        => 'Only what you tick gets booked.',
    'Zahlungseingang'
        => 'Payment',
    'Vorschlag'
        => 'Proposal',
    'Ohne Namen'
        => 'No name given',
    'In der Datei stand kein Zahlungseingang.'
        => 'The file held no incoming payment.',
    'Angekreuzte als bezahlt buchen'
        => 'Book the ticked ones as paid',
    '%d Rechnung(en) als bezahlt gebucht.'
        => '%d invoice(s) booked as paid.',
    'Es wurde nichts gebucht — die ausgewählten Rechnungen waren bereits bezahlt.'
        => 'Nothing was booked - the selected invoices were already paid.',
    // ── Beschriftungen, die als roher Text in einer Zeichenkette
    //    standen und deshalb nie uebersetzt wurden ────────────────
    'Board durchsuchen...'
        => 'Search the board...',
    'Listenansicht'
        => 'List view',
    'Boardansicht'
        => 'Board view',
    'Neu anlegen'
        => 'Add new',
    'Ausgabe'
        => 'Expense',
    'Einnahme'
        => 'Income',
    'Neues Ticket'
        => 'New ticket',
    'Daten werden automatisch aktualisiert'
        => 'Data refreshes on its own',
    'Als .txt exportieren'
        => 'Export as .txt',
    '7 Tage'
        => '7 days',
    '30 Tage'
        => '30 days',
    'Gesamter Zeitraum'
        => 'All time',
    'Jeder Beteiligte sieht das Projekt in seinem eigenen Portal — dafür braucht er unter %s einen Portal-Zugang. Der Kunde oben ist immer dabei.'
        => 'Everyone involved sees the project in their own portal - for that they need portal access under %s. The client above is always included.',
    'Jeder Beteiligte sieht das Projekt in seinem eigenen Portal — mit eigenem Zugangslink und eigener PIN. So lässt sich einzeln entziehen, und jede Handlung im Portal trägt einen Namen.'
        => 'Everyone involved sees the project in their own portal, with their own link and their own PIN. Access can be withdrawn one at a time that way, and every action in the portal carries a name.',
    'Gelöschtes bleibt %d Tage wiederherstellbar und wird danach vom nächtlichen Lauf endgültig entfernt.'
        => 'Deleted items stay recoverable for %d days and are then removed for good by the nightly run.',
    'Für %d Kunde(n) freigegeben'
        => 'Shared with %d client(s)',
    // ── Beschriftungen der Mailvorlagen ──────────────────────────────
    // Nur die Beschriftungen. Der Text der Vorlagen bleibt deutsch:
    // das ist der Inhalt, der beim Kunden ankommt, und den bearbeitet
    // der Betreiber selbst. Ihn hier zu uebersetzen hiesse, zu
    // aendern, was verschickt wird.
    'Admin'
        => 'Admin',
    'Ohne Portal-Zugang sieht die Person nichts — den Zugang vergeben Sie unter %s.'
        => 'Without portal access the person sees nothing - you grant it under %s.',
    'Meilenstein abgeschlossen'
        => 'Milestone completed',
    'Geht an den Projektkontakt, sobald ein Meilenstein abgehakt wird.'
        => 'Goes to the project contact as soon as a milestone is ticked off.',
    'Portal-Zugang'
        => 'Portal access',
    'Die Einladung mit Zugangslink, versendet aus den Kontakten.'
        => 'The invitation with access link, sent from the contacts page.',
    'Antwort auf eine Support-Anfrage'
        => 'Reply to a support request',
    'Geht an den Kunden, wenn Sie eine Anfrage öffentlich beantworten.'
        => 'Goes to the client when you answer a request publicly.',
    'Termineinladung'
        => 'Appointment invitation',
    'Die Einladung aus dem Kalender, mit Kalenderdatei im Anhang.'
        => 'The invitation from the calendar, with the calendar file attached.',
    'Geht an Sie selbst, wenn Sie im Anmeldebild "Passwort vergessen" benutzen.'
        => 'Goes to you, when you use "forgot password" on the sign-in screen.',
    'Angebot versenden (Vorbelegung)'
        => 'Sending a quote (prefill)',
    'Rechnung versenden (Vorbelegung)'
        => 'Sending an invoice (prefill)',
    'Zahlungserinnerung (Vorbelegung)'
        => 'Payment reminder (prefill)',
    'Füllt Betreff und Text im Versandfenster vor. Reiner Text, kein Rahmen.'
        => 'Prefills subject and body in the send dialog. Plain text, no frame.',
    // Datumsangaben an der Projektkarte
    'Start: Heute'
        => 'Starts today',
    'Start: Gestern'
        => 'Started yesterday',
    'Start: Morgen'
        => 'Starts tomorrow',
    'Start: vor %d T.'
        => 'Started %dd ago',
    'Start: in %d T.'
        => 'Starts in %dd',
    'Start: unbekannt'
        => 'Start unknown',
    'Überfällig (%d T.)'
        => 'Overdue (%dd)',
    'In %d T.'
        => 'In %dd',
    'Dieser Abschnitt konnte nicht geladen werden: %s. Der Grund steht im Fehlerprotokoll des Servers.'
        => 'This section could not be loaded: %s. The reason is in the server error log.',
    // Monatsnamen
    'Januar'    => 'January',
    'Februar'   => 'February',
    'März'      => 'March',
    'April'     => 'April',
    'Mai'       => 'May',
    'Juni'      => 'June',
    'Juli'      => 'July',
    'August'    => 'August',
    'September' => 'September',
    'Oktober'   => 'October',
    'November'  => 'November',
    'Dezember'  => 'December',
    '(täglich)'
        => '(daily)',
    '(monatlich)'
        => '(monthly)',
    'Gesamtübersicht (jährlich)'
        => 'All time (yearly)',
    // Das Span blendet den Zusatz auf schmalen Geraeten aus. Im
    // Deutschen steht es hinten, im Englischen vorn - deshalb ist der
    // ganze Knopf eine Zeichenkette und nicht zwei.
    'Rechnung <span class="btn-label-xs">erstellen</span>'
        => '<span class="btn-label-xs">New </span>invoice',
    'Für alles, was sich keinem einzelnen Schritt zuordnen lässt. Alle Beteiligten sehen den Verlauf.'
        => 'For anything that belongs to no single step. Everyone involved sees the thread.',
    'Mit der Banking-App scannen — Empfänger, Betrag und Verwendungszweck sind dann bereits ausgefüllt.'
        => 'Scan it with your banking app - payee, amount and reference are filled in already.',
    'Erscheint im Kundenportal bei offenen Rechnungen, zusammen mit einem Überweisungs-Code zum Scannen. Leer lassen blendet den Bereich aus. Die Daten verlassen den eigenen Server nicht — der Code wird im Browser des Kunden erzeugt.'
        => 'Shown in the client portal on open invoices, together with a scannable transfer code. Leave it empty and the section disappears. The data never leaves your own server - the code is generated in the client\'s browser.',
    'Eine Leerzeile trennt Absätze. Enthält eine Zeile nur einen Platzhalter, der leer bleibt, entfällt sie ganz.'
        => 'A blank line separates paragraphs. A line holding nothing but a placeholder that stays empty is dropped entirely.',
    'Die Vorschau zeigt die Mail so, wie sie beim Empfänger ankommt — immer hell, unabhängig vom Design des Panels.'
        => 'The preview shows the mail as it arrives - always light, regardless of the panel theme.',
    // Farbnamen der Termine
    'Blau'   => 'Blue',
    'Grün'   => 'Green',
    'Orange' => 'Orange',
    'Rot'    => 'Red',
    'Lila'   => 'Purple',
    'Türkis' => 'Teal',
    'Pink'   => 'Pink',
    'Dunkel' => 'Dark',
    // ── Rechtematrix (settings.php, Reiter Benutzer) ─────────────────
    'Wer welche Seite sieht'
        => 'Who sees which page',
    'Die Vorgabe steht im Code und gilt, solange hier nichts geändert wird. Eine Seite ohne Haken bleibt der Verwaltung vorbehalten.'
        => 'The default lives in the code and applies until something is changed here. A page with no ticks stays with administration.',
    'Seite'
        => 'Page',
    'Nicht änderbar: wer die Einstellungen öffnen darf, könnte sich hier jedes weitere Recht selbst geben.'
        => 'Not changeable: whoever can open the settings could grant themselves every other right here.',
    'Die Verwaltung sieht immer alles.'
        => 'Administration always sees everything.',
    'Entspricht die Auswahl wieder der Vorgabe, wird die Einstellung entfernt — spätere Änderungen an der Vorgabe wirken dann wieder mit.'
        => 'Match the default again and the setting is removed, so later changes to the default take effect once more.',
    'Alle gespeicherten Daten dieser Person als JSON-Datei'
        => 'Everything stored about this person, as a JSON file',
    'Der nächtliche Lauf schreibt einen vollständigen Abzug der Datenbank und hebt die letzten Stände auf. Ohne eingerichteten Cron passiert nichts — siehe Cron-Einrichtung in der README.'
        => 'The nightly run writes a full dump of the database and keeps the most recent ones. Nothing happens without a configured cron entry - see the cron section in the README.',
    'Nicht enthalten sind die Dateien unter uploads/'
        => 'The files under uploads/ are not included',
    '(Rechnungs-PDFs, Belege, Portaldateien). Dafür ist die Dateisicherung Ihres Hosters zuständig.'
        => '(invoice PDFs, receipts, portal files). Your host\'s file backup covers those.',
    'Zuletzt gesichert:'
        => 'Last backup:',
    'Es wurde noch nie gesichert. Der Eintrag erscheint hier nach dem ersten nächtlichen Lauf.'
        => 'Nothing has been backed up yet. The entry appears here after the first nightly run.',
    'Verzeichnis'
        => 'Directory',
    'Leer lassen, dann sucht sich das Panel selbst einen Platz — bevorzugt außerhalb des Webverzeichnisses.'
        => 'Leave empty and the panel picks a place itself, preferring one outside the web root.',
    'Stände aufheben'
        => 'Keep versions',
    'Ältere werden nach dem Schreiben entfernt.'
        => 'Older ones are removed after writing.',
    'Datei'
        => 'File',
    'Erzeugt'
        => 'Created',
    'Größe'
        => 'Size',
    'Kein beschreibbares Verzeichnis gefunden. Bitte oben einen Pfad angeben.'
        => 'No writable directory found. Enter a path above.',
    'Noch keine Stände in %s.'
        => 'No backups in %s yet.',
    'Die Stände liegen im Webverzeichnis und sind durch eine .htaccess gesperrt. Auf einem Server ohne Apache greift diese Sperre nicht — dort besser ein Verzeichnis außerhalb angeben.'
        => 'The backups sit inside the web root, blocked by an .htaccess. That block does nothing on a server without Apache - give a directory outside the root there.',
    'Tage, nach denen der nächtliche Lauf ältere Einträge entfernt (Standard: 365, mindestens 7). Das Mailprotokoll behält unabhängig davon ein Jahr.'
        => 'Days after which the nightly run removes older entries (default 365, minimum 7). The mail log keeps a year regardless.',
    'Systeminfo'
        => 'System information',
    'PHP Version'
        => 'PHP version',
    'MySQL Version'
        => 'MySQL version',
    'Server'
        => 'Server',
    'Zeitzone'
        => 'Time zone',
    // ── Portal und JavaScript-Meldungen ──────────────────────────────
    'Ganztägig'
        => 'All day',
    'ICS-Einladungslink kopieren'
        => 'Copy ICS invitation link',
    'ICS-Link kopieren:'
        => 'Copy ICS link:',
    'Einladung per E-Mail senden'
        => 'Send invitation by e-mail',
    'Einladung per E-Mail an diesen Kontakt senden?'
        => 'Send an invitation to this contact by e-mail?',
    'Einladungen an alle Kontakte dieses Termins senden?'
        => 'Send invitations to every contact for this appointment?',
    'Nicht gesetzt'
        => 'Not set',
    'Keine Beschreibung vorhanden.'
        => 'No description.',
    'Sicher?'
        => 'Are you sure?',
    'Sicher? Klick noch mal!'
        => 'Are you sure? Click again.',
    'Leistungsbeschreibung...'
        => 'Description of work…',
    'Beschreibung...'
        => 'Description…',
    'Gesamt: '
        => 'Total: ',
    'Service: '
        => 'Service: ',
    'Fehler: '
        => 'Error: ',
    'Netzwerkfehler: '
        => 'Network error: ',
    'Unbekannter Fehler'
        => 'Unknown error',
    'Serverfehler – bitte Logs prüfen.'
        => 'Server error — please check the logs.',
    'Keine Angabe'
        => 'Not specified',
    'Keine Nachricht hinterlassen.'
        => 'No message left.',
    'Keine E-Mail hinterlegt'
        => 'No e-mail on file',
    'Kein Feedback.'
        => 'No feedback.',
    'Keine Dokumente'
        => 'No documents',
    'Bitte Antworttext eingeben.'
        => 'Please enter a reply.',
    'Bitte E-Mail-Adresse angeben.'
        => 'Please enter an e-mail address.',
    'Wird gesendet…'
        => 'Sending…',
    'Wird gespeichert…'
        => 'Saving…',
    '✓ Gesendet & gespeichert'
        => '✓ Sent and saved',
    '✓ Im Portal gespeichert'
        => '✓ Saved in the portal',
    'Im Browser ansehen'
        => 'View in the browser',
    'Upload erfolgreich!'
        => 'Upload complete.',
    'Fehler beim Upload!'
        => 'Upload failed.',
    'Es gab einen Fehler beim Upload!'
        => 'The upload failed.',
    'Gespeichert, aber einige Dateien wurden abgelehnt:'
        => 'Saved, but some files were rejected:',
    'Bitte speichern Sie das Projekt zuerst, bevor Sie Dateien hochladen!'
        => 'Please save the project before uploading files.',
    ' Tage alt'
        => ' days old',
    '--- Ursprüngliche Anfrage ---'
        => '--- Original enquiry ---',
    'Dieser Dateityp ist gesperrt.'
        => 'This file type is blocked.',
    'Für dieses Projekt haben Sie keine Berechtigung.'
        => 'You do not have permission for this project.',
    '&ndash; Zugangscode'
        => '&ndash; access code',
    'Alle Daten sind erfunden, Änderungen werden nicht gespeichert.'
        => 'Every record is invented, and nothing you change is saved.',
    'Willkommen zurück'
        => 'Welcome back',
    'Portal einrichten'
        => 'Set up your portal',
    'Legen Sie einmalig einen persönlichen Zugangscode für Ihr Portal fest.'
        => 'Choose a personal access code for your portal. You only do this once.',
    'Zugang vorübergehend gesperrt'
        => 'Access temporarily locked',
    'Bitte kontaktieren Sie'
        => 'Please contact',
    'zum Zurücksetzen.'
        => 'to have it reset.',
    'Zugangscode'
        => 'Access code',
    'Zugangscode wählen'
        => 'Choose an access code',
    '(mind. 4 Zeichen)'
        => '(at least 4 characters)',
    'Neuer Zugangscode'
        => 'New access code',
    'Zugangscode bestätigen'
        => 'Confirm access code',
    'Wiederholen'
        => 'Repeat',
    'Zugangscode festlegen'
        => 'Set access code',
    'Bereitgestellt von'
        => 'Provided by',
    '✓ Übereinstimmend'
        => '✓ Match',
    '✗ Stimmt nicht überein'
        => '✗ Does not match',
    'PARTNER'
        => 'PARTNER',
    'Aktive Projekte'
        => 'Active projects',
    'Projekte gesamt'
        => 'Projects in total',
    'Offene Rechnungen'
        => 'Open invoices',
    'Mein Profil'
        => 'My profile',
    'Projekt suchen...'
        => 'Search projects…',
    'Zum hellen Design wechseln'
        => 'Switch to the light theme',
    'Zum dunklen Design wechseln'
        => 'Switch to the dark theme',
    'Schließen Sie erledigte Schritte mit "Absegnen" ab, damit wir mit dem nächsten beginnen können.'
        => 'Mark finished steps as approved so we can start the next one.',
    'Warten auf Ihre Freigabe'
        => 'Waiting for your approval',
    'Absegnen'
        => 'Approve',
    'Ihre Anmerkung zu diesem Schritt...'
        => 'Your note on this step…',
    'Noch keine Meilensteine für dieses Projekt.'
        => 'No milestones for this project yet.',
    'Ansehen'
        => 'View',
    'Dateien hochladen'
        => 'Upload files',
    'Beitrag'
        => 'message',
    'Etwas mitteilen oder nachfragen …'
        => 'Share something or ask a question …',
    'Zuletzt geschrieben von'
        => 'Last written by',
    'Allgemeines Feedback'
        => 'General feedback',
    'Haben Sie Fragen oder Korrekturwünsche zum aktuellen Stand?'
        => 'Any questions or corrections on where things stand?',
    'Ihre Anmerkungen...'
        => 'Your remarks…',
    'Feedback speichern'
        => 'Save feedback',
    'Aktuell liegt kein Angebot vor.'
        => 'There is no quote at the moment.',
    'Angebot als PDF'
        => 'Quote as PDF',
    'Angebot annehmen'
        => 'Accept quote',
    'Rückfrage stellen'
        => 'Ask a question',
    'Die Frist ist abgelaufen — melden Sie sich gern, wir machen Ihnen ein neues Angebot.'
        => 'This quote has expired — get in touch and we will send you a new one.',
    'Angenommen — vielen Dank!'
        => 'Accepted — thank you.',
    'Ihre Rückfrage'
        => 'Your question',
    'Was möchten Sie wissen oder anders haben?'
        => 'What would you like to know or have changed?',
    'Rückfrage senden'
        => 'Send question',
    'Eine Rückfrage ändert am Angebot nichts — sie erreicht uns als Nachricht.'
        => 'Asking a question changes nothing about the quote — it simply reaches us as a message.',
    'Noch keine Rechnungen vorhanden.'
        => 'No invoices yet.',
    'Zahlung'
        => 'Payment',
    'Empfänger'
        => 'Payee',
    'Verwendungszweck'
        => 'Reference',
    'PDF auf Anfrage'
        => 'PDF on request',
    'Worum geht es?'
        => 'What is it about?',
    'Beschreiben Sie Ihr Anliegen...'
        => 'Describe your request…',
    'Noch keine Anfragen gestellt.'
        => 'No requests yet.',
    'Antwort oder Rückfrage hinzufügen…'
        => 'Add a reply or a question…',
    'Absenden'
        => 'Send',
    'Priorität:'
        => 'Priority:',
    'Wissensdatenbank'
        => 'Knowledge base',
    'Ihre bei uns hinterlegten Stammdaten — werden u.a. für die Rechnungsstellung verwendet.'
        => 'The details we hold for you — used for invoicing, among other things.',
    'Kontaktdaten'
        => 'Contact details',
    'Vor- & Nachname *'
        => 'First and last name *',
    'Firmenname'
        => 'Company name',
    'E-Mail *'
        => 'E-mail *',
    'Rechnungsadresse'
        => 'Billing address',
    'Straße & Hausnummer'
        => 'Street and number',
    'Daten speichern'
        => 'Save details',
    // ── Von JavaScript erzeugtes HTML ────────────────────────────────
    'Noch keine Meilensteine angelegt.'
        => 'No milestones yet.',
    'Keine Einträge für diesen Tag.'
        => 'Nothing on this day.',
    'Keine Dokumente.'
        => 'No documents.',
    'Noch keine Notizen.'
        => 'No notes yet.',
    'Alle einladen'
        => 'Invite everyone',
    'und'
        => 'and',
    'Hier stellen Sie ein, was unter jeder Nachricht steht.'
        => 'Here you set what appears below every message.',
    'angepasst'
        => 'edited',
    // ── Portal, Protokoll, Papierkorb ────────────────────────────────
    'Ungültiger Zugriff. Bitte nutzen Sie den Link aus Ihrer E-Mail.'
        => 'Invalid access. Please use the link from your e-mail.',
    'Zugang abgelaufen oder ungültig.'
        => 'Access expired or invalid.',
    // ── Stundensätze und Zeitabrechnung ─────────────────────────────
    'Stundensatz'
        => 'Hourly rate',
    'Stundensatz (Voreinstellung)'
        => 'Hourly rate (default)',
    'leer = Voreinstellung'
        => 'empty = default',
    'Gilt, wenn weder das Projekt noch der Kunde einen eigenen Satz hat.'
        => 'Applies when neither the project nor the client has its own rate.',
    'Std'
        => 'hrs',
    'Kein Zugriff.'
        => 'No access.',
    'Datei nicht gefunden.'
        => 'File not found.',
    'Zugang'
        => 'Access',
    'Hallo %s, geben Sie Ihren Zugangscode ein.'
        => 'Hello %s, please enter your access code.',
    'Der Zugangscode muss mindestens 4 Zeichen haben.'
        => 'The access code must be at least 4 characters long.',
    'Die Zugangscodes stimmen nicht überein.'
        => 'The access codes do not match.',
    'Falscher Zugangscode.'
        => 'Wrong access code.',
    'Falscher Zugangscode. Noch %d Versuch(e).'
        => 'Wrong access code. %d attempt(s) left.',
    'Zu viele Fehlversuche. Bitte noch %d Minute(n) warten.'
        => 'Too many failed attempts. Please wait %d more minute(s).',
    'Zu viele Fehlversuche. Zugang für 30 Minuten gesperrt.'
        => 'Too many failed attempts. Access locked for 30 minutes.',
    'Meilenstein erfolgreich abgesegnet!'
        => 'Milestone approved.',
    'Ihr Feedback wurde gespeichert!'
        => 'Your feedback has been saved.',
    'Datei erfolgreich entfernt!'
        => 'File removed.',
    'Datei(en) erfolgreich hochgeladen!'
        => 'File(s) uploaded.',
    'Ihre Anfrage wurde gesendet!'
        => 'Your request has been sent.',
    'Ihre Antwort wurde gesendet!'
        => 'Your reply has been sent.',
    'Ticket als erledigt markiert.'
        => 'Ticket marked as done.',
    'Ticket wurde aus Ihrer Übersicht entfernt.'
        => 'Ticket removed from your overview.',
    'Ihre Daten wurden aktualisiert!'
        => 'Your details have been updated.',
    'Vielen Dank! Wir haben Ihre Zusage erhalten.'
        => 'Thank you. We have received your acceptance.',
    'Ihre Rückfrage ist bei uns eingegangen.'
        => 'Your question has reached us.',
    'Ihr Beitrag ist gespeichert.'
        => 'Your message has been saved.',
    'Guten Tag'
        => 'Hello',
    'Ihr persönliches Partner-Portal'
        => 'Your personal partner portal',
    'Ihr persönliches Projektportal'
        => 'Your personal project portal',
    'Offene Anfragen'
        => 'Open requests',
    'Aktuell sind keine Projekte hinterlegt.'
        => 'There are no projects at the moment.',
    'Aktuell sind keine gemeinsamen Projekte hinterlegt.'
        => 'There are no shared projects at the moment.',
    'Roadmap & Meilensteine'
        => 'Roadmap and milestones',
    'Wir sind dran'
        => 'With us',
    'Sie sind dran'
        => 'With you',
    'Abgeschlossen am'
        => 'Completed on',
    'Freigegeben am'
        => 'Approved on',
    'Kommentar hinterlassen'
        => 'Leave a comment',
    'Dokumente & Dateien'
        => 'Documents and files',
    'Dateien & Assets'
        => 'Files and assets',
    'Von uns hochgeladen'
        => 'Uploaded by us',
    'Von Ihrer Seite hochgeladen'
        => 'Uploaded by your side',
    'Von uns'
        => 'From us',
    'Von Ihnen'
        => 'From you',
    'Angebote zur gemeinsamen Zusammenarbeit.'
        => 'Quotes for our joint work.',
    'Hier können Sie ein Angebot direkt annehmen oder eine Rückfrage stellen.'
        => 'You can accept a quote here, or ask a question about it.',
    'Frist abgelaufen am'
        => 'Expired on',
    'Alle Rechnungen auf einen Blick — als PDF herunterladbar.'
        => 'All invoices at a glance — downloadable as PDF.',
    'Gemeinsame Abrechnungen auf einen Blick — als PDF herunterladbar.'
        => 'Shared invoices at a glance — downloadable as PDF.',
    'Neue Anfrage'
        => 'New request',
    'Neue Mitteilung'
        => 'New message',
    'Probleme mit der Website oder Änderungswünsche? Ich melde mich schnellstmöglich.'
        => 'Problems with the website, or changes you would like? I will get back to you as soon as I can.',
    'Fragen zur Zusammenarbeit oder sonstige Anliegen? Ich melde mich schnellstmöglich.'
        => 'Questions about our work together, or anything else? I will get back to you as soon as I can.',
    'Ticket absenden'
        => 'Send request',
    'Meine Anfragen'
        => 'My requests',
    'Bisherige Mitteilungen'
        => 'Previous messages',
    'Kein Kunde'
        => 'No client',
    'Vorbelegung, reiner Text'
        => 'Default, plain text',
    'HTML mit Rahmen'
        => 'HTML with frame',
    ' gefilterte Einträge (max. '
        => ' filtered entries (max. ',
    'Anzeige der letzten '
        => 'Showing the last ',
    ' Einträge.'
        => ' entries.',
    'Eintrag wiederhergestellt.'
        => 'Entry restored.',
    'Eintrag endgültig gelöscht.'
        => 'Entry permanently deleted.',
    '(ohne Titel)'
        => '(untitled)',
    'Sprache, Farben und Thema gelten nur für Ihren Besuch. Andere Besucher sehen weiterhin die Vorgaben, und beim nächsten Aufruf beginnt alles von vorn.'
        => 'Language, colours and theme apply to your visit only. Other visitors still see the defaults, and everything starts over on your next visit.',
    // ── Reiter, Zwischentexte, Bruchstuecke ──────────────────────────
    'weitere'
        => 'more',
    'Einnahmen vs. Ausgaben —'
        => 'Income vs. expenses —',
    'Kundenportal'
        => 'Client portal',
    'Zusammenarbeit'
        => 'Collaboration',
    'Abrechnungen'
        => 'Statements',
    'Rechnungen'
        => 'Invoices',
    'Anfragen'
        => 'Requests',
    'Support'
        => 'Support',
    'Ressourcen'
        => 'Resources',
    'Wissen'
        => 'Knowledge',
    '%d von %d Schritten abgeschlossen'
        => '%d of %d steps completed',
    'Unbekannt'
        => 'Unknown',
    'Hauptansprechpartner'
        => 'Main contact',
    'Beteiligt'
        => 'Involved',
    'Austausch zum Projekt'
        => 'Project discussion',
    'wartet auf Ihre Antwort'
        => 'awaiting your reply',
    'Angebot'
        => 'Quote',
    'Rechnungsarchiv'
        => 'Invoice archive',
    'offen / überfällig'
        => 'open / overdue',
    'fällig'
        => 'due',
    'Artikel, die'
        => 'Articles that',
    'für Sie freigegeben hat.'
        => 'has shared with you.',
    'Deutschland'
        => 'Germany',
    'Filter'
        => 'Filter',
    'Austausch'
        => 'Discussion',
    'Zeiterfassung'
        => 'Time tracking',
    'Uploads ('
        => 'Uploads (',
    'd alt'
        => 'd old',
    'Eintrag/Einträge im Papierkorb'
        => 'entry/entries in the trash',
    'Soeben aufgeräumt:'
        => 'Just cleaned up:',
    ' Tage'
        => ' days',
    // Verschiebbare Widgets auf der Startseite
    "Widgets"
        => "Widgets",
    "Widgets ein- und ausblenden"
        => "Show and hide widgets",
    "Auf der Startseite zeigen"
        => "Show on the dashboard",
    "Standard wiederherstellen"
        => "Restore default",
    "Widget ausblenden"
        => "Hide widget",
    "Projekte (Kennzahl)"
        => "Projects (metric)",
    "Kontakte (Kennzahl)"
        => "Contacts (metric)",
    // Beteiligten-Auswahl der Projekte
    "Partner"
        => "Partner",
    "kein Portal-Zugang"
        => "no portal access",
    "Person suchen …"
        => "Search for a person …",
    "Niemand gefunden."
        => "Nobody found.",
    // ── Wiederkehrende Eintraege ─────────────────────────────────────
    // Die drei Intervall-Bezeichnungen stehen als Wert in
    // wiederholung_intervalle() (includes/recurring.php) und werden mit
    // te($iv['label']) uebersetzt. check_i18n.php sieht dort kein
    // Literal und kann sie deshalb weder anmahnen noch als verwaist
    // melden - sie muessen hier von Hand gepflegt werden.
    "Wiederholung"
        => "Repeat",
    "Keine – einmaliger Eintrag"
        => "None – one-off entry",
    "Monatlich"
        => "Monthly",
    "Vierteljährlich"
        => "Quarterly",
    "Jährlich"
        => "Yearly",
    "Legt den nächsten Eintrag beim Cron-Lauf automatisch an."
        => "Creates the next entry automatically on the cron run.",
    "Nächster Termin"
        => "Next date",
    "nächster Termin"
        => "next date",
    "Leer lassen: ein Intervall nach dem Datum oben."
        => "Leave empty: one interval after the date above.",
    "Als Fixkosten markiert"
        => "Marked as a fixed cost",

    // ── Zahlungserinnerungen ─────────────────────────────────────────
    "Zahlungserinnerung"
        => "Payment reminder",
    "Zahlungserinnerungen"
        => "Payment reminders",
    "Zahlungserinnerung senden"
        => "Send a payment reminder",
    "Zahlungserinnerung gesendet."
        => "Payment reminder sent.",
    "Bisher verschickt:"
        => "Sent so far:",
    "Für diese Rechnung wurde noch nicht erinnert."
        => "No reminder has been sent for this invoice yet.",
    "Zuletzt erinnert am %s"
        => "Last reminded on %s",
    "Das Rechnungs-PDF wird angehängt, sofern eines vorliegt."
        => "The invoice PDF is attached if one exists.",
    "Mahnstufen (Tage nach Fälligkeit)"
        => "Reminder stages (days after the due date)",
    "z. B. 7, 21"
        => "e.g. 7, 21",
    "Leer lassen, um keine Erinnerungen automatisch zu versenden. Der Knopf in der Rechnungsliste funktioniert unabhängig davon."
        => "Leave empty to send no reminders automatically. The button in the invoice list works regardless.",
    "Automatische Erinnerungen werden nur verschickt, wenn cron.php regelmäßig läuft. Ohne eingerichteten Cron-Lauf passiert hier nichts."
        => "Automatic reminders only go out if cron.php runs regularly. Without a scheduled cron run, nothing happens here.",
    // ── Auswertungen (reports.php) ───────────────────────────────────
    "Auswertungen"
        => "Reports",
    "Auswertung"
        => "Report",
    "Stundenzettel"
        => "Timesheet",
    "Offene Posten nach Alter"
        => "Outstanding invoices by age",
    "Keine offenen Rechnungen."
        => "No outstanding invoices.",
    "%d Rechnung(en)"
        => "%d invoice(s)",
    "%d Tage"
        => "%d days",
    "Nummer"
        => "Number",
    "Fällig"
        => "Due",
    "Erinnert"
        => "Reminded",
    "Umsatz je Kunde"
        => "Revenue by client",
    "Für dieses Jahr gibt es keine Einnahmen."
        => "There is no income for this year.",
    "Bezahlt: %s € · Offen: %s €"
        => "Paid: %s € · Outstanding: %s €",
    "Anteil"
        => "Share",
    "Geleistet, noch nicht berechnet"
        => "Worked, not yet billed",
    "Jede erfasste Stunde ist abgerechnet."
        => "Every tracked hour has been billed.",
    "%s Stunden aus %d Projekt(en). Bewertet mit dem heute geltenden Satz (Projekt vor Kunde vor Voreinstellung)."
        => "%s hours across %d project(s), valued at the rate in force today (project before client before default).",
    "Projekt"
        => "Project",
    "Erfasst"
        => "Tracked",
    "Berechnet"
        => "Billed",
    "Satz"
        => "Rate",
    "Wert"
        => "Value",
    "In diesem Zeitraum wurde keine Zeit erfasst."
        => "No time was tracked in this period.",
    "Davon offen"
        => "Of that unbilled",
    "Einträge"
        => "Entries",
    "Nach Tag"
        => "By day",
    "Nach Projekt"
        => "By project",
    "%s offen"
        => "%s unbilled",
    "Abgerechnet"
        => "Billed",
    "Noch nicht abgerechnet"
        => "Not billed yet",
    "CSV"
        => "CSV",

    // Altersstufen der offenen Posten - ueber datenwert() nachgeschlagen,
    // weil sie an der Anzeigestelle als Variable ankommen.
    "nicht fällig"
        => "not yet due",
    "1–30 Tage"
        => "1–30 days",
    "31–60 Tage"
        => "31–60 days",
    "61–90 Tage"
        => "61–90 days",
    "über 90 Tage"
        => "over 90 days",
    // ── Belege zu Ausgaben ───────────────────────────────────────────
    "Beleg"
        => "Receipt",
    "Belege"
        => "Receipts",
    "Beleg ansehen"
        => "View receipt",
    "Hinterlegten Beleg ansehen"
        => "View the attached receipt",
    "Den hinterlegten Beleg wirklich entfernen?"
        => "Really remove the attached receipt?",
    "PDF oder Bild, höchstens 20 MB. Ein neuer Beleg ersetzt den bisherigen."
        => "PDF or image, 20 MB at most. A new receipt replaces the existing one.",
    "Ausgaben mit Belegen"
        => "Expenses with receipts",
    // ── Passwort zurücksetzen ────────────────────────────────────────
    "Passwort vergessen?"
        => "Forgot your password?",
    "Passwort zurücksetzen"
        => "Reset password",
    "Geben Sie die E-Mail-Adresse Ihres Zugangs an. Wir schicken einen Link, mit dem sich ein neues Passwort festlegen lässt."
        => "Enter the e-mail address of your account. We will send a link that lets you set a new password.",
    "Link anfordern"
        => "Request a link",
    "Zurück zur Anmeldung"
        => "Back to sign-in",
    "Falls diese Adresse hinterlegt ist, wurde eine E-Mail mit einem Link verschickt."
        => "If that address is on file, an e-mail with a link has been sent.",
    "Zu viele Anforderungen. Bitte später erneut versuchen."
        => "Too many requests. Please try again later.",
    "Legen Sie ein neues Passwort für %s fest."
        => "Set a new password for %s.",
    "Passwort speichern"
        => "Save password",
    "Das Passwort wurde geändert. Sie können sich jetzt anmelden."
        => "The password has been changed. You can sign in now.",
    "Dieser Link ist nicht mehr gültig. Fordern Sie einen neuen an."
        => "This link is no longer valid. Request a new one.",
    "Neuen Link anfordern"
        => "Request a new link",
    // ── Mailprotokoll (systemlogs.php) ───────────────────────────────
    "Ereignisse"
        => "Events",
    "Versendete E-Mails"
        => "Sent e-mails",
    "Sendungen gesamt"
        => "Messages in total",
    "Fehlgeschlagen"
        => "Failed",
    "Zugestellt"
        => "Delivered",
    "%d Einträge angezeigt"
        => "%d entries shown",
    "Noch keine Sendungen aufgezeichnet."
        => "No messages recorded yet.",
    "Vorlage"
        => "Template",
    "Bezug"
        => "Relates to",
    // ── Angebot zu Projekt ───────────────────────────────────────────
    "Zu Projekt machen"
        => "Turn into a project",
    "Zum Projekt aus diesem Angebot"
        => "Go to the project from this quote",
    "Aus Angebot %s ein Projekt anlegen? Jede Position wird ein Meilenstein."
        => "Create a project from quote %s? Every line item becomes a milestone.",
    // ── Erreichbarkeit mit Verlauf ───────────────────────────────────
    "Verfügbarkeit der letzten 24 Stunden, %d Messungen"
        => "Availability over the last 24 hours, %d checks",
    // ── Schnittstelle für Anfragen ───────────────────────────────────
    "Schlüssel erzeugen"
        => "Generate a key",
    "Der Schlüssel wurde erzeugt. Tragen Sie ihn jetzt in Ihre Website ein."
        => "The key has been generated. Enter it in your website now.",
    "Neu erzeugen"
        => "Generate a new one",
    "Entziehen"
        => "Revoke",
    "Einen neuen Schlüssel erzeugen? Der bisherige gilt danach nicht mehr."
        => "Generate a new key? The current one stops working.",
    "Den Schlüssel entziehen? Die Schnittstelle ist danach geschlossen."
        => "Revoke the key? The API will be closed afterwards.",
    "Der Schlüssel berechtigt zum Schreiben. Er gehört auf den Server Ihrer Website, niemals in ein Formular oder in JavaScript – dort wäre er öffentlich."
        => "The key grants write access. It belongs on your website's server, never in a form or in JavaScript – there it would be public.",
    // ── Zwei-Faktor-Anmeldung ────────────────────────────────────────
    "Zwei-Faktor-Anmeldung"
        => "Two-factor sign-in",
    "Zusätzlich zum Passwort ein Einmalkennwort aus einer Authenticator-App. Wer Ihr Passwort kennt, kommt damit trotzdem nicht hinein."
        => "A one-time code from an authenticator app on top of the password. Knowing your password is then not enough to get in.",
    "Einrichten"
        => "Set up",
    "Neu einrichten"
        => "Set up again",
    "Neu einrichten? Der bisherige Eintrag in Ihrer App und alle Ersatzcodes gelten danach nicht mehr."
        => "Set up again? The existing entry in your app and all backup codes stop working.",
    "Abschalten"
        => "Turn off",
    "Den zweiten Faktor abschalten? Die Anmeldung braucht danach nur noch das Passwort."
        => "Turn off the second factor? Signing in will then need only the password.",
    "Aktiv"
        => "Active",
    "%d Ersatzcode(s) noch offen"
        => "%d backup code(s) left",
    "Alle Ersatzcodes sind verbraucht. Richten Sie den zweiten Faktor neu ein, um neue zu erhalten."
        => "All backup codes are used up. Set the second factor up again to get new ones.",
    "Scannen Sie den Code mit Ihrer Authenticator-App und geben Sie danach das angezeigte Einmalkennwort ein."
        => "Scan the code with your authenticator app, then enter the one-time code it shows.",
    "Lässt sich nicht scannen? Dieses Geheimnis von Hand eintragen:"
        => "Cannot scan it? Enter this secret by hand:",
    "Bestätigen"
        => "Confirm",
    "Der Code stimmt nicht. Bitte noch einmal."
        => "That code is not right. Please try again.",
    "Der Code stimmt nicht."
        => "That code is not right.",
    "Der zweite Faktor ist aktiv."
        => "The second factor is active.",
    "Bewahren Sie diese Ersatzcodes auf – ausgedruckt oder in einem Passwortspeicher. Jeder gilt einmal und hilft, wenn Ihr Telefon nicht zur Hand ist. Sie werden nur dieses eine Mal angezeigt."
        => "Keep these backup codes – printed out or in a password manager. Each works once and helps when your phone is not at hand. They are shown this one time only.",
    "Geben Sie den sechsstelligen Code aus Ihrer Authenticator-App ein."
        => "Enter the six-digit code from your authenticator app.",
    "Code"
        => "Code",
    "Telefon nicht zur Hand? Geben Sie hier stattdessen einen Ihrer Ersatzcodes ein."
        => "Phone not at hand? Enter one of your backup codes here instead.",
    "Die Anmeldung ist abgelaufen. Bitte erneut beginnen."
        => "The sign-in has expired. Please start again.",
    // ── Elektronische Rechnung ───────────────────────────────────────
    "Als XRechnung (XML) herunterladen"
        => "Download as XRechnung (XML)",
    "Käufer-Referenz"
        => "Buyer reference",
    "Bestellnummer des Kunden, bei Behörden die Leitweg-ID. Nur für die XRechnung nötig."
        => "The client's order number, or the routing ID for public authorities. Needed only for the XRechnung.",
    "Straße und Hausnummer"
        => "Street and number",
    "Steht auf Rechnungs-PDFs und ist für die XRechnung Pflicht."
        => "Appears on invoice PDFs and is mandatory for the XRechnung.",
    "Zwei Buchstaben"
        => "Two letters",
    "USt-IdNr."
        => "VAT ID",
    "Steuernummer"
        => "Tax number",
    "Eines von beiden genügt für die XRechnung."
        => "Either one is enough for the XRechnung.",
    // ── Schnittstellen ───────────────────────────────────────────────
    "Schnittstellen"
        => "APIs",
    "Zwei Wege, auf denen etwas von außen ins Panel kommt. Je ein eigener Schlüssel: wer einen Dienst wechselt, muss den anderen nicht mitentziehen."
        => "Two ways for something to reach the panel from outside. A separate key for each: changing one service does not mean revoking the other.",
    "Anfragen von der Website"
        => "Enquiries from your website",
    "Das Kontaktformular Ihrer Website schickt Anfragen hierher, ohne Zugang zur Datenbank."
        => "Your website's contact form sends enquiries here, without database access.",
    "Eingehende E-Mails"
        => "Incoming e-mail",
    "Ein Maildienst (etwa Cloudflare Email Routing, Postmark oder Mailgun) reicht eingehende Nachrichten hierher weiter. Sie werden zu Support-Anfragen; eine Antwort mit [#Nummer] im Betreff landet am richtigen Vorgang."
        => "A mail service (Cloudflare Email Routing, Postmark or Mailgun, for instance) forwards incoming messages here. They become support tickets; a reply carrying [#number] in the subject lands on the right one.",
    "Kein Schlüssel eingerichtet – geschlossen."
        => "No key set up – closed.",
    // ── Benutzer und Rollen ──────────────────────────────────────────
    "Benutzer"
        => "Users",
    "Benutzer hinzufügen"
        => "Add a user",
    "Rolle"
        => "Role",
    "Zustand"
        => "State",
    "Zwei Faktoren"
        => "Two factors",
    "Abgeschaltet"
        => "Disabled",
    "Freischalten"
        => "Enable",
    "Anlegen"
        => "Create",
    "Was die Rollen dürfen"
        => "What the roles may do",
    "Der Benutzer wurde angelegt. Er vergibt sein Passwort selbst über „Passwort vergessen“ im Anmeldebild."
        => "The user has been created. They set their own password via \"Forgot your password?\" on the sign-in screen.",
    "Kein Passwort nötig: der neue Benutzer vergibt es selbst über „Passwort vergessen“. Ein vom Verwalter vergebenes müsste über einen Kanal übermittelt werden, der es preisgibt – und würde erfahrungsgemäß nie geändert."
        => "No password needed: the new user sets their own via \"Forgot your password?\". One handed out by an administrator would have to travel over a channel that exposes it — and in practice never gets changed.",
    "Dieser Bereich ist für Ihre Rolle gesperrt."
        => "This area is closed to your role.",
    "Ihre Rolle: %s. Wenn Sie hier arbeiten müssen, kann die Verwaltung sie ändern."
        => "Your role: %s. If you need to work here, an administrator can change it.",
    "Zur Übersicht"
        => "Back to the dashboard",

    // Die Rollennamen und ihre Erklaerungen stehen als Werte in
    // rollen() (includes/users.php) und kommen an der Anzeigestelle als
    // Variable an - check_i18n.php sieht dort kein Literal.
    "Verwaltung"
        => "Administration",
    "Mitarbeit"
        => "Staff",
    "Buchhaltung"
        => "Accounting",
    "Sieht und ändert alles, einschließlich Einstellungen und Benutzern."
        => "Sees and changes everything, including settings and users.",
    "Projekte, Aufgaben, Kontakte, Tickets, Wiki und Kalender. Keine Finanzen, keine Einstellungen."
        => "Projects, tasks, contacts, tickets, wiki and calendar. No finances, no settings.",
    "Finanzen, Angebote, Auswertungen und Kontakte. Keine Projekte, keine Einstellungen."
        => "Finances, quotes, reports and contacts. No projects, no settings.",
    // ── Schemastand in der Systeminfo ────────────────────────────────
    "Schemastand"
        => "Schema version",
    "aktuell"
        => "current",
    "erwartet: %d"
        => "expected: %d",
    "Eine Migration ist nicht durchgelaufen. Der Grund steht im Fehlerprotokoll des Servers."
        => "A migration did not complete. The reason is in the server error log.",
    "Tabellen"
        => "Tables",
    "in der Datenbank"
        => "in the database",
    // ── Portal ──
    "Willkommen"
        => "Welcome",
    "Support-Tickets"
        => "Support tickets",

    // ── Vorlagen-Editor: Sprachfassungen ──
    "Sprache der Vorlage"
        => "Template language",
    "Jede Sprache hat ihre eigene Fassung. Ein Kontakt ohne eigene Sprache bekommt die des Panels."
        => "Each language has its own version. A contact without a language of their own gets the panel's.",
    "Diese Vorlage füllt nur das Versandfenster vor. Vor dem Absenden können Sie den Text dort noch ändern."
        => "This template only prefills the send dialog. You can still edit the text there before sending.",

    // ── Beispieldaten der Mail-Vorschau (mail_preview_vars()) ──
    "Max Mustermann"
        => "John Doe",
    "Relaunch Landingpage"
        => "Landing page relaunch",
    "Entwurf Startseite"
        => "Homepage draft",
    "anbei Ihr persönlicher Zugang zum Projektportal."
        => "please find your personal access to the project portal below.",
    "Kontaktformular sendet nicht"
        => "Contact form does not send",
    "Die Ursache lag am SMTP-Zertifikat. Es ist erneuert, das Formular läuft wieder."
        => "The cause was the SMTP certificate. It has been renewed and the form works again.",
    "Abstimmung Startseite"
        => "Homepage review",
    "12.09.2026, 10:00 Uhr"
        => "12 September 2026, 10:00",
    "Online (Videokonferenz)"
        => "Online (video call)",
    "Wir gehen den Entwurf gemeinsam durch."
        => "We will go through the draft together.",
    "Die Positionen sind wie besprochen aufgeteilt."
        => "The line items are split up as discussed.",
    // ── Teilzahlungen ──
    "%s € eingegangen"
        => "%s € received",
    "noch %s € offen"
        => "%s € still outstanding",
    "%s € eingegangen · noch %s € offen"
        => "%s € received · %s € still outstanding",
    "Buchen"
        => "Record",
    "Vermerk, etwa erste Rate oder abzüglich Bankgebühr"
        => "Note, e.g. first instalment, or less bank charges",
    "Bereits gebucht"
        => "Already recorded",
    "Der Status der Rechnung ergibt sich aus diesen Zeilen: sobald ihre Summe den Rechnungsbetrag erreicht, gilt sie als bezahlt."
        => "The invoice status follows from these entries: once they add up to the invoice total, it counts as paid.",
    "Rechnungsbetrag"
        => "Invoice total",
    "eingegangen"
        => "received",
    "offen"
        => "outstanding",
    "Noch nichts gebucht."
        => "Nothing recorded yet.",
    "Diese Zahlung entfernen"
        => "Remove this payment",
    // ── Projektbudget ──
    "Budget"
        => "Budget",
    "%s € über dem Budget"
        => "%s € over budget",
    "%s € von %s €"
        => "%s € of %s €",
    "%d %% des Budgets verbraucht"
        => "%d %% of the budget used",
    "leer = keins"
        => "empty = none",
    "Der vereinbarte Preis. Verglichen wird er mit dem Wert der erfassten Zeit."
        => "The agreed price. It is measured against the value of the time tracked.",
    // ── Angebot zu Rechnung ──
    "Zur Rechnung aus diesem Angebot"
        => "Go to the invoice made from this quote",
    "Aus Angebot %s eine Rechnung erstellen?"
        => "Create an invoice from quote %s?",
    // ── Benachrichtigungen aus dem Projekt (includes/mail_templates.php) ──
    "{{firma}}: Neue Antwort zum Projekt „{{projekt}}“"
        => "{{firma}}: New reply on project \"{{projekt}}\"",
    "Hallo {{kunde}},\n\nzum Projekt „{{projekt}}“ gibt es einen neuen Beitrag:\n\n{{nachricht}}"
        => "Hello {{kunde}},\n\nthere is a new post on the project \"{{projekt}}\":\n\n{{nachricht}}",
    "Projekt im Portal ansehen"
        => "View the project in the portal",
    "{{firma}}: Neue Antwort zum Schritt „{{meilenstein}}“"
        => "{{firma}}: New reply on step \"{{meilenstein}}\"",
    "Hallo {{kunde}},\n\nzum Schritt „{{meilenstein}}“ im Projekt „{{projekt}}“ gibt es eine Antwort:\n\n{{nachricht}}"
        => "Hello {{kunde}},\n\nthere is a reply on the step \"{{meilenstein}}\" in the project \"{{projekt}}\":\n\n{{nachricht}}",
    "Meilenstein im Portal ansehen"
        => "View the milestone in the portal",
    "{{firma}}: Neue Dateien im Projekt „{{projekt}}“"
        => "{{firma}}: New files in the project \"{{projekt}}\"",
    "Hallo {{kunde}},\n\nzum Projekt „{{projekt}}“ liegen neue Dateien bereit:\n\n{{dateien}}"
        => "Hello {{kunde}},\n\nnew files are available for the project \"{{projekt}}\":\n\n{{dateien}}",
    "Dateien im Portal ansehen"
        => "View the files in the portal",
    // ── Zuständige am Projekt (includes/task_members.php) ──
    "inaktiv"
        => "inactive",
    "Hauptzuständig"
        => "Lead",
    "Keine Benutzer vorhanden."
        => "No users yet.",
    "Benutzer suchen …"
        => "Search users …",
    // ── Verknüpfungen zwischen Projekten (includes/task_links.php) ──
    "Folgeprojekt"
        => "Follow-up project",
    "Folgeprojekt von %s"
        => "Follow-up to %s",
    "Fortgesetzt in %s"
        => "Continued in %s",
    "Teilprojekt"
        => "Sub-project",
    "Teilprojekt von %s"
        => "Sub-project of %s",
    "Teilprojekt: %s"
        => "Sub-project: %s",
    "Verwandt"
        => "Related",
    "Verwandt mit %s"
        => "Related to %s",
    "-- Projekt wählen --"
        => "-- Choose a project --",
    "Verknüpfung"
        => "Link",
    "Notiz (optional)"
        => "Note (optional)",
    "Entfernen"
        => "Remove",
    "Art"
        => "Type",
    // ── Projektfilter ──
    "Alle Beteiligten"
        => "All participants",
    "Alle Zuständigen"
        => "All assignees",
    // ── Projektkarte: Beteiligte und Zuständige ──
    "Geschäftspartner beteiligt"
        => "Business partner involved",
    "Zuständig: %s"
        => "Assigned: %s",
    "Niemand zuständig"
        => "Nobody assigned",
    "Zuständig"
        => "Assignee",
    // ── Projektfenster: Zuständige und Verknüpfungen ──
    "-- Niemand --"
        => "-- Nobody --",
    "Weitere Zuständige"
        => "Other assignees",
    "Zuständige"
        => "Assignees",
    "Zuständigkeit ist Information und Filter, keine Zugangsbeschränkung."
        => "Assignment is information and a filter, not an access restriction.",
    "Anknüpfen an ein anderes Projekt"
        => "Link to another project",
    "Was auf andere Projekte zeigt, wird dort ebenfalls angezeigt. Rückverweise von anderen Projekten ändern Sie dort."
        => "Links to other projects are shown there as well. Links pointing here are edited on the other project.",
    "Wer intern an diesem Projekt arbeitet. Den Hauptzuständigen ändern Sie unter „Bearbeiten“."
        => "Who works on this project internally. Change the lead under \"Edit\".",
    // ── Portal: verknüpfte Projekte ──
    "Verknüpfte Projekte"
        => "Linked projects",
    // ── Einstellungen: Benachrichtigungen ──
    "Der Kunde kann jede dieser Mitteilungen für sich abbestellen — im Portal unter „Mein Profil“."
        => "Customers can opt out of any of these themselves, in the portal under \"My profile\".",
    "Antwort in der Projekt-Diskussion"
        => "Reply in the project discussion",
    "Alle Beteiligten des Projekts bekommen eine E-Mail, wenn Sie im Austausch antworten."
        => "Everyone involved in the project gets an email when you reply in the discussion.",
    "Antwort zu einem Meilenstein"
        => "Reply on a milestone",
    "Alle Beteiligten bekommen eine E-Mail, wenn Sie einen Kommentar an einem Schritt beantworten."
        => "Everyone involved gets an email when you answer a comment on a step.",
    "Neue Datei im Projekt"
        => "New file in the project",
    "Alle Beteiligten bekommen eine E-Mail, wenn Sie Dateien hochladen. Ein Upload mehrerer Dateien ergibt eine E-Mail."
        => "Everyone involved gets an email when you upload files. Uploading several files at once sends one email.",
    "Meilenstein abgeschlossen"
        => "Milestone completed",
    "Beim Abschließen eines Meilensteins werden Sie gefragt, ob alle Beteiligten benachrichtigt werden sollen."
        => "When you complete a milestone you are asked whether everyone involved should be notified.",
    "Antwort auf eine Support-Anfrage"
        => "Reply to a support request",
    "Der Kunde bekommt eine E-Mail, wenn Sie eine Anfrage öffentlich beantworten."
        => "The customer gets an email when you answer a request publicly.",
    "Neue Rechnung im Portal"
        => "New invoice in the portal",
    "Der Kunde bekommt eine E-Mail, sobald eine Rechnung für ihn im Portal bereitliegt."
        => "The customer gets an email as soon as an invoice is available for them in the portal.",
    // ── Portal: Profil ──
    "Sprache und Mitteilungen"
        => "Language and notifications",
    "Gilt für dieses Portal und für E-Mails an Sie."
        => "Applies to this portal and to emails sent to you.",
    "E-Mail bei Neuigkeiten"
        => "Email me about updates",
    "Antworten, neue Dateien und Rechnungen. Abgeschaltet erreichen Sie diese Mitteilungen nur noch hier im Portal."
        => "Replies, new files and invoices. Switched off, these updates reach you only here in the portal.",

    // ── Portal: Termine ──
    "Kommende Termine"
        => "Upcoming dates",
    "Vergangene Termine (%d)"
        => "Past dates (%d)",
    "Zurzeit ist kein Termin geplant."
        => "No date is scheduled at the moment.",
    "Teilnehmen"
        => "Join",
    "In meinen Kalender"
        => "Add to my calendar",
    "Uhr"
        => "hrs",

    // ── Portal: Abmelden und Angebot ablehnen ──
    "Abgemeldet"
        => "Signed out",
    "Sie sind abgemeldet."
        => "You are signed out.",
    "Ihr Zugangslink bleibt gültig. Beim nächsten Besuch fragen wir wieder nach Ihrer PIN."
        => "Your access link stays valid. Next time we will ask for your PIN again.",
    "Abmelden"
        => "Sign out",
    "Beendet diese Sitzung. Ihr Zugangslink bleibt gültig."
        => "Ends this session. Your access link stays valid.",
    "Ablehnen"
        => "Decline",
    "Grund (optional)"
        => "Reason (optional)",
    "Woran ist es gescheitert?"
        => "What stood in the way?",
    "Angebot ablehnen"
        => "Decline quote",
    "Ihre Absage ist angekommen. Vielen Dank für die Rückmeldung."
        => "Your decline has arrived. Thank you for letting us know.",

    "Alle auswählen"
        => "Select all",
    "Anfrage auswählen"
        => "Select enquiry",
    "%s löschen"
        => "Delete %s",
    "%s Anfragen löschen?"
        => "Delete %s enquiries?",
    "Die %s markierten Nachrichten unwiderruflich löschen?"
        => "Permanently delete the %s selected messages?",
    "Klicken oder Dateien hierher ziehen · max. %s"
        => "Click or drop files here · max. %s",
    "%s ist zu groß (max. %s)."
        => "%s is too large (max. %s).",
    "Dateityp .%s ist nicht erlaubt."
        => "File type .%s is not allowed.",
    "Auf dem Server ist nicht genug Speicherplatz frei. Bitte melden Sie sich bei uns."
        => "There is not enough free space on the server. Please get in touch with us.",
    "Der Upload von %s ist fehlgeschlagen. Bitte versuchen Sie es erneut."
        => "Uploading %s failed. Please try again.",
    "Kundenportal: Datei-Uploads"
        => "Client portal: file uploads",
    "Maximale Dateigröße (MB)"
        => "Maximum file size (MB)",
    "Je Datei. 1536 MB = 1,5 GB. Erlaubt: %d bis %d MB."
        => "Per file. 1536 MB = 1.5 GB. Allowed: %d to %d MB.",
    "Dateien werden in Stücken zu je %s MB übertragen, daher begrenzen die PHP-Einstellungen des Servers (upload_max_filesize, post_max_size) die Dateigröße nicht."
        => "Files are sent in chunks of %s MB each, so the server's PHP settings (upload_max_filesize, post_max_size) do not limit the file size.",
    "Freier Speicher auf dem Server: %s GB."
        => "Free space on the server: %s GB.",
    "PDF-Upload"
        => "PDF upload",
    "Vorlage: %s"
        => "Template: %s",
    "Bitte einen Titel angeben."
        => "Please enter a title.",
    "Dokument angelegt."
        => "Document created.",
    "Vorlage gelöscht."
        => "Template deleted.",
    "Dokument nicht gefunden."
        => "Document not found.",
    "Gespeichert."
        => "Saved.",
    "%d Platzhalter eingesetzt."
        => "%d placeholder(s) filled in.",
    "Empfänger hinzugefügt."
        => "Recipient added.",
    "Empfänger konnte nicht hinzugefügt werden."
        => "The recipient could not be added.",
    "Empfänger entfernt."
        => "Recipient removed.",
    "Bitte eine PDF-Datei auswählen."
        => "Please choose a PDF file.",
    "PDF gespeichert."
        => "PDF saved.",
    "Dokument gesperrt. Der Inhalt ist jetzt unveränderlich."
        => "Document locked. Its content can no longer be changed.",
    "Dokument wieder als Entwurf geöffnet."
        => "Document reopened as a draft.",
    "Entsperren ist nicht mehr möglich."
        => "Unlocking is no longer possible.",
    "Für die Firma unterschreiben darf nur die Verwaltung."
        => "Only administrators may sign on behalf of the company.",
    "Unterschrift gespeichert."
        => "Signature saved.",
    "Zur Unterschrift freigegeben. %d E-Mail(s) verschickt."
        => "Released for signature. %d email(s) sent.",
    "Ohne E-Mail (abbestellt, keine Adresse oder Versand aus): %s – bitte den Portallink selbst schicken."
        => "No email (unsubscribed, no address or sending turned off): %s – please send the portal link yourself.",
    "Neue Version als Entwurf angelegt."
        => "New version created as a draft.",
    "Keine neue Version möglich."
        => "A new version is not possible.",
    "Dokument gelöscht."
        => "Document deleted.",
    "Dieses Dokument lässt sich nicht löschen."
        => "This document cannot be deleted.",
    "Nur Editor-Dokumente lassen sich als Vorlage speichern."
        => "Only editor documents can be saved as a template.",
    "Als Vorlage gespeichert."
        => "Saved as a template.",
    "Dokumente & Verträge"
        => "Documents & contracts",
    "Neues Dokument"
        => "New document",
    "Noch keine Dokumente vorhanden."
        => "No documents yet.",
    "Legen Sie eine NDA, einen Vertrag oder eine AVV an und lassen Sie sie im Kundenportal unterschreiben."
        => "Create an NDA, a contract or a DPA and have it signed in the client portal.",
    "Angelegt"
        => "Created",
    "Eigene Vorlagen"
        => "Own templates",
    "Vorlage löschen?"
        => "Delete template?",
    "Alle Dokumente"
        => "All documents",
    "Vorgängerversion"
        => "Previous version",
    "SHA-256 des Dokuments"
        => "SHA-256 of the document",
    "PDF"
        => "PDF",
    "Signaturprotokoll"
        => "Signature record",
    "Unterschriebenes PDF"
        => "Signed PDF",
    "PDF erzeugen, SHA-256 berechnen und den Inhalt einfrieren"
        => "Generate the PDF, compute the SHA-256 and freeze the content",
    "Prüfen & sperren"
        => "Check & lock",
    "Für die Firma unterschreiben"
        => "Sign for the company",
    "Jetzt an alle Empfänger zur Unterschrift senden?"
        => "Send to all recipients for signature now?",
    "Zur Unterschrift senden"
        => "Send for signature",
    "Entsperren"
        => "Unlock",
    "Eine Kopie als neuen Entwurf anlegen?"
        => "Create a copy as a new draft?",
    "Neue Version"
        => "New version",
    "Dokument löschen?"
        => "Delete document?",
    "Sie haben angegeben, vor dem Versand selbst zu unterschreiben. Erst danach lässt sich das Dokument senden."
        => "You chose to sign before sending. The document can only be sent after that.",
    "Vor dem Versand muss die Verwaltung für die Firma unterschreiben."
        => "An administrator has to sign for the company before sending.",
    "Nachricht an die Empfänger:"
        => "Message to the recipients:",
    "Unterschreiben bis"
        => "Sign by",
    "Sprache von Signatur- und Prüfseite"
        => "Language of the signature and audit pages",
    "Projekt (optional)"
        => "Project (optional)",
    "Nachricht an die Empfänger (optional)"
        => "Message to the recipients (optional)",
    "Wir unterschreiben vor dem Versand für die Firma"
        => "We sign for the company before sending",
    "Text"
        => "Text",
    "Formatierung"
        => "Formatting",
    "Überschrift"
        => "Heading",
    "Fett"
        => "Bold",
    "Kursiv"
        => "Italic",
    "Aufzählung"
        => "Bulleted list",
    "Nummerierte Liste"
        => "Numbered list",
    "Seitenumbruch"
        => "Page break",
    "Platzhalter einfügen"
        => "Insert placeholder",
    "Platzhalter einfügen …"
        => "Insert placeholder …",
    "Format: # Überschrift, **fett**, *kursiv*, „- “ für Aufzählungen, „1. “ für Nummerierungen, --- für einen Seitenumbruch. {{kunde}}, {{firma}}, {{datum}} usw. werden beim Sperren automatisch gefüllt, alle übrigen Platzhalter fragen wir ab."
        => "Format: # heading, **bold**, *italic*, “- ” for bullets, “1. ” for numbered lists, --- for a page break. {{kunde}}, {{firma}}, {{datum}} etc. are filled in automatically when locking; we ask for all other placeholders.",
    "Speichern & Vorschau"
        => "Save & preview",
    "PDF-Datei"
        => "PDF file",
    "Das PDF bleibt unverändert. Nach dem Abschluss entsteht ein separates Signaturprotokoll, das über den SHA-256-Hashwert fest mit dieser Datei verbunden ist."
        => "The PDF stays unchanged. Once completed, a separate signature record is created that is bound to this file by its SHA-256 hash.",
    "Ersetzen"
        => "Replace",
    "Hochladen"
        => "Upload",
    "Vorschau"
        => "Preview",
    "Inhalt (gesperrt)"
        => "Content (locked)",
    "Hochgeladenes PDF"
        => "Uploaded PDF",
    "Protokoll"
        => "Log",
    "Protokoll intakt"
        => "Log intact",
    "Protokoll beschädigt ab Eintrag #%d"
        => "Log damaged from entry #%d",
    "Platzhalter ausfüllen"
        => "Fill in placeholders",
    "Erst wenn alle Platzhalter gefüllt sind, lässt sich das Dokument sperren."
        => "The document can only be locked once all placeholders are filled in.",
    "Einsetzen"
        => "Insert",
    "Noch keine Empfänger."
        => "No recipients yet.",
    "Für die eigene Firma"
        => "For our own company",
    "Kein Portalzugang – bitte unter Kontakte einrichten."
        => "No portal access – please set it up under Contacts.",
    "Angesehen:"
        => "Viewed:",
    "Unterschrieben:"
        => "Signed:",
    "Grund:"
        => "Reason:",
    "Unterschrift"
        => "Signature",
    "Empfänger hinzufügen"
        => "Add recipient",
    "Kontakt wählen …"
        => "Choose a contact …",
    "Mehrere Empfänger unterschreiben in beliebiger Reihenfolge. „Nur zur Kenntnis“ sieht und lädt das Dokument im Portal, ohne zu unterschreiben."
        => "Several recipients sign in any order. “For information only” can view and download the document in the portal without signing.",
    "Als eigene Vorlage speichern"
        => "Save as own template",
    "Einfache elektronische Signatur (eIDAS Art. 3 Nr. 10). Ausreichend für formfreie Verträge, NDAs und die AVV (Textform). Nicht ausreichend, wo das Gesetz die Schriftform verlangt – etwa für Befristungen im Arbeitsvertrag, Kündigungen von Arbeitsverhältnissen oder Bürgschaften von Nichtkaufleuten."
        => "Simple electronic signature (eIDAS Art. 3 No. 10). Sufficient for contracts without a form requirement, NDAs and the DPA (text form). Not sufficient where the law requires written form – for example fixed terms in employment contracts, terminations of employment or guarantees given by non-merchants.",
    "Ihr vollständiger Name"
        => "Your full name",
    "Zeichenfeld für die Unterschrift"
        => "Signature pad",
    "Mit Maus, Finger oder Stift im Feld unterschreiben."
        => "Sign in the field with mouse, finger or stylus.",
    "Tipp: Für mehr Platz das Gerät drehen."
        => "Tip: rotate your device for more space.",
    "Unterschreiben"
        => "Sign",
    "Grundlage"
        => "Basis",
    "Ein fertiges PDF hochladen. Es bleibt unverändert; die Unterschriften stehen in einem separaten Signaturprotokoll."
        => "Upload a finished PDF. It stays unchanged; the signatures go into a separate signature record.",
    "PDF hochladen"
        => "Upload PDF",
    "Muster – keine Rechtsberatung, vor Verwendung prüfen lassen."
        => "Sample – not legal advice, have it reviewed before use.",
    "ohne Portalzugang"
        => "no portal access",
    "Mehrfachauswahl mit Strg bzw. Cmd. Empfänger lassen sich später ändern."
        => "Select several with Ctrl or Cmd. Recipients can be changed later.",
    "Vielen Dank! Ihre Unterschrift ist gespeichert."
        => "Thank you! Your signature has been saved.",
    "Ihre Ablehnung ist bei uns angekommen."
        => "We have received your rejection.",
    "Dokumente"
        => "Documents",
    "Verträge und Vereinbarungen zum Lesen, Herunterladen und elektronischen Unterschreiben."
        => "Contracts and agreements to read, download and sign electronically.",
    "%d wartet auf Ihre Unterschrift"
        => "%d awaiting your signature",
    "Unterschrieben"
        => "Signed",
    "Von Ihnen unterschrieben"
        => "Signed by you",
    "Bitte unterschreiben"
        => "Please sign",
    "Bitte unterschreiben bis"
        => "Please sign by",
    "Dieses Dokument liegt als PDF vor. Bitte öffnen und vollständig lesen, bevor Sie unterschreiben."
        => "This document is a PDF. Please open it and read it in full before you sign.",
    "Lesen & unterschreiben"
        => "Read & sign",
    "Lesen"
        => "Read",
    "PDF öffnen / herunterladen"
        => "Open / download PDF",
    "Jetzt unterschreiben"
        => "Sign now",
    "Die Frist ist abgelaufen – bitte melden Sie sich bei uns."
        => "The deadline has passed – please get in touch with us.",
    "Danke! Sobald alle Parteien unterschrieben haben, erhalten Sie das fertige Dokument."
        => "Thank you! You will receive the final document once all parties have signed.",
    "Ihr Grund:"
        => "Your reason:",
    "Was sollen wir ändern?"
        => "What should we change?",
    "Dokument wirklich ablehnen?"
        => "Really reject the document?",
    "Dokument ablehnen"
        => "Reject document",
    "Dokument unterschreiben"
        => "Sign document",
    "Prüfsumme (SHA-256) des Dokuments:"
        => "Checksum (SHA-256) of the document:",
    "Mit Finger, Stift oder Maus im Feld unterschreiben."
        => "Sign in the field with finger, stylus or mouse.",
    "Zur Bestätigung: Ihr Zugangscode"
        => "To confirm: your access code",
    "Verbindlich unterschreiben"
        => "Sign bindingly",
    "Dokumente zur Unterschrift"
        => "Documents for signature",
    "Die Empfänger bekommen eine E-Mail, wenn Sie ein Dokument zur Unterschrift senden, und das unterschriebene PDF, sobald alle unterschrieben haben."
        => "Recipients get an email when you send a document for signature, and the signed PDF once everyone has signed.",
    "Unterschrift oder Ablehnung (an Sie)"
        => "Signature or rejection (to you)",
    "Sie bekommen eine E-Mail an Ihre eigene Adresse, wenn ein Kunde ein Dokument unterschreibt oder ablehnt, und das Ergebnis nach dem Abschluss."
        => "You get an email at your own address when a client signs or rejects a document, and the result once it is completed.",
    "Seite %s von %s"
        => "Page %s of %s",
    "Dieses Protokoll gehört zu dem unten bezeichneten PDF-Dokument. Das Dokument selbst wurde nicht verändert; die Zuordnung erfolgt über seinen SHA-256-Hashwert. Stimmt der Hashwert einer vorliegenden Datei mit dem hier angegebenen überein, ist sie das unterzeichnete Dokument."
        => "This record belongs to the PDF document named below. The document itself was not changed; it is identified by its SHA-256 hash. If the hash of a file at hand matches the one given here, it is the signed document.",
    "Dokument"
        => "Document",
    "SHA-256"
        => "SHA-256",
    "Signaturseite"
        => "Signature page",
    "Die folgenden Personen haben das Dokument %s elektronisch unterzeichnet (einfache elektronische Signatur). Unterzeichnet wurde die Fassung mit dem SHA-256-Hashwert:"
        => "The following persons signed document %s electronically (simple electronic signature). The version signed has the SHA-256 hash:",
    "Name (getippt)"
        => "Name (typed)",
    "Unterzeichnet am"
        => "Signed on",
    "E-Mail"
        => "Email",
    "PIN bestätigt"
        => "PIN confirmed",
    "ja"
        => "yes",
    "nein"
        => "no",
    "Dokument-Hash"
        => "Document hash",
    "Bild-Hash"
        => "Image hash",
    "Zustimmung"
        => "Consent",
    "Prüfprotokoll"
        => "Audit trail",
    "Protokollkette"
        => "Log chain",
    "BESCHÄDIGT"
        => "DAMAGED",
    "Einfache elektronische Signatur im Sinne von Art. 3 Nr. 10 eIDAS-Verordnung. Sie ersetzt nicht die gesetzliche Schriftform (§ 126 BGB)."
        => "Simple electronic signature within the meaning of Art. 3 No. 10 of the eIDAS Regulation. It does not replace the statutory written form (Section 126 German Civil Code).",
    "Erstellt"
        => "Created",
    "Bearbeitet"
        => "Edited",
    "Gesperrt"
        => "Locked",
    "Entsperrt"
        => "Unlocked",
    "Versendet"
        => "Sent",
    "Angesehen"
        => "Viewed",
    "Gelöscht"
        => "Deleted",
    "Unterzeichner hinzugefügt"
        => "Signer added",
    "Unterzeichner entfernt"
        => "Signer removed",
    "Geheimhaltungsvereinbarung, gegenseitig (NDA)"
        => "Non-disclosure agreement, mutual (NDA)",
    "Beide Seiten tauschen vertrauliche Informationen aus und verpflichten sich gleichermaßen."
        => "Both sides exchange confidential information and are bound equally.",
    "Vertragsstrafe aufnehmen"
        => "Include a contractual penalty",
    "Zweck des Informationsaustauschs"
        => "Purpose of the information exchange",
    "Laufzeit in Jahren"
        => "Term in years",
    "Nachwirkung nach Vertragsende in Jahren"
        => "Survival after the end of the agreement in years",
    "Höchstbetrag der Vertragsstrafe in EUR"
        => "Maximum contractual penalty in EUR",
    "Gerichtsstand (Ort)"
        => "Place of jurisdiction",
    "Geheimhaltungsvereinbarung, einseitig – wir verpflichten uns (NDA)"
        => "Non-disclosure agreement, one-way – we are bound (NDA)",
    "Der Kunde gibt Informationen preis, nur Ihre Seite verpflichtet sich zur Vertraulichkeit."
        => "The client discloses information; only your side commits to confidentiality.",
    "Dienstleistungsvertrag (Rahmen)"
        => "Service agreement (framework)",
    "Einfacher Rahmen für laufende Dienstleistungen mit Vergütung, Laufzeit und Haftung."
        => "Simple framework for ongoing services with fees, term and liability.",
    "Beschreibung der Leistungen"
        => "Description of the services",
    "Vergütung (z. B. 95 EUR je Stunde zzgl. USt.)"
        => "Fee (e.g. 95 EUR per hour plus VAT)",
    "Zahlungsziel in Tagen"
        => "Payment term in days",
    "Vertragsbeginn (Datum)"
        => "Start of the agreement (date)",
    "Kündigungsfrist (z. B. drei Monate zum Monatsende)"
        => "Notice period (e.g. three months to the end of a month)",
    "Auftragsverarbeitung nach Art. 28 DSGVO (AVV, Kurzfassung)"
        => "Data processing under Art. 28 GDPR (DPA, short form)",
    "Kurze Vereinbarung zur Verarbeitung personenbezogener Daten im Auftrag des Kunden."
        => "Short agreement on processing personal data on behalf of the client.",
    "Hauptleistung, in deren Rahmen Daten verarbeitet werden"
        => "Main service in the course of which data is processed",
    "Arten personenbezogener Daten"
        => "Types of personal data",
    "Kategorien betroffener Personen"
        => "Categories of data subjects",
    "Technische und organisatorische Maßnahmen (Kurzbeschreibung oder Verweis)"
        => "Technical and organisational measures (short description or reference)",
    "Unterauftragsverarbeiter (Name, Sitz, Leistung)"
        => "Sub-processors (name, location, service)",
    "Leeres Dokument"
        => "Blank document",
    "Eigener Text im Editor, mit Platzhaltern und Signaturseite."
        => "Your own text in the editor, with placeholders and a signature page.",
    "Geheimhaltungsvereinbarung (NDA)"
        => "Non-disclosure agreement (NDA)",
    "Vertrag"
        => "Contract",
    "Auftragsverarbeitung (AVV)"
        => "Data processing agreement (DPA)",
    "Sonstiges Dokument"
        => "Other document",
    "Zur Unterschrift"
        => "Out for signature",
    "Widerrufen"
        => "Revoked",
    "Ich habe das Dokument „%s“ (%s) gelesen und erkläre mit meiner elektronischen Unterschrift mein Einverständnis mit seinem Inhalt. Mir ist bekannt, dass mein Name, meine Unterschrift, der Zeitpunkt, meine IP-Adresse und der Hashwert des Dokuments als Nachweis gespeichert werden."
        => "I have read the document “%s” (%s) and with my electronic signature I agree to its content. I am aware that my name, my signature, the time, my IP address and the hash of the document are stored as evidence.",
    "Das Dokument kann nicht mehr geändert werden."
        => "The document can no longer be changed.",
    "Die Datei ist größer als %d MB."
        => "The file is larger than %d MB.",
    "Nur PDF-Dateien sind erlaubt."
        => "Only PDF files are allowed.",
    "Die Datei ist kein gültiges PDF."
        => "The file is not a valid PDF.",
    "Nur ein Entwurf lässt sich sperren."
        => "Only a draft can be locked.",
    "Bitte mindestens einen Empfänger hinzufügen."
        => "Please add at least one recipient.",
    "Es sind noch Platzhalter offen: %s"
        => "Placeholders still open: %s",
    "Das Dokument ist leer."
        => "The document is empty.",
    "Bitte zuerst ein PDF hochladen."
        => "Please upload a PDF first.",
    "Das Dokument wurde inzwischen geändert."
        => "The document has been changed in the meantime.",
    "Nur ein gesperrtes Dokument lässt sich senden."
        => "Only a locked document can be sent.",
    "Bitte zuerst für die eigene Firma unterschreiben."
        => "Please sign for your own company first.",
    "Ohne Portalzugang: %s. Bitte zuerst unter Kontakte einen Zugang einrichten."
        => "No portal access: %s. Please set up access under Contacts first.",
    "Dieses Dokument kann nicht mehr unterschrieben werden."
        => "This document can no longer be signed.",
    "Die Frist zum Unterschreiben ist abgelaufen."
        => "The deadline for signing has passed.",
    "Bitte geben Sie Ihren vollständigen Namen ein."
        => "Please enter your full name.",
    "Bitte bestätigen Sie die Zustimmungserklärung."
        => "Please confirm the declaration of consent.",
    "Das Dokument stimmt nicht mehr mit der angezeigten Fassung überein. Bitte laden Sie die Seite neu."
        => "The document no longer matches the version shown. Please reload the page.",
    "Dieses Dokument kann nicht mehr abgelehnt werden."
        => "This document can no longer be rejected.",
    "Neues Dokument zur Unterschrift"
        => "New document for signature",
    "Geht an jeden Empfänger, sobald Sie ein Dokument zur Unterschrift senden."
        => "Goes to every recipient as soon as you send a document for signature.",
    "Dokument vollständig unterschrieben"
        => "Document fully signed",
    "Geht an alle Parteien, sobald alle unterschrieben haben – mit dem unterschriebenen PDF im Anhang."
        => "Goes to all parties once everyone has signed – with the signed PDF attached.",
    "Dokument unterschrieben (an Sie)"
        => "Document signed (to you)",
    "Geht an Ihre eigene Adresse, wenn ein Kunde im Portal unterschreibt."
        => "Goes to your own address when a client signs in the portal.",
    "Dokument abgelehnt (an Sie)"
        => "Document rejected (to you)",
    "Geht an Ihre eigene Adresse, wenn ein Kunde ein Dokument im Portal ablehnt."
        => "Goes to your own address when a client rejects a document in the portal.",
    "{{firma}}: Bitte unterschreiben – {{titel}}"
        => "{{firma}}: Please sign – {{titel}}",
    "Hallo {{kunde}},\n\nin Ihrem Portal liegt ein Dokument zur Unterschrift bereit:\n{{titel}} ({{nummer}})\n\n{{nachricht}}\n\nBitte unterschreiben bis: {{frist}}\n\nSie können das Dokument im Portal lesen, herunterladen und direkt elektronisch unterschreiben."
        => "Hello {{kunde}},\n\na document is ready for your signature in your portal:\n{{titel}} ({{nummer}})\n\n{{nachricht}}\n\nPlease sign by: {{frist}}\n\nYou can read, download and sign the document electronically right in the portal.",
    "Dokument im Portal ansehen"
        => "View document in the portal",
    "{{firma}}: Unterschrieben – {{titel}}"
        => "{{firma}}: Signed – {{titel}}",
    "Hallo {{kunde}},\n\ndas Dokument „{{titel}}“ ({{nummer}}) wurde von allen Parteien unterschrieben. Das unterschriebene PDF mit Signatur- und Prüfprotokoll finden Sie im Anhang und jederzeit im Portal."
        => "Hello {{kunde}},\n\nthe document “{{titel}}” ({{nummer}}) has been signed by all parties. You will find the signed PDF with signature page and audit trail attached and in the portal at any time.",
    "Im Portal ansehen"
        => "View in the portal",
    "Unterschrieben: {{titel}} ({{nummer}})"
        => "Signed: {{titel}} ({{nummer}})",
    "{{kunde}} hat das Dokument „{{titel}}“ ({{nummer}}) im Portal unterschrieben."
        => "{{kunde}} signed the document “{{titel}}” ({{nummer}}) in the portal.",
    "Im Panel öffnen"
        => "Open in the panel",
    "Abgelehnt: {{titel}} ({{nummer}})"
        => "Rejected: {{titel}} ({{nummer}})",
    "{{kunde}} hat das Dokument „{{titel}}“ ({{nummer}}) im Portal abgelehnt.\n\nGrund: {{grund}}"
        => "{{kunde}} rejected the document “{{titel}}” ({{nummer}}) in the portal.\n\nReason: {{grund}}",
    "%d Dokument(e) warten auf Unterschrift"
        => "%d document(s) awaiting signature",
    "Die Unterschrift konnte nicht gelesen werden. Bitte erneut zeichnen."
        => "The signature could not be read. Please draw it again.",
    "Die Unterschrift ist zu groß. Bitte erneut zeichnen."
        => "The signature is too large. Please draw it again.",
    "Das Zeichenfeld hat ein ungültiges Format."
        => "The signature pad has an invalid format.",
    "Bitte unterschreiben Sie im Zeichenfeld."
        => "Please sign in the signature pad.",
    "Upload-Fortschritt"
        => "Upload progress",
    "Datei %s von %s: %s"
        => "File %s of %s: %s",
    "%s von %s"
        => "%s of %s",
    "noch ca. %s"
        => "about %s left",
    "Restzeit wird berechnet …"
        => "Calculating time left …",
    "Wird gespeichert …"
        => "Saving …",
    "Upload abgebrochen. Bereits vollständig hochgeladene Dateien bleiben erhalten."
        => "Upload cancelled. Files that were fully uploaded are kept.",
    "%s Sek."
        => "%s sec",
    "%s Min."
        => "%s min",
    "%s Std. %s Min."
        => "%s h %s min",
    "Kundenportal-Adresse (optional)"
        => "Client portal address (optional)",
    "Bitte eine eigene Adresse wie https://portal.example.de angeben – ohne Pfad und nicht die Adresse dieses Panels."
        => "Please enter a separate address such as https://portal.example.de – without a path and not the address of this panel.",
    "Eigene Subdomain für Kunden. Sie muss auf dasselbe Verzeichnis wie das Panel zeigen und ein SSL-Zertifikat haben. Dort sind dann nur Portal und Downloads erreichbar; alte Portal-Links werden umgeleitet. Leer = Portal unter der Panel-Adresse."
        => "Separate subdomain for clients. It must point to the same directory as the panel and have an SSL certificate. Only the portal and downloads are reachable there; old portal links are redirected. Empty = portal under the panel address.",
    "Geheimhaltungsvereinbarung, einseitig – Konzept- und Bildmaterial (NDA)"
        => "Non-disclosure agreement, one-way – concept and image material (NDA)",
    "Sie verpflichten sich gegenüber der Auftraggeberin: kein Portfolio, nur für Angebot und Auftrag, Löschung nach Projektende, 3 Jahre Nachwirkung. Abschnitt 1 vor dem Sperren an das Projekt anpassen."
        => "You commit to the client: no portfolio use, only for quote and order, deletion after the project, 3 years after-effect. Adapt section 1 to the project before locking.",
    "Gesendet und abgeschlossen: alle Unterschriften liegen vor. Das fertige PDF ging an alle Empfänger."
        => "Sent and completed: all signatures are in. The final PDF was sent to all recipients.",
    "Zur Kenntnis"
        => "For information",
    "Rolle des Empfängers"
        => "Recipient role",
    "Unterschreibt"
        => "Signs",
    "Nur zur Kenntnis"
        => "For information only",
    "Sie erhalten dieses Dokument zur Kenntnis – eine Unterschrift von Ihnen ist nicht nötig. Sobald alle Unterschriften vorliegen, bekommen Sie das fertige Dokument."
        => "You receive this document for your information – no signature is needed from you. Once all signatures are in, you will receive the final document.",
    "Mindestens eine Partei muss unterschreiben – Sie selbst oder ein Empfänger."
        => "At least one party must sign – you or a recipient.",
    "{{firma}}: Neues Dokument – {{titel}}"
        => "{{firma}}: New document – {{titel}}",
    "Hallo {{kunde}},\n\nin Ihrem Portal liegt ein Dokument für Sie bereit:\n{{titel}} ({{nummer}})\n\n{{nachricht}}\n\nSie erhalten es zur Kenntnis, eine Unterschrift von Ihnen ist nicht erforderlich. Sobald alle Unterschriften vorliegen, bekommen Sie das fertige Dokument per E-Mail."
        => "Hello {{kunde}},\n\na document is waiting for you in your portal:\n{{titel}} ({{nummer}})\n\n{{nachricht}}\n\nIt is for your information, no signature is required from you. Once all signatures are in, you will receive the final document by email.",
    "Keine Dokumente mit diesem Status."
        => "No documents with this status.",
    "Parteien"
        => "Parties",
    "Stand"
        => "Progress",
    "Ablauf"
        => "Workflow",
    "Nächster Schritt:"
        => "Next step:",
    "von %s"
        => "by %s",
    "Wartet auf Ihre Unterschrift"
        => "Waiting for your signature",
    "Weitere Dokumente"
        => "Other documents",
    "erhalten am %s"
        => "received on %s",
    "Original-PDF"
        => "Original PDF",
    "Gelesen und einverstanden? Dann unterschreiben Sie hier."
        => "Read it and agree? Then sign here.",
    "Eigene Firma"
        => "Own company",
    "Für die Firma"
        => "For the company",
    "Erhält eine Kopie"
        => "Receives a copy",
    "Sie"
        => "you",
    "Text prüfen und sperren"
        => "Check the text and lock it",
    "Bereit zum Senden"
        => "Ready to send",
    "Wartet auf %s"
        => "Waiting for %s",
    "Wird abgeschlossen"
        => "Being completed",
    "Abgeschlossen am %s"
        => "Completed on %s",
    "Abgelehnt von %s"
        => "Declined by %s",
    "intakt"
        => "intact",
    "Verlauf"
        => "History",
    "Jeder Eintrag enthält den Hash seines Vorgängers. Eine nachträgliche Änderung würde die Kette unterbrechen."
        => "Each entry contains the hash of its predecessor. A later change would break the chain.",

    // Projektdateien: Vorschau, Auswahl, ZIP (tasks.php)
    "Keine Dateien gefunden."
        => "No files found.",
    "Diese Installation kann keine ZIP-Archive erzeugen (PHP-Erweiterung zip fehlt)."
        => "This installation cannot create ZIP archives (PHP extension zip is missing).",
    "Auswahl herunterladen"
        => "Download selection",
    "Alle Dateien herunterladen"
        => "Download all files",
    "Datei auswählen"
        => "Select file",
    "Vorherige Datei"
        => "Previous file",
    "Nächste Datei"
        => "Next file",
    "In neuem Tab öffnen"
        => "Open in new tab",
    "%s ausgewählt"
        => "%s selected",
    "Für diesen Dateityp gibt es keine Vorschau."
        => "There is no preview for this file type.",

    // Sicherheitsrunde: Uptime-Ziele, Tickets im Portal
    "Diese Adresse kann nicht überwacht werden: nur öffentlich erreichbare http- und https-Adressen sind erlaubt."
        => "This address cannot be monitored: only publicly reachable http and https addresses are allowed.",
    "Ticket aus Ihrer Übersicht entfernen?"
        => "Remove ticket from your overview?",
    "Der Kunde hat das Ticket aus seinem Portal entfernt. Es bleibt hier mit allen Notizen erhalten."
        => "The client removed this ticket from their portal. It stays here with all notes.",
    "Im Portal entfernt"
        => "Removed in portal",
    // Karten-/Listenansicht (tasks, contacts)
    "Portal"
        => "Portal",
    "Aufgaben"
        => "Tasks",
    "Status"
        => "Status",
    "Zeit"
        => "Time",
    "Aufgaben anzeigen"
        => "Show tasks",
    "%d von %d Aufgaben erledigt"
        => "%d of %d tasks done",
    "%d %% Budget"
        => "%d %% of budget",
    "Als offen markieren"
        => "Mark as open",
    "Als erledigt markieren"
        => "Mark as done",
    "wartet auf Kunde"
        => "waiting on client",
    "wartet auf uns"
        => "waiting on us",
    "Karten"
        => "Cards",
    "Liste"
        => "List",
    "Ansicht"
        => "View",
    "Ansicht: %s"
        => "View: %s",
    // Portal-Aktivitaeten: Filter und Mehrfachauswahl
    "neue Nachricht(en) in der Projekt-Diskussion!"
        => "new message(s) in the project discussion!",
    "Nach Kunde filtern"
        => "Filter by client",
    "Alle Kunden"
        => "All clients",
    "Alle ausblenden"
        => "Dismiss all",
    "Keine Einträge für diesen Filter."
        => "No entries for this filter.",
    "%s ausblenden"
        => "Dismiss %s",
    "%s Einträge als gesehen markieren und ausblenden?"
        => "Mark %s entries as seen and dismiss them?",
    "NACHRICHT"
        => "MESSAGE",
    "Dateien"
        => "Files",
    "Freigaben"
        => "Approvals",
    "Feedback"
        => "Feedback",
    "Kommentare"
        => "Comments",
    "Nachrichten"
        => "Messages",
    "Gelöschter Meilenstein"
        => "Deleted milestone",
    "Auswählen"
        => "Select",
    // ── E-Mail (Postfach, Schema 27) ──
    'Spam'
        => 'Spam',
    'Server oder Benutzer wurden geändert - bitte das Passwort erneut eingeben.'
        => 'Server or user changed - please enter the password again.',
    'Neue E-Mails'
        => 'New emails',
    'Postfach öffnen'
        => 'Open mailbox',
    'ungelesene E-Mail(s)!'
        => 'unread email(s)!',
    'Anhang nicht gefunden.'
        => 'Attachment not found.',
    'Ein Anhang konnte nicht hochgeladen werden.'
        => 'An attachment could not be uploaded.',
    'Ein Anhang der Originalmail konnte nicht geladen werden.'
        => 'An attachment of the original email could not be loaded.',
    'Die Anhänge sind zusammen zu groß (höchstens 20 MB).'
        => 'The attachments are too large in total (20 MB at most).',
    'Diese Nachricht gibt es nicht mehr.'
        => 'This message no longer exists.',
    'Nachricht konnte nicht geladen werden:'
        => 'Message could not be loaded:',
    'Am %s schrieb %s:'
        => 'On %s, %s wrote:',
    'Weitergeleitete Nachricht'
        => 'Forwarded message',
    'Von:'
        => 'From:',
    'Neue E-Mail'
        => 'New email',
    'E-Mail wurde gesendet.'
        => 'Email sent.',
    'Entwurf gespeichert.'
        => 'Draft saved.',
    'Postfach nicht erreichbar - Anzeige aus dem letzten Abgleich.'
        => 'Mailbox unreachable - showing the last synchronised state.',
    'Es ist noch kein Postfach eingerichtet.'
        => 'No mailbox has been set up yet.',
    'Postfach einrichten'
        => 'Set up mailbox',
    'Ordner'
        => 'Folders',
    'Aktualisieren'
        => 'Refresh',
    'Suchen (Absender, Betreff)'
        => 'Search (sender, subject)',
    'Volltext auf dem Server suchen'
        => 'Full-text search on the server',
    'Als gelesen markieren'
        => 'Mark as read',
    'Als ungelesen markieren'
        => 'Mark as unread',
    'Markieren'
        => 'Flag',
    'Als Spam'
        => 'Mark as spam',
    'Ausgewählte Mails endgültig löschen?'
        => 'Permanently delete the selected emails?',
    'Verschieben nach'
        => 'Move to',
    'Verschieben…'
        => 'Move…',
    'Papierkorb wirklich leeren? Das lässt sich nicht rückgängig machen.'
        => 'Really empty the trash? This cannot be undone.',
    'Papierkorb leeren'
        => 'Empty trash',
    'Keine Treffer.'
        => 'No results.',
    'Keine Nachrichten in diesem Ordner.'
        => 'No messages in this folder.',
    '(unbekannt)'
        => '(unknown)',
    '(kein Betreff)'
        => '(no subject)',
    'Beantwortet'
        => 'Answered',
    'Anhang'
        => 'Attachment',
    'Markiert'
        => 'Flagged',
    'An'
        => 'To',
    'Cc'
        => 'Cc',
    'Bcc'
        => 'Bcc',
    'Cc/Bcc'
        => 'Cc/Bcc',
    'Anhänge der Originalmail'
        => 'Attachments of the original email',
    'Anhänge (zusammen höchstens 20 MB)'
        => 'Attachments (20 MB in total at most)',
    'Bitte Anhänge erneut auswählen.'
        => 'Please select the attachments again.',
    'Entwurf speichern'
        => 'Save draft',
    'Verwerfen'
        => 'Discard',
    'Allen antworten'
        => 'Reply all',
    'Weiterleiten'
        => 'Forward',
    'Diese Mail endgültig löschen?'
        => 'Permanently delete this email?',
    'An:'
        => 'To:',
    'Cc:'
        => 'Cc:',
    '%d externe Bilder wurden blockiert (Schutz vor Zählpixeln).'
        => '%d external images were blocked (protection against tracking pixels).',
    'Wählen Sie eine Nachricht aus.'
        => 'Select a message.',
    'APP_KEY fehlt in der .env - ohne ihn kann das Passwort nicht verschlüsselt gespeichert werden.'
        => 'APP_KEY is missing from .env - without it the password cannot be stored encrypted.',
    'IMAP- und SMTP-Server sind Pflicht.'
        => 'IMAP and SMTP server are required.',
    'Bitte das Passwort angeben.'
        => 'Please enter the password.',
    'Postfach'
        => 'Mailbox',
    'Das Postfach für die Seite E-Mail. Systemmails (Rechnungen, Angebote, Erinnerungen, Portal) werden ebenfalls darüber verschickt und im Gesendet-Ordner abgelegt.'
        => 'The mailbox for the Email page. System emails (invoices, quotes, reminders, portal) are also sent through it and filed in the Sent folder.',
    'Systemmails laufen derzeit über:'
        => 'System emails are currently sent via:',
    'dieses Postfach'
        => 'this mailbox',
    'SMTP aus der .env'
        => 'SMTP from .env',
    'nirgends - kein Versand möglich'
        => 'nowhere - sending is not possible',
    'APP_KEY fehlt.'
        => 'APP_KEY is missing.',
    'Das Passwort wird verschlüsselt gespeichert; dafür braucht die .env einen Schlüssel. Diese Zeile in die .env eintragen und die Seite neu laden:'
        => 'The password is stored encrypted, which requires a key in .env. Add this line to .env and reload the page:',
    'Das gespeicherte Passwort lässt sich nicht entschlüsseln - wurde APP_KEY geändert? Bitte das Passwort neu eingeben.'
        => 'The stored password cannot be decrypted - was APP_KEY changed? Please enter the password again.',
    'Anmeldung erfolgreich'
        => 'Login successful',
    'Nicht gespeichert.'
        => 'Not saved.',
    'Absendername'
        => 'Sender name',
    'Benutzername'
        => 'Username',
    'leer = E-Mail-Adresse'
        => 'empty = email address',
    'gespeichert - leer lassen = unverändert'
        => 'saved - leave empty to keep it',
    'Werte eines Anbieters eintragen'
        => 'Fill in a provider\'s settings',
    'Werte eines Anbieters eintragen…'
        => 'Fill in a provider\'s settings…',
    'IMAP-Server (Empfang)'
        => 'IMAP server (incoming)',
    'Port'
        => 'Port',
    'Verschlüsselung'
        => 'Encryption',
    'SMTP-Server (Versand)'
        => 'SMTP server (outgoing)',
    '465 = SSL, 587 = STARTTLS'
        => '465 = SSL, 587 = STARTTLS',
    'Wird unter neue Mails und Antworten von der Seite E-Mail gesetzt, nicht unter Systemmails.'
        => 'Added below new emails and replies from the Email page, not below system emails.',
    'Prüfen und speichern'
        => 'Test and save',
    'Nur Verbindung testen'
        => 'Test connection only',
    'Postfach wirklich entfernen? Systemmails laufen danach wieder über die .env.'
        => 'Really remove the mailbox? System emails will then be sent via .env again.',
    'Postfach entfernen'
        => 'Remove mailbox',
    'Kein Postfach eingerichtet.'
        => 'No mailbox set up.',
    'Jetzt einrichten'
        => 'Set up now',
    'Postfach nicht erreichbar'
        => 'Mailbox unreachable',
    'Keine ungelesenen E-Mails.'
        => 'No unread emails.',
    'Ungelesene E-Mails'
        => 'Unread emails',
    'Posteingang'
        => 'Inbox',
    'Entwürfe'
        => 'Drafts',
    'Archiv'
        => 'Archive',
];