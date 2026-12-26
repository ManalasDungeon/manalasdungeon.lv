/* Arkkitehtuurisivu: edistymispalkki, ilmestymiset, laskurit, sisällysluettelon korostus,
   sekvenssikaavion uudelleentoisto. Ilman tätä tiedostoa sivu toimii ja kaikki näkyy. */
(function () {
  'use strict';
  var reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  var root = document.documentElement;

  /* Lukemisen edistyminen */
  var bar = document.querySelector('.ar-progress span');
  var ticking = false;
  function progress() {
    var max = root.scrollHeight - root.clientHeight;
    bar.style.setProperty('--p', max > 0 ? Math.min(1, root.scrollTop / max) : 0);
    ticking = false;
  }
  if (bar) {
    window.addEventListener('scroll', function () { if (!ticking) { ticking = true; requestAnimationFrame(progress); } }, { passive: true });
    progress();
  }

  /* Laskuri 0 → luku */
  function countUp(el) {
    var target = parseInt(el.getAttribute('data-count'), 10);
    if (isNaN(target) || reduce || target === 0) { el.textContent = el.getAttribute('data-count'); return; }
    var start = null, dur = 1200;
    el.textContent = '0';
    function step(t) {
      if (!start) start = t;
      var k = Math.min(1, (t - start) / dur), e = 1 - Math.pow(1 - k, 3);
      el.textContent = String(Math.round(target * e));
      if (k < 1) requestAnimationFrame(step);
    }
    requestAnimationFrame(step);
  }

  /* Ilmestymiset */
  var items = document.querySelectorAll('[data-reveal]');
  if (!('IntersectionObserver' in window)) {
    items.forEach(function (el) { el.classList.add('is-in'); });
  } else {
    var io = new IntersectionObserver(function (entries) {
      entries.forEach(function (en) {
        if (!en.isIntersecting) return;
        var el = en.target;
        el.classList.add('is-in');
        setTimeout(function () { el.style.transitionDelay = '0s'; }, 1400);   /* hover-efektit ilman viivettä */
        var num = el.querySelector('[data-count]');
        if (num) countUp(num);
        io.unobserve(el);
      });
    }, { threshold: 0.18, rootMargin: '0px 0px -40px 0px' });
    items.forEach(function (el) { io.observe(el); });
  }

  /* Sisällysluettelon korostus */
  var links = {};
  document.querySelectorAll('[data-toc]').forEach(function (a) { links[a.getAttribute('data-toc')] = a; });
  var current = null;
  function setActive(id) {
    if (id === current || !links[id]) return;
    if (current && links[current]) links[current].classList.remove('is-active');
    links[id].classList.add('is-active');
    current = id;
    var ol = links[id].closest('ol');                 /* kapealla näytöllä vieritetään valittu siru näkyviin */
    if (ol && ol.scrollWidth > ol.clientWidth) {
      ol.scrollTo({ left: links[id].offsetLeft - 16, behavior: reduce ? 'auto' : 'smooth' });
    }
  }
  if ('IntersectionObserver' in window) {
    var spy = new IntersectionObserver(function (entries) {
      entries.forEach(function (en) { if (en.isIntersecting) setActive(en.target.id); });
    }, { rootMargin: '-35% 0px -60% 0px' });
    document.querySelectorAll('.ar-sec[id]').forEach(function (s) { spy.observe(s); });
  }

  /* Sekvenssikaavion uudelleentoisto */
  document.querySelectorAll('[data-replay]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var fig = btn.closest('.ar-fig');
      fig.classList.remove('is-in');
      void fig.offsetWidth;                            /* pakottaa animaation alkamaan alusta */
      fig.classList.add('is-in');
      if (window.laskuri) window.laskuri('arkkitehtuuri_toisto');
    });
  });

  /* Kasvukaavion virstanpylväät: numeron napautus (tai Enter / välilyönti) avaa kortin merkin kohdalle.
     Ilman JavaScriptiä samat tiedot ovat kaavion alla olevassa listassa. */
  var kasvu = document.querySelector('.ar-growth');
  if (kasvu) {
    var auki = null;
    var merkki = function (pvm) { return kasvu.querySelector('.ar-growth__stone[data-stone="' + pvm + '"]'); };
    var listassa = function (pvm) { return document.querySelectorAll('.ar-stones li[data-stone="' + pvm + '"]'); };
    var sulje = function (fokus) {
      if (!auki) return;
      var g = merkki(auki.id.replace('ar-stone-', ''));
      auki.hidden = true;
      if (g) { g.classList.remove('is-active'); g.setAttribute('aria-expanded', 'false'); if (fokus) g.focus(); }
      listassa(auki.id.replace('ar-stone-', '')).forEach(function (li) { li.classList.remove('is-active'); });
      auki = null;
    };
    var asemoi = function (g) {
      var pilleri = g.querySelector('rect:not(.ar-growth__hit)') || g;
      var r = pilleri.getBoundingClientRect(), f = kasvu.getBoundingClientRect();
      var vasen = r.left + r.width / 2 - f.left - auki.offsetWidth / 2;
      auki.style.left = Math.max(8, Math.min(vasen, kasvu.clientWidth - auki.offsetWidth - 8)) + 'px';
      var ala = r.bottom;                                /* kortti kaikkien numerorivien alle, ettei peitä muita merkkejä */
      kasvu.querySelectorAll('.ar-growth__stone rect:not(.ar-growth__hit)').forEach(function (p) { ala = Math.max(ala, p.getBoundingClientRect().bottom); });
      auki.style.top = Math.round(ala - f.top + 10) + 'px';
    };
    var avaa = function (g, nappaimisto) {
      var pvm = g.getAttribute('data-stone');
      var kortti = document.getElementById('ar-stone-' + pvm);
      if (!kortti) return;
      if (auki === kortti) { sulje(nappaimisto); return; }
      sulje(false);
      kortti.hidden = false;
      g.classList.add('is-active');
      g.setAttribute('aria-expanded', 'true');
      listassa(pvm).forEach(function (li) { li.classList.add('is-active'); });
      auki = kortti;
      asemoi(g);
      if (nappaimisto) kortti.querySelector('.ar-stone-card__x').focus();
      if (window.laskuri) window.laskuri('arkkitehtuuri_virstanpylvas');
    };
    kasvu.addEventListener('click', function (e) {
      if (e.target.closest('.ar-stone-card__x')) { sulje(true); return; }
      var g = e.target.closest('.ar-growth__stone');
      if (g) avaa(g, false);
    });
    kasvu.addEventListener('keydown', function (e) {
      var g = e.target.closest('.ar-growth__stone');
      if (g && (e.key === 'Enter' || e.key === ' ')) { e.preventDefault(); avaa(g, true); }
      if (e.key === 'Escape') sulje(true);
    });
    document.addEventListener('click', function (e) {
      if (auki && !e.target.closest('.ar-stone-card') && !e.target.closest('.ar-growth__stone')) sulje(false);
    });
    window.addEventListener('resize', function () {                 /* uudelleen paikalleen, ei sulkemista (puhelimen osoitepalkki) */
      var g = auki && merkki(auki.id.replace('ar-stone-', ''));
      if (g) asemoi(g);
    });
  }

  /* Tietovirtakaavio: solmun päällä (tai napautettuna) sen koko reitti lähteestä sivulle korostuu,
     ja napautus avaa kortin: mistä data tulee, minne se menee ja milloin vaihe viimeksi ajettiin
     (suoraan julkisesta API:sta). Ilman JavaScriptiä kaavio on sama, vain ilman korostusta. */
  var virta = document.querySelector('.ar-flow[data-tv]');
  if (virta) {
    /* Linkit tietovirtakortissa vain sivuston omiin polkuihin: "/" + polku ilman skeemaa tai toista "/"-alkua
       (data-tv ja data-id tulevat palvelimelta, mutta DOMista luettua tekstiä ei käytetä linkkinä tarkistamatta). */
    function sisainen(p) {
      return typeof p === 'string' && /^\/(?![\/\\])[A-Za-z0-9._~\/-]*(\?[A-Za-z0-9._~=&%-]*)?$/.test(p) ? p : '';
    }
    var conf = {};
    try { conf = JSON.parse(virta.getAttribute('data-tv')) || {}; } catch (e) { conf = {}; }
    var t = conf.t || {};
    var svg = virta.querySelector('.ar-flow__svg');
    var kortti2 = document.getElementById('ar-flow-card');
    var solmut = {};
    virta.querySelectorAll('.ar-flow__node[data-id]').forEach(function (g) { solmut[g.getAttribute('data-id')] = g; });
    var reunat = [].slice.call(virta.querySelectorAll('.ar-flow__edge[data-a]'));
    var lukittu = null;
    var haut = {};

    var hae = function (url) {
      if (!haut[url]) {
        haut[url] = fetch(url, { headers: { Accept: 'application/json' }, credentials: 'omit' })
          .then(function (r) { return r.ok ? r.json() : null; })
          .catch(function () { return null; });
      }
      return haut[url];
    };
    var sitten = function (iso) {
      var ms = Date.now() - Date.parse(iso);
      if (!isFinite(ms)) return '';
      var min = Math.max(0, Math.round(ms / 60000));
      if (min < 1) return t.now || '';
      if (min < 60) return (t.min || '%d min').replace('%d', min);
      if (min < 1440) return (t.h || '%d h').replace('%d', Math.round(min / 60));
      return (t.d || '%d d').replace('%d', Math.round(min / 1440));
    };
    /* Reitti: kaikki, mistä solmu saa datansa (taaksepäin) ja minne se vie sen (eteenpäin) */
    var reitti = function (id) {
      var mukana = {}; mukana[id] = true;
      var kulje = function (alku, mista, mihin) {
        var jono = [alku], nahty = {}; nahty[alku] = true;
        while (jono.length) {
          var x = jono.shift();
          reunat.forEach(function (e) {
            if (e.getAttribute(mista) === x) {
              var y = e.getAttribute(mihin);
              e.classList.add('is-on');
              if (!nahty[y]) { nahty[y] = true; mukana[y] = true; jono.push(y); }
            }
          });
        }
      };
      reunat.forEach(function (e) { e.classList.remove('is-on'); });
      kulje(id, 'data-a', 'data-b');
      kulje(id, 'data-b', 'data-a');
      return mukana;
    };
    var korosta = function (id) {
      var mukana = reitti(id);
      svg.classList.add('is-focus');
      Object.keys(solmut).forEach(function (k) { solmut[k].classList.toggle('is-on', !!mukana[k]); });
    };
    var tyhjenna = function () {
      svg.classList.remove('is-focus');
      reunat.forEach(function (e) { e.classList.remove('is-on'); });
      Object.keys(solmut).forEach(function (k) { solmut[k].classList.remove('is-on'); });
    };
    var naapurit = function (id, mista, mihin) {
      var out = [];
      reunat.forEach(function (e) {
        if (e.getAttribute(mista) === id) {
          var g = solmut[e.getAttribute(mihin)];
          var nimi = g ? g.getAttribute('data-name') : e.getAttribute(mihin);
          if (out.indexOf(nimi) === -1) out.push(nimi);
        }
      });
      return out;
    };
    var el = function (tag, cls, teksti) {
      var x = document.createElement(tag);
      if (cls) x.className = cls;
      if (teksti !== undefined) x.textContent = teksti;
      return x;
    };
    var rivi = function (otsikko, arvo, cls) {
      var p = el('p', 'ar-flow-card__row' + (cls ? ' ' + cls : ''));
      p.appendChild(el('span', '', otsikko));
      var b = el('b', '', arvo);
      p.appendChild(b);
      kortti2.appendChild(p);
      return b;
    };
    var sijoita = function (g) {
      var r = g.querySelector('rect').getBoundingClientRect(), f = virta.getBoundingClientRect();
      var vasen = r.left + r.width / 2 - f.left - kortti2.offsetWidth / 2;
      kortti2.style.left = Math.max(8, Math.min(vasen, virta.clientWidth - kortti2.offsetWidth - 8)) + 'px';
      var ylos = r.bottom - f.top + 8;
      if (ylos + kortti2.offsetHeight > virta.clientHeight - 8 && r.top - f.top - kortti2.offsetHeight - 8 > 0) {
        ylos = r.top - f.top - kortti2.offsetHeight - 8;
      }
      kortti2.style.top = Math.round(ylos) + 'px';
    };
    var sulje2 = function (fokus) {
      if (!lukittu) return;
      var g = lukittu;
      lukittu = null;
      kortti2.hidden = true;
      g.setAttribute('aria-expanded', 'false');
      tyhjenna();
      if (fokus) g.focus();
    };
    var avaa2 = function (g, nappaimisto) {
      if (lukittu === g) { sulje2(nappaimisto); return; }
      if (lukittu) lukittu.setAttribute('aria-expanded', 'false');
      lukittu = g;
      g.setAttribute('aria-expanded', 'true');
      var id = g.getAttribute('data-id'), laji = g.getAttribute('data-kind');
      korosta(id);
      kortti2.textContent = '';
      var x = el('button', 'ar-flow-card__x', '\u00d7');
      x.type = 'button';
      x.setAttribute('aria-label', t.close || 'Close');
      kortti2.appendChild(x);
      kortti2.appendChild(el('span', 'ar-flow-card__kind ar-flow-card__kind--' + laji, (t.kinds || {})[laji] || ''));
      kortti2.appendChild(el('h4', '', g.getAttribute('data-name')));
      if (g.getAttribute('data-sub')) kortti2.appendChild(el('p', 'ar-flow-card__sub', g.getAttribute('data-sub')));
      var tulee = naapurit(id, 'data-b', 'data-a'), menee = naapurit(id, 'data-a', 'data-b');
      if (tulee.length) rivi(t.from || '', tulee.join(', '));
      if (menee.length) rivi(t.to || '', menee.join(', '));
      kortti2.setAttribute('aria-label', g.getAttribute('data-name'));
      /* Viimeisin ajo tilapaneelin datasta: taustatyö itse tai datatiedoston kirjoittaja */
      var tyo = laji === 'job' ? id : (laji === 'dat' ? (reunat.filter(function (e) { return e.getAttribute('data-b') === id; })[0] || { getAttribute: function () { return ''; } }).getAttribute('data-a') : '');
      if (tyo && conf.status) {
        var b = rivi(t.last || '', t.loading || '…', 'ar-flow-card__live');
        hae(conf.status).then(function (d) {
          var j = d && d.jobs ? d.jobs.filter(function (k) { return k.id === tyo; })[0] : null;
          if (!j || !j.last) { b.parentNode.remove(); sijoita(g); return; }
          b.textContent = sitten(j.last) + ' · ' + ((t.state || {})[j.state] || j.state);
          b.className = 'ar-flow-card__state--' + j.state;
          sijoita(g);
        });
      }
      var api = sisainen((conf.api || {})[id]);
      if (api) {
        var p = el('p', 'ar-flow-card__api');
        p.appendChild(el('span', '', (t.api || '') + ' '));
        var a = el('a', '', api);
        a.href = location.origin + api;
        p.appendChild(a);
        kortti2.appendChild(p);
        hae(api).then(function (d) {
          if (d && d.updated) { rivi(t.updated || '', sitten(d.updated)); sijoita(g); }
        });
      }
      var sivu = laji === 'page' ? sisainen(id) : null;
      if (sivu) {
        var a2 = el('a', 'ar-flow-card__open', (t.open || '') + ' \u2192');
        a2.href = location.origin + sivu;
        kortti2.appendChild(a2);
      }
      kortti2.hidden = false;
      sijoita(g);
      if (nappaimisto) x.focus();
      if (window.laskuri) window.laskuri('arkkitehtuuri_tietovirta');
    };

    virta.addEventListener('mouseover', function (e) {
      var g = e.target.closest('.ar-flow__node');
      if (g && !lukittu) korosta(g.getAttribute('data-id'));
    });
    virta.addEventListener('mouseout', function (e) {
      var g = e.target.closest('.ar-flow__node');
      if (g && !lukittu && !g.contains(e.relatedTarget)) tyhjenna();
    });
    virta.addEventListener('focusin', function (e) {
      var g = e.target.closest('.ar-flow__node');
      if (g && !lukittu) korosta(g.getAttribute('data-id'));
    });
    virta.addEventListener('focusout', function (e) {
      if (!lukittu && !virta.contains(e.relatedTarget)) tyhjenna();
    });
    virta.addEventListener('click', function (e) {
      if (e.target.closest('.ar-flow-card__x')) { sulje2(true); return; }
      var g = e.target.closest('.ar-flow__node');
      if (g) avaa2(g, false);
    });
    virta.addEventListener('keydown', function (e) {
      var g = e.target.closest('.ar-flow__node');
      if (g && (e.key === 'Enter' || e.key === ' ')) { e.preventDefault(); avaa2(g, true); }
      if (e.key === 'Escape') sulje2(true);
    });
    document.addEventListener('click', function (e) {
      if (lukittu && !e.target.closest('.ar-flow-card') && !e.target.closest('.ar-flow__node')) sulje2(false);
    });
    window.addEventListener('resize', function () { if (lukittu) sijoita(lukittu); });   /* puhelimen osoitepalkki muuttaa kokoa vierittäessä */
  }
})();
