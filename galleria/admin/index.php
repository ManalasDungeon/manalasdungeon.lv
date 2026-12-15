<?php
declare(strict_types=1);
require dirname(__DIR__) . '/lib/bootstrap.php';
require APP_ROOT . '/lib/image.php';
require APP_ROOT . '/lib/import.php';
start_session();
header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: no-store');

// Ylläpito vain passkeyllä: muuten kirjautumissivulle, josta palataan tänne
if (!is_admin()) {
    header('Location: /passkey/login.php?next=' . rawurlencode(pk_safe_next($_SERVER['REQUEST_URI'] ?? '/galleria/admin/')), true, 302);
    exit;
}

function flash(string $msg, string $type = 'ok'): void
{
    $_SESSION['flash'][] = [$type, $msg];
}

function back_qs(): string
{
    parse_str((string) ($_POST['back'] ?? ''), $q);
    $q = array_intersect_key(is_array($q) ? $q : [], array_flip(['tab', 'f', 'p']));
    return http_build_query(array_filter($q, 'is_string'));
}

function go(string $qs = ''): void
{
    header('Location: index.php' . ($qs !== '' ? '?' . $qs : ''));
    exit;
}

$auth = auth_get();

/* ---------- POST-toiminnot ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $do = (string) ($_POST['do'] ?? '');
    if (!csrf_check($_POST['csrf'] ?? null)) {
        flash('Istunto vanhentui – yritä uudelleen.', 'err');
        go();
    }

    if (!is_admin()) {
        go();
    }
    $back = back_qs();

    switch ($do) {
        case 'photo_save':
            $id = (string) ($_POST['id'] ?? '');
            $albums = albums_all();
            $album = (string) ($_POST['album'] ?? '');
            if ($album !== '' && !isset($albums[$album])) {
                $album = '';
            }
            $caption = mb_substr(trim((string) ($_POST['caption'] ?? '')), 0, 500);
            $ts = null;
            if (!empty($_POST['taken'])) {
                $dt = DateTime::createFromFormat('Y-m-d\TH:i', (string) $_POST['taken']);
                $ts = $dt ? $dt->getTimestamp() : null;
            }
            $ok = store_update('photos', function (array &$ps) use ($id, $album, $caption, $ts) {
                if (!isset($ps[$id])) {
                    return false;
                }
                $ps[$id]['album'] = $album;
                $ps[$id]['caption'] = $caption;
                if ($ts) {
                    $ps[$id]['taken'] = $ts;
                    $ps[$id]['tsrc'] = 3;
                }
                return true;
            });
            flash($ok ? 'Kuva tallennettu.' : 'Kuvaa ei löytynyt.', $ok ? 'ok' : 'err');
            break;

        case 'photo_delete':
            $n = photos_delete([(string) ($_POST['id'] ?? '')]);
            flash($n ? 'Kuva poistettu.' : 'Kuvaa ei löytynyt.', $n ? 'ok' : 'err');
            break;

        case 'photo_cover':
            $id = (string) ($_POST['id'] ?? '');
            $p = photos_all()[$id] ?? null;
            if ($p && $p['album'] !== '') {
                store_update('albums', function (array &$a) use ($p) {
                    if (isset($a[$p['album']])) {
                        $a[$p['album']]['cover'] = $p['id'];
                    }
                });
                flash('Kansikuva asetettu.');
            } else {
                flash('Kuvan pitää kuulua albumiin.', 'err');
            }
            break;

        case 'bulk':
            $ids = array_values(array_filter((array) ($_POST['ids'] ?? []), 'valid_id'));
            $act = (string) ($_POST['bulk_action'] ?? '');
            if (!$ids) {
                flash('Valitse ensin kuvia.', 'err');
                break;
            }
            if ($act === 'delete') {
                flash(photos_delete($ids) . ' kuvaa poistettu.');
            } elseif (strpos($act, 'move:') === 0) {
                $target = substr($act, 5);
                if ($target !== '' && !isset(albums_all()[$target])) {
                    flash('Albumia ei löytynyt.', 'err');
                    break;
                }
                $n = store_update('photos', function (array &$ps) use ($ids, $target) {
                    $n = 0;
                    foreach ($ids as $id) {
                        if (isset($ps[$id])) {
                            $ps[$id]['album'] = $target;
                            $n++;
                        }
                    }
                    return $n;
                });
                flash($n . ' kuvaa siirretty.');
            }
            break;

        case 'album_create':
            $id = album_find_or_create((string) ($_POST['name'] ?? ''));
            flash($id ? 'Albumi luotu.' : 'Anna albumille nimi.', $id ? 'ok' : 'err');
            break;

        case 'album_rename':
            $id = (string) ($_POST['id'] ?? '');
            $name = mb_substr(trim((string) ($_POST['name'] ?? '')), 0, 80);
            if ($name !== '') {
                store_update('albums', function (array &$a) use ($id, $name) {
                    if (isset($a[$id])) {
                        $a[$id]['name'] = $name;
                    }
                });
                flash('Albumi nimetty uudelleen.');
            }
            break;

        case 'album_delete':
            $id = (string) ($_POST['id'] ?? '');
            $withPhotos = !empty($_POST['with_photos']);
            $ids = array_column(photos_filtered(photos_all(), $id), 'id');
            if ($withPhotos) {
                photos_delete($ids);
            } else {
                store_update('photos', function (array &$ps) use ($ids) {
                    foreach ($ids as $pid) {
                        if (isset($ps[$pid])) {
                            $ps[$pid]['album'] = '';
                        }
                    }
                });
            }
            store_update('albums', function (array &$a) use ($id) { unset($a[$id]); });
            flash('Albumi poistettu' . ($withPhotos ? ' kuvineen.' : '. Kuvat siirtyivät "Muut kuvat" -ryhmään.'));
            break;

        case 'gallery_pw_set':
            $pw = (string) ($_POST['pw'] ?? '');
            if (mb_strlen($pw) < 6) {
                flash('Gallerian salasanan pitää olla vähintään 6 merkkiä.', 'err');
                break;
            }
            $hash = pw_hash($pw);
            store_update('auth', function (array &$a) use ($hash) { $a['gallery_hash'] = $hash; });
            flash('Gallerian salasana asetettu. Aiemmat vierailijat joutuvat kirjautumaan uudelleen.');
            break;

        case 'gallery_pw_clear':
            store_update('auth', function (array &$a) { unset($a['gallery_hash']); });
            flash('Gallerian salasanasuojaus poistettu – galleria on nyt julkinen.');
            break;

    }
    go($back);
}

/* ---------- näkymät ---------- */
$tab = (string) ($_GET['tab'] ?? 'lataa');
$csrf = csrf_token();
$flashes = $_SESSION['flash'] ?? [];
unset($_SESSION['flash']);

