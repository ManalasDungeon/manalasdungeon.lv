<?php
declare(strict_types=1);

/*
 * Kuvankäsittely: pikkukuva (t), suuri näyttökuva (l) ja alkuperäinen (o).
 * Käyttää Imagickia, jos se on asennettu (tukee myös HEIC, jos libheif löytyy), muuten GD:tä.
 * Näyttökuvista poistetaan EXIF (myös GPS-sijainti).
 */

const IMG_EXTS   = ['jpg', 'jpeg', 'png', 'webp', 'gif', 'heic', 'heif', 'avif'];
const VIDEO_EXTS = ['mp4', 'mov', 'm4v', '3gp', 'avi', 'mkv', 'webm', 'mts', 'mpg'];

function img_backend(): string
{
    return (extension_loaded('imagick') && class_exists('Imagick')) ? 'imagick' : 'gd';
}

function img_webp_ok(): bool
{
    if (img_backend() === 'imagick') {
        return count(\Imagick::queryFormats('WEBP')) > 0;
    }
    return function_exists('imagewebp');
}

function img_heic_ok(): bool
{
    return img_backend() === 'imagick' && count(\Imagick::queryFormats('HEIC')) > 0;
}

function file_ext(string $name): string
{
    return strtolower(pathinfo($name, PATHINFO_EXTENSION));
}

function img_is_candidate(string $name): bool
{
    return in_array(file_ext($name), IMG_EXTS, true);
}

function is_video(string $name): bool
{
    return in_array(file_ext($name), VIDEO_EXTS, true);
}

/**
 * Lisää kuvan galleriaan.
 * $meta: album, caption, taken (luotettava aikaleima, esim. Takeout), fallback_taken
 * @return array{status:string, id?:string, msg?:string}
 *         status: added | duplicate | linked | error
 */
