/* Etusivun hiukkasmaisema.
 *
 * Palvelin (includes/hiukkaset.php) valitsee tyylin Vitrupen oikean sään ja vuorokaudenajan mukaan
 * ja kertoo sen canvasin data-attribuuteissa: tyyli, paletti (teema) ja tuuli (suunta + voima).
 *   lumi · sade · sumu · tahdet · revontulet · tulikarpaset · kide · valo
 * Hiukkaset ajelehtivat Vitrupen tuulen suuntaan. Hiiri pöyhii niitä: lähellä olevat väistävät
 * ja kiertyvät osoittimen ympäri, liike vetää niitä mukanaan. Tulikärpäset ovat uteliaita ja
 * seuraavat osoitinta. Napautus tai klikkaus lähettää renkaan, joka työntää hiukkasia.
 * Flow-teemassa hiukkaset hengittävät sivun kanssa (11 s: sisään 5, pidätys 1, ulos 5).
 *
 * Kevyt: hiukkaset piirretään valmiista kuvista (sprite), tiheys pinta-alan mukaan, piirto
 * pysähtyy piilossa olevassa välilehdessä ja hiukkasia vähennetään, jos laite ei ehdi.
 * ?hiukkaset=<tyyli> tai ?hiukkaset=<tyyli>.<paletti> (luonto, lv, fi, flow) näyttää halutun tyylin (esikatselu). Automaattiselaimille (testit) vain
 * ?hiukkaset-parametrilla, jotta muiden testien kuvakaappaukset pysyvät samoina. */
