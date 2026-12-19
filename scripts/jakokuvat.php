<?php
/**
 * Piirtää sivujen jakokuvat (Open Graph, 1200 × 630) repon og/-kansioon.
 * Kuvat jaetaan GitHubin kautta (JK_ULKOINEN), koska LinkedInin kuvanhaku ei tavoita sivuston palvelinta.
 * Aja aina, kun kortin teksti tai ulkoasu muuttuu:  php scripts/jakokuvat.php
 * PHPUnit tarkistaa, että jokaiselle kortille on ajantasainen kuva.
 * Vanhentuneet kuvat (eri tunniste) poistetaan repon kansiosta.
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit;
}
$juuri = dirname(__DIR__);
define('PK_CONFIG_FILE', $juuri . '/passkey/config.example.php');
require $juuri . '/includes/bootstrap.php';
require_once $juuri . '/includes/tapaukset.php';

if (!function_exists('imagettftext')) {
    fwrite(STDERR, "PHP GD + FreeType puuttuu\n");
    exit(1);
}
$dir = $juuri . '/og';
if (!is_dir($dir)) {
    mkdir($dir, 0755, true);
}
$pidetaan = [];
$uusia = 0;
foreach (jakokuva_sivut() as $s) {
    foreach (SITE_LANGS as $lang) {
        $c = jakokuva_sivu($s, $lang);
        $n = jakokuva_nimi($s, $lang);
        if ($c === null || $n === null) {
            continue;
        }
        $pidetaan[$n] = true;
        if (!is_file("$dir/$n")) {
            file_put_contents("$dir/$n", jakokuva_png($c));
            echo "+ og/$n\n";
            $uusia++;
        }
    }
}
$pois = 0;
foreach (glob("$dir/*.png") ?: [] as $f) {
    if (!isset($pidetaan[basename($f)]) && !str_starts_with(basename($f), 'zina-')) {
        unlink($f);
        echo '- og/' . basename($f) . "\n";
        $pois++;
    }
}
echo count($pidetaan) . " korttia, $uusia uutta, $pois poistettu\n";
