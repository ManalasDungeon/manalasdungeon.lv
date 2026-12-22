"""fonts/rajaus.py: latin-ext-fontit on rajattu sivuston kielten merkkeihin, ja fonts.css kertoo selaimelle saman."""
import os
import re
import sys
import unittest

JUURI = os.path.dirname(os.path.dirname(os.path.dirname(os.path.abspath(__file__))))
sys.path.insert(0, os.path.join(JUURI, "fonts"))
import rajaus  # noqa: E402

try:
    from fontTools.ttLib import TTFont
except ImportError:                       # CI:ssä ei välttämättä ole fontToolsia: glyfitarkistus ohitetaan
    TTFont = None

LATVIA = "ĀāČčĒēĢģĪīĶķĻļŅņŠšŪūŽž"


def latin_ext_tiedostot():
    kansio = os.path.join(JUURI, "fonts")
    return sorted(f for f in os.listdir(kansio) if "-latin-ext-" in f and f.endswith(".woff2"))


class TestFontit(unittest.TestCase):
    def test_unicode_range_yhdistaa_perakkaiset(self):
        self.assertEqual(rajaus.unicode_range("āĀĒ"), "U+0100-0101,U+0112")
        for m in LATVIA:
            self.assertIn(m, rajaus.MERKIT)

    def test_fonts_css_kayttaa_rajattua_rangea(self):
        css = open(os.path.join(JUURI, "fonts.css"), encoding="utf-8").read()
        lohkot = re.findall(r"src: url\('fonts/([^']*-latin-ext-[^']*)'\)[^\n]*\n\s*unicode-range: ([^;]+);", css)
        self.assertEqual(sorted(t for t, _ in lohkot), latin_ext_tiedostot())
        for tiedosto, ur in lohkot:
            self.assertEqual(ur, rajaus.unicode_range(), tiedosto)

    def test_tiedostot_on_rajattu(self):
        # Rajaamaton EB Garamond latin-ext oli 111 kt; rajattuna jokainen latin-ext on alle 20 kt
        for nimi in latin_ext_tiedostot():
            koko = os.path.getsize(os.path.join(JUURI, "fonts", nimi))
            self.assertLess(koko, 20 * 1024, f"{nimi}: {koko} tavua — aja python3 fonts/rajaus.py")

    def test_koristefontit_on_rajattu(self):
        # Great Vibes (joogasivu, linkit) 42 kt → ~25 kt, Cinzel Decorative (kronikka) 15 kt → ~13 kt
        css = open(os.path.join(JUURI, "fonts.css"), encoding="utf-8").read()
        for nimi, raja in zip(rajaus.KORISTEFONTIT, (30 * 1024, 14 * 1024)):
            self.assertLess(os.path.getsize(os.path.join(JUURI, "fonts", nimi)), raja, f"{nimi} — aja python3 fonts/rajaus.py")
            m = re.search(r"src: url\('fonts/" + re.escape(nimi) + r"'\)[^\n]*\n\s*unicode-range: ([^;]+);", css)
            self.assertIsNotNone(m, nimi)
            self.assertEqual(m.group(1), rajaus.unicode_range(rajaus.KORISTE), nimi)

    @unittest.skipIf(TTFont is None, "fontTools puuttuu")
    def test_koristefonttien_kirjaimet_ja_kasialan_muodot_sailyvat(self):
        for nimi in rajaus.KORISTEFONTIT:
            fontti = TTFont(os.path.join(JUURI, "fonts", nimi))
            cmap = fontti.getBestCmap()
            self.assertEqual([m for m in "AZaz09äöåéÄÖ&·–’" if ord(m) not in cmap], [], nimi)
        piirteet = {r.FeatureTag for r in TTFont(os.path.join(JUURI, "fonts", rajaus.KORISTEFONTIT[0]))["GSUB"].table.FeatureList.FeatureRecord}
        self.assertTrue({"init", "fina", "calt"} <= piirteet, piirteet)

    @unittest.skipIf(TTFont is None, "fontTools puuttuu")
    def test_latvian_merkit_ja_muuttuva_paino_sailyvat(self):
        for nimi in latin_ext_tiedostot():
            fontti = TTFont(os.path.join(JUURI, "fonts", nimi))
            cmap = fontti.getBestCmap()
            self.assertEqual([m for m in LATVIA if ord(m) not in cmap], [], nimi)
            if "-wght-" in nimi:
                self.assertIn("fvar", fontti, f"{nimi}: muuttuva paino hävisi")


if __name__ == "__main__":
    unittest.main()
