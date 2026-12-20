<?php
require_once __DIR__ . '/includes/bootstrap.php';   // yhteiset apufunktiot, kieli, <head>-palat
require_once __DIR__ . '/includes/henkilo.php';      // Person-rakenne (tekijä)
require_once __DIR__ . '/includes/tapaukset.php';    // tarinoiden sisältö
/**
 * Portfolion case-tarina: /portfolio/<slug> (.htaccess → tapaus.php?t=<slug>).
 * Ongelma → ratkaisu → vuo → päätökset → tulokset → opitut → koodi. Kolme kieltä.
 */

$lang = site_lang();
$slug = (string) ($_GET['t'] ?? '');
$C    = in_array($slug, tapaus_slugit(), true) ? tapaus($slug, $lang) : null;
if ($C === null) {
    http_response_code(404);
    require __DIR__ . '/404.php';
    exit;
}
$U      = tapaus_ui($lang);
$q      = $lang === SITE_DEFAULT_LANG ? '' : '?lang=' . $lang;
$pfUrl  = page_url('portfolio', $lang);
$repo   = 'https://github.com/ManalasDungeon/manalasdungeon.lv/blob/main/';
$flag   = ['lv' => '🇱🇻', 'en' => '🇬🇧', 'fi' => '🇫🇮'];
$locale = ['lv' => 'lv_LV', 'en' => 'en_GB', 'fi' => 'fi_FI'];
$title  = $C['title'] . ' — ' . $U['case'] . ' · Marko Nakari';
$liveUrl = $C['live'] ? page_url((string) $C['live'], $lang) : null;
$muut   = array_values(array_filter(tapaus_slugit(), static fn($s) => $s !== $slug));

