<?php
/**
 * includes/karte.php — karttasivun (karte.php) data ja SVG.
 *
 * Kokoaa olemassa olevan datan yhdelle kartalle: Vitrupen sää ja meri (vitrupe/data/laiks.json) sekä
 * Vidzemen kaupungit ja joet (vitrupe/data/vidzeme.json), molemmat scripts/laika_dati.py:ltä kerran
 * tunnissa. Aikaliukuria varten kaikki tuntisarjat kohdistetaan samalle 49 tunnin akselille
 * (24 h taaksepäin, nyt, 24 h eteenpäin, Riian aikaa). Pohjakartta: includes/karte_pohja.svg
 * (scripts/karte_pohja.py, Natural Earth). Ilman JavaScriptiä kartta näyttää nykyhetken, ja sama
 * tieto on kartan alla taulukkona.
 */
require_once __DIR__ . '/laiks_apu.php';
require_once __DIR__ . '/saakaavio.php';
require_once __DIR__ . '/taivas.php';

/* Kartan rajat ja projektio: samat kuin scripts/karte_pohja.py:ssä */
const KT_LON0 = 23.75;
const KT_LON1 = 26.75;
const KT_LAT0 = 56.80;
const KT_LAT1 = 58.12;
const KT_LEVEYS = 1000.0;

/** Kartan korkeus viewBoxissa. */
function karte_korkeus(): float
{
    $s = KT_LEVEYS / ((KT_LON1 - KT_LON0) * cos(deg2rad(57.45)));
    return round((KT_LAT1 - KT_LAT0) * $s, 1);
}

/**
 * Maantieteellinen piste kartan koordinaateiksi.
 * @return array{0: float, 1: float}
 */
function karte_xy(float $lon, float $lat): array
{
    $k = cos(deg2rad(57.45));
    $s = KT_LEVEYS / ((KT_LON1 - KT_LON0) * $k);
    return [round(($lon - KT_LON0) * $k * $s, 1), round((KT_LAT1 - $lat) * $s, 1)];
}

