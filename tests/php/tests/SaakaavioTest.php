<?php
declare(strict_types=1);

namespace Manala\Tests;

use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\TestCase;

/** includes/saakaavio.php: 48 tunnin sää-, meri- ja jokikaaviot. */
final class SaakaavioTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        require_once dirname(__DIR__, 3) . '/includes/saakaavio.php';
    }

    /** @return list<string> 49 tuntia 18.12. klo 12 alkaen */
    private static function ajat(): array
    {
        $t = new DateTimeImmutable('2026-12-18 12:00', new DateTimeZone('Europe/Riga'));
        return array_map(static fn(int $i): string => $t->modify("+$i hours")->format('Y-m-d H:i'), range(0, 48));
    }

    private static function nyt(): DateTimeImmutable
    {
        return new DateTimeImmutable('2026-12-19 12:34', new DateTimeZone('Europe/Riga'));   // = indeksi 24
    }

    public function testNykyhetkenIndeksiRiianAikaan(): void
    {
        $this->assertSame(24, sk_nyt(self::ajat(), self::nyt()));
        $this->assertSame(24, sk_nyt(self::ajat(), new DateTimeImmutable('2026-12-19 10:59', new DateTimeZone('UTC'))));
        $this->assertNull(sk_nyt(self::ajat(), new DateTimeImmutable('2026-12-25 12:00')), 'vanha sarja ei kata nykyhetkeä');
    }

    public function testLampotilanVariSkaala(): void
    {
        $this->assertSame('#4b3fa8', sk_vari(-30));
        $this->assertSame('#46afd2', sk_vari(0));
        $this->assertSame('#d6453d', sk_vari(40));
        $this->assertSame('#49afa6', sk_vari(4));                      // 0 °C:n ja 8 °C:n puoliväli
    }

    public function testSaakaavioNykyhetkellaJaPuuttuvillaArvoilla(): void
    {
        $temp = array_map(static fn(int $i): ?float => $i === 10 ? null : round(sin($i / 7) * 4, 1), range(0, 48));
        $h = ['time' => self::ajat(), 'temp' => $temp, 'wind' => array_fill(0, 49, 5.0), 'dir' => array_fill(0, 49, 225)];
        $html = sk_saa($h, 'fi', 'testi', 'Cēsis', self::nyt());
        $this->assertStringContainsString('class="sk sk--saa"', $html);
        $this->assertStringContainsString('class="sk-now"', $html);
        $this->assertSame(17, substr_count($html, 'class="sk-arrow'), 'nuoli 3 tunnin välein');
        $this->assertStringContainsString('Cēsis: 24 h sitten', html_entity_decode($html));
        $this->assertStringContainsString('Tuuli nyt 5 m/s, LO.', html_entity_decode($html));
        $this->assertMatchesRegularExpression('/d="M[^"]* M/', $html, 'viiva katkeaa puuttuvan arvon kohdalla');
        $data = json_decode(html_entity_decode((string) preg_replace('/^.*data-sk="([^"]+)".*$/s', '$1', $html)), true);
        $this->assertSame(24, $data['now']);
        $this->assertSame('La 12:00', $data['t'][24]);
    }

    public function testVanhaTaiVajaaDataEiPiirraMitaan(): void
    {
        $h = ['time' => self::ajat(), 'temp' => array_fill(0, 49, 1.0)];
        $this->assertSame('', sk_saa($h, 'fi', 'x', '', new DateTimeImmutable('2026-12-25 12:00')));
        $this->assertSame('', sk_saa(['time' => self::ajat(), 'temp' => array_fill(0, 49, null)], 'fi', 'x', '', self::nyt()));
        $this->assertSame('', sk_saa([], 'fi', 'x', '', self::nyt()));
    }

    public function testMerikaavioJaJokikayra(): void
    {
        $h = ['time' => self::ajat(), 'level' => array_map(static fn(int $i): int => (int) round(15 * sin($i / 6)), range(0, 48)),
              'waves' => array_fill(0, 49, 0.6)];
        $html = sk_meri($h, 'en', 'sea', self::nyt());
        $this->assertStringContainsString('mean level', $html);
        $this->assertSame(17, substr_count($html, 'class="sk-wave"'));
        $joki = sk_joki([['2026-12-17 10:00', 88], ['2026-12-18 10:00', 90], ['2026-12-19 10:00', 95]], 'fi', 'Gauja');
        $this->assertStringContainsString('aria-label="Gauja: viimeisen 48 h aikana 88–95 cm, nyt 95 cm."', $joki);
        $this->assertSame('', sk_joki([['2026-12-19 10:00', 95]], 'fi', 'Gauja'));
    }
}
