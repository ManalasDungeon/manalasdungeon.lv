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
require_once __DIR__ . '/saakaavio.php';
require_once __DIR__ . '/taivas.php';

$vl = (isset($lang) && in_array($lang, ['lv', 'en', 'fi'], true)) ? $lang : 'lv';
$VT = [
    'lv' => ['title' => 'Laikapstākļi Vidzemē', 'chart' => 'Temperatūra un vējš: 24 h atpakaļ un 24 h uz priekšu', 'wind' => 'Vējš', 'obs' => 'Novērojums', 'today' => 'Šodien',
             'updated' => 'Atjaunināts', 'sources' => 'Dati', 'model' => 'prognozes modelis',
             'forecast' => '3 dienu prognoze', 'sun_in' => 'Cēsīs',
             'rivers' => 'Upju ūdens līmenis', 'level' => 'Līmenis', 'water' => 'Ūdens',
             'trend' => ['up' => 'ceļas', 'down' => 'krītas', 'steady' => 'stabils'], 'per_day' => 'diennaktī',
             'rivers_note' => 'Līmenis pret posteņa nulles atzīmi. Pirms laivu brauciena pārbaudiet aktuālo informāciju laivu nomās.'],
    'en' => ['title' => 'Weather in Vidzeme', 'chart' => 'Temperature and wind: the last 24 h and the next 24 h', 'wind' => 'Wind', 'obs' => 'Observed', 'today' => 'Today',
             'updated' => 'Updated', 'sources' => 'Data', 'model' => 'forecast model',
             'forecast' => '3-day forecast', 'sun_in' => 'In Cēsis',
             'rivers' => 'River levels', 'level' => 'Level', 'water' => 'Water',
             'trend' => ['up' => 'rising', 'down' => 'falling', 'steady' => 'steady'], 'per_day' => 'in 24 h',
             'rivers_note' => 'Level relative to the gauge zero. Before a canoe trip, check current conditions with the boat rental.'],
    'fi' => ['title' => 'Sää Vidzemessä', 'chart' => 'Lämpötila ja tuuli: edelliset 24 h ja seuraavat 24 h', 'wind' => 'Tuuli', 'obs' => 'Havainto', 'today' => 'Tänään',
             'updated' => 'Päivitetty', 'sources' => 'Lähteet', 'model' => 'ennustemalli',
             'forecast' => '3 päivän ennuste', 'sun_in' => 'Cēsisissä',
             'rivers' => 'Jokien vedenkorkeus', 'level' => 'Korkeus', 'water' => 'Vesi',
             'trend' => ['up' => 'nousee', 'down' => 'laskee', 'steady' => 'vakaa'], 'per_day' => 'vuorokaudessa',
             'rivers_note' => 'Korkeus mitta-aseman nollatasoon nähden. Tarkista ennen melontaa ajantasainen tilanne veneiden vuokraamosta.'],
];
$vt = array_merge(wx_common_texts($vl), $VT[$vl]);
$vw_tz = new DateTimeZone('Europe/Riga');
$vw_today = (new DateTime('now', $vw_tz))->format('Y-m-d');
$vw_sun = wx_sun(57.312, 25.274, $vw_tz);       // Cēsis
$vw_rivers = array_values(array_filter(is_array($vw['rivers'] ?? null) ? $vw['rivers'] : [],
    fn($r) => is_array($r) && isset($r['level'], $r['river'], $r['station'])));
