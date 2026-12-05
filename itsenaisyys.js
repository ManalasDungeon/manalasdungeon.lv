/* 6.12. Suomen itsenäisyyspäivä: liehuva Suomen lippu salossa (canvas).
 * Lippu piirretään pystysuikaleina; jokainen suikale siirtyy aallon mukaan ja
 * aallon rinteet varjostetaan, jolloin kangas näyttää liehuvan tuulessa.
 * Automaattiselaimille (testit) piirretään yksi pysähtynyt kuva. */
(function () {
  'use strict';
  var cv = document.getElementById('fi6-lippu');
  if (!cv || !cv.getContext) return;
  var ctx = cv.getContext('2d');
  var SININEN = '#002f6c';              /* Suomen lipun sininen (PMS 294 C) */
  var lippu = document.createElement('canvas');
  var W = 0, H = 0, dpr = 1, fw = 0, fh = 0, x0 = 0, y0 = 0, salko = 0;

  function mitoita() {
    dpr = Math.min(window.devicePixelRatio || 1, 2);
    var r = cv.getBoundingClientRect();
    if (!r.width) return false;
    W = Math.round(r.width * dpr);
    H = Math.round(r.height * dpr);
    cv.width = W; cv.height = H;
    salko = Math.max(3, W * 0.022);       /* salon paksuus */
    x0 = Math.round(W * 0.06 + salko);                /* lipun kiinnitysreuna */
    fw = W * 0.86;                        /* lippu 18 : 11 */
    fh = fw * 11 / 18;
    y0 = H * 0.11;
    /* Lippu valmiiksi omalle kankaalleen: risti 5 + 3 + 10 vaakaan, 4 + 3 + 4 pystyyn */
    lippu.width = Math.ceil(fw); lippu.height = Math.ceil(fh);
    var l = lippu.getContext('2d'), u = fw / 18;
    l.fillStyle = '#fff'; l.fillRect(0, 0, lippu.width, lippu.height);
    l.fillStyle = SININEN;
    l.fillRect(5 * u, 0, 3 * u, lippu.height);
    l.fillRect(0, 4 * u, lippu.width, 3 * u);
    return true;
  }

  function piirraSalko() {
    var x = W * 0.06;
    var g = ctx.createLinearGradient(x, 0, x + salko, 0);
    g.addColorStop(0, '#9aa6b5'); g.addColorStop(0.45, '#f4f7fb'); g.addColorStop(1, '#7d8898');
    ctx.fillStyle = g;
    ctx.fillRect(x, y0 - salko * 0.6, salko, H);
    /* nuppi */
    var rn = salko * 1.15, cx = x + salko / 2, cy = y0 - salko * 0.6 - rn * 0.7;
    var gn = ctx.createRadialGradient(cx - rn * 0.35, cy - rn * 0.35, rn * 0.1, cx, cy, rn);
    gn.addColorStop(0, '#fff6d6'); gn.addColorStop(0.5, '#d9b45a'); gn.addColorStop(1, '#8a6a22');
    ctx.fillStyle = gn;
    ctx.beginPath(); ctx.arc(cx, cy, rn, 0, Math.PI * 2); ctx.fill();
  }

  function piirra(t) {
    ctx.clearRect(0, 0, W, H);
    /* salon alaosa häivytetään taustaan */
    piirraSalko();
    var hv = ctx.createLinearGradient(0, H * 0.72, 0, H);
    hv.addColorStop(0, 'rgba(0,0,0,0)'); hv.addColorStop(1, 'rgba(0,0,0,1)');
    ctx.save(); ctx.globalCompositeOperation = 'destination-out';
    ctx.fillStyle = hv; ctx.fillRect(0, H * 0.72, x0 + 1, H * 0.28);
    ctx.restore();

    var aalto = fw * 0.62;                               /* aallonpituus */
    var puuska = 0.8 + 0.2 * Math.sin(t * 0.00031);      /* tuuli vaihtelee hiljalleen */
    var amp = fh * 0.075 * puuska;
    var w = Math.max(1, Math.round(2 * dpr));
    var k = 2 * Math.PI / aalto, om = t * 0.0021;
    for (var x = 0; x < fw; x += w) {
      var osuus = Math.pow(x / fw, 0.85);                /* kiinnitysreuna pysyy paikallaan */
      var vaihe = k * x - om;
      var dy = amp * osuus * Math.sin(vaihe);
      var kallistus = osuus * Math.cos(vaihe);           /* rinteen suunta varjostusta varten */
      var sw = Math.min(w, fw - x);
      var venyma = 1 - 0.035 * osuus * (1 - Math.cos(vaihe)); /* aallonpohjassa kangas hieman kapeampi */
      var h = fh * venyma, yy = y0 + dy + (fh - h) / 2 * osuus;
      ctx.drawImage(lippu, x, 0, sw, lippu.height, x0 + x, yy, sw + 0.6, h);
      if (kallistus < 0) ctx.fillStyle = 'rgba(0,12,40,' + (-kallistus * 0.26).toFixed(3) + ')';
      else ctx.fillStyle = 'rgba(255,255,255,' + (kallistus * 0.12).toFixed(3) + ')';
      ctx.fillRect(x0 + x, yy, sw, h);             /* ei päällekkäin: muuten raidat */
    }
  }

  var kaynnissa = false;
  function kehys(t) {
    piirra(t);
    if (kaynnissa) requestAnimationFrame(kehys);
  }
  function aloita() {
    if (!mitoita()) return;
    if (navigator.webdriver) { piirra(1200); return; }
    if (!kaynnissa) { kaynnissa = true; requestAnimationFrame(kehys); }
  }
  var ajastin;
  window.addEventListener('resize', function () {
    clearTimeout(ajastin);
    ajastin = setTimeout(function () { mitoita(); if (navigator.webdriver) piirra(1200); }, 120);
  });
  aloita();
})();
