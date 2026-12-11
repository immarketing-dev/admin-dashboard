<?php
/**
 * Test fuer das Editor-Format der Dokumente (includes/doc_markup.php).
 * Aufruf: php tools/test_doc_markup.php
 *
 * Der Parser erzeugt Portal-HTML, PDF und Signaturprotokoll aus derselben
 * Quelle. Zwei Dinge muessen deshalb sitzen: kein Weg fuer HTML aus der
 * Quelle in die Seite, und eingesetzte Werte (Firmenname, Anschrift)
 * duerfen keine Auszeichnung ausloesen.
 */
require_once __DIR__ . '/../includes/doc_markup.php';
require_once __DIR__ . '/../includes/document_templates.php';

// Die Vorlagen rufen t() - hier genuegt die deutsche Quelle.
if (!function_exists('t')) {
    function t(string $s, ...$a): string { return $a ? vsprintf($s, $a) : $s; }
}

$checks = [];

// --- Bloecke ------------------------------------------------------------
$b = doc_markup_bloecke("# Titel\n\nErster Absatz\nzweite Zeile\n\n- eins\n- zwei\n  Fortsetzung\n\n1. a\n2) b\n\n---\n## Unter");
$typen = array_column($b, 'typ');
$checks['Bloecke in richtiger Reihenfolge'] = $typen === ['h1', 'p', 'ul', 'ol', 'umbruch', 'h2'];
$checks['einfacher Umbruch bleibt im Absatz'] = $b[1]['zeilen'] === ['Erster Absatz', 'zweite Zeile'];
$checks['eingerueckte Folgezeile gehoert zum Eintrag'] = $b[2]['eintraege'][1] === "zwei\nFortsetzung";
$checks['1) zaehlt wie 1.'] = $b[3]['eintraege'] === ['a', 'b'];
$checks['Windows-Zeilenenden'] = array_column(doc_markup_bloecke("a\r\n\r\nb"), 'typ') === ['p', 'p'];

// --- Inline ---------------------------------------------------------------
$i = doc_markup_inline('normal **fett** und *kursiv*');
$checks['fett erkannt'] = $i[1] === ['text' => 'fett', 'fett' => true, 'kursiv' => false];
$checks['kursiv erkannt'] = $i[3] === ['text' => 'kursiv', 'fett' => false, 'kursiv' => true];
$checks['Unterstrich im Wort ist kein Kursiv'] = count(doc_markup_inline('max_mustermann_gmbh')) === 1;
$checks['Unterstrich an Wortgrenze ist Kursiv'] = doc_markup_inline('_x_')[0]['kursiv'] === true;
$checks['Umlaut als Wortzeichen'] = count(doc_markup_inline('müller_ärger')) === 1;
$checks['Escape liefert das Zeichen selbst']
    = doc_markup_inline('\*nicht kursiv\*') === [['text' => '*nicht kursiv*', 'fett' => false, 'kursiv' => false]];

// --- HTML -----------------------------------------------------------------
$h = doc_markup_html("# <script>alert(1)</script>\n\n<img src=x onerror=alert(1)> **\"fett\"**");
$checks['kein Tag aus der Quelle'] = strpos($h, '<script') === false && strpos($h, '<img') === false;
$checks['Text maskiert'] = strpos($h, '&lt;script&gt;') !== false && strpos($h, '&quot;fett&quot;') !== false;
$checks['Ueberschrift eine Stufe tiefer'] = strpos($h, '<h2>') === 0;
preg_match_all('/<([a-z0-9]+)[\s>]/', doc_markup_html("# a\n\n- b\n\n1. c\n\n**d** *e*\nf\n\n---"), $m);
$checks['nur erlaubte Tags']
    = array_diff(array_unique($m[1]), ['h2', 'h3', 'h4', 'p', 'br', 'ul', 'ol', 'li', 'strong', 'em', 'hr']) === [];

