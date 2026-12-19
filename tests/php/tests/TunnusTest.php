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
    }

    public function testMuodotJaSaavutettavuus(): void
    {
        $kortti = tunnus_svg('kortti', 'Manalas Dungeon');
        $this->assertStringContainsString('data-tunnus="kortti"', $kortti);
        $this->assertStringContainsString('role="img" aria-label="Manalas Dungeon"', $kortti);
        $this->assertStringContainsString('class="tunnus__auseklis"', $kortti);
        $this->assertStringContainsString('class="tunnus__m"', $kortti);
        $this->assertStringContainsString('class="tunnus__pisteet"', $kortti);
        $ala = tunnus_svg();
        $this->assertStringContainsString('data-tunnus="ala"', $ala);
        $this->assertStringContainsString('aria-hidden="true"', $ala);               // alatunnisteessa koriste
        $this->assertStringNotContainsString('tunnus__pisteet', $ala);               // pieni versio ilman pisteitä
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
        preg_match('/class="tunnus__auseklis" d="([^"]+)"/', tunnus_svg(), $m);
        $vitrupe = (string) file_get_contents(dirname(__DIR__, 3) . '/vitrupe/index.php');
        $this->assertStringContainsString($m[1], $vitrupe);                          // yhtenäinen ilme: sama tähti
    }
}
