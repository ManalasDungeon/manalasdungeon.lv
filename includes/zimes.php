<?php
/**
 * Latvju zīmes — etusivun aloitusnäkymän puolikaari (index.php .koti-intro).
 *
 * 14 perinteistä merkkiä vasemmalta oikealle Manan antamassa järjestyksessä. Jokainen merkki
 * on oma pieni SVG (viewBox 0 0 100 100, viiva currentColor); sijainti kaarella lasketaan
 * CSS:ssä (manala.css .kaari__z: cos/sin ja --i). Koristetta: koko kaari on aria-hidden
 * (aloitusnäkymä on jo aria-hidden), nimet vain data-attribuuteissa.
 */

/** @return list<array{0: string, 1: string}> [tunniste, SVG:n sisältö] */
function latvju_zimes(): array
{
    return [
        // Māras zīme: tasasivuinen kolmio kärki alaspäin (maa, aine)
        ['maras-zime', '<path d="M14,24 H86 L50,84 Z"/>'],
        // Māras līkloči: kaksi rinnakkaista siksakia
        ['maras-likloci', '<path d="M8,42 L22,22 L36,42 L50,22 L64,42 L78,22 L92,42 M8,78 L22,58 L36,78 L50,58 L64,78 L78,58 L92,78"/>'],
        // Zalktis: kiemurteleva käärme, pää oikealla
        ['zalktis', '<path d="M10,62 C18,36 30,36 37,54 C44,72 56,72 63,54 C69,38 77,34 83,40"/><circle class="t" cx="86" cy="38" r="6.5"/>'],
        // Jumis: kaksi ristikkäistä tähkää, yläpäät taipuvat alas
        ['jumis', '<path d="M30,90 L70,24 L86,40 M70,90 L30,24 L14,40"/>'],
        // Ugunskrusts: tuliristi, haarat taittuvat vastapäivään (kansanomainen pystyasento)
        ['ugunskrusts', '<path d="M50,50 V15 H22 M50,50 H85 V22 M50,50 V85 H78 M50,50 H15 V78"/>'],
        // Saule: kehä, keskipiste ja kahdeksan sädettä
        ['saule', '<circle cx="50" cy="50" r="17"/><circle class="t" cx="50" cy="50" r="5"/><path d="M50,8 V22 M50,78 V92 M8,50 H22 M78,50 H92 M20,20 L30,30 M70,70 L80,80 M80,20 L70,30 M30,70 L20,80"/>'],
        // Dieva zīme: suorakulmainen "katto" ja Dieva acs
        ['dieva-zime', '<path d="M12,76 L50,38 L88,76"/><circle class="t" cx="50" cy="20" r="6.5"/>'],
        // Auseklis: kahdeksansakarainen aamutähti (sama muoto kuin tunnuksessa)
        ['auseklis', '<path class="s" transform="translate(50 50) scale(1.45)" d="M-26,-11 L-11,-11 L-11,-26 L0,-15 L11,-26 L11,-11 L26,-11 L15,0 L26,11 L11,11 L11,26 L0,15 L-11,26 L-11,11 L-26,11 L-15,0 Z"/>'],
        // Mēness: sirppi
        ['meness', '<path d="M64,12 A39,39 0 1 0 64,88 A31,31 0 1 1 64,12 Z"/>'],
        // Austras koks: aamunkoiton puu, oksat kohoavat
        ['austras-koks', '<path d="M50,92 V12 M50,80 L24,60 V46 M50,80 L76,60 V46 M50,60 L30,44 V33 M50,60 L70,44 V33 M50,40 L37,30 V22 M50,40 L63,30 V22"/>'],
        // Laimas slota: kuusenoksa / kalanruoto
        ['laimas-slota', '<path d="M50,8 V92 M50,30 L32,14 M50,30 L68,14 M50,48 L28,30 M50,48 L72,30 M50,66 L26,47 M50,66 L74,47 M50,84 L28,66 M50,84 L72,66"/>'],
        // Krustu krusts: risti, jonka jokaisen haaran päässä poikkiviiva
        ['krustu-krusts', '<path d="M50,10 V90 M10,50 H90 M37,20 H63 M37,80 H63 M20,37 V63 M80,37 V63"/>'],
        // Ūsiņš: kaksi selät vastakkain olevaa E-kirjainta (Ūsiņan hevoset)
        ['usins', '<path d="M50,14 V86 M20,14 H80 M20,14 V31 M80,14 V31 M20,86 H80 M20,86 V69 M80,86 V69 M31,50 H69"/>'],
        // Jāņu zīme: aurinkokehä ja sen läpi ulottuva risti
        ['janu-zime', '<circle cx="50" cy="50" r="22"/><path d="M50,8 V92 M8,50 H92"/><circle class="t" cx="50" cy="50" r="5"/>'],
    ];
}

/** Puolikaari aloitusnäkymään: <div class="koti-kaari"> ja 14 merkkiä. */
function latvju_zimju_kaari(): string
{
    $html = '<div class="koti-kaari">';
    foreach (latvju_zimes() as $i => [$nimi, $sisalto]) {
        $html .= '<span class="kaari__z" data-zime="' . $nimi . '" style="--i:' . $i . '">'
            . '<svg viewBox="0 0 100 100" focusable="false">' . $sisalto . '</svg></span>';
    }
    return $html . '</div>';
}
