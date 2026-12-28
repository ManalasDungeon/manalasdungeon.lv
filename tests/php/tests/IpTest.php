<?php
declare(strict_types=1);

namespace Manala\Tests;

use PHPUnit\Framework\TestCase;

/** includes/ip.php: IP-osoitteen tiiviste salaisella avaimella (vieraskirja, palaute, CSP-raportti). */
final class IpTest extends TestCase
{
    public function testTiivisteOnAvaimellinenJaKayttokohtainen(): void
    {
        $a = ip_tiiviste('vieraskirja', '203.0.113.7');
        $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $a);
        $this->assertSame($a, ip_tiiviste('vieraskirja', '203.0.113.7'));            // pysyvä: pyyntörajat toimivat
        $this->assertNotSame($a, ip_tiiviste('palaute', '203.0.113.7'));             // käyttökohteet erillään
        $this->assertNotSame($a, ip_tiiviste('vieraskirja', '203.0.113.8'));
        // Vanha muoto (kiinteä suola repossa) ei saa enää täsmätä
        $this->assertNotSame(hash('sha256', '203.0.113.7|manala_salt'), $a);
        $this->assertGreaterThanOrEqual(64, strlen(ip_suola()));
    }

    public function testVanhaaKiinteaaSuolaaEiKayteta(): void
    {
        $juuri = dirname(__DIR__, 3);
        foreach (['palaute.php', 'csp-raportti.php'] as $f) {   // vieraskirja: manāsvietās.lv
            $koodi = (string) file_get_contents($juuri . '/' . $f);
            $this->assertStringNotContainsString("REMOTE_ADDR'] ?? '') . '|", $koodi, $f);
            $this->assertStringContainsString('ip_tiiviste(', $koodi, $f);
        }
    }
}
