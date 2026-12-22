// PurgeCSS-asetukset Vitrupen Bootstrap-rajaukseen (scripts/vitrupe_bootstrap.sh).
module.exports = {
  content: ['vitrupe/*.php', 'vitrupe/partials/*.php', 'vitrupe/js/*.js', 'vitrupe/lang/*'],
  css: ['vitrupe/css/bootstrap-5.3.3.min.css'],
  // Bootstrapin JS lisää nämä ajossa (collapse, dropdown + Popper)
  safelist: {
    standard: ['show', 'showing', 'hiding', 'collapsing', 'collapse', 'collapse-horizontal', 'fade',
               'dropup', 'dropend', 'dropstart', 'dropup-center', 'dropdown-center'],
    greedy: [/data-bs-popper/, /^dropdown-menu-/],
  },
  variables: true,     // käyttämättömät --bs-muuttujat pois
};
