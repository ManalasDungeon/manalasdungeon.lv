<?php require __DIR__ . '/lang.php';
$canonical_path = ''; $active = 'home';
$page_title = 'Vitrupes Pludmale — ' . t('index.kicker');
$page_desc  = t('index.lead');
$og_image   = $BASE . 'images/ranta1.jpg';
?>
<!DOCTYPE html>
<html lang="<?= $lang ?>">
  <head>
    <?php require __DIR__ . '/partials/head.php'; ?>

    <script type="text/javascript" src="<?= e(asset('js/date_time.js')) ?>"></script>
    <link href="<?= e(asset('css/bootstrap-vitrupe.min.css')) ?>" rel="stylesheet">
    <link rel="stylesheet" href="<?= e(asset('css/latviatyyli.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset('css/index.css')) ?>">
    <?php require __DIR__ . '/partials/jsonld.php'; ?>
  </head>

  <body>

    <?php require __DIR__ . '/partials/nav.php'; ?>

    <main id="sisalto">

    <!-- HERO -->
    <header class="lv-hero-full" id="top">
      <div class="lv-hero-full__bg" id="heroBg" data-hero="vitrupe02,vitrupe03,vitrupe04,vitrupe05,vitrupe06,vitrupe07,vitrupe08,vitrupe09" style="background-image:url('images/vitrupe02.webp')"></div>
      <div class="lv-hero-full__content reveal">
        <p class="lv-eyebrow lv-eyebrow--light"><?= t('index.kicker') ?></p>
        <h1 class="lv-hero-full__title">Vitrupes<br>Pludmale</h1>
        <p class="lv-hero-full__lead"><?= t('index.lead') ?></p>
        <div class="lv-hero-full__actions">
          <a href="<?= e(lurl('kuvat.php')) ?>" class="lv-btn"><?= t('index.cta_gallery') ?></a>
          <a href="#karte" class="lv-btn lv-btn--ghost"><?= t('index.cta_map') ?></a>
        </div>
      </div>
    </header>

    <!-- PIKALINKIT: pyöreä tunnus (Auseklis) ja ikonilinkit otsikkokuvan alla -->
    <nav class="lv-emblembar" aria-label="<?= e(t('index.qk_aria')) ?>">
      <div class="lv-emblembar__inner">
        <a class="lv-ikoni" href="<?= e(lurl('kuvat.php')) ?>">
          <svg viewBox="0 0 48 48" aria-hidden="true"><rect x="7" y="13" width="34" height="25" rx="4"/><path d="M17 13l3-5h8l3 5"/><circle cx="24" cy="25.5" r="7"/></svg>
          <span><?= t('nav.gallery') ?></span></a>
        <a class="lv-ikoni" href="https://manalasdungeon.lv/celojums<?= $lang === 'lv' ? '' : '?lang=' . $lang ?>">
          <svg viewBox="0 0 48 48" aria-hidden="true"><circle cx="24" cy="24" r="16"/><path d="M24 4v6M24 38v6M4 24h6M38 24h6"/><path d="M30 18l-3.5 8.5L18 30l3.5-8.5z"/></svg>
          <span><?= t('index.qk_trip') ?></span></a>

        <a class="lv-zimogs" href="<?= e(md_url($lang)) ?>" title="<?= e(t('index.qk_md')) ?>">
          <span class="lv-sr"><?= e(t('index.qk_md')) ?></span>
          <svg viewBox="0 0 200 200" aria-hidden="true" focusable="false">
            <defs><path id="zimogs-aplis" d="M100,100 m-72,0 a72,72 0 1,1 144,0 a72,72 0 1,1 -144,0"/></defs>
            <circle cx="100" cy="100" r="94" class="z-pohja"/>
            <circle cx="100" cy="100" r="86" class="z-reuna"/>
            <circle cx="100" cy="100" r="56" class="z-reuna z-reuna--sisa"/>
            <text class="z-teksti"><textPath href="#zimogs-aplis" textLength="449"><?= e(t('index.qk_ring')) ?></textPath></text>
            <g class="z-auseklis" transform="translate(100 100)">
              <path d="M-26,-11 L-11,-11 L-11,-26 L0,-15 L11,-26 L11,-11 L26,-11 L15,0 L26,11 L11,11 L11,26 L0,15 L-11,26 L-11,11 L-26,11 L-15,0 Z"/>
              <path class="z-ohut" d="M-11,-11 L11,11 M11,-11 L-11,11 M0,-15 L0,15 M-15,0 L15,0"/>
            </g>
          </svg>
        </a>

        <a class="lv-ikoni" href="#karte">
          <svg viewBox="0 0 48 48" aria-hidden="true"><path d="M24 43s13-13.5 13-24a13 13 0 1 0-26 0c0 10.5 13 24 13 24z"/><circle cx="24" cy="19" r="5"/></svg>
          <span><?= t('index.cta_map') ?></span></a>
        <a class="lv-ikoni" href="https://manalasdungeon.lv/viesu_gramata?no=vitrupe<?= $lang !== 'lv' ? '&amp;lang=' . $lang : '' ?>">
          <svg viewBox="0 0 48 48" aria-hidden="true"><path d="M24 12c-5-4-12-4-17-2v28c5-2 12-2 17 2 5-4 12-4 17-2V10c-5-2-12-2-17 2z"/><path d="M24 12v28"/></svg>
          <span><?= t('index.qk_guestbook') ?></span></a>
      </div>
    </nav>

    <!-- INTRO -->
    <section class="lv-section" id="stasts">
      <div class="lv-wrap lv-intro">
        <div class="lv-intro__text reveal">
          <p class="lv-eyebrow"><?= t('index.intro_kicker') ?></p>
          <h2><?= t('index.intro_title') ?></h2>
          <p><?= t('index.intro_body') ?></p>
          <a href="https://www.latvia.travel/en/vidzeme-shoreline" class="lv-textlink"><?= t('index.intro_link') ?> &rarr;</a>
        </div>
        <figure class="lv-intro__media reveal">
          <img src="images/t/ranta6.webp" srcset="images/t/ranta6.webp 800w, images/ranta6.webp 1800w" sizes="(max-width: 900px) 100vw, 50vw" alt="<?= e(t('gallery.cap.ranta6')) ?>" loading="lazy" decoding="async">
        </figure>
      </div>
    </section>

    <!-- HIGHLIGHTS -->
    <section class="lv-section lv-section--tint">
      <div class="lv-wrap">
        <div class="lv-section__head reveal">
          <p class="lv-eyebrow"><?= t('index.hi_kicker') ?></p>
          <h2><?= t('index.hi_title') ?></h2>
        </div>
        <div class="lv-features">
          <a class="lv-feature reveal" href="https://www.latvia.travel/en/vidzeme-shoreline">
            <div class="lv-feature__img" style="background-image:url('images/t/ranta5.webp')"></div>
            <div class="lv-feature__body"><h3><?= t('index.hi1_title') ?></h3><p><?= t('index.hi1_body') ?></p><span class="lv-feature__more">Latvia.travel &rarr;</span></div>
          </a>
          <a class="lv-feature reveal" href="https://www.latvia.travel/lv/9-skaistas-pludmales-latvija">
            <div class="lv-feature__img" style="background-image:url('images/t/ranta7.webp')"></div>
            <div class="lv-feature__body"><h3><?= t('index.hi2_title') ?></h3><p><?= t('index.hi2_body') ?></p><span class="lv-feature__more">Latvia.travel &rarr;</span></div>
          </a>
          <a class="lv-feature reveal" href="https://www.visitlimbazi.lv/lv/salacgriva">
            <div class="lv-feature__img" style="background-image:url('images/rantaback.webp')"></div>
            <div class="lv-feature__body"><h3><?= t('index.hi3_title') ?></h3><p><?= t('index.hi3_body') ?></p><span class="lv-feature__more">Visitlimbazi.lv &rarr;</span></div>
          </a>
        </div>
      </div>
    </section>

    <!-- QUOTE -->
    <!-- LAIKAPSTĀKĻI: Open-Meteo + LVĢMC (data/laiks.json, päivittyy kerran tunnissa) -->
    <?php include __DIR__ . '/partials/laiks.php'; ?>

    <section class="lv-quote" style="background-image:url('images/ranta4.webp')">
      <blockquote class="lv-quote__inner reveal">
        <p>&bdquo;<?= t('index.quote') ?>&rdquo;</p>
        <cite><?= t('index.quote_cite') ?></cite>
      </blockquote>
    </section>

    <!-- GALLERY PREVIEW -->
    <section class="lv-section" id="galerija">
      <div class="lv-wrap">
        <div class="lv-section__head reveal">
          <p class="lv-eyebrow"><?= t('index.gp_kicker') ?></p>
          <h2><?= t('index.gp_title') ?></h2>
        </div>
      </div>
      <!-- Kuvamosaiikki reunasta reunaan; kuvateksti näkyy hiiren tai näppäimistön kohdistuksella (puhelimessa aina) -->
      <div class="lv-mosaiikki reveal">
        <a class="lv-mosaiikki__kuva" href="<?= e(lurl('kuvat.php')) ?>"><img src="images/t/ranta1.webp" alt="<?= e(t('gallery.cap.ranta1')) ?>" loading="lazy" decoding="async"><span aria-hidden="true"><?= e(t('gallery.cap.ranta1')) ?></span></a>
        <a class="lv-mosaiikki__kuva" href="<?= e(lurl('kuvat.php')) ?>"><img src="images/t/ranta2.webp" alt="<?= e(t('gallery.cap.ranta2')) ?>" loading="lazy" decoding="async"><span aria-hidden="true"><?= e(t('gallery.cap.ranta2')) ?></span></a>
        <a class="lv-mosaiikki__kuva" href="<?= e(lurl('kuvat.php')) ?>"><img src="images/t/ranta3.webp" alt="<?= e(t('gallery.cap.ranta3')) ?>" loading="lazy" decoding="async"><span aria-hidden="true"><?= e(t('gallery.cap.ranta3')) ?></span></a>
        <a class="lv-mosaiikki__kuva" href="<?= e(lurl('kuvat.php')) ?>"><img src="images/t/ranta8.webp" alt="<?= e(t('gallery.cap.ranta8')) ?>" loading="lazy" decoding="async"><span aria-hidden="true"><?= e(t('gallery.cap.ranta8')) ?></span></a>
        <a class="lv-mosaiikki__kuva" href="<?= e(lurl('kuvat.php')) ?>"><img src="images/t/ranta5.webp" alt="<?= e(t('gallery.cap.ranta5')) ?>" loading="lazy" decoding="async"><span aria-hidden="true"><?= e(t('gallery.cap.ranta5')) ?></span></a>
        <a class="lv-mosaiikki__kuva" href="<?= e(lurl('kuvat.php')) ?>"><img src="images/t/ranta6.webp" alt="<?= e(t('gallery.cap.ranta6')) ?>" loading="lazy" decoding="async"><span aria-hidden="true"><?= e(t('gallery.cap.ranta6')) ?></span></a>
        <a class="lv-mosaiikki__kuva" href="<?= e(lurl('kuvat.php')) ?>"><img src="images/t/ranta7.webp" alt="<?= e(t('gallery.cap.ranta7')) ?>" loading="lazy" decoding="async"><span aria-hidden="true"><?= e(t('gallery.cap.ranta7')) ?></span></a>
        <a class="lv-mosaiikki__kuva" href="<?= e(lurl('kuvat.php')) ?>"><img src="images/t/vitrupe01.webp" alt="<?= e(t('gallery.cap.vitrupe01')) ?>" loading="lazy" decoding="async"><span aria-hidden="true"><?= e(t('gallery.cap.vitrupe01')) ?></span></a>
        <a class="lv-mosaiikki__kuva" href="<?= e(lurl('kuvat.php')) ?>"><img src="images/t/ranta9.webp" alt="<?= e(t('gallery.cap.ranta9')) ?>" loading="lazy" decoding="async"><span aria-hidden="true"><?= e(t('gallery.cap.ranta9')) ?></span></a>
        <a class="lv-mosaiikki__kuva" href="<?= e(lurl('kuvat.php')) ?>"><img src="images/t/ranta10.webp" alt="<?= e(t('gallery.cap.ranta10')) ?>" loading="lazy" decoding="async"><span aria-hidden="true"><?= e(t('gallery.cap.ranta10')) ?></span></a>
      </div>
      <div class="lv-wrap">
        <div class="lv-center reveal"><a href="<?= e(lurl('kuvat.php')) ?>" class="lv-btn"><?= t('index.gp_btn') ?></a></div>
      </div>
    </section>

    <!-- CULTURE -->
    <section class="lv-culture" style="background-image:url('images/profile_bg.webp')">
      <div class="lv-culture__inner reveal">
        <p class="lv-eyebrow lv-eyebrow--light"><?= t('index.cul_kicker') ?></p>
        <h2><?= t('index.cul_title') ?></h2>
        <p><?= t('index.cul_body') ?></p>
      </div>
    </section>

    <!-- MAP -->
    <section class="lv-section lv-section--tint" id="karte">
      <div class="lv-wrap lv-map">
        <div class="lv-map__text reveal">
          <p class="lv-eyebrow"><?= t('index.map_kicker') ?></p>
          <h2><?= t('index.map_title') ?></h2>
          <p><?= t('index.map_body') ?></p>
          <a href="https://www.google.com/maps/place/57.6250705,24.3839467" class="lv-textlink" target="_blank" rel="noopener"><?= t('index.map_link') ?> &rarr;</a>
        </div>
        <div class="lv-map__embed reveal">
          <iframe title="<?= e(t('index.map_title')) ?> — Google Maps" src="https://www.google.com/maps/embed?pb=!1m18!1m12!1m3!1d5081.19025831626!2d24.38394674412599!3d57.62507045798023!2m3!1f0!2f0!3f0!3m2!1i1024!2i768!4f13.1!3m3!1m2!1s0x46ec1873e0b22519%3A0xe9406ae2d3ceedf5!2sParking!5e0!3m2!1sfi!2sfi!4v1728459108262!5m2!1sfi!2sfi" allowfullscreen="" loading="lazy" referrerpolicy="no-referrer-when-downgrade"></iframe>
        </div>
      </div>
    </section>

    <!-- RECOMMENDATION + GUESTBOOK -->
    <section class="lv-section">
      <div class="lv-wrap">
        <div class="lv-section__head reveal">
          <p class="lv-eyebrow"><?= t('index.rec_kicker') ?></p>
          <h2><?= t('index.rec_title') ?></h2>
        </div>
        <div class="lv-links reveal">
          <a class="lv-gb-image lv-gb-image--contain" href="https://tedijs.lv/" aria-label="Tedijs"><img src="images/tedijs.webp" alt="Tedijs" loading="lazy" width="344" height="188"></a>
          <a class="lv-gb-image" href="https://manalasdungeon.lv/viesu_gramata?no=vitrupe<?= $lang !== 'lv' ? '&amp;lang=' . $lang : '' ?>" aria-label="<?= e(t('nav.guestbook')) ?>"><img src="images/viesu_gramata.webp" alt="<?= e(t('nav.guestbook')) ?>" loading="lazy" decoding="async"></a>
        </div>
      </div>
    </section>

    </main>

    <?php require __DIR__ . '/partials/footer.php'; ?>
  </body>
</html>
