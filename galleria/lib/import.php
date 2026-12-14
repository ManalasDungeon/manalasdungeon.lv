<?php
declare(strict_types=1);

/*
 * Tuonti palvelimen import/-kansiosta (esim. purettu Google Takeout -vienti).
 * - Kansion nimi = albumin nimi (paitsi Takeoutin vuosikansiot "Photos from 2021")
 * - Takeoutin JSON-sivutiedostoista luetaan kuvausaika ja kuvateksti
 * - Käsitellyt poistetaan (tai siirretään _kasitelty/), virheelliset siirretään _virheet/
 * - Kansiot, joiden nimi alkaa _ tai . ohitetaan
 */

function import_scan(): array
{
    $images = [];
    $videos = 0;
    $other = 0;
    if (!is_dir(IMPORT_DIR)) {
        return ['images' => [], 'videos' => 0, 'other' => 0, 'failed' => 0];
    }
    $it = new RecursiveIteratorIterator(
        new RecursiveCallbackFilterIterator(
            new RecursiveDirectoryIterator(IMPORT_DIR, FilesystemIterator::SKIP_DOTS),
            function (SplFileInfo $f) {
                $n = $f->getFilename();
                if ($f->isDir()) {
                    return $n[0] !== '_' && $n[0] !== '.';
                }
                return $n[0] !== '.';
            }
        )
    );
    foreach ($it as $f) {
        /** @var SplFileInfo $f */
        if (!$f->isFile()) {
            continue;
        }
        $n = $f->getFilename();
        if (img_is_candidate($n)) {
            $images[] = $f->getPathname();
        } elseif (is_video($n)) {
            $videos++;
        } elseif (file_ext($n) !== 'json' && strtolower($n) !== '.htaccess') {
            $other++;
        }
    }
    sort($images, SORT_STRING);
    $failed = is_dir(IMPORT_DIR . '/_virheet') ? count(array_diff(scandir(IMPORT_DIR . '/_virheet'), ['.', '..'])) : 0;
    return ['images' => $images, 'videos' => $videos, 'other' => $other, 'failed' => $failed];
}

/** Lukee hakemiston Takeout-JSONit kerran: title => data, sekä albumin nimi metadata.jsonista. */
function takeout_dir_index(string $dir): array
{
    static $cache = [];
    if (isset($cache[$dir])) {
        return $cache[$dir];
    }
    $map = ['files' => [], 'titles' => [], 'album' => null];
    foreach (scandir($dir) ?: [] as $n) {
        if (file_ext($n) !== 'json') {
            continue;
        }
        $p = $dir . '/' . $n;
        if (!is_file($p) || filesize($p) > 500000) {
            continue;
        }
        $d = json_decode((string) file_get_contents($p), true);
        if (!is_array($d)) {
            continue;
        }
        if (isset($d['photoTakenTime']) || isset($d['creationTime'])) {
            $map['files'][$n] = $d;
            if (!empty($d['title']) && is_string($d['title'])) {
                $map['titles'][mb_strtolower($d['title'])][] = $d;
            }
        } elseif (!empty($d['title']) && is_string($d['title'])) {
            $map['album'] = $d['title'];             // albumin metadata.json
        }
    }
    return $cache[$dir] = $map;
}

function takeout_sidecar(string $file): ?array
{
    $dir = dirname($file);
    $name = basename($file);
    $idx = takeout_dir_index($dir);

    $cands = [$name . '.supplemental-metadata.json', $name . '.json'];
    // IMG(1).jpg  ->  IMG.jpg(1).json / IMG.jpg.supplemental-metadata(1).json
    if (preg_match('/^(.*)\((\d+)\)(\.[^.]+)$/u', $name, $m)) {
        $cands[] = $m[1] . $m[3] . '(' . $m[2] . ').json';
        $cands[] = $m[1] . $m[3] . '.supplemental-metadata(' . $m[2] . ').json';
    }
    foreach ($cands as $c) {
        if (isset($idx['files'][$c])) {
            return $idx['files'][$c];
        }
    }
    // Takeout katkaisee pitkät nimet – haetaan JSONin title-kentän perusteella
    $key = mb_strtolower($name);
    $plain = preg_replace('/-(edited|muokattu|rediģēts)(\.[^.]+)$/iu', '$2', $key);
    $plain = preg_replace('/\(\d+\)(\.[^.]+)$/u', '$1', (string) $plain);
    foreach ([$key, $plain] as $k) {
        if (!empty($idx['titles'][$k])) {
            return $idx['titles'][$k][0];
        }
    }
    // viimeinen yritys: nimen alku
    $stem = mb_substr($name, 0, 40);
    foreach ($idx['files'] as $jn => $d) {
        if ($stem !== '' && mb_strpos($jn, $stem) === 0) {
            return $d;
        }
    }
    return null;
}