/** @return array<string, mixed> */
function karte_tekstit(string $lang): array
{
    $T = [
        'lv' => [
            'title' => 'Vidzeme dzīvajā kartē — Manalas Dungeon',
            'h1' => 'Vidzeme dzīvajā kartē',
            'eyebrow' => 'Vitrupe · Salacgrīva · Limbaži · Cēsis · Valmiera',
            'lead' => 'Laikapstākļi, jūra un upes vienā kartē — tagad, pirms 24 stundām un 24 stundas uz priekšu. Pavelc laika slīdni un skaties, kā mainās vējš, temperatūra, diena un nakts.',
            'back' => koti_teksti('lv'), 'layers' => 'Kartes slāņi', 'l_saa' => 'Laikapstākļi', 'l_udens' => 'Jūra un upes',
            'l_vietas' => 'Apskates vietas', 'l_foto' => 'Foto',
            'aika' => 'Laiks', 'nyt' => 'Tagad', 'play' => 'Atskaņot nākamās 24 h', 'pause' => 'Apturēt',
            'kk' => ['nyt' => 'Pāriet uz tagadni', 'rit12' => 'Rīt pusdienlaikā (12:00)', 'rit' => 'Rīt šajā laikā', 'vakar' => 'Vakar šajā laikā',
                     'plus6' => 'Pēc 6 stundām', 'toista' => 'Atskaņot nākamās stundas', 'seis' => 'Apturēt atskaņošanu',
                     'piilota' => 'Paslēpt slāni: %s', 'nayta' => 'Rādīt slāni: %s', 'avaa' => 'Atvērt: %s', 'kartalla' => 'kartē'],
            'map_aria' => 'Vidzemes karte: laikapstākļi, jūra un upes',
            'tuuli' => 'Vējš', 'aallot' => 'Viļņi', 'meri' => 'Jūras līmenis', 'vesi' => 'Ūdens', 'mitattu' => 'mērīts', 'taso' => 'Līmenis',
            'muutos' => 'diennaktī', 'ei_dataa' => 'Šai stundai datu nav', 'lisaa' => 'Vairāk',
            'kiinni' => 'Aizvērt', 'meri_nimi' => 'Rīgas jūras līcis', 'viro' => 'Igaunija', 'riika' => 'Rīga',
            'taulukko' => 'Visi punkti tagad', 'paikka' => 'Vieta', 'saa' => 'Laikapstākļi', 'lampo' => 'Temperatūra',
            'joet' => 'Upes', 'asema' => 'Postenis', 'paivitetty' => 'Atjaunināts',
            'lahteet' => 'Dati: Open-Meteo (prognoze, jūra), LVĢMC (upes). Karte: Natural Earth; Salaca un Burtnieks shematiski.',
            'meri_huom' => 'modelēts, ne navigācijai',
            'vaiheet' => ['yo' => 'nakts', 'aamu' => 'rīts', 'paiva' => 'diena', 'ilta' => 'vakars'],
            'novadsit' => ['limbazu' => 'Limbažu novads', 'cesu' => 'Cēsu novads', 'siguldas' => 'Siguldas novads', 'valmieras' => 'Valmieras novads'],
            'cat_see' => 'Apskates vieta', 'cat_nature' => 'Daba un takas', 'virallinen' => 'Oficiālā lapa', 'galleria' => 'Visas fotogrāfijas',
            'kuvat_otsikko' => 'Vitrupe fotogrāfijās', 'lahella' => 'Laiks tuvumā',
            'loc' => 'lv_LV',
        ],
        'en' => [
            'title' => 'Vidzeme on a living map — Manalas Dungeon',
            'h1' => 'Vidzeme on a living map',
            'eyebrow' => 'Vitrupe · Salacgrīva · Limbaži · Cēsis · Valmiera',
            'lead' => 'Weather, sea and rivers on one map — now, 24 hours ago and 24 hours ahead. Drag the time slider and watch the wind, temperature, day and night change.',
            'back' => koti_teksti('en'), 'layers' => 'Map layers', 'l_saa' => 'Weather', 'l_udens' => 'Sea and rivers',
            'l_vietas' => 'Sights', 'l_foto' => 'Photos',
            'aika' => 'Time', 'nyt' => 'Now', 'play' => 'Play the next 24 h', 'pause' => 'Pause',
            'kk' => ['nyt' => 'Jump to now', 'rit12' => 'Tomorrow at noon (12:00)', 'rit' => 'Tomorrow at this time', 'vakar' => 'Yesterday at this time',
                     'plus6' => 'In 6 hours', 'toista' => 'Play the coming hours', 'seis' => 'Stop playback',
                     'piilota' => 'Hide layer: %s', 'nayta' => 'Show layer: %s', 'avaa' => 'Open: %s', 'kartalla' => 'on the map'],
            'map_aria' => 'Map of Vidzeme: weather, sea and rivers',
            'tuuli' => 'Wind', 'aallot' => 'Waves', 'meri' => 'Sea level', 'vesi' => 'Water', 'mitattu' => 'measured', 'taso' => 'Level',
            'muutos' => 'in 24 h', 'ei_dataa' => 'No data for this hour', 'lisaa' => 'More',
            'kiinni' => 'Close', 'meri_nimi' => 'Gulf of Riga', 'viro' => 'Estonia', 'riika' => 'Riga',
            'taulukko' => 'All places now', 'paikka' => 'Place', 'saa' => 'Weather', 'lampo' => 'Temperature',
            'joet' => 'Rivers', 'asema' => 'Gauge', 'paivitetty' => 'Updated',
            'lahteet' => 'Data: Open-Meteo (forecast, sea), LVĢMC (rivers). Map: Natural Earth; the Salaca and Lake Burtnieks are schematic.',
            'meri_huom' => 'modelled, not for navigation',
            'vaiheet' => ['yo' => 'night', 'aamu' => 'morning', 'paiva' => 'day', 'ilta' => 'evening'],
            'novadsit' => ['limbazu' => 'Limbaži Municipality', 'cesu' => 'Cēsis Municipality', 'siguldas' => 'Sigulda Municipality', 'valmieras' => 'Valmiera Municipality'],
            'cat_see' => 'Sight', 'cat_nature' => 'Nature & trails', 'virallinen' => 'Official site', 'galleria' => 'All photos',
            'kuvat_otsikko' => 'Vitrupe in photos', 'lahella' => 'Weather nearby',
            'loc' => 'en_GB',
        ],
        'fi' => [
            'title' => 'Vidzeme elävällä kartalla — Manalas Dungeon',
            'h1' => 'Vidzeme elävällä kartalla',
            'eyebrow' => 'Vitrupe · Salacgrīva · Limbaži · Cēsis · Valmiera',
            'lead' => 'Sää, meri ja joet yhdellä kartalla — nyt, 24 tuntia sitten ja 24 tuntia eteenpäin. Vedä aikaliukuria ja katso, miten tuuli, lämpötila, päivä ja yö vaihtuvat.',
            'back' => koti_teksti('fi'), 'layers' => 'Kartan tasot', 'l_saa' => 'Sää', 'l_udens' => 'Meri ja joet',
            'l_vietas' => 'Nähtävyydet', 'l_foto' => 'Kuvat',
            'aika' => 'Aika', 'nyt' => 'Nyt', 'play' => 'Toista seuraavat 24 h', 'pause' => 'Pysäytä',
            'kk' => ['nyt' => 'Siirry nykyhetkeen', 'rit12' => 'Huomenna klo 12', 'rit' => 'Huomenna tähän aikaan', 'vakar' => 'Eilen tähän aikaan',
                     'plus6' => '6 tunnin päästä', 'toista' => 'Toista tulevat tunnit', 'seis' => 'Pysäytä toisto',
                     'piilota' => 'Piilota taso: %s', 'nayta' => 'Näytä taso: %s', 'avaa' => 'Avaa: %s', 'kartalla' => 'kartalla'],
            'map_aria' => 'Vidzemen kartta: sää, meri ja joet',
            'tuuli' => 'Tuuli', 'aallot' => 'Aallot', 'meri' => 'Merenpinta', 'vesi' => 'Vesi', 'mitattu' => 'mitattu', 'taso' => 'Korkeus',
            'muutos' => 'vuorokaudessa', 'ei_dataa' => 'Tälle tunnille ei ole dataa', 'lisaa' => 'Lisää',
            'kiinni' => 'Sulje', 'meri_nimi' => 'Riianlahti', 'viro' => 'Viro', 'riika' => 'Riika',
            'taulukko' => 'Kaikki paikat nyt', 'paikka' => 'Paikka', 'saa' => 'Sää', 'lampo' => 'Lämpötila',
            'joet' => 'Joet', 'asema' => 'Mitta-asema', 'paivitetty' => 'Päivitetty',
            'lahteet' => 'Data: Open-Meteo (ennuste, meri), LVĢMC (joet). Kartta: Natural Earth; Salaca ja Burtnieks kaavamaisesti.',
            'meri_huom' => 'mallinnettu, ei navigointiin',
            'vaiheet' => ['yo' => 'yö', 'aamu' => 'aamu', 'paiva' => 'päivä', 'ilta' => 'ilta'],
            'novadsit' => ['limbazu' => 'Limbažin kunta', 'cesu' => 'Cēsisin kunta', 'siguldas' => 'Siguldan kunta', 'valmieras' => 'Valmieran kunta'],
            'cat_see' => 'Nähtävyys', 'cat_nature' => 'Luonto ja polut', 'virallinen' => 'Virallinen sivu', 'galleria' => 'Kaikki kuvat',
            'kuvat_otsikko' => 'Vitrupe kuvina', 'lahella' => 'Sää lähellä',
            'loc' => 'fi_FI',
        ],
    ];
    return array_merge(wx_common_texts($lang), $T[$lang] ?? $T['lv']);
}

