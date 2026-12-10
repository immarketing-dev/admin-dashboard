<?php
/**
 * Test fuer die eigene Portal-Domain (includes/portal_domain.php).
 * Aufruf: php tools/test_portal_domain.php
 */
define('BASE_URL', 'https://admin.example.de');
define('MAIN_WEBSITE', 'https://example.de');
$GLOBALS['test_settings'] = [];
function setting(string $key, string $default = ''): string
{
    return $GLOBALS['test_settings'][$key] ?? $default;
}
require_once __DIR__ . '/../includes/portal_domain.php';

$checks = [];
$p = 'https://portal.example.de';
$e = fn(string $host, string $skript, string $m = 'GET', string $q = '') =>
    portal_domain_entscheidung($p, $host, $skript, $m, $q, 'https://example.de');

$checks['ohne Portal-Adresse aendert sich nichts']
    = portal_domain_entscheidung('', 'admin.example.de', 'portal.php', 'GET', 'token=abc') === ['ok'];
$checks['Portal auf der Portal-Domain erlaubt']   = $e('portal.example.de', 'portal.php') === ['ok'];
$checks['Downloads auf der Portal-Domain erlaubt'] = $e('portal.example.de', 'file.php') === ['ok'];
$checks['Termin-Datei auf der Portal-Domain erlaubt'] = $e('portal.example.de', 'event_ics.php') === ['ok'];
$checks['Login auf der Portal-Domain gesperrt']    = $e('portal.example.de', 'login.php') === ['404'];
$checks['Einstellungen auf der Portal-Domain gesperrt'] = $e('portal.example.de', 'settings.php', 'POST') === ['404'];
$checks['Schnittstelle auf der Portal-Domain gesperrt'] = $e('portal.example.de', 'api_leads.php') === ['404'];
$checks['Startseite der Portal-Domain -> Hauptseite']
    = $e('portal.example.de', 'index.php') === ['redirect', 'https://example.de'];
$checks['Dashboard mit Parametern bleibt gesperrt'] = $e('portal.example.de', 'index.php', 'GET', 'x=1') === ['404'];
$checks['Gross/Klein und Port egal'] = $e('Portal.Example.de:443', 'login.php') === ['404'];
$checks['alter Portal-Link wird umgeleitet']
    = $e('admin.example.de', 'portal.php', 'GET', 'token=abc123') === ['redirect', 'https://portal.example.de/portal?token=abc123'];
$checks['POST auf alte Adresse wird nicht umgeleitet'] = $e('admin.example.de', 'portal.php', 'POST', 'token=abc') === ['ok'];
$checks['Panel bleibt auf der Panel-Domain erreichbar'] = $e('admin.example.de', 'index.php') === ['ok'];

// Links
$GLOBALS['test_settings']['portal_url'] = 'https://portal.example.de/';
$checks['Link nutzt die Portal-Adresse'] = portal_link('tok en', 'support') === 'https://portal.example.de/portal?token=tok+en#support';
$GLOBALS['test_settings']['portal_url'] = '';
$checks['ohne Portal-Adresse: Panel-Adresse'] = portal_link('abc') === 'https://admin.example.de/portal?token=abc';
$GLOBALS['test_settings']['portal_url'] = 'https://admin.example.de';
$checks['Panel-Domain als Portal-Adresse wird ignoriert'] = portal_url_eingestellt() === '';
$GLOBALS['test_settings']['portal_url'] = 'kein-link';
$checks['ungueltige Adresse wird ignoriert'] = portal_url_eingestellt() === '';

$fail = 0;
foreach ($checks as $name => $ok) {
    echo ($ok ? 'PASS' : 'FAIL') . "  $name\n";
    if (!$ok) $fail = 1;
}
echo $fail === 0 ? 'OK: ' . count($checks) . " Pruefungen bestanden.\n" : "FEHLGESCHLAGEN.\n";
exit($fail);
