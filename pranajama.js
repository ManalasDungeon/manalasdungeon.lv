/* Prānājāma: lootusohjain, harjoitusten vaihto, iltaohjelma ja piiloutuva yläreuna (pranajama.php).
   Lootuksen asento tulee muuttujasta --p (0 = kiinni, 1 = auki); vaiheet ja sekunnit sivun data-pranajama-JSONista. */
(function () {
  'use strict';
  var main = document.querySelector('.pj-main');
  if (!main) return;
  var D = JSON.parse(main.getAttribute('data-pranajama'));
  var UI = D.ui, ILTA = D.ilta;
  var $ = function (s) { return document.querySelector(s); };
  var ohjain = $('.pj-ohjain'), nappi = $('.pj-lootus'), sana = $('.pj-vaihe__sana'), osaEl = $('.pj-vaihe__osa'),
      luku = $('.pj-vaihe__luku'), ilmoitus = $('.pj-ilmoitus'), tahtiS = $('.pj-tahti__s'), tahtiRyhma = $('.pj-tahti'),
      pidL = $('.pj-pidatykset'), pidK = $('.pj-pidatykset__k'), kierrosEl = $('.pj-mittari__kierros'), aikaEl = $('.pj-mittari__aika'),
      nimiEl = $('.pj-tekniikka__nimi'), trEl = $('.pj-tekniikka__tr'), kuvioEl = $('.pj-kuvio'),
      paneeli = $('.pj-ohjelma'), eteneminen = $('.pj-ohjelma__eteneminen'), jaljellaEl = $('.pj-ohjelma__jaljella'),
      seuraavaEl = $('.pj-ohjelma__seuraava'), maljaK = $('.pj-malja__k'), mittari = $('.pj-mittari'), yla = $('#pj-yla'), kahva = $('.pj-kahva');
  var tahtiNapit = document.querySelectorAll('[data-tahti]'), rytmiNapit = document.querySelectorAll('[data-rytmi]');
  var desimaali = document.documentElement.lang === 'en' ? '.' : ',';

  var TAHDIT = [0.75, 1, 1.25, 1.5, 2];
  var tahtiI = 1, rytmiI = 0;
  var valintaId, tek, vaiheet = [], kesto = 1;
  var tila = 'valmis', t = 0, kierros = 0, aikaMs = 0, viime = 0, raf = 0;
  var vaiheNyt = -1, osaNyt = -1, lukuNyt = -1, sekNyt = -1;
  var pNaytetty = 0.3, puoliNaytetty = 0;
  /* iltaohjelma */
  var ohjelma = null, ohjVaihe = 0, ohjVaiheMs = 0, ohjKokoMs = 0;
  var ohjKesto = ILTA.vaiheet.reduce(function (a, v) { return a + v.min * 60000; }, 0);
  var herateLukko = null;
  var NOPEUS = +window.__pjNopeus || 1;   // vain selaintestit nopeuttavat ajan kulkua (addInitScript)

  /* Äänimalja (Web Audio, ei äänitiedostoa): epäharmoniset osasävelet, pehmeä isku, hidas hiipuminen ja huojunta.
     Soi iltaohjelman alussa, vaiheiden välissä ja lopussa (kaksi iskua). AudioContext luodaan lootuksen napautuksesta. */
  var aani = null;
  try { var tallennettu = localStorage.getItem('md-pj-malja'); if (tallennettu !== null) maljaK.checked = tallennettu === '1'; } catch (e) { /* ei tallennusta */ }
  maljaK.addEventListener('change', function () { try { localStorage.setItem('md-pj-malja', maljaK.checked ? '1' : '0'); } catch (e) { /* ei tallennusta */ } });
  function herataAani() {
    try {
      if (!aani) { var AC = window.AudioContext || window.webkitAudioContext; if (AC) aani = new AC(); }
      if (aani && aani.state === 'suspended') aani.resume();
    } catch (e) { aani = null; }
  }
  function malja(voima, viive) {
    if (!aani || !maljaK.checked || NOPEUS !== 1) return;
    var alku = aani.currentTime + (viive || 0), f0 = 220;
    var paa = aani.createGain(); paa.gain.value = 0.11 * voima; paa.connect(aani.destination);
    [[1, 1, 7], [2.76, 0.45, 4.5], [5.4, 0.22, 2.6], [8.93, 0.1, 1.5]].forEach(function (o) {
      [[0, 1], [0.7 * o[0], 0.8]].forEach(function (h) {
        var osc = aani.createOscillator(), g = aani.createGain();
        osc.frequency.value = f0 * o[0] + h[0];
        g.gain.setValueAtTime(0.0001, alku);
        g.gain.linearRampToValueAtTime(o[1] * h[1], alku + 0.006);
        g.gain.exponentialRampToValueAtTime(0.0001, alku + o[2] * 6.9);
        osc.connect(g); g.connect(paa);
        osc.start(alku); osc.stop(alku + o[2] * 6.9 + 0.1);
      });
    });
  }

  /* ---- Ääniopastus silmät kiinni harjoitteluun (kytkimet muistetaan selaimessa) ----
     Aalto: suodatettu kohina voimistuu ja kirkastuu sisäänhengityksellä, hiipuu uloshengityksellä ja hiljenee
     pidätyksessä; vaiheen vaihtuessa hiljainen kellon ääni. Puhe: selaimen puheääni sanoo vaiheen sivun kielellä. */
  var aaniK = {}, kohina = null, KIELI = { lv: 'lv-LV', en: 'en-GB', fi: 'fi-FI' }[document.documentElement.lang] || 'lv-LV';
  var puheAani = null, huomEl = $('.pj-aani__huom');
  Array.prototype.forEach.call(document.querySelectorAll('[data-aani]'), function (k) {
    var avain = k.getAttribute('data-aani');
    aaniK[avain] = k;
    try { k.checked = localStorage.getItem('md-pj-' + avain) === '1'; } catch (e) { /* ei tallennusta */ }
    k.addEventListener('change', function () {
      try { localStorage.setItem('md-pj-' + avain, k.checked ? '1' : '0'); } catch (e) { /* ei tallennusta */ }
      if (avain === 'aalto' && !k.checked) aaltoHiljaa();
      if (avain === 'puhe') { valitseAani(); if (!k.checked) vaikene(); }
    });
  });
  function valitseAani() {
    var ss = window.speechSynthesis;
    if (!ss) { huomEl.hidden = !aaniK.puhe.checked; return; }
    var aanet = ss.getVoices() || [], kieli = KIELI.slice(0, 2);
    puheAani = aanet.filter(function (a) { return a.lang && a.lang.replace('_', '-').toLowerCase() === KIELI.toLowerCase(); })[0]
      || aanet.filter(function (a) { return a.lang && a.lang.slice(0, 2).toLowerCase() === kieli; })[0] || null;
    huomEl.hidden = !aaniK.puhe.checked || !aanet.length || !!puheAani;
  }
  if (window.speechSynthesis) { valitseAani(); try { window.speechSynthesis.addEventListener('voiceschanged', valitseAani); } catch (e) { /* vanha selain */ } }
  function puhu(teksti) {
    var ss = window.speechSynthesis;
    if (!aaniK.puhe.checked || !ss || !teksti || !window.SpeechSynthesisUtterance) return;
    var u = new SpeechSynthesisUtterance(teksti);
    u.lang = KIELI; u.rate = 0.9; u.pitch = 0.95; u.volume = 1;
    try { if (puheAani) u.voice = puheAani; } catch (e) { /* ääni ei kelpaa: selaimen oletus */ }
    ss.speak(u);
  }
  function vaikene() { try { if (window.speechSynthesis) window.speechSynthesis.cancel(); } catch (e) { /* ei tukea */ } }
  function avaaPuhe() {   // iOS: ensimmäinen puhe pitää käynnistää napautuksesta
    if (aaniK.puhe.checked && window.speechSynthesis && window.SpeechSynthesisUtterance) {
      var u = new SpeechSynthesisUtterance(' '); u.volume = 0; u.lang = KIELI; window.speechSynthesis.speak(u);
    }
  }
  function aaltoPaalle() {
    if (!aani || !aaniK.aalto.checked || kohina) return;
    var pituus = aani.sampleRate * 2, puskuri = aani.createBuffer(1, pituus, aani.sampleRate), d = puskuri.getChannelData(0);
    for (var i = 0; i < pituus; i++) d[i] = Math.random() * 2 - 1;
    var lahde = aani.createBufferSource(); lahde.buffer = puskuri; lahde.loop = true;
    var suodin = aani.createBiquadFilter(); suodin.type = 'lowpass'; suodin.frequency.value = 450; suodin.Q.value = 0.4;
    var taso = aani.createGain(); taso.gain.value = 0.0001;
    lahde.connect(suodin); suodin.connect(taso); taso.connect(aani.destination); lahde.start();
    kohina = { lahde: lahde, suodin: suodin, taso: taso };
  }
  function aaltoHiljaa() {
    if (!kohina) return;
    var k = kohina, nyt = aani.currentTime; kohina = null;
    k.taso.gain.setTargetAtTime(0.0001, nyt, 0.25);
    setTimeout(function () { try { k.lahde.stop(); } catch (e) { /* jo pysähtynyt */ } }, 1500);
  }
  var aaltoViime = 0;
  function aaltoAsento(p, pidatys) {
    if (!kohina || aani.currentTime - aaltoViime < 0.1) return;   // 10 päivitystä sekunnissa riittää, ajastuslista ei kasva
    aaltoViime = aani.currentTime;
    var nyt = aani.currentTime, voima = pidatys ? 0.22 : 0.12 + 0.88 * p;
    kohina.taso.gain.cancelScheduledValues(nyt); kohina.suodin.frequency.cancelScheduledValues(nyt);
    kohina.taso.gain.setTargetAtTime(0.16 * voima, nyt, 0.12);
    kohina.suodin.frequency.setTargetAtTime(450 + 1400 * p, nyt, 0.12);
  }
  function kello(f0) {   // hiljainen, lyhyt kellon ääni vaiheen vaihtuessa (aalto-tilassa)
    if (!aani || !aaniK.aalto.checked || NOPEUS !== 1) return;
    var alku = aani.currentTime;
    [[1, 1], [2.76, 0.4]].forEach(function (o) {
      var osc = aani.createOscillator(), g = aani.createGain();
      osc.frequency.value = f0 * o[0];
      g.gain.setValueAtTime(0.0001, alku);
      g.gain.linearRampToValueAtTime(0.05 * o[1], alku + 0.005);
      g.gain.exponentialRampToValueAtTime(0.0001, alku + 2.2);
      osc.connect(g); g.connect(aani.destination); osc.start(alku); osc.stop(alku + 2.3);
    });
  }
  var KELLOT = { 'in': 660, pida: 523, out: 440, tyhja: 392 };

  function ease(u) { return (1 - Math.cos(Math.PI * u)) / 2; }
  function luvuksi(x) { return String(Math.round(x * 10) / 10).replace('.', desimaali); }
  function mmss(ms) { var s = Math.max(0, Math.round(ms / 1000)); return Math.floor(s / 60) + ':' + ('0' + (s % 60)).slice(-2); }

  /* Vaiheet tahdin, pidätyskytkimen ja (pidennetyssä uloshengityksessä) valitun rytmin mukaan */
  function rakenna() {
    var vanha = kesto, kerroin = ohjelma ? 1 : TAHDIT[tahtiI];
    var lahde = tek.vaiheet;
    if (ohjelma && ILTA.vaiheet[ohjVaihe].rytmit) {
      var r = ILTA.vaiheet[ohjVaihe].rytmit[rytmiI];
      lahde = [{ k: 'in', s: r[0] }, { k: 'out', s: r[1] }];
    }
    var mukaan = tek.pidatykset === null || pidK.checked;
    vaiheet = lahde.filter(function (v) { return !v.pidatys || mukaan; }).map(function (v) {
      return { k: v.k, s: v.s * kerroin, osat: v.osat || [], puoli: v.puoli || 0, humina: !!v.humina };
    });
    kesto = vaiheet.reduce(function (a, v) { return a + v.s; }, 0);
    t = t * kesto / vanha;   // tahdin muutos kesken harjoituksen: sama kohta kierroksesta
    tahtiS.value = luvuksi(kesto) + ' s';
    for (var i = 0; i < tahtiNapit.length; i++) {
      var suunta = +tahtiNapit[i].getAttribute('data-tahti');
      tahtiNapit[i].disabled = suunta < 0 ? tahtiI === 0 : tahtiI === TAHDIT.length - 1;
    }
    kuvioEl.textContent = vaiheet.map(function (v) { return luvuksi(v.s); }).join(' · ');
    vaiheNyt = -1;
  }

  /* Näytön pitäminen päällä harjoituksen aikana (puhelin ei sammu kesken iltaohjelman) */
  function pidaNaytto(paalla) {
    try {
      if (paalla && navigator.wakeLock && !herateLukko) {
        navigator.wakeLock.request('screen').then(function (l) { herateLukko = l; l.addEventListener('release', function () { herateLukko = null; }); }, function () {});
      } else if (!paalla && herateLukko) { herateLukko.release(); herateLukko = null; }
    } catch (e) { /* ei tukea */ }
  }

  function asetaTila(uusi) {
    tila = uusi;
    ohjain.setAttribute('data-tila', uusi);
    var kaynnissa = uusi === 'kaynnissa';
    nappi.setAttribute('aria-pressed', kaynnissa ? 'true' : 'false');
    nappi.setAttribute('aria-label', kaynnissa ? UI.pause : uusi === 'loppu' ? ILTA.ui.alusta : UI.start);
    pidaNaytto(kaynnissa);
    if (kaynnissa) aaltoPaalle(); else { aaltoHiljaa(); vaikene(); }
    if (!kaynnissa) {
      sana.textContent = uusi === 'tauko' ? UI.paused : uusi === 'loppu' ? ILTA.ui.valmis : UI.hint;
      osaEl.textContent = uusi === 'loppu' ? ILTA.ui.valmis_osa : '';
      luku.textContent = ''; ohjain.removeAttribute('data-humina');
      vaiheNyt = osaNyt = lukuNyt = -1;
      if (uusi === 'loppu') { ilmoitus.textContent = ILTA.ui.valmis + '. ' + ILTA.ui.valmis_osa; puhu(ILTA.ui.valmis + '. ' + ILTA.ui.valmis_osa); }
    }
  }

  /* Iltaohjelman vaihe: harjoitus, otsikko ja "seuraavaksi" */
  function ohjelmanVaihe(i, ilmoita) {
    ohjVaihe = i; ohjVaiheMs = 0;
    var v = ILTA.vaiheet[i];
    tek = v.tek;
    trEl.textContent = (i + 1) + '/' + ILTA.vaiheet.length + ' · ' + v.otsikko;
    var s = ILTA.vaiheet[i + 1];
    seuraavaEl.textContent = s ? ILTA.ui.seuraava + ': ' + s.tek.nimi : '';
    t = 0; kesto = 1;
    rakenna();
    if (ilmoita) { ilmoitus.textContent = v.otsikko; malja(1, 0); puhu((i + 1) + '. ' + v.otsikko); }
  }
  function paivitaEteneminen() {
    eteneminen.value = Math.min(1, ohjKokoMs / ohjKesto);
    jaljellaEl.textContent = mmss(ohjKesto - ohjKokoMs);
  }

  function nollaa() {
    t = 0; kierros = 0; aikaMs = 0; sekNyt = -1;
    kierrosEl.textContent = '0'; aikaEl.textContent = '0:00';
    if (ohjelma) { ohjKokoMs = 0; ohjelmanVaihe(0, false); paivitaEteneminen(); }
    asetaTila('valmis');
    kaynnista();
  }

  /* Yksi ruutu: kierroksen kohta → vaihe → lootuksen asento */
  function askel(nyt) {
    var dt = Math.min(nyt - viime, 250);
    viime = nyt;
    var p, puoli = 0;
    if (tila === 'kaynnissa') {
      var kulunut = dt * NOPEUS;
      t += kulunut / 1000; aikaMs += kulunut;
      if (ohjelma) { ohjVaiheMs += kulunut; ohjKokoMs += kulunut; }
      while (t >= kesto) {
        t -= kesto; kierros++; kierrosEl.textContent = String(kierros);
        /* iltaohjelma: vaihe vaihtuu, kun aika on täynnä ja hengitys päättynyt */
        if (ohjelma && ohjVaiheMs >= ILTA.vaiheet[ohjVaihe].min * 60000) {
          if (ohjVaihe + 1 < ILTA.vaiheet.length) { ohjelmanVaihe(ohjVaihe + 1, true); }
          else { ohjKokoMs = ohjKesto; paivitaEteneminen(); asetaTila('loppu'); malja(1, 0); malja(0.7, 3.5); break; }
        }
      }
    }
    if (tila === 'kaynnissa') {
      var alku = 0, i = 0;
      while (i < vaiheet.length - 1 && t >= alku + vaiheet[i].s) { alku += vaiheet[i].s; i++; }
      var v = vaiheet[i], u = Math.min(1, (t - alku) / v.s);
      p = v.k === 'in' ? ease(u) : v.k === 'out' ? 1 - ease(u) : v.k === 'pida' ? 1 : 0;
      puoli = v.puoli;
      aaltoAsento(p, v.k === 'pida');
      if (i !== vaiheNyt) {
        vaiheNyt = i; osaNyt = -2;   // -2: alateksti päivittyy aina vaiheen vaihtuessa (myös tyhjäksi)
        sana.textContent = UI[v.k];
        if (v.humina) ohjain.setAttribute('data-humina', ''); else ohjain.removeAttribute('data-humina');
        if (!ohjelma || ohjVaiheMs > 1000) ilmoitus.textContent = UI[v.k] + (v.osat.length === 1 ? ' – ' + v.osat[0] : '');
        kello(KELLOT[v.k]);
        var lisa = v.osat.length && v.osat[0] !== 'mmm' ? ', ' + v.osat[0] : '';
        puhu(UI[v.k] + lisa);
      }
      var o = v.osat.length ? Math.min(v.osat.length - 1, Math.floor(u * v.osat.length)) : -1;
      if (o !== osaNyt) { if (o > 0 && osaNyt >= 0) puhu(v.osat[o]); osaNyt = o; osaEl.textContent = o < 0 ? '' : v.osat[o]; }   // dirghan osat ääneen
      var jaljella = Math.max(1, Math.ceil(v.s - (t - alku) - 1e-6));
      if (jaljella !== lukuNyt) { lukuNyt = jaljella; luku.textContent = String(jaljella); }
      var sek = Math.floor(aikaMs / 1000);
      if (sek !== sekNyt) { sekNyt = sek; aikaEl.textContent = mmss(aikaMs); if (ohjelma) paivitaEteneminen(); }
    } else if (tila === 'loppu') {
      p = 0;   // ohjelma päättyi: lootus sulkeutuu ja jää lepoon
    } else {
      p = 0.3 + 0.1 * Math.sin(nyt / 1000 * 2 * Math.PI / 7);   // odottaa: lootus hengittää hiljaa
    }
    var k = Math.min(1, dt / (tila === 'loppu' ? 900 : 110));   // pehmennys: ei hyppyä aloitettaessa tai vaihetta vaihdettaessa
    pNaytetty += (p - pNaytetty) * k;
    puoliNaytetty += (puoli - puoliNaytetty) * Math.min(1, dt / 350);
    ohjain.style.setProperty('--p', pNaytetty.toFixed(4));
    ohjain.style.setProperty('--puoli', puoliNaytetty.toFixed(3));
    var lepaa = tila === 'tauko' || (tila === 'loppu' && pNaytetty < 0.002);
    raf = lepaa ? 0 : requestAnimationFrame(askel);
  }

  function kaynnista() {
    if (raf) return;
    viime = performance.now();
    raf = requestAnimationFrame(askel);
  }

  function vaihda() {
    if (tila === 'kaynnissa') { asetaTila('tauko'); return; }
    if (tila === 'loppu') nollaa();
    herataAani();
    avaaPuhe();
    if (ohjelma && ohjKokoMs === 0) malja(0.8, 0.05);
    asetaTila('kaynnissa');
    kaynnista();
    piilotaYla();
  }

  /* Harjoituksen tai iltaohjelman valinta: otsikko, rytmi, säätimet, ohje ja navigaatio */
  function valitse(id, historiaan) {
    var onOhjelma = id === 'ilta';
    if (!onOhjelma && !D.tek[id]) return;
    valintaId = id;
    ohjelma = onOhjelma ? ILTA : null;
    paneeli.hidden = !onOhjelma;
    tahtiRyhma.hidden = onOhjelma;
    mittari.hidden = onOhjelma;   // ohjelmassa jäljellä oleva aika näkyy etenemispalkin alla
    if (onOhjelma) {
      nimiEl.textContent = ILTA.nimi; nimiEl.removeAttribute('lang');
      pidL.hidden = true; pidK.checked = false;
    } else {
      tek = D.tek[id];
      nimiEl.textContent = tek.nimi; nimiEl.setAttribute('lang', 'sa-Latn'); trEl.textContent = tek.tr;
      pidL.hidden = tek.pidatykset === null;
      pidK.checked = tek.pidatykset === true;
    }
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
    if (!onOhjelma) { t = 0; kesto = 1; rakenna(); }
    nollaa();
    if (historiaan) {
      var u = new URL(onOhjelma ? ILTA.url : tek.url);
      history.pushState({ t: id }, '', u.pathname + u.search);
    }
  }

  nappi.addEventListener('click', vaihda);
  for (var n = 0; n < tahtiNapit.length; n++) {
    tahtiNapit[n].addEventListener('click', function () {
      tahtiI = Math.max(0, Math.min(TAHDIT.length - 1, tahtiI + +this.getAttribute('data-tahti')));
      rakenna();
    });
  }
  for (var q = 0; q < rytmiNapit.length; q++) {
    rytmiNapit[q].addEventListener('click', function () {
      rytmiI = +this.getAttribute('data-rytmi');
      for (var z = 0; z < rytmiNapit.length; z++) rytmiNapit[z].setAttribute('aria-pressed', rytmiNapit[z] === this ? 'true' : 'false');
      if (ohjelma && ILTA.vaiheet[ohjVaihe].rytmit) rakenna();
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
    if (a.getAttribute('data-tek') !== valintaId) valitse(a.getAttribute('data-tek'), true);
  });
  window.addEventListener('popstate', function () {
    var id = new URLSearchParams(location.search).get('t');
    valitse(D.tek[id] || id === 'ilta' ? id : Object.keys(D.tek)[0], false);
  });

  /* ---- Yläreuna piiloon, kun osoitin viedään pois; esiin, kun se tuodaan yläreunaan ---- */
  var hiiri = window.matchMedia('(hover: hover) and (pointer: fine)').matches;
  var ajastin = 0;
  function naytaYla() {
    clearTimeout(ajastin); ajastin = 0;
    yla.classList.remove('pj-yla--piilo');
    kahva.hidden = true; kahva.setAttribute('aria-expanded', 'true');
  }
  function piilotaYla() {
    clearTimeout(ajastin); ajastin = 0;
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

  /* ---- Komentokeskus (Ctrl K): harjoitukset, iltaohjelma ja käynnistys ---- */
  (window.komentokeskusSivu = window.komentokeskusSivu || []).push(function () {
    var r = [{ otsikko: tila === 'kaynnissa' ? UI.pause : UI.start, kuvaus: ohjelma ? ILTA.nimi : tek.nimi, merkki: '✿', paino: 40,
      sanat: 'start aloita sakt pause tauko lotus lootus lotoss breathe hengitys elpa', suorita: function () { vaihda(); nappi.focus(); } }];
    if (valintaId !== 'ilta') {
      r.push({ otsikko: ILTA.nimi, kuvaus: ILTA.tr, merkki: '☾', paino: 20, sanat: 'ilta evening vakars uni sleep miegs nukkumaan 10 min',
        suorita: function () { valitse('ilta', true); nappi.focus(); } });
    }
    Object.keys(D.tek).forEach(function (id) {
      if (id === valintaId) return;
      r.push({ otsikko: D.tek[id].nimi, kuvaus: D.tek[id].tr, merkki: '✿', sanat: id.replace('-', ' ') + ' ' + D.tek[id].tr,
        suorita: function () { valitse(id, true); nappi.focus(); } });
    });
    return r;
  });

  history.replaceState({ t: main.getAttribute('data-aktiivinen') }, '');
  valitse(main.getAttribute('data-aktiivinen'), false);
})();