function admin_head(string $title): void
{
    global $csrf;
    ?><!DOCTYPE html>
<html lang="fi">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title><?= h($title) ?> · Galleria-ylläpito</title>
<link rel="stylesheet" href="../assets/fonts.css?v=1">
<link rel="stylesheet" href="admin.css?v=<?= (int) @filemtime(__DIR__ . '/admin.css') ?>">
</head>
<body data-csrf="<?= h($csrf) ?>">
<?php
}

function admin_flashes(array $flashes): void
{
    foreach ($flashes as [$type, $msg]) {
        echo '<p class="flash ' . h($type) . '" role="status">' . h($msg) . '</p>';
    }
}

$albums = albums_all();
uasort($albums, fn($a, $b) => strcasecmp($a['name'], $b['name']));
$photos = photos_all();
$stats = album_stats($photos, $albums);

$tabs = ['lataa' => 'Lataa', 'tuo' => 'Tuo kansiosta', 'kuvat' => 'Kuvat', 'albumit' => 'Albumit', 'asetukset' => 'Asetukset'];
if (!isset($tabs[$tab])) {
    $tab = 'lataa';
}

function album_options(array $albums, string $selected = '', bool $none = true): string
{
    $o = $none ? '<option value="">— ei albumia —</option>' : '';
    foreach ($albums as $a) {
        $o .= '<option value="' . h($a['id']) . '"' . ($a['id'] === $selected ? ' selected' : '') . '>' . h($a['name']) . '</option>';
    }
    return $o;
}

