<?php
/**
 * Galleria – asetukset
 * Salasanat asetetaan ylläpitosivulta (admin/), ei tähän tiedostoon.
 */
return [
    // Otsikko ja alaotsikko kielittäin (voi olla myös pelkkä merkkijono kaikille kielille)
    'site_title' => [
        'fi' => 'Hetkiä matkan varrelta',
        'lv' => 'Mirkļi ceļā',
        'en' => 'Moments along the way',
    ],
    'site_subtitle' => [
        'fi' => 'Vidzeme, Latvia',
        'lv' => 'Vidzeme, Latvija',
        'en' => 'Vidzeme, Latvia',
    ],
    'default_lang'   => 'fi',            // fi | lv | en
    'timezone'       => 'Europe/Helsinki',

    'per_page'       => 120,             // kuvia per sivu julkisessa näkymässä
    'thumb_height'   => 480,             // pikkukuvan korkeus px (retina-tarkka ~240 px riville)
    'large_max'      => 2048,            // suuren kuvan pisin sivu px
    'webp_quality'   => 80,
    'jpeg_quality'   => 85,              // käytetään vain, jos palvelin ei osaa WebP:tä

    // Kuvavaraston enimmäiskoko (media/-kansio). Lataus ja tuonti pysähtyvät, kun raja täyttyy.
    'media_quota_gb' => 10,

    // Alkuperäiset tallennetaan media/o/-kansioon (ei suoraan selattavissa).
    // Pois päältä säästää tilaa n. 80–90 % – alkuperäiset jäävät joka tapauksessa Google Photosiin.
    'keep_originals'    => false,
    // true = lightboxiin "lataa alkuperäinen" -nappi (huom: alkuperäisissä voi olla GPS-sijainti EXIFissä)
    'original_download' => false,

    // Import-kansion käsittely
    'import_batch'          => 4,        // tiedostoa per pyyntö (pidä pienenä jaetussa hostingissa)
    'delete_import_sources' => true,     // false = siirretään import/_kasitelty/-kansioon
    // Takeoutin vuosikansiot ("Photos from 2021") eivät ole albumeja:
    'year_folder_regex' => '/^(Photos from|Valokuvat vuodelta|Kuvat vuodelta|Fotogrāfijas no|Fotoattēli no)\s+\d{4}$/iu',

    // Kirjautumisen suojaus
    'max_login_attempts' => 5,
    'lockout_minutes'    => 15,
];
