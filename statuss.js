/* Tilapaneeli (/statuss): "päivitetty X min sitten" -tekstit, päivittyvä osa minuutin välein
   (palvelimen valmiiksi piirtämä HTML, ?osa=1) ja viivakaavioiden arvot hiirellä tai sormella. */
(function () {
  'use strict';
  var live = document.getElementById('st-live');
  if (!live) return;
  var lang = document.documentElement.lang || 'lv';
  var AGO = {
    lv: ['tikko', 'pirms %d min', 'pirms %d h', 'pirms %d d.'],
    en: ['just now', '%d min ago', '%d h ago', '%d d ago'],
    fi: ['juuri nyt', '%d min sitten', '%d h sitten', '%d pv sitten']
  }[lang] || ['', '%d min', '%d h', '%d d'];
  var fmt = new Intl.NumberFormat(lang === 'lv' ? 'lv-LV' : lang === 'fi' ? 'fi-FI' : 'en-GB', { maximumFractionDigits: 2 });

  function ago(iso) {
    var s = (Date.now() - Date.parse(iso)) / 1000;
    if (!isFinite(s)) return null;
    if (s < 90) return AGO[0];
    if (s < 5400) return AGO[1].replace('%d', Math.round(s / 60));
    if (s < 172800) return AGO[2].replace('%d', Math.floor(s / 3600));
    return AGO[3].replace('%d', Math.floor(s / 86400));
  }
  function tick() {
    live.querySelectorAll('time[data-ago]').forEach(function (t) {
      var v = ago(t.getAttribute('datetime'));
      if (v && t.textContent !== v) t.textContent = v;
    });
  }

  /* Viivakaavion arvo osoittimen kohdalla */
  var tip = document.createElement('div');
  tip.className = 'st-tip';
  tip.hidden = true;
  document.body.appendChild(tip);
  function sparks() {
    live.querySelectorAll('svg.st-spark[data-vals]').forEach(function (svg) {
      var vals;
      try { vals = JSON.parse(svg.getAttribute('data-vals')); } catch (e) { return; }
      var unit = svg.getAttribute('data-unit') || '';
      var cursor = svg.querySelector('.st-spark__cursor');
      function move(ev) {
        var r = svg.getBoundingClientRect();
        var i = Math.round((ev.clientX - r.left) / r.width * (vals.length - 1));
        i = Math.max(0, Math.min(vals.length - 1, i));
        var x = i / (vals.length - 1) * 600;
        cursor.setAttribute('x1', x); cursor.setAttribute('x2', x);
        svg.classList.add('is-hover');
        tip.textContent = vals[i] === null ? '—' : fmt.format(vals[i]) + (unit ? ' ' + unit : '');
        tip.style.left = (r.left + i / (vals.length - 1) * r.width) + 'px';
        tip.style.top = r.top + 'px';
        tip.hidden = false;
      }
      function out() { svg.classList.remove('is-hover'); tip.hidden = true; }
      svg.addEventListener('pointermove', move);
      svg.addEventListener('pointerdown', move);
      svg.addEventListener('pointerleave', out);
    });
  }

  /* Päivitys minuutin välein, vain kun välilehti on näkyvissä */
  var src = live.getAttribute('data-src'), busy = false, last = Date.now();
  function refresh() {
    if (busy || document.hidden || !src) return;
    busy = true;
    live.classList.add('is-loading');
    fetch(src, { cache: 'no-store', credentials: 'same-origin' })
      .then(function (r) { return r.ok ? r.text() : Promise.reject(r.status); })
      .then(function (html) {
        live.classList.add('is-refreshed');
        live.innerHTML = html;
        sparks();
        tick();
      })
      .catch(function () { /* edellinen näkymä jää voimaan */ })
      .then(function () { busy = false; last = Date.now(); live.classList.remove('is-loading'); });
  }
  sparks();
  tick();
  setInterval(tick, 15000);
  setInterval(function () { if (Date.now() - last >= 60000) refresh(); }, 5000);
  document.addEventListener('visibilitychange', function () { if (!document.hidden && Date.now() - last >= 60000) refresh(); });
})();
