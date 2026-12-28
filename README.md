# Manalas Dungeon — manalasdungeon.lv

[![Testit](https://github.com/ManalasDungeon/manalasdungeon.lv/actions/workflows/testit.yml/badge.svg)](https://github.com/ManalasDungeon/manalasdungeon.lv/actions/workflows/testit.yml)
[![Status](https://img.shields.io/endpoint?url=https%3A%2F%2Fmanalasdungeon.lv%2Fmerkki.php%3Fm%3Dstatus)](https://manalasdungeon.lv/statuss)
[![Uptime](https://img.shields.io/endpoint?url=https%3A%2F%2Fmanalasdungeon.lv%2Fmerkki.php%3Fm%3Duptime)](https://manalasdungeon.lv/statuss)
[![Tests](https://img.shields.io/endpoint?url=https%3A%2F%2Fmanalasdungeon.lv%2Fmerkki.php%3Fm%3Dtests)](https://github.com/ManalasDungeon/manalasdungeon.lv/actions/workflows/testit.yml)
[![Security](https://img.shields.io/endpoint?url=https%3A%2F%2Fmanalasdungeon.lv%2Fmerkki.php%3Fm%3Dsecurity)](https://manalasdungeon.lv/statuss)
[![Lighthouse](https://img.shields.io/endpoint?url=https%3A%2F%2Fmanalasdungeon.lv%2Fmerkki.php%3Fm%3Dlighthouse)](https://pagespeed.web.dev/analysis?url=https%3A%2F%2Fmanalasdungeon.lv%2F)
[![Response](https://img.shields.io/endpoint?url=https%3A%2F%2Fmanalasdungeon.lv%2Fmerkki.php%3Fm%3Dresponse)](https://manalasdungeon.lv/statuss)

<sub>The badges are live: cron jobs on the server write the measurements as JSON, and [`merkki.php`](merkki.php) serves them in the shields.io endpoint format.</sub>

A trilingual personal website with **passwordless administration (WebAuthn / FIDO2 passkeys)**, built from scratch with **PHP 8.4 and MySQL** — no CMS, no framework.

**Live:** [manalasdungeon.lv](https://manalasdungeon.lv) · **Live status:** [manalasdungeon.lv/statuss](https://manalasdungeon.lv/statuss) · **API:** [manalasdungeon.lv/api](https://manalasdungeon.lv/api?lang=en) · **Portfolio:** [manalasdungeon.lv/portfolio](https://manalasdungeon.lv/portfolio?lang=en) · **Case studies:** [status dashboard](https://manalasdungeon.lv/portfolio/statuss?lang=en), [passkeys from scratch](https://manalasdungeon.lv/portfolio/passkey?lang=en), [photo gallery](https://manalasdungeon.lv/portfolio/galerija?lang=en) · **Links:** [manalasdungeon.lv/linkit](https://manalasdungeon.lv/linkit)

> 🇱🇻 **Latviski:** Trīsvalodu (latviešu, angļu, somu) personīga vietne ar bezparoles administrēšanu (passkey, WebAuthn / FIDO2). Izstrādāta no nulles ar PHP 8.4 un MySQL bez satura pārvaldības sistēmas.
>
> 🇫🇮 **Suomeksi:** Kolmikielinen (latvia, englanti, suomi) henkilökohtainen sivusto, jonka ylläpito toimii ilman salasanoja (passkey, WebAuthn / FIDO2). Rakennettu alusta asti PHP 8.4:llä ja MySQL:llä ilman julkaisujärjestelmää.

> **December 2026:** the personal pages — the Vitrupe beach site, the Vidzeme guide and its living map, yoga and pranayama, the news and travel blogs, the RSS feed and the guestbook — moved to their own site, [manāsvietās.lv](https://xn--mansviets-7bbf.lv/) ([repository](https://github.com/ManalasDungeon/manasvietas.lv)). This site is now the professional one: portfolio, CV, architecture, API, status and chronicle. The old addresses redirect permanently (301) to the same paths on the new site; the database, the weather data, the post editor and guestbook moderation stay here, behind the passkey.

---

## Highlights

- **Passwordless admin** — admin pages open only on a registered device with a fingerprint, face, device PIN or security key. The server side is plain PHP with no external libraries: CBOR decoding, COSE → PEM key conversion and ES256 / RS256 signature verification with OpenSSL.
- **Three languages on every page** — Latvian (default), English and Finnish, with `hreflang`, canonical URLs, Open Graph and a multilingual sitemap built from the database.
- **Security by design** — follows the OWASP Top 10: prepared statements, output escaping, CSRF tokens, an enforced Content-Security-Policy with nonces, HTTPS with HSTS, safe uploads.
- **Privacy by default** — no tracking and no cookie banner: a home-made counter replaces Google Analytics and stores only the page, day and language (no cookies, IP addresses or identifiers). Fonts are self-hosted, so visitor IPs don’t reach Google either.
- **Live quality panel on the portfolio** — 30-day uptime from UptimeRobot, the latest CI run with its real test counts (each job records them as a GitHub annotation, so the numbers on the pages are never edited by hand), Google Lighthouse scores and the MDN HTTP Observatory grade, refreshed by a small Python cron job (`scripts/laatu.py`).
- **Project growth chart on the architecture page** — `scripts/kasvu.py` reads the git history during every cPanel deploy (`git log --numstat`) and the page draws lines of code by language, commits per day and milestones as an inline SVG.
- **Data-flow diagram generated from the code** — on every deploy `scripts/tietovirta.py` reads the background jobs (the hosts they call, the JSON files they write) and the PHP pages that read those files, and the architecture page draws source → job → JSON → page as an animated inline SVG.
- **Public JSON API** (`/api/v1`) — read-only endpoints for the site status, quality, Core Web Vitals, Vitrupe and Vidzeme weather and news, described in OpenAPI 3.1 (`/api/v1/openapi.json`). No key, CORS open, ETag + 304, errors as RFC 9457 problem+json. The documentation page [`/api`](https://manalasdungeon.lv/api?lang=en) is generated from the same description and lets you try every request in the browser.
- **Generated share images** — `includes/jakokuva.php` draws a 1200 × 630 Open Graph card (PHP GD + FreeType, subsetted OFL fonts in `fonts/og/`). Page cards are drawn ahead into `og/` by `php scripts/jakokuvat.php` and served through `raw.githubusercontent.com`, because LinkedIn's image fetcher never reached the shared host (a PHPUnit test fails if a card is missing or out of date); news posts without their own photo get a card from `og.php` on first request. LinkedIn, Facebook and X show a designed card instead of a cropped background photo.
- **Live status page** (`/statuss`) — a Glances-style dashboard: `scripts/tila.py` runs every 5 minutes, reads the account's own CPU and memory use (CloudLinux LVE) and the shared server's load, measures the home page response time, counts traffic from the access log (people vs. bots, no IP addresses stored) and checks every background job. A security panel shows the HTTPS certificate's remaining days, the security headers of the live response, the MDN Observatory grade, the latest OWASP ZAP and CodeQL results and the security.txt expiry. PHP renders it and the page refreshes itself every minute. Signed in with a passkey, the same page also shows cPanel resource limits, the web PHP version against the latest php.net release, folder sizes, PHP errors, backups and top 404s from a JSON file kept outside the web root.
- **Page transitions** — cross-document View Transitions in plain CSS (`siirtymat.css`): pages and language switches cross-fade, and a case-study card glides into the heading of its own page. **Northern lights** become their own particle style on the front page when NOAA's current planetary Kp index is 5− or more at night under a clear enough sky (`?revontulet` previews it); the sky panels and the map that also show them moved to manāsvietās.lv.
- **Particle landscape on the front page** — one canvas layer (`hiukkaset.js`, no library) whose style the server picks from the real weather and time of day at Vitrupe (`includes/hiukkaset.php`): snow, rain, fog, stardust with shooting stars, fireflies on summer nights, glinting ice crystals on frosty days or drifting motes of light, carried in the direction the wind is blowing on the coast. The mouse stirs the particles (they swerve and swirl around the pointer), a click or tap sends a ring through them, and in the Flow theme they breathe with the page. Pre-rendered sprites, density by screen area, paused in hidden tabs and thinned out automatically on slow devices.
- **Living map of Vidzeme, weather charts and the living sky** — built here and moved with the personal pages to [manāsvietās.lv](https://xn--mansviets-7bbf.lv/karte) in December 2026; the weather data they show is still fetched here by `scripts/laika_dati.py` and served by the API.
- **Manalas Dungeon emblem** — a small identity mark (`includes/tunnus.php`, `tunnus.css`, `tunnus.js`): the Auseklis star, with an M at its centre and a thin ring. It breathes in the site's 11-second rhythm (the same as the Flow theme and the yoga lotus), tilts gently towards the pointer while its light follows, and spins once when tapped. On the home page it first draws itself — ring, star, M, then a brief glow — before it starts to breathe. It sits in the home-page card, as a small mark in the page footers, and as the zero of “4✶4” on the 404 page, where it turns to look at the pointer like a compass needle and searches slowly when the mouse rests. Drawn in `currentColor`, so each page's own palette carries it. The same mark is the site's favicon (SVG, ICO with a simplified 16 px star, touch icon and web manifest).
- **Dungeon Command Center** — press Ctrl+K (⌘K, or `/`) on any page, or tap the small search button on a phone, to open a command palette in a native `<dialog>` (focus trapped and restored, combobox + listbox with `aria-activedescendant`, results announced). It searches a PHP-generated JSON index (`komennot.php`, cached) of pages, portfolio case studies and actions in all three languages at once — diacritics are ignored, so “cesis” finds Cēsis and “weather”, “laiks” or “sää” all find the same action. Actions open small live views from the public API: current weather at Vitrupe and the Vidzeme towns, site status with test results and uptime, the latest news; others switch the language, preview a particle style or the northern lights, copy the page link or open the GitHub repository. It also knows where it is: each page can register its own actions under “On this page” (on the map: jump the time slider to tomorrow noon or yesterday, play the hours, show or hide layers, open any point's card; in the chronicle: filter by category or jump to an entry), and every visible section heading becomes a jump target that moves focus there.
- **Chronicle** (`/hronika`, `/chronicle` redirects) — the site's history as an old parchment chronicle that writes itself: milestones are recognised from the git history at every deploy (`scripts/kasvu.py`), so a new feature appears with its date and a link to its commit as soon as it is published. Month chapters with Roman-numeral seals, drop capitals and category seals (foundations, security, quality, data, design) that also filter the timeline; an ink line grows as you scroll and entries fade in. A “Today” panel counts up the live numbers — days since the site moved in (April 2026), automated tests passing, commits, lines of code and 30-day uptime — and the latest changes are listed below.
- **Live data as interactive charts** — hand-drawn SVG from PHP, no chart library: a data-flow diagram on the architecture page that highlights a node's whole route and shows its latest run from `/api/v1/status`, and clickable milestones on the git growth chart.
- **Core Web Vitals from real visitors** — `analytics.js` measures LCP, INP, CLS and TTFB with the browser's own `PerformanceObserver` APIs (no library, no cookies) and sends them once with `sendBeacon` when the visitor leaves the page. `vitals.php` accepts same-origin requests only, ignores bots and unknown pages, rejects impossible values and stores only the page, “phone” or “desktop” and the four numbers. The status page and `/api/v1/vitals` show the 75th percentile over 28 days, good / needs-improvement / poor shares, phone and desktop separately and the most visited pages.
- **PHP error-log watcher** — `scripts/virhevahti.py` reads only the new lines of the server's PHP error logs every hour, groups identical errors and sends one email; the same error is repeated at most once a day.
- **Photo gallery** — a lightweight PHP gallery without a database: WebP thumbnails, EXIF rotation, Google Takeout import with duplicate detection. Location (rounded to ~100 m) and camera are kept for the owner only; public images are stripped of EXIF and GPS. Admin uses the same passkey sign-in as the rest of the site.
- **Tested on every push** — 369 automated browser tests (Playwright) run in GitHub Actions: 29 pages in three languages at desktop and phone sizes, PHP/JS errors, links, forms, CSP violations, accessibility (axe-core, WCAG 2.1 AA) and layout stability (every page loaded on an empty cache with slow fonts and images, scrolled to the end, must stay under CLS 0.1) the interactive charts (milestone cards, data-flow highlighting, weather charts by pointer and keyboard) and page-to-page view transitions. Locally the same suite also compares screenshots pixel by pixel. Plus 22 gallery tests (EXIF/GPS parsing, Takeout import, GPS stripping), 135 PHPUnit unit tests (passkey cryptography with a real key pair and every rejection reason, the visitor counter, Web Vitals percentiles, share images, weather charts, the day/night sky, news URLs), 112 Python unit tests for the cron jobs, PHPStan at level 6, browser tests with a virtual FIDO2 authenticator, and an OWASP ZAP baseline scan of a copy of the site running in Apache (`.htaccess` included).
- **Responsive** — mobile first; works on phones, tablets and desktops.

## Pages

| Page | File | What it is |
| --- | --- | --- |
| Home | `index.php` | Entry page with links, language picker, a “new post” badge and a **Comment** button |
| Feedback | `palaute.php` → `/palaute` | Private feedback sent straight to email (pop-up on the home page; also a standalone page without JavaScript) |
| Portfolio | `portfolio.php` → `/portfolio` | Public case study of this project |
| CV | `cv.php` → `/cv` | Résumé in three languages; prints to A4, PDFs in `pdf/` (made with `tests/cv_pdf.js`) |
| Architecture | `arhitektura.php` → `/arhitektura` | Animated public architecture overview |
| Privacy | `privatums.php` → `/privatums` | Privacy policy with a cookie-choice switch |
| Sitemap | `sitemap.php` → `/sitemap.xml` | Every page and case study in three languages |
| Not found | `404.php` | Custom trilingual 404 page (`ErrorDocument`) |
| Links | `linkit.php` → `/linkit` | Link-in-bio page with QR code |
| Moved pages | `.htaccess`, `vitrupe/.htaccess` | News, travel blog, guestbook, RSS, Vidzeme, map, yoga, pranayama and Vitrupe → 301 to the same path on [manāsvietās.lv](https://xn--mansviets-7bbf.lv/) (`vitrupe/data/` stays: the weather files) |
| Admin | `blogi_admin.php`, `viesu_admin.php` | Post editor and guestbook moderation for manāsvietās.lv (same database) — passkey only |
| Devices | `passkey/` | Passkey sign-in and device management |

## Tech stack

| Area | Used |
| --- | --- |
| Server | PHP 8.4, MySQL / MariaDB, LiteSpeed (Apache-compatible `.htaccess`), cPanel shared hosting |
| Front end | HTML5, CSS3 (custom properties, grid, masks, `background-clip: text`), vanilla JavaScript |
| Authentication | WebAuthn / FIDO2 passkeys, PHP sessions, OpenSSL |
| Images | Python + Pillow (resizing, WebP, duotone tints, line art → transparent PNG, Open Graph images) |
| Fonts | Self-hosted variable WOFF2 (Fontsource, OFL), latin + latin-ext subsets via `unicode-range` |
| Testing | Playwright page tests with axe-core and pixelmatch, GitHub Actions with a MariaDB service; PHPUnit 13 and PHPStan 2 in `tests/php/`; Python `unittest` for the weather fetcher (Vitrupe, four Vidzeme towns, river levels, beach-day index, northern-lights watch), the GitHub activity fetcher, the quality panel, the growth chart, the data-flow diagram, the error-log watcher and the site monitor in `tests/python/`; OWASP ZAP in Docker (`tests/zap/`); Chromium’s virtual WebAuthn authenticator |
| Statistics | Own cookie-free counter: `analytics.js` → `laskuri.php` → table `statistika` (page, day, language, count); admin view `tilastot.php`. Web Vitals: `analytics.js` → `vitals.php` → table `web_vitals` |

## Security

| Threat | Protection |
| --- | --- |
| Stolen or phished passwords | No passwords at all: passkeys are bound to the domain (`rp_id`), user verification is required, and the signature counter is checked |
| SQL injection | Every query uses PDO prepared statements |
| XSS | All output is escaped with `htmlspecialchars()`; links in text are created only after escaping; image filenames are whitelisted |
| CSRF | Every admin action, including sign-out, requires a one-time token |
| Session hijacking | Session expires after 30 min idle and 8 h at most; secure cookies |
| Plain-text traffic | `.htaccess` redirects everything to one canonical HTTPS address (no `www`) |
| Malicious uploads | File type checked from content, size limited, PHP execution disabled in the upload folder |
| Guestbook spam | Moderation, hidden honeypot field, per-IP time limit (stored as a hash) |
| Feedback form abuse | CSRF token, honeypot, time trap (under 3 s = bot), limits per IP (1 / min, 5 / day) and site-wide (40 / day); the limit file lives outside the web root and stores only IP hashes |
| Email header injection | Name and email are stripped of line breaks and RFC 2047-encoded; the email is validated with `filter_var` |
| Image hotlinking | Blocked for other sites; social-media preview bots, share images and direct requests are allowed |
| Injected scripts | Enforced Content-Security-Policy: scripts only from the site itself, inline scripts need a per-request nonce; violations are reported to a size- and rate-limited log outside the web root |
| Framing (clickjacking) | `X-Frame-Options: SAMEORIGIN`, plus `nosniff`, `Referrer-Policy` and `Permissions-Policy` |
| Connection downgrade | HSTS for one year, so browsers use HTTPS even on the first request |
| Visitor tracking | No tracking: the counter stores no IP address, browser data or identifier; bots and automated browsers are ignored; only real page paths are counted and new rows are capped per day; form IP addresses are stored only as hashes |

### How the passkey sign-in works

1. **Register** — the server sends a random challenge; the device creates a key pair and returns the public key (CBOR / COSE). The server converts it to PEM and stores it in `admin_passkeys`, looked up by a SHA-256 hash of the credential ID.
2. **Sign in** — the server sends a new challenge; the device signs it after a fingerprint, face or PIN. The server verifies the signature with the stored public key, checks the origin, `rp_id`, the user-verification flag and the signature counter.
3. **First device** — a one-time setup token works only while no device is registered. After that, new devices are added from the device page while signed in.

`passkey/guard.php` protects the admin pages: one `require` line at the top of a page is enough.

## Architecture notes

- **Languages:** each page holds its texts in a PHP array (`$TT['lv' | 'en' | 'fi']`). The language comes from `?lang=` (default Latvian).
- **One table, two blogs:** news and travel posts share the `zinas` table; the `kategorija` column decides where a post appears. Images are placed in the text with a `[kuva:filename.jpg]` shortcode. The blogs themselves are shown on manāsvietās.lv, which reads this site's database settings from the same hosting account.
- **Clean URLs:** every public page has an address without `.php` (`/cv`, `/portfolio`, `/linkit` …). `.htaccess` opens the PHP file internally and redirects old `cv.php` links to `/cv` with a 301 — only for GET/HEAD, so form posts to `palaute.php` are never lost in a redirect. The same page list is in `CLEAN_PAGES` (`includes/bootstrap.php`), which `page_url()` uses for canonical and hreflang links, and in the test router.
- **Cache busting:** CSS, JS and images are linked with `?v=<file modification time>`, so browsers can cache them for a year and still get updates at once.
- **Feedback pop-up:** a native `<dialog>` sized to its content. The CSRF token is fetched only when the dialog opens (`palaute.php?token=1`), so the home page sets no cookies for ordinary visitors. The form is sent with `fetch` and gets JSON back; without JavaScript the same form works as a normal page. The texts for all three languages are in `palaute_tekstit.php`.
- **Data-driven pages:** links, timelines and cards are PHP arrays rendered in loops, so adding content is one line of code.
- **Shared bootstrap:** every page first loads `includes/bootstrap.php` — language selection, `h()`, `asset()`, `page_url()`, the `<head>` helpers (hreflang, fonts, analytics) and the security headers live in one place.
- **Statistics without cookies:** `analytics.js` sends only the page path and language with `navigator.sendBeacon` to `laskuri.php`, which accepts same-origin requests only, ignores bots, maps paths to known pages (`/cv.php` → `/cv`) and increments a daily counter. Named events (`window.laskuri('link_click', 'github')`) work the same way. The table is created automatically, rows older than two years are pruned, and `tilastot.php` (behind the passkey) shows daily views, top pages, languages and events. On the first visit it also removes the old Google Analytics cookies and consent choice.
- **Backups:** a CLI-only script in the home folder (outside the web root) dumps the database every week via cron and keeps the latest eight gzipped copies.
- **Monitoring from outside the server:** a scheduled GitHub Actions job (`scripts/valvonta.py`, standard library only) checks every 30 minutes that the pages answer in the right language without PHP errors, the database-backed pages work (on both sites), the Vitrupe and Vidzeme weather data is fresh, the HTTPS certificates of both sites are not about to expire and `security.txt` is still valid. A failed run sends an email, so a crashed server cannot silence its own alarm.

## Project structure

```
/
├── index.php, manala.css          Home page
├── palaute.php                    Feedback endpoint + no-JS page
├── palaute_tekstit.php            Feedback texts (lv / en / fi)
├── palaute.css, palaute.js        Comment button and pop-up
├── blogi_admin.php                Post editor for manāsvietās.lv (passkey)
├── viesu_admin.php                Guestbook moderation (passkey)
├── portfolio.php, portfolio.css   Case study
├── linkit.php, linkit.css         Links page
├── arhitektura.php/.css/.js       Architecture overview
├── privatums.php, privatums.css   Privacy policy + cookie switch
├── analytics.js, laskuri.php      Cookie-free counter (browser → server)
├── vitals.php                     Core Web Vitals from real visitors (browser → server)
├── tilastot.php                   Statistics view (behind the passkey)
├── 404.php, 404.css               Custom 404 page
├── csp-raportti.php               CSP violation reports → log outside the web root
├── includes/bootstrap.php         Shared helpers and security headers
├── includes/zinas.php             News post URLs, text rendering, excerpts, month names
├── includes/henkilo.php           schema.org Person (JSON-LD) for home, CV and portfolio
├── fonts.css, fonts/              Self-hosted fonts + OFL licences
├── varmuuskopio/                  Weekly DB backup script (goes OUTSIDE public_html)
├── tests/                         Automated tests (not uploaded to the server)
├── .github/workflows/testit.yml   Runs the tests on every push
├── passkey/                       WebAuthn sign-in
│   ├── lib.php                    CBOR, COSE → PEM, signature checks
│   ├── api.php                    Register / sign-in endpoints (JSON)
│   ├── guard.php                  Protects admin pages
│   ├── login.php, manage.php      Sign-in and device pages
│   ├── passkey.js, passkey.css
│   ├── schema.sql                 admin_passkeys table
│   └── config.example.php         Settings template
├── vitrupe/.htaccess               301 to manāsvietās.lv/vitrupe/ (data/ = weather files)
├── images/                        Images, Open Graph images, QR code
├── blogi_taulu.sql                zinas table
├── celojums_taulu.sql             Adds the category column
├── db_config.example.php          Database connection template
├── mail_config.example.php        Admin email address template (real file stays on the server)
├── sitemap.php, robots.txt
└── .htaccess                      HTTPS, clean URLs, caching, hotlink protection
```

## Running it locally

Requirements: PHP 8.4 with the `pdo_mysql` and `openssl` extensions, and MySQL or MariaDB.

```bash
# 1. Database
mysql -u root -p -e "CREATE DATABASE manalas CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
mysql -u root -p manalas < blogi_taulu.sql
mysql -u root -p manalas < celojums_taulu.sql
mysql -u root -p manalas < passkey/schema.sql

# 2. Settings (these files are not in the repository)
cp db_config.example.php db_config.php            # fill in the database details
cp mail_config.example.php mail_config.php        # admin email for feedback and guestbook alerts
cp passkey/config.example.php passkey/config.php  # set rp_id, origins and a setup token

# 3. Start
php -S localhost:8000
```

Passkeys need a secure context: browsers allow them on `https://` and on `http://localhost`. For local testing set `rp_id` to `localhost` and `origins` to `http://localhost:8000` in `passkey/config.php`.

## Tests

```bash
cd tests
npm install
npx playwright install chromium
npm test            # full run, including screenshot comparison
npm run test:quick  # without screenshot comparison (as in GitHub Actions)
```

The tests copy the site to a temporary folder and use their own MariaDB/MySQL test database (`manalas_test`) and test configs from `tests/fixtures/` — they never touch the real site, database or secrets. See [`tests/README.md`](tests/README.md).

PHP unit tests and static analysis need no database or browser:

```bash
cd tests/php
composer install
vendor/bin/phpunit             # 135 tests
vendor/bin/phpstan analyse     # level 6
```

## Deployment

The site runs on shared cPanel hosting (LiteSpeed, PHP 8.4). Files are uploaded to the web root; the root `.htaccess` handles HTTPS, clean URLs, caching, gzip and hotlink protection. The Vitrupe site has its own `.htaccess` in `vitrupe/`, because rewrite rules in a subfolder do not inherit from the parent.

**Deploying from GitHub (cPanel Git Version Control):** the repository is cloned to `~/repositories/manalasdungeon.lv`. *Update from Remote* fetches the latest commit and *Deploy HEAD Commit* runs `.cpanel.yml`, which copies the site files to `public_html` with `rsync` — without deleting anything, so server-only files (`db_config.php`, `mail_config.php`, `passkey/config.php`, uploaded images) stay in place. Tests, GitHub settings, SQL scripts, docs and `kirjasto/` are not copied to the web root, and the backup script goes to `~/varmuuskopio/`.

**Never commit or upload to a public place:** `db_config.php`, `mail_config.php`, `passkey/config.php` (setup token) or diagnostic scripts. See `.gitignore`.

## Author

**Marko Nakari** — software developer (PHP / MySQL, JavaScript, C#, Kotlin, Python)

[LinkedIn](https://www.linkedin.com/in/manalainen) · [GitHub](https://github.com/ManalasDungeon) · marko.nakari(at)inbox.lv

## License

- **Source code:** [MIT License](LICENSE) — feel free to reuse the passkey implementation, tests and other code.
- **Content:** the site’s texts, photos and images are © Marko Nakari, all rights reserved, unless otherwise noted.
  They are not covered by the MIT License.
- **Fonts** in `fonts/` are under their own licences (SIL Open Font License), see `fonts/licenses/`.

Security issues: see [SECURITY.md](SECURITY.md).
