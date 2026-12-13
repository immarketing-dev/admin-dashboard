<?php
/**
 * Prueft die Faelle, die check_output_escaping.php nicht sieht: Werte in
 * JavaScript innerhalb eines HTML-Attributs, und Variablen, die direkt aus
 * der Adresszeile kommen.
 *
 * Gefunden wurden so (alle behoben):
 *   - onclick='f(<?= json_encode($x, JSON_HEX_TAG|JSON_HEX_APOS) ?>)':
 *     der Browser decodiert Entities im Attribut, bevor JavaScript den
 *     Text sieht. Ein "&quot;" im Wert wird zu " und beendet den String.
 *     Betroffen waren Projekte, Kontakte, Rechnungen und - von jedem
 *     Besucher des Kontaktformulars aus - die Anfragen auf dem Dashboard.
 *   - onclick="f('<?= htmlspecialchars($name, ENT_QUOTES) ?>')": dasselbe
 *     in gruen - &#039; wird im Attribut wieder zu ' und beendet den
 *     JS-String (contacts.php, Kundenname aus dem Portal).
 *   - finances.php gab $filter_month = $_GET['month'] roh in Links aus.
 *
 * Drei Regeln:
 *   1. json_encode() mit JSON_HEX_TAG oder JSON_HEX_APOS - also fuer HTML
 *      gedacht - traegt auch JSON_HEX_QUOT und JSON_HEX_AMP.
 *   2. Kein htmlspecialchars() unmittelbar in einem JS-String eines
 *      on...-Attributs. Richtig ist json_encode() mit allen vier Flags.
 *   3. Eine Variable, die direkt aus $_GET/$_REQUEST/$_COOKIE stammt,
 *      wird nicht roh ausgegeben (<?= $var ?>).
 *
 * Aufruf: php tools/check_attr_escaping.php
 */

chdir(dirname(__DIR__));
$dateien = array_merge(glob('*.php'), glob('includes/*.php'), glob('api/*.php'));
$funde = [];

foreach ($dateien as $datei) {
    $code   = (string) file_get_contents($datei);
    $zeilen = preg_split('/\R/', $code);

    // ── Regel 1 ──────────────────────────────────────────────────────
    // Ueber den ganzen Text, damit auch umbrochene Aufrufe zaehlen.
    if (preg_match_all('/json_encode\s*\((?:[^()]|\((?:[^()]|\([^()]*\))*\))*\)/', $code, $m, PREG_OFFSET_CAPTURE)) {
        foreach ($m[0] as [$aufruf, $pos]) {
            if (!preg_match('/JSON_HEX_(TAG|APOS)/', $aufruf)) continue;
            if (strpos($aufruf, 'JSON_HEX_QUOT') !== false && strpos($aufruf, 'JSON_HEX_AMP') !== false) continue;
            $funde[] = [$datei, substr_count(substr($code, 0, $pos), "\n") + 1, 'json_encode ohne JSON_HEX_QUOT|JSON_HEX_AMP'];
        }
    }

    // ── Regel 2 ──────────────────────────────────────────────────────
    foreach ($zeilen as $nr => $z) {
        if (preg_match('/\bon[a-z]+\s*=\s*"[^"]*\'\s*<\?(=|php\s+echo)\s*htmlspecialchars\s*\(/i', $z)) {
            $funde[] = [$datei, $nr + 1, 'htmlspecialchars in einem JS-String eines on...-Attributs'];
        }
    }

    // ── Regel 3 ──────────────────────────────────────────────────────
    // Erfasst wird die ganze Anweisung: eine Umwandlung in eine Zahl
    // ((int), (float), intval) macht den Wert harmlos.
    preg_match_all('/(\$\w+)\s*=\s*((?:isset\s*\(\s*)?\$_(?:GET|REQUEST|COOKIE)\s*\[[^;]*);/', $code, $m, PREG_SET_ORDER);
    $roh = [];
    foreach ($m as $treffer) {
        if (preg_match('/\((int|integer|float)\)|\bintval\s*\(/', $treffer[2])) continue;
        $roh[$treffer[1]] = true;
    }
    foreach (array_keys($roh) as $var) {
        $muster = '/<\?=\s*' . preg_quote($var, '/') . '\s*;?\s*\?>/';
        foreach ($zeilen as $nr => $z) {
            if (preg_match($muster, $z)) {
                $funde[] = [$datei, $nr + 1, "$var stammt aus der Anfrage und wird roh ausgegeben"];
            }
        }
    }
}

echo "=== Pruefung: Werte in Attributen und aus der Adresszeile ===\n";
if (!$funde) {
    echo 'OK: ' . count($dateien) . " Dateien geprueft.\n";
    exit(0);
}
foreach ($funde as [$datei, $zeile, $was]) {
    echo "FEHLER: $datei:$zeile - $was\n";
}
echo "\nFEHLGESCHLAGEN: " . count($funde) . " Fundstelle(n).\n"
   . "  JSON fuer HTML: JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_HEX_AMP.\n"
   . "  Werte aus \$_GET: htmlspecialchars() bzw. rawurlencode() in Links.\n";
exit(1);
