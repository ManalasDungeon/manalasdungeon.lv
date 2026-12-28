#!/usr/bin/env node
/* manalasdungeon.lv — automaattiset testit
 *
 *   node run.js              kaikki testit
 *   node run.js --update     päivitä kuvavertailun pohjakuvat (tarkoituksellisen ulkoasumuutoksen jälkeen)
 *   node run.js --no-visual  ilman kuvavertailua (nopea)
 *   node run.js --only=uutiset,linkit
 *
 * Testit ajetaan sivuston KOPIOTA vastaan väliaikaiskansiossa: kopioon lisätään testitietokannan
 * db_config.php, joten oikeisiin tiedostoihin ei kosketa. Ulkoiset pyynnöt (Google Fonts, GA4)
 * estetään, jotta tulokset ovat toistettavia.
 *
 * Ympäristömuuttujat (valinnaiset):
 *   TEST_DB_HOST, TEST_DB_NAME, TEST_DB_USER, TEST_DB_PASS   testitietokanta (oletus manalas_test)
 *   TEST_BASELINE  kuvavertailun pohjakuvien kansio (oletus tests/baseline)
 *   TEST_OVERLAY   kansio, jonka tiedostot kopioidaan sivuston kopion päälle (esim. palvelimella
 *                  olevat kuvat, joita ei ole repossa)
 */
'use strict';
const fs = require('fs');
const os = require('os');
const path = require('path');
const { spawn, execFileSync } = require('child_process');
const { chromium, request } = require('playwright');
const CFG = require('./pages');

const args = process.argv.slice(2);
const UPDATE = args.includes('--update');
const VISUAL = !args.includes('--no-visual');
const A11Y = !args.includes('--no-a11y');
const AXE_SRC = A11Y ? fs.readFileSync(require.resolve('axe-core/axe.min.js'), 'utf8') : '';
const ONLY = (args.find(a => a.startsWith('--only=')) || '').slice(7).split(',').filter(Boolean);
// --valmistele=KANSIO: tekee vain sivuston kopion ja testitietokannan (esim. ZAP-skannausta varten, tests/zap/)
const PREPARE = (args.find(a => a.startsWith('--valmistele=')) || '').slice(13);

const SRC = fs.realpathSync(path.resolve(__dirname, '..'));
const FIX = path.join(__dirname, 'fixtures');
const BASE_DIR = process.env.TEST_BASELINE || path.join(__dirname, 'baseline');
const OUT_DIR = path.join(__dirname, 'output');
const PORT = 8000 + Math.floor(Math.random() * 900);
const ORIGIN = `http://127.0.0.1:${PORT}`;

const results = [];   // { group, name, ok, detail }
function rec(group, name, ok, detail = '') { results.push({ group, name, ok: !!ok, detail }); }

/* ---------- 1. Sivuston kopio (alkuperäiseen ei kirjoiteta koskaan) ---------- */
function makeSiteCopy() {
  const tmp = fs.realpathSync(fs.mkdtempSync(path.join(os.tmpdir(), 'manala-test-')));
  if (tmp.startsWith(SRC + path.sep)) throw new Error('Väliaikaiskansio ei saa olla sivuston sisällä');
  const site = path.join(tmp, 'public_html');
  const skip = new Set(['tests', 'node_modules', '.git', 'github_profile']);
  fs.cpSync(SRC, site, {
    recursive: true, dereference: true,
    filter: (src) => {
      const rel = path.relative(SRC, src);
      if (!rel) return true;
      if (skip.has(rel.split(path.sep)[0])) return false;
      if (/\.(zip|mp4|webm)$|_esikatselu/.test(rel)) return false;
      if (rel === 'db_config.php') return false;           // oikeaa yhteyttä ei koskaan testeihin
      if (rel === path.join('passkey', 'config.php')) return false;   // eikä oikeaa asennusavainta
      if (rel === 'mail_config.php') return false;                    // eikä oikeaa sähköpostiosoitetta
      return true;
    },
  });
  if (process.env.TEST_OVERLAY) fs.cpSync(process.env.TEST_OVERLAY, site, { recursive: true, dereference: true });
  tuntisarjat(site);
  // Passkeyn testiasetukset (oikea config.php ei ole versionhallinnassa eikä testikopiossa)
  // WebAuthn vaatii, että sivun osoite vastaa rp_id:tä: testeissä http://localhost:PORT (localhost on selaimelle turvallinen)
  fs.writeFileSync(path.join(site, 'passkey', 'config.php'),
    fs.readFileSync(path.join(FIX, 'passkey_config.test.php'), 'utf8')
      .replace("'rp_id'   => 'manalasdungeon.lv'", "'rp_id'   => 'localhost'")
      .replace("'origins' => ['https://manalasdungeon.lv']", `'origins' => ['http://localhost:${PORT}']`));
  fs.copyFileSync(path.join(FIX, 'mail_config.test.php'), path.join(site, 'mail_config.php'));
  return { tmp, site };
}

/* Sääkaavioiden tuntisarjat testidataan: 24 h taaksepäin ja 24 h eteenpäin tästä hetkestä (Riian aikaa),
   koska kaavio näytetään vain, kun sarja kattaa nykyhetken. Muoto kuten scripts/laika_dati.py kirjoittaa. */
function tuntisarjat(site) {
  const kansio = path.join(site, 'vitrupe', 'data');
  const laiks = path.join(kansio, 'laiks.json'), vidz = path.join(kansio, 'vidzeme.json');
  if (!fs.existsSync(laiks) || !fs.existsSync(vidz)) return;
  const riika = new Intl.DateTimeFormat('sv-SE', { timeZone: 'Europe/Riga', year: 'numeric', month: '2-digit', day: '2-digit', hour: '2-digit', hourCycle: 'h23' });
  const alku = Date.now() - 24 * 3600e3;
  const ajat = [...Array(49)].map((_, i) => riika.format(new Date(alku + i * 3600e3)).replace(/^(\d{4}-\d{2}-\d{2}) (\d{2}).*$/, '$1 $2:00'));
  const r1 = (x) => Math.round(x * 10) / 10;
  const saa = (siirto) => ({ time: ajat, temp: ajat.map((_, i) => r1(-2 + siirto + 4 * Math.sin(i / 7.6))),
    wind: ajat.map((_, i) => r1(2 + (i % 9) * 1.4)), dir: ajat.map((_, i) => (180 + i * 5) % 360),
    code: ajat.map((_, i) => [0, 2, 3, 61, 71, 45][Math.floor((i + siirto * 3) / 8) % 6]) });
  const l = JSON.parse(fs.readFileSync(laiks, 'utf8'));
  l.hourly = saa(0);
  l.sea_hourly = { time: ajat, level: ajat.map((_, i) => Math.round(18 * Math.sin(i / 6.2))), waves: ajat.map((_, i) => r1(0.4 + 0.3 * Math.sin(i / 5))) };
  fs.writeFileSync(laiks, JSON.stringify(l));
  const v = JSON.parse(fs.readFileSync(vidz, 'utf8'));
  (v.towns || []).forEach((t, j) => { t.hourly = saa(j); });
  (v.rivers || []).forEach((r, j) => {            // käyrä päättyy aseman nykyiseen lukemaan
    const k = (i) => 6 * Math.sin(i / 9 + j);
    r.series = ajat.map((a, i) => [a, Math.round((r.level || 90) + k(i) - k(48))]);
  });
  fs.writeFileSync(vidz, JSON.stringify(v));
}

/* ---------- 2. Testitietokanta ---------- */
function mysqlArgs(extra = []) {
  return ['--default-character-set=utf8mb4', '-h', process.env.TEST_DB_HOST || '127.0.0.1', '-u', process.env.TEST_DB_USER || 'manalas_test',
          ...extra, process.env.TEST_DB_NAME || 'manalas_test'];
}
const mysqlEnv = () => ({ ...process.env, MYSQL_PWD: process.env.TEST_DB_PASS || 'manalas_test' });
function dbQuery(sql) {
  return execFileSync('mysql', mysqlArgs(['-N', '-B', '-e', sql]), { env: mysqlEnv() }).toString().trim();
}
function setupDb(site) {
  try {
    for (const f of ['schema.sql', 'seed.sql']) {
      execFileSync('mysql', mysqlArgs(), { input: fs.readFileSync(path.join(FIX, f)), env: mysqlEnv(), stdio: ['pipe', 'ignore', 'pipe'] });
    }
    fs.copyFileSync(path.join(FIX, 'db_config.test.php'), path.join(site, 'db_config.php'));
    return true;
  } catch (e) {
    console.log('  ! Testitietokantaa ei saatu käyttöön — tietokantasivut ohitetaan.\n    ' + String(e.message).split('\n')[0]);
    return false;
  }
}

/* ---------- 3. PHP-syntaksi ---------- */
function phpLint(site) {
  const files = [];
  (function walk(d) {
    for (const e of fs.readdirSync(d, { withFileTypes: true })) {
      const p = path.join(d, e.name);
      if (e.isDirectory()) walk(p); else if (e.name.endsWith('.php')) files.push(p);
    }
  })(site);
  let bad = 0;
  for (const f of files) {
    try { execFileSync('php', ['-l', f], { stdio: 'pipe' }); }
    catch (e) { bad++; rec('php -l', path.relative(site, f), false, String(e.stdout || e.message).trim()); }
  }
  rec('php -l', `${files.length} tiedostoa`, bad === 0, bad ? `${bad} virheellistä` : '');
}

/* ---------- 4. Palvelin ---------- */
function startServer(site, mailDir) {
  return spawn('php', ['-S', `127.0.0.1:${PORT}`, '-t', site,
    '-d', 'display_errors=1', '-d', 'error_reporting=E_ALL',
    '-d', `sendmail_path=sh ${path.join(FIX, 'sendmail.sh')}`,      // sh: toimii myös ilman suoritusoikeutta
    path.join(FIX, 'router.php')], { env: { ...process.env, MAIL_DIR: mailDir }, stdio: 'ignore' });
}
async function waitForServer() {
  for (let i = 0; i < 50; i++) {
    try { const r = await fetch(ORIGIN + '/robots.txt'); if (r.status) return; } catch (e) { /* odotetaan */ }
    await new Promise(r => setTimeout(r, 100));
  }
  throw new Error('PHP-palvelin ei käynnistynyt');
}

/* ---------- 5. Sivutestit ---------- */
const PHP_ERR = /(<b>)?(Warning|Notice|Deprecated|Fatal error|Parse error|Uncaught)(<\/b>)?:\s/;
function urlFor(p, lang, page) {
  if (lang === 'lv') return p;
  if (page && page.langPrefix) {                    // Vitrupe: /vitrupe/en/kuvat.php (siistit kieliosoitteet)
    const base = page.langPrefix;                   // esim. '/vitrupe/'
    return base + lang + '/' + p.slice(base.length);
  }
  return p + (p.includes('?') ? '&' : '?') + 'lang=' + lang;
}

async function checkPage(browser, page, lang, vpName, vp, linkSet) {
  const label = `${page.name} · ${lang} · ${vpName}`;
  const ctx = await browser.newContext({ viewport: vp, deviceScaleFactor: 1, reducedMotion: 'reduce' });
  const tab = await ctx.newPage();
  const errors = [], failed = [];
  await tab.addInitScript(() => {
    // Evästevalinta valmiiksi tehty ("ei"), jotta ilmoitus ei peitä sivua kuvavertailussa
    try { localStorage.setItem('md_consent', JSON.stringify({ c: 'no', t: Date.now() })); } catch (e) {}
    window.__csp = [];
    document.addEventListener('securitypolicyviolation', e => window.__csp.push(e.violatedDirective + ' ' + e.blockedURI));
  });
  await tab.route(u => !String(u).startsWith(ORIGIN), r => r.abort());    // ei ulkoisia pyyntöjä
  tab.on('pageerror', e => errors.push('JS: ' + e.message));
  tab.on('console', m => {
    const t = m.text();
    if (m.type() === 'error' && !/Failed to load resource/.test(t)) errors.push('console: ' + t);
  });
  tab.on('response', r => { if (r.url().startsWith(ORIGIN) && r.status() >= 400) failed.push(r.status() + ' ' + r.url().slice(ORIGIN.length).replace(/\?v=\d+$/, '')); });

  const problems = [];
  let resp;
  try { resp = await tab.goto(ORIGIN + urlFor(page.path, lang, page), { waitUntil: 'load', timeout: 20000 }); }
  catch (e) { rec('sivut', label, false, 'ei latautunut: ' + e.message); await ctx.close(); return; }
  if (!resp || resp.status() !== 200) problems.push('HTTP ' + (resp && resp.status()));

  const html = await tab.content();
  const m = html.match(PHP_ERR);
  // Raporttiin virheilmoitus selaimen näkyvästä tekstistä (innerText): selain poistaa tagit itse,
  // joten HTML:ää ei tarvitse puhdistaa säännöllisillä lausekkeilla. Jos virhe ei näy tekstinä,
  // otetaan pätkä HTML:stä ja korvataan kulmasulkeet välilyönneillä.
  if (m) {
    const teksti = await tab.evaluate(() => document.body ? document.body.innerText : '');
    const t = teksti.search(/(Warning|Notice|Deprecated|Fatal error|Parse error|Uncaught):\s/);
    const patka = t >= 0 ? teksti.slice(t, t + 160)
                         : html.slice(html.indexOf(m[0]), html.indexOf(m[0]) + 160).replace(/[<>]/g, ' ');
    problems.push('PHP-virhe sivulla: ' + patka);
  }

  // Vieritetään loppuun asti, jotta laiskasti latautuvat kuvat ja ilmestymiset laukeavat
  await tab.evaluate(async () => {
    for (let y = 0; y < document.documentElement.scrollHeight; y += 500) { window.scrollTo(0, y); await new Promise(r => setTimeout(r, 40)); }
    window.scrollTo(0, 0);
  });
  await tab.waitForTimeout(400);

  const info = await tab.evaluate(() => ({
    lang: document.documentElement.lang,
    title: document.title.trim(),
    h1: [...document.querySelectorAll('h1')].filter(h => h.getClientRects().length > 0).length,
    canonical: (document.querySelector('link[rel=canonical]') || {}).href || '',
    hreflang: [...document.querySelectorAll('link[rel=alternate][hreflang]')].map(l => l.hreflang),
    overflow: document.documentElement.scrollWidth - document.documentElement.clientWidth,
    brokenImgs: [...document.images].filter(i => i.complete && i.naturalWidth === 0 && i.currentSrc).map(i => i.currentSrc.replace(location.origin, '')),
    noAlt: [...document.images].filter(i => !i.hasAttribute('alt')).map(i => i.src.replace(location.origin, '')),
    links: [...document.querySelectorAll('a[href]')].map(a => a.href).filter(h => h.startsWith(location.origin)),
    text: document.body.innerText,
    csp: window.__csp || [],
  }));

  if (page.langs !== false && info.lang !== lang) problems.push(`<html lang="${info.lang}">, odotettiin ${lang}`);
  if (!info.title) problems.push('tyhjä <title>');
  if (page.h1 !== false && info.h1 !== 1) problems.push(`h1-otsikoita ${info.h1} (pitäisi olla 1)`);
  if (!page.noindex) {
    if (!info.canonical.startsWith('https://manalasdungeon.lv/')) problems.push('canonical puuttuu tai väärä: ' + info.canonical);
    else if (lang !== 'lv' && !info.canonical.includes(page.langPrefix ? page.langPrefix + lang + '/' : 'lang=' + lang)) problems.push('canonical ei ole kieliversion: ' + info.canonical);
    for (const l of ['lv', 'en', 'fi', 'x-default']) if (!info.hreflang.includes(l)) problems.push('hreflang puuttuu: ' + l);
  }
  if (info.overflow > 1) problems.push(`vaakasuuntainen ylivuoto ${info.overflow}px`);
  if (info.brokenImgs.length) problems.push('rikkinäiset kuvat: ' + info.brokenImgs.join(', '));
  if (info.noAlt.length) problems.push('kuvilta puuttuu alt: ' + info.noAlt.slice(0, 3).join(', '));
  if (failed.length) problems.push('epäonnistuneet pyynnöt: ' + [...new Set(failed)].join(', '));
  if (errors.length) problems.push([...new Set(errors)].join(' | '));
  if (info.csp.length) problems.push('CSP-rikkeet: ' + [...new Set(info.csp)].join(', '));
  if (lang === 'lv' || page.langs === false) {
    for (const t of page.contains || []) if (!info.text.includes(t)) problems.push(`puuttuu teksti "${t}"`);
    for (const t of page.notContains || []) if (info.text.includes(t)) problems.push(`EI saisi näkyä: "${t}"`);
    for (const t of page.notInHtml || []) if (html.includes(t)) problems.push(`suojaamaton HTML sivulla: "${t}"`);
  }
  info.links.forEach(l => linkSet.add(l.split('#')[0]));

  /* Saavutettavuus (axe-core, WCAG 2.1 A/AA): vakavat ja kriittiset löydökset kaatavat testin, samoin
     rakenteen säännöt (kaikki sisältö maamerkeissä, yksi main, sallitut roolit), jotka korjattiin 22.12.
     Ajetaan oletuskielellä tietokoneen JA puhelimen koossa: osa vioista näkyy vain kapealla näytöllä
     (esim. vieritettävät koodialueet). Sama HTML kaikilla kielillä, vain tekstit vaihtuvat.
     evaluate() ohittaa sivun CSP:n, joten axe ei aiheuta CSP-rikettä. */
  if (A11Y && (lang === 'lv' || page.langs === false)) {
    /* Odotetaan kertaluonteiset tuloanimaatiot loppuun (esim. Flow-kortin häivytys 1,3 s): kesken animaation
       läpikuultava kortti antaa axelle väärän taustavärin (CI:n hitaalla koneella color-contrast 25.12.).
       Päättymättömät (hengitys, tuike) jätetään huomiotta; enintään 3 s. */
    await tab.evaluate(() => Promise.race([
      Promise.all(document.getAnimations()
        .filter((a) => a.playState === 'running' && a.effect && a.effect.getComputedTiming().endTime !== Infinity)
        .map((a) => a.finished.catch(() => null))),
      new Promise((r) => setTimeout(r, 3000)),
    ]));
    await tab.evaluate(AXE_SRC);
    const res = await tab.evaluate(() => window.axe.run(document, {
      runOnly: { type: 'tag', values: ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'best-practice'] },
      resultTypes: ['violations'],
    }));
    const RAKENNE = ['region', 'landmark-one-main', 'aria-allowed-role', 'scrollable-region-focusable'];
    const bad = res.violations.filter(v => v.impact === 'serious' || v.impact === 'critical' || RAKENNE.includes(v.id));
    for (const v of bad) {
      const where = v.nodes.slice(0, 2).map(n => n.target.join(' ')).join(', ');
      problems.push(`saavutettavuus: ${v.id} (${v.nodes.length} kpl, esim. ${where})`);
    }
  }

  /* Kuvavertailu */
  if (VISUAL && page.visual !== false) {
    await tab.addStyleTag({ content: '*,*::before,*::after{animation:none!important;transition:none!important;caret-color:transparent!important}' });
    await tab.evaluate(() => document.querySelectorAll('[data-reveal]').forEach(e => e.classList.add('is-in')));
    await tab.waitForTimeout(150);
    const full = await tab.evaluate(() => document.documentElement.scrollHeight);
    const shot = await tab.screenshot({ clip: { x: 0, y: 0, width: vp.width, height: Math.min(full, CFG.visualMaxHeight) }, fullPage: true });
    const v = compareVisual(shot, `${page.name}_${lang}_${vpName}.png`);
    if (v) problems.push(v);
  }

  rec('sivut', label, problems.length === 0, problems.join('; '));
  await ctx.close();
}

function compareVisual(buf, file) {
  const { PNG } = require('pngjs');
  const pixelmatch = require('pixelmatch');
  const basePath = path.join(BASE_DIR, file);
  if (UPDATE || !fs.existsSync(basePath)) {
    fs.mkdirSync(BASE_DIR, { recursive: true });
    fs.writeFileSync(basePath, buf);
    return '';                                                   // uusi pohjakuva
  }
  const a = PNG.sync.read(fs.readFileSync(basePath)), b = PNG.sync.read(buf);
  if (a.width !== b.width || a.height !== b.height) {
    fs.mkdirSync(path.join(OUT_DIR, 'diff'), { recursive: true });
    fs.writeFileSync(path.join(OUT_DIR, 'diff', file.replace('.png', '_uusi.png')), buf);
    return `kuvavertailu: koko muuttui ${a.width}×${a.height} → ${b.width}×${b.height} (ks. tests/output/diff/)`;
  }
  const diff = new PNG({ width: a.width, height: a.height });
  const n = pixelmatch(a.data, b.data, diff.data, a.width, a.height, { threshold: 0.12 });
  const ratio = n / (a.width * a.height);
  if (ratio > CFG.visualMaxDiff) {
    fs.mkdirSync(path.join(OUT_DIR, 'diff'), { recursive: true });
    fs.writeFileSync(path.join(OUT_DIR, 'diff', file), PNG.sync.write(diff));
    fs.writeFileSync(path.join(OUT_DIR, 'diff', file.replace('.png', '_uusi.png')), buf);
    return `kuvavertailu: ${(ratio * 100).toFixed(2)} % pikseleistä muuttui (ks. tests/output/diff/${file})`;
  }
  return '';
}

/* ---------- 6. Linkit ---------- */
async function checkLinks(api, linkSet) {
  const bad = [];
  for (const l of linkSet) {
    try {
      const r = await api.get(l, { maxRedirects: 5 });
      if (r.status() >= 400) bad.push(r.status() + ' ' + l.replace(ORIGIN, ''));
    } catch (e) { bad.push('virhe ' + l.replace(ORIGIN, '')); }
  }
  rec('linkit', `${linkSet.size} sisäistä linkkiä`, bad.length === 0, bad.join(', '));
}

/* ---------- 7. Suojatut sivut ---------- */
async function checkProtected(api) {
  for (const p of CFG.protectedPages) {
    const r = await api.get(ORIGIN + p, { maxRedirects: 0 });
    const loc = r.headers()['location'] || '';
    rec('ylläpito', p + ' ohjaa kirjautumiseen', [301, 302, 303].includes(r.status()) && loc.includes('/passkey/login.php'),
        `HTTP ${r.status()} ${loc}`);
  }
}

