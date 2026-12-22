<?php
declare(strict_types=1);

namespace Manala\Tests;

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../../varmuuskopio/palautus_lib.php';

/** Varmuuskopion palautustestin apufunktiot: SQL:n jako, odotetut rivimäärät, kohdekannan suoja. */
final class PalautusTest extends TestCase
{
    private const SQL = "-- manalasdungeon.lv varmuuskopio\nSET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\n\n"
        . "-- zinas\nDROP TABLE IF EXISTS `zinas`;\nCREATE TABLE `zinas` (\n  `id` int NOT NULL\n);\n"
        . "INSERT INTO `zinas` VALUES\n(1,'a; b'),\n(2,'rivi\\nkaksi'),\n(3,NULL);\n\n"
        . "-- tyhja\nDROP TABLE IF EXISTS `tyhja`;\nCREATE TABLE `tyhja` (\n  `x` int\n);\n\n"
        . "-- vitals\nCREATE TABLE `vi``tals` (\n  `n` int\n);\nINSERT INTO `vi``tals` VALUES\n(5);\n"
        . "SET FOREIGN_KEY_CHECKS=1;\n";

    public function testLauseetJaKommentit(): void
    {
        $l = palautus_lauseet(self::SQL);
        $this->assertCount(10, $l);
        $this->assertSame('SET NAMES utf8mb4', $l[0]);
        foreach ($l as $lause) {
            $this->assertStringNotContainsString('-- ', $lause);
        }
        $this->assertStringContainsString("'a; b'", $l[4]);          // puolipiste datassa ei katkaise lausetta
        $this->assertSame(palautus_lauseet(str_replace("\n", "\r\n", self::SQL)), $l);
    }

    public function testOdotetutRivimaarat(): void
    {
        $this->assertSame(['tyhja' => 0, 'vi`tals' => 1, 'zinas' => 3], palautus_odotetut(palautus_lauseet(self::SQL)));
    }

    public function testKohdekannanSuoja(): void
    {
        $this->assertNull(palautus_kohde_virhe('manalasd_palautus', 'manalasd_main'));
        $this->assertNull(palautus_kohde_virhe('restore_test', 'manalasd_main'));
        $this->assertNotNull(palautus_kohde_virhe('manalasd_main', 'manalasd_main'));
        $this->assertNotNull(palautus_kohde_virhe('MANALASD_MAIN', 'manalasd_main'));
        $this->assertNotNull(palautus_kohde_virhe('manalasd_testi', 'manalasd_main'));   // nimestä puuttuu "palautus"
        $this->assertNotNull(palautus_kohde_virhe('', 'manalasd_main'));
        $this->assertNotNull(palautus_kohde_virhe('palautus;DROP', 'manalasd_main'));
    }

    public function testVainVarmuuskopionLauseet(): void
    {
        $this->assertSame([], palautus_kielletyt(palautus_lauseet(self::SQL)));
        foreach (["USE manalasd_main", "DROP DATABASE manalasd_main", "CREATE DATABASE x",
                  "DROP TABLE IF EXISTS `manalasd_main`.`zinas`", "INSERT INTO `manalasd_main`.`zinas` VALUES\n(1)",
                  "CREATE TABLE `a`.`b` (\n x int\n)", "DELETE FROM `zinas`", "GRANT ALL ON *.* TO x",
                  "SET FOREIGN_KEY_CHECKS=0; DROP DATABASE x"] as $l) {
            $this->assertCount(1, palautus_kielletyt([$l]), $l);
        }
    }

    public function testErot(): void
    {
        $this->assertSame([], palautus_erot(['a' => 1, 'b' => 0], ['b' => 0, 'a' => 1]));
        $this->assertSame(['a: 2 riviä odotettu, 1 palautui', 'b: taulu puuttuu', 'c: ylimääräinen taulu'],
            palautus_erot(['a' => 2, 'b' => 0], ['a' => 1, 'c' => 4]));
    }

    public function testUusin(): void
    {
        $d = sys_get_temp_dir() . '/palautus-' . bin2hex(random_bytes(4));
        mkdir($d);
        $this->assertNull(palautus_uusin($d));
        foreach (['manalas-2026-12-07.sql.gz', 'manalas-2026-12-14.sql.gz', 'manalas-2026-12-21.json', 'palautustesti.json'] as $f) {
            touch("$d/$f");
        }
        $this->assertSame("$d/manalas-2026-12-14.sql.gz", palautus_uusin($d . '/'));
        array_map('unlink', glob("$d/*") ?: []);
        rmdir($d);
    }
}
