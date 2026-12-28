<?php
declare(strict_types=1);

namespace Manala\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** includes/bootstrap.php ja includes/henkilo.php: osoitteet, kieli, HTML-suojaus, JSON-LD. */
final class SivustoTest extends TestCase
{
    protected function tearDown(): void
    {
        $_GET = [];
    }

    /** @return array<string, array{string, string, string}> */
    public static function osoitteet(): array
    {
        return [
            'siisti osoite, oletuskieli'     => ['hronika', 'lv', 'https://manalasdungeon.lv/hronika'],
            'vanha .php-muoto siistitään'     => ['hronika.php', 'lv', 'https://manalasdungeon.lv/hronika'],
            'siirretty manāsvietās.lv:lle'   => ['joga', 'lv', 'https://xn--mansviets-7bbf.lv/joga'],
            'siirretty, .php ja kieli'       => ['pranajama.php', 'fi', 'https://xn--mansviets-7bbf.lv/pranajama?lang=fi'],
            'Vidzeme siirretty'              => ['vidzeme', 'en', 'https://xn--mansviets-7bbf.lv/vidzeme?lang=en'],
            'kartta siirretty'               => ['karte', 'lv', 'https://xn--mansviets-7bbf.lv/karte'],
            'blogi siirretty'                => ['blogi', 'fi', 'https://xn--mansviets-7bbf.lv/blogi?lang=fi'],
            'matkablogi siirretty'           => ['celojums.php', 'en', 'https://xn--mansviets-7bbf.lv/celojums?lang=en'],
            'vieraskirja siirretty'          => ['viesu_gramata', 'lv', 'https://xn--mansviets-7bbf.lv/viesu_gramata'],
            'muu kieli parametrina'          => ['cv', 'fi', 'https://manalasdungeon.lv/cv?lang=fi'],
            'etusivu'                        => ['', 'en', 'https://manalasdungeon.lv/?lang=en'],
            'tuntematon sivu pitää päätteen' => ['zina.php', 'lv', 'https://manalasdungeon.lv/zina.php'],
        ];
    }

    #[DataProvider('osoitteet')]
    public function testPageUrl(string $sivu, string $kieli, string $odotettu): void
    {
        self::assertSame($odotettu, page_url($sivu, $kieli));
    }

    public function testKieliVainSallituista(): void
    {
        $_GET['lang'] = 'fi';
        self::assertSame('fi', site_lang());

        foreach (['de', 'FI', '../lv', ''] as $huono) {
            $_GET['lang'] = $huono;
            self::assertSame('lv', site_lang(), "?lang=$huono");
        }

        $_GET['lang'] = ['fi'];                       // ?lang[]=fi
        self::assertSame('lv', site_lang());
    }

    public function testHtmlSuojaus(): void
    {
        self::assertSame('&lt;script&gt;alert(&quot;x&quot;)&lt;/script&gt;', h('<script>alert("x")</script>'));
        self::assertSame('&#039;', h("'"));
        self::assertSame('', h(null));
        self::assertSame("\u{FFFD}", h("\xff"), 'virheellinen UTF-8 korvataan, ei tyhjennetä');
    }

    public function testCspNonceSamaKokoSivulle(): void
    {
        $n = csp_nonce();
        self::assertSame($n, csp_nonce());
        self::assertSame(16, strlen(base64_decode($n, true) ?: ''));
    }

    public function testTalvinenTaustaJouluHelmikuussa(): void
    {
        foreach ([12, 1, 2] as $kk) {
            self::assertStringContainsString('_talvi', hero_bg($kk)['iso'], "kuukausi $kk");
            self::assertStringContainsString('_talvi_m', hero_bg($kk)['m']);
        }
        foreach ([3, 6, 11] as $kk) {
            self::assertSame('images/info_bg.webp', hero_bg($kk)['iso'], "kuukausi $kk");
        }
        foreach ([hero_bg(1), hero_bg(6)] as $bg) {
            self::assertFileExists(dirname(__DIR__, 3) . '/' . $bg['iso']);
            self::assertFileExists(dirname(__DIR__, 3) . '/' . $bg['m']);
        }
    }

