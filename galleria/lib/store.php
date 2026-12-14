<?php
declare(strict_types=1);

/*
 * Kevyt JSON-tietovarasto lukituksella (flock).
 * data/photos.json  – kuvat   (id => tietue)
 * data/albums.json  – albumit (id => tietue)
 * data/auth.json    – salasanatiivisteet
 * data/attempts.json – kirjautumisyritykset
 */

function store_path(string $name): string
{
    return DATA_DIR . '/' . $name . '.json';
}

function store_read(string $name, array $default = []): array
{
    $cache = &$GLOBALS['STORE_CACHE'];
    $p = store_path($name);
    if (!is_file($p)) {
        return $default;
    }
    clearstatcache(true, $p);
    $sig = filemtime($p) . ':' . filesize($p);
    if (isset($cache[$name]) && $cache[$name][0] === $sig) {
        return $cache[$name][1];
    }
    $fh = fopen($p, 'rb');
    if (!$fh) {
        return $default;
    }
    flock($fh, LOCK_SH);
    $s = stream_get_contents($fh);
    flock($fh, LOCK_UN);
    fclose($fh);
    $d = json_decode((string) $s, true);
    $d = is_array($d) ? $d : $default;
    $cache[$name] = [$sig, $d];
    return $d;
}

/**
 * Lukee, muokkaa ja kirjoittaa tiedoston yhden lukon sisällä.
 * $fn saa datan viittauksena; sen paluuarvo palautetaan.
 */
function store_update(string $name, callable $fn, array $default = [])
{
    if (!is_dir(DATA_DIR)) {
        @mkdir(DATA_DIR, 0750, true);
    }
    $p = store_path($name);
    $fh = fopen($p, 'c+b');
    if (!$fh) {
        throw new RuntimeException('Tietoa ei voi tallentaa: ' . $name . '.json (tarkista data/-kansion oikeudet)');
    }
    flock($fh, LOCK_EX);
    $s = stream_get_contents($fh);
    $d = ($s === '' || $s === false) ? $default : json_decode($s, true);
    if (!is_array($d)) {
        $d = $default;
    }
    $result = $fn($d);
    unset($GLOBALS['STORE_CACHE'][$name]);
    $json = json_encode($d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    ftruncate($fh, 0);
    rewind($fh);
    fwrite($fh, $json);
    fflush($fh);
    flock($fh, LOCK_UN);
    fclose($fh);
    return $result;
}

/* ---------- kuvat ja albumit ---------- */

function photos_all(): array
{
    return store_read('photos', []);
}

function albums_all(): array
{
    return store_read('albums', []);
}

function new_id(int $bytes = 6): string
{
    return bin2hex(random_bytes($bytes));
}

function valid_id($id): bool
{
    return is_string($id) && preg_match('/^[a-f0-9]{8,24}$/', $id) === 1;
}

/**
 * @param string|null $album null = kaikki, '' = ilman albumia, muuten albumin id
 */
function photos_filtered(array $photos, ?string $album, bool $asc = false): array
{
    $out = [];
    foreach ($photos as $p) {
        if ($album === null || ($p['album'] ?? '') === $album) {
            $out[] = $p;
        }
    }
    usort($out, function ($a, $b) use ($asc) {
        $c = ($a['taken'] ?? 0) <=> ($b['taken'] ?? 0);
        if ($c === 0) {
            $c = ($a['added'] ?? 0) <=> ($b['added'] ?? 0);
        }
        return $asc ? $c : -$c;
    });
    return $out;
}

/** Albumikohtaiset tilastot: count, newest, min, max, cover-kuva */
function album_stats(array $photos, array $albums): array
{
    $st = [];
    foreach ($photos as $p) {
        $a = $p['album'] ?? '';
        $t = (int) ($p['taken'] ?? 0);
        if (!isset($st[$a])) {
            $st[$a] = ['count' => 0, 'min' => $t, 'max' => $t, 'newest' => $p];
        }
        $s = &$st[$a];
        $s['count']++;
        $s['min'] = min($s['min'], $t);
        if ($t >= $s['max']) {
            $s['max'] = $t;
            $s['newest'] = $p;
        }
        unset($s);
    }
    foreach ($st as $aid => &$s) {
        $cid = $albums[$aid]['cover'] ?? '';
        $s['cover'] = ($cid !== '' && isset($photos[$cid])) ? $photos[$cid] : $s['newest'];
    }
    unset($s);
    return $st;
}

function photo_find_by_hash(string $hash): ?array
{
    foreach (photos_all() as $p) {
        if (($p['hash'] ?? '') === $hash) {
            return $p;
        }
    }
    return null;
}

/** Palauttaa albumin id:n; luo albumin, jos samannimistä ei ole. */
function album_find_or_create(string $name): string
{
    $name = trim(preg_replace('/\s+/u', ' ', $name) ?? '');
    $name = mb_substr($name, 0, 80);
    if ($name === '') {
        return '';
    }
    foreach (albums_all() as $a) {                  // nopea polku ilman kirjoitusta
        if (mb_strtolower($a['name']) === mb_strtolower($name)) {
            return $a['id'];
        }
    }
    return store_update('albums', function (array &$albums) use ($name) {
        foreach ($albums as $a) {
            if (mb_strtolower($a['name']) === mb_strtolower($name)) {
                return $a['id'];
            }
        }
        $id = new_id(4);
        $albums[$id] = ['id' => $id, 'name' => $name, 'cover' => '', 'created' => time()];
        return $id;
    });
}

function media_rel(array $p, string $kind): string
{
    $ext = $kind === 'o' ? ($p['oext'] ?? 'jpg') : ($p['ext'] ?? 'webp');
    return 'media/' . $kind . '/' . substr($p['id'], 0, 2) . '/' . $p['id'] . '.' . $ext;
}

function media_path(array $p, string $kind): string
{
    return APP_ROOT . '/' . media_rel($p, $kind);
}

function media_url(array $p, string $kind, string $prefix = ''): string
{
    return $prefix . media_rel($p, $kind);
}

/** Kuvavaraston käyttö tavuina (tietueiden 'bytes'-kentistä, nopea). */
function media_used_bytes(): int
{
    $sum = 0;
    foreach (photos_all() as $p) {
        if (isset($p['bytes'])) {
            $sum += (int) $p['bytes'];
        } else {
            foreach (['t', 'l', 'o'] as $k) {
                $f = media_path($p, $k);
                $sum += is_file($f) ? (int) filesize($f) : 0;
            }
        }
    }
    return $sum;
}

function media_quota_bytes(): int
{
    return (int) round((float) cfg('media_quota_gb', 10) * 1073741824);
}

function photo_delete_files(array $p): void
{
    foreach (['t', 'l', 'o'] as $k) {
        $f = media_path($p, $k);
        if (is_file($f)) {
            @unlink($f);
        }
    }
}

function photos_delete(array $ids): int
{
    $ids = array_values(array_filter($ids, 'valid_id'));
    if (!$ids) {
        return 0;
    }
    $removed = store_update('photos', function (array &$ps) use ($ids) {
        $gone = [];
        foreach ($ids as $id) {
            if (isset($ps[$id])) {
                $gone[] = $ps[$id];
                unset($ps[$id]);
            }
        }
        return $gone;
    });
    foreach ($removed as $p) {
        photo_delete_files($p);
    }
    store_update('albums', function (array &$albums) use ($ids) {
        foreach ($albums as &$a) {
            if (in_array($a['cover'] ?? '', $ids, true)) {
                $a['cover'] = '';
            }
        }
    });
    return count($removed);
}
