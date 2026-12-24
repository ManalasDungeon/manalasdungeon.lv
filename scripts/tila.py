#!/usr/bin/env python3
"""Tilapaneeli (/statuss): kerää palvelimen ja sivuston tilan 5 minuutin välein.

Kirjoittaa kaksi tiedostoa:
  * public_html/data/tila.json — julkinen osa: kuorma ja muisti prosentteina, sivun vasteaika,
    liikenne tunneittain (ihmiset/robotit), taustatöiden tila, varmuuskopion ikä ja 24 h historia.
  * Tietoturva (julkinen): HTTPS-varmenteen voimassaolo, tietoturvaotsakkeet etusivun vastauksesta
    ja security.txt:n Expires. Ylläpidolle php.netin uusin versio haaroittain (kaksi kertaa vuorokaudessa).
  * ~/scripts/tila_yksityinen.json — vain ylläpidolle (verkkojuuren ulkopuolella, oikeudet 600):
    cPanelin resurssit rajoineen, kansioiden koot, virhelokien yhteenveto, varmuuskopiot,
    suosituimmat sivut ja 404-osoitteet. PHP näyttää sen vain passkeyllä kirjautuneelle.

Lähteet ovat valinnaisia: puuttuva tai epäonnistunut osa jätetään pois tai edellinen tieto
säilyy. IP-osoitteita ei tallenneta (vain lukumäärä). Vain vakiokirjasto.

  Cron:      */5 * * * *  ~/virtualenv/pytest/3.13/bin/python ~/scripts/tila.py
  Tarkistus: python3 tila.py --tarkista   (tulostaa mitä löytyi, ei kirjoita mitään)
"""
from __future__ import annotations

# Tietovirtakaavio (scripts/tietovirta.py): milloin ajetaan ja mitä muuta kuin URL-osoitteita luetaan/kirjoitetaan
AJO = "cron-5min"
LAHTEET = ["site", "server", "errorlog", "accesslog"]

import argparse
import glob
import json
import os
import re
import socket
import ssl
import subprocess
import sys
import tempfile
import time
import urllib.request
from collections import Counter
from datetime import datetime, timedelta, timezone
from zoneinfo import ZoneInfo

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
import virhevahti as vv  # noqa: E402  (sama kansio: lokien haku ja virherivien muoto)

HOME = os.environ.get("TILA_HOME", "/home3/manalasd")
WEB = f"{HOME}/public_html"
OUT = os.environ.get("TILA_OUT", "/home3/manalasd/public_html/data/tila.json")
PRIVATE_OUT = os.environ.get("TILA_YKSITYINEN", f"{HOME}/scripts/tila_yksityinen.json")
SITE = "https://manalasdungeon.lv/"
UA = "manalasdungeon-tila/1.0"
PROC = os.environ.get("TILA_PROC", "/proc")
INTERVAL = 300                       # cronin väli sekunteina
HISTORY = 288                        # 24 h viiden minuutin välein
HOURLY = timedelta(minutes=55)       # kansioiden koot kerran tunnissa (uapi joka ajolla: tilin CPU ja muisti)
USAGE_FRESH = timedelta(minutes=15)  # tätä vanhempia cPanel-lukuja ei näytetä julkisessa osassa
LOG_TAIL = 20_000_000                # tavua access-lokin lopusta
ERR_TAIL = 1_000_000                 # tavua virhelokin lopusta
# cPanel: ~/access-logs -> domlogs/<tili>/ (manalasdungeon.lv ja manalasdungeon.lv-ssl_log; muut verkkotunnukset pois)
ACCESS_PATTERNS = [f"{HOME}/access-logs/manalasdungeon.lv*", f"{HOME}/access-logs/www.manalasdungeon.lv*"]
# cPanelin resurssirivit, jotka kiinnostavat (CloudLinuxin lve*-rivit aina mukaan); muut (sähköpostilistat ym.) pois
UAPI_KEEP = ["disk_usage", "cachedmysqldiskusage", "bandwidth", "filesusage", "mysql_databases", "email_accounts"]

HOST = "manalasdungeon.lv"
SECURITY_TXT = f"{WEB}/.well-known/security.txt"
PHP_BRANCHES = ["8.3", "8.4", "8.5", "8.6"]
PHP_RELEASES = "https://www.php.net/releases/?json&version="
PHP_CHECK = timedelta(hours=11, minutes=55)  # php.net kaksi kertaa vuorokaudessa (julkaisut 4 viikon välein)
# Tietoturvaotsakkeet: (otsake pienillä kirjaimilla, näyttönimi, vaadittu arvon osa tai None)
SEC_HEADERS = [("strict-transport-security", "HSTS", "max-age="), ("content-security-policy", "CSP", None),
               ("x-frame-options", "X-Frame-Options", None), ("x-content-type-options", "nosniff", "nosniff"),
               ("referrer-policy", "Referrer-Policy", None), ("permissions-policy", "Permissions-Policy", None)]

# Taustatyöt: tunnus -> (ajoväli minuutteina tai None = julkaisussa, tiedosto josta viimeisin ajo näkyy)
JOBS = [
    ("tila", 5, None),
    ("laika_dati", 60, f"{WEB}/vitrupe/data/laiks.json"),
    ("laatu", 60, f"{WEB}/data/laatu.json"),
    ("virhevahti", 60, f"{HOME}/scripts/.virhevahti_tila.json"),
    ("github_aktiivisuus", 1440, f"{WEB}/data/github.json"),
    ("varmuuskopio", 10080, f"{HOME}/varmuuskopiot/manalas-*.sql.gz"),
    ("palautustesti", 10080, f"{HOME}/varmuuskopiot/palautustesti.json"),
    ("linkkivahti", 44640, f"{HOME}/scripts/.linkkivahti_tulos.json"),   # kerran kuussa (cron 15 6 1 * *)
    ("kasvu", None, f"{WEB}/data/kasvu.json"),
]

