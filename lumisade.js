/* Etusivun kevyt lumisade (sama ajanjakso kuin kausikortilla).
 * Hiutaleet leijuvat hitaasti koko sivun leveydeltä: eri kokoisia, valkoisia, Latvian lipun
 * karmiininpunaisia ja kultaisia,
 * pehmeästi hehkuvia. Piirto tapahtuu yhdelle canvas-elementille linkkikortin taakse, joten
 * lasikortin läpi lumi näkyy sumeana eikä peitä tekstiä. Ei klikattava (pointer-events: none).
 * Automaattiselaimille (testit) ei näytetä, jotta kuvakaappaukset pysyvät samoina. */
(function () {
  'use strict';
  if (navigator.webdriver) return;

  var canvas = document.createElement('canvas');
  canvas.className = 'lumisade';
  canvas.setAttribute('aria-hidden', 'true');
  document.body.prepend(canvas);
  var ctx = canvas.getContext('2d');
  if (!ctx) return;

  /* Hehkuva hiutale piirretään kerran valmiiksi (sprite), sitten vain kopioidaan: kevyt myös puhelimelle */
  function sprite(rgb) {
    var s = document.createElement('canvas'), r = 32;
    s.width = s.height = r * 2;
    var g = s.getContext('2d');
    var grd = g.createRadialGradient(r, r, 0, r, r, r);
    grd.addColorStop(0,    'rgba(' + rgb + ',1)');
    grd.addColorStop(0.18, 'rgba(' + rgb + ',.95)');
    grd.addColorStop(0.45, 'rgba(' + rgb + ',.34)');
    grd.addColorStop(1,    'rgba(' + rgb + ',0)');
    g.fillStyle = grd;
    g.fillRect(0, 0, r * 2, r * 2);
    return s;
  }
  var VALKOINEN = sprite('255,255,255');
  var KULTA = sprite('247,214,140');
  var PUNAINEN = sprite('200,52,68');             /* Latvian lipun karmiini, hieman kirkastettu hehkua varten */
  var SININEN = sprite('150,190,245');            /* itsenäisyyspäivä: vaalea Suomen sininen */
  var SINIVALKOINEN = document.body.classList.contains('fi6');

  var W = 0, H = 0, dpr = 1, flakes = [];

  function uusi(alusta) {
    var syvyys = Math.random();                     /* 0 = kaukana (pieni, hidas), 1 = lähellä */
    return {
      x: Math.random() * W,
      y: alusta ? Math.random() * H : -20,
      r: 1.3 + syvyys * syvyys * 6.5,               /* useimmat pieniä, muutama iso */
      vy: 0.18 + syvyys * 0.55,                     /* hidas leijailu */
      heilunta: 6 + Math.random() * 18,             /* sivuttaisheilunnan laajuus px */
      vaihe: Math.random() * Math.PI * 2,
      tahti: 0.004 + Math.random() * 0.01,
      alpha: 0.45 + syvyys * 0.55,
      tuike: Math.random() * Math.PI * 2,
      vari: (function (v) {
        if (SINIVALKOINEN) return v < 0.3 ? SININEN : VALKOINEN;           /* 6.12.: sininen ja valkoinen */
        return v < 0.22 ? PUNAINEN : v < 0.44 ? KULTA : VALKOINEN;        /* punainen, kulta, valkoinen */
      })(Math.random())
    };
  }

  function koko() {
    dpr = Math.min(window.devicePixelRatio || 1, 2);
    W = window.innerWidth; H = window.innerHeight;
    canvas.width = Math.round(W * dpr); canvas.height = Math.round(H * dpr);
    ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
    var tavoite = Math.round(Math.min(170, Math.max(45, W * H / 8500)));   /* tiheys pinta-alan mukaan */
    while (flakes.length < tavoite) flakes.push(uusi(true));
    flakes.length = tavoite;
  }

  var edellinen = 0;
  function piirra(t) {
    var dt = edellinen ? Math.min((t - edellinen) / 16.67, 3) : 1;   /* tasainen nopeus näytön taajuudesta riippumatta */
    edellinen = t;
    ctx.clearRect(0, 0, W, H);
    for (var i = 0; i < flakes.length; i++) {
      var f = flakes[i];
      f.y += f.vy * dt;
      f.vaihe += f.tahti * dt;
      f.tuike += 0.03 * dt;
      var x = f.x + Math.sin(f.vaihe) * f.heilunta;
      if (f.y - f.r * 3 > H) { flakes[i] = uusi(false); continue; }
      ctx.globalAlpha = f.alpha * (0.75 + 0.25 * Math.sin(f.tuike));
      var d = f.r * 6;                                                 /* hehku ulottuu hiutaleen ympärille */
      ctx.drawImage(f.vari, x - d / 2, f.y - d / 2, d, d);
    }
    ctx.globalAlpha = 1;
    requestAnimationFrame(piirra);
  }

  koko();
  window.addEventListener('resize', koko);
  requestAnimationFrame(piirra);
})();
