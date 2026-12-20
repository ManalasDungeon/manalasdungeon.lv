<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/karte.php';
/**
 * Vidzeme dzīvajā kartē — Vitrupen ja Vidzemen sivujen data yhdellä interaktiivisella kartalla
 * (kolmikielinen lv/en/fi, ?lang=en / ?lang=fi). Sää ja tuuli viidessä paikassa, meri ja jokien
 * mitta-asemat, aikaliukuri 24 h taaksepäin ja eteenpäin, vuorokaudenajan ja vuodenajan sävy.
 * Data ja SVG: includes/karte.php; käytös: karte.js; ulkoasu: karte.css.
 */

$supported = ['lv', 'en', 'fi'];
$default   = 'lv';
$lang = $_GET['lang'] ?? $default;
if (!in_array($lang, $supported, true)) { $lang = $default; }
$homeUrl = SITE_URL . ($lang === $default ? '' : '?lang=' . $lang);
$T = karte_tekstit($lang);

function kt_url(string $lg): string { return page_url('karte', $lg); }

$lue = static function (string $f): ?array {
    $raw = is_readable($f) ? @file_get_contents($f) : false;
    $d = $raw !== false ? json_decode($raw, true) : null;
    return is_array($d) ? $d : null;
};
$D = karte_data($lue(__DIR__ . '/vitrupe/data/laiks.json'), $lue(__DIR__ . '/vitrupe/data/vidzeme.json'), time());

$vitrupeUrl = 'https://manalasdungeon.lv/vitrupe/' . ($lang === 'lv' ? '' : $lang . '/') . '#laiks';
$galleriaUrl = 'https://manalasdungeon.lv/vitrupe/' . ($lang === 'lv' ? '' : $lang . '/') . 'kuvat.php';
$vidzemeUrl = page_url('vidzeme', $lang) . '#vz-weather-title';
$kortit = [
    'T' => array_intersect_key($T, array_flip(['nyt', 'tuuli', 'aallot', 'meri', 'vesi', 'taso', 'muutos', 'ei_dataa', 'lisaa',
                                               'kiinni', 'codes', 'dirs', 'days', 'vaiheet', 'meri_huom', 'play', 'pause',
                                               'cat_see', 'cat_nature', 'virallinen', 'galleria', 'kuvat_otsikko', 'lahella', 'kk'])),
    'linkit' => ['vitrupe' => $vitrupeUrl, 'meri' => $vitrupeUrl, 'muut' => $vidzemeUrl, 'galleria' => $galleriaUrl],
    'kuvat' => karte_kuvat($lang),
    'lang' => $lang,
];
$nytVaihe = $D['vaiheet'][24];
?>
<!DOCTYPE html>
<html lang="<?= $lang ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <?= head_analytics('    ') ?>
    <title><?= h($T['title']) ?></title>
    <meta name="description" content="<?= h($T['lead']) ?>">
    <meta name="author" content="Marko Nakari">
    <meta name="robots" content="index, follow">
    <meta name="theme-color" content="#9E1B32">
    <?= head_alternates('kt_url', $lang, '    ') ?>    <meta property="og:type" content="website">
    <meta property="og:site_name" content="Manalas Dungeon">
    <meta property="og:title" content="<?= h($T['title']) ?>">
    <meta property="og:description" content="<?= h($T['lead']) ?>">
    <meta property="og:url" content="<?= h(kt_url($lang)) ?>">
    <meta property="og:locale" content="<?= h($T['loc']) ?>">
    <?= jakokuva_tagit(jakokuva_url('karte', $lang), $T['title']) ?>
    <link rel="stylesheet" href="<?= h(asset('manala.css')) ?>">
    <?= head_fonts(['playfair-display-latin-wght-normal.woff2', 'nunito-sans-latin-wght-normal.woff2', 'nunito-sans-latin-ext-wght-normal.woff2'], '    ') ?>    <link rel="stylesheet" href="<?= h(asset('vidzeme.css')) ?>">
    <link rel="stylesheet" href="<?= h(asset('karte.css')) ?>">