function import_album_for(string $file, bool $foldersAsAlbums, string $defaultAlbum): string
{
    if (!$foldersAsAlbums) {
        return $defaultAlbum;
    }
    $dir = dirname($file);
    if (rtrim($dir, '/') === rtrim(IMPORT_DIR, '/')) {
        return $defaultAlbum;
    }
    $folder = basename($dir);
    $skip = ['takeout', 'google photos', 'google kuvat', 'google foto', 'google fotoattēli'];
    if (in_array(mb_strtolower($folder), $skip, true)
        || preg_match((string) cfg('year_folder_regex', '/^$/'), $folder)
        || preg_match('/^\d{4}(-\d{2})?(-\d{2})?$/', $folder)) {
        return $defaultAlbum;
    }
    $name = takeout_dir_index($dir)['album'] ?? $folder;
    return album_find_or_create((string) $name);
}

function import_move(string $file, string $sub): void
{
    $rel = ltrim(substr($file, strlen(IMPORT_DIR)), '/');
    $dest = IMPORT_DIR . '/' . $sub . '/' . $rel;
    @mkdir(dirname($dest), 0750, true);
    if (is_file($dest)) {
        $dest = preg_replace('/(\.[^.]+)$/', '-' . substr(new_id(2), 0, 4) . '$1', $dest);
    }
    if (!@rename($file, $dest)) {
        @unlink($file);
    }
}

/** Käsittelee seuraavan erän. */
function import_step(bool $foldersAsAlbums, string $defaultAlbum): array
{
    $lock = fopen(DATA_DIR . '/import.lock', 'c');
    if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) {
        return ['ok' => false, 'busy' => true, 'msg' => 'Tuonti on jo käynnissä toisessa välilehdessä.'];
    }
    $start = microtime(true);
    $batch = max(1, (int) cfg('import_batch', 4));
    $scan = import_scan();
    $files = $scan['images'];
    $res = ['ok' => true, 'added' => 0, 'duplicate' => 0, 'linked' => 0, 'updated' => 0, 'error' => 0, 'errors' => [], 'done' => 0];

    foreach ($files as $f) {
        if ($res['done'] >= $batch || (microtime(true) - $start) > 20) {
            break;
        }
        $meta = ['album' => import_album_for($f, $foldersAsAlbums, $defaultAlbum)];
        $side = takeout_sidecar($f);
        if ($side) {
            $ts = (int) ($side['photoTakenTime']['timestamp'] ?? $side['creationTime']['timestamp'] ?? 0);
            if ($ts > 0) {
                $meta['taken'] = $ts;
            }
            if (!empty($side['description']) && is_string($side['description'])) {
                $meta['caption'] = $side['description'];
            }
            // Sijainti: Google Photosin oma (geoData, myös käsin lisätty) tai kuvan EXIF (geoDataExif)
            foreach (['geoData', 'geoDataExif'] as $gk) {
                $g = geo_clean($side[$gk]['latitude'] ?? null, $side[$gk]['longitude'] ?? null);
                if ($g !== null) {
                    $meta['geo'] = $g;
                    break;
                }
            }
        }
        $r = photo_ingest($f, basename($f), $meta);
        if ($r['status'] === 'quota') {             // tila täynnä: lopetetaan, tiedosto jää paikalleen
            $res['quota'] = true;
            $res['msg'] = $r['msg'];
            break;
        }
        $res[$r['status']] = ($res[$r['status']] ?? 0) + 1;
        $res['done']++;
        if ($r['status'] === 'error') {
            $res['errors'][] = ltrim(substr($f, strlen(IMPORT_DIR)), '/') . ': ' . ($r['msg'] ?? '?');
            import_move($f, '_virheet');
        } elseif (cfg('delete_import_sources', true)) {
            @unlink($f);
        } else {
            import_move($f, '_kasitelty');
        }
    }
    $res['remaining'] = max(0, count($files) - $res['done']);
    if ($res['remaining'] === 0 && empty($res['quota'])) {
        import_cleanup_sidecars();
    }
    flock($lock, LOCK_UN);
    fclose($lock);
    return $res;
}

/** Kun kuvat on käsitelty, poistetaan jäljelle jääneet JSONit/HTML:t ja tyhjät kansiot. */
function import_cleanup_sidecars(): void
{
    if (!is_dir(IMPORT_DIR) || !cfg('delete_import_sources', true)) {
        return;
    }
    $it = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator(IMPORT_DIR, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($it as $f) {
        $rel = ltrim(substr($f->getPathname(), strlen(IMPORT_DIR)), '/');
        if ($rel === '.htaccess' || $rel[0] === '_' || $rel[0] === '.') {
            continue;
        }
        if ($f->isFile() && in_array(file_ext($f->getFilename()), ['json', 'html'], true)) {
            @unlink($f->getPathname());
        } elseif ($f->isDir()) {
            @rmdir($f->getPathname());              // onnistuu vain tyhjälle
        }
    }
}

/** Tyhjentää koko import-kansion (paitsi .htaccess). */
function import_clear(): int
{
    $n = 0;
    if (!is_dir(IMPORT_DIR)) {
        return 0;
    }
    $it = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator(IMPORT_DIR, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($it as $f) {
        if ($f->getPathname() === IMPORT_DIR . '/.htaccess') {
            continue;
        }
        if ($f->isDir()) {
            @rmdir($f->getPathname());
        } elseif (@unlink($f->getPathname())) {
            $n++;
        }
    }
    return $n;
}
