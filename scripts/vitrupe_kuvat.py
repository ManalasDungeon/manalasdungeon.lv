#!/usr/bin/env python3
"""Vitrupen gallerian keskikokoiset kuvat: vitrupe/images/<nimi>.webp (1800 px) → images/k/<nimi>.webp (1200 px).

srcset: images/t (800w) · images/k (1200w) · images/ (1800w). 1200 px riittää puhelimen täyteen leveyteen
(390 px × 3), jolloin puhelin ei lataa 1800 px:n alkuperäistä. Aja uudelleen, kun galleriaan tulee uusi kuva:
    python3 scripts/vitrupe_kuvat.py
Kuvat, joiden alkuperäinen on enintään 1200 px leveä, ohitetaan (srcset jättää 1200w-version pois).
"""
from pathlib import Path
from PIL import Image

JUURI = Path(__file__).resolve().parent.parent / 'vitrupe' / 'images'
LEVEYS = 1200
LAATU = 74

def main() -> None:
    (JUURI / 'k').mkdir(exist_ok=True)
    for pieni in sorted((JUURI / 't').glob('*.webp')):
        alkup = JUURI / pieni.name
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
