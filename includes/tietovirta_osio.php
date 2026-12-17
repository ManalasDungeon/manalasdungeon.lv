<?php
/**
 * Arkkitehtuurisivun Tietovirrat-osio: lähde → taustatyö → JSON → sivu, piirrettynä inline-SVG:nä.
 * Data: data/tietovirta.json (scripts/tietovirta.py lukee sen lähdekoodista jokaisessa julkaisussa).
 * Käyttö: include arhitektura.php:n <main>-osassa ($lang, $T, h() ja tietovirta_data() käytettävissä).
 */

$tv = tietovirta_data();
if (!$tv) { return; }

$vl = (isset($lang) && in_array($lang, ['lv', 'en', 'fi'], true)) ? $lang : 'lv';
$VT = [
    'lv' => ['lead' => 'No kurienes dati nāk un kur tie nonāk. Diagramma tiek veidota automātiski no pirmkoda ar katru publicēšanu, tāpēc tā vienmēr atbilst tam, kas ir tiešsaistē.',
             'cols' => ['Avoti', 'Fona darbi (Python)', 'Dati (JSON)', 'Lapas'],
             'run' => ['cron-5min' => 'cron · ik 5 min', 'cron-hourly' => 'cron · ik stundu', 'cron-daily' => 'cron · reizi dienā', 'deploy' => 'publicējot',
                       'actions-schedule' => 'GitHub Actions · grafiks', 'actions-push' => 'GitHub Actions · katrs push'],
             'special' => ['git' => 'Git vēsture', 'code' => 'Pirmkods', 'email' => 'E-pasta brīdinājums', 'errorlog' => 'PHP kļūdu žurnāls',
                           'server' => 'Serveris (cPanel)', 'accesslog' => 'Piekļuves žurnāls'],
             'live' => 'Skatīt rezultātu tiešraidē: servera statuss',
             'back' => 'Dzeltenā bultiņa: katra testu palaišana saglabā testu skaitu GitHub, no kurienes laatu.py to nolasa.',
             'cap' => 'Python fona darbi raksta JSON failus, PHP lapas tos tikai lasa — lapa nekad negaida ārēju servisu. Ja avots nav pieejams, paliek iepriekšējie dati.',
             'aria' => 'Datu plūsmas: %d avoti, %d fona darbi, %d datu faili, %d lapas'],
    'en' => ['lead' => 'Where the data comes from and where it goes. The diagram is generated from the source code on every deploy, so it always matches what is live.',
             'cols' => ['Sources', 'Background jobs (Python)', 'Data (JSON)', 'Pages'],
             'run' => ['cron-5min' => 'cron · every 5 min', 'cron-hourly' => 'cron · hourly', 'cron-daily' => 'cron · daily', 'deploy' => 'on deploy',
                       'actions-schedule' => 'GitHub Actions · scheduled', 'actions-push' => 'GitHub Actions · every push'],
             'special' => ['git' => 'Git history', 'code' => 'Source code', 'email' => 'Email alert', 'errorlog' => 'Server error log',
                           'server' => 'Server (cPanel)', 'accesslog' => 'Server access log'],
             'live' => 'See it live: server status',
             'back' => 'Yellow arrow: every test run stores its test counts on GitHub, where laatu.py reads them.',
             'cap' => 'Python background jobs write JSON files and the PHP pages only read them — a page never waits for an outside service. If a source is down, the previous data stays.',
             'aria' => 'Data flows: %d sources, %d background jobs, %d data files, %d pages'],
    'fi' => ['lead' => 'Mistä data tulee ja minne se menee. Kaavio luodaan lähdekoodista jokaisella julkaisulla, joten se vastaa aina verkossa olevaa versiota.',
             'cols' => ['Lähteet', 'Taustatyöt (Python)', 'Data (JSON)', 'Sivut'],
             'run' => ['cron-5min' => 'cron · 5 min välein', 'cron-hourly' => 'cron · tunneittain', 'cron-daily' => 'cron · päivittäin', 'deploy' => 'julkaisussa',
                       'actions-schedule' => 'GitHub Actions · ajastettu', 'actions-push' => 'GitHub Actions · joka push'],
             'special' => ['git' => 'Git-historia', 'code' => 'Lähdekoodi', 'email' => 'Sähköpostihälytys', 'errorlog' => 'PHP-virheloki',
                           'server' => 'Palvelin (cPanel)', 'accesslog' => 'Access-loki'],
             'live' => 'Katso tulos suorana: palvelimen tila',
             'back' => 'Keltainen nuoli: jokainen testiajo tallentaa testimäärät GitHubiin, josta laatu.py lukee ne.',
             'cap' => 'Python-taustatyöt kirjoittavat JSON-tiedostoja ja PHP-sivut vain lukevat niitä — sivu ei koskaan odota ulkoista palvelua. Jos lähde ei vastaa, edellinen data jää voimaan.',
             'aria' => 'Tietovirrat: %d lähdettä, %d taustatyötä, %d datatiedostoa, %d sivua'],
];
$vt = $VT[$vl];