    public function testKausikorttiVainAjanjaksolla(): void
    {
        self::assertNull(kausikortti('2026-11-30'));
        self::assertSame('ziema26', kausikortti('2026-12-01')['id'] ?? null);
        self::assertSame('ziema26', kausikortti('2026-12-26')['id'] ?? null);
        self::assertNull(kausikortti('2026-12-27'));
        $k = kausikortti('2026-12-10');
        self::assertNotNull($k);
        self::assertFileExists(dirname(__DIR__, 3) . '/' . $k['kuva']);
        self::assertFileExists(dirname(__DIR__, 3) . '/' . $k['kuva_pieni']);
        self::assertFileExists(dirname(__DIR__, 3) . '/' . $k['nauha']);
        foreach (SITE_LANGS as $kieli) {
            self::assertNotSame('', $k['alt'][$kieli] ?? '', "alt-teksti: $kieli");
        }
    }

    public function testItsenaisyyspaivaVainKuudesJoulukuuta(): void
    {
        self::assertNull(itsenaisyyspaiva('2026-12-05'));
        self::assertNull(itsenaisyyspaiva('2026-12-07'));
        self::assertNull(itsenaisyyspaiva('2026-06-12'));
        self::assertSame(['vuosi' => 2026, 'vuotta' => 109], itsenaisyyspaiva('2026-12-06'));
        self::assertSame(['vuosi' => 2027, 'vuotta' => 110], itsenaisyyspaiva('2027-12-06'));   // toistuu joka vuosi
        self::assertNull(itsenaisyyspaiva('1917-12-06'));
    }

    public function testSyntymapaivaVainOikeanaPaivana(): void
    {
        self::assertNull(syntymapaiva('1971-12-12', '2026-12-11'));
        self::assertNull(syntymapaiva('1971-12-12', '2026-12-13'));
        self::assertSame(['vuosi' => 2026, 'ika' => 55], syntymapaiva('1971-12-12', '2026-12-12'));
        self::assertSame(['vuosi' => 2027, 'ika' => 56], syntymapaiva('1971-12-12', '2027-12-12'));
        self::assertNull(syntymapaiva('1971-12-12', '1971-12-12'));
        self::assertNull(syntymapaiva('ei-paiva', '2026-12-12'));
    }

    public function testFlowTeemaJoulukaudenJalkeen(): void
    {
        self::assertFalse(flow_teema('2026-12-26'));
        self::assertTrue(flow_teema('2026-12-27'));
        self::assertTrue(flow_teema('2027-03-01'));
    }

    /** Teemojen etusija: juhlapäivät > kausikortti > Flow; Flow väistää juhlapäivät (vuoden 2027 yhdistelmät). */
    /** Aloitusnäkymä päättyi 26.12.2026 (Manan päätös); ?intro näyttää sen yhä esikatseluna. */
    public function testAloitusnakymaPaattyi(): void
    {
        $this->assertTrue(aloitusnakyma_kaytossa('2026-12-26'));
        $this->assertFalse(aloitusnakyma_kaytossa('2026-12-27'));
        $this->assertFalse(aloitusnakyma_kaytossa('2027-11-18'));
        $this->assertTrue(aloitusnakyma_kaytossa('2027-01-15', true));
    }

