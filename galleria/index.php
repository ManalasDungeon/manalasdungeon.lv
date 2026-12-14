<?php
declare(strict_types=1);
require __DIR__ . '/lib/bootstrap.php';
require __DIR__ . '/lib/layout.php';
start_session();
lang();

if (!gallery_unlocked()) {
    $q = array_intersect_key($_GET, array_flip(['a', 'p']));
    header('Location: portti.php' . ($q ? '?' . http_build_query(['r' => http_build_query($q)]) : ''));
    exit;
}

$photos = photos_all();
$albums = albums_all();
$stats  = album_stats($photos, $albums);
$view   = isset($_GET['a']) && is_string($_GET['a']) ? $_GET['a'] : '';

/* Etusivu: albumikortit. Jos albumeja ei ole, näytetään suoraan kaikki kuvat. */
if ($view === '' && !$albums) {
    $view = 'kaikki';
}

if ($view === '') {
    $cards = [];
    if ($photos) {
        $all = ['count' => count($photos), 'min' => PHP_INT_MAX, 'max' => 0, 'cover' => null];
        foreach ($stats as $s) {
            $all['min'] = min($all['min'], $s['min']);
            if ($s['max'] >= $all['max']) {
                $all['max'] = $s['max'];
                $all['cover'] = $s['newest'];
            }
        }
        $cards[] = ['href' => '?a=kaikki', 'name' => t('all'), 's' => $all, 'wide' => true];
    }
    $list = [];
    foreach ($albums as $a) {
        if (!empty($stats[$a['id']])) {
            $list[] = ['href' => '?a=' . rawurlencode($a['id']), 'name' => $a['name'], 's' => $stats[$a['id']]];
        }
    }
    usort($list, fn($x, $y) => $y['s']['max'] <=> $x['s']['max']);
    $cards = array_merge($cards, $list);
    if (!empty($stats['']) && $list) {
        $cards[] = ['href' => '?a=_muut', 'name' => t('other'), 's' => $stats['']];
    }

    page_head(site_title());
    ?>
<main class="wrap">
  <section class="hero">
    <h1><?= h(site_title()) ?></h1>
    <?php if (site_subtitle() !== ''): ?><p class="sub"><?= h(site_subtitle()) ?></p><?php endif; ?>
    <?php if ($photos): ?><p class="meta"><?= h(t_count(count($photos))) ?> · <?= h(t_albums(count($list))) ?></p><?php endif; ?>
  </section>
  <?php if (!$cards): ?>
    <p class="empty"><?= h(t('empty')) ?></p>
  <?php else: ?>
  <section class="cards">
    <?php foreach ($cards as $c): $cv = $c['s']['cover'];
        $y1 = date('Y', (int) $c['s']['min']); $y2 = date('Y', (int) $c['s']['max']); ?>
      <a class="card<?= !empty($c['wide']) ? ' wide' : '' ?>" href="<?= h($c['href']) ?>">
        <span class="card-img" style="background-color:<?= h($cv['color'] ?? '#e6dccb') ?>">
          <?php if ($cv): ?>
            <img src="<?= h(media_url($cv, !empty($c['wide']) ? 'l' : 't')) ?>" alt="" loading="lazy" decoding="async"
                 width="<?= (int) $cv['tw'] ?>" height="<?= (int) $cv['th'] ?>">
          <?php endif; ?>
        </span>
        <span class="card-body">
          <strong><?= h($c['name']) ?></strong>
          <span class="tags">
            <span><?= h(t_count((int) $c['s']['count'])) ?></span>
            <span><?= h($y1 === $y2 ? $y1 : $y1 . '–' . $y2) ?></span>
          </span>
        </span>
      </a>
    <?php endforeach; ?>
  </section>
  <?php endif; ?>
</main>
<?php
    page_foot();
    exit;
}

/* Kuvanäkymä */
if ($view === 'kaikki') {
    $title = t('all');
    $list = photos_filtered($photos, null, false);
    $grouped = true;
} elseif ($view === '_muut') {
    $title = t('other');
    $list = photos_filtered($photos, '', false);
    $grouped = true;
} elseif (isset($albums[$view])) {
    $title = $albums[$view]['name'];
    $list = photos_filtered($photos, $view, true);   // albumit aikajärjestyksessä alusta loppuun
    $grouped = false;
} else {
    http_response_code(404);
    page_head(t('notfound'));
    echo '<main class="wrap"><p class="empty">' . h(t('notfound')) . ' <a href="./">' . h(t('back')) . '</a></p></main>';
    page_foot();
    exit;
}