/**
 * Sääpisteet: Vitrupe ja sivuston neljä kaupunkia (koordinaatit kuten scripts/laika_dati.py).
 * @return list<array{id: string, nimi: string, lon: float, lat: float, nimi_kohta: string}>
 */
function karte_saapisteet(): array
{
    return [
        ['id' => 'vitrupe', 'nimi' => 'Vitrupe', 'lon' => 24.38, 'lat' => 57.62, 'nimi_kohta' => 'oikea'],
        ['id' => 'salacgriva', 'nimi' => 'Salacgrīva', 'lon' => 24.359, 'lat' => 57.753, 'nimi_kohta' => 'oikea'],
        ['id' => 'limbazi', 'nimi' => 'Limbaži', 'lon' => 24.713, 'lat' => 57.513, 'nimi_kohta' => 'ala'],
        ['id' => 'cesis', 'nimi' => 'Cēsis', 'lon' => 25.274, 'lat' => 57.312, 'nimi_kohta' => 'ala'],
        ['id' => 'valmiera', 'nimi' => 'Valmiera', 'lon' => 25.426, 'lat' => 57.538, 'nimi_kohta' => 'ala'],
    ];
}

/**
 * Jokien mitta-asemat kartalla (asema joen kohdalla).
 * @return array<string, array{0: float, 1: float}>
 */
function karte_joki_asemat(): array
{
    // Valmieran asema piirretään hieman ylävirtaan, ettei pisara peitä kaupungin säämerkkiä
    return ['gauja_valmiera' => [25.62, 57.64], 'gauja_sigulda' => [24.84, 57.158], 'salaca' => [25.055, 57.862]];
}

/**
 * Nähtävyydet Vidzeme-sivulta (vidzeme.php: apskate ja luonto) koordinaatteineen. Nimet ja osoitteet
 * ovat samat kuin Vidzeme-sivulla (KarteTest tarkistaa); alueita (biosfäärialue, koko kansallispuisto) ei merkitä pisteiksi.
 * @return list<array{id: string, nimi: string, kaupunki: string, tyyppi: string, lon: float, lat: float, url: string}>
 */
