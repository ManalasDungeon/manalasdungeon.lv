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
        'title' => 'Laikapstākļi Vitrupē', 'now' => 'Tagad', 'wind' => 'Vējš', 'gust' => 'brāzmās',
        'humidity' => 'Mitrums', 'temp' => 'Temperatūra', 'sea' => 'Jūra', 'water' => 'Ūdens', 'waves' => 'Viļņi',
        'obs' => 'Novērojums', 'forecast' => 'Prognoze', 'today' => 'Šodien', 'tomorrow' => 'Rīt',
        'updated' => 'Atjaunināts', 'sources' => 'Dati',
        'days' => ['Sv', 'Pr', 'Ot', 'Tr', 'Ce', 'Pk', 'Se'],
        'dirs' => ['Z', 'ZA', 'A', 'DA', 'D', 'DR', 'R', 'ZR'],
        'codes' => ['clear' => 'Skaidrs', 'partly' => 'Daļēji mākoņains', 'overcast' => 'Apmācies',
            'fog' => 'Migla', 'drizzle' => 'Smidzina', 'rain' => 'Lietus', 'snow' => 'Sniegs',
            'thunder' => 'Pērkona negaiss'],
    ],
    'en' => [
        'title' => 'Weather at Vitrupe', 'now' => 'Now', 'wind' => 'Wind', 'gust' => 'gusts',
        'humidity' => 'Humidity', 'temp' => 'Temperature', 'sea' => 'Sea', 'water' => 'Water', 'waves' => 'Waves',
        'obs' => 'Observation', 'forecast' => 'Forecast', 'today' => 'Today', 'tomorrow' => 'Tomorrow',
        'updated' => 'Updated', 'sources' => 'Data',
        'days' => ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'],
        'dirs' => ['N', 'NE', 'E', 'SE', 'S', 'SW', 'W', 'NW'],
        'codes' => ['clear' => 'Clear', 'partly' => 'Partly cloudy', 'overcast' => 'Overcast',
            'fog' => 'Fog', 'drizzle' => 'Drizzle', 'rain' => 'Rain', 'snow' => 'Snow',
            'thunder' => 'Thunderstorm'],
    ],
    'fi' => [
        'title' => 'Sää Vitrupessa', 'now' => 'Nyt', 'wind' => 'Tuuli', 'gust' => 'puuskissa',
        'humidity' => 'Kosteus', 'temp' => 'Lämpötila', 'sea' => 'Meri', 'water' => 'Vesi', 'waves' => 'Aallot',
        'obs' => 'Havainto', 'forecast' => 'Ennuste', 'today' => 'Tänään', 'tomorrow' => 'Huomenna',
        'updated' => 'Päivitetty', 'sources' => 'Lähteet',
        'days' => ['Su', 'Ma', 'Ti', 'Ke', 'To', 'Pe', 'La'],
        'dirs' => ['P', 'KO', 'I', 'KA', 'E', 'LO', 'L', 'LU'],
        'codes' => ['clear' => 'Selkeää', 'partly' => 'Puolipilvistä', 'overcast' => 'Pilvistä',
            'fog' => 'Sumua', 'drizzle' => 'Tihkusadetta', 'rain' => 'Sadetta', 'snow' => 'Lunta',
            'thunder' => 'Ukkosta'],
    ],
];
$t = $WT[$wl];

if (!function_exists('wx_h')) {
    function wx_h($s) { return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'); }

    /** Numero kielen desimaalierottimella, null -> — */
    function wx_num($v, $dec, $lang) {
        if ($v === null || $v === '') { return '—'; }
        $s = number_format((float) $v, $dec, '.', '');
        if ($s === '-0' || $s === '-0.0') { $s = ltrim($s, '-'); }
        return $lang === 'en' ? $s : str_replace('.', ',', $s);
    }

    /** WMO-säätila -> [ryhmä, emoji] */
    function wx_code($c) {
        $c = (int) $c;
        if ($c === 0) return ['clear', '☀️'];
        if ($c <= 2) return ['partly', '⛅'];
        if ($c === 3) return ['overcast', '☁️'];
        if ($c <= 48) return ['fog', '🌫️'];
        if ($c <= 57) return ['drizzle', '🌦️'];
        if ($c <= 67 || ($c >= 80 && $c <= 82)) return ['rain', '🌧️'];
        if ($c <= 77 || $c === 85 || $c === 86) return ['snow', '🌨️'];
        return ['thunder', '⛈️'];
    }

    /** Asteet -> ilmansuunta (8 suuntaa) */
    function wx_dir($deg, $dirs) {
        if ($deg === null) { return ''; }
        return $dirs[(int) round(fmod((float) $deg, 360) / 45) % 8];
    }
}

$cur = $wx['current'];
[$cur_group, $cur_icon] = wx_code($cur['code'] ?? 0);
$obs = $wx['observation'] ?? null;
$sea = $wx['sea'] ?? null;
$days = $wx['forecast'] ?? [];
// Päivät ja kellonajat Latvian ajassa palvelimen aikavyöhykkeestä riippumatta
$wx_tz = new DateTimeZone('Europe/Riga');
$today = (new DateTime('now', $wx_tz))->format('Y-m-d');
$tomorrow = (new DateTime('tomorrow', $wx_tz))->format('Y-m-d');
?>
<section class="lv-weather reveal" aria-labelledby="lv-weather-title">
  <h2 id="lv-weather-title" class="lv-weather__title"><?= wx_h($t['title']) ?></h2>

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

  <p class="lv-weather__src">
    <?= wx_h($t['sources']) ?>:
    <a href="https://data.gov.lv/dati/lv/dataset/hidrometeorologiskie-noverojumi" rel="noopener" target="_blank">LVĢMC</a> (CC0),
    <a href="https://open-meteo.com/" rel="noopener" target="_blank">Open-Meteo.com</a> (CC BY 4.0)
    <?php if (!empty($wx['updated'])): ?>
      <?php $wx_upd = (new DateTime($wx['updated']))->setTimezone($wx_tz); /* datetime: valvonta tarkistaa datan iän */ ?>
      · <?= wx_h($t['updated']) ?> <time class="laiks__atjaunots" datetime="<?= wx_h($wx_upd->format(DATE_ATOM)) ?>"><?= wx_h($wx_upd->format('d.m.Y H:i')) ?></time>
    <?php endif; ?>
  </p>
</section>
