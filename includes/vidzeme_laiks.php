<?php
/**
 * Vidzeme-sivun sääosio: Salacgrīva, Limbaži, Cēsis ja Valmiera.
 * Lukee vitrupe/data/vidzeme.json (scripts/laika_dati.py cronilla kerran tunnissa, samassa ajossa
 * kuin Vitrupen sää). Jos tiedostoa ei ole tai se on rikki, osio jätetään kokonaan pois.
 * Käyttö:  <?php include __DIR__ . '/includes/vidzeme_laiks.php'; ?>   ($lang asetettu)
 */

$vw_file = dirname(__DIR__) . '/vitrupe/data/vidzeme.json';
if (!is_readable($vw_file)) { return; }
$vw = json_decode((string) file_get_contents($vw_file), true);
if (!is_array($vw) || empty($vw['towns']) || !is_array($vw['towns'])) { return; }

require_once __DIR__ . '/laiks_apu.php';

$vl = (isset($lang) && in_array($lang, ['lv', 'en', 'fi'], true)) ? $lang : 'lv';
$VT = [
    'lv' => ['title' => 'Laikapstākļi Vidzemē', 'wind' => 'Vējš', 'obs' => 'Novērojums', 'today' => 'Šodien',
             'updated' => 'Atjaunināts', 'sources' => 'Dati', 'model' => 'prognozes modelis',
             'forecast' => '3 dienu prognoze'],
    'en' => ['title' => 'Weather in Vidzeme', 'wind' => 'Wind', 'obs' => 'Observed', 'today' => 'Today',
             'updated' => 'Updated', 'sources' => 'Data', 'model' => 'forecast model',
             'forecast' => '3-day forecast'],
    'fi' => ['title' => 'Sää Vidzemessä', 'wind' => 'Tuuli', 'obs' => 'Havainto', 'today' => 'Tänään',
             'updated' => 'Päivitetty', 'sources' => 'Lähteet', 'model' => 'ennustemalli',
             'forecast' => '3 päivän ennuste'],
];
$vt = array_merge(wx_common_texts($vl), $VT[$vl]);
$vw_tz = new DateTimeZone('Europe/Riga');
$vw_today = (new DateTime('now', $vw_tz))->format('Y-m-d');
?>
<section class="vz-weather" aria-labelledby="vz-weather-title">
    <h2 class="vz-novads__title" id="vz-weather-title"><?= wx_h($vt['title']) ?></h2>
    <div class="vz-wx-grid">
        <?php foreach ($vw['towns'] as $town):
            if (empty($town['current']) || !is_array($town['current'])) { continue; }
            $c = $town['current'];
            [$grp, $icon] = wx_code($c['code'] ?? 0);
            $o = (isset($town['observation']) && is_array($town['observation'])) ? $town['observation'] : null;
        ?>
        <article class="vz-wx">
            <h3 class="vz-wx__town"><?= wx_h($town['name'] ?? '') ?></h3>
            <div class="vz-wx__now">
                <span class="vz-wx__icon" aria-hidden="true"><?= $icon ?></span>
                <span class="vz-wx__temp"><?= wx_num($c['temp'] ?? null, 0, $vl) ?>°C</span>
            </div>
            <p class="vz-wx__desc"><?= wx_h($vt['codes'][$grp]) ?></p>
            <p class="vz-wx__wind"><?= wx_h($vt['wind']) ?> <?= wx_h(wx_dir($c['wind_dir'] ?? null, $vt['dirs'])) ?>
                <?= wx_num($c['wind'] ?? null, 0, $vl) ?> m/s</p>
            <?php if ($o && isset($o['temp'])): ?>
            <p class="vz-wx__obs"><?= wx_h($vt['obs']) ?> (<?= wx_h($o['station'] ?? '') ?>):
                <strong><?= wx_num($o['temp'], 1, $vl) ?> °C</strong></p>
            <?php endif; ?>
            <?php
            // Menneet päivät pois (data voi olla edelliseltä päivältä), enintään 3 päivää
            $vw_days = array_slice(array_values(array_filter(is_array($town['forecast'] ?? null) ? $town['forecast'] : [],
                fn($d) => is_array($d) && (string) ($d['date'] ?? '') >= $vw_today)), 0, 3);
            ?>
            <?php if ($vw_days): ?>
            <ol class="vz-wx__days" aria-label="<?= wx_h($vt['forecast']) ?>">
                <?php foreach ($vw_days as $d):
                    [$dg, $di] = wx_code($d['code'] ?? 0);
                    $dt = DateTime::createFromFormat('!Y-m-d', (string) ($d['date'] ?? ''), $vw_tz);
                    $lbl = !$dt ? '' : ($dt->format('Y-m-d') === $vw_today ? $vt['today'] : $vt['days'][(int) $dt->format('w')]);
                ?>
                <li>
                    <span class="vz-wx__day"><?= wx_h($lbl) ?></span>
                    <span class="vz-wx__dicon" role="img" aria-label="<?= wx_h($vt['codes'][$dg]) ?>"><?= $di ?></span>
                    <span class="vz-wx__range"><?= wx_num($d['tmax'] ?? null, 0, $vl) ?>° / <?= wx_num($d['tmin'] ?? null, 0, $vl) ?>°</span>
                </li>
                <?php endforeach; ?>
            </ol>
            <?php endif; ?>
        </article>
        <?php endforeach; ?>
    </div>
    <?php if (!empty($vw['updated'])): $vw_upd = (new DateTime((string) $vw['updated']))->setTimezone($vw_tz); ?>
    <p class="vz-wx__foot">
        <?= wx_h($vt['sources']) ?>: <a href="https://www.meteo.lv/" target="_blank" rel="noopener">LVĢMC</a> (data.gov.lv, CC0),
        <a href="https://open-meteo.com/" target="_blank" rel="noopener">Open-Meteo</a> (<?= wx_h($vt['model']) ?>)
        · <?= wx_h($vt['updated']) ?> <time class="laiks__atjaunots" datetime="<?= wx_h($vw_upd->format(DATE_ATOM)) ?>"><?= wx_h($vw_upd->format('d.m.Y H:i')) ?></time>
    </p>
    <?php endif; ?>
</section>
