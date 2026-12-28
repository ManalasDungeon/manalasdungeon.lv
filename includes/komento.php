<?php
/**
 * includes/komento.php — Dungeon Command Center (Ctrl+K): hakemisto, jonka komento.js hakee
 * osoitteesta /komennot.php?lang=… kun komentokeskus avataan ensimmäisen kerran.
 *
 * Hakemistossa on sivut, toiminnot ja case-tarinat kolmella kielellä. Jokaisella kohteella on
 * avainsanat kaikilla kolmella kielellä, joten haku "weather", "laiks" tai "sää" löytää saman
 * toiminnon kielestä riippumatta. Elävä tieto (sää, sivuston tila, uusimmat uutiset) ei ole
 * hakemistossa: komento.js hakee sen julkisesta API:sta (/api/v1/…) vasta, kun toiminto valitaan.
 */
require_once __DIR__ . '/tapaukset.php';
require_once __DIR__ . '/laiks_apu.php';

/** @return array<string, string> käyttöliittymän tekstit */
function komento_ui(string $lang): array
{
    $T = [
        'lv' => [
            'nimi' => 'Dungeon komandu centrs', 'haku' => 'Meklē lapas un darbības…', 'nappi' => 'Atvērt komandu centru',
            'viimeiset' => 'Nesen izmantotie', 'toiminnot' => 'Darbības', 'sivut' => 'Lapas', 'tapaukset' => 'Case stāsti', 'tulokset' => 'Rezultāti',
            'ei' => 'Nekas netika atrasts', 'ohje' => '↑↓ izvēlēties · Enter atvērt · Esc aizvērt', 'takaisin' => '← Atpakaļ',
            'lataa' => 'Ielādē…', 'virhe' => 'Datus neizdevās ielādēt', 'kopioitu' => 'Saite nokopēta', 'auseklis' => 'Auseklis, rīta zvaigzne, sargā ceļu',
            't_sivu' => 'Lapa', 't_toiminto' => 'Darbība', 't_tapaus' => 'Case stāsts', 't_uutinen' => 'Ziņa', 't_tama' => 'Šeit', 'tama' => 'Šajā lapā', 'osio' => 'Pāriet uz sadaļu',
            'tila_ok' => 'Viss darbojas', 'tila_warn' => 'Daļēji', 'tila_fail' => 'Traucējumi', 'vastaus' => 'atbilde',
            'testit' => 'Testi', 'kaynnissa' => 'darbspējas laiks', 'tuuli' => 'vējš', 'lisaa' => 'Atvērt',
        ],
        'en' => [
            'nimi' => 'Dungeon Command Center', 'haku' => 'Search pages and actions…', 'nappi' => 'Open the command center',
            'viimeiset' => 'Recently used', 'toiminnot' => 'Actions', 'sivut' => 'Pages', 'tapaukset' => 'Case studies', 'tulokset' => 'Results',
            'ei' => 'Nothing found', 'ohje' => '↑↓ select · Enter open · Esc close', 'takaisin' => '← Back',
            'lataa' => 'Loading…', 'virhe' => 'Could not load the data', 'kopioitu' => 'Link copied', 'auseklis' => 'Auseklis, the morning star, guards the way',
            't_sivu' => 'Page', 't_toiminto' => 'Action', 't_tapaus' => 'Case study', 't_uutinen' => 'News', 't_tama' => 'Here', 'tama' => 'On this page', 'osio' => 'Jump to section',
            'tila_ok' => 'All systems normal', 'tila_warn' => 'Partly degraded', 'tila_fail' => 'Disruption', 'vastaus' => 'response',
            'testit' => 'Tests', 'kaynnissa' => 'uptime', 'tuuli' => 'wind', 'lisaa' => 'Open',
        ],
        'fi' => [
            'nimi' => 'Dungeon-komentokeskus', 'haku' => 'Hae sivuja ja toimintoja…', 'nappi' => 'Avaa komentokeskus',
            'viimeiset' => 'Viimeksi käytetyt', 'toiminnot' => 'Toiminnot', 'sivut' => 'Sivut', 'tapaukset' => 'Case-tarinat', 'tulokset' => 'Tulokset',
            'ei' => 'Mitään ei löytynyt', 'ohje' => '↑↓ valitse · Enter avaa · Esc sulje', 'takaisin' => '← Takaisin',
            'lataa' => 'Ladataan…', 'virhe' => 'Tietoja ei saatu ladattua', 'kopioitu' => 'Linkki kopioitu', 'auseklis' => 'Auseklis, aamutähti, vartioi tietä',
            't_sivu' => 'Sivu', 't_toiminto' => 'Toiminto', 't_tapaus' => 'Case-tarina', 't_uutinen' => 'Uutinen', 't_tama' => 'Täällä', 'tama' => 'Tällä sivulla', 'osio' => 'Siirry kohtaan',
            'tila_ok' => 'Kaikki toimii', 'tila_warn' => 'Osittain', 'tila_fail' => 'Häiriö', 'vastaus' => 'vastaus',
            'testit' => 'Testit', 'kaynnissa' => 'käytettävyys', 'tuuli' => 'tuuli', 'lisaa' => 'Avaa',
        ],
    ];
    return $T[$lang] ?? $T['lv'];
}

