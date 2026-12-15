<?php
/**
 * Portfolio-sivun GitHub-aktiivisuus: aktiivisuuskalenteri (53 viikkoa), kielet ja viimeisimmät repot.
 * Lukee data/github.json (scripts/github_aktiivisuus.py cronilla kerran päivässä).
 * Jos tiedostoa ei ole tai se on rikki, osio jätetään pois.
 * Käyttö:  <?php include __DIR__ . '/includes/github_osio.php'; ?>   ($lang asetettu, h() bootstrapista)
 */

$gh_file = dirname(__DIR__) . '/data/github.json';
if (!is_readable($gh_file)) { return; }
$gh = json_decode((string) file_get_contents($gh_file), true);
if (!is_array($gh) || empty($gh['calendar']) || !is_array($gh['calendar'])) { return; }

$gl = (isset($lang) && in_array($lang, ['lv', 'en', 'fi'], true)) ? $lang : 'lv';
$GT = [
    'lv' => ['title' => 'GitHub aktivitāte', 'lead' => 'Ieguldījumi pēdējos 12 mēnešos — dati atjaunojas katru dienu.',
             'total' => 'ieguldījumi gadā', 'active' => 'aktīvas dienas', 'streak' => 'garākā sērija, dienas',
             'repos' => 'publiski repozitoriji', 'private' => 'tostarp %d privātos projektos',
             'langs' => 'Valodas publiskajos repozitorijos', 'recent' => 'Nesen atjaunināti', 'less' => 'Mazāk',
             'more' => 'Vairāk', 'updated' => 'Atjaunināts', 'source' => 'Dati: GitHub API', 'other' => 'Citas',
             'cal' => '%d ieguldījumi pēdējos 12 mēnešos, %d aktīvas dienas',
             'months' => ['jan', 'feb', 'mar', 'apr', 'mai', 'jūn', 'jūl', 'aug', 'sep', 'okt', 'nov', 'dec']],
    'en' => ['title' => 'GitHub activity', 'lead' => 'Contributions over the last 12 months — refreshed daily.',
             'total' => 'contributions in a year', 'active' => 'active days', 'streak' => 'longest streak, days',
             'repos' => 'public repositories', 'private' => 'including %d in private projects',
             'langs' => 'Languages in public repositories', 'recent' => 'Recently updated', 'less' => 'Less',
             'more' => 'More', 'updated' => 'Updated', 'source' => 'Data: GitHub API', 'other' => 'Other',
             'cal' => '%d contributions in the last 12 months, %d active days',
             'months' => ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec']],
    'fi' => ['title' => 'GitHub-aktiivisuus', 'lead' => 'Kontribuutiot viimeisen 12 kuukauden ajalta — päivittyy joka päivä.',
             'total' => 'kontribuutiota vuodessa', 'active' => 'aktiivista päivää', 'streak' => 'pisin putki, päivää',
             'repos' => 'julkista repoa', 'private' => 'joista %d yksityisissä projekteissa',
             'langs' => 'Kielet julkisissa repoissa', 'recent' => 'Viimeksi päivitetyt', 'less' => 'Vähemmän',
             'more' => 'Enemmän', 'updated' => 'Päivitetty', 'source' => 'Lähde: GitHub API', 'other' => 'Muut',
             'cal' => '%d kontribuutiota viimeisen 12 kuukauden aikana, %d aktiivista päivää',
             'months' => ['tammi', 'helmi', 'maalis', 'huhti', 'touko', 'kesä', 'heinä', 'elo', 'syys', 'loka', 'marras', 'joulu']],
];
$gt = $GT[$gl];

/** Väri vain muodossa #rrggbb, muuten neutraali harmaa */
$gh_color = static fn($c): string => (is_string($c) && preg_match('/^#[0-9a-fA-F]{6}$/', $c)) ? $c : '#8a8a8a';

// Kalenteri viikoiksi (sarakkeet), tasot 0–4 suhteessa vuoden suurimpaan päivään
$gh_days = array_values(array_filter($gh['calendar'], fn($d) => is_array($d) && isset($d['date'], $d['count'])));
$gh_max = 0;
foreach ($gh_days as $d) { $gh_max = max($gh_max, (int) $d['count']); }
$gh_weeks = array_chunk($gh_days, 7);
$gh_nweeks = count($gh_weeks);
$gh_old = max(0, $gh_nweeks - 26);        // puhelimessa näytetään viimeiset 26 viikkoa
$gh_level = static fn(int $n): int => $n <= 0 || $gh_max <= 0 ? 0 : (int) min(4, max(1, ceil(4 * $n / $gh_max)));

$gh_total = (int) ($gh['total'] ?? 0);
$gh_active = (int) ($gh['active_days'] ?? 0);
$gh_private = (int) ($gh['private'] ?? 0);
$gh_langs = array_values(array_filter(is_array($gh['languages'] ?? null) ? $gh['languages'] : [],
    fn($l) => is_array($l) && isset($l['name'], $l['pct'])));
$gh_repos = array_values(array_filter(is_array($gh['repos'] ?? null) ? $gh['repos'] : [],
    fn($r) => is_array($r) && isset($r['name'], $r['url']) && is_string($r['url'])
        && str_starts_with($r['url'], 'https://github.com/')));
$gh_date = static function ($s): string {
    $d = DateTime::createFromFormat('!Y-m-d', substr((string) $s, 0, 10));
    return $d ? $d->format('d.m.Y') : '';
};
?>
<section class="pf-section pf-gh" aria-labelledby="pf-gh-title">
  <h2 class="pf-h2" id="pf-gh-title"><?= h($gt['title']) ?></h2>
  <p class="pf-section__lead"><?= h($gt['lead']) ?></p>

  <div class="pf-gh__stats">
    <div class="pf-gh__stat"><span class="pf-gh__num"><?= $gh_total ?></span><span class="pf-gh__label"><?= h($gt['total']) ?></span>
      <?php if ($gh_private > 0): ?><span class="pf-gh__note"><?= h(sprintf($gt['private'], $gh_private)) ?></span><?php endif; ?></div>
    <div class="pf-gh__stat"><span class="pf-gh__num"><?= $gh_active ?></span><span class="pf-gh__label"><?= h($gt['active']) ?></span></div>
    <div class="pf-gh__stat"><span class="pf-gh__num"><?= (int) ($gh['streak'] ?? 0) ?></span><span class="pf-gh__label"><?= h($gt['streak']) ?></span></div>
    <div class="pf-gh__stat"><span class="pf-gh__num"><?= (int) ($gh['repo_count'] ?? count($gh_repos)) ?></span><span class="pf-gh__label"><?= h($gt['repos']) ?></span></div>
  </div>

  <div class="pf-gh__calwrap">
    <div class="pf-gh__months" aria-hidden="true" style="--weeks: <?= $gh_nweeks ?>">
      <?php $gh_prev = -1;
      foreach ($gh_weeks as $wi => $week):
          $m = (int) substr((string) $week[0]['date'], 5, 2) - 1;
          $label = ($m !== $gh_prev && $wi > 0) ? $gt['months'][$m] ?? '' : '';
          $gh_prev = $m; ?>
      <span class="<?= $wi < $gh_old ? 'o' : '' ?>"><?= h($label) ?></span>
      <?php endforeach; ?>
    </div>
    <div class="pf-gh__cal" role="img" style="--weeks: <?= $gh_nweeks ?>"
         aria-label="<?= h(sprintf($gt['cal'], $gh_total, $gh_active)) ?>">
      <?php foreach ($gh_weeks as $wi => $week): foreach ($week as $d): $n = (int) $d['count']; ?>
      <i class="l<?= $gh_level($n) ?><?= $wi < $gh_old ? ' o' : '' ?>" title="<?= h($gh_date($d['date'])) ?>: <?= $n ?>"></i>
      <?php endforeach; endforeach; ?>
    </div>
    <p class="pf-gh__legend" aria-hidden="true"><?= h($gt['less']) ?>
      <i class="l0"></i><i class="l1"></i><i class="l2"></i><i class="l3"></i><i class="l4"></i> <?= h($gt['more']) ?></p>
  </div>

  <div class="pf-gh__cols">
    <?php if ($gh_langs): ?>
    <div class="pf-gh__langs">
      <h3 class="pf-gh__h3"><?= h($gt['langs']) ?></h3>
      <div class="pf-gh__bar" aria-hidden="true">
        <?php foreach ($gh_langs as $l): ?><span style="--c: <?= h($gh_color($l['color'] ?? null)) ?>; --w: <?= max(0.5, (float) $l['pct']) ?>%"></span><?php endforeach; ?>
      </div>
      <ul class="pf-gh__legendlist">
        <?php foreach ($gh_langs as $l): ?>
        <li><i style="--c: <?= h($gh_color($l['color'] ?? null)) ?>"></i><?= h($l['name'] === 'Other' ? $gt['other'] : (string) $l['name']) ?>
          <span><?= number_format((float) $l['pct'], 1, $gl === 'en' ? '.' : ',', '') ?> %</span></li>
        <?php endforeach; ?>
      </ul>
    </div>
    <?php endif; ?>

    <?php if ($gh_repos): ?>
    <div class="pf-gh__repos">
      <h3 class="pf-gh__h3"><?= h($gt['recent']) ?></h3>
      <?php foreach ($gh_repos as $r): ?>
      <a class="pf-gh__repo" href="<?= h($r['url']) ?>" target="_blank" rel="noopener">
        <span class="pf-gh__repo-name"><?= h((string) $r['name']) ?></span>
        <?php if (!empty($r['description'])): ?><span class="pf-gh__repo-desc"><?= h((string) $r['description']) ?></span><?php endif; ?>
        <span class="pf-gh__repo-meta">
          <?php if (!empty($r['language'])): ?><i style="--c: <?= h($gh_color($r['color'] ?? null)) ?>"></i><?= h((string) $r['language']) ?> · <?php endif; ?>
          <?= h($gh_date($r['pushed'] ?? '')) ?>
        </span>
      </a>
      <?php endforeach; ?>
    </div>
    <?php endif; ?>
  </div>

  <p class="pf-gh__foot"><?= h($gt['source']) ?> ·
    <a href="https://github.com/ManalasDungeon" target="_blank" rel="noopener">github.com/ManalasDungeon</a>
    <?php if (!empty($gh['updated'])): ?> · <?= h($gt['updated']) ?> <?= h($gh_date($gh['updated'])) ?><?php endif; ?></p>
</section>