function karte_vietat(): array
{
    return [
        ['id' => 'v-baka', 'nimi' => 'Salacgrīvas bāka', 'kaupunki' => 'Salacgrīva', 'tyyppi' => 'see', 'lon' => 24.3497, 'lat' => 57.7547, 'url' => 'https://www.visitlimbazi.lv/lv/salacgriva'],
        ['id' => 'v-randu', 'nimi' => 'Randu pļavas', 'kaupunki' => 'Salacgrīva', 'tyyppi' => 'nature', 'lon' => 24.3392, 'lat' => 57.8245, 'url' => 'https://www.celotajs.lv/en/e/randu_plavu?lang=en'],
        ['id' => 'v-tuja', 'nimi' => 'Vidzemes jūrmala', 'kaupunki' => 'Tūja', 'tyyppi' => 'nature', 'lon' => 24.39, 'lat' => 57.49, 'url' => 'https://www.celotajs.lv/e/vidzemesjurmala'],
        ['id' => 'v-cesupils', 'nimi' => 'Cēsu viduslaiku pils', 'kaupunki' => 'Cēsis', 'tyyppi' => 'see', 'lon' => 25.2711, 'lat' => 57.3127, 'url' => 'https://visit.cesis.lv/'],
        ['id' => 'v-cirulisi', 'nimi' => 'Cīrulīšu dabas taka', 'kaupunki' => 'Cēsis', 'tyyppi' => 'nature', 'lon' => 25.306, 'lat' => 57.302, 'url' => 'https://visit.cesis.lv/en/?p=19026'],
        ['id' => 'v-bunkurs', 'nimi' => 'Padomju slepenais bunkurs', 'kaupunki' => 'Līgatne', 'tyyppi' => 'see', 'lon' => 25.069, 'lat' => 57.2556, 'url' => 'https://bunkurs.lv/'],
        ['id' => 'v-ligatne', 'nimi' => 'Līgatnes dabas takas', 'kaupunki' => 'Līgatne', 'tyyppi' => 'nature', 'lon' => 25.03, 'lat' => 57.24, 'url' => 'https://www.celotajs.lv/en/e/ligatnes_dabas_takas'],
        ['id' => 'v-turaida', 'nimi' => 'Turaidas muzejrezervāts', 'kaupunki' => 'Sigulda', 'tyyppi' => 'see', 'lon' => 24.8475, 'lat' => 57.1838, 'url' => 'https://www.turaida-muzejs.lv/'],
        ['id' => 'v-gauja', 'nimi' => 'Gaujas nacionālais parks — Enter Gauja', 'kaupunki' => 'Sigulda', 'tyyppi' => 'nature', 'lon' => 24.854, 'lat' => 57.1543, 'url' => 'https://www.entergauja.com/en'],
        ['id' => 'v-valmiermuiza', 'nimi' => 'Valmiermuiža', 'kaupunki' => 'Valmiera', 'tyyppi' => 'see', 'lon' => 25.4312, 'lat' => 57.5559, 'url' => 'https://www.valmiermuiza.lv/'],
    ];
}

/**
 * Vitrupen julkiset kuvat (vitrupe/kuvat*.php) karttaa varten pienennettyinä (images/karte/, 240 × 160).
 * Kuvateksti Vitrupe-sivuston kielitiedostosta.
 * @return list<array{src: string, alt: string}>
 */
function karte_kuvat(string $lang): array
{
    $f = dirname(__DIR__) . '/vitrupe/lang/' . (in_array($lang, ['lv', 'en', 'fi'], true) ? $lang : 'lv') . '.php';
    $kielet = is_file($f) ? require $f : [];
    $cap = is_array($kielet) && is_array($kielet['gallery']['cap'] ?? null) ? $kielet['gallery']['cap'] : [];
    $out = [];
    foreach (['ranta1', 'vitrupe02', 'vitrupe07', 'reissu05', 'vitrupe09', 'reissu09'] as $k) {
        $out[] = ['src' => 'images/karte/' . $k . '.webp', 'alt' => is_string($cap[$k] ?? null) ? $cap[$k] : 'Vitrupe'];
    }
    return $out;
}

/**
 * Siirtää liikkuvat merkit (nähtävyydet, kuvat) irti kiinteistä merkeistä ja toisistaan, jotta mikään ei jää
 * toisen alle. Siirretty merkki yhdistetään oikeaan paikkaansa ohuella viivalla. Deterministinen.
 * @param list<array{0: float, 1: float, 2: float}> $kiinteat  [x, y, vähimmäisetäisyys]
 * @param list<array{0: float, 1: float}> $liikkuvat
 * @return list<array{0: float, 1: float}>
 */
function karte_asemoi(array $kiinteat, array $liikkuvat, float $vali = 34.0): array
{
    $p = $liikkuvat;
    $n = count($p);
    for ($kierros = 0; $kierros < 80; $kierros++) {
        $liikkui = false;
        for ($i = 0; $i < $n; $i++) {
            foreach ($kiinteat as [$fx, $fy, $min]) {
                $dx = $p[$i][0] - $fx; $dy = $p[$i][1] - $fy; $d = sqrt($dx * $dx + $dy * $dy);
                if ($d >= $min) { continue; }
                if ($d < 0.5) { $kulma = deg2rad(-60 + 70 * $i); $dx = cos($kulma); $dy = sin($kulma); $d = 1.0; }
                $p[$i][0] = $fx + $dx / $d * $min; $p[$i][1] = $fy + $dy / $d * $min; $liikkui = true;
            }
            for ($j = $i + 1; $j < $n; $j++) {
                $dx = $p[$j][0] - $p[$i][0]; $dy = $p[$j][1] - $p[$i][1]; $d = sqrt($dx * $dx + $dy * $dy);
                if ($d >= $vali) { continue; }
                if ($d < 0.5) { $dx = 1.0; $dy = 0.0; $d = 1.0; }
                $siirto = ($vali - $d) / 2;
                $p[$i][0] -= $dx / $d * $siirto; $p[$i][1] -= $dy / $d * $siirto;
                $p[$j][0] += $dx / $d * $siirto; $p[$j][1] += $dy / $d * $siirto; $liikkui = true;
            }
            $p[$i][0] = max(20.0, min(980.0, $p[$i][0]));
            $p[$i][1] = max(20.0, min(karte_korkeus() - 20, $p[$i][1]));
        }
        if (!$liikkui) { break; }
    }
    return array_map(static fn(array $q): array => [round($q[0], 1), round($q[1], 1)], $p);
}

