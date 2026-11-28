<?php
require_once __DIR__ . '/includes/bootstrap.php';   // yhteiset apufunktiot, kieli, <head>-palat
/* Ziņas / Uutiset — julkinen blogisivu. Taustana info_bg.jpg,
   uutiskortit liukuvat esiin oikealta, järjestys lisäyspäivän mukaan. */
require_once __DIR__ . '/includes/zinas.php';    // osoitteet, tekstin renderöinti, kuukausien nimet
require __DIR__ . '/db_config.php';

$supported = ['lv','en','fi'];
$default   = 'lv';
$lang = $_GET['lang'] ?? $default;
if (!in_array($lang, $supported, true)) { $lang = $default; }
$base = 'https://manalasdungeon.lv/';

$TT = [
  'lv' => ['title'=>'Manas ziņas','lead'=>'Jaunumi un pieraksti','back'=>'Sākums','empty'=>'Pagaidām nav ziņu.','loc'=>'lv_LV','fmt'=>'d.m.Y','celojums'=>'Ceļojums pa Latviju',
           'arch'=>'Arhīvs','all'=>'Visas ziņas','month_empty'=>'Šajā mēnesī ziņu nav.'],
  'en' => ['title'=>'My news','lead'=>'Updates and notes','back'=>'Home','empty'=>'No news yet.','loc'=>'en_US','fmt'=>'M j, Y','celojums'=>'Journey through Latvia',
           'arch'=>'Archive','all'=>'All news','month_empty'=>'No news in this month.'],
  'fi' => ['title'=>'Omat uutiset','lead'=>'Päivitykset ja merkinnät','back'=>'Etusivu','empty'=>'Ei vielä uutisia.','loc'=>'fi_FI','fmt'=>'d.m.Y','celojums'=>'Matka Latviassa',
           'arch'=>'Arkisto','all'=>'Kaikki uutiset','month_empty'=>'Tältä kuukaudelta ei ole uutisia.'],
];
$T = $TT[$lang];

function home_url(string $lg): string { return page_url('', $lg); }
function blog_url(string $lg): string { return page_url('blogi', $lg); }
function celojums_url(string $lg): string { return page_url('celojums', $lg); }

/* Kuukausiarkisto: ?kk=2026-11 näyttää vain sen kuukauden päivitykset */
$kk = (isset($_GET['kk']) && preg_match('/^(20\d\d)-(0[1-9]|1[0-2])$/', (string)$_GET['kk'])) ? (string)$_GET['kk'] : null;

/** Blogisivun osoite valitulla kielellä, valittu kuukausi mukana. */
function blog_kk_url(string $lg, ?string $kk): string {
    $u = page_url('blogi', $lg);
    return $kk === null ? $u : $u . (str_contains($u, '?') ? '&' : '?') . 'kk=' . $kk;
}

if ($kk !== null) {
    $stmt = db()->prepare(
      "SELECT id, virsraksts, teksts, izveidots
       FROM zinas WHERE publicets = 1 AND kategorija = 'zina'
         AND izveidots >= ? AND izveidots < ? + INTERVAL 1 MONTH
       ORDER BY izveidots DESC, id DESC"
    );
    $stmt->execute([$kk . '-01', $kk . '-01']);
    $rows = $stmt->fetchAll();
} else {
    $rows = db()->query(
      "SELECT id, virsraksts, teksts, izveidots
       FROM zinas WHERE publicets = 1 AND kategorija = 'zina'
       ORDER BY izveidots DESC, id DESC LIMIT 100"
    )->fetchAll();
}

/* Arkiston kuukaudet ja päivitysten määrä kuukaudessa */
$kuukaudet = db()->query(
  "SELECT DATE_FORMAT(izveidots, '%Y-%m') AS kk, COUNT(*) AS n
   FROM zinas WHERE publicets = 1 AND kategorija = 'zina'
   GROUP BY kk ORDER BY kk DESC"
)->fetchAll();
$kkNimi = static fn(string $k): string => zina_kuukausi((int)substr($k, 5, 2), $lang) . ' ' . substr($k, 0, 4);

/* Uusimman ziņan aikaleima — tallennetaan selaimeen, jotta etusivun
   "uusi"-merkki katoaa, kun kävijä on nähnyt uutiset. */
