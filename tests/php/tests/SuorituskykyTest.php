<?php
declare(strict_types=1);

namespace Manala\Tests;

use PHPUnit\Framework\TestCase;

/**
 * Viimeistelykartoituksen suorituskykykorjaukset (22.12.2026) pysyvät voimassa:
 * Vitrupe lataa rajatun Bootstrapin, kronikan kuvio on kevyt eikä kronikka lataa JetBrains Monoa.
 */
final class SuorituskykyTest extends TestCase
{
    private static function juuri(): string
    {
        return dirname(__DIR__, 3);
    }

    public function testVitrupeLataaRajatunBootstrapin(): void
    {
        foreach (['index.php', 'kuvat.php', 'kuvat2.php', 'kuvat3.php'] as $sivu) {
            $php = (string) file_get_contents(self::juuri() . '/vitrupe/' . $sivu);
            $this->assertStringContainsString("asset('css/bootstrap-vitrupe.min.css')", $php, $sivu);
            $this->assertStringNotContainsString('bootstrap-5.3.3.min.css', $php, $sivu . ': ei koko Bootstrapia');
        }
        $css = (string) file_get_contents(self::juuri() . '/vitrupe/css/bootstrap-vitrupe.min.css');
        $this->assertLessThanOrEqual(60 * 1024, strlen($css), 'rajattu Bootstrap pysyy pienenä');
        // valikko (collapse + dropdown + Popper) tarvitsee nämä, vaikka ne lisätään vasta ajossa
        foreach (['.navbar-collapse', '.collapsing', '.dropdown-menu.show', '[data-bs-popper]', '.navbar-expand-lg', '.dropdown-toggle'] as $valitsin) {
            $this->assertStringContainsString($valitsin, $css, $valitsin);
        }
    }

    public function testKronikanKevennykset(): void
    {
        $this->assertLessThanOrEqual(60 * 1024, (int) filesize(self::juuri() . '/images/hronika/kuvio.webp'), 'kuvio.webp');
        $this->assertStringNotContainsString('JetBrains', (string) file_get_contents(self::juuri() . '/hronika.css'),
            'kronikka käyttää järjestelmän monospacea');
    }

    public function testVitrupenGalleriassaKeskikokoisetKuvat(): void
    {
        $kuvat = self::juuri() . '/vitrupe/images';
        $maara = 0;
        foreach (glob($kuvat . '/t/*.webp') ?: [] as $pieni) {
            $nimi = basename($pieni);
            $alkup = @getimagesize($kuvat . '/' . $nimi);
            if (!$alkup || $alkup[0] <= 1200) {
                continue;
            }
            $k = @getimagesize($kuvat . '/k/' . $nimi);
            $this->assertNotFalse($k, $nimi . ': 1200w-versio puuttuu (python3 scripts/vitrupe_kuvat.py)');
            $this->assertSame(1200, $k[0], $nimi . ': 1200 px leveä');
            $this->assertLessThan((int) filesize($kuvat . '/' . $nimi), (int) filesize($kuvat . '/k/' . $nimi), $nimi . ': kevyempi kuin alkuperäinen');
            $maara++;
        }
        $this->assertGreaterThanOrEqual(25, $maara);
        foreach (['kuvat.php', 'kuvat2.php', 'kuvat3.php'] as $sivu) {
            $this->assertStringContainsString('srcset="<?= kuva_srcset($img) ?>"', (string) file_get_contents(self::juuri() . '/vitrupe/' . $sivu), $sivu);
        }
    }
}
