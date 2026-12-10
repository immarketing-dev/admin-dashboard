<?php
/**
 * Test fuer die PDFs der Dokumente (includes/document_pdf.php).
 * Aufruf: php tools/test_document_pdf.php
 *
 * FPDF kennt nur Windows-1252 - ohne Umwandlung kaemen Umlaute, „“ und €
 * als Zeichensalat heraus. Ausserdem: die Signaturseite traegt die
 * Bilder, das Pruefprotokoll den Zustand der Kette, und ein englisches
 * Dokument bekommt englische Beschriftungen.
 */
require_once __DIR__ . '/lib_test_png.php';

define('COMPANY_NAME', 'Testfirma GmbH');
define('COLOR_PRIMARY', '#149ddd');
function setting(string $key, string $default = ''): string { return $default; }

require_once __DIR__ . '/../includes/i18n.php';
require_once __DIR__ . '/../includes/document_pdf.php';

/** Text aller Seiten eines FPDF-Dokuments (Streams entpackt). */
function pdf_text(string $pdf): string
{
    $aus = '';
    preg_match_all('/stream\r?\n(.*?)\r?\nendstream/s', $pdf, $m);
    foreach ($m[1] as $s) {
        $u = @gzuncompress($s);
        $aus .= ($u !== false ? $u : $s) . "\n";
    }
    return $aus;
}

$checks = [];

$checks['Umlaute nach Windows-1252'] = dok_pdf_text('Größe') === "Gr\xF6\xDFe";
$checks['Anfuehrungszeichen und Euro'] = dok_pdf_text('„x“ €') === "\x84x\x93 \x80";
$checks['ungueltiges UTF-8 bricht nicht ab'] = dok_pdf_text("a\xFFb") !== '';

$doc = ['doc_number' => 'DOK-2026-007', 'title' => 'Geheimhaltungsvereinbarung', 'language' => 'de', 'source' => 'editor',
        'content_snapshot' => "# Vereinbarung\n\nZwischen **Müller GmbH** und *Öztürk & Co.*\n\n- Punkt eins\n- Punkt zwei\n\n1. erstens\n\n---\n## Schluss\n\nEnde.",
        'base_sha256' => str_repeat('ab', 32), 'original_name' => null];

$basis = dok_pdf_basis($doc);
$t = pdf_text($basis);
$checks['Basis-PDF beginnt mit %PDF'] = strncmp($basis, '%PDF-', 5) === 0;
$checks['Umlaut im Inhalt'] = strpos($t, "M\xFCller GmbH") !== false;
$checks['Seitenumbruch erzeugt zweite Seite'] = substr_count($basis, '/Type /Page' . "\n") >= 2 || preg_match_all('/\/Type \/Page[^s]/', $basis) >= 2;
$checks['Seitenzahl ersetzt'] = strpos($t, '{nb}') === false;

// Abschluss mit zwei Unterschriften, eine davon als Bild.
$tmp = sys_get_temp_dir() . '/dok_pdf_' . bin2hex(random_bytes(4));
mkdir($tmp . '/uploads/documents', 0777, true);
file_put_contents($tmp . '/uploads/documents/7_sig_1.png', test_png_signatur(600, 200));
$signers = [
    ['party' => 'admin', 'role' => 'signer', 'status' => 'signed', 'label' => 'Testfirma GmbH', 'name' => 'Testfirma GmbH',
     'typed_name' => 'Max Admin', 'signed_at' => '2026-06-15 10:00:00', 'signature_path' => 'uploads/documents/7_sig_1.png',
     'doc_sha256_at_signing' => str_repeat('ab', 32), 'signature_sha256' => str_repeat('cd', 32), 'consent_text' => 'Zustimmung'],
    ['party' => 'contact', 'role' => 'signer', 'status' => 'signed', 'label' => '', 'name' => 'Anna Muster', 'email' => 'anna@example.test',
     'typed_name' => 'Anna Muster', 'signed_at' => '2026-06-16 09:30:00', 'signature_path' => 'uploads/documents/fehlt.png',
     'ip' => '203.0.113.5', 'pin_confirmed' => 1, 'doc_sha256_at_signing' => str_repeat('ab', 32),
     'signature_sha256' => str_repeat('ef', 32), 'consent_text' => 'Zustimmung'],
    ['party' => 'contact', 'role' => 'signer', 'status' => 'pending', 'label' => '', 'name' => 'Nicht Fertig', 'typed_name' => ''],
];
$events = [
    ['created_at' => '2026-06-15 09:00:00', 'event' => 'created', 'actor' => 'Admin', 'ip' => '127.0.0.1', 'event_hash' => str_repeat('1', 64)],
    ['created_at' => '2026-06-16 09:30:00', 'event' => 'signed', 'actor' => 'Anna Muster', 'ip' => '203.0.113.5', 'event_hash' => str_repeat('2', 64)],
];
$fin = dok_pdf_abschluss($doc, $signers, $events, true, $tmp);
$t = pdf_text($fin);
$checks['finales PDF erzeugt'] = strncmp($fin, '%PDF-', 5) === 0;
$checks['Signaturbild eingebettet'] = strpos($fin, '/Subtype /Image') !== false;
$checks['fehlendes Bild verhindert das PDF nicht'] = strpos($t, 'Anna Muster') !== false;
$checks['nicht Unterschriebene stehen nicht auf der Signaturseite'] = strpos($t, 'Nicht Fertig') === false;
$checks['Pruefprotokoll mit Hash der Eintraege'] = strpos($t, str_repeat('2', 64)) !== false;
$checks['Kette als intakt ausgewiesen'] = strpos($t, 'intakt') !== false;
$checks['eIDAS-Hinweis'] = strpos($t, 'eIDAS') !== false;

$kaputt = pdf_text(dok_pdf_abschluss($doc, $signers, $events, false, $tmp));
$checks['beschaedigte Kette wird ausgewiesen'] = strpos($kaputt, dok_pdf_text('BESCHÄDIGT')) !== false;

// Upload: Deckblatt statt Inhalt, Dateiname und Hash darauf.
$up = pdf_text(dok_pdf_abschluss(['source' => 'upload', 'original_name' => 'NDA_Kunde.pdf', 'content_snapshot' => null] + $doc, $signers, $events, true, $tmp));
$checks['Upload: Signaturprotokoll mit Dateiname'] = strpos($up, 'Signaturprotokoll') !== false && strpos($up, 'NDA_Kunde.pdf') !== false;
$checks['Upload: Inhalt nicht nachgebaut'] = strpos($up, 'Punkt eins') === false;

// Englisch: Beschriftungen aus lang/en.php.
$en = pdf_text(dok_pdf_abschluss(['language' => 'en'] + $doc, $signers, $events, true, $tmp));
$checks['englische Beschriftung'] = strpos($en, 'Signature page') !== false || strpos($en, 'Signature Page') !== false;

@unlink($tmp . '/uploads/documents/7_sig_1.png');
@rmdir($tmp . '/uploads/documents');
@rmdir($tmp . '/uploads');
@rmdir($tmp);

$fail = 0;
foreach ($checks as $name => $ok) {
    echo ($ok ? 'PASS' : 'FAIL') . "  $name\n";
    if (!$ok) $fail = 1;
}
echo $fail === 0 ? 'OK: ' . count($checks) . " Pruefungen bestanden.\n" : "FEHLGESCHLAGEN.\n";
exit($fail);
