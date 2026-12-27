<?php
declare(strict_types=1);

namespace Manala\Tests;

use PHPUnit\Framework\TestCase;

/**
 * kielivalitsin() (includes/bootstrap.php): yksi yhteinen kielivalitsin koko pääsivustolle.
 * Valvoo merkintää ja sitä, ettei sivuille palaa omia valitsimia (Vitrupella oma ilme, ei mukana).
 */
final class KielivalitsinTest extends TestCase
{
    /** Pääsivuston sivut, joilla on kielivalitsin. */
    private const SIVUT = ['index.php', 'portfolio.php', 'arhitektura.php', 'tapaus.php', 'cv.php', 'api.php', 'statuss.php',
        'blogi.php', 'zina.php', 'celojums.php', 'vidzeme.php', 'karte.php', 'hronika.php', 'joga.php', 'pranajama.php', 'linkit.php',
        'viesu_gramata.php', 'privatums.php', 'palaute.php', '404.php'];

    public function testMerkinta(): void
    {
        $html = kielivalitsin('en', static fn(string $lg): string => '/sivu?lang=' . $lg, 'tumma', 'oma-paikka');
        $this->assertStringStartsWith('<nav class="kv kv--tumma oma-paikka" aria-label="Language">', $html);
        $this->assertSame(3, substr_count($html, 'class="kv__k"'));
        $this->assertSame(1, substr_count($html, 'aria-current="page"'));
        $this->assertMatchesRegularExpression('~hreflang="en" lang="en" aria-current="page">~', $html);
        foreach (['lv', 'en', 'fi'] as $lg) {
            $this->assertStringContainsString('href="/sivu?lang=' . $lg . '" hreflang="' . $lg . '"', $html);
        }
        $this->assertSame(3, substr_count($html, '<svg class="kv__lippu"'));   // SVG-liput: emojit näkyvät Windowsissa kirjaimina
        $this->assertSame(3, substr_count($html, 'aria-hidden="true"'));
        $this->assertStringEndsWith('</nav>', $html);
    }

    public function testMuunnelmat(): void
    {
        $url = static fn(string $lg): string => '/x/' . $lg;
        $paate = kielivalitsin('fi', $url, 'paate');
        $this->assertStringContainsString('class="kv kv--paate"', $paate);
        $this->assertStringContainsString('aria-label="Kieli"', $paate);
        $this->assertStringNotContainsString('<svg', $paate);                       // komentorivi-ilmeessä ei lippuja
        $div = kielivalitsin('lv', $url, 'vaalea', 'cv-lang', 'div');               // jo <nav>:in sisällä
        $this->assertStringStartsWith('<div class="kv kv--vaalea cv-lang">', $div);
        $this->assertStringNotContainsString('aria-label', $div);
        $this->assertStringEndsWith('</div>', $div);
        $this->assertStringContainsString('&amp;', kielivalitsin('lv', static fn(string $lg): string => '/?a=1&lang=' . $lg));
    }

    public function testSivutKayttavatYhteistaValitsinta(): void
    {
        $juuri = dirname(__DIR__, 3);
        foreach (self::SIVUT as $sivu) {
            $php = (string) file_get_contents($juuri . '/' . $sivu);
            $this->assertSame(1, substr_count($php, 'kielivalitsin($lang'), $sivu . ': kielivalitsin() kerran');
            if ($sivu !== 'arhitektura.php') {                                       // arkkitehtuurisivun URL-esimerkeissä liput kuuluvat sisältöön
                $this->assertDoesNotMatchRegularExpression('~🇱🇻|🇬🇧|🇫🇮~u', $php, $sivu . ': ei omia emoji-lippuja valitsimessa');
            }
        }
        foreach (glob($juuri . '/*.css') ?: [] as $css) {
            $this->assertDoesNotMatchRegularExpression('~\.(lang|pf-lang|cv-lang|st-lang|zinas-lang|cel-lang|vz-lang|hr-lang|jg-lang|lk-lang|gb-lang|pr-lang)\s+a\s*[{.\[]~',
                (string) file_get_contents($css), basename($css) . ': valitsimen ulkoasu kuuluu yhteinen.css:n .kv:hen');
        }
    }
}
