#!/usr/bin/env python3
"""Vitrupen gallerian keskikokoiset kuvat: vitrupe/images/<nimi>.webp (1800 px) → images/k/<nimi>.webp (1200 px).

srcset: images/t (800w) · images/k (1200w) · images/ (1800w). 1200 px riittää puhelimen täyteen leveyteen
(390 px × 3), jolloin puhelin ei lataa 1800 px:n alkuperäistä. Aja uudelleen, kun galleriaan tulee uusi kuva:
    python3 scripts/vitrupe_kuvat.py
Kuvat, joiden alkuperäinen on enintään 1200 px leveä, ohitetaan (srcset jättää 1200w-version pois).
Lisäksi HEROT: sivujen yläkuvat, joista puhelin (max-width 900px, index.css) lataa 1200 px version.
Etusivun muut kuvat (26.12.2026): vieraskirjakuva viesu_gramata → t (800w) ja k (1200w) srcsetiin
(näkyy enintään 563 px leveänä), kulttuuriosion tausta profile_bg → profile_bg_m.webp 640 px puhelimelle
(tumma liukuma päällä, max-width 900px).
"""
from pathlib import Path
from PIL import Image

JUURI = Path(__file__).resolve().parent.parent / 'vitrupe' / 'images'
LEVEYS = 1200
LAATU = 74
HEROT = ['pludmales1', 'vitrupe_hero2', 'reissu_hero']   # galleriasivujen herot (etusivun herot ovat galleriakuvia)

def pienenna(alkup: Path, kohde: Path, leveys: int, laatu: int = LAATU) -> None:
    with Image.open(alkup) as im:
        im.resize((leveys, round(im.height * leveys / im.width)), Image.LANCZOS).save(kohde, 'WEBP', quality=laatu, method=6)
    print(f"{kohde.relative_to(JUURI)}: {alkup.stat().st_size // 1024} → {kohde.stat().st_size // 1024} kt")


def etusivun_kuvat() -> None:
    pienenna(JUURI / 'viesu_gramata.webp', JUURI / 't' / 'viesu_gramata.webp', 800)
    pienenna(JUURI / 'viesu_gramata.webp', JUURI / 'k' / 'viesu_gramata.webp', 1200)
    pienenna(JUURI / 'profile_bg.webp', JUURI / 'profile_bg_m.webp', 640, 68)


def main() -> None:
    (JUURI / 'k').mkdir(exist_ok=True)
    nimet = sorted({p.name for p in (JUURI / 't').glob('*.webp')} | {h + '.webp' for h in HEROT})
    for nimi in nimet:
        pieni = JUURI / 'k' / nimi
        alkup = JUURI / nimi
        if not alkup.exists():
            continue
        with Image.open(alkup) as im:
            if im.width <= LEVEYS:
                continue
            k = im.resize((LEVEYS, round(im.height * LEVEYS / im.width)), Image.LANCZOS)
            k.save(JUURI / 'k' / pieni.name, 'WEBP', quality=LAATU, method=6)
        print(f"{pieni.name}: {alkup.stat().st_size // 1024} → {(JUURI / 'k' / pieni.name).stat().st_size // 1024} kt")

if __name__ == '__main__':
    main()
    etusivun_kuvat()
