<?php
/**
 * Portfolion case-tarinat (/portfolio/<slug>): sisältö kolmella kielellä.
 * Rakenne: ongelma → ratkaisu → miten se toimii (vuo) → päätökset → tulokset → mitä opin → koodi.
 * Luvut ovat tarkistettuja (testimäärät, rivimäärät) ja päivitetään käsin, kun ne muuttuvat.
 */

/** @return list<string> */
function tapaus_slugit(): array
{
    return ['statuss', 'passkey', 'galerija'];
}

function tapaus_url(string $slug, string $lang): string
{
    return SITE_URL . 'portfolio/' . $slug . ($lang === SITE_DEFAULT_LANG ? '' : '?lang=' . $lang);
}

/**
 * Käyttöliittymän tekstit.
 * @return array<string, string>
 */
function tapaus_ui(string $lang): array
{
    return [
        'lv' => ['case' => 'Gadījuma izpēte', 'problem' => 'Problēma', 'solution' => 'Risinājums', 'flow' => 'Kā tas darbojas',
                 'decisions' => 'Lēmumi un kompromisi', 'results' => 'Rezultāti', 'learned' => 'Ko es iemācījos', 'code' => 'Kods',
                 'role' => 'Loma', 'role_v' => 'Vienīgais izstrādātājs: ideja, dizains, kods, testi', 'stack' => 'Tehnoloģijas',
                 'year' => 'Gads', 'live' => 'Skatīt darbībā', 'all' => 'Visas gadījuma izpētes', 'back' => 'Atpakaļ uz portfolio',
                 'more' => 'Citas gadījuma izpētes', 'read' => 'Lasīt', 'github' => 'Kods GitHub'],
        'en' => ['case' => 'Case study', 'problem' => 'The problem', 'solution' => 'The solution', 'flow' => 'How it works',
                 'decisions' => 'Decisions and trade-offs', 'results' => 'Results', 'learned' => 'What I learned', 'code' => 'Code',
                 'role' => 'Role', 'role_v' => 'Sole developer: idea, design, code, tests', 'stack' => 'Stack',
                 'year' => 'Year', 'live' => 'See it live', 'all' => 'All case studies', 'back' => 'Back to the portfolio',
                 'more' => 'More case studies', 'read' => 'Read', 'github' => 'Code on GitHub'],
        'fi' => ['case' => 'Case-tarina', 'problem' => 'Ongelma', 'solution' => 'Ratkaisu', 'flow' => 'Miten se toimii',
                 'decisions' => 'Päätökset ja kompromissit', 'results' => 'Tulokset', 'learned' => 'Mitä opin', 'code' => 'Koodi',
                 'role' => 'Rooli', 'role_v' => 'Ainoa kehittäjä: idea, suunnittelu, koodi, testit', 'stack' => 'Tekniikat',
                 'year' => 'Vuosi', 'live' => 'Katso toiminnassa', 'all' => 'Kaikki case-tarinat', 'back' => 'Takaisin portfolioon',
                 'more' => 'Muut case-tarinat', 'read' => 'Lue', 'github' => 'Koodi GitHubissa'],
    ][$lang];
}

/**
 * Yksi tarina valitulla kielellä tai null.
 * @return array<string, mixed>|null
 */