function photo_ingest(string $src, string $origName, array $meta = []): array
{
    @ini_set('memory_limit', '512M');
    @set_time_limit(180);

    if (!is_file($src) || filesize($src) === 0) {
        return ['status' => 'error', 'msg' => 'Tyhjä tai puuttuva tiedosto'];
    }
    // tilaraja: arvioidaan tarve (näyttökuvat ~1 Mt + alkuperäinen, jos säilytetään)
    $need = 1048576 + (cfg('keep_originals', true) ? (int) filesize($src) : 0);
    if (media_used_bytes() + $need > media_quota_bytes()) {
        return ['status' => 'quota', 'msg' => 'Kuvavaraston raja (' . cfg('media_quota_gb', 10) . ' Gt) on täynnä'];
    }
    $hash = sha1_file($src);
    $albumId = (string) ($meta['album'] ?? '');

    // Sijainti ja kamera: Takeoutin JSON (meta['geo']) ensin, muuten kuvan EXIF
    $exif = img_exif_meta($src);
    $meta['geo'] = $meta['geo'] ?? ($exif['geo'] ?? null);
    $meta['camera'] = $meta['camera'] ?? ($exif['camera'] ?? null);

    $dup = photo_find_by_hash($hash);
    if ($dup) {
        return photo_handle_duplicate($dup, $albumId, $meta);
    }

    $id = new_id(6);
    $outExt = img_webp_ok() ? 'webp' : 'jpg';
    $rec = ['id' => $id, 'ext' => $outExt];
    $lPath = media_path($rec, 'l');
    $tPath = media_path($rec, 't');
    foreach ([$lPath, $tPath] as $p) {
        if (!is_dir(dirname($p)) && !@mkdir(dirname($p), 0755, true)) {
            return ['status' => 'error', 'msg' => 'media/-kansioon ei voi kirjoittaa'];
        }
    }

    try {
        $r = null;
        $err = null;
        if (img_backend() === 'imagick') {
            try {
                $r = img_render_imagick($src, $origName, $lPath, $tPath, $outExt);
            } catch (Throwable $e) {
                $err = $e;
            }
        }
        if ($r === null) {
            if ($err && !@getimagesize($src)) {
                throw $err;
            }
            $r = img_render_gd($src, $lPath, $tPath, $outExt);
        }
    } catch (Throwable $e) {
        @unlink($lPath);
        @unlink($tPath);
        @rmdir(dirname($lPath));
        @rmdir(dirname($tPath));
        $msg = $e->getMessage();
        if (in_array(file_ext($origName), ['heic', 'heif'], true) && !img_heic_ok()) {
            $msg = 'HEIC-muotoa ei voi käsitellä tällä palvelimella (vaatii Imagick + HEIC-tuen). Muunna JPEG:ksi.';
        }
        return ['status' => 'error', 'msg' => $msg];
    }

    // alkuperäinen talteen
    $oext = file_ext($origName);
    if (!in_array($oext, IMG_EXTS, true)) {
        $oext = $r['type'] ?? 'jpg';
    }
    $oext = $oext === 'jpeg' ? 'jpg' : $oext;
    if (cfg('keep_originals', true)) {
        $oPath = media_path(['id' => $id, 'oext' => $oext], 'o');
        @mkdir(dirname($oPath), 0755, true);
        if (!@copy($src, $oPath)) {
            $oext = '';
        }
    } else {
        $oext = '';
    }

    // kuvausaika: Takeout-JSON > EXIF > selaimen lastModified > tiedoston aika
    $tsrc = 3;
    $taken = $meta['taken'] ?? null;
    if (!$taken) {
        $tsrc = 2;
        $taken = img_exif_taken($src);
    }
    if (!$taken) {
        $tsrc = 1;
        $taken = $meta['fallback_taken'] ?? null;
    }
    if (!$taken) {
        $tsrc = 0;
        $taken = @filemtime($src) ?: time();
    }

    $record = [
        'id'      => $id,
        'hash'    => $hash,
        'album'   => $albumId,
        'caption' => mb_substr(trim((string) ($meta['caption'] ?? '')), 0, 500),
        'taken'   => (int) $taken,
        'tsrc'    => $tsrc,
        'w'       => $r['lw'], 'h' => $r['lh'],
        'tw'      => $r['tw'], 'th' => $r['th'],
        'ow'      => $r['W'],  'oh' => $r['H'],
        'color'   => $r['color'],
        'ext'     => $outExt,
        'oext'    => $oext,
        'name'    => mb_substr(basename($origName), 0, 200),
        'camera'  => (string) ($meta['camera'] ?? ''),
        'geo'     => $meta['geo'] ?? null,
        'added'   => time(),
        'bytes'   => (int) filesize($lPath) + (int) filesize($tPath)
                     + ($oext !== '' ? (int) @filesize(media_path(['id' => $id, 'oext' => $oext], 'o')) : 0),
    ];

    $res = store_update('photos', function (array &$ps) use ($record) {
        foreach ($ps as $p) {                       // uudelleentarkistus lukon sisällä
            if (($p['hash'] ?? '') === $record['hash']) {
                return $p;
            }
        }
        $ps[$record['id']] = $record;
        return null;
    });
    if ($res !== null) {                            // rinnakkainen käsittely ehti ensin
        photo_delete_files($record);
        return photo_handle_duplicate($res, $albumId, $meta);
    }
    return ['status' => 'added', 'id' => $id];
}

function photo_handle_duplicate(array $dup, string $albumId, array $meta = []): array
{
    // Sama kuva löytyi uudelleen (esim. Takeoutin vuosikansio + albumikansio):
    // liitetään albumiin ja täydennetään puuttuvat tiedot.
    $status = store_update('photos', function (array &$ps) use ($dup, $albumId, $meta) {
        $id = $dup['id'];
        if (!isset($ps[$id])) {
            return 'duplicate';
        }
        $p = &$ps[$id];
        $status = 'duplicate';
        if ($albumId !== '' && ($p['album'] ?? '') === '') {
            $p['album'] = $albumId;
            $status = 'linked';
        }
        if (($p['caption'] ?? '') === '' && !empty($meta['caption'])) {
            $p['caption'] = mb_substr(trim((string) $meta['caption']), 0, 500);
        }
        if (!empty($meta['taken']) && (int) ($p['tsrc'] ?? 0) < 3) {
            $p['taken'] = (int) $meta['taken'];
            $p['tsrc'] = 3;
        }
        // Tietojen päivitysajo: sama Takeout tuodaan uudelleen -> puuttuva sijainti ja kamera täydentyvät
        if (empty($p['geo']) && !empty($meta['geo'])) {
            $p['geo'] = $meta['geo'];
            $status = $status === 'linked' ? 'linked' : 'updated';
        }
        if (($p['camera'] ?? '') === '' && !empty($meta['camera'])) {
            $p['camera'] = (string) $meta['camera'];
            $status = $status === 'linked' ? 'linked' : 'updated';
        }
        return $status;
    });
    return ['status' => $status, 'id' => $dup['id']];
}