/**
 * Yhteinen 49 tunnin akseli Riian aikaa: nykyinen tunti ± 24 h.
 * @return list<string> "YYYY-MM-DD HH:00"
 */
function karte_akseli(int $nyt): array
{
    $tz = new DateTimeZone('Europe/Riga');
    $alku = $nyt - $nyt % 3600 - 24 * 3600;
    $out = [];
    for ($i = 0; $i < 49; $i++) {                                      // UTC-tunteina: kesäajan vaihto ei sotke
        $out[] = (new DateTimeImmutable('@' . ($alku + $i * 3600)))->setTimezone($tz)->format('Y-m-d H:00');
    }
    return $out;
}

/**
 * Tuntisarja akselille: arvo kullekin akselin tunnille tai null.
 * @param array<string, mixed>|null $h  {"time": [...], avain: [...]}
 * @param list<string> $akseli
 * @return list<float|int|null>
 */
function karte_kohdista(?array $h, string $avain, array $akseli): array
{
    $out = array_fill(0, count($akseli), null);
    if (!is_array($h) || !is_array($h['time'] ?? null) || !is_array($h[$avain] ?? null)) { return $out; }
    $paikka = array_flip(array_map('strval', $h['time']));
    foreach ($akseli as $i => $t) {
        $j = $paikka[$t] ?? null;
        $v = $j !== null ? ($h[$avain][$j] ?? null) : null;
        $out[$i] = is_int($v) || is_float($v) ? $v : null;
    }
    return $out;
}

/**
 * Kaikki kartan data yhteen rakenteeseen (sivun PHP ja aikaliukurin JavaScript käyttävät samaa).
 * @param array<string, mixed>|null $laiks
 * @param array<string, mixed>|null $vidzeme
 * @return array<string, mixed>
 */
