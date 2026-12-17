#!/usr/bin/env python3
"""Portfolion laatupaneeli: kirjoittaa data/laatu.json. Ajetaan palvelimella cronilla kerran tunnissa.

  * Saatavuus 30 päivältä: UptimeRobot (tarkistus 5 min välein, lukuavain ~/scripts/uptimerobot_key).
    Ilman avainta varalla GitHub Actionsin valvonta-ajot (GitHubin ajastus on parhaan yrityksen varassa,
    joten niitä voi olla harvemmin). Valvonta-ajoista haetaan vain edellisen jälkeen tulleet.
  * Testit: viimeisin main-haaran testiajo ja sen testimäärät (scripts/ci_testimaarat.py:n merkinnät).
  * Kerran vuorokaudessa: Google PageSpeed (Lighthouse, mobiili) ja MDN HTTP Observatory.

Kaikki lähteet ovat julkisia. GitHub-avain (sama kuin github_aktiivisuus.py) ja PageSpeed-avain
(~/scripts/pagespeed_key) ovat valinnaisia: ne vain nostavat kyselyrajoja. Vain vakiokirjasto.
Epäonnistunut osa jättää edellisen tiedon voimaan.
"""
from __future__ import annotations

# Tietovirtakaavio (scripts/tietovirta.py): milloin ajetaan ja mitä muuta kuin URL-osoitteita luetaan/kirjoitetaan
AJO = "cron-hourly"


import json
import os
import re
import sys
import tempfile
import urllib.error
import urllib.parse
import urllib.request
from datetime import date, datetime, timedelta, timezone
from zoneinfo import ZoneInfo

REPO = "ManalasDungeon/manalasdungeon.lv"
SITE = "https://manalasdungeon.lv"
OUT = os.environ.get("LAATU_OUT", "/home3/manalasd/public_html/data/laatu.json")
GH_TOKEN_FILE = os.environ.get("GITHUB_TOKEN_FILE", "/home3/manalasd/scripts/github_token")
PSI_KEY_FILE = os.environ.get("PAGESPEED_KEY_FILE", "/home3/manalasd/scripts/pagespeed_key")
UR_KEY_FILE = os.environ.get("UPTIMEROBOT_KEY_FILE", "/home3/manalasd/scripts/uptimerobot_key")
UA = "manalasdungeon-laatu/1.0 (+https://manalasdungeon.lv)"
TZ = ZoneInfo("Europe/Riga")
DAYS = 30
DAILY_EVERY = timedelta(hours=20)            # PageSpeed ja Observatory kerran vuorokaudessa
PSI_PAGES = ["/", "/portfolio"]               # mobiili, kuten Google arvioi hakutuloksissa
PSI_CATEGORIES = ["performance", "accessibility", "best-practices", "seo"]
GH = "https://api.github.com"


# ---------- verkko ----------

def _secret(env: str, path: str) -> str | None:
    v = os.environ.get(env, "").strip()
    if v:
        return v
    try:
        with open(path, encoding="utf-8") as f:
            return f.read().strip() or None
    except OSError:
        return None


def http_json(url: str, method: str = "GET", headers: dict | None = None, timeout: int = 30,
              form: dict | None = None):
    """-> (status, json|None). Avaimia ei koskaan tulosteta."""
    data = urllib.parse.urlencode(form).encode() if form is not None else None
    req = urllib.request.Request(url, data=data, method=method, headers={"User-Agent": UA, **(headers or {})})
    try:
        with urllib.request.urlopen(req, timeout=timeout) as r:
            raw = r.read()
            return r.status, (json.loads(raw) if raw else None)
    except urllib.error.HTTPError as e:
        return e.code, None


def gh(path: str):
    headers = {"Accept": "application/vnd.github+json", "X-GitHub-Api-Version": "2022-11-28"}
    tok = _secret("GITHUB_TOKEN", GH_TOKEN_FILE)
    if tok:
        headers["Authorization"] = f"Bearer {tok}"
    return http_json(GH + path, headers=headers)


# ---------- valvonta: 30 päivän historia ----------

