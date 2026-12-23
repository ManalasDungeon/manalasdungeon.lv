<?php
declare(strict_types=1);

namespace Manala\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** includes/vitals.php: selaimen lukujen tarkistus, 75. persentiili, jakauma ja kooste. */
final class VitalsTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        require_once dirname(__DIR__, 3) . '/includes/vitals.php';
    }

    public function testKelvollisetLuvutJaLaiteluokka(): void
    {
        $this->assertSame(['laite' => 'mobile', 'kaynti' => null, 'lcp' => 2100, 'inp' => 120, 'cls' => 41, 'ttfb' => 300],
            vitals_luvut(['w' => '390', 'lcp' => '2100.4', 'inp' => '120', 'cls' => '0.0412', 'ttfb' => '300']));
        $this->assertSame('desktop', vitals_luvut(['w' => '1440', 'lcp' => '900'])['laite'] ?? null);
        $this->assertSame('desktop', vitals_luvut(['w' => (string) VITALS_PUHELIN_PX, 'ttfb' => '90'])['laite'] ?? null);
    }

    /** @return array<string, array{array<string, mixed>}> */
    public static function hylattavat(): array
    {
        return [
            'leveys puuttuu'     => [['lcp' => '900']],
            'leveys ei luku'     => [['w' => 'x', 'lcp' => '900']],
            'mahdoton LCP'       => [['w' => '390', 'lcp' => '999999']],
            'vain CLS'           => [['w' => '390', 'cls' => '0.1']],
            'negatiivinen'       => [['w' => '390', 'lcp' => '-5']],
            'taulukko'           => [['w' => '390', 'lcp' => ['900']]],
            'eksponenttimuoto'   => [['w' => '390', 'lcp' => '1e3']],
        ];
    }

    /** @param array<string, mixed> $in */
    #[DataProvider('hylattavat')]
    public function testHylattavatSyotteet(array $in): void
    {
        $this->assertNull(vitals_luvut($in));
    }

    public function testVirheellinenArvoJaaPoisMuutTallentuvat(): void
    {
        $v = vitals_luvut(['w' => '390', 'lcp' => '-5', 'cls' => '99', 'ttfb' => '10']);
        $this->assertNotNull($v);
        $this->assertNull($v['lcp']);
        $this->assertNull($v['cls']);
        $this->assertSame(10, $v['ttfb']);
    }

    public function testP75(): void
    {
        $this->assertNull(vitals_p75([]));
        $this->assertSame(5, vitals_p75([5]));
        $this->assertSame(2000, vitals_p75([3000, 1000, 2000, 1500]));
        $this->assertSame(4, vitals_p75([4, 1, 3, 2, 5]));
    }

    public function testJakaumaJaTaso(): void
    {
        $this->assertSame([75, 25, 0], vitals_jakauma([1000, 1500, 2000, 3000], 'lcp'));
        $this->assertSame([33, 34, 33], vitals_jakauma([100, 300, 600], 'inp'));
        $this->assertSame([0, 0, 0], vitals_jakauma([], 'cls'));
        $this->assertSame('ok', vitals_taso(2500, 'lcp'));
        $this->assertSame('warn', vitals_taso(2501, 'lcp'));
        $this->assertSame('crit', vitals_taso(251, 'cls'));
        $this->assertSame('none', vitals_taso(null, 'inp'));
    }

    public function testKoosteLaitteittainJaSivuittain(): void
    {
        $k = vitals_laske([
            ['sivu' => '/', 'laite' => 'mobile', 'lcp' => 1000, 'inp' => null, 'cls' => 10, 'ttfb' => 200],
            ['sivu' => '/cv', 'laite' => 'desktop', 'lcp' => 3000, 'inp' => 250, 'cls' => null, 'ttfb' => 400],
            ['sivu' => '/', 'laite' => 'desktop', 'lcp' => 2000, 'inp' => 50, 'cls' => 20, 'ttfb' => 300],
        ]);
        $this->assertSame(3, $k['n']);
        $this->assertSame(1, $k['laitteet']['mobile']['n']);
        $this->assertSame(2, $k['laitteet']['all']['mittarit']['inp']['n']);
        $this->assertSame(3000, $k['laitteet']['all']['mittarit']['lcp']['p75']);
        $this->assertSame(['sivu' => '/', 'n' => 2, 'lcp' => 2000, 'inp' => 50, 'cls' => 20], $k['sivut'][0]);
        $this->assertSame(0, vitals_laske([])['n']);
    }

    public function testEnsiJaPaluukaynti(): void
    {
        $this->assertSame('ensi', vitals_luvut(['w' => '390', 'lcp' => '900', 'v' => 'e'])['kaynti'] ?? null);
        $this->assertSame('paluu', vitals_luvut(['w' => '390', 'lcp' => '900', 'v' => 'p'])['kaynti'] ?? null);
        $this->assertNull((vitals_luvut(['w' => '390', 'lcp' => '900', 'v' => 'x']) ?? [])['kaynti']);
        $this->assertNull((vitals_luvut(['w' => '390', 'lcp' => '900', 'v' => ['e']]) ?? [])['kaynti']);
        $k = vitals_laske([
            ['sivu' => '/', 'laite' => 'mobile', 'kaynti' => 'ensi', 'lcp' => 1200, 'inp' => null, 'cls' => 0, 'ttfb' => 200],
            ['sivu' => '/', 'laite' => 'mobile', 'kaynti' => 'ensi', 'lcp' => 1400, 'inp' => null, 'cls' => 0, 'ttfb' => 200],
            ['sivu' => '/', 'laite' => 'desktop', 'kaynti' => 'paluu', 'lcp' => 400, 'inp' => null, 'cls' => 0, 'ttfb' => 200],
            ['sivu' => '/', 'laite' => 'desktop', 'kaynti' => null, 'lcp' => 9000, 'inp' => null, 'cls' => 0, 'ttfb' => 200],
        ]);
        $this->assertSame(['ensi' => ['n' => 2, 'lcp' => 1400], 'paluu' => ['n' => 1, 'lcp' => 400]], $k['kaynnit']);
    }
}
