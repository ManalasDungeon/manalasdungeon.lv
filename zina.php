<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/zinas.php';
/* Yksittäinen Ziņas-päivitys omalla osoitteellaan: /blogi/12-novembra-pedeja-lapa
   .htaccess ohjaa osoitteen tänne (id = numero). Oma otsikko, kuvaus ja jakokuva
   (päivityksen ensimmäinen kuva), joten some-jaossa näkyy juuri tämän päivityksen kuva. */
require __DIR__ . '/db_config.php';
katko_suoja();   // tietokantakatko → kolmikielinen 503-sivu tyhjän 500:n sijaan

$lang = site_lang();
$id   = (int)($_GET['id'] ?? 0);

$stmt = db()->prepare("SELECT id, virsraksts, teksts, izveidots FROM zinas
                       WHERE id = ? AND publicets = 1 AND kategorija = 'zina'");
$stmt->execute([$id]);
$r = $id > 0 ? $stmt->fetch() : false;

if (!$r) {
    http_response_code(404);
    require __DIR__ . '/404.php';
    exit;
}

// Vanha tai väärin kirjoitettu osoite (esim. otsikko muuttunut) → kanoninen osoite
$kanoninen = zina_url($r, $lang);
$pyydetty  = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH);
if ($pyydetty !== parse_url($kanoninen, PHP_URL_PATH)) {
    header('Location: ' . $kanoninen, true, 301);
    exit;
}

$TT = [
  'lv' => ['blog'=>'Manas ziņas','back'=>'Visas ziņas','home'=>koti_teksti('lv'),'newer'=>'Jaunāka ziņa','older'=>'Vecāka ziņa','loc'=>'lv_LV','fmt'=>'d.m.Y'],
  'en' => ['blog'=>'My news','back'=>'All news','home'=>koti_teksti('en'),'newer'=>'Newer post','older'=>'Older post','loc'=>'en_US','fmt'=>'M j, Y'],
  'fi' => ['blog'=>'Omat uutiset','back'=>'Kaikki uutiset','home'=>koti_teksti('fi'),'newer'=>'Uudempi päivitys','older'=>'Vanhempi päivitys','loc'=>'fi_FI','fmt'=>'d.m.Y'],
];
$T = $TT[$lang];

// Edellinen ja seuraava päivitys (sama järjestys kuin blogisivulla)
$naapuri = static function (string $suunta) use ($r) {
    $sql = $suunta === 'uudempi'
        ? "SELECT id, virsraksts FROM zinas WHERE publicets = 1 AND kategorija = 'zina'
             AND (izveidots > ? OR (izveidots = ? AND id > ?)) ORDER BY izveidots ASC, id ASC LIMIT 1"
        : "SELECT id, virsraksts FROM zinas WHERE publicets = 1 AND kategorija = 'zina'
             AND (izveidots < ? OR (izveidots = ? AND id < ?)) ORDER BY izveidots DESC, id DESC LIMIT 1";
    $q = db()->prepare($sql);
    $q->execute([$r['izveidots'], $r['izveidots'], $r['id']]);
    return $q->fetch() ?: null;
};
$uudempi  = $naapuri('uudempi');
$vanhempi = $naapuri('vanhempi');

$blogUrl = static fn(string $lg): string => page_url('blogi', $lg);
$kuva    = zina_kuva($r['teksts']);
$ogKuva  = $kuva ? SITE_URL . 'blogi_kuvat/' . rawurlencode(blogikuva_jako($kuva))   // JPG-jakokuva, jos tehty
                 : jakokuva_zina_url($r, $lang);   // jakokortti otsikosta
$aika    = new DateTimeImmutable($r['izveidots'], new DateTimeZone('Europe/Helsinki'));
$kuvaus  = zina_ote($r['teksts'], $lang);
if (mb_strlen($kuvaus) < 50) {   // lyhyt päivitys: kuvaukseen myös blogin nimi, kirjoittaja ja päivä (hakutulos ei jää tyhjäksi)
    $kuvaus = rtrim($kuvaus . ' — ' . $T['blog'] . ', Marko Nakari, ' . $aika->format($T['fmt']), ' —,');
}

