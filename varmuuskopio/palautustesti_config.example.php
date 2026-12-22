<?php
/* Palautustestin testikanta. Kopioi tämä palvelimella nimelle ~/varmuuskopio/palautustesti_config.php
   (oikeudet 600) ja täytä cPanelissa luodun ERILLISEN tietokannan tiedot. Ei repoon.
   Tietokannan nimessä pitää lukea "palautus" (esim. manalasd_palautus), eikä se saa olla sivuston oma kanta:
   palautustesti tyhjentää kohdekannan joka ajossa.
   Käyttäjäksi käy oma käyttäjä tai sivuston nykyinen tietokantakäyttäjä, jolle lisätään oikeudet testikantaan:
   yhteys avataan suoraan testikantaan, nimi tarkistetaan, ja palautus hylätään, jos varmuuskopiossa on muita kuin
   taulukohtaisia lauseita (USE, CREATE/DROP DATABASE, kanta.taulu ym.). */
return [
    'host' => 'localhost',
    'db'   => 'manalasd_palautus',
    'user' => 'manalasd_palautus',
    'pass' => 'VAIHDA-SALASANA',
];
