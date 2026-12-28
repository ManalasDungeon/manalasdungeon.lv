<?php
/**
 * Vitrupes Pludmale – laikapstākļi
 * Lukee data/laiks.json (scripts/laika_dati.py cronilla kerran tunnissa) ja näyttää sään
 * kolmella kielellä. Jos tiedostoa ei ole tai se on rikki, osio jätetään kokonaan pois.
 * Käyttö sivulla:  <?php include __DIR__ . '/partials/laiks.php'; ?>
 */

$wx_file = __DIR__ . '/../data/laiks.json';
if (!is_readable($wx_file)) { return; }
$wx = json_decode((string) file_get_contents($wx_file), true);
if (!is_array($wx) || empty($wx['current'])) { return; }

// Kieli: vitrupe/lang.php asettaa $lang (lv, en tai fi)
$wl = $lang ?? 'lv';
if (!in_array($wl, ['lv', 'en', 'fi'], true)) { $wl = 'lv'; }

$WT = [
    'lv' => [
        'title' => 'Laikapstākļi Vitrupē', 'chart' => '48 stundas', 'chart_w' => 'Temperatūra un vējš', 'chart_s' => 'Jūras līmenis un viļņi', 'chart_note' => 'Jūras līmenis no modeļa (paisums, gaisa spiediens un vējš) — nav paredzēts navigācijai.', 'now' => 'Tagad', 'wind' => 'Vējš', 'gust' => 'brāzmās',
        'humidity' => 'Mitrums', 'temp' => 'Temperatūra', 'sea' => 'Jūra', 'water' => 'Ūdens', 'water_meas' => 'Ūdens mērījums', 'waves' => 'Viļņi',
        'obs' => 'Novērojums', 'forecast' => 'Prognoze', 'today' => 'Šodien', 'tomorrow' => 'Rīt',
        'updated' => 'Atjaunināts', 'sources' => 'Dati',
        'aurora' => ['title' => 'Ziemeļblāzma šonakt',
            'levels' => ['good' => 'Lielas izredzes! Skaties uz ziemeļiem.', 'possible' => 'Iespējama zemu ziemeļu debesīs.',
                         'camera' => 'Vāja — varbūt redzama tikai kamerā.', 'unlikely' => 'Šonakt maz ticama.'],
            'clouded' => 'Bet mākoņi aizsedz debesis (%d %%).', 'clouds' => 'Mākoņainība %d %%',
            'bright' => 'Gaišās vasaras naktis — ziemeļblāzma nav redzama līdz augustam.',
            'dark' => 'Tumsa', 'kp' => 'Kp līdz'],
        'beach' => 'Šodien pludmalei',
        'bands' => [9 => 'Ideāla pludmales diena', 7 => 'Laba pludmales diena', 4 => 'Pludmalei der, peldei — kā kuram',
                    1 => 'Labāk pastaiga gar jūru', 0 => 'Šodien jūra pieder vējam'],
        'winter' => 'Jūra %s °C — tikai roņiem un ziemas peldētājiem.', 'walk' => 'Bet pastaigai gar krastu — tieši laiks.',
        'reasons' => ['air_cold' => 'vēss gaiss', 'water_cold' => 'auksts ūdens', 'windy' => 'vējains', 'waves' => 'viļņi',
                      'precip' => 'nokrišņi', 'thunder' => 'pērkona negaiss', 'cloudy' => 'mākoņains'],
    ],
    'en' => [
        'title' => 'Weather at Vitrupe', 'chart' => '48 hours', 'chart_w' => 'Temperature and wind', 'chart_s' => 'Sea level and waves', 'chart_note' => 'Sea level from a model (tides, air pressure and wind) — not for navigation.', 'now' => 'Now', 'wind' => 'Wind', 'gust' => 'gusts',
        'humidity' => 'Humidity', 'temp' => 'Temperature', 'sea' => 'Sea', 'water' => 'Water', 'water_meas' => 'Water measured', 'waves' => 'Waves',
        'obs' => 'Observation', 'forecast' => 'Forecast', 'today' => 'Today', 'tomorrow' => 'Tomorrow',
        'updated' => 'Updated', 'sources' => 'Data',
        'aurora' => ['title' => 'Northern lights tonight',
            'levels' => ['good' => 'Good chances! Look north.', 'possible' => 'Possible low on the northern horizon.',
                         'camera' => 'Faint — perhaps only on camera.', 'unlikely' => 'Unlikely tonight.'],
            'clouded' => 'But clouds cover the sky (%d %%).', 'clouds' => 'Cloud cover %d %%',
            'bright' => 'Bright summer nights — no aurora until August.',
            'dark' => 'Dark', 'kp' => 'Kp up to'],
        'beach' => 'Beach day today',
        'bands' => [9 => 'A perfect beach day', 7 => 'A good beach day', 4 => 'Fine for the beach, swimming is up to you',
                    1 => 'Better for a walk by the sea', 0 => 'Today the sea belongs to the wind'],
        'winter' => 'The sea is %s °C — for seals and winter swimmers only.', 'walk' => 'But just right for a walk along the shore.',
        'reasons' => ['air_cold' => 'cool air', 'water_cold' => 'cold water', 'windy' => 'windy', 'waves' => 'waves',
                      'precip' => 'precipitation', 'thunder' => 'thunderstorm', 'cloudy' => 'cloudy'],
    ],
    'fi' => [
        'title' => 'Sää Vitrupessa', 'chart' => '48 tuntia', 'chart_w' => 'Lämpötila ja tuuli', 'chart_s' => 'Merenpinta ja aallot', 'chart_note' => 'Merenpinta mallista (vuorovesi, ilmanpaine ja tuuli) — ei navigointiin.', 'now' => 'Nyt', 'wind' => 'Tuuli', 'gust' => 'puuskissa',
        'humidity' => 'Kosteus', 'temp' => 'Lämpötila', 'sea' => 'Meri', 'water' => 'Vesi', 'water_meas' => 'Veden mittaus', 'waves' => 'Aallot',
        'obs' => 'Havainto', 'forecast' => 'Ennuste', 'today' => 'Tänään', 'tomorrow' => 'Huomenna',
        'updated' => 'Päivitetty', 'sources' => 'Lähteet',
        'aurora' => ['title' => 'Revontulet tänä yönä',
            'levels' => ['good' => 'Hyvät mahdollisuudet! Katso pohjoiseen.', 'possible' => 'Mahdollisia matalalla pohjoistaivaalla.',
                         'camera' => 'Heikkoja — ehkä näkyvät vain kameralla.', 'unlikely' => 'Epätodennäköisiä tänä yönä.'],
            'clouded' => 'Mutta pilvet peittävät taivaan (%d %%).', 'clouds' => 'Pilvisyys %d %%',
            'bright' => 'Valoisat kesäyöt — revontulia ei näy ennen elokuuta.',
            'dark' => 'Pimeää', 'kp' => 'Kp enintään'],
        'beach' => 'Rantapäivä tänään',
        'bands' => [9 => 'Täydellinen rantapäivä', 7 => 'Hyvä rantapäivä', 4 => 'Rannalle kelpaa, uimaan oman harkinnan mukaan',
                    1 => 'Parempi kävelylle meren rannalla', 0 => 'Tänään meri kuuluu tuulelle'],
        'winter' => 'Meri on %s °C — vain hylkeille ja avantouimareille.', 'walk' => 'Mutta rantakävelylle juuri oikea aika.',
        'reasons' => ['air_cold' => 'viileä ilma', 'water_cold' => 'kylmä vesi', 'windy' => 'tuulista', 'waves' => 'aallokkoa',
                      'precip' => 'sadetta', 'thunder' => 'ukkosta', 'cloudy' => 'pilvistä'],
    ],
];
$t = $WT[$wl];

