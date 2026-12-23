<?php
declare(strict_types=1);

namespace Manala\Tests;

use PHPUnit\Framework\TestCase;

/** Tietokantakatkon "palaa pian" -sivu (includes/katko.php). */
final class KatkoTest extends TestCase
{
    public function testSivuKaikillaKielilla(): void
    {
        foreach (['lv' => 'Mirklīti', 'en' => 'Back in a moment', 'fi' => 'Hetki vain'] as $lang => $otsikko) {
            $html = katko_html($lang, '/blogi');
            $this->assertStringContainsString('<html lang="' . $lang . '">', $html);
            $this->assertStringContainsString('<title>' . $otsikko, $html);
            $this->assertStringContainsString('<meta name="robots" content="noindex">', $html);
            $this->assertStringContainsString('<main id="sisalto"', $html);
            $this->assertStringContainsString('class="mdf', $html);           // yhteinen alatunniste
            $q = $lang === 'lv' ? '' : '?lang=' . $lang;
            $this->assertStringContainsString('href="/blogi' . $q . '"', $html);   // yritä uudelleen samaan osoitteeseen
            $this->assertStringContainsString('href="/statuss' . $q . '"', $html);
        }
    }

    public function testKieliJaPolku(): void
    {
        $vanha = $_GET;
        $_GET = ['lang' => 'fi'];
        $this->assertSame('fi', katko_kieli());
        $_GET = ['lang' => ['x']];
        $this->assertSame('lv', katko_kieli());
        $_GET = ['lang' => 'de'];
        $this->assertSame('lv', katko_kieli());
        $_GET = $vanha;

        $vanhaUri = $_SERVER['REQUEST_URI'] ?? null;
        $_SERVER['REQUEST_URI'] = '/blogi/3-joulu?lang=fi';
        $this->assertSame('/blogi/3-joulu', katko_polku());
        $_SERVER['REQUEST_URI'] = '/blogi/"><script>';
        $this->assertSame('/', katko_polku());
        $_SERVER['REQUEST_URI'] = $vanhaUri;
    }

    public function testSivutKayttavatSuojaa(): void
    {
        foreach (['blogi.php', 'zina.php', 'celojums.php', 'viesu_gramata.php'] as $f) {
            $src = (string) file_get_contents(__DIR__ . '/../../../' . $f);
            $db = strpos($src, "require __DIR__ . '/db_config.php';");
            $suoja = strpos($src, 'katko_suoja();');
            $this->assertNotFalse($db, $f);
            $this->assertNotFalse($suoja, "$f: katko_suoja() puuttuu");
            $this->assertGreaterThan($db, $suoja, "$f: katko_suoja() heti db_config.php:n jälkeen");
            $eka = strpos($src, 'db()');
            $this->assertNotFalse($eka, $f);
            $this->assertGreaterThan($suoja, $eka, "$f: katko_suoja() ennen ensimmäistä tietokantakyselyä");
        }
    }
}
