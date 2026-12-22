<?php
declare(strict_types=1);

namespace Manala\Tests;

use PHPUnit\Framework\TestCase;

/**
 * Käännösavainten täydellisyys: jokaisessa kolmikielisessä tekstitaulukossa ('lv' / 'en' / 'fi') on kaikilla
 * kielillä samat avaimet ja yhtä monta alkiota. Taulukot luetaan lähdekoodista (token_get_all), joten testi kattaa
 * sivujen $T-taulukot, include-funktiot (karte_tekstit, komento_ui, hronika_ui, taivas, jakokuvat …) ja palautteen
 * tekstit ilman, että sivuja tarvitsee ajaa. Tyhjä taulukko = kieli käyttää lähdetekstiä (API:n englanti tulee
 * OpenAPI-kuvauksesta). Vitrupen kielitiedostot lv/en/fi.php verrataan keskenään.
 */
final class KaannoksetTest extends TestCase
{
    private static function juuri(): string
    {
        return dirname(__DIR__, 3);
    }

    /** @return list<array{tiedosto: string, rivi: int, kielet: array<string, mixed>}> */
    private static function kolmikieliset(): array
    {
        $tulos = [];
        $juuri = self::juuri();
        foreach (array_merge(glob($juuri . '/*.php') ?: [], glob($juuri . '/includes/*.php') ?: []) as $f) {
            $p = new Taulukot((string) file_get_contents($f));
            foreach ($p->kaikki as $t) {
                $a = $t['arvot'];
                if (array_key_exists('lv', $a) || array_key_exists('en', $a) || array_key_exists('fi', $a)) {
                    $tulos[] = ['tiedosto' => basename($f), 'rivi' => $t['rivi'], 'kielet' => $a];
                }
            }
        }
        return $tulos;
    }

    public function testJasenninLoytaaPuuttuvanAvaimen(): void
    {
        $koodi = "<?php\n\$T = ['lv' => ['a' => 'x', 'b' => ['c' => 1, 'd' => 2], 'l' => ['p', 'q']],\n"
               . " 'en' => ['a' => 'x', 'b' => ['c' => 1, 'd' => 2], 'l' => ['p', 'q']],\n"
               . " 'fi' => ['a' => 'x', 'b' => ['c' => 1], 'l' => ['p'], 'z' => f(['k' => 1])]];";
        $p = new Taulukot($koodi);
        $ylin = end($p->kaikki);
        self::assertIsArray($ylin);
        self::assertSame(['lv', 'en', 'fi'], array_keys($ylin['arvot']));
        self::assertSame(['.z ylimääräinen', '.b.d puuttuu', '.l: 2 / 1 alkiota'],
            rakenne_erot($ylin['arvot']['lv'], $ylin['arvot']['fi']));
        self::assertSame([], rakenne_erot($ylin['arvot']['lv'], $ylin['arvot']['en']));
        // indeksointi ei ole taulukko, ja merkkijonon hakasulkeet eivät sotke
        $q = new Taulukot("<?php\n\$x = \$T['lv']['a'] . '[ei]'; \$y = [1, 2];");
        self::assertCount(1, $q->kaikki);
    }

    public function testKaikillaKielillaSamatAvaimet(): void
    {
        $taulukot = self::kolmikieliset();
        $kolme = array_filter($taulukot, static fn(array $t): bool => is_array($t['kielet']['lv'] ?? null)
            && array_key_exists('en', $t['kielet']) && array_key_exists('fi', $t['kielet']));
        self::assertGreaterThanOrEqual(45, count($kolme), 'jäsennin löytää kolmikieliset taulukot');
        $erot = [];
        foreach ($kolme as $t) {
            foreach (['en', 'fi'] as $k) {
                foreach (rakenne_erot($t['kielet']['lv'], $t['kielet'][$k], $k) as $e) {
                    $erot[] = $t['tiedosto'] . ':' . $t['rivi'] . ' ' . $e;
                }
            }
        }
        self::assertSame([], $erot, 'kieliversioista puuttuu avaimia');
    }

