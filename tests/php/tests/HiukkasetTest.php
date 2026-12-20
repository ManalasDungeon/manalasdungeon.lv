<?php
declare(strict_types=1);

namespace Manala\Tests;

use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** includes/hiukkaset.php: etusivun hiukkastyyli Vitrupen säästä, vuorokaudenajasta ja teemasta. */
final class HiukkasetTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        require_once dirname(__DIR__, 3) . '/includes/hiukkaset.php';
    }

    private static function ts(string $aika): int
    {
        return (new DateTimeImmutable($aika, new DateTimeZone('Europe/Riga')))->getTimestamp();
    }

    /** @return array<string, mixed> tuore laiks.json-rakenne */
    private static function laiks(string $aika, int $koodi, float $temp, ?float $tuuli = 4.0, ?int $suunta = 270): array
    {
        return ['updated' => gmdate('c', self::ts($aika) - 1800),
                'current' => ['code' => $koodi, 'temp' => $temp, 'wind' => $tuuli, 'wind_dir' => $suunta]];
    }

    /** @return array<string, array{string, int, float, string}> */
    public static function tyylit(): array
    {
        return [
            'lumisade'               => ['2026-12-19 12:00', 71, -2.0, 'lumi'],
            'sade'                   => ['2026-10-10 12:00', 61, 8.0, 'sade'],
            'ukkonen'                => ['2026-07-10 15:00', 95, 22.0, 'sade'],
            'sumu'                   => ['2026-11-02 12:00', 45, 4.0, 'sumu'],
            'talviyö'                => ['2026-12-19 22:00', 1, -3.0, 'tahdet'],
            'kesäyö: tulikärpäset'   => ['2026-07-10 00:30', 0, 16.0, 'tulikarpaset'],
            'kesäilta: tulikärpäset' => ['2026-07-10 22:10', 0, 18.0, 'tulikarpaset'],
            'pakkaspäivä: kiteet'    => ['2026-01-15 12:00', 0, -8.0, 'kide'],
            'leuto talvipäivä'       => ['2026-01-15 12:00', 3, 2.0, 'valo'],
            'kesäpäivä'              => ['2026-07-10 13:00', 1, 24.0, 'valo'],
        ];
    }

    #[DataProvider('tyylit')]
    public function testTyyliSaastaJaAjasta(string $aika, int $koodi, float $temp, string $odotettu): void
    {
        $a = hiukkaset_asetus(self::laiks($aika, $koodi, $temp), self::ts($aika));
        $this->assertSame($odotettu, $a['tyyli']);
        $this->assertSame('luonto', $a['paletti']);
    }

    public function testTuuliKaantyyNaytolle(): void
    {
        $nyt = self::ts('2026-12-19 12:00');
        $lansi = hiukkaset_asetus(self::laiks('2026-12-19 12:00', 3, 1.0, 6.0, 270), $nyt);   // lännestä → oikealle
        $this->assertEqualsWithDelta(1.0, $lansi['tuuli_x'], 0.001);
        $this->assertEqualsWithDelta(0.0, $lansi['tuuli_y'], 0.001);
        $this->assertEqualsWithDelta(0.5, $lansi['voima'], 0.001);
        $pohjoinen = hiukkaset_asetus(self::laiks('2026-12-19 12:00', 3, 1.0, 30.0, 0), $nyt); // pohjoisesta → alas
        $this->assertEqualsWithDelta(1.0, $pohjoinen['tuuli_y'], 0.001);
        $this->assertSame(1.0, $pohjoinen['voima']);                                           // katto 12 m/s
    }

    public function testVanhaTaiPuuttuvaSaaJatetaanHuomiotta(): void
    {
        $nyt = self::ts('2026-12-19 12:00');
        $vanha = self::laiks('2026-12-19 12:00', 71, -2.0);
        $vanha['updated'] = gmdate('c', $nyt - 5 * 3600);
        $a = hiukkaset_asetus($vanha, $nyt);
        $this->assertNotSame('lumi', $a['tyyli']);                    // vanhaa lumisadetta ei näytetä
        $this->assertSame(0.0, $a['voima']);
        $this->assertSame('kide', $a['tyyli']);                       // talvipäivä: oletuksena pakkanen
        $this->assertSame('tahdet', hiukkaset_asetus(null, self::ts('2026-12-19 22:00'))['tyyli']);
    }

    public function testTeemat(): void
    {
        $nyt = self::ts('2026-12-19 12:00');
        $selkea = self::laiks('2026-12-19 12:00', 0, 3.0);
        $juhla = hiukkaset_asetus($selkea, $nyt, 'juhla');
        $this->assertSame(['lumi', 'lv'], [$juhla['tyyli'], $juhla['paletti']]);   // joulukausi: lipun värinen lumi
        $this->assertSame(['lumi', 'fi'], [hiukkaset_asetus($selkea, $nyt, 'fi6')['tyyli'], hiukkaset_asetus($selkea, $nyt, 'fi6')['paletti']]);
        $flow = hiukkaset_asetus($selkea, $nyt, 'flow');
        $this->assertSame(['valo', 'flow'], [$flow['tyyli'], $flow['paletti']]);    // Flow: sää ratkaisee, värit teemasta
    }

    public function testHtml(): void
    {
        $h = hiukkaset_html(hiukkaset_asetus(self::laiks('2026-12-19 12:00', 71, -2.0, 6.0, 270), self::ts('2026-12-19 12:00')));
        $this->assertStringContainsString('<canvas class="hiukkaset" aria-hidden="true"', $h);
        $this->assertStringContainsString('data-tyyli="lumi"', $h);
        $this->assertStringContainsString('data-tx="1"', $h);
        $this->assertStringContainsString('data-voima="0.5"', $h);
    }

    public function testRevontuletVoittavatTahdet(): void
    {
        $nyt = self::ts('2026-12-19 22:00');
        $l = self::laiks('2026-12-19 22:00', 0, -6.0);
        $l['aurora'] = ['kp_now' => 5.33];
        $this->assertSame('revontulet', hiukkaset_asetus($l, $nyt)['tyyli']);
        $this->assertSame('lumi', hiukkaset_asetus($l, $nyt, 'juhla')['tyyli']);    // teema ensin
        $l['aurora'] = ['kp_now' => 3.0];
        $this->assertSame('tahdet', hiukkaset_asetus($l, $nyt)['tyyli']);
    }
}