    public function testEtusivunTeemojenEtusija(): void
    {
        $t = static fn (string $p, array $e = []): array => etusivun_teemat('1971-12-12', $p, $e);
        $nimet = static fn (array $x): array => array_keys(array_filter($x));

        self::assertSame(['kartite'], $nimet($t('2026-12-20')));            // joulukausi: kortti, ei Flow'ta
        self::assertSame(['flow'], $nimet($t('2026-12-27')));               // Flow alkaa
        self::assertSame(['flow'], $nimet($t('2027-03-01')));
        self::assertSame(['fi6'], $nimet($t('2027-12-06')));                // itsenäisyyspäivä: Flow tauolla
        self::assertSame(['sd'], $nimet($t('2027-12-12')));                 // syntymäpäivä: Flow tauolla
        self::assertSame(['flow'], $nimet($t('2027-12-13')));               // ja palaa seuraavana päivänä
        self::assertSame(56, $t('2027-12-12')['sd']['ika'] ?? null);
        self::assertSame(['fi6'], $nimet($t('2026-12-20', ['fi6'])));       // esikatselut
        self::assertSame(['sd'], $nimet($t('2026-12-20', ['sd12'])));
        self::assertSame(['flow'], $nimet($t('2026-12-20', ['flow'])));
        self::assertSame(['fi6'], $nimet($t('2026-12-20', ['flow', 'fi6']))); // juhla voittaa Flow-esikatselunkin
    }

    public function testHenkiloJsonLd(): void
    {
        foreach (SITE_LANGS as $kieli) {
            $ld = henkilo_ld($kieli);
            self::assertSame('Person', $ld['@type']);
            self::assertSame('Marko Nakari', $ld['name']);
            self::assertNotSame('', $ld['jobTitle']);
            self::assertContains('https://github.com/ManalasDungeon', $ld['sameAs']);
        }
        self::assertSame('Ohjelmistokehittäjä', henkilo_ld('fi')['jobTitle']);
        self::assertSame('Software developer', henkilo_ld('xx')['jobTitle'], 'tuntematon kieli → englanti');
    }

    public function testHenkiloEiYhteystietoja(): void
    {
        $json = json_encode(henkilo_ld('lv'), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '';
        self::assertStringNotContainsString('@inbox', $json, 'ei sähköpostia');
        self::assertDoesNotMatchRegularExpression('/\d{3}[ -]?\d{3}[ -]?\d{3,4}/', $json, 'ei puhelinnumeroa');
        self::assertDoesNotMatchRegularExpression('/\d{6}-\d{5}/', $json, 'ei henkilökoodia');
        self::assertArrayNotHasKey('telephone', henkilo_ld('lv'));
        self::assertArrayNotHasKey('email', henkilo_ld('lv'));
    }

    public function testSivunRakenteinenData(): void
    {
        $html = sivu_ld('CollectionPage', 'Kronikka', 'Kuvaus', SITE_URL . 'hronika?lang=fi', 'fi', [['Portfolio', SITE_URL . 'portfolio?lang=fi']]);
        self::assertSame(1, preg_match('~<script type="application/ld\+json">(.*)</script>~s', $html, $m));
        $ld = json_decode($m[1], true);
        self::assertSame('https://schema.org', $ld['@context']);
        self::assertSame(['CollectionPage', 'BreadcrumbList', 'WebSite', 'Person'], array_column($ld['@graph'], '@type'));
        [$sivu, $murut, $sivusto] = $ld['@graph'];
        self::assertSame(['@id' => SITE_URL . '#sivusto'], $sivu['isPartOf']);
        self::assertSame(SITE_URL . '#marko-nakari', $sivu['author']['@id']);
        self::assertSame($murut['@id'], $sivu['breadcrumb']['@id']);
        self::assertSame(['Etusivu', 'Portfolio', 'Kronikka'], array_column($murut['itemListElement'], 'name'));
        self::assertSame([1, 2, 3], array_column($murut['itemListElement'], 'position'));
        self::assertSame(SITE_URL . '?lang=fi', $murut['itemListElement'][0]['item']);
        self::assertSame('Manalas Dungeon', $sivusto['name']);
        self::assertStringNotContainsString('</script', json_encode($ld) ?: '', 'JSON_HEX_TAG');
        self::assertStringContainsString('"@type":"BreadcrumbList"', murupolku_script('CV', SITE_URL . 'cv', 'lv'));
    }
}
