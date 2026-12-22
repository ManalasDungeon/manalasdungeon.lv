<?php
/**
 * Arkkitehtuurisivun Kasvu-osio: koodirivit kielittäin pinottuna aluekaaviona, commitit päivittäin
 * ja virstanpylväät. Data: data/kasvu.json (scripts/kasvu.py ajetaan jokaisessa julkaisussa).
 * Kaavio on palvelimella piirretty inline-SVG (ei kirjastoja); piirtyy auki kun osio tulee näkyviin.
 * Käyttö: include arhitektura.php:n <main>-osassa ($lang, $T, h() ja kasvu_data() käytettävissä).
 */

$kg = kasvu_data();
if (!$kg) { return; }

$kl = (isset($lang) && in_array($lang, ['lv', 'en', 'fi'], true)) ? $lang : 'lv';
$KT = [
    'lv' => ['lead' => 'Kā projekts auga kopš tas nonāca versiju kontrolē — dati no git vēstures, atjaunojas ar katru publicēšanu.',
             'stats' => ['commits' => 'izmaiņas (commit)', 'days' => 'aktīvas dienas', 'code' => 'koda rindas', 'tests' => 'testu koda daļa'],
             'cats' => ['PHP' => 'PHP', 'CSS' => 'CSS', 'JS' => 'JavaScript', 'Python' => 'Python', 'other' => 'Citi', 'tests' => 'Testi'],
             'stones' => ['start' => 'Kods GitHub: passkey administrēšana un automātiskie testi', 'phpunit' => 'PHPUnit un PHPStan',
                          'zap' => 'OWASP ZAP drošības skenēšana', 'python' => 'Pirmais Python fona darbs (laikapstākļi)',
                          'gallery' => 'Foto galerija repozitorijā', 'monitor' => 'Ārējā uzraudzība',
                          'phpstan6' => 'PHPStan 6. līmenis', 'status' => 'Statusa panelis /statuss', 'api' => 'Publisks JSON API',
                          'vitals' => 'Core Web Vitals', 'tests500' => 'Vairāk nekā 500 automātisko testu'],
             'desc' => ['start' => 'Vietne tika pārnesta versiju kontrolē. Administrēšana jau no sākuma bija pieejama tikai ar passkey, un katrs push palaida pārlūka testus GitHub Actions.',
                        'phpunit' => 'PHP funkcijām vienībtesti (arī passkey kriptogrāfija ar īstu atslēgu pāri) un statiskā analīze CI.',
                        'zap' => 'Katra publicēšana tiek skenēta ar OWASP ZAP pret testa kopiju; brīdinājums aptur palaišanu.',
                        'python' => 'Pirmais servera fona darbs: Python reizi stundā ielādē laikapstākļu datus JSON failā, ko lapa tikai lasa.',
                        'gallery' => 'Foto galerija ar administrēšanu repozitorijā; pieteikšanās ar to pašu passkey.',
                        'monitor' => 'GitHub Actions ik pusstundu pārbauda vietni no ārpuses un sūta brīdinājumu e-pastā.',
                        'phpstan6' => 'Visām funkcijām parametru un atgriežamo vērtību tipi; analīze pastiprināta līdz 6. līmenim.',
                        'status' => 'Servera un vietnes stāvoklis tiešraidē: pieejamība, atbildes laiki, resursi, plānotie darbi un drošība.',
                        'api' => '/api/v1: statuss, kvalitāte, laikapstākļi un ziņas kā atvērts interfeiss ar OpenAPI aprakstu.',
                        'vitals' => 'Īsto apmeklētāju ielādes ātrums, reakcija un izkārtojuma stabilitāte tiek mērīta bez sīkdatnēm.',
                        'tests500' => 'Pārlūka, PHPUnit, Python un galerijas testi kopā — vairāk nekā 500 katrā publicēšanā.'],
             'card_lines' => '%s koda rindas · %s testu koda rindas', 'close' => 'Aizvērt',
             'hint' => 'Pieskarieties numuram, lai redzētu, kas toreiz notika.', 'stone_aria' => 'Pagrieziena punkts %s: %s',
             'per_day' => 'Izmaiņas dienā', 'stones_title' => 'Pagrieziena punkti',
             'cap' => 'Koda rindas pēc valodas (pievienotās − dzēstās rindas no git vēstures). Fonti, licences un attēli nav ieskaitīti.',
             'aria' => 'Projekta izaugsme no %s līdz %s: %s koda rindas, %d izmaiņas'],
    'en' => ['lead' => 'How the project grew after it moved into version control — data from the git history, refreshed on every deploy.',
             'stats' => ['commits' => 'commits', 'days' => 'active days', 'code' => 'lines of code', 'tests' => 'share of test code'],
             'cats' => ['PHP' => 'PHP', 'CSS' => 'CSS', 'JS' => 'JavaScript', 'Python' => 'Python', 'other' => 'Other', 'tests' => 'Tests'],
             'stones' => ['start' => 'Code on GitHub: passkey-only admin and automated tests', 'phpunit' => 'PHPUnit and PHPStan',
                          'zap' => 'OWASP ZAP security scan', 'python' => 'First Python background job (weather)',
                          'gallery' => 'Photo gallery in the repository', 'monitor' => 'External monitoring',
                          'phpstan6' => 'PHPStan level 6', 'status' => 'Status panel /statuss', 'api' => 'Public JSON API',
                          'vitals' => 'Core Web Vitals', 'tests500' => 'More than 500 automated tests'],
             'desc' => ['start' => 'The site moved into version control. The admin was passkey-only from the start, and every push ran the browser tests in GitHub Actions.',
                        'phpunit' => 'Unit tests for the PHP functions (including passkey cryptography with a real key pair) and static analysis in CI.',
                        'zap' => 'Every deploy is scanned with OWASP ZAP against a test copy; a warning fails the run.',
                        'python' => 'The first server background job: Python fetches weather data every hour into a JSON file that the page only reads.',
                        'gallery' => 'The photo gallery and its admin moved into the repository; sign-in with the same passkey.',
                        'monitor' => 'GitHub Actions checks the site from outside every half hour and sends an email alert.',
                        'phpstan6' => 'Parameter and return types for every function; the analysis was tightened to level 6.',
                        'status' => 'Live server and site status: availability, response times, resources, scheduled jobs and security.',
                        'api' => '/api/v1: status, quality, weather and news as an open interface with an OpenAPI description.',
                        'vitals' => 'Real visitors’ loading speed, responsiveness and layout stability, measured without cookies.',
                        'tests500' => 'Browser, PHPUnit, Python and gallery tests together — more than 500 on every deploy.'],
             'card_lines' => '%s lines of code · %s lines of test code', 'close' => 'Close',
             'hint' => 'Tap a number to see what happened then.', 'stone_aria' => 'Milestone %s: %s',
             'per_day' => 'Commits per day', 'stones_title' => 'Milestones',
             'cap' => 'Lines of code by language (lines added − removed, from the git history). Fonts, licences and images are not counted.',
             'aria' => 'Project growth from %s to %s: %s lines of code, %d commits'],
    'fi' => ['lead' => 'Miten projekti on kasvanut versionhallintaan siirtymisen jälkeen — tiedot git-historiasta, päivittyvät jokaisella julkaisulla.',
             'stats' => ['commits' => 'committia', 'days' => 'aktiivista päivää', 'code' => 'koodiriviä', 'tests' => 'testikoodin osuus'],
             'cats' => ['PHP' => 'PHP', 'CSS' => 'CSS', 'JS' => 'JavaScript', 'Python' => 'Python', 'other' => 'Muut', 'tests' => 'Testit'],
             'stones' => ['start' => 'Koodi GitHubiin: passkey-ylläpito ja automaattiset testit', 'phpunit' => 'PHPUnit ja PHPStan',
                          'zap' => 'OWASP ZAP -tietoturvaskannaus', 'python' => 'Ensimmäinen Python-taustatyö (sää)',
                          'gallery' => 'Valokuvagalleria repoon', 'monitor' => 'Ulkoinen valvonta',
                          'phpstan6' => 'PHPStan taso 6', 'status' => 'Tilapaneeli /statuss', 'api' => 'Julkinen JSON-API',
                          'vitals' => 'Core Web Vitals', 'tests500' => 'Yli 500 automaattista testiä'],
             'desc' => ['start' => 'Sivusto siirtyi versionhallintaan. Ylläpito oli alusta asti pelkän passkeyn takana, ja jokainen push ajoi selaintestit GitHub Actionsissa.',
                        'phpunit' => 'PHP-funktioille yksikkötestit (myös passkey-kryptografia oikealla avainparilla) ja staattinen analyysi CI:hin.',
                        'zap' => 'Jokainen julkaisu skannataan OWASP ZAPilla testikopiota vastaan; varoitus kaataa ajon.',
                        'python' => 'Ensimmäinen palvelimen taustatyö: Python hakee säädatan kerran tunnissa JSON-tiedostoon, jota sivu vain lukee.',
                        'gallery' => 'Valokuvagalleria ylläpitoineen repoon; kirjautuminen samalla passkeyllä.',
                        'monitor' => 'GitHub Actions tarkistaa sivuston ulkopuolelta puolen tunnin välein ja hälyttää sähköpostiin.',
                        'phpstan6' => 'Kaikille funktioille parametri- ja paluutyypit; analyysi tiukennettiin tasolle 6.',
                        'status' => 'Palvelimen ja sivuston tila suorana: saatavuus, vasteajat, resurssit, ajastetut työt ja tietoturva.',
                        'api' => '/api/v1: tila, laatu, sää ja uutiset avoimena rajapintana OpenAPI-kuvauksineen.',
                        'vitals' => 'Oikeiden kävijöiden latausnopeus, reagointi ja asettelun vakaus mitataan ilman evästeitä.',
                        'tests500' => 'Selain-, PHPUnit-, Python- ja galleriatestejä yhteensä yli 500 jokaisessa julkaisussa.'],
             'card_lines' => 'Koodia %s riviä · testikoodia %s riviä', 'close' => 'Sulje',
             'hint' => 'Napauta numeroa nähdäksesi, mitä silloin tapahtui.', 'stone_aria' => 'Virstanpylväs %s: %s',
             'per_day' => 'Committeja päivässä', 'stones_title' => 'Virstanpylväät',
             'cap' => 'Koodirivit kielittäin (lisätyt − poistetut rivit git-historiasta). Fontteja, lisenssejä ja kuvia ei lasketa.',
             'aria' => 'Projektin kasvu %s–%s: %s koodiriviä, %d committia'],
];
$kt = $KT[$kl];
$k_fmt = static fn(int $n): string => number_format($n, 0, '', $kl === 'en' ? ',' : "\u{00A0}");
$k_date = static function (string $iso, bool $year = false): string {
    $d = DateTime::createFromFormat('!Y-m-d', $iso);
    return $d ? $d->format($year ? 'd.m.Y' : 'd.m.') : '';
};