    public function testKolmikielisessaTaulukossaKaikkiKielet(): void
    {
        $vajaat = [];
        foreach (self::kolmikieliset() as $t) {
            $k = array_keys($t['kielet']);
            $lv = in_array('lv', $k, true) || in_array('', $k, true);   // latvija18: '' = latvia (oletus)
            if (!$lv || !in_array('en', $k, true) || !in_array('fi', $k, true)) {
                $vajaat[] = $t['tiedosto'] . ':' . $t['rivi'] . ' ' . implode(',', $k);
            }
        }
        self::assertSame([], $vajaat, 'taulukosta puuttuu kieli');
    }

    public function testApinKaannoksetKattavatKuvauksen(): void
    {
        require_once self::juuri() . '/includes/api_spec.php';
        // api.php: latvian ja suomen yhteenvedot, kuvaukset ja parametrit jokaiselle OpenAPI-operaatiolle
        $spec = api_spec();
        $ops = [];
        $kuvaus = [];
        $param = [];
        foreach ($spec['paths'] as $polku) {
            foreach ($polku as $op) {
                $ops[] = $op['operationId'];
                if (($op['description'] ?? '') !== '') {
                    $kuvaus[] = $op['operationId'];
                }
                foreach ($op['parameters'] ?? [] as $pr) {
                    $param[] = $pr['name'];
                }
            }
        }
        $p = new Taulukot((string) file_get_contents(self::juuri() . '/api.php'));
        $t = null;
        foreach ($p->kaikki as $x) {
            if (isset($x['arvot']['lv']['sum'])) {
                $t = $x['arvot'];
            }
        }
        self::assertIsArray($t);
        foreach (['lv', 'fi'] as $k) {
            self::assertEqualsCanonicalizing($ops, array_keys($t[$k]['sum']), "$k: yhteenveto joka operaatiolle");
            self::assertEqualsCanonicalizing($kuvaus, array_keys($t[$k]['dsc']), "$k: kuvaus joka kuvatulle operaatiolle");
            self::assertEqualsCanonicalizing(array_values(array_unique($param)), array_keys($t[$k]['pd']), "$k: parametrit");
        }
    }

    public function testVitrupenKielitiedostot(): void
    {
        $ylin = static function (string $f): array {
            $p = new Taulukot((string) file_get_contents($f));
            $iso = [];
            foreach ($p->kaikki as $t) {
                if (count($t['arvot']) >= count($iso)) {
                    $iso = $t['arvot'];
                }
            }
            return $iso;
        };
        $kansio = self::juuri() . '/vitrupe/lang/';
        $lv = $ylin($kansio . 'lv.php');
        self::assertGreaterThan(20, count($lv));
        foreach (['en', 'fi'] as $k) {
            self::assertSame([], rakenne_erot($lv, $ylin($kansio . $k . '.php'), $k), "vitrupe/lang/$k.php");
        }
    }
}

/** Kevyt PHP-taulukkoliteraalien jäsennin: palauttaa jokaisen taulukon avainrakenteen ilman koodin suorittamista. */
final class Taulukot
{
    /** @var list<array{rivi:int, arvot: array<string|int, mixed>}> */
    public array $kaikki = [];
    /** @var list<mixed> */
    private array $t;
    private int $i = 0;
    private int $n;