admin_head($tabs[$tab]);
?>
<header class="bar">
  <strong>Galleria</strong>
  <nav>
    <?php foreach ($tabs as $k => $label): ?>
      <a href="?tab=<?= $k ?>"<?= $k === $tab ? ' aria-current="page"' : '' ?>><?= h($label) ?></a>
    <?php endforeach; ?>
  </nav>
  <span class="grow"></span>
  <a href="../" target="_blank" rel="noopener">Näytä galleria ↗</a>
  <a href="/passkey/manage.php">Passkey-laitteet</a>
  <button type="button" class="link" data-logout>Kirjaudu ulos</button>
</header>
<main class="main">
<?php admin_flashes($flashes);
$used = media_used_bytes();
$quota = max(1, media_quota_bytes());
$pct = min(100, (int) round($used / $quota * 100));
if (in_array($tab, ['lataa', 'tuo', 'asetukset'], true)): ?>
  <div class="quota<?= $pct >= 90 ? ' full' : '' ?>">
    <div class="progress"><div style="width:<?= $pct ?>%"></div></div>
    <span>Kuvavarasto: <?= number_format($used / 1073741824, 2, ',', ' ') ?> / <?= h(cfg('media_quota_gb', 10)) ?> Gt (<?= $pct ?> %)
      · <?= count($photos) ?> kuvaa<?php if (count($photos) >= 20):
        $free = ($quota - $used) / max(1, $used / count($photos)); ?> · tilaa n. <?= number_format(max(0, $free), 0, ',', ' ') ?> kuvalle lisää<?php endif; ?></span>
  </div>
<?php endif; ?>

<?php if ($tab === 'lataa'): ?>
  <h1>Lataa kuvia</h1>
  <p class="muted">Valitse kuvat puhelimesta tai tietokoneelta. Jokainen kuva lähetetään erikseen, joten suuretkin erät onnistuvat.
     Palvelimen raja per kuva: <strong><?= h(ini_get('upload_max_filesize')) ?></strong>.</p>
  <div class="row">
    <label>Albumi
      <select id="upAlbum"><?= album_options($albums) ?><option value="__new">+ Uusi albumi…</option></select>
    </label>
    <label id="upNewWrap" hidden>Uuden albumin nimi <input id="upNew" maxlength="80"></label>
  </div>
  <label class="drop" id="drop">
    <input type="file" id="upFiles" multiple accept="image/*,.heic,.heif">
    <strong>Pudota kuvat tähän</strong><span>tai napauta valitaksesi</span>
  </label>
  <div class="progress" hidden id="upProg"><div></div></div>
  <p id="upStatus" class="muted"></p>
  <ul id="upLog" class="log"></ul>

