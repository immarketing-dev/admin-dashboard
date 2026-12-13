<?php
/**
 * Umschaltbare Ansichten für Listenseiten (Karten oder Liste).
 *
 * tasks.php und contacts.php kannten nur Karten. Bei zwanzig Projekten
 * oder hundert Kontakten heißt das: viel Scrollen, und kein Überblick auf
 * einen Blick. Die Listenansicht zeigt dieselben Datensätze als Tabelle.
 *
 * Die Wahl bleibt erhalten, und zwar in einem Cookie und nicht im
 * Browserspeicher: der Server muss beim ersten Aufbau wissen, welche
 * Ansicht er rendert. Sonst stünde erst die Kartenansicht da und spränge
 * nach dem Laden um.
 *
 * Eine Wahl in der Adresse (?view=list) geht vor und wird gespeichert.
 */

require_once __DIR__ . '/filter_state.php';

/** Die Ansichten, die es gibt, in der Reihenfolge des Umschalters. */
function ansicht_arten(): array
{
    return [
        'cards' => ['icon' => 'bi-grid-3x2-gap', 'label' => t('Karten')],
        'list'  => ['icon' => 'bi-list-ul',      'label' => t('Liste')],
    ];
}

/**
 * Die gültige Ansicht einer Seite: aus der Adresse, sonst aus dem
 * Cookie, sonst Karten.
 *
 * @param string $seite Schlüssel wie in filter_params(), z. B. 'tasks'
 */
function ansicht_lesen(string $seite): string
{
    $arten  = ansicht_arten();
    $cookie = 'ansicht_' . preg_replace('/[^a-z]/', '', $seite);

    $wahl = $_GET['view'] ?? null;
    if (is_string($wahl) && isset($arten[$wahl])) {
        // Ein Jahr, nur über HTTP lesbar (kein Skript braucht ihn),
        // und Lax: der Wert ist eine Vorliebe, kein Geheimnis.
        if (!headers_sent()) {
            setcookie($cookie, $wahl, [
                'expires'  => time() + 365 * 86400,
                'path'     => '/',
                'httponly' => true,
                'samesite' => 'Lax',
                'secure'   => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
            ]);
        }
        $_COOKIE[$cookie] = $wahl;
        return $wahl;
    }

    $gespeichert = $_COOKIE[$cookie] ?? null;
    return is_string($gespeichert) && isset($arten[$gespeichert]) ? $gespeichert : 'cards';
}

/**
 * Der Umschalter als Knopfgruppe. Die Links behalten die eingestellten
 * Filter (filter_current), damit ein Wechsel der Ansicht nicht die Suche
 * verwirft.
 *
 * Gibt eine Zeichenkette zurück, weil die Seiten ihn in $header_actions
 * einsetzen, das selbst eine Zeichenkette ist.
 */
function ansicht_umschalter(string $seite, string $aktiv): string
{
    $filter = filter_current($seite);
    $html   = '<div class="btn-group btn-group-sm view-switch" role="group" aria-label="' . te('Ansicht') . '">';
    foreach (ansicht_arten() as $art => $a) {
        $ziel  = $seite . '?' . http_build_query(array_merge($filter, ['view' => $art]));
        $an    = $art === $aktiv;
        $label = $a['label'];
        $html .= '<a href="' . htmlspecialchars($ziel, ENT_QUOTES) . '"'
               . ' class="btn ' . ($an ? 'btn-primary' : 'btn-outline-primary') . '"'
               . ($an ? ' aria-current="true"' : '')
               . ' title="' . htmlspecialchars(t('Ansicht: %s', $label), ENT_QUOTES) . '">'
               . '<i class="bi ' . $a['icon'] . '"></i> <span class="btn-label">' . htmlspecialchars($label) . '</span></a>';
    }
    return $html . '</div>';
}
