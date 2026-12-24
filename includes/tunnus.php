<?php
/**
 * includes/tunnus.php — Manalas Dungeon -tunnus: Auseklis (sama muoto kuin Vitrupen tunnuksessa ja
 * blogin kuukausimerkeissä) ja keskellä M, ympärillä ohut rengas.
 *
 * Tunnus hengittää sivuston rytmissä (11 s: sisään 5, pidätys 1, ulos 5 – sama kuin Flow-teema ja
 * joogasivun lootus) ja reagoi hienovaraisesti osoittimeen (tunnus.js): kallistuu kohti hiirtä ja sen
 * valo seuraa. Etusivun kortissa tunnus piirtyy ensin esiin viiva kerrallaan. 404-sivun leikkisä versio
 * kääntyy katsomaan osoitinta kuin kompassi.
 * Väri on currentColor, joten tunnus sopii jokaisen sivun omaan väritykseen (tunnus.css).
 */

/**
 * @param string $muoto 'kortti' (etusivu), 'intro' (etusivun aloitusnäkymä), 'hronika' (kronikan kansi), 'ala' (alatunniste, pieni ja yksinkertaistettu) tai 'leikki' (404)
 * @param string $nimi  saavutettava nimi; tyhjä = koriste (aria-hidden)
 */
function tunnus_svg(string $muoto = 'ala', string $nimi = ''): string
{
    static $n = 0;
    $n++;
    $pieni = $muoto === 'ala';
    $id = 'tunnus-valo-' . $n;
    $aria = $nimi !== '' ? ' role="img" aria-label="' . htmlspecialchars($nimi, ENT_QUOTES, 'UTF-8') . '"' : ' aria-hidden="true" focusable="false"';
    $pisteet = $pieni ? '' : '<g class="tunnus__pisteet"><circle cx="0" cy="-36" r="1.8"/><circle cx="36" cy="0" r="1.8"/><circle cx="0" cy="36" r="1.8"/><circle cx="-36" cy="0" r="1.8"/></g>';
    $svg = '<svg class="tunnus__svg" viewBox="-40 -40 80 80"' . $aria . '>'
         . '<defs><radialGradient id="' . $id . '"><stop offset="0" stop-color="currentColor" stop-opacity=".55"/><stop offset="1" stop-color="currentColor" stop-opacity="0"/></radialGradient></defs>'
         . '<g class="tunnus__hengitys">'
         . '<circle class="tunnus__valo" r="22" fill="url(#' . $id . ')"/>'
         . '<circle class="tunnus__rengas" r="36" pathLength="1"/>' . $pisteet
         . '<g class="tunnus__tahti"><path class="tunnus__auseklis" pathLength="1" d="M-26,-11 L-11,-11 L-11,-26 L0,-15 L11,-26 L11,-11 L26,-11 L15,0 L26,11 L11,11 L11,26 L0,15 L-11,26 L-11,11 L-26,11 L-15,0 Z"/></g>'
         . '<path class="tunnus__m" pathLength="1" d="M-7.5,7 L-7.5,-6 L0,2.5 L7.5,-6 L7.5,7"/>'
         . '</g></svg>';
    static $skripti = false;
    $js = '';
    if (!$skripti && function_exists('asset')) {            // käytös kerran sivulla, vaikka tunnuksia olisi useita
        $skripti = true;
        $js = '<script src="/' . htmlspecialchars(asset('tunnus.js'), ENT_QUOTES, 'UTF-8') . '" defer></script>';
    }
    // Etusivun kortissa tunnus piirtyy esiin: rengas, tähti, M, pisteet ja lopuksi hehku (tunnus.css)
    $piirto = in_array($muoto, ['kortti', 'hronika', 'intro'], true) ? ' tunnus--piirtyy' : '';
    $luokka = $muoto === 'intro' ? 'tunnus--kortti tunnus--intro' : 'tunnus--' . $muoto;   // intro = etusivun aloitusnäkymä, kortin ulkoasu
    return '<span class="tunnus ' . $luokka . $piirto . '" data-tunnus="' . $muoto . '">' . $svg . '</span>' . $js;
}
