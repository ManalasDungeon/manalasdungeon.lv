<?php
/* Kävijätilastot — oma evästeetön laskuri (laskuri.php). Passkey-suojattu kuten muu ylläpito.
   Näyttää sivujen katselut päivittäin, suosituimmat sivut, kielet ja tapahtumat (linkkiklikkaukset ym.).
   Tiedoissa ei ole kävijäkohtaista tietoa: vain päivä, sivu, kieli ja määrä. noindex. */

require __DIR__ . '/passkey/guard.php';
require __DIR__ . '/db_config.php';

function h(string $s): string { return htmlspecialchars($s, ENT_QUOTES, 'UTF-8'); }
function luku(int $n): string { return number_format($n, 0, ',', ' '); }

$JAKSOT = [7 => '7 päivää', 30 => '30 päivää', 90 => '90 päivää', 365 => 'vuosi'];
$jakso  = (int)($_GET['j'] ?? 30);
if (!isset($JAKSOT[$jakso])) $jakso = 30;

$taulua = true;
try {
    $alku = (new DateTimeImmutable('today'))->modify('-' . ($jakso - 1) . ' days')->format('Y-m-d');
    $q = fn(string $sql) => (function () use ($sql, $alku) { $s = db()->prepare($sql); $s->execute([$alku]); return $s->fetchAll(); })();

    $paivat   = $q("SELECT diena, SUM(skaits) AS n FROM statistika WHERE veids = 'sivu' AND diena >= ? GROUP BY diena ORDER BY diena");
    $sivut    = $q("SELECT objekts, SUM(skaits) AS n FROM statistika WHERE veids = 'sivu' AND diena >= ? GROUP BY objekts ORDER BY n DESC LIMIT 25");
    $kielet   = $q("SELECT valoda, SUM(skaits) AS n FROM statistika WHERE veids = 'sivu' AND diena >= ? GROUP BY valoda ORDER BY n DESC");
    $tapaht   = $q("SELECT objekts, SUM(skaits) AS n FROM statistika WHERE veids = 'tapahtuma' AND diena >= ? GROUP BY objekts ORDER BY n DESC LIMIT 25");
} catch (PDOException $e) {
    if ($e->getCode() !== '42S02') throw $e;
    $taulua = false; $paivat = $sivut = $kielet = $tapaht = [];
}

// Päivät aukottomasti (myös nollapäivät näkyviin)
$perPaiva = array_column($paivat, 'n', 'diena');
$rivit = [];
for ($d = new DateTimeImmutable($alku ?? 'today'); $d <= new DateTimeImmutable('today'); $d = $d->modify('+1 day')) {
    $rivit[$d->format('Y-m-d')] = (int)($perPaiva[$d->format('Y-m-d')] ?? 0);
}
$yht   = array_sum($rivit);
$max   = max(1, ...array_values($rivit ?: [0]));
$tanaan = $rivit[date('Y-m-d')] ?? 0;
$kieliYht = max(1, array_sum(array_column($kielet, 'n')));

