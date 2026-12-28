<?php
/**
 * includes/hronika.php — sivuston kronikka (/hronika): automaattisesti päivittyvä historia.
 *
 * Tapahtumat tulevat kolmesta lähteestä:
 *  - kaksi käyttäjän kertomaa alkua ennen versionhallintaa (sivusto nano.lv:ssä 4/2026, passkey 9/2026),
 *  - git-historiasta: scripts/kasvu.py etsii commit-otsikoista virstanpylväät ja kronikan tapahtumat
 *    (data/kasvu.json "chronicle", päivä + lyhyt sha) ja viimeisimmät muutokset ("recent"),
 *  - elävät luvut: testit (data/laatu.json, CI:n viimeisin ajo), koodirivit ja commitit (kasvu.json),
 *    käytettävyys ja Observatory-arvosana.
 * Uusi tapahtuma ilmestyy kronikkaan itsestään, kun sitä vastaava commit julkaistaan; tekstit ovat täällä.
 */

/**
 * Luokat: nimet kolmella kielellä.
 * @return array<string, array{0: string, 1: string, 2: string}>
 */
function hronika_luokat(): array
{
    return [
        'pamati'    => ['Pamati', 'Foundations', 'Perusta'],
        'drosiba'   => ['Drošība', 'Security', 'Tietoturva'],
        'kvalitate' => ['Kvalitāte', 'Quality', 'Laatu'],
        'dati'      => ['Dati un laiks', 'Data & weather', 'Data ja sää'],
        'dizains'   => ['Dizains', 'Design', 'Muotoilu'],
    ];
}

/**
 * Tapahtumien tekstit: avain => [luokka, linkki (sivun avain, '' = ei), [lv otsikko, teksti], [en], [fi]].
 * Linkki: page_url()-avain, 'koti', 'vitrupe', 'vitrupe#laiks', 'github' tai 'tapaus:<slug>'.
 * @return array<string, array{0: string, 1: string, 2: array{0: string, 1: string}, 3: array{0: string, 1: string}, 4: array{0: string, 1: string}}>
 */
