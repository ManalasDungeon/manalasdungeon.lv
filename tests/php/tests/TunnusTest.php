<?php
declare(strict_types=1);

namespace Manala\Tests;

use PHPUnit\Framework\TestCase;

/** includes/tunnus.php: Manalas Dungeon -tunnus (Auseklis + M) kolmessa muodossa. */
final class TunnusTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        require_once dirname(__DIR__, 3) . '/includes/tunnus.php';
        require_once dirname(__DIR__, 3) . '/includes/zimes.php';
    }

    /** Aloitusnäkymän puolikaari: 14 latvju zīmes Manan järjestyksessä, Auseklis sama kuin tunnuksessa. */
    public function testLatvjuZimjuKaari(): void
    {
        $nimet = array_column(latvju_zimes(), 0);
        $this->assertSame(['maras-zime', 'maras-likloci', 'zalktis', 'jumis', 'ugunskrusts', 'saule', 'dieva-zime',
            'auseklis', 'meness', 'austras-koks', 'laimas-slota', 'krustu-krusts', 'usins', 'janu-zime'], $nimet);
        $html = latvju_zimju_kaari();
        $this->assertSame(14, substr_count($html, 'class="kaari__z"'));
        $this->assertSame(14, substr_count($html, '<svg viewBox="0 0 100 100"'));
        for ($i = 0; $i < 14; $i++) {
            $this->assertStringContainsString('style="--i:' . $i . '"', $html);       // CSS laskee kulman --i:stä
        }
        $this->assertStringNotContainsString('aria-label', $html);                   // koriste: aloitusnäkymä on aria-hidden
        preg_match('/class="tunnus__auseklis"[^>]* d="([^"]+)"/', tunnus_svg(), $m);
        $this->assertStringContainsString('d="' . ($m[1] ?? '-') . '"', $html);
        $dom = new \DOMDocument();
        $this->assertTrue($dom->loadXML('<x>' . $html . '</x>'));                    // hyvin muodostettu SVG
    }

    public function testMuodotJaSaavutettavuus(): void
    {
        $kortti = tunnus_svg('kortti', 'Manalas Dungeon');
        $this->assertStringContainsString('data-tunnus="kortti"', $kortti);
        $this->assertStringContainsString('role="img" aria-label="Manalas Dungeon"', $kortti);
        $this->assertStringContainsString('class="tunnus__auseklis"', $kortti);
        $this->assertStringContainsString('class="tunnus__m"', $kortti);
        $this->assertStringContainsString('class="tunnus__pisteet"', $kortti);
        $this->assertStringContainsString('tunnus--piirtyy', $kortti);                // etusivulla piirtyy esiin
        $this->assertSame(3, substr_count($kortti, 'pathLength="1"'));
        $ala = tunnus_svg();
        $this->assertStringContainsString('data-tunnus="ala"', $ala);
        $this->assertStringContainsString('aria-hidden="true"', $ala);               // alatunnisteessa koriste
        $this->assertStringNotContainsString('tunnus__pisteet', $ala);               // pieni versio ilman pisteitä
        $this->assertStringNotContainsString('tunnus--piirtyy', $ala);
        $this->assertStringContainsString('data-tunnus="leikki"', tunnus_svg('leikki'));
    }

    public function testValonTunnisteetOvatYksilollisia(): void
    {
        preg_match('/id="(tunnus-valo-\d+)"/', tunnus_svg(), $a);
        preg_match('/id="(tunnus-valo-\d+)"/', tunnus_svg(), $b);
        $this->assertNotSame($a[1], $b[1]);                                          // useampi tunnus samalla sivulla
        $c = tunnus_svg();
        preg_match('/id="(tunnus-valo-\d+)"/', $c, $m);
        $this->assertStringContainsString('fill="url(#' . $m[1] . ')"', $c);
    }

    public function testAuseklisSamaKuinVitrupella(): void
    {
        preg_match('/class="tunnus__auseklis"[^>]* d="([^"]+)"/', tunnus_svg(), $m);
        $this->assertNotSame('', $m[1] ?? '');
        $vitrupe = (string) file_get_contents(dirname(__DIR__, 3) . '/vitrupe/index.php');
        $this->assertStringContainsString($m[1], $vitrupe);                          // yhtenäinen ilme: sama tähti
    }

    public function testFaviconJaKuvakkeet(): void
    {
        $juuri = dirname(__DIR__, 3);
        preg_match('/class="tunnus__auseklis"[^>]* d="([^"]+)"/', tunnus_svg(), $m);
        $this->assertStringContainsString($m[1], (string) file_get_contents($juuri . '/favicon.svg'));   // sama tähti
        $ico = (string) file_get_contents($juuri . '/favicon.ico');
        $this->assertSame("\x00\x00\x01\x00", substr($ico, 0, 4));                                   // ICO-otsake
        $this->assertSame(3, unpack('v', substr($ico, 4, 2))[1]);                                     // 16, 32, 48
        foreach (['apple-touch-icon.png' => 180, 'images/icon-192.png' => 192, 'images/icon-512.png' => 512] as $f => $koko) {
            $info = getimagesize($juuri . '/' . $f);
            $this->assertIsArray($info, $f);
            $this->assertSame([$koko, $koko], [$info[0], $info[1]], $f);
        }
        $manifest = json_decode((string) file_get_contents($juuri . '/site.webmanifest'), true);
        $this->assertIsArray($manifest);
        foreach ($manifest['icons'] as $i) { $this->assertFileExists($juuri . $i['src']); }
    }
}
