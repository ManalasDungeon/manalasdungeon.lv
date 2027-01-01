<?php
require_once __DIR__ . '/includes/bootstrap.php';   // yhteiset apufunktiot, kieli, <head>-palat

/* Samhain-aloitussivu — joka vuosi 31.10. (Suomen aikaa).
   Näytetään kerran, ellei kävijä ole jo siirtynyt (?enter=1 tai vuorokauden eväste).
   Ohjaa normaalille etusivulle 30 s kuluttua. */
$__samhain = (new DateTime('now', new DateTimeZone('Europe/Helsinki')))->format('m-d') === '10-31';
if ($__samhain && !isset($_GET['enter']) && empty($_COOKIE['samhain_seen'])) {
    require __DIR__ . '/samhain.php';
    exit;
}

/* Latvijan itsenäisyyspäivä joka vuosi 18.11. (Riian aikaa): avausanimaatio kerran + juhlakoristeet
   etusivulle (vuosiluku ja gadadiena lasketaan latvija18.php:ssä). Esikatselu: ?lv18preview=1
   Somen esikatselurobotit ja hakukoneet saavat suoraan normaalin etusivun. */
$__lv18 = (new DateTime('now', new DateTimeZone('Europe/Riga')))->format('m-d') === '11-18';
$__isBot = (bool) preg_match('/bot|crawl|spider|slurp|facebookexternalhit|embedly|preview/i', $_SERVER['HTTP_USER_AGENT'] ?? '');
if ((($__lv18 && !$__isBot && !isset($_GET['enter']) && empty($_COOKIE['lv18_seen'])) || isset($_GET['lv18preview']))) {
    require __DIR__ . '/latvija18.php';
    exit;
}

$supported = ['lv', 'en', 'fi'];
$default   = 'lv';
$lang = $_GET['lang'] ?? $default;
if (!in_array($lang, $supported, true)) { $lang = $default; }

/* Ikä lasketaan automaattisesti syntymäajasta — päivittyy itsestään joka vuosi. */
$SYNTYMAAIKA = '1971-12-12';
$age = (new DateTime($SYNTYMAAIKA, new DateTimeZone('Europe/Helsinki')))
     ->diff(new DateTime('now', new DateTimeZone('Europe/Helsinki')))->y;

$base    = 'https://manalasdungeon.lv/';
$locales = ['lv' => 'lv_LV', 'en' => 'en_US', 'fi' => 'fi_FI'];
$autonym = ['lv' => 'Latviešu', 'en' => 'English', 'fi' => 'Suomi'];

