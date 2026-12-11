<?php
/**
 * Das Format des Dokument-Editors: ein eingeschraenktes Markdown.
 *
 * Warum kein WYSIWYG und kein freies HTML: der Text landet beim Kunden im
 * Portal, in einem PDF und im Signaturprotokoll. Ein Parser, der alle
 * drei aus derselben Quelle erzeugt, macht sie zwangslaeufig gleich - und
 * weil er nur feste Tags kennt und jeden Text maskiert, gibt es keinen
 * Weg, ueber den ein Skript in die Seite gelangt.
 *
 * Unterstuetzt:
 *   # / ## / ###     Ueberschriften
 *   Leerzeile        neuer Absatz; einfache Zeilenumbrueche bleiben
 *   - oder *         Aufzaehlung
 *   1.               nummerierte Liste
 *   **fett**, *kursiv* (auch _kursiv_)
 *   ---              Seitenumbruch (eigene Zeile)
 *   {{platzhalter}}  wird beim Sperren ersetzt
 *   \*  \_  \#  ...  das Zeichen selbst, ohne Bedeutung
 */

/** Zeichen, die mit vorangestelltem Rueckstrich woertlich gelten. */
const DOC_MARKUP_ESCAPEBAR = ['\\', '*', '_', '#', '-', '.', ')', '{', '}'];

/**
 * Zerlegt die Quelle in Bloecke.
 *
 * @return array<int, array{typ: string, zeilen?: array<int,string>, eintraege?: array<int,string>}>
 *         typ: h1, h2, h3, p, ul, ol, umbruch
 */
function doc_markup_bloecke(string $quelle): array
{
    $quelle = str_replace(["\r\n", "\r"], "\n", $quelle);
    $bloecke = [];
    $absatz = [];
    $liste = null; // ['typ' => 'ul'|'ol', 'eintraege' => []]

    $absatz_schliessen = function () use (&$absatz, &$bloecke) {
        if ($absatz !== []) {
            $bloecke[] = ['typ' => 'p', 'zeilen' => $absatz];
            $absatz = [];
        }
    };
    $liste_schliessen = function () use (&$liste, &$bloecke) {
        if ($liste !== null) {
            $bloecke[] = $liste;
            $liste = null;
        }
    };

    foreach (explode("\n", $quelle) as $roh) {
        $zeile = rtrim($roh);
        $ohne = ltrim($zeile);

        if ($ohne === '') {
            $absatz_schliessen();
            $liste_schliessen();
            continue;
        }
        if ($ohne === '---') {
            $absatz_schliessen();
            $liste_schliessen();
            $bloecke[] = ['typ' => 'umbruch'];
            continue;
        }
        if (preg_match('/^(#{1,3})\s+(.*)$/', $ohne, $m)) {
            $absatz_schliessen();
            $liste_schliessen();
            $bloecke[] = ['typ' => 'h' . strlen($m[1]), 'zeilen' => [trim($m[2])]];
            continue;
        }
        if (preg_match('/^[-*]\s+(.*)$/', $ohne, $m)) {
            $absatz_schliessen();
            if ($liste === null || $liste['typ'] !== 'ul') {
                $liste_schliessen();
                $liste = ['typ' => 'ul', 'eintraege' => []];
            }
            $liste['eintraege'][] = trim($m[1]);
            continue;
        }
        if (preg_match('/^\d{1,3}[.)]\s+(.*)$/', $ohne, $m)) {
            $absatz_schliessen();
            if ($liste === null || $liste['typ'] !== 'ol') {
                $liste_schliessen();
                $liste = ['typ' => 'ol', 'eintraege' => []];
            }
            $liste['eintraege'][] = trim($m[1]);
            continue;
        }
        // Eingerueckte Folgezeile eines Listeneintrags gehoert zu ihm.
        if ($liste !== null && $zeile !== $ohne) {
            $n = count($liste['eintraege']) - 1;
            $liste['eintraege'][$n] .= "\n" . $ohne;
            continue;
        }
        $liste_schliessen();
        $absatz[] = $ohne;
    }
    $absatz_schliessen();
    $liste_schliessen();

    return $bloecke;
}

