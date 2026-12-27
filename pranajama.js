/* Prānājāma: lootusohjain, harjoitusten vaihto ja piiloutuva yläreuna (pranajama.php).
   Lootuksen asento tulee muuttujasta --p (0 = kiinni, 1 = auki); vaiheet ja sekunnit sivun data-pranajama-JSONista. */
(function () {
  'use strict';
  var main = document.querySelector('.pj-main');
  if (!main) return;
  var D = JSON.parse(main.getAttribute('data-pranajama'));
  var UI = D.ui;
  var $ = function (s, juuri) { return (juuri || document).querySelector(s); };
  var ohjain = $('.pj-ohjain'), nappi = $('.pj-lootus'), sana = $('.pj-vaihe__sana'), osaEl = $('.pj-vaihe__osa'),
      luku = $('.pj-vaihe__luku'), ilmoitus = $('.pj-ilmoitus'), tahtiS = $('.pj-tahti__s'),
      pidL = $('.pj-pidatykset'), pidK = $('.pj-pidatykset__k'), kierrosEl = $('.pj-mittari__kierros'), aikaEl = $('.pj-mittari__aika'),
      nimiEl = $('.pj-tekniikka__nimi'), trEl = $('.pj-tekniikka__tr'), kuvioEl = $('.pj-kuvio'),
      yla = $('#pj-yla'), kahva = $('.pj-kahva');
  var tahtiNapit = document.querySelectorAll('[data-tahti]');

  var TAHDIT = [0.75, 1, 1.25, 1.5, 2];
  var tahtiI = 1;
  var tekId, tek, vaiheet = [], kesto = 1;
  var tila = 'valmis', t = 0, kierros = 0, aikaMs = 0, viime = 0, raf = 0;
  var vaiheNyt = -1, osaNyt = -1, lukuNyt = -1, sekNyt = -1;
  var pNaytetty = 0.3, puoliNaytetty = 0;

  function ease(u) { return (1 - Math.cos(Math.PI * u)) / 2; }

  /* Vaiheet tahdin ja pidätyskytkimen mukaan */
  function rakenna() {
    var vanha = kesto;
    var mukaan = tek.pidatykset === null || pidK.checked;
    vaiheet = tek.vaiheet.filter(function (v) { return !v.pidatys || mukaan; }).map(function (v) {
      return { k: v.k, s: v.s * TAHDIT[tahtiI], osat: v.osat || [], puoli: v.puoli || 0, humina: !!v.humina };
    });
    kesto = vaiheet.reduce(function (a, v) { return a + v.s; }, 0);
    t = t * kesto / vanha;   // tahdin muutos kesken harjoituksen: sama kohta kierroksesta
    tahtiS.value = (Math.round(kesto * 10) / 10).toString().replace('.', document.documentElement.lang === 'en' ? '.' : ',') + ' s';
    for (var i = 0; i < tahtiNapit.length; i++) {
      var suunta = +tahtiNapit[i].getAttribute('data-tahti');
      tahtiNapit[i].disabled = suunta < 0 ? tahtiI === 0 : tahtiI === TAHDIT.length - 1;
    }
    kuvioEl.textContent = vaiheet.map(function (v) { return String(Math.round(v.s * 10) / 10).replace('.', ','); }).join(' · ');
    vaiheNyt = -1;
  }

  function mmss(ms) { var s = Math.floor(ms / 1000); return Math.floor(s / 60) + ':' + ('0' + (s % 60)).slice(-2); }

  function asetaTila(uusi) {
    tila = uusi;
    ohjain.setAttribute('data-tila', uusi);
    var kaynnissa = uusi === 'kaynnissa';
    nappi.setAttribute('aria-pressed', kaynnissa ? 'true' : 'false');
    nappi.setAttribute('aria-label', kaynnissa ? UI.pause : UI.start);
    if (!kaynnissa) {
      sana.textContent = uusi === 'tauko' ? UI.paused : UI.hint;
      osaEl.textContent = ''; luku.textContent = ''; ohjain.removeAttribute('data-humina');
      vaiheNyt = osaNyt = lukuNyt = -1;
    }
  }

  function nollaa() {
    t = 0; kierros = 0; aikaMs = 0; sekNyt = -1;
    kierrosEl.textContent = '0'; aikaEl.textContent = '0:00';
    asetaTila('valmis');
    kaynnista();
  }

  /* Yksi ruutu: kierroksen kohta → vaihe → lootuksen asento */
  function askel(nyt) {
    var dt = Math.min(nyt - viime, 250);
    viime = nyt;
    var p, puoli = 0;
    if (tila === 'kaynnissa') {
      t += dt / 1000; aikaMs += dt;
      while (t >= kesto) { t -= kesto; kierros++; kierrosEl.textContent = String(kierros); }
      var alku = 0, i = 0;
      while (i < vaiheet.length - 1 && t >= alku + vaiheet[i].s) { alku += vaiheet[i].s; i++; }
      var v = vaiheet[i], u = Math.min(1, (t - alku) / v.s);
      p = v.k === 'in' ? ease(u) : v.k === 'out' ? 1 - ease(u) : v.k === 'pida' ? 1 : 0;
      puoli = v.puoli;
      if (i !== vaiheNyt) {
        vaiheNyt = i; osaNyt = -1;
        sana.textContent = UI[v.k];
        if (v.humina) ohjain.setAttribute('data-humina', ''); else ohjain.removeAttribute('data-humina');
        ilmoitus.textContent = UI[v.k] + (v.osat.length === 1 ? ' – ' + v.osat[0] : '');
      }
      var o = v.osat.length ? Math.min(v.osat.length - 1, Math.floor(u * v.osat.length)) : -1;
      if (o !== osaNyt) { osaNyt = o; osaEl.textContent = o < 0 ? '' : v.osat[o]; }
      var jaljella = Math.max(1, Math.ceil(v.s - (t - alku) - 1e-6));
      if (jaljella !== lukuNyt) { lukuNyt = jaljella; luku.textContent = String(jaljella); }
      var sek = Math.floor(aikaMs / 1000);
      if (sek !== sekNyt) { sekNyt = sek; aikaEl.textContent = mmss(aikaMs); }
    } else {
      p = 0.3 + 0.1 * Math.sin(nyt / 1000 * 2 * Math.PI / 7);   // odottaa: lootus hengittää hiljaa
    }
    var k = Math.min(1, dt / 110);   // pehmennys: ei hyppyä aloitettaessa tai pidätyksiä kytkettäessä
    pNaytetty += (p - pNaytetty) * k;
    puoliNaytetty += (puoli - puoliNaytetty) * Math.min(1, dt / 350);
    ohjain.style.setProperty('--p', pNaytetty.toFixed(4));
    ohjain.style.setProperty('--puoli', puoliNaytetty.toFixed(3));
    raf = tila === 'tauko' ? 0 : requestAnimationFrame(askel);
  }

  function kaynnista() {
    if (raf) return;
    viime = performance.now();
    raf = requestAnimationFrame(askel);
  }

  function vaihda() {
    if (tila === 'kaynnissa') { asetaTila('tauko'); return; }
    asetaTila('kaynnissa');
    kaynnista();
    piilotaYla();
  }

  /* Harjoituksen valinta: otsikko, rytmi, pidätyskytkin, ohje ja navigaatio */
  function valitse(id, historiaan) {
    if (!D.tek[id]) return;
    tekId = id; tek = D.tek[id];
    nimiEl.textContent = tek.nimi; trEl.textContent = tek.tr;
    pidL.hidden = tek.pidatykset === null;
    pidK.checked = tek.pidatykset === true;
    var linkit = document.querySelectorAll('.pj-tek');
    for (var i = 0; i < linkit.length; i++) {
      if (linkit[i].getAttribute('data-tek') === id) linkit[i].setAttribute('aria-current', 'page');
      else linkit[i].removeAttribute('aria-current');
    }
    var ohjeet = document.querySelectorAll('.pj-ohje');
    for (var j = 0; j < ohjeet.length; j++) ohjeet[j].hidden = ohjeet[j].getAttribute('data-tek') !== id;
    var kielet = document.querySelectorAll('.pj-kieli a');
    for (var m = 0; m < kielet.length; m++) {
      var url = new URL(kielet[m].href);
      if (id === Object.keys(D.tek)[0]) url.searchParams.delete('t'); else url.searchParams.set('t', id);
      kielet[m].href = url.toString();
    }
    t = 0; kesto = 1;
    rakenna();
    nollaa();
    if (historiaan) history.pushState({ t: id }, '', new URL(tek.url).pathname + new URL(tek.url).search);
  }

  nappi.addEventListener('click', vaihda);
  for (var n = 0; n < tahtiNapit.length; n++) {
    tahtiNapit[n].addEventListener('click', function () {
      tahtiI = Math.max(0, Math.min(TAHDIT.length - 1, tahtiI + +this.getAttribute('data-tahti')));
      rakenna();
    });
  }
  pidK.addEventListener('change', function () { t = 0; kesto = 1; rakenna(); });
  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape' && tila === 'kaynnissa' && !document.querySelector('dialog[open]')) asetaTila('tauko');
  });
  document.addEventListener('visibilitychange', function () { if (document.hidden && tila === 'kaynnissa') asetaTila('tauko'); });

  document.querySelector('.pj-tekniikat').addEventListener('click', function (e) {
    var a = e.target.closest('.pj-tek');
    if (!a || e.ctrlKey || e.metaKey || e.shiftKey || e.altKey || e.button) return;
    e.preventDefault();
    if (a.getAttribute('data-tek') !== tekId) valitse(a.getAttribute('data-tek'), true);
  });
  window.addEventListener('popstate', function () {
    var id = new URLSearchParams(location.search).get('t');
    valitse(D.tek[id] ? id : Object.keys(D.tek)[0], false);
  });

  /* ---- Yläreuna piiloon, kun osoitin viedään pois; esiin, kun se tuodaan yläreunaan ---- */
  var hiiri = window.matchMedia('(hover: hover) and (pointer: fine)').matches;
  var ajastin = 0;
  function naytaYla() {
    clearTimeout(ajastin);
    yla.classList.remove('pj-yla--piilo');
    kahva.hidden = true; kahva.setAttribute('aria-expanded', 'true');
  }
  function piilotaYla() {
    clearTimeout(ajastin);
    if (yla.contains(document.activeElement)) return;
    yla.classList.add('pj-yla--piilo');
    kahva.hidden = false; kahva.setAttribute('aria-expanded', 'false');
  }
  if (hiiri) {
    document.addEventListener('mousemove', function (e) {
      var piilossa = yla.classList.contains('pj-yla--piilo');
      var raja = piilossa ? 56 : yla.getBoundingClientRect().bottom;
      if (e.clientY <= raja) naytaYla();
      else if (!piilossa && !ajastin) ajastin = setTimeout(function () { ajastin = 0; piilotaYla(); }, 650);
    }, { passive: true });
    document.documentElement.addEventListener('mouseleave', function (e) { if (e.clientY > 0) piilotaYla(); });
  } else {
    /* kosketus: piiloon napautuksesta muualle tai alas vieritettäessä, esiin kahvasta */
    document.addEventListener('pointerdown', function (e) {
      if (!yla.contains(e.target) && e.target !== kahva && !kahva.contains(e.target)) piilotaYla();
    }, { passive: true });
    var edellinen = window.scrollY;
    window.addEventListener('scroll', function () {
      if (window.scrollY > edellinen + 30 && window.scrollY > 80) piilotaYla();
      edellinen = window.scrollY;
    }, { passive: true });
  }
  kahva.addEventListener('click', naytaYla);
  yla.addEventListener('focusin', naytaYla);
  yla.addEventListener('focusout', function (e) {
    if (!yla.contains(e.relatedTarget) && hiiri && !yla.matches(':hover')) ajastin = setTimeout(function () { ajastin = 0; piilotaYla(); }, 650);
  });

  /* ---- Komentokeskus (Ctrl K): harjoitukset ja käynnistys ---- */
  (window.komentokeskusSivu = window.komentokeskusSivu || []).push(function () {
    var r = [{ otsikko: tila === 'kaynnissa' ? UI.pause : UI.start, kuvaus: tek.nimi, merkki: '✿', paino: 40,
      sanat: 'start aloita sakt pause tauko lotus lootus lotoss breathe hengitys elpa', suorita: function () { vaihda(); nappi.focus(); } }];
    Object.keys(D.tek).forEach(function (id) {
      if (id === tekId) return;
      r.push({ otsikko: D.tek[id].nimi, kuvaus: D.tek[id].tr, merkki: '✿', sanat: id.replace('-', ' ') + ' ' + D.tek[id].tr,
        suorita: function () { valitse(id, true); nappi.focus(); } });
    });
    return r;
  });

  history.replaceState({ t: main.getAttribute('data-aktiivinen') }, '');
  valitse(main.getAttribute('data-aktiivinen'), false);
})();
