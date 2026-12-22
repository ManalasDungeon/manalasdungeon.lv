#!/usr/bin/env python3
"""Kronikan (/hronika) pergamenttikuvat — ajetaan kerran, kuvat ovat repossa (images/hronika/).

  reuna.webp   9-viipaleinen border-image: poltettu, rosoinen reuna (läpinäkyvä ulkopuoli, hiiltynyt raja,
               paahtunut ruskea vyö) ja tasainen pergamentin pohjaväri sisäpuolella. Reunan muoto ja
               palamisen kohina ovat jaksollisia keskiviipaleen pituudella, joten `round`-toisto on saumaton.
  kuvio.webp   saumaton läpikuultava kuviolaatta: läikikkyys, kuidut ja ruskeat pilkut ("foxing").
  tahra1.webp  kahvikupin rengas,  tahra2.webp  vesitahra reunaviivoineen.

Kaikki kohina syntyy deterministisesti (siemen), joten uusi ajo tuottaa samat kuvat.

Aja:  python3 scripts/hronika_pergamentti.py
"""
from pathlib import Path

import numpy as np
from PIL import Image

JUURI = Path(__file__).resolve().parents[1]
ULOS = JUURI / "images" / "hronika"

POHJA = np.array([0xF0, 0xE2, 0xBF], float)        # sama kuin hronika.css:n --pergamentti
HIILI = np.array([0x1C, 0x0E, 0x05], float)
RUSKEA = np.array([0x5E, 0x30, 0x10], float)
PAAHDE = np.array([0xA8, 0x74, 0x38], float)
TAHRA = np.array([0x7A, 0x4A, 0x1C], float)

KOKO, VIIPALE = 800, 128                            # keskiviipale 544 px = kohinan jakso
JAKSO = KOKO - 2 * VIIPALE


def torus_kohina(rng, n, beta, m=None):
    """Saumaton (n × m) kohina 1/f^beta -spektrillä, normalisoitu välille -1…1."""
    m = m or n
    fy = np.fft.fftfreq(n)[:, None]
    fx = np.fft.fftfreq(m)[None, :]
    f = np.sqrt(fx * fx + fy * fy)
    f[0, 0] = 1
    spektri = (rng.standard_normal((n, m)) + 1j * rng.standard_normal((n, m))) / f ** beta
    spektri[0, 0] = 0
    k = np.real(np.fft.ifft2(spektri))
    return k / np.abs(k).max()


def reunaprofiili(rng, t, amp):
    """Jaksollinen 1-ulotteinen reunan poikkeama (pikseleinä) kohdassa t, jakso JAKSO:
    (rosoinen ääriviiva, sen pehmeä versio palamisvyön liukuvärille — muuten vyöhön tulisi juovia)."""
    y, pehmea = np.zeros_like(t, float), np.zeros_like(t, float)
    for k in range(1, 70):
        aalto = rng.uniform(.4, 1) / k ** 1.05 * np.sin(2 * np.pi * k * t / JAKSO + rng.uniform(0, 2 * np.pi))
        y += aalto
        if k <= 6:
            pehmea += aalto
    m = np.abs(y).max()
    return amp * y / m, amp * pehmea / m


def smooth(a, b, x):
    t = np.clip((x - a) / (b - a), 0, 1)
    return t * t * (3 - 2 * t)


def reuna(rng):
    n = KOKO
    y, x = np.mgrid[0:n, 0:n].astype(float)
    sisenna = 20.0
    t = np.arange(n, dtype=float)
    profiilit = [reunaprofiili(rng, t, 15) for _ in range(4)]
    xi, yi = x.astype(int), y.astype(int)

    def etaisyys(j):
        yla, ala, vasen, oikea = (p[j] for p in profiilit)
        return np.minimum.reduce([y - (sisenna + yla[xi]), (n - 1 - y) - (sisenna + ala[xi]),
                                  x - (sisenna + vasen[yi]), (n - 1 - x) - (sisenna + oikea[yi])])
    d, dp = etaisyys(0), etaisyys(1)
    # Kulmat ovat palaneet pyöreämmiksi ja epäsäännöllisemmiksi (kulmat eivät toistu, joten saavat olla ainutkertaisia)
    for cx, cy in ((0, 0), (n - 1, 0), (0, n - 1), (n - 1, n - 1)):
        poikkeama = rng.uniform(34, 52)
        kulma = (np.abs(x - cx) + np.abs(y - cy)) / np.sqrt(2) - poikkeama
        d = np.minimum(d, kulma - 9 * torus_kohina(rng, n, 1.6))
        dp = np.minimum(dp, kulma)
    # Jaksollinen 2D-kohina: palaminen tunkeutuu epätasaisesti
    laatta = torus_kohina(rng, JAKSO, 1.5)
    hieno = torus_kohina(rng, JAKSO, .9)
    idx_y, idx_x = (y.astype(int) - VIIPALE) % JAKSO, (x.astype(int) - VIIPALE) % JAKSO
    k1, k2 = laatta[idx_y, idx_x], hieno[idx_y, idx_x]
    de = dp - 22 * k1 - 4 * k2                       # "tehollinen" etäisyys palamisrajasta (pehmeä)

    alfa = np.clip(d / 1.6 + .5, 0, 1)               # pehmeä (antialiasoitu) rosoinen ulkoreuna
    hiili = 1 - smooth(1.5, 6 + 3 * k2, d - 3 * k1)  # musta hiiltynyt raja seuraa rosoista ääriviivaa
    ruskea = np.maximum(1 - smooth(4, 26, de), 1 - smooth(3, 12, d))
    paahde = 1 - smooth(14, 82, de)
    vari = POHJA * np.ones((n, n, 1))
    vari = vari * (1 - paahde[..., None] * .55) + PAAHDE * (paahde[..., None] * .55)
    vari = vari * (1 - ruskea[..., None] * .8) + RUSKEA * (ruskea[..., None] * .8)
    vari = vari * (1 - hiili[..., None]) + HIILI * hiili[..., None]
    # Hehkuvia pieniä hiillospilkkuja aivan reunassa
    vari += (np.clip(k2, .55, 1) - .55)[..., None] * (hiili * (1 - smooth(0, 3, d)))[..., None] * np.array([120, 40, 0])
    rgba = np.dstack([np.clip(vari, 0, 255), alfa * 255]).astype(np.uint8)
    # Sisäosa on täsmälleen pohjaväriä (sauma CSS-taustan kanssa ei näy)
    keski = de > 95
    rgba[keski] = [*POHJA.astype(int), 255]
    return Image.fromarray(rgba, "RGBA")