# Tietolähteiden sisältö: tiedosto voi päivittyä joka tunti, vaikka sen sisältämä havainto olisi vanha
# (esim. LVĢMC ei julkaise). (työ, tunnus, tiedosto, polku JSONissa, suurin sallittu ikä); "*" = listan kaikki.
# Ajat ovat joko ISO 8601 -muodossa tai "YYYY-MM-DD HH:MM" Riian aikaa (laika_dati.lv_time).
SOURCES = [
    ("laika_dati", "havainto", f"{WEB}/vitrupe/data/laiks.json", ("observation", "time"), timedelta(hours=3)),
    ("laika_dati", "ennuste", f"{WEB}/vitrupe/data/laiks.json", ("current", "time"), timedelta(hours=3)),
    ("laika_dati", "joet", f"{WEB}/vitrupe/data/vidzeme.json", ("rivers", "*", "time"), timedelta(hours=6)),
    ("laatu", "pagespeed", f"{WEB}/data/laatu.json", ("pagespeed", "time"), timedelta(hours=50)),
]
RIGA = ZoneInfo("Europe/Riga")
# Sähköpostihälytys myöhästyneistä töistä ja vanhentuneista lähteistä (virhevahdin vastaanottaja).
# tila hälyttäisi itsestään vain, jos se pyörii; kasvu ajetaan vain julkaisussa.
ALERT_SKIP = {"tila", "kasvu"}
ALERT_REPEAT = timedelta(hours=24)

BOT = re.compile(r"bot|crawl|spider|slurp|curl|wget|python|httpx|go-http|java/|libwww|scan|monitor|uptime|"
                 r"headless|lighthouse|preview|facebookexternalhit|feed|fetch|okhttp|axios|zgrab|nmap|masscan", re.I)
ASSET = re.compile(r"\.(css|js|mjs|map|png|jpe?g|webp|avif|gif|svg|ico|woff2?|ttf|json|xml|txt|wav|mp3|mp4|pdf|zip|gz)$", re.I)
# 1.2.3.4 - - [17/Dec/2026:14:03:11 +0200] "GET /joga?lang=fi HTTP/2" 200 5120 "-" "Mozilla/5.0 …"
ACCESS = re.compile(r'^(?P<ip>\S+) \S+ \S+ \[(?P<time>[^\]]+)\] "(?P<method>[A-Z]+) (?P<path>\S+)[^"]*" '
                    r'(?P<status>\d{3}) (?P<bytes>\d+|-)(?: "[^"]*" "(?P<ua>[^"]*)")?')


# ---------- palvelin ----------

def read_loadavg(proc: str = PROC) -> dict | None:
    try:
        with open(f"{proc}/loadavg", encoding="ascii") as f:
            p = f.read().split()
        run, total = (p[3].split("/") + ["0"])[:2]
        return {"load": [float(p[0]), float(p[1]), float(p[2])], "procs": [int(run), int(total)]}
    except (OSError, ValueError, IndexError):
        return None


def read_meminfo(proc: str = PROC) -> dict | None:
    """-> {total_kb, avail_kb, pct, swap_pct}. CloudLinuxissa /proc/meminfo näyttää tilin oman rajan."""
    try:
        with open(f"{proc}/meminfo", encoding="ascii") as f:
            m = {k.strip(): int(v.split()[0]) for k, v in (ln.split(":", 1) for ln in f if ":" in ln)}
    except (OSError, ValueError):
        return None
    total = m.get("MemTotal", 0)
    if total <= 0:
        return None
    avail = m.get("MemAvailable", m.get("MemFree", 0) + m.get("Buffers", 0) + m.get("Cached", 0))
    st, sf = m.get("SwapTotal", 0), m.get("SwapFree", 0)
    return {"total_kb": total, "avail_kb": avail, "pct": round((total - avail) / total * 100, 1),
            "swap_pct": round((st - sf) / st * 100, 1) if st > 0 else None}


def read_uptime(proc: str = PROC) -> int | None:
    try:
        with open(f"{proc}/uptime", encoding="ascii") as f:
            return int(float(f.read().split()[0]))
    except (OSError, ValueError, IndexError):
        return None


def measure(url: str = SITE, timeout: int = 20) -> dict | None:
    """Etusivun vasteaika palvelimelta itseltään: ensimmäinen tavu (TTFB) ja koko sivu, ms."""
    ctx = ssl.create_default_context()
    ctx.minimum_version = ssl.TLSVersion.TLSv1_2
    req = urllib.request.Request(url, headers={"User-Agent": UA, "Accept-Encoding": "identity"})
    t0 = time.perf_counter()
    try:
        with urllib.request.urlopen(req, timeout=timeout, context=ctx) as r:
            ttfb = time.perf_counter() - t0
            body = r.read()
            total = time.perf_counter() - t0
            return {"ttfb_ms": round(ttfb * 1000), "total_ms": round(total * 1000), "status": r.status, "bytes": len(body),
                    "headers": check_headers({k.lower(): v for k, v in r.headers.items()})}
    except Exception as e:                                   # verkko, TLS, HTTP-virhe
        code = getattr(e, "code", None)
        return {"ttfb_ms": None, "total_ms": None, "status": int(code) if isinstance(code, int) else 0, "bytes": 0}


def check_headers(h: dict[str, str]) -> dict[str, bool]:
    """Tietoturvaotsakkeet: {näyttönimi: löytyikö (ja onko vaadittu arvo mukana)}."""
    return {label: key in h and (need is None or need in h[key].lower()) for key, label, need in SEC_HEADERS}