function hronika_tekstit(): array
{
    return [
        'perustaminen' => ['pamati', 'koti',
            ['Vietne iegūst mājas', 'manalasdungeon.lv sāk darboties nano.lv serverī Latvijā — vienkārša vizītkarte, no kuras viss izauga.'],
            ['The site finds a home', 'manalasdungeon.lv goes live on a nano.lv server in Latvia — a simple calling card that everything else grew from.'],
            ['Sivusto saa kodin', 'manalasdungeon.lv aloittaa nano.lv:n palvelimella Latviassa — yksinkertainen käyntikortti, josta kaikki muu kasvoi.']],
        'passkey' => ['drosiba', 'tapaus:passkey',
            ['Atslēga bez paroles', 'Administrēšanā ienāk passkey: pieteikšanās ar ierīces atslēgu, bez parolēm, ko varētu nozagt.'],
            ['A key without a password', 'Passkeys arrive for the admin: sign-in with a device key, no passwords left to steal.'],
            ['Avain ilman salasanaa', 'Ylläpitoon tulee passkey: kirjautuminen laitteen avaimella, ei salasanoja varastettavaksi.']],
        'start' => ['pamati', 'github',
            ['Kods nonāk GitHub', 'Vietne pāriet versiju kontrolē, un katrs push palaiž automātiskos pārlūka testus.'],
            ['The code moves to GitHub', 'The site enters version control, and every push runs automated browser tests.'],
            ['Koodi siirtyy GitHubiin', 'Sivusto siirtyy versionhallintaan, ja jokainen push ajaa automaattiset selaintestit.']],
        'cleanurls' => ['pamati', '',
            ['Tīras adreses', 'Lapām vienkāršas adreses bez .php: /blogi, /vidzeme, /portfolio.'],
            ['Clean addresses', 'Pages get simple addresses without .php: /blogi, /vidzeme, /portfolio.'],
            ['Siistit osoitteet', 'Sivut saavat yksinkertaiset osoitteet ilman .php-päätettä: /blogi, /vidzeme, /portfolio.']],
        'cv' => ['pamati', 'cv',
            ['CV un ziņu arhīvs', 'Tiešsaistes CV trīs valodās un katrai ziņai sava lapa ar mēnešu arhīvu.'],
            ['CV and news archive', 'An online CV in three languages, and every news post gets its own page with a monthly archive.'],
            ['CV ja uutisarkisto', 'Verkko-CV kolmella kielellä, ja jokainen uutinen saa oman sivunsa kuukausiarkistoineen.']],
        'phpunit' => ['kvalitate', '',
            ['Vienībtesti un analīze', 'PHPUnit pārbauda PHP funkcijas, arī passkey kriptogrāfiju; PHPStan lasa kodu pirms katras publicēšanas.'],
            ['Unit tests and analysis', 'PHPUnit checks the PHP functions, passkey cryptography included; PHPStan reads the code before every deploy.'],
            ['Yksikkötestit ja analyysi', 'PHPUnit tarkistaa PHP-funktiot passkey-kryptografiaa myöten; PHPStan lukee koodin ennen jokaista julkaisua.']],
        'zap' => ['drosiba', '',
            ['Drošības skeneris', 'OWASP ZAP uzbrūk testa kopijai katrā publicēšanā; brīdinājums aptur palaišanu.'],
            ['A security scanner', 'OWASP ZAP attacks a test copy on every deploy; a warning stops the release.'],
            ['Tietoturvaskanneri', 'OWASP ZAP hyökkää testikopioon jokaisessa julkaisussa; varoitus pysäyttää julkaisun.']],
        'auseklis' => ['dizains', 'vitrupe',
            ['Pirmais Auseklis', 'Vitrupes lapa saņem apaļo Auseklis zīmi — zvaigzni, kas vēlāk kļūst par visas vietnes zīmi.'],
            ['The first Auseklis', 'The Vitrupe page gets its round Auseklis badge — the star that later becomes the mark of the whole site.'],
            ['Ensimmäinen Auseklis', 'Vitrupen sivu saa pyöreän Auseklis-merkin — tähden, josta tulee myöhemmin koko sivuston tunnus.']],
        'python' => ['dati', 'vitrupe#laiks',
            ['Laiks no Vitrupes krasta', 'Pirmais fona darbs: Python reizi stundā ielādē novērojumus, prognozi un jūras datus.'],
            ['Weather from the Vitrupe coast', 'The first background job: Python fetches observations, the forecast and sea data every hour.'],
            ['Sää Vitrupen rannalta', 'Ensimmäinen taustatyö: Python hakee havainnot, ennusteen ja meridatan kerran tunnissa.']],
        'gallery' => ['pamati', 'tapaus:galerija',
            ['Foto galerija', 'Fotogrāfijas pārceļas no Google Photos uz savu serveri, aiz tās pašas passkey.'],
            ['The photo gallery', 'Photos move from Google Photos to the site’s own server, behind the same passkey.'],
            ['Valokuvagalleria', 'Kuvat muuttavat Google Photosista omalle palvelimelle saman passkeyn taakse.']],
        'monitor' => ['kvalitate', 'statuss',
            ['Sargs no ārpuses', 'GitHub Actions ik pusstundu pārbauda vietni no ārpuses un brīdina, ja kaut kas salūzt.'],
            ['A watchman outside', 'GitHub Actions checks the site from outside every half hour and warns if something breaks.'],
            ['Vartija ulkopuolelta', 'GitHub Actions tarkistaa sivuston ulkopuolelta puolen tunnin välein ja varoittaa, jos jokin hajoaa.']],
        'phpstan6' => ['kvalitate', '',
            ['Stingrāki tipi', 'Katrai funkcijai parametru un atgriežamo vērtību tipi; PHPStan 6. līmenis.'],
            ['Stricter types', 'Every function gets parameter and return types; PHPStan level 6.'],
            ['Tiukemmat tyypit', 'Jokainen funktio saa parametri- ja paluuarvotyypit; PHPStan taso 6.']],
        'vidzeme_saa' => ['dati', 'vidzeme',
            ['Vidzemes pilsētu laiks', 'Salacgrīva, Limbaži, Cēsis un Valmiera, kā arī Gaujas un Salacas līmenis.'],
            ['Weather for the Vidzeme towns', 'Salacgrīva, Limbaži, Cēsis and Valmiera, plus the levels of the Gauja and the Salaca.'],
            ['Vidzemen kaupunkien sää', 'Salacgrīva, Limbaži, Cēsis ja Valmiera sekä Gaujan ja Salacan vedenkorkeus.']],
        'aurora_watch' => ['dati', 'vitrupe#laiks',
            ['Ziemeļblāzmas sardze', 'Vitrupe sāk sekot kosmosa laikapstākļiem: Kp indekss un mākoņi nākamajai naktij.'],
            ['An aurora watch', 'Vitrupe starts following space weather: the Kp index and the clouds for the coming night.'],
            ['Revontulivahti', 'Vitrupe alkaa seurata avaruussäätä: Kp-indeksi ja pilvisyys tulevalle yölle.']],
        'status' => ['kvalitate', 'statuss',
            ['Statusa panelis', 'Servera un vietnes stāvoklis tiešraidē: pieejamība, atbildes laiki, resursi un drošība.'],
            ['The status panel', 'The state of the server and the site, live: availability, response times, resources and security.'],
            ['Tilapaneeli', 'Palvelimen ja sivuston tila reaaliajassa: saatavuus, vasteajat, resurssit ja tietoturva.']],
        'api' => ['dati', 'api',
            ['Publisks API', '/api/v1: statuss, kvalitāte, laiks un ziņas atvērtā JSON formātā ar OpenAPI aprakstu.'],
            ['A public API', '/api/v1: status, quality, weather and news as open JSON with an OpenAPI description.'],
            ['Julkinen API', '/api/v1: tila, laatu, sää ja uutiset avoimena JSONina OpenAPI-kuvauksen kera.']],
        'vitals' => ['kvalitate', 'statuss',
            ['Apmeklētāju pieredze', 'Core Web Vitals no īstiem apmeklētājiem — ātrums, reakcija un stabilitāte, bez sīkdatnēm.'],
            ['Real visitors’ experience', 'Core Web Vitals from real visitors — speed, responsiveness and stability, without cookies.'],
            ['Kävijöiden kokemus', 'Core Web Vitals oikeilta kävijöiltä — nopeus, reagointi ja vakaus ilman evästeitä.']],
        'og_github' => ['pamati', '',
            ['Kopīgošanas attēli', 'Kad LinkedIn atteicās ielādēt attēlus no servera, tie sāka nākt caur GitHub.'],
            ['Sharing images', 'When LinkedIn refused to load images from the server, they started coming through GitHub.'],
            ['Jakokuvat', 'Kun LinkedIn ei suostunut hakemaan kuvia palvelimelta, ne alkoivat tulla GitHubin kautta.']],
        'tests500' => ['kvalitate', 'statuss',
            ['Vairāk nekā 500 testu', 'Pārlūka, PHPUnit, Python un galerijas testi kopā pārsniedz piecsimt katrā publicēšanā.'],
            ['More than 500 tests', 'Browser, PHPUnit, Python and gallery tests together pass five hundred on every deploy.'],
            ['Yli 500 testiä', 'Selain-, PHPUnit-, Python- ja galleriatestejä on yhteensä yli viisisataa jokaisessa julkaisussa.']],
        'transitions' => ['dizains', 'portfolio',
            ['Dzīvās debesis', 'Lapas pāriet viena otrā, un laikapstākļu sadaļas atver debesis, kas rāda īsto diennakts laiku.'],
            ['A living sky', 'Pages flow into each other, and the weather sections open with a sky that shows the real time of day.'],
            ['Elävä taivas', 'Sivut liukuvat toisiinsa, ja sääosiot alkavat taivaalla, joka näyttää oikean vuorokaudenajan.']],
        'particles' => ['dizains', 'koti',
            ['Daļiņu ainava', 'Sākumlapā lido daļiņas, kas seko Vitrupes laikapstākļiem un vējam.'],
            ['A particle landscape', 'Particles drift on the front page, following the weather and the wind at Vitrupe.'],
            ['Hiukkasmaisema', 'Etusivulla leijuvat hiukkaset, jotka seuraavat Vitrupen säätä ja tuulta.']],
        'map' => ['dati', 'karte',
            ['Dzīvā karte', 'Vidzeme vienā kartē: laiks, jūra, upes un apskates vietas ar laika slīdni.'],
            ['The living map', 'Vidzeme on one map: weather, sea, rivers and sights, with a time slider.'],
            ['Elävä kartta', 'Vidzeme yhdellä kartalla: sää, meri, joet ja nähtävyydet aikaliukurin kera.']],
        'emblem' => ['dizains', 'koti',
            ['Zīme dzimst', 'Auseklis un M kļūst par Manalas Dungeon zīmi — tā elpo un seko kursoram.'],
            ['The emblem is born', 'Auseklis and M become the Manalas Dungeon emblem — it breathes and follows the pointer.'],
            ['Tunnus syntyy', 'Auseklis ja M muuttuvat Manalas Dungeonin tunnukseksi — se hengittää ja seuraa osoitinta.']],
        'favicon' => ['dizains', 'vitrupe',
            ['Ziemeļblāzma un ikona', 'Zīme kļūst par vietnes ikonu, un debesīs parādās ziemeļblāzma — tikai tad, kad to tiešām var redzēt.'],
            ['Northern lights and an icon', 'The emblem becomes the site icon, and the northern lights appear in the sky — only when they could really be seen.'],
            ['Revontulet ja kuvake', 'Tunnuksesta tulee sivuston kuvake, ja taivaalle syttyvät revontulet — vain kun ne voisi oikeasti nähdä.']],
        'chronicle' => ['dizains', 'hronika',
            ['Hronika un komandu centrs', 'Vietne sāk pierakstīt pati savu vēsturi, un Ctrl + K atver komandu centru.'],
            ['A chronicle and a command center', 'The site begins to write its own history, and Ctrl + K opens a command center.'],
            ['Kronikka ja komentokeskus', 'Sivusto alkaa kirjoittaa omaa historiaansa, ja Ctrl + K avaa komentokeskuksen.']],
    ];
}