def kuvio(rng, n=768):
    """Läpikuultava, saumaton kuviolaatta pergamentin päälle (tumma = ruskea, alfa = voimakkuus)."""
    laikat = torus_kohina(rng, n, 1.9)
    keski = torus_kohina(rng, n, 1.2)
    kuidut = torus_kohina(rng, n // 2, .6, n)                         # vaakasuuntaiset kuidut
    kuidut = np.repeat(kuidut, 2, axis=0)
    a = .1 * np.clip(laikat, 0, 1) ** 1.1 + .04 * (keski * .5 + .5) + .025 * np.clip(kuidut, 0, 1)
    # Foxing: harvoja pieniä ruskeita pilkkuja
    y, x = np.mgrid[0:n, 0:n]
    for _ in range(46):
        cx, cy, r = rng.uniform(0, n), rng.uniform(0, n), rng.uniform(1.2, 6.5)
        dx = (x - cx + n / 2) % n - n / 2
        dy = (y - cy + n / 2) % n - n / 2
        a += rng.uniform(.08, .22) * np.exp(-(dx * dx + dy * dy) / (2 * r * r))
    a = np.clip(a, 0, .45)
    rgba = np.zeros((n, n, 4), np.uint8)
    rgba[..., :3] = TAHRA.astype(np.uint8)
    rgba[..., 3] = (a * 255).astype(np.uint8)
    return Image.fromarray(rgba, "RGBA")


def tahra_rengas(rng, n=440):
    y, x = np.mgrid[0:n, 0:n].astype(float) - n / 2
    r, th = np.hypot(x, y), np.arctan2(y, x)
    a = np.zeros((n, n))
    for (ox, oy, sade, osuus) in ((0, 0, 150, 1.0), (24, -14, 150, .45)):
        rr = np.hypot(x - ox, y - oy)
        kulma = np.arctan2(y - oy, x - ox)
        vaihtelu = sum(rng.uniform(.5, 2) / k * np.sin(k * kulma + rng.uniform(0, 6.3)) for k in range(2, 12))
        reunus = sade + 2.2 * vaihtelu
        katko = smooth(-.6, .4, np.sin(kulma * rng.choice([1, 2]) + rng.uniform(0, 6.3))) if osuus < 1 else 1
        a += osuus * katko * (.26 * np.exp(-((rr - reunus) / 2.6) ** 2) + .07 * np.exp(-((rr - reunus + 7) / 6) ** 2))
        a += osuus * .035 * (rr < reunus - 4)
    a *= .85 + .3 * torus_kohina(rng, n, 1.3)
    return _tahra_kuva(np.clip(a, 0, .4))


def tahra_vesi(rng, n=380):
    y, x = np.mgrid[0:n, 0:n].astype(float) - n / 2
    kulma, r = np.arctan2(y, x), np.hypot(x, y)
    muoto = 120 + sum(rng.uniform(4, 16) / k * np.sin(k * kulma + rng.uniform(0, 6.3)) for k in range(1, 9))
    muoto += 6 * torus_kohina(rng, n, 1.4)
    d = muoto - r
    a = .16 * np.exp(-(d / 2.8) ** 2) * (d > -3) + .045 * smooth(0, 30, d)
    return _tahra_kuva(np.clip(a * (.8 + .4 * torus_kohina(rng, n, 1.2)), 0, .3))


def _tahra_kuva(a):
    rgba = np.zeros((*a.shape, 4), np.uint8)
    rgba[..., :3] = TAHRA.astype(np.uint8)
    rgba[..., 3] = (a * 255).astype(np.uint8)
    return Image.fromarray(rgba, "RGBA")


def main():
    ULOS.mkdir(parents=True, exist_ok=True)
    rng = np.random.default_rng(1291)
    reuna(rng).save(ULOS / "reuna.webp", quality=88, alpha_quality=100, method=6)
    kuvio(rng).save(ULOS / "kuvio.webp", quality=70, alpha_quality=60, method=6)   # 141 → 41 kt, ero alle 1/255
    tahra_rengas(rng).save(ULOS / "tahra1.webp", quality=80, alpha_quality=80, method=6)
    tahra_vesi(rng).save(ULOS / "tahra2.webp", quality=80, alpha_quality=80, method=6)
    for p in sorted(ULOS.glob("*.webp")):
        print(f"{p.relative_to(JUURI)}  {p.stat().st_size // 1024} kt")


if __name__ == "__main__":
    main()
