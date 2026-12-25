<?php
declare(strict_types=1);

namespace Manala\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** includes/tilasto.php: mitkä osoitteet ja pyynnöt kävijälaskuri hyväksyy. */
final class TilastoTest extends TestCase
{
    /** Julkaistut päivitykset tässä testissä: 1 ja 12. */
    private static function julkaistu(int $id): bool
    {
        return in_array($id, [1, 12], true);
    }

    /** @return array<string, array{string, ?string}> */
    public static function polut(): array
    {
        return [
            'etusivu'                    => ['/', '/'],
            'index.php'                  => ['/index.php', '/'],
            'siisti sivu'                => ['/joga', '/joga'],
            'vanha .php'                 => ['/blogi.php', '/blogi'],
            'kauttaviiva lopussa'        => ['/cv/', '/cv'],
            'isot kirjaimet'             => ['/PORTFOLIO', '/portfolio'],
            'kyselyosa ei kuulu kohteeseen' => ['/joga?lang=fi&utm_source=x', '/joga'],
            'päivitys + otsikko'         => ['/blogi/12-novembra-pedeja-lapa', '/blogi/12'],
            'päivitys pelkällä numerolla' => ['/blogi/1', '/blogi/1'],
            'julkaisematon päivitys'     => ['/blogi/3-luonnos', null],
            'Vitrupe'                    => ['/vitrupe/', '/vitrupe/'],
            'Vitrupe kieliversio'        => ['/vitrupe/en/kuvat2.php', '/vitrupe/kuvat2'],
            'Vitrupe index'              => ['/vitrupe/fi/index.php', '/vitrupe/'],
            'verkkokirjasto'             => ['/verkkokirjasto/kirjasto.php', '/verkkokirjasto/kirjasto'],
            'palautelomaketta ei lasketa' => ['/palaute', null],
            'RSS:ää ei lasketa'          => ['/rss', null],
            'ylläpitoa ei lasketa'       => ['/blogi_admin.php', null],
            'tuntematon sivu'            => ['/wp-login.php', null],
            'hakemistonousu'             => ['/../db_config.php', null],
            'tuntematon Vitrupe-sivu'    => ['/vitrupe/en/admin.php', null],
            'liian pitkä'                => ['/' . str_repeat('a', 200), null],
            'tyhjä'                      => ['', null],
        ];
    }

    #[DataProvider('polut')]
    public function testPolku(string $polku, ?string $odotettu): void
    {
        self::assertSame($odotettu, tilasto_polku($polku, self::julkaistu(...)));
    }

    /** @return array<string, array{string, bool}> */
    public static function selaimet(): array
    {
        return [
            'Chrome'          => ['Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 Chrome/140.0 Safari/537.36', false],
            'iPhone Safari'   => ['Mozilla/5.0 (iPhone; CPU iPhone OS 19_0 like Mac OS X) AppleWebKit/605.1.15 Version/19.0 Mobile Safari/604.1', false],
            'Googlebot'       => ['Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)', true],
            'Facebookin esikatselu' => ['facebookexternalhit/1.1', true],
            'Headless Chrome' => ['Mozilla/5.0 HeadlessChrome/140.0', true],
            'curl'            => ['curl/8.5.0', true],
            'Python'          => ['python-requests/2.32', true],
            'Java'            => ['Java/21.0.2', true],
            'tyhjä'           => ['', true],
        ];
    }

    #[DataProvider('selaimet')]
    public function testRobotti(string $ua, bool $robotti): void
    {
        self::assertSame($robotti, tilasto_robotti($ua));
    }

    public function testTapahtumienKohteet(): void
    {
        $ok = static fn (string $nimi, string $kohde): bool =>
            isset(TILASTO_TAPAHTUMAT[$nimi]) && preg_match(TILASTO_TAPAHTUMAT[$nimi], $kohde) === 1;

        self::assertTrue($ok('link_click', 'github'));
        self::assertTrue($ok('cv_pdf', 'fi'));
        self::assertTrue($ok('email_copy', ''));
        self::assertFalse($ok('link_click', '<script>'));
        self::assertFalse($ok('link_click', str_repeat('a', 41)));
        self::assertFalse($ok('cv_pdf', 'de'));
        self::assertFalse($ok('email_copy', 'x'));
        self::assertFalse($ok('hakkeri', ''));
    }

    /** Jokainen sivuston JS:n window.laskuri('nimi', …) -tapahtuma on sallittujen listalla (muuten laskuri.php hylkää sen hiljaa). */
    public function testKaytetytTapahtumatSallittu(): void
    {
        $juuri = dirname(__DIR__, 3);
        $nimet = [];
        foreach (glob($juuri . '/*.js') ?: [] as $f) {
            preg_match_all("/window\\.laskuri\\('([a-z_]+)'/", (string) file_get_contents($f), $m);
            foreach ($m[1] as $n) {
                $nimet[$n] = basename($f);
            }
        }
        self::assertArrayHasKey('aloitusnakyma', $nimet);
        foreach ($nimet as $n => $tiedosto) {
            self::assertArrayHasKey($n, TILASTO_TAPAHTUMAT, "$tiedosto lähettää tapahtuman $n, jota laskuri ei hyväksy");
        }
        self::assertSame(1, preg_match(TILASTO_TAPAHTUMAT['aloitusnakyma'], 'napautus'));
        self::assertSame(0, preg_match(TILASTO_TAPAHTUMAT['aloitusnakyma'], 'muu'));
    }

    public function testTaulussaEiKavijatietoja(): void
    {
        preg_match_all('/^\s+([a-z_]+)\s+(?:DATE|ENUM|VARCHAR|CHAR|INT)\b/m', TILASTO_TAULU, $m);
        self::assertSame(['diena', 'veids', 'objekts', 'valoda', 'skaits'], $m[1]);
    }
}
