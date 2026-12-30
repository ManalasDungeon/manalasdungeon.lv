<?php
/**
 * Pastkartes — manāsvietās.lv:n Raksti man -lomakkeen yksityiset kortit (30.12.2026).
 * Passkey-suojattu (passkey/guard.php). Kortit tulevat myös sähköpostina; tämä lista on varmistus siltä varalta,
 * että posti ei kulje (joulukuu 2026). Tila: jauns → lasīts → atbildēts; poisto. Kortit poistuvat automaattisesti
 * 12 kuukauden jälkeen (manāsvietās.lv includes/vestules.php). Sama taulun määrittely kuin siellä.
 */
require __DIR__ . '/passkey/guard.php';
require __DIR__ . '/db_config.php';
if (session_status() === PHP_SESSION_NONE) { session_start(); }

if (empty($_SESSION['vp_csrf'])) {
    $_SESSION['vp_csrf'] = bin2hex(random_bytes(32));
}

function h(?string $s): string { return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'); }
function asset(string $path): string { return $path . '?v=' . (@filemtime(__DIR__ . '/' . $path) ?: 1); }

const VP_MV = 'https://xn--mansviets-7bbf.lv/';
const VP_TEMATI = ['vieta' => 'Vietas ieteikums', 'vitrupe' => 'Vitrupe vai ceļš', 'joga' => 'Joga un prānājāma', 'kluda' => 'Kļūda vietnē', 'cits' => 'Cits'];
const VP_STATUSI = ['jauns' => 'Jaunas', 'lasits' => 'Izlasītas', 'atbildets' => 'Atbildētas'];

db()->exec("CREATE TABLE IF NOT EXISTS vestules (
    id        INT UNSIGNED NOT NULL AUTO_INCREMENT,
    vards     VARCHAR(60)  NOT NULL DEFAULT '',
    epasts    VARCHAR(120) NOT NULL DEFAULT '',
    temats    VARCHAR(12)  NOT NULL DEFAULT 'cits',
    teksts    TEXT         NOT NULL,
    lapa      VARCHAR(40)  NOT NULL DEFAULT '',
    vieta     VARCHAR(60)  NOT NULL DEFAULT '',
    lat       DECIMAL(7,4) NULL,
    lon       DECIMAL(7,4) NULL,
    atbilde   TINYINT(1)   NOT NULL DEFAULT 0,
    valoda    CHAR(2)      NOT NULL DEFAULT 'lv',
    izveidots DATETIME     NOT NULL,
    ip_hash   CHAR(64)     NOT NULL DEFAULT '',
    statuss   VARCHAR(10)  NOT NULL DEFAULT 'jauns',
    pasts     TINYINT(1)   NOT NULL DEFAULT 0,
    PRIMARY KEY (id),
    INDEX idx_izveidots (izveidots),
    INDEX idx_statuss (statuss)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

/** Lähtösivun osoite manāsvietās.lv:llä (zina-ID → uutinen). */
function vp_lapa_url(string $lapa): string
{
    if ($lapa === '' || $lapa === 'sakums') { return VP_MV; }
    if ($lapa === 'vitrupe') { return VP_MV . 'vitrupe/'; }
    if (preg_match('/^zina-([0-9]+)$/', $lapa, $m)) { return VP_MV . 'blogi/' . $m[1]; }
    return VP_MV . ($lapa === 'zina' ? 'blogi' : $lapa);
}

// ---- Uloskirjautuminen ----
if (($_GET['logout'] ?? '') === '1') {
    if (hash_equals($_SESSION['vp_csrf'], (string) ($_GET['t'] ?? ''))) {
        unset($_SESSION['vp_csrf']);
        pk_logout();
        header('Location: /passkey/login.php'); exit;
    }
    header('Location: vestules_admin.php'); exit;
}

// ---- Toiminnot (CSRF) → 303 takaisin samaan näkymään ----
$skats = array_key_exists((string) ($_GET['s'] ?? ''), VP_STATUSI) ? (string) $_GET['s'] : 'jauns';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $ok = hash_equals($_SESSION['vp_csrf'], (string) ($_POST['csrf'] ?? ''));
    $id = (int) ($_POST['id'] ?? 0);
    $darbiba = (string) ($_POST['darbiba'] ?? '');
    $zina = 'kluda';
    if ($ok && $id > 0) {
        if (array_key_exists($darbiba, VP_STATUSI)) {
            db()->prepare('UPDATE vestules SET statuss = ? WHERE id = ?')->execute([$darbiba, $id]);
            $zina = $darbiba;
        } elseif ($darbiba === 'dzest') {
            db()->prepare('DELETE FROM vestules WHERE id = ?')->execute([$id]);
            $zina = 'dzests';
        }
    }
    header('Location: vestules_admin.php?s=' . rawurlencode($skats) . '&z=' . $zina, true, 303);
    exit;
}
$ZINAS = ['jauns' => 'Atzīmēta kā jauna.', 'lasits' => 'Atzīmēta kā izlasīta.', 'atbildets' => 'Atzīmēta kā atbildēta.',
          'dzests' => 'Pastkarte dzēsta.', 'kluda' => 'Sesijas kļūda. Mēģiniet vēlreiz.'];
$zina = $ZINAS[(string) ($_GET['z'] ?? '')] ?? '';

$csrf = $_SESSION['vp_csrf'];
$skaiti = array_fill_keys(array_keys(VP_STATUSI), 0);
foreach (db()->query('SELECT statuss, COUNT(*) AS n FROM vestules GROUP BY statuss')->fetchAll() as $r) {
    $skaiti[$r['statuss']] = (int) $r['n'];
}
$st = db()->prepare('SELECT * FROM vestules WHERE statuss = ? ORDER BY izveidots DESC LIMIT 200');
$st->execute([$skats]);
$kartes = $st->fetchAll();
$neaizgajusas = (int) db()->query("SELECT COUNT(*) FROM vestules WHERE pasts = 0 AND statuss = 'jauns'")->fetchColumn();
?>
<!DOCTYPE html>
<html lang="lv">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <title>Pastkartes — administrācija</title>
    <link rel="stylesheet" href="<?= h(asset('viesu_gramata.css')) ?>">
    <link rel="stylesheet" href="<?= h(asset('viesu_admin.css')) ?>">
    <link rel="stylesheet" href="<?= h(asset('vestules_admin.css')) ?>">
</head>
<body class="gb-body ga-body">
    <div class="ga-wrap">
        <div class="ga-head">
            <h1>Pastkartes · manāsvietās.lv</h1>
            <div class="vp-nav">
                <a class="ga-logout" href="/viesu_admin.php">Viesu grāmata</a>
                <a class="ga-logout" href="/blogi_admin.php">Ziņas</a>
                <a class="ga-logout" href="/passkey/manage.php">Ierīces</a>
                <a class="ga-logout" href="?logout=1&amp;t=<?= h($csrf) ?>">Iziet</a>
            </div>
        </div>

        <?php if ($zina !== ''): ?><p class="gb-msg <?= ($_GET['z'] ?? '') === 'kluda' ? 'gb-msg-err' : 'gb-msg-ok' ?>" role="status"><?= h($zina) ?></p><?php endif; ?>
        <?php if ($neaizgajusas > 0): ?><p class="gb-msg gb-msg-err">E-pasts netika nosūtīts <?= $neaizgajusas ?> jaunām pastkartēm — pārbaudiet pasta pāradresāciju (cPanel → Email → Track Delivery).</p><?php endif; ?>

        <nav class="vp-cilnes" aria-label="Statuss">
            <?php foreach (VP_STATUSI as $k => $n): ?>
                <a href="?s=<?= h($k) ?>"<?= $k === $skats ? ' aria-current="page"' : '' ?>><?= h($n) ?> <span>(<?= $skaiti[$k] ?>)</span></a>
            <?php endforeach; ?>
        </nav>

        <?php if (!$kartes): ?>
            <p class="gb-empty">Nav pastkaršu.</p>
        <?php else: foreach ($kartes as $r): ?>
            <article class="ga-item vp-karte<?= $r['statuss'] === 'jauns' ? ' ga-item--pending' : '' ?>">
                <div class="gb-entry-head">
                    <span class="gb-name"><?= h($r['vards'] !== '' ? $r['vards'] : 'bez vārda') ?></span>
                    <span class="gb-date"><?= h(date('d.m.Y H:i', strtotime((string) $r['izveidots']))) ?></span>
                </div>
                <p class="vp-meta">
                    <span class="vp-tag"><?= h(VP_TEMATI[$r['temats']] ?? $r['temats']) ?></span>
                    <?php if ((int) $r['atbilde'] === 1): ?><span class="vp-tag vp-tag--atb">Vēlas atbildi</span><?php endif; ?>
                    <?php if ((int) $r['pasts'] === 0): ?><span class="vp-tag vp-tag--kl">E-pasts nav nosūtīts</span><?php endif; ?>
                    <span class="vp-val"><?= h(strtoupper((string) $r['valoda'])) ?></span>
                </p>
                <p class="gb-text vp-teksts"><?= nl2br(h($r['teksts'])) ?></p>
                <ul class="vp-info">
                    <?php if ($r['epasts'] !== ''): ?><li>E-pasts: <a href="mailto:<?= h(rawurlencode($r['epasts'])) ?>?subject=<?= rawurlencode('Re: pastkarte no manāsvietās.lv') ?>"><?= h($r['epasts']) ?></a></li><?php endif; ?>
                    <?php if ($r['lapa'] !== ''): ?><li>Atvērts no lapas: <a href="<?= h(vp_lapa_url($r['lapa'])) ?>" target="_blank" rel="noopener"><?= h($r['lapa']) ?></a></li><?php endif; ?>
                    <?php if ($r['lat'] !== null && $r['lon'] !== null):
                        $osm = sprintf('https://www.openstreetmap.org/?mlat=%1$.4f&mlon=%2$.4f#map=13/%1$.4f/%2$.4f', (float) $r['lat'], (float) $r['lon']); ?>
                        <li>Vieta kartē: <?= h($r['vieta']) ?> (<a href="<?= h($osm) ?>" target="_blank" rel="noopener"><?= h(sprintf('%.4f, %.4f', (float) $r['lat'], (float) $r['lon'])) ?></a>)</li>
                    <?php endif; ?>
                </ul>
                <div class="ga-actions">
                    <?php foreach (VP_STATUSI as $k => $n): if ($k === $r['statuss']) { continue; } ?>
                        <form method="post" action="?s=<?= h($skats) ?>"><input type="hidden" name="csrf" value="<?= h($csrf) ?>"><input type="hidden" name="id" value="<?= (int) $r['id'] ?>"><button class="ga-btn<?= $k === 'atbildets' ? ' ga-btn--ok' : '' ?>" name="darbiba" value="<?= h($k) ?>"><?= h(['jauns' => 'Atzīmēt kā jaunu', 'lasits' => 'Izlasīta', 'atbildets' => 'Atbildēta'][$k]) ?></button></form>
                    <?php endforeach; ?>
                    <form method="post" action="?s=<?= h($skats) ?>" data-apstiprinat="Dzēst šo pastkarti?"><input type="hidden" name="csrf" value="<?= h($csrf) ?>"><input type="hidden" name="id" value="<?= (int) $r['id'] ?>"><button class="ga-btn ga-btn--del" name="darbiba" value="dzest">Dzēst</button></form>
                </div>
            </article>
        <?php endforeach; endif; ?>
    </div>
    <script src="<?= h(asset('vestules_admin.js')) ?>" defer></script>
</body>
</html>
