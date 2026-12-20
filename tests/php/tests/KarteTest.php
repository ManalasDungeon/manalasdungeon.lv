<?php
declare(strict_types=1);

namespace Manala\Tests;

use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\TestCase;

/** includes/karte.php: karttasivun projektio, 49 tunnin akseli, sarjojen kohdistus ja SVG. */
final class KarteTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        require_once dirname(__DIR__, 3) . '/includes/karte.php';
    }

    private static function ts(string $aika): int
    {
        return (new DateTimeImmutable($aika, new DateTimeZone('Europe/Riga')))->getTimestamp();
    }

    public function testProjektioKulmatJaPisteet(): void
    {
        $this->assertSame([0.0, 0.0], karte_xy(KT_LON0, KT_LAT1));
        [$x, $y] = karte_xy(KT_LON1, KT_LAT0);
        $this->assertEqualsWithDelta(1000.0, $x, 0.2);
        $this->assertEqualsWithDelta(karte_korkeus(), $y, 0.2);
        foreach (karte_saapisteet() as $p) {                       // kaikki pisteet kartan sisällä
            [$x, $y] = karte_xy($p['lon'], $p['lat']);
            $this->assertTrue($x > 20 && $x < 980 && $y > 20 && $y < karte_korkeus() - 20, $p['id']);
        }
        $pohja = (string) file_get_contents(dirname(__DIR__, 3) . '/includes/karte_pohja.svg');
        $this->assertSame(4, substr_count($pohja, 'class="kt-novads"'));       // scripts/karte_pohja.py: neljä novadsia
        $this->assertStringContainsString('class="kt-joki kt-joki--gauja"', $pohja);
    }

    public function testAkseliJaKohdistus(): void
    {
        $a = karte_akseli(self::ts('2026-12-19 21:40'));
        $this->assertCount(49, $a);
        $this->assertSame('2026-12-18 21:00', $a[0]);
        $this->assertSame('2026-12-19 21:00', $a[24]);              // nykyinen tunti keskellä
        $this->assertSame('2026-12-20 21:00', $a[48]);
        $h = ['time' => ['2026-12-19 20:00', '2026-12-19 21:00', '2026-12-19 22:00'], 'temp' => [-1.5, 'x', 0]];
        $k = karte_kohdista($h, 'temp', $a);
        $this->assertSame(-1.5, $k[23]);
        $this->assertNull($k[24]);                                  // ei-numeerinen → null
        $this->assertSame(0, $k[25]);
        $this->assertNull($k[0]);
        $this->assertSame(array_fill(0, 49, null), karte_kohdista(null, 'temp', $a));
    }

    public function testKesaaikaAkseli(): void
    {
        $a = karte_akseli(self::ts('2026-03-29 12:10'));            // kellot siirtyvät 29.3. klo 3 → 4
        $this->assertCount(49, $a);
        $this->assertSame(count($a), count(array_unique($a)));
        $this->assertSame('2026-03-29 12:00', $a[24]);
    }

    /** @return array{0: array<string, mixed>, 1: array<string, mixed>, 2: int} */
    private static function data(): array
    {
        $nyt = self::ts('2026-12-19 12:20');
        $akseli = karte_akseli($nyt);
        $sarja = ['time' => $akseli, 'temp' => array_map(static fn(int $i) => -5 + $i * 0.2, range(0, 48)),
                  'wind' => array_fill(0, 49, 4.0), 'dir' => array_fill(0, 49, 270), 'code' => array_fill(0, 49, 71)];
        $laiks = ['current' => ['temp' => -2.0, 'code' => 3, 'wind' => 5, 'wind_dir' => 200], 'hourly' => $sarja,
                  'sea' => ['wave_height' => 0.6, 'water_temp' => 2.4],
                  'sea_hourly' => ['time' => $akseli, 'level' => array_fill(0, 49, 12), 'waves' => array_fill(0, 49, 0.5)],
                  'updated' => '2026-12-19T10:20:00+00:00'];
        $vidzeme = ['towns' => [['id' => 'cesis', 'name' => 'Cēsis', 'current' => ['temp' => -3.4, 'code' => 0, 'wind' => 2, 'wind_dir' => 90]],
                                ['id' => 'tuntematon', 'current' => ['temp' => 1]]],
                    'rivers' => [['id' => 'salaca', 'river' => 'Salaca', 'station' => 'Mazsalaca', 'level' => '95.0', 'change' => '-4',
                                  'trend' => 'down', 'water_temp' => '0.4', 'series' => [[$akseli[23], 96], [$akseli[24], 95]]]],
                    'updated' => '2026-12-19T10:20:00+00:00'];
        return [$laiks, $vidzeme, $nyt];
    }

    public function testDataKokoaaPisteet(): void
    {
        [$laiks, $vidzeme, $nyt] = self::data();
        $d = karte_data($laiks, $vidzeme, $nyt);
        $this->assertSame(['vitrupe', 'cesis'], array_column($d['pisteet'], 'id'));   // vain tunnetut paikat, joilla on dataa
        $v = $d['pisteet'][0];
        $this->assertEqualsWithDelta(-0.2, $v['temp'][24], 0.001);           // tuntisarja voittaa
        $this->assertSame(71, $v['code'][24]);
        $c = $d['pisteet'][1];
        $this->assertSame(-3.4, $c['temp'][24]);                               // ilman sarjaa: current nykyhetkeen
        $this->assertNull($c['temp'][25]);
        $this->assertSame(0.5, $d['meri']['aallot'][24]);
        $this->assertSame(2.4, $d['meri']['vesi']);
        $this->assertSame('ziema', $d['kausi']);
        $this->assertSame('paiva', $d['vaiheet'][24]);
        $this->assertSame('yo', $d['vaiheet'][36]);                            // 00:00
        $j = $d['joet'][0];
        $this->assertSame([96, 95], [$j['sarja'][23], $j['sarja'][24]]);
        $this->assertSame([-4, 'down'], [$j['muutos'], $j['suunta']]);
        $this->assertSame(0, $d['revontulet']);                                 // päivä: ei revontulia
        $yo = self::ts('2026-12-19 23:20');                                       // selkeä yö, tuore data, Kp 6
        $laiks2 = ['current' => ['temp' => -6.0, 'code' => 0, 'wind' => 2, 'wind_dir' => 90], 'aurora' => ['kp_now' => 6.0],
                   'updated' => gmdate('c', $yo - 1200)];
        $this->assertSame(2, karte_data($laiks2, null, $yo)['revontulet']);
        $laiks2['updated'] = gmdate('c', $yo - 4 * 3600);                         // vanha data: ei revontulia
        $this->assertSame(0, karte_data($laiks2, null, $yo)['revontulet']);
    }

    public function testSvgJaTyhjaData(): void
    {
        [$laiks, $vidzeme, $nyt] = self::data();
        $T = karte_tekstit('fi');
        $svg = karte_svg(karte_data($laiks, $vidzeme, $nyt), $T);
        $this->assertStringContainsString('class="kt-maa"', $svg);              // pohjakartta mukana
        $this->assertStringContainsString('data-p="vitrupe"', $svg);
        $this->assertStringContainsString('data-p="meri"', $svg);
        $this->assertStringContainsString('data-p="salaca"', $svg);
        $this->assertStringContainsString('role="button"', $svg);
        $this->assertStringContainsString('aria-label="Cēsis: −3°C, Selkeää, Tuuli I 2 m/s"', $svg);
        $this->assertSame(4, substr_count($svg, 'class="kt-nimi kt-nimi--novads"'));       // neljä novadsin nimeä
        $tyhja = karte_data(null, null, $nyt);
        $this->assertSame([], $tyhja['pisteet']);
        $this->assertNull($tyhja['meri']);
        $this->assertStringNotContainsString('kt-p--saa', karte_svg($tyhja, $T));          // ei säädataa → ei sääpisteitä
        foreach (['lv', 'en', 'fi'] as $lg) {
            $t = karte_tekstit($lg);
            $this->assertCount(4, $t['novadsit']);
            $this->assertArrayHasKey('snow', $t['codes']);
            $this->assertSame(array_keys(karte_tekstit('lv')['kk']), array_keys($t['kk']));       // komentokeskuksen kartan toiminnot
            foreach (['piilota', 'nayta', 'avaa'] as $k) {
                $this->assertStringContainsString('%s', $t['kk'][$k]);
            }
        }
    }

    public function testNahtavyydetJaKuvat(): void
    {
        $vidzeme = (string) file_get_contents(dirname(__DIR__, 3) . '/vidzeme.php');
        foreach (karte_vietat() as $v) {                                     // samat kohteet kuin Vidzeme-sivulla
            $this->assertStringContainsString("'" . $v['nimi'] . "'", $vidzeme, $v['nimi']);
            $this->assertStringContainsString("'" . $v['url'] . "'", $vidzeme, $v['url']);
            $this->assertTrue(in_array($v['tyyppi'], ['see', 'nature'], true));
        }
        [$laiks, $vidzeme_d, $nyt] = self::data();
        $d = karte_data($laiks, $vidzeme_d, $nyt);
        $this->assertCount(count(karte_vietat()), $d['vietat']);
        foreach ($d['vietat'] as $v) {                                       // ei sääpisteen päällä
            foreach ($d['pisteet'] as $p) {
                $this->assertTrue(hypot($v['x'] - $p['x'], $v['y'] - $p['y']) >= 55.9, $v['id'] . ' / ' . $p['id']);
            }
        }
        $cesis = array_values(array_filter($d['vietat'], static fn(array $v): bool => $v['id'] === 'v-cesupils'))[0];
        $this->assertNotSame([$cesis['x0'], $cesis['y0']], [$cesis['x'], $cesis['y']]);   // siirretty, johtoviiva oikeaan paikkaan
        $svg = karte_svg($d, karte_tekstit('lv'));
        $this->assertStringContainsString('class="kt-johto"', $svg);
        $this->assertStringContainsString('data-p="kuvat"', $svg);
        foreach (['lv', 'en', 'fi'] as $lg) {
            $kuvat = karte_kuvat($lg);
            $this->assertCount(6, $kuvat);
            foreach ($kuvat as $k) {
                $this->assertFileExists(dirname(__DIR__, 3) . '/' . $k['src']);
                $this->assertNotSame('Vitrupe', $k['alt']);                  // kuvateksti kielitiedostosta
            }
        }
    }

    public function testAsemointiErottaa(): void
    {
        $p = karte_asemoi([[500.0, 400.0, 56.0]], [[500.0, 400.0], [502.0, 401.0], [800.0, 300.0]]);
        $this->assertTrue(hypot($p[0][0] - 500, $p[0][1] - 400) >= 55.9);
        $this->assertTrue(hypot($p[1][0] - 500, $p[1][1] - 400) >= 55.9);
        $this->assertTrue(hypot($p[0][0] - $p[1][0], $p[0][1] - $p[1][1]) >= 33.9);
        $this->assertSame([800.0, 300.0], $p[2]);                             // kaukana oleva ei liiku
    }
}
