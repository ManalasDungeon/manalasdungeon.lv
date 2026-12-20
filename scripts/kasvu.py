#!/usr/bin/env python3
"""Projektin kasvu arkkitehtuurisivulle: git-historiasta päiväkohtaiset koodirivit kielittäin,
testikoodi, commitit ja virstanpylväät -> data/kasvu.json.

Ajetaan julkaisun yhteydessä (.cpanel.yml) palvelimen repokopiossa, joten kaavio päivittyy
jokaisella julkaisulla ja kuvaa juuri sitä versiota, joka on verkossa. Vain vakiokirjasto + git.

    python3 scripts/kasvu.py --out /home3/manalasd/public_html/data/kasvu.json [--repo .]

Rivit lasketaan git log --numstat -tiedoista (lisätyt − poistetut), joten yksi git-komento riittää.
Fontit, lisenssit, binäärit ja testien JSON-esimerkkidata jätetään pois.
Skripti ei koskaan kaada julkaisua: virheessä se tulostaa syyn ja päättyy nollaan.
"""
from __future__ import annotations

# Tietovirtakaavio (scripts/tietovirta.py): milloin ajetaan ja mitä muuta kuin URL-osoitteita luetaan/kirjoitetaan
AJO = "deploy"
LAHTEET = ["git"]


import argparse
import json
import os
import re
import shutil
import subprocess
import sys
import tempfile
from datetime import date, datetime, timedelta, timezone

CATEGORIES = ["PHP", "CSS", "JS", "Python", "tests", "other"]
EXT = {"php": "PHP", "css": "CSS", "js": "JS", "py": "Python"}
SKIP = re.compile(r"(^|/)(fonts?|licenses?)/|LICENSE|\.(woff2?|ttf|otf|png|jpe?g|webp|gif|ico|pdf|svg|lock)$"
                  r"|^tests/fixtures/.*\.json$|(^|/)package-lock\.json$|(^|/)composer\.lock$", re.I)

# Virstanpylväät: ensimmäinen commit, jonka otsikko osuu (avain käännetään sivulla)
MILESTONES = [
    ("start", r"lähdekoodi ja automaattiset testit"),
    ("phpunit", r"PHPUnit"),
    ("zap", r"OWASP ZAP"),
    ("python", r"sääosio"),
    ("gallery", r"^Galleria repoon"),
    ("monitor", r"^Valvonta: sivuston tarkistus"),
    ("phpstan6", r"PHPStan taso 6"),
    ("status", r"^Tilapaneeli /statuss"),
    ("api", r"^Julkinen JSON-API"),
    ("vitals", r"^Core Web Vitals"),
]
# Kronikan (/hronika) tapahtumat: ensimmäinen commit, jonka otsikko osuu (virstanpylväiden lisäksi)
CHRONICLE = [
    ("cleanurls", r"^Siistit osoitteet"),
    ("cv", r"^CV-sivu"),
    ("auseklis", r"^Vitrupe: pyöreä Auseklis-tunnus"),
    ("vidzeme_saa", r"^Vidzeme: säätiedot"),
    ("aurora_watch", r"^Revontulivahti"),
    ("og_github", r"^Jakokuvat GitHubin kautta: LinkedIn"),
    ("transitions", r"^Sivusiirtymät"),
    ("particles", r"^Etusivun hiukkasmaisema"),
    ("map", r"^Karttasivu"),
    ("emblem", r"^Manalas Dungeon -tunnus"),
    ("favicon", r"^Favicon, esiin piirtyvä tunnus ja revontulet"),
    ("chronicle", r"^Komentokeskus ja kronikka"),
]
# Virstanpylväät, joita ei voi päätellä commit-otsikosta (päivä, jolloin raja ylittyi CI:ssä)
DATE_MILESTONES = [
    ("tests500", "2026-12-19"),      # 268 selain + 120 PHPUnit + 104 Python + 22 galleria = 514
]


def find_git() -> str | None:
    for g in (shutil.which("git"), "/usr/local/cpanel/3rdparty/bin/git", "/usr/bin/git"):
        if g and os.path.exists(g):
            return g
    return None


def category(path: str) -> str | None:
    if SKIP.search(path):
        return None
    if path.startswith(("tests/", ".github/")):
        return "tests"
    name = path.rsplit("/", 1)[-1]
    ext = name.rsplit(".", 1)[-1].lower() if "." in name else ""
    return EXT.get(ext, "other")


