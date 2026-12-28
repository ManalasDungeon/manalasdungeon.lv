<?php
declare(strict_types=1);

namespace Manala\Tests;

use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\TestCase;

/** includes/hronika.php: kronikan tapahtumat git-historiasta, kiinteät alut ja elävät luvut. */
final class HronikaTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        require_once dirname(__DIR__, 3) . '/includes/bootstrap.php';
        require_once dirname(__DIR__, 3) . '/includes/tapaukset.php';
        require_once dirname(__DIR__, 3) . '/includes/hronika.php';
    }

    public function testTapahtumatKuukausittainJaAikajarjestyksessa(): void
    {
        $kasvu = ['chronicle' => [
            ['key' => 'map', 'date' => '2026-12-19', 'sha' => 'caacfc8'],
            ['key' => 'start', 'date' => '2026-11-21', 'sha' => 'f2de876'],
            ['key' => 'tuntematon', 'date' => '2026-12-01', 'sha' => 'abcdef1'],        // ei tekstiä → ei näytetä
            ['key' => 'api', 'date' => 'eilen', 'sha' => 'x'],                         // rikkinäinen päivä → ohitetaan
            ['key' => 'tests500', 'date' => '2026-12-19', 'sha' => ''],
        ]];
        $h = hronika_tapahtumat($kasvu, 'fi');
        $this->assertSame(['2026-04', '2026-09', '2026-11', '2026-12'], array_column($h, 'kk'));
        $this->assertSame('perustaminen', $h[0]['tapahtumat'][0]['key']);              // sivusto nano.lv:ssä 4/2026
        $this->assertSame('passkey', $h[1]['tapahtumat'][0]['key']);                   // passkey 9/2026
        $this->assertSame(['map', 'tests500'], array_column($h[3]['tapahtumat'], 'key'));
        $this->assertSame('Elävä kartta', $h[3]['tapahtumat'][0]['otsikko']);
        $this->assertSame('caacfc8', $h[3]['tapahtumat'][0]['sha']);
        $this->assertSame('https://xn--mansviets-7bbf.lv/karte?lang=fi', $h[3]['tapahtumat'][0]['url']);
        $this->assertSame('', $h[3]['tapahtumat'][1]['sha']);
        $this->assertSame(['2026-04', '2026-09'], array_column(hronika_tapahtumat(null, 'lv'), 'kk'));   // ilman dataa vain kiinteät alut
    }

    public function testJokaisellaKasvuAvaimellaOnTekstit(): void
    {
        $py = (string) file_get_contents(dirname(__DIR__, 3) . '/scripts/kasvu.py');
        preg_match_all('/\("([a-z0-9_]+)", r"/', $py, $m);
        preg_match_all('/\("(tests\d+)", "\d{4}/', $py, $d);
        $tekstit = hronika_tekstit();
        foreach (array_merge($m[1], $d[1]) as $avain) {
            $this->assertArrayHasKey($avain, $tekstit, "kasvu.py:n avaimelle $avain puuttuu kronikan teksti");
        }
        $luokat = hronika_luokat();
        foreach ($tekstit as $avain => $t) {
            $this->assertArrayHasKey($t[0], $luokat, $avain);
            foreach ([2, 3, 4] as $k) { $this->assertNotSame('', $t[$k][0]); $this->assertNotSame('', $t[$k][1]); }
        }
    }

    public function testElavatLuvut(): void
    {
        $nyt = (new DateTimeImmutable('2026-12-20 12:00', new DateTimeZone('Europe/Riga')))->getTimestamp();
        $l = hronika_luvut(['commits' => 98, 'code_lines' => 29856],
                           ['tests' => ['counts' => ['selain' => [410, 410], 'phpunit' => [163, 163], 'python' => [113, 113], 'galleria' => [22, 22]]],
                            'uptime' => ['strip' => [['pct' => 100.0], ['pct' => 99.9]]]], $nyt);
        $this->assertSame(263, $l['paivat']);                                         // 1.4.2026 alkaen
        $this->assertSame(708, $l['testit']);
        $this->assertSame([98, 29856, 99.95], [$l['commitit'], $l['rivit'], $l['kaynnissa']]);
        $this->assertSame(['testit' => null, 'commitit' => null], array_intersect_key(hronika_luvut(null, null, $nyt), ['testit' => 1, 'commitit' => 1]));
        $this->assertSame('MMXXVI', hronika_roomalainen(2026));
        $this->assertSame('IV', hronika_roomalainen(4));
    }
}
