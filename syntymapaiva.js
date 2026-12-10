/* 12.12. syntymäpäivä: kalenterin numerorullat.
 * Ensimmäinen rulla pysähtyy kymmeniin, toinen hidastuu, keikkuu kahden numeron välissä
 * ja tipahtaa lopulta paikalleen. Sen jälkeen (CSS, luokka .valmis) huomionauhat ja kyltti.
 * Kalenterin painallus toistaa animaation. Automaattiselaimille (testit) suoraan lopputila. */
(function () {
  'use strict';
  var juuri = document.getElementById('sd55');
  if (!juuri) return;
  var rullat = juuri.querySelectorAll('.sd55__rulla');
  var ika = (juuri.getAttribute('data-ika') || '00').split('').map(Number);   /* esim. [5, 5] */
  if (rullat.length !== 2 || ika.length !== 2) return;

  /* Rullan asento numeroina: asento 55 näyttää numeron 5 (nauhassa 0–9 seitsemän kertaa). */
  function aseta(r, p) { r.style.transform = 'translateY(' + (-p * 1.04) + 'em)'; }
  function hidastuen(t) { return 1 - Math.pow(1 - t, 3); }
  function pomppuun(t) {                       /* pudotus ja pieni pomppu */
    var n = 7.5625, d = 2.75;
    if (t < 1 / d) return n * t * t;
    if (t < 2 / d) return n * (t -= 1.5 / d) * t + 0.75;
    if (t < 2.5 / d) return n * (t -= 2.25 / d) * t + 0.9375;
    return n * (t -= 2.625 / d) * t + 0.984375;
  }

  var loppu1 = 30 + ika[0];                    /* kolme kierrosta + kymmenet */
  var loppu2 = 50 + ika[1];                    /* viisi kierrosta + ykköset */
  var valiin = loppu2 - 0.5;                   /* puoliväli edellisen ja oikean numeron välissä */
  var A = 3600, B = 1700, C = 520;             /* hidastus, keikkuminen, pudotus (ms) */
  var alku = 0, kayntiin = false;

  function kehys(nyt) {
    var t = Math.max(0, nyt - alku);
    aseta(rullat[0], t < 2000 ? loppu1 * hidastuen(t / 2000) : loppu1);
    var p;
    if (t < A) {
      p = valiin * (1 - Math.pow(1 - t / A, 4));
    } else if (t < A + B) {                    /* epäröi: keikkuu kahden numeron välissä */
      var u = (t - A) / B;
      p = valiin + 0.3 * Math.sin(u * Math.PI * 5) * (0.6 + 0.4 * Math.sin(u * Math.PI));
    } else if (t < A + B + C) {
      p = valiin + 0.5 * pomppuun((t - A - B) / C);
    } else {
      aseta(rullat[1], loppu2);
      juuri.classList.add('valmis');
      kayntiin = false;
      return;
    }
    aseta(rullat[1], p);
    requestAnimationFrame(kehys);
  }

  function aloita() {
    if (kayntiin) return;
    juuri.classList.remove('valmis');
    void juuri.offsetWidth;                    /* CSS-animaatiot alusta seuraavalla kerralla */
    aseta(rullat[0], 0); aseta(rullat[1], 0);
    kayntiin = true;
    requestAnimationFrame(function (n) { alku = n + 400; requestAnimationFrame(kehys); });
  }

  if (navigator.webdriver) {
    aseta(rullat[0], loppu1); aseta(rullat[1], loppu2); juuri.classList.add('valmis');
    return;
  }
  juuri.querySelector('.sd55__kalenteri').addEventListener('click', aloita);
  aloita();
})();
