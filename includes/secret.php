<?php
/**
 * Verschlüsselung für Zugangsdaten, die in der Datenbank liegen müssen.
 *
 * Bisher stand jedes Passwort in der .env. Das Mailpostfach wird aber in
 * den Einstellungen gepflegt, also in `settings` - und `settings` landet
 * in jeder Datensicherung (backup.php) und in jedem SQL-Export. Ein
 * Klartextpasswort dort wäre genau die Stelle, die bei einer verlorenen
 * Sicherung weh tut.
 *
 * Der Schlüssel steht deshalb NICHT in der Datenbank, sondern als
 * APP_KEY in der .env. Wer nur die Sicherung hat, hat nur Chiffrat.
 *
 * Verfahren: AES-256-GCM über openssl. sodium wäre die erste Wahl,
 * fehlt aber auf manchen Installationen; openssl ist ohnehin Pflicht,
 * weil SMTP und IMAP über TLS laufen. Ein einziger Codepfad ist
 * leichter zu prüfen als zwei.
 *
 * Format: "v1:" . base64(iv[12] . tag[16] . chiffrat)
 */

const SECRET_PRAEFIX = 'v1:';

/** Der Rohschlüssel (32 Byte) oder null, wenn APP_KEY fehlt/ungültig ist. */
function secret_schluessel(): ?string
{
    $roh = function_exists('env') ? (string) env('APP_KEY', '') : (string) getenv('APP_KEY');
    $roh = trim($roh);
    if (strpos($roh, 'base64:') === 0) {
        $roh = substr($roh, 7);
    }
    $bin = base64_decode($roh, true);
    // Ein zu kurzer Schlüssel ist ein Konfigurationsfehler, kein
    // Schlüssel - lieber verweigern als schwach verschlüsseln.
    if ($bin === false || strlen($bin) !== 32) {
        return null;
    }
    return $bin;
}

function secret_key_vorhanden(): bool
{
    return secret_schluessel() !== null;
}

/** Eine frische Zeile für die .env: base64 aus 32 Zufallsbytes. */
function secret_key_erzeugen(): string
{
    return base64_encode(random_bytes(32));
}

/** Wirft RuntimeException, wenn kein Schlüssel da ist - nie still im Klartext speichern. */
function secret_encrypt(string $klar): string
{
    $key = secret_schluessel();
    if ($key === null) {
        throw new RuntimeException('APP_KEY fehlt oder ist ungültig.');
    }
    $iv  = random_bytes(12);
    $tag = '';
    $chiffre = openssl_encrypt($klar, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag, '', 16);
    if ($chiffre === false) {
        throw new RuntimeException('Verschlüsselung fehlgeschlagen.');
    }
    return SECRET_PRAEFIX . base64_encode($iv . $tag . $chiffre);
}

/** null bei falschem Schlüssel, manipuliertem oder fremdem Format. */
function secret_decrypt(string $chiffre): ?string
{
    $key = secret_schluessel();
    if ($key === null || strpos($chiffre, SECRET_PRAEFIX) !== 0) {
        return null;
    }
    $bin = base64_decode(substr($chiffre, strlen(SECRET_PRAEFIX)), true);
    if ($bin === false || strlen($bin) < 28) {
        return null;
    }
    $klar = openssl_decrypt(substr($bin, 28), 'aes-256-gcm', $key, OPENSSL_RAW_DATA, substr($bin, 0, 12), substr($bin, 12, 16));
    return $klar === false ? null : $klar;
}
