#!/usr/bin/env python3
"""Karttasivun (karte.php) pohjakartta: Vidzemen rannikko ja sisämaa SVG-poluiksi.

Ajetaan käsin vain, kun pohjakarttaa muutetaan; tulos includes/karte_pohja.svg on repossa, joten
palvelin ei tarvitse karttadataa eikä tätä skriptiä.

Lähde: Natural Earth 1:10m (public domain), https://github.com/nvkelso/natural-earth-vector
  geojson/ne_10m_admin_0_countries.geojson         maat (Latvia, Viro)
  geojson/ne_10m_admin_1_states_provinces.geojson  Latvian kunnat (2009) → sivuston neljä novadsia (2021)
  geojson/ne_10m_rivers_europe.geojson              Gauja
  geojson/ne_10m_rivers_lake_centerlines.geojson    Daugava
Salaca ja Burtnieks-järvi puuttuvat 1:10m-aineistosta: ne on piirretty kaavamaisesti muutamasta pisteestä.

Käyttö: python3 scripts/karte_pohja.py <kansio, jossa geojson-tiedostot>   (vaatii shapely-kirjaston)

Projektio on sama kuin includes/karte.php:ssä (karte_xy): tasavälinen, leveyspiirin 57,45° mittakaava.
"""
import json
import math
import sys
from pathlib import Path

from shapely.geometry import LineString, Polygon, box, shape
from shapely.ops import unary_union

LON0, LON1, LAT0, LAT1 = 23.75, 26.75, 56.80, 58.12      # kartan rajat (sama kuin karte.php)
KERROIN = math.cos(math.radians(57.45))
LEVEYS = 1000.0
S = LEVEYS / ((LON1 - LON0) * KERROIN)
KORKEUS = round((LAT1 - LAT0) * S, 1)

# Sivuston novadsit (2021) vuoden 2009 kunnista (Natural Earthin nimet)
NOVADSIT = {
    "limbazu": ["Limbaži", "Alojas", "Salacgrivas"],
    "cesu": ["Cesu", "Amatas", "Jaunpiebalgas", "Ligatnes", "Pargaujas", "Priekulu", "Vecpiebalgas"],
    "siguldas": ["Siguldas", "Krimuldas", "Malpils"],
    "valmieras": ["Valmiera", "Beverinas", "Burtnieku", "Kocenu", "Mazsalacas", "Nauksenu", "Rujienas", "Strencu"],
}

# Kaavamaiset (lon, lat): Salaca Burtnieksista Salacgrīvaan, Burtnieks-järvi
SALACA = [(25.245, 57.742), (25.20, 57.78), (25.13, 57.83), (25.055, 57.862), (24.95, 57.87), (24.85, 57.85),
          (24.745, 57.836), (24.62, 57.82), (24.50, 57.78), (24.41, 57.758), (24.358, 57.752)]
BURTNIEKS = [(25.245, 57.745), (25.29, 57.735), (25.315, 57.705), (25.31, 57.67), (25.285, 57.645),
             (25.25, 57.648), (25.22, 57.675), (25.215, 57.715)]


def xy(lon, lat):
    return (round((lon - LON0) * KERROIN * S, 1), round((LAT1 - lat) * S, 1))


def polku(geom):
    """Shapely-geometria -> SVG-polun d (lon/lat projisoituna)."""
    osat = []
    def rengas(coords, sulje):
        pts = [xy(x, y) for x, y in coords]
        if not pts:
            return
        osat.append("M" + " ".join(f"{x:g},{y:g}" for x, y in pts) + ("Z" if sulje else ""))
    def kay(g):
        t = g.geom_type
        if t == "Polygon":
            rengas(g.exterior.coords, True)
            for i in g.interiors:
                rengas(i.coords, True)
        elif t == "LineString":
            rengas(g.coords, False)
        elif t in ("MultiPolygon", "MultiLineString", "GeometryCollection"):
            for o in g.geoms:
                kay(o)
    kay(geom)
    return "".join(osat)


def lataa(kansio, nimi):
    return json.loads((kansio / f"{nimi}.geojson").read_text(encoding="utf-8"))["features"]