def cert_info(host: str = HOST, timeout: int = 10) -> dict | None:
    """HTTPS-varmenteen voimassaolo: {days, expires, issuer}. Varmenne tarkistetaan normaalisti (ei ohitusta)."""
    ctx = ssl.create_default_context()
    ctx.minimum_version = ssl.TLSVersion.TLSv1_2
    try:
        with socket.create_connection((host, 443), timeout=timeout) as s, ctx.wrap_socket(s, server_hostname=host) as t:
            c = t.getpeercert()
    except (OSError, ssl.SSLError):
        return None
    return parse_cert(c, time.time())


def parse_cert(c: dict, now: float) -> dict | None:
    try:
        exp = ssl.cert_time_to_seconds(c["notAfter"])
    except (KeyError, ValueError, TypeError):
        return None
    issuer = next((v for rdn in c.get("issuer", ()) for k, v in rdn if k == "organizationName"), "")
    return {"days": int((exp - now) // 86400), "expires": iso(exp), "issuer": issuer}


def security_txt(path: str = SECURITY_TXT, now: datetime | None = None) -> dict | None:
    """security.txt:n Expires-kenttä -> {days, expires}."""
    try:
        with open(path, encoding="utf-8") as f:
            m = re.search(r"^Expires:\s*(\S+)", f.read(), re.M | re.I)
        t = datetime.fromisoformat(m.group(1).replace("Z", "+00:00")) if m else None
    except (OSError, ValueError):
        return None
    if t is None:
        return None
    now = now or datetime.now(timezone.utc)
    return {"days": int((t - now).total_seconds() // 86400), "expires": t.astimezone(timezone.utc).isoformat(timespec="seconds")}


def fetch_php_latest(branches: list[str] = PHP_BRANCHES, timeout: int = 20) -> dict[str, str]:
    """php.netin uusin julkaisu kustakin haarasta: {'8.4': '8.4.29', ...}."""
    ctx = ssl.create_default_context()
    ctx.minimum_version = ssl.TLSVersion.TLSv1_2
    out = {}
    for b in branches:
        req = urllib.request.Request(PHP_RELEASES + b, headers={"User-Agent": UA})
        try:
            with urllib.request.urlopen(req, timeout=timeout, context=ctx) as r:
                v = json.loads(r.read().decode("utf-8")).get("version")
        except Exception:
            continue
        if isinstance(v, str) and re.fullmatch(r"\d+\.\d+\.\d+", v) and v.startswith(b + "."):
            out[b] = v
    return out


def parse_uapi(text: str) -> list[dict]:
    """uapi ResourceUsage get_usages -> [{id, label, usage, max, fmt}] (max None = rajaton)."""
    d = json.loads(text)
    rows = (d.get("result") or {}).get("data") or []
    out = []
    for r in rows:
        if not isinstance(r, dict) or r.get("usage") is None:
            continue
        try:
            usage = float(r["usage"])
            mx = float(r["maximum"]) if r.get("maximum") not in (None, "", "unlimited") else None
        except (TypeError, ValueError):
            continue
        rid = str(r.get("id", ""))
        if rid not in UAPI_KEEP and not rid.startswith("lve"):
            continue
        out.append({"id": rid, "label": str(r.get("description", r.get("id", ""))),
                    "usage": usage, "max": mx, "fmt": str(r.get("formatter") or "")})
    order = {k: i for i, k in enumerate(UAPI_KEEP)}
    return sorted(out, key=lambda u: order.get(u["id"], len(order)))


def fetch_uapi() -> list[dict] | None:
    try:
        p = subprocess.run(["uapi", "--output=json", "ResourceUsage", "get_usages"],
                           capture_output=True, text=True, timeout=30, check=False)
        return parse_uapi(p.stdout) if p.returncode == 0 and p.stdout.strip() else None
    except (OSError, ValueError, subprocess.SubprocessError):
        return None


def usage_pct(usages: list[dict] | None, *ids: str) -> float | None:
    """Käyttö prosentteina tilin rajasta (julkiseen osaan vain prosentti, ei rajaa)."""
    for u in usages or []:
        if u["id"] in ids and u["max"]:
            return round(u["usage"] / u["max"] * 100, 1)
    return None


def disk_pct(usages: list[dict] | None) -> float | None:
    return usage_pct(usages, "disk_usage", "disk")


def dir_sizes(root: str, top: int = 10) -> dict:
    """public_html:n ylimmän tason kansiot ja tiedostot koon mukaan (symbolisia linkkejä ei seurata)."""
    items: dict[str, int] = {}
    try:
        entries = list(os.scandir(root))
    except OSError:
        return {"total": 0, "items": []}
    for e in entries:
        try:
            if e.is_symlink():
                continue
            if e.is_file():
                items["(tiedostot)"] = items.get("(tiedostot)", 0) + e.stat().st_size
            elif e.is_dir():
                n = 0
                for dp, _dn, fn in os.walk(e.path):
                    for f in fn:
                        try:
                            n += os.lstat(os.path.join(dp, f)).st_size
                        except OSError:
                            pass
                items[e.name + "/"] = n
        except OSError:
            continue
    ordered = sorted(items.items(), key=lambda kv: -kv[1])
    return {"total": sum(items.values()), "items": [[k, v] for k, v in ordered[:top]]}


# ---------- taustatyöt ja varmuuskopiot ----------

def newest_mtime(pattern: str) -> float | None:
    files = [f for f in glob.glob(pattern) if os.path.isfile(f)]
    return max((os.path.getmtime(f) for f in files), default=None)


def job_state(period_min: int | None, age_s: float | None) -> str:
    if age_s is None:
        return "missing"
    if period_min is None:
        return "ok"
    return "ok" if age_s <= period_min * 60 * 2 + INTERVAL else "late"


def jobs_status(now: datetime, jobs: list = JOBS, sources: list[dict] | None = None) -> list[dict]:
    """Työn tila tiedoston muokkausajasta. Jos työ ajaa ajallaan mutta sen tuottama sisältö on vanhaa
    (sources), työ merkitään myöhässä olevaksi: "stale" kertoo lähteet ja "data" vanhimman sisällön ajan."""
    out = []
    for jid, period, path in jobs:
        t = now.timestamp() if path is None else newest_mtime(path)
        if t is None and jid in VALINNAISET_TYOT:
            continue
        age = None if t is None else max(0.0, now.timestamp() - t)
        j = {"id": jid, "every": period, "last": None if t is None else iso(t),
             "age": None if age is None else int(age), "state": job_state(period, age)}
        vanhat = [s for s in (sources or []) if s["job"] == jid and s["state"] != "ok"]
        if vanhat and j["state"] == "ok":
            j["state"] = "late"
            j["stale"] = [s["id"] for s in vanhat]
            ajat = [s["time"] for s in vanhat if s["time"]]
            j["data"] = min(ajat) if ajat else None
        out.append(j)
    return out


HISTORIA_PAIVAT = 30
ILMAN_PROSENTTIA = {"tila", "kasvu"}           # tila mittaa itseään, kasvu ajetaan vain julkaisussa


def job_history(prev: object, jobs: list[dict], now: datetime, days: int = HISTORIA_PAIVAT) -> dict:
    """Taustatöiden onnistumishistoria: {työ: {"YYYY-MM-DD": [ajallaan, mittauksia]}} Riian päivinä.
    Jokainen tila.py-ajo (5 min välein) on yksi mittaus; päivät, jotka ovat yli `days` vanhoja, poistuvat."""
    prev = prev if isinstance(prev, dict) else {}
    paiva = now.astimezone(RIGA).date()
    raja = (paiva - timedelta(days=days - 1)).isoformat()
    tanaan = paiva.isoformat()
    out: dict = {}
    for j in jobs:
        jid = j.get("id")
        if not isinstance(jid, str) or jid in ILMAN_PROSENTTIA:
            continue
        vanha = prev.get(jid) if isinstance(prev.get(jid), dict) else {}
        h = {d: v for d, v in vanha.items() if isinstance(d, str) and d >= raja and isinstance(v, list) and len(v) == 2}
        ok, n = h.get(tanaan, [0, 0])
        h[tanaan] = [ok + (1 if j.get("state") == "ok" else 0), n + 1]
        out[jid] = dict(sorted(h.items()))
    return out


def on_time_pct(history: dict, jid: str) -> tuple[float | None, int]:
    """(ajallaan-prosentti, päivien määrä) historiasta; (None, 0), jos mittauksia ei ole."""
    h = history.get(jid) if isinstance(history, dict) else None
    if not isinstance(h, dict) or not h:
        return None, 0
    ok = sum(v[0] for v in h.values())
    n = sum(v[1] for v in h.values())
    return (round(ok / n * 100, 1) if n else None), len(h)


def parse_time(s: object) -> datetime | None:
    """ISO 8601 (vyöhykkeellä tai ilman = UTC) tai laika_datin "YYYY-MM-DD HH:MM" Riian aikaa."""
    if not isinstance(s, str) or not s:
        return None
    try:
        if "T" in s:
            d = datetime.fromisoformat(s.replace("Z", "+00:00"))
            return d if d.tzinfo else d.replace(tzinfo=timezone.utc)
        return datetime.strptime(s, "%Y-%m-%d %H:%M").replace(tzinfo=RIGA)
    except ValueError:
        return None


def content_time(d: object, path: tuple) -> datetime | None:
    """JSONin aikaleima polusta; "*" käy listan läpi ja palauttaa tuoreimman."""
    if not path:
        return parse_time(d)
    head, rest = path[0], path[1:]
    if head == "*":
        ajat = [t for x in (d if isinstance(d, list) else []) if (t := content_time(x, rest))]
        return max(ajat) if ajat else None
    return content_time(d.get(head), rest) if isinstance(d, dict) else None


def sources_status(now: datetime, sources: list = SOURCES) -> list[dict]:
    """Lähteen tila: ok, stale (sisältö yli rajan vanha) tai missing (aikaleima puuttuu).
    Puuttuva tiedosto ohitetaan: sen hoitaa työn oma tila (missing)."""
    out, luetut = [], {}
    for job, sid, path, jpath, limit in sources:
        if path not in luetut:
            luetut[path] = load(path) if os.path.isfile(path) else None
        d = luetut[path]
        if d is None:
            continue
        t = content_time(d, jpath)
        age = None if t is None else max(0, int((now - t).total_seconds()))
        out.append({"id": sid, "job": job, "time": t.isoformat(timespec="seconds") if t else None, "age": age,
                    "state": "missing" if t is None else ("ok" if age <= limit.total_seconds() else "stale")})
    return out


def job_alerts(jobs: list[dict], prev: dict | None, now: datetime) -> tuple[dict, list[dict], list[dict]]:
    """Mitkä työt hälytetään nyt ja mitkä ovat korjautuneet. Sama työ hälytetään uudelleen aikaisintaan
    vuorokauden päästä; korjautumisesta ilmoitetaan, jos siitä oli hälytetty.
    Palauttaa (uusi tila tallennettavaksi, hälytettävät, korjautuneet)."""
    prev = prev if isinstance(prev, dict) else {}
    nyt = now.isoformat(timespec="seconds")
    tila, huonot, korjautuneet = {}, [], []
    for j in jobs:
        jid = j.get("id")
        if jid in ALERT_SKIP:
            continue
        p = prev.get(jid) if isinstance(prev.get(jid), dict) else {}
        if j.get("state") == "ok":
            if p.get("sent"):
                korjautuneet.append(j)
            continue
        lahetetty = parse_time(p.get("sent"))
        ajossa = lahetetty is None or now - lahetetty >= ALERT_REPEAT
        tila[jid] = {"state": j.get("state"), "since": p.get("since") or nyt, "sent": nyt if ajossa else p.get("sent")}
        if ajossa:
            huonot.append(j)
    return tila, huonot, korjautuneet


OTSAKE_ID = "turvaotsakkeet"
VOIMASSA_ID = "voimassaolo"
VARMENNE_MIN_PV = 14          # HTTPS-varmenne uusiutuu yleensä automaattisesti ~30 pv ennen; alle 14 pv = uusinta jumissa
SECTXT_MIN_PV = 30            # security.txt:n Expires päivitetään käsin kerran vuodessa


def validity_issue(cert: dict | None, sectxt: dict | None) -> dict | None:
    """Varmenteen ja security.txt:n voimassaolo hälytettävänä kohteena (job_alerts). None, kun kumpaakaan
    ei saatu mitattua (verkkovirhe) — silloin aiempi hälytystila säilyy."""
    if not isinstance(cert, dict) and not isinstance(sectxt, dict):
        return None
    vanhenee = []
    if isinstance(cert, dict) and isinstance(cert.get("days"), int) and cert["days"] < VARMENNE_MIN_PV:
        vanhenee.append({"mika": "HTTPS-varmenne", "days": cert["days"], "expires": cert.get("expires")})
    if isinstance(sectxt, dict) and isinstance(sectxt.get("days"), int) and sectxt["days"] < SECTXT_MIN_PV:
        vanhenee.append({"mika": "security.txt", "days": sectxt["days"], "expires": sectxt.get("expires")})
    return {"id": VOIMASSA_ID, "state": "vanhenee" if vanhenee else "ok", "expiring": vanhenee}


def header_issue(headers: dict | None) -> dict | None:
    """Tietoturvaotsakkeet hälytettävänä kohteena (job_alerts): puuttuva otsake = vika. None, kun mittausta ei ole
    (vasteajan mittaus epäonnistui) — silloin ei hälytetä otsakkeista eikä niiden korjautumisesta."""
    if not isinstance(headers, dict) or not headers:
        return None
    puuttuu = [k for k, ok in headers.items() if not ok]
    return {"id": OTSAKE_ID, "state": "puuttuu" if puuttuu else "ok", "missing": puuttuu}


def alert_message(huonot: list[dict], korjautuneet: list[dict], host: str = HOST) -> tuple[str, str]:
    if huonot:
        otsakkeet = [j for j in huonot if j.get("id") == OTSAKE_ID]
        voimassa = [j for j in huonot if j.get("id") == VOIMASSA_ID]
        tyot = [j for j in huonot if j.get("id") not in (OTSAKE_ID, VOIMASSA_ID)]
        osat = []
        if [j for j in tyot if not j.get("virhe")]:
            osat.append("Taustatyö myöhässä: " + ", ".join(j["id"] for j in tyot if not j.get("virhe")))
        if [j for j in tyot if j.get("virhe")]:
            osat.append("Epäonnistui: " + ", ".join(j["id"] for j in tyot if j.get("virhe")))
        if otsakkeet:
            osat.append("Tietoturvaotsake puuttuu: " + ", ".join(otsakkeet[0].get("missing") or []))
        if voimassa:
            osat.append("Vanhenee pian: " + ", ".join(f"{v['mika']} {v['days']} pv" for v in voimassa[0].get("expiring") or []))
        subject = f"[{host}] " + " · ".join(osat)
        rivit = [f"Tilaseuranta huomasi {len(huonot)} ongelmaa sivustolla {host}." if len(huonot) > 1
                 else f"Tilaseuranta huomasi ongelman sivustolla {host}.", ""]
        for j in otsakkeet:
            rivit.append("• tietoturvaotsakkeet: etusivun vastauksesta puuttuu " + ", ".join(j.get("missing") or []))
            rivit.append("  tarkista .htaccess (Header set …) ja PHP:n CSP-otsake (includes/bootstrap.php)")
        for j in voimassa:
            for v in j.get("expiring") or []:
                rivit.append(f"• {v['mika']} vanhenee {v['days']} päivän päästä ({v.get('expires') or '—'})")
                rivit.append("  varmenne: cPanel → SSL/TLS Status → Run AutoSSL" if v["mika"].startswith("HTTPS")
                             else "  security.txt: päivitä Expires-rivi (.well-known/security.txt) ja vie repoon")
        for j in tyot:
            if j.get("virhe"):
                rivit.append(f"• {j['id']}: {j['virhe']}")
                rivit.append(f"  viimeisin ajo {j.get('last') or '—'}")
            elif j.get("stale"):
                rivit.append(f"• {j['id']}: ajo kulkee, mutta tiedot ovat vanhentuneet ({', '.join(j['stale'])})")
                rivit.append(f"  uusin sisältö {j.get('data') or 'puuttuu'}, viimeisin ajo {j.get('last') or '—'}")
            else:
                rivit.append(f"• {j['id']}: {'ei ajoja' if j.get('state') == 'missing' else 'myöhässä'}")
                rivit.append(f"  viimeisin ajo {j.get('last') or '—'}")
        if korjautuneet:
            rivit += ["", "Korjautuneet: " + ", ".join(j["id"] for j in korjautuneet)]
        rivit += ["", "Sama työ hälytetään uudelleen aikaisintaan vuorokauden päästä. Tilasivu: https://" + host + "/statuss"]
    else:
        subject = f"[{host}] Valvonta taas kunnossa: " + ", ".join(j["id"] for j in korjautuneet)
        rivit = ["Aiemmin hälytetyt kohteet toimivat taas: " + ", ".join(j["id"] for j in korjautuneet) + "."]
    return subject, "\n".join(rivit)


RESTORE_FILE = f"{HOME}/varmuuskopiot/palautustesti.json"
VALINNAISET_TYOT = {"palautustesti", "linkkivahti"}   # näytetään vasta, kun työ on ajettu kerran


def restore_result(path: str = RESTORE_FILE) -> dict | None:
    """Palautustestin tulos (varmuuskopio/palautustesti.php): julkinen yhteenveto ilman virhetekstejä."""
    d = load(path)
    if not d or "ok" not in d:
        return None
    return {"time": d.get("time"), "ok": bool(d.get("ok")), "tables": int(d.get("tables") or 0),
            "rows": int(d.get("rows") or 0)}


def apply_restore(jobs: list[dict], result: dict | None, errors: list | None = None) -> None:
    """Epäonnistunut palautustesti merkitään työn tilaan (late + virhe), jotta job_alerts hälyttää siitä."""
    for j in jobs:
        if j.get("id") == "palautustesti" and result is not None and not result["ok"] and j.get("state") == "ok":
            j["state"] = "late"
            j["virhe"] = "; ".join(str(e) for e in (errors or [])[:3]) or "palautus epäonnistui"


def backups(pattern: str = f"{HOME}/varmuuskopiot/manalas-*.sql.gz") -> list[dict]:
    files = [f for f in glob.glob(pattern) if os.path.isfile(f)]
    files.sort(key=os.path.getmtime, reverse=True)
    return [{"name": os.path.basename(f), "bytes": os.path.getsize(f), "time": iso(os.path.getmtime(f))} for f in files]


# ---------- virhelokit ----------

def err_time(s: str) -> datetime | None:
    """'16-Dec-2026 14:03:11 Europe/Riga' -> aware datetime."""
    p = s.split()
    try:
        t = datetime.strptime(f"{p[0]} {p[1]}", "%d-%b-%Y %H:%M:%S")
        try:
            tz = ZoneInfo(p[2]) if len(p) > 2 else timezone.utc
        except Exception:
            tz = timezone.utc
        return t.replace(tzinfo=tz)
    except (ValueError, IndexError):
        return None


def tail(path: str, limit: int) -> str:
    with open(path, "rb") as f:
        f.seek(0, os.SEEK_END)
        size = f.tell()
        f.seek(max(0, size - limit))
        data = f.read()
    if size > limit and b"\n" in data:
        data = data[data.index(b"\n") + 1:]                 # ensimmäinen rivi voi olla katkennut
    return data.decode("utf-8", errors="replace")


def errors_summary(logs: list[str], now: datetime, home: str = HOME) -> dict:
    """Virheet viimeisen 24 h ajalta: määrä lokeittain ja tasoittain sekä yleisimmät virheet."""
    since = now - timedelta(hours=24)
    per_log, levels, sigs = [], Counter(), {}
    for path in logs:
        try:
            text = tail(path, ERR_TAIL)
            size = os.path.getsize(path)
        except OSError:
            continue
        n, last = 0, None
        for line in text.splitlines():
            m = vv.LINE.match(line)
            level = m.group("level") if m else None
            if not m:
                m = vv.APP_LINE.match(line)
                level = vv.APP_LEVEL if m else None
            if not m:
                continue
            t = err_time(m.group("time"))
            if t is None or t < since:
                continue
            msg = m.group("msg")
            file = m.groupdict().get("file")
            ln = m.groupdict().get("line")
            n += 1
            last = t
            levels[level] += 1
            key = vv.signature(level, msg, file, ln)
            s = sigs.setdefault(key, {"level": level, "msg": msg[:200], "file": _short(file, home),
                                      "line": ln, "count": 0, "last": None})
            s["count"] += 1
            s["last"] = t.astimezone(timezone.utc).isoformat(timespec="seconds")
        per_log.append({"log": _short(path, home), "bytes": size, "n24": n,
                        "last": last.astimezone(timezone.utc).isoformat(timespec="seconds") if last else None})
    top = sorted(sigs.values(), key=lambda s: (-vv.SEVERITY.get(s["level"], 0), -s["count"]))[:8]
    return {"total": sum(levels.values()), "levels": dict(levels), "logs": per_log, "top": top}


def _short(p: str | None, home: str) -> str | None:
    if not p:
        return p
    return p.replace(home + "/public_html/", "").replace(home + "/", "~/")


# ---------- access-loki ----------

def access_time(s: str) -> datetime | None:
    try:
        return datetime.strptime(s, "%d/%b/%Y:%H:%M:%S %z")
    except ValueError:
        return None


def is_bot(ua: str | None) -> bool:
    return not ua or ua == "-" or bool(BOT.search(ua))


def bot_family(ua: str | None) -> str:
    if not ua or ua == "-":
        return "(tyhjä)"
    m = re.search(r"([A-Za-z][\w.-]*(?:bot|crawler|spider|Slurp))", ua, re.I) or re.match(r"([\w.-]+)", ua)
    return m.group(1)[:40] if m else ua[:40]


def traffic_summary(lines, now: datetime) -> tuple[dict, dict]:
    """-> (julkinen, yksityinen). Sivupyynnöt tunneittain ihmiset/robotit, tilakoodit, siirretyt tavut.
    Omat mittaukset (UA) ja paneelin oma päivityspyyntö (osa=1) jätetään pois."""
    since = now - timedelta(hours=24)
    start_hour = (now - timedelta(hours=23)).replace(minute=0, second=0, microsecond=0)
    hours = [[0, 0] for _ in range(24)]
    status = Counter()
    total = byt = 0
    pages, notfound, bots, ips = Counter(), Counter(), Counter(), set()
    for line in lines:
        m = ACCESS.match(line)
        if not m:
            continue
        t = access_time(m.group("time"))
        if t is None or t < since or t > now + timedelta(minutes=5):
            continue
        ua = m.group("ua")
        path = m.group("path")
        if ua and ua.startswith(UA) or "osa=1" in path:
            continue
        total += 1
        code = int(m.group("status"))
        status[f"{code // 100}xx"] += 1
        byt += int(m.group("bytes")) if m.group("bytes") != "-" else 0
        bot = is_bot(ua)
        if bot:
            bots[bot_family(ua)] += 1
        else:
            ips.add(m.group("ip"))
        bare = path.split("?", 1)[0]
        page = m.group("method") in ("GET", "HEAD") and not ASSET.search(bare) and not bare.startswith(
            ("/laskuri.php", "/csp-raportti.php", "/passkey/api", "/.well-known/"))
        if code == 404:
            notfound[bare[:120]] += 1
        if page and code < 400:
            idx = int((t - start_hour).total_seconds() // 3600)
            if 0 <= idx < 24:
                hours[idx][1 if bot else 0] += 1
            if not bot:
                pages[bare[:120]] += 1
    public = {"hours": hours, "start": start_hour.astimezone(timezone.utc).isoformat(timespec="seconds"),
              "requests": total, "bytes": byt, "status": dict(sorted(status.items())),
              "human": sum(h[0] for h in hours), "bot": sum(h[1] for h in hours)}
    private = {"top_pages": pages.most_common(10), "top_404": notfound.most_common(10),
               "bots": bots.most_common(8), "unique_ips": len(ips)}
    return public, private


def access_lines(patterns: list[str] = ACCESS_PATTERNS):
    for pat in patterns:
        for f in sorted(glob.glob(pat)):
            name = os.path.basename(f)
            if os.path.isfile(f) and not name.endswith((".gz", ".bz2", ".zip", "bytes_log", "ftp_log")) and "error" not in name:
                try:
                    yield from tail(f, LOG_TAIL).splitlines()
                except OSError:
                    continue


# ---------- kirjoitus ----------

def iso(ts: float) -> str:
    return datetime.fromtimestamp(ts, timezone.utc).isoformat(timespec="seconds")


def load(path: str) -> dict:
    try:
        with open(path, encoding="utf-8") as f:
            d = json.load(f)
            return d if isinstance(d, dict) else {}
    except (OSError, ValueError):
        return {}


def write_atomic(path: str, data: dict, mode: int) -> None:
    os.makedirs(os.path.dirname(path), exist_ok=True)
    fd, tmp = tempfile.mkstemp(dir=os.path.dirname(path), suffix=".tmp")
    with os.fdopen(fd, "w", encoding="utf-8") as f:
        json.dump(data, f, ensure_ascii=False, separators=(",", ":"))
    os.chmod(tmp, mode)
    os.replace(tmp, path)


def push_history(hist: list, point: list, now: datetime) -> list:
    """Lisää mittauspiste [unix, ttfb_ms, palvelimen load1, tilin cpu_pct]; yli 24 h vanhat pois."""
    cut = now.timestamp() - HISTORY * INTERVAL
    h = [p for p in hist if isinstance(p, list) and len(p) == 4 and isinstance(p[0], (int, float)) and p[0] > cut]
    h.append(point)
    return h[-HISTORY:]


def is_fresh(iso, now: datetime, limit: timedelta) -> bool:
    try:
        return now - datetime.fromisoformat(str(iso)) <= limit
    except ValueError:
        return False


def is_due(prev: dict, key: str, now: datetime) -> bool:
    try:
        return now - datetime.fromisoformat(str(prev.get(key, ""))) >= HOURLY
    except ValueError:
        return True


def collect(now: datetime, prev_pub: dict, prev_priv: dict, measure_fn=measure, uapi_fn=fetch_uapi,
            logs: list[str] | None = None, lines=None, cert_fn=cert_info, php_fn=fetch_php_latest,
            sectxt_fn=security_txt) -> tuple[dict, dict]:
    # cPanelin luvut ensin: muuten tilin CPU-lukemaan tulisi tämän ajon oma kuorma
    # (vasteajan mittaus käynnistää PHP:n samalla tilillä, kansioiden läpikäynti ja lokit)
    u = uapi_fn()
    la = read_loadavg()
    mem = read_meminfo()
    cpus = os.cpu_count() or 1
    resp = measure_fn()

    priv = {"updated": now.isoformat(timespec="seconds")}
    priv["usages"], priv["usages_time"] = (u, now.isoformat(timespec="seconds")) if u is not None else \
        (prev_priv.get("usages"), prev_priv.get("usages_time"))
    if is_due(prev_priv, "dirs_time", now):
        priv["dirs"] = dir_sizes(WEB)
        priv["dirs_time"] = now.isoformat(timespec="seconds")
    else:
        priv["dirs"], priv["dirs_time"] = prev_priv.get("dirs"), prev_priv.get("dirs_time")
    php_prev = prev_priv.get("php_latest") if isinstance(prev_priv.get("php_latest"), dict) else None
    if php_prev is None or not is_fresh(php_prev.get("time"), now, PHP_CHECK):
        got = php_fn()
        priv["php_latest"] = {"time": now.isoformat(timespec="seconds"), "versions": got} if got else php_prev
    else:
        priv["php_latest"] = php_prev
    usages = priv.get("usages") if is_fresh(priv.get("usages_time"), now, USAGE_FRESH) else None

    errs = errors_summary(vv.find_logs(vv.PATTERNS) if logs is None else logs, now)
    priv["errors"] = errs
    bk = backups()
    priv["backups"] = bk
    srcs = sources_status(now)
    tr_pub, tr_priv = traffic_summary(access_lines() if lines is None else lines, now)
    has_traffic = tr_pub["requests"] > 0
    priv["traffic"] = tr_priv if has_traffic else None
    if mem:
        priv["mem"] = {"total_kb": mem["total_kb"], "avail_kb": mem["avail_kb"]}

    load1 = la["load"][0] if la else None
    cpu = usage_pct(usages, "lvecpu")
    pub = {
        "updated": now.isoformat(timespec="seconds"),
        "interval": INTERVAL,
        "host": {
            "cpus": cpus,
            "load": la["load"] if la else None,
            "load_pct": round(load1 / cpus * 100, 1) if la else None,     # koko jaetun palvelimen kuorma
            "procs": la["procs"] if la else None,
            "cpu_pct": cpu,                                                # tilin oma CPU (CloudLinux LVE)
            "mem_pct": usage_pct(usages, "lvememphy", "lvemem"),           # tilin oma muisti rajasta
            "disk_pct": disk_pct(usages),
            "uptime": read_uptime(),
        },
        "response": resp,
        "history": push_history(prev_pub.get("history") or [],
                                 [int(now.timestamp()), resp["ttfb_ms"] if resp else None,
                                  load1, cpu], now),
        "traffic": tr_pub if has_traffic else None,
        "errors24": errs["total"],
        "jobs": (jobs := jobs_status(now, sources=srcs)),
        "sources": srcs,
        "backup": {"count": len(bk), "last": bk[0]["time"] if bk else None, "restore": (palautus := restore_result())},
        "security": {
            "cert": cert_fn(),
            "headers": (resp or {}).get("headers") or (prev_pub.get("security") or {}).get("headers"),
            "securitytxt": sectxt_fn(now=now),
        },
    }
    if resp:
        resp.pop("headers", None)
    apply_restore(jobs, palautus, (load(RESTORE_FILE) or {}).get("errors"))
    # Onnistumisprosentti 30 päivältä: historia yksityiseen tiedostoon, prosentti julkiseen
    priv["job_history"] = job_history(prev_priv.get("job_history"), jobs, now)
    for j in jobs:
        pct, paivat = on_time_pct(priv["job_history"], j["id"])
        if pct is not None:
            j["ok_pct"], j["ok_days"] = pct, paivat
    otsakkeet = header_issue(pub["security"]["headers"] if resp else None)
    voimassa = validity_issue(pub["security"]["cert"], pub["security"]["securitytxt"])
    valvottavat = pub["jobs"] + ([otsakkeet] if otsakkeet else []) + ([voimassa] if voimassa else [])
    priv["alerts"], priv["_huonot"], priv["_korjautuneet"] = job_alerts(valvottavat, prev_priv.get("alerts"), now)
    vanhat = prev_priv.get("alerts") if isinstance(prev_priv.get("alerts"), dict) else {}
    if otsakkeet is None and OTSAKE_ID in vanhat:          # ei mittausta: aiempi hälytystila säilyy (ei uutta viestiä heti)
        priv["alerts"][OTSAKE_ID] = vanhat[OTSAKE_ID]
    if voimassa is None and VOIMASSA_ID in vanhat:
        priv["alerts"][VOIMASSA_ID] = vanhat[VOIMASSA_ID]
    return pub, priv


def send_alerts(priv: dict) -> None:
    """Hälytys sähköpostilla (virhevahdin vastaanottaja; ilman sitä tuloste menee cronin sähköpostiin).
    Apukentät poistetaan ennen tallennusta."""
    huonot, korjautuneet = priv.pop("_huonot", []), priv.pop("_korjautuneet", [])
    if huonot or korjautuneet:
        try:
            vv.send(*alert_message(huonot, korjautuneet), vv.read_rcpt())
        except Exception as e:                   # lähetysvirhe ei saa estää tilan tallennusta
            print(f"tila: hälytyksen lähetys epäonnistui: {type(e).__name__}", file=sys.stderr)


def main(argv: list[str] | None = None) -> int:
    ap = argparse.ArgumentParser()
    ap.add_argument("--tarkista", action="store_true", help="tulosta mitä löytyi, älä kirjoita")
    a = ap.parse_args(argv)
    now = datetime.now(timezone.utc)
    if a.tarkista:
        print("Kuorma:", read_loadavg())
        print("Muisti:", read_meminfo())
        print("Vasteaika:", measure())
        u = fetch_uapi()
        print("cPanel uapi:", f"{len(u)} riviä: " + ", ".join(x["id"] for x in u) if u else "ei saatavilla")
        acc = [f for p in ACCESS_PATTERNS for f in glob.glob(p) if os.path.isfile(f)]
        print("Access-lokit:", acc or "ei löytynyt")
        tr, _ = traffic_summary(access_lines(), now)
        print(f"  24 h: {tr['requests']} pyyntöä, sivuja ihmisille {tr['human']}, roboteille {tr['bot']}")
        print("Varmenne:", cert_info(), "| security.txt:", security_txt())
        print("php.net:", fetch_php_latest())
        print("Virhelokit:", len(vv.find_logs(vv.PATTERNS)), "| varmuuskopioita:", len(backups()))
        srcs = sources_status(now)
        hist = load(PRIVATE_OUT).get("job_history") or {}
        for j in jobs_status(now, sources=srcs):
            pct, paivat = on_time_pct(hist, j["id"])
            print(f"  {j['id']:<20} {j['state']:<8} {j['last']}" + (f"  vanhentunut: {', '.join(j['stale'])}" if j.get("stale") else "")
                  + (f"  ajallaan {pct} % ({paivat} pv)" if pct is not None else ""))
        for s in srcs:
            print(f"    lähde {s['job']}/{s['id']:<10} {s['state']:<8} {s['time']}")
        print("Hälytysten vastaanottaja: " + ("tiedostosta" if vv.read_rcpt() else "ei asetettu -> cronin Cron Email"))
        return 0
    try:
        pub, priv = collect(now, load(OUT), load(PRIVATE_OUT))
        send_alerts(priv)
        write_atomic(OUT, pub, 0o644)
        write_atomic(PRIVATE_OUT, priv, 0o600)
    except Exception as e:                       # ei koskaan kaada julkaisua; cron lähettää tulosteen
        print(f"tila: {type(e).__name__}: {e}", file=sys.stderr)
    return 0


if __name__ == "__main__":
    sys.exit(main())