// --- Platzhalter ----------------------------------------------------------
$q = "Zwischen {{firma}} und {{ kunde }}.\n{{firma}} und \\{{woertlich}} und {{Gross}}";
$checks['Platzhalter gefunden, einmal je Name'] = doc_platzhalter_finden($q) === ['firma', 'kunde'];
$e = doc_platzhalter_ersetzen($q, ['firma' => 'A*B_C GmbH']);
$checks['Wert wird maskiert eingesetzt'] = strpos($e, 'A\\*B\\_C GmbH') !== false;
$z = doc_platzhalter_ersetzen("**{{kunde}}**\n{{kunde_ansprechpartner}}\n{{kunde_adresse}}\nEnde", ['kunde' => 'Anna', 'kunde_ansprechpartner' => '', 'kunde_adresse' => 'Hauptstr. 1']);
$checks['Zeile mit leerem Platzhalter faellt weg'] = $z === "**Anna**\nHauptstr. 1\nEnde";
$checks['unbekannter Platzhalter-Zeile bleibt'] = doc_platzhalter_ersetzen("{{offen}}\nx", []) === "{{offen}}\nx";
$checks['fehlender Wert bleibt stehen'] = strpos($e, '{{ kunde }}') !== false;
$checks['maskierter Wert erscheint woertlich im HTML']
    = strpos(doc_markup_html($e), 'A*B_C GmbH') !== false && strpos(doc_markup_html($e), '<em>') === false;

$adr = doc_markup_maskieren("- Haus 3\n\n1. Stock\n# Hinterhof\n---\n{{x}}");
$bl = doc_markup_bloecke($adr);
$checks['Anschrift loest keine Bloecke aus'] = count($bl) === 1 && $bl[0]['typ'] === 'p';
$checks['Anschrift bleibt mehrzeilig, Leerzeilen weg'] = count($bl[0]['zeilen']) === 5;
$checks['eingesetzter Wert erzeugt keinen neuen Platzhalter'] = doc_platzhalter_finden($adr) === [];
$checks['Text der Anschrift unveraendert sichtbar']
    = trim(strip_tags(doc_markup_html($adr))) === "- Haus 3\n1. Stock\n# Hinterhof\n---\n{{x}}";

// --- Wahlabschnitte -------------------------------------------------------
$v = "A\n\n[[strafe]]\nStrafe\n[[/strafe]]\n\nB\n\n[[extra]]\nExtra\n[[/extra]]\n";
$checks['gewaehlter Abschnitt bleibt'] = strpos(doc_vorlage_optionen_anwenden($v, ['strafe']), 'Strafe') !== false;
$checks['nicht gewaehlter faellt weg'] = strpos(doc_vorlage_optionen_anwenden($v, ['strafe']), 'Extra') === false;
$checks['keine Marken uebrig'] = strpos(doc_vorlage_optionen_anwenden($v, ['extra']), '[[') === false;

// --- Eingebaute Vorlagen --------------------------------------------------
$vorlagen = dok_vorlagen_eingebaut();
$checks['fuenf Muster plus leeres Dokument']
    = array_keys($vorlagen) === ['nda_mutual', 'nda_oneway', 'nda_bildmaterial', 'service_contract', 'avv', 'blank'];
$alle_ok = true;
foreach ($vorlagen as $key => $vl) {
    if ($key === 'blank') continue;
    $text = doc_vorlage_optionen_anwenden($vl['text'], array_keys($vl['optionen'] ?? []));
    // Jede Vorlage: Klausel zur elektronischen Form, keine Marken nach dem
    // Anwenden, und jeder nicht automatische Platzhalter ist beschriftet.
    if (stripos($text, 'elektronisch') === false || strpos($text, '[[') !== false) $alle_ok = false;
    $auto = ['kunde', 'kunde_name', 'kunde_firma', 'kunde_ansprechpartner', 'kunde_adresse', 'firma', 'firma_adresse', 'datum', 'dokument_nr', 'projekt', 'titel'];
    foreach (array_diff(doc_platzhalter_finden($text), $auto) as $ph) {
        if (!isset($vl['felder'][$ph])) { $alle_ok = false; echo "  unbeschriftet: $key/$ph\n"; }
    }
}
$checks['Vorlagen vollstaendig (Formklausel, Felder beschriftet)'] = $alle_ok;

$fail = 0;
foreach ($checks as $name => $ok) {
    echo ($ok ? 'PASS' : 'FAIL') . "  $name\n";
    if (!$ok) $fail = 1;
}
echo $fail === 0 ? 'OK: ' . count($checks) . " Pruefungen bestanden.\n" : "FEHLGESCHLAGEN.\n";
exit($fail);
