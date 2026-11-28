// Tekee CV-sivusta PDF:t kolmella kielellä (pdf/Marko_Nakari_CV_LV.pdf jne.).
// Käyttö: käynnistä sivusto paikallisesti (php -S 127.0.0.1:8095 tests/fixtures/router.php)
//         ja aja:  node tests/cv_pdf.js [osoite]     — oletus http://127.0.0.1:8095
// Aja uudelleen aina, kun cv.php:n sisältö muuttuu.
const { chromium } = require('playwright');
const path = require('path');
const fs = require('fs');

const BASE = process.argv[2] || 'http://127.0.0.1:8095';
const OUT = path.join(__dirname, '..', 'pdf');

(async () => {
  fs.mkdirSync(OUT, { recursive: true });
  const browser = await chromium.launch();
  const ctx = await browser.newContext();
  // Ei suostumusikkunaa eikä ulkoisia pyyntöjä PDF:ään
  await ctx.addInitScript(() => { try { localStorage.setItem('md_consent', JSON.stringify({ c: 'no', t: Date.now() })); } catch (e) {} });
  await ctx.route(/^https?:\/\/(?!127\.0\.0\.1|localhost)/, r => r.fulfill({ status: 204, body: '' }));
  for (const lang of ['lv', 'en', 'fi']) {
    const page = await ctx.newPage();
    await page.goto(`${BASE}/cv${lang === 'lv' ? '' : '?lang=' + lang}`, { waitUntil: 'networkidle' });
    await page.evaluate(() => document.fonts.ready);
    await page.evaluate(() => document.querySelectorAll('.md-consent').forEach(e => e.remove()));
    const file = path.join(OUT, `Marko_Nakari_CV_${lang.toUpperCase()}.pdf`);
    await page.pdf({ path: file, format: 'A4', printBackground: true, preferCSSPageSize: true });
    console.log(file, Math.round(fs.statSync(file).size / 1024) + ' kt');
    await page.close();
  }
  await browser.close();
})();