/**
 * Käyttöliittymän tekstit.
 * @return array<string, mixed>
 */
function hronika_ui(string $lang): array
{
    $T = [
        'lv' => ['title' => 'Hronika: kā tapa šī vietne — Manalas Dungeon', 'h1' => 'Manalas Dungeon hronika',
                 'lead' => 'Vietnes vēsture, ko tā pieraksta pati: katrs jauns pagrieziena punkts parādās šeit, tiklīdz tas tiek publicēts.',
                 'back' => koti_teksti('lv'), 'sodien' => 'Šodien', 'filtrs' => 'Rādīt', 'kaikki' => 'Visi',
                 'luvut' => ['paivat' => 'dienas kopš sākuma', 'testit' => 'automātiskie testi', 'commitit' => 'izmaiņas (commit)', 'rivit' => 'koda rindas', 'kaynnissa' => 'darbspējas laiks 30 d'],
                 'commit' => 'Izmaiņa', 'avaa' => 'Skatīt', 'tuoreet' => 'Jaunākās izmaiņas', 'tuoreet_huom' => 'izstrādes žurnāls somu valodā, tieši no git', 'tuoreet_viim' => 'Pēdējā izmaiņa %s.', 'tuoreet_gh' => 'Izstrādes žurnāls (somu valodā) GitHub',
                 'kk' => 'mēnesis', 'lahde' => 'Avoti: git vēsture (scripts/kasvu.py), CI rezultāti, uzraudzība. Atjaunojas ar katru publicēšanu.',
                 'kuut' => ['janvāris', 'februāris', 'marts', 'aprīlis', 'maijs', 'jūnijs', 'jūlijs', 'augusts', 'septembris', 'oktobris', 'novembris', 'decembris'],
                 'loc' => 'lv_LV', 'eyebrow' => 'Anno MMXXVI', 'loppu' => 'Hronika turpinās…'],
        'en' => ['title' => 'Chronicle: how this site was built — Manalas Dungeon', 'h1' => 'The Manalas Dungeon Chronicle',
                 'lead' => 'The site’s history, written by the site itself: every new milestone appears here as soon as it is deployed.',
                 'back' => koti_teksti('en'), 'sodien' => 'Today', 'filtrs' => 'Show', 'kaikki' => 'All',
                 'luvut' => ['paivat' => 'days since the start', 'testit' => 'automated tests', 'commitit' => 'commits', 'rivit' => 'lines of code', 'kaynnissa' => 'uptime, 30 d'],
                 'commit' => 'Commit', 'avaa' => 'Open', 'tuoreet' => 'Latest changes', 'tuoreet_huom' => 'development log in Finnish, straight from git', 'tuoreet_viim' => 'Latest change %s.', 'tuoreet_gh' => 'Development log (in Finnish) on GitHub',
                 'kk' => 'month', 'lahde' => 'Sources: the git history (scripts/kasvu.py), CI results, monitoring. Refreshed on every deploy.',
                 'kuut' => ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'],
                 'loc' => 'en_GB', 'eyebrow' => 'Anno MMXXVI', 'loppu' => 'The chronicle continues…'],
        'fi' => ['title' => 'Kronikka: näin tämä sivusto syntyi — Manalas Dungeon', 'h1' => 'Manalas Dungeonin kronikka',
                 'lead' => 'Sivuston historia, jonka sivusto kirjoittaa itse: jokainen uusi virstanpylväs ilmestyy tänne heti, kun se julkaistaan.',
                 'back' => koti_teksti('fi'), 'sodien' => 'Tänään', 'filtrs' => 'Näytä', 'kaikki' => 'Kaikki',
                 'luvut' => ['paivat' => 'päivää alusta', 'testit' => 'automaattista testiä', 'commitit' => 'muutosta (commit)', 'rivit' => 'koodiriviä', 'kaynnissa' => 'käytettävyys 30 pv'],
                 'commit' => 'Muutos', 'avaa' => 'Avaa', 'tuoreet' => 'Viimeisimmät muutokset', 'tuoreet_huom' => 'kehitysloki suoraan gitistä', 'tuoreet_viim' => 'Viimeisin muutos %s.', 'tuoreet_gh' => 'Koko kehitysloki GitHubissa',
                 'kk' => 'kuukausi', 'lahde' => 'Lähteet: git-historia (scripts/kasvu.py), CI:n tulokset, valvonta. Päivittyy jokaisessa julkaisussa.',
                 'kuut' => ['tammikuu', 'helmikuu', 'maaliskuu', 'huhtikuu', 'toukokuu', 'kesäkuu', 'heinäkuu', 'elokuu', 'syyskuu', 'lokakuu', 'marraskuu', 'joulukuu'],
                 'loc' => 'fi_FI', 'eyebrow' => 'Anno MMXXVI', 'loppu' => 'Kronikka jatkuu…'],
    ];
    return $T[$lang] ?? $T['lv'];
}

