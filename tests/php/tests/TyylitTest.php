<?php
declare(strict_types=1);

namespace Manala\Tests;

use PHPUnit\Framework\TestCase;

/**
 * Sivuston värit (yhteinen.css :root): viini- ja kultasävyt tulevat muuttujista eivätkä ala taas hajota.
 * Valvoo, että yhdistetyt sävyt eivät palaa tyyleihin kovakoodattuina ja että var(--md-x, #arvo)
 * -varamuotojen arvot (Vitrupen ja ylläpidon kanssa jaetut tyylit) vastaavat muuttujia.
 */
final class TyylitTest extends TestCase
{
    /** Yhdistetyt sävyt → muuttuja, jonka arvon ne saivat. */
    private const YHDISTETYT = [
        '#9e1b32' => '--md-viini',
        '#8d2027' => '--md-viini-syva', '#8b1a2b' => '--md-viini-syva', '#8c1d2f' => '--md-viini-syva', '#8a1a2e' => '--md-viini-syva',
        '#6f181e' => '--md-viini-tumma', '#7e1528' => '--md-viini-tumma',
        '#9e3039' => '--md-lippu',
        '#e4c77a' => '--md-kulta', '#eace82' => '--md-kulta', '#e5cb7a' => '--md-kulta', '#e4c56a' => '--md-kulta', '#e9c96e' => '--md-kulta',
        '#f3d98a' => '--md-kulta-vaalea', '#f0cf7a' => '--md-kulta-vaalea',
        '#c9973a' => '--md-kulta-tumma', '#d9a23a' => '--md-kulta-tumma',
        '#e3b341' => '--md-meripihka',
    ];
    /** Omat ilmeensä pitävät tiedostot: juhlateemat ja ylläpitosivut (eivät lataa yhteinen.css:ää). */
    private const OHITETTAVAT = ['yhteinen.css', 'syntymapaiva.css', 'itsenaisyys.css', 'blogi_admin.css', 'tilastot.css', 'viesu_admin.css', 'vestules_admin.css', 'fonts.css'];

    /** @return array<string, string> muuttuja => arvo */
    private static function muuttujat(): array
    {
        $css = (string) file_get_contents(dirname(__DIR__, 3) . '/yhteinen.css');
        preg_match_all('/^\s*(--md-[a-z-]+):\s*(#[0-9a-f]{6});/mi', $css, $m, PREG_SET_ORDER);
        $v = [];
        foreach ($m as [, $nimi, $arvo]) {
            $v[$nimi] = strtolower($arvo);
        }
        return $v;
    }

    public function testMuuttujatMaariteltyKerran(): void
    {
        $v = self::muuttujat();
        $this->assertCount(8, $v);
        foreach (array_unique(array_values(self::YHDISTETYT)) as $nimi) {
            $this->assertArrayHasKey($nimi, $v, $nimi);
        }
        $this->assertCount(count($v), array_unique($v), 'jokaisella muuttujalla oma arvo');
    }

    public function testEiKovakoodattujaBrandivareja(): void
    {
        $v = self::muuttujat();
        $juuri = dirname(__DIR__, 3);
        $loydot = [];
        foreach (glob($juuri . '/*.css') ?: [] as $polku) {
            $tiedosto = basename($polku);
            if (in_array($tiedosto, self::OHITETTAVAT, true)) {
                continue;
            }
            $css = (string) file_get_contents($polku);
            // var(--md-x, #arvo): varan on oltava sama kuin muuttujan arvo
            preg_match_all('/var\((--md-[a-z-]+),\s*(#[0-9a-fA-F]{6})\)/', $css, $varat, PREG_SET_ORDER);
            foreach ($varat as [, $nimi, $arvo]) {
                $this->assertSame($v[$nimi] ?? null, strtolower($arvo), "$tiedosto: var($nimi, $arvo)");
            }
            $ilmanVaroja = (string) preg_replace('/var\(--md-[a-z-]+,\s*#[0-9a-fA-F]{6}\)/', '', $css);
            preg_match_all('/#[0-9a-fA-F]{6}\b/', $ilmanVaroja, $hex);
            foreach ($hex[0] as $h) {
                if (isset(self::YHDISTETYT[strtolower($h)])) {
                    $loydot[] = "$tiedosto: $h → var(" . self::YHDISTETYT[strtolower($h)] . ')';
                }
            }
        }
        $this->assertSame([], $loydot);
    }
}
