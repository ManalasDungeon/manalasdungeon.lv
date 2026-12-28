<?php
declare(strict_types=1);

namespace Manala\Tests;

use PHPUnit\Framework\TestCase;

/** includes/komento.php: Dungeon Command Centerin hakemisto (sivut, toiminnot, case-tarinat). */
final class KomentoTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        require_once dirname(__DIR__, 3) . '/includes/bootstrap.php';
        require_once dirname(__DIR__, 3) . '/includes/komento.php';
    }

    public function testSamatKohteetKaikillaKielilla(): void
    {
        $idt = null;
        foreach (['lv', 'en', 'fi'] as $lg) {
            $h = komento_hakemisto($lg);
            $this->assertSame($lg, $h['lang']);
            $omat = array_column($h['kohteet'], 'id');
            $this->assertSame(count($omat), count(array_unique($omat)), 'id:t yksilöllisiä');
            if ($idt !== null) { $this->assertSame($idt, $omat); }
            $idt = $omat;
            $this->assertSame(array_keys(komento_ui('lv')), array_keys($h['ui']));
            $this->assertCount(8, $h['hiukkaset']);
        }
    }

    public function testJokainenSivuMukanaJaLinkitSisaisia(): void
    {
        $h = komento_hakemisto('en');
        $idt = array_column($h['kohteet'], 'id');
        foreach (CLEAN_PAGES as $sivu) {
            if ($sivu === 'rss') { continue; }                                    // RSS on toiminto
            $this->assertContains('sivu-' . $sivu, $idt, $sivu);
        }
        foreach ($h['kohteet'] as $k) {
            $this->assertNotSame('', $k['otsikko']);
            $this->assertContains($k['laji'], ['sivu', 'toiminto', 'tapaus']);
            if (isset($k['url'])) {
                $this->assertMatchesRegularExpression('#^https://(manalasdungeon\.lv|xn--mansviets-7bbf\.lv)/#', $k['url'], $k['id']);   // siirretyt sivut: manāsvietās.lv
                $this->assertStringContainsString('lang=en', $k['url'] . (str_contains($k['url'], '/vitrupe/en/') ? 'lang=en' : ''), $k['id']);
            }
            if ($k['laji'] === 'toiminto') {
                $this->assertContains($k['toiminto'], ['saa', 'tila', 'uutiset', 'kieli', 'linkki', 'hiukkaset', 'kopioi', 'auseklis']);
            }
        }
    }

    public function testAvainsanatToimivatKielestaRiippumatta(): void
    {
        $saa = array_values(array_filter(komento_hakemisto('fi')['kohteet'], static fn(array $k): bool => $k['id'] === 'saa'))[0];
        foreach (['weather', 'laiks', 'saa', 'cesis'] as $sana) {
            $this->assertStringContainsString($sana, $saa['sanat']);              // sama toiminto löytyy kaikilla kielillä
        }
    }
}
