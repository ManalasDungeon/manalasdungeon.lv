"""latin-ext-fonttien rajaus sivuston kielten merkkeihin (kartoituksen kohta 8).

Fontsourcen latin-ext-tiedostot sisältävät satoja merkkejä (vietnam, romania, turkki …), mutta
latviankielinen sivu tarvitsee niistä vain kourallisen. Selain lataa latin-ext-tiedoston aina, kun
sivulla on yksikin latvian erikoismerkki, joten jokainen ylimääräinen kilotavu maksetaan lähes joka
sivulla. Rajaus säilyttää fontin muuttuvan painon (wght), kerningin ja ligatuurit.

Mukana: latvia, liettua, viro/suomi (š ž), puola (nimet), sanskritin IAST-translitterointi
(joogasivun asanat) sekä yhdistelevät merkit ja tikari. Merkki, jota rajattu fontti ei sisällä
(esim. vieraskirjan harvinainen kirjain), piirtyy fonttipinon seuraavalla fontilla — teksti ei katoa.

Koristefontit (tilannekartoituksen kohta 7): joogasivun ja linkkisivun Great Vibes ja kronikan Cinzel Decorative
näkyvät vain suurissa otsikoissa, joten niiden latin-osasta rajataan pois symbolit, nuolet ja muut harvinaiset
merkit sekä TrueTypen vihjeet (hinting: ei näy suurissa koissa). Kirjaimet, numerot, välimerkit, kerning ja
käsialan alku- ja loppumuodot (init, fina, calt) säilyvät.

Käyttö:
  python3 fonts/rajaus.py          # rajaa fonts/*-latin-ext-*.woff2 ja koristefontit paikallaan ja päivittää fonts.css:n unicode-rangen
build_fonts.py kutsuu samaa rajaa()-funktiota, kun fontit haetaan Fontsourcesta uudelleen.
"""
import os
import re
import sys

MERKIT = (
    "ĀāČčĒēĢģĪīĶķĻļŅņŠšŪūŽž"          # latvia
    "ĄąĘęĖėĮįŲų"                        # liettua (š ž ū yllä)
    "ĆćŁłŃńŚśŹźŻż"                      # puola (nimet)
    "ṚṛṜṝḶḷṂṃḤḥṄṅṬṭḌḍṆṇṢṣ"              # sanskritin IAST (ā ī ū ś yllä)
    "\u0304\u0308\u2020"                 # yhdistelevä makroni ja treema, tikari †
)


# Koristefonttien latin-osa: perusmerkit, Latin-1 (ä ö å é …) ja tavalliset typografiset välimerkit
KORISTE = (
    "".join(chr(c) for c in range(0x20, 0x7F))
    + "".join(chr(c) for c in range(0xA0, 0x100))
    + "\u2013\u2014\u2018\u2019\u201A\u201C\u201D\u201E\u2020\u2026\u20AC"
)
KORISTEFONTIT = ("great-vibes-latin-400-normal.woff2", "cinzel-decorative-latin-700-normal.woff2")


def unicode_range(merkit: str = MERKIT) -> str:
    """CSS unicode-range peräkkäiset koodipisteet yhdistäen: U+0100-0101,U+010C-010D,…"""
    koodit = sorted({ord(m) for m in merkit})
    osat, alku = [], koodit[0]
    edel = alku
    for k in koodit[1:] + [None]:
        if k is not None and k == edel + 1:
            edel = k
            continue
        osat.append(f"U+{alku:04X}" if alku == edel else f"U+{alku:04X}-{edel:04X}")
        if k is not None:
            alku = edel = k
    return ",".join(osat)


def rajaa(polku: str, merkit: str = MERKIT, vihjeet: bool = True) -> tuple[int, int]:
    """Rajaa woff2-fontin paikallaan. Palauttaa (koko ennen, koko jälkeen)."""
    from fontTools import subset            # vain rajattaessa (testit lukevat MERKIT ilman fontToolsia)
    from fontTools.ttLib import TTFont
    ennen = os.path.getsize(polku)
    asetukset = subset.Options()
    asetukset.flavor = "woff2"
    asetukset.layout_features = ["*"]      # kerning, ligatuurit, merkkien sijoittelu
    asetukset.name_IDs = ["*"]
    asetukset.name_languages = ["*"]
    asetukset.notdef_outline = True
    asetukset.drop_tables = []              # pidä fvar/gvar/STAT: muuttuva paino säilyy
    if not vihjeet:                         # koristefontit: vihjeet eivät näy suurissa otsikoissa
        asetukset.hinting = False
        asetukset.drop_tables = ["fpgm", "prep", "cvt ", "hdmx", "VDMX"]
    fontti = TTFont(polku)
    rajaaja = subset.Subsetter(options=asetukset)
    rajaaja.populate(unicodes=[ord(m) for m in merkit])
    rajaaja.subset(fontti)
    fontti.flavor = "woff2"
    fontti.save(polku)
    return ennen, os.path.getsize(polku)


def paivita_css(css_polku: str) -> int:
    """Asettaa fonts.css:n jokaisen latin-ext-lohkon unicode-rangen rajattuihin merkkeihin."""
    css = open(css_polku, encoding="utf-8").read()
    ur = unicode_range()
    uusi, n = re.subn(r"(src: url\('fonts/[^']*-latin-ext-[^']*'\)[^\n]*\n\s*unicode-range: )[^;]+;",
                      lambda m: m.group(1) + ur + ";", css)
    for nimi in KORISTEFONTIT:
        uusi, k = re.subn(r"(src: url\('fonts/" + re.escape(nimi) + r"'\)[^\n]*\n\s*unicode-range: )[^;]+;",
                          lambda m: m.group(1) + unicode_range(KORISTE) + ";", uusi)
        n += k
    open(css_polku, "w", encoding="utf-8").write(uusi)
    return n


if __name__ == "__main__":
    tama = os.path.dirname(os.path.abspath(__file__))
    yht_e = yht_j = 0
    for nimi in sorted(os.listdir(tama)):
        if "-latin-ext-" in nimi and nimi.endswith(".woff2"):
            e, j = rajaa(os.path.join(tama, nimi))
            yht_e += e
            yht_j += j
            print(f"{nimi:48} {e // 1024:4} kt → {j // 1024:3} kt")
    for nimi in KORISTEFONTIT:
        e, j = rajaa(os.path.join(tama, nimi), KORISTE, vihjeet=False)
        yht_e += e
        yht_j += j
        print(f"{nimi:48} {e // 1024:4} kt → {j // 1024:3} kt")
    n = paivita_css(os.path.join(os.path.dirname(tama), "fonts.css"))
    print(f"yhteensä {yht_e // 1024} kt → {yht_j // 1024} kt; fonts.css: {n} unicode-rangea päivitetty")
    sys.exit(0)