$ld = [
    '@context'      => 'https://schema.org',
    '@type'         => 'TechArticle',
    'headline'      => $C['title'],
    'description'   => $C['summary'],
    'url'           => tapaus_url($slug, $lang),
    'inLanguage'    => $lang,
    'image'         => jakokuva_url('case_' . $slug, $lang),
    'datePublished' => '2026-12-18',
    'dateModified'  => date('Y-m-d', @filemtime(__DIR__ . '/includes/tapaukset.php') ?: time()),
    'keywords'      => implode(', ', $C['tags']),
    'author'        => array_diff_key(henkilo_ld($lang), ['@context' => 1]),
];
?>
<!DOCTYPE html>
<html lang="<?= $lang ?>">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<?= head_analytics('') ?>
<title><?= h($title) ?></title>
<meta name="description" content="<?= h($C['summary']) ?>">
<meta name="author" content="Marko Nakari">
<meta name="robots" content="index, follow">
<meta name="theme-color" content="#9E1B32">
<?= head_alternates(static fn(string $lg): string => tapaus_url($slug, $lg), $lang, '') ?>
<meta property="og:type" content="article">
<meta property="og:site_name" content="Manalas Dungeon">
<meta property="og:title" content="<?= h($C['title']) ?>">
<meta property="og:description" content="<?= h($C['summary']) ?>">
<meta property="og:url" content="<?= h(tapaus_url($slug, $lang)) ?>">
<meta property="og:locale" content="<?= h($locale[$lang]) ?>">
<?= jakokuva_tagit(jakokuva_url('case_' . $slug, $lang), $C['title']) ?>
<?= head_fonts('playfair-display-latin-wght-normal.woff2', '') ?><link rel="stylesheet" href="/<?= h(asset('portfolio.css')) ?>">
<link rel="stylesheet" href="/<?= h(asset('tapaus.css')) ?>">
<script type="application/ld+json"><?= json_encode($ld, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?></script>
</head>
<body class="pf-body tp-body" style="--tp-accent: <?= h($C['accent']) ?>">
<?= ohituslinkki($lang) ?>

<header class="pf-hero tp-hero">
  <div class="pf-top">
    <a class="pf-brand" href="<?= h(SITE_URL . $q) ?>">manalasdungeon.lv</a>
    <nav class="pf-lang" aria-label="<?= h(['lv' => 'Valoda', 'en' => 'Language', 'fi' => 'Kieli'][$lang]) ?>">
      <?php foreach (SITE_LANGS as $lg): ?>
      <a href="<?= h(tapaus_url($slug, $lg)) ?>" hreflang="<?= $lg ?>" class="<?= $lg === $lang ? 'active' : '' ?>"<?= $lg === $lang ? ' aria-current="page"' : '' ?>><span class="pf-lang__flag"><?= $flag[$lg] ?></span> <?= strtoupper($lg) ?></a>
      <?php endforeach; ?>
    </nav>
  </div>
  <div class="pf-hero__inner tp-hero__inner">
    <p class="pf-eyebrow"><a class="tp-crumb" href="<?= h($pfUrl) ?>">Portfolio</a> · <?= h($U['case']) ?></p>
    <h1 class="tp-title" style="view-transition-name: case-<?= h($slug) ?>"><?= h($C['title']) ?></h1>
    <p class="pf-lead tp-summary"><?= h($C['summary']) ?></p>
    <dl class="tp-meta">
      <div><dt><?= h($U['role']) ?></dt><dd><?= h($U['role_v']) ?></dd></div>
      <div><dt><?= h($U['year']) ?></dt><dd><?= h($C['year']) ?></dd></div>
      <div class="tp-meta__wide"><dt><?= h($U['stack']) ?></dt><dd><ul class="pf-tags"><?php foreach ($C['tags'] as $t): ?><li><?= h($t) ?></li><?php endforeach; ?></ul></dd></div>
    </dl>
    <div class="pf-cta">
      <?php if ($liveUrl): ?><a class="pf-btn pf-btn--gold" href="<?= h($liveUrl) ?>"><?= h($U['live']) ?> &rarr;</a><?php endif; ?>
      <a class="pf-btn pf-btn--ghost" href="<?= h($repo . $C['code'][0][1]) ?>" target="_blank" rel="noopener"><?= h($U['github']) ?></a>
    </div>
  </div>
</header>

<main id="sisalto" tabindex="-1" class="pf-main tp-main">

  <div class="tp-two">
    <section class="pf-section tp-sec">
      <h2 class="pf-h2"><?= h($U['problem']) ?></h2>
      <?php foreach ($C['problem'] as $p): ?><p><?= h($p) ?></p><?php endforeach; ?>
    </section>
    <section class="pf-section tp-sec">
      <h2 class="pf-h2"><?= h($U['solution']) ?></h2>
      <?php foreach ($C['solution'] as $p): ?><p><?= h($p) ?></p><?php endforeach; ?>
    </section>
  </div>

  <section class="pf-section">
    <h2 class="pf-h2"><?= h($U['flow']) ?></h2>
    <ol class="tp-flow">
      <?php foreach ($C['flow'] as $i => [$label, $sub]): ?>
      <li class="tp-flow__step" style="--i: <?= (int) $i ?>">
        <span class="tp-flow__n" aria-hidden="true"><?= $i + 1 ?></span>
        <span class="tp-flow__label"><?= h($label) ?></span>
        <span class="tp-flow__sub"><?= h($sub) ?></span>
      </li>
      <?php endforeach; ?>
    </ol>
  </section>

  <section class="pf-section">
    <h2 class="pf-h2"><?= h($U['decisions']) ?></h2>
    <div class="tp-decisions">
      <?php foreach ($C['decisions'] as [$dt, $dd]): ?>
      <article class="pf-card tp-dec">
        <h3 class="pf-card__title"><?= h($dt) ?></h3>
        <p class="pf-card__text"><?= h($dd) ?></p>
      </article>
      <?php endforeach; ?>
    </div>
  </section>

  <section class="pf-section">
    <h2 class="pf-h2"><?= h($U['results']) ?></h2>
    <div class="pf-stats tp-results">
      <?php foreach ($C['results'] as [$num, $label]): ?>
      <div class="pf-stat"><span class="pf-stat__num"><?= h($num) ?></span><span class="pf-stat__label"><?= h($label) ?></span></div>
      <?php endforeach; ?>
    </div>
  </section>

  <div class="tp-two">
    <section class="pf-section tp-sec">
      <h2 class="pf-h2"><?= h($U['learned']) ?></h2>
      <ul class="tp-learned">
        <?php foreach ($C['learned'] as $l): ?><li><?= h($l) ?></li><?php endforeach; ?>
      </ul>
    </section>
    <section class="pf-section tp-sec">
      <h2 class="pf-h2"><?= h($U['code']) ?></h2>
      <ul class="tp-code">
        <?php foreach ($C['code'] as [$label, $path]): ?>
        <li><a href="<?= h($repo . $path) ?>" target="_blank" rel="noopener"><code><?= h($label) ?></code></a></li>
        <?php endforeach; ?>
      </ul>
    </section>
  </div>

  <section class="pf-section tp-more">
    <h2 class="pf-h2"><?= h($U['more']) ?></h2>
    <div class="tp-cards">
      <?php foreach ($muut as $m): $o = tapaus($m, $lang); if (!$o) { continue; } ?>
      <a class="pf-card tp-card" href="<?= h(tapaus_url($m, $lang)) ?>" style="--tp-accent: <?= h($o['accent']) ?>">
        <span class="tp-card__kicker"><?= h($U['case']) ?></span>
        <span class="pf-card__title"><?= h($o['title']) ?></span>
        <span class="pf-card__text"><?= h($o['summary']) ?></span>
        <span class="tp-card__go"><?= h($U['read']) ?> &rarr;</span>
      </a>
      <?php endforeach; ?>
    </div>
    <p class="tp-back"><a href="<?= h($pfUrl) ?>">&larr; <?= h($U['back']) ?></a></p>
  </section>

</main>

<footer class="pf-footer"><?= tunnus_svg() ?>
  <p><a href="https://www.linkedin.com/in/manalainen" target="_blank" rel="noopener">LinkedIn</a> ·
     <a href="https://github.com/ManalasDungeon" target="_blank" rel="noopener">GitHub</a> ·
     <a href="<?= h(page_url('cv', $lang)) ?>">CV</a></p>
  <p class="pf-footer__copy">&copy; 2026 <a href="<?= h(SITE_URL . $q) ?>">Marko Nakari</a></p>
</footer>

</body>
</html>
