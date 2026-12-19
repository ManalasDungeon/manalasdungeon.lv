<?php
declare(strict_types=1);

namespace Manala\Tests;

use PHPUnit\Framework\TestCase;

/** includes/jakokuva.php: sivukorttien kuvat ovat repossa ajantasaisina ja jaetaan GitHubin kautta. */
final class JakokuvaTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        require_once dirname(__DIR__, 3) . '/includes/tapaukset.php';
    }

    public function testJokaisellaKortillaOnAjantasainenKuvaRepossa(): void
    {
        $juuri = dirname(__DIR__, 3);
        $puuttuu = [];
        foreach (jakokuva_sivut() as $s) {
            foreach (SITE_LANGS as $lang) {
                $n = jakokuva_nimi($s, $lang);
                $this->assertNotNull($n, "$s ($lang): ei korttia");
                if (!is_file("$juuri/og/$n")) {
                    $puuttuu[] = $n;
                }
            }
        }
        $this->assertSame([], $puuttuu, 'Aja: php scripts/jakokuvat.php');
    }

    public function testRepossaEiVanhentuneitaKuvia(): void
    {
        $tunnetut = [];
        foreach (jakokuva_sivut() as $s) {
            foreach (SITE_LANGS as $lang) {
                $tunnetut[] = jakokuva_nimi($s, $lang);
            }
        }
        $repossa = array_map('basename', glob(dirname(__DIR__, 3) . '/og/*.png') ?: []);
        $this->assertSame([], array_values(array_diff($repossa, $tunnetut)), 'Aja: php scripts/jakokuvat.php');
    }

    public function testOsoiteGithubinKauttaJaTuntematonOmaltaPalvelimelta(): void
    {
        $this->assertSame(JK_ULKOINEN . 'og/' . jakokuva_nimi('cv', 'en'), jakokuva_url('cv', 'en'));
        $this->assertStringStartsWith('https://raw.githubusercontent.com/', jakokuva_ulkoinen('images/portfolio_linkedin.jpg'));
        $this->assertSame(SITE_URL . 'og/olematon.png', jakokuva_ulkoinen('og/olematon.png'));
    }
}