<?php elseif ($tab === 'tuo'): $scan = import_scan(); ?>
  <h1>Tuo import-kansiosta</h1>
  <ol class="steps">
    <li>Tee Google Photosista vienti: <strong>takeout.google.com</strong> → valitse vain <em>Google Kuvat</em> → .zip.</li>
    <li>Lataa zip palvelimelle cPanelin <em>File Manageriin</em> kansioon <code><?= h(basename(APP_ROOT)) ?>/import/</code> ja pura se siellä (<em>Extract</em>). Poista zip purkamisen jälkeen.</li>
    <li>Paina alta <em>Aloita tuonti</em>. Kansioiden nimistä tulee albumit, ja kuvausajat sekä kuvatekstit luetaan Takeoutin JSON-tiedostoista. Samat kuvat tunnistetaan, joten tuplia ei synny.</li>
    <li>Jo galleriassa olevien kuvien <strong>sijainnin ja kameran</strong> saa täydennettyä tuomalla saman Takeout-viennin uudelleen: kuvia ei lisätä toiseen kertaan, vain puuttuvat tiedot täydennetään. Sijainti tallennetaan ~100 m tarkkuudella vain ylläpidon tietoihin, ei julkisiin kuviin.</li>
  </ol>
  <div class="card">
    <p id="impInfo"><strong><?= count($scan['images']) ?></strong> kuvaa odottaa käsittelyä<?php
      if ($scan['videos']) echo ' · ' . (int) $scan['videos'] . ' videota ohitetaan';
      if ($scan['failed']) echo ' · ' . (int) $scan['failed'] . ' virheellistä kansiossa <code>_virheet/</code>'; ?>.</p>
    <div class="row">
      <label class="check"><input type="checkbox" id="impFolders" checked> Kansiot albumeiksi</label>
      <label>Muut kuvat albumiin
        <select id="impAlbum"><?= album_options($albums) ?></select>
      </label>
    </div>
    <div class="row">
      <button class="primary" id="impStart" data-total="<?= count($scan['images']) ?>"<?= $scan['images'] ? '' : ' disabled' ?>>Aloita tuonti</button>
      <button id="impStop" hidden>Pysäytä</button>
      <span class="grow"></span>
      <button class="danger" id="impClear" data-confirm="Poistetaanko KAIKKI tiedostot import-kansiosta (myös _virheet/)?">Tyhjennä import-kansio</button>
    </div>
    <div class="progress" hidden id="impProg"><div></div></div>
    <p id="impStatus" class="muted"></p>
    <ul id="impLog" class="log"></ul>
  </div>
  <p class="muted small">Palvelin: <?= h(img_backend()) ?> · WebP <?= img_webp_ok() ? '✓' : '✗ (käytetään JPEG)' ?> · HEIC <?= img_heic_ok() ? '✓' : '✗' ?></p>

