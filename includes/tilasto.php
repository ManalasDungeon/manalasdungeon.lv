<?php
/**
 * includes/tilasto.php — oman kävijälaskurin säännöt (laskuri.php ja tilastot.php).
 *
 * Laskuri ei käytä evästeitä eikä tallenna mitään kävijästä: ei IP-osoitetta, selainta, laitetta
 * eikä tunnistetta. Taulussa on vain päivä, sivu (tai tapahtuma), kieli ja katselujen määrä.
 *
 * Taulu luodaan automaattisesti ensimmäisellä käynnillä (statistika_taulu.sql on sama käsin ajettavaksi).
 */

const TILASTO_TAULU = "CREATE TABLE IF NOT EXISTS statistika (
    diena   DATE NOT NULL,
    veids   ENUM('sivu','tapahtuma') NOT NULL DEFAULT 'sivu',
    objekts VARCHAR(100) NOT NULL,
    valoda  CHAR(2) NOT NULL DEFAULT 'lv',
    skaits  INT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (diena, veids, objekts, valoda)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

const TILASTO_PAIVARAJA   = 1500;   // uusia rivejä enintään päivässä (suoja täyttämistä vastaan)
const TILASTO_SAILYTYS_KK = 24;     // päivärivit poistetaan 2 vuoden jälkeen

/** Sallitut tapahtumat: nimi => kohteen muoto. */
const TILASTO_TAPAHTUMAT = [
    'link_click'           => '/^[a-z0-9_-]{1,40}$/',   // linkkisivun linkit (data-id)
    'email_copy'           => '/^$/',
    'palaute_avattu'       => '/^$/',
    'palaute_lahetetty'    => '/^$/',
    'arkkitehtuuri_toisto' => '/^$/',
    'arkkitehtuuri_virstanpylvas' => '/^$/',
    'arkkitehtuuri_tietovirta'    => '/^$/',
    'cv_pdf'               => '/^(lv|en|fi)$/',
    'aloitusnakyma'        => '/^(klikkaus|napautus|nappain|fokus)$/',   // etusivun aloitusnäkymä avattu (koti_intro.js)
];

/**
 * Muuttaa selaimen ilmoittaman polun tilaston kohteeksi tai palauttaa null, jos polkua ei lasketa.
 * Vain sivuston todelliset sivut kelpaavat, joten taulua ei voi täyttää keksityillä osoitteilla.
 *   /index.php → /    /cv.php → /cv    /verkkokirjasto/kirjasto.php → /verkkokirjasto/kirjasto
 * Blogi, Vitrupe ja muut henkilökohtaiset sivut siirtyivät manāsvietās.lv:lle (12/2026), jossa ei ole kävijälaskuria.
 */
function tilasto_polku(string $polku): ?string
{
    $p = strtolower((string)parse_url($polku, PHP_URL_PATH));
    if ($p === '' || strlen($p) > 120) return null;

    if ($p === '/' || $p === '/index.php') return '/';

    if (preg_match('#^/([a-z_]+?)(?:\.php)?/?$#', $p, $m) && in_array($m[1], CLEAN_PAGES, true) && $m[1] !== 'palaute') {
        return '/' . $m[1];
    }
    if (preg_match('#^/verkkokirjasto/(?:(index|kirjasto|admin_kirjautuminen)\.php)?$#', $p, $m)) {
        return '/verkkokirjasto/' . ($m[1] ?? '');
    }
    return null;
}

/** Kasvattaa laskuria yhdellä. Luo taulun tarvittaessa. */
function tilasto_lisaa(PDO $db, string $veids, string $objekts, string $valoda): void
{
    $paivita = function () use ($db, $veids, $objekts, $valoda): void {
        $u = $db->prepare("UPDATE statistika SET skaits = skaits + 1
                           WHERE diena = CURDATE() AND veids = ? AND objekts = ? AND valoda = ?");
        $u->execute([$veids, $objekts, $valoda]);
        if ($u->rowCount() > 0) return;

        // Uusi rivi vain, jos päivän rivimäärä on kohtuullinen
        $n = (int)$db->query("SELECT COUNT(*) FROM statistika WHERE diena = CURDATE()")->fetchColumn();
        if ($n >= TILASTO_PAIVARAJA) return;
        $db->prepare("INSERT INTO statistika (diena, veids, objekts, valoda, skaits) VALUES (CURDATE(), ?, ?, ?, 1)
                      ON DUPLICATE KEY UPDATE skaits = skaits + 1")
           ->execute([$veids, $objekts, $valoda]);

        // Vanhojen päivien siivous silloin tällöin
        if (random_int(1, 200) === 1) {
            $db->exec("DELETE FROM statistika WHERE diena < CURDATE() - INTERVAL " . TILASTO_SAILYTYS_KK . " MONTH");
        }
    };

    try {
        $paivita();
    } catch (PDOException $e) {
        if ($e->getCode() !== '42S02') throw $e;      // taulua ei vielä ole → luodaan ja yritetään uudelleen
        $db->exec(TILASTO_TAULU);
        $paivita();
    }
}

/** Näyttääkö pyyntö robotilta (hakukoneet, esikatselut, skriptit)? */
function tilasto_robotti(string $ua): bool
{
    return $ua === '' || (bool)preg_match('/bot|crawl|spider|slurp|preview|facebookexternalhit|headless|lighthouse|python|curl|wget|httpclient|java\//i', $ua);
}
