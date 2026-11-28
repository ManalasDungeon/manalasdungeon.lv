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
})();
