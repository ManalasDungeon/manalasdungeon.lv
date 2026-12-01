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
        'sameAs'        => ['https://github.com/ManalasDungeon', 'https://www.linkedin.com/in/manalainen'],
    ];
}