/* ---------- 7b. Ziņas-päivitysten osoitteet, sivukartta, RSS ja CV:n PDF:t ---------- */
async function checkZinas(api, haveDb) {
  if (haveDb) {
    let r = await api.get(ORIGIN + '/blogi/1', { maxRedirects: 0 });
    rec('ziņas', 'lyhyt osoite /blogi/1 ohjaa otsikolliseen osoitteeseen manāsvietās.lv:llä (301)',
        r.status() === 301 && (r.headers()['location'] || '') === 'https://xn--mansviets-7bbf.lv/blogi/1-marraskuinen-aamu', `HTTP ${r.status()} ${r.headers()['location'] || ''}`);
    r = await api.get(ORIGIN + '/blogi/3-piilotettu-luonnos', { maxRedirects: 0 });
    rec('ziņas', 'julkaisematon luonnos ei näy omalla osoitteellaan (404)', r.status() === 404, `HTTP ${r.status()}`);
    r = await api.get(ORIGIN + '/blogi/4', { maxRedirects: 0 });
    rec('ziņas', 'matkablogin merkintä ei avaudu uutisena (404)', r.status() === 404, `HTTP ${r.status()}`);
    r = await api.get(ORIGIN + '/blogi?kk=2025-01');
    rec('ziņas', 'tyhjä arkistokuukausi näyttää ilmoituksen', r.status() === 200 && (await r.text()).includes('Šajā mēnesī ziņu nav'));
    r = await api.get(ORIGIN + '/sitemap.xml');
    let x = await r.text();
    rec('ziņas', 'sivukartta sisältää CV:n; blogi ja sen päivitykset ovat manāsvietās.lv:n sivukartassa',
        r.status() === 200 && !x.includes('/blogi') && !x.includes('viesu_gramata') && x.includes('manalasdungeon.lv/cv<'),
        `HTTP ${r.status()}`);
    r = await api.get(ORIGIN + '/rss');
    x = await r.text();
    rec('ziņas', 'RSS linkittää päivitysten omille sivuille', x.includes('/blogi/1-marraskuinen-aamu</link>'));
  }
  for (const l of ['LV', 'EN', 'FI']) {
    const r = await api.get(ORIGIN + `/pdf/Marko_Nakari_CV_${l}.pdf`);
    rec('cv', `PDF ${l} on saatavilla`, r.status() === 200 && (await r.body()).subarray(0, 5).toString() === '%PDF-', `HTTP ${r.status()}`);
  }
}

/* ---------- 7c. security.txt ja kävijälaskuri ---------- */
async function checkSecurityTxt(api) {
  const r = await api.get(ORIGIN + '/.well-known/security.txt');
  const t = r.status() === 200 ? await r.text() : '';
  const exp = Date.parse((t.match(/^Expires:\s*(\S+)/m) || [])[1] || '');
  rec('security.txt', 'löytyy ja sisältää yhteystiedon', /^Contact: mailto:/m.test(t), `HTTP ${r.status()}`);
  rec('security.txt', 'voimassa vielä yli 30 päivää (päivitä Expires ajoissa)', exp > Date.now() + 30 * 864e5,
      isNaN(exp) ? 'Expires puuttuu' : new Date(exp).toISOString().slice(0, 10));
}

/* ---------- 7c2. robots.txt: aina 200 ja koko sisältö, myös Range-pyyntöön (LinkedInBot) ---------- */
async function checkRobots(api) {
  const r = await api.get(ORIGIN + '/robots.txt', { headers: { Range: 'bytes=0-10000' } });
  const t = await r.text();
  rec('robots', 'Range-pyyntöön 200 ja koko sisältö (ei 206)', r.status() === 200 && t.includes('Allow: /') && t.includes('Sitemap:'), `HTTP ${r.status()}`);
  rec('robots', 'text/plain', (r.headers()['content-type'] || '').startsWith('text/plain'), r.headers()['content-type'] || '-');
}

/* ---------- 7d. GitHub-README:n elävät merkit (shields.io endpoint -JSON) ---------- */
async function checkMerkit(api) {
  const odotus = { status: /^(all systems running|needs attention|down|unknown)$/, uptime: /^\d+(\.\d+)?%$/,
                   tests: /passing$/, security: /Observatory/, lighthouse: /^\d+ · \d+ · \d+ · \d+$/, response: /^\d+ ms$/ };
  for (const [m, re] of Object.entries(odotus)) {
    const r = await api.get(ORIGIN + '/merkki.php?m=' + m);
    let j = {};
    try { j = await r.json(); } catch (e) { /* ei JSONia */ }
    rec('merkit', `${m}: shields.io-muoto ja järkevä arvo`, r.status() === 200 && j.schemaVersion === 1 && re.test(j.message || ''),
        `HTTP ${r.status()} ${j.message || ''}`);
  }
  const r = await api.get(ORIGIN + '/merkki.php?m=olematon');
  rec('merkit', 'tuntematon merkki -> 404', r.status() === 404, `HTTP ${r.status()}`);
}

/* ---------- 7e. Jakokuvat (og.php): PNG 1200 × 630 ja sivujen og:image osoittaa niihin ---------- */
async function checkJakokuvat(api, haveDb) {
  const png = async (url) => {
    const r = await api.get(ORIGIN + url);
    const b = r.status() === 200 ? await r.body() : Buffer.alloc(0);
    const ok = b.length > 24 && b.subarray(1, 4).toString() === 'PNG';
    return { r, ok, w: ok ? b.readUInt32BE(16) : 0, h: ok ? b.readUInt32BE(20) : 0 };
  };
  for (const [s, l] of [['statuss', 'fi'], ['arhitektura', 'lv'], ['cv', 'en'], ['vidzeme', 'lv'], ['viesu_gramata', 'en'], ['case_passkey', 'en'], ['api', 'fi']]) {
    const p = await png(`/og/${s}-${l}.png`);
    rec('jakokuvat', `${s} (${l}): PNG 1200 × 630`, p.ok && p.w === 1200 && p.h === 630, `HTTP ${p.r.status()} ${p.w}×${p.h}`);
  }
  if (haveDb) {
    const p = await png('/og/zina-1-lv.png');
    rec('jakokuvat', 'ziņas-päivityksen kortti otsikosta', p.ok && p.w === 1200, `HTTP ${p.r.status()}`);
    const q = await api.get(ORIGIN + '/og.php?zina=3&lang=lv');
    rec('jakokuvat', 'julkaisemattomalle luonnokselle ei korttia (404)', q.status() === 404, `HTTP ${q.status()}`);
  }
  const x = await api.get(ORIGIN + '/og.php?s=olematon');
  rec('jakokuvat', 'tuntematon sivu -> 404', x.status() === 404, `HTTP ${x.status()}`);
  for (const sivu of ['/', '/statuss?lang=fi', '/arhitektura', '/cv?lang=en']) {
    const t = await (await api.get(ORIGIN + sivu)).text();
    const m = t.match(/<meta name="image" property="og:image" content="([^"]+)"/);
    rec('jakokuvat', `${sivu}: og:image GitHubin kautta .png-osoitteena ja twitter:card`,
        !!m && /^https:\/\/raw\.githubusercontent\.com\/ManalasDungeon\/manalasdungeon\.lv\/main\/og\/[a-z_]+-(lv|en|fi)-[0-9a-f]{8}\.png$/.test(m[1]) && t.includes('summary_large_image'),
        m ? m[1] : 'og:image puuttuu');
    if (m) {
      const polku = '/og/' + m[1].split('/').pop();   // sama tiedosto on myös sivuston omassa /og/-kansiossa
      const a = await png(polku), b = await png(polku);   // 1. piirretään ja tallennetaan, 2. tavallinen tiedosto
      rec('jakokuvat', `${sivu}: og:image-osoite toimii myös toisella haulla`, a.ok && b.ok && b.w === 1200,
          `${a.r.status()} / ${b.r.status()}`);
      rec('jakokuvat', `${sivu}: ei noindex-otsaketta kuvassa`, !(b.r.headers()['x-robots-tag'] || '').includes('noindex'), b.r.headers()['x-robots-tag'] || '-');
    }
  }
  /* Valokuvat (blogi, celojums, jooga, linkit, portfolio) jaetaan myös GitHubin kautta; etusivulla oma kuvakortti */
  for (const sivu of ['/blogi', '/celojums', '/joga', '/linkit', '/portfolio']) {
    const t = await (await api.get(ORIGIN + sivu)).text();
    const m = t.match(/<meta (?:name="image" )?property="og:image" content="([^"]+)"/);
    const ok = !!m && /^https:\/\/raw\.githubusercontent\.com\/ManalasDungeon\/manalasdungeon\.lv\/main\/images\/[a-z_]+\.jpg$/.test(m[1]);
    const r = ok ? await api.get(ORIGIN + '/images/' + m[1].split('/').pop()) : null;
    rec('jakokuvat', `${sivu}: og:image GitHubin kautta ja kuva on repossa`, ok && r.status() === 200, m ? m[1] : 'og:image puuttuu');
  }
  const v = await api.get(ORIGIN + '/og/statuss-fi-00000000.png');
  rec('jakokuvat', 'väärä tunniste -> 404 (ei tiedostoja levylle)', v.status() === 404, `HTTP ${v.status()}`);
}

/* Selain hylkää sivusiirtymän (view transition), kun sivu vaihtuu kesken animaation: ei sivuston virhe,
   siirtymä vain jää näyttämättä. Näkyi satunnaisesti komentokeskustestissä nopeissa sivunvaihdoissa. */
const SIIRTYMA_OHITETTU = /Transition was aborted because of invalid state|ViewTransition/;

/* ---------- 7f-t. Tietokantakatko: oma palvelin, jonka tietokantayhteys ei toimi (TEST_DB_HOST osoittaa suljettuun porttiin) ---------- */
async function checkKatko(site) {
  const portti = PORT + 1000;
  const katkoOrigin = `http://127.0.0.1:${portti}`;
  const srv = spawn('php', ['-S', `127.0.0.1:${portti}`, '-t', site, '-d', 'display_errors=1', '-d', 'error_reporting=E_ALL', path.join(FIX, 'router.php')],
    { env: { ...process.env, TEST_DB_HOST: '127.0.0.1;port=1' }, stdio: 'ignore' });   // suljettu portti (CI:n kontti kuuntelee kaikissa osoitteissa)
  try {
    for (let i = 0; i < 50; i++) { try { await fetch(katkoOrigin + '/robots.txt'); break; } catch (e) { await new Promise((r) => setTimeout(r, 100)); } }
    const otsikot = { lv: 'Mirklīti', en: 'Back in a moment', fi: 'Hetki vain' };
    for (const [polku, lang] of [['/blogi', 'lv'], ['/blogi/1-marraskuinen-aamu', 'fi'], ['/celojums', 'en'], ['/viesu_gramata', 'fi']]) {
      const url = katkoOrigin + polku + (lang === 'lv' ? '' : '?lang=' + lang);
      const r = await fetch(url);
      const b = await r.text();
      const ok = r.status === 503 && r.headers.get('retry-after') === '300' && b.includes('<title>' + otsikot[lang])
        && b.includes('name="robots" content="noindex"') && !/SQLSTATE|PDO|db_config|Uncaught/.test(b) && !PHP_ERR.test(b)
        && b.includes(`href="${polku}${lang === 'lv' ? '' : '?lang=' + lang}"`);   // "Yritä uudelleen" samaan osoitteeseen
      rec('katko', `${polku} (${lang}) ilman tietokantaa → 503 + Retry-After, oma sivu, ei virhetekstiä`, ok,
        `HTTP ${r.status}, Retry-After ${r.headers.get('retry-after')}, ${(b.match(/<title>[^<]*/) || ['-'])[0]}`);
    }
    const v = await fetch(katkoOrigin + '/vidzeme');
    rec('katko', 'tietokantaa käyttämätön sivu toimii katkon aikana (Vidzeme 200)', v.status === 200, `HTTP ${v.status}`);
    const api = await fetch(katkoOrigin + '/api/v1/news');
    rec('katko', 'uutisrajapinta katkon aikana → 503 (problem+json)', api.status === 503, `HTTP ${api.status}`);
  } finally {
    srv.kill();
  }
}

/* ---------- 7f-k. API:n kuormatesti — VAIN tämän ajon paikallista testikopiota (ORIGIN) vastaan, ei koskaan tuotantoa ---------- */
async function checkApiKuorma(api, haveDb) {
  if (!/^http:\/\/127\.0\.0\.1:/.test(ORIGIN)) throw new Error('Kuormatesti sallittu vain paikallista testikopiota vastaan');
  const polut = ['/api/v1', '/api/v1/status', '/api/v1/quality', '/api/v1/weather/vitrupe', '/api/v1/weather/vidzeme',
                 ...(haveDb ? ['/api/v1/news?lang=fi&limit=5', '/api/v1/vitals'] : [])];
  const RINNAKKAIN = 8, KIERROKSET = 5;
  // Lämmittely (opcache, tiedostovälimuisti) ennen mittausta
  for (const p of polut) await api.get(ORIGIN + p);
  const ajat = [], virheet = [], etagit = {};
  const t0 = Date.now();
  for (let k = 0; k < KIERROKSET; k++) {
    await Promise.all(polut.flatMap((p) => Array.from({ length: RINNAKKAIN }, async () => {
      const a = Date.now();
      try {
        const r = await api.get(ORIGIN + p, { timeout: 15000 });
        const body = await r.text();
        ajat.push(Date.now() - a);
        let j = null; try { j = JSON.parse(body); } catch (e) { /* - */ }
        if (r.status() !== 200 || j === null) virheet.push(`${p} HTTP ${r.status()}`);
        else if (/Fatal error|Warning:|Notice:|Deprecated:/.test(body)) virheet.push(`${p}: PHP-varoitus vastauksessa`);
        const e = r.headers()['etag'] || '';
        (etagit[p] = etagit[p] || new Set()).add(e);
      } catch (e) { virheet.push(`${p}: ${e.message.split('\n')[0]}`); }
    })));
  }
  const kesto = Date.now() - t0;
  ajat.sort((x, y) => x - y);
  const p95 = ajat[Math.min(ajat.length - 1, Math.floor(ajat.length * 0.95))] ?? Infinity;
  const n = polut.length * RINNAKKAIN * KIERROKSET;
  rec('api-kuorma', `${n} pyyntöä (${RINNAKKAIN} rinnakkain × ${polut.length} päätepistettä × ${KIERROKSET}): kaikki 200 + JSON`,
      virheet.length === 0 && ajat.length === n, virheet.slice(0, 3).join('; ') || `${ajat.length}/${n}`);
  // Yksisäikeinen php -S jonouttaa rinnakkaiset pyynnöt, joten raja on väljä: mittaa regressiota, ei palvelimen nopeutta
  rec('api-kuorma', 'p95-vasteaika jonossa alle 3 s', p95 < 3000, `p95 ${p95} ms, mediaani ${ajat[Math.floor(ajat.length / 2)]} ms, ${Math.round(n / (kesto / 1000))} pyyntöä/s`);
  const vaihtelevat = Object.entries(etagit).filter(([, v]) => v.size !== 1).map(([p]) => p);
  rec('api-kuorma', 'ETag pysyy samana kuorman alla (sama data → sama tunniste)', vaihtelevat.length === 0, vaihtelevat.join(', ') || 'ok');
  // Ehdollinen pyyntö toimii yhä kuorman jälkeen
  const st = await api.get(ORIGIN + '/api/v1/status');
  const c = await api.get(ORIGIN + '/api/v1/status', { headers: { 'If-None-Match': st.headers()['etag'] || '-' } });
  rec('api-kuorma', 'kuorman jälkeen If-None-Match → 304', c.status() === 304, `HTTP ${c.status()}`);
}

/* ---------- 7f-p. Varmuuskopion palautustesti: varmuuskopio → palautus ERILLISEEN testikantaan, vertailu ---------- */
function checkPalautus(haveDb) {
  if (!haveDb) return;
  const KANTA = 'manalas_palautus_test';
  const tuotanto = process.env.TEST_DB_NAME || 'manalas_test';
  try {
    execFileSync('mysql', mysqlArgs(['-N', '-B', '-e', 'SELECT 1']).slice(0, -1).concat(KANTA), { env: mysqlEnv(), stdio: 'pipe' });
  } catch (e) {
    rec('palautus', `testikanta ${KANTA} puuttuu — palautustesti ohitettu`, true, 'CI luo kannan; paikallisesti: CREATE DATABASE + GRANT');
    return;
  }
  const VK = path.join(SRC, 'varmuuskopio');
  const kansio = fs.mkdtempSync(path.join(os.tmpdir(), 'manala-vk-'));
  const conf = path.join(kansio, 'palautus_conf.php');
  const kirjoitaConf = (db) => fs.writeFileSync(conf, `<?php return ['host' => ${JSON.stringify(process.env.TEST_DB_HOST || '127.0.0.1')}, 'db' => ${JSON.stringify(db)}, `
    + `'user' => ${JSON.stringify(process.env.TEST_DB_USER || 'manalas_test')}, 'pass' => ${JSON.stringify(process.env.TEST_DB_PASS || 'manalas_test')}];\n`);
  const env = { ...process.env, MANALA_DB_CONFIG: path.join(FIX, 'db_config.test.php'), MANALA_BACKUP_DIR: kansio, MANALA_PALAUTUS_CONFIG: conf };
  const aja = (skripti) => {
    try { return { koodi: 0, out: execFileSync('php', [path.join(VK, skripti)], { env, stdio: 'pipe' }).toString() }; }
    catch (e) { return { koodi: e.status, out: String(e.stdout || '') + String(e.stderr || '') }; }
  };
  const rivit = () => Number(dbQuery('SELECT COUNT(*) FROM zinas'));
  try {
    const ennen = rivit();
    const vk = aja('varmuuskopio.php');
    const gz = fs.readdirSync(kansio).filter((f) => /^manalas-\d{4}-\d\d-\d\d\.sql\.gz$/.test(f));
    rec('palautus', 'varmuuskopio + manifesti syntyvät', vk.koodi === 0 && gz.length === 1 && fs.existsSync(path.join(kansio, gz[0].replace('.sql.gz', '.json'))), vk.out.slice(0, 200));
    kirjoitaConf(KANTA);
    let r = aja('palautustesti.php');
    let tulos = {}; try { tulos = JSON.parse(fs.readFileSync(path.join(kansio, 'palautustesti.json'), 'utf8')); } catch (e) { /* - */ }
    const odotetutTaulut = Number(dbQuery(`SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_type = 'BASE TABLE'`));
    rec('palautus', 'palautus testikantaan: taulut ja rivimäärät täsmäävät', r.koodi === 0 && tulos.ok === true && tulos.tables === odotetutTaulut && tulos.rows > 0,
        `koodi ${r.koodi}, ${tulos.tables} taulua, ${tulos.rows} riviä ${(tulos.errors || []).join('; ')}`);
    const jaljella = execFileSync('mysql', mysqlArgs(['-N', '-B', '-e', 'SHOW TABLES']).slice(0, -1).concat(KANTA), { env: mysqlEnv() }).toString().trim();
    rec('palautus', 'testikanta tyhjennetään testin jälkeen', jaljella === '', jaljella.split('\n').slice(0, 3).join(', '));
    // Suojaus: tuotantokantaan (tässä: sivuston testikanta) ei palauteta koskaan
    kirjoitaConf(tuotanto);
    r = aja('palautustesti.php');
    rec('palautus', 'kieltäytyy palauttamasta sivuston omaan kantaan', r.koodi === 1 && rivit() === ennen, `koodi ${r.koodi}, zinas ${ennen} → ${rivit()}`);
    // Rikkinäinen uusin varmuuskopio havaitaan
    kirjoitaConf(KANTA);
    fs.writeFileSync(path.join(kansio, 'manalas-2099-01-01.sql.gz'), 'ei gzip');
    r = aja('palautustesti.php');
    try { tulos = JSON.parse(fs.readFileSync(path.join(kansio, 'palautustesti.json'), 'utf8')); } catch (e) { tulos = {}; }
    rec('palautus', 'rikkinäinen varmuuskopio → epäonnistuu ja kirjaa virheen', r.koodi === 1 && tulos.ok === false && (tulos.errors || []).length > 0,
        `koodi ${r.koodi} ${(tulos.errors || []).join('; ')}`);
    rec('palautus', 'tulostiedostossa vain yhteenveto (ei tunnuksia)', Object.keys(tulos).every((k) => ['time', 'backup', 'ok', 'tables', 'rows', 'errors', 'seconds'].includes(k)),
        Object.keys(tulos).join(', '));
  } finally {
    fs.rmSync(kansio, { recursive: true, force: true });
  }
}

/* ---------- 7f. Julkinen API (/api/v1): JSON, CORS, ETag/304, virheet RFC 9457 -muodossa ---------- */
async function checkApi(api, haveDb) {
  const get = async (p, opt = {}) => { const r = await api.fetch(ORIGIN + p, opt); let j = null; try { j = JSON.parse(await r.text()); } catch (e) { /* - */ } return { r, j }; };
  let { r, j } = await get('/api/v1');
  rec('api', 'hakemisto listaa päätepisteet', r.status() === 200 && Array.isArray(j?.endpoints) && j.endpoints.length >= 5, `HTTP ${r.status()}`);
  ({ r, j } = await get('/api/v1/openapi.json'));
  rec('api', 'OpenAPI 3.1 -kuvaus', r.status() === 200 && j?.openapi === '3.1.0' && !!j?.paths?.['/status'], `HTTP ${r.status()}`);
  ({ r, j } = await get('/api/v1/status'));
  const etag = r.headers()['etag'] || '';
  rec('api', 'status: tila, CORS ja ETag', r.status() === 200 && ['ok', 'warn', 'crit', 'none'].includes(j?.state)
      && r.headers()['access-control-allow-origin'] === '*' && etag !== '' && Array.isArray(j?.jobs), `HTTP ${r.status()} ${j?.state}`);
  const c = await api.fetch(ORIGIN + '/api/v1/status', { headers: { 'If-None-Match': etag } });
  rec('api', 'status: sama ETag -> 304', c.status() === 304, `HTTP ${c.status()}`);
  const tj = (id) => (j?.jobs || []).find((x) => x.id === id) || {};
  rec('api', 'status: taustatöiden onnistumisprosentti 30 päivältä (tila-työllä ei prosenttia)',
      tj('laika_dati').on_time_pct === 99.8 && tj('laika_dati').on_time_days === 30 && tj('tila').on_time_pct === null,
      JSON.stringify([tj('laika_dati'), tj('tila')]));
  const rs = j?.backup?.restore || {};
  rec('api', 'status: varmuuskopion palautustesti (taulut, rivit, ei tiedostonimiä)',
      rs.ok === true && rs.tables === 6 && rs.rows === 1234 && j?.backup?.copies === 8 && !('backup' in rs) && tj('palautustesti').state === 'ok', JSON.stringify(j?.backup));
  const sivu = await (await api.fetch(ORIGIN + '/statuss?lang=fi')).text();
  const rsSivu = (sivu.match(/palautustesti <span class="st-c-ok">onnistui<\/span>[\s\S]{0,200}?\(6 taulua, 1.234 riviä\)/) || [''])[0];
  rec('api', 'tilasivu: palautustestin tulos varmuuskopiorivillä', rsSivu !== '', rsSivu.replace(/\s+/g, ' ').slice(0, 120));
  rec('api', 'tilasivu: 30 päivän onnistumisprosentti -sarake', sivu.includes('>30 pv<') && sivu.includes('ajallaan viimeisten 30 päivän') && sivu.includes('99,8\u202F%') && sivu.includes('96,4\u202F%'), '');
  ({ r, j } = await get('/api/v1/quality'));
  rec('api', 'quality: testimäärät ja Lighthouse', r.status() === 200 && j?.tests?.total > 0 && typeof j?.lighthouse?.performance === 'number', `HTTP ${r.status()}`);
  ({ r, j } = await get('/api/v1/weather/vitrupe'));
  rec('api', 'weather/vitrupe: ennuste ja aurinko', r.status() === 200 && Array.isArray(j?.forecast) && j.forecast.length > 0 && !!j?.sun?.sunrise, `HTTP ${r.status()}`);
  rec('api', 'weather/vitrupe: meriveden lämpö mitattu (LVĢMC Salacgrīva)', j?.sea?.water_source === 'lvgmc' && j?.sea?.water_station === 'Salacgrīva' && typeof j?.sea?.water_temp === 'number', JSON.stringify(j?.sea || null));
  ({ r, j } = await get('/api/v1/weather/vidzeme'));
  rec('api', 'weather/vidzeme: neljä kaupunkia ja joet', r.status() === 200 && j?.towns?.length === 4 && Array.isArray(j?.rivers), `HTTP ${r.status()}`);
  if (haveDb) {
    ({ r, j } = await get('/api/v1/news?limit=2&lang=fi'));
    rec('api', 'news: rajaus ja osoitteet, ei luonnoksia', r.status() === 200 && j?.items?.length > 0 && j.items.length <= 2
        && j.items.every(i => i.url.includes('/blogi/') && i.url.includes('lang=fi')) && !JSON.stringify(j).includes('piilotettu'), `HTTP ${r.status()}`);
  }
  ({ r, j } = await get('/api/v1/news?limit=99'));
  rec('api', 'virheellinen parametri -> 400 problem+json', r.status() === 400 && (r.headers()['content-type'] || '').startsWith('application/problem+json')
      && j?.parameter === 'limit', `HTTP ${r.status()}`);
  ({ r, j } = await get('/api/v1/olematon'));
  rec('api', 'tuntematon päätepiste -> 404 problem+json', r.status() === 404 && j?.status === 404, `HTTP ${r.status()}`);
  ({ r } = await get('/api/v1/status', { method: 'POST' }));
  rec('api', 'kirjoitus estetty -> 405', r.status() === 405 && (r.headers()['allow'] || '').includes('GET'), `HTTP ${r.status()}`);
}

