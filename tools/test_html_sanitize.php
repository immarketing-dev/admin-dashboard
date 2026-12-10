<?php
/**
 * Test fuer html_bereinigen() (Wiki-Inhalte, XSS).
 * Aufruf: php tools/test_html_sanitize.php
 */
require_once __DIR__ . '/../includes/html_sanitize.php';

$checks = [];
$b = 'html_bereinigen';

$checks['script faellt samt Inhalt weg']   = strpos($b('<p>a</p><script>alert(1)</script>'), 'alert') === false;
$checks['onerror wird entfernt']           = stripos($b('<img src="x.png" onerror="alert(1)">'), 'onerror') === false;
$checks['javascript:-Link wird entfernt']  = stripos($b('<a href="javascript:alert(1)">x</a>'), 'javascript') === false;
$checks['getarntes javascript: entfernt']  = stripos($b("<a href=\"java\tscript:alert(1)\">x</a>"), 'script:') === false;
$checks['data:text/html entfernt']         = stripos($b('<a href="data:text/html,<b>x</b>">x</a>'), 'data:') === false;
$checks['svg faellt weg']                  = stripos($b('<svg onload="alert(1)"><circle/></svg>ok'), 'svg') === false;
$checks['iframe faellt weg']               = stripos($b('<iframe src="https://evil"></iframe>'), 'iframe') === false;
$checks['style-Attribut faellt weg']       = stripos($b('<p style="background:url(x)">a</p>'), 'style') === false;
$checks['Kommentar faellt weg']            = strpos($b('<p>a<!-- <script> --></p>'), '<!--') === false;
$checks['unbekanntes Tag: Inhalt bleibt']  = $b('<foo>Text</foo>') === 'Text';

$checks['Formatierung bleibt']   = $b('<p><strong>fett</strong> <em>kursiv</em></p>') === '<p><strong>fett</strong> <em>kursiv</em></p>';
$checks['https-Link bleibt']     = strpos($b('<a href="https://example.org">x</a>'), 'href="https://example.org"') !== false;
$checks['mailto bleibt']         = strpos($b('<a href="mailto:a@b.de">x</a>'), 'mailto:') !== false;
$checks['relativer Link bleibt'] = strpos($b('<a href="wiki?q=x">x</a>'), 'href="wiki?q=x"') !== false;
$checks['Code-Klasse bleibt']    = strpos($b('<pre><code class="language-php">$a = 1;</code></pre>'), 'class="language-php"') !== false;
$checks['Tabelle bleibt']        = strpos($b('<table><tbody><tr><td colspan="2">x</td></tr></tbody></table>'), 'colspan="2"') !== false;
$checks['Umlaute bleiben']       = $b('<p>Größe äöü</p>') === '<p>Größe äöü</p>';
$checks['target _blank bekommt noopener']
    = strpos($b('<a href="https://x.de" target="_blank">x</a>'), 'noopener') !== false;
$checks['leerer Inhalt bleibt leer'] = $b('') === '' && $b(null) === '';

$fail = 0;
foreach ($checks as $name => $ok) {
    echo ($ok ? 'PASS' : 'FAIL') . "  $name\n";
    if (!$ok) $fail = 1;
}
echo $fail === 0 ? 'OK: ' . count($checks) . " Pruefungen bestanden.\n" : "FEHLGESCHLAGEN.\n";
exit($fail);