/**
 * Kronikan tapahtumat aikajärjestyksessä kuukausiksi ryhmiteltyinä.
 * @param array<string, mixed>|null $kasvu  data/kasvu.json
 * @return list<array{kk: string, tapahtumat: list<array<string, string>>}>
 */
function hronika_tapahtumat(?array $kasvu, string $lang): array
{
    $i = ['lv' => 0, 'en' => 1, 'fi' => 2][$lang] ?? 0;
    $tekstit = hronika_tekstit();
    $raaka = [['key' => 'perustaminen', 'date' => '2026-04', 'sha' => ''], ['key' => 'passkey', 'date' => '2026-09', 'sha' => '']];
    foreach ((is_array($kasvu['chronicle'] ?? null) ? $kasvu['chronicle'] : []) as $c) {
        if (is_array($c) && is_string($c['key'] ?? null) && is_string($c['date'] ?? null) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $c['date'])) {
            $raaka[] = ['key' => $c['key'], 'date' => $c['date'], 'sha' => is_string($c['sha'] ?? null) && preg_match('/^[0-9a-f]{7,12}$/', $c['sha']) ? $c['sha'] : ''];
        }
    }
    $nahty = [];
    $ryhmat = [];
    foreach ($raaka as $r) {
        if (!isset($tekstit[$r['key']]) || isset($nahty[$r['key']])) { continue; }        // tuntematon avain tai kaksoiskappale
        $nahty[$r['key']] = true;
        [$luokka, $linkki] = $tekstit[$r['key']];
        [$otsikko, $teksti] = $tekstit[$r['key']][2 + $i];
        $ryhmat[substr($r['date'], 0, 7)][] = ['key' => $r['key'], 'date' => $r['date'], 'sha' => $r['sha'], 'luokka' => $luokka,
                                              'otsikko' => $otsikko, 'teksti' => $teksti, 'url' => hronika_linkki($linkki, $lang)];
    }
    ksort($ryhmat);
    $out = [];
    foreach ($ryhmat as $kk => $t) {
        usort($t, static fn(array $a, array $b): int => strcmp($a['date'], $b['date']));
        $out[] = ['kk' => $kk, 'tapahtumat' => $t];
    }
    return $out;
}