/* Lomakkeet kestävät oudon syötteen: taulukoksi muotoiltu kenttä (nimi[]=…) ei saa kaataa sivua (500),
   ja istuntoeväste on HttpOnly + SameSite (ei JavaScriptille eikä muiden sivustojen lomakkeille). */
async function checkLomakeSyote(api, haveDb) {
  if (!haveDb) return;
  const g = await api.get(ORIGIN + '/viesu_gramata');
  const cookie = g.headers()['set-cookie'] || '';
  rec('lomakkeet', 'istuntoeväste HttpOnly ja SameSite=Lax', /HttpOnly/i.test(cookie) && /SameSite=Lax/i.test(cookie), cookie || 'ei evästettä');
  for (const [sivu, kentat] of [['/viesu_gramata', 'csrf[]=a&nosaukums[]=x&zina[]=y&saite[]=z&tips[]=q'],
                                ['/palaute', 'csrf[]=a&name[]=x&email[]=y&msg[]=z&lang[]=q']]) {
    const r = await api.post(ORIGIN + sivu, { data: kentat, headers: { 'Content-Type': 'application/x-www-form-urlencoded' } });
    const body = await r.text();
    rec('lomakkeet', `${sivu}: taulukkokenttä ei kaada sivua`, r.status() === 200 && !PHP_ERR.test(body), `HTTP ${r.status()}`);
  }
}

async function checkLaskuri(api, haveDb) {
  if (!haveDb) return;
  const ua = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) Chrome/140.0 Safari/537.36';
  const send = (form, headers = {}) => api.post(ORIGIN + '/laskuri.php',
    { form, headers: { Origin: ORIGIN, 'User-Agent': ua, ...headers }, maxRedirects: 0 });
  const count = (obj) => Number(dbQuery(`SELECT COALESCE(SUM(skaits),0) FROM statistika WHERE objekts='${obj}'`) || 0);

  let r = await send({ t: 'sivu', p: '/blogi/1-marraskuinen-aamu', k: 'fi' });
  rec('laskuri', 'sivun katselu tallentuu (taulu luodaan itse)', r.status() === 204 && count('/blogi/1') === 1, `HTTP ${r.status()}`);
  await send({ t: 'sivu', p: '/blogi.php', k: 'lv' });
  rec('laskuri', 'vanha osoite blogi.php lasketaan sivulle /blogi', count('/blogi') === 1);
  await send({ t: 'tapahtuma', n: 'link_click', c: 'github', k: 'lv' });
  rec('laskuri', 'tapahtuma (linkkiklikkaus) tallentuu', count('link_click:github') === 1);
  for (const [nimi, form, headers] of [
    ['tuntematon polku', { t: 'sivu', p: '/wp-login.php', k: 'lv' }, {}],
    ['julkaisematon luonnos', { t: 'sivu', p: '/blogi/3-piilotettu', k: 'lv' }, {}],
    ['tuntematon tapahtuma', { t: 'tapahtuma', n: 'hakkeri', c: 'x', k: 'lv' }, {}],
    ['vieras sivusto (Origin)', { t: 'sivu', p: '/joga', k: 'lv' }, { Origin: 'https://paha.example' }],
    ['robotti', { t: 'sivu', p: '/joga', k: 'lv' }, { 'User-Agent': 'Googlebot/2.1' }],
  ]) {
    const ennen = Number(dbQuery('SELECT COALESCE(SUM(skaits),0) FROM statistika') || 0);
    await send(form, headers);
    rec('laskuri', `${nimi} ei kasvata laskuria`, Number(dbQuery('SELECT COALESCE(SUM(skaits),0) FROM statistika') || 0) === ennen);
  }
  const rivi = dbQuery("SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'statistika'");
  rec('laskuri', 'taulussa ei ole kävijäkohtaisia sarakkeita (vain päivä, tyyppi, kohde, kieli, määrä)', String(rivi).trim() === '5', `sarakkeita ${rivi}`);
}

/* ---------- 7c1. Asettelun vakaus (CLS): jokainen sivu tyhjällä välimuistilla ja hitaalla verkolla
   (fontit 1,2 s, muut tiedostot 0,3 s viiveellä), vieritettynä loppuun asti. Mitataan kuten Chrome ja
   analytics.js: suurin istuntoikkuna, ei käyttäjän aiheuttamia siirtymiä. Raja 0,1 = Googlen "hyvä". ---------- */
const CLS_RAJA = 0.1;
async function checkCls(browser, pages) {
  const tyot = [];
  for (const p of pages) for (const [vpName, vp] of Object.entries(CFG.viewports)) tyot.push({ p, vpName, vp });
  const mittaa = async ({ p, vp }) => {
    const ctx = await browser.newContext({ viewport: vp });
    try {
      await ctx.route(/\.(woff2?|ttf|otf|css|js|jpe?g|png|webp|avif|gif|svg)(\?|$)/i, async r => {
        await new Promise(ok => setTimeout(ok, /\.(woff2?|ttf|otf)(\?|$)/i.test(r.request().url()) ? 1200 : 300));
        await r.continue().catch(() => {});
      });
      await ctx.addInitScript(() => {
        window.__siirtymat = [];
        try {
          new PerformanceObserver(l => l.getEntries().forEach(e => {
            if (e.hadRecentInput) return;
            const lahde = (e.sources || []).map(x => x.node && x.node.nodeType === 1
              ? x.node.tagName.toLowerCase() + (x.node.id ? '#' + x.node.id : '') + (typeof x.node.className === 'string' && x.node.className ? '.' + x.node.className.trim().split(/\s+/)[0] : '')
              : '#text')[0] || '?';
            window.__siirtymat.push({ t: e.startTime, v: e.value, lahde });
          })).observe({ type: 'layout-shift', buffered: true });
        } catch (e) { /* - */ }
      });
      const tab = await ctx.newPage();
      await tab.goto(ORIGIN + p.path, { waitUntil: 'load', timeout: 30000 });
      await tab.waitForTimeout(700);
      const korkeus = await tab.evaluate(() => Math.min(document.documentElement.scrollHeight, 8000));
      for (let y = vp.height; y < korkeus; y += vp.height) {
        await tab.evaluate(y => window.scrollTo(0, y), y);
        await tab.waitForTimeout(120);
      }
      await tab.waitForTimeout(500);
      const s = await tab.evaluate(() => window.__siirtymat);
      let suurin = 0, ikkuna = 0, eka = 0, vika = 0, lahteet = {}, suurimmanLahteet = {};
      for (const e of s) {
        if (ikkuna && e.t - vika < 1000 && e.t - eka < 5000) { ikkuna += e.v; } else { ikkuna = e.v; eka = e.t; lahteet = {}; }
        vika = e.t;
        lahteet[e.lahde] = (lahteet[e.lahde] || 0) + e.v;
        if (ikkuna > suurin) { suurin = ikkuna; suurimmanLahteet = { ...lahteet }; }
      }
      const mista = Object.entries(suurimmanLahteet).sort((a, b) => b[1] - a[1]).slice(0, 3).map(([k, v]) => `${k} ${v.toFixed(3)}`).join(', ');
      return { suurin, mista };
    } finally {
      await ctx.close();
    }
  };
  /* Ajoitusriippuvainen yksittäinen hyppy (esim. fontti vaihtuu juuri vierityksen aikana hitaalla CI-koneella)
     mitataan uudelleen kerran; toistuva asetteluvika kaatuu molemmilla kerroilla. */
  const yksi = async (tyo) => {
    const { p, vpName } = tyo;
    try {
      let m = await mittaa(tyo), lisa = '';
      if (m.suurin > CLS_RAJA) {
        const eka = m;
        m = await mittaa(tyo);
        lisa = ` (1. mittaus ${eka.suurin.toFixed(3)}: ${eka.mista}; toistettu)`;
      }
      rec('asettelun vakaus', `${p.name} (${vpName}): CLS ${m.suurin.toFixed(3)} ≤ ${CLS_RAJA}`, m.suurin <= CLS_RAJA, (m.mista || '') + lisa);
    } catch (e) {
      rec('asettelun vakaus', `${p.name} (${vpName}): CLS`, false, e.message.split('\n')[0]);
    }
  };
  for (let i = 0; i < tyot.length; i += 4) await Promise.all(tyot.slice(i, i + 4).map(yksi));
}

/* ---------- 7c1b. Kasvukaavion virstanpylväät: numero avaa kortin merkin kohdalle (hiiri ja näppäimistö) ---------- */
async function checkVirstanpylvaat(browser) {
  for (const [vpName, vp] of Object.entries(CFG.viewports)) {
    const ctx = await browser.newContext({ viewport: vp });
    const page = await ctx.newPage();
    try {
      await page.goto(ORIGIN + '/arhitektura?lang=fi', { waitUntil: 'load' });
      const merkit = await page.locator('.ar-growth__stone').count();
      const kortit = await page.locator('.ar-stone-card').count();
      rec('virstanpylväät', `${vpName}: merkit ja kortit (${merkit}), kortit aluksi piilossa`, merkit >= 5 && merkit === kortit
          && await page.locator('.ar-stone-card:not([hidden])').count() === 0, `merkkejä ${merkit}, kortteja ${kortit}`);
      const g = page.locator('.ar-growth__stone').last();
      await g.scrollIntoViewIfNeeded();
      await g.locator('rect:not(.ar-growth__hit)').click();          // numeropilleri, kuten kävijä napauttaa
      const kortti = page.locator('.ar-stone-card:not([hidden])');
      const nakyy = await kortti.count() === 1 && await kortti.isVisible();
      const laatikko = nakyy ? await kortti.boundingBox() : null;
      const fig = await page.locator('.ar-growth').boundingBox();
      rec('virstanpylväät', `${vpName}: napautus avaa kortin kaavion sisälle`, nakyy && laatikko.x >= fig.x - 1 && laatikko.x + laatikko.width <= fig.x + fig.width + 1
          && await g.getAttribute('aria-expanded') === 'true' && await page.locator('.ar-stones li.is-active').count() >= 1,
          laatikko ? JSON.stringify({ x: Math.round(laatikko.x), w: Math.round(laatikko.width), figX: Math.round(fig.x), figW: Math.round(fig.width) }) : 'ei korttia');
      await page.keyboard.press('Escape');
      const ekaMerkki = page.locator('.ar-growth__stone').first();
      await ekaMerkki.focus();
      await page.keyboard.press('Enter');
      const fokus = await page.evaluate(() => document.activeElement && document.activeElement.className);
      rec('virstanpylväät', `${vpName}: näppäimistö (Escape sulkee, Enter avaa ja vie fokuksen kortille)`,
          await page.locator('.ar-stone-card:not([hidden])').count() === 1 && fokus === 'ar-stone-card__x', String(fokus));
      await page.keyboard.press('Escape');
      rec('virstanpylväät', `${vpName}: Escape sulkee ja palauttaa fokuksen merkkiin`,
          await page.locator('.ar-stone-card:not([hidden])').count() === 0
          && await page.evaluate(() => document.activeElement && document.activeElement.classList.contains('ar-growth__stone')), '');
    } catch (e) {
      rec('virstanpylväät', `${vpName}: virstanpylväät`, false, e.message.split('\n')[0]);
    } finally {
      await ctx.close();
    }
  }
}

/* ---------- 7c1c. Tietovirtakaavio: reitin korostus ja kortti viimeisestä ajosta (data /api/v1/status-päätepisteestä) ---------- */
async function checkTietovirta(browser) {
  for (const [vpName, vp] of Object.entries(CFG.viewports)) {
    const ctx = await browser.newContext({ viewport: vp });
    const page = await ctx.newPage();
    try {
      await page.goto(ORIGIN + '/arhitektura?lang=fi', { waitUntil: 'load' });
      const solmuja = await page.locator('.ar-flow__node[role="button"]').count();
      rec('tietovirta', `${vpName}: solmut ovat painikkeita, kortti aluksi piilossa`, solmuja >= 20 && await page.locator('#ar-flow-card').isHidden(), `solmuja ${solmuja}`);
      const laatu = page.locator('.ar-flow__node[data-id="laatu"]');
      await laatu.scrollIntoViewIfNeeded();
      await page.waitForTimeout(400);
      await laatu.locator('rect').hover();
      const korostus = await page.evaluate(() => [document.querySelector('.ar-flow__svg').classList.contains('is-focus'),
        document.querySelectorAll('.ar-flow__edge.is-on').length, document.querySelectorAll('.ar-flow__node.is-on').length,
        !!document.querySelector('.ar-flow__node.is-on[data-id="laatu.json"]') && !!document.querySelector('.ar-flow__node.is-on[data-id="/portfolio"]')
        && !document.querySelector('.ar-flow__node.is-on[data-id="laiks.json"]')]);
      rec('tietovirta', `${vpName}: hiiri solmun päällä korostaa sen reitin (lähteet → laatu.py → laatu.json → sivut)`,
          korostus[0] && korostus[1] >= 4 && korostus[3], JSON.stringify(korostus));
      await laatu.locator('rect').click();
      const kortti = page.locator('#ar-flow-card');
      await page.waitForFunction(() => /sitten|myöhässä|ajallaan/.test(document.querySelector('#ar-flow-card .ar-flow-card__live')?.textContent || ''), null, { timeout: 5000 }).catch(() => {});
      const teksti = await kortti.innerText().catch(() => '');
      const k = await kortti.boundingBox(), f = await page.locator('.ar-flow').boundingBox();
      rec('tietovirta', `${vpName}: napautus avaa kortin (lähteet, kohde, viimeisin ajo API:sta) kaavion sisälle`,
          await kortti.isVisible() && teksti.includes('laatu.py') && teksti.includes('laatu.json') && /Viimeksi ajettu\s+.*(sitten|ajallaan|myöhässä)/.test(teksti)
          && k && k.x >= f.x - 1 && k.x + k.width <= f.x + f.width + 1, teksti.replace(/\s+/g, ' ').slice(0, 160));
      await page.keyboard.press('Escape');
      rec('tietovirta', `${vpName}: Escape sulkee kortin ja poistaa korostuksen`, await kortti.isHidden()
          && await page.evaluate(() => !document.querySelector('.ar-flow__svg').classList.contains('is-focus')), '');
      const data = page.locator('.ar-flow__node[data-id="tila.json"]');
      await data.focus();
      await page.keyboard.press('Enter');
      await page.waitForTimeout(300);
      const linkki = await page.locator('#ar-flow-card .ar-flow-card__api a').getAttribute('href').catch(() => null);
      const fokus = await page.evaluate(() => document.activeElement && document.activeElement.className);
      rec('tietovirta', `${vpName}: näppäimistö: Enter avaa datatiedoston kortin (API-linkki), fokus kortille`,
          !!linkki && new URL(linkki, ORIGIN).origin === new URL(ORIGIN).origin && new URL(linkki, ORIGIN).pathname === '/api/v1/status' && fokus === 'ar-flow-card__x', `${linkki} · ${fokus}`);
    } catch (e) {
      rec('tietovirta', `${vpName}: tietovirtakaavio`, false, e.message.split('\n')[0]);
    } finally {
      await ctx.close();
    }
  }
}

/* ---------- 7c1d. Sääkaaviot (Vidzeme ja Vitrupe): 48 h, nykyhetki näkyvissä, lukema osoittimella ja nuolinäppäimillä ---------- */
async function checkSaakaaviot(browser) {
  for (const [vpName, vp] of Object.entries(CFG.viewports)) {
    const ctx = await browser.newContext({ viewport: vp });
    const page = await ctx.newPage();
    try {
      await page.goto(ORIGIN + '/vidzeme?lang=fi', { waitUntil: 'load' });
      const tabs = page.locator('.vz-charts .sk-tabs__tab');
      const nakyvat = async () => page.locator('.vz-charts .sk-tabs__panel:not([hidden])').count();
      rec('sääkaaviot', `${vpName}: Vidzeme — neljä kaupunkia välilehdillä, yksi kaavio kerrallaan`,
          await tabs.count() === 4 && await nakyvat() === 1 && await page.locator('.vz-charts .sk[data-sk]').count() === 4, `välilehtiä ${await tabs.count()}`);
      await tabs.nth(2).click();
      rec('sääkaaviot', `${vpName}: välilehti vaihtaa kaupungin (Cēsis)`, await nakyvat() === 1
          && await page.locator('#vz-panel-cesis').isVisible() && await tabs.nth(2).getAttribute('aria-selected') === 'true', '');
      const fig = page.locator('#vz-panel-cesis .sk');
      await fig.scrollIntoViewIfNeeded();
      const nyt = page.locator('#vz-panel-cesis .sk-now');
      const nb = await nyt.boundingBox(), fb = await fig.boundingBox();
      rec('sääkaaviot', `${vpName}: nyt-viiva näkyy kaavion alueella (kapealla näytöllä vieritetty nykyhetkeen)`,
          !!nb && nb.x >= fb.x && nb.x <= fb.x + fb.width, nb ? `${Math.round(nb.x)} / ${Math.round(fb.x)}–${Math.round(fb.x + fb.width)}` : '');
      const viiva = await page.locator('#vz-panel-cesis .sk-line').first().boundingBox();
      await page.mouse.click(nb.x + 30, viiva.y + viiva.height / 2);
      const vihje = page.locator('#vz-panel-cesis .sk-tip');
      const teksti = await vihje.innerText().catch(() => '');
      rec('sääkaaviot', `${vpName}: napautus näyttää tunnin lukeman (lämpötila ja tuuli suuntineen)`,
          await vihje.isVisible() && /Lämpötila\s+[−\d]/.test(teksti) && /m\/s\s+(P|KO|I|KA|E|LO|L|LU)\b/.test(teksti), teksti.replace(/\s+/g, ' '));
      await fig.locator('.sk-scroll').focus();
      await page.keyboard.press('Escape');
      await page.keyboard.press('ArrowRight');
      const ennen = await vihje.innerText().catch(() => '');
      await page.keyboard.press('ArrowRight');
      const jalkeen = await vihje.innerText().catch(() => '');
      rec('sääkaaviot', `${vpName}: nuolinäppäimet liikkuvat tunti kerrallaan`, await vihje.isVisible() && ennen !== jalkeen && /\d{2}:00/.test(jalkeen), `${ennen.split('\n')[0]} → ${jalkeen.split('\n')[0]}`);
      rec('sääkaaviot', `${vpName}: jokien 48 h käyrät`, await page.locator('.vz-river .sk-river').count() === 3, '');
      const taivasV = await page.locator('.vz-weather .taivas .taivas__teksti').innerText().catch(() => '');
      rec('sääkaaviot', `${vpName}: Vidzemen taivas (Cēsis: vuorokaudenaika ja sää)`, /^Cēsis nyt: (yö|aamuhämärä|päivä|iltahämärä) · /.test(taivasV), taivasV);

      await page.goto(ORIGIN + '/vitrupe/?lang=fi', { waitUntil: 'load' });
      const taivas = page.locator('.lv-weather .taivas');
      const tk = await taivas.boundingBox();
      rec('sääkaaviot', `${vpName}: Vitrupen taivas (kiinteä korkeus, teksti omalla taustallaan)`,
          /^Vitrupe nyt: /.test(await taivas.locator('.taivas__teksti').innerText().catch(() => '')) && !!tk && [120, 150].includes(Math.round(tk.height)), tk ? String(Math.round(tk.height)) : '');
      const meri = page.locator('.lv-charts .sk--meri');
      rec('sääkaaviot', `${vpName}: Vitrupe — lämpötila/tuuli ja merenpinta/aallot`,
          await page.locator('.lv-charts .sk--saa').count() === 1 && await meri.count() === 1, '');
      await meri.scrollIntoViewIfNeeded();
      await meri.locator('.sk-scroll').focus();
      await page.keyboard.press('ArrowLeft');
      const mt = await meri.locator('.sk-tip').innerText().catch(() => '');
      rec('sääkaaviot', `${vpName}: merenpinnan lukema (cm) ja aallot (m)`, /Merenpinta\s+[−\d]+ cm/.test(mt) && /Aallot\s+[\d,]+ m/.test(mt), mt.replace(/\s+/g, ' '));
    } catch (e) {
      rec('sääkaaviot', `${vpName}: sääkaaviot`, false, e.message.split('\n')[0]);
    } finally {
      await ctx.close();
    }
  }
}

