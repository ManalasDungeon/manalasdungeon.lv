#!/usr/bin/env python3
"""Virhelokivahti: lukee palvelimen PHP-virhelokit ja ilmoittaa sähköpostilla uusista virheistä.

Ajetaan cronilla kerran tunnissa. Lukee vain edellisen ajon jälkeen lokiin tulleet rivit (kohta
muistetaan tilatiedostoon), ryhmittelee samat virheet yhteen ja lähettää yhden viestin.
Sama virhe ilmoitetaan uudelleen aikaisintaan vuorokauden päästä, vaikka se toistuisi.

  * Lokit: oletuksena kaikki error_log- ja php_errorlog-tiedostot public_html:n alla ja ~/logs/*.log
  * Vastaanottaja: ~/scripts/virhevahti_osoite (oikeudet 600; ei koskaan repoon). Jos tiedostoa
    ei ole, raportti tulostetaan, jolloin cPanelin cron lähettää sen Cron Email -osoitteeseen.
  * Tarkistus:  python3 virhevahti.py --tarkista   (listaa löydetyt lokit, ei lähetä mitään)

Vain vakiokirjasto. Virheviesteistä ei poisteta mitään, mutta ne menevät vain omistajalle.
"""
from __future__ import annotations

# Tietovirtakaavio (scripts/tietovirta.py): milloin ajetaan ja mitä muuta kuin URL-osoitteita luetaan/kirjoitetaan
AJO = "cron-hourly"
LAHTEET = ["errorlog"]
TULOKSET = ["email"]

import argparse
import glob
import hashlib
import json
import os
import re
import subprocess
import sys
import tempfile
from datetime import datetime, timedelta, timezone

HOME = os.environ.get("VIRHEVAHTI_HOME", "/home3/manalasd")
PATTERNS = [f"{HOME}/public_html/**/error_log", f"{HOME}/public_html/**/php_errorlog", f"{HOME}/logs/*error*.log"]
STATE = os.environ.get("VIRHEVAHTI_TILA", f"{HOME}/scripts/.virhevahti_tila.json")
RCPT_FILE = os.environ.get("VIRHEVAHTI_OSOITE", f"{HOME}/scripts/virhevahti_osoite")
SENDMAIL = "/usr/sbin/sendmail"
REPEAT = timedelta(hours=24)
MAX_READ = 2_000_000                    # tavua per loki per ajo: valtava loki ei jumita ajoa

# [16-Dec-2026 14:03:11 Europe/Riga] PHP Warning:  Undefined variable $x in /home3/.../index.php on line 12
LINE = re.compile(r"^\[(?P<time>[^\]]+)\]\s+PHP (?P<level>Fatal error|Parse error|Warning|Notice|Deprecated|"
                  r"Recoverable fatal error|Catchable fatal error):\s+(?P<msg>.*?)(?: in (?P<file>/\S+?)(?: on line |:)(?P<line>\d+))?\s*$")
# Sivuston oma error_log()-kirjaus: "[aika] passkey api: SQLSTATE[...]" (koodi kirjaa lokiin vain virheitä)
APP_LINE = re.compile(r"^\[(?P<time>[^\]]+)\]\s+(?P<msg>(?!PHP )\S.*)$")
APP_LEVEL = "Sovellusvirhe"
SEVERITY = {"Fatal error": 3, "Parse error": 3, "Recoverable fatal error": 3, "Catchable fatal error": 3,
            "Warning": 2, APP_LEVEL: 2, "Notice": 1, "Deprecated": 1}


# ---------- lokien luku ----------

def find_logs(patterns: list[str]) -> list[str]:
    found = set()
    for p in patterns:
        found.update(f for f in glob.glob(p, recursive=True) if os.path.isfile(f))
    return sorted(found)


def read_new(path: str, state: dict) -> str:
    """Lokin uudet rivit edellisestä kohdasta. Jos loki on kierrätetty tai lyhentynyt, aloitetaan alusta."""
    st = os.stat(path)
    prev = state.get(path, {})
    start = prev.get("offset", 0) if prev.get("inode") == st.st_ino and prev.get("offset", 0) <= st.st_size else 0
    if not prev:                         # ensimmäinen kerta: ei raportoida vanhaa historiaa
        start = st.st_size
    start = max(start, st.st_size - MAX_READ)
    with open(path, "rb") as f:
        f.seek(start)
        data = f.read()
    end = start + data.rfind(b"\n") + 1 if b"\n" in data else start   # puolikas rivi odottaa seuraavaa ajoa
    state[path] = {"inode": st.st_ino, "offset": end}
    return data[: end - start].decode("utf-8", errors="replace")


# ---------- jäsennys ----------

def signature(level: str, msg: str, file: str | None, line: str | None) -> str:
    """Sama virhe = sama taso, tiedosto, rivi ja viesti ilman muuttuvia osia (numerot, lainausmerkit)."""
    norm = re.sub(r"\d+", "N", re.sub(r"'[^']*'|\"[^\"]*\"", "'…'", msg))[:200]
    return hashlib.sha1(f"{level}|{file}|{line}|{norm}".encode()).hexdigest()[:16]


def parse(text: str) -> dict[str, dict]:
    """Lokirivit -> {allekirjoitus: {level, msg, file, line, count, first, last}}. Pinojäljet ohitetaan."""
    out: dict[str, dict] = {}
    for raw in text.splitlines():
        m = LINE.match(raw.strip())
        if m:
            g = m.groupdict()
        else:
            a = APP_LINE.match(raw.strip())
            if not a:
                continue                                    # pinojäljet ym. jatkorivit
            g = {"time": a["time"], "level": APP_LEVEL, "msg": a["msg"], "file": None, "line": None}
        sig = signature(g["level"], g["msg"], g["file"], g["line"])
        e = out.setdefault(sig, {"level": g["level"], "msg": g["msg"][:500], "file": g["file"], "line": g["line"],
                                 "count": 0, "first": g["time"]})
        e["count"] += 1
        e["last"] = g["time"]
    return out


