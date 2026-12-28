<?php
require_once __DIR__ . '/includes/bootstrap.php';   // yhteiset apufunktiot, kieli, <head>-palat, turvaotsakkeet
require_once __DIR__ . '/includes/henkilo.php';      // Person-rakenne hakukoneille (sama kuin etusivulla)
/**
 * CV — ansioluettelo kolmella kielellä: /cv (lv), /cv?lang=en, /cv?lang=fi.
 * Sama sivu tulostuu siististi A4-arkille, ja valmiit PDF:t ovat kansiossa pdf/
 * (luodaan tällä sivulla: tests/cv_pdf.js).
 * Yksityisyys: ei puhelinnumeroa eikä henkilökoodin numeroa — vain maininta, että ne on.
 */

$lang = site_lang();
$EMAIL = 'marko.nakari@inbox.lv';

$C = [
  'lv' => [
    'title'   => 'Marko Nakari · CV — programmatūras izstrādātājs',
    'desc'    => 'Marko Nakari: programmatūras izstrādātājs (PHP / Kotlin / C#). Pieredze, projekti, prasmes un izglītība.',
    'role'    => 'Programmatūras izstrādātājs · PHP / Kotlin / C#',
    'back'    => koti_teksti('lv'),
    'pdf'     => 'Lejupielādēt PDF',
    'h_contact' => 'Kontakti',
    'loc'     => 'Heinola, Somija',
    'move'    => 'Gatavs pārcelties uz Latviju (Rīga, Valmiera, Cēsis, Limbaži) vai strādāt attālināti',
    'reg'     => 'Latvijas personas kods un oficiālā e-adrese (Latvija.gov.lv)',
    'h_profile' => 'Profils',
    'profile' => [
      'Programmatūras izstrādātājs ar ilggadēju PHP/MySQL tīmekļa izstrādes pieredzi LAMP vidē un 2026. gadā pabeigtām programmatūras izstrādes studijām. Izstrādāju pilna cikla projektus no servera līdz klientam (tīmekļa sistēmas, Android lietotnes un .NET rīkus), īpašu uzmanību pievēršot drošībai, pieejamībai un automātiskajiem testiem.',
      'Gandrīz 20 gadi bibliotēkā ir iemācījuši uzklausīt lietotājus un vienkārši izskaidrot tehniskas lietas. Veidoju daudzvalodu saskarnes (LV / EN / FI) un meklēju darbu tīmekļa vai programmatūras izstrādē Latvijā vai attālināti.',
    ],
    'h_work'  => 'Darba pieredze',
    'work' => [
      ['Mediju instruktors', 'Heinolas pilsētas bibliotēka, Somija', '2025 – pašlaik', [
        'Konsultēju un apmācu apmeklētājus datoru, viedierīču un digitālo pakalpojumu lietošanā.',
        'Veidoju digitālo prasmju mācību materiālus un tīmekļa lapas, piemēram, par interneta krāpniecību un skolēniem par mākslīgo intelektu.',
        'Izstrādāju putnu atpazīšanas spēli Heinolas bibliotēkas autobusam „Sulka” (PHP/JS, trīs valodas).',
      ]],
      ['Bibliotēkas darbinieks', 'Heinolas pilsētas bibliotēka, Somija', '2006 – 2025', [
        'Klientu apkalpošana, informācijas meklēšana un bibliotēkas krājuma uzturēšana.',
        'Lietotāju atbalsts darbā ar bibliotēkas datoriem un e-pakalpojumiem.',
      ]],
      ['Tīmekļa izstrādātājs', 'Personīgie projekti', 'paralēli darbam', [
        'Izstrādāju un uzturu PHP/MySQL vietnes koplietojamā hostingā (cPanel, phpMyAdmin, nano.lv).',
        'Uzturu savu Linux + Apache serveri (Debian).',
      ]],
    ],
    'h_projects' => 'Projekti',
    'projects' => [
      ['manalasdungeon.lv — šī vietne', 'PHP 8.4, MySQL, WebAuthn, Playwright, GitHub Actions',
       'Trīsvalodu vietne bez ietvara: administrēšana bez parolēm ar passkey (WebAuthn / FIDO2), Content-Security-Policy, sava statistika bez sīkdatnēm, 177 pārlūka testi, 105 PHPUnit testi, PHPStan un publicēšana no GitHub.', 'portfolio'],
      ['Seifs — šifrēta ziņojumapmaiņas lietotne', 'Kotlin, Jetpack Compose, PHP/MySQL, Signal protokols',
       'Android lietotne ar pilnīgu šifrēšanu (E2E), grupu ziņām, FCM paziņojumiem, biometrisko bloķēšanu un trīs valodām; PHP serveris ar Ed25519 parakstītiem pieprasījumiem.', null],
      ['Vitrupes Pludmale — tūrisma vietne', 'PHP, Bootstrap 5, .htaccess',
       'Trīsvalodu vietne ar SEO (hreflang, sitemap), galeriju un pieejamības uzlabojumiem; Bootstrap 4 → 5 migrācija samazināja JS apjomu no 252 KB līdz 80 KB.', MV_URL . 'vitrupe/'],
      ['Manalan Kirjasto — bibliotēkas sistēma', 'PHP, JavaScript, MySQL, C# WinForms',
       'Studiju noslēguma darbs (Vamia): tīmekļa un darbvirsmas versija, PHPUnit testi, drošības labojumi un automātiska grāmatu atgriešana ar cron.', null],
      ['Maa on voimaa — vēja enerģija reāllaikā', 'PHP, JavaScript, Chart.js, Fingrid API',
       'Somijas vēja enerģijas ražošana, jauda un prognoze no Fingrid atvērtajiem datiem; servera kešatmiņa ievēro API pieprasījumu limitu.', null],
    ],
    'h_skills' => 'Prasmes',
    'skills' => [
      ['Valodas', 'PHP, JavaScript, Kotlin, C#, Python, SQL'],
      ['Tīmeklis', 'HTML5, CSS, Bootstrap 5, REST API, Chart.js, .htaccess'],
      ['Lietotnes', 'Jetpack Compose, .NET MAUI, WinForms'],
      ['Datubāzes', 'MySQL / MariaDB, SQLite'],
      ['Drošība', 'WebAuthn / FIDO2, CSP, CSRF, Argon2id / bcrypt, AES-GCM, Ed25519'],
      ['Testēšana', 'PHPUnit, PHPStan, xUnit, Playwright, axe (pieejamība), GitHub Actions'],
      ['Serveri', 'Linux (Debian), Apache, LiteSpeed, cPanel, Git, SSH'],
    ],
    'h_edu' => 'Izglītība',
    'edu' => [
      ['Programmatūras izstrādātājs', 'Vamia, Somija (attālinātās mācības)', '2026'],
      ['Profesionālā kvalifikācija bibliotēku darbā', 'Somija', '1996'],
      ['Vispārējā vidējā izglītība (gatavības eksāmens)', 'Somija', '1991'],
    ],
    'h_lang' => 'Valodas',
    'langs' => [['Somu', 'dzimtā valoda'], ['Angļu', 'brīvi'], ['Latviešu', 'pamatlīmenis, mācos'], ['Zviedru', 'pamatlīmenis']],
    'more' => 'Vairāk par vietnes tehnisko risinājumu',
  ],

  'en' => [
    'title'   => 'Marko Nakari · CV — software developer',
    'desc'    => 'Marko Nakari: software developer (PHP / Kotlin / C#). Experience, projects, skills and education.',
    'role'    => 'Software developer · PHP / Kotlin / C#',
    'back'    => koti_teksti('en'),
    'pdf'     => 'Download PDF',
    'h_contact' => 'Contact',
    'loc'     => 'Heinola, Finland',
    'move'    => 'Ready to relocate to Latvia (Riga, Valmiera, Cēsis, Limbaži) or to work remotely',
    'reg'     => 'Latvian personal code and official e-address (Latvija.gov.lv)',
    'h_profile' => 'Profile',
    'profile' => [
      'Software developer with long experience of PHP/MySQL web development in a LAMP environment and software developer studies completed in 2026. I build full-stack projects from server to client — web systems, Android apps and .NET tools — with a focus on security, accessibility and automated tests.',
      'Almost 20 years in a library have taught me to listen to users and to explain technology simply. I build multilingual interfaces (LV / EN / FI) and am looking for web or software development work in Latvia or remotely.',
    ],
    'h_work'  => 'Experience',
    'work' => [
      ['Media instructor', 'Heinola City Library, Finland', '2025 – present', [
        'Advising and training visitors in using computers, smart devices and digital services.',
        'Creating digital skills learning materials and web pages, e.g. on online scams and on artificial intelligence for school pupils.',
        'Developed a bird identification game for the Heinola library bus “Sulka” (PHP/JS, three languages).',
      ]],
      ['Library clerk', 'Heinola City Library, Finland', '2006 – 2025', [
        'Customer service, information search and maintaining the library collection.',
        'User support with the library’s computers and e-services.',
      ]],
      ['Web developer', 'Personal projects', 'alongside work', [
        'Building and maintaining PHP/MySQL websites on shared hosting (cPanel, phpMyAdmin, nano.lv).',
        'Running my own Linux + Apache server (Debian).',
      ]],
    ],
    'h_projects' => 'Projects',
    'projects' => [
      ['manalasdungeon.lv — this website', 'PHP 8.4, MySQL, WebAuthn, Playwright, GitHub Actions',
       'A trilingual site without a framework: passwordless admin with passkeys (WebAuthn / FIDO2), Content-Security-Policy, own cookie-free statistics, 177 browser tests, 105 PHPUnit tests, PHPStan and deployment from GitHub.', 'portfolio'],
      ['Seifs — encrypted messaging app', 'Kotlin, Jetpack Compose, PHP/MySQL, Signal protocol',
       'An Android app with end-to-end encryption, group messages, FCM notifications, biometric lock and three languages; a PHP server with Ed25519-signed requests.', null],
      ['Vitrupes Pludmale — travel website', 'PHP, Bootstrap 5, .htaccess',
       'A trilingual site with SEO (hreflang, sitemap), a gallery and accessibility improvements; migrating from Bootstrap 4 to 5 cut the JavaScript from 252 KB to 80 KB.', MV_URL . 'vitrupe/'],
      ['Manalan Kirjasto — library system', 'PHP, JavaScript, MySQL, C# WinForms',
       'Final project of my studies (Vamia): web and desktop versions, PHPUnit tests, security fixes and automatic returns with cron.', null],
      ['Maa on voimaa — wind power in real time', 'PHP, JavaScript, Chart.js, Fingrid API',
       'Finland’s wind power production, capacity and forecast from Fingrid’s open data; a server-side cache keeps within the API rate limit.', null],
    ],
    'h_skills' => 'Skills',
    'skills' => [
      ['Languages', 'PHP, JavaScript, Kotlin, C#, Python, SQL'],
      ['Web', 'HTML5, CSS, Bootstrap 5, REST APIs, Chart.js, .htaccess'],
      ['Apps', 'Jetpack Compose, .NET MAUI, WinForms'],
      ['Databases', 'MySQL / MariaDB, SQLite'],
      ['Security', 'WebAuthn / FIDO2, CSP, CSRF, Argon2id / bcrypt, AES-GCM, Ed25519'],
      ['Testing', 'PHPUnit, PHPStan, xUnit, Playwright, axe (accessibility), GitHub Actions'],
      ['Servers', 'Linux (Debian), Apache, LiteSpeed, cPanel, Git, SSH'],
    ],
    'h_edu' => 'Education',
    'edu' => [
      ['Software developer (vocational qualification)', 'Vamia, Finland (distance learning)', '2026'],
      ['Vocational qualification in library services', 'Finland', '1996'],
      ['Finnish Matriculation Examination', 'Finland', '1991'],
    ],
    'h_lang' => 'Languages',
    'langs' => [['Finnish', 'native'], ['English', 'fluent'], ['Latvian', 'basic, learning'], ['Swedish', 'basic']],
    'more' => 'More about how this site is built',
  ],

  'fi' => [
    'title'   => 'Marko Nakari · CV — ohjelmistokehittäjä',
    'desc'    => 'Marko Nakari: ohjelmistokehittäjä (PHP / Kotlin / C#). Kokemus, projektit, osaaminen ja koulutus.',
    'role'    => 'Ohjelmistokehittäjä · PHP / Kotlin / C#',
    'back'    => koti_teksti('fi'),
    'pdf'     => 'Lataa PDF',
    'h_contact' => 'Yhteystiedot',
    'loc'     => 'Heinola, Suomi',
    'move'    => 'Valmis muuttamaan Latviaan (Riika, Valmiera, Cēsis, Limbaži) tai tekemään etätyötä',
    'reg'     => 'Latvialainen henkilökoodi ja virallinen e-adrese (Latvija.gov.lv)',
    'h_profile' => 'Profiili',
    'profile' => [
      'Ohjelmistokehittäjä, jolla on pitkä kokemus PHP/MySQL-verkkokehityksestä LAMP-ympäristössä ja vuonna 2026 valmistuneet ohjelmistokehittäjän opinnot. Teen kokonaisia projekteja palvelimelta käyttöliittymään — verkkojärjestelmiä, Android-sovelluksia ja .NET-työkaluja — painottaen tietoturvaa, saavutettavuutta ja automaattisia testejä.',
      'Lähes 20 vuotta kirjastossa on opettanut kuuntelemaan käyttäjää ja selittämään tekniikkaa selkeästi. Teen monikielisiä käyttöliittymiä (LV / EN / FI) ja etsin verkko- tai ohjelmistokehityksen työtä Latviasta tai etänä.',
    ],
    'h_work'  => 'Työkokemus',
    'work' => [
      ['Mediaohjaaja', 'Heinolan kaupunginkirjasto', '2025 – nyt', [
        'Neuvon ja opastan asiakkaita tietokoneiden, älylaitteiden ja digitaalisten palvelujen käytössä.',
        'Teen digitaitojen opetusmateriaaleja ja verkkosivuja, esimerkiksi verkkohuijauksista ja tekoälystä koululaisille.',
        'Tein lintujen tunnistuspelin Heinolan kirjastoauto Sulkaan (PHP/JS, kolme kieltä).',
      ]],
      ['Kirjastovirkailija', 'Heinolan kaupunginkirjasto', '2006 – 2025', [
        'Asiakaspalvelu, tiedonhaku ja kirjaston kokoelman ylläpito.',
        'Asiakkaiden tukeminen kirjaston tietokoneiden ja e-palvelujen käytössä.',
      ]],
      ['Verkkokehittäjä', 'Omat projektit', 'työn ohessa', [
        'Teen ja ylläpidän PHP/MySQL-sivustoja jaetulla palvelimella (cPanel, phpMyAdmin, nano.lv).',
        'Ylläpidän omaa Linux + Apache -palvelinta (Debian).',
      ]],
    ],
    'h_projects' => 'Projektit',
    'projects' => [
      ['manalasdungeon.lv — tämä sivusto', 'PHP 8.4, MySQL, WebAuthn, Playwright, GitHub Actions',
       'Kolmikielinen sivusto ilman kehystä: salasanaton ylläpito passkeyllä (WebAuthn / FIDO2), Content-Security-Policy, oma evästeetön kävijätilasto, 177 selaintestiä, 105 PHPUnit-testiä, PHPStan ja julkaisu GitHubista.', 'portfolio'],
      ['Seifs (Sinetti) — salattu viestisovellus', 'Kotlin, Jetpack Compose, PHP/MySQL, Signal-protokolla',
       'Android-sovellus päästä päähän -salauksella, ryhmäviesteillä, FCM-ilmoituksilla, biometrisellä lukituksella ja kolmella kielellä; PHP-palvelin Ed25519-allekirjoitetuin pyynnöin.', null],
      ['Vitrupes Pludmale — matkailusivusto', 'PHP, Bootstrap 5, .htaccess',
       'Kolmikielinen sivusto hakukoneoptimoinnilla (hreflang, sivukartta), galerialla ja saavutettavuusparannuksilla; siirto Bootstrap 4:stä 5:een pienensi JavaScriptin 252 kt:sta 80 kt:hen.', MV_URL . 'vitrupe/'],
      ['Manalan Kirjasto — kirjastojärjestelmä', 'PHP, JavaScript, MySQL, C# WinForms',
       'Opintojen opinnäytetyö (Vamia): verkko- ja työpöytäversio, PHPUnit-testit, tietoturvakorjaukset ja automaattinen palautus cronilla.', null],
      ['Maa on voimaa — tuulivoima reaaliajassa', 'PHP, JavaScript, Chart.js, Fingrid API',
       'Suomen tuulivoiman tuotanto, kapasiteetti ja ennuste Fingridin avoimesta datasta; palvelimen välimuisti pysyy rajapinnan hakurajoissa.', null],
    ],
    'h_skills' => 'Osaaminen',
    'skills' => [
      ['Kielet', 'PHP, JavaScript, Kotlin, C#, Python, SQL'],
      ['Verkko', 'HTML5, CSS, Bootstrap 5, REST-rajapinnat, Chart.js, .htaccess'],
      ['Sovellukset', 'Jetpack Compose, .NET MAUI, WinForms'],
      ['Tietokannat', 'MySQL / MariaDB, SQLite'],
      ['Tietoturva', 'WebAuthn / FIDO2, CSP, CSRF, Argon2id / bcrypt, AES-GCM, Ed25519'],
      ['Testaus', 'PHPUnit, PHPStan, xUnit, Playwright, axe (saavutettavuus), GitHub Actions'],
      ['Palvelimet', 'Linux (Debian), Apache, LiteSpeed, cPanel, Git, SSH'],
    ],
    'h_edu' => 'Koulutus',
    'edu' => [
      ['Ohjelmistokehittäjä', 'Vamia (etäopinnot)', '2026'],
      ['Kirjastomerkonomi', 'Suomi', '1996'],
      ['Ylioppilas', 'Suomi', '1991'],
    ],
    'h_lang' => 'Kielet',
    'langs' => [['Suomi', 'äidinkieli'], ['Englanti', 'sujuva'], ['Latvia', 'perustaso, opiskelen'], ['Ruotsi', 'perustaso']],
    'more' => 'Lisää sivuston teknisestä toteutuksesta',
  ],
];
$T = $C[$lang];

