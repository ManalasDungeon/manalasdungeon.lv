/* Oma kävijälaskuri — ilman evästeitä ja ilman ulkoisia palveluja.
 *
 * Kun sivu avataan, selain lähettää omalle palvelimelle (laskuri.php) vain sivun osoitteen
 * ja kielen. Palvelin kasvattaa sen päivän laskuria yhdellä. Mitään ei tallenneta kävijästä:
 * ei IP-osoitetta, selainta, laitetta eikä tunnistetta — siksi evästeikkunaa ei tarvita.
 *
 * Tapahtumat (esim. linkkiklikkaukset): window.laskuri('link_click', 'github')
 *
 * Tiedoston nimi on säilytetty (analytics.js), jotta kaikki sivut (myös Vitrupe ja verkkokirjasto)
 * vaihtuivat uuteen laskuriin ilman muutoksia. Ei inline-koodia → sopii tiukkaan CSP:hen.
 */
(function () {
  'use strict';

  // 1) Siivotaan aiemman Google Analyticsin jäljet: suostumusvalinta ja _ga-evästeet
  try { window.localStorage.removeItem('md_consent'); } catch (e) { /* estetty tallennus */ }
  var host = window.location.hostname.replace(/^www\./, '');
  document.cookie.split(';').forEach(function (c) {
    var name = c.split('=')[0].trim();
    if (!/^_ga/.test(name)) { return; }
    ['', '; domain=' + host, '; domain=.' + host].forEach(function (d) {
      document.cookie = name + '=; Max-Age=0; path=/' + d;
    });
  });

  // 2) Lähetys: sendBeacon ei hidasta sivua eikä katkea, vaikka kävijä siirtyy heti eteenpäin
  var URL_LASKURI = '/laskuri.php';
  function kieli() {
    return (document.documentElement.getAttribute('lang') || 'lv').slice(0, 2).toLowerCase();
  }
  function laheta(tiedot) {
    var body = new URLSearchParams(tiedot);
    try {
      if (navigator.sendBeacon && navigator.sendBeacon(URL_LASKURI, body)) { return; }
    } catch (e) { /* jatketaan fetchillä */ }
    try { fetch(URL_LASKURI, { method: 'POST', body: body, keepalive: true, credentials: 'omit' }); } catch (e) {}
  }

  // Automaattiset selaimet (testit, robotit) eivät kasvata laskuria
  var automaatti = navigator.webdriver === true;

  /** Nimetty tapahtuma: laskuri('link_click', 'github') */
  window.laskuri = function (nimi, kohde) {
    if (automaatti) { return; }
    laheta({ t: 'tapahtuma', n: String(nimi || ''), c: String(kohde || ''), p: location.pathname, k: kieli() });
  };

  // 3) Sivun katselu (esihaettu sivu lasketaan vasta, kun se oikeasti avataan)
  function katselu() {
    if (!automaatti) { laheta({ t: 'sivu', p: location.pathname, k: kieli() }); }
  }
  if (document.prerendering) {
    document.addEventListener('prerenderingchange', katselu, { once: true });
  } else {
    katselu();
  }

  /* 4) Web Vitals: kuinka nopeasti sivu latautui ja reagoi tällä laitteella (LCP, INP, CLS, TTFB).
   *    Mitataan selaimen omilla PerformanceObserver-rajapinnoilla (ei kirjastoja) ja lähetetään
   *    kerran, kun kävijä poistuu sivulta tai vaihtaa välilehteä: vain luvut, sivun osoite ja
   *    näkymän leveys (palvelin tallentaa siitä vain "puhelin" tai "tietokone"). */
  var testi = false;
  try { testi = window.localStorage.getItem('md_vitals_testi') === '1'; } catch (e) { /* - */ }
  if ((automaatti && !testi) || typeof PerformanceObserver !== 'function') { return; }
  var tuetut = PerformanceObserver.supportedEntryTypes || [];
  var nav = (performance.getEntriesByType && performance.getEntriesByType('navigation')[0]) || null;
  var alku = nav && nav.activationStart > 0 ? nav.activationStart : 0;   // esihaettu sivu: aika avaamisesta
  var piilossaAlussa = document.visibilityState === 'hidden' && !document.prerendering;
  var lcp = null, cls = 0, clsIkkuna = 0, clsEka = 0, clsVika = 0, inpTop = [], inpMaara = 0, inpNahdyt = {};
  var lahetetty = false;

  var seurannat = [];
  /** Tarkkailija; lähetettäessä käsitellään vielä jonossa olevat merkinnät (takeRecords). */
  function seuraa(tyyppi, kasittely, lisa) {
    if (tuetut.indexOf(tyyppi) === -1) { return null; }
    try {
      var o = new PerformanceObserver(function (l) { l.getEntries().forEach(kasittely); });
      var asetus = { type: tyyppi, buffered: true };
      for (var k in lisa) { asetus[k] = lisa[k]; }
      o.observe(asetus);
      seurannat.push(function () { o.takeRecords().forEach(kasittely); });
      return o;
    } catch (e) { return null; }
  }

  // LCP: suurimman näkyvän elementin piirtohetki; vain ennen kävijän ensimmäistä kosketusta tai näppäilyä piirretyt
  var syote = Infinity;
  seuraa('largest-contentful-paint', function (e) {
    if (!piilossaAlussa && e.startTime < syote) { lcp = Math.max(0, e.startTime - alku); }
  });
  ['keydown', 'pointerdown'].forEach(function (t) {
    addEventListener(t, function (e) { if (syote === Infinity) { syote = e.timeStamp || performance.now(); } }, { capture: true });
  });

  // CLS: suurin istuntoikkuna (siirtymät alle 1 s välein, ikkuna enintään 5 s), ei käyttäjän aiheuttamia
  seuraa('layout-shift', function (e) {
    if (e.hadRecentInput) { return; }
    if (clsIkkuna && e.startTime - clsVika < 1000 && e.startTime - clsEka < 5000) {
      clsIkkuna += e.value;
    } else {
      clsIkkuna = e.value; clsEka = e.startTime;
    }
    clsVika = e.startTime;
    if (clsIkkuna > cls) { cls = clsIkkuna; }
  });

  // INP: vuorovaikutusten (klikkaus, näppäin) kesto; 50:tä kohti yksi poikkeama jätetään pois
  function vuorovaikutus(e) {
    if (!e.interactionId) { return; }
    var vanha = inpNahdyt[e.interactionId];
    if (vanha === undefined) { inpMaara++; }
    if (vanha !== undefined && vanha >= e.duration) { return; }
    inpNahdyt[e.interactionId] = e.duration;
    inpTop = inpTop.filter(function (x) { return x.id !== e.interactionId; });
    inpTop.push({ id: e.interactionId, d: e.duration });
    inpTop.sort(function (a, b) { return b.d - a.d; });
    inpTop.length = Math.min(inpTop.length, 10);
  }
  seuraa('event', vuorovaikutus, { durationThreshold: 40 });
  seuraa('first-input', vuorovaikutus);

  /* Ensikäynti vai paluukäynti: tulivatko sivun omat tyylitiedostot selaimen välimuistista (transferSize 0)?
     Ei tunnistetta eikä evästettä: vain "e" (ladattiin verkosta) tai "p" (välimuistista). */
  function kaynti() {
    try {
      var css = performance.getEntriesByType('resource').filter(function (r) {
        return r.initiatorType === 'link' && /\.css(\?|$)/.test(r.name) && r.name.indexOf(location.origin + '/') === 0 && r.decodedBodySize > 0;
      });
      if (!css.length || typeof css[0].transferSize !== 'number') { return null; }
      return css.every(function (r) { return r.transferSize === 0; }) ? 'p' : 'e';
    } catch (e) { return null; }
  }

  function laheta_vitals() {
    if (lahetetty) { return; }
    lahetetty = true;
    seurannat.forEach(function (tyhjenna) { try { tyhjenna(); } catch (e) { /* - */ } });
    var t = { p: location.pathname, k: kieli(), w: String(window.innerWidth || 0) };
    if (lcp !== null) { t.lcp = String(Math.round(lcp)); }
    if (inpTop.length) { t.inp = String(Math.round(inpTop[Math.min(inpTop.length - 1, Math.floor(inpMaara / 50))].d)); }
    if (!piilossaAlussa) { t.cls = cls.toFixed(4); }
    if (nav && nav.responseStart > 0) { t.ttfb = String(Math.round(Math.max(0, nav.responseStart - alku))); }
    var kv = kaynti();
    if (kv) { t.v = kv; }
    if (t.lcp === undefined && t.inp === undefined && t.ttfb === undefined) { return; }
    var body = new URLSearchParams(t);
    try {
      if (navigator.sendBeacon && navigator.sendBeacon('/vitals.php', body)) { return; }
    } catch (e) { /* jatketaan fetchillä */ }
    try { fetch('/vitals.php', { method: 'POST', body: body, keepalive: true, credentials: 'omit' }); } catch (e) {}
  }
  addEventListener('visibilitychange', function () { if (document.visibilityState === 'hidden') { laheta_vitals(); } }, true);
  addEventListener('pagehide', laheta_vitals, true);
})();
