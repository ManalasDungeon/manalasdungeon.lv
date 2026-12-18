<?php
/**
 * Tilapaneelin ylläpito-osa: vain passkeyllä kirjautuneelle (statuss_admin()). Suomeksi kuten muu ylläpito.
 * Data: ~/scripts/tila_yksityinen.json (verkkojuuren ulkopuolella). Odottaa muuttujat $lang ja $time.
 *
 * @var callable(mixed, string=): string $time
 */
if (!isset($admin) || $admin !== true) { return; }

$p = tila_yksityinen();
$b = static fn($v): string => st_bytes((float) $v, 'fi');
$fmtUsage = static function (array $u) use ($b): array {
    $f = (string) ($u['fmt'] ?? '');
    $one = static function ($v) use ($f, $b): string {
        if ($v === null) { return '∞'; }
        if (str_contains($f, 'byte')) { return $b($v); }
        if (str_contains($f, 'percent')) { return st_num((float) $v, 0, 'fi') . ' %'; }
        return st_num((float) $v, 0, 'fi');
    };
    return [$one($u['usage'] ?? 0), $one($u['max'] ?? null)];
};
?>
<section class="st-admin" aria-labelledby="st-adm">
  <h2 class="st-h2 st-admin__title" id="st-adm"><span class="st-lock" aria-hidden="true">🔒</span> Ylläpito
    <a class="st-admin__link" href="/tilastot.php">Kävijätilastot &rarr;</a>
    <a class="st-admin__link" href="/passkey/manage.php">Laitteet &rarr;</a></h2>

  <?php if (!$p): ?>
  <p class="st-empty">Ylläpidon dataa ei ole vielä (~/scripts/tila_yksityinen.json). Se syntyy tila.py:n ensimmäisellä ajolla.</p>
  <?php else: ?>
  <div class="st-admin__grid">

    <?php if (!empty($p['usages']) && is_array($p['usages'])): ?>
    <section class="st-panel" aria-labelledby="st-a-res">
      <h3 class="st-h2" id="st-a-res">Resurssit (cPanel)</h3>
      <?php foreach ($p['usages'] as $u):
          if (!is_array($u)) { continue; }
          $pct = !empty($u['max']) ? (float) $u['usage'] / (float) $u['max'] * 100 : null;
          [$uu, $mm] = $fmtUsage($u); ?>
      <div class="st-row st-row--wide">
        <span><?= h((string) ($u['label'] ?? $u['id'] ?? '')) ?></span>
        <?= st_bar($pct ?? 0, st_level($pct, 75, 90)) ?>
        <span><?= h($uu) ?> / <?= h($mm) ?></span>
      </div>
      <?php endforeach; ?>
      <?php if (!empty($p['usages_time'])): ?><p class="st-note">Haettu <?= $time($p['usages_time']) ?> (5 min välein, ennen muita mittauksia)</p><?php endif; ?>
    </section>
    <?php endif; ?>

    <?php if (!empty($p['dirs']['items']) && is_array($p['dirs']['items'])): $dt = max(1, (int) ($p['dirs']['total'] ?? 1)); ?>
    <section class="st-panel" aria-labelledby="st-a-fs">
      <h3 class="st-h2" id="st-a-fs">Tiedostot · public_html <span class="st-mut"><?= h($b($p['dirs']['total'] ?? 0)) ?></span></h3>
      <?php foreach ($p['dirs']['items'] as [$name, $size]): ?>
      <div class="st-row st-row--wide"><span><code><?= h((string) $name) ?></code></span><?= st_bar((int) $size / $dt * 100, 'info') ?><span><?= h($b($size)) ?></span></div>
      <?php endforeach; ?>
      <?php if (!empty($p['mem']['total_kb'])): ?>
      <p class="st-note">Palvelimen muisti (jaettu): vapaana <?= h($b((int) $p['mem']['avail_kb'] * 1024)) ?> / <?= h($b((int) $p['mem']['total_kb'] * 1024)) ?></p>
      <?php endif; ?>
    </section>
    <?php endif; ?>

    <?php
    $phpBr  = PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION;
    $phpNew = $p['php_latest']['versions'][$phpBr] ?? null;
    $phpNew = is_string($phpNew) && preg_match('/^\d+\.\d+\.\d+$/', $phpNew) ? $phpNew : null;
    $phpCmp = $phpNew === null ? null : version_compare(PHP_VERSION, $phpNew);   // -1 vanhempi, 0 sama, 1 uudempi
    $phpTxt = match ($phpCmp) {
        null    => 'ei tietoa',
        -1      => '⚠ päivitys odottaa (nano.lv asentaa)',
        0       => '✓ ajan tasalla',
        default => '✓ ajan tasalla',
    };
    ?>
    <section class="st-panel st-panel--span" aria-labelledby="st-a-php">
      <h3 class="st-h2" id="st-a-php">PHP <span class="st-mut">(ei näy julkisella sivulla)</span></h3>
      <table class="st-kv">
        <tr><th scope="row">Verkkosivujen PHP</th><td><?= h(PHP_VERSION) ?> <span class="st-mut">(<?= h(PHP_SAPI) ?>)</span></td></tr>
        <tr><th scope="row">Uusin <?= h($phpBr) ?>.x (php.net)</th><td><?= $phpNew !== null ? h($phpNew) : '—' ?></td></tr>
        <tr><th scope="row">Tietoturvapäivitykset</th>
            <td class="st-c-<?= $phpCmp === null ? 'none' : ($phpCmp < 0 ? 'warn' : 'ok') ?>"><?= h($phpTxt) ?></td></tr>
      </table>
      <?php if ($phpCmp === 1): ?><p class="st-note">Palvelimen PHP on uudempi kuin php.netin viimeksi tarkistettu tieto; luku päivittyy seuraavalla tarkistuksella.</p><?php endif; ?>
      <?php if (!empty($p['php_latest']['time'])): ?><p class="st-note">php.net tarkistettu <?= $time($p['php_latest']['time']) ?> (kaksi kertaa vuorokaudessa)</p><?php endif; ?>
    </section>

    <?php $e = is_array($p['errors'] ?? null) ? $p['errors'] : null; if ($e): ?>
    <section class="st-panel st-panel--span" aria-labelledby="st-a-err">
      <h3 class="st-h2" id="st-a-err">Virheet 24 h <span class="st-c-<?= (int) ($e['total'] ?? 0) > 0 ? 'warn' : 'ok' ?>"><?= (int) ($e['total'] ?? 0) ?></span></h3>
      <?php if (!empty($e['levels'])): ?>
      <p class="st-note"><?php foreach ($e['levels'] as $lv => $c): ?><span class="st-tag"><?= h((string) $lv) ?> <?= (int) $c ?></span> <?php endforeach; ?></p>
      <?php endif; ?>
      <div class="st-scroll">
      <table class="st-table">
        <thead><tr><th scope="col">Loki</th><th scope="col">24 h</th><th scope="col">Koko</th><th scope="col">Viimeisin</th></tr></thead>
        <tbody>
        <?php foreach ($e['logs'] ?? [] as $l): if (!is_array($l)) { continue; } ?>
        <tr><td><code><?= h((string) $l['log']) ?></code></td><td class="st-c-<?= (int) $l['n24'] > 0 ? 'warn' : 'ok' ?>"><?= (int) $l['n24'] ?></td>
            <td><?= h($b($l['bytes'] ?? 0)) ?></td><td><?= !empty($l['last']) ? $time($l['last']) : '—' ?></td></tr>
        <?php endforeach; ?>
        </tbody>
      </table>
      </div>
      <?php if (!empty($e['top'])): ?>
      <ul class="st-errlist">
        <?php foreach ($e['top'] as $s): if (!is_array($s)) { continue; }
            $lvl = in_array($s['level'] ?? '', ['Fatal error', 'Parse error'], true) ? 'crit' : (in_array($s['level'] ?? '', ['Warning', 'Sovellusvirhe'], true) ? 'warn' : 'none'); ?>
        <li><span class="st-c-<?= $lvl ?>"><?= h((string) $s['level']) ?> ×<?= (int) $s['count'] ?></span>
            <span class="st-errlist__msg"><?= h((string) $s['msg']) ?></span>
            <?php if (!empty($s['file'])): ?><code><?= h((string) $s['file']) ?><?= !empty($s['line']) ? ':' . h((string) $s['line']) : '' ?></code><?php endif; ?></li>
        <?php endforeach; ?>
      </ul>
      <?php endif; ?>
    </section>
    <?php endif; ?>

    <?php $t = is_array($p['traffic'] ?? null) ? $p['traffic'] : null; if ($t): ?>
    <section class="st-panel" aria-labelledby="st-a-top">
      <h3 class="st-h2" id="st-a-top">Suosituimmat sivut 24 h <span class="st-mut"><?= (int) ($t['unique_ips'] ?? 0) ?> eri osoitetta</span></h3>
      <table class="st-kv st-kv--list">
        <?php foreach ($t['top_pages'] ?? [] as [$path, $c]): ?><tr><th scope="row"><code><?= h((string) $path) ?></code></th><td><?= (int) $c ?></td></tr><?php endforeach; ?>
      </table>
    </section>
    <section class="st-panel" aria-labelledby="st-a-404">
      <h3 class="st-h2" id="st-a-404">404 ja robotit 24 h</h3>
      <table class="st-kv st-kv--list">
        <?php foreach ($t['top_404'] ?? [] as [$path, $c]): ?><tr><th scope="row"><code><?= h((string) $path) ?></code></th><td class="st-c-warn"><?= (int) $c ?></td></tr><?php endforeach; ?>
      </table>
      <p class="st-note"><?php foreach ($t['bots'] ?? [] as [$name, $c]): ?><span class="st-tag"><?= h((string) $name) ?> <?= (int) $c ?></span> <?php endforeach; ?></p>
    </section>
    <?php endif; ?>

    <?php if (!empty($p['backups']) && is_array($p['backups'])): ?>
    <section class="st-panel" aria-labelledby="st-a-bk">
      <h3 class="st-h2" id="st-a-bk">Varmuuskopiot</h3>
      <table class="st-kv st-kv--list">
        <?php foreach ($p['backups'] as $k): if (!is_array($k)) { continue; } ?>
        <tr><th scope="row"><code><?= h((string) $k['name']) ?></code></th><td><?= h($b($k['bytes'] ?? 0)) ?> · <?= $time($k['time'] ?? '') ?></td></tr>
        <?php endforeach; ?>
      </table>
    </section>
    <?php endif; ?>

  </div>
  <?php endif; ?>
</section>
