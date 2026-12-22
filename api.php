<?php
require_once __DIR__ . '/includes/bootstrap.php';   // yhteiset apufunktiot, kieli, <head>-palat
require_once __DIR__ . '/includes/api_spec.php';    // OpenAPI-kuvaus: päätepisteet piirretään siitä
/**
 * API-dokumentaatio (/api): päätepisteet OpenAPI-kuvauksesta, "Kokeile"-painike hakee
 * oikean vastauksen selaimessa (api.js), curl-esimerkki kopioitavissa. Kolme kieltä.
 */

$lang = site_lang();
$spec = api_spec();
$base = rtrim($spec['servers'][0]['url'], '/');
function api_doc_url(string $lang): string { return page_url('api', $lang); }

$T = [
  'lv' => [
    'title' => 'Publiskais API — manalasdungeon.lv', 'h1' => 'API',
    'desc' => 'Atvērts JSON API: vietnes statuss, kvalitāte, Core Web Vitals, laikapstākļi Vidzemes piekrastē un ziņas. Bez atslēgas, ar OpenAPI aprakstu.',
    'lead' => 'Atvērts, tikai lasāms JSON API tiem pašiem datiem, ko rāda šī vietne. Bez atslēgas un sīkdatnēm — izmēģini katru pieprasījumu tieši šeit.',
    'base' => 'Bāzes adrese', 'auth' => 'Autentifikācija', 'auth_v' => 'nav vajadzīga', 'format' => 'Formāts', 'cache' => 'Kešatmiņa',
    'cache_v' => 'ETag + Cache-Control, 304 bez izmaiņām', 'errors' => 'Kļūdas', 'spec' => 'Apraksts',
    'endpoints' => 'Galapunkti', 'params' => 'Parametri', 'try' => 'Izmēģināt', 'copy' => 'Kopēt curl', 'copied' => 'Nokopēts',
    'p_name' => 'Nosaukums', 'p_type' => 'Tips', 'p_desc' => 'Apraksts', 'resp' => 'Atbilde', 'loading' => 'Ielādē…',
    'errors_h' => 'Kļūdas (RFC 9457)', 'errors_p' => 'Kļūdas tiek atgrieztas kā application/problem+json ar HTTP statusu, virsrakstu un skaidrojumu.',
    'js_h' => 'Piemērs JavaScript', 'how' => 'Kā tas veidots', 'how_p' => 'Viens PHP fails (api_v1.php) nolasa gatavos JSON failus, ko veido cron uzdevumi, un ziņas no datubāzes. OpenAPI apraksts ir viens avots: no tā veidojas gan /api/v1/openapi.json, gan šī lapa. Testi pārbauda katru galapunktu, kļūdas un ETag.',
    'home' => koti_teksti('lv'), 'case' => 'Gadījuma izpētes',
    'sum' => ['getStatus' => 'Vietnes un hostinga konta statuss reāllaikā', 'getQuality' => 'Testi, Lighthouse, Observatory un pieejamība',
              'getVitals' => 'Core Web Vitals no īstiem apmeklētājiem',
              'getWeatherVitrupe' => 'Laikapstākļi, jūra un pludmales indekss Vitrupē', 'getWeatherVidzeme' => 'Četras Vidzemes pilsētas un upju ūdens līmenis',
              'listNews' => 'Jaunākās publicētās ziņas'],
    'dsc' => ['getStatus' => 'Kopējais stāvoklis, atbildes laiks, konta CPU un atmiņas daļa, fona uzdevumi un drošības pārbaudes. Atjaunojas ik pēc 5 minūtēm.',
              'getVitals' => 'LCP, INP, CLS un TTFB, izmērīti apmeklētāju pārlūkos (bez sīkdatnēm): 75. procentile pēdējās 28 dienās, labi / jāuzlabo / slikti daļas, telefons un dators atsevišķi un apmeklētākās lapas.',
              'getWeatherVitrupe' => 'Open-Meteo prognoze un viļņi, jūras ūdens temperatūra no LVĢMC Salacgrīvas stacijas (ja nav, modelis), tuvākais LVĢMC novērojums, pludmales indekss, ziemeļblāzmas sargs un saullēkts/saulriets.'],
    'pd'  => ['limit' => 'Cik ierakstu (1–20).', 'lang' => 'Fragmenta un adreses valoda.'],
  ],
  'en' => [
    'title' => 'Public API — manalasdungeon.lv', 'h1' => 'API',
    'desc' => 'Open JSON API: site status, quality, Core Web Vitals, weather on the Vidzeme coast and news. No key, with an OpenAPI description.',
    'lead' => 'An open, read-only JSON API for the same data this site shows. No key and no cookies — try every request right here.',
    'base' => 'Base URL', 'auth' => 'Authentication', 'auth_v' => 'none', 'format' => 'Format', 'cache' => 'Caching',
    'cache_v' => 'ETag + Cache-Control, 304 when unchanged', 'errors' => 'Errors', 'spec' => 'Description',
    'endpoints' => 'Endpoints', 'params' => 'Parameters', 'try' => 'Try it', 'copy' => 'Copy curl', 'copied' => 'Copied',
    'p_name' => 'Name', 'p_type' => 'Type', 'p_desc' => 'Description', 'resp' => 'Response', 'loading' => 'Loading…',
    'errors_h' => 'Errors (RFC 9457)', 'errors_p' => 'Errors are returned as application/problem+json with the HTTP status, a title and an explanation.',
    'js_h' => 'Example in JavaScript', 'how' => 'How it is built', 'how_p' => 'One PHP file (api_v1.php) reads the finished JSON files written by the cron jobs, and the news from the database. The OpenAPI description is the single source: both /api/v1/openapi.json and this page are generated from it. Tests check every endpoint, the errors and the ETag.',
    'home' => koti_teksti('en'), 'case' => 'Case studies',
    'sum' => [], 'dsc' => [], 'pd' => [],
  ],
  'fi' => [
    'title' => 'Julkinen API — manalasdungeon.lv', 'h1' => 'API',
    'desc' => 'Avoin JSON-rajapinta: sivuston tila, laatu, Core Web Vitals, sää Vidzemen rannikolla ja päivitykset. Ei avainta, OpenAPI-kuvaus mukana.',
    'lead' => 'Avoin, vain luettava JSON-rajapinta samaan dataan, jota tämä sivusto näyttää. Ei avainta eikä evästeitä — kokeile jokaista pyyntöä suoraan tässä.',
    'base' => 'Perusosoite', 'auth' => 'Tunnistautuminen', 'auth_v' => 'ei tarvita', 'format' => 'Muoto', 'cache' => 'Välimuisti',
    'cache_v' => 'ETag + Cache-Control, 304 kun ei muutoksia', 'errors' => 'Virheet', 'spec' => 'Kuvaus',
    'endpoints' => 'Päätepisteet', 'params' => 'Parametrit', 'try' => 'Kokeile', 'copy' => 'Kopioi curl', 'copied' => 'Kopioitu',
    'p_name' => 'Nimi', 'p_type' => 'Tyyppi', 'p_desc' => 'Kuvaus', 'resp' => 'Vastaus', 'loading' => 'Ladataan…',
    'errors_h' => 'Virheet (RFC 9457)', 'errors_p' => 'Virheet palautetaan application/problem+json-muodossa: HTTP-tila, otsikko ja selitys.',
    'js_h' => 'Esimerkki JavaScriptillä', 'how' => 'Miten tämä on tehty', 'how_p' => 'Yksi PHP-tiedosto (api_v1.php) lukee cron-töiden kirjoittamat valmiit JSON-tiedostot ja päivitykset tietokannasta. OpenAPI-kuvaus on ainoa lähde: siitä syntyvät sekä /api/v1/openapi.json että tämä sivu. Testit tarkistavat jokaisen päätepisteen, virheet ja ETagin.',
    'home' => koti_teksti('fi'), 'case' => 'Case-tarinat',
    'sum' => ['getStatus' => 'Sivuston ja palvelintilin tila reaaliajassa', 'getQuality' => 'Testit, Lighthouse, Observatory ja saatavuus',
              'getVitals' => 'Core Web Vitals oikeilta kävijöiltä',
              'getWeatherVitrupe' => 'Sää, meri ja rantapäivän indeksi Vitrupella', 'getWeatherVidzeme' => 'Neljä Vidzemen kaupunkia ja jokien vedenkorkeus',
              'listNews' => 'Uusimmat julkaistut päivitykset'],
    'dsc' => ['getStatus' => 'Kokonaistila, vasteaika, tilin oma CPU- ja muistiosuus, taustatyöt ja tietoturvatarkistukset. Päivittyy 5 minuutin välein.',
              'getVitals' => 'LCP, INP, CLS ja TTFB kävijöiden selaimissa mitattuna (ilman evästeitä): 75. persentiili viimeisiltä 28 päivältä, hyvä / kohtalainen / huono -osuudet, puhelin ja tietokone erikseen sekä katsotuimmat sivut.',
              'getWeatherVitrupe' => 'Open-Meteon ennuste ja aallot, meriveden lämpö LVĢMC:n Salacgrīvan asemalta (puuttuessa malli), lähin LVĢMC-havainto, rantapäivän indeksi, revontulivahti sekä auringonnousu ja -lasku.'],
    'pd'  => ['limit' => 'Montako päivitystä (1–20).', 'lang' => 'Otteen ja osoitteen kieli.'],
  ],
][$lang];