/* ---------- 7c1e. Sivujen väliset siirtymät (View Transitions): pagereveal-tapahtuma kertoo, tapahtuiko siirtymä ---------- */
async function checkSiirtymat(browser) {
  const ctx = await browser.newContext({ viewport: CFG.viewports[Object.keys(CFG.viewports)[0]] });
  await ctx.addInitScript(() => {
    window.addEventListener('pagereveal', (e) => { window.__siirtyma = !!e.viewTransition; });
  });
  const page = await ctx.newPage();
  try {
    const kulje = async (mista, mihin) => {
      await page.goto(ORIGIN + mista, { waitUntil: 'load' });
      await Promise.all([page.waitForURL('**' + mihin.split('?')[0] + '**'), page.evaluate((u) => { location.assign(u); }, mihin)]);
      await page.waitForLoadState('load');
      await page.waitForTimeout(150);
      return page.evaluate(() => window.__siirtyma === true);
    };
    /* Selain ohittaa siirtymän, jos uusi sivu viipyy (kuormitettu CI-kone): yksi uusintayritys ennen kaatumista,
       kuten CLS-mittauksessa. Toistuva puuttuminen kaatuu edelleen. */
    const kuljeUudelleen = async (mista, mihin) => (await kulje(mista, mihin)) || kulje(mista, mihin);
    rec('siirtymät', 'portfolio → case-sivu: sivujen välinen siirtymä', await kuljeUudelleen('/portfolio', '/portfolio/statuss'), '');
    const nimi = await page.evaluate(() => getComputedStyle(document.querySelector('.tp-title')).viewTransitionName);
    rec('siirtymät', 'case-otsikko liukuu kortista sivun otsikoksi (sama view-transition-name)', nimi === 'case-statuss', nimi);
    rec('siirtymät', 'kielenvaihto (cv lv → en) siirtymällä', await kuljeUudelleen('/cv', '/cv?lang=en'), '');
    const vt = await page.evaluate(() => [...document.styleSheets].some((ss) => { try { return [...ss.cssRules].some((r) => r.constructor.name === 'CSSViewTransitionRule' || /@view-transition/.test(r.cssText)); } catch (e) { return false; } }));
    rec('siirtymät', '@view-transition-sääntö ladattu (siirtymat.css)', vt, '');
    rec('siirtymät', 'blogi → uutinen siirtymällä', await kuljeUudelleen('/blogi', '/blogi/1-marraskuinen-aamu'), '');
  } catch (e) {
    rec('siirtymät', 'sivujen väliset siirtymät', false, e.message.split('\n')[0]);
  } finally {
    await ctx.close();
  }
}

/* ---------- 7b3. Etusivun hiukkasmaisema (hiukkaset.js): palvelin valitsee tyylin, canvas piirtää, hiiri pöyhii,
   napautus lähettää renkaan. Automaattiselaimelle vain ?hiukkaset-parametrilla (muut kuvakaappaukset pysyvät samoina) ---------- */
async function checkHiukkaset(browser) {
  const ctx = await browser.newContext({ viewport: CFG.viewports[Object.keys(CFG.viewports)[0]] });
  const page = await ctx.newPage();
  const virheet = [];
  page.on('pageerror', (e) => virheet.push(e.message));
  try {
    const html = await (await page.request.get(ORIGIN + '/')).text();
    const tyyli = (html.match(/<canvas class="hiukkaset"[^>]*data-tyyli="([a-z]+)"/) || [])[1];
    rec('hiukkaset', 'etusivulla hiukkaskerros ja palvelimen valitsema tyyli', /^(lumi|sade|sumu|tahdet|tulikarpaset|kide|valo)$/.test(tyyli || ''), String(tyyli));
    await page.goto(ORIGIN + '/', { waitUntil: 'load' });
    rec('hiukkaset', 'automaattiselaimelle ei piirretä ilman ?hiukkaset (vakaat kuvakaappaukset)', (await page.$$('canvas.hiukkaset')).length === 0, '');
    await page.goto(ORIGIN + '/?hiukkaset=tahdet', { waitUntil: 'load' });
    await page.waitForFunction(() => document.querySelector('canvas.hiukkaset')?.dataset.kaynnissa === '1', null, { timeout: 5000 });
    const d = await page.$eval('canvas.hiukkaset', (c) => ({ nyt: c.dataset.nyt, maara: +c.dataset.maara, pos: getComputedStyle(c).position, pe: getComputedStyle(c).pointerEvents }));
    rec('hiukkaset', 'canvas piirtää (?hiukkaset=tahdet), kiinteä kerros, ei ota klikkauksia', d.nyt === 'tahdet' && d.maara > 20 && d.pos === 'fixed' && d.pe === 'none', JSON.stringify(d));
    const vp = page.viewportSize();
    for (let k = 0; k < 3; k++) for (let i = 0; i < 40; i++) { await page.mouse.move(vp.width * (0.2 + i * 0.018), vp.height * (0.25 + k * 0.2)); await page.waitForTimeout(16); }
    await page.waitForFunction(() => +(document.querySelector('canvas.hiukkaset').dataset.poyhitty || 0) > 0, null, { timeout: 3000 }).catch(() => {});
    const poyhitty = await page.$eval('canvas.hiukkaset', (c) => +(c.dataset.poyhitty || 0));
    rec('hiukkaset', 'hiiren liike pöyhii hiukkasia sivuun', poyhitty > 0, `${poyhitty} hiukkasta`);
    await page.mouse.click(vp.width * 0.93, vp.height * 0.5);   /* tyhjä tausta linkkiruudukon oikealla puolella */
    rec('hiukkaset', 'napautus lähettää renkaan', (await page.$eval('canvas.hiukkaset', (c) => c.dataset.renkaat)) === '1', '');
    const linkki = await page.evaluate(() => { const a = document.querySelector('main.wrap a'); const r = a.getBoundingClientRect(); const e = document.elementFromPoint(r.x + r.width / 2, r.y + r.height / 2); return !!e && (e === a || a.contains(e)); });
    rec('hiukkaset', 'kortin linkit ovat hiukkasten päällä ja klikattavissa', linkki, '');
    for (const t of ['lumi', 'sade', 'sumu', 'tulikarpaset', 'kide', 'valo']) {
      await page.goto(ORIGIN + '/?hiukkaset=' + t + '.flow', { waitUntil: 'load' });
      await page.waitForFunction(() => document.querySelector('canvas.hiukkaset')?.dataset.kaynnissa === '1', null, { timeout: 5000 }).catch(() => {});
    }
    rec('hiukkaset', 'kaikki tyylit ja Flow-paletti piirtyvät ilman JavaScript-virheitä', virheet.length === 0, virheet.join(' | '));
  } catch (e) {
    rec('hiukkaset', 'hiukkasmaisema', false, e.message.split('\n')[0]);
  } finally {
    await ctx.close();
  }
}