$T = [
  'lv' => [
    'title' => 'Marko Nakari (Mana) — programmatūras izstrādātājs',
    'desc'  => 'Mana no Heinolas — programmatūras izstrādātājs un mediju instruktors. Projekti, portfolio un Vitrupes pludmale.',
    'loc'   => 'Heinola, Somija',
    'jobtitle' => 'Mediju instruktors',
    'org' => 'Heinolas bibliotēka',
    'bio'   => 'Esmu {ika} {gadus} vecs <strong>programmatūras izstrādātājs</strong> un mediju instruktors no Heinolas. Veidoju mājaslapas un lietotnes, un sirds mani atkal un atkal velk uz Latvijas Vidzemes piekrasti.',
    'l_pf' => 'Portfolio',                    'l_pf_sub' => 'Projekti un to tehniskais apraksts',
    'l_cv' => 'CV',                           'l_cv_sub' => 'Pieredze, prasmes un izglītība',
    'l_arch' => 'Vietnes arhitektūra',        'l_arch_sub' => 'Kā šī vietne ir veidota',
    'g_work' => 'Darbs',                      'g_personal' => 'Personīgi',
    'l_vitrupe' => 'Vitrupes Pludmale',        'l_vitrupe_sub' => 'Vidzemes krasta fotogalerija',
    'l_blog' => 'Ziņas',                        'l_blog_sub' => 'Jaunumi un pieraksti',
    'l_priv' => 'Privātums', 'l_guest' => 'Viesu grāmata',               'l_guest_sub' => 'Atstāj savu ierakstu',
    'l_vidzeme' => 'Piedzīvo Vidzemi',          'l_vidzeme_sub' => 'Cēsis, Salacgrīva un apkārtne',
    'detail_btn'    => 'Atvērt lapu',
    'l_yoga'  => 'Joga',  'l_yoga_title' => 'Joga — vēsture, filozofija, Core joga un vinyasa',
    'l_yoga_sub' => 'Vēsture, filozofija un Core joga',
    'kartite_close' => 'noklikšķini, lai aizvērtu',
    'intro_tap' => 'Pieskaries, lai atvērtu', 'intro_click' => 'Noklikšķini vai nospied jebkuru taustiņu',
    'l_trip' => 'Ceļojums pa Latviju',          'l_trip_sub' => 'Ceļojuma pieraksti un fotoattēli',
    'contact' => 'Kontaktinformācija',
    'lang_nav' => 'Valoda',
  ],
  'en' => [
    'title' => 'Marko Nakari (Mana) — software developer',
    'desc'  => 'Mana from Heinola — software developer and media instructor. Projects, portfolio and Vitrupe beach.',
    'loc'   => 'Heinola, Finland',
    'jobtitle' => 'Media instructor',
    'org' => 'Heinola library',
    'bio'   => "I'm {ika}, a <strong>software developer</strong> and media instructor from Heinola. I make websites and apps, and my heart keeps pulling me back to the Vidzeme coast of Latvia.",
    'l_pf' => 'Portfolio',                    'l_pf_sub' => 'Projects and how they are built',
    'l_cv' => 'CV',                           'l_cv_sub' => 'Experience, skills and education',
    'l_arch' => 'Site architecture',          'l_arch_sub' => 'How this site is built',
    'g_work' => 'Work',                       'g_personal' => 'Personal',
    'l_vitrupe' => 'Vitrupes Pludmale',         'l_vitrupe_sub' => 'Photo gallery of the Vidzeme coast',
    'l_blog' => 'News',                          'l_blog_sub' => 'Updates and travel notes',
    'l_priv' => 'Privacy', 'l_guest' => 'Guestbook',                    'l_guest_sub' => 'Leave a message',
    'l_vidzeme' => 'Experience Vidzeme',         'l_vidzeme_sub' => 'Cēsis, Salacgrīva & the coast',
    'detail_btn'    => 'Open the page',
    'l_yoga'  => 'Yoga',  'l_yoga_title' => 'Yoga — history, philosophy, Core yoga and Vinyasa',
    'l_yoga_sub' => 'History, philosophy and Core yoga',
    'kartite_close' => 'click to close',
    'intro_tap' => 'Tap to open', 'intro_click' => 'Click or press any key',
    'l_trip' => 'A journey through Latvia',     'l_trip_sub' => 'Travel notes and photos',
    'contact' => 'Contact',
    'lang_nav' => 'Language',
  ],
  'fi' => [
    'title' => 'Marko Nakari (Mana) — ohjelmistokehittäjä',
    'desc'  => 'Mana Heinolasta — ohjelmistokehittäjä ja mediaohjaaja. Projektit, portfolio ja Vitrupen ranta.',
    'loc'   => 'Heinola, Suomi',
    'jobtitle' => 'Mediaohjaaja',
    'org' => 'Heinolan kirjasto',
    'bio'   => 'Olen {ika}-vuotias <strong>ohjelmistokehittäjä</strong> ja mediaohjaaja Heinolasta. Teen verkkosivuja ja sovelluksia, ja sydämeni vetää yhä uudelleen Latvian Vidzemen rannikolle.',
    'l_pf' => 'Portfolio',                    'l_pf_sub' => 'Projektit ja niiden toteutus',
    'l_cv' => 'CV',                           'l_cv_sub' => 'Kokemus, osaaminen ja koulutus',
    'l_arch' => 'Sivuston arkkitehtuuri',     'l_arch_sub' => 'Miten tämä sivusto on rakennettu',
    'g_work' => 'Työ',                        'g_personal' => 'Henkilökohtaista',
    'l_vitrupe' => 'Vitrupes Pludmale',        'l_vitrupe_sub' => 'Vidzemen rannikon kuvagalleria',
    'l_blog' => 'Uutiset',                      'l_blog_sub' => 'Päivitykset ja matkamerkinnät',
    'l_priv' => 'Tietosuoja', 'l_guest' => 'Vieraskirja',                 'l_guest_sub' => 'Jätä terveiset',
    'l_vidzeme' => 'Koe Vidzeme',               'l_vidzeme_sub' => 'Cēsis, Salacgrīva ja muu Vidzeme',
    'detail_btn'    => 'Siirry sivulle',
    'l_yoga'  => 'Jooga', 'l_yoga_title' => 'Jooga — historia, filosofia, Core-jooga ja vinyasa',
    'l_yoga_sub' => 'Historia, filosofia ja Core-jooga',
    'kartite_close' => 'sulje klikkaamalla',
    'intro_tap' => 'Napauta avataksesi', 'intro_click' => 'Klikkaa tai paina mitä tahansa näppäintä',
    'l_trip' => 'Matka halki Latvian',          'l_trip_sub' => 'Matkamerkinnät ja kuvat',
    'contact' => 'Yhteystiedot',
    'lang_nav' => 'Kieli',
  ],
];
$L = $T[$lang];
// ikä esittelytekstiin; latviassa 1:een päättyvä luku (ei 11) → 'gadu', muuten 'gadus' (54 gadus, 61 gadu)
$L['bio'] = str_replace(['{ika}', '{gadus}'], [(string)$age, ($age % 10 === 1 && $age % 100 !== 11) ? 'gadu' : 'gadus'], $L['bio']);

function purl(string $lg): string { return page_url('', $lg); }
$portfolioUrl = page_url('portfolio', $lang);
$cvUrl        = page_url('cv', $lang);
$archUrl      = page_url('arhitektura', $lang);
$vitrupeUrl   = MV_URL . 'vitrupe/' . ($lang === 'lv' ? '' : $lang . '/');   // manāsvietās.lv; Vitrupella kieli polussa
$blogUrl      = page_url('blogi', $lang);
$vidzemeUrl   = page_url('vidzeme', $lang);
$jogaUrl      = page_url('joga', $lang);
$tripUrl      = page_url('celojums', $lang);
$guestUrl   = page_url('viesu_gramata', $lang);   // manāsvietās.lv
$mvUrl      = MV_URL . ($lang === 'lv' ? '' : '?lang=' . $lang);   // henkilökohtainen sivusto, Personīgi-otsikon linkki
$fbUrl      = 'palaute' . ($lang === 'lv' ? '' : '?lang=' . $lang);
/* Palautelomakkeen tekstit (sama tiedosto kuin palaute.php:ssä) */
$P = (require __DIR__ . '/palaute_tekstit.php')[$lang];
require_once __DIR__ . '/includes/palaute_kiitos.php';
$guestLink = fn(string $cls = '') => '<a' . ($cls ? ' class="' . $cls . '"' : '') . ' href="' . e($guestUrl) . '">' . e($P['guest_in']) . '</a>';

/* Uusimman julkaistun ziņan aikaleima — "uusi"-merkkiä varten. */
$latestTs = 0; $latestDate = '';
if (@is_file(__DIR__ . '/db_config.php')) {
    try {
        require_once __DIR__ . '/db_config.php';
        $latestTs = (int) db()->query(
            "SELECT COALESCE(UNIX_TIMESTAMP(MAX(izveidots)), 0)
             FROM zinas WHERE publicets = 1 AND kategorija = 'zina'"
        )->fetchColumn();
    } catch (Throwable $ex) {
        $latestTs = 0;
    }
}
if ($latestTs > 0) {
    $latestDate = date($lang === 'en' ? 'M j, Y' : 'd.m.Y', $latestTs);
}

