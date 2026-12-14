<?php
/**
 * Gallerian testit (galleria/): sijainti ja kamera EXIFistä ja Takeoutin JSONista, GPS:n poisto
 * julkaistuista kuvista, tietojen täydennys uudelleentuonnissa ja ylläpidon passkey-vaatimus.
 *
 * Omana prosessinaan, koska galleriassa ja sivustossa on samannimisiä funktioita (h, start_session).
 * Galleria kopioidaan väliaikaiskansioon, joten oikeaan data/- tai media/-kansioon ei kosketa.
 *     php tests/galleria/galleria_testit.php
 */
declare(strict_types=1);
ob_start();                                        // istunto alkaa vasta testien aikana: tulostus puskuriin

$juuri = dirname(__DIR__, 2);
$fix   = $juuri . '/tests/fixtures/galleria';
$tmp   = sys_get_temp_dir() . '/galleria_testi_' . bin2hex(random_bytes(4));

function kopioi(string $from, string $to): void
{
    @mkdir($to, 0755, true);
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($from, FilesystemIterator::SKIP_DOTS),
                 RecursiveIteratorIterator::SELF_FIRST) as $f) {
        $dest = $to . '/' . substr($f->getPathname(), strlen($from) + 1);
        $f->isDir() ? @mkdir($dest, 0755, true) : copy($f->getPathname(), $dest);
    }
}
function poista(string $dir): void
{
    if (!is_dir($dir)) return;
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
                 RecursiveIteratorIterator::CHILD_FIRST) as $f) {
        $f->isDir() && !$f->isLink() ? rmdir($f->getPathname()) : unlink($f->getPathname());
    }
    rmdir($dir);
}

kopioi($juuri . '/galleria', $tmp . '/galleria');
symlink($juuri . '/passkey', $tmp . '/passkey');            // galleria käyttää sivuston passkey-istuntoa
foreach (glob($tmp . '/galleria/data/*.json') ?: [] as $j) unlink($j);
define('PK_CONFIG_FILE', $juuri . '/passkey/config.example.php');

require $tmp . '/galleria/lib/bootstrap.php';
require APP_ROOT . '/lib/image.php';
require APP_ROOT . '/lib/import.php';

$ok = 0; $virheet = [];
function testaa(string $nimi, bool $tulos, string $lisa = ''): void
{
    global $ok, $virheet;
    if ($tulos) { $ok++; echo "  ✓ $nimi\n"; }
    else { $virheet[] = $nimi; echo "  ✗ $nimi" . ($lisa !== '' ? "  → $lisa" : '') . "\n"; }
}

