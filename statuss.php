<?php
require_once __DIR__ . '/includes/bootstrap.php';   // yhteiset apufunktiot, kieli, <head>-palat
require_once __DIR__ . '/includes/laatu.php';        // saatavuus, testit, Lighthouse
require_once __DIR__ . '/includes/statuss.php';      // tila.json, katselut, palkit ja kaaviot
require_once __DIR__ . '/includes/vitals.php';       // Web Vitals oikeilta kävijöiltä
/**
 * Tilapaneeli (/statuss) — palvelimen ja sivuston tila Glancesin hengessä.
 * Kaksitasoinen: kaikille julkinen yleiskuva; passkeyllä kirjautunut näkee lisäksi
 * cPanelin resurssit, virhelokit, varmuuskopiot ja liikenteen yksityiskohdat.
 * ?osa=1 palauttaa vain päivittyvän osan (statuss.js hakee sen minuutin välein).
 */

$lang  = site_lang();
$admin = statuss_admin();
if ($admin) { header('Cache-Control: no-store, private'); }

function st_url(string $lang): string { return page_url('statuss', $lang); }

$T = [
  'lv' => [
    'title' => 'Statuss: serveris un vietne reāllaikā — Manalas Dungeon',
    'desc'  => 'Manalas Dungeon servera un vietnes stāvoklis: slodze, atmiņa, atbildes laiks, datplūsma un fona uzdevumi. Atjaunojas ik pēc 5 minūtēm.',
    'h1' => 'Statuss', 'lead' => 'Servera un vietnes stāvoklis reāllaikā. Python ik pēc 5 minūtēm savāc mērījumus, PHP tos parāda, un lapa pati atjaunojas ik minūti.',
    'live' => 'Tiešraide', 'updated' => 'atjaunots', 'nodata' => 'Dati vēl nav savākti — pirmie mērījumi parādīsies pēc dažām minūtēm.',
    'up' => 'Darbojas', 'down' => 'Nedarbojas', 'srv_up' => 'Servera darbības laiks', 'uptime30' => 'Pieejamība 30 d.',
    'mem' => 'Atmiņa', 'disk' => 'Disks', 'resp' => 'Atbilde',
    'cores' => 'kodoli', 'procs' => 'procesi', 'min' => 'min',
    's_load' => 'Servera slodze', 'shared' => 'Koplietots serveris: visu kontu kopējā slodze.', 'cpu' => 'CPU', 'acct' => 'konts', 's_traffic' => 'Datplūsma 24 h', 's_quality' => 'Kvalitāte', 's_views' => 'Lapu skatījumi',
    's_jobs' => 'Fona uzdevumi', 's_charts' => 'Pēdējās 24 stundas', 's_alerts' => 'Brīdinājumi',
    'requests' => 'pieprasījumi', 'pages_h' => 'lapas cilvēkiem', 'pages_b' => 'lapas robotiem', 'sent' => 'nosūtīts',
    'status' => 'HTTP statuss', 'tests' => 'testi izieti', 'today' => 'šodien', 'd30' => '30 dienās',
    'j_job' => 'Uzdevums', 'j_pct' => '30 d', 'j_pct_t' => 'Cik daļā mērījumu pēdējās 30 dienās uzdevums darbojās laikā (mēra ik pēc 5 minūtēm)', 'j_sched' => 'Grafiks', 'j_last' => 'Pēdējoreiz', 'j_state' => 'Stāvoklis',
    'every' => ['5' => 'ik 5 min', '60' => 'ik stundu', '1440' => 'reizi dienā', '10080' => 'reizi nedēļā', '44640' => 'reizi mēnesī', '' => 'publicējot'],
    'st' => ['ok' => 'kārtībā', 'late' => 'kavējas', 'missing' => 'nav datu'],
    'jobs' => ['tila' => 'Statusa mērījumi', 'laika_dati' => 'Laikapstākļi', 'laatu' => 'Kvalitāte', 'virhevahti' => 'Kļūdu sargs',
               'github_aktiivisuus' => 'GitHub aktivitāte', 'varmuuskopio' => 'Rezerves kopija', 'palautustesti' => 'Atjaunošanas tests', 'linkkivahti' => 'Saišu pārbaude', 'kasvu' => 'Pēdējā publicēšana'],
    'c_resp' => 'Atbildes laiks (ms)', 'c_load' => 'Servera slodze', 'c_hours' => 'Lapas pa stundām', 'humans' => 'cilvēki', 'bots' => 'roboti',
    'minmax' => 'min %s · vid. %s · maks. %s',
    'ok_all' => 'Nav brīdinājumu — viss darbojas.', 'a_late' => '%s kavējas (pēdējoreiz %s)', 'a_stale' => '%s: dati novecojuši (jaunākie %s)', 'a_down' => 'Vietne nedarbojas',
    'a_resp' => 'Lēna atbilde: %s ms', 'a_cpu' => 'Konta CPU gandrīz pilns', 'a_mem' => 'Konta atmiņa gandrīz pilna', 'a_disk' => 'Disks gandrīz pilns',
    'backup' => 'Rezerves kopija', 'copies' => 'kopijas', 'restore' => 'atjaunošanas tests', 'restore_ok' => 'izdevās', 'restore_fail' => 'neizdevās', 'tables' => 'tabulas', 'rows' => 'rindas',
    's_sec' => 'Drošība', 'sec' => ['cert' => 'HTTPS sertifikāts', 'headers' => 'Drošības galvenes', 'obs' => 'MDN Observatory',
              'zap' => 'OWASP ZAP skenēšana', 'codeql' => 'CodeQL koda analīze', 'sectxt' => 'security.txt', 'admin' => 'Administrēšana'],
    'valid' => 'derīgs', 'days' => '%d d.', 'pass' => 'izieta', 'failed' => 'neizdevās', 'expired' => 'beidzies',
    'passkey' => 'tikai passkey (FIDO2), bez parolēm', 'langs' => '%d valodas', 'last_run' => 'pēdējā testu palaišana',
    'a_cert' => 'HTTPS sertifikāts beidzas pēc %d d.', 'a_hdr' => 'Trūkst drošības galvenes: %s', 'a_scan' => 'Drošības skenēšana neizdevās: %s',
    'a_sectxt' => 'security.txt derīgums beidzas pēc %d d.',
    'how' => 'Kā tas darbojas', 'how_p' => 'Python skripts (scripts/tila.py) ik pēc 5 minūtēm nolasa konta CPU un atmiņu (CloudLinux) un servera slodzi, izmēra sākumlapas atbildes laiku, saskaita datplūsmu no servera žurnāla un pārbauda fona uzdevumus. Rezultāts tiek saglabāts JSON failā, ko PHP parāda šeit. IP adreses netiek saglabātas. Apmeklētāju pieredzes skaitļus mēra pats apmeklētāja pārlūks (analytics.js), un PHP no tiem aprēķina 75. procentili.',
    's_wv' => 'Apmeklētāju pieredze · Core Web Vitals',
    'wv_note' => '75. procentile · %d dienas · %s mērījumi no īstiem apmeklētājiem (bez sīkdatnēm)',
    'wv_empty' => 'Mērījumi tiek vākti — pirmie skaitļi parādīsies pēc pirmajiem apmeklējumiem.',
    'wv_small' => 'Neliela izlase — skaitļi precizēsies, pieaugot apmeklējumiem.',
    'wv' => ['lcp' => 'Lielākā satura attēlošana', 'inp' => 'Reakcija uz darbībām', 'cls' => 'Izkārtojuma nobīde', 'ttfb' => 'Servera atbilde'],
    'wv_dist' => ['labi', 'jāuzlabo', 'slikti'], 'mobile' => 'telefons', 'desktop' => 'dators', 'wv_first' => 'pirmā apmeklējuma', 'wv_return' => 'atkārtota',
    'wv_visit_t' => 'Pirmajā apmeklējumā fonti un stili tiek lejupielādēti; atkārtotā tie jau ir pārlūka kešatmiņā.',
    'wv_page' => 'Lapa', 'wv_n' => 'mērījumi',
    'wv_limits' => 'Labi (Google): LCP ≤ 2,5 s · INP ≤ 200 ms · CLS ≤ 0,1 · TTFB ≤ 0,8 s',
    'arch' => 'Arhitektūra', 'portfolio' => 'Portfolio', 'home' => koti_teksti('lv'),
    'ago' => ['now' => 'tikko', 'm' => 'pirms %d min', 'h' => 'pirms %d h', 'd' => 'pirms %d d.'],
  ],
  'en' => [
    'title' => 'Status: server and site, live — Manalas Dungeon',
    'desc'  => 'Live status of the Manalas Dungeon server and site: load, memory, response time, traffic and background jobs. Refreshed every 5 minutes.',
    'h1' => 'Status', 'lead' => 'Live status of the server and the site. Python collects the measurements every 5 minutes, PHP shows them, and the page refreshes itself every minute.',
    'live' => 'Live', 'updated' => 'updated', 'nodata' => 'No data collected yet — the first measurements will appear in a few minutes.',
    'up' => 'Up', 'down' => 'Down', 'srv_up' => 'Server uptime', 'uptime30' => 'Availability, 30 d',
    'mem' => 'Memory', 'disk' => 'Disk', 'resp' => 'Response',
    'cores' => 'cores', 'procs' => 'processes', 'min' => 'min',
    's_load' => 'Server load', 'shared' => 'Shared server: the combined load of all accounts.', 'cpu' => 'CPU', 'acct' => 'account', 's_traffic' => 'Traffic, 24 h', 's_quality' => 'Quality', 's_views' => 'Page views',
    's_jobs' => 'Background jobs', 's_charts' => 'Last 24 hours', 's_alerts' => 'Alerts',
    'requests' => 'requests', 'pages_h' => 'pages to people', 'pages_b' => 'pages to bots', 'sent' => 'sent',
    'status' => 'HTTP status', 'tests' => 'tests passed', 'today' => 'today', 'd30' => 'in 30 days',
    'j_job' => 'Job', 'j_pct' => '30 d', 'j_pct_t' => 'Share of checks in the last 30 days in which the job ran on time (checked every 5 minutes)', 'j_sched' => 'Schedule', 'j_last' => 'Last run', 'j_state' => 'State',
    'every' => ['5' => 'every 5 min', '60' => 'hourly', '1440' => 'daily', '10080' => 'weekly', '44640' => 'monthly', '' => 'on deploy'],
    'st' => ['ok' => 'ok', 'late' => 'late', 'missing' => 'no data'],
    'jobs' => ['tila' => 'Status measurements', 'laika_dati' => 'Weather', 'laatu' => 'Quality', 'virhevahti' => 'Error-log watcher',
               'github_aktiivisuus' => 'GitHub activity', 'varmuuskopio' => 'Database backup', 'palautustesti' => 'Restore test', 'linkkivahti' => 'Link check', 'kasvu' => 'Latest deploy'],
    'c_resp' => 'Response time (ms)', 'c_load' => 'Server load', 'c_hours' => 'Pages per hour', 'humans' => 'people', 'bots' => 'bots',
    'minmax' => 'min %s · avg %s · max %s',
    'ok_all' => 'No alerts — everything is running.', 'a_late' => '%s is late (last run %s)', 'a_stale' => '%s: data out of date (newest %s)', 'a_down' => 'The site is down',
    'a_resp' => 'Slow response: %s ms', 'a_cpu' => 'Account CPU near its limit', 'a_mem' => 'Account memory near its limit', 'a_disk' => 'Disk almost full',
    'backup' => 'Backup', 'copies' => 'copies', 'restore' => 'restore test', 'restore_ok' => 'passed', 'restore_fail' => 'failed', 'tables' => 'tables', 'rows' => 'rows',
    's_sec' => 'Security', 'sec' => ['cert' => 'HTTPS certificate', 'headers' => 'Security headers', 'obs' => 'MDN Observatory',
              'zap' => 'OWASP ZAP scan', 'codeql' => 'CodeQL code analysis', 'sectxt' => 'security.txt', 'admin' => 'Administration'],
    'valid' => 'valid', 'days' => '%d d', 'pass' => 'passed', 'failed' => 'failed', 'expired' => 'expired',
    'passkey' => 'passkey only (FIDO2), no passwords', 'langs' => '%d languages', 'last_run' => 'latest test run',
    'a_cert' => 'HTTPS certificate expires in %d d', 'a_hdr' => 'Missing security header: %s', 'a_scan' => 'Security scan failed: %s',
    'a_sectxt' => 'security.txt expires in %d d',
    'how' => 'How it works', 'how_p' => 'A Python script (scripts/tila.py) runs every 5 minutes: it reads the account’s CPU and memory (CloudLinux) and the server load, measures the home page response time, counts traffic from the server log and checks the background jobs. The result is saved as JSON, which PHP shows here. No IP addresses are stored. The visitor-experience numbers are measured by the visitor’s own browser (analytics.js), and PHP works out the 75th percentile from them.',
    's_wv' => 'Visitor experience · Core Web Vitals',
    'wv_note' => '75th percentile · %d days · %s measurements from real visitors (no cookies)',
    'wv_empty' => 'Collecting measurements — the first numbers appear after the first visits.',
    'wv_small' => 'Small sample — the numbers will settle as visits accumulate.',
    'wv' => ['lcp' => 'Largest contentful paint', 'inp' => 'Interaction to next paint', 'cls' => 'Cumulative layout shift', 'ttfb' => 'Time to first byte'],
    'wv_dist' => ['good', 'needs work', 'poor'], 'mobile' => 'phone', 'desktop' => 'desktop', 'wv_first' => 'first visit', 'wv_return' => 'returning',
    'wv_visit_t' => 'On a first visit fonts and styles are downloaded; on a return visit they are already in the browser cache.',
    'wv_page' => 'Page', 'wv_n' => 'measurements',
    'wv_limits' => 'Good (Google): LCP ≤ 2.5 s · INP ≤ 200 ms · CLS ≤ 0.1 · TTFB ≤ 0.8 s',
    'arch' => 'Architecture', 'portfolio' => 'Portfolio', 'home' => koti_teksti('en'),
    'ago' => ['now' => 'just now', 'm' => '%d min ago', 'h' => '%d h ago', 'd' => '%d d ago'],
  ],
  'fi' => [
    'title' => 'Tila: palvelin ja sivusto reaaliajassa — Manalas Dungeon',
    'desc'  => 'Manalas Dungeonin palvelimen ja sivuston tila: kuorma, muisti, vasteaika, liikenne ja taustatyöt. Päivittyy 5 minuutin välein.',
    'h1' => 'Tila', 'lead' => 'Palvelimen ja sivuston tila reaaliajassa. Python kerää mittaukset 5 minuutin välein, PHP näyttää ne, ja sivu päivittyy itsestään minuutin välein.',
    'live' => 'Suorana', 'updated' => 'päivitetty', 'nodata' => 'Dataa ei ole vielä kerätty — ensimmäiset mittaukset näkyvät muutaman minuutin päästä.',
    'up' => 'Toiminnassa', 'down' => 'Alhaalla', 'srv_up' => 'Palvelin käynnissä', 'uptime30' => 'Saatavuus 30 pv',
    'mem' => 'Muisti', 'disk' => 'Levy', 'resp' => 'Vaste',
    'cores' => 'ydintä', 'procs' => 'prosessia', 'min' => 'min',
    's_load' => 'Palvelimen kuorma', 'shared' => 'Jaettu palvelin: kaikkien tilien yhteinen kuorma.', 'cpu' => 'CPU', 'acct' => 'tili', 's_traffic' => 'Liikenne 24 h', 's_quality' => 'Laatu', 's_views' => 'Sivujen katselut',
    's_jobs' => 'Taustatyöt', 's_charts' => 'Viimeiset 24 tuntia', 's_alerts' => 'Hälytykset',
    'requests' => 'pyyntöä', 'pages_h' => 'sivua ihmisille', 'pages_b' => 'sivua roboteille', 'sent' => 'lähetetty',
    'status' => 'HTTP-tila', 'tests' => 'testiä läpi', 'today' => 'tänään', 'd30' => '30 päivässä',
    'j_job' => 'Työ', 'j_pct' => '30 pv', 'j_pct_t' => 'Kuinka suuressa osassa mittauksista työ toimi ajallaan viimeisten 30 päivän aikana (mitataan 5 minuutin välein)', 'j_sched' => 'Aikataulu', 'j_last' => 'Viimeksi', 'j_state' => 'Tila',
    'every' => ['5' => '5 min välein', '60' => 'tunneittain', '1440' => 'päivittäin', '10080' => 'viikoittain', '44640' => 'kuukausittain', '' => 'julkaisussa'],
    'st' => ['ok' => 'kunnossa', 'late' => 'myöhässä', 'missing' => 'ei dataa'],
    'jobs' => ['tila' => 'Tilamittaukset', 'laika_dati' => 'Säätiedot', 'laatu' => 'Laatu', 'virhevahti' => 'Virhelokivahti',
               'github_aktiivisuus' => 'GitHub-aktiivisuus', 'varmuuskopio' => 'Varmuuskopio', 'palautustesti' => 'Palautustesti', 'linkkivahti' => 'Linkkivahti', 'kasvu' => 'Viimeisin julkaisu'],
    'c_resp' => 'Vasteaika (ms)', 'c_load' => 'Palvelimen kuorma', 'c_hours' => 'Sivut tunneittain', 'humans' => 'ihmiset', 'bots' => 'robotit',
    'minmax' => 'min %s · ka. %s · maks. %s',
    'ok_all' => 'Ei hälytyksiä — kaikki toimii.', 'a_late' => '%s myöhässä (viimeksi %s)', 'a_stale' => '%s: tiedot vanhentuneet (uusimmat %s)', 'a_down' => 'Sivusto on alhaalla',
    'a_resp' => 'Hidas vaste: %s ms', 'a_cpu' => 'Tilin CPU lähellä rajaa', 'a_mem' => 'Tilin muisti lähellä rajaa', 'a_disk' => 'Levy lähes täynnä',
    'backup' => 'Varmuuskopio', 'copies' => 'kopiota', 'restore' => 'palautustesti', 'restore_ok' => 'onnistui', 'restore_fail' => 'epäonnistui', 'tables' => 'taulua', 'rows' => 'riviä',
    's_sec' => 'Tietoturva', 'sec' => ['cert' => 'HTTPS-varmenne', 'headers' => 'Tietoturvaotsakkeet', 'obs' => 'MDN Observatory',
              'zap' => 'OWASP ZAP -skannaus', 'codeql' => 'CodeQL-koodianalyysi', 'sectxt' => 'security.txt', 'admin' => 'Ylläpito'],
    'valid' => 'voimassa', 'days' => '%d pv', 'pass' => 'läpi', 'failed' => 'epäonnistui', 'expired' => 'vanhentunut',
    'passkey' => 'vain passkey (FIDO2), ei salasanoja', 'langs' => '%d kieltä', 'last_run' => 'viimeisin testiajo',
    'a_cert' => 'HTTPS-varmenne vanhenee %d päivässä', 'a_hdr' => 'Tietoturvaotsake puuttuu: %s', 'a_scan' => 'Tietoturvaskannaus epäonnistui: %s',
    'a_sectxt' => 'security.txt vanhenee %d päivässä',
    'how' => 'Miten tämä toimii', 'how_p' => 'Python-skripti (scripts/tila.py) lukee 5 minuutin välein tilin CPU:n ja muistin (CloudLinux) sekä palvelimen kuorman, mittaa etusivun vasteajan, laskee liikenteen palvelimen lokista ja tarkistaa taustatyöt. Tulos tallentuu JSON-tiedostoon, jonka PHP näyttää tässä. IP-osoitteita ei tallenneta. Kävijäkokemuksen luvut mittaa kävijän oma selain (analytics.js), ja PHP laskee niistä 75. persentiilin.',
    's_wv' => 'Kävijäkokemus · Core Web Vitals',
    'wv_note' => '75. persentiili · %d päivää · %s mittausta oikeilta kävijöiltä (ilman evästeitä)',
    'wv_empty' => 'Mittauksia kerätään — ensimmäiset luvut näkyvät ensimmäisten käyntien jälkeen.',
    'wv_small' => 'Pieni otos — luvut tarkentuvat käyntien kertyessä.',
    'wv' => ['lcp' => 'Suurimman sisällön piirto', 'inp' => 'Reagointi toimintoihin', 'cls' => 'Asettelun siirtymät', 'ttfb' => 'Palvelimen vaste'],
    'wv_dist' => ['hyvä', 'kohtalainen', 'huono'], 'mobile' => 'puhelin', 'desktop' => 'tietokone', 'wv_first' => 'ensikäynti', 'wv_return' => 'paluukäynti',
    'wv_visit_t' => 'Ensikäynnillä fontit ja tyylit ladataan verkosta, paluukäynnillä ne ovat jo selaimen välimuistissa.',
    'wv_page' => 'Sivu', 'wv_n' => 'mittausta',
    'wv_limits' => 'Hyvä (Google): LCP ≤ 2,5 s · INP ≤ 200 ms · CLS ≤ 0,1 · TTFB ≤ 0,8 s',
    'arch' => 'Arkkitehtuuri', 'portfolio' => 'Portfolio', 'home' => koti_teksti('fi'),
    'ago' => ['now' => 'juuri nyt', 'm' => '%d min sitten', 'h' => '%d h sitten', 'd' => '%d pv sitten'],
  ],
][$lang];

