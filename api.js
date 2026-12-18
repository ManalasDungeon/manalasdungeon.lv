/* API-dokumentaatio (/api): "Kokeile" hakee oikean vastauksen ja näyttää tilan, ajan, välimuistiotsakkeet
   ja väritetyn JSONin (textContent-pätkinä, ei innerHTML:ää); "Kopioi curl" kopioi komennon. */
(function () {
  'use strict';
  var main = document.querySelector('main');
  if (!main) return;
  var loading = main.getAttribute('data-loading') || '…';
  var copied = main.getAttribute('data-copied') || '✓';

  function url(form) {
    var u = new URL(form.getAttribute('data-path'), location.origin);
    form.querySelectorAll('[name]').forEach(function (el) { if (el.value !== '') u.searchParams.set(el.name, el.value); });
    return u;
  }
  function el(tag, cls, text) { var e = document.createElement(tag); if (cls) e.className = cls; if (text != null) e.textContent = text; return e; }

  /* JSON väreineen: avaimet, merkkijonot, luvut, totuusarvot, null */
  function paint(pre, text) {
    pre.textContent = '';
    var re = /("(?:\\.|[^"\\])*")(\s*:)?|\b(true|false)\b|\bnull\b|-?\d+(?:\.\d+)?(?:[eE][+-]?\d+)?/g, last = 0, m;
    while ((m = re.exec(text))) {
      if (m.index > last) pre.appendChild(document.createTextNode(text.slice(last, m.index)));
      var cls = m[1] ? (m[2] ? 'j-k' : 'j-s') : m[3] ? 'j-b' : m[0] === 'null' ? 'j-z' : 'j-n';
      pre.appendChild(el('span', cls, m[1] || m[0]));
      if (m[2]) pre.appendChild(document.createTextNode(m[2]));
      last = re.lastIndex;
    }
    pre.appendChild(document.createTextNode(text.slice(last)));
  }

  function meta(p, label, value) { var s = el('span'); s.appendChild(document.createTextNode(label + ' ')); s.appendChild(el('b', null, value)); p.appendChild(s); }

  document.querySelectorAll('form.ap-try').forEach(function (form) {
    var out = form.querySelector('.ap-out'), info = form.querySelector('.ap-out__meta'), pre = form.querySelector('.ap-out__body');
    var curl = form.querySelector('.ap-curl');
    function syncCurl() { var u = url(form); curl.textContent = 'curl -s "' + form.getAttribute('data-base') + u.search + '"'; }
    form.addEventListener('input', syncCurl);
    syncCurl();
    form.addEventListener('submit', function (ev) {
      ev.preventDefault();
      out.hidden = false;
      info.textContent = loading;
      pre.textContent = '';
      var t0 = performance.now();
      fetch(url(form).href, { cache: 'no-store' }).then(function (r) {
        return r.text().then(function (body) {
          info.textContent = '';
          meta(info, 'HTTP', r.status + (r.statusText ? ' ' + r.statusText : ''));
          meta(info, 'ms', String(Math.round(performance.now() - t0)));
          meta(info, 'Content-Type', (r.headers.get('content-type') || '').split(';')[0]);
          if (r.headers.get('etag')) meta(info, 'ETag', r.headers.get('etag'));
          if (r.headers.get('cache-control')) meta(info, 'Cache-Control', r.headers.get('cache-control'));
          var text = body;
          try { text = JSON.stringify(JSON.parse(body), null, 2); } catch (e) { /* ei JSONia */ }
          paint(pre, text);
        });
      }).catch(function (e) { info.textContent = String(e); });
    });
    var btn = form.querySelector('[data-curl]');
    btn.addEventListener('click', function () {
      var text = curl.textContent, orig = btn.textContent;
      (navigator.clipboard ? navigator.clipboard.writeText(text) : Promise.reject()).then(function () {
        btn.textContent = copied; setTimeout(function () { btn.textContent = orig; }, 1500);
      }).catch(function () { var r = document.createRange(); r.selectNodeContents(curl); var s = getSelection(); s.removeAllRanges(); s.addRange(r); });
    });
  });
})();