$latestTs = (int) db()->query(
  "SELECT COALESCE(UNIX_TIMESTAMP(MAX(izveidots)), 0)
   FROM zinas WHERE publicets = 1 AND kategorija = 'zina'"
)->fetchColumn();
?>
<!DOCTYPE html>
<html lang="<?= $lang ?>">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<?= head_analytics('') ?>
<title><?= e($T['title']) ?> — Manalas Dungeon</title>
<meta name="description" content="<?= e($T['title']) ?> — Manalas Dungeon">
<meta name="author" content="Marko Nakari">
<meta name="robots" content="<?= $kk === null ? 'index, follow' : 'noindex, follow' ?>">
<meta name="theme-color" content="#8d2027">
<?= head_alternates('blog_url', $lang, '') ?><meta property="og:type" content="website">
<meta property="og:site_name" content="Manalas Dungeon">
<meta property="og:title" content="<?= e($T['title']) ?> — Manalas Dungeon">
<meta property="og:url" content="<?= e(blog_url($lang)) ?>">
<meta property="og:image" content="<?= e($base) ?>images/blogi_bg.jpg">
<meta property="og:locale" content="<?= e($T['loc']) ?>">
<link rel="alternate" type="application/rss+xml" title="Manas ziņas — RSS" href="<?= e($base) ?>rss">
<?= head_fonts('playfair-display-latin-wght-normal.woff2', '') ?><link rel="stylesheet" href="<?= e(asset('blogi.css')) ?>">
</head>
<body data-zina-ts="<?= (int)$latestTs ?>" style="--blogi-bg:url(<?= asset('images/blogi_bg.webp') ?>); --blogi-bg-m:url(<?= asset('images/blogi_bg_m.webp') ?>)">

  <a class="zinas-back" href="<?= e(home_url($lang)) ?>">&larr; <?= e($T['back']) ?></a>

  <!-- Kielivalitsin -->
  <div class="zinas-lang">
    <?php foreach ($supported as $lg): ?>
      <a href="<?= e(blog_kk_url($lg, $kk)) ?>" class="<?= $lg===$lang?'active':'' ?>"><?= strtoupper($lg) ?></a>
    <?php endforeach; ?>
  </div>

  <header class="zinas-hero">
    <h1><?= e($T['title']) ?></h1>
    <p class="zinas-lead"><?= e($kk === null ? $T['lead'] : $kkNimi($kk)) ?></p>
  </header>

  <?php if (count($kuukaudet) > 1 || $kk !== null): ?>
  <nav class="zinas-arch" aria-label="<?= e($T['arch']) ?>">
    <span class="zinas-arch__label"><?= e($T['arch']) ?></span>
    <a href="<?= e(blog_kk_url($lang, null)) ?>"<?= $kk === null ? ' aria-current="page"' : '' ?>><?= e($T['all']) ?></a>
    <?php foreach ($kuukaudet as $m): ?>
      <a href="<?= e(blog_kk_url($lang, $m['kk'])) ?>"<?= $kk === $m['kk'] ? ' aria-current="page"' : '' ?>><?= e($kkNimi($m['kk'])) ?> <span class="zinas-arch__n">(<?= (int)$m['n'] ?>)</span></a>
    <?php endforeach; ?>
  </nav>
  <?php endif; ?>

  <main class="zinas-wrap">
    <?php if (!$rows): ?>
      <p class="zinas-empty"><?= e($kk === null ? $T['empty'] : $T['month_empty']) ?></p>
    <?php else: foreach ($rows as $r): ?>
      <article class="zina reveal" id="zina-<?= (int)$r['id'] ?>">
        <time class="zina-date"><?= e(date($T['fmt'], strtotime($r['izveidots']))) ?></time>
        <h2 class="zina-title"><a href="<?= e(zina_url($r, $lang)) ?>"><?= e($r['virsraksts']) ?></a></h2>
        <div class="zina-text"><?= zina_html($r['teksts']) ?></div>
      </article>
    <?php endforeach; endif; ?>
  </main>

  <div class="zinas-bottom">
    <a class="zinas-btn" href="<?= e(home_url($lang)) ?>"><span class="zinas-btn__arrow" aria-hidden="true">&larr;</span> <?= e($T['back']) ?></a>
    <a class="zinas-btn" href="<?= e(celojums_url($lang)) ?>"><?= e($T['celojums']) ?> <span class="zinas-btn__arrow zinas-btn__arrow--next" aria-hidden="true">&rarr;</span></a>
  </div>

  <footer class="zinas-footer">
    &copy; <a href="https://manalasdungeon.lv">Marko Nakari</a> &middot; Manalas Dungeon &middot; <a href="<?= e($base) ?>rss">RSS</a>
  </footer>

  <script src="<?= e(asset('blogi.js')) ?>" defer></script>
</body>
</html>
