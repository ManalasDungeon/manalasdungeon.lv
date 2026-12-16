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
             'stones' => ['start' => 'Kods GitHub ar automātiskiem testiem', 'phpunit' => 'PHPUnit un PHPStan',
                          'zap' => 'OWASP ZAP drošības skenēšana', 'python' => 'Pirmais Python fona darbs (laikapstākļi)',
                          'gallery' => 'Foto galerija repozitorijā', 'monitor' => 'Ārējā uzraudzība'],
             'per_day' => 'Izmaiņas dienā', 'stones_title' => 'Pagrieziena punkti',
             'cap' => 'Koda rindas pēc valodas (pievienotās − dzēstās rindas no git vēstures). Fonti, licences un attēli nav ieskaitīti.',
             'aria' => 'Projekta izaugsme no %s līdz %s: %s koda rindas, %d izmaiņas'],
    'en' => ['lead' => 'How the project grew after it moved into version control — data from the git history, refreshed on every deploy.',
             'stats' => ['commits' => 'commits', 'days' => 'active days', 'code' => 'lines of code', 'tests' => 'share of test code'],
             'cats' => ['PHP' => 'PHP', 'CSS' => 'CSS', 'JS' => 'JavaScript', 'Python' => 'Python', 'other' => 'Other', 'tests' => 'Tests'],
             'stones' => ['start' => 'Code on GitHub with automated tests', 'phpunit' => 'PHPUnit and PHPStan',
                          'zap' => 'OWASP ZAP security scan', 'python' => 'First Python background job (weather)',
                          'gallery' => 'Photo gallery in the repository', 'monitor' => 'External monitoring'],
             'per_day' => 'Commits per day', 'stones_title' => 'Milestones',
             'cap' => 'Lines of code by language (lines added − removed, from the git history). Fonts, licences and images are not counted.',
             'aria' => 'Project growth from %s to %s: %s lines of code, %d commits'],
    'fi' => ['lead' => 'Miten projekti on kasvanut versionhallintaan siirtymisen jälkeen — tiedot git-historiasta, päivittyvät jokaisella julkaisulla.',
             'stats' => ['commits' => 'committia', 'days' => 'aktiivista päivää', 'code' => 'koodiriviä', 'tests' => 'testikoodin osuus'],
             'cats' => ['PHP' => 'PHP', 'CSS' => 'CSS', 'JS' => 'JavaScript', 'Python' => 'Python', 'other' => 'Muut', 'tests' => 'Testit'],
             'stones' => ['start' => 'Koodi GitHubiin automaattisine testeineen', 'phpunit' => 'PHPUnit ja PHPStan',
                          'zap' => 'OWASP ZAP -tietoturvaskannaus', 'python' => 'Ensimmäinen Python-taustatyö (sää)',
                          'gallery' => 'Valokuvagalleria repoon', 'monitor' => 'Ulkoinen valvonta'],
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
    $k_stones[$m['date']][] = ['no' => $k_no, 'label' => $kt['stones'][$m['key']]];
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
        <svg class="ar-growth__svg" viewBox="0 0 760 350" role="img"
             aria-label="<?= h(sprintf($kt['aria'], $k_date((string) $k_days[0]['date'], true), $k_date((string) $k_last['date'], true), $k_fmt($k_code + $k_tests), (int) ($kg['commits'] ?? 0))) ?>">
          <defs><clipPath id="ar-growth-clip"><rect class="ar-growth__wipe" x="<?= $X0 ?>" y="0" width="<?= $X1 - $X0 + 2 ?>" height="350"/></clipPath></defs>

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

          <?php foreach ($k_stones as $date => $items): $x = $kx($k_index[$date]); ?>
          <g class="ar-growth__stone">
            <line x1="<?= $x ?>" x2="<?= $x ?>" y1="<?= $YT - 6 ?>" y2="<?= $CB ?>"/>
            <?php $lbl = implode('·', array_column($items, 'no')); $w = 16 + 9 * (strlen($lbl) - 1); ?>
            <rect x="<?= $x - $w / 2 ?>" y="<?= $YT - 20 ?>" width="<?= $w ?>" height="16" rx="8"/>
            <text x="<?= $x ?>" y="<?= $YT - 8.5 ?>"><?= h($lbl) ?></text>
          </g>
          <?php endforeach; ?>

          <?php foreach ($k_days as $i => $d): if ($i % $k_tick !== 0 && $i !== $k_n - 1) { continue; }
              if ($i !== $k_n - 1 && $k_n - 1 - $i < $k_tick / 2) { continue; } ?>
          <text class="ar-growth__xlab" x="<?= $kx($i) ?>" y="<?= $CB + 18 ?>"><?= h($k_date((string) $d['date'])) ?></text>
          <?php endforeach; ?>
        </svg>
        </div>
        <figcaption>
          <ul class="ar-growth__legend">
            <?php foreach (array_reverse($k_order) as $c): ?>
            <li><i class="ar-growth__key ar-growth__key--<?= h(strtolower($c)) ?>"></i><?= h($kt['cats'][$c]) ?>
              <b><?= h($k_fmt((int) ($k_last[$c] ?? 0))) ?></b></li>
            <?php endforeach; ?>
          </ul>
          <span><?= h($kt['cap']) ?></span>
        </figcaption>
      </figure>

      <?php if ($k_stones): ?>
      <h3 class="ar-h3"><?= h($kt['stones_title']) ?></h3>
      <ol class="ar-stones" data-reveal>
        <?php foreach ($k_stones as $date => $items): foreach ($items as $it): ?>
        <li><span class="ar-stones__no"><?= $it['no'] ?></span><time datetime="<?= h($date) ?>"><?= h($k_date($date, true)) ?></time><?= h($it['label']) ?></li>
        <?php endforeach; endforeach; ?>
      </ol>
      <?php endif; ?>
    </section>
