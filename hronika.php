<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/tapaukset.php';
require_once __DIR__ . '/includes/hronika.php';
/**
 * Hronika — sivuston itsestään päivittyvä kronikka (kolmikielinen lv/en/fi, ?lang=en / ?lang=fi).
 * Tapahtumat ja luvut: includes/hronika.php (git-historia data/kasvu.json, CI data/laatu.json).
 * Ulkoasu vanhan kronikan tapaan (hronika.css), suodatus, esiin piirtyvä mustelinja ja laskurit (hronika.js).
 * Ilman JavaScriptiä kaikki näkyy.
 */

$supported = ['lv', 'en', 'fi'];
$lang = $_GET['lang'] ?? 'lv';
if (!in_array($lang, $supported, true)) { $lang = 'lv'; }
$T = hronika_ui($lang);
$li = ['lv' => 0, 'en' => 1, 'fi' => 2][$lang];
$homeUrl = SITE_URL . ($lang === 'lv' ? '' : '?lang=' . $lang);

function hr_url(string $lg): string { return page_url('hronika', $lg); }

$lue = static function (string $f): ?array {
    $raw = is_readable($f) ? @file_get_contents($f) : false;
    $d = $raw !== false ? json_decode($raw, true) : null;
    return is_array($d) ? $d : null;
};
$kasvu = $lue(__DIR__ . '/data/kasvu.json');
$laatu = $lue(__DIR__ . '/data/laatu.json');
$luvut = hronika_luvut($kasvu, $laatu, time());
$luvut_kaikki = hronika_tapahtumat($kasvu, $lang);
$luokat = hronika_luokat();
$maarat = array_fill_keys(array_keys($luokat), 0);
foreach ($luvut_kaikki as $kk) { foreach ($kk['tapahtumat'] as $t) { $maarat[$t['luokka']]++; } }
$yhteensa = array_sum($maarat);
$tuoreet = is_array($kasvu['recent'] ?? null) ? array_slice($kasvu['recent'], 0, 6) : [];
$nf = static fn(int|float $n, int $d = 0): string => number_format((float) $n, $d, $lang === 'en' ? '.' : ',', $lang === 'en' ? ',' : "\u{202F}");
$ikonit = ['pamati' => '⌂', 'drosiba' => '⚿', 'kvalitate' => '✓', 'dati' => '☼', 'dizains' => '✶'];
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
    <?= teemavari('tumma') ?>
    <?= head_alternates('hr_url', $lang, '    ') ?>    <meta property="og:type" content="website">
    <meta property="og:site_name" content="Manalas Dungeon">
    <meta property="og:title" content="<?= h($T['title']) ?>">
    <meta property="og:description" content="<?= h($T['lead']) ?>">
    <meta property="og:url" content="<?= h(hr_url($lang)) ?>">
    <meta property="og:locale" content="<?= h($T['loc']) ?>">
    <?= jakokuva_tagit(jakokuva_url('hronika', $lang), $T['title']) ?>
    <?= head_fonts(['cinzel-decorative-latin-700-normal.woff2', 'eb-garamond-latin-wght-normal.woff2'], '    ') ?>    <link rel="stylesheet" href="<?= h(asset('hronika.css')) ?>">
