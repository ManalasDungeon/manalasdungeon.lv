<?php
declare(strict_types=1);

/**
 * IP-osoitteen tiiviste pyyntörajoja varten: HMAC-SHA256 salaisella avaimella, joka luodaan kerran
 * kotihakemistoon verkkojuuren ulkopuolelle (.manala_ip_suola, oikeudet 600). Avain ei ole repossa, joten
 * tiivisteestä ei voi kokeilemalla selvittää osoitetta. $kaytto erottaa käyttökohteet (vieraskirja, palaute, csp).
 */
function ip_tiiviste(string $kaytto, ?string $ip = null): string
{
    return hash_hmac('sha256', $kaytto . '|' . ($ip ?? (string) ($_SERVER['REMOTE_ADDR'] ?? '')), ip_suola());
}

/** Salainen avain ip_tiiviste():lle; luodaan ensimmäisellä käytöllä (rinnakkaiset pyynnöt: x-tila, voittaja kirjoittaa). */
function ip_suola(): string
{
    static $suola = null;
    if ($suola !== null) {
        return $suola;
    }
    $koti = dirname(__DIR__, 2);                         // kotihakemisto: verkkojuuren yläpuolella
    $tiedosto = (is_dir($koti) && is_writable($koti) ? $koti : sys_get_temp_dir()) . '/.manala_ip_suola';
    $s = @file_get_contents($tiedosto);
    if (!is_string($s) || strlen(trim($s)) < 32) {
        $uusi = bin2hex(random_bytes(32));
        $fp = @fopen($tiedosto, 'x');                       // vain jos tiedostoa ei vielä ole
        if ($fp !== false) {
            fwrite($fp, $uusi);
            fclose($fp);
            @chmod($tiedosto, 0600);
        }
        $s = @file_get_contents($tiedosto);
        if (!is_string($s) || strlen(trim($s)) < 32) {
            $s = $uusi;                                     // ei kirjoitusoikeutta: avain vain tämän pyynnön ajan
        }
    }
    return $suola = trim($s);
}
