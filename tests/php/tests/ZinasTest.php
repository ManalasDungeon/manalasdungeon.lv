<?php
declare(strict_types=1);

namespace Manala\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** includes/zinas.php: päivitysten osoitteet, tekstin muotoilu, otteet ja arkiston kuukaudet. */
final class ZinasTest extends TestCase
{
    /** @return array<string, array{string, string}> */
    public static function otsikot(): array
    {
        return [
            'latvian diakriitit'  => ['Novembra pēdējā lapa', 'novembra-pedeja-lapa'],
            'isot kirjaimet'      => ['ŠĶĒRSIELA Ūdens', 'skersiela-udens'],
            'suomi'               => ['Äidin kesämökki Öljymäellä', 'aidin-kesamokki-oljymaella'],
            'välimerkit pois'     => ['  Sveiki, Latvija!!  ', 'sveiki-latvija'],
            'vain merkkejä'       => ['⸻ ✶ ⸻', ''],
            'numerot säilyvät'    => ['Latvija 108', 'latvija-108'],
        ];
    }

    #[DataProvider('otsikot')]
    public function testSlug(string $otsikko, string $odotettu): void
    {
        self::assertSame($odotettu, zina_slug($otsikko));
    }

    public function testPitkaSlugEiKatkeaSananKeskelta(): void
    {
        $slug = zina_slug(str_repeat('ziemeļblāzma ', 10));
        self::assertLessThanOrEqual(60, strlen($slug));
        self::assertMatchesRegularExpression('/^(ziemelblazma-)*ziemelblazma$/', $slug);
    }

    public function testUrl(): void
    {
        $r = ['id' => 12, 'virsraksts' => 'Novembra pēdējā lapa'];
        self::assertSame('https://xn--mansviets-7bbf.lv/blogi/12-novembra-pedeja-lapa', zina_url($r));
        self::assertSame('https://xn--mansviets-7bbf.lv/blogi/12-novembra-pedeja-lapa?lang=fi', zina_url($r, 'fi'));
        self::assertSame('https://xn--mansviets-7bbf.lv/blogi/7', zina_url(['id' => '7', 'virsraksts' => '✶']));
    }

    public function testHtmlSuojaaJaMuotoilee(): void
    {
        $html = zina_html("Rinda <b>viens</b>\nRinda \"divi\"");
        self::assertSame('Rinda &lt;b&gt;viens&lt;/b&gt;<br />' . "\n" . 'Rinda &quot;divi&quot;', $html);
    }

    public function testHtmlKuva(): void
    {
        $html = zina_html("Teksts\n[kuva:jura_2026.jpg]\nVēl");
        self::assertStringContainsString('<figure class="zina-fig"><img src="/blogi_kuvat/jura_2026.jpg" alt="" loading="lazy"></figure>', $html);
        self::assertStringNotContainsString('<br />' . "\n" . '<figure', $html, 'ylimääräinen rivinvaihto kuvan edeltä pois');
    }

    public function testHtmlKuvallaMitatJosTiedostoOn(): void
    {
        // leveys ja korkeus varaavat kuvalle tilan ennen latautumista (ei asettelun hyppyä, CLS)
        $html = zina_html('[kuva:marraskuun_aamu.jpg]');
        self::assertStringContainsString('<img src="/blogi_kuvat/marraskuun_aamu.jpg" width="1600" height="497" alt="" loading="lazy">', $html);
    }

    public function testHtmlKuvallaWebpVersiot(): void
    {
        // kevyet WebP-versiot (900 px ja täysi), alkuperäinen JPG varalla ja jakokuvaksi
        $html = zina_html('[kuva:marraskuun_aamu.jpg]');
        self::assertStringContainsString('<picture><source type="image/webp" srcset="/blogi_kuvat/marraskuun_aamu-900.webp 900w, /blogi_kuvat/marraskuun_aamu.webp 1600w"', $html);
        self::assertSame([null, null], blogikuva_webp('jura_2026.jpg'));
        self::assertSame(['marraskuun_aamu.webp', 'marraskuun_aamu-900.webp'], blogikuva_webp('marraskuun_aamu.jpg'));
        foreach (glob(dirname(__DIR__, 3) . '/blogi_kuvat/*.{jpg,jpeg,png}', GLOB_BRACE) ?: [] as $kuva) {
            [$iso] = blogikuva_webp(basename($kuva));
            self::assertNotNull($iso, basename($kuva) . ': WebP-versio puuttuu');
            self::assertLessThan((int) filesize($kuva), (int) filesize(dirname($kuva) . '/' . $iso), basename($kuva));
        }
    }

    public function testLadatustaKuvastaTehdaanWebp(): void
    {
        if (!function_exists('imagewebp')) {
            self::markTestSkipped('GD ilman WebP-tukea');
        }
        $kansio = sys_get_temp_dir() . '/blogikuva_' . bin2hex(random_bytes(3));
        mkdir($kansio);
        copy(dirname(__DIR__, 3) . '/blogi_kuvat/marraskuun_aamu.jpg', $kansio . '/x.jpg');
        blogikuva_tee_webp($kansio . '/x.jpg');
        self::assertSame(1600, getimagesize($kansio . '/x.webp')[0] ?? 0);
        self::assertSame(900, getimagesize($kansio . '/x-900.webp')[0] ?? 0);
        array_map('unlink', glob($kansio . '/*') ?: []);
        rmdir($kansio);
    }