(function () {
  'use strict';
  var canvas = document.querySelector('canvas.hiukkaset');
  if (!canvas) return;
  var haku = location.search.match(/[?&]hiukkaset(?:=([a-z]+)(?:\.([a-z]+))?)?/);
  if (navigator.webdriver && !haku) { canvas.remove(); return; }
  var ctx = canvas.getContext('2d');
  if (!ctx) return;

  var TYYLIT = ['lumi', 'sade', 'sumu', 'tahdet', 'revontulet', 'tulikarpaset', 'kide', 'valo'];
  var D = canvas.dataset;
  var TYYLI = TYYLIT.indexOf(D.tyyli) >= 0 ? D.tyyli : 'valo';
  if (haku && haku[1] && TYYLIT.indexOf(haku[1]) >= 0) TYYLI = haku[1];
  var PALETTI = (haku && haku[2]) || D.paletti || 'luonto';
  var TX = parseFloat(D.tx) || 0, TY = parseFloat(D.ty) || 0, VOIMA = parseFloat(D.voima) || 0;
  canvas.dataset.nyt = TYYLI;

  /* ---- Valmiit kuvat ---- */
  function hehku(rgb) {
    var s = document.createElement('canvas'), r = 32;
    s.width = s.height = r * 2;
    var g = s.getContext('2d');
    var grd = g.createRadialGradient(r, r, 0, r, r, r);
    grd.addColorStop(0,    'rgba(' + rgb + ',1)');
    grd.addColorStop(0.18, 'rgba(' + rgb + ',.95)');
    grd.addColorStop(0.45, 'rgba(' + rgb + ',.34)');
    grd.addColorStop(1,    'rgba(' + rgb + ',0)');
    g.fillStyle = grd; g.fillRect(0, 0, r * 2, r * 2);
    return s;
  }
  function utu(rgb) {                                 /* sumupilvi: hyvin pehmeä reuna */
    var s = document.createElement('canvas'), r = 64;
    s.width = s.height = r * 2;
    var g = s.getContext('2d');
    var grd = g.createRadialGradient(r, r, 0, r, r, r);
    grd.addColorStop(0, 'rgba(' + rgb + ',.9)');
    grd.addColorStop(0.5, 'rgba(' + rgb + ',.35)');
    grd.addColorStop(1, 'rgba(' + rgb + ',0)');
    g.fillStyle = grd; g.fillRect(0, 0, r * 2, r * 2);
    return s;
  }
  function kide(rgb) {                                /* jääkide: nelisakarainen kimallus + hehku */
    var s = hehku(rgb), g = s.getContext('2d'), r = 32;
    g.globalAlpha = 0.9;
    g.strokeStyle = 'rgba(' + rgb + ',1)';
    g.lineCap = 'round';
    [[r, 3, r, r * 2 - 3, 2.2], [3, r, r * 2 - 3, r, 2.2], [r * 0.55, r * 0.55, r * 1.45, r * 1.45, 1.2], [r * 1.45, r * 0.55, r * 0.55, r * 1.45, 1.2]]
      .forEach(function (l) { g.lineWidth = l[4]; g.beginPath(); g.moveTo(l[0], l[1]); g.lineTo(l[2], l[3]); g.stroke(); });
    return s;
  }

  /* ---- Värit: [rgb, osuus] tyylin ja teeman mukaan ---- */
  var PUNA = '200,52,68', KULTA = '247,214,140', VALK = '255,255,255', SIN = '150,190,245';
  function varit() {
    if (PALETTI === 'lv')   return [[PUNA, 0.22], [KULTA, 0.22], [VALK, 0.56]];
    if (PALETTI === 'fi')   return [[SIN, 0.3], [VALK, 0.7]];
    if (PALETTI === 'flow') return [[PUNA, 0.34], ['246,227,229', 0.26], [VALK, 0.4]];
    switch (TYYLI) {
      case 'tahdet': case 'revontulet': return [[VALK, 0.6], ['180,205,255', 0.25], [KULTA, 0.15]];
      case 'tulikarpaset': return [['215,255,120', 0.6], ['255,236,140', 0.4]];
      case 'kide':         return [[VALK, 0.6], ['190,225,255', 0.4]];
      case 'valo':         return [[KULTA, 0.45], ['255,244,214', 0.4], ['240,170,150', 0.15]];
      case 'sumu':         return [['235,238,242', 1]];
      case 'sade':         return [['205,222,255', 1]];
      default:             return [[VALK, 0.8], ['205,225,255', 0.2]];
    }
  }
  var VARIT = varit().map(function (v) {
    return { rgb: v[0], osuus: v[1], kuva: TYYLI === 'sumu' ? utu(v[0]) : TYYLI === 'kide' ? kide(v[0]) : hehku(v[0]) };
  });
  function arvoVari() {
    var r = Math.random(), s = 0;
    for (var i = 0; i < VARIT.length; i++) { s += VARIT[i].osuus; if (r < s) return VARIT[i]; }
    return VARIT[VARIT.length - 1];
  }

  /* ---- Tiheys: hiukkasia pinta-alaa kohden, ala- ja yläraja ---- */
  var TIHEYS = { lumi: [8500, 45, 170], sade: [9000, 40, 140], sumu: [90000, 6, 16], tahdet: [6000, 60, 220], revontulet: [9000, 40, 140],
                 tulikarpaset: [30000, 14, 46], kide: [11000, 35, 120], valo: [12000, 30, 110] }[TYYLI];
  var REUNA = TYYLI === 'sumu' ? 200 : 40;          /* hiukkanen saa mennä näin kauas reunan yli */

  var W = 0, H = 0, dpr = 1, hiukkaset = [], kerroin = 1;

  function uusi(alusta) {
    var z = Math.random();                           /* syvyys: 0 = kaukana (pieni, hidas), 1 = lähellä */
    var p = {
      x: Math.random() * W, y: alusta ? Math.random() * H : -REUNA * 0.5,
      ox: 0, oy: 0, vx: 0, vy: 0,                    /* hiiren aiheuttama poikkeama ja sen nopeus */
      z: z, vaihe: Math.random() * 6.283, tahti: 0.004 + Math.random() * 0.01,
      tuike: Math.random() * 6.283, vari: arvoVari(), suunta: Math.random() * 6.283
    };
    switch (TYYLI) {
      case 'lumi':  p.r = 1.3 + z * z * 6.5; p.alpha = 0.45 + z * 0.55; p.heilunta = 6 + Math.random() * 18; break;
      case 'sade':  p.r = 0.7 + z * 1.1; p.alpha = 0.28 + z * 0.4; p.pituus = 9 + z * 16; break;
      case 'sumu':  p.r = 90 + Math.random() * 140; p.alpha = 0.1 + Math.random() * 0.12; if (!alusta) p.x = -REUNA; break;
      case 'tahdet': case 'revontulet': p.r = 0.6 + z * z * 2.6; p.alpha = 0.35 + z * 0.6; p.tahti = 0.02 + Math.random() * 0.05; break;
      case 'tulikarpaset': p.r = 1.6 + z * 2.4; p.alpha = 1; p.tahti = 0.0012 + Math.random() * 0.002; break;
      case 'kide':  p.r = 1.2 + z * z * 4.2; p.alpha = 0.3 + z * 0.4; p.tahti = 0.006 + Math.random() * 0.012; break;
      default:      p.r = 1.2 + z * z * 5; p.alpha = 0.3 + z * 0.5; p.heilunta = 8 + Math.random() * 20; if (!alusta) p.y = H + REUNA * 0.5;
    }
    return p;
  }

  function koko() {
    dpr = Math.min(window.devicePixelRatio || 1, 2);
    W = window.innerWidth; H = window.innerHeight;
    canvas.width = Math.round(W * dpr); canvas.height = Math.round(H * dpr);
    ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
    var tavoite = Math.round(Math.min(TIHEYS[2], Math.max(TIHEYS[1], W * H / TIHEYS[0])) * kerroin);
    while (hiukkaset.length < tavoite) hiukkaset.push(uusi(true));
    hiukkaset.length = tavoite;
    canvas.dataset.maara = String(tavoite);
  }

  /* ---- Osoitin ja renkaat ---- */
  var osoitin = { x: -9999, y: -9999, vx: 0, vy: 0, aika: -1e9 }, renkaat = [];
  window.addEventListener('pointermove', function (e) {
    if (e.pointerType === 'touch') return;          /* kosketuksella vieritys, ei pöyhimistä */
    var t = performance.now();
    if (t - osoitin.aika < 100) { osoitin.vx = e.clientX - osoitin.x; osoitin.vy = e.clientY - osoitin.y; }
    else { osoitin.vx = osoitin.vy = 0; }
    osoitin.x = e.clientX; osoitin.y = e.clientY; osoitin.aika = t;
  }, { passive: true });
  document.addEventListener('pointerleave', function () { osoitin.aika = -1e9; });
  document.documentElement.addEventListener('mouseleave', function () { osoitin.aika = -1e9; });
  window.addEventListener('pointerdown', function (e) {
    renkaat.push({ x: e.clientX, y: e.clientY, t0: performance.now() });
    if (renkaat.length > 4) renkaat.shift();
    canvas.dataset.renkaat = String((parseInt(canvas.dataset.renkaat, 10) || 0) + 1);
  }, { passive: true });

  var SADE = TYYLI === 'tulikarpaset' ? 0 : 150;    /* pöyhinnän säde px */
  var RENGAS_NOPEUS = 0.55, RENGAS_IKA = 900;       /* px / ms, ms */

  /* ---- Flow: hengitys 0–1 (sisään 5 s, pidätys 1 s, ulos 5 s) ---- */
  var FLOW = PALETTI === 'flow';
  function hengitys(t) {
    var s = (t % 11000) / 1000, k;
    if (s < 5) { k = s / 5; return k * k * (3 - 2 * k); }
    if (s < 6) return 1;
    k = (s - 6) / 5; return 1 - k * k * (3 - 2 * k);
  }

  /* ---- Tähdenlennot ---- */
  var lento = null, seuraavaLento = 4000 + Math.random() * 8000;

  /* ---- Liike: tyylin oma ajelehtiminen + tuuli ---- */
  var TUULI = VOIMA;
  function liiku(p, dt) {
    var tx = TX * TUULI, ty = TY * TUULI;
    switch (TYYLI) {
      case 'lumi':
        p.y += (0.18 + p.z * 0.55 + Math.max(0, ty) * 0.3) * dt;
        p.x += tx * (0.4 + p.z * 1.4) * dt;
        p.vaihe += p.tahti * dt; break;
      case 'sade':
        p.vyS = 4 + p.z * 5;
        p.vxS = tx * (1.5 + p.z * 2.5);
        p.y += p.vyS * dt; p.x += p.vxS * dt; break;
      case 'sumu':
        p.x += (0.06 + p.z * 0.1 + tx * 0.5) * dt; p.y += ty * 0.08 * dt; break;
      case 'tahdet': case 'revontulet':
        p.x += tx * (0.06 + p.z * 0.22) * dt; p.y += (ty * (0.06 + p.z * 0.22) + 0.01) * dt; break;
      case 'tulikarpaset':
        p.suunta += (Math.random() - 0.5) * 0.12 * dt;
        var n = 0.22 + p.z * 0.3;
        p.x += (Math.cos(p.suunta) * n + tx * 0.3) * dt; p.y += (Math.sin(p.suunta) * n * 0.7 + ty * 0.3) * dt;
        if (osoitin.aika > performance.now() - 2500) {      /* uteliaat: lähestyvät osoitinta, eivät aivan viereen */
          var dx = osoitin.x - p.x, dy = osoitin.y - p.y, d = Math.sqrt(dx * dx + dy * dy) || 1;
          if (d < 260 && d > 70) { p.x += dx / d * 0.35 * dt; p.y += dy / d * 0.35 * dt; }
          else if (d <= 50) { p.x -= dx / d * 0.8 * dt; p.y -= dy / d * 0.8 * dt; }
        }
        break;
      case 'kide':
        p.y += (0.05 + p.z * 0.15 + ty * 0.2) * dt; p.x += tx * (0.2 + p.z * 0.6) * dt; break;
      default: /* valo: nousee hitaasti */
        p.y += (-(0.08 + p.z * 0.22) + ty * 0.2) * dt; p.x += tx * (0.25 + p.z * 0.6) * dt;
        p.vaihe += p.tahti * dt;
    }
    p.tuike += 0.03 * dt;
  }

  /* Reunan yli mennyt hiukkanen palaa vastakkaiselta reunalta (pystysuunnassa uudella x:llä) */
  function kierra(p) {
    if (p.x < -REUNA) p.x += W + 2 * REUNA;
    else if (p.x > W + REUNA) p.x -= W + 2 * REUNA;
    if (p.y < -REUNA) { p.y += H + 2 * REUNA; p.x = Math.random() * W; }
    else if (p.y > H + REUNA) { p.y -= H + 2 * REUNA; p.x = Math.random() * W; }
  }

  /* Hiiri ja renkaat: poikkeama (ox, oy) jousella takaisin paikalleen */
  function poyhi(p, dt, t) {
    var px = p.x + p.ox, py = p.y + p.oy, dx, dy, d, f;
    if (SADE && t - osoitin.aika < 2500) {
      dx = px - osoitin.x; dy = py - osoitin.y;
      if (dx * dx + dy * dy < SADE * SADE) {
        d = Math.sqrt(dx * dx + dy * dy) || 1;
        f = (1 - d / SADE); f = f * f * (0.35 + p.z) * (TYYLI === 'sumu' ? 0.5 : 1);
        p.vx += (dx / d * 1.1 - dy / d * 0.55) * f * dt + osoitin.vx * 0.012 * f * dt;   /* väistö + pyörre + veto */
        p.vy += (dy / d * 1.1 + dx / d * 0.55) * f * dt + osoitin.vy * 0.012 * f * dt;
      }
    }
    for (var i = 0; i < renkaat.length; i++) {
      var rg = renkaat[i], ika = Math.max(0, t - rg.t0) / RENGAS_IKA;     /* ruudun aika voi olla hieman ennen napautusta */
      if (ika >= 1) continue;
      var rr = ika * RENGAS_IKA * RENGAS_NOPEUS;
      dx = px - rg.x; dy = py - rg.y; d = Math.sqrt(dx * dx + dy * dy) || 1;
      if (Math.abs(d - rr) < 34) { f = (1 - ika) * 1.6 * (0.4 + p.z); p.vx += dx / d * f * dt; p.vy += dy / d * f * dt; }
    }
    p.vx += -p.ox * 0.008 * dt; p.vy += -p.oy * 0.008 * dt;     /* jousi: palaa hitaasti reittiinsä */
    var vaim = Math.pow(0.93, dt);
    p.vx *= vaim; p.vy *= vaim;
    p.ox += p.vx * dt; p.oy += p.vy * dt;
  }

  /* ---- Piirto ---- */
  function piirraHiukkanen(p, t, b) {
    var x = p.x + p.ox, y = p.y + p.oy, a = p.alpha, r = p.r, k;
    if (FLOW) { r *= 1 + 0.22 * b; a *= 0.78 + 0.22 * b; y -= 16 * b * p.z; }
    switch (TYYLI) {
      case 'sade':
        var nopeus = Math.sqrt(p.vxS * p.vxS + p.vyS * p.vyS) || 1;
        ctx.globalAlpha = a;
        ctx.lineWidth = r;
        ctx.beginPath(); ctx.moveTo(x, y); ctx.lineTo(x - p.vxS / nopeus * p.pituus, y - p.vyS / nopeus * p.pituus); ctx.stroke();
        return;
      case 'lumi': case 'valo':
        x += Math.sin(p.vaihe) * p.heilunta;
        a *= 0.75 + 0.25 * Math.sin(p.tuike); break;
      case 'tahdet': case 'revontulet':
        k = Math.sin(p.tuike * p.tahti * 30);
        a *= 0.45 + 0.55 * (k * k); break;
      case 'tulikarpaset':
        k = Math.sin(t * p.tahti + p.vaihe);                 /* välähtää ja sammuu omassa tahdissaan */
        k = k > 0 ? Math.pow(k, 3) : 0;
        a = 0.08 + 0.92 * k; r *= 0.8 + 0.5 * k; break;
      case 'kide':
        k = Math.sin(t * p.tahti * 0.08 + p.vaihe);
        a *= 0.55 + (k > 0.93 ? (k - 0.93) / 0.07 * 1.6 : 0); break; /* välillä kirkas välähdys */
    }
    var dk = TYYLI === 'sumu' ? r * 2 : r * 6;
    ctx.globalAlpha = Math.min(1, a);
    ctx.drawImage(p.vari.kuva, x - dk / 2, y - dk / 2, dk, dk);
  }

  /* ---- Revontulet: kolme aaltoilevaa verhoa säteistä (valmis pystyliukuväri), osoitin taivuttaa niitä ---- */
  var RV = null;
  if (TYYLI === 'revontulet') {
    RV = document.createElement('canvas'); RV.width = 1; RV.height = 128;
    var rg = RV.getContext('2d'), gr = rg.createLinearGradient(0, 128, 0, 0);
    gr.addColorStop(0, 'rgba(150,255,200,0)'); gr.addColorStop(0.06, 'rgba(160,255,205,.95)'); gr.addColorStop(0.2, 'rgba(80,245,170,.7)');
    gr.addColorStop(0.55, 'rgba(60,230,160,.28)'); gr.addColorStop(0.82, 'rgba(170,90,255,.22)'); gr.addColorStop(1, 'rgba(255,90,160,0)');
    rg.fillStyle = gr; rg.fillRect(0, 0, 1, 128);
  }
  function piirraRevontulet(t) {
    if (!RV) return;
    var vali = W < 700 ? 5 : 4, aktiivinen = t - osoitin.aika < 2500;
    ctx.globalCompositeOperation = 'lighter';
    for (var k = 0; k < 3; k++) {
      var pohja = H * (0.2 + k * 0.09), A = H * 0.05, nopeus = 0.00018 * (k + 1);
      for (var x = -10; x < W + 10; x += vali) {
        var y = pohja + A * Math.sin(x * 0.0035 + t * nopeus + k * 2) + A * 0.45 * Math.sin(x * 0.011 - t * 0.0003 * (k + 1));
        if (aktiivinen) { var e = (x - osoitin.x) / 160; y += 46 * Math.exp(-e * e) * (osoitin.y > y ? -1 : 1) * 0.6; }
        var h = H * (0.14 + 0.09 * (0.5 + 0.5 * Math.sin(x * 0.018 + t * 0.0005 + k * 1.7)));
        /* verho ei ole yhtenäinen: pitkä aalto häivyttää sen paloiksi, jotka liukuvat hitaasti */
        var verho = Math.sin(x * 0.0021 + k * 1.9 + t * 0.00006);
        if (verho <= 0) continue;
        ctx.globalAlpha = Math.pow(verho, 1.4) * (0.13 + 0.07 * Math.sin(x * 0.045 + t * 0.0016 + k)) * (k === 1 ? 0.8 : 1);
        ctx.drawImage(RV, x - vali, y - h, vali * 2.5, h);            /* leveämpi kuin väli: säteet sulautuvat, ei raitoja */
      }
    }
    ctx.globalCompositeOperation = 'source-over';
  }

  function piirraLento(t) {
    if (TYYLI !== 'tahdet' && TYYLI !== 'revontulet') return;
    if (!lento && t > seuraavaLento) {
      var oikealle = TX !== 0 ? TX > 0 : Math.random() < 0.5;
      lento = { x: Math.random() * W * 0.8 + W * 0.1, y: Math.random() * H * 0.35, t0: t,
                dx: (oikealle ? 1 : -1) * (0.75 + Math.random() * 0.3), dy: 0.45 + Math.random() * 0.25 };
    }
    if (!lento) return;
    var ika = (t - lento.t0) / 900;
    if (ika >= 1) { lento = null; seuraavaLento = t + 9000 + Math.random() * 14000; return; }
    var matka = ika * 520, x = lento.x + lento.dx * matka, y = lento.y + lento.dy * matka;
    var g = ctx.createLinearGradient(x, y, x - lento.dx * 130, y - lento.dy * 130);
    g.addColorStop(0, 'rgba(255,255,255,' + (1 - ika) + ')'); g.addColorStop(1, 'rgba(255,255,255,0)');
    ctx.globalAlpha = 1; ctx.strokeStyle = g; ctx.lineWidth = 1.6;
    ctx.beginPath(); ctx.moveTo(x, y); ctx.lineTo(x - lento.dx * 130, y - lento.dy * 130); ctx.stroke();
  }

  function piirraRenkaat(t) {
    var rgb = VARIT[0].rgb;
    for (var i = renkaat.length - 1; i >= 0; i--) {
      var ika = Math.max(0, t - renkaat[i].t0) / RENGAS_IKA;
      if (ika >= 1) { renkaat.splice(i, 1); continue; }
      ctx.globalAlpha = (1 - ika) * 0.35;
      ctx.strokeStyle = 'rgba(' + rgb + ',1)'; ctx.lineWidth = 1.5;
      ctx.beginPath(); ctx.arc(renkaat[i].x, renkaat[i].y, ika * RENGAS_IKA * RENGAS_NOPEUS, 0, 6.283); ctx.stroke();
    }
  }

  /* ---- Silmukka ---- */
  var edellinen = 0, kaynnissa = false, hitaat = 0, ruudut = 0;
  function ruutu(t) {
    if (!kaynnissa) return;
    var dt = edellinen ? Math.min((t - edellinen) / 16.67, 3) : 1;   /* sama nopeus näytön taajuudesta riippumatta */
    edellinen = t;
    /* Jos laite ei ehdi (alle ~30 kuvaa/s kahden sekunnin ajan), puolet hiukkasista pois */
    if (dt > 1.9) { if (++hitaat > 60 && kerroin > 0.3) { kerroin *= 0.5; hitaat = 0; koko(); } } else if (hitaat > 0) hitaat--;
    var b = FLOW ? hengitys(t) : 0;
    ctx.clearRect(0, 0, W, H);
    piirraRevontulet(t);
    if (TYYLI === 'sade') ctx.strokeStyle = 'rgba(' + VARIT[0].rgb + ',1)';
    for (var i = 0; i < hiukkaset.length; i++) {
      var p = hiukkaset[i];
      liiku(p, dt); kierra(p); poyhi(p, dt, t);
      piirraHiukkanen(p, t, b);
    }
    piirraLento(t);
    piirraRenkaat(t);
    ctx.globalAlpha = 1;
    if (++ruudut === 2) canvas.dataset.kaynnissa = '1';
    if (ruudut % 30 === 0) {                                          /* tila testeille: montako hiukkasta on pöyhitty sivuun */
      var n = 0;
      for (var j = 0; j < hiukkaset.length; j++) if (Math.abs(hiukkaset[j].ox) + Math.abs(hiukkaset[j].oy) > 4) n++;
      canvas.dataset.poyhitty = String(n);
    }
    requestAnimationFrame(ruutu);
  }
  function aloita() { if (kaynnissa || document.hidden) return; kaynnissa = true; edellinen = 0; requestAnimationFrame(ruutu); }
  function pysayta() { kaynnissa = false; }
  document.addEventListener('visibilitychange', function () { if (document.hidden) pysayta(); else aloita(); });

  koko();
  window.addEventListener('resize', koko);
  aloita();
})();
