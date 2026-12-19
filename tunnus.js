/* Manalas Dungeon -tunnus (includes/tunnus.php): reagoi hienovaraisesti osoittimeen.
 * Jokainen tunnus kallistuu kohti hiirtä ja sen valo kulkee samalle puolelle (CSS-muuttujat --tx, --ty).
 * 404-sivun leikkisä tunnus kääntää tähteä osoittimen suuntaan (--kulma) ja etsii hitaasti, kun hiiri lepää.
 * Napautus tai klikkaus pyöräyttää tähden kerran. Hengitys on pelkkää CSS:ää (tunnus.css). */
(function () {
  'use strict';
  var tunnukset = [].slice.call(document.querySelectorAll('[data-tunnus]'));
  if (!tunnukset.length) return;
  var px = 0, py = 0, odottaa = false, lepo = null;

  function paivita() {
    odottaa = false;
    tunnukset.forEach(function (t) {
      var r = t.getBoundingClientRect();
      if (!r.width || r.bottom < 0 || r.top > window.innerHeight) return;      /* vain näkyvät */
      var dx = px - (r.left + r.width / 2), dy = py - (r.top + r.height / 2);
      var d = Math.sqrt(dx * dx + dy * dy) || 1;
      var voima = Math.min(1, d / 420);                                          /* kauempana: täysi kallistus, lähellä pehmeämpi */
      t.style.setProperty('--tx', (dx / d * voima).toFixed(3));
      t.style.setProperty('--ty', (dy / d * voima).toFixed(3));
      if (t.getAttribute('data-tunnus') === 'leikki') {
        t.classList.remove('tunnus--etsii');
        /* Lyhin kääntö: kulma jatkuu edellisestä, ettei tähti pyörähdä ympäri rajalla ±180° */
        var uusi = Math.atan2(dy, dx) * 180 / Math.PI + 90, vanha = parseFloat(t.dataset.kulma || '0');
        uusi = vanha + ((((uusi - vanha) % 360) + 540) % 360 - 180);
        t.dataset.kulma = String(uusi);
        t.style.setProperty('--kulma', uusi.toFixed(1) + 'deg');
      }
    });
  }

  window.addEventListener('pointermove', function (e) {
    if (e.pointerType === 'touch') return;
    px = e.clientX; py = e.clientY;
    if (!odottaa) { odottaa = true; requestAnimationFrame(paivita); }
    clearTimeout(lepo);
    lepo = setTimeout(function () {                                              /* hiiri lepää: 404-tunnus alkaa etsiä */
      tunnukset.forEach(function (t) {
        if (t.getAttribute('data-tunnus') === 'leikki') { t.style.setProperty('--kulma', '0deg'); t.dataset.kulma = '0'; t.classList.add('tunnus--etsii'); }
      });
    }, 4000);
  }, { passive: true });

  document.documentElement.addEventListener('mouseleave', function () {
    tunnukset.forEach(function (t) { t.style.setProperty('--tx', '0'); t.style.setProperty('--ty', '0'); });
  });

  tunnukset.forEach(function (t) {
    if (t.getAttribute('data-tunnus') === 'leikki') t.classList.add('tunnus--etsii');
    t.addEventListener('click', function () {
      t.classList.remove('tunnus--pyorii');
      void t.offsetWidth;                                                         /* animaatio uudelleen */
      t.classList.add('tunnus--pyorii');
    });
    t.addEventListener('animationend', function (e) { if (e.animationName === 'tunnus-kierros') t.classList.remove('tunnus--pyorii'); });
  });
})();
