#!/usr/bin/env python3
"""Tietovirtakaavio arkkitehtuurisivulle: luetaan suoraan lähdekoodista, mistä data tulee ja minne se menee.

    ulkoinen lähde -> taustatyö (scripts/*.py) -> JSON-tiedosto -> sivu

  * Taustatyöt: scripts/*.py. Lähteet ovat koodissa olevien URL-osoitteiden palvelimet, tulokset
    public_html-polkujen JSON-tiedostot. Moduulivakiot AJO, LAHTEET ja TULOKSET kertovat sen, mitä
    URL-osoitteista ei näe (ajotapa, git-historia, sähköpostihälytys, GitHub-merkinnät).
  * Sivut: PHP-sivut ja niiden include-osat, jotka lukevat JSON-tiedoston suoraan tai apufunktion
    kautta (esim. laatu_data() -> laatu.json). Kommentit ja funktioiden rungot eivät tuota reunoja.

Ajetaan julkaisun yhteydessä (.cpanel.yml), joten kaavio vastaa aina verkossa olevaa versiota.
Ei koskaan kaada julkaisua. Vain vakiokirjasto.

    python3 scripts/tietovirta.py --repo . --out /home3/manalasd/public_html/data/tietovirta.json
"""
from __future__ import annotations

# Tietovirtakaavio (scripts/tietovirta.py): milloin ajetaan ja mitä muuta kuin URL-osoitteita luetaan/kirjoitetaan
AJO = "deploy"
LAHTEET = ["code"]

import argparse
import ast
import json
import os
import re
import sys
import tempfile
from datetime import datetime, timezone
from pathlib import Path

OWN = {"manalasdungeon.lv", "www.manalasdungeon.lv"}
IGNORE_HOSTS = {"127.0.0.1", "localhost", "github.com", "www.w3.org"}
# Tunnetut palvelimet yhdeksi solmuksi (esim. kaksi Open-Meteon rajapintaa)
HOSTS = {
    "data.gov.lv": ("lvgmc", "LVĢMC"),
    "api.open-meteo.com": ("openmeteo", "Open-Meteo"),
    "marine-api.open-meteo.com": ("openmeteo", "Open-Meteo"),
    "services.swpc.noaa.gov": ("noaa", "NOAA SWPC"),
    "api.github.com": ("github", "GitHub API"),
    "api.uptimerobot.com": ("uptimerobot", "UptimeRobot"),
    "www.googleapis.com": ("pagespeed", "Google PageSpeed"),
    "observatory-api.mdn.mozilla.net": ("observatory", "MDN Observatory"),
    "www.php.net": ("phpnet", "php.net"),
}
SPECIAL = {"git": "Git", "code": "Code", "site": "manalasdungeon.lv", "email": "E-mail", "errorlog": "error_log",
           "server": "Server · cPanel", "accesslog": "access_log"}
PAGES = {"index.php": "/", "portfolio.php": "/portfolio", "arhitektura.php": "/arhitektura",
         "vidzeme.php": "/vidzeme", "karte.php": "/karte", "hronika.php": "/hronika", "pranajama.php": "/pranajama", "vitrupe/index.php": "/vitrupe/", "blogi.php": "/blogi", "cv.php": "/cv",
         "statuss.php": "/statuss", "api_v1.php": "/api/v1"}
URL = re.compile(r"https?://([a-z0-9.-]+)", re.I)
OUT_JSON = re.compile(r"public_html/([\w./-]+\.json)")


# ---------- taustatyöt ----------

def _consts(tree: ast.Module) -> dict:
    out = {}
    for n in tree.body:
        if isinstance(n, ast.Assign) and len(n.targets) == 1 and isinstance(n.targets[0], ast.Name):
            if n.targets[0].id in ("AJO", "LAHTEET", "TULOKSET"):
                try:
                    out[n.targets[0].id] = ast.literal_eval(n.value)
                except ValueError:
                    pass
    return out


def scan_job(path: Path) -> dict | None:
    """Yksi scripts/*.py -> {id, run, sources, outputs}. Ilman AJO-vakiota ei ole taustatyö."""
    text = path.read_text(encoding="utf-8")
    c = _consts(ast.parse(text))
    if "AJO" not in c:
        return None
    hosts = {h.lower() for h in URL.findall(text)} - IGNORE_HOSTS
    sources = []
    for h in sorted(hosts - OWN):
        sid = HOSTS.get(h, (h, h))[0]
        if sid not in sources:
            sources.append(sid)
    if not sources and hosts & OWN:
        sources.append("site")                      # esim. valvonta lukee sivuston omia sivuja
    sources += [s for s in c.get("LAHTEET", []) if s not in sources]
    outputs = sorted({Path(p).name for p in OUT_JSON.findall(text)}) + list(c.get("TULOKSET", []))
    return {"id": path.stem, "run": c["AJO"], "sources": sources, "outputs": outputs}


# ---------- PHP: kuka lukee mitä ----------

def strip_php(src: str) -> str:
    """Kommentit pois (/* */, //, #) – yksinkertainen, riittää tämän sivuston koodille."""
    src = re.sub(r"/\*.*?\*/", " ", src, flags=re.S)
    return re.sub(r"(?m)(^|[^:'\"])(//|#)[^\n]*", r"\1", src)


