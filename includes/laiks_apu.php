<?php
/**
 * Säätietojen yhteiset apufunktiot ja tekstit: Vitrupen (vitrupe/partials/laiks.php)
 * ja Vidzemen (includes/vidzeme_laiks.php) sääosiot. Data: scripts/laika_dati.py (cron).
 */

if (!function_exists('wx_h')) {
    function wx_h(mixed $s): string { return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'); }

    /** Numero kielen desimaalierottimella, null -> — */
    function wx_num(mixed $v, int $dec, string $lang): string {
        if ($v === null || $v === '') { return '—'; }
        $s = number_format((float) $v, $dec, '.', '');
        if ($s === '-0' || $s === '-0.0') { $s = ltrim($s, '-'); }
        return $lang === 'en' ? $s : str_replace('.', ',', $s);
    }

    /**
     * WMO-säätila -> [ryhmä, emoji]
     * @return array{0: string, 1: string}
     */
    function wx_code(mixed $c): array {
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

    /**
     * Asteet -> ilmansuunta (8 suuntaa)
     * @param list<string> $dirs
     */
    function wx_dir(mixed $deg, array $dirs): string {
        if ($deg === null) { return ''; }
        return $dirs[(int) round(fmod((float) $deg, 360) / 45) % 8];
    }

    /**
     * Auringonnousu ja -lasku, päivän pituus ja sen muutos eiliseen (PHP:n date_sun_info).
     * @return array{rise: string, set: string, len: int, delta: int}|null
     */
    function wx_sun(float $lat, float $lon, DateTimeZone $tz, ?DateTimeImmutable $day = null): ?array {
        $day = ($day ?? new DateTimeImmutable('now', $tz))->setTimezone($tz)->setTime(12, 0);
        $len = static function (DateTimeImmutable $d) use ($lat, $lon): ?array {
            $i = date_sun_info($d->getTimestamp(), $lat, $lon);
            if (!is_int($i['sunrise']) || !is_int($i['sunset'])) { return null; }   // napapäivä/-yö
            return [$i['sunrise'], $i['sunset']];
        };
        $today = $len($day);
        $yday = $len($day->modify('-1 day'));
        if ($today === null) { return null; }
        $fmt = static fn(int $ts): string => (new DateTimeImmutable('@' . $ts))->setTimezone($tz)->format('H:i');
        $l = $today[1] - $today[0];
        return ['rise' => $fmt($today[0]), 'set' => $fmt($today[1]), 'len' => $l,
                'delta' => $yday === null ? 0 : $l - ($yday[1] - $yday[0])];
    }

    /**
     * Auringon rivi kielen mukaan, esim. "Aurinko nousee 08:56, laskee 15:38 · päivä 6 h 42 min, pitenee 1 min 3 s"
     * @param array{rise: string, set: string, len: int, delta: int} $sun
     */
    function wx_sun_text(array $sun, string $lang): string {
        $T = [
            'lv' => ['rise' => 'Saullēkts', 'set' => 'saulriets', 'day' => 'diena', 'h' => 'h', 'min' => 'min', 's' => 's',
                     'longer' => 'pagarinās par', 'shorter' => 'saīsinās par', 'same' => 'gandrīz nemainās (saulgrieži)'],
            'en' => ['rise' => 'Sunrise', 'set' => 'sunset', 'day' => 'day', 'h' => 'h', 'min' => 'min', 's' => 's',
                     'longer' => 'getting longer by', 'shorter' => 'getting shorter by', 'same' => 'barely changing (solstice)'],
            'fi' => ['rise' => 'Aurinko nousee', 'set' => 'laskee', 'day' => 'päivä', 'h' => 'h', 'min' => 'min', 's' => 's',
                     'longer' => 'pitenee', 'shorter' => 'lyhenee', 'same' => 'tuskin muuttuu (päivänseisaus)'],
        ][$lang] ?? null;
        if ($T === null) { return ''; }
        $h = intdiv($sun['len'], 3600);
        $m = intdiv($sun['len'] % 3600, 60);
        $d = abs($sun['delta']);
        $delta = $d < 20 ? $T['same']
            : (($sun['delta'] > 0 ? $T['longer'] : $T['shorter']) . ' '
               . ($d >= 60 ? intdiv($d, 60) . ' ' . $T['min'] . ' ' : '') . ($d % 60) . ' ' . $T['s']);
        return $T['rise'] . ' ' . $sun['rise'] . ', ' . $T['set'] . ' ' . $sun['set']
            . ' · ' . $T['day'] . ' ' . $h . ' ' . $T['h'] . ' ' . $m . ' ' . $T['min'] . ', ' . $delta;
    }

    /**
     * Viikonpäivät, ilmansuunnat ja säätilat kielittäin
     * @return array{days: list<string>, dirs: list<string>, codes: array<string, string>}
     */
    function wx_common_texts(string $lang): array {
        $all = [
            'lv' => [
                'days' => ['Sv', 'Pr', 'Ot', 'Tr', 'Ce', 'Pk', 'Se'],
                'dirs' => ['Z', 'ZA', 'A', 'DA', 'D', 'DR', 'R', 'ZR'],
                'codes' => ['clear' => 'Skaidrs', 'partly' => 'Daļēji mākoņains', 'overcast' => 'Apmācies',
                    'fog' => 'Migla', 'drizzle' => 'Smidzina', 'rain' => 'Lietus', 'snow' => 'Sniegs',
                    'thunder' => 'Pērkona negaiss'],
            ],
            'en' => [
                'days' => ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'],
                'dirs' => ['N', 'NE', 'E', 'SE', 'S', 'SW', 'W', 'NW'],
                'codes' => ['clear' => 'Clear', 'partly' => 'Partly cloudy', 'overcast' => 'Overcast',
                    'fog' => 'Fog', 'drizzle' => 'Drizzle', 'rain' => 'Rain', 'snow' => 'Snow',
                    'thunder' => 'Thunderstorm'],
            ],
            'fi' => [
                'days' => ['Su', 'Ma', 'Ti', 'Ke', 'To', 'Pe', 'La'],
                'dirs' => ['P', 'KO', 'I', 'KA', 'E', 'LO', 'L', 'LU'],
                'codes' => ['clear' => 'Selkeää', 'partly' => 'Puolipilvistä', 'overcast' => 'Pilvistä',
                    'fog' => 'Sumua', 'drizzle' => 'Tihkusadetta', 'rain' => 'Sadetta', 'snow' => 'Lunta',
                    'thunder' => 'Ukkosta'],
            ],
        ];
        return $all[$lang] ?? $all['lv'];
    }
}
