<?php
declare(strict_types=1);

namespace Manala\Tests;

use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** includes/taivas.php: vuorokauden vaihe auringon asemasta ja säätä vastaava taivas. */
final class TaivasTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        require_once dirname(__DIR__, 3) . '/includes/taivas.php';
    }

    private static function ts(string $aika): int
    {
        return (new DateTimeImmutable($aika, new DateTimeZone('Europe/Riga')))->getTimestamp();
    }

    /** @return array<string, array{string, string}> Vitrupe 19.12.: nousu ~8.59, lasku ~15.39 */
    public static function vaiheet(): array
    {
        return [
            'yö'            => ['2026-12-19 02:00', 'yo'],
            'aamuhämärä'    => ['2026-12-19 08:30', 'aamu'],
            'kultainen aamu' => ['2026-12-19 09:20', 'aamu'],
            'päivä'         => ['2026-12-19 12:00', 'paiva'],
            'iltahämärä'    => ['2026-12-19 16:10', 'ilta'],
            'ilta-yö'       => ['2026-12-19 18:00', 'yo'],
        ];
    }

    #[DataProvider('vaiheet')]
    public function testVaiheAuringonAsemasta(string $aika, string $odotettu): void
    {
        $this->assertSame($odotettu, taivas_vaihe(self::ts($aika), 57.62, 24.38)['vaihe']);
    }

    public function testValoisaKesayoEiOlePimea(): void
    {
        foreach (['2026-06-21 01:30', '2026-06-21 23:30'] as $aika) {
            $this->assertContains(taivas_vaihe(self::ts($aika), 57.62, 24.38)['vaihe'], ['aamu', 'ilta'], $aika);
        }
    }

    /** Valoisa kesäyö keskiyön jälkeen: tulos ei saa riippua PHP:n aikavyöhykkeestä (date_sun_info valitsee päivän sen mukaan). */
    public function testKesayoEiRiipuAikavyohykkeesta(): void
    {
        $vanha = date_default_timezone_get();
        try {
            foreach (['UTC', 'Europe/Riga', 'America/New_York'] as $tz) {
                date_default_timezone_set($tz);
                foreach (['2026-07-10 00:30' => 'ilta', '2026-07-10 02:30' => 'aamu', '2026-07-09 23:50' => 'ilta', '2026-12-20 00:30' => 'yo'] as $aika => $odotettu) {
                    $t = (new \DateTimeImmutable($aika, new \DateTimeZone('Europe/Riga')))->getTimestamp();
                    $this->assertSame($odotettu, taivas_vaihe($t, 57.62, 24.38)['vaihe'], "$tz $aika");
                }
            }
        } finally {
            date_default_timezone_set($vanha);
        }
    }

    public function testAurinkoKaarellaanVainPaivalla(): void
    {
        $keski = taivas_vaihe(self::ts('2026-12-19 12:19'), 57.62, 24.38)['aurinko'];
        $this->assertNotNull($keski);
        $this->assertEqualsWithDelta(0.5, $keski, 0.03);
        $this->assertNull(taivas_vaihe(self::ts('2026-12-19 02:00'), 57.62, 24.38)['aurinko']);
    }

    public function testSaaJaTekstiJaTummaTausta(): void
    {
        $sumu = taivas_html(['code' => 45, 'temp' => -2.4, 'wind' => 3], 57.62, 24.38, 'fi', 'Vitrupe', self::ts('2026-12-19 12:00'));
        $this->assertStringContainsString('taivas--paiva taivas--fog', $sumu);
        $this->assertStringContainsString('class="taivas__utu"', $sumu);
        $this->assertStringContainsString('Vitrupe nyt: päivä · sumua · −2 °C', $sumu);
        $this->assertStringNotContainsString('taivas--tumma', $sumu);
        $yo = taivas_html(['code' => 0, 'temp' => -8, 'wind' => 12], 57.62, 24.38, 'en', 'Vitrupe', self::ts('2026-12-19 22:00'));
        $this->assertStringContainsString('taivas--yo taivas--clear taivas--tumma taivas--tuuli', $yo);
        $this->assertStringContainsString('taivas__tahdet', $yo);
        $this->assertStringContainsString('taivas__kuu', $yo);
        $this->assertStringContainsString('Vitrupe now: night · clear · −8 °C', $yo);
        $this->assertSame('', taivas_html([], 57.62, 24.38, 'fi', 'Vitrupe'));
    }

    public function testRevontuletVainKunNiitaVoiNahda(): void
    {
        $this->assertSame(0, taivas_revontulet('yo', 'clear', 4.33));              // Kp 4+: liian heikko Vidzemessä
        $this->assertSame(1, taivas_revontulet('yo', 'clear', 4.67));              // 5−
        $this->assertSame(2, taivas_revontulet('yo', 'partly', 6.0));
        $this->assertSame(3, taivas_revontulet('yo', 'clear', 7.33));
        $this->assertSame(0, taivas_revontulet('ilta', 'clear', 8.0));             // hämärä
        $this->assertSame(0, taivas_revontulet('yo', 'overcast', 8.0));            // pilvessä
        $this->assertSame(0, taivas_revontulet('yo', 'clear', null));              // ei dataa
        $yo = taivas_html(['code' => 0, 'temp' => -8, 'wind' => 2], 57.62, 24.38, 'fi', 'Vitrupe', self::ts('2026-12-19 22:00'), true, 6.0);
        $this->assertStringContainsString('taivas__revontulet--2', $yo);
        $this->assertStringContainsString('taivas--revontulet', $yo);
        $this->assertStringContainsString('Vitrupe nyt: yö · selkeää · revontulia · −8 °C', $yo);
        $paiva = taivas_html(['code' => 0, 'temp' => -8, 'wind' => 2], 57.62, 24.38, 'fi', 'Vitrupe', self::ts('2026-12-19 12:00'), true, 8.0);
        $this->assertStringNotContainsString('taivas__revontulet', $paiva);
    }

    public function testRevontuletEsikatselu(): void
    {
        $_GET['revontulet'] = '1';
        try {
            $h = taivas_html(['code' => 3, 'temp' => 2, 'wind' => 2], 57.62, 24.38, 'en', 'Vitrupe', self::ts('2026-12-19 12:00'), true, null);
            $this->assertStringContainsString('taivas--yo', $h);                   // esikatselu: selkeä yö
            $this->assertStringContainsString('taivas__revontulet--1', $h);
            $this->assertStringContainsString('northern lights', $h);
            $_GET['revontulet'] = 'x';
            $this->assertSame(3, taivas_esikatselu());
        } finally {
            unset($_GET['revontulet']);
        }
        $this->assertSame(0, taivas_esikatselu());
    }
}
