<?php
/* Palautustestin testikanta. Kopioi tämä palvelimella nimelle ~/varmuuskopio/palautustesti_config.php
   (oikeudet 600) ja täytä cPanelissa luodun ERILLISEN tietokannan tiedot. Ei repoon.
   Tietokannan nimessä pitää lukea "palautus" (esim. manalasd_palautus), eikä se saa olla sivuston oma kanta:
   palautustesti tyhjentää kohdekannan joka ajossa. */
return [
    'host' => 'localhost',
    'db'   => 'manalasd_palautus',
    'user' => 'manalasd_palautus',
    'pass' => 'VAIHDA-SALASANA',
];