$q = $lang === SITE_DEFAULT_LANG ? '' : '?lang=' . $lang;
$example = $base . '/status';
?>
<!DOCTYPE html>
<html lang="<?= $lang ?>">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<?= head_analytics('') ?>
<title><?= h($T['title']) ?></title>
<meta name="description" content="<?= h($T['desc']) ?>">
<meta name="author" content="Marko Nakari">
<meta name="robots" content="index, follow">
<?= teemavari('paate') ?>
<?= head_alternates('api_doc_url', $lang, '') ?>
<?= sivu_ld('WebPage', explode(' — ', $T['title'])[0], $T['desc'], api_doc_url($lang), $lang, [], ['about' => ['@type' => 'WebAPI', 'name' => 'manalasdungeon.lv API', 'url' => SITE_URL . 'api/v1/', 'documentation' => SITE_URL . 'api/v1/openapi.json', 'provider' => ['@id' => SITE_URL . '#marko-nakari']]]) ?>
<meta property="og:type" content="website">
<meta property="og:site_name" content="Manalas Dungeon">
<meta property="og:locale" content="<?= h(['lv' => 'lv_LV', 'en' => 'en_US', 'fi' => 'fi_FI'][$lang]) ?>">
<meta property="og:title" content="<?= h($T['title']) ?>">
<meta property="og:description" content="<?= h($T['desc']) ?>">
<meta property="og:url" content="<?= h(api_doc_url($lang)) ?>">
<?= jakokuva_tagit(jakokuva_url('api', $lang), $T['title']) ?>
<link rel="alternate" type="application/vnd.oai.openapi+json" href="/api/v1/openapi.json" title="OpenAPI">
<?= head_fonts('', '') ?><link rel="stylesheet" href="/<?= h(asset('statuss.css')) ?>">
<link rel="stylesheet" href="/<?= h(asset('api.css')) ?>">
<script src="/<?= h(asset('api.js')) ?>" defer></script>
</head>
<body class="st-body">
<?= ohituslinkki($lang) ?>

