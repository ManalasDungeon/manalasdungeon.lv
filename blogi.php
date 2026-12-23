<?php
require_once __DIR__ . '/includes/bootstrap.php';   // yhteiset apufunktiot, kieli, <head>-palat
/* Ziņas / Uutiset — julkinen blogisivu. Taustana info_bg.jpg,
   uutiskortit liukuvat esiin oikealta, järjestys lisäyspäivän mukaan. */
require_once __DIR__ . '/includes/zinas.php';    // osoitteet, tekstin renderöinti, kuukausien nimet
require __DIR__ . '/db_config.php';
katko_suoja();   // tietokantakatko → kolmikielinen 503-sivu tyhjän 500:n sijaan

$supported = ['lv','en','fi'];
$default   = 'lv';
$lang = $_GET['lang'] ?? $default;
if (!in_array($lang, $supported, true)) { $lang = $default; }
$base = 'https://manalasdungeon.lv/';

$TT = [
  'lv' => ['seo'=>'Manas ziņas: Marko Nakari blogs','desc'=>'Marko Nakari jaunumi un pieraksti, mēnešu arhīvs un ceļojums pa Latviju.',
           'title'=>'Manas ziņas','lead'=>'Jaunumi un pieraksti','back'=>koti_teksti('lv'),'empty'=>'Pagaidām nav ziņu.','loc'=>'lv_LV','fmt'=>'d.m.Y','celojums'=>'Ceļojums pa Latviju',
           'arch'=>'Arhīvs','all'=>'Visas ziņas','month_empty'=>'Šajā mēnesī ziņu nav.','more'=>'Lasīt tālāk','less'=>'Sakļaut'],
  'en' => ['seo'=>'My news: Marko Nakari’s blog','desc'=>'Updates and notes from Marko Nakari, a monthly archive and a journey through Latvia.',
           'title'=>'My news','lead'=>'Updates and notes','back'=>koti_teksti('en'),'empty'=>'No news yet.','loc'=>'en_US','fmt'=>'M j, Y','celojums'=>'Journey through Latvia',
           'arch'=>'Archive','all'=>'All news','month_empty'=>'No news in this month.','more'=>'Read more','less'=>'Show less'],
  'fi' => ['seo'=>'Omat uutiset: Marko Nakarin blogi','desc'=>'Marko Nakarin päivitykset ja merkinnät, kuukausiarkisto ja Matka Latviassa -matkablogi.',
           'title'=>'Omat uutiset','lead'=>'Päivitykset ja merkinnät','back'=>koti_teksti('fi'),'empty'=>'Ei vielä uutisia.','loc'=>'fi_FI','fmt'=>'d.m.Y','celojums'=>'Matka Latviassa',
           'arch'=>'Arkisto','all'=>'Kaikki uutiset','month_empty'=>'Tältä kuukaudelta ei ole uutisia.','more'=>'Lue lisää','less'=>'Näytä vähemmän'],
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

/* Aikajanaa varten päivitykset kuukausittain (järjestys säilyy: uusin ensin) */
$ryhmat = [];
foreach ($rows as $r) { $ryhmat[substr((string)$r['izveidots'], 0, 7)][] = $r; }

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
<title><?= e($T['seo']) ?> — Manalas Dungeon</title>
<meta name="description" content="<?= e($T['desc']) ?>">
<meta name="author" content="Marko Nakari">
<meta name="robots" content="<?= $kk === null ? 'index, follow' : 'noindex, follow' ?>">
<?= teemavari() ?>
<?= head_alternates('blog_url', $lang, '') ?><meta property="og:type" content="website">
<meta property="og:site_name" content="Manalas Dungeon">
<meta property="og:title" content="<?= e($T['title']) ?> — Manalas Dungeon">
<meta property="og:description" content="<?= e($T['desc']) ?>">
<meta property="og:url" content="<?= e(blog_url($lang)) ?>">
<meta property="og:image" content="<?= e(jakokuva_ulkoinen('images/blogi_bg.jpg')) ?>">
<meta property="og:locale" content="<?= e($T['loc']) ?>">
<meta name="twitter:card" content="summary_large_image">
<?= sivu_ld('Blog', $T['seo'], $T['desc'], blog_url($lang), $lang) ?>
<link rel="alternate" type="application/rss+xml" title="Manas ziņas — RSS" href="<?= e($base) ?>rss">
<?= head_fonts('playfair-display-latin-wght-normal.woff2', '') ?><link rel="stylesheet" href="<?= e(asset('blogi.css')) ?>">
</head>
<body data-zina-ts="<?= (int)$latestTs ?>" style="--blogi-bg:url(<?= asset('images/blogi_bg.webp') ?>); --blogi-bg-m:url(<?= asset('images/blogi_bg_m.webp') ?>)">
<?= ohituslinkki($lang) ?>

  <?= takaisin_linkki(home_url($lang), $T['back'], 'tumma', 'zinas-back') ?>

  <!-- Kielivalitsin -->
  <?= kielivalitsin($lang, static fn(string $lg): string => blog_kk_url($lg, $kk), 'tumma', 'zinas-lang') ?>

  <?php if (count($kuukaudet) > 1 || $kk !== null): ?>
  <nav class="zinas-arch" id="zinas-arch" aria-label="<?= e($T['arch']) ?>">
    <span class="zinas-arch__label"><?= e($T['arch']) ?></span>
    <a href="<?= e(blog_kk_url($lang, null)) ?>"<?= $kk === null ? ' aria-current="page"' : '' ?>><?= e($T['all']) ?></a>
    <?php foreach ($kuukaudet as $m): ?>
      <a href="<?= e(blog_kk_url($lang, $m['kk'])) ?>"<?= $kk === $m['kk'] ? ' aria-current="page"' : '' ?>><?= e($kkNimi($m['kk'])) ?> <span class="zinas-arch__n">(<?= (int)$m['n'] ?>)</span></a>
    <?php endforeach; ?>
  </nav>
  <?php endif; ?>

  <header class="zinas-hero">
    <h1><?= e($T['title']) ?></h1>
    <p class="zinas-lead"><?= e($kk === null ? $T['lead'] : $kkNimi($kk)) ?></p>
  </header>


  <main id="sisalto" tabindex="-1" class="zinas-wrap" data-lisaa="<?= e($T['more']) ?>" data-vahemman="<?= e($T['less']) ?>">
    <?php if (!$rows): ?>
      <p class="zinas-empty"><?= e($kk === null ? $T['empty'] : $T['month_empty']) ?></p>
    <?php else: ?>
    <!-- Latvialaiset ornamentit aikajanan tyhjälle puolelle (kiemurat + vuodenajan merkki) -->
    <svg class="zinas-svgdefs" width="0" height="0" aria-hidden="true" focusable="false"><defs>
<symbol id="orn-kiemurat" viewBox="-100 -150 200 300">
  <g class="o-viiva">
    <path d="M0,-62 C 14,-80 52,-84 60,-108 C 66,-126 50,-140 38,-130 C 28,-122 36,-110 46,-114 M10,-74 C 30,-70 48,-60 62,-66 C 74,-71 74,-86 63,-87 C 55,-88 54,-79 60,-78"/><path d="M0,-62 C 14,-80 52,-84 60,-108 C 66,-126 50,-140 38,-130 C 28,-122 36,-110 46,-114 M10,-74 C 30,-70 48,-60 62,-66 C 74,-71 74,-86 63,-87 C 55,-88 54,-79 60,-78" transform="scale(-1,1)"/>
    <path d="M0,-62 C 14,-80 52,-84 60,-108 C 66,-126 50,-140 38,-130 C 28,-122 36,-110 46,-114 M10,-74 C 30,-70 48,-60 62,-66 C 74,-71 74,-86 63,-87 C 55,-88 54,-79 60,-78" transform="scale(1,-1)"/><path d="M0,-62 C 14,-80 52,-84 60,-108 C 66,-126 50,-140 38,-130 C 28,-122 36,-110 46,-114 M10,-74 C 30,-70 48,-60 62,-66 C 74,-71 74,-86 63,-87 C 55,-88 54,-79 60,-78" transform="scale(-1,-1)"/>
    <path class="o-lehti" d="M34,-92 C 40,-100 50,-100 52,-94 C 46,-90 40,-90 34,-92 Z M20,-120 C 22,-129 30,-133 34,-128 C 30,-123 25,-121 20,-120 Z"/><path class="o-lehti" d="M34,-92 C 40,-100 50,-100 52,-94 C 46,-90 40,-90 34,-92 Z M20,-120 C 22,-129 30,-133 34,-128 C 30,-123 25,-121 20,-120 Z" transform="scale(-1,1)"/>
    <path class="o-lehti" d="M34,-92 C 40,-100 50,-100 52,-94 C 46,-90 40,-90 34,-92 Z M20,-120 C 22,-129 30,-133 34,-128 C 30,-123 25,-121 20,-120 Z" transform="scale(1,-1)"/><path class="o-lehti" d="M34,-92 C 40,-100 50,-100 52,-94 C 46,-90 40,-90 34,-92 Z M20,-120 C 22,-129 30,-133 34,-128 C 30,-123 25,-121 20,-120 Z" transform="scale(-1,-1)"/>
    <path d="M0,-62 L44,0 L0,62 L-44,0 Z" class="o-kehys"/>
    <path d="M0,-52 L36,0 L0,52 L-36,0 Z" class="o-ohut"/>
    <path d="M0,-150 L0,-140 M0,140 L0,150 M-6,-146 L6,-146 M-6,146 L6,146" class="o-ohut"/>
  </g>
  <g class="o-pisteet"><circle cx="0" cy="-74" r="3"/><circle cx="0" cy="74" r="3"/><circle cx="-56" cy="0" r="2.5"/><circle cx="56" cy="0" r="2.5"/></g>
</symbol>
<symbol id="zime-auseklis" viewBox="-30 -30 60 60"><g class="o-zime">
  <path d="M-26,-11 L-11,-11 L-11,-26 L0,-15 L11,-26 L11,-11 L26,-11 L15,0 L26,11 L11,11 L11,26 L0,15 L-11,26 L-11,11 L-26,11 L-15,0 Z"/>
  <path class="o-ohut" d="M-11,-11 L11,11 M11,-11 L-11,11 M0,-15 L0,15 M-15,0 L15,0"/></g></symbol>
<symbol id="zime-jumis" viewBox="-30 -30 60 60"><g class="o-zime">
  <path d="M0,26 L0,-4 M0,-4 L-16,-16 L-16,-27 M0,-4 L16,-16 L16,-27"/>
  <path d="M0,8 L-16,-4 L-16,-15 M0,8 L16,-4 L16,-15"/></g></symbol>
<symbol id="zime-saule" viewBox="-30 -30 60 60"><g class="o-zime">
  <circle cx="0" cy="0" r="11"/><circle class="o-ohut" cx="0" cy="0" r="4"/>
  <path d="M0,-16 L0,-27 M0,16 L0,27 M-16,0 L-27,0 M16,0 L27,0 M11,-11 L19,-19 M-11,-11 L-19,-19 M11,11 L19,19 M-11,11 L-19,19"/></g></symbol>
    </defs></svg>
    <?php foreach ($ryhmat as $kkAvain => $ryhma):
      $n = count($ryhma); $kkNro = (int) substr($kkAvain, 5, 2);
      $zime = in_array($kkNro, [12, 1, 2], true) ? 'Auseklis' : (in_array($kkNro, [8, 9, 10, 11], true) ? 'Jumis' : 'Saule'); ?>
      <!-- Kuukausi aikajanalla: kortit vuorotellen viivan vasemmalla ja oikealla puolella, porrastettuina -->
      <section class="zinas-kk" aria-labelledby="kk-<?= e($kkAvain) ?>">
        <h2 class="zinas-kk__merkki" id="kk-<?= e($kkAvain) ?>"><span><?= e($kkNimi($kkAvain)) ?></span></h2>
        <div class="zinas-aikajana">
        <?php foreach ($ryhma as $i => $r): ?>
          <article class="zina reveal <?= $i % 2 ? 'zina--oikea' : 'zina--vasen' ?>" id="zina-<?= (int)$r['id'] ?>" style="--rivi:<?= $i + 1 ?>">
            <time class="zina-date" datetime="<?= e(date('Y-m-d', strtotime($r['izveidots']))) ?>"><?= e(date($T['fmt'], strtotime($r['izveidots']))) ?></time>
            <h3 class="zina-title" style="view-transition-name: zina-<?= (int)$r['id'] ?>"><a href="<?= e(zina_url($r, $lang)) ?>"><?= e($r['virsraksts']) ?></a></h3>
            <div class="zina-text"><?= zina_html($r['teksts']) ?></div>
          </article>
        <?php endforeach; if ($n % 2 === 1): /* pariton määrä: vapaalle puolelle ornamentti */ ?>
          <div class="zinas-ornamentti reveal<?= $n > 1 ? ' zinas-ornamentti--loppu' : '' ?>" style="--rivi:<?= $n === 1 ? 1 : $n + 1 ?>" aria-hidden="true">
            <svg viewBox="-100 -150 200 300"><use href="#orn-kiemurat" x="-100" y="-150" width="200" height="300"/><g class="o-hehku"><use href="#zime-<?= strtolower($zime) ?>" x="-30" y="-30" width="60" height="60"/></g></svg>
            <span><?= $zime ?></span>
          </div>
        <?php endif; ?>
        </div>
      </section>
    <?php endforeach; endif; ?>
  </main>

  <nav class="zinas-bottom" aria-label="<?= e($T['back'] . ' · ' . $T['celojums']) ?>">
    <a class="zinas-btn" href="<?= e(home_url($lang)) ?>"><span class="zinas-btn__arrow" aria-hidden="true">&larr;</span> <?= e($T['back']) ?></a>
    <a class="zinas-btn" href="<?= e(celojums_url($lang)) ?>"><?= e($T['celojums']) ?> <span class="zinas-btn__arrow zinas-btn__arrow--next" aria-hidden="true">&rarr;</span></a>
  </nav>

  <?= alatunniste($lang, 'tumma', 'zinas-footer', '', [[$base . 'rss', 'RSS']]) ?>

  <script src="<?= e(asset('blogi.js')) ?>" defer></script>
</body>
</html>