/**
 * Sivut: [avain, otsikot lv/en/fi, kuvaukset lv/en/fi, avainsanat (kaikki kielet), ikoni].
 * Avain on siisti osoite (page_url) tai '' (etusivu); Vitrupe on oma sivustonsa.
 * @return list<array{0: string, 1: array{0: string, 1: string, 2: string}, 2: array{0: string, 1: string, 2: string}, 3: string, 4: string}>
 */
function komento_sivut(): array
{
    return [
        ['', ['Sākums', 'Home', 'Etusivu'], ['Marko Nakari (Mana)', 'Marko Nakari (Mana)', 'Marko Nakari (Mana)'], 'home start sakums etusivu koti index', 'koti'],
        ['portfolio', ['Portfolio', 'Portfolio', 'Portfolio'], ['Projekti un to tehniskais apraksts', 'Projects and how they are built', 'Projektit ja niiden tekninen kuvaus'], 'projekti projects projektit darbi work työt', 'salkku'],
        ['cv', ['CV', 'CV', 'CV'], ['Pieredze, prasmes un izglītība', 'Experience, skills and education', 'Kokemus, osaaminen ja koulutus'], 'cv resume ansioluettelo dzivesgajums experience pieredze kokemus skills prasmes osaaminen job darbs tyo', 'cv'],
        ['arhitektura', ['Vietnes arhitektūra', 'Site architecture', 'Sivuston arkkitehtuuri'], ['Kā šī vietne ir veidota', 'How this site is built', 'Miten sivusto on rakennettu'], 'arhitektura architecture arkkitehtuuri tech tekniikka stack kasvu growth tietovirta data flow', 'kerrokset'],
        ['statuss', ['Statuss', 'Status', 'Tila'], ['Vietnes stāvoklis tiešsaistē', 'Live status of the site', 'Sivuston tila reaaliajassa'], 'status statuss tila uptime monitor valvonta vitals drosiba security tietoturva', 'tila'],
        ['api', ['API dokumentācija', 'API documentation', 'API-dokumentaatio'], ['Publiskais JSON API', 'Public JSON API', 'Julkinen JSON-API'], 'api json openapi rest endpoint rajapinta saskarne developer', 'koodi'],
        ['hronika', ['Hronika', 'Chronicle', 'Kronikka'], ['Vietnes vēsture un pagrieziena punkti', 'The site’s history and milestones', 'Sivuston historia ja virstanpylväät'], 'hronika chronicle kronikka history vesture historia milestones virstanpylvaat timeline aikajana', 'kirja'],
        ['blogi', ['Ziņas', 'News', 'Uutiset'], ['Jaunumi un atjauninājumi', 'News and updates', 'Uutiset ja päivitykset'], 'zinas news uutiset blogi blog jaunumi updates paivitykset', 'uutiset'],
        ['celojums', ['Ceļojumi', 'Travels', 'Matkat'], ['Ceļojumu dienasgrāmata', 'Travel diary', 'Matkapäiväkirja'], 'celojums travel matkat matka trip journey latvija latvia suns dogs koirat', 'matka'],
        ['vidzeme', ['Piedzīvo Vidzemi', 'Experience Vidzeme', 'Koe Vidzeme'], ['Cēsis, Salacgrīva un apkārtne', 'Cēsis, Salacgrīva & the coast', 'Cēsis, Salacgrīva ja muu Vidzeme'], 'vidzeme cesis salacgriva valmiera sigulda limbazi turaida gauja apskates sights nahtavyydet', 'kartta'],
        ['karte', ['Dzīvā karte', 'Living map', 'Elävä kartta'], ['Vidzemes laikapstākļi, jūra un upes', 'Weather, sea and rivers of Vidzeme', 'Vidzemen sää, meri ja joet'], 'karte map kartta laiks weather saa jura sea meri upes rivers joet aikaliukuri time slider', 'pin'],
        ['joga', ['Joga', 'Yoga', 'Jooga'], ['Elpošana un kustība', 'Breathing and movement', 'Hengitys ja liike'], 'joga yoga jooga elpot breathe hengitys lotus lootus', 'lootus'],
        ['pranajama', ['Prānājāma', 'Pranayama', 'Pranayama'], ['Elpošanas vingrinājumi ar lotosu', 'Breathing exercises with a lotus guide', 'Hengitysharjoitukset lootusohjaimella'], 'pranajama pranayama elpa elposana breathing hengitys ujjayi bhramari dirga sama vritti chandra bhedana lotus lootus', 'lootus'],
        ['linkit', ['Saites', 'Links', 'Linkit'], ['Visas saites vienuviet', 'All links in one place', 'Kaikki linkit yhdessä paikassa'], 'saites links linkit linkedin github kontakti contact yhteys', 'linkki'],
        ['viesu_gramata', ['Viesu grāmata', 'Guestbook', 'Vieraskirja'], ['Atstāj ziņu', 'Leave a message', 'Jätä viesti'], 'viesu gramata guestbook vieraskirja message zinojums viesti', 'kirja'],
        ['palaute', ['Atsauksmes', 'Feedback', 'Palaute'], ['Raksti man', 'Write to me', 'Kirjoita minulle'], 'palaute feedback atsauksmes kontakts contact yhteydenotto', 'viesti'],
        ['privatums', ['Privātums', 'Privacy', 'Tietosuoja'], ['Kā tiek apstrādāti dati', 'How data is handled', 'Miten tietoja käsitellään'], 'privatums privacy tietosuoja gdpr sikdatnes cookies evasteet', 'lukko'],
        ['vitrupe', ['Vitrupes Pludmale', 'Vitrupe beach', 'Vitrupen ranta'], ['Vidzemes krasta fotogalerija un laiks', 'Photos and weather of the Vidzeme coast', 'Vidzemen rannikon kuvat ja sää'], 'vitrupe pludmale beach ranta jura sea meri fotogalerija photos kuvat laiks weather saa ziemelblazma aurora revontulet', 'aalto'],
    ];
}