/* ---------- 7b4. Karttasivu (karte.php + karte.js): aikaliukuri, pisteiden kortit, tasot, toisto ja puhelimen rajaus ---------- */
async function checkKartta(browser) {
  const vps = Object.entries(CFG.viewports);
  const ctx = await browser.newContext({ viewport: vps[0][1] });
  const page = await ctx.newPage();
  const virheet = [];
  page.on('pageerror', (e) => virheet.push(e.message));
  try {
    await page.goto(ORIGIN + '/karte', { waitUntil: 'load' });
    const alku = await page.evaluate(() => ({
      saa: document.querySelectorAll('.kt-p--saa').length, meri: !!document.querySelector('[data-p="meri"]'),
      joet: document.querySelectorAll('.kt-p--joki').length, liukuri: !document.querySelector('#kt-liukuri').disabled,
      arvo: document.querySelector('.kt-aika__arvo').textContent }));
    rec('kartta', 'viisi sääpistettä, meri ja joet kartalla; liukuri käytössä nykyhetkessä', alku.saa === 5 && alku.meri && alku.joet === 3 && alku.liukuri && /^Tagad/.test(alku.arvo), JSON.stringify(alku));
    const lue = () => page.evaluate(() => ({ t: document.querySelector('[data-pt="cesis"] [data-arvo="temp"]').textContent,
      arvo: document.querySelector('.kt-aika__arvo').textContent, tuuli: document.querySelector('[data-p="cesis"] .kt-tuuli').style.transform }));
    const ennen = await lue();
    await page.$eval('#kt-liukuri', (e) => { e.value = '9'; e.dispatchEvent(new Event('input', { bubbles: true })); });
    const jalkeen = await lue();
    rec('kartta', 'liukuri +9 h: aika, lämpötila ja tuulinuoli päivittyvät', /^\+9 h/.test(jalkeen.arvo) && (jalkeen.t !== ennen.t || jalkeen.tuuli !== ennen.tuuli), `${ennen.t} → ${jalkeen.t}, ${jalkeen.arvo}`);
    await page.click('[data-p="cesis"]');
    const kortti = await page.evaluate(() => { const k = document.getElementById('kt-kortti'); return { auki: !k.hidden, otsikko: k.querySelector('h3')?.textContent, linkki: k.querySelector('.kt-kortti__linkki')?.getAttribute('href'), kayra: !!k.querySelector('.kt-kortti__kayra'), aika: k.querySelector('.kt-kortti__aika')?.textContent }; });
    rec('kartta', 'pisteen klikkaus avaa kortin (valittu tunti, käyrä, linkki Vidzeme-sivulle)', kortti.auki && kortti.otsikko === 'Cēsis' && /\/vidzeme/.test(kortti.linkki || '') && kortti.kayra && /^\+9 h/.test(kortti.aika || ''), JSON.stringify(kortti));
    await page.keyboard.press('Escape');
    const kiinni = await page.evaluate(() => ({ piilossa: document.getElementById('kt-kortti').hidden, fokus: document.activeElement?.getAttribute('data-p') }));
    rec('kartta', 'Escape sulkee kortin ja palauttaa fokuksen pisteeseen', kiinni.piilossa && kiinni.fokus === 'cesis', JSON.stringify(kiinni));
    await page.focus('[data-p="vitrupe"]');
    await page.keyboard.press('Enter');
    const vk = await page.evaluate(() => ({ o: document.querySelector('#kt-kortti h3')?.textContent, l: document.querySelector('#kt-kortti .kt-kortti__linkki')?.getAttribute('href'), e: document.querySelector('[data-p="vitrupe"]').getAttribute('aria-expanded') }));
    rec('kartta', 'näppäimistö: Enter avaa Vitrupen kortin (linkki Vitrupen sääosioon)', vk.o === 'Vitrupe' && /\/vitrupe\/#laiks$/.test(vk.l || '') && vk.e === 'true', JSON.stringify(vk));
    await page.click('.kt-taso[data-taso="udens"]');
    const taso = await page.evaluate(() => ({ p: document.querySelector('.kt-taso[data-taso="udens"]').getAttribute('aria-pressed'), n: getComputedStyle(document.querySelector('[data-p="meri"]')).visibility }));
    rec('kartta', 'tasonappi piilottaa meren ja joet', taso.p === 'false' && taso.n === 'hidden', JSON.stringify(taso));
    await page.click('.kt-taso[data-taso="udens"]');
    await page.$eval('#kt-liukuri', (e) => { e.value = '0'; e.dispatchEvent(new Event('input', { bubbles: true })); });
    await page.click('.kt-aika__toista');
    await page.waitForTimeout(1500);
    const toisto = await page.evaluate(() => ({ p: document.querySelector('.kt-aika__toista').getAttribute('aria-pressed'), v: +document.querySelector('#kt-liukuri').value }));
    await page.click('.kt-aika__toista');
    rec('kartta', 'toisto etenee tunti kerrallaan ja pysähtyy napista', toisto.p === 'true' && toisto.v >= 1 && (await page.$eval('.kt-aika__toista', (b) => b.getAttribute('aria-pressed'))) === 'false', JSON.stringify(toisto));
    await page.keyboard.press('Escape');
    await page.click('[data-p="v-turaida"]');
    const vieta = await page.evaluate(() => { const k = document.getElementById('kt-kortti'); const a = [...k.querySelectorAll('a')];
      return { o: k.querySelector('h3')?.textContent, ulk: a.some((x) => new URL(x.href).hostname === 'www.turaida-muzejs.lv' && x.target === '_blank' && /noopener/.test(x.rel)), saa: /Cēsis|Limbaži/.test(k.textContent) }; });
    rec('kartta', 'nähtävyyden kortti: virallinen sivu uuteen välilehteen ja lähimmän paikan sää', vieta.o === 'Turaidas muzejrezervāts' && vieta.ulk && vieta.saa, JSON.stringify(vieta));
    await page.click('[data-p="kuvat"]');
    await page.waitForFunction(() => [...document.querySelectorAll('#kt-kortti img')].every((i) => i.complete && i.naturalWidth > 0), null, { timeout: 5000 }).catch(() => {});
    const kuvat = await page.evaluate(() => [...document.querySelectorAll('#kt-kortti img')].map((i) => ({ w: i.naturalWidth, alt: i.alt })));
    rec('kartta', 'Vitrupen kuvat: kuusi kuvaa kuvateksteineen ladataan vasta kortissa', kuvat.length === 6 && kuvat.every((k) => k.w === 240 && k.alt.length > 3), JSON.stringify(kuvat.slice(0, 2)));
    const johdot = await page.$$eval('.kt-johto', (l) => l.length);
    rec('kartta', 'siirretyt merkit yhdistetty oikeaan paikkaansa johtoviivalla', johdot >= 3, `${johdot} viivaa`);
    if (vps.length > 1) {
      const mob = await browser.newContext({ viewport: vps[vps.length - 1][1], isMobile: true, hasTouch: true });
      const mp = await mob.newPage();
      mp.on('pageerror', (e) => virheet.push(e.message));
      await mp.goto(ORIGIN + '/karte?lang=fi', { waitUntil: 'load' });
      await mp.tap('[data-p="valmiera"]');
      const m = await mp.evaluate(() => { const k = document.getElementById('kt-kortti'), s = document.querySelector('.kt-svg');
        return { vb: s.getAttribute('viewBox'), staattinen: getComputedStyle(k).position, alla: k.getBoundingClientRect().top >= s.getBoundingClientRect().bottom - 1,
                 yli: document.documentElement.scrollWidth - document.documentElement.clientWidth }; });
      rec('kartta', 'puhelin: kartta rajattu pisteiden alueelle, kortti kartan alla, ei vaakavieritystä', m.vb === '20 110 700 670' && m.staattinen === 'relative' && m.alla && m.yli <= 0, JSON.stringify(m));
      await mob.close();
    }
    rec('kartta', 'karttasivu ilman JavaScript-virheitä', virheet.length === 0, virheet.join(' | '));
  } catch (e) {
    rec('kartta', 'karttasivu', false, e.message.split('\n').filter(l => /intercepts|stable|waiting for locator/.test(l)).slice(0,4).join(' | '));
  } finally {
    await ctx.close();
  }
}

/* ---------- 7b5. Manalas Dungeon -tunnus (includes/tunnus.php, tunnus.js): etusivun kortti, alatunnisteet ja 404 ---------- */
async function checkTunnus(browser) {
  const ctx = await browser.newContext({ viewport: CFG.viewports[Object.keys(CFG.viewports)[0]] });
  const page = await ctx.newPage();
  const virheet = [];
  page.on('pageerror', (e) => virheet.push(e.message));
  try {
    await page.goto(ORIGIN + '/', { waitUntil: 'load' });
    const k = await page.evaluate(() => { const t = document.querySelector('.card [data-tunnus="kortti"]'); if (!t) return null;
      const s = t.querySelector('svg'), h = t.querySelector('.tunnus__hengitys');
      return { nimi: s.getAttribute('aria-label'), rooli: s.getAttribute('role'), anim: getComputedStyle(h).animationName, l: Math.round(t.getBoundingClientRect().width) }; });
    rec('tunnus', 'etusivun kortissa tunnus (nimi, hengitys, kiinteä koko)', !!k && k.nimi === 'Manalas Dungeon' && k.rooli === 'img' && k.anim === 'tunnus-hengitys' && k.l >= 40, JSON.stringify(k));
    const vp = page.viewportSize();
    await page.mouse.move(10, 10);
    await page.mouse.move(vp.width - 20, vp.height - 20, { steps: 6 });
    await page.waitForTimeout(150);
    const tx = await page.$eval('[data-tunnus="kortti"]', (t) => parseFloat(t.style.getPropertyValue('--tx') || '0'));
    rec('tunnus', 'tunnus kallistuu kohti osoitinta', tx > 0.2, `--tx ${tx}`);
    await page.waitForTimeout(2600);
    const piirto = await page.evaluate(() => { const t = document.querySelector('[data-tunnus="kortti"]');
      return { luokka: t.classList.contains('tunnus--piirtyy'), m: parseFloat(getComputedStyle(t.querySelector('.tunnus__m')).strokeDashoffset), tahti: parseFloat(getComputedStyle(t.querySelector('.tunnus__auseklis')).strokeDashoffset) }; });
    rec('tunnus', 'etusivun tunnus piirtyy esiin (rengas, tähti, M) ja jää valmiiksi', piirto.luokka && piirto.m < 0.01 && piirto.tahti < 0.01, JSON.stringify(piirto));
    const ikonit = await page.evaluate(() => [...document.querySelectorAll('link[rel="icon"], link[rel="apple-touch-icon"], link[rel="manifest"]')].map((l) => l.getAttribute('href')));
    const tiedostot = [];
    for (const u of ['/favicon.ico', '/favicon.svg', '/apple-touch-icon.png', '/site.webmanifest']) {
      const r = await page.request.get(ORIGIN + u); tiedostot.push(r.status() + ' ' + (r.headers()['content-type'] || '').split(';')[0]);
    }
    rec('tunnus', 'favicon, SVG-kuvake, puhelimen kuvake ja manifest linkitetty ja saatavilla', ikonit.length === 4 && tiedostot.every((t) => t.startsWith('200 ')) && /image\/svg\+xml/.test(tiedostot[1]), JSON.stringify({ ikonit, tiedostot }));
    await page.click('[data-tunnus="kortti"]');
    rec('tunnus', 'klikkaus pyöräyttää tähden', await page.$eval('[data-tunnus="kortti"]', (t) => t.classList.contains('tunnus--pyorii')), '');
    const alat = [];
    for (const u of ['/vidzeme', '/portfolio', '/blogi', '/karte', '/linkit']) {
      await page.goto(ORIGIN + u, { waitUntil: 'load' });
      alat.push(await page.evaluate(() => { const t = document.querySelector('footer [data-tunnus="ala"]'); return !!t && t.querySelector('svg').getAttribute('aria-hidden') === 'true' && t.getBoundingClientRect().width < 40; }));
    }
    rec('tunnus', 'pieni koristetunnus alatunnisteissa (vidzeme, portfolio, blogi, karte, linkit)', alat.every(Boolean), JSON.stringify(alat));
    await page.goto(ORIGIN + '/404.php', { waitUntil: 'load' });
    await page.mouse.move(vp.width - 30, vp.height - 30, { steps: 4 });
    await page.waitForTimeout(150);
    const l = await page.evaluate(() => { const t = document.querySelector('.nf-code [data-tunnus="leikki"]'); return t && { kulma: t.style.getPropertyValue('--kulma'), etsii: t.classList.contains('tunnus--etsii') }; });
    rec('tunnus', '404: tunnus on nolla ja kääntyy katsomaan osoitinta', !!l && /deg$/.test(l.kulma) && l.kulma !== '0deg' && !l.etsii, JSON.stringify(l));
    rec('tunnus', 'tunnus ilman JavaScript-virheitä', virheet.length === 0, virheet.join(' | '));
  } catch (e) {
    rec('tunnus', 'tunnus', false, e.message.split('\n')[0]);
  } finally {
    await ctx.close();
  }
}

/* ---------- 7b6. Revontulet: taivaspaneeli (Vitrupe, Vidzeme), kartan yötaivas ja hiukkastyyli (?revontulet-esikatselu) ---------- */
async function checkRevontulet(browser) {
  const ctx = await browser.newContext({ viewport: CFG.viewports[Object.keys(CFG.viewports)[0]] });
  const page = await ctx.newPage();
  const virheet = [];
  page.on('pageerror', (e) => virheet.push(e.message));
  try {
    await page.goto(ORIGIN + '/vitrupe/?revontulet=2', { waitUntil: 'load' });
    const v = await page.evaluate(() => { const t = document.querySelector('.taivas'); return t && { yo: t.classList.contains('taivas--yo'), rv: !!t.querySelector('.taivas__revontulet--2'), verhot: t.querySelectorAll('.taivas__revontulet i').length, teksti: t.textContent, anim: getComputedStyle(t.querySelector('.taivas__revontulet i')).animationName }; });
    rec('revontulet', 'Vitrupen taivas: esikatselussa yö, kolme liikkuvaa verhoa ja maininta tekstissä', !!v && v.yo && v.rv && v.verhot === 3 && /ziemeļblāzma/.test(v.teksti) && /rv-verho/.test(v.anim), JSON.stringify(v));
    await page.goto(ORIGIN + '/vidzeme?revontulet', { waitUntil: 'load' });
    rec('revontulet', 'Vidzemen (Cēsis) taivaalla revontulet', !!(await page.$('.taivas .taivas__revontulet--3')), '');
    await page.goto(ORIGIN + '/vitrupe/', { waitUntil: 'load' });
    rec('revontulet', 'ilman esikatselua ja ilman Kp-dataa ei revontulia', !(await page.$('.taivas__revontulet')), '');
    const meri = await page.evaluate(() => [...document.querySelectorAll('.lv-weather__small')].map((e) => e.textContent.trim()).find((t) => /Salacgrīva/.test(t)) || null);
    rec('sää', 'Vitrupe: meriveden lämpö kertoo mittausaseman (LVĢMC Salacgrīva)', meri === 'Ūdens mērījums: Salacgrīva 16:00', String(meri));
    await page.goto(ORIGIN + '/karte?revontulet=2', { waitUntil: 'load' });
    const k1 = await page.$eval('.kt-revontulet', (e) => getComputedStyle(e).opacity).catch(() => null);
    await page.$eval('#kt-liukuri', (e) => { e.value = '5'; e.dispatchEvent(new Event('input', { bubbles: true })); });
    await page.waitForTimeout(900);
    const k2 = await page.$eval('.kt-revontulet', (e) => getComputedStyle(e).opacity).catch(() => null);
    rec('revontulet', 'kartalla revontulet nykyhetkellä, liukurilla muuhun tuntiin ne häipyvät', k1 !== null && +k1 > 0.3 && k2 !== null && +k2 < 0.05, `${k1} → ${k2}`);
    await page.goto(ORIGIN + '/?hiukkaset=revontulet', { waitUntil: 'load' });
    await page.waitForFunction(() => document.querySelector('canvas.hiukkaset')?.dataset.kaynnissa === '1', null, { timeout: 5000 }).catch(() => {});
    const h = await page.$eval('canvas.hiukkaset', (c) => c.dataset.nyt).catch(() => null);
    rec('revontulet', 'etusivun hiukkastyyli revontulet piirtyy', h === 'revontulet', String(h));
    rec('revontulet', 'revontulet ilman JavaScript-virheitä', virheet.length === 0, virheet.join(' | '));
  } catch (e) {
    rec('revontulet', 'revontulet', false, e.message.split('\n')[0]);
  } finally {
    await ctx.close();
  }
}

/* ---------- 7b7. Dungeon Command Center (komento.js): Ctrl+K, haku toiminnoista, alinäkymät API:sta, näppäimistö, puhelimen nappi ---------- */
async function checkKomento(browser) {
  const vps = Object.entries(CFG.viewports);
  const ctx = await browser.newContext({ viewport: vps[0][1] });
  const page = await ctx.newPage();
  const virheet = [];
  page.on('pageerror', (e) => { if (!SIIRTYMA_OHITETTU.test(e.message)) virheet.push(e.message); });
  try {
    await page.goto(ORIGIN + '/?lang=fi', { waitUntil: 'load' });
    rec('komento', 'hakunappi kaikilla sivuilla (etusivu)', !!(await page.$('.kk-nappi')), '');
    await page.keyboard.press('Control+K');
    await page.waitForFunction(() => document.querySelectorAll('.kk[open] [role="option"]').length > 5, null, { timeout: 5000 });
    const auki = await page.evaluate(() => { const d = document.querySelector('.kk'); const k = d.querySelector('.kk__kentta');
      return { modaali: d.matches(':modal'), fokus: document.activeElement === k, rooli: k.getAttribute('role'), aktiivinen: !!document.getElementById(k.getAttribute('aria-activedescendant') || 'x'), otsikko: d.querySelector('h2').textContent }; });
    rec('komento', 'Ctrl+K avaa modaalin dialogin, fokus hakukentässä (combobox + aktiivinen rivi)', auki.modaali && auki.fokus && auki.rooli === 'combobox' && auki.aktiivinen && /komentokeskus/i.test(auki.otsikko), JSON.stringify(auki));
    await page.keyboard.type('weather');
    const eka = await page.$eval('.kk [aria-selected="true"] .kk__nimi', (e) => e.textContent).catch(() => '');
    rec('komento', 'haku löytää toiminnon toisella kielellä ("weather" → Sää nyt)', eka === 'Sää nyt', eka);
    await page.keyboard.press('Enter');
    await page.waitForFunction(() => [...document.querySelectorAll('.kk [role="option"] .kk__nimi')].some((e) => /Vitrupe .*°C/.test(e.textContent)), null, { timeout: 5000 }).catch(() => {});
    const saa = await page.$$eval('.kk [role="option"] .kk__nimi', (l) => l.map((e) => e.textContent));
    rec('komento', 'sää-toiminto hakee lämpötilat API:sta (Vitrupe ja kaupungit)', saa.some((t) => /Vitrupe .*°C/.test(t)) && saa.some((t) => /Cēsis/.test(t)), saa.slice(0, 4).join(' | '));
    await page.keyboard.press('Backspace');
    await page.keyboard.type('cesis');
    const ces = await page.$$eval('.kk [role="option"] .kk__nimi', (l) => l.map((e) => e.textContent));
    rec('komento', 'tarkkeeton haku: "cesis" löytää Vidzemen', ces.includes('Koe Vidzeme'), ces.join(' | '));
    await page.fill('.kk__kentta', 'api:n tila');
    await page.keyboard.press('Enter');
    await page.waitForFunction(() => /\d+ \/ \d+/.test(document.querySelector('.kk__lista').textContent), null, { timeout: 5000 }).catch(() => {});
    rec('komento', 'tila-toiminto näyttää testit ja käytettävyyden', /Testit: \d+ \/ \d+/.test(await page.$eval('.kk__lista', (e) => e.textContent)), '');
    await page.keyboard.press('Escape');
    const kiinni = await page.evaluate(() => !document.querySelector('.kk').open);
    rec('komento', 'Esc sulkee', kiinni, '');
    await page.keyboard.press('Control+K');
    await page.waitForSelector('.kk[open] [role="option"]');
    await page.keyboard.type('englanniksi');
    await Promise.all([page.waitForURL(/lang=en/, { timeout: 5000 }), page.keyboard.press('Enter')]);
    rec('komento', 'kielen vaihto toiminnolla (Vaihda englanniksi → ?lang=en)', /lang=en/.test(page.url()), page.url());
    await page.goto(ORIGIN + '/vidzeme', { waitUntil: 'load' });
    await page.keyboard.press('Control+K');
    await page.waitForSelector('.kk[open] [role="option"]');
    await page.keyboard.type('kronik');
    await Promise.all([page.waitForURL(/\/hronika/, { timeout: 5000 }), page.keyboard.press('Enter')]);
    rec('komento', 'sivuhaku vie kronikkaan (latviankielinen sivu, suomenkielinen hakusana)', /\/hronika/.test(page.url()), page.url());

    /* Tällä sivulla: sivun omat toiminnot (kartta, kronikka) ja hypyt otsikoihin */
    const avaaJaKirjoita = async (teksti) => {
      await page.keyboard.press('Control+K');
      await page.waitForSelector('.kk[open] [role="option"]');
      if (teksti) { await page.keyboard.type(teksti); await page.waitForTimeout(120); }
      return page.$eval('.kk [aria-selected="true"] .kk__nimi', (e) => e.textContent).catch(() => '');
    };
    const suljettu = () => page.waitForFunction(() => !document.querySelector('.kk').open, null, { timeout: 3000 }).then(() => true, () => false);
    await page.goto(ORIGIN + '/karte?lang=fi', { waitUntil: 'load' });
    await avaaJaKirjoita('');
    const ryhmat = await page.$$eval('.kk__ryhma', (l) => l.map((e) => e.textContent));
    rec('komento', 'kartalla "Tällä sivulla" -ryhmä ensimmäisenä (aika, toisto, tasot)', ryhmat[0] === 'Tällä sivulla'
        && await page.$$eval('.kk__rivi--tama .kk__nimi', (l) => l.some((e) => e.textContent === 'Toista tulevat tunnit')), ryhmat.join(' | '));
    await page.keyboard.press('Escape');
    /* "Huomenna tähän aikaan" (+24 h) on aina liukurin alueella; "Huomenna klo 12" vain iltapäivisin (alue ±24 h) */
    const huom = await avaaJaKirjoita('huomenna tähän');
    await page.keyboard.press('Enter');
    const k1 = await suljettu();
    const aika = await page.evaluate(() => ({ v: +document.querySelector('.kt-aika__liukuri').value, fokus: document.activeElement.classList.contains('kt-aika__liukuri'),
      teksti: document.querySelector('.kt-aika__arvo').textContent }));
    rec('komento', 'kartta: "huomenna tähän" siirtää aikaliukurin +24 h, fokus liukurissa', huom === 'Huomenna tähän aikaan' && k1 && aika.v === 24 && aika.fokus, `${huom} ${JSON.stringify(aika)}`);
    if (await page.evaluate(() => document.querySelector('.kk').open)) await page.keyboard.press('Escape');
    const taso = await avaaJaKirjoita('piilota sää');
    await page.keyboard.press('Enter');
    await suljettu();
    const piilossa = await page.evaluate(() => document.querySelector('.kt').classList.contains('kt--ei-saa'));
    const takaisin = await avaaJaKirjoita('näytä sää');
    await page.keyboard.press('Escape');
    rec('komento', 'kartta: tason piilotus, jonka jälkeen tarjolla "Näytä taso"', taso === 'Piilota taso: Sää' && piilossa && takaisin === 'Näytä taso: Sää', `${taso} ${piilossa} ${takaisin}`);
    const joki = await avaaJaKirjoita('avaa salaca');
    await page.keyboard.press('Enter');
    await suljettu();
    const kortti = await page.evaluate(() => ({ auki: !document.getElementById('kt-kortti').hidden, fokus: document.activeElement.getAttribute('data-p') }));
    rec('komento', 'kartta: pisteen kortin avaus nimellä', /^Avaa: Salaca/.test(joki) && kortti.auki && !!kortti.fokus, `${joki} ${JSON.stringify(kortti)}`);
    await page.goto(ORIGIN + '/hronika?lang=fi', { waitUntil: 'load' });
    const suod = await avaaJaKirjoita('tietoturva');
    await page.keyboard.press('Enter');
    await suljettu();
    const luokka = await page.$eval('.hr-suodatin__nappi[aria-pressed="true"]', (e) => e.dataset.luokka);
    rec('komento', 'kronikka: "tietoturva" valitsee luokkasuodattimen', suod === 'Näytä: Tietoturva' && luokka === 'drosiba', `${suod} ${luokka}`);
    await page.goto(ORIGIN + '/arhitektura?lang=fi', { waitUntil: 'load' });
    const osio = await avaaJaKirjoita('');
    await page.keyboard.press('Enter');
    await suljettu();
    await page.waitForTimeout(900);
    const hyppy = await page.evaluate(() => ({ y: Math.round(scrollY), tag: document.activeElement.tagName, teksti: document.activeElement.textContent.trim() }));
    rec('komento', 'otsikkohyppy: Enter vierittää sivun ensimmäiseen h2-otsikkoon ja siirtää fokuksen siihen', hyppy.tag === 'H2' && hyppy.teksti === osio && hyppy.y > 100, `${osio} ${JSON.stringify(hyppy)}`);
    if (vps.length > 1) {
      const mob = await browser.newContext({ viewport: vps[vps.length - 1][1], isMobile: true, hasTouch: true });
      const mp = await mob.newPage();
      mp.on('pageerror', (e) => { if (!SIIRTYMA_OHITETTU.test(e.message)) virheet.push(e.message); });
      await mp.goto(ORIGIN + '/karte', { waitUntil: 'load' });
      await mp.tap('.kk-nappi');
      await mp.waitForSelector('.kk[open] [role="option"]', { timeout: 5000 }).catch(() => {});
      const m = await mp.evaluate(() => { const d = document.querySelector('.kk'); const r = d && d.querySelector('.kk__kehys').getBoundingClientRect();
        return { auki: !!(d && d.open), mahtuu: !!r && r.left >= 0 && r.right <= window.innerWidth, rivit: d ? d.querySelectorAll('[role="option"]').length : 0 }; });
      rec('komento', 'puhelin: hakunappi avaa komentokeskuksen, mahtuu näytölle', m.auki && m.mahtuu && m.rivit > 5, JSON.stringify(m));
      /* Kelluva nappi väistyy alas vieritettäessä ja kirjoitettaessa, ettei se peitä sivun painikkeita */
      await mp.goto(ORIGIN + '/viesu_gramata', { waitUntil: 'load' });
      const nappiTila = () => mp.$eval('.kk-nappi', (b) => ({ piilo: b.classList.contains('kk-nappi--piilo'), osoitin: getComputedStyle(b).pointerEvents }));
      await mp.evaluate(() => window.scrollTo(0, 600));
      await mp.waitForTimeout(400);
      const alas = await nappiTila();
      await mp.evaluate(() => window.scrollTo(0, 250));
      await mp.waitForTimeout(400);
      const ylos = await nappiTila();
      /* Ylös vieritettäessä nappi palaa, ellei sen paikalla ole linkkiä, painiketta tai kenttää (silloin se väistää) */
      ylos.alla = await mp.evaluate(() => [[26, innerHeight - 38], [38, innerHeight - 52], [50, innerHeight - 38]].some(([x, y]) =>
        document.elementsFromPoint(x, y).some((el) => !el.closest('.kk-nappi') && el.closest('a[href], button, input, select, textarea, label, summary, [role="button"]'))));
      await mp.focus('textarea');
      await mp.waitForTimeout(100);
      const kirjoittaa = await nappiTila();
      rec('komento', 'puhelin: hakunappi väistyy alas vieritettäessä ja kirjoitettaessa, palaa ylös vieritettäessä',
          alas.piilo && alas.osoitin === 'none' && ylos.piilo === ylos.alla && kirjoittaa.piilo, JSON.stringify({ alas, ylos, kirjoittaa }));
      /* Blogin yläosa puhelimella: ei vaakavieritystä (sisään liukuvat kortit), kielivalitsin kokonaan näkyvissä,
         otsikko kiinteiden nappien alapuolella; yksittäisen uutisen sivulla ei aikajanan palloa päivämäärän päällä */
      for (const polku of ['/blogi', '/blogi/1-marraskuinen-aamu', '/celojums']) {
        await mp.goto(ORIGIN + polku, { waitUntil: 'load' });
        await mp.waitForTimeout(300);
        const b = await mp.evaluate(() => {
          const r = (s) => { const e = document.querySelector(s); return e ? e.getBoundingClientRect() : null; };
          const kieli = r('.kv a:last-child'), paluu = r('.zinas-back'), otsikko = r('.zinas-hero h1, .zinas-eyebrow');
          const zina = document.querySelector('.zinas-wrap > .zina');
          return { leveys: window.innerWidth, kieliOikea: kieli ? Math.round(kieli.right) : null, paluuAla: paluu ? Math.round(paluu.bottom) : null,
                   otsikkoYla: otsikko ? Math.round(otsikko.top) : null, pallo: zina ? getComputedStyle(zina, '::before').content : 'none' };
        });
        rec('komento', `puhelin: ${polku} — ei vaakavieritystä, kielivalitsin näkyvissä, otsikko nappien alla`,
            b.leveys === 390 && b.kieliOikea !== null && b.kieliOikea <= 390 && (b.otsikkoYla === null || b.paluuAla === null || b.otsikkoYla >= b.paluuAla) && b.pallo === 'none',
            JSON.stringify(b));
      }
      await mob.close();
    }
    rec('komento', 'komentokeskus ilman JavaScript-virheitä', virheet.length === 0, virheet.join(' | '));
  } catch (e) {
    rec('komento', 'komentokeskus', false, e.message.split('\n')[0]);
  } finally {
    await ctx.close();
  }
}

/* ---------- 7b8. Kronikka /hronika: tapahtumat git-historiasta, luvut, suodatin, /chronicle → /hronika ---------- */
async function checkHronika(browser) {
  const ctx = await browser.newContext({ viewport: CFG.viewports[Object.keys(CFG.viewports)[0]] });
  const page = await ctx.newPage();
  const virheet = [];
  page.on('pageerror', (e) => virheet.push(e.message));
  try {
    await page.goto(ORIGIN + '/hronika?lang=en', { waitUntil: 'load' });
    const d = await page.evaluate(() => ({ kk: document.querySelectorAll('.hr-kuukausi').length, m: document.querySelectorAll('.hr-merkinta').length,
      eka: document.querySelector('.hr-merkinta .hr-merkinta__otsikko')?.textContent, sha: document.querySelectorAll('.hr-sha').length,
      kartta: !!document.getElementById('hr-map'), testit: document.querySelector('[data-luku]') !== null }));
    rec('kronikka', 'kuukausiluvut, alku (4/2026) ja git-tapahtumat commit-linkkeineen', d.kk >= 3 && d.m >= 10 && d.eka === 'The site finds a home' && d.sha >= 5 && d.kartta && d.testit, JSON.stringify(d));
    await page.click('.hr-suodatin__nappi[data-luokka="drosiba"]');
    const s = await page.evaluate(() => ({ nakyvat: [...document.querySelectorAll('.hr-merkinta')].filter((m) => !m.hidden).map((m) => m.dataset.luokka),
      painettu: document.querySelector('.hr-suodatin__nappi[data-luokka="drosiba"]').getAttribute('aria-pressed') }));
    rec('kronikka', 'luokkasuodatin näyttää vain tietoturvan (passkey, ZAP)', s.painettu === 'true' && s.nakyvat.length >= 2 && s.nakyvat.every((l) => l === 'drosiba'), JSON.stringify(s));
    await page.click('.hr-suodatin__nappi[data-luokka=""]');
    await page.waitForTimeout(1600);
    const luku = await page.$eval('[data-luku]', (e) => e.textContent.trim());
    rec('kronikka', 'luvut laskevat esiin oikeaan arvoon', /\d/.test(luku) && luku !== '0', luku);
    const r = await page.request.get(ORIGIN + '/chronicle', { maxRedirects: 0 });
    rec('kronikka', '/chronicle ohjaa kronikkaan', r.status() === 301 && /\/hronika$/.test(r.headers()['location'] || ''), `${r.status()} ${r.headers()['location']}`);
    rec('kronikka', 'kronikka ilman JavaScript-virheitä', virheet.length === 0, virheet.join(' | '));
  } catch (e) {
    rec('kronikka', 'kronikka', false, e.message.split('\n')[0]);
  } finally {
    await ctx.close();
  }
}

/* ---------- 7b9. Ohituslinkki "Siirry sisältöön": ensimmäinen Tab-kohde, näkyy fokuksessa, Enter vie pääsisältöön ---------- */
async function checkOhitus(browser) {
  const ctx = await browser.newContext({ viewport: CFG.viewports[Object.keys(CFG.viewports)[0]] });
  const page = await ctx.newPage();
  const SIVUT = ['/', '/portfolio', '/portfolio/statuss', '/cv', '/arhitektura', '/api', '/blogi', '/blogi/1-marraskuinen-aamu', '/celojums',
    '/vidzeme', '/karte', '/hronika', '/statuss', '/joga', '/pranajama', '/linkit', '/viesu_gramata', '/palaute', '/privatums', '/404.php'];
  const viat = [];
  try {
    for (const polku of SIVUT) {
      await page.goto(ORIGIN + polku, { waitUntil: 'load' });
      const piilossa = await page.$eval('.ohitus', (a) => a.getBoundingClientRect().bottom <= 0).catch(() => null);
      await page.keyboard.press('Tab');
      await page.waitForTimeout(60);
      const f = await page.evaluate(() => { const a = document.activeElement, r = a.getBoundingClientRect();
        return { ohitus: a.classList.contains('ohitus'), nakyy: r.top >= 0 && r.bottom <= innerHeight && r.width > 40, teksti: a.textContent.trim() }; });
      await page.keyboard.press('Enter');
      await page.waitForTimeout(120);
      const kohde = await page.evaluate(() => { const a = document.activeElement; return a && a.id === 'sisalto' && a.tagName === 'MAIN'; });
      if (piilossa !== true || !f.ohitus || !f.nakyy || !kohde) viat.push(`${polku}: ${JSON.stringify({ piilossa, ...f, kohde })}`);
    }
    rec('ohitus', `"Siirry sisältöön" ensimmäisenä, näkyy fokuksessa ja vie pääsisältöön (${SIVUT.length} sivua)`, viat.length === 0, viat.slice(0, 3).join(' | '));
    await page.goto(ORIGIN + '/cv?lang=fi', { waitUntil: 'load' });
    rec('ohitus', 'ohituslinkin teksti sivun kielellä', await page.$eval('.ohitus', (a) => a.textContent.trim()) === 'Siirry sisältöön', '');
  } catch (e) {
    rec('ohitus', 'ohituslinkki', false, e.message.split('\n')[0]);
  } finally {
    await ctx.close();
  }
}

/* ---------- 7c1b. Kielivalitsin: sama .kv-komponentti joka pääsivulla, kolme kieltä, nykyinen merkitty,
   linkit vievät saman sivun kieliversioon ja valitsin näkyy ruudulla (puhelimessakin) ---------- */
async function checkKielivalitsin(browser) {
  const SIVUT = ['/', '/portfolio', '/portfolio/statuss', '/cv', '/arhitektura', '/api', '/blogi', '/blogi/1-marraskuinen-aamu', '/celojums',
    '/vidzeme', '/karte', '/hronika', '/statuss', '/joga', '/pranajama', '/linkit', '/viesu_gramata', '/palaute', '/privatums', '/404.php'];
  const viat = [];
  for (const [nimi, vp] of [['tietokone', { width: 1366, height: 900 }], ['puhelin', { width: 390, height: 844 }]]) {
    const ctx = await browser.newContext({ viewport: vp, isMobile: nimi === 'puhelin' });
    const page = await ctx.newPage();
    try {
      for (const polku of SIVUT) {
        await page.goto(ORIGIN + polku + (polku.includes('?') ? '&' : '?') + 'lang=en', { waitUntil: 'load' });
        const t = await page.evaluate(() => {
          const kv = document.querySelectorAll('.kv'), v = kv[0];
          if (kv.length !== 1) return { maara: kv.length };
          const a = [...v.querySelectorAll('a.kv__k')], b = v.getBoundingClientRect();
          const nyt = a.filter((x) => x.getAttribute('aria-current') === 'page').map((x) => x.hreflang);
          const kielet = a.map((x) => x.hreflang).join(',');
          return { maara: 1, kielet, nyt: nyt.join(','),
            nakyy: b.width > 60 && b.left >= 0 && b.right <= innerWidth + 1 && b.top >= 0 && b.top < innerHeight,
            vanhat: document.querySelectorAll('.lang__flag, .pf-lang__flag').length };
        });
        if (t.maara !== 1 || t.kielet !== 'lv,en,fi' || t.nyt !== 'en' || !t.nakyy || t.vanhat) viat.push(`${nimi} ${polku}: ${JSON.stringify(t)}`);
      }
      if (nimi === 'tietokone') {
        // valitsin vie saman sivun toiseen kieliversioon
        await page.goto(ORIGIN + '/palaute?lang=en', { waitUntil: 'load' });
        const kohde = new URL(await page.$eval('.kv a[hreflang="fi"]', (x) => x.href));   // osoitteet ovat absoluuttisia (SITE_URL)
        await page.goto(ORIGIN + kohde.pathname + kohde.search, { waitUntil: 'load' });
        const fi = await page.evaluate(() => ({ lang: document.documentElement.lang, nyt: document.querySelector('.kv [aria-current]')?.hreflang }));
        if (fi.lang !== 'fi' || fi.nyt !== 'fi') viat.push('palaute en → fi: ' + JSON.stringify(fi));
      }
    } catch (e) {
      viat.push(nimi + ': ' + e.message.split('\n')[0]);
    } finally {
      await ctx.close();
    }
  }
  rec('kielivalitsin', `yhteinen kielivalitsin: yksi .kv, LV/EN/FI, nykyinen kieli merkitty, näkyy tietokoneella ja puhelimessa (${SIVUT.length} sivua)`, viat.length === 0, viat.slice(0, 3).join(' | '));
}

/* ---------- 7c1b2. Yhteinen alatunniste: sama tekijänrivi joka sivulla (etusivulla oma tilapalkki) ---------- */
async function checkAlatunniste(browser) {
  const SIVUT = ['/portfolio', '/portfolio/statuss', '/cv', '/arhitektura', '/api', '/blogi', '/blogi/1-marraskuinen-aamu', '/celojums',
    '/vidzeme', '/karte', '/hronika', '/statuss', '/joga', '/pranajama', '/linkit', '/viesu_gramata', '/palaute', '/privatums', '/404.php'];
  const viat = [];
  for (const [nimi, vp] of [['tietokone', { width: 1366, height: 900 }], ['puhelin', { width: 390, height: 844 }]]) {
    const ctx = await browser.newContext({ viewport: vp, isMobile: nimi === 'puhelin' });
    const page = await ctx.newPage();
    try {
      for (const polku of SIVUT) {
        await page.goto(ORIGIN + polku + '?lang=en', { waitUntil: 'load' });
        const t = await page.evaluate(() => {
          const f = document.querySelectorAll('footer'), m = document.querySelectorAll('footer.mdf');
          if (f.length !== 1 || m.length !== 1) return { footer: f.length, mdf: m.length };
          const r = m[0].querySelector('.mdf__copy'), a = r && r.querySelector('a');
          r.scrollIntoView({ block: 'center' });
          const b = r.getBoundingClientRect();
          return { teksti: r.textContent.replace(/\s+/g, ' ').trim(), koti: a ? new URL(a.href).search : null,
            sisalla: !!m[0].closest('main, article, section, nav, aside'), tunnus: !!r.querySelector('[data-tunnus="ala"]'),
            nakyy: b.width > 100 && b.left >= 0 && b.right <= innerWidth + 1 && getComputedStyle(r).visibility !== 'hidden' };
        });
        const ok = /^© 2026(–\d{4})? Marko Nakari · Manalas Dungeon( · RSS)?$/.test(t.teksti || '') && t.koti === '?lang=en' && !t.sisalla && t.tunnus && t.nakyy;
        if (!ok) viat.push(`${nimi} ${polku}: ${JSON.stringify(t)}`);
      }
    } catch (e) {
      viat.push(nimi + ': ' + e.message.split('\n')[0]);
    } finally {
      await ctx.close();
    }
  }
  rec('alatunniste', `yhteinen alatunniste: yksi footer, sama tekijänrivi ja tunnus, etusivulinkki kielen mukaan, näkyy tietokoneella ja puhelimessa (18 sivua)`, viat.length === 0, viat.slice(0, 3).join(' | '));
}

/* ---------- 7c1b3. Napautuskohteet puhelimessa vähintään 24 × 24 px (WCAG 2.5.8; tekstin sisäiset linkit poikkeus) ---------- */
async function checkNapautus(browser) {
  const SIVUT = ['/', '/portfolio', '/portfolio/statuss', '/cv', '/arhitektura', '/api', '/blogi', '/blogi/1-marraskuinen-aamu', '/celojums',
    '/vidzeme', '/karte', '/hronika', '/statuss', '/joga', '/pranajama', '/linkit', '/viesu_gramata', '/palaute', '/privatums', '/404.php', '/vitrupe/', '/vitrupe/kuvat.php'];
  const viat = [];
  const ctx = await browser.newContext({ viewport: { width: 390, height: 844 }, isMobile: true, hasTouch: true });
  const page = await ctx.newPage();
  try {
    for (const polku of SIVUT) {
      await page.goto(ORIGIN + polku, { waitUntil: 'load' });
      await page.waitForTimeout(300);
      const pienet = await page.evaluate(() => [...document.querySelectorAll('a,button,[role=button],input,select,summary,[tabindex="0"]')].filter((e) => {
        const b = e.getBoundingClientRect();
        if (!(b.width > 0 && b.height > 0) || getComputedStyle(e).visibility === 'hidden' || e.closest('[hidden],[aria-hidden="true"]')) return false;
        if (b.height >= 24 && b.width >= 24) return false;
        const isa = e.closest('p,li,td,figcaption,dd,.ohitus');   // linkki tekstin seassa: poikkeus
        return !(isa && isa.textContent.trim().length > e.textContent.trim().length + 3);
      }).map((e) => { const b = e.getBoundingClientRect(); return `${e.tagName.toLowerCase()}.${[...e.classList].join('.')} "${e.textContent.trim().slice(0, 20)}" ${Math.round(b.width)}×${Math.round(b.height)}`; }));
      if (pienet.length) viat.push(polku + ': ' + pienet.slice(0, 3).join(', '));
    }
  } catch (e) {
    viat.push(e.message.split('\n')[0]);
  } finally {
    await ctx.close();
  }
  rec('napautus', `napautuskohteet puhelimessa vähintään 24 × 24 px (${SIVUT.length} sivua)`, viat.length === 0, viat.slice(0, 3).join(' | '));
}

/* ---------- 7c1b4. Hakukone- ja jakotiedot: oma kuvaus (ei pelkkä otsikko), og:description ja og:image jokaisella indeksoitavalla sivulla ---------- */
async function checkMetat(browser) {
  const SIVUT = ['/', '/portfolio', '/portfolio/statuss', '/cv', '/arhitektura', '/api', '/blogi', '/blogi/1-marraskuinen-aamu', '/celojums',
    '/vidzeme', '/karte', '/hronika', '/statuss', '/joga', '/pranajama', '/linkit', '/viesu_gramata', '/privatums'];
  const viat = [], otsikot = new Map();
  const ctx = await browser.newContext();
  try {
    for (const polku of SIVUT) {
      for (const lang of ['lv', 'en', 'fi']) {
        const html = await (await ctx.request.get(ORIGIN + polku + '?lang=' + lang)).text();
        const ota = (re) => { const m = html.match(re); return m ? m[1].replace(/&amp;/g, '&').trim() : ''; };
        const title = ota(/<title>([^<]*)<\/title>/), desc = ota(/<meta name="description" content="([^"]*)"/);
        const ogd = ota(/property="og:description" content="([^"]*)"/), ogi = ota(/property="og:image" content="([^"]*)"/);
        const vika = [];
        if (desc.length < 50 || desc.length > 200) vika.push('kuvaus ' + desc.length + ' merkkiä');
        if (desc === title || title.startsWith(desc)) vika.push('kuvaus = otsikko');
        if (!ogd) vika.push('og:description puuttuu');
        if (!/^https:\/\//.test(ogi)) vika.push('og:image puuttuu');
        if (title.length > 70) vika.push('otsikko ' + title.length + ' merkkiä');
        if (otsikot.has(title)) vika.push('sama otsikko kuin ' + otsikot.get(title)); else otsikot.set(title, polku + ' ' + lang);
        // rakenteinen data: jokainen JSON-LD-lohko jäsentyy, ja muilla kuin etusivulla on murupolku
        const tyypit = [];
        for (const m of html.matchAll(/<script type="application\/ld\+json">([\s\S]*?)<\/script>/g)) {
          try { const j = JSON.parse(m[1]); (j['@graph'] || [j]).forEach((o) => tyypit.push(o['@type'])); } catch { vika.push('JSON-LD ei jäsenny'); }
        }
        if (!tyypit.length) vika.push('ei rakenteista dataa');
        if (polku !== '/' && !tyypit.includes('BreadcrumbList')) vika.push('ei murupolkua');
        if (vika.length) viat.push(`${polku} ${lang}: ${vika.join(', ')}`);
      }
    }
  } catch (e) {
    viat.push(e.message.split('\n')[0]);
  } finally {
    await ctx.close();
  }
  rec('metat', `oma kuvaus, og:description, og:image, yksilöllinen otsikko ≤ 70 merkkiä ja rakenteinen data murupolkuineen jokaisella indeksoitavalla sivulla (${SIVUT.length} sivua × 3 kieltä)`, viat.length === 0, viat.slice(0, 4).join(' | '));
}

/* ---------- 7c1c. Kronikan uusimmat muutokset: commit-otsikot (suomeksi) vain suomenkielisellä sivulla ---------- */
async function checkKronikanKieli(browser) {
  const ctx = await browser.newContext();
  const page = await ctx.newPage();
  const viat = [];
  try {
    for (const lg of ['lv', 'en', 'fi']) {
      await page.goto(ORIGIN + '/hronika?lang=' + lg, { waitUntil: 'load' });
      const t = await page.evaluate(() => ({
        lista: !!document.querySelector('.hr-tuoreet__lista'),
        suomi: document.querySelectorAll('main [lang="fi"]').length,
        gh: !!document.querySelector('.hr-tuoreet__yhteenveto a[href*="github.com"]'),
        varit: [...document.querySelectorAll('meta[name="theme-color"]')].map((m) => m.content).join(','),
        paluu: document.querySelector('.paluu.hr-back')?.textContent.trim() || '' }));
      const odotus = lg === 'fi' ? t.lista && !t.gh : !t.lista && t.suomi === 0 && t.gh;
      const paluu = { lv: '← Sākumlapa', en: '← Home', fi: '← Etusivu' }[lg];
      if (!odotus || t.varit !== '#3a0913' || t.paluu !== paluu) viat.push(lg + ': ' + JSON.stringify(t));
    }
  } catch (e) {
    viat.push(e.message.split('\n')[0]);
  } finally {
    await ctx.close();
  }
  rec('hronika', 'kronikka: commit-lista vain suomeksi, lv/en-sivuilla päivä ja linkki lokiin; yläpalkin väri ja paluupainike', viat.length === 0, viat.join(' | '));
}

/* ---------- 7c1d. Vitrupen valikot toimivat rajatulla Bootstrapilla (mobiilivalikko + pudotusvalikot) ---------- */
async function checkVitrupeValikko(browser) {
  const viat = [];
  for (const [nimi, vp] of [['tietokone', { width: 1366, height: 900 }], ['puhelin', { width: 390, height: 844 }]]) {
    const ctx = await browser.newContext({ viewport: vp, isMobile: nimi === 'puhelin' });
    const page = await ctx.newPage();
    try {
      await page.goto(ORIGIN + '/vitrupe/', { waitUntil: 'load' });
      if (nimi === 'puhelin') {
        await page.click('.navbar-toggler');
        await page.waitForFunction(() => document.querySelector('#navMenu')?.classList.contains('show'), null, { timeout: 4000 });
      }
      await page.click('#navDrop');
      const t = await page.evaluate(() => {
        const m = document.querySelector('#navDrop + .dropdown-menu, [aria-labelledby="navDrop"]');
        const b = m?.getBoundingClientRect();
        return { auki: !!m?.classList.contains('show'), nakyy: !!b && b.height > 40 && getComputedStyle(m).display !== 'none' && b.right <= innerWidth + 1,
          linkit: m ? m.querySelectorAll('a').length : 0 };
      });
      if (!t.auki || !t.nakyy || t.linkit < 2) viat.push(nimi + ': ' + JSON.stringify(t));
      await page.keyboard.press('Escape');
      const esc = await page.evaluate(() => ({ kiinni: !document.querySelector('.dropdown-menu.show'), fokus: document.activeElement?.id }));
      if (!esc.kiinni || esc.fokus !== 'navDrop') viat.push(nimi + ' Escape: ' + JSON.stringify(esc));
    } catch (e) {
      viat.push(nimi + ': ' + e.message.split('\n')[0]);
    } finally {
      await ctx.close();
    }
  }
  rec('vitrupe', 'Vitrupe: mobiilivalikko ja pudotusvalikko aukeavat, Escape sulkee (oma valikkoskripti)', viat.length === 0, viat.join(' | '));

  /* Pääsivustolta Vitrupeen: molemmat mukana sivusiirtymissä, joten selain ei keskeytä siirtymää virheeseen */
  {
    const ctx = await browser.newContext({ viewport: { width: 1366, height: 900 } });
    const page = await ctx.newPage();
    const virheet = [];
    page.on('pageerror', (e) => virheet.push(page.url().replace(ORIGIN, '') + ': ' + e.message));
    try {
      for (const [mista, minne] of [['/?lang=fi', '/vitrupe/'], ['/vitrupe/', '/?lang=fi']]) {
        await page.goto(ORIGIN + mista, { waitUntil: 'load' });
        await page.evaluate((u) => location.assign(u), minne);
        await page.waitForLoadState('load');
        await page.waitForTimeout(600);
      }
    } catch (e) { virheet.push(e.message.split('\n')[0]); }
    rec('vitrupe', 'siirtymä pääsivustolta Vitrupeen ja takaisin ilman selaimen virhettä (molemmat @view-transition)', virheet.length === 0, virheet.join(' | '));
    await ctx.close();
  }

  /* paluu pääsivustolle: sinetti, alatunniste ja Saites-valikko vievät manalasdungeon.lv:hen samalla kielellä */
  const ctx = await browser.newContext();
  const page = await ctx.newPage();
  const koti = [];
  try {
    for (const [polku, odotus] of [['/vitrupe/', 'https://manalasdungeon.lv/'], ['/vitrupe/en/', 'https://manalasdungeon.lv/?lang=en'], ['/vitrupe/kuvat.php', 'https://manalasdungeon.lv/']]) {
      await page.goto(ORIGIN + polku, { waitUntil: 'load' });
      const t = await page.evaluate(() => ({
        sinetti: document.querySelector('a.lv-zimogs')?.href || null, nimi: document.querySelector('a.lv-zimogs .lv-sr')?.textContent.trim() || null,
        ala: document.querySelector('.lv-footer__md a')?.href || null, valikko: document.querySelector('[aria-labelledby="navDrop"] a')?.href || null }));
      const ok = t.ala === odotus && t.valikko === odotus && (polku.includes('kuvat') ? t.sinetti === null : t.sinetti === odotus && !!t.nimi);
      if (!ok) koti.push(polku + ': ' + JSON.stringify(t));
    }
  } catch (e) {
    koti.push(e.message.split('\n')[0]);
  } finally {
    await ctx.close();
  }
  rec('vitrupe', 'Vitrupelta pääsee manalasdungeon.lv:n etusivulle (sinetti, alatunniste, Saites-valikko; kieli säilyy)', koti.length === 0, koti.join(' | '));
}

/* ---------- 7c1e. Komentokeskuksen älykkyys: kirjoitusvirheen sieto ja viimeksi käytetyt (vain kävijän selaimessa) ---------- */
async function checkKomentoAuseklis(browser) {
  const ctx = await browser.newContext({ viewport: { width: 1366, height: 900 } });
  const page = await ctx.newPage();
  const virheet = [];
  page.on('pageerror', (e) => { if (!SIIRTYMA_OHITETTU.test(e.message)) virheet.push(e.message); });
  try {
    await page.goto(ORIGIN + '/?lang=fi', { waitUntil: 'load' });
    await page.keyboard.press('Control+K');
    await page.waitForFunction(() => document.querySelectorAll('.kk[open] [role="option"]').length > 3, null, { timeout: 5000 });
    const oletus = await page.$$eval('.kk [role="option"] .kk__nimi', (l) => l.map((e) => e.textContent));
    await page.fill('.kk__kentta', 'kp9');
    const kp9 = await page.$eval('.kk [aria-selected="true"] .kk__nimi', (e) => e.textContent).catch(() => '');
    await page.fill('.kk__kentta', 'auseklis');
    const eka = await page.$eval('.kk [aria-selected="true"] .kk__nimi', (e) => e.textContent).catch(() => '');
    await page.keyboard.press('Enter');
    await page.waitForTimeout(400);
    const tila = await page.evaluate(() => ({
      auki: !!document.querySelector('.kk[open]'),
      pyorii: [...document.querySelectorAll('[data-tunnus]')].filter((t) => t.classList.contains('tunnus--auseklis')).length,
      tunnuksia: document.querySelectorAll('[data-tunnus]').length,
      viesti: document.querySelector('.kk-viesti--esilla[role="status"]')?.textContent || '',
    }));
    rec('komento', '"kp9" löytää revontulien esikatselun', kp9 === 'Revontulet esikatseluna', kp9);
    rec('komento', '"auseklis": ikkuna sulkeutuu, sivun tunnukset pyörähtävät ja tervehdys näkyy; ei tyhjän haun toiminnoissa',
      eka === 'Auseklis' && !tila.auki && tila.pyorii > 0 && tila.pyorii === tila.tunnuksia && tila.viesti.includes('Auseklis, aamutähti, vartioi tietä') && !oletus.includes('Auseklis'),
      `${eka} · auki ${tila.auki} · ${tila.pyorii}/${tila.tunnuksia} · ${tila.viesti}`);
    await page.waitForTimeout(4800);
    const lopussa = await page.evaluate(() => ({ viesti: !!document.querySelector('.kk-viesti--esilla'), pyorii: document.querySelectorAll('.tunnus--auseklis').length }));
    rec('komento', '"auseklis": tervehdys häipyy ja tunnukset palaavat lepoon', !lopussa.viesti && lopussa.pyorii === 0 && virheet.length === 0,
      JSON.stringify(lopussa) + ' ' + virheet.join(' | '));
  } catch (e) {
    rec('komento', 'auseklis-toiminto', false, e.message.split('\n')[0]);
  } finally { await ctx.close(); }
}

/* Etusivun aloitusnäkymä (koti_intro.js): automaattiselain ohittaa sen, ?intro pakottaa päälle.
   Kortti piilossa ja nimi keskellä; komentokeskukseen kirjoittaminen ei avaa korttia; Tab, klikkaus ja
   puhelimen napautus avaavat sen, ja kortti jää auki. Aloitusnäkymäkin läpäisee axe-tarkistuksen. */
/* Komentokeskuksen nappi lepotilassa: sen alla ei saa olla linkkiä, painiketta eikä kenttää (nappi väistyy),
   ja etusivulla se on alapalkin (kello, tilavalo) yläpuolella. Sivut tietokoneen ja puhelimen koossa. */
async function checkKkVaistaa(browser) {
  const sivut = ['/', '/api', '/statuss', '/cv', '/portfolio', '/vidzeme', '/joga', '/pranajama', '/linkit', '/privatums', '/hronika'];
  for (const [koko, asetus] of [['tietokone', { viewport: { width: 1366, height: 768 } }], ['puhelin', { viewport: { width: 390, height: 844 }, isMobile: true, hasTouch: true }]]) {
    const ctx = await browser.newContext(asetus);
    const page = await ctx.newPage();
    const huonot = [];
    for (const s of sivut) {
      try {
        await page.goto(ORIGIN + s + '?lang=fi', { waitUntil: 'load' });
        await page.waitForTimeout(1800);   /* etusivun linkkiruutujen tuloanimaatio ~1,4 s */
        const r = await page.evaluate(() => {
          const k = document.querySelector('.kk-nappi');
          if (!k) return 'ei nappia';
          if (k.classList.contains('kk-nappi--piilo')) return '';
          const kr = k.getBoundingClientRect();
          const pf = document.querySelector('body > .pagefoot');
          if (pf) { const p = pf.getBoundingClientRect(); if (kr.bottom > p.top + 2) return 'alapalkin päällä'; }
          const T = 'a[href], button, input, select, textarea, label, summary, [role="button"]';
          for (const [x, y] of [[kr.left + 6, kr.top + kr.height / 2], [kr.left + kr.width / 2, kr.top + 6], [kr.right - 6, kr.top + kr.height / 2]]) {
            for (const el of document.elementsFromPoint(x, y)) {
              if (el === k || k.contains(el) || el === document.body || el === document.documentElement) continue;
              const t = el.closest && el.closest(T);
              if (t && !t.closest('.kk')) return 'peittää: ' + (t.textContent || t.tagName).trim().slice(0, 30);
            }
          }
          return '';
        });
        if (r) huonot.push(s + ' ' + r);
      } catch (e) { huonot.push(s + ' ' + e.message.split('\n')[0]); }
    }
    rec('komentokeskus', `hakunappi ei peitä toimintoja eikä etusivun alapalkkia (${koko}, ${sivut.length} sivua)`, huonot.length === 0, huonot.join(' · '));
    await ctx.close();
  }
}

/* Etusivun alapalkin kello (date_time.js + main.js): käynnistyy latauksen jälkeen, sivun kielellä, ja päivittyy. */
async function checkKotiKello(browser) {
  const ctx = await browser.newContext({ viewport: { width: 1366, height: 768 } });
  const page = await ctx.newPage();
  const tulos = {};
  try {
    for (const [lang, loc] of [['lv', 'lv-LV'], ['en', 'en-GB'], ['fi', 'fi-FI']]) {
      await page.goto(ORIGIN + '/?lang=' + lang, { waitUntil: 'load' });
      await page.waitForTimeout(300);
      const a = await page.$eval('#date_time', (e) => e.textContent.trim());
      await page.waitForTimeout(1200);
      const b = await page.$eval('#date_time', (e) => e.textContent.trim());
      const kk = await page.evaluate((l) => new Intl.DateTimeFormat(l, { month: 'long' }).format(new Date()), loc);
      tulos[lang] = { a, paivittyy: a !== b, kk: a.toLowerCase().includes(kk.toLowerCase()) };
    }
  } catch (e) { tulos.virhe = e.message.split('\n')[0]; }
  rec('etusivu', 'alapalkin kello näkyy sivun kielellä ja päivittyy sekunneittain',
    ['lv', 'en', 'fi'].every((l) => tulos[l] && tulos[l].a !== '' && tulos[l].paivittyy && tulos[l].kk), JSON.stringify(tulos));
  await ctx.close();
}

async function checkPalauteKiitos(browser) {
  /* Etusivun palauteikkunan kiitos: otsikossa lähettäjän nimi (textContent, ei HTML:ää), teksti sen mukaan,
     jättikö hän sähköpostin, namaste-kädet ja taustan lootus. Lähetys on reititetty testissä: mitään ei lähetetä. */
  for (const [lang, sposti, odOtsikko, odTeksti] of [['fi', 'anna@example.com', 'Kiitos, <b>Anna</b>!', 'Vastaus tulee sähköpostiisi'], ['lv', '', 'Paldies, <b>Anna</b>!', 'pieņemšu to ar pateicību']]) {
    const ctx = await browser.newContext({ viewport: { width: 1366, height: 900 } });
    const page = await ctx.newPage();
    let t = null;
    try {
      await page.route('**/palaute**', (r) => r.request().method() === 'POST' ? r.fulfill({ status: 200, contentType: 'application/json', body: '{"ok":true}' }) : r.continue());
      await page.goto(ORIGIN + `/?lang=${lang}&enter`, { waitUntil: 'load' });
      await page.click('[data-palaute]');
      await page.waitForSelector('#palaute[open]', { timeout: 5000 });
      await page.waitForFunction(() => document.querySelector('#palaute input[name=csrf]')?.value !== '', null, { timeout: 5000 }).catch(() => {});
      await page.fill('#palaute input[name=name]', '<b>Anna</b>');
      if (sposti) await page.fill('#palaute input[name=email]', sposti);
      await page.fill('#palaute textarea[name=msg]', 'Testiviesti');
      await page.click('#palaute button[type=submit]');
      await page.waitForSelector('[data-fb-thanks-view]:not([hidden])', { timeout: 8000 }).catch(async (e) => {
        const tila = await page.evaluate(() => ({ auki: !!document.querySelector('#palaute[open]'),
          virheet: [...document.querySelectorAll('#palaute [data-fb-err]:not([hidden])')].map((x) => x.textContent), url: location.pathname }));
        throw new Error('kiitos ei näkynyt: ' + JSON.stringify(tila));
      });
      t = await page.evaluate(() => { const v = document.querySelector('[data-fb-thanks-view]');
        return { otsikko: v.querySelector('[data-fb-thanks-title]').textContent, teksti: v.querySelector('[data-fb-thanks-text]').textContent,
          b: v.querySelectorAll('b').length, kadet: !!v.querySelector('.fb-thanks__mark svg path'), lootus: !!v.querySelector('.fb-thanks__lootus svg'),
          namaste: v.querySelector('.fb-thanks__namaste')?.textContent, fokus: document.activeElement?.className }; });
    } catch (e) { t = { virhe: e.message.split('\n')[0] }; }
    rec('palaute', `kiitosikkuna (${lang}${sposti ? ', sähköposti' : ', ei sähköpostia'}): nimi otsikossa, oikea teksti, namaste-kädet ja lootus`,
      !!t && t.otsikko === odOtsikko && t.teksti.includes(odTeksti) && t.b === 0 && t.kadet && t.lootus && t.namaste === 'Namaste' && t.fokus === 'fb-send', JSON.stringify(t));
    await ctx.close();
  }
}

async function checkKotiRuudukko(browser) {
  /* Etusivun linkkiruudukko (bento): tietokoneella pääkortin oikealla puolella kolmessa sarakkeessa, puhelimella
     kahdessa sarakkeessa kortin alla ja ennen palautekorttia; ruudut eivät mene päällekkäin eivätkä yli näytön;
     juhlaelementit (lippu, kalenteri) jäävät leveällä näytöllä ruudukon oikealle puolelle. */
  const mittaa = (page) => page.evaluate(() => {
    const r = (e) => { const b = e.getBoundingClientRect(); return { x: b.left, y: b.top + scrollY, r: b.right, b: b.bottom + scrollY, w: b.width, h: b.height }; };
    const links = document.querySelector('.links'), ruudut = [...links.querySelectorAll('.link')].map(r);
    let paallekkain = 0;
    ruudut.forEach((a, i) => ruudut.forEach((b, j) => { if (i < j && a.x < b.r - 1 && b.x < a.r - 1 && a.y < b.b - 1 && b.y < a.b - 1) paallekkain++; }));
    const juhla = document.querySelector('.fi6-juhla, .sd55');
    return { sarakkeet: getComputedStyle(links).gridTemplateColumns.split(' ').length, kortti: r(document.querySelector('.card')),
      ala: r(document.querySelector('.card--ala')), ruudukko: r(links), maara: ruudut.length, paallekkain,
      yli: ruudut.filter((a) => a.x < 0 || a.r > innerWidth + 0.5).length, pienin: Math.round(Math.min(...ruudut.map((a) => a.h))),
      portfolio: Math.round(ruudut[0].w), leveys: Math.round(r(links).w), juhla: juhla ? r(juhla) : null };
  });
  for (const [nimi, asetus, polku] of [
    ['tietokone', { viewport: { width: 1366, height: 900 } }, '/?lang=fi&enter'],
    ['leveä · 6.12.', { viewport: { width: 1440, height: 900 } }, '/?lang=fi&enter&fi6preview'],
    ['leveä · 12.12.', { viewport: { width: 1440, height: 900 } }, '/?lang=fi&enter&sd12preview'],
    ['puhelin', { viewport: { width: 390, height: 844 }, isMobile: true, hasTouch: true }, '/?lang=fi&enter'],
  ]) {
    const ctx = await browser.newContext(asetus);
    const page = await ctx.newPage();
    let m = null;
    try {
      await page.goto(ORIGIN + polku, { waitUntil: 'load' });
      await page.waitForTimeout(1400);   /* ruutujen porrastettu esiintulo */
      m = await mittaa(page);
    } catch (e) { m = { virhe: e.message.split('\n')[0] }; }
    const yhteiset = m && !m.virhe && m.maara === 9 && m.paallekkain === 0 && m.yli === 0 && m.pienin >= 90;
    const ok = nimi === 'puhelin'
      ? yhteiset && m.sarakkeet === 2 && m.ruudukko.y > m.kortti.b && m.ala.y > m.ruudukko.b && m.portfolio >= m.leveys - 1
      : yhteiset && m.sarakkeet === 3 && m.ruudukko.x >= m.kortti.r && m.ala.y > m.kortti.b && m.ala.x === m.kortti.x
        && (!nimi.startsWith('leveä') || (m.juhla && m.juhla.x >= m.ruudukko.r));
    rec('etusivu', `linkkiruudukko (${nimi}): ${nimi === 'puhelin' ? '2 saraketta kortin alla' : '3 saraketta kortin oikealla puolella'}, ei päällekkäisyyksiä`, ok, JSON.stringify(m));
    await ctx.close();
  }
}

/* Etusivun kiinteät yläkulman painikkeet (jooga, kielivalitsin) eivät peitä korttia eikä linkkiruutuja
   sivun ollessa ylhäällä: tabletti pysty- ja vaakasuunnassa sekä kapeahko tietokone (27.12. iPad-havainto). */
async function checkKiinteatPainikkeet(browser) {
  const osumat = [];
  for (const [w, h] of [[1148, 680], [1024, 700], [820, 1100], [768, 1000], [390, 750], [1366, 768]]) {
    const ctx = await browser.newContext({ viewport: { width: w, height: h } });
    const page = await ctx.newPage();
    try {
      await page.goto(ORIGIN + '/?lang=lv', { waitUntil: 'load' });
      await page.waitForTimeout(1800);   /* ruutujen tuloanimaatio */
      osumat.push(...(await page.evaluate((koko) => {
        const bx = (e) => e.getBoundingClientRect();
        const k = [...document.querySelectorAll('.kv--kiintea, .yoga-btn')];
        const s = [...document.querySelectorAll('.wrap > .card, .links .link, .links__group')];
        const o = [];
        for (const a of k) for (const b of s) { const p = bx(a), q = bx(b);
          if (p.left < q.right && p.right > q.left && p.top < q.bottom && p.bottom > q.top) o.push(koko + ': ' + a.className.split(' ')[0] + ' × ' + b.className.split(' ').slice(0, 2).join('.')); }
        return k.length === 2 ? o : [koko + ': painikkeet puuttuvat'];
      }, w + 'x' + h)));
    } catch (e) { osumat.push(w + 'x' + h + ': ' + e.message.split('\n')[0]); }
    finally { await ctx.close(); }
  }
  rec('etusivu', 'yläkulman painikkeet eivät peitä korttia eivätkä linkkiruutuja (tabletti, tietokone, puhelin)', osumat.length === 0, osumat.join('; '));
}

/* Flow-teeman hengitysohjain (.flow-elpa, ≥ 1240 px) mahtuu kokonaan linkkiruudukon oikealle puolelle
   ja näkymään myös kapeimmalla tietokoneella (27.12.: ruudukko vei tilaa, ohjain jäi reunaan). */
async function checkFlowElpa(browser) {
  const viat = [];
  for (const [w, h] of [[1280, 720], [1366, 768], [1440, 900], [1920, 1080]]) {
    const ctx = await browser.newContext({ viewport: { width: w, height: h } });
    const page = await ctx.newPage();
    try {
      await page.goto(ORIGIN + '/?lang=fi&flowpreview', { waitUntil: 'load' });
      await page.waitForTimeout(2800);   /* flow-nousu alkaa 1 s viiveellä ja kestää 1,6 s */
      const m = await page.evaluate(() => {
        const e = document.querySelector('.flow-elpa'), l = document.querySelector('.links');
        if (!e || !l || getComputedStyle(e).display === 'none') return null;
        const a = e.getBoundingClientRect(), c = l.getBoundingClientRect(), u = (a.width * .16) / 2;   /* uloin rengas 1,16 × koko */
        return { vasen: a.left - u - c.right, oikea: innerWidth - (a.right + u), koko: Math.round(a.width) };
      });
      if (!m) viat.push(w + ': ei näy');
      else if (m.vasen < 8 || m.oikea < 8 || m.koko < 170) viat.push(w + ': ' + JSON.stringify(m));
    } catch (e) { viat.push(w + ': ' + e.message.split('\n')[0]); }
    finally { await ctx.close(); }
  }
  rec('etusivu', 'Flow-hengitysohjain mahtuu linkkiruudukon oikealle (1280–1920 px)', viat.length === 0, viat.join('; '));
}

/* Prānājāma-sivu: lootusohjain käynnistyy ja pysähtyy, lootus avautuu sisäänhengityksellä, harjoituksen vaihto
   päivittää osoitteen, ohjeen ja pidätyskytkimen, yläreuna piiloutuu harjoituksen alkaessa ja palaa kahvasta (puhelin). */
async function checkPranajama(browser) {
  for (const [nimi, vp, mob] of [['tietokone', { width: 1366, height: 900 }, false], ['puhelin', { width: 390, height: 844 }, true]]) {
    const ctx = await browser.newContext({ viewport: vp, isMobile: mob, hasTouch: mob });
    const page = await ctx.newPage();
    const jsVirheet = [];
    page.on('pageerror', e => jsVirheet.push(e.message));
    const tila = () => page.evaluate(() => {
      const o = document.querySelector('.pj-ohjain');
      return { tila: o.dataset.tila, p: +o.style.getPropertyValue('--p'), sana: document.querySelector('.pj-vaihe__sana').textContent,
        painettu: document.querySelector('.pj-lootus').getAttribute('aria-pressed'), piilo: document.querySelector('.pj-yla').classList.contains('pj-yla--piilo'),
        kahva: !document.querySelector('.pj-kahva').hidden, kuvio: document.querySelector('.pj-kuvio').textContent,
        ohjeet: [...document.querySelectorAll('.pj-ohje')].filter(a => !a.hidden).map(a => a.dataset.tek),
        pid: !document.querySelector('.pj-pidatykset').hidden, url: location.search };
    });
    try {
      await page.goto(ORIGIN + '/pranajama?lang=fi', { waitUntil: 'load' });
      await page.waitForTimeout(400);
      const alku = await tila();
      rec('jooga', `pranayama · ${nimi}: alussa valmis, yläreuna näkyvissä, yksi ohje (dirga)`,
        alku.tila === 'valmis' && alku.painettu === 'false' && !alku.piilo && !alku.kahva && alku.ohjeet.join() === 'dirga', JSON.stringify(alku));

      await page.click('.pj-lootus');
      await page.waitForTimeout(1600);
      const a = await tila();
      await page.waitForTimeout(1200);
      const b = await tila();
      rec('jooga', `pranayama · ${nimi}: lootus käynnistyy, avautuu sisäänhengityksellä ja yläreuna piiloutuu`,
        a.tila === 'kaynnissa' && a.painettu === 'true' && a.sana === 'Sisään' && b.p > a.p && a.piilo && a.kahva, JSON.stringify([a, b]));

      if (mob) {
        await page.tap('.pj-kahva');
        await page.waitForTimeout(500);
        const k = await tila();
        rec('jooga', 'pranayama · puhelin: kahva tuo harjoitukset esiin', !k.piilo && !k.kahva, JSON.stringify(k));
      } else {
        await page.keyboard.press('Escape');
        await page.waitForTimeout(200);
        const e = await tila();
        rec('jooga', 'pranayama · tietokone: Escape keskeyttää', e.tila === 'tauko' && e.painettu === 'false', JSON.stringify(e));
        await page.mouse.move(683, 10);
        await page.waitForTimeout(600);
      }
      await page.click('.pj-tek[data-tek="chandra-bhedana"]');
      await page.waitForTimeout(300);
      const c1 = await tila();
      await page.click('.pj-pidatykset');
      await page.waitForTimeout(100);
      const c2 = await tila();
      rec('jooga', `pranayama · ${nimi}: harjoituksen vaihto (osoite, ohje, pidätykset)`,
        c1.url.includes('t=chandra-bhedana') && c1.ohjeet.join() === 'chandra-bhedana' && c1.tila === 'valmis' && c1.pid
        && c1.kuvio === '4 · 6' && c2.kuvio === '4 · 4 · 6', JSON.stringify([c1, c2]));
      rec('jooga', `pranayama · ${nimi}: ei JS-virheitä`, jsVirheet.length === 0, jsVirheet.join('; '));
    } catch (e) {
      rec('jooga', `pranayama · ${nimi}`, false, e.message.split('\n')[0]);
    } finally { await ctx.close(); }
  }
}

/* Pranayaman iltaohjelma (?t=ilta): neljä vaihetta peräkkäin, vaihe vaihtuu ajan täyttyessä, alateksti seuraa vaihetta,
   uloshengityksen rytmi vaihdettavissa, lopuksi "Hyvää yötä". Aika kulkee testissä 60-kertaisena (window.__pjNopeus). */
async function checkPranajamaIlta(browser) {
  const ctx = await browser.newContext({ viewport: { width: 1366, height: 900 } });
  const page = await ctx.newPage();
  const jsVirheet = [];
  page.on('pageerror', e => jsVirheet.push(e.message));
  await page.addInitScript(() => { window.__pjNopeus = 60; });
  const tila = () => page.evaluate(() => ({
    tr: document.querySelector('.pj-tekniikka__tr').textContent, kuvio: document.querySelector('.pj-kuvio').textContent,
    sana: document.querySelector('.pj-vaihe__sana').textContent, osa: document.querySelector('.pj-vaihe__osa').textContent,
    tila: document.querySelector('.pj-ohjain').dataset.tila, paneeli: !document.querySelector('.pj-ohjelma').hidden,
    tahti: !document.querySelector('.pj-tahti').hidden, et: document.querySelector('.pj-ohjelma__eteneminen').value,
    malja: !!document.querySelector('.pj-malja__k')?.checked,
    ohjeet: [...document.querySelectorAll('.pj-ohje')].filter(a => !a.hidden).map(a => a.dataset.tek).join() }));
  const odota = async (ehto, ms) => { const loppu = Date.now() + ms; let x; do { x = await tila(); if (ehto(x)) return x; await page.waitForTimeout(150); } while (Date.now() < loppu); return x; };
  try {
    await page.goto(ORIGIN + '/pranajama?lang=fi&t=ilta', { waitUntil: 'load' });
    const alku = await tila();
    rec('jooga', 'pranayama · iltaohjelma: vaihe 1/4, etenemispalkki ja äänimalja näkyvät, tahtisäädin piilossa, ohje = iltaohjelma',
      alku.tr.startsWith('1/4') && alku.paneeli && alku.malja && !alku.tahti && alku.kuvio === '6 · 6' && alku.ohjeet === 'ilta', JSON.stringify(alku));
    await page.click('.pj-lootus');
    const v2 = await odota(x => x.tr.startsWith('2/4'), 6000);
    rec('jooga', 'pranayama · iltaohjelma: vaihe vaihtuu vuorosierainhengitykseen (sieraimet alatekstinä)',
      v2.tr.startsWith('2/4') && v2.kuvio === '4 · 6 · 4 · 6' && v2.tila === 'kaynnissa', JSON.stringify(v2));
    const v3 = await odota(x => x.tr.startsWith('3/4') && x.sana === 'Ulos', 8000);
    await page.click('[data-rytmi="2"]');
    const v3b = await tila();
    rec('jooga', 'pranayama · iltaohjelma: pidennetty uloshengitys, ei vanhaa sierainalatekstiä, rytmi 3–6 vaihtuu',
      v3.kuvio === '4 · 8' && v3.osa === '' && v3b.kuvio === '3 · 6', JSON.stringify([v3, v3b]));
    const loppu = await odota(x => x.tila === 'loppu', 12000);
    rec('jooga', 'pranayama · iltaohjelma: päättyy toivotukseen ja etenemispalkki täyttyy',
      loppu.tila === 'loppu' && loppu.tr.startsWith('4/4') && loppu.sana === 'Hyvää yötä' && loppu.et === 1, JSON.stringify(loppu));
    rec('jooga', 'pranayama · iltaohjelma: ei JS-virheitä', jsVirheet.length === 0, jsVirheet.join('; '));
  } catch (e) {
    rec('jooga', 'pranayama · iltaohjelma', false, e.message.split('\n')[0]);
  } finally { await ctx.close(); }
}

/* Pranayaman ääniopastus silmät kiinni harjoitteluun: Puhe sanoo vaiheen ja dirghan osat sivun kielellä
   (selaimen puhe korvataan nauhurilla), Aalto käynnistyy ilman virheitä ja kytkimet muistetaan. */
async function checkPranajamaAani(browser) {
  const ctx = await browser.newContext({ viewport: { width: 1366, height: 900 } });
  const page = await ctx.newPage();
  const jsVirheet = [];
  page.on('pageerror', e => jsVirheet.push(e.message));
  await page.addInitScript(() => {
    window.__puhe = [];
    const aani = { lang: 'fi-FI', name: 'testi' };
    Object.defineProperty(window, 'speechSynthesis', { configurable: true, value: {
      speak(u) { if (u.text.trim()) window.__puhe.push(u.text + '|' + u.lang); }, cancel() {}, getVoices() { return [aani]; }, addEventListener() {} } });
  });
  try {
    await page.goto(ORIGIN + '/pranajama?lang=fi', { waitUntil: 'load' });
    await page.click('label:has([data-aani="puhe"])');
    await page.click('label:has([data-aani="aalto"])');
    await page.click('.pj-lootus');
    await page.waitForTimeout(3400);
    const r = await page.evaluate(() => ({ puhe: window.__puhe.slice(), muisti: [localStorage.getItem('md-pj-puhe'), localStorage.getItem('md-pj-aalto')],
      huom: !document.querySelector('.pj-aani__huom').hidden }));
    rec('jooga', 'pranayama · ääniopastus: puhe sanoo vaiheen ja dirghan osat suomeksi, aalto käynnistyy, valinnat muistetaan',
      r.puhe[0] === 'Sisään, vatsa|fi-FI' && r.puhe.includes('kyljet|fi-FI') && r.muisti.join() === '1,1' && !r.huom && jsVirheet.length === 0,
      JSON.stringify(r) + ' ' + jsVirheet.join('; '));
  } catch (e) {
    rec('jooga', 'pranayama · ääniopastus', false, e.message.split('\n')[0]);
  } finally { await ctx.close(); }
}

async function checkKotiIntro(browser) {
  const tila = (page) => page.evaluate(() => {
    const c = document.querySelector('.card'), i = document.querySelector('.koti-intro');
    return { luokka: document.documentElement.className.trim(), kortti: +getComputedStyle(c).opacity,
      kortinX: Math.round(c.getBoundingClientRect().left), intro: !!i && getComputedStyle(i).display !== 'none' && +getComputedStyle(i).opacity > 0.5,   /* 27.12. alkaen ilman ?intro-parametria ei aloitusnäkymää lainkaan */
      vieritys: getComputedStyle(document.body).overflowY,
      zimet: [...document.querySelectorAll('.koti-kaari .kaari__z')].filter((z) => { const r = z.getBoundingClientRect();
        return r.width > 20 && r.left >= 0 && r.right <= innerWidth && r.top >= 0 && +getComputedStyle(z).opacity > 0.5; }).length };
  });
  for (const [nimi, asetus, avaa] of [
    ['tietokone · Tab', { viewport: { width: 1366, height: 900 } }, async (p) => { await p.keyboard.press('Tab'); }],
    ['tietokone · klikkaus', { viewport: { width: 1366, height: 900 } }, async (p) => { await p.mouse.click(683, 700); }],
    ['puhelin · napautus', { viewport: { width: 390, height: 844 }, isMobile: true, hasTouch: true }, async (p) => { await p.tap('body', { position: { x: 100, y: 760 } }); }],
  ]) {
    const ctx = await browser.newContext(asetus);
    const page = await ctx.newPage();
    const virheet = [];
    page.on('pageerror', (e) => { if (!SIIRTYMA_OHITETTU.test(e.message)) virheet.push(e.message); });
    try {
      await page.goto(ORIGIN + '/?lang=fi', { waitUntil: 'load' });
      const ilman = await tila(page);
      await page.goto(ORIGIN + '/?lang=fi&intro', { waitUntil: 'load' });
      await page.waitForTimeout(3000);   /* latvju zīmes syttyvät porrastetusti ~2,7 s:ssa */
      const alku = await tila(page);
      let bad = [];
      if (A11Y && nimi.startsWith('tietokone · Tab')) {
        await page.evaluate(AXE_SRC);
        const res = await page.evaluate(() => window.axe.run(document, { runOnly: { type: 'tag', values: ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa'] }, resultTypes: ['violations'] }));
        bad = res.violations.filter((v) => v.impact === 'serious' || v.impact === 'critical').map((v) => v.id);
      }
      let kk = null;
      if (nimi === 'tietokone · klikkaus') {
        await page.keyboard.press('Control+K');
        await page.waitForSelector('.kk[open] .kk__kentta', { timeout: 5000 });
        await page.keyboard.type('cv');
        kk = (await tila(page)).luokka;
        await page.keyboard.press('Escape');
        await page.waitForTimeout(200);
      }
      await avaa(page);
      await page.waitForTimeout(1300);
      const auki = await tila(page);
      await page.mouse.click(5, 5).catch(() => {});
      const lopuksi = await tila(page);
      lopuksi.muistettu = await page.evaluate(() => sessionStorage.getItem('md-intro'));
      rec('etusivu', `aloitusnäkymä (${nimi}): kortti piilossa, nimi keskellä; avautuu ja jää auki`,
        !ilman.luokka.includes('intro') && !ilman.intro &&
        alku.luokka.split(' ').includes('intro') && alku.intro && alku.kortti === 0 && alku.kortinX < 0 && alku.vieritys === 'hidden' && alku.zimet === 14 &&
        (kk === null || kk.split(' ').includes('intro')) &&
        auki.luokka.includes('intro-auki') && !auki.luokka.split(' ').includes('intro') && auki.kortti === 1 && auki.kortinX >= 0 && !auki.intro && auki.vieritys !== 'hidden' && auki.zimet === 0 &&
        lopuksi.kortti === 1 && lopuksi.muistettu === '1' && bad.length === 0 && virheet.length === 0,
        JSON.stringify({ ilman: ilman.luokka, alku, kk, auki, bad, virheet }));
    } catch (e) {
      rec('etusivu', `aloitusnäkymä (${nimi})`, false, e.message.split('\n')[0]);
    } finally { await ctx.close(); }
  }
}

async function checkKomentoAly(browser) {
  const ctx = await browser.newContext({ viewport: { width: 1366, height: 900 } });
  const page = await ctx.newPage();
  const avaa = async () => {
    await page.keyboard.press('Control+K');
    await page.waitForFunction(() => document.querySelectorAll('.kk[open] [role="option"]').length > 3, null, { timeout: 5000 });
  };
  const eka = () => page.$eval('.kk [aria-selected="true"] .kk__nimi', (e) => e.textContent).catch(() => '');
  try {
    await page.goto(ORIGIN + '/?lang=fi', { waitUntil: 'load' });
    await avaa();
    const tyhja = await page.$$eval('.kk__ryhma, .kk [role="presentation"]', (l) => l.map((e) => e.textContent.trim()));
    await page.keyboard.type('kornikka');
    const k1 = await eka();
    await page.fill('.kk__kentta', 'wheather');
    const k2 = await eka();
    await page.fill('.kk__kentta', 'xyzzyq');
    const ei = await page.$$eval('.kk [role="option"]', (l) => l.length);
    rec('komento', 'yksi kirjoitusvirhe sallitaan ("kornikka" → Kronikka, "wheather" → Sää nyt), roskahaku ei osu', k1 === 'Kronikka' && k2 === 'Sää nyt' && ei === 0, `${k1} | ${k2} | ${ei}`);
    rec('komento', 'ensimmäisellä käynnillä ei "Viimeksi käytetyt" -ryhmää', !tyhja.some((t) => /Viimeksi/.test(t)), tyhja.join(' | '));
    await page.fill('.kk__kentta', 'kronikka');
    await Promise.all([page.waitForURL(/\/hronika/, { timeout: 5000 }), page.keyboard.press('Enter')]);
    await page.goto(ORIGIN + '/vidzeme?lang=fi', { waitUntil: 'load' });
    await avaa();
    await page.fill('.kk__kentta', 'portfolio');
    await Promise.all([page.waitForURL(/\/portfolio/, { timeout: 5000 }), page.keyboard.press('Enter')]);
    await page.goto(ORIGIN + '/cv?lang=fi', { waitUntil: 'load' });
    await avaa();
    const rivit = await page.evaluate(() => { const r = [...document.querySelectorAll('.kk__lista > *')].map((e) => e.getAttribute('role') === 'option'
      ? 'o:' + (e.querySelector('.kk__nimi')?.textContent || '') : 'r:' + e.textContent.trim());
      const i = r.indexOf('r:Viimeksi käytetyt'); const ed = r.slice(0, Math.max(i, 0)).filter((x) => x.startsWith('r:'));
      return i < 0 ? r.slice(0, 3) : [ed.length <= 1 && (ed[0] || 'r:Tällä sivulla') === 'r:Tällä sivulla' ? 'r:Viimeksi käytetyt' : 'väärä paikka: ' + ed.join(','), r[i + 1], r[i + 2]]; });
    const tallessa = await page.evaluate(() => localStorage.getItem('md-kk-viimeiset'));
    rec('komento', 'viimeksi käytetyt heti sivun omien jälkeen, uusin ylimpänä (Portfolio, Kronikka), tallessa vain tunnisteet selaimessa',
      rivit[0] === 'r:Viimeksi käytetyt' && rivit[1] === 'o:Portfolio' && rivit[2] === 'o:Kronikka' && tallessa === '["sivu-portfolio","sivu-hronika"]',
      rivit.join(' | ') + ' · ' + tallessa);
    await page.goto(ORIGIN + '/portfolio?lang=fi', { waitUntil: 'load' });
    await avaa();
    const omaPois = await page.evaluate(() => { const r = [...document.querySelectorAll('.kk__lista > *')]; const i = r.findIndex((e) => /Viimeksi/.test(e.textContent) && e.getAttribute('role') !== 'option');
      return i < 0 ? 'ei ryhmää' : r[i + 1]?.querySelector('.kk__nimi')?.textContent; });
    rec('komento', 'viimeisimmissä ei tarjota sivua, jolla ollaan', omaPois === 'Kronikka', omaPois);
  } catch (e) {
    rec('komento', 'komentokeskuksen älykkyys', false, e.message.split('\n')[0]);
  } finally {
    await ctx.close();
  }
}

/* ---------- 7c2. Web Vitals: vitals.php ottaa vastaan vain kelvolliset mittaukset, API ja tilapaneeli näyttävät koosteen,
   ja analytics.js mittaa ja lähettää oikeassa selaimessa (testilippu md_vitals_testi ohittaa automaattiselaimen eston) ---------- */
async function checkVitals(api, haveDb) {
  if (!haveDb) return;
  const ua = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) Chrome/140.0 Safari/537.36';
  const send = (form, headers = {}) => api.post(ORIGIN + '/vitals.php',
    { form, headers: { Origin: ORIGIN, 'User-Agent': ua, ...headers }, maxRedirects: 0 });
  const rivit = () => { try { return Number(dbQuery('SELECT COUNT(*) FROM web_vitals') || 0); } catch (e) { return 0; } };
  const lcpt = [1000, 1500, 2000, 3000];                          // p75 = 2000 ms
  let r;
  for (const [i, lcp] of lcpt.entries()) {
    r = await send({ p: '/portfolio', k: 'fi', w: i < 2 ? '390' : '1440', lcp: String(lcp), inp: '120', cls: '0.0400', ttfb: '300', v: i < 3 ? 'e' : 'p' });
  }
  rec('vitals', 'kelvolliset mittaukset tallentuvat (taulu luodaan itse)', r.status() === 204 && rivit() === 4, `HTTP ${r.status()} · rivejä ${rivit()}`);
  for (const [nimi, form, headers] of [
    ['tuntematon sivu', { p: '/wp-login.php', w: '390', lcp: '900' }, {}],
    ['mahdoton arvo', { p: '/', w: '390', lcp: '999999' }, {}],
    ['näkymän leveys puuttuu', { p: '/', lcp: '900' }, {}],
    ['ei yhtään aikaa (vain CLS)', { p: '/', w: '390', cls: '0.1' }, {}],
    ['vieras sivusto (Origin)', { p: '/', w: '390', lcp: '900' }, { Origin: 'https://paha.example' }],
    ['robotti', { p: '/', w: '390', lcp: '900' }, { 'User-Agent': 'Googlebot/2.1' }],
  ]) {
    const ennen = rivit();
    r = await send(form, headers);
    rec('vitals', `${nimi} hylätään (204, ei riviä)`, r.status() === 204 && rivit() === ennen, `rivejä ${rivit()}`);
  }
  const g = await api.get(ORIGIN + '/vitals.php');
  rec('vitals', 'GET ei tallenna mitään (204)', g.status() === 204 && rivit() === 4, `HTTP ${g.status()}`);
  const sarakkeet = dbQuery("SELECT GROUP_CONCAT(column_name ORDER BY column_name) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'web_vitals'");
  rec('vitals', 'taulussa ei ole kävijäkohtaisia sarakkeita (ei IP:tä, selainta eikä tunnistetta)', sarakkeet === 'aika,cls,id,inp,kaynti,laite,lcp,sivu,ttfb', sarakkeet);

  let j = null;
  r = await api.get(ORIGIN + '/api/v1/vitals');
  try { j = await r.json(); } catch (e) { /* - */ }
  const m = j?.metrics || {};
  rec('vitals', 'API: p75, jakauma ja laitteet', r.status() === 200 && j?.samples === 4 && m.lcp?.p75 === 2000 && m.lcp?.rating === 'good'
      && m.lcp?.distribution_pct?.good === 75 && m.lcp?.distribution_pct?.needs_improvement === 25 && m.cls?.p75 === 0.04
      && m.lcp?.p75_by_device?.mobile === 1500 && m.lcp?.p75_by_device?.desktop === 3000 && j?.pages?.[0]?.path === '/portfolio',
      `HTTP ${r.status()} ${JSON.stringify(m.lcp || {})}`);
  const kv = j?.lcp_by_visit || {};
  rec('vitals', 'API: LCP ensi- ja paluukäynneille erikseen', kv.first?.p75 === 2000 && kv.first?.samples === 3 && kv.returning?.p75 === 3000 && kv.returning?.samples === 1,
      JSON.stringify(kv));
  const t = await (await api.get(ORIGIN + '/statuss?lang=fi')).text();
  rec('vitals', 'tilapaneelissa Core Web Vitals -paneeli', t.includes('id="st-p-wv"') && t.includes('st-wv__card--ok') && t.includes('/portfolio')
      && t.includes('ensikäynti <b class="st-c-ok">2,00 s</b>') && t.includes('paluukäynti'), '');

  /* analytics.js oikeassa selaimessa: mittaa, lähettää poistuttaessa sivulta */
  const browser = await chromium.launch({ args: [`--user-agent=${ua}`] });   // myös sendBeaconin otsakkeeseen (HeadlessChrome = robotti)
  try {
    const ctx = await browser.newContext({ userAgent: ua, viewport: { width: 390, height: 800 } });
    await ctx.addInitScript(() => { try { localStorage.setItem('md_vitals_testi', '1'); } catch (e) { /* - */ } });
    const page = await ctx.newPage();
    const ennen = rivit();
    await page.goto(ORIGIN + '/linkit?lang=fi', { waitUntil: 'load' });
    await page.waitForTimeout(500);
    await page.keyboard.press('Shift');
    await page.waitForTimeout(300);
    await page.goto(ORIGIN + '/cv?lang=fi', { waitUntil: 'load' });   // poistuminen sivulta lähettää mittauksen (sendBeacon)
    for (let i = 0; i < 20 && rivit() === ennen; i++) await page.waitForTimeout(150);
    const uusi = dbQuery("SELECT CONCAT_WS(',', sivu, laite, lcp > 0, cls IS NOT NULL, ttfb IS NOT NULL, COALESCE(kaynti, '-')) FROM web_vitals ORDER BY id DESC LIMIT 1");
    rec('vitals', 'analytics.js mittaa ja lähettää sivulta poistuttaessa (sivu, puhelin, LCP, CLS, TTFB, ensikäynti)', rivit() === ennen + 1 && uusi === '/linkit,mobile,1,1,1,ensi', uusi);

    /* Paneeli datan kanssa: mahtuu puhelimeen ilman vaakavieritystä ja läpäisee axe-tarkistuksen */
    await page.goto(ORIGIN + '/statuss?lang=fi', { waitUntil: 'load' });
    const leveys = await page.evaluate(() => [document.documentElement.scrollWidth, window.innerWidth,
      [...document.querySelectorAll('.st-wv__table')].every(t => t.scrollWidth <= t.parentElement.clientWidth + 1)]);
    rec('vitals', 'paneeli ja sivutaulukko mahtuvat puhelimen leveyteen', leveys[0] <= leveys[1] && leveys[2], JSON.stringify(leveys));
    if (A11Y) {
      await page.evaluate(AXE_SRC);
      const res = await page.evaluate(() => window.axe.run('.st-wv', { runOnly: { type: 'tag', values: ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa'] }, resultTypes: ['violations'] }));
      const bad = res.violations.filter(v => v.impact === 'serious' || v.impact === 'critical');
      rec('vitals', 'paneeli datan kanssa: saavutettavuus (axe)', bad.length === 0, bad.map(v => v.id).join(', '));
    }
    await ctx.close();
  } finally {
    await browser.close();
  }
}

/* ---------- 7d. Passkey-ylläpito oikealla selaimella (virtuaalinen FIDO2-autentikaattori) ---------- */
async function checkPasskey(mailDir, haveDb) {
  if (!haveDb) return;
  const BASE = `http://localhost:${PORT}`;
  const token = (fs.readFileSync(path.join(FIX, 'passkey_config.test.php'), 'utf8').match(/'setup_token'\s*=>\s*'([^']+)'/) || [])[1];
  const mails = () => fs.readdirSync(mailDir).filter(f => f.endsWith('.eml'));
  const ennen = new Set(mails());
  dbQuery('DELETE FROM admin_passkeys');                     // seed.sql:n paikkalaite pois: aloitetaan tyhjästä
  const browser = await chromium.launch({ args: ['--host-resolver-rules=MAP localhost 127.0.0.1'] });
  try {
    const ctx = await browser.newContext();
    const page = await ctx.newPage();
    page.on('dialog', d => d.accept());                       // poiston vahvistus
    const cdp = await ctx.newCDPSession(page);
    await cdp.send('WebAuthn.enable');
    const opts = { protocol: 'ctap2', transport: 'internal', hasResidentKey: true, hasUserVerification: true,
                   isUserVerified: true, automaticPresenceSimulation: true };
    const { authenticatorId: a1 } = await cdp.send('WebAuthn.addVirtualAuthenticator', { options: opts });
    const laitteet = () => page.$$eval('.pk-device__name', els => els.map(e => e.textContent.trim()));

    // 1. Ensimmäinen laite asennusavaimella
    await page.goto(BASE + '/passkey/manage.php');
    await page.fill('#pkToken', token);
    await page.fill('#pkLabel', 'Testikone');
    await page.click('[data-pk-action="register"]');
    await page.waitForSelector('.pk-device', { timeout: 10000 }).catch(() => {});
    rec('passkey', 'ensimmäinen laite rekisteröityy asennusavaimella (virtuaalinen FIDO2)', (await laitteet()).includes('Testikone'));

    // 2. Uloskirjautuminen ja kirjautuminen passkeyllä
    await page.click('[data-pk-action="logout"]');
    await page.waitForURL('**/passkey/login.php', { timeout: 10000 }).catch(() => {});
    await page.click('[data-pk-action="login"]');
    await page.waitForURL('**/passkey/manage.php', { timeout: 10000 }).catch(() => {});
    rec('passkey', 'kirjautuminen passkeyllä vie hallintasivulle', page.url().endsWith('/passkey/manage.php'), page.url());

    // 3. Toinen laite kirjautuneena (eri autentikaattori)
    await cdp.send('WebAuthn.removeVirtualAuthenticator', { authenticatorId: a1 });
    await cdp.send('WebAuthn.addVirtualAuthenticator', { options: opts });
    await page.fill('#pkLabel', 'Toinen laite');
    await page.click('[data-pk-action="register"]');
    await page.waitForFunction(() => document.querySelectorAll('.pk-device').length === 2, null, { timeout: 10000 }).catch(() => {});
    rec('passkey', 'kirjautuneena voi lisätä toisen laitteen', (await laitteet()).length === 2);

    // 4. Ensimmäisen laitteen poisto
    await page.click('[data-pk-action="delete"][data-label="Testikone"]');
    await page.waitForFunction(() => document.querySelectorAll('.pk-device').length === 1, null, { timeout: 10000 }).catch(() => {});
    rec('passkey', 'laitteen poisto toimii', JSON.stringify(await laitteet()) === '["Toinen laite"]');

    // 5. Tapahtumaloki ja ilmoitukset
    await page.reload();
    const loki = await page.$$eval('.pk-log__table tbody tr', rs => rs.map(r => [...r.cells].slice(1, 3).map(c => c.textContent.trim()).join(':')));
    rec('passkey', 'tapahtumaloki: lisäys, kirjautuminen, lisäys ja poisto oikeassa järjestyksessä',
        JSON.stringify(loki) === JSON.stringify(['Poistettu:Testikone', 'Lisätty:Toinen laite', 'Kirjautuminen:Testikone', 'Lisätty:Testikone']),
        JSON.stringify(loki));
    const uudet = mails().filter(f => !ennen.has(f)).map(f => fs.readFileSync(path.join(mailDir, f), 'utf8'));
    const lisays = uudet.filter(m => m.includes('lisättiin uusi passkey-laite')).length;
    const poisto = uudet.filter(m => m.includes('poistettiin passkey-laite') && m.includes('Testikone')).length;
    rec('passkey', 'sähköposti-ilmoitus jokaisesta lisäyksestä ja poistosta (ei kirjautumisesta)',
        lisays === 2 && poisto === 1 && uudet.length === 3, `lisäys ${lisays}, poisto ${poisto}, viestejä ${uudet.length}`);

    // 6. Galleria: linkki hallintasivulta, ylläpito aukeaa passkeyllä ja uloskirjautuminen toimii
    await page.goto(BASE + '/passkey/manage.php');
    const gLinkki = await page.$('.pk-links a[href="/galleria/admin/"]');
    rec('passkey', 'hallintasivulla linkki gallerian ylläpitoon', !!gLinkki);
    if (gLinkki) await Promise.all([page.waitForURL('**/galleria/admin/', { timeout: 10000 }).catch(() => {}), gLinkki.click()]);
    rec('passkey', 'gallerian ylläpito aukeaa passkey-kirjautuneena', page.url().endsWith('/galleria/admin/') && !!(await page.$('[data-logout]')), page.url());
    await page.click('[data-logout]').catch(() => {});
    await page.waitForURL('**/passkey/login.php', { timeout: 10000 }).catch(() => {});
    await page.goto(BASE + '/galleria/admin/');
    rec('passkey', 'gallerian ylläpidosta uloskirjautuminen päättää istunnon', page.url().includes('/passkey/login.php'), page.url());
  } finally {
    await browser.close();
  }
}

/* ---------- 8. Lomakkeet ---------- */
async function checkForms(mailDir, haveDb) {
  const mails = () => fs.readdirSync(mailDir).filter(f => f.endsWith('.eml'));
  const json = { Accept: 'application/json' };
  const sleep = ms => new Promise(res => setTimeout(res, ms));

  /* Palaute */
  let api = await request.newContext({ baseURL: ORIGIN });
  let t = (await (await api.get('/palaute?token=1')).json()).token;
  let r = await (await api.post('/palaute', { headers: json, form: { csrf: 'väärä', lang: 'fi', name: 'A', msg: 'hei hei' } })).json();
  rec('palaute', 'väärä CSRF-tunniste hylätään', r.ok === false && r.errors && r.errors._);
  const seen = new Set(mails());
  r = await (await api.post('/palaute', { headers: json, form: { csrf: t, lang: 'fi', name: 'Botti', msg: 'roskaa', website: 'spam.example' } })).json();
  rec('palaute', 'ansakenttä: näennäinen kiitos, ei postia', r.ok === true && mails().length === seen.size);
  await sleep(3200);                                               // aikaraja 3 s
  r = await (await api.post('/palaute', { headers: json, form: { csrf: t, lang: 'fi', name: '', email: 'ei-osoite', msg: 'x' } })).json();
  rec('palaute', 'virheelliset kentät hylätään', r.ok === false && r.errors && r.errors.name && r.errors.email && r.errors.msg);
  r = await (await api.post('/palaute', { headers: json, form: { csrf: t, lang: 'lv', name: 'Jānis\r\nBcc: evil@example.com', email: 'janis@example.lv', msg: 'Labdien! Ļoti jauka lapa.' } })).json();
  const newMail = mails().filter(f => !seen.has(f)).map(f => fs.readFileSync(path.join(mailDir, f), 'utf8')).join('\n');
  rec('palaute', 'kelvollinen viesti lähtee postiin', r.ok === true && newMail.includes('Labdien'), JSON.stringify(r));
  rec('palaute', 'otsakeinjektio ei onnistu', newMail !== '' && !/^Bcc:/mi.test(newMail));
  t = (await (await api.get('/palaute?token=1')).json()).token;
  await sleep(3200);
  r = await (await api.post('/palaute', { headers: json, form: { csrf: t, lang: 'fi', name: 'A', msg: 'toinen viesti heti perään' } })).json();
  rec('palaute', 'lähetysraja estää heti seuraavan viestin ("odota hetki", ei päivärajan viestiä)', r.ok === false && r.errors && /Odota hetki/.test(r.errors._ || ''), JSON.stringify(r.errors));
  await api.dispose();

  /* Vieraskirja */
  if (!haveDb) { rec('vieraskirja', 'ohitettu (ei testitietokantaa)', true); return; }
  api = await request.newContext({ baseURL: ORIGIN });
  const page = await (await api.get('/viesu_gramata?lang=fi')).text();
  const csrf = (page.match(/name="csrf" value="([^"]+)"/) || [])[1];
  rec('vieraskirja', 'lomakkeessa on CSRF-tunniste', !!csrf);
  const countRows = () => Number(dbQuery('SELECT COUNT(*) FROM viesu_gramata'));
  const n0 = countRows();
  await api.post('/viesu_gramata?lang=fi', { form: { csrf: 'väärä', nosaukums: 'X', zina: 'Väärällä tunnisteella' } });
  rec('vieraskirja', 'väärä CSRF-tunniste ei tallenna', countRows() === n0);
  const res = await api.post('/viesu_gramata?lang=fi', { form: { csrf, nosaukums: 'Testaaja', zina: 'Uusi testiviesti odottaa moderointia', saite: '', tips: '', website: '' } });
  rec('vieraskirja', 'lähetys tallentuu odottamaan (HTTP ' + res.status() + ')', res.status() === 200 && countRows() === n0 + 1);
  rec('vieraskirja', 'lähetyksen jälkeen ohjaus kiitosnäkymään (päivitys ei lähetä uudelleen)',
    /[?&]kiitos=1/.test(res.url()) && (await res.text()).includes('gb-msg-ok'), res.url());
  rec('vieraskirja', 'IP-tiiviste tyhjennetään yli vuorokauden vanhoista merkinnöistä',
    Number(dbQuery("SELECT COUNT(*) FROM viesu_gramata WHERE ip_hash <> '' AND izveidots < (NOW() - INTERVAL 1 DAY)")) === 0);
  {
    const p2 = await (await api.get('/viesu_gramata?lang=fi')).text();
    const csrf2 = (p2.match(/name="csrf" value="([^"]+)"/) || [])[1];
    const r2 = await api.post('/viesu_gramata?lang=fi', { form: { csrf: csrf2, nosaukums: 'Testaaja', zina: 'Toinen viesti heti perään', saite: '', tips: '', website: '' } });
    rec('vieraskirja', 'toinen viesti heti perään torjutaan (pyyntöraja)', countRows() === n0 + 1 && (await r2.text()).includes('Odota hetki'));
  }
  const after = await (await api.get('/viesu_gramata?lang=fi')).text();
  rec('vieraskirja', 'uusi viesti ei näy ennen hyväksyntää', !after.includes('Uusi testiviesti odottaa moderointia'));
  await api.dispose();
}

/* ---------- Pääohjelma ---------- */
if (PREPARE) {
  const { tmp, site } = makeSiteCopy();
  const ok = setupDb(site);
  fs.cpSync(site, path.resolve(PREPARE), { recursive: true });
  fs.rmSync(tmp, { recursive: true, force: true });
  console.log(ok ? `Sivuston kopio ja testitietokanta valmiina: ${path.resolve(PREPARE)}` : 'Testitietokantaa ei saatu käyttöön');
  process.exit(ok ? 0 : 1);
}

(async () => {
  const t0 = Date.now();
  console.log('manalasdungeon.lv — testit\n');
  const { tmp, site } = makeSiteCopy();
  const mailDir = path.join(tmp, 'mail'); fs.mkdirSync(mailDir);
  const haveDb = setupDb(site);
  phpLint(site);
  const server = startServer(site, mailDir);
  let exitCode = 1;
  try {
    await waitForServer();
    const browser = await chromium.launch();
    const linkSet = new Set();
    const pages = CFG.pages.filter(p => (!ONLY.length || ONLY.includes(p.name)) && (haveDb || !p.db));
    for (const p of pages) {
      for (const lang of (p.langs === false ? ['lv'] : CFG.langs)) {
        for (const [vpName, vp] of Object.entries(CFG.viewports)) await checkPage(browser, p, lang, vpName, vp, linkSet);
      }
      process.stdout.write('.');
    }
    console.log('');
    await checkCls(browser, pages);
    await checkVirstanpylvaat(browser);
    await checkTietovirta(browser);
    await checkSaakaaviot(browser);
    await checkSiirtymat(browser);
    await checkHiukkaset(browser);
    await checkKartta(browser);
    await checkTunnus(browser);
    await checkRevontulet(browser);
    await checkKomento(browser);
    await checkHronika(browser);
    await checkOhitus(browser);
    await checkKielivalitsin(browser);
    await checkAlatunniste(browser);
    await checkNapautus(browser);
    await checkMetat(browser);
    await checkKronikanKieli(browser);
    await checkVitrupeValikko(browser);
    await checkKomentoAly(browser);
    await checkKomentoAuseklis(browser);
    await checkKotiIntro(browser);
    await checkKotiRuudukko(browser);
    await checkKiinteatPainikkeet(browser);
    await checkFlowElpa(browser);
    await checkPranajama(browser);
    await checkPranajamaIlta(browser);
    await checkPranajamaAani(browser);
    await checkPalauteKiitos(browser);
    await checkKkVaistaa(browser);
    await checkKotiKello(browser);
    await browser.close();
    const api = await request.newContext();
    await checkLinks(api, linkSet);
    await checkProtected(api);
    await checkZinas(api, haveDb);
    await checkSecurityTxt(api);
    await checkRobots(api);
    await checkMerkit(api);
    await checkJakokuvat(api, haveDb);
    await checkApi(api, haveDb);
    await checkApiKuorma(api, haveDb);
    if (haveDb) await checkKatko(site);
    checkPalautus(haveDb);
    await checkLaskuri(api, haveDb);
    await checkVitals(api, haveDb);
    const puhdas = await request.newContext();                    // oma konteksti: ei aiempia evästeitä
    await checkLomakeSyote(puhdas, haveDb);
    await puhdas.dispose();
    await api.dispose();
    if (!ONLY.length) await checkPasskey(mailDir, haveDb);
    if (!ONLY.length) await checkForms(mailDir, haveDb);

    /* Raportti */
    let lastGroup = '';
    for (const r of results) {
      if (r.group !== lastGroup) { console.log('\n' + r.group.toUpperCase()); lastGroup = r.group; }
      console.log(`  ${r.ok ? '✓' : '✗'} ${r.name}${!r.ok && r.detail ? '\n      → ' + r.detail : ''}`);
    }
    const fails = results.filter(r => !r.ok).length;
    console.log(`\n${results.length - fails}/${results.length} läpi · ${((Date.now() - t0) / 1000).toFixed(0)} s` +
                (UPDATE ? ' · pohjakuvat päivitetty' : ''));
    fs.mkdirSync(OUT_DIR, { recursive: true });
    fs.writeFileSync(path.join(OUT_DIR, 'report.json'), JSON.stringify(results, null, 2));
    exitCode = fails ? 1 : 0;
  } catch (e) {
    console.error('\nTestiajo keskeytyi: ' + e.stack);
  } finally {
    server.kill();
    fs.rmSync(tmp, { recursive: true, force: true });
    process.exit(exitCode);
  }
})();