<header class="st-top">
  <a class="st-brand" href="<?= h(SITE_URL . $q) ?>">manalasdungeon.lv</a>
  <?= kielivalitsin($lang, 'api_doc_url', 'paate', 'st-lang') ?>
</header>

<main id="sisalto" tabindex="-1" class="st-main" data-loading="<?= h($T['loading']) ?>" data-copied="<?= h($T['copied']) ?>">
  <div class="st-intro">
    <h1 class="st-h1"><span class="st-prompt" aria-hidden="true">$</span> <?= h($T['h1']) ?><span class="st-caret" aria-hidden="true"></span></h1>
    <p class="st-lead"><?= h($T['lead']) ?></p>
  </div>

  <dl class="ap-facts">
    <div><dt><?= h($T['base']) ?></dt><dd><code><?= h($base) ?></code></dd></div>
    <div><dt><?= h($T['auth']) ?></dt><dd><?= h($T['auth_v']) ?></dd></div>
    <div><dt><?= h($T['format']) ?></dt><dd>JSON · CORS *</dd></div>
    <div><dt><?= h($T['cache']) ?></dt><dd><?= h($T['cache_v']) ?></dd></div>
    <div><dt><?= h($T['errors']) ?></dt><dd>application/problem+json</dd></div>
    <div><dt><?= h($T['spec']) ?></dt><dd><a href="/api/v1/openapi.json">OpenAPI 3.1 &rarr;</a></dd></div>
  </dl>

  <h2 class="st-h2 ap-h2"><?= h($T['endpoints']) ?></h2>
  <?php foreach ($spec['paths'] as $p => $ops):
      $op  = $ops['get'];
      $id  = (string) $op['operationId'];
      $sum = $T['sum'][$id] ?? (string) $op['summary'];
      $par = $op['parameters'] ?? []; ?>
  <section class="st-panel ap-ep" id="<?= h($id) ?>" aria-labelledby="<?= h($id) ?>-t">
    <h3 class="ap-ep__head" id="<?= h($id) ?>-t"><span class="ap-get">GET</span> <code class="ap-path"><?= h($p) ?></code></h3>
    <p class="ap-sum"><?= h($sum) ?></p>
    <?php $dsc = $T['dsc'][$id] ?? (string) ($op['description'] ?? ''); if ($dsc !== ''): ?><p class="st-note ap-desc"><?= h($dsc) ?></p><?php endif; ?>
    <form class="ap-try" data-path="<?= h('/api/v1' . $p) ?>" data-base="<?= h($base . $p) ?>">
      <?php if ($par): ?>
      <table class="st-table ap-params">
        <caption class="ap-cap"><?= h($T['params']) ?></caption>
        <thead><tr><th scope="col"><?= h($T['p_name']) ?></th><th scope="col"><?= h($T['p_type']) ?></th><th scope="col"><?= h($T['p_desc']) ?></th></tr></thead>
        <tbody>
        <?php foreach ($par as $pr):
            $sch = $pr['schema'] ?? [];
            $fid = $id . '-' . $pr['name']; ?>
        <tr>
          <td><label for="<?= h($fid) ?>"><code><?= h((string) $pr['name']) ?></code></label></td>
          <td><?= h((string) ($sch['type'] ?? '')) ?></td>
          <td><?= h($T['pd'][$pr['name']] ?? (string) ($pr['description'] ?? '')) ?>
            <?php if (isset($sch['enum'])): ?>
            <select id="<?= h($fid) ?>" name="<?= h((string) $pr['name']) ?>" class="ap-in">
              <?php foreach ($sch['enum'] as $ev): ?><option<?= $ev === ($pr['name'] === 'lang' ? $lang : ($sch['default'] ?? null)) ? ' selected' : '' ?>><?= h((string) $ev) ?></option><?php endforeach; ?>
            </select>
            <?php else: ?>
            <input id="<?= h($fid) ?>" name="<?= h((string) $pr['name']) ?>" class="ap-in" type="number" inputmode="numeric"
                   min="<?= (int) ($sch['minimum'] ?? 0) ?>" max="<?= (int) ($sch['maximum'] ?? 100) ?>" value="<?= h((string) ($sch['default'] ?? '')) ?>">
            <?php endif; ?></td>
        </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
      <?php endif; ?>
      <div class="ap-actions">
        <button type="submit" class="ap-btn ap-btn--go"><?= h($T['try']) ?> &#9654;</button>
        <button type="button" class="ap-btn" data-curl><?= h($T['copy']) ?></button>
        <code class="ap-curl">curl -s <?= h($base . $p) ?></code>
      </div>
      <div class="ap-out" hidden>
        <p class="ap-out__meta" aria-live="polite"></p>
        <pre class="ap-out__body" tabindex="0"></pre>
      </div>
    </form>
  </section>
  <?php endforeach; ?>

  <div class="ap-two">
    <section class="st-panel" aria-labelledby="ap-err">
      <h2 class="st-h2" id="ap-err"><?= h($T['errors_h']) ?></h2>
      <p class="st-note"><?= h($T['errors_p']) ?></p>
      <pre class="ap-code" tabindex="0" role="region" aria-label="<?= h($T['errors_h']) ?>: HTTP">HTTP/1.1 400 Bad Request
