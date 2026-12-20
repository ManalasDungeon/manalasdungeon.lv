/* Hronika (hronika.php): luokkasuodatin, merkinnät piirtyvät esiin vierittäessä, mustelinja täyttyy
 * vierityksen mukana ja "Tänään"-luvut laskevat itsensä esiin. Ilman JavaScriptiä kaikki näkyy. */
(function () {
  'use strict';
  var jana = document.querySelector('.hr-aikajana');
  if (!jana) return;
  document.documentElement.classList.add('hr-js');
  var merkinnat = [].slice.call(document.querySelectorAll('.hr-merkinta'));

  /* Esiin piirtyminen */
  if ('IntersectionObserver' in window) {
    var io = new IntersectionObserver(function (es) {
      es.forEach(function (e) { if (e.isIntersecting) { e.target.classList.add('hr-nakyy'); io.unobserve(e.target); } });
    }, { rootMargin: '0px 0px -8% 0px' });
    merkinnat.forEach(function (m) { io.observe(m); });
  } else {
    merkinnat.forEach(function (m) { m.classList.add('hr-nakyy'); });
  }

  /* Mustelinja: täyttyy sitä mukaa kuin aikajanaa luetaan */
  var odottaa = false;
  function viiva() {
    odottaa = false;
    var r = jana.getBoundingClientRect(), keski = window.innerHeight * 0.6;
    var e = Math.max(0, Math.min(1, (keski - r.top) / Math.max(1, r.height)));
    jana.style.setProperty('--edistys', e.toFixed(3));
  }
  window.addEventListener('scroll', function () { if (!odottaa) { odottaa = true; requestAnimationFrame(viiva); } }, { passive: true });
  viiva();

  /* Suodatin */
  var napit = [].slice.call(document.querySelectorAll('.hr-suodatin__nappi'));
  napit.forEach(function (b) {
    b.addEventListener('click', function () {
      var luokka = b.getAttribute('data-luokka');
      napit.forEach(function (n) { n.setAttribute('aria-pressed', n === b ? 'true' : 'false'); });
      merkinnat.forEach(function (m) {
        var nakyy = !luokka || m.getAttribute('data-luokka') === luokka;
        m.hidden = !nakyy;
        if (nakyy) m.classList.add('hr-nakyy');
      });
      [].slice.call(document.querySelectorAll('.hr-luku-osa')).forEach(function (osa) {   /* tyhjät kuukaudet piiloon */
        osa.hidden = !osa.querySelector('.hr-merkinta:not([hidden])');
      });
      viiva();
    });
  });

  /* Luvut laskevat esiin, kun ne tulevat näkyviin */
  var lang = document.documentElement.lang;
  function muoto(v, des) {
    return v.toLocaleString(lang === 'en' ? 'en-GB' : lang === 'fi' ? 'fi-FI' : 'lv-LV', { minimumFractionDigits: des, maximumFractionDigits: des });
  }
  var luvut = [].slice.call(document.querySelectorAll('[data-luku]'));
  function laske(dd) {
    var loppu = parseFloat(dd.getAttribute('data-luku')), des = +dd.getAttribute('data-des'), alku = null, kesto = 1400;
    var pros = /%$/.test(dd.textContent.trim()) ? ' %' : '';
    if (!isFinite(loppu)) return;
    function askel(t) {
      if (alku === null) alku = t;
      var k = Math.min(1, (t - alku) / kesto), e = 1 - Math.pow(1 - k, 3);
      dd.textContent = muoto(loppu * e, des) + pros;
      if (k < 1) requestAnimationFrame(askel);
    }
    requestAnimationFrame(askel);
  }
  if ('IntersectionObserver' in window) {
    var lio = new IntersectionObserver(function (es) {
      es.forEach(function (e) { if (e.isIntersecting) { laske(e.target); lio.unobserve(e.target); } });
    });
    luvut.forEach(function (d) { lio.observe(d); });
  }
})();
