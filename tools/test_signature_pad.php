<?php
/**
 * Startet den JS-Test des Zeichenfelds (tools/test_signature_pad.js).
 * Aufruf: php tools/test_signature_pad.php
 *
 * Die Logik des Zeichenfelds ist JavaScript; dieser Wrapper haengt sie in
 * tools/check.sh ein. Ohne Node wird der Test uebersprungen (mit
 * Hinweis) - die PHP-Seite der Unterschrift pruefen test_signature_image
 * und test_documents unabhaengig davon.
 */
$node = trim((string) shell_exec(PHP_OS_FAMILY === 'Windows' ? 'where node 2>NUL' : 'command -v node 2>/dev/null'));
if ($node === '') {
    echo "UEBERSPRUNGEN: node nicht gefunden - JS-Test des Zeichenfelds nicht ausgefuehrt.\n";
    exit(0);
}
$skript = __DIR__ . '/test_signature_pad.js';
passthru('node ' . escapeshellarg($skript), $code);
exit($code);