/**
 * Koko hakemisto yhdellä kielellä: ui-tekstit ja kohteet.
 * @return array<string, mixed>
 */
function komento_hakemisto(string $lang): array
{
    $i = ['lv' => 0, 'en' => 1, 'fi' => 2][$lang] ?? 0;
    $vitrupe = MV_URL . 'vitrupe/' . ($lang === 'lv' ? '' : $lang . '/');   // manāsvietās.lv
    $kohteet = [];

    // Toiminnot: ensin, koska tyhjä haku näyttää ne ylimpänä
    $toiminnot = [
        ['saa', ['Laikapstākļi tagad', 'Weather now', 'Sää nyt'], ['Vitrupe un Vidzemes pilsētas', 'Vitrupe and the Vidzeme towns', 'Vitrupe ja Vidzemen kaupungit'],
            'laiks laikapstakli weather saa temperatura temperature lampotila tuuli wind vejs sniegs snow lumi lietus rain sade vitrupe salacgriva limbazi cesis valmiera', 'saa', ''],
        ['tila', ['Vietnes un API statuss', 'Site and API status', 'Sivuston ja API:n tila'], ['Atbilde, testi, darbspējas laiks', 'Response time, tests, uptime', 'Vasteaika, testit, käytettävyys'],
            'statuss status tila api health testi tests testit uptime darbojas works toimiiko down', 'tila', ''],
        ['uutiset', ['Jaunākās ziņas', 'Latest news', 'Uusimmat uutiset'], ['Pēdējie ieraksti', 'The most recent posts', 'Viimeisimmät julkaisut'],
            'zinas news uutiset jaunakas latest uusimmat julkaisut posts ieraksti blog', 'uutiset', ''],
        ['kieli-lv', ['Latviešu valoda', 'Switch to Latvian', 'Vaihda latviaksi'], ['Pārslēgt valodu: LV', 'Language: LV', 'Kieli: LV'], 'valoda language kieli latviesu latvian latviaksi lv', 'kieli', 'lv'],
        ['kieli-en', ['Angļu valoda', 'Switch to English', 'Vaihda englanniksi'], ['Pārslēgt valodu: EN', 'Language: EN', 'Kieli: EN'], 'valoda language kieli anglu english englanniksi en', 'kieli', 'en'],
        ['kieli-fi', ['Somu valoda', 'Switch to Finnish', 'Vaihda suomeksi'], ['Pārslēgt valodu: FI', 'Language: FI', 'Kieli: FI'], 'valoda language kieli somu finnish suomeksi suomi fi', 'kieli', 'fi'],
        ['revontulet', ['Ziemeļblāzmas priekšskatījums', 'Northern lights preview', 'Revontulet esikatseluna'], ['Vitrupes debesis naktī', 'The Vitrupe sky at night', 'Vitrupen yötaivas'],
            'ziemelblazma aurora northern lights revontulet debesis sky taivas kp kp9', 'linkki', $vitrupe . '?revontulet#laiks'],
        ['hiukkaset', ['Mainīt daļiņu stilu', 'Change the particle style', 'Vaihda hiukkastyyliä'], ['Sākumlapas fons', 'The front-page background', 'Etusivun tausta'],
            'dalinas particles hiukkaset fons background tausta tulikarpaset fireflies sniegs snow lumi zvaigznes stars tahdet', 'hiukkaset', ''],
        ['kopioi', ['Kopēt lapas saiti', 'Copy the page link', 'Kopioi sivun linkki'], ['Uz starpliktuvi', 'To the clipboard', 'Leikepöydälle'], 'kopet copy kopioi saite link linkki url share dalities jaa', 'kopioi', ''],
        ['github', ['Avota kods GitHub', 'Source code on GitHub', 'Lähdekoodi GitHubissa'], ['ManalasDungeon/manalasdungeon.lv', 'ManalasDungeon/manalasdungeon.lv', 'ManalasDungeon/manalasdungeon.lv'],
            'github kods code koodi repo source avots lahdekoodi', 'linkki', 'https://github.com/ManalasDungeon/manalasdungeon.lv'],
        ['rss', ['RSS plūsma', 'RSS feed', 'RSS-syöte'], ['Ziņas RSS lasītājā', 'News in your feed reader', 'Uutiset syötteenlukijaan'], 'rss feed syote plusma atom subscribe tilaa', 'linkki', page_url('rss', $lang)],
        // Piilotettu yllätys listan lopussa (ei tyhjän haun kuuden ensimmäisen joukossa): tunnus pyörähtää ja hehkuu
        ['auseklis', ['Auseklis', 'Auseklis', 'Auseklis'], ['Rīta zvaigzne', 'The morning star', 'Aamutähti'],
            'auseklis rita zvaigzne morning star aamutahti tahti tunnus logo emblem simbols symboli', 'auseklis', ''],
    ];
    foreach ($toiminnot as [$id, $ots, $kuv, $sanat, $tyyppi, $arvo]) {
        $kohteet[] = ['id' => $id, 'laji' => 'toiminto', 'otsikko' => $ots[$i], 'kuvaus' => $kuv[$i], 'sanat' => $sanat . ' ' . implode(' ', $ots),
                      'toiminto' => $tyyppi, 'arvo' => $arvo];
    }

    foreach (komento_sivut() as [$avain, $ots, $kuv, $sanat, $ikoni]) {
        $url = $avain === 'vitrupe' ? $vitrupe : ($avain === '' ? SITE_URL . ($lang === SITE_DEFAULT_LANG ? '' : '?lang=' . $lang) : page_url($avain, $lang));
        $kohteet[] = ['id' => 'sivu-' . ($avain === '' ? 'koti' : $avain), 'laji' => 'sivu', 'otsikko' => $ots[$i], 'kuvaus' => $kuv[$i],
                      'sanat' => $sanat . ' ' . implode(' ', $ots), 'url' => $url, 'ikoni' => $ikoni];
    }

    foreach (tapaus_slugit() as $slug) {
        $t = tapaus($slug, $lang);
        if ($t === null) { continue; }
        $kohteet[] = ['id' => 'tapaus-' . $slug, 'laji' => 'tapaus', 'otsikko' => (string) $t['title'], 'kuvaus' => implode(' · ', array_slice((array) $t['tags'], 0, 4)),
                      'sanat' => 'case tapaus stasts story ' . $slug . ' ' . implode(' ', (array) $t['tags']), 'url' => tapaus_url($slug, $lang)];
    }
    $hiukkaset = [
        'lv' => ['lumi' => 'Sniegs', 'sade' => 'Lietus', 'sumu' => 'Migla', 'tahdet' => 'Zvaigžņu putekļi', 'revontulet' => 'Ziemeļblāzma',
                 'tulikarpaset' => 'Jāņtārpiņi', 'kide' => 'Ledus kristāli', 'valo' => 'Gaismas daļiņas'],
        'en' => ['lumi' => 'Snow', 'sade' => 'Rain', 'sumu' => 'Fog', 'tahdet' => 'Stardust', 'revontulet' => 'Northern lights',
                 'tulikarpaset' => 'Fireflies', 'kide' => 'Ice crystals', 'valo' => 'Motes of light'],
        'fi' => ['lumi' => 'Lumi', 'sade' => 'Sade', 'sumu' => 'Sumu', 'tahdet' => 'Tähtipöly', 'revontulet' => 'Revontulet',
                 'tulikarpaset' => 'Tulikärpäset', 'kide' => 'Jääkiteet', 'valo' => 'Valohiukkaset'],
    ][$lang] ?? [];
    return ['lang' => $lang, 'ui' => komento_ui($lang), 'kohteet' => $kohteet, 'hiukkaset' => $hiukkaset,
            'saakoodit' => wx_common_texts($lang)['codes'], 'suunnat' => wx_common_texts($lang)['dirs'],
            'linkit' => ['vitrupe' => $vitrupe . '#laiks', 'vidzeme' => page_url('vidzeme', $lang) . '#vz-weather-title',
                         'karte' => page_url('karte', $lang), 'statuss' => page_url('statuss', $lang), 'api' => page_url('api', $lang),
                         'koti' => SITE_URL . ($lang === SITE_DEFAULT_LANG ? '' : '?lang=' . $lang)]];
}