    public function testWebpLatauksestaPieniJaJakokuva(): void
    {
        if (!function_exists('imagewebp') || !function_exists('imagecreatefromwebp')) {
            self::markTestSkipped('GD ilman WebP-tukea');
        }
        $kansio = sys_get_temp_dir() . '/blogikuva_' . bin2hex(random_bytes(3));
        mkdir($kansio);
        copy(dirname(__DIR__, 3) . '/blogi_kuvat/marraskuun_aamu.webp', $kansio . '/joulu.webp');
        $ennen = (string) file_get_contents($kansio . '/joulu.webp');
        blogikuva_tee_webp($kansio . '/joulu.webp');
        self::assertSame($ennen, file_get_contents($kansio . '/joulu.webp'), 'alkuperäinen WebP ei muutu');
        self::assertSame(900, getimagesize($kansio . '/joulu-900.webp')[0] ?? 0);
        $jako = getimagesize($kansio . '/joulu-jako.jpg');
        self::assertSame([1200, IMAGETYPE_JPEG], [$jako[0] ?? 0, $jako[2] ?? 0]);
        // ylläpidon kuvalista: versiot piiloon, alkuperäinen näkyy; poisto vie versiot mukanaan
        self::assertFalse(blogikuva_on_versio('joulu.webp', $kansio));
        self::assertTrue(blogikuva_on_versio('joulu-900.webp', $kansio));
        self::assertTrue(blogikuva_on_versio('joulu-jako.jpg', $kansio));
        self::assertEqualsCanonicalizing(['joulu-900.webp', 'joulu-jako.jpg'], blogikuva_versiot('joulu.webp', $kansio));
        // JPG-lataus: täysi WebP, 900 px ja jakokuva; puuttuvat tehdään vain kerran
        copy(dirname(__DIR__, 3) . '/blogi_kuvat/marraskuun_aamu.jpg', $kansio . '/aamu.jpg');
        self::assertSame(1, blogikuva_tee_puuttuvat($kansio));
        self::assertSame(0, blogikuva_tee_puuttuvat($kansio));
        self::assertTrue(blogikuva_on_versio('aamu.webp', $kansio));
        self::assertEqualsCanonicalizing(['aamu.webp', 'aamu-900.webp', 'aamu-jako.jpg'], blogikuva_versiot('aamu.jpg', $kansio));
        self::assertLessThan((int) filesize($kansio . '/aamu.jpg') * 2, (int) filesize($kansio . '/aamu-jako.jpg'));
        array_map('unlink', glob($kansio . '/*') ?: []);
        rmdir($kansio);
    }

    public function testJakokuvaJaWebpAlkuperainen(): void
    {
        self::assertSame('marraskuun_aamu.jpg', blogikuva_jako('marraskuun_aamu.jpg'));   // ei jakokuvaa repossa → alkuperäinen
        self::assertSame(['marraskuun_aamu.webp', 'marraskuun_aamu-900.webp'], blogikuva_webp('marraskuun_aamu.webp'));
        self::assertSame([null, null], blogikuva_webp('puuttuu.webp'));
    }

    public function testHtmlKuvaEiPaaseKansionUlkopuolelle(): void
    {
        self::assertStringNotContainsString('<img', zina_html('[kuva:../db_config.php]'));
        self::assertStringNotContainsString('<img', zina_html('[kuva:/etc/passwd]'));
        $html = zina_html('[kuva:x.jpg" onerror="alert(1)]');
        self::assertStringNotContainsString('<img', $html, 'lainausmerkki ei kelpaa tiedostonimeen');
        self::assertStringNotContainsString('"', $html, 'lainausmerkit suojattu');
    }

    public function testEnsimmainenKuva(): void
    {
        self::assertSame('a.webp', zina_kuva("x [kuva:a.webp] y [kuva:b.jpg]"));
        self::assertNull(zina_kuva('ei kuvaa'));
        self::assertNull(zina_kuva('[kuva:..secret.jpg]'));
    }

    public function testOteKieliOsasta(): void
    {
        $t = "Latviešu teksts [kuva:a.jpg] ar\n  atstarpēm.\n⸻\nSuomenkielinen osa.";
        self::assertSame('Latviešu teksts ar atstarpēm.', zina_ote($t, 'lv'));
        self::assertSame('Suomenkielinen osa.', zina_ote($t, 'fi'));
        self::assertSame('Latviešu teksts ar atstarpēm.', zina_ote($t, 'en'), 'englanniksi latvialainen osa');
        self::assertSame('Vain yksi osa', zina_ote('Vain yksi osa', 'fi'));
    }

    public function testOteIlmanOsoitteita(): void
    {
        self::assertSame('Tiet ohuen jään peitossa. Winter is coming.', zina_ote("Tiet ohuen jään peitossa. Winter is coming. https://manalasdungeon.lv", 'lv'));
        self::assertSame('Katso kuvat ja lue lisää.', zina_ote('Katso kuvat www.example.com/x ja lue lisää.', 'lv'));
        self::assertSame('https://manalasdungeon.lv', zina_ote('https://manalasdungeon.lv', 'lv'), 'pelkkä osoite: ei tyhjää kuvausta');
    }

    public function testOteLyhennetaanSananRajalta(): void
    {
        $ote = zina_ote(str_repeat('vārds ', 60), 'lv', 40);
        self::assertStringEndsWith('…', $ote);
        self::assertLessThanOrEqual(41, mb_strlen($ote));
        self::assertStringEndsWith('vārds…', $ote);
    }

    public function testKuukaudet(): void
    {
        self::assertSame('Novembris', zina_kuukausi(11, 'lv'));
        self::assertSame('Jūlijs', zina_kuukausi(7, 'lv'));
        self::assertSame('Joulukuu', zina_kuukausi(12, 'fi'));
        self::assertSame('January', zina_kuukausi(1, 'en'));
        self::assertSame('13', zina_kuukausi(13, 'lv'));
    }
}
