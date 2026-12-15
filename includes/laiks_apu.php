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