// Pinojärjestys alhaalta ylös; testit ylimpänä omalla värillään
$k_order = ['PHP', 'CSS', 'JS', 'Python', 'other', 'tests'];
$k_days = array_values(array_filter($kg['days'], fn($d) => is_array($d) && isset($d['date'])));
$k_n = count($k_days);
if ($k_n < 2) { return; }

// Mittakaava: x päivittäin, y koko pino; asteikko pyöristetään 5 000 riviin
$X0 = 58; $X1 = 742; $YT = 26; $YB = 246; $CB = 312; $CH = 42;
$k_max = 1;
$k_cmax = 1;
foreach ($k_days as $d) {
    $sum = 0;
    foreach ($k_order as $c) { $sum += max(0, (int) ($d[$c] ?? 0)); }
    $k_max = max($k_max, $sum);
    $k_cmax = max($k_cmax, (int) ($d['commits'] ?? 0));
}
$k_step = $k_max > 20000 ? 5000 : ($k_max > 8000 ? 2000 : 1000);
$k_top = (int) (ceil($k_max / $k_step) * $k_step);
$kx = static fn(int $i): float => round($X0 + $i * ($X1 - $X0) / ($k_n - 1), 1);
$ky = static fn(float $v): float => round($YB - $v / $k_top * ($YB - $YT), 1);