$vw_arrows = ['up' => '↑', 'down' => '↓', 'steady' => '→'];
?>
<section class="vz-weather" aria-labelledby="vz-weather-title">
    <h2 class="vz-novads__title" id="vz-weather-title"><?= wx_h($vt['title']) ?></h2>
    <?php /* Taivas: Cēsis (sama paikka kuin auringonnousu ja -lasku alla) */
        $vw_cesis = array_values(array_filter($vw['towns'], static fn($x) => is_array($x) && ($x['id'] ?? '') === 'cesis'))[0] ?? null;
        if (is_array($vw_cesis) && is_array($vw_cesis['current'] ?? null)) { echo taivas_html($vw_cesis['current'], 57.312, 25.274, $vl, 'Cēsis', null, false); } ?>
    <?php if ($vw_sun): ?>
    <p class="vz-sun"><span class="vz-sun__icon" aria-hidden="true">☀</span> <?= wx_h($vt['sun_in']) ?>: <?= wx_h(wx_sun_text($vw_sun, $vl)) ?></p>
    <?php endif; ?>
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

    <?php /* 48 tunnin kaaviot: yksi kaupunki kerrallaan välilehdillä (saakaavio.js), ilman JS:ää allekkain */
        $vw_kaaviot = [];
        foreach ($vw['towns'] as $town) {
            if (!is_array($town) || !is_array($town['hourly'] ?? null)) { continue; }
            $svg = sk_saa($town['hourly'], $vl, 'vz-' . (string) ($town['id'] ?? ''), (string) ($town['name'] ?? ''));
            if ($svg !== '') { $vw_kaaviot[] = [(string) ($town['id'] ?? ''), (string) ($town['name'] ?? ''), $svg]; }
        } ?>
    <?php if ($vw_kaaviot): ?>
    <h3 class="vz-rivers__title"><?= wx_h($vt['chart']) ?></h3>
    <div class="sk-tabs vz-charts" data-sk-tabs>
        <div class="sk-tabs__list" role="tablist" aria-label="<?= wx_h($vt['chart']) ?>" hidden>
            <?php foreach ($vw_kaaviot as $i => [$tid, $tname]): ?>
            <button type="button" class="sk-tabs__tab" role="tab" id="vz-tab-<?= wx_h($tid) ?>" aria-controls="vz-panel-<?= wx_h($tid) ?>"
                    aria-selected="<?= $i === 0 ? 'true' : 'false' ?>"><?= wx_h($tname) ?></button>
            <?php endforeach; ?>
        </div>
        <?php foreach ($vw_kaaviot as [$tid, $tname, $svg]): ?>
        <div class="sk-tabs__panel" role="tabpanel" id="vz-panel-<?= wx_h($tid) ?>" aria-labelledby="vz-tab-<?= wx_h($tid) ?>">
            <h4><?= wx_h($tname) ?></h4>
            <?= $svg ?>
        </div>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>

    <?php if ($vw_rivers): ?>
    <h3 class="vz-rivers__title"><?= wx_h($vt['rivers']) ?></h3>
    <div class="vz-rivers">
        <?php foreach ($vw_rivers as $r):
            $tr = (string) ($r['trend'] ?? '');
            $ch = $r['change'] ?? null;
        ?>
        <article class="vz-river<?= $tr !== '' ? ' vz-river--' . wx_h($tr) : '' ?>">
            <h4 class="vz-river__name"><?= wx_h($r['river']) ?> <span>· <?= wx_h($r['station']) ?></span></h4>
            <p class="vz-river__level"><?= wx_num($r['level'], 0, $vl) ?> <small>cm</small>
                <?php if ($tr !== '' && isset($vw_arrows[$tr])): ?><span class="vz-river__arrow" aria-hidden="true"><?= $vw_arrows[$tr] ?></span><?php endif; ?>
            </p>
            <?php if ($tr !== '' && $ch !== null): ?>
            <p class="vz-river__trend"><?= wx_h($vt['trend'][$tr] ?? '') ?>:
                <?= ($ch > 0 ? '+' : ($ch < 0 ? '−' : '±')) . wx_num(abs((float) $ch), 0, $vl) ?> cm <?= wx_h($vt['per_day']) ?></p>
            <?php endif; ?>
            <?php if (isset($r['water_temp'])): ?>
            <p class="vz-river__temp"><?= wx_h($vt['water']) ?> <?= wx_num($r['water_temp'], 1, $vl) ?> °C</p>
            <?php endif; ?>
            <?= sk_joki(is_array($r['series'] ?? null) ? $r['series'] : [], $vl, $r['river'] . ' · ' . $r['station']) ?>
        </article>
        <?php endforeach; ?>
    </div>
    <p class="vz-rivers__note"><?= wx_h($vt['rivers_note']) ?></p>
    <?php endif; ?>

    <?php if (!empty($vw['updated'])): $vw_upd = (new DateTime((string) $vw['updated']))->setTimezone($vw_tz); ?>
    <p class="vz-wx__foot">
        <?= wx_h($vt['sources']) ?>: <a href="https://www.meteo.lv/" target="_blank" rel="noopener">LVĢMC</a> (data.gov.lv, CC0),
        <a href="https://open-meteo.com/" target="_blank" rel="noopener">Open-Meteo</a> (<?= wx_h($vt['model']) ?>)
        · <?= wx_h($vt['updated']) ?> <time class="laiks__atjaunots" datetime="<?= wx_h($vw_upd->format(DATE_ATOM)) ?>"><?= wx_h($vw_upd->format('d.m.Y H:i')) ?></time>
    </p>
    <?php endif; ?>
</section>
