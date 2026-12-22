<?php
declare(strict_types=1);

namespace Manala\Tests;

use PHPUnit\Framework\TestCase;

/**
 * Tietoturvaotsakkeiden regressio. Testipalvelin (php -S) ei lue .htaccess:ia, joten selaintestit eivät näe
 * otsakkeita: tämä testi lukee ne suoraan .htaccess:stä ja CSP:n includes/bootstrap.php:stä. Tuotannossa
 * tila.py mittaa samat otsakkeet 5 minuutin välein ja hälyttää sähköpostilla, jos jokin puuttuu.
 */
final class TurvaotsakkeetTest extends TestCase
{
    private static function juuri(): string
    {
        return dirname(__DIR__, 3);
    }

    /**
     * .htaccess:n yleiset Header set -rivit (FilesMatch-lohkojen sisäiset pois): nimi (pienin kirjaimin) => arvo.
     * @return array<string, string>
     */
    private static function otsakkeet(string $htaccess): array
    {
        $tulos = [];
        $sisalla = 0;
        foreach (preg_split('/\R/', $htaccess) ?: [] as $rivi) {
            $r = trim($rivi);
            if (preg_match('~^<(FilesMatch|Files|If|Location)\b~i', $r)) { $sisalla++; continue; }
            if (preg_match('~^</(FilesMatch|Files|If|Location)>~i', $r)) { $sisalla--; continue; }
            if ($sisalla === 0 && preg_match('~^Header\s+(?:always\s+)?set\s+([A-Za-z-]+)\s+"([^"]*)"~i', $r, $m)) {
                $tulos[strtolower($m[1])] = $m[2];
            }
        }
        return $tulos;
    }

    public function testHtaccessLahettaaTurvaotsakkeet(): void
    {
        $h = self::otsakkeet((string) file_get_contents(self::juuri() . '/.htaccess'));
        self::assertMatchesRegularExpression('~max-age=(\d+)~', $h['strict-transport-security'] ?? '', 'HSTS');
        preg_match('~max-age=(\d+)~', $h['strict-transport-security'] ?? '', $m);
        self::assertGreaterThanOrEqual(15552000, (int) ($m[1] ?? 0), 'HSTS vähintään puoli vuotta');
        self::assertSame('nosniff', $h['x-content-type-options'] ?? null);
        self::assertContains($h['x-frame-options'] ?? null, ['SAMEORIGIN', 'DENY']);
        self::assertContains($h['referrer-policy'] ?? null, ['strict-origin-when-cross-origin', 'strict-origin', 'same-origin', 'no-referrer']);
        foreach (['camera=()', 'microphone=()', 'geolocation=()'] as $p) {
            self::assertStringContainsString($p, $h['permissions-policy'] ?? '', 'Permissions-Policy: ' . $p);
        }
        // HSTS lähetetään myös virhevastauksissa (always)
        self::assertMatchesRegularExpression('~^\s*Header\s+always\s+set\s+Strict-Transport-Security~mi', (string) file_get_contents(self::juuri() . '/.htaccess'));
    }

    public function testJasenninOhittaaTiedostokohtaisetLohkot(): void
    {
        $h = self::otsakkeet("<IfModule mod_headers.c>\n  Header set X-Frame-Options \"DENY\"\n  <FilesMatch \"\\.css$\">\n    Header set X-Frame-Options \"ALLOWALL\"\n  </FilesMatch>\n</IfModule>");
        self::assertSame(['x-frame-options' => 'DENY'], $h);
    }

    public function testPhpEiLahetaOtsakkeitaUudelleen(): void
    {
        // LiteSpeed ei korvaa PHP:n otsakkeita vaan lähettää molemmat ("nosniff, nosniff" → Observatory hylkää)
        $loydot = [];
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(self::juuri(), \FilesystemIterator::SKIP_DOTS));
        foreach ($it as $f) {
            $polku = (string) $f;
            if (!str_ends_with($polku, '.php') || preg_match('~/(tests|vendor|node_modules|\.git)/~', $polku)) {
                continue;
            }
            if (preg_match('~header\(\s*[\'"](X-Frame-Options|X-Content-Type-Options|Referrer-Policy|Permissions-Policy|Strict-Transport-Security)\s*:~i',
                (string) file_get_contents($polku), $m)) {
                $loydot[] = substr($polku, strlen(self::juuri()) + 1) . ': ' . $m[1];
            }
        }
        self::assertSame([], $loydot);
    }

    public function testSisaltoturvallisuuskaytanto(): void
    {
        self::assertTrue(CSP_ENFORCE, 'CSP on voimassa (ei pelkkä Report-Only)');
        $p = csp_policy('TESTI');
        $d = [];
        foreach ($p as $rivi) {
            [$nimi, $arvo] = array_pad(explode(' ', $rivi, 2), 2, '');
            $d[$nimi] = $arvo;
        }
        self::assertSame("'self'", $d['default-src']);
        self::assertSame("'self' 'nonce-TESTI'", $d['script-src'], 'skriptit vain omalta palvelimelta tai noncella');
        self::assertStringNotContainsString('unsafe', $d['script-src']);
        self::assertSame("'none'", $d['object-src']);
        self::assertSame("'self'", $d['base-uri']);
        self::assertSame("'self'", $d['form-action']);
        self::assertSame("'self'", $d['frame-ancestors'] ?? null);
        self::assertSame('/csp-raportti.php', $d['report-uri']);
        self::assertArrayNotHasKey('frame-ancestors', array_flip(array_map(static fn(string $r): string => explode(' ', $r)[0], csp_policy('x', false))),
            'Report-Only-tilassa frame-ancestors jätetään pois');
    }

    public function testVitrupenKaytanto(): void
    {
        $koodi = (string) file_get_contents(self::juuri() . '/vitrupe/lang.php');
        self::assertStringContainsString("\"script-src 'self'\"", $koodi);
        self::assertStringContainsString("\"object-src 'none'\"", $koodi);
        self::assertStringContainsString("\"frame-ancestors 'self'\"", $koodi);
        self::assertDoesNotMatchRegularExpression("~script-src[^\"]*unsafe~", $koodi);
    }
}