def merge_runs(days: dict, runs: list, today: date) -> dict:
    """Lisää valvonta-ajot päiväkohtaisiin laskureihin {pvm: [läpi, epäonnistui]} ja karsii yli 30 pv vanhat.

    Peruttuja tai ohitettuja ajoja ei lasketa: ne eivät kerro sivuston tilasta.
    """
    out = {k: list(v) for k, v in days.items()}
    for r in runs:
        c = r.get("conclusion")
        if c not in ("success", "failure", "timed_out"):
            continue
        try:
            d = datetime.fromisoformat(str(r["created_at"]).replace("Z", "+00:00")).astimezone(TZ).date()
        except (KeyError, ValueError):
            continue
        k = d.isoformat()
        out.setdefault(k, [0, 0])
        out[k][0 if c == "success" else 1] += 1
    first = (today - timedelta(days=DAYS - 1)).isoformat()
    return {k: v for k, v in sorted(out.items()) if k >= first}


def uptime_summary(days: dict, today: date) -> dict:
    """30 päivän palkki ja osuus. Päivän tila: ok (kaikki läpi), warn (osa), fail (enemmistö), none."""
    strip = []
    ok = total = 0
    for i in range(DAYS - 1, -1, -1):
        k = (today - timedelta(days=i)).isoformat()
        good, bad = days.get(k, [0, 0])
        ok += good
        total += good + bad
        if good + bad == 0:
            state = "none"
        elif bad == 0:
            state = "ok"
        elif good >= bad:
            state = "warn"
        else:
            state = "fail"
        strip.append({"date": k, "state": state, "ok": good, "fail": bad})
    return {"strip": strip, "checks": total, "passed": ok,
            "pct": round(100 * ok / total, 2) if total else None}


def fetch_new_runs(since: str | None, max_pages: int = 20) -> tuple[list, str | None]:
    """Valvonta-ajot `since`-hetken jälkeen (uusin ensin). -> (ajot, uusimman created_at)."""
    first = (datetime.now(timezone.utc) - timedelta(days=DAYS)).strftime("%Y-%m-%dT%H:%M:%SZ")
    created = f">{since}" if since else f">={first}"
    runs, newest = [], since
    for page in range(1, max_pages + 1):
        q = urllib.parse.urlencode({"status": "completed", "per_page": 100, "page": page, "created": created})
        st, data = gh(f"/repos/{REPO}/actions/workflows/valvonta.yml/runs?{q}")
        if st != 200 or not isinstance(data, dict):
            raise RuntimeError(f"valvonta-ajot: HTTP {st}")
        batch = data.get("workflow_runs", [])
        runs.extend(batch)
        if len(batch) < 100:
            break
    for r in runs:
        c = r.get("created_at")
        if c and (newest is None or c > newest):
            newest = c
    return runs, newest


# ---------- UptimeRobot ----------

def day_ranges(today: date) -> list[tuple[str, int, int]]:
    """30 päivää Riian aikaa: [(pvm, alku_unix, loppu_unix)], vanhin ensin. Tänään vain tähän hetkeen asti."""
    now = int(datetime.now(timezone.utc).timestamp())
    out = []
    for i in range(DAYS - 1, -1, -1):
        d = today - timedelta(days=i)
        start = int(datetime(d.year, d.month, d.day, tzinfo=TZ).timestamp())
        end = min(start + 86400, now) if i == 0 else start + 86400
        out.append((d.isoformat(), start, max(end, start + 1)))
    return out


def uptimerobot_summary(monitor: dict, ranges: list[tuple[str, int, int]]) -> dict:
    """getMonitors-vastauksen valvonta -> sama muoto kuin uptime_summary (päivän osuus %)."""
    ratios = str(monitor.get("custom_uptime_ranges", "")).split("-")
    created = int(monitor.get("create_datetime") or 0)
    strip = []
    for (k, start, end), r in zip(ranges, ratios + [""] * len(ranges)):
        try:
            pct = float(r)
        except ValueError:
            pct = None
        if pct is None or end <= created:
            state = "none"
            pct = None
        elif pct >= 99.9:
            state = "ok"
        elif pct >= 95:
            state = "warn"
        else:
            state = "fail"
        strip.append({"date": k, "state": state, "pct": pct})
    try:
        total = float(str(monitor.get("custom_uptime_ratio", "")).split("-")[0])
    except ValueError:
        total = None
    return {"source": "uptimerobot", "strip": strip, "pct": total, "interval": monitor.get("interval"),
            "status": {2: "up", 8: "down", 9: "down", 0: "paused", 1: "pending"}.get(monitor.get("status"), None)}


def _host(url: str) -> str:
    """'https://www.manalasdungeon.lv/x', 'manalasdungeon.lv' (ping) -> 'manalasdungeon.lv'"""
    h = re.sub(r"^[a-z]+://", "", url.strip().lower()).split("/")[0].split(":")[0]
    return h[4:] if h.startswith("www.") else h


