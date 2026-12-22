<?php
declare(strict_types=1);

namespace Manala\Tests;

use PHPUnit\Framework\TestCase;

/**
 * Pääsivuston yhteiset palat: selaimen yläpalkin väri (teemavari), etusivulle vievän linkin
 * teksti (koti_teksti) ja paluupainike (takaisin_linkki). Vitrupe ja juhlateemasivut eivät mukana.
 */
final class YhtenaisyysTest extends TestCase
{
    /** sivu => ilme */
    private const VARIT = ['index.php' => null, 'portfolio.php' => 'viini', 'tapaus.php' => 'viini', 'arhitektura.php' => 'viini',
        'cv.php' => 'viini', 'blogi.php' => 'viini', 'zina.php' => 'viini', 'celojums.php' => 'viini', 'vidzeme.php' => 'viini',
        'karte.php' => 'viini', 'joga.php' => 'viini', 'privatums.php' => 'viini', '404.php' => 'viini', 'viesu_gramata.php' => 'viini',
        'palaute.php' => 'viini', 'hronika.php' => 'tumma', 'linkit.php' => 'tumma', 'api.php' => 'paate', 'statuss.php' => 'paate'];

    /** sivu => paluupainikkeen muunnelma */
    private const PALUU = ['blogi.php' => 'tumma', 'zina.php' => 'tumma', 'celojums.php' => 'tumma', 'vidzeme.php' => 'tumma',
        'karte.php' => 'tumma', 'joga.php' => 'tumma', 'viesu_gramata.php' => 'tumma', 'hronika.php' => 'tumma',
        'cv.php' => 'vaalea', 'privatums.php' => 'vaalea'];

    private static function juuri(): string
    {
        return dirname(__DIR__, 3);
    }

    public function testTeemavari(): void
    {
        $this->assertSame('<meta name="theme-color" content="#8d2027">', teemavari());
        $this->assertSame('<meta name="theme-color" content="#3a0913">', teemavari('tumma'));
        $this->assertSame('<meta name="theme-color" content="#0d1117">', teemavari('paate'));
        $this->assertSame('<meta name="theme-color" content="#9e3039">', teemavari('lippu'));
        $this->assertSame(teemavari(), teemavari('tuntematon'));
    }

    public function testJokaSivullaYksiTeemavari(): void
    {
        foreach (self::VARIT as $sivu => $ilme) {
            $php = (string) file_get_contents(self::juuri() . '/' . $sivu);
            $this->assertSame(1, substr_count($php, 'teemavari('), $sivu . ': teemavari() kerran');
            $this->assertStringNotContainsString('name="theme-color"', $php, $sivu . ': ei omaa theme-color-arvoa');
            if ($ilme !== null) {
                $this->assertStringContainsString($ilme === 'viini' ? 'teemavari()' : "teemavari('$ilme')", $php, $sivu);
            }
        }
    }

    public function testKotiteksti(): void
    {
        $this->assertSame(['Sākumlapa', 'Home', 'Etusivu'], [koti_teksti('lv'), koti_teksti('en'), koti_teksti('fi')]);
        $this->assertSame(['Atpakaļ uz sākumlapu', 'Back to the home page', 'Takaisin etusivulle'],
            [koti_teksti('lv', true), koti_teksti('en', true), koti_teksti('fi', true)]);
        // vanhat rinnakkaiset sanamuodot eivät palaa sivuille
        foreach (array_keys(self::VARIT) + ['x' => 'palaute_tekstit.php', 'y' => 'includes/karte.php', 'z' => 'includes/hronika.php'] as $sivu) {
            $php = (string) file_get_contents(self::juuri() . '/' . $sivu);
            $this->assertDoesNotMatchRegularExpression("~=>\\s*'(←\\s*)?(Sākums|Uz sākumlapu|Atpakaļ uz sākumu|Home page|Back to home|Go to the home page|Etusivulle)'~u",
                $php, $sivu . ': etusivun linkin teksti tulee koti_teksti():stä');
        }
    }

    public function testPaluupainike(): void
    {
        $a = '<a class="paluu paluu--vaalea cv-back" href="/x?a=1&amp;b=2"><span class="paluu__nuoli" aria-hidden="true">&larr;</span> Etusivu</a>';
        // oma nav-maamerkki (axe: region), paitsi kun linkki on jo navin sisällä
        $this->assertSame('<nav class="paluu-nav" aria-label="Etusivu">' . $a . '</nav>', takaisin_linkki('/x?a=1&b=2', 'Etusivu', 'vaalea', 'cv-back'));
        $this->assertSame($a, takaisin_linkki('/x?a=1&b=2', 'Etusivu', 'vaalea', 'cv-back', false));
        foreach (self::PALUU as $sivu => $m) {
            $php = (string) file_get_contents(self::juuri() . '/' . $sivu);
            $this->assertSame(1, substr_count($php, 'takaisin_linkki('), $sivu . ': takaisin_linkki() kerran');
            $this->assertStringContainsString("'$m', ", $php, $sivu . ': muunnelma ' . $m);
        }
        foreach (glob(self::juuri() . '/*.css') ?: [] as $css) {
            $this->assertDoesNotMatchRegularExpression('~\.(zinas|cel|vz|jg|gb|hr|cv|pr)-back\s*(:hover)?\s*\{[^}]*(background|color)\s*:~',
                (string) file_get_contents($css), basename($css) . ': paluupainikkeen ulkoasu kuuluu yhteinen.css:n .paluu:un');
        }
    }
}