function img_targets(int $W, int $H): array
{
    $max = max(320, (int) cfg('large_max', 2048));
    $s = min(1.0, $max / max($W, $H));
    $lw = max(1, (int) round($W * $s));
    $lh = max(1, (int) round($H * $s));
    $th = min(max(120, (int) cfg('thumb_height', 480)), $lh);
    $tw = max(1, (int) round($lw * $th / $lh));
    if ($tw > 1600) {                               // hyvin leveät panoraamat
        $tw = 1600;
        $th = max(1, (int) round($lh * 1600 / $lw));
    }
    return [$lw, $lh, $tw, $th];
}

/**
 * Sijainti ja kamera kuvan EXIF-tiedoista (luetaan alkuperäisestä ennen kuin näyttökuvista poistetaan EXIF).
 * Sijainti pyöristetään 3 desimaaliin (~100 m) ja tallennetaan vain data/photos.json-tiedostoon,
 * joka on estetty selaimelta. Julkisiin kuviin sitä ei kirjoiteta.
 * @return array{geo?: array{0: float, 1: float}, camera?: string}
 */
function img_exif_meta(string $src): array
{
    if (!function_exists('exif_read_data')) {
        return [];
    }
    $e = @exif_read_data($src);
    if (!is_array($e)) {
        return [];
    }
    $out = [];
    $camera = camera_name((string) ($e['Make'] ?? ''), (string) ($e['Model'] ?? ''));
    if ($camera !== '') {
        $out['camera'] = $camera;
    }
    $lat = gps_coord($e['GPSLatitude'] ?? null, (string) ($e['GPSLatitudeRef'] ?? 'N'));
    $lon = gps_coord($e['GPSLongitude'] ?? null, (string) ($e['GPSLongitudeRef'] ?? 'E'));
    if (($g = geo_clean($lat, $lon)) !== null) {
        $out['geo'] = $g;
    }
    return $out;
}

/** Kameran nimi valmistajasta ja mallista: "Canon" + "Canon EOS 80D" -> "Canon EOS 80D". Outoja merkkejä ei hyväksytä. */
function camera_name(string $make, string $model): string
{
    $make = trim($make);
    $model = trim($model);
    if ($make !== '' && $model !== '' && stripos($model, (string) strtok($make, ' ')) === 0) {
        $make = '';
    }
    $camera = trim((string) preg_replace('/\s+/', ' ', $make . ' ' . $model));
    if ($camera === '' || !preg_match('/^[\p{L}\p{N} .,\-_()\/+]+$/u', $camera)) {
        return '';
    }
    return mb_substr($camera, 0, 60);
}

/** EXIF-muodon [aste, minuutti, sekunti] ("60/1", "12/1", "3456/100") desimaaliasteiksi. */
function gps_coord($dms, string $ref): ?float
{
    if (!is_array($dms) || count($dms) < 2) {
        return null;
    }
    $f = static function ($r): ?float {
        if (is_numeric($r)) {
            return (float) $r;
        }
        if (is_string($r) && preg_match('#^(-?\d+(?:\.\d+)?)/(\d+(?:\.\d+)?)$#', $r, $m) && (float) $m[2] != 0.0) {
            return (float) $m[1] / (float) $m[2];
        }
        return null;
    };
    $d = $f($dms[0]); $m = $f($dms[1]); $s = isset($dms[2]) ? $f($dms[2]) : 0.0;
    if ($d === null || $m === null || $s === null) {
        return null;
    }
    $v = $d + $m / 60 + $s / 3600;
    return in_array(strtoupper($ref), ['S', 'W'], true) ? -$v : $v;
}

