<?php
declare(strict_types=1);

namespace Manala\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use PkCbor;
use PkCborBytes;
use PkError;

/**
 * passkey/lib.php: ylläpidon passkey-kirjautuminen (WebAuthn).
 * Testi toimii kuin selain ja turva-avain: luo oikean P-256-avainparin, rakentaa rekisteröinti-
 * ja kirjautumisvastaukset ja allekirjoittaa ne. Näin tarkistetaan sekä onnistuminen että
 * jokainen hylkäysperuste (väärä sivusto, haaste, allekirjoitus, laskuri, käyttäjän tunnistus).
 */
final class PasskeyTest extends TestCase
{
    private const ORIGIN = 'https://manalasdungeon.lv';
    private const RP_ID  = 'manalasdungeon.lv';

    private static \OpenSSLAsymmetricKey $avain;
    private static string $pem;
    private string $haaste;

    public static function setUpBeforeClass(): void
    {
        $k = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
        self::assertNotFalse($k);
        self::$avain = $k;
        self::$pem   = openssl_pkey_get_details($k)['key'];
    }

    protected function setUp(): void
    {
        $this->haaste = random_bytes(32);
    }

    /* ---------- apurit: selaimen ja turva-avaimen puoli ---------- */

    /** @return array<int, int|Bytes> */
    private static function cose(): array
    {
        $ec = openssl_pkey_get_details(self::$avain)['ec'];
        // OpenSSL antaa koordinaatit ilman etunollia (noin joka 128. avaimella 31 tavua); COSE-avaimessa ne ovat aina 32 tavua
        $koord = static fn(string $b): Bytes => new Bytes(str_pad($b, 32, "\0", STR_PAD_LEFT));
        return [1 => 2, 3 => -7, -1 => 1, -2 => $koord($ec['x']), -3 => $koord($ec['y'])];
    }

    /** @param array<string, mixed> $muuta */
    private function clientData(string $tyyppi, array $muuta = []): string
    {
        return (string) json_encode(array_merge([
            'type' => $tyyppi, 'challenge' => pk_b64u_enc($this->haaste), 'origin' => self::ORIGIN, 'crossOrigin' => false,
        ], $muuta));
    }

    private static function authData(int $liput, int $laskuri, string $jatko = '', string $rpId = self::RP_ID): string
    {
        return hash('sha256', $rpId, true) . chr($liput) . pack('N', $laskuri) . $jatko;
    }

    /**
     * @param array<string, mixed> $muuta
     * @return array<string, mixed>
     */
    private function rekisterointi(int $liput = 0x45, array $muuta = [], string $credId = 'laite-1'): array
    {
        $jatko = str_repeat("\0", 16) . pack('n', strlen($credId)) . $credId . Cbor::encode(self::cose());
        $att = Cbor::encode(['fmt' => 'none', 'attStmt' => [], 'authData' => new Bytes(self::authData($liput, 0, $jatko))]);
        return [
            'rawId'    => pk_b64u_enc('laite-1'),
            'response' => [
                'clientDataJSON'    => pk_b64u_enc($this->clientData('webauthn.create', $muuta)),
                'attestationObject' => pk_b64u_enc($att),
            ],
        ];
    }

    /**
     * @param array<string, mixed> $muuta
     * @return array{response: array<string, string>}
     */
    private function kirjautuminen(int $laskuri, int $liput = 0x05, array $muuta = [], ?\OpenSSLAsymmetricKey $avain = null,
                                   string $rpId = self::RP_ID, ?string $kayttaja = null): array
    {
        $cdj = $this->clientData('webauthn.get', $muuta);
        $ad  = self::authData($liput, $laskuri, '', $rpId);
        openssl_sign($ad . hash('sha256', $cdj, true), $sig, $avain ?? self::$avain, OPENSSL_ALGO_SHA256);
        return ['response' => [
            'clientDataJSON'    => pk_b64u_enc($cdj),
            'authenticatorData' => pk_b64u_enc($ad),
            'signature'         => pk_b64u_enc($sig),
            'userHandle'        => pk_b64u_enc($kayttaja ?? pk_user_id()),
        ]];
    }

    /** @return array{public_key: string, sign_count: int} */
    private static function tallennettu(int $laskuri = 5): array
    {
        return ['public_key' => self::$pem, 'sign_count' => $laskuri];
    }

    private function odotaVirhe(string $viesti): void
    {
        $this->expectException(PkError::class);
        $this->expectExceptionMessageMatches($viesti);
    }

    /* ---------- tapahtumalokin selainkuvaus ---------- */