$q = $lang === SITE_DEFAULT_LANG ? '' : '?lang=' . $lang;

/* Päivittyvä osa yksinään (statuss.js) */
if (isset($_GET['osa'])) {
    header('Content-Type: text/html; charset=UTF-8');
    header('X-Robots-Tag: noindex');
    if (!$admin) { header('Cache-Control: no-cache'); }
    include __DIR__ . '/includes/statuss_osa.php';
    exit;
}
?>
<!DOCTYPE html>
<html lang="<?= $lang ?>">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<?= head_analytics('') ?>
<title><?= h($T['title']) ?></title>
<meta name="description" content="<?= h($T['desc']) ?>">
<meta name="author" content="Marko Nakari">
<meta name="robots" content="<?= $admin ? 'noindex, nofollow' : 'index, follow' ?>">
<?= teemavari('paate') ?>
<?= head_alternates('st_url', $lang, '') ?>
<?= sivu_ld('WebPage', explode(' — ', $T['title'])[0], $T['desc'], st_url($lang), $lang) ?>
<meta property="og:type" content="website">
<meta property="og:site_name" content="Manalas Dungeon">
<meta property="og:locale" content="<?= h(['lv' => 'lv_LV', 'en' => 'en_US', 'fi' => 'fi_FI'][$lang]) ?>">
<meta property="og:title" content="<?= h($T['title']) ?>">
<meta property="og:description" content="<?= h($T['desc']) ?>">
<meta property="og:url" content="<?= h(st_url($lang)) ?>">
<?= jakokuva_tagit(jakokuva_url('statuss', $lang), $T['title']) ?><?= head_fonts('', '') ?><link rel="stylesheet" href="/<?= h(asset('statuss.css')) ?>">
<script src="/<?= h(asset('statuss.js')) ?>" defer></script>
</head>
<body class="st-body">
<?= ohituslinkki($lang) ?>

