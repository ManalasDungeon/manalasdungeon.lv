<?php
/**
 * includes/henkilo.php — Marko Nakari hakukoneille (schema.org Person, JSON-LD).
 * Yksi lähde etusivulle, CV-sivulle ja portfoliolle, jotta tiedot pysyvät samoina.
 * Google yhdistää sivuston, GitHubin ja LinkedInin samaksi henkilöksi (sameAs).
 * Ei puhelinnumeroa, sähköpostia eikä henkilökoodia.
 */
/** @return array<string, mixed> */
function henkilo_ld(string $lang): array
{
    $T = [
        'lv' => ['job' => 'Programmatūras izstrādātājs', 'org' => 'Heinolas pilsētas bibliotēka',
                 'desc' => 'Programmatūras izstrādātājs (PHP / Kotlin / C#) un mediju instruktors no Heinolas, Somijā.'],
        'en' => ['job' => 'Software developer', 'org' => 'Heinola City Library',
                 'desc' => 'Software developer (PHP / Kotlin / C#) and media instructor from Heinola, Finland.'],
        'fi' => ['job' => 'Ohjelmistokehittäjä', 'org' => 'Heinolan kaupunginkirjasto',
                 'desc' => 'Ohjelmistokehittäjä (PHP / Kotlin / C#) ja mediaohjaaja Heinolasta.'],
    ][$lang] ?? null;
    $T ??= ['job' => 'Software developer', 'org' => 'Heinola City Library', 'desc' => ''];

    return [
        '@context'      => 'https://schema.org',
        '@type'         => 'Person',
        '@id'           => SITE_URL . '#marko-nakari',
        'name'          => 'Marko Nakari',
        'alternateName' => 'Mana',
        'url'           => SITE_URL,
        'jobTitle'      => $T['job'],
        'description'   => $T['desc'],
        'worksFor'      => ['@type' => 'Organization', 'name' => $T['org']],
        'alumniOf'      => ['@type' => 'EducationalOrganization', 'name' => 'Vamia', 'url' => 'https://www.vamia.fi/'],
        'address'       => ['@type' => 'PostalAddress', 'addressLocality' => 'Heinola', 'addressCountry' => 'FI'],
        'knowsLanguage' => ['fi', 'en', 'lv', 'sv'],
        'knowsAbout'    => ['PHP', 'MySQL', 'JavaScript', 'Kotlin', 'C#', 'Python', 'WebAuthn',
                            'Web security', 'Web accessibility', 'Android', '.NET'],
        'sameAs'        => ['https://github.com/ManalasDungeon', 'https://www.linkedin.com/in/manalainen', MV_URL],
    ];
}

/**
 * Sivusto hakukoneille (schema.org WebSite): nimi, jonka Google voi näyttää hakutuloksessa osoitteen sijaan.
 * @return array<string, mixed>
 */
function sivusto_ld(): array
{
    return [
        '@type'         => 'WebSite',
        '@id'           => SITE_URL . '#sivusto',
        'name'          => 'Manalas Dungeon',
        'alternateName' => ['manalasdungeon.lv', 'Marko Nakari'],
        'url'           => SITE_URL,
        'inLanguage'    => SITE_LANGS,
        'publisher'     => ['@id' => SITE_URL . '#marko-nakari'],
    ];
}

/**
 * Murupolku (schema.org BreadcrumbList): etusivu → väliportaat → sivu. Hakutulos näyttää polun osoitteen sijaan.
 * @param list<array{0: string, 1: string}> $polku väliportaat [nimi, osoite]
 * @return array<string, mixed>
 */
function murupolku_ld(string $nimi, string $url, string $lang, array $polku = []): array
{
    $portaat = array_merge([[koti_teksti($lang), page_url('', $lang)]], $polku, [[$nimi, $url]]);
    $osat = [];
    foreach ($portaat as $i => [$n, $u]) {
        $osat[] = ['@type' => 'ListItem', 'position' => $i + 1, 'name' => $n, 'item' => $u];
    }
    return ['@type' => 'BreadcrumbList', '@id' => $url . '#murut', 'itemListElement' => $osat];
}

/**
 * Rakenteinen data sivulle, jolla ei ole omaa: sivu (WebPage tai sen alalaji), sivusto, tekijä ja murupolku
 * samassa @graph-kokonaisuudessa. $lisat = sivun omat kentät (about, mainEntity …).
 * @param list<array{0: string, 1: string}> $polku
 * @param array<string, mixed> $lisat
 */
function sivu_ld(string $tyyppi, string $nimi, string $kuvaus, string $url, string $lang, array $polku = [], array $lisat = []): string
{
    $henkilo = array_diff_key(henkilo_ld($lang), ['@context' => 1]);
    $sivu = ['@type' => $tyyppi, '@id' => $url . '#sivu', 'name' => $nimi, 'description' => $kuvaus, 'url' => $url,
             'inLanguage' => $lang, 'isPartOf' => ['@id' => SITE_URL . '#sivusto'], 'author' => ['@id' => SITE_URL . '#marko-nakari'],
             'breadcrumb' => ['@id' => $url . '#murut']] + $lisat;
    $ld = ['@context' => 'https://schema.org', '@graph' => [$sivu, murupolku_ld($nimi, $url, $lang, $polku), sivusto_ld(), $henkilo]];
    return '<script type="application/ld+json">' . json_encode($ld, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) . '</script>' . "\n";
}

/**
 * Pelkkä murupolku omana JSON-LD-lohkonaan sivuille, joilla on jo oma rakenteinen data (case-tarinat, uutiset …).
 * @param list<array{0: string, 1: string}> $polku
 */
function murupolku_script(string $nimi, string $url, string $lang, array $polku = []): string
{
    $ld = ['@context' => 'https://schema.org'] + murupolku_ld($nimi, $url, $lang, $polku);
    return '<script type="application/ld+json">' . json_encode($ld, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) . '</script>' . "\n";
}
