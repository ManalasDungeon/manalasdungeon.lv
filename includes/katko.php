<?php
/**
 * Tietokantakatko: tietokantaa käyttävät sivut (blogi, uutissivu, matkablogi, vieraskirja) näyttävät
 * tyhjän 500-vastauksen sijaan kolmikielisen "palaa pian" -sivun, tilakoodina 503 + Retry-After.
 * Hakukone tulkitsee 503:n tilapäiseksi katkoksi (500 voi näyttää pysyvältä viaksi).
 *
 * Käyttö sivun alussa, db_config.php:n jälkeen:  katko_suoja();
 * Sivun tuloste puskuroidaan, joten kesken jäänyt HTML ei päädy kävijälle.
 * Virheen yksityiskohdat menevät vain palvelimen lokiin (virhevahti lukee ne), eivät sivulle.
 */

const KATKO_UUDELLEEN = 300;   // Retry-After sekunteina

/** Rekisteröi poikkeuskäsittelijän tietokantavirheille ja aloittaa tulosteen puskuroinnin. */
function katko_suoja(): void
{
    $taso = ob_get_level();
    ob_start();
    set_exception_handler(static function (Throwable $e) use ($taso): void {
        if (!($e instanceof PDOException)) {
            while (ob_get_level() > $taso) { ob_end_flush(); }
            throw $e;   // muut virheet tavalliseen tapaan (loki + 500)
        }
        while (ob_get_level() > $taso) { ob_end_clean(); }
        error_log('katko: tietokanta ei vastaa, ' . ($_SERVER['REQUEST_URI'] ?? '') . ' (' . $e->getCode() . ')');
        if (!headers_sent()) {
            http_response_code(503);
            header('Retry-After: ' . KATKO_UUDELLEEN);
            header('Cache-Control: no-store');
            header('Content-Type: text/html; charset=UTF-8');
        }
        echo katko_html(katko_kieli(), katko_polku());
    });
}

/** Kieli osoitteen ?lang=-parametrista kuten sivuilla itsellään (oletus latvia). */
function katko_kieli(): string
{
    $lang = $_GET['lang'] ?? SITE_DEFAULT_LANG;
    return is_string($lang) && in_array($lang, SITE_LANGS, true) ? $lang : SITE_DEFAULT_LANG;
}

/** Pyydetyn sivun polku ilman kyselyosaa (kielivalitsimen ja "Yritä uudelleen" -linkin kohde). */
function katko_polku(): string
{
    $polku = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
    return preg_match('#^/[A-Za-z0-9/_\-.]*$#', $polku) ? $polku : '/';
}

/** @return array<string, array<string, string>> */
function katko_tekstit(): array
{
    return [
        'lv' => ['title' => 'Mirklīti — drīz atgriezīsimies',
                 'lead'  => 'Datubāze šobrīd neatbild, tāpēc ziņas un viesu grāmata uz brīdi nav pieejamas. Pārējā vietne darbojas — mēģini vēlreiz pēc dažām minūtēm.',
                 'retry' => 'Mēģināt vēlreiz', 'home' => koti_teksti('lv', true), 'links' => 'Kamēr gaidi',
                 'status' => 'Vietnes statuss', 'vidz' => 'Piedzīvo Vidzemi', 'hron' => 'Hronika'],
        'en' => ['title' => 'Back in a moment',
                 'lead'  => 'The database is not responding right now, so the news and the guestbook are briefly unavailable. The rest of the site works — please try again in a few minutes.',
                 'retry' => 'Try again', 'home' => koti_teksti('en', true), 'links' => 'While you wait',
                 'status' => 'Site status', 'vidz' => 'Explore Vidzeme', 'hron' => 'Chronicle'],
        'fi' => ['title' => 'Hetki vain — palaamme pian',
                 'lead'  => 'Tietokanta ei juuri nyt vastaa, joten uutiset ja vieraskirja eivät hetkeen ole saatavilla. Muu sivusto toimii — yritä uudelleen muutaman minuutin päästä.',
                 'retry' => 'Yritä uudelleen', 'home' => koti_teksti('fi', true), 'links' => 'Odotellessa',
                 'status' => 'Sivuston tila', 'vidz' => 'Koe Vidzeme', 'hron' => 'Kronikka'],
    ];
}

/** Katkosivun HTML (404-sivun ilme: tumma karmiini, kulta, Manalas Dungeon -tunnus). */
function katko_html(string $lang, string $polku): string
{
    $T = katko_tekstit()[$lang] ?? katko_tekstit()[SITE_DEFAULT_LANG];
    $q = $lang === SITE_DEFAULT_LANG ? '' : '?lang=' . $lang;
    $kv = kielivalitsin($lang, static fn(string $lg): string => $polku . ($lg === SITE_DEFAULT_LANG ? '' : '?lang=' . $lg), 'tumma', 'nf-langs');
    return '<!DOCTYPE html>
<html lang="' . h($lang) . '">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>' . h($T['title']) . ' — Manalas Dungeon</title>
<meta name="robots" content="noindex">
' . teemavari() . '
' . head_fonts('playfair-display-latin-wght-normal.woff2', '') . '
<link rel="stylesheet" href="/' . h(asset('404.css')) . '">
</head>
<body>
' . ohituslinkki($lang) . '
  <main id="sisalto" tabindex="-1" class="nf nf--katko">
    <p class="nf-code" aria-hidden="true">5' . tunnus_svg('leikki') . '3</p>
    <h1>' . h($T['title']) . '</h1>
    <p class="nf-lead">' . h($T['lead']) . '</p>
    <p><a class="nf-btn" href="' . h($polku . $q) . '">' . h($T['retry']) . ' ↻</a></p>
    <nav class="nf-links" aria-label="' . h($T['links']) . '">
      <a href="/' . h($q) . '">' . h($T['home']) . '</a>
      <a href="/statuss' . h($q) . '">' . h($T['status']) . '</a>
      <a href="/vidzeme' . h($q) . '">' . h($T['vidz']) . '</a>
      <a href="/hronika' . h($q) . '">' . h($T['hron']) . '</a>
    </nav>
    ' . $kv . '
  </main>
  ' . alatunniste($lang, 'tumma', 'nf-foot') . '
</body>
</html>
';
}