def main():
    kansio = Path(sys.argv[1] if len(sys.argv) > 1 else ".")
    rajaus = box(LON0 - 0.3, LAT0 - 0.3, LON1 + 0.3, LAT1 + 0.3)
    tarkkuus = 0.0025                                       # yksinkertaistus asteina (~150–250 m)

    maat = {f["properties"]["ADM0_A3"]: shape(f["geometry"]) for f in lataa(kansio, "ne_10m_admin_0_countries")
            if f["properties"].get("ADM0_A3") in ("LVA", "EST", "RUS")}
    latvia = maat["LVA"].intersection(rajaus).simplify(tarkkuus)
    naapurit = unary_union([maat["EST"], maat["RUS"]]).intersection(rajaus).simplify(tarkkuus)

    kunnat = {}
    for f in lataa(kansio, "ne_10m_admin_1_states_provinces"):
        p = f["properties"]
        if p.get("adm0_a3") == "LVA":
            kunnat.setdefault(p["name"], []).append(shape(f["geometry"]))
    novadsit = {}
    for avain, nimet in NOVADSIT.items():
        puuttuu = [n for n in nimet if n not in kunnat]
        if puuttuu:
            sys.exit(f"Natural Earthista puuttuu kunta: {puuttuu}")
        osat = unary_union([g for n in nimet for g in kunnat[n]]).buffer(0.0005).buffer(-0.0005)
        novadsit[avain] = osat.intersection(latvia.buffer(0.001)).simplify(tarkkuus)

    joet = {}
    for f in lataa(kansio, "ne_10m_rivers_europe"):
        if f["properties"].get("name") == "Gauja":
            joet.setdefault("gauja", []).append(shape(f["geometry"]))
    for f in lataa(kansio, "ne_10m_rivers_lake_centerlines"):
        if f["properties"].get("name") == "Daugava":
            joet.setdefault("daugava", []).append(shape(f["geometry"]))
    joet = {k: unary_union(v).intersection(rajaus).simplify(tarkkuus / 2) for k, v in joet.items()}
    joet["salaca"] = LineString(SALACA)

    rivit = [
        f'<!-- Luotu: scripts/karte_pohja.py · Natural Earth 1:10m (public domain); Salaca ja Burtnieks kaavamaisia -->',
        f'<rect class="kt-meri" x="0" y="0" width="{LEVEYS:g}" height="{KORKEUS:g}"/>',
        f'<path class="kt-naapuri" d="{polku(naapurit)}"/>',
        f'<path class="kt-maa" d="{polku(latvia)}"/>',
    ]
    for avain, g in novadsit.items():
        rivit.append(f'<path class="kt-novads" data-novads="{avain}" d="{polku(g)}"/>')
    rivit.append(f'<path class="kt-jarvi" d="{polku(Polygon(BURTNIEKS))}"/>')
    for avain, g in joet.items():
        rivit.append(f'<path class="kt-joki kt-joki--{avain}" d="{polku(g)}"/>')
    # Pieni yleiskartta vasempaan yläkulmaan (avomerelle): koko Latvia ja tämän kartan rajaus
    i_lon0, i_lon1, i_lat0, i_lat1, i_lev = 20.9, 28.3, 55.6, 58.15, 170.0
    i_s = i_lev / ((i_lon1 - i_lon0) * KERROIN)
    def ixy(lon, lat):
        return (round((lon - i_lon0) * KERROIN * i_s, 1), round((i_lat1 - lat) * i_s, 1))
    def ipolku(g):
        osat = []
        for p in (g.geoms if g.geom_type == "MultiPolygon" else [g]):
            osat.append("M" + " ".join(f"{x:g},{y:g}" for x, y in (ixy(*c) for c in p.exterior.coords)) + "Z")
        return "".join(osat)
    koko = maat["LVA"].simplify(0.03)
    (rx0, ry0), (rx1, ry1) = ixy(LON0, LAT1), ixy(LON1, LAT0)
    i_kork = round((i_lat1 - i_lat0) * i_s, 1)
    rivit.append(f'<g class="kt-yleis" transform="translate(16 16)"><rect class="kt-yleis__tausta" x="-8" y="-8" '
                 f'width="{i_lev + 16:g}" height="{i_kork + 16:g}" rx="8"/><path class="kt-yleis__maa" d="{ipolku(koko)}"/>'
                 f'<rect class="kt-yleis__rajaus" x="{rx0:g}" y="{ry0:g}" width="{rx1 - rx0:.1f}" height="{ry1 - ry0:.1f}"/></g>')
    ulos = Path(__file__).resolve().parent.parent / "includes" / "karte_pohja.svg"
    ulos.write_text("\n".join(rivit) + "\n", encoding="utf-8")
    print(f"{ulos}: {ulos.stat().st_size} tavua, viewBox 0 0 {LEVEYS:g} {KORKEUS:g}")


if __name__ == "__main__":
    main()
