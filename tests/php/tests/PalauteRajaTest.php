<?php
declare(strict_types=1);

namespace Manala\Tests;

use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__, 3) . '/includes/palaute_raja.php';

/** Palautelomakkeen pyyntöraja: syy erottaa "odota hetki" ja "kokeile huomenna" -viestit. */
final class PalauteRajaTest extends TestCase
{
    private string $file;

    protected function setUp(): void
    {
        $this->file = (string) tempnam(sys_get_temp_dir(), 'raja');
    }

    protected function tearDown(): void
    {
        @unlink($this->file);
    }

    public function testValiJaPaivaraja(): void
    {
        $t = 1_800_000_000;
        $this->assertSame('ok', \palaute_raja($this->file, 'a', $t, 60, 3, 40));
        $this->assertSame('vali', \palaute_raja($this->file, 'a', $t + 30, 60, 3, 40));
        $this->assertSame('ok', \palaute_raja($this->file, 'a', $t + 61, 60, 3, 40));
        $this->assertSame('ok', \palaute_raja($this->file, 'a', $t + 122, 60, 3, 40));
        $this->assertSame('paiva', \palaute_raja($this->file, 'a', $t + 200, 60, 3, 40));   // 3 / vrk täynnä
        $this->assertSame('ok', \palaute_raja($this->file, 'b', $t + 200, 60, 3, 40));      // toinen IP saa
        $this->assertSame('ok', \palaute_raja($this->file, 'a', $t + 86400 + 1, 60, 3, 40)); // vuorokausi kulunut
    }

    public function testKokoSivustonRaja(): void
    {
        $t = 1_800_000_000;
        $this->assertSame('ok', \palaute_raja($this->file, 'a', $t, 60, 5, 2));
        $this->assertSame('ok', \palaute_raja($this->file, 'b', $t + 1, 60, 5, 2));
        $this->assertSame('paiva', \palaute_raja($this->file, 'c', $t + 2, 60, 5, 2));
        $data = json_decode((string) file_get_contents($this->file), true);
        $avaimet = array_keys($data);
        sort($avaimet);
        $this->assertSame(['_all', 'a', 'b'], $avaimet);                                   // vain tiivisteet ja ajat
    }
}