def fetch_uptimerobot(key: str, today: date) -> dict:
    ranges = day_ranges(today)
    form = {"api_key": key, "format": "json", "custom_uptime_ratios": str(DAYS),
            "custom_uptime_ranges": "-".join(f"{a}_{b}" for _, a, b in ranges)}
    st, data = http_json("https://api.uptimerobot.com/v2/getMonitors", method="POST", form=form,
                         headers={"Content-Type": "application/x-www-form-urlencoded"})
    if st != 200 or not data or data.get("stat") != "ok":
        raise RuntimeError(f"UptimeRobot: HTTP {st}")
    host = _host(SITE)
    monitors = [m for m in data.get("monitors", []) if _host(str(m.get("url", ""))) == host]
    if not monitors:
        raise RuntimeError(f"UptimeRobotissa ei valvontaa osoitteelle {host}")
    return uptimerobot_summary(monitors[0], ranges)


# ---------- testiajo ----------

COUNT = re.compile(r"(selain|phpunit|python|galleria)=(\d+)/(\d+)")


def parse_counts(annotations: list) -> dict:
    """ci_testimaarat.py:n merkinnät -> {'selain': [177, 177], ...}"""
    out = {}
    for a in annotations or []:
        if a.get("title") != "testimaarat":
            continue
        for k, ok, tot in COUNT.findall(a.get("message", "")):
            out[k] = [int(ok), int(tot)]
    return out


def fetch_latest_tests(prev: dict | None) -> dict:
    st, data = gh(f"/repos/{REPO}/actions/workflows/testit.yml/runs?branch=main&status=completed&per_page=1")
    if st != 200 or not data or not data.get("workflow_runs"):
        raise RuntimeError(f"testiajot: HTTP {st}")
    run = data["workflow_runs"][0]
    if prev and prev.get("id") == run["id"] and prev.get("counts") \
            and (prev.get("security") or {}).get("codeql"):
        return prev                                   # sama ajo: ei turhia pyyntöjä
    counts = {}
    st, jobs = gh(f"/repos/{REPO}/actions/runs/{run['id']}/jobs")
    job_list = (jobs or {}).get("jobs", []) if st == 200 else []
    st, checks = gh(f"/repos/{REPO}/commits/{run.get('head_sha', '')}/check-runs?per_page=100")
    security = security_scans(job_list, (checks or {}).get("check_runs", []) if st == 200 else [])
    for job in job_list:
        m = re.search(r"/check-runs/(\d+)$", job.get("check_run_url", ""))
        if not m:
            continue
        st2, ann = gh(f"/repos/{REPO}/check-runs/{m.group(1)}/annotations")
        if st2 == 200 and isinstance(ann, list):
            counts.update(parse_counts(ann))
    if not counts and prev and prev.get("counts"):
        counts = prev["counts"]                       # vanha ajo ilman merkintöjä: edelliset luvut
    return {"id": run["id"], "conclusion": run.get("conclusion"), "time": run.get("updated_at"),
            "sha": str(run.get("head_sha", ""))[:7], "url": run.get("html_url"), "counts": counts, "security": security}


def security_scans(jobs: list, check_runs: list) -> dict:
    """Tietoturvaskannausten tulos samasta commitista: OWASP ZAP (Testit-työ 'zap') ja CodeQL
    ('Analyze (kieli)' -tarkistukset). Arvo: 'success' / 'failure' / None (ei ajettu)."""
    zap = next((j.get("conclusion") for j in jobs if j.get("name") == "zap"), None)
    cq = [c.get("conclusion") for c in check_runs if str(c.get("name", "")).startswith("Analyze (")]
    if not cq or any(c is None for c in cq):
        codeql = None                                 # ei ajettu tai vielä kesken: haetaan uudelleen seuraavalla kerralla
    else:
        codeql = "success" if all(c in ("success", "neutral", "skipped") for c in cq) else "failure"
    return {"zap": zap, "codeql": codeql, "codeql_langs": len(cq)}


# ---------- PageSpeed ja Observatory ----------

def parse_pagespeed(data: dict) -> dict:
    cats = (data or {}).get("lighthouseResult", {}).get("categories", {})
    out = {}
    for c in PSI_CATEGORIES:
        s = cats.get(c, {}).get("score")
        if isinstance(s, (int, float)):
            out[c] = round(s * 100)
    if len(out) != len(PSI_CATEGORIES):
        raise RuntimeError("PageSpeed-vastauksesta puuttuu pisteitä")
    return out


