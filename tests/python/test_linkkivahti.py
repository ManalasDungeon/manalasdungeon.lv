"""Yksikkötestit: scripts/linkkivahti.py (ulkoisten linkkien kuukausitarkistus). Ei verkkoa."""
import importlib.util
import sys
import unittest
from urllib.parse import urlparse
from pathlib import Path

SCRIPTS = Path(__file__).resolve().parents[2] / "scripts"
sys.path.insert(0, str(SCRIPTS))
spec = importlib.util.spec_from_file_location("linkkivahti", SCRIPTS / "linkkivahti.py")
lv = importlib.util.module_from_spec(spec)
spec.loader.exec_module(lv)
lv.VALI = 0

SIVUKARTTA = "<urlset><url><loc>https://manalasdungeon.lv/vidzeme</loc></url><url><loc>https://manalasdungeon.lv/cv?lang=fi&amp;x=1</loc></url></urlset>"
VIDZEME = ('<a href="https://www.visitsalacgriva.lv/lv/">Salacgrīva</a> <a href="/karte">kartta</a> '
           '<a href="https://manalasdungeon.lv/blogi">blogi</a> <a href="mailto:x@y.lv">posti</a> '
           '<a class="x" href="https://vanha.example.lv/sivu#ankkuri">vanha</a> <a href="https://suojattu.example/">suojattu</a>')
CV = '<a href="https://github.com/ManalasDungeon">GitHub</a> <a href="https://vanha.example.lv/sivu">vanha</a>'


class Vale:
    """Korvaa verkon: osoite → (tila, teksti); kirjaa kutsut."""
    def __init__(self, vastaukset):
        self.v = vastaukset
        self.kutsut = []

    def __call__(self, url, method="GET", timeout=15):
        self.kutsut.append((method, url))
        st, body = self.v.get(url, (200, ""))
        return (st, body) if method == "GET" or st != 405 else (405, "")


class Poiminta(unittest.TestCase):
    def test_ulkoiset_linkit(self):
        self.assertEqual(lv.external_links(VIDZEME, "https://manalasdungeon.lv/vidzeme"),
                         {"https://www.visitsalacgriva.lv/lv/", "https://vanha.example.lv/sivu", "https://suojattu.example/"})
        self.assertEqual(lv.sitemap_urls(SIVUKARTTA), ["https://manalasdungeon.lv/vidzeme", "https://manalasdungeon.lv/cv?lang=fi&x=1"])

    def test_rikki_vai_ei(self):
        for st in (0, 404, 410, 500, 503):
            self.assertTrue(lv.is_broken(st), st)
        for st in (200, 301, 401, 403, 405, 429, 999):   # 999: LinkedIn torjuu robotit
            self.assertFalse(lv.is_broken(st), st)


class Ajo(unittest.TestCase):
    def test_rikkinainen_raportoidaan_sivuineen(self):
        vale = Vale({
            "https://manalasdungeon.lv/sitemap.xml": (200, SIVUKARTTA),
            "https://xn--mansviets-7bbf.lv/sitemap.xml": (404, ""),
            "https://xn--mansviets-7bbf.lv/vitrupe/sitemap.xml": (404, ""),
            "https://manalasdungeon.lv/vidzeme": (200, VIDZEME),
            "https://manalasdungeon.lv/cv?lang=fi&x=1": (200, CV),
            "https://vanha.example.lv/sivu": (404, ""),
            "https://suojattu.example/": (403, ""),
        })
        odotukset = []
        total, rikki = lv.run(vale, sleep=odotukset.append)
        self.assertEqual(total, 4)
        self.assertEqual(rikki, [("https://vanha.example.lv/sivu", 404, ["/cv?lang=fi&x=1", "/vidzeme"])])
        self.assertIn(lv.UUSINTA, odotukset, "rikkinäinen tarkistetaan uudelleen minuutin päästä")
        aihe, teksti = lv.report(total, rikki)
        self.assertIn("1 rikkinäistä", aihe)
        self.assertIn("HTTP 404 — sivuilla: /cv?lang=fi&x=1, /vidzeme", teksti)

    def test_tilapainen_katko_ei_halyta(self):
        tila = {"n": 0}

        def vaihtuva(url, method="GET", timeout=15):
            if url.endswith("sitemap.xml"):
                return (200, SIVUKARTTA) if "vitrupe" not in url else (404, "")
            if url.endswith("/vidzeme"):
                return 200, '<a href="https://hidas.example/">x</a>'
            if urlparse(url).hostname == "hidas.example":
                tila["n"] += 1
                return (0, "") if tila["n"] <= 2 else (200, "")   # HEAD + GET epäonnistuvat, uusinta onnistuu
            return 200, ""
        total, rikki = lv.run(vaihtuva, sleep=lambda s: None)
        self.assertEqual((total, rikki), (1, []))

    def test_tulos_tilaseurannalle(self):
        import json, os, tempfile
        with tempfile.TemporaryDirectory() as d:
            p = os.path.join(d, "tulos.json")
            lv.save_result(91, 2, path=p, now=0)
            with open(p, encoding="utf-8") as f:
                self.assertEqual(json.load(f), {"time": "1970-01-01T00:00:00Z", "checked": 91, "broken": 2})
            lv.save_result(1, 0, path=os.path.join(d, "ei", "ole", "x.json"))        # virhe ei kaada ajoa

    def test_ei_rikkinaisia(self):
        vale = Vale({"https://manalasdungeon.lv/sitemap.xml": (200, SIVUKARTTA), "https://manalasdungeon.lv/vidzeme": (200, VIDZEME)})
        total, rikki = lv.run(vale, sleep=lambda s: None)
        self.assertEqual(rikki, [])


if __name__ == "__main__":
    unittest.main()