<?php elseif ($tab === 'kuvat'):
    $f = (string) ($_GET['f'] ?? 'all');
    $list = $f === 'all' ? photos_filtered($photos, null) : photos_filtered($photos, $f === 'none' ? '' : $f, $f !== 'none');
    $per = 48;
    $pages = max(1, (int) ceil(count($list) / $per));
    $page = min($pages, max(1, (int) ($_GET['p'] ?? 1)));
    $slice = array_slice($list, ($page - 1) * $per, $per);
    $back = http_build_query(['tab' => 'kuvat', 'f' => $f, 'p' => (string) $page]);
    ?>
  <h1>Kuvat <small class="muted"><?= count($list) ?></small></h1>
  <form class="row" method="get">
    <input type="hidden" name="tab" value="kuvat">
    <label>Näytä
      <select name="f" data-autosubmit>
        <option value="all">Kaikki kuvat (<?= count($photos) ?>)</option>
        <option value="none"<?= $f === 'none' ? ' selected' : '' ?>>Ilman albumia (<?= (int) ($stats['']['count'] ?? 0) ?>)</option>
        <?php foreach ($albums as $a): ?>
          <option value="<?= h($a['id']) ?>"<?= $f === $a['id'] ? ' selected' : '' ?>><?= h($a['name']) ?> (<?= (int) ($stats[$a['id']]['count'] ?? 0) ?>)</option>
        <?php endforeach; ?>
      </select>
    </label>
    <noscript><button>Näytä</button></noscript>
  </form>

  <form id="bulk" method="post" class="row bulk">
    <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
    <input type="hidden" name="do" value="bulk">
    <input type="hidden" name="back" value="<?= h($back) ?>">
    <label class="check"><input type="checkbox" id="selAll"> Valitse sivun kaikki</label>
    <select name="bulk_action">
      <option value="">Valituille…</option>
      <optgroup label="Siirrä albumiin">
        <option value="move:">— ei albumia —</option>
        <?php foreach ($albums as $a): ?><option value="move:<?= h($a['id']) ?>"><?= h($a['name']) ?></option><?php endforeach; ?>
      </optgroup>
      <option value="delete">Poista valitut</option>
    </select>
    <button data-confirm-bulk>Suorita</button>
  </form>

  <div class="pgrid">
    <?php foreach ($slice as $p): ?>
      <form method="post" class="pcard">
        <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
        <input type="hidden" name="id" value="<?= h($p['id']) ?>">
        <input type="hidden" name="back" value="<?= h($back) ?>">
        <label class="sel"><input type="checkbox" name="ids[]" value="<?= h($p['id']) ?>" form="bulk"></label>
        <a href="<?= h(media_url($p, 'l', '../')) ?>" target="_blank" rel="noopener" class="thumb" style="background:<?= h($p['color']) ?>">
          <img src="<?= h(media_url($p, 't', '../')) ?>" alt="" loading="lazy">
          <?php if (($albums[$p['album']]['cover'] ?? '') === $p['id']): ?><span class="badge">Kansikuva</span><?php endif; ?>
        </a>
        <textarea name="caption" rows="2" maxlength="500" placeholder="Kuvateksti"><?= h($p['caption']) ?></textarea>
        <input type="datetime-local" name="taken" value="<?= h(date('Y-m-d\TH:i', (int) $p['taken'])) ?>">
        <select name="album"><?= album_options($albums, $p['album']) ?></select>
        <div class="acts">
          <button name="do" value="photo_save" class="primary">Tallenna</button>
          <?php if ($p['album'] !== ''): ?><button name="do" value="photo_cover" title="Aseta albumin kansikuvaksi">★</button><?php endif; ?>
          <button name="do" value="photo_delete" class="danger" data-confirm="Poistetaanko kuva pysyvästi?" title="Poista">✕</button>
        </div>
        <small class="muted" title="<?= h($p['name']) ?>"><?= h($p['name']) ?> · <?= (int) $p['ow'] ?>×<?= (int) $p['oh'] ?></small>
      </form>
    <?php endforeach; ?>
  </div>
  <?php if (!$slice): ?><p class="muted">Ei kuvia.</p><?php endif; ?>
  <?php if ($pages > 1): ?>
    <nav class="pager">
      <?php for ($i = 1; $i <= $pages; $i++): ?>
        <a href="?<?= h(http_build_query(['tab' => 'kuvat', 'f' => $f, 'p' => $i])) ?>"<?= $i === $page ? ' aria-current="page"' : '' ?>><?= $i ?></a>
      <?php endfor; ?>
    </nav>
  <?php endif; ?>

<?php elseif ($tab === 'albumit'): ?>
  <h1>Albumit</h1>
  <form method="post" class="row card">
    <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
    <input type="hidden" name="back" value="tab=albumit">
    <label class="grow">Uusi albumi <input name="name" maxlength="80" required placeholder="esim. Vitrupe kesä 2026"></label>
    <button name="do" value="album_create" class="primary">Luo</button>
  </form>
  <div class="alist">
    <?php foreach ($albums as $a): $s = $stats[$a['id']] ?? null; ?>
      <div class="arow">
        <div class="athumb" style="background:<?= h($s['cover']['color'] ?? '#333') ?>">
          <?php if ($s): ?><img src="<?= h(media_url($s['cover'], 't', '../')) ?>" alt="" loading="lazy"><?php endif; ?>
        </div>
        <form method="post" class="row grow">
          <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
          <input type="hidden" name="id" value="<?= h($a['id']) ?>">
          <input type="hidden" name="back" value="tab=albumit">
          <input name="name" value="<?= h($a['name']) ?>" maxlength="80" class="grow" aria-label="Albumin nimi">
          <button name="do" value="album_rename">Nimeä</button>
          <a class="btn" href="?tab=kuvat&amp;f=<?= h($a['id']) ?>"><?= (int) ($s['count'] ?? 0) ?> kuvaa</a>
          <label class="check small"><input type="checkbox" name="with_photos" value="1"> kuvineen</label>
          <button name="do" value="album_delete" class="danger" data-confirm="Poistetaanko albumi? (Jos 'kuvineen' on valittu, myös sen kuvat poistetaan pysyvästi.)">Poista</button>
        </form>
      </div>
    <?php endforeach; ?>
    <?php if (!$albums): ?><p class="muted">Ei vielä albumeja.</p><?php endif; ?>
  </div>

