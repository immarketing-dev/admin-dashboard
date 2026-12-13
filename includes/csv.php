<?php
/**
 * Gemeinsames fuer die CSV-Exporte (Finanzen, Belegarchiv, Stundenzettel).
 *
 * Formel-Injection: Excel, LibreOffice und Google Sheets fuehren eine
 * Zelle, die mit "=", "+", "-" oder "@" beginnt, als Formel aus. Viele
 * der exportierten Werte stammen nicht vom Verwalter - der Kundenname
 * kommt aus dem Portal-Profil, Titel und Notizen aus Formularen. Ein Name
 * wie =HYPERLINK("https://…";"Rechnung") landete bisher unveraendert in
 * der Datei, die an die Buchhaltung geht.
 */

/**
 * Entschaerft eine einzelne Zelle.
 *
 * Ein vorangestellter Apostroph zeigt Tabellenprogrammen "Text" an und
 * wird dort nicht angezeigt. Reine Zahlen bleiben unangetastet: ein
 * negativer Betrag wie "-12,50" ist keine Formel, und mit Apostroph
 * liesse er sich nicht mehr summieren.
 */
function csv_zelle($wert)
{
    if (!is_string($wert) || $wert === '') {
        return $wert;
    }
    if (preg_match('/^-?\d+(?:[.,]\d+)?$/', $wert)) {
        return $wert;
    }
    if (preg_match('/^[=+\-@\t\r]/', $wert)) {
        return "'" . $wert;
    }
    return $wert;
}

/** Entschaerft jede Zelle einer Zeile. */
function csv_zeile(array $zeile): array
{
    return array_map('csv_zelle', $zeile);
}