// Sarakkeet: [solmut, x, leveys]; solmun teksti ja alarivi
$tv_cols = [
    ['src', array_values(array_filter((array) ($tv['sources'] ?? []), 'is_array')), 6, 150],
    ['job', array_values(array_filter((array) ($tv['jobs'] ?? []), 'is_array')), 212, 156],
    ['dat', array_values(array_filter((array) ($tv['data'] ?? []), 'is_array')), 424, 140],
    ['page', array_values(array_filter((array) ($tv['pages'] ?? []), 'is_array')), 630, 124],
];
$PITCH = 46; $NH = 34; $TOP = 44;
$tv_rows = max(array_map(fn($c) => count($c[1]), $tv_cols));
$H = $TOP + $tv_rows * $PITCH + 10;
$tv_pos = [];      // id => [x, y, w, sarake]
foreach ($tv_cols as $ci => [$kind, $nodes, $x, $w]) {
    $y0 = $TOP + ($tv_rows - count($nodes)) * $PITCH / 2;
    foreach ($nodes as $i => $n) {
        $tv_pos[(string) ($n['id'] ?? '')] = [$x, $y0 + $i * $PITCH, $w, $ci];
    }
}
$tv_label = static function (array $n, string $kind) use ($vt): array {
    $id = (string) ($n['id'] ?? '');
    if ($kind === 'job') { return [$id . '.py', $vt['run'][(string) ($n['run'] ?? '')] ?? '']; }
    if ($kind === 'page') { return [$id, '']; }
    return [$vt['special'][$id] ?? (string) ($n['label'] ?? $id), ''];
};
?>
    <section class="ar-sec" id="dataflow">
      <h2 class="pf-h2"><?= h($T['nav']['dataflow'] ?? 'Tietovirrat') ?></h2>
      <p class="pf-section__lead"><?= h($vt['lead']) ?></p>

      <figure class="ar-fig ar-flow" data-reveal>
        <div class="ar-fig__scroll">
        <svg class="ar-flow__svg" viewBox="0 0 760 <?= (int) $H ?>" role="img"
             aria-label="<?= h(sprintf($vt['aria'], count($tv_cols[0][1]), count($tv_cols[1][1]), count($tv_cols[2][1]), count($tv_cols[3][1]))) ?>">
          <defs>
            <marker id="ar-flow-arrow" viewBox="0 0 8 8" refX="7" refY="4" markerWidth="7" markerHeight="7" orient="auto-start-reverse">
              <path d="M0,0 L8,4 L0,8 Z" class="ar-flow__tip"/></marker>
            <marker id="ar-flow-arrow-back" viewBox="0 0 8 8" refX="7" refY="4" markerWidth="7" markerHeight="7" orient="auto-start-reverse">
              <path d="M0,0 L8,4 L0,8 Z" class="ar-flow__tip ar-flow__tip--back"/></marker>
          </defs>

          <?php foreach ($tv_cols as [$kind, $nodes, $x, $w]): ?>
          <text class="ar-flow__head" x="<?= $x + $w / 2 ?>" y="18"><?= h($vt['cols'][array_search($kind, ['src', 'job', 'dat', 'page'], true)]) ?></text>
          <?php endforeach; ?>

          <?php foreach ((array) $tv['edges'] as $ei => $e):
              if (!is_array($e) || count($e) !== 2 || !isset($tv_pos[$e[0]], $tv_pos[$e[1]])) { continue; }
              [$ax, $ay, $aw, $ac] = $tv_pos[$e[0]];
              [$bx, $by, $bw, $bc] = $tv_pos[$e[1]];
              $y1 = $ay + $NH / 2; $y2 = $by + $NH / 2;
              if ($bc > $ac) {                       // eteenpäin: oikealta reunalta vasempaan
                  $x1 = $ax + $aw; $x2 = $bx - 2; $dx = ($x2 - $x1) / 2;
                  $d = "M$x1,$y1 C" . ($x1 + $dx) . ",$y1 " . ($x2 - $dx) . ",$y2 $x2,$y2";
                  $cls = '';
              } else {                               // takaisin (CI → GitHub API): kaari alakautta
                  $x1 = $ax; $x2 = $bx + $bw + 2;
                  $d = "M$x1,$y1 C" . ($x1 - 34) . "," . ($y1 + 26) . " " . ($x2 + 34) . "," . ($y2 + 26) . " $x2,$y2";
                  $cls = ' ar-flow__edge--back';
              } ?>
          <path class="ar-flow__edge<?= $cls ?>" d="<?= $d ?>" style="--d: <?= round(($ei % 7) * 0.15, 2) ?>s"
                marker-end="url(#ar-flow-arrow<?= $cls ? '-back' : '' ?>)"/>
          <?php endforeach; ?>

          <?php foreach ($tv_cols as [$kind, $nodes, $x, $w]): foreach ($nodes as $n):
              [$px, $py] = $tv_pos[(string) ($n['id'] ?? '')];
              [$l1, $l2] = $tv_label($n, $kind);
              $is_alert = ($n['id'] ?? '') === 'email'; ?>
          <g class="ar-flow__node ar-flow__node--<?= $kind ?><?= $is_alert ? ' ar-flow__node--alert' : '' ?>">
            <rect x="<?= $px ?>" y="<?= $py ?>" width="<?= $w ?>" height="<?= $NH ?>" rx="9"/>
            <?php if ($l2 !== ''): ?>
            <text x="<?= $px + $w / 2 ?>" y="<?= $py + 14 ?>"><?= h($l1) ?></text>
            <text class="ar-flow__sub" x="<?= $px + $w / 2 ?>" y="<?= $py + 27 ?>"><?= h($l2) ?></text>
            <?php else: ?>
            <text x="<?= $px + $w / 2 ?>" y="<?= $py + 21 ?>"><?= h($l1) ?></text>
            <?php endif; ?>
          </g>
          <?php endforeach; endforeach; ?>
        </svg>
        </div>
        <figcaption><span><?= h($vt['cap']) ?> <?= h($vt['back']) ?><span class="ar-scrollhint"> · <?= h($T['scroll'] ?? '') ?></span></span></figcaption>
      </figure>
      <p class="ar-live"><a href="<?= h(page_url('statuss', $vl)) ?>"><span class="ar-live__valo" aria-hidden="true"></span><?= h($vt['live']) ?> &rarr;</a></p>
    </section>