function karte_data(?array $laiks, ?array $vidzeme, int $nyt): array
{
    $akseli = karte_akseli($nyt);
    $tz = new DateTimeZone('Europe/Riga');
    $vaiheet = [];
    foreach ($akseli as $t) {
        $ts = (new DateTimeImmutable($t, $tz))->getTimestamp() + 1800;      // tunnin puoliväli
        $vaiheet[] = taivas_vaihe($ts, 57.62, 24.38)['vaihe'];
    }
    $kaupungit = [];
    foreach ((is_array($vidzeme['towns'] ?? null) ? $vidzeme['towns'] : []) as $t) {
        if (is_array($t) && is_string($t['id'] ?? null)) { $kaupungit[$t['id']] = $t; }
    }

    $pisteet = [];
    foreach (karte_saapisteet() as $p) {
        $lahde = $p['id'] === 'vitrupe' ? $laiks : ($kaupungit[$p['id']] ?? null);
        if (!is_array($lahde)) { continue; }
        $cur = is_array($lahde['current'] ?? null) ? $lahde['current'] : [];
        $h = is_array($lahde['hourly'] ?? null) ? $lahde['hourly'] : null;
        $sarja = [];
        foreach (['temp', 'wind', 'dir', 'code'] as $k) { $sarja[$k] = karte_kohdista($h, $k, $akseli); }
        // Nykyinen tunti: havainnon/ennusteen "current" on tarkin; täydentää sarjan aukon
        foreach (['temp' => 'temp', 'wind' => 'wind', 'dir' => 'wind_dir', 'code' => 'code'] as $k => $c) {
            if ($sarja[$k][24] === null && is_numeric($cur[$c] ?? null)) { $sarja[$k][24] = $cur[$c] + 0; }
        }
        if ($sarja['temp'][24] === null) { continue; }
        [$x, $y] = karte_xy($p['lon'], $p['lat']);
        $pisteet[] = ['id' => $p['id'], 'nimi' => $p['nimi'], 'x' => $x, 'y' => $y, 'nimi_kohta' => $p['nimi_kohta']] + $sarja;
    }

    $meri = null;
    if (is_array($laiks)) {
        $mh = is_array($laiks['sea_hourly'] ?? null) ? $laiks['sea_hourly'] : null;
        $sea = is_array($laiks['sea'] ?? null) ? $laiks['sea'] : [];
        $taso = karte_kohdista($mh, 'level', $akseli);
        $aallot = karte_kohdista($mh, 'waves', $akseli);
        if ($aallot[24] === null && is_numeric($sea['wave_height'] ?? null)) { $aallot[24] = (float) $sea['wave_height']; }
        if ($aallot[24] !== null || $taso[24] !== null) {
            [$x, $y] = karte_xy(23.98, 57.50);
            $meri = ['x' => $x, 'y' => $y, 'taso' => $taso, 'aallot' => $aallot,
                     'vesi' => is_numeric($sea['water_temp'] ?? null) ? (float) $sea['water_temp'] : null,
                     // mitattu meriveden lämpö (Salacgrīvan meriasema) näyttää aseman nimen, malliarvo ei
                     'vesiAsema' => ($sea['water_source'] ?? '') === 'lvgmc' && is_string($sea['water_station'] ?? null) ? $sea['water_station'] : null];
        }
    }

    $joet = [];
    $asemat = karte_joki_asemat();
    foreach ((is_array($vidzeme['rivers'] ?? null) ? $vidzeme['rivers'] : []) as $r) {
        if (!is_array($r) || !isset($asemat[$r['id'] ?? ''], $r['level'], $r['river'], $r['station'])) { continue; }
        $sarja = array_fill(0, 49, null);
        if (is_array($r['series'] ?? null)) {
            $paikka = array_flip($akseli);
            foreach ($r['series'] as $pari) {
                if (is_array($pari) && isset($paikka[(string) ($pari[0] ?? '')]) && is_numeric($pari[1] ?? null)) {
                    $sarja[$paikka[(string) $pari[0]]] = $pari[1] + 0;
                }
            }
        }
        [$x, $y] = karte_xy($asemat[$r['id']][0], $asemat[$r['id']][1]);
        $joet[] = ['id' => (string) $r['id'], 'joki' => (string) $r['river'], 'asema' => (string) $r['station'], 'x' => $x, 'y' => $y,
                   'taso' => (float) $r['level'], 'muutos' => is_numeric($r['change'] ?? null) ? (int) $r['change'] : null,
                   'suunta' => in_array($r['trend'] ?? '', ['up', 'down', 'steady'], true) ? $r['trend'] : null,
                   'vesi' => is_numeric($r['water_temp'] ?? null) ? (float) $r['water_temp'] : null, 'sarja' => $sarja];
    }

    // Nähtävyydet ja kuvat: irti sää-, joki- ja merimerkeistä
    $kiinteat = [];
    foreach ($pisteet as $p) { $kiinteat[] = [(float) $p['x'], (float) $p['y'], 56.0]; }
    foreach ($joet as $j) { $kiinteat[] = [(float) $j['x'], (float) $j['y'], 38.0]; }
    if (is_array($meri)) { $kiinteat[] = [(float) $meri['x'], (float) $meri['y'], 46.0]; }
    $vietat = karte_vietat();
    $alut = array_map(static fn(array $v): array => karte_xy($v['lon'], $v['lat']), $vietat);
    $alut[] = karte_xy(24.372, 57.628);                                  // Vitrupen kuvat: ranta
    $paikat = karte_asemoi($kiinteat, $alut);
    $vl = [];
    foreach ($vietat as $i => $v) {
        $vl[] = ['id' => $v['id'], 'nimi' => $v['nimi'], 'kaupunki' => $v['kaupunki'], 'tyyppi' => $v['tyyppi'], 'url' => $v['url'],
                 'x0' => $alut[$i][0], 'y0' => $alut[$i][1], 'x' => $paikat[$i][0], 'y' => $paikat[$i][1]];
    }
    $k = count($vietat);
    $kuvat = ['x0' => $alut[$k][0], 'y0' => $alut[$k][1], 'x' => $paikat[$k][0], 'y' => $paikat[$k][1]];

    $kk = (int) (new DateTimeImmutable('@' . $nyt))->setTimezone($tz)->format('n');
    $kausi = match (true) { $kk === 12 || $kk <= 2 => 'ziema', $kk <= 5 => 'pavasaris', $kk <= 8 => 'vasara', default => 'rudens' };
    // Revontulet nykyhetkellä (vain nyt-tunnilla: Kp tiedetään vain tälle hetkelle): yö, selkeää, Kp ≥ 5−
    $kp = null;
    if (is_array($laiks) && is_numeric($laiks['aurora']['kp_now'] ?? null) && is_string($laiks['updated'] ?? null)
        && ($lp = strtotime($laiks['updated'])) !== false && $nyt - $lp <= 3 * 3600) {
        $kp = (float) $laiks['aurora']['kp_now'];
    }
    $vitrupe = $pisteet !== [] && $pisteet[0]['id'] === 'vitrupe' ? $pisteet[0] : null;
    $revontulet = $vitrupe !== null && $vitrupe['code'][24] !== null ? taivas_revontulet($vaiheet[24], wx_code($vitrupe['code'][24])[0], $kp) : 0;
    if (($esi = taivas_esikatselu()) > 0) { $revontulet = $esi; $vaiheet[24] = 'yo'; }   // ?revontulet

    $paivitetty = is_string($vidzeme['updated'] ?? null) ? $vidzeme['updated'] : (is_string($laiks['updated'] ?? null) ? $laiks['updated'] : null);
    return ['akseli' => $akseli, 'nyt' => 24, 'vaiheet' => $vaiheet, 'kausi' => $kausi, 'pisteet' => $pisteet,
            'meri' => $meri, 'joet' => $joet, 'vietat' => $vl, 'kuvat' => $kuvat, 'revontulet' => $revontulet, 'paivitetty' => $paivitetty];
}

/** Lämpötila näytölle: kokonaisluku ja oikea miinusmerkki. */
function karte_aste(float|int|null $t): string
{
    if ($t === null) { return '–'; }
    $r = (int) round((float) $t);
    return ($r < 0 ? '−' . abs($r) : (string) $r) . '°';
}