// Zinas-päivitysten otsikot (/blogi/12 → otsikko)
$otsikot = [];
foreach ($sivut as $s) {
    if (preg_match('#^/blogi/(\d+)$#', $s['objekts'], $m)) $otsikot[(int)$m[1]] = null;
}
if ($otsikot) {
    $in = implode(',', array_map('intval', array_keys($otsikot)));
    foreach (db()->query("SELECT id, virsraksts FROM zinas WHERE id IN ($in)") as $r) $otsikot[(int)$r['id']] = $r['virsraksts'];
}
$nimi = static function (string $o) use ($otsikot): string {
    if (preg_match('#^/blogi/(\d+)$#', $o, $m) && !empty($otsikot[(int)$m[1]])) return $o . ' — ' . $otsikot[(int)$m[1]];
    return $o;
};
?>
<!DOCTYPE html>
<html lang="fi"><head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="robots" content="noindex, nofollow">
<title>Kävijätilastot — Manalas Dungeon</title>
<link rel="stylesheet" href="blogi_admin.css">
<link rel="stylesheet" href="tilastot.css">
</head>
<body class="ba-body">
<div class="ba-wrap">
  <div class="ba-head">
    <h1>Kävijätilastot</h1>
    <div class="ti-nav">
      <a class="ba-logout" href="blogi_admin.php">Ziņas</a>
      <a class="ba-logout" href="viesu_admin.php">Vieraskirja</a>
    </div>
  </div>

  <nav class="ti-jaksot" aria-label="Aikaväli">
    <?php foreach ($JAKSOT as $j => $t): ?>
      <a href="?j=<?= $j ?>"<?= $j === $jakso ? ' aria-current="page"' : '' ?>><?= h($t) ?></a>
    <?php endforeach; ?>
  </nav>

  <?php if (!$taulua): ?>
    <p class="ba-msg">Tilastoja ei ole vielä kertynyt. Laskuri luo taulun itse ensimmäisellä käynnillä.</p>
  <?php endif; ?>

  <div class="ti-kortit">
    <div class="ti-luku"><span><?= luku($yht) ?></span>sivun katselua (<?= h($JAKSOT[$jakso]) ?>)</div>
    <div class="ti-luku"><span><?= luku((int)round($yht / max(1, count($rivit)))) ?></span>keskimäärin päivässä</div>
    <div class="ti-luku"><span><?= luku($tanaan) ?></span>tänään</div>
  </div>

  <section class="ba-card">
    <h2 class="ba-sub">Katselut päivittäin</h2>
    <div class="ti-pylvaat" role="img" aria-label="Sivun katselut päivittäin, yhteensä <?= luku($yht) ?>">
      <?php foreach ($rivit as $pv => $n): ?>
        <div class="ti-pylvas" title="<?= h(date('d.m.Y', strtotime($pv))) ?>: <?= luku($n) ?>">
          <span style="height:<?= round($n / $max * 100, 1) ?>%"></span>
        </div>
      <?php endforeach; ?>
    </div>
    <div class="ti-akseli"><span><?= h(date('d.m.', strtotime(array_key_first($rivit)))) ?></span><span>huippu <?= luku($max) ?>/pv</span><span><?= h(date('d.m.')) ?></span></div>
  </section>

  <div class="ti-kaksi">
    <section class="ba-card">
      <h2 class="ba-sub">Suosituimmat sivut</h2>
      <?php if (!$sivut): ?><p class="ti-tyhja">Ei katseluja tällä aikavälillä.</p><?php else: ?>
      <table class="ti-taulu">
        <thead><tr><th scope="col">Sivu</th><th scope="col">Katselut</th></tr></thead>
        <tbody>
        <?php foreach ($sivut as $s): ?>
          <tr><td><?= h($nimi($s['objekts'])) ?></td><td><?= luku((int)$s['n']) ?></td></tr>
        <?php endforeach; ?>
        </tbody>
      </table>
      <?php endif; ?>
    </section>

    <div>
      <section class="ba-card">
        <h2 class="ba-sub">Kielet</h2>
        <?php if (!$kielet): ?><p class="ti-tyhja">—</p><?php endif; ?>
        <?php foreach ($kielet as $k): $p = round($k['n'] / $kieliYht * 100); ?>
          <div class="ti-kieli">
            <strong><?= h(strtoupper($k['valoda'])) ?></strong>
            <span class="ti-palkki"><span style="width:<?= $p ?>%"></span></span>
            <span><?= $p ?> %</span>
          </div>
        <?php endforeach; ?>
      </section>

      <section class="ba-card">
        <h2 class="ba-sub">Tapahtumat</h2>
        <?php if (!$tapaht): ?><p class="ti-tyhja">Ei tapahtumia tällä aikavälillä.</p><?php else: ?>
        <table class="ti-taulu">
          <tbody>
          <?php foreach ($tapaht as $t): ?>
            <tr><td><?= h($t['objekts']) ?></td><td><?= luku((int)$t['n']) ?></td></tr>
          <?php endforeach; ?>
          </tbody>
        </table>
        <?php endif; ?>
      </section>
    </div>
  </div>

  <p class="ti-huom">Laskuri ei käytä evästeitä eikä tallenna kävijöistä mitään (ei IP-osoitteita, selaimia tai tunnisteita),
    joten yhtä kävijää ei voi erottaa toisesta: luvut ovat sivujen katseluja, eivät kävijöitä. Robotit ja automaattiset selaimet
    eivät näy luvuissa. Päivärivit säilytetään 2 vuotta.</p>
</div>
</body>
</html>