// Pinotut alueet: jokaisen kerroksen yläreuna eteenpäin, alareuna takaisin
$k_paths = [];
$k_below = array_fill(0, $k_n, 0.0);
foreach ($k_order as $c) {
    $top = [];
    foreach ($k_days as $i => $d) { $top[$i] = $k_below[$i] + max(0, (int) ($d[$c] ?? 0)); }
    $pts = [];
    foreach ($top as $i => $v) { $pts[] = $kx($i) . ',' . $ky($v); }
    for ($i = $k_n - 1; $i >= 0; $i--) { $pts[] = $kx($i) . ',' . $ky($k_below[$i]); }
    $k_paths[$c] = 'M' . implode(' L', $pts) . ' Z';
    $k_below = $top;
}

// Virstanpylväät päivittäin ryhmiteltyinä (sama päivä = yksi merkki useammalla numerolla)
$k_index = [];
foreach ($k_days as $i => $d) { $k_index[(string) $d['date']] = $i; }
$k_stones = [];
$k_no = 0;
foreach (is_array($kg['milestones'] ?? null) ? $kg['milestones'] : [] as $m) {
    if (!is_array($m) || !isset($m['key'], $m['date'], $kt['stones'][$m['key']], $k_index[$m['date']])) { continue; }
    $k_no++;
    $k_stones[$m['date']][] = ['no' => $k_no, 'label' => $kt['stones'][$m['key']], 'desc' => $kt['desc'][$m['key']]];
}

