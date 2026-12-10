<?php
/**
 * Eigene Adresse fuer das Kundenportal (z. B. portal.example.de).
 *
 * Panel und Portal liegen im selben Verzeichnis. Ist in den
 * Einstellungen eine Portal-Adresse hinterlegt und zeigt die Subdomain
 * auf dieses Verzeichnis, dann gilt:
 *
 *   - Alle Portal-Links (Einladung, QR-Code, Benachrichtigungen,
 *     Ticket-Antworten) zeigen auf die Portal-Adresse.
 *   - Auf der Portal-Domain sind nur die Seiten fuer Kunden erreichbar.
 *     Anmeldung, Dashboard und Einstellungen antworten dort mit 404 -
 *     ein Kunde sieht die Verwaltung nie.
 *   - Alte Links auf der Panel-Domain (bereits verschickte Mails,
 *     gedruckte QR-Codes) werden dauerhaft auf die Portal-Adresse
 *     umgeleitet.
 *
 * Ohne Portal-Adresse aendert sich nichts. In der Demo ebenfalls nicht.
 */

/** Skripte, die auf der Portal-Domain erreichbar sind. */
const PORTAL_DOMAIN_SKRIPTE = ['portal.php', 'file.php', 'event_ics.php'];

/** BASE_URL, falls definiert (Tests und Werkzeuge laden config.php nicht). */
function panel_basis_url(): string
{
    return defined('BASE_URL') ? (string) BASE_URL : '';
}

/** Die eingetragene Portal-Adresse ohne Schraegstrich am Ende, sonst ''. */
function portal_url_eingestellt(): string
{
    if (function_exists('demo_mode') && demo_mode()) return '';
    $url = rtrim(trim(setting('portal_url', '')), '/');
    if (!preg_match('#^https?://[^/\s]+#i', $url)) return '';
    // Dieselbe Domain wie das Panel waere eine Selbstaussperrung: die
    // Weiche lieferte dann fuer jede Verwaltungsseite 404.
    $panel = panel_basis_url();
    if ($panel !== '' && host_normalisieren((string) parse_url($url, PHP_URL_HOST))
                      === host_normalisieren((string) parse_url($panel, PHP_URL_HOST))) {
        return '';
    }
    return $url;
}

/** Grundadresse fuer Portal-Links: Portal-Adresse, sonst die des Panels. */
function portal_basis(): string
{
    $eigen = portal_url_eingestellt();
    if ($eigen !== '') return $eigen;
    if (panel_basis_url() !== '') return panel_basis_url();
    // Rueckfall fuer eine .env ohne BASE_URL: aus der Anfrage ableiten.
    $proto = (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off') ? 'https' : 'http';
    return $proto . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost')
         . rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '')), '/');
}

/** Vollstaendiger Zugangslink eines Kunden. */
function portal_link(string $token, string $anker = ''): string
{
    return portal_basis() . '/portal?token=' . urlencode($token) . ($anker !== '' ? '#' . $anker : '');
}

/** Hostname ohne Port, klein geschrieben. */
function host_normalisieren(string $host): string
{
    $host = strtolower(trim($host));
    if (str_starts_with($host, '[')) return $host;          // IPv6 bleibt, wie es ist
    return preg_replace('/:\d+$/', '', $host) ?? $host;
}

/**
 * Entscheidet, was mit der Anfrage passiert. Rein, ohne Ausgabe - damit
 * testbar. Rueckgabe: ['ok'] | ['404'] | ['redirect', url]
 */
function portal_domain_entscheidung(string $portal_url, string $host, string $skript,
                                    string $methode, string $query, string $hauptseite = ''): array
{
    if ($portal_url === '' || $host === '') return ['ok'];
    $portal_host = host_normalisieren((string) parse_url($portal_url, PHP_URL_HOST));
    if ($portal_host === '') return ['ok'];
    $host = host_normalisieren($host);

    if ($host === $portal_host) {
        if (in_array($skript, PORTAL_DOMAIN_SKRIPTE, true)) return ['ok'];
        // Startseite der Portal-Domain: freundlich zur Hauptseite statt 404.
        if ($skript === 'index.php' && $methode === 'GET' && $query === '' && $hauptseite !== '') {
            return ['redirect', $hauptseite];
        }
        return ['404'];
    }

    // Panel-Domain: alte Portal-Links weiterleiten. Nur GET/HEAD - ein 301
    // auf POST verliert den Inhalt (siehe .htaccess).
    if ($skript === 'portal.php' && in_array($methode, ['GET', 'HEAD'], true)) {
        return ['redirect', $portal_url . '/portal' . ($query !== '' ? '?' . $query : '')];
    }
    return ['ok'];
}

/** Wird aus config.php bei jeder Web-Anfrage aufgerufen. */
function portal_domain_weiche(): void
{
    if (PHP_SAPI === 'cli' || empty($_SERVER['HTTP_HOST'])) return;
    $portal_url = portal_url_eingestellt();
    if ($portal_url === '') return;

    $e = portal_domain_entscheidung(
        $portal_url,
        (string) $_SERVER['HTTP_HOST'],
        basename((string) ($_SERVER['SCRIPT_NAME'] ?? '')),
        strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')),
        (string) ($_SERVER['QUERY_STRING'] ?? ''),
        rtrim(setting('main_website', defined('MAIN_WEBSITE') ? MAIN_WEBSITE : ''), '/')
    );

    if ($e[0] === 'redirect') {
        header('Location: ' . $e[1], true, 301);
        exit();
    }
    if ($e[0] === '404') {
        http_response_code(404);
        header('Content-Type: text/plain; charset=utf-8');
        echo 'Not Found';
        exit();
    }
}
