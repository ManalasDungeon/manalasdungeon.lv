#!/usr/bin/env python3
"""CI: testimäärät GitHubin merkinnäksi (annotation), josta portfolio lukee ne (scripts/laatu.py).

Ajetaan testit.yml:n jokaisen työn lopussa (myös testien epäonnistuessa). Lukee testien tulosteet
ja tulostaa rivin  ::notice title=testimaarat::selain=177/177 phpunit=105/105 ...
GitHub tallentaa sen ajon merkinnäksi, joka on julkisesti luettavissa rajapinnasta.
Näin sivuston testimääriä ei tarvitse enää päivittää käsin.

    python3 scripts/ci_testimaarat.py --selain /tmp/selain.txt
    python3 scripts/ci_testimaarat.py --phpunit /tmp/phpunit.xml --python /tmp/python.txt --galleria /tmp/galleria.txt
"""
from __future__ import annotations

# Tietovirtakaavio (scripts/tietovirta.py): milloin ajetaan ja mitä muuta kuin URL-osoitteita luetaan/kirjoitetaan
AJO = "actions-push"
TULOKSET = ["github"]


import argparse
import re
import sys
import xml.etree.ElementTree as ET

TITLE = "testimaarat"


def _read(path: str) -> str:
    try:
        with open(path, encoding="utf-8", errors="replace") as f:
            return f.read()
    except OSError:
        return ""


def selain(text: str) -> tuple[int, int] | None:
    """tests/run.js: '177/177 läpi · 135 s' (viimeinen esiintymä)."""
    m = re.findall(r"(\d+)/(\d+) läpi", text)
    return (int(m[-1][0]), int(m[-1][1])) if m else None


def phpunit(xml: str) -> tuple[int, int] | None:
    """PHPUnitin JUnit-raportti: ylimmän testsuiten tests, failures, errors."""
    try:
        root = ET.fromstring(xml)
    except ET.ParseError:
        return None
    suite = root if root.tag == "testsuite" else root.find("testsuite")
    if suite is None or suite.get("tests") is None:
        return None
    total = int(suite.get("tests", 0))
    bad = int(suite.get("failures", 0)) + int(suite.get("errors", 0))
    return total - bad, total


def python(text: str) -> tuple[int, int] | None:
    """unittest: 'Ran 46 tests' ja 'FAILED (failures=1, errors=2)'."""
    m = re.search(r"^Ran (\d+) tests?", text, re.M)
    if not m:
        return None
    total = int(m.group(1))
    f = re.search(r"^FAILED \(([^)]*)\)", text, re.M)
    bad = sum(int(n) for k, n in re.findall(r"(failures|errors)=(\d+)", f.group(1))) if f else 0
    return total - bad, total


def galleria(text: str) -> tuple[int, int] | None:
    """tests/galleria/galleria_testit.php: '22 läpi' tai '21 läpi, 1 epäonnistui'."""
    m = re.search(r"^(\d+) läpi(?:, (\d+) epäonnistui)?", text, re.M)
    if not m:
        return None
    ok = int(m.group(1))
    return ok, ok + int(m.group(2) or 0)


def notice(parts: dict[str, tuple[int, int] | None]) -> str | None:
    vals = [f"{k}={v[0]}/{v[1]}" for k, v in parts.items() if v is not None]
    return f"::notice title={TITLE}::{' '.join(vals)}" if vals else None


def main(argv: list[str] | None = None) -> int:
    ap = argparse.ArgumentParser()
    ap.add_argument("--selain")
    ap.add_argument("--phpunit")
    ap.add_argument("--python")
    ap.add_argument("--galleria")
    a = ap.parse_args(argv)
    parts: dict[str, tuple[int, int] | None] = {}
    if a.selain:
        parts["selain"] = selain(_read(a.selain))
    if a.phpunit:
        parts["phpunit"] = phpunit(_read(a.phpunit))
    if a.python:
        parts["python"] = python(_read(a.python))
    if a.galleria:
        parts["galleria"] = galleria(_read(a.galleria))
    line = notice(parts)
    if line:
        print(line)
    return 0                      # ei koskaan kaada ajoa: testit itse ratkaisevat tuloksen


if __name__ == "__main__":
    sys.exit(main())
