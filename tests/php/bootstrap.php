<?php
/**
 * PHPUnit-testien alustus: ladataan sivuston omat funktiot ilman tietokantaa ja ilman palvelinta.
 * Passkey-kirjasto käyttää asetusten mallitiedostoa (oikea passkey/config.php ei ole versionhallinnassa).
 */
declare(strict_types=1);

$juuri = dirname(__DIR__, 2);
define('PK_CONFIG_FILE', $juuri . '/passkey/config.example.php');

require $juuri . '/includes/bootstrap.php';
require $juuri . '/includes/zinas.php';
require $juuri . '/includes/tilasto.php';
require_once $juuri . '/includes/henkilo.php';   // bootstrap.php lataa jo (rakenteinen data)
require $juuri . '/passkey/lib.php';
require __DIR__ . '/tests/Cbor.php';
