<?php
/**
 * Portfolion laatupaneeli: saatavuus 30 päivältä, viimeisin testiajo, Lighthouse ja HTTP Observatory.
 * Data: data/laatu.json (scripts/laatu.py). Puuttuva osa jätetään pois, puuttuva tiedosto koko osion.
 * Käyttö:  <?php include __DIR__ . '/includes/laatu_osio.php'; ?>   ($lang asetettu, laatu.php ladattu)
 */

$lq = laatu_data();
if (!$lq) { return; }

$ql = (isset($lang) && in_array($lang, ['lv', 'en', 'fi'], true)) ? $lang : 'lv';
$QT = [
    'lv' => ['title' => 'Kvalitāte reāllaikā', 'lead' => 'Mērījumi no ārējiem rīkiem — atjaunojas automātiski, bez manuāla darba.',
             'uptime' => 'Darbības laiks 30 dienās', 'up' => 'Darbojas', 'down' => 'Nedarbojas',
             'src_ur' => 'UptimeRobot, pārbaude ik pēc %d min', 'src_gh' => 'GitHub Actions pārbaudes',
             'nodata' => 'nav datu', 'tests' => 'Pēdējā testu palaišana', 'pass' => 'Visi testi izieti',
             'fail' => 'Testi neizdevās', 'kinds' => ['selain' => 'Pārlūka testi', 'phpunit' => 'PHPUnit', 'python' => 'Python', 'galleria' => 'Galerija'],
             'total' => 'Kopā', 'view' => 'Skatīt GitHub', 'lh' => 'Google Lighthouse', 'lh_note' => 'sākumlapa, mobilais',
             'cats' => ['performance' => 'Veiktspēja', 'accessibility' => 'Pieejamība', 'best-practices' => 'Labā prakse', 'seo' => 'SEO'],
             'obs' => 'Drošības galvenes', 'obs_note' => 'MDN HTTP Observatory', 'obs_tests' => '%d/%d testi izieti',
             'report' => 'Atskaite', 'of' => 'no 100', 'status' => 'Servera statuss reāllaikā',
             'ago' => ['now' => 'tikko', 'm' => 'pirms %d min', 'h' => 'pirms %d h', 'd' => 'pirms %d d.']],
    'en' => ['title' => 'Live quality', 'lead' => 'Measured by external tools — refreshed automatically, no manual work.',
             'uptime' => 'Uptime, last 30 days', 'up' => 'Up', 'down' => 'Down',
             'src_ur' => 'UptimeRobot, checked every %d min', 'src_gh' => 'GitHub Actions checks',
             'nodata' => 'no data', 'tests' => 'Latest test run', 'pass' => 'All tests passed',
             'fail' => 'Tests failed', 'kinds' => ['selain' => 'Browser tests', 'phpunit' => 'PHPUnit', 'python' => 'Python', 'galleria' => 'Gallery'],
             'total' => 'Total', 'view' => 'View on GitHub', 'lh' => 'Google Lighthouse', 'lh_note' => 'home page, mobile',
             'cats' => ['performance' => 'Performance', 'accessibility' => 'Accessibility', 'best-practices' => 'Best practices', 'seo' => 'SEO'],
             'obs' => 'Security headers', 'obs_note' => 'MDN HTTP Observatory', 'obs_tests' => '%d/%d tests passed',
             'report' => 'Report', 'of' => 'out of 100', 'status' => 'Live server status',
             'ago' => ['now' => 'just now', 'm' => '%d min ago', 'h' => '%d h ago', 'd' => '%d d ago']],
    'fi' => ['title' => 'Laatu juuri nyt', 'lead' => 'Ulkopuolisten työkalujen mittaamat luvut — päivittyvät automaattisesti, ilman käsityötä.',
             'uptime' => 'Saatavuus 30 päivän ajalta', 'up' => 'Toiminnassa', 'down' => 'Alhaalla',
             'src_ur' => 'UptimeRobot, tarkistus %d min välein', 'src_gh' => 'GitHub Actions -tarkistukset',
             'nodata' => 'ei dataa', 'tests' => 'Viimeisin testiajo', 'pass' => 'Kaikki testit läpi',
             'fail' => 'Testit epäonnistuivat', 'kinds' => ['selain' => 'Selaintestit', 'phpunit' => 'PHPUnit', 'python' => 'Python', 'galleria' => 'Galleria'],
             'total' => 'Yhteensä', 'view' => 'Katso GitHubissa', 'lh' => 'Google Lighthouse', 'lh_note' => 'etusivu, mobiili',
             'cats' => ['performance' => 'Suorituskyky', 'accessibility' => 'Saavutettavuus', 'best-practices' => 'Hyvät käytännöt', 'seo' => 'SEO'],
             'obs' => 'Tietoturvaotsakkeet', 'obs_note' => 'MDN HTTP Observatory', 'obs_tests' => '%d/%d testiä läpi',
             'report' => 'Raportti', 'of' => '/ 100', 'status' => 'Palvelimen tila reaaliajassa',
             'ago' => ['now' => 'juuri nyt', 'm' => '%d min sitten', 'h' => '%d h sitten', 'd' => '%d pv sitten']],
];
$qt = $QT[$ql];
$q_num = static fn(float $v, int $d): string => number_format($v, $d, $ql === 'en' ? '.' : ',', '');
$q_ago = static function ($iso) use ($qt): string {
    try { $t = new DateTimeImmutable((string) $iso); } catch (Exception $e) { return ''; }
    $s = time() - $t->getTimestamp();
    if ($s < 120) { return $qt['ago']['now']; }
    if ($s < 7200) { return sprintf($qt['ago']['m'], intdiv($s, 60)); }
    if ($s < 172800) { return sprintf($qt['ago']['h'], intdiv($s, 3600)); }
    return sprintf($qt['ago']['d'], intdiv($s, 86400));
};
$q_safe_url = static fn($u, string $prefix): ?string => (is_string($u) && str_starts_with($u, $prefix)) ? $u : null;