Content-Type: application/problem+json

{
  "type": "https://manalasdungeon.lv/api#errors",
  "title": "Invalid parameter",
  "status": 400,
  "detail": "limit must be an integer from 1 to 20.",
  "parameter": "limit"
}</pre>
    </section>
    <section class="st-panel" aria-labelledby="ap-js">
      <h2 class="st-h2" id="ap-js"><?= h($T['js_h']) ?></h2>
      <pre class="ap-code" tabindex="0" role="region" aria-label="<?= h($T['js_h']) ?>: JavaScript">const r = await fetch('<?= h($example) ?>');
const s = await r.json();

console.log(s.state);          // "ok"
console.log(s.response_ms);    // 46
console.log(s.account.cpu_pct);</pre>
    </section>
  </div>

  <section class="st-how" aria-labelledby="ap-how">
    <h2 class="st-h2" id="ap-how"><?= h($T['how']) ?></h2>
    <p><?= h($T['how_p']) ?></p>
    <p class="st-links">
      <a href="https://github.com/ManalasDungeon/manalasdungeon.lv/blob/main/api_v1.php" target="_blank" rel="noopener">api_v1.php &rarr;</a>
      <a href="https://github.com/ManalasDungeon/manalasdungeon.lv/blob/main/includes/api_spec.php" target="_blank" rel="noopener">includes/api_spec.php &rarr;</a>
      <a href="<?= h(page_url('statuss', $lang)) ?>">/statuss &rarr;</a>
      <a href="<?= h(page_url('portfolio', $lang)) ?>#case"><?= h($T['case']) ?> &rarr;</a>
    </p>
  </section>
</main>

<?= alatunniste($lang, 'paate', 'st-foot', '<a href="' . h(SITE_URL . $q) . '">&larr; ' . h($T['home']) . '</a>') ?>

</body>
</html>