$per   = max(12, (int) cfg('per_page', 120));
$pages = max(1, (int) ceil(count($list) / $per));
$page  = min($pages, max(1, (int) ($_GET['p'] ?? 1)));
$slice = array_slice($list, ($page - 1) * $per, $per);
$origOn = cfg('keep_originals', true) && cfg('original_download', false);

page_head($title, true);
?>
<main class="wrap">
  <section class="hero small">
    <?php if ($albums): ?><a class="back" href="./">← <?= h(t('back')) ?></a><?php endif; ?>
    <h1><?= h($title) ?></h1>
    <p class="meta"><?= h(t_count(count($list))) ?><?php if ($list):
        $a = end($list)['taken']; $b = reset($list)['taken']; [$a, $b] = [min($a, $b), max($a, $b)]; ?>
      · <?= h(t_date((int) $a)) ?><?= date('Ymd', (int) $a) !== date('Ymd', (int) $b) ? ' – ' . h(t_date((int) $b)) : '' ?><?php endif; ?></p>
  </section>

  <?php if (!$slice): ?>
    <p class="empty"><?= h(t('empty')) ?></p>
  <?php else: ?>
  <div class="pswp-gallery" <?= $origOn ? 'data-orig="1"' : '' ?>
       data-t-close="<?= h(t('close')) ?>" data-t-zoom="<?= h(t('zoom')) ?>"
       data-t-prev="<?= h(t('prev_img')) ?>" data-t-next="<?= h(t('next_img')) ?>"
       data-t-error="<?= h(t('error_img')) ?>" data-t-download="<?= h(t('download')) ?>">
    <?php
    $month = null;
    $open = false;
    foreach ($slice as $p):
        $m = date('Y-m', (int) $p['taken']);
        if (!$open || ($grouped && $m !== $month)):
            if ($open) echo "</div>\n";
            if ($grouped): ?><h2 class="month"><?= h(t_month((int) $p['taken'])) ?></h2><?php endif; ?>
            <div class="grid">
        <?php
            $open = true;
            $month = $m;
        endif;
        $r = round($p['tw'] / max(1, $p['th']), 4);
        ?>
      <a class="ph" href="<?= h(media_url($p, 'l')) ?>"
         data-pswp-width="<?= (int) $p['w'] ?>" data-pswp-height="<?= (int) $p['h'] ?>"
         data-caption="<?= h($p['caption'] ?? '') ?>" data-date="<?= h(t_date((int) $p['taken'])) ?>"
         <?= $origOn && !empty($p['oext']) ? 'data-orig="orig.php?id=' . h($p['id']) . '"' : '' ?>
         style="--r:<?= $r ?>;background-color:<?= h($p['color'] ?? '#333') ?>">
        <i></i>
        <img src="<?= h(media_url($p, 't')) ?>" alt="<?= h($p['caption'] ?? '') ?>" loading="lazy" decoding="async"
             width="<?= (int) $p['tw'] ?>" height="<?= (int) $p['th'] ?>">
        <?php if (!empty($p['caption'])): ?><span class="cap"><?= h($p['caption']) ?></span><?php endif; ?>
      </a>
    <?php endforeach; if ($open) echo "</div>\n"; ?>
  </div>

  <?php if ($pages > 1): ?>
  <nav class="pager">
    <?php if ($page > 1): ?><a href="<?= h(qs(['p' => $page - 1])) ?>">← <?= h(t('prev')) ?></a><?php else: ?><span></span><?php endif; ?>
    <span><?= h(t('page', $page, $pages)) ?></span>
    <?php if ($page < $pages): ?><a href="<?= h(qs(['p' => $page + 1])) ?>"><?= h(t('next')) ?> →</a><?php else: ?><span></span><?php endif; ?>
  </nav>
  <?php endif; ?>
  <?php endif; ?>
</main>
<?php
page_foot();
