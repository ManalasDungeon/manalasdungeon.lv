<?php
/**
 * Tilapaneelin päivittyvä osa (statuss.php ja ?osa=1). Odottaa muuttujat $T, $lang ja $admin.
 * Puuttuva data jättää kyseisen paneelin pois; julkiseen osaan ei tule rajoja, polkuja eikä virheviestejä.
 *
 * @var array<string, mixed> $T
 * @var string $lang
 * @var bool $admin
 */

$d  = tila_data();
$lq = laatu_data();
$tz = new DateTimeZone('Europe/Riga');

$ago = static function ($iso) use ($T): string {
    try { $t = new DateTimeImmutable((string) $iso); } catch (Exception $e) { return ''; }
    $s = time() - $t->getTimestamp();
    if ($s < 90) { return $T['ago']['now']; }
    if ($s < 5400) { return sprintf($T['ago']['m'], (int) round($s / 60)); }
    if ($s < 172800) { return sprintf($T['ago']['h'], intdiv($s, 3600)); }
    return sprintf($T['ago']['d'], intdiv($s, 86400));
};
$time = static fn($iso, string $cls = ''): string => '<time class="' . h($cls) . '" datetime="' . h((string) $iso) . '" data-ago>' . h($ago($iso)) . '</time>';
$n = static fn($v, int $dec = 0): string => $v === null ? '—' : st_num((float) $v, $dec, $lang);

$host = is_array($d['host'] ?? null) ? $d['host'] : [];
$resp = is_array($d['response'] ?? null) ? $d['response'] : null;
$hist = is_array($d['history'] ?? null) ? $d['history'] : [];
$tr   = is_array($d['traffic'] ?? null) ? $d['traffic'] : null;
$jobs = is_array($d['jobs'] ?? null) ? $d['jobs'] : [];
$up   = is_array($lq['uptime'] ?? null) ? $lq['uptime'] : null;
$siteUp = ($up['status'] ?? null) !== 'down' && (!$resp || (int) ($resp['status'] ?? 0) === 200);

$cpuPct  = isset($host['cpu_pct']) && is_numeric($host['cpu_pct']) ? (float) $host['cpu_pct'] : null;   // tilin oma (CloudLinux)
$memPct  = isset($host['mem_pct']) && is_numeric($host['mem_pct']) ? (float) $host['mem_pct'] : null;
$diskPct = isset($host['disk_pct']) && is_numeric($host['disk_pct']) ? (float) $host['disk_pct'] : null;
$ttfb    = isset($resp['ttfb_ms']) && is_numeric($resp['ttfb_ms']) ? (int) $resp['ttfb_ms'] : null;

/* Hälytykset */
$alerts = [];
if (!$siteUp) { $alerts[] = ['crit', $T['a_down']]; }
foreach ($jobs as $j) {
    if (is_array($j) && ($j['state'] ?? '') === 'late') {
        $nimi = $T['jobs'][$j['id']] ?? (string) $j['id'];
        /* ajo kulkee, mutta sisältö vanhaa (esim. LVĢMC ei julkaise): kerrotaan sisällön ikä, ei ajon */
        $alerts[] = ['warn', !empty($j['stale']) ? sprintf($T['a_stale'], $nimi, $ago((string) ($j['data'] ?? '')))
                                                : sprintf($T['a_late'], $nimi, $ago($j['last'] ?? ''))];
    }
}
if ($ttfb !== null && $ttfb >= 1500) { $alerts[] = ['warn', sprintf($T['a_resp'], $n($ttfb))]; }
if ($cpuPct !== null && $cpuPct >= 90) { $alerts[] = ['warn', $T['a_cpu']]; }
if ($memPct !== null && $memPct >= 90) { $alerts[] = ['warn', $T['a_mem']]; }
if ($diskPct !== null && $diskPct >= 90) { $alerts[] = ['warn', $T['a_disk']]; }

