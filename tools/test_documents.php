<?php
/**
 * Test fuer Dokumente zur Unterschrift (includes/documents.php).
 * Aufruf: php tools/test_documents.php
 *
 * Laeuft gegen den SQLite-Spiegel von install/schema.sql. Die Dateien
 * landen in einem Temp-Verzeichnis ($GLOBALS['dok_wurzel']) und werden
 * am Ende entfernt; die Uhr steht fest ($GLOBALS['dok_uhr']).
 *
 * Geprueft wird der ganze Weg: anlegen, Platzhalter, sperren, senden,
 * ansehen, PIN, unterschreiben, abschliessen - und was dabei nicht gehen
 * darf: fremde Unterschrift, veraenderte Datei, doppelter Abschluss,
 * nachtraegliche Aenderung am Protokoll.
 */
require_once __DIR__ . '/lib_sqlite_mirror.php';
require_once __DIR__ . '/lib_test_png.php';

$wurzel = dirname(__DIR__);

define('COMPANY_SHORT', 'Testfirma');
define('COMPANY_NAME',  'Testfirma GmbH');
define('ADMIN_EMAIL',   'admin@example.test');
define('SUPPORT_EMAIL', 'support@example.test');
define('MAIN_WEBSITE',  'https://example.test');
define('COLOR_PRIMARY', '#149ddd');
define('COLOR_SIDEBAR', '#040b14');

$EINSTELLUNGEN = [];
function setting(string $key, string $default = ''): string {
    global $EINSTELLUNGEN;
    return $EINSTELLUNGEN[$key] ?? $default;
}

// Versand aufzeichnen statt ausfuehren (vor dem Einbinden, siehe
// tools/test_portal_notify.php).
$GESENDET = [];
function mail_versenden(array $opt): array {
    global $GESENDET;
    $GESENDET[] = $opt;
    return ['ok' => true, 'error' => ''];
}

require_once $wurzel . '/includes/demo.php';
require_once $wurzel . '/includes/i18n.php';
require_once $wurzel . '/includes/documents.php';

$tmp = sys_get_temp_dir() . '/dok_test_' . bin2hex(random_bytes(4));
mkdir($tmp . '/uploads/documents', 0777, true);
$GLOBALS['dok_wurzel'] = $tmp;
$GLOBALS['dok_uhr'] = '2026-06-15 10:00:00';
register_shutdown_function(function () use ($tmp) {
    foreach (glob($tmp . '/uploads/documents/*') ?: [] as $f) @unlink($f);
    @rmdir($tmp . '/uploads/documents');
    @rmdir($tmp . '/uploads');
    @rmdir($tmp);
});

$pdo = new SqliteSpiegelPDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$pdo->exec('PRAGMA foreign_keys = ON');
foreach (nach_sqlite(file_get_contents($wurzel . '/install/schema.sql')) as $anweisung) {
    $pdo->exec($anweisung);
}