</head>
<body class="hr-body">
<?= ohituslinkki($lang) ?>

    <?= takaisin_linkki($homeUrl, $T['back'], 'tumma', 'hr-back') ?>
    <?= kielivalitsin($lang, 'hr_url', 'tumma', 'hr-lang') ?>

    <main id="sisalto" tabindex="-1" class="hr-kirja">
        <header class="hr-kansi">
            <?= tunnus_svg('hronika', 'Manalas Dungeon') ?>
            <p class="hr-kansi__anno"><?= h($T['eyebrow']) ?></p>
            <h1 class="hr-kansi__otsikko"><?= h($T['h1']) ?></h1>
            <p class="hr-kansi__johdanto"><?= h($T['lead']) ?></p>
            <p class="hr-koriste" aria-hidden="true">❦</p>
        </header>

        <section class="hr-tanaan" aria-labelledby="hr-tanaan-otsikko">
            <h2 class="hr-tanaan__otsikko" id="hr-tanaan-otsikko"><?= h($T['sodien']) ?></h2>
            <dl class="hr-luvut">
                <?php foreach (['paivat', 'testit', 'commitit', 'rivit', 'kaynnissa'] as $k):
                    if ($luvut[$k] === null) { continue; }
                    $v = $luvut[$k]; ?>
                <div class="hr-luku">
                    <dt><?= h($T['luvut'][$k]) ?></dt>
                    <dd data-luku="<?= h((string) $v) ?>" data-des="<?= $k === 'kaynnissa' ? '2' : '0' ?>"><?= h($nf($v, $k === 'kaynnissa' ? 2 : 0) . ($k === 'kaynnissa' ? ' %' : '')) ?></dd>
                </div>
                <?php endforeach; ?>
            </dl>
        </section>

        <div class="hr-suodatin" role="group" aria-label="<?= h($T['filtrs']) ?>">
            <button type="button" class="hr-suodatin__nappi" data-luokka="" aria-pressed="true"><?= h($T['kaikki']) ?> <span class="hr-maara"><?= $yhteensa ?></span></button>
            <?php foreach ($luokat as $k => $nimet): if ($maarat[$k] === 0) { continue; } ?>
            <button type="button" class="hr-suodatin__nappi hr--<?= h($k) ?>" data-luokka="<?= h($k) ?>" aria-pressed="false"><span class="hr-sinetti hr-sinetti--pieni" aria-hidden="true"><?= $ikonit[$k] ?></span><?= h($nimet[$li]) ?> <span class="hr-maara"><?= $maarat[$k] ?></span></button>
            <?php endforeach; ?>
        </div>

        <ol class="hr-aikajana">
            <?php foreach ($luvut_kaikki as $n => $kk):
                [$v, $m] = array_map('intval', explode('-', $kk['kk'])); ?>
            <li class="hr-luku-osa">
                <h2 class="hr-kuukausi"><span class="hr-kuukausi__nro" aria-hidden="true"><?= hronika_roomalainen($n + 1) ?></span>
                    <?= h(mb_convert_case($T['kuut'][$m - 1], MB_CASE_TITLE)) ?> <span class="hr-kuukausi__vuosi"><?= hronika_roomalainen($v) ?></span></h2>
                <ol class="hr-merkinnat">
                    <?php foreach ($kk['tapahtumat'] as $t):
                        $pv = strlen($t['date']) === 10 ? (int) substr($t['date'], 8, 2) . '.' . $m . '.' : $m . '/' . $v; ?>
                    <li class="hr-merkinta hr--<?= h($t['luokka']) ?>" data-luokka="<?= h($t['luokka']) ?>" id="hr-<?= h($t['key']) ?>">
                        <span class="hr-sinetti" aria-hidden="true"><?= $ikonit[$t['luokka']] ?></span>
                        <time class="hr-pvm" datetime="<?= h($t['date']) ?>"><?= h($pv) ?></time>
                        <h3 class="hr-merkinta__otsikko"><?= h($t['otsikko']) ?></h3>
                        <p class="hr-merkinta__teksti"><?= h($t['teksti']) ?></p>
                        <p class="hr-merkinta__alla">
                            <span class="hr-luokka"><?= h($luokat[$t['luokka']][$li]) ?></span>
                            <?php if ($t['sha'] !== ''): ?>
                            <a class="hr-sha" href="https://github.com/ManalasDungeon/manalasdungeon.lv/commit/<?= h($t['sha']) ?>" rel="noopener"><?= h($T['commit']) ?> <code><?= h($t['sha']) ?></code></a>
                            <?php endif; ?>
                            <?php if ($t['url'] !== ''): ?>
                            <a class="hr-avaa" href="<?= h($t['url']) ?>"><?= h($T['avaa']) ?> <span aria-hidden="true">→</span></a>
                            <?php endif; ?>
                        </p>
                    </li>
                    <?php endforeach; ?>
                </ol>
            </li>
            <?php endforeach; ?>
        </ol>
        <p class="hr-loppu"><?= h($T['loppu']) ?></p>

        <?php if ($tuoreet): ?>
        <section class="hr-tuoreet" aria-labelledby="hr-tuoreet-otsikko">
            <h2 class="hr-tuoreet__otsikko" id="hr-tuoreet-otsikko"><?= h($T['tuoreet']) ?></h2>
            <?php if ($lang !== 'fi'):   /* commit-otsikot ovat suomeksi: lv/en-sivuilla vain päivä ja linkki lokiin */
                $uusin = $tuoreet[0] ?? []; $uusinPv = is_array($uusin) ? (string) ($uusin['date'] ?? '') : ''; ?>
            <p class="hr-tuoreet__yhteenveto"><?php if ($uusinPv !== ''): ?><?= h(sprintf($T['tuoreet_viim'], date('j.n.Y', (int) strtotime($uusinPv)))) ?> <?php endif; ?>
                <a href="https://github.com/ManalasDungeon/manalasdungeon.lv/commits/main" rel="noopener"><?= h($T['tuoreet_gh']) ?> &rarr;</a></p>
            <?php else: ?>
            <p class="hr-tuoreet__huom"><?= h($T['tuoreet_huom']) ?></p>
            <ul class="hr-tuoreet__lista">
                <?php foreach ($tuoreet as $r): if (!is_array($r) || !is_string($r['subject'] ?? null)) { continue; }
                    $sha = is_string($r['sha'] ?? null) && preg_match('/^[0-9a-f]{7,12}$/', $r['sha']) ? $r['sha'] : ''; ?>
                <li><time datetime="<?= h((string) ($r['date'] ?? '')) ?>"><?= h(date('j.n.', (int) strtotime((string) ($r['date'] ?? 'now')))) ?></time>
                    <span lang="fi"><?= h($r['subject']) ?></span>
                    <?php if ($sha !== ''): ?><a href="https://github.com/ManalasDungeon/manalasdungeon.lv/commit/<?= h($sha) ?>" rel="noopener"><code><?= h($sha) ?></code></a><?php endif; ?></li>
                <?php endforeach; ?>
            </ul>
            <?php endif; ?>
        </section>
        <?php endif; ?>
        <p class="hr-lahde"><?= h($T['lahde']) ?></p>
    </main>

    <footer class="hr-footer"><?= tunnus_svg() ?>
        <p>&copy; <a href="<?= h($homeUrl) ?>">Marko Nakari</a> · Manalas Dungeon</p>
    </footer>

<script src="<?= h(asset('hronika.js')) ?>" defer></script>
</body>
</html>
