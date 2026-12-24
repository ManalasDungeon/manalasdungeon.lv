/* Etusivun alapalkin kello (index.php #date_time; main.js käynnistää sivun latauduttua).
   Päivämäärä ja kellonaika kävijän omassa ajassa sivun kielellä (lv / en / fi); päivittyy sekunnin välein. */
function date_time(id) {
    const element = document.getElementById(id);
    if (!element) return;

    const kieli = { lv: 'lv-LV', en: 'en-GB', fi: 'fi-FI' }[document.documentElement.lang] || 'lv-LV';
    const formatter = new Intl.DateTimeFormat(kieli, {
        weekday: 'long',
        day: 'numeric',
        month: 'long',
        year: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
        second: '2-digit',
        hour12: false
    });

    (function paivita() {
        element.textContent = formatter.format(new Date());
        setTimeout(paivita, 1000 - (Date.now() % 1000));   // seuraavan täyden sekunnin kohdalla
    })();
}