/**
 * Zerlegt eine Textzeile in Abschnitte mit Auszeichnung.
 *
 * Ein nicht geschlossenes ** oder * gilt bis zum Zeilenende - das ist
 * nachsichtiger als ein Fehler und im PDF genauso wie im HTML.
 *
 * @return array<int, array{text: string, fett: bool, kursiv: bool}>
 */
function doc_markup_inline(string $text): array
{
    $teile = [];
    $puffer = '';
    $fett = false;
    $kursiv = false;
    $n = strlen($text);

    $flush = function () use (&$puffer, &$teile, &$fett, &$kursiv) {
        if ($puffer !== '') {
            $teile[] = ['text' => $puffer, 'fett' => $fett, 'kursiv' => $kursiv];
            $puffer = '';
        }
    };

    for ($i = 0; $i < $n; $i++) {
        $c = $text[$i];
        if ($c === '\\' && $i + 1 < $n && in_array($text[$i + 1], DOC_MARKUP_ESCAPEBAR, true)) {
            $puffer .= $text[$i + 1];
            $i++;
            continue;
        }
        if ($c === '*' && $i + 1 < $n && $text[$i + 1] === '*') {
            $flush();
            $fett = !$fett;
            $i++;
            continue;
        }
        if ($c === '*' || ($c === '_' && doc_markup_unterstrich_zaehlt($text, $i))) {
            $flush();
            $kursiv = !$kursiv;
            continue;
        }
        $puffer .= $c;
    }
    $flush();

    return $teile;
}

/**
 * Ein Unterstrich mitten im Wort (datei_name, max_mustermann) ist kein
 * Kursivzeichen - nur einer an einer Wortgrenze.
 */
function doc_markup_unterstrich_zaehlt(string $text, int $i): bool
{
    $davor = $i > 0 ? $text[$i - 1] : ' ';
    $danach = $i + 1 < strlen($text) ? $text[$i + 1] : ' ';
    $wort = static fn(string $z): bool => (bool) preg_match('/[\p{L}\p{N}]/u', $z) || ord($z) >= 0x80;
    return !($wort($davor) && $wort($danach));
}

/** HTML einer Zeile: jeder Text maskiert, nur <strong> und <em>. */
function doc_markup_inline_html(string $text): string
{
    $aus = '';
    foreach (doc_markup_inline($text) as $t) {
        $h = htmlspecialchars($t['text'], ENT_QUOTES, 'UTF-8');
        if ($t['kursiv']) $h = '<em>' . $h . '</em>';
        if ($t['fett'])   $h = '<strong>' . $h . '</strong>';
        $aus .= $h;
    }
    return $aus;
}

/**
 * Wandelt die Quelle in HTML.
 *
 * Ausgegeben werden ausschliesslich die Tags h2-h4, p, br, ul, ol, li,
 * strong, em und ein hr fuer den Seitenumbruch - Attribute nur als feste
 * Klasse. Alles, was aus der Quelle stammt, geht durch htmlspecialchars.
 */
function doc_markup_html(string $quelle): string
{
    $aus = '';
    foreach (doc_markup_bloecke($quelle) as $b) {
        switch ($b['typ']) {
            case 'h1':
            case 'h2':
            case 'h3':
                // Eine Stufe tiefer: die Seite hat schon ihre eigene h1.
                $stufe = (int) substr($b['typ'], 1) + 1;
                $aus .= '<h' . $stufe . '>' . doc_markup_inline_html($b['zeilen'][0]) . '</h' . $stufe . ">\n";
                break;
            case 'p':
                $aus .= '<p>' . implode("<br>\n", array_map('doc_markup_inline_html', $b['zeilen'])) . "</p>\n";
                break;
            case 'ul':
            case 'ol':
                $aus .= '<' . $b['typ'] . '>';
                foreach ($b['eintraege'] as $e) {
                    $aus .= '<li>' . implode('<br>', array_map('doc_markup_inline_html', explode("\n", $e))) . '</li>';
                }
                $aus .= '</' . $b['typ'] . ">\n";
                break;
            case 'umbruch':
                $aus .= "<hr class=\"doc-pagebreak\">\n";
                break;
        }
    }
    return $aus;
}