require_once __DIR__ . '/../../includes/laiks_apu.php';
require_once __DIR__ . '/../../includes/saakaavio.php';
require_once __DIR__ . '/../../includes/taivas.php';
$t = array_merge(wx_common_texts($wl), $t);

$cur = $wx['current'];
[$cur_group, $cur_icon] = wx_code($cur['code'] ?? 0);
$obs = $wx['observation'] ?? null;
$sea = $wx['sea'] ?? null;
$days = $wx['forecast'] ?? [];
// Päivät ja kellonajat Latvian ajassa palvelimen aikavyöhykkeestä riippumatta
$wx_tz = new DateTimeZone('Europe/Riga');
$today = (new DateTime('now', $wx_tz))->format('Y-m-d');
$tomorrow = (new DateTime('tomorrow', $wx_tz))->format('Y-m-d');

// Rantapäivän indeksi (laika_dati.py) ja aurinko (lasketaan tässä, ei riipu cronista)
$beach = (isset($wx['beach']) && is_array($wx['beach']) && isset($wx['beach']['score'])) ? $wx['beach'] : null;
$sun = wx_sun(57.62, 24.38, $wx_tz);

// Revontulivahti: näytetään vain, jos yö ei ole jo ohi (data voi olla vanhaa)
$aur = (isset($wx['aurora']) && is_array($wx['aurora']) && isset($wx['aurora']['kp'], $wx['aurora']['end'])) ? $wx['aurora'] : null;
if ($aur) {
    $aur_end = DateTime::createFromFormat('Y-m-d H:i', (string) $aur['end'], $wx_tz);
    if (!$aur_end || $aur_end < new DateTime('now', $wx_tz)) { $aur = null; }
}
if ($aur) {
    $A = $t['aurora'];
    $a_level = in_array($aur['level'] ?? '', ['good', 'possible', 'camera', 'unlikely'], true) ? $aur['level'] : 'unlikely';
    $a_bright = !empty($aur['bright']);
    $a_clouded = !empty($aur['clouded']) && $a_level !== 'unlikely';
    $a_glow = !$a_bright && !$a_clouded && $a_level !== 'unlikely';
    $a_hm = fn($v) => substr((string) $v, 11, 5);
}
if ($beach) {
    $b_score = max(0, min(10, (int) $beach['score']));
    $b_label = '';
    foreach ($t['bands'] as $min => $txt) { if ($b_score >= $min) { $b_label = $txt; break; } }
    // talvella hauska meriteksti, rantakävely jos ei myrskyä
    $b_winter = ($beach['mode'] ?? '') === 'winter' && isset($beach['water_temp']);
    $b_walk = $b_winter && (float) ($cur['wind'] ?? 0) <= 10 && !in_array('thunder', (array) ($beach['reasons'] ?? []), true);
    $b_reasons = array_values(array_filter(array_map(fn($r) => $t['reasons'][$r] ?? null, (array) ($beach['reasons'] ?? []))));
}
?>
<section class="lv-weather reveal" id="laiks" aria-labelledby="lv-weather-title">
  <h2 id="lv-weather-title" class="lv-weather__title"><?= wx_h($t['title']) ?></h2>
  <?= taivas_html($cur, 57.62, 24.38, $wl, 'Vitrupe') ?>

  <?php if ($beach): ?>
  <div class="lv-beach<?= $b_winter ? ' lv-beach--winter' : '' ?>">
    <div class="lv-beach__score">
      <span class="lv-beach__label"><?= wx_h($t['beach']) ?></span>
      <span class="lv-beach__num"><?= $b_score ?><small>/10</small></span>
      <span class="lv-beach__meter" role="img" aria-label="<?= $b_score ?>/10"><?php
        for ($i = 1; $i <= 10; $i++) { echo '<i' . ($i <= $b_score ? ' class="on"' : '') . '></i>'; } ?></span>
    </div>
    <div class="lv-beach__text">
      <?php if ($b_winter): ?>
      <p class="lv-beach__headline"><?= wx_h(sprintf($t['winter'], wx_num($beach['water_temp'], 0, $wl))) ?></p>
      <?php if ($b_walk): ?><p class="lv-beach__sub"><?= wx_h($t['walk']) ?></p><?php endif; ?>
      <?php else: ?>
      <p class="lv-beach__headline"><?= wx_h($b_label) ?></p>
      <?php endif; ?>
      <?php if ($b_reasons): ?><p class="lv-beach__why"><?= wx_h(implode(' · ', $b_reasons)) ?></p><?php endif; ?>
    </div>
  </div>
  <?php endif; ?>

  <?php if ($aur): ?>
  <div class="lv-aurora lv-aurora--<?= wx_h($a_level) ?><?= $a_glow ? ' lv-aurora--glow' : '' ?>">
    <span class="lv-aurora__sky" aria-hidden="true"></span>
    <div class="lv-aurora__body">
      <p class="lv-aurora__title"><?= wx_h($A['title']) ?></p>
      <?php if ($a_bright): ?>
      <p class="lv-aurora__headline"><?= wx_h($A['bright']) ?></p>
      <?php else: ?>
      <p class="lv-aurora__headline"><?= wx_h($A['levels'][$a_level]) ?></p>
      <?php if ($a_clouded): ?><p class="lv-aurora__sub"><?= wx_h(sprintf($A['clouded'], (int) $aur['clouds'])) ?></p><?php endif; ?>
      <p class="lv-aurora__meta">
        <span><?= wx_h($A['kp']) ?> <strong><?= wx_num($aur['kp'], 1, $wl) ?></strong></span>
        <span><?= wx_h($A['dark']) ?> <?= wx_h($a_hm($aur['start'] ?? '')) ?>–<?= wx_h($a_hm($aur['end'])) ?></span>
        <?php if (isset($aur['clouds']) && !$a_clouded): ?><span><?= wx_h(sprintf($A['clouds'], (int) $aur['clouds'])) ?></span><?php endif; ?>
      </p>
      <?php endif; ?>
    </div>
    <span class="lv-aurora__kp" role="img" aria-label="Kp <?= wx_h(wx_num($aur['kp'], 1, $wl)) ?> / 9"><?php
      for ($i = 1; $i <= 9; $i++) { echo '<i class="' . ($i <= round((float) $aur['kp']) ? 'on' : '') . ($i >= 5 ? ' hi' : '') . '"></i>'; } ?></span>
  </div>
  <?php endif; ?>

  <?php if ($sun): ?>
  <p class="lv-sun"><span class="lv-sun__icon" aria-hidden="true">☀</span> <?= wx_h(wx_sun_text($sun, $wl)) ?></p>
  <?php endif; ?>

  <div class="lv-weather__grid">
    <!-- Nyt -->
    <div class="lv-weather__card lv-weather__now">
      <div class="lv-weather__label"><?= wx_h($t['now']) ?></div>
      <div class="lv-weather__icon" aria-hidden="true"><?= $cur_icon ?></div>
      <div class="lv-weather__temp"><?= wx_num($cur['temp'] ?? null, 0, $wl) ?>°C</div>
      <div class="lv-weather__desc"><?= wx_h($t['codes'][$cur_group]) ?></div>
      <div class="lv-weather__small">
        <?= wx_h($t['wind']) ?> <?= wx_h(wx_dir($cur['wind_dir'] ?? null, $t['dirs'])) ?>
        <?= wx_num($cur['wind'] ?? null, 0, $wl) ?> m/s
        (<?= wx_h($t['gust']) ?> <?= wx_num($cur['gust'] ?? null, 0, $wl) ?>)
      </div>
    </div>

    <!-- Meri -->
    <?php if ($sea): ?>
    <div class="lv-weather__card">
      <div class="lv-weather__label"><?= wx_h($t['sea']) ?></div>
      <div class="lv-weather__icon" aria-hidden="true">🌊</div>
      <div class="lv-weather__row"><span><?= wx_h($t['water']) ?></span>
        <strong><?= wx_num($sea['water_temp'] ?? null, 1, $wl) ?> °C</strong></div>
      <div class="lv-weather__row"><span><?= wx_h($t['waves']) ?></span>
        <strong><?= wx_num($sea['wave_height'] ?? null, 1, $wl) ?> m</strong></div>
      <?php if (($sea['water_source'] ?? '') === 'lvgmc' && !empty($sea['water_station'])):   /* mitattu Salacgrīvan meriasemalla, ei malli */ ?>
      <?php $sea_t = DateTime::createFromFormat('Y-m-d H:i', (string) ($sea['water_time'] ?? '')); ?>
      <div class="lv-weather__small"><?= wx_h($t['water_meas']) ?>: <?= wx_h($sea['water_station']) ?><?= $sea_t ? ' ' . wx_h($sea_t->format('H:i')) : '' ?></div>
      <?php endif; ?>
    </div>
    <?php endif; ?>

    <!-- LVĢMC-havainto -->
    <?php if ($obs): ?>
    <div class="lv-weather__card">
      <div class="lv-weather__label"><?= wx_h($t['obs']) ?>: <?= wx_h($obs['station']) ?></div>
      <div class="lv-weather__icon" aria-hidden="true">📡</div>
      <div class="lv-weather__row"><span><?= wx_h($t['temp']) ?></span>
        <strong><?= wx_num($obs['temp'] ?? null, 1, $wl) ?> °C</strong></div>
      <div class="lv-weather__row"><span><?= wx_h($t['wind']) ?></span>
        <strong><?= wx_h(wx_dir($obs['wind_dir'] ?? null, $t['dirs'])) ?>
          <?= wx_num($obs['wind'] ?? null, 1, $wl) ?> m/s</strong></div>
      <div class="lv-weather__row"><span><?= wx_h($t['humidity']) ?></span>
        <strong><?= wx_num($obs['humidity'] ?? null, 0, $wl) ?> %</strong></div>
      <?php if (!empty($obs['time']) && ($ot = DateTime::createFromFormat('Y-m-d H:i', $obs['time']))): ?>
      <div class="lv-weather__small"><?= wx_h($ot->format('d.m.Y H:i')) ?></div>
      <?php endif; ?>
    </div>
    <?php endif; ?>
  </div>

  <!-- Ennuste -->
  <?php if ($days): ?>
  <h3 class="lv-weather__sub"><?= wx_h($t['forecast']) ?></h3>
  <div class="lv-weather__days">
    <?php foreach ($days as $d):
      [$g, $icon] = wx_code($d['code'] ?? 0);
      $name = $d['date'] === $today ? $t['today']
            : ($d['date'] === $tomorrow ? $t['tomorrow']
            : $t['days'][(int) (new DateTime($d['date'], $wx_tz))->format('w')]); ?>
      <div class="lv-weather__day">
        <div class="lv-weather__dayname"><?= wx_h($name) ?></div>
        <div class="lv-weather__icon" aria-hidden="true"><?= $icon ?></div>
        <div class="lv-weather__desc"><?= wx_h($t['codes'][$g]) ?></div>
        <div><strong><?= wx_num($d['tmax'] ?? null, 0, $wl) ?>°</strong>
          / <?= wx_num($d['tmin'] ?? null, 0, $wl) ?>°</div>
        <div class="lv-weather__small"><?= wx_h($t['wind']) ?> <?= wx_num($d['wind'] ?? null, 0, $wl) ?> m/s
          · <?= wx_num($d['precip'] ?? null, 1, $wl) ?> mm</div>
      </div>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>

  <?php $sk_w = is_array($wx['hourly'] ?? null) ? sk_saa($wx['hourly'], $wl, 'vitrupe') : '';
        $sk_m = is_array($wx['sea_hourly'] ?? null) ? sk_meri($wx['sea_hourly'], $wl, 'vitrupe-sea') : ''; ?>
  <?php if ($sk_w !== '' || $sk_m !== ''): ?>
  <h3 class="lv-weather__sub"><?= wx_h($t['chart']) ?></h3>
  <div class="lv-charts">
    <?php if ($sk_w !== ''): ?><div class="lv-chart"><h4 class="lv-chart__title"><?= wx_h($t['chart_w']) ?></h4><?= $sk_w ?></div><?php endif; ?>
    <?php if ($sk_m !== ''): ?><div class="lv-chart"><h4 class="lv-chart__title"><?= wx_h($t['chart_s']) ?></h4><?= $sk_m ?>
      <p class="sk-cap"><?= wx_h($t['chart_note']) ?></p></div><?php endif; ?>
  </div>
  <?php endif; ?>

  <?php $wx_kartta = ['lv' => ['Vitrupe un Vidzeme dzīvajā kartē', ''], 'en' => ['Vitrupe and Vidzeme on a living map', '?lang=en'], 'fi' => ['Vitrupe ja Vidzeme elävällä kartalla', '?lang=fi']][$wl] ?? ['Vitrupe un Vidzeme dzīvajā kartē', '']; ?>
  <p class="lv-weather__kartta"><a href="https://xn--mansviets-7bbf.lv/karte<?= $wx_kartta[1] ?>"><span aria-hidden="true">◉</span> <?= wx_h($wx_kartta[0]) ?> <span aria-hidden="true">→</span></a></p>

  <p class="lv-weather__src">
    <?= wx_h($t['sources']) ?>:
    <a href="https://data.gov.lv/dati/lv/dataset/hidrometeorologiskie-noverojumi" rel="noopener" target="_blank">LVĢMC</a> (CC0),
    <a href="https://open-meteo.com/" rel="noopener" target="_blank">Open-Meteo.com</a> (CC BY 4.0),
    <a href="https://www.swpc.noaa.gov/" rel="noopener" target="_blank">NOAA SWPC</a>
    <?php if (!empty($wx['updated'])): ?>
      <?php $wx_upd = (new DateTime($wx['updated']))->setTimezone($wx_tz); /* datetime: valvonta tarkistaa datan iän */ ?>
      · <?= wx_h($t['updated']) ?> <time class="laiks__atjaunots" datetime="<?= wx_h($wx_upd->format(DATE_ATOM)) ?>"><?= wx_h($wx_upd->format('d.m.Y H:i')) ?></time>
    <?php endif; ?>
  </p>
</section>