<?php elseif ($tab === 'asetukset'):
    $mediaSize = 0;
    if (is_dir(MEDIA_DIR)) {
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(MEDIA_DIR, FilesystemIterator::SKIP_DOTS)) as $fi) {
            $mediaSize += $fi->getSize();
        }
    }
    ?>
  <h1>Asetukset</h1>
  <section class="card">
    <h2>Gallerian salasana</h2>
    <p class="muted"><?= gallery_protected()
        ? 'Galleria on <strong>suojattu</strong>: vierailijat tarvitsevat salasanan.'
        : 'Galleria on <strong>julkinen</strong>. Asettamalla salasanan vierailijat ohjataan kirjautumaan.' ?></p>
    <form method="post" class="row">
      <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
      <input type="hidden" name="back" value="tab=asetukset">
      <input type="password" name="pw" minlength="6" placeholder="<?= gallery_protected() ? 'Uusi salasana' : 'Salasana' ?>" autocomplete="new-password" class="grow">
      <button name="do" value="gallery_pw_set" class="primary"><?= gallery_protected() ? 'Vaihda' : 'Ota suojaus käyttöön' ?></button>
      <?php if (gallery_protected()): ?><button name="do" value="gallery_pw_clear" class="danger" formnovalidate data-confirm="Poistetaanko suojaus? Galleria muuttuu julkiseksi.">Poista suojaus</button><?php endif; ?>
    </form>
  </section>
  <section class="card">
    <h2>Ylläpito</h2>
    <p class="muted">Ylläpitoon kirjaudutaan passkeyllä, kuten sivuston muuhunkin ylläpitoon. Laitteita hallitaan sivulla
      <a href="/passkey/manage.php">Passkey-laitteet</a>.</p>
  </section>
  <section class="card">
    <h2>Palvelin</h2>
    <table class="info">
      <tr><th>PHP</th><td><?= h(PHP_VERSION) ?></td></tr>
      <tr><th>Kuvakirjasto</th><td><?= h(img_backend()) ?> · WebP <?= img_webp_ok() ? '✓' : '✗' ?> · HEIC <?= img_heic_ok() ? '✓' : '✗' ?></td></tr>
      <tr><th>upload_max_filesize</th><td><?= h(ini_get('upload_max_filesize')) ?></td></tr>
      <tr><th>post_max_size</th><td><?= h(ini_get('post_max_size')) ?></td></tr>
      <tr><th>memory_limit</th><td><?= h(ini_get('memory_limit')) ?></td></tr>
      <tr><th>Kuvia</th><td><?= count($photos) ?> kpl, <?= count($albums) ?> albumia</td></tr>
      <tr><th>Sijainti / kamera</th><td><?= count(array_filter($photos, fn($p) => !empty($p['geo']))) ?> / <?= count(array_filter($photos, fn($p) => ($p['camera'] ?? '') !== '')) ?> kuvassa (<?= count($photos) ?>:stä)</td></tr>
      <tr><th>Tilaa käytetty</th><td><?= number_format($mediaSize / 1048576, 1, ',', ' ') ?> Mt (media/, mitattu levyltä)</td></tr>
      <tr><th>Alkuperäiset</th><td><?= cfg('keep_originals', true) ? 'säilytetään (media/o/)' : 'ei säilytetä – vain WebP-näyttökuvat' ?></td></tr>
    </table>
    <p class="muted small">Muut asetukset (otsikko, koot, kieli, alkuperäisten lataus) ovat tiedostossa <code>config.php</code>.</p>
  </section>
<?php endif; ?>
</main>
<script src="admin.js?v=<?= (int) @filemtime(__DIR__ . '/admin.js') ?>"></script>
</body>
</html>