$k_last = end($k_days);
$k_code = (int) ($kg['code_lines'] ?? 0);
$k_tests = (int) ($kg['test_lines'] ?? 0);
$k_share = ($k_code + $k_tests) > 0 ? round(100 * $k_tests / ($k_code + $k_tests)) : 0;
$k_tick = max(1, (int) ceil($k_n / 6));            // päivämäärät x-akselille noin kuuden välein
?>
    <section class="ar-sec" id="growth">
      <h2 class="pf-h2"><?= h($T['nav']['growth'] ?? 'Kasvu') ?></h2>
      <p class="pf-section__lead"><?= h($kt['lead']) ?></p>

      <div class="ar-gstats" data-reveal>
        <div><b data-count="<?= (int) ($kg['commits'] ?? 0) ?>"><?= (int) ($kg['commits'] ?? 0) ?></b><span><?= h($kt['stats']['commits']) ?></span></div>
        <div><b><?= (int) ($kg['active_days'] ?? 0) ?></b><span><?= h($kt['stats']['days']) ?></span></div>
        <div><b><?= h($k_fmt($k_code)) ?></b><span><?= h($kt['stats']['code']) ?></span></div>
        <div><b><?= $k_share ?> %</b><span><?= h($kt['stats']['tests']) ?></span></div>
      </div>

      <figure class="ar-fig ar-growth" data-reveal>
        <div class="ar-fig__scroll">
        <svg class="ar-growth__svg" viewBox="0 0 760 350" role="group"
             aria-label="<?= h(sprintf($kt['aria'], $k_date((string) $k_days[0]['date'], true), $k_date((string) $k_last['date'], true), $k_fmt($k_code + $k_tests), (int) ($kg['commits'] ?? 0))) ?>">
          <defs><clipPath id="ar-growth-clip"><rect class="ar-growth__wipe" x="<?= $X0 ?>" y="0" width="<?= $X1 - $X0 + 2 ?>" height="350"/></clipPath></defs>
          <g aria-hidden="true">

          <?php for ($v = 0; $v <= $k_top; $v += $k_step): $y = $ky($v); ?>
          <line class="ar-growth__grid" x1="<?= $X0 ?>" x2="<?= $X1 ?>" y1="<?= $y ?>" y2="<?= $y ?>"/>
          <text class="ar-growth__ylab" x="<?= $X0 - 8 ?>" y="<?= $y + 4 ?>"><?= h($v >= 1000 ? ($v / 1000) . 'k' : (string) $v) ?></text>
          <?php endfor; ?>

          <g clip-path="url(#ar-growth-clip)">
            <?php foreach ($k_order as $c): ?>
            <path class="ar-growth__area ar-growth__area--<?= h(strtolower($c)) ?>" d="<?= $k_paths[$c] ?>"/>
            <?php endforeach; ?>
            <?php foreach ($k_days as $i => $d): $cn = (int) ($d['commits'] ?? 0); if ($cn <= 0) { continue; }
                $bw = max(3.0, ($X1 - $X0) / $k_n * 0.6); $bh = round($cn / $k_cmax * $CH, 1); ?>
            <rect class="ar-growth__bar" x="<?= round($kx($i) - $bw / 2, 1) ?>" y="<?= $CB - $bh ?>" width="<?= round($bw, 1) ?>" height="<?= $bh ?>" rx="1.5"><title><?= h($k_date((string) $d['date'])) ?>: <?= $cn ?></title></rect>
            <?php endforeach; ?>
          </g>
          <line class="ar-growth__base" x1="<?= $X0 ?>" x2="<?= $X1 ?>" y1="<?= $CB ?>" y2="<?= $CB ?>"/>
          <text class="ar-growth__band" x="<?= $X0 ?>" y="<?= $CB - $CH - 6 ?>"><?= h($kt['per_day']) ?></text>

          </g>
          <?php /* Lähekkäiset merkit porrastetaan riveihin, jotteivät numerot mene päällekkäin */
              $k_rivit = []; $k_paikat = [];
              foreach ($k_stones as $date => $items) {
                  $x = $kx($k_index[$date]); $lbl = implode('·', array_column($items, 'no'));
                  $w = 8 + 7 * mb_strlen($lbl);
                  $hw = max($w + 6, 30);   // osuma-alue vähintään 24 px myös puhelimessa (WCAG 2.5.8), ei päällekkäin naapurin kanssa
                  $rivi = 0;
                  while (isset($k_rivit[$rivi]) && $k_rivit[$rivi] > $x - $hw / 2) { $rivi++; }
                  $k_rivit[$rivi] = $x + $hw / 2;
                  $k_paikat[$date] = [$x, $lbl, $w, $YT - 20 + $rivi * 19, $hw];
              } ?>
          <?php foreach ($k_stones as $date => $items): [$x, $lbl, $w, $py, $hw] = $k_paikat[$date];
              $nos = implode(', ', array_column($items, 'no')); ?>
          <g class="ar-growth__stone" tabindex="0" role="button" aria-expanded="false" aria-controls="ar-stone-<?= h($date) ?>"
             data-stone="<?= h($date) ?>" aria-label="<?= h(sprintf($kt['stone_aria'], $nos, implode(' · ', array_column($items, 'label')))) ?>">
            <rect class="ar-growth__hit" x="<?= $x - $hw / 2 ?>" y="<?= $py - 3 ?>" width="<?= $hw ?>" height="22"/>
            <line x1="<?= $x ?>" x2="<?= $x ?>" y1="<?= $py + 16 ?>" y2="<?= $CB ?>"/>
            <rect x="<?= $x - $w / 2 ?>" y="<?= $py ?>" width="<?= $w ?>" height="16" rx="8"/>
            <text x="<?= $x ?>" y="<?= $py + 11.5 ?>"><?= h($lbl) ?></text>
          </g>
          <?php endforeach; ?>

          <g aria-hidden="true">
          <?php foreach ($k_days as $i => $d): if ($i % $k_tick !== 0 && $i !== $k_n - 1) { continue; }
              if ($i !== $k_n - 1 && $k_n - 1 - $i < $k_tick / 2) { continue; } ?>
          <text class="ar-growth__xlab" x="<?= $kx($i) ?>" y="<?= $CB + 18 ?>"><?= h($k_date((string) $d['date'])) ?></text>
          <?php endforeach; ?>
          </g>
        </svg>
        </div>
        <?php foreach ($k_stones as $date => $items): $kd = $k_days[$k_index[$date]];
            $kc = 0; foreach ($k_order as $c) { if ($c !== 'tests') { $kc += (int) ($kd[$c] ?? 0); } } ?>
        <div class="ar-stone-card" id="ar-stone-<?= h($date) ?>" role="dialog" aria-label="<?= h($k_date($date, true)) ?>" hidden>
          <button type="button" class="ar-stone-card__x" aria-label="<?= h($kt['close']) ?>">×</button>
          <time datetime="<?= h($date) ?>"><?= h($k_date($date, true)) ?></time>
          <?php foreach ($items as $it): ?>
          <h4><span class="ar-stones__no"><?= $it['no'] ?></span><?= h($it['label']) ?></h4>
          <p><?= h($it['desc']) ?></p>
          <?php endforeach; ?>
          <p class="ar-stone-card__lines"><?= h(sprintf($kt['card_lines'], $k_fmt($kc), $k_fmt((int) ($kd['tests'] ?? 0)))) ?></p>
        </div>
        <?php endforeach; ?>
        <figcaption>
          <ul class="ar-growth__legend">
            <?php foreach (array_reverse($k_order) as $c): ?>
            <li><i class="ar-growth__key ar-growth__key--<?= h(strtolower($c)) ?>"></i><?= h($kt['cats'][$c]) ?>
              <b><?= h($k_fmt((int) ($k_last[$c] ?? 0))) ?></b></li>
            <?php endforeach; ?>
          </ul>
          <span><?= h($kt['cap']) ?><?= $k_stones ? ' ' . h($kt['hint']) : '' ?></span>
        </figcaption>
      </figure>

      <?php if ($k_stones): ?>
      <h3 class="ar-h3"><?= h($kt['stones_title']) ?></h3>
      <ol class="ar-stones" data-reveal>
        <?php foreach ($k_stones as $date => $items): foreach ($items as $it): ?>
        <li data-stone="<?= h($date) ?>"><span class="ar-stones__no"><?= $it['no'] ?></span><time datetime="<?= h($date) ?>"><?= h($k_date($date, true)) ?></time><?= h($it['label']) ?></li>
        <?php endforeach; endforeach; ?>
      </ol>
      <?php endif; ?>
    </section>
