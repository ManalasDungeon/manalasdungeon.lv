/* Etusivun kausikortti: näytetään kerran, kunnes kävijä sulkee sen.
 * Sulkeminen muistetaan selaimen tallennustilassa (localStorage, ei eväste).
 * Automaattiselaimille (testit) korttia ei näytetä, jottei se peitä painikkeita. */
(function () {
  'use strict';
  var el = document.getElementById('kartite');
  if (!el || navigator.webdriver) return;
  var key = 'kartite_' + (el.dataset.id || '');
  var nauha = document.getElementById('nauha');
  function naytaNauha(viive) {                 /* havunauha laskeutuu yläreunaan, kun kortti on suljettu */
    if (!nauha) return;
    nauha.hidden = false;
    setTimeout(function () { nauha.classList.add('on'); }, viive);
  }
  try { if (localStorage.getItem(key)) { el.remove(); naytaNauha(300); return; } } catch (e) { /* ei tallennustilaa: näytetään */ }

  /* Tervehdyksen kirjaimet omiin elementteihin porrastettua animaatiota varten */
  var i = 0;
  el.querySelectorAll('.kartite__rivi').forEach(function (rivi) {
    var teksti = rivi.textContent;
    rivi.textContent = '';
    Array.from(teksti).forEach(function (m) {
      var s = document.createElement('span');
      s.className = 'kartite__k';
      s.style.setProperty('--i', i++);
      s.textContent = m;
      rivi.appendChild(s);
    });
  });

  /* Sisällön oikea reuna = linkkiruudukko (tietokoneella pääkortin oikealla puolella) */
  var card = document.querySelector('.links') || document.querySelector('.card');
  var html = document.documentElement;
  /* Oikea reuna ilman transformia: aloitusnäkymän jälkeen ruudut ovat vielä nousemassa paikalleen,
     mutta kausikortti liukuu samaan aikaan suoraan lopulliseen paikkaansa. */
  function lopullinen(n) {
    var x = 0, w = n.offsetWidth;
    for (var e = n; e; e = e.offsetParent) x += e.offsetLeft;
    return { right: x - window.scrollX + w };
  }
  function sijoita() {
    /* Aloitusnäkymässä (html.intro) kortti on piilossa: kausikortti oikealle puoliskolle, nimi vasemmalle */
    var intro = html.classList.contains('intro');
    var r = intro ? { right: window.innerWidth * 0.52 } : (card ? lopullinen(card) : { right: 0 });
    var vapaa = window.innerWidth - r.right;
    if (vapaa < 320) {                        /* puhelin / kapea ikkuna */
      el.classList.add('kartite--m');
      el.style.left = el.style.top = el.style.width = '';
      html.classList.remove('intro-rinnalla');
      html.classList.toggle('intro-ylos', intro);   /* puhelimella kortti alakulmassa: nimi hieman ylemmäs */
      return;
    }
    html.classList.toggle('intro-rinnalla', intro);
    html.classList.remove('intro-ylos');
    el.classList.remove('kartite--m');
    var h = Math.min(window.innerHeight * 0.8, (vapaa - 80) * 1.5, 780);
    var w = h / 1.5;
    el.style.width = w + 'px';
    el.style.left = (r.right + (vapaa - w) / 2) + 'px';
    el.style.top = ((window.innerHeight - h) / 2) + 'px';
  }

  function sulje() {
    try { localStorage.setItem(key, '1'); } catch (e) { /* ei tallennustilaa */ }
    html.classList.remove('intro-rinnalla', 'intro-ylos');   /* nimi palaa keskelle */
    el.classList.remove('on');
    el.classList.add('pois');
    setTimeout(function () { el.remove(); }, 500);
    naytaNauha(350);
    window.removeEventListener('resize', sijoita);
    document.removeEventListener('keydown', esc);
  }
  function esc(e) { if (e.key === 'Escape') sulje(); }

  sijoita();
  el.hidden = false;
  window.addEventListener('resize', sijoita);
  el.addEventListener('click', sulje);
  document.addEventListener('keydown', esc);
  setTimeout(function () { el.classList.add('on'); }, 900);   /* kortti leijuu esiin hetken päästä */
})();
