<?php
require_once __DIR__ . '/includes/bootstrap.php';   // yhteiset apufunktiot, kieli, <head>-palat
/**
 * Tietosuojaseloste / privātuma politika / privacy policy — kolmikielinen.
 * Sivusto ei käytä seurantaevästeitä: kävijätilasto on oma ja evästeetön (analytics.js → laskuri.php).
 */

$lang = site_lang();
function pr_url(string $lg): string { return page_url('privatums', $lg); }

const PR_UPDATED = '2026-12-24';
$CONTACT = 'marko.nakari(at)inbox.lv';

$TT = [
  'lv' => [
    'title'   => 'Privātuma politika — Manalas Dungeon',
    'desc'    => 'Kādus datus vietne manalasdungeon.lv apstrādā un kāpēc. Vietne neizmanto izsekošanas sīkdatnes.',
    'eyebrow' => 'manalasdungeon.lv',
    'h1'      => 'Privātuma politika',
    'lead'    => 'Šī ir personīga vietne. Es vācu pēc iespējas mazāk datu un nekad tos nepārdodu. Vietne neizmanto izsekošanas sīkdatnes un ārējus analītikas pakalpojumus.',
    'updated' => 'Atjaunināts',
    'back'    => koti_teksti('lv'),
    'sections' => [
      ['Pārzinis', [
        'Personas datu pārzinis ir Marko Nakari, Heinola, Somija. Saziņa: ' . $CONTACT . '.',
      ]],
      ['Apmeklējumu statistika (bez sīkdatnēm)', [
        'Vietne pati skaita lapu skatījumus — bez sīkdatnēm un bez ārējiem pakalpojumiem. Kad atverat lapu, pārlūks nosūta uz manu serveri tikai lapas adresi un valodu. Saglabāts tiek tikai skaitlis: cik reižu lapa tika skatīta attiecīgajā dienā. Tāpat tiek skaitīti daži klikšķi (piemēram, kura saite saišu lapā tika atvērta).',
        'Netiek saglabāta ne IP adrese, ne pārlūka vai ierīces informācija, ne kāds identifikators, tāpēc statistiku nevar saistīt ar konkrētu personu, un tā nesatur personas datus. Dienas skaitļi tiek glabāti 2 gadus.',
        'Lai redzētu, cik ātri vietne darbojas īstās ierīcēs, pārlūks, aizverot lapu, nosūta arī četrus ielādes laikus (Core Web Vitals: LCP, INP, CLS un TTFB) un lapas adresi. No ekrāna platuma tiek saglabāts tikai „telefons” vai „dators”, kā arī tas, vai lapas stili tika ielādēti no pārlūka kešatmiņas (pirmais vai atkārtots apmeklējums). Arī šie mērījumi netiek saistīti ar jums, un tie tiek dzēsti pēc 90 dienām. Kopsavilkums redzams lapā /statuss.',
        'Līdz 2026. gada novembrim vietne izmantoja Google Analytics (tikai ar jūsu piekrišanu). Tas ir noņemts; ja jūsu pārlūkā vēl ir tā sīkdatnes, vietne tās izdzēš nākamajā apmeklējumā.',
      ]],
      ['Atsauksmju veidlapa', [
        'Ja nosūtāt atsauksmi, jūsu vārds, ziņa un (ja to norādāt) e-pasta adrese tiek nosūtīti uz manu e-pastu. Tie netiek publicēti un netiek glabāti datubāzē. E-pastu glabāju tikai tik ilgi, cik nepieciešams, lai atbildētu.',
        'Lai aizsargātu veidlapu no surogātpasta, uz 24 stundām tiek saglabāts jūsu IP adreses jaucējkods (hash). Tas tiek aprēķināts ar slepenu atslēgu, tāpēc no tā nevar atjaunot IP adresi.',
      ]],
      ['Viesu grāmata', [
        'Viesu grāmatā tiek saglabāts jūsu vārds, ziņa un (ja to norādāt) saite. Ieraksts tiek publicēts tikai pēc tam, kad esmu to apstiprinājis. Surogātpasta aizsardzībai kopā ar ierakstu uz 24 stundām tiek saglabāts IP adreses jaucējkods (aprēķināts ar slepenu atslēgu); pēc tam tas tiek dzēsts.',
        'Ja vēlaties, lai jūsu ieraksts tiktu labots vai dzēsts, rakstiet man.',
      ]],
      ['Servera žurnāli un drošība', [
        'Hostinga pakalpojumu sniedzējs nano.lv savos servera žurnālos saglabā tehniskus datus (IP adresi, laiku, lapu, pārlūku), lai vietne darbotos un būtu droša. Ja pārlūks bloķē kādu vietnes skriptu, tas nosūta tehnisku drošības ziņojumu (lapa un bloķētā adrese). Juridiskais pamats ir leģitīmās intereses — vietnes drošība un darbība.',
      ]],
    ],
    'cookies_h'  => 'Sīkdatnes un pārlūka krātuve',
    'cookies_th' => ['Nosaukums', 'Mērķis', 'Glabāšanas laiks'],
    'cookies' => [
      ['PHPSESSID', 'Veidlapu aizsardzība (atsauksme, viesu grāmata), nepieciešama', 'līdz pārlūka aizvēršanai'],
      ['lv18_seen, samhain_seen', 'Svētku apsveikums sākumlapā parādīts tikai vienreiz', '1 diena'],
      ['zina_seen_ts', 'Jaunāko ziņu atzīme sākumlapā pazūd, kad tās ir izlasītas (pārlūka krātuvē, nevis sīkdatne)', 'līdz izdzēšanai'],
      ['kartite_…', 'Aizvērta svētku kartīte sākumlapā vairs netiek rādīta (pārlūka krātuvē, nevis sīkdatne)', 'līdz izdzēšanai'],
    ],
    'rights_h' => 'Jūsu tiesības',
    'rights'   => 'Jums ir tiesības piekļūt saviem datiem, tos labot vai dzēst, ierobežot to apstrādi un iebilst pret to. Rakstiet man uz ' . $CONTACT . '. Jums ir arī tiesības iesniegt sūdzību uzraudzības iestādei: Somijā Tietosuojavaltuutetun toimisto (tietosuoja.fi), Latvijā Datu valsts inspekcija (dvi.gov.lv).',
  ],
  'en' => [
    'title'   => 'Privacy policy — Manalas Dungeon',
    'desc'    => 'What data manalasdungeon.lv processes and why. The site uses no tracking cookies.',
    'eyebrow' => 'manalasdungeon.lv',
    'h1'      => 'Privacy policy',
    'lead'    => 'This is a personal website. I collect as little data as possible and never sell it. The site uses no tracking cookies and no external analytics services.',
    'updated' => 'Updated',
    'back'    => koti_teksti('en'),
    'sections' => [
      ['Controller', [
        'The data controller is Marko Nakari, Heinola, Finland. Contact: ' . $CONTACT . '.',
      ]],
      ['Visitor statistics (without cookies)', [
        'The site counts page views itself — without cookies and without external services. When you open a page, your browser sends my server only the page address and language. All that is stored is a number: how many times the page was viewed that day. A few clicks are counted the same way (for example, which link on the links page was opened).',
        'No IP address, browser or device details or identifier are stored, so the statistics cannot be linked to any person and are not personal data. The daily counts are kept for 2 years.',
        'To see how fast the site is on real devices, your browser also sends four loading times when you leave a page (Core Web Vitals: LCP, INP, CLS and TTFB) together with the page address. Of the screen width only “phone” or “desktop” is stored, plus whether the page’s styles came from the browser cache (first or returning visit). These measurements cannot be linked to you either, and they are deleted after 90 days. The summary is shown on the /statuss page.',
        'Until November 2026 the site used Google Analytics (only with your consent). It has been removed; if your browser still has its cookies, the site deletes them on your next visit.',
      ]],
      ['Feedback form', [
        'If you send feedback, your name, message and (if you give it) email address are sent to my email. They are not published or stored in a database. I keep the email only as long as needed to reply.',
        'To protect the form from spam, a hash of your IP address is kept for 24 hours. It is calculated with a secret key, so the IP address cannot be recovered from it.',
      ]],
      ['Guestbook', [
        'The guestbook stores your name, message and (if you give it) a link. An entry is published only after I approve it. For spam protection, a hash of your IP address (calculated with a secret key) is stored with the entry for 24 hours and then deleted.',
        'If you would like your entry corrected or deleted, write to me.',
      ]],
      ['Server logs and security', [
        'The hosting provider nano.lv keeps technical data (IP address, time, page, browser) in its server logs to run and secure the site. If a browser blocks one of the site’s scripts, it sends a technical security report (the page and the blocked address). The legal basis is legitimate interest in the site’s security and operation.',
      ]],
    ],
    'cookies_h'  => 'Cookies and browser storage',
    'cookies_th' => ['Name', 'Purpose', 'Kept for'],
    'cookies' => [
      ['PHPSESSID', 'Form protection (feedback, guestbook), necessary', 'until the browser closes'],
      ['lv18_seen, samhain_seen', 'A holiday greeting on the home page is shown only once', '1 day'],
      ['zina_seen_ts', 'The new-post badge on the home page disappears once you have read the news (browser storage, not a cookie)', 'until deleted'],
      ['kartite_…', 'A holiday card on the home page stays closed once you close it (browser storage, not a cookie)', 'until deleted'],
    ],
    'rights_h' => 'Your rights',
    'rights'   => 'You have the right to access, correct or delete your data, and to restrict or object to its processing. Write to me at ' . $CONTACT . '. You may also lodge a complaint with a supervisory authority: in Finland the Data Protection Ombudsman (tietosuoja.fi), in Latvia the Data State Inspectorate (dvi.gov.lv).',
  ],
  'fi' => [
    'title'   => 'Tietosuojaseloste — Manalas Dungeon',
    'desc'    => 'Mitä tietoja manalasdungeon.lv käsittelee ja miksi. Sivusto ei käytä seurantaevästeitä.',
    'eyebrow' => 'manalasdungeon.lv',
    'h1'      => 'Tietosuojaseloste',
    'lead'    => 'Tämä on henkilökohtainen sivusto. Kerään mahdollisimman vähän tietoja enkä koskaan myy niitä. Sivusto ei käytä seurantaevästeitä eikä ulkoisia analytiikkapalveluja.',
    'updated' => 'Päivitetty',
    'back'    => koti_teksti('fi'),
    'sections' => [
      ['Rekisterinpitäjä', [
        'Rekisterinpitäjä on Marko Nakari, Heinola. Yhteys: ' . $CONTACT . '.',
      ]],
      ['Kävijätilastot (ilman evästeitä)', [
        'Sivusto laskee sivujen katselut itse — ilman evästeitä ja ilman ulkoisia palveluja. Kun avaat sivun, selain lähettää palvelimelleni vain sivun osoitteen ja kielen. Tallennetaan vain luku: kuinka monta kertaa sivua katsottiin kyseisenä päivänä. Samoin lasketaan muutama klikkaus (esimerkiksi mikä linkkisivun linkki avattiin).',
        'IP-osoitetta, selaimen tai laitteen tietoja tai mitään tunnistetta ei tallenneta, joten tilastoa ei voi yhdistää kehenkään, eikä se sisällä henkilötietoja. Päiväkohtaiset luvut säilytetään 2 vuotta.',
        'Jotta näen, kuinka nopeasti sivusto toimii oikeilla laitteilla, selain lähettää sivulta poistuessasi myös neljä latausaikaa (Core Web Vitals: LCP, INP, CLS ja TTFB) sekä sivun osoitteen. Näytön leveydestä tallennetaan vain ”puhelin” tai ”tietokone”, sekä se, tulivatko sivun tyylit selaimen välimuistista (ensi- vai paluukäynti). Näitäkään mittauksia ei voi yhdistää sinuun, ja ne poistetaan 90 päivän jälkeen. Yhteenveto näkyy sivulla /statuss.',
        'Marraskuuhun 2026 asti sivusto käytti Google Analyticsia (vain suostumuksellasi). Se on poistettu; jos selaimessasi on vielä sen evästeitä, sivusto poistaa ne seuraavalla käynnilläsi.',
      ]],
      ['Palautelomake', [
        'Jos lähetät palautetta, nimesi, viestisi ja (jos annat sen) sähköpostiosoitteesi lähetetään sähköpostiini. Niitä ei julkaista eikä tallenneta tietokantaan. Säilytän viestin vain niin kauan kuin vastaaminen vaatii.',
        'Roskapostin estämiseksi IP-osoitteesi tiiviste säilytetään 24 tuntia. Se lasketaan salaisella avaimella, joten IP-osoitetta ei voi palauttaa siitä.',
      ]],
      ['Vieraskirja', [
        'Vieraskirjaan tallennetaan nimesi, viestisi ja (jos annat sen) linkki. Merkintä julkaistaan vasta, kun olen hyväksynyt sen. Roskapostin estämiseksi merkinnän yhteyteen tallennetaan 24 tunniksi IP-osoitteen tiiviste (laskettu salaisella avaimella), joka sen jälkeen poistetaan.',
        'Jos haluat merkintäsi korjattavan tai poistettavan, kirjoita minulle.',
      ]],
      ['Palvelinlokit ja tietoturva', [
        'Palveluntarjoaja nano.lv tallentaa palvelinlokeihin teknisiä tietoja (IP-osoite, aika, sivu, selain) sivuston toimintaa ja tietoturvaa varten. Jos selain estää jonkin sivuston skriptin, se lähettää teknisen tietoturvailmoituksen (sivu ja estetty osoite). Oikeusperuste on oikeutettu etu eli sivuston tietoturva ja toiminta.',
      ]],
    ],
    'cookies_h'  => 'Evästeet ja selaimen tallennustila',
    'cookies_th' => ['Nimi', 'Tarkoitus', 'Säilytysaika'],
    'cookies' => [
      ['PHPSESSID', 'Lomakkeiden suojaus (palaute, vieraskirja), välttämätön', 'kunnes selain suljetaan'],
      ['lv18_seen, samhain_seen', 'Etusivun juhlapäivätervehdys näytetään vain kerran', '1 päivä'],
      ['zina_seen_ts', 'Etusivun uutismerkki katoaa, kun olet lukenut uutiset (selaimen tallennustila, ei eväste)', 'kunnes poistetaan'],
      ['kartite_…', 'Suljettu juhlakortti ei enää näy etusivulla (selaimen tallennustila, ei eväste)', 'kunnes poistetaan'],
    ],
    'rights_h' => 'Oikeutesi',
    'rights'   => 'Sinulla on oikeus saada pääsy tietoihisi, korjata tai poistaa ne, rajoittaa niiden käsittelyä ja vastustaa sitä. Kirjoita osoitteeseen ' . $CONTACT . '. Voit myös tehdä valituksen valvontaviranomaiselle: Suomessa tietosuojavaltuutetun toimisto (tietosuoja.fi), Latviassa Datu valsts inspekcija (dvi.gov.lv).',
  ],
];
$T = $TT[$lang];
$updated = (new DateTimeImmutable(PR_UPDATED))->format('d.m.Y');
$home = page_url('', $lang);
?>
<!DOCTYPE html>
<html lang="<?= h($lang) ?>">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<?= head_analytics('') ?>
<title><?= h($T['title']) ?></title>
<meta name="description" content="<?= h($T['desc']) ?>">
<meta name="robots" content="index, follow">
<?= teemavari() ?>
<?= head_alternates('pr_url', $lang, '') ?><meta property="og:type" content="website">
<meta property="og:site_name" content="Manalas Dungeon">
<meta property="og:title" content="<?= h($T['title']) ?>">
<meta property="og:description" content="<?= h($T['desc']) ?>">
<meta property="og:url" content="<?= h(pr_url($lang)) ?>">
<meta property="og:locale" content="<?= h(['lv' => 'lv_LV', 'en' => 'en_US', 'fi' => 'fi_FI'][$lang]) ?>">
<?= jakokuva_tagit(jakokuva_url('koti', $lang), $T['title']) ?>
<?= sivu_ld('WebPage', $T['h1'], $T['desc'], pr_url($lang), $lang) ?>
<?= head_fonts('playfair-display-latin-wght-normal.woff2', '') ?>
<link rel="stylesheet" href="/<?= h(asset('privatums.css')) ?>">
</head>
<body>
<?= ohituslinkki($lang) ?>
  <div class="pr-band" aria-hidden="true"></div>

  <nav class="pr-top" aria-label="<?= h($T['h1']) ?>">
    <?= takaisin_linkki($home, $T['back'], 'vaalea', 'pr-back', false) ?>
    <?= kielivalitsin($lang, 'pr_url', 'vaalea', 'pr-lang', 'div') ?>
  </nav>

  <main id="sisalto" tabindex="-1" class="pr-main">
    <p class="pr-eyebrow"><?= h($T['eyebrow']) ?></p>
    <h1><?= h($T['h1']) ?></h1>
    <p class="pr-lead"><?= h($T['lead']) ?></p>
    <p class="pr-meta"><?= h($T['updated']) ?> <time datetime="<?= PR_UPDATED ?>"><?= h($updated) ?></time></p>

    <?php foreach ($T['sections'] as [$head, $paras]): ?>
    <section class="pr-sec">
      <h2><?= h($head) ?></h2>
      <?php foreach ($paras as $p): ?><p><?= h($p) ?></p><?php endforeach; ?>
    </section>
    <?php endforeach; ?>

    <section class="pr-sec" id="evasteet">
      <h2 id="pr-evasteet-otsikko"><?= h($T['cookies_h']) ?></h2>
      <div class="pr-table-wrap" tabindex="0" role="region" aria-labelledby="pr-evasteet-otsikko">
        <table class="pr-table">
          <thead><tr><?php foreach ($T['cookies_th'] as $th): ?><th scope="col"><?= h($th) ?></th><?php endforeach; ?></tr></thead>
          <tbody>
          <?php foreach ($T['cookies'] as [$n, $why, $keep]): ?>
            <tr><td><code><?= h($n) ?></code></td><td><?= h($why) ?></td><td><?= h($keep) ?></td></tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </section>

    <section class="pr-sec">
      <h2><?= h($T['rights_h']) ?></h2>
      <p><?= h($T['rights']) ?></p>
    </section>

  </main>
  <?= alatunniste($lang, 'vaalea', 'pr-foot') ?>
</body>
</html>
