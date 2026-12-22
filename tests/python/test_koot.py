"""Tyyli- ja skriptitiedostojen kokorajat (kehityslistan kohta 3).

Jokaisella sivuston CSS- ja JS-tiedostolla on gzip-pakatun koon raja tiedostossa tests/koot.json. Raja on
nykyinen koko + noin 10 % (vähintään 512 tavua) pyöristettynä ylös 256 tavuun, joten tavallinen muokkaus mahtuu,
mutta vahingossa mukaan tullut kirjasto tai kopioitu tyylitiedosto kaataa testin. Kaikille sivuille ladattavilla
tiedostoilla (yhteinen.css, komento.js …) on lisäksi yhteinen raja.

Raja nostetaan tietoisesti:   python3 tests/python/test_koot.py --paivita
(kirjoittaa uudet rajat kaikille tiedostoille; tarkista muutos git diffillä ennen vientiä).
"""
import glob
import gzip
import json
import math
import os
import sys
import unittest

JUURI = os.path.dirname(os.path.dirname(os.path.dirname(os.path.abspath(__file__))))
KOOT = os.path.join(JUURI, "tests", "koot.json")
KUVIOT = ["*.css", "*.js", "vitrupe/css/*.css", "vitrupe/js/*.js", "galleria/assets/*.css", "galleria/assets/*.js"]
# Lähdetiedosto, jota sivut eivät lataa (rajattu versio bootstrap-vitrupe.min.css tehdään siitä)
OHITA = {"vitrupe/css/bootstrap-5.3.3.min.css"}
# head_fonts() lataa nämä jokaiselle pääsivuston sivulle (includes/bootstrap.php)
KAIKILLA_SIVUILLA = ["fonts.css", "yhteinen.css", "siirtymat.css", "tunnus.css", "komento.css", "komento.js",
                     "analytics.js", "tunnus.js"]


def tiedostot() -> list[str]:
    polut = set()
    for k in KUVIOT:
        for f in glob.glob(os.path.join(JUURI, k)):
            polut.add(os.path.relpath(f, JUURI).replace(os.sep, "/"))
    return sorted(polut - OHITA)


def gzip_koko(polku: str) -> int:
    with open(os.path.join(JUURI, polku), "rb") as f:
        return len(gzip.compress(f.read(), compresslevel=6, mtime=0))


def raja(koko: int) -> int:
    return int(math.ceil(max(koko * 1.10, koko + 512) / 256) * 256)


def paivita() -> dict:
    koot = {f: gzip_koko(f) for f in tiedostot()}
    data = {
        "kuvaus": "Gzip-koon rajat tavuina (pakkaustaso 6). Päivitys: python3 tests/python/test_koot.py --paivita",
        "tiedostot": {f: raja(k) for f, k in koot.items()},
        "kaikilla_sivuilla": {"tiedostot": KAIKILLA_SIVUILLA, "raja": raja(sum(koot[f] for f in KAIKILLA_SIVUILLA))},
    }
    with open(KOOT, "w", encoding="utf-8") as f:
        json.dump(data, f, ensure_ascii=False, indent=2)
        f.write("\n")
    return data


class TestKoot(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        with open(KOOT, encoding="utf-8") as f:
            cls.rajat = json.load(f)

    def test_jokaisella_tiedostolla_raja(self):
        puuttuu = [f for f in tiedostot() if f not in self.rajat["tiedostot"]]
        self.assertEqual(puuttuu, [], "uusi tiedosto ilman kokorajaa: aja python3 tests/python/test_koot.py --paivita")
        vanhat = [f for f in self.rajat["tiedostot"] if not os.path.isfile(os.path.join(JUURI, f))]
        self.assertEqual(vanhat, [], "koot.json mainitsee poistetun tiedoston: aja --paivita")

    def test_tiedostot_rajojen_sisalla(self):
        yli = []
        for f, r in self.rajat["tiedostot"].items():
            if os.path.isfile(os.path.join(JUURI, f)) and gzip_koko(f) > r:
                yli.append(f"{f}: {gzip_koko(f)} > {r} tavua")
        self.assertEqual(yli, [], "tiedosto kasvoi yli rajan: pienennä tai nosta raja tietoisesti (--paivita)")

    def test_kaikille_sivuille_ladattavat_yhteensa(self):
        k = self.rajat["kaikilla_sivuilla"]
        self.assertEqual(sorted(k["tiedostot"]), sorted(KAIKILLA_SIVUILLA))
        yht = sum(gzip_koko(f) for f in k["tiedostot"])
        self.assertLessEqual(yht, k["raja"], f"kaikille sivuille ladattavat yhteensä {yht} tavua")

    def test_raja_kaava(self):
        self.assertEqual(raja(1000), 1536)          # pieni tiedosto: +512 tavua
        self.assertEqual(raja(20000), 22016)        # iso tiedosto: +10 %
        self.assertEqual(raja(1000) % 256, 0)

    def test_head_fonts_lataa_samat(self):
        # KAIKILLA_SIVUILLA vastaa includes/bootstrap.php:n head_fonts()-funktiota
        with open(os.path.join(JUURI, "includes", "bootstrap.php"), encoding="utf-8") as f:
            koodi = f.read()
        alku = koodi.index("function head_fonts(")
        runko = koodi[alku:koodi.index("\n}\n", alku)]
        for t in KAIKILLA_SIVUILLA:
            if t != "analytics.js" and t != "tunnus.js":
                self.assertIn(f"asset('{t}')", runko, t)


if __name__ == "__main__":
    if "--paivita" in sys.argv:
        d = paivita()
        print(f"{len(d['tiedostot'])} tiedostoa, kaikilla sivuilla yhteensä enintään {d['kaikilla_sivuilla']['raja']} tavua → {KOOT}")
    else:
        unittest.main()