$ins = $pdo->prepare("INSERT INTO contacts (name, email, company, street, zip, city, contact_type, portal_token, portal_pin)
                      VALUES (?, ?, ?, ?, ?, ?, 'Kunde', ?, ?)");
$ins->execute(['Anna Muster', 'anna@example.test', 'Muster & Söhne*', 'Hauptstr. 1', '12345', 'Berlin', str_repeat('a', 64), password_hash('1234', PASSWORD_DEFAULT)]);
$anna = (int) $pdo->lastInsertId();
$ins->execute(['Bruno Beispiel', 'bruno@example.test', null, null, null, null, str_repeat('b', 64), password_hash('5678', PASSWORD_DEFAULT)]);
$bruno = (int) $pdo->lastInsertId();
$ins->execute(['Carla Ohnezugang', 'carla@example.test', null, null, null, null, null, null]);
$carla = (int) $pdo->lastInsertId();

$checks = [];
$sig = test_png_data_url(test_png_signatur());

// --- Anlegen aus Vorlage --------------------------------------------------
$vl = dok_vorlagen_eingebaut()['nda_mutual'];
$body = doc_vorlage_optionen_anwenden($vl['text'], []);
$id = dok_anlegen($pdo, ['title' => 'Geheimhaltung Projekt X', 'kind' => 'nda', 'body' => $body,
                         'contact_ids' => [$anna, $bruno, $anna], 'admin_signature_required' => true, 'actor' => 'Admin']);
$doc = dok_laden($pdo, $id);
$checks['Nummer im Format DOK-JJJJ-NNN'] = $doc['doc_number'] === 'DOK-2026-001';
$checks['Status Entwurf'] = $doc['status'] === 'draft';
$s = dok_unterzeichner($pdo, $id);
$checks['eigene Firma zuerst, Kontakt nicht doppelt'] = count($s) === 3 && $s[0]['party'] === 'admin';
$id2 = dok_anlegen($pdo, ['title' => 'Zweites', 'actor' => 'Admin']);
$checks['naechste Nummer zaehlt weiter'] = dok_laden($pdo, $id2)['doc_number'] === 'DOK-2026-002';
$checks['unbekannte Art wird other'] = dok_laden($pdo, $id2)['kind'] === 'other';

// --- Platzhalter ----------------------------------------------------------
$werte = dok_platzhalter_werte($pdo, $doc);
$checks['Kunde aus dem ersten Unterzeichner'] = $werte['kunde'] === 'Muster & Söhne*' && $werte['kunde_name'] === 'Anna Muster';
$checks['Anschrift mehrzeilig'] = $werte['kunde_adresse'] === "Hauptstr. 1\n12345 Berlin";
$checks['mit Firma: Ansprechpartner darunter'] = $werte['kunde_ansprechpartner'] === 'Anna Muster';
$offen = dok_offene_platzhalter($pdo, $doc);
$checks['von Hand zu fuellende Platzhalter offen'] = $offen !== [] && !array_intersect($offen, DOK_AUTO_PLATZHALTER);
$r = dok_sperren($pdo, $id, 'Admin');
$checks['Sperren mit offenen Platzhaltern scheitert'] = !$r['ok'] && ($r['offen'] ?? []) === $offen;

$fuell = [];
foreach ($offen as $ph) $fuell[$ph] = 'Wert ' . $ph;
$fuell['kunde'] = 'Ueberschrieben';    // automatisch - wird ignoriert
$fuell['<x>'] = 'boese';               // ungueltiger Name - wird ignoriert
$checks['Platzhalter fuellen'] = dok_platzhalter_fuellen($pdo, $id, $fuell, 'Admin') === count($offen);
$doc = dok_laden($pdo, $id);
$checks['automatischer Platzhalter bleibt im Text'] = strpos($doc['body'], '{{kunde}}') !== false || strpos($doc['body'], '{{ kunde }}') !== false;
$checks['nichts mehr offen'] = dok_offene_platzhalter($pdo, $doc) === [];

// --- Sperren und Senden ---------------------------------------------------
$r = dok_sperren($pdo, $id, 'Admin');
$doc = dok_laden($pdo, $id);
$checks['Sperren klappt'] = $r['ok'] && $doc['status'] === 'locked';
$checks['Snapshot mit eingesetztem Kunden'] = strpos($doc['content_snapshot'], 'Muster & Söhne\\*') !== false;
$datei = $tmp . '/' . $doc['base_path'];
$checks['PDF geschrieben, Hash passt'] = is_file($datei) && hash_file('sha256', $datei) === $doc['base_sha256']
                                         && strncmp((string) file_get_contents($datei), '%PDF-', 5) === 0;
$checks['gesperrt: nicht mehr bearbeitbar'] = dok_bearbeiten($pdo, $id, ['title' => 'neu'], 'Admin') === false;
$checks['gesperrt: kein Unterzeichner dazu'] = dok_unterzeichner_hinzufuegen($pdo, $id, $carla, 'Admin') === false;

$r = dok_senden($pdo, $id, 'Admin');
$checks['Senden ohne Admin-Unterschrift scheitert'] = !$r['ok'];

$admin_sid = (int) $s[0]['id'];
$sha = $doc['base_sha256'];
$r = dok_unterschreiben($pdo, $admin_sid, ['typed_name' => 'Max Admin', 'signatur' => $sig, 'zustimmung' => true,
                                           'doc_sha256' => $sha, 'consent_text' => 'ok', 'user_id' => null, 'actor' => 'Admin']);
$checks['Admin unterschreibt im gesperrten Zustand'] = $r['ok'] && !$r['abgeschlossen'];

$GESENDET = [];
$r = dok_senden($pdo, $id, 'Admin');
$checks['Senden klappt'] = $r['ok'] && dok_laden($pdo, $id)['status'] === 'sent';
$an = array_column($GESENDET, 'to');
sort($an);
$checks['beide Empfaenger bekommen eine Mail'] = $an === ['anna@example.test', 'bruno@example.test'];

// --- Portal ---------------------------------------------------------------
$liste = dok_portal_liste($pdo, $anna);
$checks['Anna sieht das Dokument'] = count($liste) === 1 && (int) $liste[0]['id'] === $id;
$checks['Carla sieht nichts'] = dok_portal_liste($pdo, $carla) === [];
$checks['Entwurf erscheint nicht im Portal'] = count(dok_portal_liste($pdo, $anna)) === 1;

$anna_sid = (int) $liste[0]['signer_id'];
$bruno_sid = (int) dok_portal_liste($pdo, $bruno)[0]['signer_id'];
$checks['fremder Unterzeichner wird nicht gefunden'] = dok_signer_fuer_kontakt($pdo, $bruno_sid, $anna) === null;
dok_als_angesehen($pdo, $anna_sid, 'Anna Muster');
dok_als_angesehen($pdo, $anna_sid, 'Anna Muster');
$n = $pdo->query("SELECT COUNT(*) FROM document_events WHERE event = 'viewed'")->fetchColumn();
$checks['Angesehen genau einmal protokolliert'] = (int) $n === 1;

// PIN: falsch, richtig, Sperre nach fuenf Fehlversuchen.
$checks['falsche PIN'] = dok_pin_bestaetigen($pdo, $anna, '0000')['ok'] === false;
$checks['richtige PIN setzt Zaehler zurueck'] = dok_pin_bestaetigen($pdo, $anna, '1234')['ok'] === true
    && (int) $pdo->query("SELECT portal_pin_attempts FROM contacts WHERE id = $anna")->fetchColumn() === 0;
for ($i = 0; $i < 4; $i++) dok_pin_bestaetigen($pdo, $bruno, '0000');
$r = dok_pin_bestaetigen($pdo, $bruno, '0000');
$checks['fuenfter Fehlversuch sperrt'] = !empty($r['gesperrt']);
$checks['gesperrt hilft auch die richtige PIN nicht'] = !empty(dok_pin_bestaetigen($pdo, $bruno, '5678')['gesperrt']);
$pdo->exec("UPDATE contacts SET portal_pin_attempts = 0, portal_pin_locked_until = NULL WHERE id = $bruno");

// --- Unterschreiben: was nicht gehen darf -------------------------------
$basis = ['typed_name' => 'Anna Muster', 'signatur' => $sig, 'zustimmung' => true, 'doc_sha256' => $sha,
          'consent_text' => dok_zustimmungstext($doc), 'ip' => '203.0.113.5', 'user_agent' => 'Test', 'pin_confirmed' => true];
$checks['ohne Zustimmung'] = !dok_unterschreiben($pdo, $anna_sid, ['zustimmung' => false] + $basis)['ok'];
$checks['ohne Namen'] = !dok_unterschreiben($pdo, $anna_sid, ['typed_name' => ' A '] + $basis)['ok'];
$checks['falscher Hash aus dem Formular'] = !dok_unterschreiben($pdo, $anna_sid, ['doc_sha256' => str_repeat('0', 64)] + $basis)['ok'];
$checks['leere Zeichnung'] = !dok_unterschreiben($pdo, $anna_sid, ['signatur' => 'data:image/png;base64,'] + $basis)['ok'];

$orig = file_get_contents($datei);
file_put_contents($datei, $orig . "\n%manipuliert");
$checks['veraenderte Datei auf der Platte'] = !dok_unterschreiben($pdo, $anna_sid, $basis)['ok'];
file_put_contents($datei, $orig);

$GLOBALS['dok_uhr'] = '2026-06-15 11:00:00';
$r = dok_unterschreiben($pdo, $anna_sid, $basis);
$checks['Anna unterschreibt'] = $r['ok'] && !$r['abgeschlossen'];
$checks['zweimal unterschreiben geht nicht'] = !dok_unterschreiben($pdo, $anna_sid, $basis)['ok'];
$a = $pdo->query("SELECT * FROM document_signers WHERE id = $anna_sid")->fetch(PDO::FETCH_ASSOC);
$checks['Nachweis gespeichert'] = $a['status'] === 'signed' && $a['doc_sha256_at_signing'] === $sha
    && $a['ip'] === '203.0.113.5' && (int) $a['pin_confirmed'] === 1 && is_file($tmp . '/' . $a['signature_path']);
$checks['Admin bekommt Meldung'] = in_array('admin@example.test', array_column($GESENDET, 'to'), true);

// --- Abschluss ------------------------------------------------------------
$GESENDET = [];
$GLOBALS['dok_uhr'] = '2026-06-16 09:30:00';
$r = dok_unterschreiben($pdo, $bruno_sid, ['typed_name' => 'Bruno Beispiel'] + $basis);
$doc = dok_laden($pdo, $id);
$checks['letzte Unterschrift schliesst ab'] = $r['ok'] && $r['abgeschlossen'] && $doc['status'] === 'completed';
$checks['finales PDF mit Hash'] = !empty($doc['final_path']) && hash_file('sha256', $tmp . '/' . $doc['final_path']) === $doc['final_sha256'];
$checks['Original unveraendert'] = hash_file('sha256', $datei) === $sha;
$checks['Abschluss nur einmal'] = dok_abschliessen($pdo, $id) === false
    && (int) $pdo->query("SELECT COUNT(*) FROM document_events WHERE event = 'completed'")->fetchColumn() === 1;
$anh = array_filter($GESENDET, static fn($m) => !empty($m['attachment']));
$checks['Abschlussmail mit Anhang an alle'] = count($anh) === 3;
$checks['abgeschlossen: nicht loeschbar'] = dok_loeschen($pdo, $id, 'Admin') === false;
$checks['finales PDF hat eindeutigen Namen'] = preg_match('#/' . $id . '_final_[0-9a-f]{16}\.pdf$#', (string) $doc['final_path']) === 1;
// Ein zweiter Abschluss, der dieselbe Datei schreibt, darf das bereits
// gespeicherte PDF nicht ueberschreiben - sonst passt der Hash nicht mehr.
// Nachgestellt, indem der Status kurz zurueckgesetzt wird.
$_letztes_ereignis = (int) $pdo->query("SELECT MAX(id) FROM document_events")->fetchColumn();
$pdo->prepare("UPDATE documents SET status = 'sent' WHERE id = ?")->execute([$id]);
dok_abschliessen($pdo, $id);
$checks['zweiter Abschluss laesst erstes PDF unangetastet']
    = is_file($tmp . '/' . $doc['final_path']) && hash_file('sha256', $tmp . '/' . $doc['final_path']) === $doc['final_sha256'];
// Zustand fuer die folgenden Pruefungen wiederherstellen.
$_neu = dok_laden($pdo, $id);
if ($_neu['final_path'] !== $doc['final_path']) {
    @unlink($tmp . '/' . $_neu['final_path']);
}
$pdo->prepare("UPDATE documents SET final_path = ?, final_sha256 = ?, completed_at = ? WHERE id = ?")
    ->execute([$doc['final_path'], $doc['final_sha256'], $doc['completed_at'], $id]);
$pdo->prepare("DELETE FROM document_events WHERE id > ?")->execute([$_letztes_ereignis]);

// --- Protokollkette -------------------------------------------------------
$k = dok_kette_pruefen($pdo, $id);
$checks['Kette intakt'] = $k['ok'] && $k['anzahl'] > 8;
$eid = (int) $pdo->query("SELECT id FROM document_events WHERE document_id = $id AND event = 'signed' ORDER BY id LIMIT 1 OFFSET 1")->fetchColumn();
$pdo->prepare("UPDATE document_events SET ip = '198.51.100.1' WHERE id = ?")->execute([$eid]);
$k = dok_kette_pruefen($pdo, $id);
$checks['nachtraegliche Aenderung wird erkannt'] = !$k['ok'] && $k['fehler_bei'] === $eid;

// --- Ablehnen -------------------------------------------------------------
$id3 = dok_anlegen($pdo, ['title' => 'Rahmenvertrag', 'kind' => 'contract', 'body' => "# Vertrag\n\nText", 'contact_ids' => [$anna, $bruno]]);
dok_sperren($pdo, $id3, 'Admin');
dok_senden($pdo, $id3, 'Admin');
$sid3 = (int) dok_portal_liste($pdo, $anna)[0]['signer_id'];
$checks['offenes Dokument steht oben'] = (int) dok_portal_liste($pdo, $anna)[0]['id'] === $id3;
$r = dok_ablehnen($pdo, $sid3, 'Laufzeit zu lang', 'Anna Muster', '203.0.113.5', 'Test');
$checks['Ablehnen klappt, ganzes Dokument abgelehnt'] = $r['ok'] && dok_laden($pdo, $id3)['status'] === 'declined';
$bsid3 = (int) $pdo->query("SELECT id FROM document_signers WHERE document_id = $id3 AND contact_id = $bruno")->fetchColumn();
$checks['danach kann niemand mehr unterschreiben']
    = !dok_unterschreiben($pdo, $bsid3, ['doc_sha256' => dok_laden($pdo, $id3)['base_sha256']] + $basis)['ok'];
$checks['abgelehnt: loeschbar'] = dok_loeschen($pdo, $id3, 'Admin') === true && dok_laden($pdo, $id3) === null;
$checks['geloescht: nicht mehr im Portal'] = count(dok_portal_liste($pdo, $anna)) === 1;

// --- Senden ohne Portalzugang, Entsperren, neue Version ----------------
$id4 = dok_anlegen($pdo, ['title' => 'Ohne Zugang', 'body' => 'Text', 'contact_ids' => [$carla]]);
dok_sperren($pdo, $id4, 'Admin');
$r = dok_senden($pdo, $id4, 'Admin');
$checks['Empfaenger ohne Portalzugang blockiert'] = !$r['ok'] && strpos($r['fehler'], 'Carla') !== false;
$pfad4 = $tmp . '/' . dok_laden($pdo, $id4)['base_path'];
$checks['Entsperren'] = dok_entsperren($pdo, $id4, 'Admin') && dok_laden($pdo, $id4)['status'] === 'draft' && !is_file($pfad4);

$neu = dok_neue_version($pdo, $id, 'Admin', null);
$nd = dok_laden($pdo, (int) $neu);
$checks['neue Version als Entwurf mit Verweis'] = $nd && $nd['status'] === 'draft' && (int) $nd['parent_id'] === $id
    && count(dok_unterzeichner($pdo, (int) $neu)) === 3;

// --- Upload-Dokument: Original bleibt, Protokoll dazu --------------------
$id5 = dok_anlegen($pdo, ['title' => 'NDA vom Kunden', 'source' => 'upload', 'contact_ids' => [$anna]]);
$pdfdatei = $tmp . '/upload.pdf';
file_put_contents($pdfdatei, dok_pdf_basis(['doc_number' => 'X', 'title' => 'X', 'content_snapshot' => 'Fremd']));
file_put_contents($tmp . '/kein.pdf', 'Hallo');
$checks['Upload: kein PDF wird abgewiesen'] = dok_upload_speichern($pdo, $id5, $tmp . '/kein.pdf', 'kein.pdf') !== null;
$checks['Upload: falsche Endung'] = dok_upload_speichern($pdo, $id5, $pdfdatei, 'x.exe') !== null;
$checks['Upload: PDF angenommen'] = dok_upload_speichern($pdo, $id5, $pdfdatei, 'NDA Kunde.pdf', 'Admin') === null;
dok_sperren($pdo, $id5, 'Admin');
dok_senden($pdo, $id5, 'Admin');
$d5 = dok_laden($pdo, $id5);
$sid5 = (int) $pdo->query("SELECT id FROM document_signers WHERE document_id = $id5")->fetchColumn();
$r = dok_unterschreiben($pdo, $sid5, ['doc_sha256' => $d5['base_sha256']] + $basis);
$d5 = dok_laden($pdo, $id5);
$checks['Upload: Abschluss erzeugt Signaturprotokoll'] = $r['ok'] && $d5['status'] === 'completed' && !empty($d5['cert_path']) && empty($d5['final_path']);
$checks['Upload: Original bytegenau'] = hash_file('sha256', $tmp . '/' . $d5['base_path']) === hash_file('sha256', $pdfdatei);
@unlink($pdfdatei);
@unlink($tmp . '/kein.pdf');

// --- Nur zur Kenntnis (cc) -----------------------------------------------
// Nur Sie unterschreiben, die Kundin bekommt das Dokument zur Kenntnis.
$id6 = dok_anlegen($pdo, ['title' => 'Einseitige NDA', 'body' => 'Text', 'contact_ids' => [], 'admin_signature_required' => true, 'actor' => 'Admin']);
$checks['cc: unbekannte Rolle abgewiesen'] = dok_unterzeichner_hinzufuegen($pdo, $id6, $anna, 'Admin', 'boss') === false;
$checks['cc: Empfaenger zur Kenntnis hinzufuegen'] = dok_unterzeichner_hinzufuegen($pdo, $id6, $anna, 'Admin', 'cc') === true;
$s6 = dok_unterzeichner($pdo, $id6);
$checks['cc: Rolle gespeichert'] = count($s6) === 2 && $s6[1]['role'] === 'cc';
dok_sperren($pdo, $id6, 'Admin');
$d6 = dok_laden($pdo, $id6);
dok_unterschreiben($pdo, (int) $s6[0]['id'], ['typed_name' => 'Max Admin', 'signatur' => $sig, 'zustimmung' => true,
                   'doc_sha256' => $d6['base_sha256'], 'consent_text' => 'ok', 'user_id' => null, 'actor' => 'Admin']);
$GESENDET = [];
$r = dok_senden($pdo, $id6, 'Admin');
$checks['cc: nur Admin unterschreibt -> sofort abgeschlossen'] = $r['ok'] && !empty($r['abgeschlossen'])
    && dok_laden($pdo, $id6)['status'] === 'completed';
$checks['cc: Abschluss-Mail mit PDF an die Kundin, keine Einladung'] = count($GESENDET) >= 1
    && in_array('anna@example.test', array_column($GESENDET, 'to'), true);

// Nur Empfaenger zur Kenntnis, niemand unterschreibt: Senden scheitert.
$id7 = dok_anlegen($pdo, ['title' => 'Info', 'body' => 'Text', 'contact_ids' => [], 'actor' => 'Admin']);
dok_unterzeichner_hinzufuegen($pdo, $id7, $anna, 'Admin', 'cc');
dok_sperren($pdo, $id7, 'Admin');
$r = dok_senden($pdo, $id7, 'Admin');
$checks['cc: ohne Unterzeichner kein Versand'] = !$r['ok'] && dok_laden($pdo, $id7)['status'] === 'locked';

// Bruno unterschreibt, Anna zur Kenntnis: Anna kann weder unterschreiben noch ablehnen.
$id8 = dok_anlegen($pdo, ['title' => 'Gemischt', 'body' => 'Text', 'contact_ids' => [$bruno], 'actor' => 'Admin']);
dok_unterzeichner_hinzufuegen($pdo, $id8, $anna, 'Admin', 'cc');
dok_sperren($pdo, $id8, 'Admin');
$GESENDET = [];
$r = dok_senden($pdo, $id8, 'Admin');
$checks['cc: gemischt senden klappt'] = $r['ok'] && empty($r['abgeschlossen']) && $r['gesendet'] === 2;
$mail_anna = array_values(array_filter($GESENDET, static fn($m) => ($m['to'] ?? '') === 'anna@example.test'));
$checks['cc: Mail zur Kenntnis statt Einladung'] = count($mail_anna) === 1
    && strpos((string) ($mail_anna[0]['subject'] ?? ''), 'Neues Dokument') !== false;
$d8 = dok_laden($pdo, $id8);
$asid8 = (int) $pdo->query("SELECT id FROM document_signers WHERE document_id = $id8 AND contact_id = $anna")->fetchColumn();
$bsid8 = (int) $pdo->query("SELECT id FROM document_signers WHERE document_id = $id8 AND contact_id = $bruno")->fetchColumn();
$checks['cc: kann nicht unterschreiben'] = !dok_unterschreiben($pdo, $asid8, ['doc_sha256' => $d8['base_sha256']] + $basis)['ok'];
$checks['cc: kann nicht ablehnen'] = !dok_ablehnen($pdo, $asid8, 'nein', 'Anna Muster', '203.0.113.5', 'Test')['ok']
    && dok_laden($pdo, $id8)['status'] === 'sent';
$liste8 = array_values(array_filter(dok_portal_liste($pdo, $anna), static fn($d) => (int) $d['id'] === $id8));
$checks['cc: im Portal sichtbar mit Rolle'] = count($liste8) === 1 && $liste8[0]['signer_role'] === 'cc';
$r = dok_unterschreiben($pdo, $bsid8, ['typed_name' => 'Bruno Beispiel', 'doc_sha256' => $d8['base_sha256']] + $basis);
$checks['cc: letzte Pflicht-Unterschrift schliesst ab'] = $r['ok'] && $r['abgeschlossen']
    && dok_laden($pdo, $id8)['status'] === 'completed';

// --- Eigene Vorlagen ------------------------------------------------------
$vid = dok_vorlage_speichern($pdo, 'Meine NDA', 'nda', 'Text {{kunde}}', null);
$checks['eigene Vorlage gespeichert'] = count(dok_eigene_vorlagen($pdo)) === 1;
$checks['eigene Vorlage geloescht'] = dok_vorlage_loeschen($pdo, $vid) && dok_eigene_vorlagen($pdo) === [];

// --- Demo: Ansehen bleibt ohne Wirkung -----------------------------------
$checks['Statuslabel und Klassen fuer jeden Status'] = dok_status_label('completed') !== 'completed' && dok_status_klasse('sent') !== '';

$fail = 0;
foreach ($checks as $name => $ok) {
    echo ($ok ? 'PASS' : 'FAIL') . "  $name\n";
    if (!$ok) $fail = 1;
}
echo $fail === 0 ? 'OK: ' . count($checks) . " Pruefungen bestanden.\n" : "FEHLGESCHLAGEN.\n";
exit($fail);