$cvUrl  = static fn(string $lg): string => page_url('cv', $lg);
$pdfUrl = '/pdf/Marko_Nakari_CV_' . strtoupper($lang) . '.pdf';
$pdfOk  = is_file(__DIR__ . $pdfUrl);
$link   = static fn(string $p): string => str_starts_with($p, 'https://') ? $p   // toisen sivuston osoite sellaisenaan
                                        : SITE_URL . $p . ($lang === SITE_DEFAULT_LANG || str_ends_with($p, '/') ? '' : '?lang=' . $lang);
$ld     = henkilo_ld($lang) + ['mainEntityOfPage' => $cvUrl($lang)];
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
<meta name="robots" content="index, follow">
<?= teemavari() ?>
<?= head_alternates($cvUrl, $lang, '') ?><meta property="og:type" content="profile">
<meta property="og:site_name" content="Manalas Dungeon">
<meta property="og:title" content="<?= h($T['title']) ?>">
<meta property="og:description" content="<?= h($T['desc']) ?>">
<meta property="og:url" content="<?= h($cvUrl($lang)) ?>">
<meta property="og:locale" content="<?= h(['lv' => 'lv_LV', 'en' => 'en_US', 'fi' => 'fi_FI'][$lang]) ?>">
<?= jakokuva_tagit(jakokuva_url('cv', $lang), $T['title']) ?><script type="application/ld+json"><?= json_encode($ld, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) ?></script>
<?= murupolku_script('CV', $cvUrl($lang), $lang) ?>
<?= head_fonts('playfair-display-latin-wght-normal.woff2', '') ?><link rel="stylesheet" href="/<?= h(asset('cv.css')) ?>">
</head>
<body>
<?= ohituslinkki($lang) ?>
  <nav class="cv-top" aria-label="<?= h($T['back']) ?>">
    <?= takaisin_linkki(page_url('', $lang), $T['back'], 'vaalea', 'cv-back', false) ?>
    <?= kielivalitsin($lang, $cvUrl, 'vaalea', 'cv-lang', 'div') ?>
  </nav>

  <main id="sisalto" tabindex="-1" class="cv-paper">
    <header class="cv-head">
      <div>
        <h1>Marko Nakari</h1>
        <p class="cv-role"><?= h($T['role']) ?></p>
      </div>
      <?php if ($pdfOk): ?>
        <a class="cv-pdf" href="<?= h($pdfUrl) ?>" download><?= h($T['pdf']) ?></a>
      <?php endif; ?>
    </header>

    <div class="cv-grid">
      <aside class="cv-side">
        <section>
          <h2><?= h($T['h_contact']) ?></h2>
          <ul class="cv-contact">
            <li><a href="mailto:<?= h($EMAIL) ?>"><?= h($EMAIL) ?></a></li>
            <li><a href="https://www.linkedin.com/in/manalainen">linkedin.com/in/manalainen</a></li>
            <li><a href="https://github.com/ManalasDungeon">github.com/ManalasDungeon</a></li>
            <li><a href="<?= h(page_url('', $lang)) ?>">manalasdungeon.lv</a></li>
            <li><?= h($T['loc']) ?></li>
          </ul>
          <p class="cv-note"><?= h($T['move']) ?></p>
          <p class="cv-note"><?= h($T['reg']) ?></p>
        </section>

        <section>
          <h2><?= h($T['h_skills']) ?></h2>
          <dl class="cv-skills">
            <?php foreach ($T['skills'] as [$k, $v]): ?>
              <dt><?= h($k) ?></dt><dd><?= h($v) ?></dd>
            <?php endforeach; ?>
          </dl>
        </section>

        <section>
          <h2><?= h($T['h_lang']) ?></h2>
          <ul class="cv-langs">
            <?php foreach ($T['langs'] as [$k, $v]): ?>
              <li><strong><?= h($k) ?></strong> — <?= h($v) ?></li>
            <?php endforeach; ?>
          </ul>
        </section>

        <section>
          <h2><?= h($T['h_edu']) ?></h2>
          <ul class="cv-edu">
            <?php foreach ($T['edu'] as [$t, $p, $y]): ?>
              <li><strong><?= h($t) ?></strong><span><?= h($p) ?> · <?= h($y) ?></span></li>
            <?php endforeach; ?>
          </ul>
        </section>
      </aside>

      <div class="cv-main">
        <section>
          <h2><?= h($T['h_profile']) ?></h2>
          <?php foreach ($T['profile'] as $p): ?><p><?= h($p) ?></p><?php endforeach; ?>
        </section>

        <section>
          <h2><?= h($T['h_work']) ?></h2>
          <?php foreach ($T['work'] as [$title, $place, $years, $items]): ?>
            <article class="cv-item">
              <div class="cv-item__head">
                <h3><?= h($title) ?></h3>
                <span class="cv-years"><?= h($years) ?></span>
              </div>
              <p class="cv-place"><?= h($place) ?></p>
              <ul><?php foreach ($items as $i): ?><li><?= h($i) ?></li><?php endforeach; ?></ul>
            </article>
          <?php endforeach; ?>
        </section>

        <section>
          <h2><?= h($T['h_projects']) ?></h2>
          <?php foreach ($T['projects'] as [$name, $tech, $text, $url]): ?>
            <article class="cv-item">
              <h3><?php if ($url): ?><a href="<?= h($link($url)) ?>"><?= h($name) ?></a><?php else: ?><?= h($name) ?><?php endif; ?></h3>
              <p class="cv-tech"><?= h($tech) ?></p>
              <p><?= h($text) ?></p>
            </article>
          <?php endforeach; ?>
          <p class="cv-more"><a href="<?= h($link('arhitektura')) ?>"><?= h($T['more']) ?> &rarr;</a></p>
        </section>
      </div>
    </div>
  </main>
  <?= alatunniste($lang, 'vaalea', 'cv-foot') ?>
</body>
</html>