    /** @return array<string, array{string, string}> */
    public static function selaimet(): array
    {
        return [
            'Chrome Windows'   => ['Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0 Safari/537.36', 'Chrome · Windows'],
            'Edge Windows'     => ['Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 Chrome/140.0 Safari/537.36 Edg/140.0', 'Edge · Windows'],
            'Safari iPhone'    => ['Mozilla/5.0 (iPhone; CPU iPhone OS 19_0 like Mac OS X) AppleWebKit/605.1.15 Version/19.0 Mobile/15E148 Safari/604.1', 'Safari · iPhone'],
            'Samsung Android'  => ['Mozilla/5.0 (Linux; Android 15; SM-S921B) AppleWebKit/537.36 SamsungBrowser/28.0 Chrome/130.0 Mobile Safari/537.36', 'Samsung Internet · Android'],
            'Firefox Linux'    => ['Mozilla/5.0 (X11; Linux x86_64; rv:140.0) Gecko/20100101 Firefox/140.0', 'Firefox · Linux'],
            'tyhjä'            => ['', 'Tuntematon selain'],
        ];
    }

    #[DataProvider('selaimet')]
    public function testSelainkuvaus(string $ua, string $odotettu): void
    {
        self::assertSame($odotettu, pk_selain($ua));
        self::assertLessThanOrEqual(60, mb_strlen(pk_selain($ua)), 'mahtuu lokin sarakkeeseen');
    }

    /* ---------- base64url ja paluuosoite ---------- */

    public function testBase64Url(): void
    {
        $data = "\xfb\xff\x00 data ?>";
        $enc  = pk_b64u_enc($data);
        self::assertMatchesRegularExpression('/^[A-Za-z0-9_-]+$/', $enc);
        self::assertSame($data, pk_b64u_dec($enc));
    }

    public function testBase64UrlHylkaaVirheellisen(): void
    {
        $this->odotaVirhe('/koodaus/');
        pk_b64u_dec('ab+c/');
    }

    /** @return array<string, array{mixed, string}> */
    public static function paluuosoitteet(): array
    {
        return [
            'oma sivu'             => ['/blogi_admin.php', '/blogi_admin.php'],
            'kyselyosa säilyy'     => ['/tilastot.php?j=30', '/tilastot.php?j=30'],
            'toinen sivusto'       => ['https://paha.example/', '/'],
            'protokollaton osoite' => ['//paha.example', '/'],
            'kenoviiva'            => ['/\\paha.example', '/'],
            'otsakkeen lisäys'     => ["/x\r\nLocation: https://paha.example", '/'],
            'javascript:'          => ['javascript:alert(1)', '/'],
            'ei merkkijono'        => [['/x'], '/'],
            'tyhjä'                => ['', '/'],
        ];
    }

    #[DataProvider('paluuosoitteet')]
    public function testPaluuosoiteEiVieMuualle(mixed $syote, string $odotettu): void
    {
        self::assertSame($odotettu, pk_safe_next($syote));
    }

    /* ---------- CBOR ---------- */

    public function testCborEdesTakaisin(): void
    {
        $v = PkCbor::decode(Cbor::encode(['a' => 1, -7 => -300, 'b' => [true, false, null, 70000, 'ā'], 'c' => new Bytes("\x00\x01")]));
        self::assertSame(1, $v['a']);
        self::assertSame(-300, $v[-7]);
        self::assertSame([true, false, null, 70000, 'ā'], $v['b']);
        self::assertInstanceOf(PkCborBytes::class, $v['c']);
        self::assertSame("\x00\x01", $v['c']->b);
    }

    /** @return array<string, array{string, string}> */
    public static function rikkinainenCbor(): array
    {
        return [
            'ylimääräistä dataa' => [Cbor::encode(1) . "\x00", '/ylimääräistä/'],
            'katkennut'          => [substr(Cbor::encode('pitkä teksti'), 0, 4), '/loppui kesken/'],
            'liian syvä'         => [str_repeat("\x81", 20) . "\x00", '/syvä/'],
            'jättitaulukko'      => ["\x9a\x00\x10\x00\x00", '/liian suuri/'],
            'tukematon tyyppi'   => ["\xc0\x00", '/tukematon/'],
        ];
    }

    #[DataProvider('rikkinainenCbor')]
    public function testCborHylkaa(string $data, string $viesti): void
    {
        $this->odotaVirhe($viesti);
        PkCbor::decode($data);
    }

    /* ---------- COSE-avain → PEM ---------- */

    public function testCoseEs256(): void
    {
        $cose = PkCbor::decode(Cbor::encode(self::cose()));
        self::assertSame(self::$pem, pk_cose_to_pem($cose));
    }

