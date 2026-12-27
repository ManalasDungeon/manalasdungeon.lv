/* Dungeon Command Center: komentokeskus, joka avautuu Ctrl+K:lla (Macissa Cmd+K), /-näppäimellä tai
 * sivun reunan hakunapista. Hakemisto (sivut, toiminnot, case-tarinat) tulee osoitteesta
 * /komennot.php?lang=… vasta ensimmäisellä avauksella; elävä tieto (sää, tila, uutiset) haetaan
 * julkisesta API:sta (/api/v1/…) vasta, kun toiminto valitaan.
 *
 * Saavutettavuus: natiivi <dialog> (modaali, Esc sulkee, tausta inertti), hakukenttä on combobox,
 * tulokset listbox; aria-activedescendant kertoo valitun rivin, fokus palaa avaajaan.
 * Haku vertaa otsikkoa, kuvausta ja kolmikielisiä avainsanoja ilman tarkkeita (cesis = Cēsis),
 * joten "weather", "laiks" ja "sää" löytävät saman toiminnon.
 *
 * Sivukohtaiset toiminnot ("Tällä sivulla"): sivun oma skripti voi lisätä funktion jonoon
 *   (window.komentokeskusSivu = window.komentokeskusSivu || []).push(function () { return [{ otsikko, kuvaus, merkki, sanat, paino?, suorita }]; });
 * Funktio kutsutaan aina, kun lista piirretään, joten toiminnot kuvaavat sivun senhetkistä tilaa
 * (esim. "Piilota taso" / "Näytä taso"). Lisäksi jokainen näkyvä h2 on hyppy sivun kohtaan.
 * suorita() ajetaan heti ikkunan sulkemisen jälkeen; se siirtää fokuksen itse (muuten fokus palaa avaajaan). */