/* Linkit ikoneineen (pienet inline-SVG:t) */
$icons = [
  'cv'   => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6"/><circle cx="10" cy="12" r="2"/><path d="M7 17c.6-1.5 1.7-2.2 3-2.2s2.4.7 3 2.2"/><path d="M15 12h2M15 15h2"/></svg>',
  'layers' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M12 2 2 7l10 5 10-5-10-5z"/><path d="m2 17 10 5 10-5"/><path d="m2 12 10 5 10-5"/></svg>',
  'case' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="2" y="7" width="20" height="14" rx="2"/><path d="M16 7V5a2 2 0 0 0-2-2h-4a2 2 0 0 0-2 2v2"/><path d="M2 13h20"/><path d="M12 12v2"/></svg>',
  'wave' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M2 6c.6.5 1.2 1 2.5 1C7 7 7 5 9.5 5c2.6 0 2.4 2 5 2 2.5 0 2.5-2 5-2 1.3 0 1.9.5 2.5 1"/><path d="M2 12c.6.5 1.2 1 2.5 1 2.5 0 2.5-2 5-2 2.6 0 2.4 2 5 2 2.5 0 2.5-2 5-2 1.3 0 1.9.5 2.5 1"/><path d="M2 18c.6.5 1.2 1 2.5 1 2.5 0 2.5-2 5-2 2.6 0 2.4 2 5 2 2.5 0 2.5-2 5-2 1.3 0 1.9.5 2.5 1"/></svg>',
  'news' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M4 22h16a2 2 0 0 0 2-2V4a2 2 0 0 0-2-2H8a2 2 0 0 0-2 2v16a2 2 0 0 1-2 2zm0 0a2 2 0 0 1-2-2v-9c0-1.1.9-2 2-2h2"/><path d="M18 14h-8M15 18h-5M10 6h8v4h-8V6z"/></svg>',
  'pen'  => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M12 20h9"/><path d="M16.5 3.5a2.12 2.12 0 0 1 3 3L7 19l-4 1 1-4Z"/></svg>',
  'lotus' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M12 20c-4.5 0-8-2.2-9-5.5 2.6-.4 5.6.4 7.4 2.4"/><path d="M12 20c4.5 0 8-2.2 9-5.5-2.6-.4-5.6.4-7.4 2.4"/><path d="M12 20c-2.2-2-3.2-4.6-3.2-7.4S10 7 12 4c2 3 3.2 5.8 3.2 8.6S14.2 18 12 20z"/></svg>',
  'route' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="6" cy="19" r="2.2"/><circle cx="18" cy="5" r="2.2"/><path d="M8.2 19H15a3.5 3.5 0 0 0 0-7H9a3.5 3.5 0 0 1 0-7h6.8"/></svg>',
  'map'  => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><polygon points="16.24 7.76 14.12 14.12 7.76 16.24 9.88 9.88 16.24 7.76"/></svg>',
];
/* Linkit kahdessa ryhmässä: ammatillinen osio ensin (rekrytoijat), henkilökohtainen sen alla.
   Ruudukko (bento): 'koko' iso = 2 × 2 (puhelimella koko leveys), leve = 2 saraketta, korkea = 2 riviä
   (vain tietokoneella; puhelimella tavallinen ruutu). 'tagit' = koriste (aria-hidden). 'kuvio' = piirretty taustakuvio (koodi / cv, manala.css). Järjestys on valittu niin, että ruudukko täyttyy
   aukottomasti sekä kolmella (tietokone) että kahdella sarakkeella (puhelin). 'kuva' = ruudun taustakuva. */
$linkGroups = [
 'work' => [
  ['url' => $portfolioUrl,                                    'label' => $L['l_pf'],      'sub' => $L['l_pf_sub'],      'icon' => $icons['case'], 'koko' => 'iso', 'kuvio' => 'koodi', 'tagit' => ['PHP', 'JavaScript', 'Python', 'Kotlin', 'C#']],
  ['url' => $cvUrl,                                           'label' => $L['l_cv'],      'sub' => $L['l_cv_sub'],      'icon' => $icons['cv'], 'kuvio' => 'cv'],
  ['url' => $archUrl,                                         'label' => $L['l_arch'],    'sub' => $L['l_arch_sub'],    'icon' => $icons['layers']],
 ],
 'personal' => [
  ['url' => $vitrupeUrl,                                      'label' => $L['l_vitrupe'], 'sub' => $L['l_vitrupe_sub'], 'icon' => $icons['wave'], 'koko' => 'korkea', 'kuva' => 'images/ruutu_vitrupe.webp'],
  ['url' => $blogUrl,                                         'label' => $L['l_blog'],    'sub' => $L['l_blog_sub'],    'icon' => $icons['news'], 'ts' => $latestTs, 'date' => $latestDate, 'koko' => 'leve'],
  ['url' => $tripUrl,                                         'label' => $L['l_trip'],    'sub' => $L['l_trip_sub'],    'icon' => $icons['route']],
  ['url' => $vidzemeUrl,                                      'label' => $L['l_vidzeme'], 'sub' => $L['l_vidzeme_sub'], 'icon' => $icons['map']],
  ['url' => $jogaUrl,                                         'label' => $L['l_yoga'],    'sub' => $L['l_yoga_sub'],    'icon' => $icons['lotus']],
  ['url' => $guestUrl,                                        'label' => $L['l_guest'],   'sub' => $L['l_guest_sub'],   'icon' => $icons['pen'], 'koko' => 'leve'],
 ],
];
/* Juhla- ja kausiteemat (lasketaan ennen <html>-tagia: juhlapäivinä aloitusnäkymä väistää juhlaelementin) */
/* 6.12. Suomen itsenäisyyspäivä (sinivalkoinen teema ja lippu), 12.12. syntymäpäivä (kalenterianimaatio,
   huomionauha, "Šodien nestrādā"), kausikortti (joulu) ja Flow-ulkoasu — etusija ja väistöt
   etusivun_teemat()-funktiossa (includes/bootstrap.php). Esikatselu: ?fi6preview, ?sd12preview, ?flowpreview. */