/** Kelvollinen sijainti pyöristettynä 3 desimaaliin; 0,0 (puuttuva) ja rajojen ylitykset hylätään. */
function geo_clean($lat, $lon): ?array
{
    if (!is_numeric($lat) || !is_numeric($lon)) {
        return null;
    }
    $lat = round((float) $lat, 3);
    $lon = round((float) $lon, 3);
    if (abs($lat) > 90 || abs($lon) > 180 || ($lat == 0.0 && $lon == 0.0)) {
        return null;
    }
    return [$lat, $lon];
}

function img_exif_taken(string $src): ?int
{
    if (!function_exists('exif_read_data')) {
        return null;
    }
    $e = @exif_read_data($src);
    if (!is_array($e)) {
        return null;
    }
    foreach (['DateTimeOriginal', 'DateTimeDigitized', 'DateTime'] as $k) {
        if (!empty($e[$k]) && is_string($e[$k])) {
            $dt = DateTime::createFromFormat('Y:m:d H:i:s', trim(substr($e[$k], 0, 19)));
            if ($dt && (int) $dt->format('Y') > 1900) {
                return $dt->getTimestamp();
            }
        }
    }
    return null;
}

/* ---------- GD ---------- */

function img_render_gd(string $src, string $lPath, string $tPath, string $outExt): array
{
    $info = @getimagesize($src);
    if (!$info) {
        throw new RuntimeException('Tiedostomuotoa ei tunnistettu');
    }
    if ($info[0] * $info[1] > 80000000) {
        throw new RuntimeException('Kuva on liian suuri GD:lle (yli 80 Mpx)');
    }
    switch ($info[2]) {
        case IMAGETYPE_JPEG: $im = @imagecreatefromjpeg($src); $type = 'jpg'; break;
        case IMAGETYPE_PNG:  $im = @imagecreatefrompng($src);  $type = 'png'; break;
        case IMAGETYPE_GIF:  $im = @imagecreatefromgif($src);  $type = 'gif'; break;
        case IMAGETYPE_WEBP:
            if (!function_exists('imagecreatefromwebp')) {
                throw new RuntimeException('Palvelimen GD ei lue WebP-kuvia');
            }
            $im = @imagecreatefromwebp($src); $type = 'webp'; break;
        default:
            throw new RuntimeException('Tiedostomuotoa ei tueta (' . ($info['mime'] ?? '?') . ')');
    }
    if (!$im) {
        throw new RuntimeException('Kuvan avaaminen epäonnistui (vioittunut tiedosto?)');
    }
    if ($type === 'jpg' && function_exists('exif_read_data')) {
        $exif = @exif_read_data($src);
        $im = gd_orient($im, (int) ($exif['Orientation'] ?? 1));
    }
    $W = imagesx($im);
    $H = imagesy($im);
    [$lw, $lh, $tw, $th] = img_targets($W, $H);

    $large = gd_resize($im, $lw, $lh);
    unset($im);
    gd_write($large, $lPath, $outExt);
    $thumb = gd_resize($large, $tw, $th);
    unset($large);
    gd_write($thumb, $tPath, $outExt);

    $px = imagecreatetruecolor(1, 1);
    imagecopyresampled($px, $thumb, 0, 0, 0, 0, 1, 1, imagesx($thumb), imagesy($thumb));
    $c = imagecolorat($px, 0, 0);
    $color = sprintf('#%02x%02x%02x', ($c >> 16) & 255, ($c >> 8) & 255, $c & 255);

    return compact('W', 'H', 'lw', 'lh', 'tw', 'th', 'color', 'type');
}

function gd_orient($im, int $o)
{
    switch ($o) {
        case 2: imageflip($im, IMG_FLIP_HORIZONTAL); break;
        case 3: $im = imagerotate($im, 180, 0); break;
        case 4: imageflip($im, IMG_FLIP_VERTICAL); break;
        case 5: imageflip($im, IMG_FLIP_HORIZONTAL); $im = imagerotate($im, 90, 0); break;
        case 6: $im = imagerotate($im, -90, 0); break;
        case 7: imageflip($im, IMG_FLIP_HORIZONTAL); $im = imagerotate($im, -90, 0); break;
        case 8: $im = imagerotate($im, 90, 0); break;
    }
    return $im;
}