$jsonld = [
    '@context'      => 'https://schema.org',
    '@type'         => 'BlogPosting',
    'headline'      => $r['virsraksts'],
    'datePublished' => $aika->format(DATE_ATOM),
    'url'           => $kanoninen,
    'image'         => $ogKuva,
    'description'   => $kuvaus,
    'inLanguage'    => ['lv', 'fi'],
    'author'        => ['@type' => 'Person', 'name' => 'Marko Nakari', 'url' => SITE_URL . 'cv'],
    'isPartOf'      => ['@type' => 'Blog', 'name' => 'Manas ziņas', 'url' => SITE_URL . 'blogi'],
];
?>
<!DOCTYPE html>
<html lang="<?= $lang ?>">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<?= head_analytics('') ?>
<title><?= e($r['virsraksts']) ?> — <?= e($T['blog']) ?> — Manalas Dungeon</title>
<meta name="description" content="<?= e($kuvaus) ?>">
<meta name="author" content="Marko Nakari">
<meta name="robots" content="index, follow">
<?= teemavari() ?>
<?= head_alternates(static fn(string $lg): string => zina_url($r, $lg), $lang, '') ?><meta property="og:type" content="article">
<meta property="og:site_name" content="Manalas Dungeon">
<meta property="og:title" content="<?= e($r['virsraksts']) ?>">
<meta property="og:description" content="<?= e($kuvaus) ?>">
<meta property="og:url" content="<?= e($kanoninen) ?>">
<meta property="og:image" content="<?= e($ogKuva) ?>">
<meta property="og:locale" content="<?= e($T['loc']) ?>">
<meta property="article:published_time" content="<?= e($aika->format(DATE_ATOM)) ?>">
<meta name="twitter:card" content="summary_large_image">
<link rel="alternate" type="application/rss+xml" title="Manas ziņas — RSS" href="/rss">
<script type="application/ld+json"><?= json_encode($jsonld, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) ?></script>
<?= murupolku_script((string) $r['virsraksts'], $kanoninen, $lang, [[$T['blog'], $blogUrl($lang)]]) ?>
<?= head_fonts('playfair-display-latin-wght-normal.woff2', '') ?><link rel="stylesheet" href="/<?= e(asset('blogi.css')) ?>">
</head>
<body class="zina-sivu" style="--blogi-bg:url(/<?= asset('images/blogi_bg.webp') ?>); --blogi-bg-m:url(/<?= asset('images/blogi_bg_m.webp') ?>)">
<?= ohituslinkki($lang) ?>

  <?= takaisin_linkki($blogUrl($lang), $T['back'], 'tumma', 'zinas-back') ?>

  <?= kielivalitsin($lang, static fn(string $lg): string => zina_url($r, $lg), 'tumma', 'zinas-lang') ?>

  <header class="zinas-hero zinas-hero--zina">
    <p class="zinas-eyebrow"><a href="<?= e($blogUrl($lang)) ?>"><?= e($T['blog']) ?></a></p>
  </header>

  <main id="sisalto" tabindex="-1" class="zinas-wrap">
    <article class="zina">
      <time class="zina-date" datetime="<?= e($aika->format('Y-m-d')) ?>"><?= e($aika->format($T['fmt'])) ?></time>
      <h1 class="zina-title zina-title--sivu" style="view-transition-name: zina-<?= (int)$r['id'] ?>"><?= e($r['virsraksts']) ?></h1>
      <div class="zina-text"><?= zina_html($r['teksts']) ?></div>
    </article>

    <?php if ($uudempi || $vanhempi): ?>
    <nav class="zina-nav" aria-label="<?= e($T['blog']) ?>">
      <?php if ($vanhempi): ?>
        <a class="zina-nav__link zina-nav__link--older" href="<?= e(zina_url($vanhempi, $lang)) ?>" rel="prev">
          <span class="zina-nav__label">&larr; <?= e($T['older']) ?></span>
          <span class="zina-nav__title"><?= e($vanhempi['virsraksts']) ?></span>
        </a>
      <?php endif; ?>
      <?php if ($uudempi): ?>
        <a class="zina-nav__link zina-nav__link--newer" href="<?= e(zina_url($uudempi, $lang)) ?>" rel="next">
          <span class="zina-nav__label"><?= e($T['newer']) ?> &rarr;</span>
          <span class="zina-nav__title"><?= e($uudempi['virsraksts']) ?></span>
        </a>
      <?php endif; ?>
    </nav>
    <?php endif; ?>
  </main>

  <nav class="zinas-bottom" aria-label="<?= e($T['back'] . ' · ' . $T['blog']) ?>">
    <a class="zinas-btn" href="<?= e($blogUrl($lang)) ?>"><span class="zinas-btn__arrow" aria-hidden="true">&larr;</span> <?= e($T['back']) ?></a>
  </nav>

  <?= alatunniste($lang, 'tumma', 'zinas-footer', '', [['/rss', 'RSS']]) ?>

  <script src="/<?= e(asset('blogi.js')) ?>" defer></script>
</body>
</html>