/* Tietoturva: rivit [otsikko, taso, arvo, lisä] ja hälytykset */
$sec  = is_array($d['security'] ?? null) ? $d['security'] : [];
$scan = is_array($lq['tests']['security'] ?? null) ? $lq['tests']['security'] : [];
$secRows = [];
$cert = is_array($sec['cert'] ?? null) ? $sec['cert'] : null;
if ($cert && isset($cert['days'])) {
    $cd = (int) $cert['days'];
    $lvl = $cd < 7 ? 'crit' : ($cd < 21 ? 'warn' : 'ok');
    $secRows[] = [$T['sec']['cert'], $lvl, $cd < 0 ? $T['expired'] : $T['valid'] . ' · ' . sprintf($T['days'], $cd), (string) ($cert['issuer'] ?? '')];
    if ($lvl !== 'ok') { $alerts[] = [$lvl, sprintf($T['a_cert'], $cd)]; }
}
$hdrs = is_array($sec['headers'] ?? null) ? $sec['headers'] : null;
if ($hdrs) {
    $okH = array_keys(array_filter($hdrs));
    $missing = array_keys(array_filter($hdrs, static fn($v) => !$v));
    $secRows[] = [$T['sec']['headers'], $missing ? 'warn' : 'ok', count($okH) . ' / ' . count($hdrs), $hdrs];
    if ($missing) { $alerts[] = ['warn', sprintf($T['a_hdr'], implode(', ', $missing))]; }
}
if (isset($lq['observatory']['grade'])) {
    $g = (string) $lq['observatory']['grade'];
    $secRows[] = [$T['sec']['obs'], str_starts_with($g, 'A') ? 'ok' : (str_starts_with($g, 'B') ? 'warn' : 'crit'), $g, ''];
}
foreach (['zap' => 'OWASP ZAP', 'codeql' => 'CodeQL'] as $k => $nm) {
    if (!isset($scan[$k]) || !is_string($scan[$k])) { continue; }
    $okS = $scan[$k] === 'success';
    $extra = $k === 'codeql' && !empty($scan['codeql_langs']) ? sprintf($T['langs'], (int) $scan['codeql_langs']) : $T['last_run'];
    $secRows[] = [$T['sec'][$k], $okS ? 'ok' : 'crit', $okS ? $T['pass'] : $T['failed'], $extra];
    if (!$okS) { $alerts[] = ['crit', sprintf($T['a_scan'], $nm)]; }
}
$stx = is_array($sec['securitytxt'] ?? null) ? $sec['securitytxt'] : null;
if ($stx && isset($stx['days'])) {
    $sd = (int) $stx['days'];
    $lvl = $sd < 0 ? 'crit' : ($sd < 30 ? 'warn' : 'ok');
    $secRows[] = [$T['sec']['sectxt'], $lvl, $sd < 0 ? $T['expired'] : $T['valid'] . ' · ' . sprintf($T['days'], $sd), 'RFC 9116'];
    if ($lvl !== 'ok') { $alerts[] = [$lvl, sprintf($T['a_sectxt'], $sd)]; }
}
if ($secRows) { $secRows[] = [$T['sec']['admin'], 'ok', 'WebAuthn', $T['passkey']]; }

$col = static fn(int $i): array => array_map(static fn($p) => is_array($p) && isset($p[$i]) && is_numeric($p[$i]) ? (float) $p[$i] : null, $hist);
$stats = static function (array $vals, int $dec = 0) use ($n): ?array {
    $v = array_values(array_filter($vals, static fn($x) => $x !== null));
    return $v ? [$n(min($v), $dec), $n(array_sum($v) / count($v), $dec), $n(max($v), $dec)] : null;
};
?>
<?php if (!$d): ?>
    <p class="st-empty"><?= h($T['nodata']) ?></p>
