"""Yksikkötestit: scripts/tietovirta.py (tietovirtakaavio lähdekoodista). Ei verkkoa.

Aja:  python3 -m unittest discover -s tests/python -v
"""
import importlib.util
import json
import os
import tempfile
import unittest
from pathlib import Path

JUURI = Path(__file__).resolve().parents[2]
spec = importlib.util.spec_from_file_location("tietovirta", JUURI / "scripts" / "tietovirta.py")
tv = importlib.util.module_from_spec(spec)
spec.loader.exec_module(tv)


def kirjoita(juuri: Path, tiedostot: dict):
    for nimi, sisalto in tiedostot.items():
        p = juuri / nimi
        p.parent.mkdir(parents=True, exist_ok=True)
        p.write_text(sisalto, encoding="utf-8")


PIENI = {
    "scripts/saa.py": '"""Hakee säätä."""\nAJO = "cron-hourly"\nURL = "https://api.open-meteo.com/v1/x"\n'
                      'URL2 = "https://marine-api.open-meteo.com/v1/y"\nUA = "x (+https://manalasdungeon.lv)"\n'
                      'OUT = "/home3/manalasd/public_html/vitrupe/data/laiks.json"\n',
    "scripts/apuri.py": '"""Ei ole taustatyö: ei AJO-vakiota."""\nX = "https://example.com"\n',
    "scripts/valvoja.py": 'AJO = "actions-schedule"\nTULOKSET = ["email"]\nSITE = "https://manalasdungeon.lv"\n',
    "includes/apu.php": "<?php\n/* lukee data/laiks.json */\nfunction saa_data(): ?array { $f = __DIR__ . '/../vitrupe/data/laiks.json'; return null; }\n"
                        "function kaari(): int { return saa_data() ? 1 : 0; }\n",
    "includes/osa.php": "<?php\n// tämä kommentti mainitsee laiks.json mutta ei lue sitä\n$x = kaari();\n",
    "hronika.php": "<?php\ninclude __DIR__ . '/includes/osa.php';\n",
    "portfolio.php": "<?php\nrequire_once __DIR__ . '/includes/apu.php';  // laiks.json vain kommentissa\necho 1;\n",
}


class Pieni(unittest.TestCase):
    def setUp(self):
        self.k = tempfile.TemporaryDirectory()
        self.juuri = Path(self.k.name)
        kirjoita(self.juuri, PIENI)

    def tearDown(self):
        self.k.cleanup()

    def test_taustatyot_lahteet_ja_tulokset(self):
        d = tv.build(self.juuri)
        self.assertEqual([j["id"] for j in d["jobs"]], ["saa", "valvoja"])            # apuri ei ole työ
        self.assertEqual([s["id"] for s in d["sources"]], ["openmeteo", "site"])       # kaksi rajapintaa = yksi solmu
        self.assertIn(["saa", "laiks.json"], d["edges"])
        self.assertIn(["valvoja", "email"], d["edges"])
        self.assertIn(["site", "valvoja"], d["edges"])
        self.assertNotIn(["site", "saa"], d["edges"])                                 # oma osoite UA:ssa ei ole lähde

    def test_sivu_lukee_apufunktion_kautta_mutta_ei_kommentista(self):
        d = tv.build(self.juuri)
        self.assertIn(["laiks.json", "/hronika"], d["edges"])                         # include -> kaari() -> saa_data()
        self.assertNotIn("/portfolio", [p["id"] for p in d["pages"]])                 # vain kommentissa / funktion rungossa

    def test_paaohjelma_kirjoittaa_ja_ei_kaadu(self):
        out = os.path.join(self.k.name, "data", "tietovirta.json")
        self.assertEqual(tv.main(["--repo", self.k.name, "--out", out]), 0)
        self.assertIn("updated", json.loads(Path(out).read_text(encoding="utf-8")))
        self.assertEqual(tv.main(["--repo", os.path.join(self.k.name, "ei_ole"), "--out", out + "2"]), 0)


class OikeaKoodi(unittest.TestCase):
    """Sivuston oma koodi: kaavion tärkeimmät yhteydet löytyvät (kertoo, jos tunnistus rikkoutuu)."""

    def test_sivuston_tietovirrat(self):
        d = tv.build(JUURI)
        for e in (["lvgmc", "laika_dati"], ["laika_dati", "vidzeme.json"], ["vidzeme.json", "/api/v1"], ["laiks.json", "/"],
                  ["github", "github_aktiivisuus"], ["github.json", "/portfolio"], ["laatu.json", "/portfolio"],
                  ["laatu.json", "/arhitektura"], ["kasvu.json", "/arhitektura"], ["git", "kasvu"],
                  ["ci_testimaarat", "github"], ["tietovirta.json", "/arhitektura"],
                  ["errorlog", "virhevahti"], ["virhevahti", "email"]):
            self.assertIn(e, d["edges"], e)
        self.assertNotIn(["kasvu.json", "/portfolio"], d["edges"])


if __name__ == "__main__":
    unittest.main()