try {
    echo "SIJAINTI JA KAMERA\n";
    testaa('GPS-rationaaliluvut asteiksi', abs(gps_coord(['57/1', '37/1', '121/4'], 'N') - 57.6250694) < 1e-6);
    testaa('eteläinen ja läntinen negatiivisiksi', gps_coord(['10/1', '30/1', '0/1'], 'S') === -10.5 && gps_coord(['3/1', '0/1'], 'W') === -3.0);
    testaa('rikkinäinen GPS hylätään', gps_coord(['x', '1/0'], 'N') === null && gps_coord(null, 'N') === null);
    testaa('pyöristys 3 desimaaliin (~100 m)', geo_clean(57.6250694, 24.3839472) === [57.625, 24.384]);
    testaa('0,0 ja rajojen ylitys hylätään', geo_clean(0, 0) === null && geo_clean(91, 10) === null && geo_clean('a', 1) === null);
    testaa('kameran nimi ilman toistoa', camera_name('Canon', 'Canon EOS 80D') === 'Canon EOS 80D' && camera_name('Apple', 'iPhone 13') === 'Apple iPhone 13');
    testaa('kameran nimestä outo sisältö pois', camera_name('<script>', 'x') === '' && camera_name('', '') === '');
    $m = img_exif_meta($fix . '/gps.jpg');
    testaa('EXIF: sijainti ja kamera luetaan', ($m['geo'] ?? null) === [57.625, 24.384] && ($m['camera'] ?? '') === 'Apple iPhone 13', json_encode($m));
    testaa('EXIF: kuva ilman sijaintia', img_exif_meta($fix . '/ei_gps.jpg') === []);

    echo "TUONTI\n";
    $r = photo_ingest($fix . '/gps.jpg', 'gps.jpg', []);
    testaa('kuva lisätään', $r['status'] === 'added', json_encode($r));
    $p = photos_all()[$r['id']] ?? [];
    testaa('sijainti ja kamera tallentuvat ylläpidon tietoihin', ($p['geo'] ?? null) === [57.625, 24.384] && ($p['camera'] ?? '') === 'Apple iPhone 13');
    $julkiset = file_get_contents(media_path($p, 'l')) . file_get_contents(media_path($p, 't'));
    testaa('julkaistuissa kuvissa ei EXIFiä eikä GPS:ää', !str_contains($julkiset, 'Exif') && !str_contains($julkiset, 'GPS'));

    // Tietojen päivitysajo: sijainti puuttuu, sama kuva tuodaan uudelleen Takeoutin tiedoilla
    store_update('photos', function (array &$ps) use ($r) { unset($ps[$r['id']]['geo']); $ps[$r['id']]['camera'] = ''; });
    $r2 = photo_ingest($fix . '/gps.jpg', 'gps.jpg', ['geo' => [57.6, 24.4]]);
    $p = photos_all()[$r['id']];
    testaa('uudelleentuonti täydentää puuttuvat tiedot', $r2['status'] === 'updated' && $p['geo'] === [57.6, 24.4] && $p['camera'] === 'Apple iPhone 13', json_encode($r2));
    $r3 = photo_ingest($fix . '/gps.jpg', 'gps.jpg', ['geo' => [1.0, 1.0]]);
    testaa('olemassa olevaa sijaintia ei ylikirjoiteta', $r3['status'] === 'duplicate' && photos_all()[$r['id']]['geo'] === [57.6, 24.4]);
    testaa('kuvia on edelleen yksi', count(photos_all()) === 1);

    // Google Takeout: albumikansio, kuva ja sen JSON, jossa sijainti (geoData) ja kuvausaika
    @mkdir(IMPORT_DIR . '/Takeout/Google Photos/Vitrupe 2026', 0755, true);
    $dir = IMPORT_DIR . '/Takeout/Google Photos/Vitrupe 2026';
    copy($fix . '/ei_gps.jpg', $dir . '/IMG_0001.jpg');
    file_put_contents($dir . '/IMG_0001.jpg.supplemental-metadata.json', json_encode([
        'title' => 'IMG_0001.jpg', 'description' => 'Rīts pie jūras',
        'photoTakenTime' => ['timestamp' => '1792059653'],
        'geoData' => ['latitude' => 57.6251, 'longitude' => 24.3839, 'altitude' => 0.0],
        'geoDataExif' => ['latitude' => 0.0, 'longitude' => 0.0],
    ]));
    file_put_contents($dir . '/metadata.json', json_encode(['title' => 'Vitrupe 2026']));
    $s = import_step(true, '');
    $uusi = array_values(array_filter(photos_all(), fn($x) => ($x['name'] ?? '') === 'IMG_0001.jpg'))[0] ?? [];
    testaa('Takeout: kuva tuodaan', ($s['added'] ?? 0) === 1, json_encode($s));
    testaa('Takeout: sijainti JSONista', ($uusi['geo'] ?? null) === [57.625, 24.384], json_encode($uusi['geo'] ?? null));
    testaa('Takeout: kuvateksti ja kuvausaika JSONista', ($uusi['caption'] ?? '') === 'Rīts pie jūras' && ($uusi['taken'] ?? 0) === 1792059653);
    $alb = albums_all()[$uusi['album'] ?? ''] ?? [];
    testaa('Takeout: albumikansiosta albumi', ($alb['name'] ?? '') === 'Vitrupe 2026');

    echo "YLLÄPITO\n";
    $_SESSION = [];
    testaa('ylläpito vaatii passkey-kirjautumisen', is_admin() === false);
    $_SESSION['pk_auth'] = ['at' => time(), 'last' => time()];
    testaa('passkey-istunto avaa ylläpidon', is_admin() === true);
    testaa('gallerian CSRF-tunniste omalla avaimella', csrf_token() === ($_SESSION['galleria_csrf'] ?? null) && !isset($_SESSION['csrf']));
} catch (Throwable $e) {
    $virheet[] = 'poikkeus: ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine();
    echo '  ✗ ' . end($virheet) . "\n";
} finally {
    poista($tmp);
}

echo "\n$ok läpi" . ($virheet ? ', ' . count($virheet) . ' epäonnistui' : '') . "\n";
exit($virheet ? 1 : 0);