<header class="st-top">
  <a class="st-brand" href="<?= h(SITE_URL . $q) ?>">manalasdungeon.lv</a>
  <?= kielivalitsin($lang, 'st_url', 'paate', 'st-lang') ?>
</header>

<main id="sisalto" tabindex="-1" class="st-main">
  <div class="st-intro">
    <h1 class="st-h1"><span class="st-prompt" aria-hidden="true">$</span> <?= h($T['h1']) ?><span class="st-caret" aria-hidden="true"></span></h1>
    <p class="st-lead"><?= h($T['lead']) ?></p>
  </div>

  <div id="st-live" class="st-live" data-src="<?= h('/statuss?' . http_build_query(array_filter(['lang' => $lang === SITE_DEFAULT_LANG ? null : $lang, 'osa' => 1]))) ?>">
<?php include __DIR__ . '/includes/statuss_osa.php'; ?>
  </div>

  <section class="st-how" aria-labelledby="st-how-t">
    <h2 class="st-h2" id="st-how-t"><?= h($T['how']) ?></h2>
    <p><?= h($T['how_p']) ?></p>
    <p class="st-links">
      <a href="<?= h(page_url('arhitektura', $lang)) ?>"><?= h($T['arch']) ?> &rarr;</a>
      <a href="<?= h(page_url('portfolio', $lang)) ?>"><?= h($T['portfolio']) ?> &rarr;</a>
      <a href="https://github.com/ManalasDungeon/manalasdungeon.lv/blob/main/scripts/tila.py" target="_blank" rel="noopener">scripts/tila.py &rarr;</a>
    </p>
  </section>
</main>

<?= alatunniste($lang, 'paate', 'st-foot', '<a href="' . h(SITE_URL . $q) . '">&larr; ' . h($T['home']) . '</a>') ?>

</body>
</html>
