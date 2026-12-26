<?php
/**
 * Palautteen kiitosnäkymä: namaste-kädet (añjali mudrā) kultaisessa ympyrässä, taustalla hengittävä lootus,
 * otsikko lähettäjän nimellä ja joogahenkinen vastausteksti sen mukaan, jättikö lähettäjä sähköpostin.
 * Käytössä etusivun ponnahdusikkunassa (index.php, palaute.js täyttää nimen ja tekstin) ja palaute.php:ssä
 * (ilman JavaScriptiä, palvelin täyttää). Kaikki muuttuva teksti koodataan.
 *
 * @param array<string, string> $P      palaute_tekstit.php:n kielen tekstit
 * @param string                $taso   otsikon elementti ('h1' tai 'h2')
 * @param string                $nimi   lähettäjän nimi ('' = yleinen otsikko)
 * @param bool                  $sposti jättikö lähettäjä sähköpostiosoitteen
 * @param string                $nappi  valmis painikkeen HTML (Sulje / Takaisin etusivulle)
 */
function palaute_kiitos(array $P, string $taso, string $nimi, bool $sposti, string $nappi): string
{
    $h = static fn(string $s): string => htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $otsikko = $nimi !== '' ? str_replace('{name}', $nimi, $P['thanks_hn']) : $P['thanks_h'];
    $taso = $taso === 'h1' ? 'h1' : 'h2';
    return '<div class="fb-thanks__lootus" aria-hidden="true"><svg viewBox="-50 -50 100 100">'
        . '<path d="M-34,25 Q-17,21 0,25 T34,25"/>'
        . '<path d="M0,18 C-22,19 -39,8 -43,-7 C-27,-9 -10,1 0,18 Z"/><path d="M0,18 C22,19 39,8 43,-7 C27,-9 10,1 0,18 Z"/>'
        . '<path d="M0,18 C-16,10 -26,-7 -24,-23 C-12,-15 -3,-2 0,18 Z"/><path d="M0,18 C16,10 26,-7 24,-23 C12,-15 3,-2 0,18 Z"/>'
        . '<path d="M0,18 C-11,5 -11,-14 0,-31 C11,-14 11,5 0,18 Z"/><path d="M0,14 L0,-22"/></svg></div>'
        . '<div class="fb-thanks__mark" aria-hidden="true"><svg viewBox="0 0 48 48">'
        . '<path d="M23.4 6.2C20.6 8.4 18.7 12.6 18.2 17.6l-.5 5c-1.9.7-2.9 2.4-2.5 4.3l.8 3.9c.5 2.5-.3 5-2 7l-.6.7h10V6.6z"/>'
        . '<path d="M24.6 6.2c2.8 2.2 4.7 6.4 5.2 11.4l.5 5c1.9.7 2.9 2.4 2.5 4.3l-.8 3.9c-.5 2.5.3 5 2 7l.6.7h-10V6.6z"/>'
        . '<path class="k-hiha" d="M12.6 39.2h10.6v4.8H11.4zM24.8 39.2h10.6l1.2 4.8H24.8z"/>'
        . '<path class="k-peukalo" d="M17.7 22.6c1.5.2 2.4 1.4 2.4 2.9M30.3 22.6c-1.5.2-2.4 1.4-2.4 2.9"/>'
        . '<path class="k-valo" d="M24 1.6v2.4M17.2 3.6l1 1.8M30.8 3.6l-1 1.8"/></svg></div>'
        . '<' . $taso . ' class="fb-title" data-fb-thanks-title data-tpl="' . $h($P['thanks_hn']) . '">' . $h($otsikko) . '</' . $taso . '>'
        . '<p class="fb-lead" data-fb-thanks-text data-m="' . $h($P['thanks_m']) . '" data-n="' . $h($P['thanks_n']) . '">'
        . $h($sposti ? $P['thanks_m'] : $P['thanks_n']) . '</p>'
        . '<p class="fb-thanks__namaste">' . $h($P['namaste']) . '</p>'
        . $nappi;
}
