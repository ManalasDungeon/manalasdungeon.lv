/* Sääkaaviot (includes/saakaavio.php): osoitin, napautus tai nuolinäppäimet näyttävät tunnin lukemat,
   kaavio vieritetään nykyhetkeen ja Vidzemen kaupungit vaihdetaan välilehdillä.
   Ilman tätä tiedostoa kaaviot näkyvät sellaisinaan (kaikki kaupungit allekkain). */
(function () {
  'use strict';
  var luku = function (v, d, erotin) {
    if (v === null || v === undefined) return '—';
    var s = Number(v).toFixed(d);
    if (/^-0(\.0+)?$/.test(s)) s = s.slice(1);
    return s.replace('-', '\u2212').replace('.', erotin);
  };
  var suunta = function (deg, dirs) { return dirs[Math.round((((deg % 360) + 360) % 360) / 45) % 8]; };

  function kaavio(fig) {
    var d;
    try { d = JSON.parse(fig.getAttribute('data-sk')); } catch (e) { return; }
    var svg = fig.querySelector('svg'), risti = svg.querySelector('.sk-cross'), piste = svg.querySelector('.sk-dot');
    var vihje = fig.querySelector('.sk-tip'), vieritys = fig.querySelector('.sk-scroll');
    var n = d.t.length, kohta = null;
    var xKohta = function (i) { return d.x0 + i * (d.x1 - d.x0) / Math.max(1, n - 1); };

    var nayta = function (i) {
      kohta = Math.max(0, Math.min(n - 1, i));
      var x = xKohta(kohta), s0 = d.s[0], y = s0.y ? s0.y[kohta] : null;
      risti.setAttribute('x1', x); risti.setAttribute('x2', x); risti.setAttribute('visibility', 'visible');
      if (y !== null && y !== undefined) {
        piste.setAttribute('cx', x); piste.setAttribute('cy', y); piste.setAttribute('visibility', 'visible');
        if (s0.c && s0.c[kohta]) piste.style.stroke = s0.c[kohta];
      } else {
        piste.setAttribute('visibility', 'hidden');
      }
      vihje.textContent = '';
      var aika = document.createElement('div');
      aika.className = 'sk-tip__time';
      aika.textContent = d.t[kohta];
      vihje.appendChild(aika);
      d.s.forEach(function (s) {
        var rivi = document.createElement('div'), k = document.createElement('span'), b = document.createElement('b');
        k.textContent = s.k + ' ';
        var arvo = luku(s.v[kohta], s.d, d.dec) + ' ' + s.u;
        if (s.dir && s.dir[kohta] !== null && s.dir[kohta] !== undefined && s.v[kohta] !== null) arvo += ' ' + suunta(s.dir[kohta], d.dirs);
        b.textContent = arvo;
        rivi.appendChild(k); rivi.appendChild(b);
        vihje.appendChild(rivi);
      });
      vihje.hidden = false;
      var m = svg.getScreenCTM();
      if (!m) return;
      var p = svg.createSVGPoint(); p.x = x; p.y = 0;
      var ruutu = p.matrixTransform(m), f = fig.getBoundingClientRect();
      var vasen = ruutu.x - f.left + 14;
      if (vasen + vihje.offsetWidth > fig.clientWidth - 4) vasen = ruutu.x - f.left - vihje.offsetWidth - 14;
      vihje.style.left = Math.max(4, vasen) + 'px';
    };
    var piilota = function () {
      kohta = null;
      vihje.hidden = true;
      risti.setAttribute('visibility', 'hidden');
      piste.setAttribute('visibility', 'hidden');
    };
    var osoitin = function (e) {
      var m = svg.getScreenCTM();
      if (!m) return;
      var p = svg.createSVGPoint(); p.x = e.clientX; p.y = e.clientY;
      var q = p.matrixTransform(m.inverse());
      if (q.x < d.x0 - 12 || q.x > d.x1 + 12) { piilota(); return; }
      nayta(Math.round((q.x - d.x0) / (d.x1 - d.x0) * (n - 1)));
    };
    svg.addEventListener('pointermove', function (e) { if (e.pointerType === 'mouse') osoitin(e); });
    svg.addEventListener('pointerdown', osoitin);                  /* kosketus: napautus näyttää tunnin, veto vierittää */
    svg.addEventListener('pointerleave', function (e) { if (e.pointerType === 'mouse') piilota(); });
    fig.addEventListener('keydown', function (e) {
      var k = e.key, alku = kohta === null ? d.now : kohta;
      if (k === 'ArrowRight' || k === 'ArrowLeft') { e.preventDefault(); nayta(kohta === null ? d.now : alku + (k === 'ArrowRight' ? 1 : -1)); }
      else if (k === 'Home') { e.preventDefault(); nayta(0); }
      else if (k === 'End') { e.preventDefault(); nayta(n - 1); }
      else if (k === 'Escape') { piilota(); }
    });
    fig.addEventListener('focusout', piilota);           /* fokus on sisäosalla (.sk-scroll); focusout kuplii */
    /* Kapealla näytöllä kaavio vierii: nykyhetki näkyviin */
    var keskita = function () {
      if (!vieritys || vieritys.scrollWidth <= vieritys.clientWidth) return;
      var osuus = (xKohta(d.now) - 0) / 640;
      vieritys.scrollLeft = Math.max(0, osuus * vieritys.scrollWidth - vieritys.clientWidth / 2);
    };
    keskita();
    fig._keskita = keskita;
  }
  document.querySelectorAll('.sk[data-sk]').forEach(kaavio);

  /* Välilehdet: yksi kaupunki kerrallaan */
  document.querySelectorAll('[data-sk-tabs]').forEach(function (kok) {
    var lista = kok.querySelector('.sk-tabs__list');
    var napit = [].slice.call(kok.querySelectorAll('.sk-tabs__tab'));
    var paneelit = [].slice.call(kok.querySelectorAll('.sk-tabs__panel'));
    if (!lista || napit.length !== paneelit.length || !napit.length) return;
    var valitse = function (i, fokus) {
      napit.forEach(function (b, j) {
        b.setAttribute('aria-selected', j === i ? 'true' : 'false');
        b.tabIndex = j === i ? 0 : -1;
        paneelit[j].hidden = j !== i;
      });
      var f = paneelit[i].querySelector('.sk');
      if (f && f._keskita) f._keskita();
      if (fokus) napit[i].focus();
    };
    napit.forEach(function (b, i) {
      b.addEventListener('click', function () { valitse(i, false); });
      b.addEventListener('keydown', function (e) {
        if (e.key === 'ArrowRight' || e.key === 'ArrowLeft') {
          e.preventDefault();
          valitse((i + (e.key === 'ArrowRight' ? 1 : napit.length - 1)) % napit.length, true);
        }
      });
    });
    lista.hidden = false;
    kok.classList.add('is-ready');
    valitse(0, false);
  });
})();