['fi6' => $fi6, 'sd' => $sd, 'kartite' => $kartite, 'flow' => $flow] = etusivun_teemat($SYNTYMAAIKA, null, array_keys(array_filter([
    'fi6' => isset($_GET['fi6preview']), 'sd12' => isset($_GET['sd12preview']), 'flow' => isset($_GET['flowpreview']),
])));
/* Aloitusnäkymä 26.12.2026 asti; ?intro = esikatselu ja testit */
$aloitus = aloitusnakyma_kaytossa(null, isset($_GET['intro']));
?>
<!DOCTYPE html>
<html lang="<?= $lang ?>"<?= ($fi6 || $sd) ? ' class="juhla"' : '' ?>>
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <?= head_analytics('    ') ?>
<?php if ($aloitus): ?>
    <!-- Aloitusnäkymä: linkkikortti piilossa, kunnes kävijä napauttaa tai painaa näppäintä (koti_intro.js).
         Kerran istunnossa: kun kortti on kerran avattu, saman istunnon latauksissa (kielen vaihto, paluu muilta
         sivuilta) se näkyy heti. Ilman JavaScriptiä, roboteille ja automaattiselaimissa sivu näkyy heti kokonaan;
         ?intro pakottaa aloitusnäkymän (testit ja esikatselu). -->
    <script nonce="<?= e(csp_nonce()) ?>">(function () { var h = document.documentElement, nahty = false;
      try { nahty = sessionStorage.getItem('md-intro') === '1'; } catch (e) { /* ei tallennustilaa */ }
      /* ?enter = kävijä tuli 31.10. tai 18.11. alkusivulta: ei toista porttia peräkkäin */
      if (/[?&]intro\b/.test(location.search) || (!nahty && !/[?&]enter\b/.test(location.search) && !navigator.webdriver && !/bot|crawl|spider|lighthouse|slurp/i.test(navigator.userAgent))) h.classList.add('intro');
    })();</script>
<?php endif; ?>
    <title><?= e($L['title']) ?></title>

    <meta name="description" content="<?= e($L['desc']) ?>">
    <meta name="author" content="Marko Nakari">
    <meta name="robots" content="index, follow">
    <?= teemavari($flow ? 'lippu' : 'viini') ?>
    <?= head_alternates('purl', $lang, '    ') ?>
    <!-- Open Graph -->
    <meta property="og:type" content="website">
    <meta property="og:site_name" content="Manalas Dungeon">
    <meta property="og:title" content="<?= e($L['title']) ?>">
    <meta property="og:description" content="<?= e($L['desc']) ?>">
    <meta property="og:url" content="<?= e(purl($lang)) ?>">
    <?= jakokuva_tagit(jakokuva_url('koti', $lang), $L['title']) ?>
    <meta property="og:locale" content="<?= e($locales[$lang]) ?>">
    <?php foreach ($supported as $lg): if ($lg !== $lang): ?>
    <meta property="og:locale:alternate" content="<?= e($locales[$lg]) ?>">
    <?php endif; endforeach; ?>

    <!-- Twitter / X -->
    <meta name="twitter:title" content="<?= e($L['title']) ?>">
    <meta name="twitter:description" content="<?= e($L['desc']) ?>">
    <meta name="twitter:image" content="<?= e(jakokuva_url('koti', $lang)) ?>">

    <?php $bg = hero_bg(); /* joulu–helmikuussa talvinen versio */ ?>
    <link rel="preload" as="image" href="<?= e(asset($bg['iso'])) ?>" media="(min-aspect-ratio: 3/4)">
    <link rel="preload" as="image" href="<?= e(asset($bg['m'])) ?>" media="(max-aspect-ratio: 3/4)">
    <?= head_fonts('playfair-display-latin-wght-normal.woff2', '    ') ?>    <link rel="stylesheet" href="<?= e(asset('manala.css')) ?>">
    <?php if ($kartite): ?>
    <link rel="stylesheet" href="<?= e(asset('kartite.css')) ?>">
    <?php endif; if ($fi6): ?>
    <link rel="stylesheet" href="<?= e(asset('itsenaisyys.css')) ?>">
    <?php endif; if ($flow): ?>
    <link rel="stylesheet" href="<?= e(asset('flow.css')) ?>">
    <?php endif; if ($sd): ?>
    <link rel="stylesheet" href="<?= e(asset('syntymapaiva.css')) ?>">
    <?php endif; ?>
    <link rel="stylesheet" href="<?= e(asset('palaute.css')) ?>">
    <script src="<?= e(asset('date_time.js')) ?>" defer></script>  <!-- ei estä piirtoa; main.js (defer) kutsuu sitä -->
<?php
// Henkilötiedot hakukoneille: yhteinen lähde includes/henkilo.php (sama CV-sivulla ja portfoliossa)
require_once __DIR__ . '/includes/henkilo.php';
require_once __DIR__ . '/includes/zimes.php';      // aloitusnäkymän latvju zīmes -puolikaari
require_once __DIR__ . '/includes/laatu.php';     // tilavalo: saatavuus (data/laatu.json)
require_once __DIR__ . '/includes/statuss.php';   // tilavalo: data/tila.json
$ld = ['@context' => 'https://schema.org', '@graph' => [sivusto_ld(),
    array_diff_key(henkilo_ld($lang), ['@context' => 1]) + ['image' => $base . 'images/self.jpg']]];   // includes/henkilo.php
