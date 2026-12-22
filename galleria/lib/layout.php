<?php
declare(strict_types=1);

function page_head(string $title, bool $pswp = false): void
{
    $site = site_title();
    ?><!DOCTYPE html>
<html lang="<?= h(lang()) ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<title><?= h($title === $site ? $site : $title . ' · ' . $site) ?></title>
<?php if (gallery_protected()): ?><meta name="robots" content="noindex, nofollow"><?php endif; ?>
<meta name="theme-color" content="#8d2027">
<link rel="preload" href="assets/fonts/playfair-display-latin-wght-normal.woff2" as="font" type="font/woff2" crossorigin>
<link rel="preload" href="assets/fonts/nunito-sans-latin-wght-normal.woff2" as="font" type="font/woff2" crossorigin>
<link rel="stylesheet" href="assets/fonts.css?v=1">
<?php if ($pswp): ?><link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/photoswipe@5.4.4/dist/photoswipe.css"><?php endif; ?>
<link rel="stylesheet" href="assets/gallery.css?v=4">
<script src="assets/early.js"></script>
</head>
<body>
<header class="top">
  <a class="brand" href="./"><?= h($site) ?></a>
  <nav class="langs" aria-label="Language">
    <?php foreach (LANGS as $code => $label): ?>
      <a href="<?= h(qs(['lang' => $code])) ?>"<?= $code === lang() ? ' aria-current="true"' : '' ?> title="<?= h($label) ?>"><?= h($code) ?></a>
    <?php endforeach; ?>
    <?php if (gallery_protected() && !empty($_SESSION['gallery_ok'])): ?>
      <a class="out" href="portti.php?ulos=1"><?= h(t('signout')) ?></a>
    <?php endif; ?>
  </nav>
</header>
<?php
}

function page_foot(): void
{
    ?>
<footer class="foot">
  <span>© <?= date('Y') ?> <?= h(site_title()) ?></span>
</footer>
<script type="module" src="assets/gallery.js?v=1"></script>
</body>
</html>
<?php
}