    public function __construct(string $koodi)
    {
        $this->t = array_values(array_filter(token_get_all($koodi), static fn($x) => !(is_array($x) && in_array($x[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true))));
        $this->n = count($this->t);
        for ($this->i = 0; $this->i < $this->n; $this->i++) {
            if ($this->alkaaTaulukko()) { $this->taulukko(); }
        }
    }
    private function arvo(int $j): string { $x = $this->t[$j] ?? ''; return is_array($x) ? $x[1] : $x; }
    private function rivi(int $j): int { for (; $j >= 0; $j--) { if (is_array($this->t[$j])) return $this->t[$j][2]; } return 0; }
    private function alkaaTaulukko(): bool
    {
        $x = $this->t[$this->i];
        if ($x === '[') {   // ei indeksointi: edellinen ei ole muuttuja, ] tai )
            $e = $this->t[$this->i - 1] ?? null;
            if (is_array($e) && in_array($e[0], [T_VARIABLE, T_STRING, T_CONSTANT_ENCAPSED_STRING], true)) return false;
            if ($e === ']' || $e === ')' || $e === '}') return false;
            return true;
        }
        return is_array($x) && $x[0] === T_ARRAY && ($this->t[$this->i + 1] ?? null) === '(';
    }
    /** Jäsentää taulukon kohdasta i; jättää i:n sulkevaan merkkiin. @return array<string|int, mixed> */
    private function taulukko(): array
    {
        $alku = $this->i;
        if ($this->t[$this->i] !== '[') { $this->i++; }
        $loppu = $this->t[$this->i] === '[' ? ']' : ')';
        $this->i++;
        $tulos = []; $indeksi = 0;
        while ($this->i < $this->n && $this->t[$this->i] !== $loppu) {
            // avain => ?
            $avain = null;
            $x = $this->t[$this->i];
            if (is_array($x) && $x[0] === T_CONSTANT_ENCAPSED_STRING && ($this->t[$this->i + 1] ?? null) !== null && is_array($this->t[$this->i + 1]) && $this->t[$this->i + 1][0] === T_DOUBLE_ARROW) {
                $avain = substr($x[1], 1, -1); $this->i += 2;
            } elseif (is_array($x) && $x[0] === T_LNUMBER && is_array($this->t[$this->i + 1] ?? null) && $this->t[$this->i + 1][0] === T_DOUBLE_ARROW) {
                $avain = (int) $x[1]; $this->i += 2;
            }
            if ($this->alkaaTaulukko()) {
                $arvo = $this->taulukko(); $this->i++;
                // taulukon jälkeen voi tulla jatkoa (esim. + [...]) → ohita lausekkeen loppu
                $this->ohita($loppu);
            } else {
                $arvo = null; $this->ohita($loppu);
            }
            $tulos[$avain ?? $indeksi++] = $arvo;
            if ($this->t[$this->i] === ',') $this->i++;
        }
        $this->kaikki[] = ['rivi' => $this->rivi($alku), 'arvot' => $tulos];
        return $tulos;
    }
    /** Ohittaa lausekkeen seuraavaan pilkkuun tai sulkevaan merkkiin samalla tasolla (sisäkkäiset taulukot jäsennetään silti). */
    private function ohita(string $loppu): void
    {
        $syvyys = 0;
        while ($this->i < $this->n) {
            $x = $this->t[$this->i];
            if ($syvyys === 0 && ($x === ',' || $x === $loppu)) return;
            if ($this->alkaaTaulukko()) { $this->taulukko(); $this->i++; continue; }
            if ($x === '(' || $x === '[' || $x === '{' || (is_array($x) && in_array($x[0], [T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES], true))) $syvyys++;
            elseif ($x === ')' || $x === ']' || $x === '}') $syvyys--;
            $this->i++;
        }
    }
}

/** Vertaa kahden kieliversion avainrakennetta; palauttaa erot polkuineen. */
/** @return list<string> */
function rakenne_erot(mixed $a, mixed $b, string $polku = ''): array
{
    if (!is_array($a) || !is_array($b)) return [];
    if ($b === [] && $a !== []) return [];   // tyhjä = tämä kieli käyttää lähdetekstiä (esim. API:n englanti OpenAPI-kuvauksesta)
    $erot = [];
    $lista = array_is_list($a) && array_is_list($b);
    if ($lista) {
        if (count($a) !== count($b)) $erot[] = "$polku: " . count($a) . ' / ' . count($b) . ' alkiota';
    } else {
        foreach (array_diff_key($a, $b) as $k => $_) $erot[] = "$polku.$k puuttuu";
        foreach (array_diff_key($b, $a) as $k => $_) $erot[] = "$polku.$k ylimääräinen";
    }
    foreach (array_intersect_key($a, $b) as $k => $_) {
        $erot = array_merge($erot, rakenne_erot($a[$k], $b[$k], "$polku.$k"));
    }
    return $erot;
}