$up = is_array($lq['uptime'] ?? null) && is_array($lq['uptime']['strip'] ?? null) ? $lq['uptime'] : null;
$tr = is_array($lq['tests'] ?? null) ? $lq['tests'] : null;
$lh = is_array($lq['pagespeed']['pages']['/'] ?? null) ? $lq['pagespeed']['pages']['/'] : null;
$ob = is_array($lq['observatory'] ?? null) && isset($lq['observatory']['grade']) ? $lq['observatory'] : null;
if (!$up && !$tr && !$lh && !$ob) { return; }
?>
<section class="pf-section pf-lq" aria-labelledby="pf-lq-title">
  <h2 class="pf-h2" id="pf-lq-title"><?= h($qt['title']) ?></h2>
  <p class="pf-section__lead"><?= h($qt['lead']) ?></p>

  <?php if ($up): $u_pct = isset($up['pct']) && is_numeric($up['pct']) ? (float) $up['pct'] : null; ?>
  <div class="pf-lq__uptime">
    <div class="pf-lq__uphead">
      <span class="pf-lq__label"><?= h($qt['uptime']) ?></span>
      <span class="pf-lq__big"><?= $u_pct !== null ? h($q_num($u_pct, $u_pct >= 99.995 ? 0 : 2)) . ' %' : '—' ?></span>
      <?php if (in_array($up['status'] ?? null, ['up', 'down'], true)): ?>
      <span class="pf-lq__pill pf-lq__pill--<?= h($up['status']) ?>"><?= h($qt[$up['status']]) ?></span>
      <?php endif; ?>
    </div>
    <div class="pf-lq__strip" role="img" aria-label="<?= h($qt['uptime'] . ': ' . ($u_pct !== null ? $q_num($u_pct, 2) . ' %' : $qt['nodata'])) ?>">
      <?php foreach ($up['strip'] as $d):
          if (!is_array($d)) { continue; }
          $st = in_array($d['state'] ?? '', ['ok', 'warn', 'fail', 'none'], true) ? $d['state'] : 'none';
          $tip = DateTime::createFromFormat('!Y-m-d', (string) ($d['date'] ?? '')) ?: null;
          $tip = ($tip ? $tip->format('d.m.Y') : '') . ': ' . (isset($d['pct']) && is_numeric($d['pct'])
              ? $q_num((float) $d['pct'], 2) . ' %'
              : ($st === 'none' ? $qt['nodata'] : (int) ($d['ok'] ?? 0) . '/' . ((int) ($d['ok'] ?? 0) + (int) ($d['fail'] ?? 0)))); ?>
      <i class="<?= h($st) ?>" title="<?= h($tip) ?>"></i>
      <?php endforeach; ?>
    </div>
    <p class="pf-lq__src"><?= ($up['source'] ?? '') === 'uptimerobot'
        ? h(sprintf($qt['src_ur'], max(1, intdiv((int) ($up['interval'] ?? 300), 60))))
        : h($qt['src_gh']) ?></p>
  </div>
  <?php endif; ?>

  <div class="pf-lq__grid">
    <?php if ($tr && !empty($tr['counts']) && is_array($tr['counts'])):
        $t_ok = ($tr['conclusion'] ?? '') === 'success';
        $t_total = 0;
        foreach ($tr['counts'] as $c) { if (is_array($c) && isset($c[1])) { $t_total += (int) $c[1]; } }
        $t_url = $q_safe_url($tr['url'] ?? null, 'https://github.com/'); ?>
    <div class="pf-lq__card pf-lq__tests">
      <span class="pf-lq__label"><?= h($qt['tests']) ?></span>
      <p class="pf-lq__state pf-lq__state--<?= $t_ok ? 'ok' : 'fail' ?>"><span aria-hidden="true"><?= $t_ok ? '✓' : '✗' ?></span>
        <?= h($t_ok ? $qt['pass'] : $qt['fail']) ?></p>
      <p class="pf-lq__muted"><?= h($q_ago($tr['time'] ?? '')) ?><?php if (!empty($tr['sha'])): ?> · <code><?= h((string) $tr['sha']) ?></code><?php endif; ?></p>
      <ul class="pf-lq__counts">
        <?php foreach ($qt['kinds'] as $k => $label): if (!isset($tr['counts'][$k][1])) { continue; } ?>
        <li><span><?= h($label) ?></span><strong><?= (int) $tr['counts'][$k][1] ?></strong></li>
        <?php endforeach; ?>
        <li class="pf-lq__sum"><span><?= h($qt['total']) ?></span><strong><?= $t_total ?></strong></li>
      </ul>
      <?php if ($t_url): ?><a class="pf-lq__link" href="<?= h($t_url) ?>" target="_blank" rel="noopener"><?= h($qt['view']) ?> →</a><?php endif; ?>
    </div>
    <?php endif; ?>

    <?php if ($lh): ?>
    <div class="pf-lq__card pf-lq__lh">
      <span class="pf-lq__label"><?= h($qt['lh']) ?></span>
      <div class="pf-lq__gauges">
        <?php foreach ($qt['cats'] as $k => $label):
            if (!isset($lh[$k]) || !is_numeric($lh[$k])) { continue; }
            $v = max(0, min(100, (int) $lh[$k]));
            $band = $v >= 90 ? 'good' : ($v >= 50 ? 'mid' : 'bad'); ?>
        <figure class="pf-lq__gauge pf-lq__gauge--<?= $band ?>" role="img" aria-label="<?= h($label . ': ' . $v . ' ' . $qt['of']) ?>">
          <svg viewBox="0 0 36 36" aria-hidden="true"><circle class="bg" cx="18" cy="18" r="15.9"/>
            <circle class="fg" cx="18" cy="18" r="15.9" stroke-dasharray="<?= $v ?> 100"/></svg>
          <span class="pf-lq__gv"><?= $v ?></span>
          <figcaption><?= h($label) ?></figcaption>
        </figure>
        <?php endforeach; ?>
      </div>
      <p class="pf-lq__muted"><?= h($qt['lh_note']) ?> · <?= h($q_ago($lq['pagespeed']['time'] ?? '')) ?></p>
    </div>
    <?php endif; ?>

    <?php if ($ob):
        $o_grade = preg_match('/^[A-F][+-]?$/', (string) $ob['grade']) ? (string) $ob['grade'] : '?';
        $o_url = $q_safe_url($ob['url'] ?? null, 'https://developer.mozilla.org/'); ?>
    <div class="pf-lq__card pf-lq__obs">
      <span class="pf-lq__label"><?= h($qt['obs']) ?></span>
      <p class="pf-lq__grade pf-lq__grade--<?= h(strtolower($o_grade[0])) ?>"><?= h($o_grade) ?></p>
      <?php if (isset($ob['passed'], $ob['total'])): ?>
      <p class="pf-lq__muted"><?= h(sprintf($qt['obs_tests'], (int) $ob['passed'], (int) $ob['total'])) ?><?php if (isset($ob['score'])): ?> · <?= (int) $ob['score'] ?> p.<?php endif; ?></p>
      <?php endif; ?>
      <p class="pf-lq__muted"><?= h($qt['obs_note']) ?> · <?= h($q_ago($ob['time'] ?? '')) ?></p>
      <?php if ($o_url): ?><a class="pf-lq__link" href="<?= h($o_url) ?>" target="_blank" rel="noopener"><?= h($qt['report']) ?> →</a><?php endif; ?>
    </div>
    <?php endif; ?>
  </div>
  <p class="pf-lq__more"><a class="pf-lq__link" href="<?= h(page_url('statuss', $ql)) ?>"><?= h($qt['status']) ?> →</a></p>
</section>