(function () {
  'use strict';
  var LANG = (document.documentElement.lang || 'lv').slice(0, 2);
  if (['lv', 'en', 'fi'].indexOf(LANG) < 0) LANG = 'lv';
  var data = null, lataus = null, dlg, kentta, lista, tila, otsikko, avaaja = null;
  var rivit = [], valittu = 0, nakyma = null;            /* nakyma: null = haku, muuten alinäkymän nimi */
  var sivunToiminto = false;                              /* sivun toiminto hoitaa fokuksen itse */
  var MAC = /Mac|iPhone|iPad/.test(navigator.platform || navigator.userAgent);

  function hae() {
    if (data) return Promise.resolve(data);
    if (!lataus) {
      lataus = fetch('/komennot.php?lang=' + LANG, { credentials: 'same-origin' })
        .then(function (r) { if (!r.ok) throw new Error(r.status); return r.json(); })
        .then(function (d) { data = d; return d; })
        .catch(function (e) { lataus = null; throw e; });
    }
    return lataus;
  }
  function api(polku) {
    return fetch('/api/v1/' + polku, { credentials: 'same-origin' }).then(function (r) { if (!r.ok) throw new Error(r.status); return r.json(); });
  }

  /* Sivuston omat osoitteet ovat hakemistossa absoluuttisia (SITE_URL): siirrytään aina samaan alkuperään */
  function mene(url) {
    location.href = String(url).replace(/^https:\/\/manalasdungeon\.lv\//, location.origin + '/');
  }

  /* ---- Haku: tarkkeeton vertailu, pisteytys ---- */
  function norm(s) { return String(s || '').toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/[’'`]/g, ''); }
  function pisteet(k, sanat) {
    var o = norm(k.otsikko), kv = norm(k.kuvaus), av = norm(k.sanat), yht = 0;
    for (var i = 0; i < sanat.length; i++) {
      var s = sanat[i], p = 0;
      if (o.indexOf(s) === 0) p = 100;
      else if ((' ' + o).indexOf(' ' + s) >= 0) p = 70;
      else if (o.indexOf(s) >= 0) p = 45;
      else if ((' ' + av).indexOf(' ' + s) >= 0) p = 40;
      else if (av.indexOf(s) >= 0) p = 22;
      else if ((' ' + kv).indexOf(' ' + s) >= 0) p = 14;
      else if (s.length >= 4 && lahella(s, o)) p = 30;           /* yksi kirjoitusvirhe otsikon sanassa ("kornikka", "wheather") */
      else if (s.length >= 4 && lahella(s, av)) p = 18;          /* … tai hakusanoissa */
      else if (s.length >= 4 && alijono(s, o)) p = 6;            /* sumea: kirjaimet järjestyksessä otsikossa */
      if (!p) return 0;                                          /* kaikkien sanojen pitää osua */
      yht += p;
    }
    return yht + (k.laji === 'toiminto' ? 3 : k.laji === 'tama' ? 5 : 0) + (k.paino || 0);    /* paino: sivu voi nostaa omia toimintojaan */
  }
  function alijono(s, t) { var j = 0; for (var i = 0; i < t.length && j < s.length; i++) if (t[i] === s[j]) j++; return j === s.length; }
  /* Enintään yksi muokkaus: vaihto, puuttuva tai ylimääräinen kirjain tai kahden vierekkäisen kirjaimen vaihto. */
  function yksiVirhe(a, b) {
    if (a === b) return true;
    var la = a.length, lb = b.length, i = 0;
    if (Math.abs(la - lb) > 1) return false;
    while (i < la && i < lb && a[i] === b[i]) i++;
    if (la === lb) return a.slice(i + 1) === b.slice(i + 1) || (a[i] === b[i + 1] && a[i + 1] === b[i] && a.slice(i + 2) === b.slice(i + 2));
    return la > lb ? a.slice(i + 1) === b.slice(i) : a.slice(i) === b.slice(i + 1);
  }
  /* Onko tekstissä sana, joka on hakusanasta (tai jonka alku on) yhden kirjoitusvirheen päässä? */
  function lahella(s, teksti) {
    var w = teksti.split(/[^a-z0-9]+/);
    for (var i = 0; i < w.length; i++) {
      if (w[i].length < 3) continue;
      if (yksiVirhe(s, w[i]) || (w[i].length > s.length && yksiVirhe(s, w[i].slice(0, s.length)))) return true;
    }
    return false;
  }

  /* ---- Viimeksi valitut: tunnisteet vain kävijän omaan selaimeen (localStorage), ei palvelimelle ---- */
  var VIIM = 'md-kk-viimeiset';
  function viimeiset() {
    try { var v = JSON.parse(localStorage.getItem(VIIM) || '[]'); return Array.isArray(v) ? v.filter(function (x) { return typeof x === 'string'; }) : []; }
    catch (e) { return []; }
  }
  function muista(k) {
    if (!k || !k.id || k.laji === 'tama') return;
    try { localStorage.setItem(VIIM, JSON.stringify([k.id].concat(viimeiset().filter(function (x) { return x !== k.id; })).slice(0, 8))); }
    catch (e) { /* yksityinen selaus tai tallennus estetty: ei muistia */ }
  }
  function nykyinen(k) {                 /* nykyistä sivua tai nykyistä kieltä ei tarjota viimeisimpinä */
    if (k.toiminto === 'kieli') return k.arvo === LANG;
    if (!k.url) return false;
    try { return new URL(k.url, location.href).pathname.replace(/\/$/, '') === location.pathname.replace(/\/$/, ''); } catch (e) { return false; }
  }

  /* ---- Rakentaminen ---- */
  function el(n, a, t) { var e = document.createElement(n); for (var k in a) if (a.hasOwnProperty(k)) e.setAttribute(k, a[k]); if (t != null) e.textContent = t; return e; }

  function rakenna() {
    if (dlg) return;
    dlg = el('dialog', { 'class': 'kk', 'aria-labelledby': 'kk-otsikko' });
    var kehys = el('div', { 'class': 'kk__kehys' });
    otsikko = el('h2', { 'class': 'kk__otsikko', id: 'kk-otsikko' }, 'Dungeon Command Center');
    var rivi = el('div', { 'class': 'kk__hakurivi' });
    rivi.innerHTML = '<svg class="kk__luuppi" viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="M20 20l-4-4"/></svg>';
    kentta = el('input', { 'class': 'kk__kentta', type: 'text', role: 'combobox', 'aria-expanded': 'true', 'aria-controls': 'kk-lista',
                            'aria-autocomplete': 'list', autocomplete: 'off', spellcheck: 'false', id: 'kk-kentta' });
    var kbd = el('kbd', { 'class': 'kk__esc', 'aria-hidden': 'true' }, 'Esc');
    rivi.appendChild(kentta); rivi.appendChild(kbd);
    lista = el('ul', { 'class': 'kk__lista', id: 'kk-lista', role: 'listbox', 'aria-labelledby': 'kk-otsikko' });
    tila = el('p', { 'class': 'kk__ohje', 'aria-live': 'polite' });
    kehys.appendChild(otsikko); kehys.appendChild(rivi); kehys.appendChild(lista); kehys.appendChild(tila);
    dlg.appendChild(kehys);
    document.body.appendChild(dlg);

    kentta.addEventListener('input', function () { if (nakyma) nakyma = null; nayta(); });
    kentta.addEventListener('keydown', nappain);
    lista.addEventListener('click', function (e) { var li = e.target.closest('[role="option"]'); if (li) suorita(+li.dataset.i); });
    lista.addEventListener('mousemove', function (e) { var li = e.target.closest('[role="option"]'); if (li && +li.dataset.i !== valittu) valitse(+li.dataset.i, false); });
    dlg.addEventListener('click', function (e) { if (e.target === dlg) sulje(); });     /* klikkaus taustaan */
    dlg.addEventListener('close', function () {
      document.documentElement.classList.remove('kk-auki');
      var oma = sivunToiminto; sivunToiminto = false;
      if ((!oma || document.activeElement === document.body) && avaaja && avaaja.focus && document.contains(avaaja)) avaaja.focus();
    });
  }

  function avaa() {
    rakenna();
    if (dlg.open) { kentta.focus(); kentta.select(); return; }
    avaaja = document.activeElement;
    nakyma = null; kentta.value = '';
    lista.innerHTML = ''; tila.textContent = '…';
    dlg.showModal();
    document.documentElement.classList.add('kk-auki');
    kentta.focus();
    hae().then(function (d) {
      otsikko.textContent = d.ui.nimi; kentta.placeholder = d.ui.haku; kentta.setAttribute('aria-label', d.ui.haku);
      nayta();
    }).catch(function () { tila.textContent = 'Error'; });
  }
  function sulje() { if (dlg && dlg.open) dlg.close(); }

  /* ---- Tällä sivulla: sivun rekisteröimät toiminnot + hypyt otsikoihin ---- */
  function nakyvaTeksti(e) {
    var c = e.cloneNode(true);
    c.querySelectorAll('[aria-hidden="true"], .hr-maara, .visually-hidden, .sr-only').forEach(function (x) { x.remove(); });
    return c.textContent.replace(/\s+/g, ' ').trim();
  }
  function hyppy(h) {
    return function () {
      if (!h.hasAttribute('tabindex') && !/^(A|BUTTON|INPUT)$/.test(h.tagName)) h.setAttribute('tabindex', '-1');
      h.focus({ preventScroll: true });
      h.scrollIntoView({ behavior: 'smooth', block: 'start' });
    };
  }
  function sivunKohteet() {
    var t = [];
    (window.komentokeskusSivu || []).forEach(function (f) {
      try { var r = typeof f === 'function' ? f() : f; if (r && r.length) t = t.concat(r); } catch (e) { /* ohitetaan */ }
    });
    var juuri = document.querySelector('main') || document.body, nahty = {};
    t.forEach(function (k) { nahty[norm(k.otsikko)] = 1; });
    [].slice.call(juuri.querySelectorAll('h2')).forEach(function (h) {
      if (t.length >= 60 || h.closest('.kk, dialog, [hidden]') || !h.getClientRects().length) return;
      var nimi = nakyvaTeksti(h);
      if (!nimi || nahty[norm(nimi)]) return;
      nahty[norm(nimi)] = 1;
      t.push({ otsikko: nimi, kuvaus: data.ui.osio, merkki: '§', suorita: hyppy(h), otsikkohyppy: true });
    });
    return t.map(function (k) { k.laji = 'tama'; return k; });
  }

  /* ---- Näkymät ---- */
  function nayta() {
    if (!data) return;
    var q = norm(kentta.value.trim()), U = data.ui, sivu = sivunKohteet();
    rivit = [];
    if (!q) {
      /* sivun omat toiminnot ensin; otsikkohypyt vain, jos omia ei ole */
      var omat = sivu.filter(function (k) { return !k.otsikkohyppy; });
      var tunnisteet = {};
      data.kohteet.forEach(function (k) { if (k.id) tunnisteet[k.id] = k; });
      ryhma(U.tama, (omat.length ? omat : sivu).slice(0, 6));          /* sivun omat ensin: osuvimmat juuri tässä */
      ryhma(U.viimeiset, viimeiset().map(function (id) { return tunnisteet[id]; })
        .filter(function (k) { return k && !nykyinen(k); }).slice(0, 4));
      ryhma(U.toiminnot, data.kohteet.filter(function (k) { return k.laji === 'toiminto'; }).slice(0, 6));
      ryhma(U.sivut, data.kohteet.filter(function (k) { return k.laji === 'sivu'; }));
      ryhma(U.tapaukset, data.kohteet.filter(function (k) { return k.laji === 'tapaus'; }));
    } else {
      var sanat = q.split(/\s+/);
      var osumat = sivu.concat(data.kohteet).map(function (k) { return [pisteet(k, sanat), k]; })
        .filter(function (x) { return x[0] > 0; }).sort(function (a, b) { return b[0] - a[0]; }).map(function (x) { return x[1]; });
      ryhma(U.tulokset, osumat.slice(0, 12));
    }
    piirra(rivit.length ? U.ohje : U.ei);
  }
  function ryhma(nimi, kohteet) {
    if (!kohteet.length) return;
    rivit.push({ ryhma: nimi });
    kohteet.forEach(function (k) { rivit.push({ k: k }); });
  }

  function piirra(viesti) {
    lista.innerHTML = '';
    var n = 0, eka = -1;
    rivit.forEach(function (r, i) {
      if (r.ryhma) { lista.appendChild(el('li', { 'class': 'kk__ryhma', role: 'presentation' }, r.ryhma)); return; }
      var k = r.k, li = el('li', { 'class': 'kk__rivi kk__rivi--' + (k.laji || 'tieto'), role: 'option', id: 'kk-r' + i, 'data-i': String(i), 'aria-selected': 'false' });
      li.appendChild(el('span', { 'class': 'kk__merkki', 'aria-hidden': 'true' }, merkki(k)));
      var t = el('span', { 'class': 'kk__teksti' });
      t.appendChild(el('span', { 'class': 'kk__nimi' }, k.otsikko));
      if (k.kuvaus) t.appendChild(el('span', { 'class': 'kk__kuvaus' }, k.kuvaus));
      li.appendChild(t);
      var lajinimi = { sivu: data.ui.t_sivu, toiminto: data.ui.t_toiminto, tapaus: data.ui.t_tapaus, uutinen: data.ui.t_uutinen, tama: data.ui.t_tama }[k.laji];
      if (lajinimi) li.appendChild(el('span', { 'class': 'kk__laji' }, lajinimi));
      lista.appendChild(li);
      if (eka < 0) eka = i;
      n++;
    });
    tila.textContent = viesti || '';
    if (eka >= 0) valitse(eka, false); else kentta.removeAttribute('aria-activedescendant');
  }
  function merkki(k) {
    if (k.merkki) return k.merkki;
    if (k.laji === 'toiminto') return { saa: '☀', tila: '◉', uutiset: '✦', kieli: 'Aa', linkki: '\u2197\uFE0E', hiukkaset: '✧', kopioi: '⧉', auseklis: '✶' }[k.toiminto] || '›';
    if (k.laji === 'tapaus') return '◆';
    if (k.laji === 'uutinen') return '✦';
    return '›';
  }

  function valitse(i, vieritys) {
    if (!rivit[i] || rivit[i].ryhma) return;
    var vanha = document.getElementById('kk-r' + valittu);
    if (vanha) vanha.setAttribute('aria-selected', 'false');
    valittu = i;
    var li = document.getElementById('kk-r' + i);
    if (!li) return;
    li.setAttribute('aria-selected', 'true');
    kentta.setAttribute('aria-activedescendant', li.id);
    if (vieritys !== false) li.scrollIntoView({ block: 'nearest' });
  }
  function siirra(d) {
    var i = valittu;
    for (var n = 0; n < rivit.length; n++) {
      i = (i + d + rivit.length) % rivit.length;
      if (!rivit[i].ryhma) { valitse(i); return; }
    }
  }
  function nappain(e) {
    if (e.key === 'ArrowDown') { e.preventDefault(); siirra(1); }
    else if (e.key === 'ArrowUp') { e.preventDefault(); siirra(-1); }
    else if (e.key === 'Home' && !kentta.value) { e.preventDefault(); siirra(1); }
    else if (e.key === 'Enter') { e.preventDefault(); suorita(valittu); }
    else if (e.key === 'Backspace' && nakyma && !kentta.value) { e.preventDefault(); nakyma = null; nayta(); }
  }

  /* ---- Toiminnot ---- */
  function suorita(i) {
    var r = rivit[i];
    if (!r || r.ryhma) return;
    var k = r.k;
    if (k.toiminto === 'takaisin') { nakyma = null; kentta.value = ''; nayta(); kentta.focus(); return; }
    muista(k);
    if (typeof k.suorita === 'function') {               /* ikkuna kiinni ensin, jotta toiminto voi siirtää fokuksen sivulle */
      sivunToiminto = true; sulje();
      try { k.suorita(); } catch (e) { /* sivun toiminnon virhe ei kaada komentokeskusta */ }
      return;
    }
    if (k.url) { mene(k.url); return; }
    switch (k.toiminto) {
      case 'kieli': vaihdaKieli(k.arvo); return;
      case 'linkki': mene(k.arvo); return;
      case 'kopioi':
        var url = location.origin + location.pathname + (location.search.indexOf('lang=') >= 0 ? '?lang=' + LANG : '');
        (navigator.clipboard ? navigator.clipboard.writeText(url) : Promise.reject()).then(function () { tila.textContent = data.ui.kopioitu; }, function () { tila.textContent = url; });
        return;
      case 'hiukkaset': alinakyma('hiukkaset', Promise.resolve(Object.keys(data.hiukkaset).map(function (t) {
        return { otsikko: data.hiukkaset[t], kuvaus: '?hiukkaset=' + t, url: data.linkit.koti + (data.linkit.koti.indexOf('?') >= 0 ? '&' : '?') + 'hiukkaset=' + t, merkki: '✧' };
      }))); return;
      case 'auseklis': sivunToiminto = true; sulje(); auseklis(); return;
      case 'saa': alinakyma('saa', saaRivit()); return;
      case 'tila': alinakyma('tila', tilaRivit()); return;
      case 'uutiset': alinakyma('uutiset', api('news?lang=' + LANG + '&limit=6').then(function (d) {
        return d.items.map(function (u) {
          return { laji: 'uutinen', otsikko: u.title, kuvaus: new Date(u.published).toLocaleDateString(LANG === 'en' ? 'en-GB' : LANG), url: u.url };
        });
      })); return;
    }
  }
  /* Piilotettu yllätys: sivun Auseklis-tunnukset tekevät kolme kierrosta hehkuen, ja hetken näkyy tervehdys.
     Ei tallennu mihinkään; viesti on role="status", jotta ruudunlukija lukee sen. */
  function auseklis() {
    [].forEach.call(document.querySelectorAll('[data-tunnus]'), function (t) {
      t.classList.remove('tunnus--pyorii', 'tunnus--auseklis');
      void t.offsetWidth;
      t.classList.add('tunnus--auseklis');
    });
    clearTimeout(auseklis.ajastin);   /* piilossa oleva tunnus ei animoidu → poisto ajastimella, ei animationend */
    auseklis.ajastin = setTimeout(function () {
      [].forEach.call(document.querySelectorAll('.tunnus--auseklis'), function (t) { t.classList.remove('tunnus--auseklis'); });
    }, 2600);
    var v = document.querySelector('.kk-viesti') || document.body.appendChild(el('p', { 'class': 'kk-viesti', role: 'status' }));
    v.textContent = '✶ ' + data.ui.auseklis + ' ✶';
    v.classList.remove('kk-viesti--esilla'); void v.offsetWidth; v.classList.add('kk-viesti--esilla');
    clearTimeout(v._ajastin);
    v._ajastin = setTimeout(function () { v.classList.remove('kk-viesti--esilla'); }, 4200);
  }
  function vaihdaKieli(lg) {
    var alt = document.querySelector('link[rel="alternate"][hreflang="' + lg + '"]');
    if (alt) { mene(alt.href); return; }
    var u = new URL(location.href);
    if (lg === 'lv') u.searchParams.delete('lang'); else u.searchParams.set('lang', lg);
    location.href = u.toString();
  }
  function alinakyma(nimi, lupaus) {
    nakyma = nimi; kentta.value = '';
    rivit = []; lista.innerHTML = ''; tila.textContent = data.ui.lataa;
    lupaus.then(function (r) {
      if (nakyma !== nimi) return;
      rivit = [{ k: { otsikko: data.ui.takaisin, toiminto: 'takaisin', merkki: '←' } }].concat(r.map(function (k) { return { k: k }; }));
      piirra(data.ui.ohje);
      if (rivit.length > 1) valitse(1);
    }).catch(function () {
      rivit = [{ k: { otsikko: data.ui.takaisin, toiminto: 'takaisin', merkki: '←' } }];
      piirra(data.ui.virhe);
    });
  }

  function saaMerkki(c) {
    c = c | 0;
    if (c === 0) return ['clear', '☀️']; if (c <= 2) return ['partly', '⛅']; if (c === 3) return ['overcast', '☁️'];
    if (c <= 48) return ['fog', '🌫️']; if (c <= 57) return ['drizzle', '🌦️']; if (c <= 67 || (c >= 80 && c <= 82)) return ['rain', '🌧️'];
    if (c <= 77 || c === 85 || c === 86) return ['snow', '🌨️']; return ['thunder', '⛈️'];
  }
  function aste(t) { var r = Math.round(t); return (r < 0 ? '−' + Math.abs(r) : r) + ' °C'; }
  function suunta(d) { return d == null ? '' : data.suunnat[Math.round((((d % 360) + 360) % 360) / 45) % 8] + ' '; }
  function saaRivi(nimi, c, url) {
    var s = c && c.code != null ? saaMerkki(c.code) : null;
    return { otsikko: nimi + (c && c.temp != null ? '  ' + aste(c.temp) : ''), merkki: s ? s[1] : '·', url: url,
             kuvaus: (s ? data.saakoodit[s[0]] : '') + (c && c.wind != null ? ' · ' + data.ui.tuuli + ' ' + suunta(c.wind_dir) + Math.round(c.wind) + ' m/s' : '') };
  }
  function saaRivit() {
    return Promise.all([api('weather/vitrupe').catch(function () { return null; }), api('weather/vidzeme').catch(function () { return null; })]).then(function (v) {
      var r = [];
      if (v[0] && v[0].current) r.push(saaRivi('Vitrupe', v[0].current, data.linkit.vitrupe));
      if (v[1] && v[1].towns) v[1].towns.forEach(function (t) { r.push(saaRivi(t.name, t.current, data.linkit.vidzeme)); });
      if (!r.length) throw new Error('ei säätä');
      r.push({ otsikko: data.kohteet.filter(function (k) { return k.id === 'sivu-karte'; })[0].otsikko, kuvaus: '/karte', merkki: '◉', url: data.linkit.karte });
      return r;
    });
  }
  function tilaRivit() {
    return Promise.all([api('status').catch(function () { return null; }), api('quality').catch(function () { return null; })]).then(function (v) {
      var s = v[0], q = v[1], U = data.ui, r = [];
      if (!s && !q) throw new Error('ei tilaa');
      if (s) r.push({ otsikko: U['tila_' + (s.state || 'warn')] || s.state, merkki: s.state === 'ok' ? '●' : s.state === 'fail' ? '✕' : '◐',
                      kuvaus: s.response_ms != null ? U.vastaus + ' ' + s.response_ms + ' ms' : '', url: data.linkit.statuss });
      if (q && q.tests) r.push({ otsikko: U.testit + ': ' + q.tests.passing + ' / ' + q.tests.total, merkki: q.tests.conclusion === 'success' ? '✓' : '!',
                                 kuvaus: 'Playwright · PHPUnit · Python · ZAP ' + (q.tests.zap || '') + ' · CodeQL ' + (q.tests.codeql || ''), url: data.linkit.statuss });
      if (q && q.uptime_30d_pct != null) r.push({ otsikko: String(q.uptime_30d_pct).replace('.', LANG === 'en' ? '.' : ',') + ' %', merkki: '↑',
                                                  kuvaus: U.kaynnissa + ' · 30 d', url: data.linkit.statuss });
      r.push({ otsikko: 'API /api/v1', kuvaus: 'status · quality · vitals · weather · news', merkki: '{}', url: data.linkit.api });
      return r;
    });
  }

  /* ---- Avaaminen: Ctrl+K / Cmd+K, "/" (ei tekstikentässä), hakunappi ---- */
  document.addEventListener('keydown', function (e) {
    var kirjoittaa = /^(INPUT|TEXTAREA|SELECT)$/.test((e.target && e.target.tagName) || '') || (e.target && e.target.isContentEditable);
    if ((e.ctrlKey || e.metaKey) && !e.altKey && (e.key === 'k' || e.key === 'K')) {
      e.preventDefault();
      if (dlg && dlg.open) sulje(); else avaa();
    } else if (e.key === '/' && !kirjoittaa && !e.ctrlKey && !e.metaKey && !(dlg && dlg.open)) {
      e.preventDefault(); avaa();
    }
  });
  var nappi = el('button', { type: 'button', 'class': 'kk-nappi', 'aria-haspopup': 'dialog', 'aria-keyshortcuts': 'Control+K Meta+K' });
  nappi.innerHTML = '<svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="M20 20l-4-4"/></svg>'
    + '<kbd class="kk-nappi__kbd" aria-hidden="true">' + (MAC ? '⌘' : 'Ctrl') + ' K</kbd>';
  /* näkyvä pikanäppäin kuuluu myös saavutettavaan nimeen (WCAG 2.5.3 Label in Name) */
  nappi.setAttribute('aria-label', { lv: 'Atvērt komandu centru', en: 'Open the command center', fi: 'Avaa komentokeskus' }[LANG] + ', ' + (MAC ? '⌘' : 'Ctrl') + ' K');
  nappi.addEventListener('click', avaa);
  /* Kelluva nappi ei saa peittää sivun painikkeita: alas vieritettäessä se väistyy alareunan alle,
     ylös vieritettäessä (tai fokuksen saadessaan) se palaa. Sivun lopussa se pysyy piilossa,
     jotta viimeisetkin linkit jäävät vapaiksi. */
  var viimeY = window.scrollY, piilossa = false, odottaa = false;
  function piilota(p) { if (p !== piilossa) { piilossa = p; nappi.classList.toggle('kk-nappi--piilo', p); } }
  window.addEventListener('scroll', function () {
    if (odottaa) return;
    odottaa = true;
    requestAnimationFrame(function () {
      odottaa = false;
      var y = window.scrollY, d = y - viimeY;
      if (Math.abs(d) < 8) return;
      var lopussa = window.innerHeight + y >= document.documentElement.scrollHeight - 96;
      if (document.activeElement === nappi) piilota(false);
      else if (d > 0 && y > 60) piilota(true);
      else if (d < 0 && !lopussa) piilota(false);
      viimeY = y;
    });
  }, { passive: true });
  nappi.addEventListener('focus', function () { piilota(false); });
  /* Lepotilassa nappi ei saa jäädä linkin, painikkeen tai lomakekentän päälle (esim. API-sivun Kokeile,
     etusivun kortin alimmat linkit puhelimessa): sivun latauduttua, koon muuttuessa ja vierityksen
     pysähdyttyä katsotaan, mitä napin alla on, ja nappi väistyy alareunan alle. Fokus ja Ctrl+K tuovat sen. */
  var TOIMINTO = 'a[href], button, input, select, textarea, label, summary, [role="button"], [tabindex]:not([tabindex="-1"])';
  function allaToiminto() {
    if (piilossa || document.activeElement === nappi) return false;
    var r = nappi.getBoundingClientRect();
    var pisteet = [[r.left + 6, r.top + r.height / 2], [r.left + r.width / 2, r.top + 6], [r.right - 6, r.top + r.height / 2],
                   [r.left + r.width / 2, r.bottom - 6]];
    for (var i = 0; i < pisteet.length; i++) {
      var alla = document.elementsFromPoint(pisteet[i][0], pisteet[i][1]);
      for (var j = 0; j < alla.length; j++) {
        var el = alla[j];
        if (el === nappi || nappi.contains(el) || el === document.documentElement || el === document.body) continue;
        if (el.closest && el.closest(TOIMINTO) && !el.closest('.kk')) return true;
      }
    }
    return false;
  }
  var tarkistusAjastin = 0;
  function tarkistaAlla(viive) {
    clearTimeout(tarkistusAjastin);
    tarkistusAjastin = setTimeout(function () { if (allaToiminto()) piilota(true); }, viive);
  }
  window.addEventListener('load', function () { tarkistaAlla(400); });
  /* Tuloanimaatioiden jälkeen uudelleen: etusivun linkkiruudut nousevat paikoilleen vasta latauksen jälkeen */
  document.addEventListener('animationend', function () { tarkistaAlla(150); }, true);
  window.addEventListener('resize', function () { tarkistaAlla(900); });
  window.addEventListener('scroll', function () { tarkistaAlla(220); }, { passive: true });
  /* Lomakkeeseen kirjoitettaessa nappi väistyy myös (puhelimella se osuisi kentän tai Lähetä-painikkeen päälle) */
  document.addEventListener('focusin', function (e) {
    if (e.target !== nappi && e.target.matches && e.target.matches('input, textarea, select, [contenteditable]') && !e.target.closest('.kk')) piilota(true);
  });
  nappi.addEventListener('pointerenter', function () { hae().catch(function () {}); }, { once: true });   /* esilataus */
  document.body.appendChild(nappi);
  window.komentokeskus = { avaa: avaa, sulje: sulje };
})();