?>
    <script type="application/ld+json">
    <?= json_encode($ld, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT) ?>

    </script>
<?php if ($__lv18): ?>
    <style>
      /* 18.11. juhlakoristeet: lipun raita ylhäällä ja kultainen merkki kortissa */
      .lv18-stripe{position:fixed;left:0;right:0;top:0;height:8px;z-index:60;pointer-events:none;
        background:linear-gradient(#9E3039 0 40%,#fff 40% 60%,#9E3039 60% 100%);box-shadow:0 2px 10px rgba(0,0,0,.35)}
      .lv18-badge{display:inline-flex;align-items:center;gap:.55rem;margin:0 0 14px;padding:6px 14px 6px 8px;border-radius:999px;
        font-size:.95rem;font-weight:600;color:#fff;letter-spacing:.01em;
        background:linear-gradient(110deg,rgba(158,48,57,.85),rgba(110,18,35,.85));border:1px solid rgba(228,199,122,.6);
        box-shadow:0 0 0 0 rgba(228,199,122,.5);animation:lv18glow 3s ease-in-out infinite}
      .lv18-flag{width:26px;height:16px;border-radius:3px;flex:none;
        background:linear-gradient(#9E3039 0 40%,#fff 40% 60%,#9E3039 60% 100%);box-shadow:0 0 0 1px rgba(255,255,255,.35)}
      .lv18-date{color:#F3D98A;font-weight:700}
      @keyframes lv18glow{50%{box-shadow:0 0 18px 2px rgba(228,199,122,.35)}}
      @media (prefers-reduced-motion:reduce){.lv18-badge{animation:none}}
    </style>
<?php endif; ?>
</head>
<body<?php $bodyLuokat = trim(($fi6 ? 'fi6 ' : '') . ($flow ? 'flow' : '')); echo $bodyLuokat !== '' ? ' class="' . $bodyLuokat . '"' : ''; ?> style="--hero-bg:url(<?= e(asset($bg['iso'])) ?>); --hero-bg-m:url(<?= e(asset($bg['m'])) ?>)">
<?= ohituslinkki($lang) ?>
<?php
    /* Hiukkasmaisema: Vitrupen sää ja vuorokaudenaika + teema (includes/hiukkaset.php, hiukkaset.js) */
    require_once __DIR__ . '/includes/hiukkaset.php';
    $hkTeema = ($kartite || $sd) ? 'juhla' : ($fi6 ? 'fi6' : ($flow ? 'flow' : ''));
    echo '    ' . hiukkaset_html(hiukkaset_asetus(hiukkaset_laiks(), time(), $hkTeema)) . "\n";
?>
<?php if ($__lv18): ?>    <div class="lv18-stripe" aria-hidden="true"></div>
<?php endif; ?>
    <!-- Kielivalitsin -->
    <?= kielivalitsin($lang, 'purl', 'tumma', 'kv--kiintea') ?>

    <!-- Joogasivu — nappi vasemmassa yläkulmassa (pari kielivalitsimelle) -->
    <nav class="paluu-nav" aria-label="<?= e($L['l_yoga']) ?>"><a class="yoga-btn" href="<?= e($jogaUrl) ?>" title="<?= e($L['l_yoga_title']) ?>">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 20c-4.5 0-8-2.2-9-5.5 2.6-.4 5.6.4 7.4 2.4"/><path d="M12 20c4.5 0 8-2.2 9-5.5-2.6-.4-5.6.4-7.4 2.4"/><path d="M12 20c-2.2-2-3.2-4.6-3.2-7.4S10 7 12 4c2 3 3.2 5.8 3.2 8.6S14.2 18 12 20z"/></svg>
        <span class="yoga-btn__label"><?= e($L['l_yoga']) ?></span>
    </a></nav>

    <main id="sisalto" tabindex="-1" class="wrap">
<?php if ($aloitus): ?>
        <!-- Aloitusnäkymän keskiosa (koriste: sama sisältö on linkkikortissa ruudunlukijoille ja hakukoneille) -->
        <div class="koti-intro" aria-hidden="true">
            <?= latvju_zimju_kaari() ?>
            <?= tunnus_svg('intro') ?>
<?php if ($__lv18): ?>            <p class="lv18-badge koti-intro__lv18"><span class="lv18-flag"></span><span class="lv18-date">18.11.</span> <?= e(['lv' => 'Daudz laimes dzimšanas dienā, Latvija!', 'en' => 'Happy Independence Day, Latvia!', 'fi' => 'Hyvää itsenäisyyspäivää, Latvia!'][$lang]) ?></p>
<?php endif; ?>            <p class="koti-intro__eyebrow"><span class="dot"></span><?= e($L['loc']) ?></p>
            <p class="koti-intro__nimi">Marko Nakari <span class="alias">(Mana)</span></p>
            <p class="koti-intro__vihje"><span class="koti-intro__kosketus"><?= e($L['intro_tap']) ?></span><span class="koti-intro__hiiri"><?= e($L['intro_click']) ?></span></p>
        </div>
<?php endif; ?>
        <?php if ($fi6):
            $n = $fi6['vuotta'];
            $fi6txt = [
                'lv' => ['Somijas Neatkarības diena', $n . ' ' . ($n % 10 === 1 && $n % 100 !== 11 ? 'gads' : 'gadi')],
                'en' => ['Finland’s Independence Day', $n . ' years'],
                'fi' => ['Hyvää itsenäisyyspäivää, Suomi', $n . ' vuotta'],
            ][$lang]; ?>
        <aside class="fi6-juhla" aria-label="<?= e($fi6txt[0]) ?>">
            <canvas class="fi6-juhla__lippu" id="fi6-lippu" aria-hidden="true"></canvas>
            <div class="fi6-juhla__teksti">
                <p class="fi6-juhla__pvm">6.12.1917&thinsp;–&thinsp;<?= (int) $fi6['vuosi'] ?></p>
                <p class="fi6-juhla__tervehdys"><?= e($fi6txt[0]) ?></p>
                <p class="fi6-juhla__vuodet"><span class="fi6-kynttila" aria-hidden="true"></span><?= e($fi6txt[1]) ?><span class="fi6-kynttila" aria-hidden="true"></span></p>
            </div>
        </aside>
        <?php endif; ?>
        <?php if ($sd):
            $vp = (int) (new DateTime($sd['vuosi'] . '-12-12'))->format('w');   // 0 = sunnuntai
            $sdtxt = [
                'lv' => ['12. decembris', ['svētdiena','pirmdiena','otrdiena','trešdiena','ceturtdiena','piektdiena','sestdiena'][$vp],
                         ($sd['ika'] % 10 === 1 && $sd['ika'] % 100 !== 11) ? 'gads' : 'gadi', 'Atkārtot animāciju', 'Šodien nestrādā'],
                'en' => ['12 December', ['Sunday','Monday','Tuesday','Wednesday','Thursday','Friday','Saturday'][$vp],
                         'years', 'Replay the animation', 'Out of order for the day'],
                'fi' => ['12. joulukuuta', ['sunnuntai','maanantai','tiistai','keskiviikko','torstai','perjantai','lauantai'][$vp],
                         'vuotta', 'Toista animaatio', 'Tänään epäkunnossa'],
            ][$lang];
            $ika = sprintf('%02d', $sd['ika'] % 100); ?>
        <aside class="sd55" id="sd55" data-ika="<?= e($ika) ?>">
            <button type="button" class="sd55__kalenteri">
                <span class="sd55__renkaat" aria-hidden="true"><i></i><i></i></span>
                <span class="sd55__kk"><?= e($sdtxt[0]) ?></span>
                <span class="sd55__piilo"><?= (int) $sd['ika'] ?></span>
                <span class="sd55__numerot" aria-hidden="true">
                    <?php for ($r = 0; $r < 2; $r++): ?><span class="sd55__ikkuna"><span class="sd55__rulla"><?php
                        for ($i = 0; $i < 70; $i++) { echo '<b>' . ($i % 10) . '</b>'; } ?></span></span><?php endfor; ?>
                </span>
                <span class="sd55__ala"><?= e($sdtxt[2]) ?> · <?= e($sdtxt[1]) ?></span>
                <span class="sd55__piilo"> — <?= e($sdtxt[3]) ?></span>
                <span class="sd55__teippi sd55__teippi--1" aria-hidden="true"></span>
                <span class="sd55__teippi sd55__teippi--2" aria-hidden="true"></span>
            </button>
            <div class="sd55__ripustin">
                <p class="sd55__kyltti" lang="lv"><span>Šodien</span> nestrādā<?php if ($lang !== 'lv'): ?><span class="sd55__piilo" lang="<?= e($lang) ?>"> (<?= e($sdtxt[4]) ?>)</span><?php endif; ?></p>
                <svg class="sd55__naarmut" viewBox="0 0 100 50" preserveAspectRatio="none" aria-hidden="true">
                    <path pathLength="1" d="M8 14 L31 9"/>
                    <path pathLength="1" class="tumma" d="M18 41 L46 33 L52 34"/>
                    <path pathLength="1" d="M58 7 L74 19"/>
                    <path pathLength="1" d="M63 44 L95 30"/>
                    <path pathLength="1" class="tumma" d="M40 22 L57 15"/>
                    <path pathLength="1" d="M79 9 L92 6"/>
                    <path pathLength="1" d="M5 33 L14 29"/>
                    <path pathLength="1" class="tumma" d="M70 38 L84 41"/>
                </svg>
                <i class="sd55__ruuvi" aria-hidden="true"></i>
            </div>
        </aside>
        <?php endif; ?>
        <section class="card">
            <?= tunnus_svg('kortti', 'Manalas Dungeon') ?>
            <?php if ($__lv18): /* juhlamerkki vain 18.11. */
                $__lv18txt = ['lv' => 'Daudz laimes dzimšanas dienā, Latvija!', 'en' => 'Happy Independence Day, Latvia!', 'fi' => 'Hyvää itsenäisyyspäivää, Latvia!'][$lang]; ?>
            <p class="lv18-badge"><span class="lv18-flag" aria-hidden="true"></span><span class="lv18-date">18.11.</span> <?= e($__lv18txt) ?></p>
            <?php endif; ?>
            <p class="eyebrow"><span class="dot"></span><?= e($L['loc']) ?></p>
            <h1 class="name">Marko Nakari <span class="alias">(Mana)</span></h1>
            <?php if ($flow): ?><span class="flow-viiva" aria-hidden="true"></span><?php endif; ?>
            <p class="bio"><?= $L['bio'] ?></p>
        </section>

        <nav class="links" aria-label="<?= e($L['g_work']) ?> / <?= e($L['g_personal']) ?>">
            <?php $ruutuN = 0; foreach ($linkGroups as $grp => $links): ?>
            <h2 class="links__group" id="ryhma-<?= $grp ?>"><?= e($L['g_' . $grp]) ?><?php if ($grp === 'personal'): ?>
                <a class="links__site" href="<?= e($mvUrl) ?>" lang="lv">manāsvietās.lv<svg viewBox="0 0 16 16" aria-hidden="true"><path d="M4.5 11.5l7-7M6 4.5h5.5V10"/></svg></a><?php endif; ?></h2>
            <?php foreach ($links as $lnk): $isNews = !empty($lnk['ts']); $koko = $lnk['koko'] ?? ''; ?>
            <a class="link<?= $koko !== '' ? ' link--' . $koko : '' ?><?= $isNews ? ' link--news' : '' ?><?= !empty($lnk['kuva']) ? ' link--kuva' : '' ?><?= !empty($lnk['kuvio']) ? ' link--' . $lnk['kuvio'] : '' ?>" href="<?= e($lnk['url']) ?>" style="--n:<?= $ruutuN++ ?><?= !empty($lnk['kuva']) ? '; --kuva:url(' . e(asset($lnk['kuva'])) . ')' : '' ?>"<?= $isNews ? ' data-zina-ts="' . (int)$lnk['ts'] . '"' : '' ?><?php if (!empty($lnk['detail'])): ?> data-detail="1" data-detail-text="<?= e($lnk['detail']) ?>"<?php endif; ?>>
                <span class="link__icon" aria-hidden="true"><?= $lnk['icon'] ?></span>
                <span class="link__arrow" aria-hidden="true"><svg viewBox="0 0 16 16"><path d="M4.5 11.5l7-7M6 4.5h5.5V10"/></svg></span>
                <span class="link__text">
                    <span class="link__label"><?= e($lnk['label']) ?></span>
                    <span class="link__sub"><?= e($lnk['sub']) ?></span>
                </span>
                <?php if (!empty($lnk['tagit'])): ?><span class="link__tagit" aria-hidden="true"><?php foreach ($lnk['tagit'] as $t): ?><span><?= e($t) ?></span><?php endforeach; ?></span><?php endif; ?>
                <?php if ($isNews): ?><span class="link__badge" hidden><?= e($lnk['date']) ?></span><?php endif; ?>
            </a>
            <?php endforeach; endforeach; ?>
        </nav>

        <!-- Palaute ja yhteystiedot omana pienenä korttina: tietokoneella pääkortin alla, puhelimella linkkien jälkeen -->
        <div class="card card--ala">
            <!-- Palaute: yksityinen kommentti sähköpostiin (vaihtoehto vieraskirjalle) -->
            <div class="feedback">
                <p class="feedback__text"><?= str_replace('{guest}', $guestLink(), e($P['line'])) ?></p>
                <a class="feedback__btn" href="<?= e($fbUrl) ?>" data-palaute aria-haspopup="dialog">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 11.5a8.4 8.4 0 0 1-9 8.4 9 9 0 0 1-3.9-.9L3 20.5l1.6-4.6A8.2 8.2 0 0 1 3 11.5 8.6 8.6 0 0 1 12 3a8.6 8.6 0 0 1 9 8.5z"/><path d="M8 10h8M8 14h5"/></svg>
                    <?= e($P['btn']) ?>
                </a>
            </div>

            <div class="contact">
                <span class="contact__label"><?= e($L['contact']) ?></span>
                <span class="contact__email">marko.nakari(at)inbox.lv</span>
            </div>
        </div>

        <aside class="detail" id="detail" aria-live="polite">
            <button class="detail__close" type="button" aria-label="×">&times;</button>
            <h2 class="detail__title"></h2>
            <p class="detail__text"></p>
            <a class="detail__btn" href="#"><span class="detail__btn-label"><?= e($L['detail_btn']) ?></span> <span aria-hidden="true">&rarr;</span></a>
        </aside>
    </main>

    <!-- Palaute-ponnahdusikkuna (avautuu Kommentoi-napista; ilman JS:ää nappi vie palaute.php-sivulle) -->
    <?php if ($flow && !$sd && !$fi6):
        $elpa = ['lv' => ['ieelpa', 'izelpa'], 'en' => ['inhale', 'exhale'], 'fi' => ['sisään', 'ulos']][$lang]; ?>
    <!-- Flow: hengitysohjain vapaassa tilassa (koriste, sama rytmi kuin koko sivulla) -->
    <div class="flow-elpa" aria-hidden="true">
        <span class="flow-elpa__rengas"></span><span class="flow-elpa__rengas"></span><span class="flow-elpa__rengas"></span>
        <span class="flow-elpa__ydin"></span>
        <svg class="flow-elpa__lootus" viewBox="-50 -50 100 100">
            <path class="l-vesi" d="M-34,25 Q-17,21 0,25 T34,25"/>
            <g class="l-ulko l-v"><path d="M0,18 C-22,19 -39,8 -43,-7 C-27,-9 -10,1 0,18 Z"/></g>
            <g class="l-ulko l-o"><path d="M0,18 C22,19 39,8 43,-7 C27,-9 10,1 0,18 Z"/></g>
            <g class="l-sisa l-v"><path d="M0,18 C-16,10 -26,-7 -24,-23 C-12,-15 -3,-2 0,18 Z"/></g>
            <g class="l-sisa l-o"><path d="M0,18 C16,10 26,-7 24,-23 C12,-15 3,-2 0,18 Z"/></g>
            <g class="l-keski"><path d="M0,18 C-11,5 -11,-14 0,-31 C11,-14 11,5 0,18 Z"/><path class="l-suoni" d="M0,14 L0,-22"/></g>
        </svg>
        <span class="flow-elpa__sana flow-elpa__sana--sisaan"><?= e($elpa[0]) ?></span>
        <span class="flow-elpa__sana flow-elpa__sana--ulos"><?= e($elpa[1]) ?></span>
    </div>
    <?php endif; ?>

    <dialog class="fb-dialog" id="palaute" aria-labelledby="fb-title" data-token-url="palaute?token=1"
            data-e-name="<?= e($P['e_name']) ?>" data-e-email="<?= e($P['e_email']) ?>" data-e-msg="<?= e($P['e_msg']) ?>" data-e-net="<?= e($P['e_send']) ?>">
        <div class="fb-box">
            <button class="fb-x" type="button" data-fb-close aria-label="<?= e($P['close']) ?>">&times;</button>
            <div class="fb-view" data-fb-form-view>
                <h2 class="fb-title" id="fb-title"><?= e($P['title']) ?></h2>
                <p class="fb-lead"><?= e($P['lead']) ?></p>
                <p class="fb-err fb-err--top" data-fb-err="_" role="alert" hidden></p>
                <form class="fb-form" method="post" action="palaute" novalidate>
                    <input type="hidden" name="csrf" value="">
                    <input type="hidden" name="lang" value="<?= e($lang) ?>">
                    <div class="fb-hp" aria-hidden="true"><label>Website <input type="text" name="website" tabindex="-1" autocomplete="off"></label></div>
                    <label class="fb-field">
                        <span class="fb-label"><?= e($P['name']) ?> <span class="fb-req" aria-hidden="true">*</span></span>
                        <input type="text" name="name" required maxlength="60" autocomplete="name">
                        <span class="fb-err" data-fb-err="name" hidden></span>
                    </label>
                    <label class="fb-field">
                        <span class="fb-label"><?= e($P['email']) ?> <span class="fb-hint">(<?= e($P['email_h']) ?>)</span></span>
                        <input type="email" name="email" maxlength="120" autocomplete="email" inputmode="email">
                        <span class="fb-err" data-fb-err="email" hidden></span>
                    </label>
                    <label class="fb-field">
                        <span class="fb-label"><?= e($P['msg']) ?> <span class="fb-req" aria-hidden="true">*</span> <span class="fb-count" data-fb-count>0 / 1500</span></span>
                        <textarea name="msg" rows="5" required minlength="3" maxlength="1500"></textarea>
                        <span class="fb-err" data-fb-err="msg" hidden></span>
                    </label>
                    <div class="fb-actions">
                        <button class="fb-cancel" type="button" data-fb-close><?= e($P['cancel']) ?></button>
                        <button class="fb-send" type="submit" data-sending="<?= e($P['sending']) ?>"><?= e($P['send']) ?></button>
                    </div>
                </form>
                <p class="fb-pub"><?= str_replace('{guest}', $guestLink(), e($P['pub'])) ?></p>
            </div>
            <div class="fb-view fb-thanks" data-fb-thanks-view hidden>
                <?= palaute_kiitos($P, 'h2', '', true, '<button class="fb-send" type="button" data-fb-close>' . e($P['close']) . '</button>') ?>
            </div>
        </div>
    </dialog>

    <!-- Alareuna -->
    <footer class="pagefoot">
        <span id="date_time_container"><span id="date_time"></span></span>
        <span class="pagefoot__links">
            <?php $valo = statuss_valo();
                  $valoT = ['lv' => ['Statuss', ['ok' => 'viss darbojas', 'warn' => 'nepieciešama uzmanība', 'crit' => 'vietne nedarbojas', 'none' => 'servera stāvoklis']],
                            'en' => ['Status', ['ok' => 'all systems running', 'warn' => 'needs attention', 'crit' => 'site is down', 'none' => 'server status']],
                            'fi' => ['Tila', ['ok' => 'kaikki toimii', 'warn' => 'vaatii huomiota', 'crit' => 'sivusto alhaalla', 'none' => 'palvelimen tila']]][$lang]; ?>
            <a href="<?= e(page_url('statuss', $lang)) ?>" class="pagefoot__link pagefoot__status pagefoot__status--<?= e($valo) ?>" title="<?= e($valoT[0] . ': ' . $valoT[1][$valo]) ?>"><span class="pagefoot__valo" aria-hidden="true"></span><?= e($valoT[0]) ?><span class="sr-only"> — <?= e($valoT[1][$valo]) ?></span></a>
            <a href="<?= e(page_url('privatums', $lang)) ?>" class="pagefoot__link"><?= e($L['l_priv']) ?></a>
            <a href="https://portal.nano.lv/aff.php?aff=291" target="_blank" rel="noopener" id="hosting_link">nano.lv</a>
        </span>
    </footer>

    <?php if ($kartite): /* leijuva kausikortti; piilossa kunnes JS tarkistaa, onko kävijä jo sulkenut sen */ ?>
    <div class="nauha" id="nauha" hidden aria-hidden="true" style="--nauha:url(<?= e(asset($kartite['nauha'])) ?>)"></div>
    <button type="button" class="kartite" id="kartite" data-id="<?= e($kartite['id']) ?>" hidden
            aria-label="<?= e($kartite['alt'][$lang] . ' — ' . $L['kartite_close']) ?>">
        <span class="kartite__kehys">
            <img src="<?= e(asset($kartite['kuva'])) ?>"
                 srcset="<?= e(asset($kartite['kuva_pieni'])) ?> 480w, <?= e(asset($kartite['kuva'])) ?> 720w"
                 sizes="(max-width: 760px) 60vw, 440px" width="720" height="1080" alt="" decoding="async">
            <span class="kartite__teksti" lang="lv" aria-hidden="true"><?php foreach ($kartite['teksti'] as $rivi): ?><span class="kartite__rivi"><?= e($rivi) ?></span><?php endforeach; ?></span>
            <span class="kartite__x" aria-hidden="true">×</span>
        </span>
    </button>
    <script src="<?= e(asset('kartite.js')) ?>" defer></script>
    <?php endif; ?>
    <?php if ($sd): ?>
    <script src="<?= e(asset('syntymapaiva.js')) ?>" defer></script>
    <?php endif; ?>
    <?php if ($fi6): ?>
    <script src="<?= e(asset('itsenaisyys.js')) ?>" defer></script>
    <?php endif; ?>
    <script src="<?= e(asset('hiukkaset.js')) ?>" defer></script>
    <script src="<?= e(asset('etusivu.js')) ?>" defer></script>
<?php if ($aloitus): ?>
    <script src="<?= e(asset('koti_intro.js')) ?>" defer></script>
<?php endif; ?>
    <script src="<?= e(asset('palaute.js')) ?>" defer></script>
    <script src="<?= e(asset('main.js')) ?>" defer></script>        <!-- defer: ajetaan date_time.js:n jälkeen -->

    <!-- © 2026 by marko.nakari(at)inbox.lv -->
</body>
</html>