def split_functions(src: str) -> tuple[dict[str, str], str]:
    """-> ({funktion nimi: runko}, koodi ilman funktioiden runkoja)."""
    funcs, rest, i = {}, [], 0
    for m in re.finditer(r"function\s+(\w+)\s*\([^)]*\)[^{;]*\{", src):
        if m.start() < i:
            continue
        depth, j = 1, m.end()
        while j < len(src) and depth:
            depth += {"{": 1, "}": -1}.get(src[j], 0)
            j += 1
        funcs[m.group(1)] = src[m.end():j]
        rest.append(src[i:m.start()])
        i = j
    rest.append(src[i:])
    return funcs, "".join(rest)


def php_reads(repo: Path, outputs: set[str]) -> dict[str, list[str]]:
    """Sivu (URL) -> JSON-tiedostot, jotka sivu tai sen include-osat lukevat."""
    files = {p: strip_php(p.read_text(encoding="utf-8", errors="replace"))
             for p in repo.rglob("*.php") if not any(x in p.parts for x in ("tests", "vendor", "node_modules"))}
    func_body: dict[str, str] = {}
    body_only: dict[Path, str] = {}
    for p, src in files.items():
        f, rest = split_functions(src)
        func_body.update(f)
        body_only[p] = rest

    def lit(text: str) -> set[str]:
        return {n for n in outputs if re.search(r"[/'\"]" + re.escape(n) + r"['\"]", text)}

    # Apufunktio -> luetut tiedostot (myös toisen apufunktion kautta, esim. testimaara -> laatu_data)
    func_json = {f: lit(b) for f, b in func_body.items()}
    for _ in range(4):
        for f, b in func_body.items():
            for g in list(func_json):
                if g != f and func_json[g] and re.search(rf"\b{g}\s*\(", b):
                    func_json[f] |= func_json[g]

    def reads(p: Path, seen: set) -> set[str]:
        if p in seen or p not in body_only:
            return set()
        seen.add(p)
        src = body_only[p]
        got = lit(src) | {j for f, js in func_json.items() if js and re.search(rf"\b{f}\s*\(", src) for j in js}
        for inc in re.findall(r"(?:include|require)(?:_once)?\s*\(?\s*__DIR__\s*\.\s*'([^']+\.php)'", src):
            got |= reads((p.parent / inc.lstrip("/")).resolve(), seen)
        return got

    out = {}
    for rel, url in PAGES.items():
        p = (repo / rel).resolve()
        if p in body_only:
            j = sorted(reads(p, set()))
            if j:
                out[url] = j
    return out


# ---------- kaavio ----------

def build(repo: Path) -> dict:
    jobs = [j for j in (scan_job(p) for p in sorted((repo / "scripts").glob("*.py"))) if j]
    order = {"cron-5min": 0, "cron-hourly": 1, "cron-daily": 2, "deploy": 3, "actions-schedule": 4, "actions-push": 5}
    jobs.sort(key=lambda j: (order.get(j["run"], 9), j["id"]))
    data_ids = [o for j in jobs for o in j["outputs"] if o.endswith(".json")]
    pages = php_reads(repo, set(data_ids))

    # Järjestys risteämien vähentämiseksi: lähteet ja data ensimmäisen käyttäjänsä mukaan
    sources, data = [], []
    for j in jobs:
        sources += [s for s in j["sources"] if s not in sources]
        data += [o for o in j["outputs"] if o not in data and o != "github"]
    page_list = sorted(pages, key=lambda u: min(data.index(d) for d in pages[u]))

    def label(sid: str) -> str:
        return SPECIAL.get(sid) or next((v[1] for v in HOSTS.values() if v[0] == sid), sid)

    edges = []
    for j in jobs:
        edges += [[s, j["id"]] for s in j["sources"]]
        edges += [[j["id"], o] for o in j["outputs"]]
    for u in page_list:
        edges += [[d, u] for d in pages[u]]
    return {
        "sources": [{"id": s, "label": label(s)} for s in sources],
        "jobs": [{"id": j["id"], "run": j["run"]} for j in jobs],
        "data": [{"id": d, "label": SPECIAL.get(d, d)} for d in data],
        "pages": [{"id": u} for u in page_list],
        "edges": edges,
    }


def write_atomic(path: str, obj: dict) -> None:
    os.makedirs(os.path.dirname(path), exist_ok=True)
    fd, tmp = tempfile.mkstemp(dir=os.path.dirname(path), suffix=".tmp")
    with os.fdopen(fd, "w", encoding="utf-8") as f:
        json.dump(obj, f, ensure_ascii=False)
    os.chmod(tmp, 0o644)
    os.replace(tmp, path)


def main(argv: list[str] | None = None) -> int:
    ap = argparse.ArgumentParser()
    ap.add_argument("--repo", default=".")
    ap.add_argument("--out", default=os.environ.get("TIETOVIRTA_OUT", "/home3/manalasd/public_html/data/tietovirta.json"))
    a = ap.parse_args(argv)
    try:
        d = build(Path(a.repo).resolve())
        d["updated"] = datetime.now(timezone.utc).isoformat(timespec="seconds")
        write_atomic(a.out, d)
    except Exception as e:                                  # julkaisu ei kaadu kaavion takia
        print(f"tietovirta: {e}", file=sys.stderr)
    return 0


if __name__ == "__main__":
    sys.exit(main())