def parse_log(text: str) -> tuple[dict[str, dict[str, int]], dict[str, int], list[tuple[str, str]]]:
    """git log --numstat --format='C %ad %s' --date=short -tuloste -> (rivimuutokset/pv, commitit/pv, [(pvm, otsikko)])."""
    delta: dict[str, dict[str, int]] = {}
    commits: dict[str, int] = {}
    subjects: list[tuple[str, str]] = []
    day = None
    for line in text.splitlines():
        if line.startswith("C "):
            parts = line[2:].split(" ", 2)
            day = parts[0]
            commits[day] = commits.get(day, 0) + 1
            if len(parts) == 3 and re.fullmatch(r"[0-9a-f]{7,12}", parts[1]):   # "C päivä sha otsikko"
                subjects.append((day, parts[2], parts[1]))
            else:                                                             # "C päivä otsikko" (vanha muoto)
                subjects.append((day, " ".join(parts[1:]), ""))
            continue
        cols = line.split("\t")
        if day is None or len(cols) != 3 or not cols[0].isdigit() or not cols[1].isdigit():
            continue                                        # tyhjä rivi tai binääri ("-")
        cat = category(cols[2])
        if cat:
            d = delta.setdefault(day, dict.fromkeys(CATEGORIES, 0))
            d[cat] += int(cols[0]) - int(cols[1])
    return delta, commits, subjects


def build(delta, commits, subjects, today: date) -> dict:
    """Päiväsarja ensimmäisestä commitista tähän päivään, kumulatiiviset rivit, aukkopäivät täytettyinä."""
    if not commits:
        raise RuntimeError("historiassa ei ole committeja")
    first = date.fromisoformat(min(commits))
    last = max(today, date.fromisoformat(max(commits)))
    cum = dict.fromkeys(CATEGORIES, 0)
    days = []
    d = first
    while d <= last:
        k = d.isoformat()
        for c in CATEGORIES:
            cum[c] += delta.get(k, {}).get(c, 0)
        days.append({"date": k, "commits": commits.get(k, 0), **{c: max(0, cum[c]) for c in CATEGORIES}})
        d += timedelta(days=1)
    subjects = [t if len(t) == 3 else (t[0], t[1], "") for t in subjects]
    newest = list(subjects)                                # git log: uusin ensin
    order = list(reversed(subjects))                       # vanhin ensin, saman päivän järjestys säilyy
    stones = []
    for key, rx in MILESTONES:
        hit = next((day for day, s, _ in order if re.search(rx, s)), None)
        if hit:
            stones.append({"key": key, "date": hit})
    chronicle = []
    for key, rx in MILESTONES + CHRONICLE:
        hit = next(((day, sha) for day, s, sha in order if re.search(rx, s)), None)
        if hit:
            chronicle.append({"key": key, "date": hit[0], "sha": hit[1]})
    chronicle += [{"key": k, "date": d, "sha": ""} for k, d in DATE_MILESTONES if first.isoformat() <= d <= last.isoformat()]
    chronicle.sort(key=lambda m: m["date"])
    stones += [{"key": k, "date": d} for k, d in DATE_MILESTONES if first.isoformat() <= d <= last.isoformat()]
    stones.sort(key=lambda m: m["date"])                   # numerointi aikajärjestyksessä
    latest = days[-1]
    code = sum(latest[c] for c in CATEGORIES if c != "tests")
    return {"days": days, "milestones": stones, "commits": sum(commits.values()),
            "active_days": len(commits), "first": first.isoformat(),
            "totals": {c: latest[c] for c in CATEGORIES}, "code_lines": code, "test_lines": latest["tests"],
            "chronicle": chronicle,
            "recent": [{"date": d, "sha": h, "subject": s[:120]} for d, s, h in newest[:8]]}


def write_atomic(path: str, data: dict) -> None:
    os.makedirs(os.path.dirname(path), exist_ok=True)
    fd, tmp = tempfile.mkstemp(dir=os.path.dirname(path), suffix=".tmp")
    with os.fdopen(fd, "w", encoding="utf-8") as f:
        json.dump(data, f, ensure_ascii=False)
    os.chmod(tmp, 0o644)
    os.replace(tmp, path)


def main(argv: list[str] | None = None) -> int:
    ap = argparse.ArgumentParser()
    ap.add_argument("--out", default=os.environ.get("KASVU_OUT", "/home3/manalasd/public_html/data/kasvu.json"))
    ap.add_argument("--repo", default=".")
    a = ap.parse_args(argv)
    git = find_git()
    if not git:
        print("kasvu: git-ohjelmaa ei löytynyt, kaaviota ei päivitetty", file=sys.stderr)
        return 0
    try:
        out = subprocess.run([git, "-C", a.repo, "log", "--numstat", "--no-renames", "--format=C %ad %h %s",
                              "--date=short", "HEAD"], capture_output=True, text=True, timeout=120, check=True)
        data = build(*parse_log(out.stdout), datetime.now(timezone.utc).date())
        data["updated"] = datetime.now(timezone.utc).isoformat(timespec="seconds")
        write_atomic(a.out, data)
    except Exception as e:                                 # julkaisu ei kaadu kaavion takia
        print(f"kasvu: {e}", file=sys.stderr)
    return 0


if __name__ == "__main__":
    sys.exit(main())