    public function testCoseRs256(): void
    {
        $rsa = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_RSA, 'private_key_bits' => 2048]);
        self::assertNotFalse($rsa);
        $d = openssl_pkey_get_details($rsa);
        $cose = PkCbor::decode(Cbor::encode([1 => 3, 3 => -257, -1 => new Bytes($d['rsa']['n']), -2 => new Bytes($d['rsa']['e'])]));
        self::assertSame($d['key'], pk_cose_to_pem($cose));
    }

    public function testCoseHylkaaVaaranKayran(): void
    {
        $k = self::cose();
        $k[-1] = 2;                                        // P-384
        $this->odotaVirhe('/käyrä/');
        pk_cose_to_pem(PkCbor::decode(Cbor::encode($k)));
    }

    public function testCoseHylkaaTuntemattomanAlgoritmin(): void
    {
        $k = self::cose();
        $k[3] = -8;                                        // EdDSA
        $this->odotaVirhe('/Tukematon avaintyyppi/');
        pk_cose_to_pem(PkCbor::decode(Cbor::encode($k)));
    }

    /* ---------- rekisteröinti ---------- */

    public function testRekisterointiOnnistuu(): void
    {
        $r = pk_verify_registration($this->rekisterointi(), $this->haaste);
        self::assertSame('laite-1', $r['raw_id']);
        self::assertSame(pk_b64u_enc('laite-1'), $r['credential_id']);
        self::assertSame(self::$pem, $r['public_key']);
        self::assertSame(0, $r['sign_count']);
    }

    public function testRekisterointiVaatiiKayttajanTunnistuksen(): void
    {
        $this->odotaVirhe('/PIN tai biometria/');
        pk_verify_registration($this->rekisterointi(0x41), $this->haaste);   // UP + AT, ei UV
    }

    public function testRekisterointiVaarallaTunnisteella(): void
    {
        $this->odotaVirhe('/eivät täsmää/');
        pk_verify_registration($this->rekisterointi(credId: 'toinen-laite'), $this->haaste);
    }

    public function testRekisterointiVieraaltaSivustolta(): void
    {
        $this->odotaVirhe('/origin/');
        pk_verify_registration($this->rekisterointi(muuta: ['origin' => 'https://manalasdungeon.lv.paha.example']), $this->haaste);
    }

    /* ---------- kirjautuminen ---------- */

    public function testKirjautuminenOnnistuu(): void
    {
        self::assertSame(6, pk_verify_assertion($this->kirjautuminen(6), $this->haaste, self::tallennettu(5)));
    }

    public function testLaskuritonLaiteKelpaa(): void
    {
        // Monet puhelimet ja iCloud-avaimet eivät käytä laskuria (aina 0).
        self::assertSame(0, pk_verify_assertion($this->kirjautuminen(0), $this->haaste, self::tallennettu(0)));
    }

    public function testKopioituAvainPaljastuuLaskurista(): void
    {
        $this->odotaVirhe('/kopioitu avain/');
        pk_verify_assertion($this->kirjautuminen(5), $this->haaste, self::tallennettu(5));
    }

    public function testVanhaHaasteEiKelpaa(): void
    {
        $vastaus = $this->kirjautuminen(6);
        $this->odotaVirhe('/Haaste ei täsmää/');
        pk_verify_assertion($vastaus, random_bytes(32), self::tallennettu());
    }

    public function testRekisterointiaEiVoiKayttaaKirjautumisena(): void
    {
        $v = $this->kirjautuminen(6);
        $v['response']['clientDataJSON'] = pk_b64u_enc($this->clientData('webauthn.create'));
        $this->odotaVirhe('/toimintotyyppi/');
        pk_verify_assertion($v, $this->haaste, self::tallennettu());
    }

    public function testToisenAvaimenAllekirjoitus(): void
    {
        $toinen = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
        self::assertNotFalse($toinen);
        $this->odotaVirhe('/Allekirjoitus ei kelpaa/');
        pk_verify_assertion($this->kirjautuminen(6, avain: $toinen), $this->haaste, self::tallennettu());
    }

    public function testMuokattuVastaus(): void
    {
        $v = $this->kirjautuminen(6);
        $ad = pk_b64u_dec($v['response']['authenticatorData']);
        $v['response']['authenticatorData'] = pk_b64u_enc(substr($ad, 0, 33) . pack('N', 999));   // laskuri vaihdettu jälkikäteen
        $this->odotaVirhe('/Allekirjoitus ei kelpaa/');
        pk_verify_assertion($v, $this->haaste, self::tallennettu());
    }

    public function testToisenSivustonAvain(): void
    {
        $this->odotaVirhe('/rpId/');
        pk_verify_assertion($this->kirjautuminen(6, rpId: 'paha.example'), $this->haaste, self::tallennettu());
    }

    public function testUpotettuPyyntoEstetaan(): void
    {
        $this->odotaVirhe('/cross-origin/');
        pk_verify_assertion($this->kirjautuminen(6, muuta: ['crossOrigin' => true]), $this->haaste, self::tallennettu());
    }

    public function testVaaraKayttaja(): void
    {
        $this->odotaVirhe('/Käyttäjätunniste/');
        pk_verify_assertion($this->kirjautuminen(6, kayttaja: random_bytes(16)), $this->haaste, self::tallennettu());
    }

    public function testKayttajanLasnaoloVaaditaan(): void
    {
        $this->odotaVirhe('/läsnäoloa/');
        pk_verify_assertion($this->kirjautuminen(6, liput: 0x04), $this->haaste, self::tallennettu());   // UV ilman UP:tä
    }
}