def to_report(errors: dict[str, dict], alerted: dict[str, str], now: datetime) -> list[dict]:
    """Ilmoitettavat: uudet tai yli vuorokausi sitten ilmoitetut. Vakavimmat ja yleisimmät ensin."""
    due = []
    for sig, e in errors.items():
        last = alerted.get(sig)
        if last and now - datetime.fromisoformat(last) < REPEAT:
            continue
        due.append({**e, "sig": sig})
    return sorted(due, key=lambda e: (-SEVERITY.get(e["level"], 0), -e["count"]))


def short_path(p: str | None) -> str:
    return re.sub(r"^.*/public_html/", "", p or "?")


def format_report(items: list[dict], host: str) -> tuple[str, str]:
    fatal = sum(1 for e in items if SEVERITY.get(e["level"], 0) >= 3)
    subject = f"[{host}] PHP-virheitä: {len(items)} uutta" + (f", joista {fatal} vakavaa" if fatal else "")
    lines = [f"Virhelokivahti löysi {len(items)} uutta PHP-virhettä sivustolta {host}.", ""]
    for e in items[:30]:
        where = f"  {short_path(e['file'])}:{e['line'] or '?'}" if e["file"] else ""
        lines.append(f"• {e['level']} ×{e['count']}{where}")
        lines.append(f"  {e['msg']}")
        lines.append(f"  ensimmäinen {e['first']}, viimeisin {e['last']}")
        lines.append("")
    if len(items) > 30:
        lines.append(f"… ja {len(items) - 30} muuta. Katso lokit palvelimelta.")
    lines.append("Sama virhe ilmoitetaan uudelleen aikaisintaan vuorokauden päästä.")
    return subject, "\n".join(lines)


# ---------- lähetys ja tila ----------

def send(subject: str, body: str, rcpt: str | None) -> None:
    if not rcpt:
        print(f"{subject}\n\n{body}")              # cron lähettää tulosteen Cron Email -osoitteeseen
        return
    msg = f"To: {rcpt}\nSubject: {subject}\nContent-Type: text/plain; charset=UTF-8\n\n{body}\n"
    subprocess.run([SENDMAIL, "-t", "-oi"], input=msg.encode("utf-8"), check=True, timeout=60)


def load_state() -> dict:
    try:
        with open(STATE, encoding="utf-8") as f:
            d = json.load(f)
            return d if isinstance(d, dict) else {}
    except (OSError, ValueError):
        return {}


def save_state(d: dict) -> None:
    os.makedirs(os.path.dirname(STATE), exist_ok=True)
    fd, tmp = tempfile.mkstemp(dir=os.path.dirname(STATE), suffix=".tmp")
    with os.fdopen(fd, "w", encoding="utf-8") as f:
        json.dump(d, f)
    os.chmod(tmp, 0o600)
    os.replace(tmp, STATE)


def read_rcpt() -> str | None:
    try:
        with open(RCPT_FILE, encoding="utf-8") as f:
            r = f.read().strip()
        return r if re.fullmatch(r"[^@\s]+@[^@\s]+\.[^@\s]+", r) else None
    except OSError:
        return None


def main(argv: list[str] | None = None) -> int:
    ap = argparse.ArgumentParser()
    ap.add_argument("--tarkista", action="store_true", help="listaa löydetyt lokit ja niiden koon, ei lähetä")
    ap.add_argument("--loki", action="append", help="lokin polku tai glob-kuvio (korvaa oletukset)")
    a = ap.parse_args(argv)
    patterns = a.loki or PATTERNS
    logs = find_logs(patterns)

    if a.tarkista:
        print(f"Lokeja löytyi {len(logs)}:" if logs else "Lokeja ei löytynyt kuvioilla:\n  " + "\n  ".join(patterns))
        for f in logs:
            print(f"  {f}  ({os.path.getsize(f)} tavua)")
        print("Vastaanottaja: " + ("tiedostosta" if read_rcpt() else "ei asetettu -> cronin Cron Email"))
        return 0

    state = load_state()
    files = state.setdefault("files", {})
    alerted = state.setdefault("alerted", {})
    now = datetime.now(timezone.utc)
    errors: dict[str, dict] = {}
    for f in logs:
        try:
            for sig, e in parse(read_new(f, files)).items():
                if sig in errors:
                    errors[sig]["count"] += e["count"]
                    errors[sig]["last"] = e["last"]
                else:
                    errors[sig] = e
        except OSError as ex:
            print(f"virhevahti: {f}: {ex}", file=sys.stderr)
    # unohdetaan poistuneet lokit ja vanhat ilmoitukset
    state["files"] = {k: v for k, v in files.items() if k in logs}
    state["alerted"] = {k: v for k, v in alerted.items() if now - datetime.fromisoformat(v) < REPEAT * 7}

    items = to_report(errors, state["alerted"], now)
    if items:
        subject, body = format_report(items, "manalasdungeon.lv")
        try:
            send(subject, body, read_rcpt())
        except Exception as ex:                  # tila jätetään tallentamatta -> yritetään uudelleen
            print(f"virhevahti: lähetys epäonnistui: {ex}", file=sys.stderr)
            return 1
        for e in items:
            state["alerted"][e["sig"]] = now.isoformat(timespec="seconds")
    save_state(state)
    return 0


if __name__ == "__main__":
    sys.exit(main())