</head>
<body class="vz-body">
<?= ohituslinkki($lang) ?>

    <a class="vz-back" href="<?= h($homeUrl) ?>">&larr; <?= h($T['back']) ?></a>
    <div class="vz-lang">
        <?php foreach ($supported as $lg): ?>
        <a href="<?= h(kt_url($lg)) ?>" hreflang="<?= $lg ?>" class="<?= $lg === $lang ? 'active' : '' ?>"><?= strtoupper($lg) ?></a>
        <?php endforeach; ?>
    </div>

    <header class="kt-hero">
        <p class="kt-hero__eyebrow"><?= h($T['eyebrow']) ?></p>
        <h1 class="kt-hero__title"><?= h($T['h1']) ?></h1>
        <p class="kt-hero__lead"><?= h($T['lead']) ?></p>
    </header>

    <main id="sisalto" tabindex="-1" class="kt-main">
        <section class="kt kt--<?= h($D['kausi']) ?> kt--<?= h($nytVaihe) ?>" id="kartta"
                 data-kt="<?= h((string) json_encode(['d' => $D] + $kortit, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) ?>">
            <div class="kt-tasot" role="group" aria-label="<?= h($T['layers']) ?>">
                <button type="button" class="kt-taso" data-taso="saa" aria-pressed="true"><span class="kt-taso__merkki kt-taso__merkki--saa" aria-hidden="true"></span><?= h($T['l_saa']) ?></button>
                <button type="button" class="kt-taso" data-taso="udens" aria-pressed="true"><span class="kt-taso__merkki kt-taso__merkki--udens" aria-hidden="true"></span><?= h($T['l_udens']) ?></button>
                <button type="button" class="kt-taso" data-taso="vietas" aria-pressed="true"><span class="kt-taso__merkki kt-taso__merkki--vietas" aria-hidden="true"></span><?= h($T['l_vietas']) ?></button>
                <button type="button" class="kt-taso" data-taso="foto" aria-pressed="true"><span class="kt-taso__merkki kt-taso__merkki--foto" aria-hidden="true"></span><?= h($T['l_foto']) ?></button>
            </div>

            <div class="kt-lava">
                <?= karte_svg($D, $T) ?>
                <?php if ($D['revontulet'] > 0): /* revontulet kartan yötaivaalla (vain nyt-tunnilla) */ ?>
                <div class="kt-revontulet kt-revontulet--<?= (int) $D['revontulet'] ?>" aria-hidden="true"><i></i><i></i><i></i></div>
                <?php endif; ?>
                <div class="kt-kortti" id="kt-kortti" role="region" aria-live="polite" aria-labelledby="kt-kortti-otsikko" hidden></div>
            </div>

            <div class="kt-aika">
                <button type="button" class="kt-aika__toista" aria-pressed="false" aria-label="<?= h($T['play']) ?>" title="<?= h($T['play']) ?>">
                    <svg viewBox="0 0 24 24" aria-hidden="true"><path class="kt-ikoni-toista" d="M8 5v14l11-7z"/><path class="kt-ikoni-tauko" d="M7 5h4v14H7zM13 5h4v14h-4z"/></svg>
                </button>
                <label class="kt-aika__label" for="kt-liukuri"><?= h($T['aika']) ?></label>
                <input class="kt-aika__liukuri" id="kt-liukuri" type="range" min="-24" max="24" step="1" value="0"
                       aria-valuetext="<?= h($T['nyt']) ?>" disabled>
                <output class="kt-aika__arvo" for="kt-liukuri" aria-live="polite"><?= h($T['nyt']) ?> · <?= h($T['vaiheet'][$nytVaihe]) ?></output>
            </div>
            <p class="kt-lahteet"><?= h($T['lahteet']) ?></p>
        </section>

        <!-- Sama tieto taulukkona: toimii ilman JavaScriptiä ja ruudunlukijalla -->
        <section class="kt-taulukot" aria-labelledby="kt-taulukko-otsikko">
            <h2 class="vz-novads__title" id="kt-taulukko-otsikko"><?= h($T['taulukko']) ?></h2>
            <div class="kt-taulukko-kehys" tabindex="0">
            <table class="kt-taulukko">
                <thead><tr><th scope="col"><?= h($T['paikka']) ?></th><th scope="col"><?= h($T['saa']) ?></th><th scope="col"><?= h($T['lampo']) ?></th><th scope="col"><?= h($T['tuuli']) ?></th></tr></thead>
                <tbody>
                <?php foreach ($D['pisteet'] as $p):
                    [$ryhma, $ikoni] = wx_code($p['code'][24] ?? 0); ?>
                    <tr>
                        <th scope="row"><?= h($p['nimi']) ?></th>
                        <td><?php if ($p['code'][24] !== null): ?><span aria-hidden="true"><?= $ikoni ?></span> <?= h($T['codes'][$ryhma]) ?><?php else: ?>–<?php endif; ?></td>
                        <td><?= h(karte_aste($p['temp'][24])) ?>C</td>
                        <td><?= $p['wind'][24] !== null ? h(wx_dir($p['dir'][24], $T['dirs']) . ' ' . (int) round((float) $p['wind'][24]) . ' m/s') : '–' ?></td>
                    </tr>
                <?php endforeach; ?>
                <?php if (is_array($D['meri'])): $m = $D['meri']; ?>
                    <tr>
                        <th scope="row"><?= h($T['meri_nimi']) ?> (Vitrupe)</th>
                        <td><?= $m['aallot'][24] !== null ? h($T['aallot'] . ' ' . str_replace('.', ',', (string) $m['aallot'][24]) . ' m') : '–' ?></td>
                        <td><?= $m['vesi'] !== null ? h($T['vesi'] . ' ' . str_replace('.', ',', (string) $m['vesi']) . ' °C') : '–' ?></td>
                        <td><?= $m['taso'][24] !== null ? h($T['meri'] . ' ' . ($m['taso'][24] > 0 ? '+' : '') . $m['taso'][24] . ' cm') : '–' ?></td>
                    </tr>
                <?php endif; ?>
                </tbody>
            </table>
            </div>
            <?php if ($D['joet']): ?>
            <h3 class="kt-taulukot__h3"><?= h($T['joet']) ?></h3>
            <div class="kt-taulukko-kehys" tabindex="0">
            <table class="kt-taulukko">
                <thead><tr><th scope="col"><?= h($T['paikka']) ?></th><th scope="col"><?= h($T['taso']) ?></th><th scope="col"><?= h($T['muutos']) ?></th><th scope="col"><?= h($T['vesi']) ?></th></tr></thead>
                <tbody>
                <?php foreach ($D['joet'] as $j): ?>
                    <tr>
                        <th scope="row"><?= h($j['joki'] . ' · ' . $j['asema']) ?></th>
                        <td><?= (int) round($j['taso']) ?> cm</td>
                        <td><?= $j['muutos'] !== null ? h(($j['muutos'] > 0 ? '+' : ($j['muutos'] < 0 ? '−' : '')) . abs($j['muutos']) . ' cm') : '–' ?></td>
                        <td><?= $j['vesi'] !== null ? h(str_replace('.', ',', (string) $j['vesi']) . ' °C') : '–' ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            </div>
            <?php endif; ?>
            <?php if (is_string($D['paivitetty']) && ($pv = strtotime($D['paivitetty'])) !== false): ?>
            <p class="kt-paivitetty"><?= h($T['paivitetty']) ?>: <?= h((new DateTimeImmutable('@' . $pv))->setTimezone(new DateTimeZone('Europe/Riga'))->format('d.m.Y H:i')) ?></p>
            <?php endif; ?>
        </section>
    </main>

    <footer class="vz-footer"><?= tunnus_svg() ?>
        <a class="vz-footer-link" href="<?= h($vidzemeUrl) ?>">Vidzeme <span class="vz-arrow" aria-hidden="true">&rarr;</span></a>
        <a class="vz-footer-link" href="<?= h(str_replace('#laiks', '', $vitrupeUrl)) ?>">Vitrupe <span class="vz-arrow" aria-hidden="true">&rarr;</span></a>
        <p class="vz-footer__copy">&copy; <a href="https://manalasdungeon.lv">Marko Nakari</a></p>
    </footer>

<script src="<?= h(asset('karte.js')) ?>" defer></script>
</body>
</html>