def fetch_pagespeed() -> dict:
    key = _secret("PAGESPEED_KEY", PSI_KEY_FILE)
    pages = {}
    for p in PSI_PAGES:
        q = [("url", SITE + p), ("strategy", "mobile")] + [("category", c.upper().replace("-", "_")) for c in PSI_CATEGORIES]
        if key:
            q.append(("key", key))
        st, data = http_json("https://www.googleapis.com/pagespeedonline/v5/runPagespeed?" + urllib.parse.urlencode(q),
                             timeout=120)
        if st != 200:
            raise RuntimeError(f"PageSpeed {p}: HTTP {st}")
        pages[p] = parse_pagespeed(data)
    return {"pages": pages, "strategy": "mobile", "time": datetime.now(timezone.utc).isoformat(timespec="seconds")}


def parse_observatory(data: dict) -> dict:
    if not data or data.get("error") or not data.get("grade"):
        raise RuntimeError(f"Observatory: {(data or {}).get('error') or 'ei arvosanaa'}")
    return {"grade": data["grade"], "score": data.get("score"), "passed": data.get("tests_passed"),
            "total": data.get("tests_quantity"), "url": data.get("details_url"), "time": data.get("scanned_at")}


def fetch_observatory() -> dict:
    host = urllib.parse.urlsplit(SITE).hostname
    st, data = http_json(f"https://observatory-api.mdn.mozilla.net/api/v2/scan?host={host}", method="POST", timeout=90)
    if st != 200:
        raise RuntimeError(f"Observatory: HTTP {st}")
    return parse_observatory(data)


def due(prev: dict | None, now: datetime) -> bool:
    try:
        t = datetime.fromisoformat(str((prev or {}).get("time", "")).replace("Z", "+00:00"))
    except ValueError:
        return True
    return now - t >= DAILY_EVERY


# ---------- pääohjelma ----------

def load_previous() -> dict:
    try:
        with open(OUT, encoding="utf-8") as f:
            d = json.load(f)
            return d if isinstance(d, dict) else {}
    except (OSError, ValueError):
        return {}


def write_atomic(path: str, data: dict) -> None:
    os.makedirs(os.path.dirname(path), exist_ok=True)
    fd, tmp = tempfile.mkstemp(dir=os.path.dirname(path), suffix=".tmp")
    with os.fdopen(fd, "w", encoding="utf-8") as f:
        json.dump(data, f, ensure_ascii=False)
    os.chmod(tmp, 0o644)
    os.replace(tmp, path)


def main() -> int:
    now = datetime.now(timezone.utc)
    today = now.astimezone(TZ).date()
    prev = load_previous()
    result = dict(prev)
    errors = []

    ur_key = _secret("UPTIMEROBOT_KEY", UR_KEY_FILE)
    if ur_key:
        try:
            result["uptime"] = fetch_uptimerobot(ur_key, today)
        except Exception as e:
            errors.append(f"uptimerobot: {e}")
    else:
        try:
            runs, newest = fetch_new_runs(prev.get("monitor_synced"))
            days = merge_runs(prev.get("monitor_days", {}), runs, today)
            result.update({"monitor_days": days, "monitor_synced": newest,
                           "uptime": {"source": "github", **uptime_summary(days, today)}})
        except Exception as e:
            errors.append(f"valvonta: {e}")
            if prev.get("monitor_days"):                  # palkki liikkuu silti päivän eteenpäin
                result["uptime"] = {"source": "github",
                                    **uptime_summary(merge_runs(prev["monitor_days"], [], today), today)}

    try:
        result["tests"] = fetch_latest_tests(prev.get("tests"))
    except Exception as e:
        errors.append(f"testit: {e}")

    if due(prev.get("pagespeed"), now):
        try:
            result["pagespeed"] = fetch_pagespeed()
        except Exception as e:
            errors.append(f"pagespeed: {e}")
    if due(prev.get("observatory"), now):
        try:
            result["observatory"] = fetch_observatory()
            result["observatory"]["time"] = now.isoformat(timespec="seconds")
        except Exception as e:
            errors.append(f"observatory: {e}")

    result["updated"] = now.isoformat(timespec="seconds")
    write_atomic(OUT, result)
    for e in errors:
        print(e, file=sys.stderr)
    return 1 if len(errors) >= 4 else 0


if __name__ == "__main__":
    sys.exit(main())