/**
 * Koko kartta SVG:nä nykyhetken arvoilla (JavaScript päivittää aikaliukurin mukaan).
 * @param array<string, mixed> $d  karte_data()
 * @param array<string, mixed> $T  karte_tekstit()
 */
function karte_svg(array $d, array $T): string
{
    $h = static fn(string $s): string => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
    $korkeus = karte_korkeus();
    $pohja = @file_get_contents(__DIR__ . '/karte_pohja.svg') ?: '';
    $i = (int) $d['nyt'];
    $o = '<svg class="kt-svg" viewBox="0 0 1000 ' . $korkeus . '" role="group" aria-label="' . $h((string) $T['map_aria']) . '">';
    $o .= '<g aria-hidden="true">' . $pohja;
    $o .= '<rect class="kt-savy" x="0" y="0" width="1000" height="' . $korkeus . '"/>';     // vuorokaudenajan sävy
    // Nimet: novadsit, meri, Viro, Riika
    $nimet = [['limbazu', 24.80, 57.84], ['valmieras', 25.66, 57.80], ['cesu', 25.66, 57.16], ['siguldas', 24.86, 57.03]];
    foreach ($nimet as [$k, $lon, $lat]) {
        [$x, $y] = karte_xy($lon, $lat);
        $o .= '<text class="kt-nimi kt-nimi--novads" x="' . $x . '" y="' . $y . '">' . $h((string) $T['novadsit'][$k]) . '</text>';
    }
    [$x, $y] = karte_xy(23.98, 57.30);
    $o .= '<text class="kt-nimi kt-nimi--meri" x="' . $x . '" y="' . $y . '">' . $h((string) $T['meri_nimi']) . '</text>';
    [$x, $y] = karte_xy(25.55, 58.02);
    $o .= '<text class="kt-nimi kt-nimi--maa" x="' . $x . '" y="' . $y . '">' . $h((string) $T['viro']) . '</text>';
    [$x, $y] = karte_xy(24.105, 56.949);
    $o .= '<circle class="kt-riika" cx="' . $x . '" cy="' . $y . '" r="5"/><text class="kt-nimi kt-nimi--kaupunki" x="' . ($x + 10) . '" y="' . ($y + 5) . '">' . $h((string) $T['riika']) . '</text>';
    $o .= '</g>';

    // Meri ja joet (taso "udens")
    // Näkyvät tekstit (lukemat, nimet) piirretään napin viereen omaan aria-hidden-ryhmäänsä: napin nimi on aria-label,
    // eikä näkyvä teksti saa olla napin sisällä eri muodossa (axe label-content-name-mismatch)
    $teksti = static fn(string $id, float $x, float $y, string $sisus): string =>
        '<g class="kt-pt" data-pt="' . htmlspecialchars($id, ENT_QUOTES) . '" transform="translate(' . $x . ' ' . $y . ')" aria-hidden="true"><g class="kt-p__sisus">' . $sisus . '</g></g>';
    $o .= '<g class="kt-kerros" data-kerros="udens">';
    if (is_array($d['meri'])) {
        $m = $d['meri'];
        $aalto = $m['aallot'][$i];
        $o .= '<g class="kt-p kt-p--meri" data-p="meri" transform="translate(' . $m['x'] . ' ' . $m['y'] . ')" tabindex="0" role="button" aria-label="' . $h($T['meri'] . ': ' . ($aalto !== null ? $T['aallot'] . ' ' . str_replace('.', ',', (string) $aalto) . ' m' : '')) . '">'
            . '<g class="kt-p__sisus"><circle class="kt-p__alue" r="30"/><path class="kt-aalto" d="M-18 -4q4.5-6 9 0t9 0 9 0 9 0M-18 6q4.5-6 9 0t9 0 9 0 9 0"/></g></g>'
            . $teksti('meri', (float) $m['x'], (float) $m['y'], '<text class="kt-p__arvo" y="48" data-arvo="aallot">' . ($aalto !== null ? $h(str_replace('.', ',', (string) $aalto) . ' m') : '') . '</text>');
    }
    foreach ($d['joet'] as $j) {
        $nuoli = ['up' => '↑', 'down' => '↓', 'steady' => '→'][$j['suunta'] ?? 'steady'] ?? '→';
        $o .= '<g class="kt-p kt-p--joki" data-p="' . $h($j['id']) . '" transform="translate(' . $j['x'] . ' ' . $j['y'] . ')" tabindex="0" role="button" aria-label="' . $h($j['joki'] . ', ' . $j['asema'] . ': ' . $T['taso'] . ' ' . (int) round($j['taso']) . ' cm') . '">'
            . '<g class="kt-p__sisus"><circle class="kt-p__alue" r="22"/><path class="kt-pisara" d="M0 -14C5 -6 9 -1 9 4a9 9 0 0 1-18 0c0-5 4-10 9-18z"/></g></g>'
            . $teksti($j['id'], (float) $j['x'], (float) $j['y'], '<text class="kt-p__arvo kt-p__arvo--joki" y="30" data-arvo="taso">' . $h($nuoli . ' ' . (int) round($j['taso'])) . '</text>');
    }
    $o .= '</g>';

    // Nähtävyydet (taso "vietas") ja kuvat (taso "foto"): ohut viiva oikeaan paikkaan, jos merkkiä on siirretty
    $viiva = static function (array $v): string {
        $d = hypot($v['x'] - $v['x0'], $v['y'] - $v['y0']);
        return $d > 4 ? '<line class="kt-johto" x1="' . $v['x0'] . '" y1="' . $v['y0'] . '" x2="' . $v['x'] . '" y2="' . $v['y'] . '"/><circle class="kt-johto__paa" cx="' . $v['x0'] . '" cy="' . $v['y0'] . '" r="3"/>' : '';
    };
    $o .= '<g class="kt-kerros" data-kerros="vietas">';
    foreach ($d['vietat'] as $v) {
        $kuvake = $v['tyyppi'] === 'see'
            ? '<path class="kt-vieta__kuvake" d="M0 -7.5l2.2 4.6 5 .7-3.6 3.5.9 5L0 4 -4.5 6.3l.9-5-3.6-3.5 5-.7z"/>'
            : '<path class="kt-vieta__kuvake" d="M0 -8l6 9h-3.5l3.5 5h-12l3.5-5h-3.5z"/>';
        $o .= '<g aria-hidden="true">' . $viiva($v) . '</g>'
            . '<g class="kt-p kt-p--vieta kt-p--' . $v['tyyppi'] . '" data-p="' . $h($v['id']) . '" transform="translate(' . $v['x'] . ' ' . $v['y'] . ')" tabindex="0" role="button" aria-label="' . $h($v['nimi'] . ' (' . $v['kaupunki'] . ') — ' . $T['cat_' . $v['tyyppi']]) . '">'
            . '<g class="kt-p__sisus"><circle class="kt-p__osuma" r="18"/><circle class="kt-vieta" r="13"/>' . $kuvake . '</g></g>';
    }
    $o .= '</g><g class="kt-kerros" data-kerros="foto">';
    $kv = $d['kuvat'];
    $o .= '<g aria-hidden="true">' . $viiva($kv) . '</g>'
        . '<g class="kt-p kt-p--foto" data-p="kuvat" transform="translate(' . $kv['x'] . ' ' . $kv['y'] . ')" tabindex="0" role="button" aria-label="' . $h((string) $T['kuvat_otsikko']) . '">'
        . '<g class="kt-p__sisus"><circle class="kt-p__osuma" r="18"/><circle class="kt-foto" r="15"/><path class="kt-foto__kuvake" d="M-7.5 -3.5h3l1.5-2.5h6l1.5 2.5h3v9h-15z"/><circle class="kt-foto__linssi" cy="1" r="2.8"/></g></g>';
    $o .= '</g>';

    // Sääpisteet (taso "saa")
    $o .= '<g class="kt-kerros" data-kerros="saa">';
    foreach ($d['pisteet'] as $p) {
        $t = $p['temp'][$i];
        $suunta = $p['dir'][$i];
        $koodi = $p['code'][$i];
        [$ryhma, $ikoni] = wx_code($koodi ?? 0);
        $tuuli = $p['wind'][$i];
        $aria = $p['nimi'] . ': ' . karte_aste($t) . 'C' . ($koodi !== null ? ', ' . $T['codes'][$ryhma] : '')
              . ($tuuli !== null ? ', ' . $T['tuuli'] . ' ' . wx_dir($suunta, $T['dirs']) . ' ' . (int) round((float) $tuuli) . ' m/s' : '');
        $o .= '<g class="kt-p kt-p--saa' . ($p['id'] === 'vitrupe' ? ' kt-p--vitrupe' : '') . '" data-p="' . $h($p['id']) . '" transform="translate(' . $p['x'] . ' ' . $p['y'] . ')" tabindex="0" role="button" aria-label="' . $h($aria) . '">'
            . '<g class="kt-p__sisus"><g class="kt-tuuli" data-arvo="tuuli" transform="rotate(' . (int) ($suunta ?? 0) . ')"' . ($suunta === null ? ' hidden' : '') . '><path d="M0 -27l-6.5-11h13z"/></g>'
            . '<circle class="kt-p__pallo" r="22" data-arvo="vari" style="fill:' . sk_vari((float) $t) . '"/></g></g>'
            . $teksti($p['id'], (float) $p['x'], (float) $p['y'],
                '<text class="kt-p__lampo" y="6" data-arvo="temp">' . $h(karte_aste($t)) . '</text>'
                . '<text class="kt-p__ikoni" x="19" y="-15" data-arvo="ikoni">' . ($koodi !== null ? $ikoni : '') . '</text>'
                . ($p['nimi_kohta'] === 'oikea'
                    ? '<text class="kt-p__nimi kt-p__nimi--oikea" x="30" y="5">' . $h($p['nimi']) . '</text>'
                    : '<text class="kt-p__nimi" y="40">' . $h($p['nimi']) . '</text>'));
    }
    $o .= '</g></svg>';
    return $o;
}