function gd_resize($im, int $w, int $h)
{
    $d = imagecreatetruecolor($w, $h);
    imagealphablending($d, false);
    imagesavealpha($d, true);
    imagefilledrectangle($d, 0, 0, $w, $h, imagecolorallocatealpha($d, 0, 0, 0, 127));
    imagecopyresampled($d, $im, 0, 0, 0, 0, $w, $h, imagesx($im), imagesy($im));
    return $d;
}

function gd_write($im, string $path, string $ext): void
{
    if ($ext === 'webp') {
        $ok = imagewebp($im, $path, (int) cfg('webp_quality', 80));
    } else {
        $w = imagesx($im);
        $h = imagesy($im);
        $bg = imagecreatetruecolor($w, $h);
        imagefilledrectangle($bg, 0, 0, $w, $h, imagecolorallocate($bg, 255, 255, 255));
        imagealphablending($bg, true);
        imagecopy($bg, $im, 0, 0, 0, 0, $w, $h);
        imageinterlace($bg, true);
        $ok = imagejpeg($bg, $path, (int) cfg('jpeg_quality', 85));
    }
    if (!$ok) {
        throw new RuntimeException('Kuvan tallennus epäonnistui');
    }
}

/* ---------- Imagick ---------- */

function img_render_imagick(string $src, string $origName, string $lPath, string $tPath, string $outExt): array
{
    $im = new \Imagick();
    $im->readImageBlob((string) file_get_contents($src), basename($origName));
    if ($im->getNumberImages() > 1) {
        $im->setIteratorIndex(0);
        $im = $im->getImage();
    }
    $type = strtolower((string) $im->getImageFormat());
    $type = $type === 'jpeg' ? 'jpg' : $type;

    switch ($im->getImageOrientation()) {
        case \Imagick::ORIENTATION_TOPRIGHT:    $im->flopImage(); break;
        case \Imagick::ORIENTATION_BOTTOMRIGHT: $im->rotateImage('#000', 180); break;
        case \Imagick::ORIENTATION_BOTTOMLEFT:  $im->flipImage(); break;
        case \Imagick::ORIENTATION_LEFTTOP:     $im->transposeImage(); break;
        case \Imagick::ORIENTATION_RIGHTTOP:    $im->rotateImage('#000', 90); break;
        case \Imagick::ORIENTATION_RIGHTBOTTOM: $im->transverseImage(); break;
        case \Imagick::ORIENTATION_LEFTBOTTOM:  $im->rotateImage('#000', 270); break;
    }
    $im->setImageOrientation(\Imagick::ORIENTATION_TOPLEFT);
    if ($im->getImageColorspace() === \Imagick::COLORSPACE_CMYK) {
        $im->transformImageColorspace(\Imagick::COLORSPACE_SRGB);
    }

    $W = $im->getImageWidth();
    $H = $im->getImageHeight();
    [$lw, $lh, $tw, $th] = img_targets($W, $H);

    $l = clone $im;
    $im->clear();
    $l->resizeImage($lw, $lh, \Imagick::FILTER_LANCZOS, 1);
    $l->stripImage();
    imk_write($l, $lPath, $outExt);

    $t = clone $l;
    $l->clear();
    $t->resizeImage($tw, $th, \Imagick::FILTER_LANCZOS, 1);
    imk_write($t, $tPath, $outExt);

    $t->resizeImage(1, 1, \Imagick::FILTER_BOX, 1);
    $c = $t->getImagePixelColor(0, 0)->getColor();
    $color = sprintf('#%02x%02x%02x', $c['r'], $c['g'], $c['b']);
    $t->clear();

    return compact('W', 'H', 'lw', 'lh', 'tw', 'th', 'color', 'type');
}

function imk_write(\Imagick $im, string $path, string $ext): void
{
    if ($ext === 'webp') {
        $im->setImageFormat('webp');
        $im->setImageCompressionQuality((int) cfg('webp_quality', 80));
        $out = $im;
    } else {
        $im->setImageBackgroundColor('white');
        $out = $im->mergeImageLayers(\Imagick::LAYERMETHOD_FLATTEN);
        $out->setImageFormat('jpeg');
        $out->setInterlaceScheme(\Imagick::INTERLACE_PLANE);
        $out->setImageCompressionQuality((int) cfg('jpeg_quality', 85));
    }
    if (!$out->writeImage($path)) {
        throw new RuntimeException('Kuvan tallennus epäonnistui');
    }
}