/** Tapahtuman linkki kielen mukaan (tyhjä = ei linkkiä). */
function hronika_linkki(string $l, string $lang): string
{
    $vitrupe = MV_URL . 'vitrupe/' . ($lang === 'lv' ? '' : $lang . '/');   // manāsvietās.lv
    return match (true) {
        $l === '' => '',
        $l === 'koti' => SITE_URL . ($lang === SITE_DEFAULT_LANG ? '' : '?lang=' . $lang),
        $l === 'github' => 'https://github.com/ManalasDungeon/manalasdungeon.lv',
        $l === 'vitrupe' => $vitrupe,
        $l === 'vitrupe#laiks' => $vitrupe . '#laiks',
        str_starts_with($l, 'tapaus:') => tapaus_url(substr($l, 7), $lang),
        default => page_url($l, $lang),
    };
}

/**
 * Elävät luvut kronikan "Tänään"-osioon.
 * @param array<string, mixed>|null $kasvu
 * @param array<string, mixed>|null $laatu
 * @return array{paivat: int, testit: ?int, commitit: ?int, rivit: ?int, kaynnissa: ?float}
 */
function hronika_luvut(?array $kasvu, ?array $laatu, int $nyt): array
{
    $alku = (new DateTimeImmutable('2026-04-01', new DateTimeZone('Europe/Riga')))->getTimestamp();
    $testit = null;
    if (is_array($laatu['tests']['counts'] ?? null)) {
        $testit = 0;
        foreach ($laatu['tests']['counts'] as $pari) {
            if (is_array($pari) && is_numeric($pari[1] ?? null)) { $testit += (int) $pari[1]; }
        }
    }
    $uptime = null;
    if (is_array($laatu['uptime']['strip'] ?? null) && $laatu['uptime']['strip'] !== []) {
        $p = array_filter(array_map(static fn($d) => is_array($d) && is_numeric($d['pct'] ?? null) ? (float) $d['pct'] : null, array_slice($laatu['uptime']['strip'], -30)), static fn($v) => $v !== null);
        $uptime = $p !== [] ? round(array_sum($p) / count($p), 2) : null;
    }
    return [
        'paivat' => max(0, intdiv($nyt - $alku, 86400)),
        'testit' => $testit !== null && $testit > 0 ? $testit : null,
        'commitit' => is_numeric($kasvu['commits'] ?? null) ? (int) $kasvu['commits'] : null,
        'rivit' => is_numeric($kasvu['code_lines'] ?? null) ? (int) $kasvu['code_lines'] : null,
        'kaynnissa' => $uptime,
    ];
}

/** Vuosiluku roomalaisin numeroin (kronikan otsikoihin). */
function hronika_roomalainen(int $n): string
{
    $o = '';
    foreach (['M' => 1000, 'CM' => 900, 'D' => 500, 'CD' => 400, 'C' => 100, 'XC' => 90, 'L' => 50, 'XL' => 40, 'X' => 10, 'IX' => 9, 'V' => 5, 'IV' => 4, 'I' => 1] as $k => $v) {
        while ($n >= $v) { $o .= $k; $n -= $v; }
    }
    return $o;
}
