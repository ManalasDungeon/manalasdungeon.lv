/* Pastkaršu ylläpito: poisto kysyy vahvistuksen (data-apstiprinat). */
document.querySelectorAll('form[data-apstiprinat]').forEach(function (f) {
  f.addEventListener('submit', function (e) { if (!window.confirm(f.dataset.apstiprinat)) e.preventDefault(); });
});