// ---------------------------------------------------------------------
// Platzhalter
// ---------------------------------------------------------------------

/**
 * Alle Platzhalter einer Quelle, in Reihenfolge des ersten Auftretens.
 * Ein maskiertes \{{ zaehlt nicht.
 *
 * @return array<int, string>
 */
function doc_platzhalter_finden(string $quelle): array
{
    preg_match_all('/(?<!\\\\)\{\{\s*([a-z][a-z0-9_]{0,40})\s*\}\}/', $quelle, $m);
    return array_values(array_unique($m[1]));
}

/**
 * Maskiert einen Wert, bevor er in die Quelle eingesetzt wird.
 *
 * Ein Firmenname mit Sternchen soll nicht kursiv werden, und eine
 * Adresszeile, die mit "- " beginnt, keine Aufzaehlung. Mehrzeilige
 * Werte (die Anschrift) bleiben mehrzeilig.
 */
function doc_markup_maskieren(string $wert): string
{
    $wert = str_replace(["\r\n", "\r"], "\n", $wert);
    $zeilen = [];
    foreach (explode("\n", $wert) as $z) {
        $z = trim($z);
        $z = strtr($z, ['\\' => '\\\\', '*' => '\\*', '_' => '\\_', '{' => '\\{', '}' => '\\}']);
        // Zeilenanfaenge, die einen Block einleiten wuerden.
        if (preg_match('/^(#|-|\d{1,3}[.)])/', $z)) {
            $z = '\\' . $z;
            // "\1." waere kein Escape - bei Ziffern den Punkt maskieren.
            $z = preg_replace('/^\\\\(\d{1,3})([.)])/', '$1\\\\$2', $z);
        }
        if ($z === '---') $z = '\\-\\-\\-';
        $zeilen[] = $z;
    }
    // Leerzeilen im Wert wuerden den Absatz zerreissen.
    return implode("\n", array_filter($zeilen, static fn($z) => $z !== ''));
}

/**
 * Ersetzt Platzhalter, fuer die ein Wert vorliegt. Die uebrigen bleiben
 * stehen - so sieht man, was noch fehlt.
 *
 * @param array<string, string> $werte
 */
function doc_platzhalter_ersetzen(string $quelle, array $werte): string
{
    // Eine Zeile, die nur aus einem leeren Platzhalter besteht, faellt ganz
    // weg - sonst risse sie eine Leerzeile in den Absatz (z. B. die
    // Ansprechpartner-Zeile bei Kunden ohne Firma).
    $quelle = (string) preg_replace_callback(
        '/^[ \t]*(?<!\\\\)\{\{\s*([a-z][a-z0-9_]{0,40})\s*\}\}[ \t]*\n/m',
        static fn($m) => (array_key_exists($m[1], $werte) && trim((string) $werte[$m[1]]) === '') ? '' : $m[0],
        $quelle
    );
    return preg_replace_callback(
        '/(?<!\\\\)\{\{\s*([a-z][a-z0-9_]{0,40})\s*\}\}/',
        static function ($m) use ($werte) {
            return array_key_exists($m[1], $werte)
                ? doc_markup_maskieren((string) $werte[$m[1]])
                : $m[0];
        },
        $quelle
    );
}

/**
 * Wendet die Wahlabschnitte einer Vorlage an.
 *
 * Eine Vorlage markiert optionale Abschnitte als [[name]] … [[/name]].
 * Gewaehlte Abschnitte bleiben (ohne Marken), die anderen verschwinden
 * samt Inhalt. Das passiert einmal beim Anlegen - im Editor stehen keine
 * Marken mehr.
 *
 * @param array<int, string> $gewaehlt
 */
function doc_vorlage_optionen_anwenden(string $quelle, array $gewaehlt): string
{
    $aus = preg_replace_callback(
        '/\[\[([a-z0-9_]+)\]\]\n?(.*?)\[\[\/\1\]\]\n?/s',
        static fn($m) => in_array($m[1], $gewaehlt, true) ? $m[2] : '',
        $quelle
    );
    // Durch entfernte Abschnitte entstandene Mehrfach-Leerzeilen.
    return preg_replace("/\n{3,}/", "\n\n", (string) $aus);
}
