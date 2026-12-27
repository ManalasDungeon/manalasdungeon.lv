/* Vidzeme dzīvajā kartē (karte.php): aikaliukuri, tasot ja pisteiden kortit.
 *
 * Palvelin piirtää kartan nykyhetken arvoilla ja antaa koko 49 tunnin datan data-kt-attribuutissa
 * (includes/karte.php, karte_data). Liukuri valitsee tunnin −24…+24: lämpötilat ja niiden värit,
 * tuulinuolet, säätyypit, aallot ja jokien korkeudet päivittyvät, ja kartan sävy seuraa
 * vuorokaudenaikaa Vitrupessa. Pisteen napautus (tai Enter) avaa kortin: arvot valitulla
 * tunnilla, 48 tunnin käyrä ja linkki sivulle, jolla on lisää. Ilman JavaScriptiä kartta näyttää
 * nykyhetken ja sama tieto on taulukkona kartan alla. */
(function () {
  'use strict';
  var juuri = document.querySelector('.kt[data-kt]');
  if (!juuri) return;
  var cfg;
  try { cfg = JSON.parse(juuri.getAttribute('data-kt')); } catch (e) { return; }
  var D = cfg.d, T = cfg.T, NYT = D.nyt;
  var svg = juuri.querySelector('.kt-svg');
  var lava = juuri.querySelector('.kt-lava');
  var kortti = document.getElementById('kt-kortti');
  var liukuri = juuri.querySelector('.kt-aika__liukuri');
  var tuloste = juuri.querySelector('.kt-aika__arvo');
  var toista = juuri.querySelector('.kt-aika__toista');
  var kapea = window.matchMedia('(max-width: 640px)');
  var valittu = NYT, avoin = null, ajastin = null;

  /* Puhelimella kartta rajataan alueelle, jolla pisteet ovat (itäosa jää pois): merkit ja nimet suurempina */
  var KOKO = svg.getAttribute('viewBox'), RAJATTU = '20 110 700 670';
  function rajaa() {
    var r = kapea.matches;
    svg.setAttribute('viewBox', r ? RAJATTU : KOKO);
    svg.style.aspectRatio = r ? '700 / 670' : '';
    juuri.classList.toggle('kt--rajattu', r);
  }
  rajaa();
  if (kapea.addEventListener) kapea.addEventListener('change', function () { rajaa(); asemoi(); });

  /* ---- Apufunktiot (samat kuin PHP:ssä: sk_vari, wx_code, wx_dir) ---- */
  var VARIT = [[-20, [75, 63, 168]], [-10, [58, 123, 213]], [0, [70, 175, 210]], [8, [76, 175, 122]],
               [16, [224, 184, 58]], [24, [238, 138, 58]], [32, [214, 69, 61]]];
  function vari(t) {
    if (t <= VARIT[0][0]) return rgb(VARIT[0][1]);
    for (var i = 1; i < VARIT.length; i++) {
      if (t <= VARIT[i][0]) {
        var k = (t - VARIT[i - 1][0]) / (VARIT[i][0] - VARIT[i - 1][0]), a = VARIT[i - 1][1], b = VARIT[i][1];
        return rgb([0, 1, 2].map(function (j) { return Math.round(a[j] + k * (b[j] - a[j])); }));
      }
    }
    return rgb(VARIT[VARIT.length - 1][1]);
  }
  function rgb(c) { return '#' + c.map(function (x) { return ('0' + x.toString(16)).slice(-2); }).join(''); }
  function saa(c) {
    c = c | 0;
    if (c === 0) return ['clear', '☀️'];
    if (c <= 2) return ['partly', '⛅'];
    if (c === 3) return ['overcast', '☁️'];
    if (c <= 48) return ['fog', '🌫️'];
    if (c <= 57) return ['drizzle', '🌦️'];
    if (c <= 67 || (c >= 80 && c <= 82)) return ['rain', '🌧️'];
    if (c <= 77 || c === 85 || c === 86) return ['snow', '🌨️'];
    return ['thunder', '⛈️'];
  }
  function suunta(deg) { return deg == null ? '' : T.dirs[Math.round((((deg % 360) + 360) % 360) / 45) % 8]; }
  function aste(t) { if (t == null) return '–'; var r = Math.round(t); return (r < 0 ? '−' + Math.abs(r) : String(r)) + '°'; }
  function luku(x, des) { return String(des ? x.toFixed(des) : Math.round(x)).replace('.', cfg.lang === 'en' ? '.' : ',').replace('-', '−'); }
  function etumerkki(x) { return (x > 0 ? '+' : x < 0 ? '−' : '') + Math.abs(Math.round(x)); }
  function ajanTeksti(i) {
    var aika = D.akseli[i], pv = new Date(aika.slice(0, 10) + 'T12:00:00Z').getUTCDay();
    var ero = i - NYT, vaihe = T.vaiheet[D.vaiheet[i]] || '';
    if (ero === 0) return T.nyt + ' · ' + vaihe;
    return (ero > 0 ? '+' : '−') + Math.abs(ero) + ' h · ' + T.days[pv] + ' ' + aika.slice(11, 16) + ' · ' + vaihe;
  }
  function etsi(lista, id) { for (var i = 0; i < lista.length; i++) if (lista[i].id === id) return lista[i]; return null; }
  /* Pisteen näkyvä teksti on napin vieressä omassa ryhmässään (data-pt) */
  function osa(id, arvo) { return svg.querySelector('[data-pt="' + id + '"] [data-arvo="' + arvo + '"]') || svg.querySelector('[data-p="' + id + '"] [data-arvo="' + arvo + '"]'); }
  function el(nimi, attr, teksti) {
    var e = document.createElement(nimi);
    for (var k in attr) if (Object.prototype.hasOwnProperty.call(attr, k)) e.setAttribute(k, attr[k]);
    if (teksti != null) e.textContent = teksti;
    return e;
  }

  /* ---- Kartan päivitys valitulle tunnille ---- */
  function paivita(i) {
    valittu = i;
    juuri.classList.remove('kt--yo', 'kt--aamu', 'kt--paiva', 'kt--ilta');
    juuri.classList.add('kt--' + (D.vaiheet[i] || 'paiva'));
    juuri.classList.toggle('kt--rv-piilo', i !== NYT);                 /* revontulet vain nykyhetkellä */
    var teksti = ajanTeksti(i);
    tuloste.textContent = teksti;
    liukuri.setAttribute('aria-valuetext', teksti);

    D.pisteet.forEach(function (p) {
      var g = svg.querySelector('[data-p="' + p.id + '"]');
      if (!g) return;
      var t = p.temp[i], dir = p.dir[i], koodi = p.code[i], tuuli = p.wind[i];
      osa(p.id, 'temp').textContent = aste(t);
      g.querySelector('[data-arvo="vari"]').style.fill = t == null ? '#9b9b94' : vari(t);
      var nuoli = g.querySelector('[data-arvo="tuuli"]');
      if (dir == null) nuoli.setAttribute('hidden', ''); else { nuoli.removeAttribute('hidden'); nuoli.style.transform = 'rotate(' + dir + 'deg)'; }
      osa(p.id, 'ikoni').textContent = koodi == null ? '' : saa(koodi)[1];
      g.setAttribute('aria-label', p.nimi + ': ' + (t == null ? T.ei_dataa : aste(t) + 'C')
        + (koodi != null ? ', ' + T.codes[saa(koodi)[0]] : '')
        + (tuuli != null ? ', ' + T.tuuli + ' ' + suunta(dir) + ' ' + Math.round(tuuli) + ' m/s' : ''));
    });
    if (D.meri) {
      var m = svg.querySelector('[data-p="meri"]');
      if (m) {
        var a = D.meri.aallot[i];
        osa('meri', 'aallot').textContent = a == null ? '–' : luku(a, 1) + ' m';
        m.setAttribute('aria-label', T.meri + (a != null ? ': ' + T.aallot + ' ' + luku(a, 1) + ' m' : ''));
      }
    }
    D.joet.forEach(function (j) {
      var g = svg.querySelector('[data-p="' + j.id + '"]');
      if (!g) return;
      var taso = j.sarja[i] != null ? j.sarja[i] : (i === NYT ? j.taso : null);
      g.classList.toggle('kt-p--ei-dataa', taso == null);
      osa(j.id, 'taso').parentNode.parentNode.classList.toggle('kt-p--ei-dataa', taso == null);
      var nuoli = { up: '↑', down: '↓', steady: '→' }[j.suunta] || '→';
      osa(j.id, 'taso').textContent = taso == null ? '–' : (i === NYT ? nuoli + ' ' : '') + Math.round(taso);
      g.setAttribute('aria-label', j.joki + ', ' + j.asema + ': ' + (taso == null ? T.ei_dataa : T.taso + ' ' + Math.round(taso) + ' cm'));
    });
    if (avoin) tayta(avoin);
  }

  /* ---- Kortti ---- */
  function kayra(arvot, vari_) {
    var w = 280, h = 56, pad = 5, luvut = arvot.filter(function (v) { return v != null; });
    var s = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
    s.setAttribute('class', 'kt-kortti__kayra'); s.setAttribute('viewBox', '0 0 ' + w + ' ' + h); s.setAttribute('aria-hidden', 'true');
    s.setAttribute('preserveAspectRatio', 'none');
    if (luvut.length < 2) return null;
    var min = Math.min.apply(null, luvut), max = Math.max.apply(null, luvut);
    if (max - min < 1) { max += 0.5; min -= 0.5; }
    var x = function (i) { return pad + i * (w - 2 * pad) / (arvot.length - 1); };
    var y = function (v) { return h - pad - (v - min) / (max - min) * (h - 2 * pad); };
    var d = '', alue = '', alku = null, edel = null;
    arvot.forEach(function (v, i) {
      if (v == null) { if (alku !== null) { alue += 'L' + x(edel) + ' ' + h + 'L' + x(alku) + ' ' + h + 'Z'; alku = null; } return; }
      var p = x(i).toFixed(1) + ' ' + y(v).toFixed(1);
      if (alku === null) { d += 'M' + p; alue += 'M' + p; alku = i; } else { d += 'L' + p; alue += 'L' + p; }
      edel = i;
    });
    if (alku !== null) alue += 'L' + x(edel) + ' ' + h + 'L' + x(alku) + ' ' + h + 'Z';
    function lisaa(nimi, a) { var e = document.createElementNS('http://www.w3.org/2000/svg', nimi); for (var k in a) e.setAttribute(k, a[k]); s.appendChild(e); return e; }
    lisaa('path', { d: alue, 'class': 'alue', fill: vari_ });
    lisaa('path', { d: d, 'class': 'viiva', stroke: vari_ });
    lisaa('line', { x1: x(NYT), x2: x(NYT), y1: 0, y2: h, 'class': 'nyt' });
    if (valittu !== NYT) lisaa('line', { x1: x(valittu), x2: x(valittu), y1: 0, y2: h, 'class': 'valittu' });
    if (arvot[valittu] != null) lisaa('circle', { cx: x(valittu), cy: y(arvot[valittu]), r: 4.5, 'class': 'piste' });
    return s;
  }

  function tayta(id) {
    var i = valittu, sis = [], linkki = cfg.linkit.muut;
    kortti.textContent = '';
    var kiinni = el('button', { type: 'button', 'class': 'kt-kortti__kiinni', 'aria-label': T.kiinni }, '×');
    kiinni.addEventListener('click', function () { sulje(true); });
    kortti.appendChild(kiinni);
    var p = etsi(D.pisteet, id), j = etsi(D.joet, id), v = etsi(D.vietat || [], id);
    if (p) {
      sis.push(el('h3', { 'class': 'kt-kortti__otsikko', id: 'kt-kortti-otsikko' }, p.nimi));
      sis.push(el('p', { 'class': 'kt-kortti__aika' }, ajanTeksti(i)));
      var t = p.temp[i], koodi = p.code[i];
      if (t == null) sis.push(el('p', { 'class': 'kt-kortti__rivi' }, T.ei_dataa));
      else {
        var iso = el('p', { 'class': 'kt-kortti__iso' });
        if (koodi != null) iso.appendChild(el('span', { 'class': 'kt-kortti__ikoni', 'aria-hidden': 'true' }, saa(koodi)[1]));
        iso.appendChild(el('span', { 'class': 'kt-kortti__lampo' }, aste(t) + 'C'));
        sis.push(iso);
        if (koodi != null) sis.push(el('p', { 'class': 'kt-kortti__rivi' }, T.codes[saa(koodi)[0]]));
        if (p.wind[i] != null) sis.push(el('p', { 'class': 'kt-kortti__rivi' }, T.tuuli + ' ' + suunta(p.dir[i]) + ' ' + Math.round(p.wind[i]) + ' m/s'));
      }
      var k1 = kayra(p.temp, t != null ? vari(t) : '#9b9b94');
      if (k1) sis.push(k1);
      if (p.id === 'vitrupe') linkki = cfg.linkit.vitrupe;
    } else if (id === 'meri' && D.meri) {
      var m = D.meri;
      sis.push(el('h3', { 'class': 'kt-kortti__otsikko', id: 'kt-kortti-otsikko' }, T.meri + ' · Vitrupe'));
      sis.push(el('p', { 'class': 'kt-kortti__aika' }, ajanTeksti(i)));
      sis.push(el('p', { 'class': 'kt-kortti__rivi' }, T.aallot + ': ' + (m.aallot[i] == null ? '–' : luku(m.aallot[i], 1) + ' m')));
      sis.push(el('p', { 'class': 'kt-kortti__rivi' }, T.meri + ': ' + (m.taso[i] == null ? '–' : etumerkki(m.taso[i]) + ' cm')));
      if (m.vesi != null && i === NYT) sis.push(el('p', { 'class': 'kt-kortti__rivi' }, T.vesi + ': ' + luku(m.vesi, 1) + ' °C' + (m.vesiAsema ? ' (' + T.mitattu + ', ' + m.vesiAsema + ')' : '')));
      var k2 = kayra(m.taso, '#2f6d97');
      if (k2) sis.push(k2);
      sis.push(el('p', { 'class': 'kt-kortti__huom' }, T.meri_huom));
      linkki = cfg.linkit.meri;
    } else if (id === 'kuvat') {
      sis.push(el('h3', { 'class': 'kt-kortti__otsikko', id: 'kt-kortti-otsikko' }, T.kuvat_otsikko));
      var ruudukko = el('div', { 'class': 'kt-kortti__kuvat' });
      (cfg.kuvat || []).forEach(function (k) {             /* kuvat ladataan vasta, kun kortti avataan */
        ruudukko.appendChild(el('img', { src: k.src, alt: k.alt, title: k.alt, width: '240', height: '160', loading: 'lazy', decoding: 'async' }));
      });
      sis.push(ruudukko);
      linkki = cfg.linkit.galleria;
      sis.push(el('a', { 'class': 'kt-kortti__linkki', href: linkki }, T.galleria + ' →'));
      sis.forEach(function (e) { kortti.appendChild(e); });
      return;
    } else if (v) {
      sis.push(el('h3', { 'class': 'kt-kortti__otsikko', id: 'kt-kortti-otsikko' }, v.nimi));
      sis.push(el('p', { 'class': 'kt-kortti__meta' }, v.kaupunki + ' · ' + T['cat_' + v.tyyppi]));
      var lahin = null, ld = Infinity;                      /* sää lähimmästä sääpisteestä valitulla tunnilla */
      D.pisteet.forEach(function (p2) { var dd = Math.pow(p2.x - v.x0, 2) + Math.pow(p2.y - v.y0, 2); if (dd < ld) { ld = dd; lahin = p2; } });
      if (lahin && lahin.temp[i] != null) {
        var c2 = lahin.code[i];
        sis.push(el('p', { 'class': 'kt-kortti__aika' }, T.lahella + ' · ' + ajanTeksti(i)));
        sis.push(el('p', { 'class': 'kt-kortti__rivi' }, lahin.nimi + ': ' + (c2 != null ? saa(c2)[1] + ' ' : '') + aste(lahin.temp[i]) + 'C'
          + (c2 != null ? ', ' + T.codes[saa(c2)[0]].toLowerCase() : '') + (lahin.wind[i] != null ? ' · ' + T.tuuli.toLowerCase() + ' ' + Math.round(lahin.wind[i]) + ' m/s' : '')));
      }
      var lk = el('p', { 'class': 'kt-kortti__linkit' });
      lk.appendChild(el('a', { 'class': 'kt-kortti__linkki', href: v.url, target: '_blank', rel: 'noopener' }, T.virallinen + ' \u2197\uFE0E'));
      lk.appendChild(el('a', { 'class': 'kt-kortti__linkki', href: cfg.linkit.muut.replace(/#.*$/, '') }, 'Vidzeme →'));
      sis.push(lk);
      sis.forEach(function (e) { kortti.appendChild(e); });
      return;
    } else if (j) {
      sis.push(el('h3', { 'class': 'kt-kortti__otsikko', id: 'kt-kortti-otsikko' }, j.joki + ' · ' + j.asema));
      sis.push(el('p', { 'class': 'kt-kortti__aika' }, ajanTeksti(i)));
      var taso = j.sarja[i] != null ? j.sarja[i] : (i === NYT ? j.taso : null);
      sis.push(el('p', { 'class': 'kt-kortti__rivi' }, taso == null ? T.ei_dataa : T.taso + ': ' + Math.round(taso) + ' cm'));
      if (j.muutos != null && i === NYT) sis.push(el('p', { 'class': 'kt-kortti__rivi' }, etumerkki(j.muutos) + ' cm ' + T.muutos));
      if (j.vesi != null && i === NYT) sis.push(el('p', { 'class': 'kt-kortti__rivi' }, T.vesi + ': ' + luku(j.vesi, 1) + ' °C'));
      var k3 = kayra(j.sarja, '#2f6d97');
      if (k3) sis.push(k3);
    }
    sis.push(el('a', { 'class': 'kt-kortti__linkki', href: linkki }, T.lisaa + ' →'));
    sis.forEach(function (e) { kortti.appendChild(e); });
  }

  function asemoi() {
    if (!avoin || kapea.matches) { kortti.style.left = kortti.style.top = ''; return; }
    var g = svg.querySelector('[data-p="' + avoin + '"]');
    if (!g) return;
    var r = g.getBoundingClientRect(), l = lava.getBoundingClientRect();
    var kw = kortti.offsetWidth, kh = kortti.offsetHeight, vali = 16;
    var cx = r.left + r.width / 2 - l.left, cy = r.top + r.height / 2 - l.top;
    /* Muiden näkyvien merkkien keskipisteet: kortti sijoitetaan sille puolelle, jossa se peittää niitä vähiten */
    var muut = [];
    svg.querySelectorAll('.kt-p').forEach(function (m) {
      if (m === g) return;
      var b = m.getBoundingClientRect();
      if (b.width) muut.push([b.left + b.width / 2 - l.left, b.top + b.height / 2 - l.top, m.classList.contains('kt-p--saa') ? 3 : 1]);
    });
    var rajaa = function (x, y) { return [Math.max(8, Math.min(x, l.width - kw - 8)), Math.max(8, Math.min(y, l.height - kh - 8))]; };
    var ehdokkaat = [];
    [vali, vali + 70, vali + 150].forEach(function (v) {             /* lähelle ensin, kauemmas, jos lähellä on muita merkkejä */
      ehdokkaat.push(rajaa(cx + r.width / 2 + v, cy - kh / 2), rajaa(cx - r.width / 2 - v - kw, cy - kh / 2),
                     rajaa(cx - kw / 2, cy + r.height / 2 + v), rajaa(cx - kw / 2, cy - r.height / 2 - v - kh));
    });
    var paras = null, parasPisteet = Infinity;
    ehdokkaat.forEach(function (e, n) {
      var x = e[0], y = e[1], pisteet = n * 0.05;                     /* tasatilanteessa lähin: oikea, vasen, alle, yläpuolelle */
      if (cx > x - 6 && cx < x + kw + 6 && cy > y - 6 && cy < y + kh + 6) pisteet += 100;   /* ei oman merkin päälle */
      muut.forEach(function (m) { if (m[0] > x - 14 && m[0] < x + kw + 14 && m[1] > y - 14 && m[1] < y + kh + 14) pisteet += m[2]; });
      if (pisteet < parasPisteet) { parasPisteet = pisteet; paras = e; }
    });
    kortti.style.left = paras[0] + 'px'; kortti.style.top = paras[1] + 'px';
  }

  function avaa(id) {
    if (avoin) { var vanha = svg.querySelector('[data-p="' + avoin + '"]'); if (vanha) vanha.setAttribute('aria-expanded', 'false'); }
    avoin = id;
    var g = svg.querySelector('[data-p="' + id + '"]');
    if (g) g.setAttribute('aria-expanded', 'true');
    tayta(id);
    kortti.hidden = false;
    asemoi();
    if (kapea.matches) {                                /* puhelimella kortti kartan alla: vieritä näkyviin */
      var r = kortti.getBoundingClientRect();
      if (r.bottom > window.innerHeight) kortti.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
    }
  }
  function sulje(palautaFokus) {
    if (!avoin) return;
    var g = svg.querySelector('[data-p="' + avoin + '"]');
    if (g) { g.setAttribute('aria-expanded', 'false'); if (palautaFokus) g.focus(); }
    avoin = null;
    kortti.hidden = true;
  }

  svg.querySelectorAll('.kt-p').forEach(function (g) {
    g.setAttribute('aria-expanded', 'false');
    g.setAttribute('aria-controls', 'kt-kortti');
    g.addEventListener('click', function (e) { e.stopPropagation(); var id = g.getAttribute('data-p'); if (avoin === id) sulje(false); else avaa(id); });
    g.addEventListener('keydown', function (e) {
      if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); g.dispatchEvent(new MouseEvent('click', { bubbles: true })); }
    });
  });
  svg.addEventListener('click', function () { sulje(false); });
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && avoin) sulje(true); });
  window.addEventListener('resize', asemoi);

  /* ---- Tasot ---- */
  juuri.querySelectorAll('.kt-taso').forEach(function (b) {
    b.addEventListener('click', function () {
      var paalla = b.getAttribute('aria-pressed') !== 'true', taso = b.getAttribute('data-taso');
      b.setAttribute('aria-pressed', paalla ? 'true' : 'false');
      juuri.classList.toggle('kt--ei-' + taso, !paalla);
      if (!paalla && avoin) {
        var g = svg.querySelector('[data-p="' + avoin + '"]');
        if (g && g.closest('[data-kerros="' + taso + '"]')) sulje(false);
      }
    });
  });

  /* ---- Aikaliukuri ja toisto ---- */
  liukuri.disabled = false;
  liukuri.min = String(-NYT); liukuri.max = String(D.akseli.length - 1 - NYT);
  liukuri.addEventListener('input', function () { seis(); paivita(NYT + parseInt(liukuri.value, 10)); });
  function seis() {
    if (ajastin) { clearInterval(ajastin); ajastin = null; }
    toista.setAttribute('aria-pressed', 'false'); toista.setAttribute('aria-label', T.play); toista.title = T.play;
  }
  toista.addEventListener('click', function () {
    if (ajastin) { seis(); return; }
    var v = parseInt(liukuri.value, 10);
    if (v >= parseInt(liukuri.max, 10)) v = 0;          /* lopussa: aloita nykyhetkestä */
    liukuri.value = String(v); paivita(NYT + v);
    toista.setAttribute('aria-pressed', 'true'); toista.setAttribute('aria-label', T.pause); toista.title = T.pause;
    ajastin = setInterval(function () {
      var seuraava = parseInt(liukuri.value, 10) + 1;
      if (seuraava > parseInt(liukuri.max, 10)) { seis(); return; }
      liukuri.value = String(seuraava); paivita(NYT + seuraava);
    }, 650);
  });

  /* ---- Komentokeskus: kartan omat toiminnot ("Tällä sivulla", komento.js) ---- */
  var K = T.kk;
  if (K) (window.komentokeskusSivu = window.komentokeskusSivu || []).push(function () {
    var r = [], min = parseInt(liukuri.min, 10), max = parseInt(liukuri.max, 10), v = parseInt(liukuri.value, 10);
    function aikaan(x) { return function () { seis(); liukuri.value = String(x); paivita(NYT + x); juuri.scrollIntoView({ block: 'nearest' }); liukuri.focus(); }; }
    function aika(otsikko, x, sanat) {
      if (x == null || x < min || x > max || x === v) return;
      r.push({ otsikko: otsikko, kuvaus: ajanTeksti(NYT + x), merkki: '◷', sanat: sanat, suorita: aikaan(x) });
    }
    var huomenna = new Date(D.akseli[NYT].slice(0, 10) + 'T12:00:00Z');
    huomenna.setUTCDate(huomenna.getUTCDate() + 1);
    var keskipaiva = null, tavoite = huomenna.toISOString().slice(0, 10) + ' 12';
    for (var i = NYT; i < D.akseli.length; i++) if (D.akseli[i].slice(0, 13) === tavoite) { keskipaiva = i - NYT; break; }
    aika(K.rit12, keskipaiva, 'tomorrow noon huomenna rit pusdiena keskipaiva 12');
    aika(K.rit, 24, 'tomorrow huomenna rit +24');
    aika(K.nyt, 0, 'now nyt tagad');
    aika(K.plus6, 6, 'later myohemmin velak +6');
    aika(K.vakar, -24, 'yesterday eilen vakar -24');
    r.push({ otsikko: ajastin ? K.seis : K.toista, kuvaus: T.aika, merkki: ajastin ? '❚❚' : '▶', sanat: 'play toista atskanot animation animaatio',
             suorita: function () { toista.click(); toista.focus(); } });
    juuri.querySelectorAll('.kt-taso').forEach(function (b) {
      var paalla = b.getAttribute('aria-pressed') === 'true';
      r.push({ otsikko: (paalla ? K.piilota : K.nayta).replace('%s', b.textContent.trim()), kuvaus: K.kartalla, merkki: paalla ? '◐' : '○',
               sanat: 'layer taso slanis ' + (paalla ? 'hide piilota paslept' : 'show nayta radit') + ' ' + b.getAttribute('data-taso'),
               suorita: function () { b.click(); b.focus(); } });
    });
    svg.querySelectorAll('.kt-p').forEach(function (g) {
      var kerros = g.closest('[data-kerros]');
      if (kerros && juuri.classList.contains('kt--ei-' + kerros.getAttribute('data-kerros'))) return;   /* piilotettu taso */
      var nimi = (g.getAttribute('aria-label') || '').split(/: | — /)[0];
      if (!nimi) return;
      r.push({ otsikko: K.avaa.replace('%s', nimi), kuvaus: K.kartalla, merkki: '◉', sanat: 'open avaa atvert card kortti',
               suorita: function () { var id = g.getAttribute('data-p'); if (avoin !== id) avaa(id); g.focus({ preventScroll: true }); } });
    });
    return r;
  });

  paivita(NYT);
})();