<?php else: ?>
    <div class="st-head">
      <span class="st-pill st-pill--<?= $siteUp ? 'ok' : 'crit' ?>"><span class="st-dot" aria-hidden="true"></span><?= h($siteUp ? $T['up'] : $T['down']) ?></span>
      <?php if ($up && isset($up['pct']) && is_numeric($up['pct'])): ?>
      <span><?= h($T['uptime30']) ?> <b><?= $n((float) $up['pct'], (float) $up['pct'] >= 99.995 ? 0 : 2) ?> %</b></span>
      <?php endif; ?>
      <?php if (!empty($host['uptime'])): ?>
      <span><?= h($T['srv_up']) ?> <b><?= h(st_dur((int) $host['uptime'], $lang)) ?></b></span>
      <?php endif; ?>
      <span class="st-head__upd"><span class="st-live-dot" aria-hidden="true"></span><?= h($T['updated']) ?> <?= $time($d['updated'], 'st-upd') ?></span>
    </div>

    <div class="st-meters">
      <?php
      $meters = [
          [$T['cpu'], $cpuPct, st_level($cpuPct, 70, 90), $cpuPct === null ? '—' : $n($cpuPct, 0) . ' %', $T['acct']],
          [$T['mem'], $memPct, st_level($memPct, 75, 90), $memPct === null ? '—' : $n($memPct, 1) . ' %', $T['acct']],
          [$T['disk'], $diskPct, st_level($diskPct, 75, 90), $diskPct === null ? '—' : $n($diskPct, 1) . ' %', ''],
          [$T['resp'], $ttfb === null ? null : min(100, $ttfb / 15), st_level($ttfb === null ? null : (float) $ttfb, 600, 1500),
           $ttfb === null ? '—' : $n($ttfb) . ' ms', 'TTFB'],
      ];
      foreach ($meters as [$lbl, $pct, $lvl, $txt, $sub]):
          if ($pct === null && $txt === '—') { continue; } ?>
      <div class="st-meter st-meter--<?= h($lvl) ?>">
        <span class="st-meter__lbl"><?= h($lbl) ?><?php if ($sub !== ''): ?> <small><?= h($sub) ?></small><?php endif; ?></span>
        <span class="st-meter__val"><?= h($txt) ?></span>
        <?= st_bar($pct, $lvl) ?>
      </div>
      <?php endforeach; ?>
    </div>

    <div class="st-grid">
      <div class="st-col">
        <?php if (!empty($host['load']) && is_array($host['load'])): ?>
        <section class="st-panel" aria-labelledby="st-p-load">
          <h2 class="st-h2" id="st-p-load"><?= h($T['s_load']) ?></h2>
          <table class="st-kv">
            <?php foreach ([1, 5, 15] as $i => $m): ?>
            <tr><th scope="row"><?= $m ?> <?= h($T['min']) ?></th><td><?= $n((float) $host['load'][$i], 2) ?></td></tr>
            <?php endforeach; ?>
            <?php if (!empty($host['cpus'])): ?><tr><th scope="row"><?= h($T['cores']) ?></th><td><?= (int) $host['cpus'] ?></td></tr><?php endif; ?>
            <?php if (!empty($host['procs']) && is_array($host['procs'])): ?>
            <tr><th scope="row"><?= h($T['procs']) ?></th><td><?= (int) $host['procs'][0] ?> / <?= (int) $host['procs'][1] ?></td></tr>
            <?php endif; ?>
          </table>
          <p class="st-note"><?= h($T['shared']) ?></p>
        </section>
        <?php endif; ?>

        <?php if ($tr): ?>
        <section class="st-panel" aria-labelledby="st-p-tr">
          <h2 class="st-h2" id="st-p-tr"><?= h($T['s_traffic']) ?></h2>
          <table class="st-kv">
            <tr><th scope="row"><?= h($T['requests']) ?></th><td><?= $n($tr['requests'] ?? 0) ?></td></tr>
            <tr><th scope="row"><?= h($T['pages_h']) ?></th><td class="st-c-ok"><?= $n($tr['human'] ?? 0) ?></td></tr>
            <tr><th scope="row"><?= h($T['pages_b']) ?></th><td class="st-c-bot"><?= $n($tr['bot'] ?? 0) ?></td></tr>
            <tr><th scope="row"><?= h($T['sent']) ?></th><td><?= h(st_bytes((float) ($tr['bytes'] ?? 0), $lang)) ?></td></tr>
          </table>
          <?php if (!empty($tr['status']) && is_array($tr['status'])): $stTot = max(1, array_sum($tr['status'])); ?>
          <h3 class="st-h3"><?= h($T['status']) ?></h3>
          <?php foreach ($tr['status'] as $k => $v):
              $lvl = ['2xx' => 'ok', '3xx' => 'info', '4xx' => 'warn', '5xx' => 'crit'][$k] ?? 'none'; ?>
          <div class="st-row"><span class="st-c-<?= h($lvl) ?>"><?= h((string) $k) ?></span><?= st_bar($v / $stTot * 100, $lvl) ?><span><?= $n($v) ?></span></div>
          <?php endforeach; ?>
          <?php endif; ?>
        </section>
        <?php endif; ?>

        <?php $views = statuss_katselut(30); if ($views !== null): $vToday = (int) end($views); ?>
        <section class="st-panel" aria-labelledby="st-p-views">
          <h2 class="st-h2" id="st-p-views"><?= h($T['s_views']) ?></h2>
          <table class="st-kv">
            <tr><th scope="row"><?= h($T['today']) ?></th><td><?= $n($vToday) ?></td></tr>
            <tr><th scope="row"><?= h($T['d30']) ?></th><td><?= $n(array_sum($views)) ?></td></tr>
          </table>
          <?= st_spark(array_values($views), $T['s_views'] . ' · ' . $T['d30'] . ': ' . $n(array_sum($views)), 'st-spark--views') ?>
        </section>
        <?php endif; ?>

        <?php
        $tests = is_array($lq['tests'] ?? null) ? $lq['tests'] : null;
        $lh    = is_array($lq['pagespeed']['pages']['/'] ?? null) ? $lq['pagespeed']['pages']['/'] : null;
        $ob    = is_array($lq['observatory'] ?? null) ? $lq['observatory'] : null;
        if ($tests || $lh || $ob): ?>
        <section class="st-panel" aria-labelledby="st-p-q">
          <h2 class="st-h2" id="st-p-q"><?= h($T['s_quality']) ?></h2>
          <table class="st-kv">
            <?php if ($tests && is_array($tests['counts'] ?? null)):
                $pass = $all = 0;
                foreach ($tests['counts'] as $c) { if (is_array($c) && count($c) === 2) { $pass += (int) $c[0]; $all += (int) $c[1]; } } ?>
            <tr><th scope="row">CI · <?= h($T['tests']) ?></th><td class="st-c-<?= ($tests['conclusion'] ?? '') === 'success' ? 'ok' : 'crit' ?>"><?= $pass ?> / <?= $all ?></td></tr>
            <?php endif; ?>
            <?php if ($lh):
                foreach (['performance' => 'Lighthouse · perf', 'accessibility' => 'Lighthouse · a11y', 'best-practices' => 'Lighthouse · BP', 'seo' => 'Lighthouse · SEO'] as $k => $lbl):
                    if (!isset($lh[$k]) || !is_numeric($lh[$k])) { continue; }
                    $sc = (int) $lh[$k]; ?>
            <tr><th scope="row"><?= h($lbl) ?></th><td class="st-c-<?= $sc >= 90 ? 'ok' : ($sc >= 50 ? 'warn' : 'crit') ?>"><?= $sc ?></td></tr>
            <?php endforeach; endif; ?>
            <?php if ($ob && isset($ob['grade'])): ?>
            <tr><th scope="row">Observatory</th><td class="st-c-ok"><?= h((string) $ob['grade']) ?></td></tr>
            <?php endif; ?>
          </table>
        </section>
        <?php endif; ?>
      </div>

      <div class="st-col st-col--main">
        <?php if ($jobs): ?>
        <section class="st-panel" aria-labelledby="st-p-jobs">
          <h2 class="st-h2" id="st-p-jobs"><?= h($T['s_jobs']) ?></h2>
          <div class="st-scroll">
          <table class="st-table">
            <thead><tr><th scope="col"><?= h($T['j_state']) ?></th><th scope="col"><?= h($T['j_job']) ?></th><th scope="col" class="st-hide-s"><?= h($T['j_sched']) ?></th><th scope="col"><?= h($T['j_last']) ?></th><th scope="col" class="st-num"><abbr title="<?= h($T['j_pct_t']) ?>"><?= h($T['j_pct']) ?></abbr></th></tr></thead>
            <tbody>
            <?php foreach ($jobs as $j):
                if (!is_array($j) || !isset($j['id'])) { continue; }
                $s = in_array($j['state'] ?? '', ['ok', 'late', 'missing'], true) ? $j['state'] : 'missing';
                $lvl = ['ok' => 'ok', 'late' => 'warn', 'missing' => 'none'][$s]; ?>
            <tr>
              <td><span class="st-state st-c-<?= $lvl ?>"><span class="st-sq" aria-hidden="true"></span><span class="st-state__t"><?= h($T['st'][$s]) ?></span></span></td>
              <td class="st-wrap-s"><?= h($T['jobs'][$j['id']] ?? (string) $j['id']) ?> <code class="st-hide-s"><?= h((string) $j['id']) ?></code></td>
              <td class="st-hide-s"><?= h($T['every'][(string) ($j['every'] ?? '')] ?? '') ?></td>
              <td><?= !empty($j['last']) ? $time($j['last']) : '—' ?></td>
              <?php $pct = isset($j['ok_pct']) && is_numeric($j['ok_pct']) ? (float) $j['ok_pct'] : null; ?>
              <td class="st-num<?= $pct === null ? '' : ($pct >= 99 ? ' st-c-ok' : ($pct >= 95 ? ' st-c-warn' : ' st-c-crit')) ?>"><?= $pct === null ? '—' : h(st_num($pct, $pct >= 99.95 ? 0 : 1, $lang) . "\u{202F}%") ?></td>
            </tr>
            <?php endforeach; ?>
            </tbody>
          </table>
          </div>
          <?php $bk = is_array($d['backup'] ?? null) ? $d['backup'] : null; if ($bk && !empty($bk['last'])): ?>
          <p class="st-note"><?= h($T['backup']) ?>: <?= $time($bk['last']) ?> · <?= (int) ($bk['count'] ?? 0) ?> <?= h($T['copies']) ?>
            <?php $rs = is_array($bk['restore'] ?? null) ? $bk['restore'] : null; if ($rs && !empty($rs['time'])): ?>
            · <?= h($T['restore']) ?> <span class="st-c-<?= !empty($rs['ok']) ? 'ok' : 'crit' ?>"><?= h($T[!empty($rs['ok']) ? 'restore_ok' : 'restore_fail']) ?></span> <?= $time((string) $rs['time']) ?>
            (<?= (int) ($rs['tables'] ?? 0) ?> <?= h($T['tables']) ?>, <?= h(st_num((float) ($rs['rows'] ?? 0), 0, $lang)) ?> <?= h($T['rows']) ?>)
            <?php endif; ?></p>
          <?php endif; ?>
        </section>
        <?php endif; ?>

        <?php if ($secRows): ?>
        <section class="st-panel" aria-labelledby="st-p-sec">
          <h2 class="st-h2" id="st-p-sec"><?= h($T['s_sec']) ?></h2>
          <ul class="st-sec">
            <?php foreach ($secRows as [$lbl, $lvl, $val, $extra]): ?>
            <li class="st-sec__row">
              <span class="st-state st-c-<?= h($lvl) ?>"><span class="st-sq" aria-hidden="true"></span><span class="st-sec__lbl"><?= h($lbl) ?></span></span>
              <span class="st-sec__val st-c-<?= h($lvl) ?>"><?= h($val) ?></span>
              <?php if (is_array($extra)): ?>
              <span class="st-sec__tags"><?php foreach ($extra as $nm => $on): ?><span class="st-tag st-c-<?= $on ? 'ok' : 'crit' ?>"><?= $on ? '✓' : '✗' ?> <?= h((string) $nm) ?></span> <?php endforeach; ?></span>
              <?php elseif ($extra !== ''): ?>
              <span class="st-sec__extra"><?= h($extra) ?></span>
              <?php endif; ?>
            </li>
            <?php endforeach; ?>
          </ul>
        </section>
        <?php endif; ?>

        <section class="st-panel" aria-labelledby="st-p-ch">
          <h2 class="st-h2" id="st-p-ch"><?= h($T['s_charts']) ?></h2>
          <?php $rv = $col(1); $rs = $stats($rv); if ($rs): ?>
          <div class="st-chart">
            <div class="st-chart__head"><span><?= h($T['c_resp']) ?></span><span class="st-mut"><?= h(vsprintf($T['minmax'], $rs)) ?></span></div>
            <?= st_spark($rv, $T['c_resp'] . ': ' . vsprintf($T['minmax'], $rs), 'st-spark--resp', 'ms') ?>
          </div>
          <?php endif; ?>
          <?php $lv = $col(2); $ls = $stats($lv, 2); if ($ls): ?>
          <div class="st-chart">
            <div class="st-chart__head"><span><?= h($T['c_load']) ?></span><span class="st-mut"><?= h(vsprintf($T['minmax'], $ls)) ?></span></div>
            <?= st_spark($lv, $T['c_load'] . ': ' . vsprintf($T['minmax'], $ls), 'st-spark--load') ?>
          </div>
          <?php endif; ?>
          <?php if ($tr && !empty($tr['hours']) && is_array($tr['hours'])):
              $hmax = max(1, ...array_map(static fn($x) => is_array($x) ? (int) $x[0] + (int) $x[1] : 0, $tr['hours']));
              try { $h0 = (new DateTimeImmutable((string) ($tr['start'] ?? 'now')))->setTimezone($tz); } catch (Exception $e) { $h0 = new DateTimeImmutable('now', $tz); } ?>
          <div class="st-chart">
            <div class="st-chart__head"><span><?= h($T['c_hours']) ?></span>
              <span class="st-legend"><span class="st-c-ok">■ <?= h($T['humans']) ?></span> <span class="st-c-bot">■ <?= h($T['bots']) ?></span></span></div>
            <div class="st-hours" role="img" aria-label="<?= h($T['c_hours'] . ': ' . $T['humans'] . ' ' . ($tr['human'] ?? 0) . ', ' . $T['bots'] . ' ' . ($tr['bot'] ?? 0)) ?>">
              <?php foreach ($tr['hours'] as $i => $hh):
                  $hu = (int) ($hh[0] ?? 0); $bo = (int) ($hh[1] ?? 0); ?>
              <span class="st-hour" title="<?= h($h0->modify("+$i hours")->format('H:00') . ' · ' . $T['humans'] . ' ' . $hu . ' · ' . $T['bots'] . ' ' . $bo) ?>">
                <span class="st-hour__b" style="height:<?= round($bo / $hmax * 100, 1) ?>%"></span><span class="st-hour__h" style="height:<?= round($hu / $hmax * 100, 1) ?>%"></span>
              </span>
              <?php endforeach; ?>
            </div>
            <div class="st-axis"><span><?= h($h0->format('H:00')) ?></span><span><?= h($h0->modify('+12 hours')->format('H:00')) ?></span><span><?= h($h0->modify('+23 hours')->format('H:00')) ?></span></div>
          </div>
          <?php endif; ?>
        </section>
      </div>
    </div>

    <?php $wv = vitals_kooste(); if ($wv !== null):
        /* Arvo luettavaksi: ms → "1,24 s" tai "180 ms", CLS tuhannesosista → "0,05".
           Pyöristys ylöspäin, jotta rajan ylittävä arvo ei näytä rajalta (2 504 ms → 2,51 s, ei 2,50 s). */
        $wvTxt = static function (?int $v, string $m) use ($n): string {
            if ($v === null) { return '—'; }
            if ($m === 'cls') { return $n(ceil($v / 10) / 100, 2); }
            return $v >= 1000 ? $n(ceil($v / 10) / 100, 2) . ' s' : $n($v) . ' ms';
        };
        $wvAll = $wv['laitteet']['all']['mittarit'] ?? []; ?>
    <section class="st-panel st-wv" aria-labelledby="st-p-wv">
      <h2 class="st-h2" id="st-p-wv"><?= h($T['s_wv']) ?></h2>
      <?php if ((int) $wv['n'] === 0): ?>
      <p class="st-note"><?= h($T['wv_empty']) ?></p>
      <?php else: ?>
      <p class="st-note"><?= h(sprintf($T['wv_note'], (int) ($wv['paivat'] ?? VITALS_JAKSO), $n((int) $wv['n']))) ?><?= (int) $wv['n'] < 20 ? ' · ' . h($T['wv_small']) : '' ?></p>
      <div class="st-wv__grid">
        <?php foreach (['lcp', 'inp', 'cls', 'ttfb'] as $m):
            $mm = $wvAll[$m] ?? ['p75' => null, 'n' => 0, 'jakauma' => [0, 0, 0]];
            $lvl = vitals_taso($mm['p75'], $m);
            [$jg, $jn, $jp] = $mm['jakauma']; ?>
        <div class="st-wv__card st-wv__card--<?= h($lvl) ?>">
          <div class="st-wv__lbl"><b><?= strtoupper($m) ?></b> <span><?= h($T['wv'][$m]) ?></span></div>
          <div class="st-wv__val st-c-<?= h($lvl) ?>"><?= h($wvTxt($mm['p75'], $m)) ?></div>
          <?php if ($mm['n'] > 0): ?>
          <div class="st-wv__dist" role="img" aria-label="<?= h(strtoupper($m) . ': ' . $T['wv_dist'][0] . ' ' . $jg . ' %, ' . $T['wv_dist'][1] . ' ' . $jn . ' %, ' . $T['wv_dist'][2] . ' ' . $jp . ' %') ?>">
            <span class="st-wv__seg st-wv__seg--ok" style="width:<?= $jg ?>%"></span><span class="st-wv__seg st-wv__seg--warn" style="width:<?= $jn ?>%"></span><span class="st-wv__seg st-wv__seg--crit" style="width:<?= $jp ?>%"></span>
          </div>
          <div class="st-wv__pct"><span class="st-c-ok"><?= $jg ?> %</span><span class="st-c-warn"><?= $jn ?> %</span><span class="st-c-crit"><?= $jp ?> %</span></div>
          <?php endif; ?>
          <div class="st-wv__dev">
            <?php foreach (['mobile', 'desktop'] as $dv):
                $dm = $wv['laitteet'][$dv]['mittarit'][$m] ?? null;
                if (!$dm || $dm['n'] === 0) { continue; } ?>
            <span><?= h($T[$dv]) ?> <b class="st-c-<?= h(vitals_taso($dm['p75'], $m)) ?>"><?= h($wvTxt($dm['p75'], $m)) ?></b></span>
            <?php endforeach; ?>
          </div>
          <?php if ($m === 'lcp' && (($wv['kaynnit']['ensi']['n'] ?? 0) > 0 || ($wv['kaynnit']['paluu']['n'] ?? 0) > 0)): ?>
          <div class="st-wv__dev" title="<?= h($T['wv_visit_t']) ?>">
            <?php foreach (['ensi' => 'wv_first', 'paluu' => 'wv_return'] as $kv => $kt):
                $kk = $wv['kaynnit'][$kv] ?? ['n' => 0, 'lcp' => null];
                if ($kk['n'] === 0) { continue; } ?>
            <span><?= h($T[$kt]) ?> <b class="st-c-<?= h(vitals_taso($kk['lcp'], 'lcp')) ?>"><?= h($wvTxt($kk['lcp'], 'lcp')) ?></b></span>
            <?php endforeach; ?>
          </div>
          <?php endif; ?>
        </div>
        <?php endforeach; ?>
      </div>
      <?php if (!empty($wv['sivut'])): ?>
      <div class="st-scroll">
      <table class="st-table st-wv__table">
        <thead><tr><th scope="col"><?= h($T['wv_page']) ?></th><th scope="col" class="st-num st-hide-s"><?= h($T['wv_n']) ?></th><th scope="col" class="st-num">LCP</th><th scope="col" class="st-num">INP</th><th scope="col" class="st-num">CLS</th></tr></thead>
        <tbody>
        <?php foreach ($wv['sivut'] as $sv): ?>
        <tr>
          <td><code><?= h($sv['sivu']) ?></code></td>
          <td class="st-num st-hide-s"><?= $n($sv['n']) ?></td>
          <?php foreach (['lcp', 'inp', 'cls'] as $m): ?>
          <td class="st-num st-c-<?= h(vitals_taso($sv[$m], $m)) ?>"><?= h($wvTxt($sv[$m], $m)) ?></td>
          <?php endforeach; ?>
        </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
      </div>
      <?php endif; ?>
      <p class="st-note"><?= h($T['wv_limits']) ?></p>
      <?php endif; ?>
    </section>
    <?php endif; ?>

    <section class="st-alerts" aria-labelledby="st-p-al">
      <h2 class="st-h2" id="st-p-al"><?= h($T['s_alerts']) ?></h2>
      <?php if (!$alerts): ?>
      <p class="st-alert st-alert--ok"><span class="st-sq" aria-hidden="true"></span><?= h($T['ok_all']) ?></p>
      <?php else: foreach ($alerts as [$lvl, $msg]): ?>
      <p class="st-alert st-alert--<?= h($lvl) ?>"><span class="st-sq" aria-hidden="true"></span><?= h($msg) ?></p>
      <?php endforeach; endif; ?>
    </section>
<?php endif; ?>
<?php if ($admin) { include __DIR__ . '/statuss_yllapito.php'; } ?>