function tapaus(string $slug, string $lang): ?array
{
    $D = [
    /* ------------------------------------------------------------------ */
    'statuss' => [
        'accent' => '#3fb950', 'year' => '2026', 'live' => 'statuss',
        'tags' => ['Python 3.13', 'PHP 8.4', 'JavaScript', 'cron', 'CloudLinux', 'cPanel UAPI'],
        'code' => [['scripts/tila.py', 'scripts/tila.py'], ['statuss.php', 'statuss.php'],
                   ['includes/statuss_osa.php', 'includes/statuss_osa.php'], ['tests/python/test_tila.py', 'tests/python/test_tila.py']],
        'en' => [
            'title' => 'A live status dashboard on shared hosting',
            'summary' => 'A Glances-style dashboard that shows the server, the site, the background jobs and the security checks — without root access, extra services or a database.',
            'problem' => [
                'The site runs on shared cPanel hosting. There is no root access, no Docker and no room for Grafana or Prometheus, yet several Python jobs run on cron, the site has a database and the admin side holds personal data. I wanted to see at a glance that everything works — and to show employers how it works.',
                'The obvious numbers were also misleading: the shared server has 16 cores and a load of about 12, which says nothing about this one account.',
            ],
            'solution' => [
                'A Python script (standard library only) runs every five minutes. It asks cPanel for the account’s own CPU and memory use, measures the home page response time, counts traffic from the access log, checks the HTTPS certificate, the security headers and security.txt, and looks at when each background job last ran.',
                'It writes two JSON files: a public one for /statuss and a private one outside the web root. PHP renders the page, and JavaScript fetches a fresh server-rendered fragment every minute. Signed in with a passkey, the same URL also shows resource limits, the error-log summary, folder sizes and backups.',
            ],
            'flow' => [['cron · 5 min', 'tila.py'], ['cPanel UAPI, /proc, logs', 'measurements'], ['tila.json', 'public / private'],
                       ['statuss.php', 'server-rendered'], ['statuss.js', 'refresh every 60 s']],
            'decisions' => [
                ['Standard library only', 'Nothing to install on the server, nothing to break after a hosting migration. The trade-off: own parsers for logs and cPanel output — covered by unit tests.'],
                ['Files, not a database', 'The page only reads finished JSON, so it never waits for an external service. Writes are atomic; a failed source keeps the previous value.'],
                ['Measure the account, not the machine', 'CPU and memory come from CloudLinux (LVE) as a share of the account’s own limit. The cPanel query runs first, so the collector does not measure itself.'],
                ['One rendering path', 'The minute refresh fetches HTML from the same PHP template instead of rendering JSON twice. The page works without JavaScript.'],
                ['Privacy by default', 'No IP addresses are stored, the public page shows percentages instead of limits, and the admin part is not even present in the public HTML.'],
            ],
            'results' => [['7', 'background jobs watched'], ['6', 'security headers checked live'], ['288', 'measurements a day'], ['23', 'unit tests for the collector']],
            'learned' => [
                'How shared hosting really works: CloudLinux limits, cPanel UAPI and where the logs are.',
                'The observer effect is real — the first version measured its own CPU spike.',
                'A status page is only useful if every warning is true. Server-wide load was removed from the alerts for that reason.',
            ],
        ],
        'fi' => [
            'title' => 'Reaaliaikainen tilapaneeli jaetulla palvelimella',
            'summary' => 'Glances-henkinen paneeli, joka näyttää palvelimen, sivuston, taustatyöt ja tietoturvatarkistukset — ilman pääkäyttäjän oikeuksia, lisäpalveluita tai tietokantaa.',
            'problem' => [
                'Sivusto toimii jaetulla cPanel-palvelimella. Pääkäyttäjän oikeuksia, Dockeria tai tilaa Grafanalle ei ole, mutta cronissa pyörii useita Python-töitä, sivustolla on tietokanta ja ylläpidossa henkilötietoja. Halusin nähdä yhdellä silmäyksellä, että kaikki toimii — ja näyttää työnantajille, miten se toimii.',
                'Ilmeiset luvut olivat myös harhaanjohtavia: jaetussa koneessa on 16 ydintä ja kuorma noin 12, mikä ei kerro mitään juuri tästä tilistä.',
            ],
            'solution' => [
                'Python-skripti (vain vakiokirjasto) ajetaan viiden minuutin välein. Se kysyy cPanelilta tilin oman CPU:n ja muistin käytön, mittaa etusivun vasteajan, laskee liikenteen access-lokista, tarkistaa HTTPS-varmenteen, tietoturvaotsakkeet ja security.txt:n sekä katsoo, milloin kukin taustatyö on viimeksi ajettu.',
                'Tulos tallentuu kahteen JSON-tiedostoon: julkiseen /statuss-sivua varten ja yksityiseen verkkojuuren ulkopuolelle. PHP piirtää sivun, ja JavaScript hakee minuutin välein palvelimen valmiiksi piirtämän päivitetyn osan. Passkeyllä kirjautunut näkee samassa osoitteessa myös resurssirajat, PHP-virheet, kansioiden koot ja varmuuskopiot.',
            ],
            'flow' => [['cron · 5 min', 'tila.py'], ['cPanel UAPI, /proc, lokit', 'mittaukset'], ['tila.json', 'julkinen / yksityinen'],
                       ['statuss.php', 'palvelin piirtää'], ['statuss.js', 'päivitys 60 s välein']],
            'decisions' => [
                ['Vain vakiokirjasto', 'Palvelimelle ei tarvitse asentaa mitään, eikä mikään hajoa palvelinsiirrossa. Kompromissi: omat jäsentimet lokeille ja cPanelin tulosteelle — yksikkötestien kattamina.'],
                ['Tiedostot, ei tietokanta', 'Sivu lukee vain valmista JSONia, joten se ei koskaan odota ulkoista palvelua. Kirjoitus on atominen; epäonnistunut lähde säilyttää edellisen arvon.'],
                ['Mitataan tiliä, ei konetta', 'CPU ja muisti tulevat CloudLinuxilta (LVE) osuutena tilin omasta rajasta. cPanel-kysely tehdään ensin, jottei keräin mittaa itseään.'],
                ['Yksi piirtotapa', 'Minuutin päivitys hakee HTML:n samasta PHP-pohjasta sen sijaan, että JSON piirrettäisiin kahdesti. Sivu toimii ilman JavaScriptiä.'],
                ['Yksityisyys oletuksena', 'IP-osoitteita ei tallenneta, julkinen sivu näyttää prosentteja eikä rajoja, eikä ylläpito-osaa ole lainkaan julkisessa HTML:ssä.'],
            ],
            'results' => [['7', 'taustatyötä valvonnassa'], ['6', 'tietoturvaotsaketta tarkistetaan'], ['288', 'mittausta vuorokaudessa'], ['23', 'yksikkötestiä keräimelle']],
            'learned' => [
                'Miten jaettu hosting oikeasti toimii: CloudLinuxin rajat, cPanelin UAPI ja missä lokit ovat.',
                'Havainnoijan vaikutus on totta — ensimmäinen versio mittasi oman CPU-piikkinsä.',
                'Tilasivu on hyödyllinen vain, jos jokainen varoitus on tosi. Siksi koko palvelimen kuorma poistettiin hälytyksistä.',
            ],
        ],
        'lv' => [
            'title' => 'Reāllaika statusa panelis koplietošanas hostingā',
            'summary' => 'Glances stila panelis, kas rāda serveri, vietni, fona uzdevumus un drošības pārbaudes — bez root piekļuves, papildu servisiem vai datubāzes.',
            'problem' => [
                'Vietne darbojas koplietošanas cPanel hostingā. Nav root piekļuves, nav Docker un nav vietas Grafana vai Prometheus, taču cron palaiž vairākus Python uzdevumus, vietnei ir datubāze un administrēšanā ir personas dati. Gribēju vienā skatienā redzēt, ka viss darbojas — un parādīt darba devējiem, kā tas darbojas.',
                'Acīmredzamie skaitļi arī maldināja: koplietotajam serverim ir 16 kodoli un slodze ap 12, kas neko nepasaka tieši par šo kontu.',
            ],
            'solution' => [
                'Python skripts (tikai standarta bibliotēka) darbojas ik pēc piecām minūtēm. Tas jautā cPanel konta paša CPU un atmiņas lietojumu, mēra sākumlapas atbildes laiku, saskaita datplūsmu no piekļuves žurnāla, pārbauda HTTPS sertifikātu, drošības galvenes un security.txt un skatās, kad katrs fona uzdevums pēdējoreiz darbojās.',
                'Rezultāts tiek saglabāts divos JSON failos: publiskajā lapai /statuss un privātajā ārpus tīmekļa saknes. PHP veido lapu, un JavaScript ik minūti ielādē servera sagatavotu svaigu fragmentu. Pieslēdzoties ar passkey, tajā pašā adresē redzami arī resursu limiti, PHP kļūdas, mapju izmēri un rezerves kopijas.',
            ],
            'flow' => [['cron · 5 min', 'tila.py'], ['cPanel UAPI, /proc, žurnāli', 'mērījumi'], ['tila.json', 'publisks / privāts'],
                       ['statuss.php', 'veido serveris'], ['statuss.js', 'atjaunošana ik 60 s']],
            'decisions' => [
                ['Tikai standarta bibliotēka', 'Serverī nekas nav jāinstalē, un nekas nesaplīst, mainot hostingu. Kompromiss: savi parsētāji žurnāliem un cPanel izvadei — ar vienībtestiem.'],
                ['Faili, nevis datubāze', 'Lapa lasa tikai gatavu JSON, tāpēc tā nekad negaida ārēju servisu. Ieraksts ir atomārs; ja avots neatbild, paliek iepriekšējā vērtība.'],
                ['Mēra kontu, nevis serveri', 'CPU un atmiņa nāk no CloudLinux (LVE) kā daļa no konta paša limita. cPanel vaicājums notiek vispirms, lai savācējs nemērītu pats sevi.'],
                ['Viens veidošanas ceļš', 'Atjaunošana ik minūti ielādē HTML no tās pašas PHP veidnes, nevis veido JSON divreiz. Lapa darbojas arī bez JavaScript.'],
                ['Privātums pēc noklusējuma', 'IP adreses netiek glabātas, publiskā lapa rāda procentus, nevis limitus, un administrēšanas daļas publiskajā HTML vispār nav.'],
            ],
            'results' => [['7', 'uzraudzīti fona uzdevumi'], ['6', 'pārbaudītas drošības galvenes'], ['288', 'mērījumi diennaktī'], ['23', 'vienībtesti savācējam']],
            'learned' => [
                'Kā koplietošanas hostings darbojas patiesībā: CloudLinux limiti, cPanel UAPI un kur atrodas žurnāli.',
                'Novērotāja efekts ir reāls — pirmā versija izmērīja savu CPU lēcienu.',
                'Statusa lapa ir noderīga tikai tad, ja katrs brīdinājums ir patiess. Tāpēc visa servera slodze tika izņemta no brīdinājumiem.',
            ],
        ],
    ],
    /* ------------------------------------------------------------------ */
    'passkey' => [
        'accent' => '#e3b341', 'year' => '2026', 'live' => null,
        'tags' => ['WebAuthn', 'FIDO2', 'PHP 8.4', 'OpenSSL', 'CBOR / COSE', 'PHPUnit'],
        'code' => [['passkey/lib.php', 'passkey/lib.php'], ['passkey/passkey.js', 'passkey/passkey.js'],
                   ['passkey/guard.php', 'passkey/guard.php'], ['tests/php/tests/PasskeyTest.php', 'tests/php/tests/PasskeyTest.php']],
        'en' => [
            'title' => 'Passwordless admin with passkeys, built from scratch',
            'summary' => 'WebAuthn / FIDO2 sign-in implemented in plain PHP — CBOR, COSE keys and signature checks — so that the site’s admin has no password to steal.',
            'problem' => [
                'The site has several admin areas: the post editor, guestbook moderation, statistics, the photo gallery and the private half of the status page. A password form would have been quick to build, but passwords get reused, phished and leaked.',
                'I wanted sign-in with a fingerprint, face or PIN on my own devices — and to understand every byte of it rather than add a large dependency to shared hosting.',
            ],
            'solution' => [
                'The browser’s WebAuthn API creates a key pair on the device. The private key never leaves it; the server stores only the public key. To sign in, the server sends a random challenge, the device signs it after user verification, and PHP checks the signature with OpenSSL.',
                'The PHP side decodes CBOR, turns COSE keys (ES256 and RS256) into PEM, checks the origin, the relying-party ID hash, the user-verification flag and the signature counter. One require line protects any admin page. Adding or removing a device is logged and announced by email.',
            ],
            'flow' => [['Server', 'random challenge'], ['Device', 'fingerprint / face / PIN'], ['Signature', 'private key stays on device'],
                       ['PHP + OpenSSL', 'origin, rp_id, UV, counter'], ['Session', 'admin pages open']],
            'decisions' => [
                ['No library', 'About 760 lines that I understand fully and can audit. The trade-off is responsibility: every check has to be right, so every rejection reason has its own test.'],
                ['Test with real cryptography', 'PHPUnit creates real key pairs and signs real challenges; Playwright signs in through Chromium’s virtual FIDO2 authenticator in CI.'],
                ['First device by one-time token', 'The setup token works only while no device is registered. After that, new devices are added only from a signed-in session.'],
                ['Defence in depth', 'Strict, HttpOnly, SameSite session cookies, a challenge per session and purpose, same-origin API calls and frame-ancestors none on every passkey page.'],
            ],
            'results' => [['0', 'passwords on the site'], ['25', 'PHPUnit tests for sign-in'], ['6', 'admin areas behind one guard'], ['2', 'signature algorithms (ES256, RS256)']],
            'learned' => [
                'Binary formats in practice: CBOR, COSE and building DER structures by hand.',
                'Reading a specification (W3C WebAuthn) closely enough to implement it.',
                'How to test security code: by proving that every invalid input is rejected for the right reason.',
            ],
        ],
        'fi' => [
            'title' => 'Salasanaton ylläpito passkeyllä, alusta asti itse tehty',
            'summary' => 'WebAuthn / FIDO2 -kirjautuminen pelkällä PHP:llä — CBOR, COSE-avaimet ja allekirjoitusten tarkistus — jotta sivuston ylläpidossa ei ole varastettavaa salasanaa.',
            'problem' => [
                'Sivustolla on useita ylläpitoalueita: blogieditori, vieraskirjan moderointi, tilastot, valokuvagalleria ja tilapaneelin yksityinen puoli. Salasanalomake olisi ollut nopea tehdä, mutta salasanoja kierrätetään, kalastellaan ja vuodetaan.',
                'Halusin kirjautua omilla laitteillani sormenjäljellä, kasvoilla tai PIN-koodilla — ja ymmärtää jokaisen tavun sen sijaan, että lisäisin jaettuun hostingiin ison riippuvuuden.',
            ],
            'solution' => [
                'Selaimen WebAuthn-rajapinta luo laitteelle avainparin. Yksityinen avain ei koskaan poistu laitteelta; palvelin tallentaa vain julkisen avaimen. Kirjauduttaessa palvelin lähettää satunnaisen haasteen, laite allekirjoittaa sen käyttäjän tunnistuksen jälkeen, ja PHP tarkistaa allekirjoituksen OpenSSL:llä.',
                'PHP-puoli purkaa CBORin, muuntaa COSE-avaimet (ES256 ja RS256) PEM-muotoon ja tarkistaa alkuperän, rp_id-tiivisteen, käyttäjän tunnistuksen lipun ja allekirjoituslaskurin. Yksi require-rivi suojaa minkä tahansa ylläpitosivun. Laitteen lisäys ja poisto kirjataan lokiin ja niistä tulee sähköposti.',
            ],
            'flow' => [['Palvelin', 'satunnainen haaste'], ['Laite', 'sormenjälki / kasvot / PIN'], ['Allekirjoitus', 'yksityinen avain pysyy laitteella'],
                       ['PHP + OpenSSL', 'alkuperä, rp_id, UV, laskuri'], ['Istunto', 'ylläpito auki']],
            'decisions' => [
                ['Ei kirjastoa', 'Noin 760 riviä, jotka ymmärrän kokonaan ja voin tarkastaa. Kompromissi on vastuu: jokaisen tarkistuksen on oltava oikein, joten jokaisella hylkäyssyyllä on oma testinsä.'],
                ['Testit oikealla kryptografialla', 'PHPUnit luo oikeat avainparit ja allekirjoittaa oikeita haasteita; Playwright kirjautuu CI:ssä Chromiumin virtuaalisella FIDO2-todentimella.'],
                ['Ensimmäinen laite kertatunnuksella', 'Asennustunnus toimii vain, kun yhtään laitetta ei ole rekisteröity. Sen jälkeen uusia laitteita voi lisätä vain kirjautuneena.'],
                ['Monikerroksinen suojaus', 'Tiukat HttpOnly- ja SameSite-istuntoevästeet, haaste istuntoa ja käyttötarkoitusta kohden, saman alkuperän API-kutsut ja frame-ancestors none jokaisella passkey-sivulla.'],
            ],
            'results' => [['0', 'salasanaa sivustolla'], ['25', 'PHPUnit-testiä kirjautumiselle'], ['6', 'ylläpitoaluetta yhden suojan takana'], ['2', 'allekirjoitusalgoritmia (ES256, RS256)']],
            'learned' => [
                'Binäärimuodot käytännössä: CBOR, COSE ja DER-rakenteiden kokoaminen käsin.',
                'Spesifikaation (W3C WebAuthn) lukeminen niin tarkasti, että sen voi toteuttaa.',
                'Miten tietoturvakoodia testataan: todistamalla, että jokainen virheellinen syöte hylätään oikeasta syystä.',
            ],
        ],
        'lv' => [
            'title' => 'Administrēšana bez parolēm ar passkey, veidota no nulles',
            'summary' => 'WebAuthn / FIDO2 pieslēgšanās tīrā PHP — CBOR, COSE atslēgas un parakstu pārbaude —, lai vietnes administrēšanā nebūtu paroles, ko nozagt.',
            'problem' => [
                'Vietnei ir vairākas administrēšanas daļas: ierakstu redaktors, viesu grāmatas moderēšana, statistika, foto galerija un statusa paneļa privātā puse. Paroles forma būtu ātri uztaisāma, taču paroles tiek atkārtoti lietotas, izkrāptas un nopludinātas.',
                'Gribēju pieslēgties savās ierīcēs ar pirkstu nospiedumu, seju vai PIN — un saprast katru baitu, nevis pievienot koplietošanas hostingam lielu atkarību.',
            ],
            'solution' => [
                'Pārlūka WebAuthn API izveido ierīcē atslēgu pāri. Privātā atslēga nekad nepamet ierīci; serveris glabā tikai publisko atslēgu. Pieslēdzoties serveris nosūta nejaušu izaicinājumu, ierīce to paraksta pēc lietotāja verifikācijas, un PHP pārbauda parakstu ar OpenSSL.',
                'PHP daļa atkodē CBOR, pārveido COSE atslēgas (ES256 un RS256) PEM formātā un pārbauda izcelsmi, rp_id jaucējvērtību, lietotāja verifikācijas karogu un parakstu skaitītāju. Viena require rinda aizsargā jebkuru administrēšanas lapu. Ierīces pievienošana vai dzēšana tiek reģistrēta žurnālā un paziņota pa e-pastu.',
            ],
            'flow' => [['Serveris', 'nejaušs izaicinājums'], ['Ierīce', 'pirksts / seja / PIN'], ['Paraksts', 'privātā atslēga paliek ierīcē'],
                       ['PHP + OpenSSL', 'izcelsme, rp_id, UV, skaitītājs'], ['Sesija', 'administrēšana atvērta']],
            'decisions' => [
                ['Bez bibliotēkas', 'Ap 760 rindām, ko pilnībā saprotu un varu pārbaudīt. Kompromiss ir atbildība: katrai pārbaudei jābūt pareizai, tāpēc katram noraidīšanas iemeslam ir savs tests.'],
                ['Testi ar īstu kriptogrāfiju', 'PHPUnit izveido īstus atslēgu pārus un paraksta īstus izaicinājumus; Playwright CI vidē pieslēdzas ar Chromium virtuālo FIDO2 autentifikatoru.'],
                ['Pirmā ierīce ar vienreizēju kodu', 'Iestatīšanas kods darbojas tikai tad, kad nav reģistrēta neviena ierīce. Pēc tam jaunas ierīces var pievienot tikai pieslēgtā sesijā.'],
                ['Daudzslāņu aizsardzība', 'Stingras HttpOnly un SameSite sesijas sīkdatnes, izaicinājums katrai sesijai un mērķim, tās pašas izcelsmes API pieprasījumi un frame-ancestors none katrā passkey lapā.'],
            ],
            'results' => [['0', 'paroļu vietnē'], ['25', 'PHPUnit testi pieslēgšanai'], ['6', 'administrēšanas daļas aiz vienas aizsardzības'], ['2', 'parakstu algoritmi (ES256, RS256)']],
            'learned' => [
                'Binārie formāti praksē: CBOR, COSE un DER struktūru veidošana ar roku.',
                'Specifikācijas (W3C WebAuthn) lasīšana tik rūpīgi, lai to varētu īstenot.',
                'Kā testēt drošības kodu: pierādot, ka katra nederīga ievade tiek noraidīta pareizā iemesla dēļ.',
            ],
        ],
    ],
    /* ------------------------------------------------------------------ */
    'galerija' => [
        'accent' => '#d2a8ff', 'year' => '2026', 'live' => null,
        'tags' => ['PHP 8.4', 'GD / Imagick', 'EXIF', 'JSON', 'PhotoSwipe', 'Google Takeout'],
        'code' => [['galleria/lib/import.php', 'galleria/lib/import.php'], ['galleria/lib/image.php', 'galleria/lib/image.php'],
                   ['galleria/lib/store.php', 'galleria/lib/store.php'], ['tests/galleria/galleria_testit.php', 'tests/galleria/galleria_testit.php']],
        'en' => [
            'title' => 'Moving a photo library from Google Photos to my own server',
            'summary' => 'A lightweight PHP gallery that imports a Google Takeout export, keeps location private and runs on shared hosting without a database.',
            'problem' => [
                'Years of photos were in Google Photos. I wanted them on my own server in a gallery that looks like the rest of the site — without a monthly fee, without a database to maintain and without publishing where each photo was taken.',
                'Shared hosting adds hard limits: PHP requests time out after a few dozen seconds, memory is capped and a Takeout export is thousands of files with their metadata in separate JSON files.',
            ],
            'solution' => [
                'The import runs in small batches driven by the admin page: each request processes a few photos and the browser asks for the next batch, so no request hits the time limit. Folders become albums, dates and captions come from Takeout’s JSON, and duplicates are recognised.',
                'Every photo gets WebP thumbnails and a display image, rotated by EXIF. Public images are stripped of EXIF and GPS; location (rounded to about 100 m) and camera are kept only in the admin data. The gallery is a justified grid with a PhotoSwipe lightbox in three languages, and the admin uses the site’s passkey sign-in.',
            ],
            'flow' => [['Google Takeout', 'zip → import/'], ['Batch import', 'a few photos per request'], ['Metadata', 'Takeout JSON, then EXIF'],
                       ['WebP images', 'EXIF and GPS removed'], ['Gallery', 'grid + lightbox']],
            'decisions' => [
                ['JSON instead of a database', 'Photos and albums are a few JSON files, each change read, modified and written under one file lock: easy to back up and move. The trade-off: no complex queries — not needed for a personal gallery.'],
                ['Batches driven by the browser', 'Works within shared-hosting time limits without cron or queues. The page has to stay open during an import, and the log shows the progress.'],
                ['Location for the owner only', 'Takeout’s geoData is preferred over EXIF, rounded to three decimals and never written to public images or pages.'],
                ['Re-import fills gaps', 'Importing the same export again adds missing location and camera data without duplicating photos or overwriting captions.'],
            ],
            'results' => [['22', 'tests for EXIF, GPS and import'], ['~100 m', 'location precision, admin only'], ['3', 'languages'], ['0', 'database tables']],
            'learned' => [
                'EXIF and GPS in detail: orientation, rational numbers and where Google stores what.',
                'Designing long-running work for an environment that only allows short requests.',
                'Privacy is a series of small decisions in the data model, not a single setting.',
            ],
        ],
        'fi' => [
            'title' => 'Kuvakirjaston siirto Google Photosista omalle palvelimelle',
            'summary' => 'Kevyt PHP-galleria, joka tuo Google Takeout -viennin, pitää sijainnin yksityisenä ja toimii jaetussa hostingissa ilman tietokantaa.',
            'problem' => [
                'Vuosien kuvat olivat Google Photosissa. Halusin ne omalle palvelimelle galleriaan, joka näyttää muun sivuston kaltaiselta — ilman kuukausimaksua, ilman ylläpidettävää tietokantaa ja julkaisematta, missä kukin kuva on otettu.',
                'Jaettu hosting tuo kovat rajat: PHP-pyyntö katkeaa muutamassa kymmenessä sekunnissa, muisti on rajattu, ja Takeout-vienti on tuhansia tiedostoja, joiden tiedot ovat erillisissä JSON-tiedostoissa.',
            ],
            'solution' => [
                'Tuonti etenee pieninä erinä ylläpitosivun ohjaamana: jokainen pyyntö käsittelee muutaman kuvan ja selain pyytää seuraavan erän, joten mikään pyyntö ei osu aikarajaan. Kansioista tulee albumeja, päivämäärät ja kuvatekstit luetaan Takeoutin JSONeista, ja tuplat tunnistetaan.',
                'Jokainen kuva saa WebP-pikkukuvat ja näyttökuvan EXIFin mukaan käännettynä. Julkisista kuvista poistetaan EXIF ja GPS; sijainti (noin 100 metrin tarkkuudella) ja kamera säilyvät vain ylläpidon tiedoissa. Galleria on tasattu ruudukko PhotoSwipe-lightboxilla kolmella kielellä, ja ylläpito käyttää sivuston passkey-kirjautumista.',
            ],
            'flow' => [['Google Takeout', 'zip → import/'], ['Erätuonti', 'muutama kuva pyyntöä kohden'], ['Tiedot', 'Takeoutin JSON, sitten EXIF'],
                       ['WebP-kuvat', 'EXIF ja GPS poistettu'], ['Galleria', 'ruudukko + lightbox']],
            'decisions' => [
                ['JSON tietokannan sijaan', 'Kuvat ja albumit ovat muutama JSON-tiedosto, ja jokainen muutos luetaan, muokataan ja kirjoitetaan saman tiedostolukon alla: helppo varmuuskopioida ja siirtää. Kompromissi: ei monimutkaisia kyselyitä — niitä ei henkilökohtaisessa galleriassa tarvita.'],
                ['Selaimen ohjaamat erät', 'Toimii jaetun hostingin aikarajoissa ilman cronia tai jonoja. Sivun on oltava auki tuonnin ajan, ja loki näyttää etenemisen.'],
                ['Sijainti vain omistajalle', 'Takeoutin geoData on ensisijainen EXIFiin nähden, se pyöristetään kolmeen desimaaliin eikä sitä kirjoiteta julkisiin kuviin tai sivuille.'],
                ['Uusintatuonti täydentää', 'Saman viennin tuominen uudelleen lisää puuttuvan sijainnin ja kameran monistamatta kuvia tai ylikirjoittamatta kuvatekstejä.'],
            ],
            'results' => [['22', 'testiä EXIFille, GPS:lle ja tuonnille'], ['~100 m', 'sijainnin tarkkuus, vain ylläpidolle'], ['3', 'kieltä'], ['0', 'tietokantataulua']],
            'learned' => [
                'EXIF ja GPS yksityiskohtaisesti: suunta, rationaaliluvut ja mihin Google tallentaa minkäkin tiedon.',
                'Pitkäkestoisen työn suunnittelu ympäristöön, joka sallii vain lyhyet pyynnöt.',
                'Yksityisyys on sarja pieniä päätöksiä tietomallissa, ei yksi asetus.',
            ],
        ],
        'lv' => [
            'title' => 'Foto bibliotēkas pārcelšana no Google Photos uz savu serveri',
            'summary' => 'Viegla PHP galerija, kas importē Google Takeout eksportu, patur atrašanās vietu privātu un darbojas koplietošanas hostingā bez datubāzes.',
            'problem' => [
                'Gadiem ilgi fotoattēli bija Google Photos. Gribēju tos savā serverī, galerijā, kas izskatās kā pārējā vietne — bez ikmēneša maksas, bez uzturamas datubāzes un nepublicējot, kur katrs attēls uzņemts.',
                'Koplietošanas hostings nosaka stingrus limitus: PHP pieprasījums tiek pārtraukts pēc dažiem desmitiem sekunžu, atmiņa ir ierobežota, un Takeout eksports ir tūkstošiem failu ar datiem atsevišķos JSON failos.',
            ],
            'solution' => [
                'Imports notiek mazās daļās, ko vada administrēšanas lapa: katrs pieprasījums apstrādā dažus attēlus, un pārlūks pieprasa nākamo daļu, tāpēc neviens pieprasījums nesasniedz laika limitu. Mapes kļūst par albumiem, datumi un apraksti tiek nolasīti no Takeout JSON, un dublikāti tiek atpazīti.',
                'Katrs attēls saņem WebP sīktēlus un skatīšanas attēlu, pagrieztu pēc EXIF. Publiskajiem attēliem EXIF un GPS tiek noņemti; atrašanās vieta (ap 100 m precizitātē) un kamera paliek tikai administrēšanas datos. Galerija ir izlīdzināts režģis ar PhotoSwipe skatītāju trīs valodās, un administrēšanai tiek izmantota vietnes passkey pieslēgšanās.',
            ],
            'flow' => [['Google Takeout', 'zip → import/'], ['Imports daļās', 'daži attēli vienā pieprasījumā'], ['Metadati', 'Takeout JSON, tad EXIF'],
                       ['WebP attēli', 'EXIF un GPS noņemti'], ['Galerija', 'režģis + skatītājs']],
            'decisions' => [
                ['JSON datubāzes vietā', 'Attēli un albumi ir daži JSON faili, un katra izmaiņa tiek nolasīta, mainīta un ierakstīta zem vienas faila bloķēšanas: viegli dublēt un pārvietot. Kompromiss: nav sarežģītu vaicājumu — personīgai galerijai tie nav vajadzīgi.'],
                ['Daļas, ko vada pārlūks', 'Darbojas koplietošanas hostinga laika limitos bez cron vai rindām. Importa laikā lapai jābūt atvērtai, un žurnāls rāda progresu.'],
                ['Atrašanās vieta tikai īpašniekam', 'Takeout geoData ir prioritāte pār EXIF, tā tiek noapaļota līdz trim decimālzīmēm un netiek ierakstīta publiskos attēlos vai lapās.'],
                ['Atkārtots imports papildina', 'Tā paša eksporta atkārtots imports pievieno trūkstošo atrašanās vietu un kameru, nedublējot attēlus un nepārrakstot aprakstus.'],
            ],
            'results' => [['22', 'testi EXIF, GPS un importam'], ['~100 m', 'atrašanās vietas precizitāte, tikai administrēšanai'], ['3', 'valodas'], ['0', 'datubāzes tabulu']],
            'learned' => [
                'EXIF un GPS detalizēti: orientācija, racionālie skaitļi un kur Google glabā kādus datus.',
                'Ilga darba plānošana videi, kas atļauj tikai īsus pieprasījumus.',
                'Privātums ir mazu lēmumu virkne datu modelī, nevis viens iestatījums.',
            ],
        ],
    ],
    ];
    if (!isset($D[$slug][$lang])) {
        return null;
    }
    $c = $D[$slug];
    return $c[$lang] + ['slug' => $slug, 'accent' => $c['accent'], 'year' => $c['year'], 'tags' => $c['tags'],
                        'code' => $c['code'], 'live' => $c['live']];
}
