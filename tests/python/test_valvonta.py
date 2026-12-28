"""Yksikkötestit: scripts/valvonta.py (sivuston valvonta). Vain vakiokirjasto, ei verkkoa ulos.

Aja:  python3 -m unittest discover -s tests/python -v
"""
import http.server
import importlib.util
import os
import threading
import unittest
from datetime import datetime, timedelta, timezone
from pathlib import Path
from unittest import mock

SKRIPTI = Path(__file__).resolve().parents[2] / "scripts" / "valvonta.py"
spec = importlib.util.spec_from_file_location("valvonta", SKRIPTI)
va = importlib.util.module_from_spec(spec)
spec.loader.exec_module(va)

NYT = datetime(2026, 12, 15, 8, 0, tzinfo=timezone.utc)
SIVU = '<!DOCTYPE html><html lang="lv"><body>Sveiki</body></html>'


class SivunTarkistus(unittest.TestCase):
    def test_kunnossa(self):
        self.assertEqual(va.sivun_ongelmat(200, SIVU, "lv", "</html>"), [])

    def test_http_virhe(self):
        self.assertEqual(va.sivun_ongelmat(500, "", "lv", "</html>"), ["HTTP 500"])

    def test_php_virhe_tunnistetaan(self):
        runko = SIVU.replace("Sveiki", "<b>Warning</b>:  Undefined variable $x in /home3/a/b.php on line <b>12</b>")
        self.assertIn("PHP-virhe: Warning", va.sivun_ongelmat(200, runko, "lv", "</html>"))
        fatal = "<br />\n<b>Fatal error</b>:  Uncaught Error: x in /a.php:3\nStack trace:\n#0 {main}\n  thrown in /a.php on line 3"
        self.assertIn("PHP-virhe: Fatal error", va.sivun_ongelmat(200, fatal, None, "Fatal"))

    def test_tavallinen_teksti_ei_ole_php_virhe(self):
        runko = SIVU.replace("Sveiki", "Warning: jūra ir auksta. Notice: skatīt online")
        self.assertEqual(va.sivun_ongelmat(200, runko, "lv", "</html>"), [])

    def test_vajaa_sivu_ja_vaara_kieli(self):
        ongelmat = va.sivun_ongelmat(200, '<html lang="en"><body>', "lv", "</html>")
        self.assertEqual(len(ongelmat), 2)
        self.assertTrue(any("vajaa" in o for o in ongelmat))
        self.assertTrue(any("väärä kieli: en" in o for o in ongelmat))


class Saadata(unittest.TestCase):
    def html(self, aika):
        return f'<p>· Atjaunināts <time class="laiks__atjaunots" datetime="{aika}">15.12.2026 09:20</time></p>'

    def test_tuore(self):
        self.assertIsNone(va.saan_ongelma(self.html("2026-12-15T09:20:00+02:00"), NYT))

    def test_vanha(self):
        o = va.saan_ongelma(self.html("2026-12-15T04:20:00+02:00"), NYT)
        self.assertIn("5.7 h vanha", o)

    def test_puuttuu_tai_rikki(self):
        self.assertIn("puuttuu", va.saan_ongelma("<p>ei säätä</p>", NYT))
        self.assertIn("puuttuu", va.saan_ongelma(self.html("eilen"), NYT))


class SecurityTxtJaVarmenne(unittest.TestCase):
    def test_expires(self):
        t = "Contact: https://manalasdungeon.lv/palaute\nExpires: 2027-11-28T00:00:00.000Z\n"
        exp = va.security_txt_expires(t)
        self.assertEqual(exp, datetime(2027, 11, 28, tzinfo=timezone.utc))
        self.assertEqual(va.paivia_jaljella(exp, NYT), 347)
        self.assertIsNone(va.security_txt_expires("Contact: x\n"))

    def test_paivia_jaljella_menneisyydessa_negatiivinen(self):
        self.assertLess(va.paivia_jaljella(NYT - timedelta(days=2), NYT), 0)


class Kokonaisajo(unittest.TestCase):
    """Paikallinen HTTP-palvelin sivuston tilalla: koko ajo ilman verkkoa ulos."""

    def setUp(self):
        aika = datetime.now(timezone.utc).isoformat()
        self.sivut = {
            "/": SIVU, "/?lang=en": SIVU.replace('"lv"', '"en"'), "/?lang=fi": SIVU.replace('"lv"', '"fi"'),
            "/blogi": SIVU, "/galleria/": SIVU, "/portfolio": SIVU, "/rss": "<rss></rss>", "/sitemap.xml": "<urlset></urlset>",
            "/vitrupe/": SIVU.replace("Sveiki", f'<time class="laiks__atjaunots" datetime="{aika}">x</time>'),
            "/vidzeme": SIVU.replace("Sveiki", f'<time class="laiks__atjaunots" datetime="{aika}">x</time>'),
            "/.well-known/security.txt": f"Expires: {(datetime.now(timezone.utc) + timedelta(days=200)):%Y-%m-%dT%H:%M:%SZ}\n",
        }
        sivut = self.sivut

        class K(http.server.BaseHTTPRequestHandler):
            def do_GET(self):
                runko = sivut.get(self.path)
                self.send_response(200 if runko is not None else 404)
                self.end_headers()
                self.wfile.write((runko or "ei löydy").encode())

            def log_message(self, *a):
                pass

        self.palvelin = http.server.HTTPServer(("127.0.0.1", 0), K)
        threading.Thread(target=self.palvelin.serve_forever, daemon=True).start()
        self.url = f"http://127.0.0.1:{self.palvelin.server_port}"

    def tearDown(self):
        self.palvelin.shutdown()
        self.palvelin.server_close()

    def aja(self):
        with mock.patch.object(va, "SIVUSTO", self.url), mock.patch.object(va, "MV", self.url), mock.patch.object(va, "YRITYSVALI", 0), \
             mock.patch.dict(os.environ, {"GITHUB_ACTIONS": "", "GITHUB_STEP_SUMMARY": ""}), \
             mock.patch("builtins.print"):
            tulokset = va.aja()
            return tulokset, va.raportoi(tulokset)

    def test_kaikki_kunnossa(self):
        tulokset, koodi = self.aja()
        self.assertEqual(koodi, 0, [t for t in tulokset if not t[1]])
        self.assertEqual(len(tulokset), len(va.SIVUT) + len(va.SAA_SIVUT) + 1)   # http: ei varmennetarkistusta

    def test_kaatunut_sivu_halyttaa(self):
        del self.sivut["/blogi"]
        tulokset, koodi = self.aja()
        self.assertEqual(koodi, 1)
        self.assertEqual([t[0] for t in tulokset if not t[1]], ["mv:/blogi"])


if __name__ == "__main__":
    unittest.main()
