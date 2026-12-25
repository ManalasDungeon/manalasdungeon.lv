/* Etusivun aloitusnäkymä: linkkikortti liukuu esiin vasemmalta ensimmäisestä napautuksesta, klikkauksesta
 * tai näppäimestä, tai kun fokus tulee korttiin (Tab, ohituslinkki, komentokeskuksen hyppy). Kortti jää auki,
 * ja sessionStorage 'md-intro' muistaa avauksen istunnon loppuun (index.php:n <head>-skripti lukee sen).
 * <head>-skripti lisää html.intro-luokan ennen piirtoa; ilman JavaScriptiä sivu näkyy heti kokonaan. */
(function () {
  'use strict';
  var html = document.documentElement;
  if (!html.classList.contains('intro')) return;
  var main = document.getElementById('sisalto');

  /* tapa: klikkaus / napautus / nappain / fokus → oma laskuri (analytics.js; ei evästeitä eikä kävijätietoja) */
  function avaa(tapa) {
    if (!html.classList.contains('intro')) return;
    if (window.laskuri) window.laskuri('aloitusnakyma', typeof tapa === 'string' ? tapa : 'fokus');
    html.classList.add('intro-auki');
    try { sessionStorage.setItem('md-intro', '1'); } catch (e) { /* ei tallennustilaa: näkymä tulee joka latauksella */ }
    html.classList.remove('intro', 'intro-rinnalla', 'intro-ylos');
    document.removeEventListener('pointerdown', osoitin, true);
    document.removeEventListener('keydown', nappain, true);
    if (main) main.removeEventListener('focusin', avaa);
    /* Kausikortti siirtyy kortin oikealle puolelle (kartite.js laskee paikan resize-tapahtumasta) */
    setTimeout(function () { window.dispatchEvent(new Event('resize')); }, 60);
  }
  /* Avaava napautus ei saa jatkua klikkauksena: linkkiruudut ovat jo lopullisilla paikoillaan (vain näkymättöminä),
     joten sama klikkaus avaisi muuten ruudun alla olevan linkin. */
  function nielaiseKlikkaus() {
    function pois(ev) { ev.preventDefault(); ev.stopPropagation(); document.removeEventListener('click', pois, true); }
    document.addEventListener('click', pois, true);
    setTimeout(function () { document.removeEventListener('click', pois, true); }, 800);
  }
  function osoitin(e) {
    /* Linkit, painikkeet ja kausikortti hoitavat itse omat napautuksensa (kielivalitsin, jooga, haku) */
    if (e.button > 0 || (e.target.closest && e.target.closest('a, button:not(.tunnus), input, textarea, select, dialog, .kartite'))) return;
    nielaiseKlikkaus();
    avaa(e.pointerType === 'touch' || e.pointerType === 'pen' ? 'napautus' : 'klikkaus');
  }
  function nappain(e) {
    if (e.ctrlKey || e.metaKey || e.altKey || e.key === 'Escape' || e.key === '/' || e.key === 'Shift') return;
    /* Komentokeskuksen hakukenttään kirjoittaminen ei avaa korttia taustalla */
    if (e.target.closest && e.target.closest('dialog, input, textarea, select, [contenteditable]')) return;
    avaa('nappain');
  }
  document.addEventListener('pointerdown', osoitin, true);
  document.addEventListener('keydown', nappain, true);
  if (main) main.addEventListener('focusin', avaa);
  window.kotiIntroAvaa = avaa;   /* testit ja komentokeskus */
})();
