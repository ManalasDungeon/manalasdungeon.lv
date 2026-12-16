#!/usr/bin/env python3
"""GitHub-aktiivisuus portfolio-sivulle (portfolio.php) – ajetaan palvelimella cronilla kerran päivässä.

Kirjoittaa data/github.json: aktiivisuuskalenteri (53 viikkoa), kielet, viimeisimmät julkiset repot.
Vain julkista tietoa: yksityisten repojen nimiä tai kieliä ei koskaan haeta eikä tallenneta.

Kaksi tapaa:
  * Avaimella (suositus): GitHubin GraphQL, yksi pyyntö. Kalenteri on sama kuin GitHub-profiilissa;
    jos profiilin asetus "Include private contributions" on päällä, mukana ovat myös yksityisten
    projektien määrät (ilman nimiä). Avain: fine-grained token, "Public repositories (read-only)",
    tiedostossa ~/scripts/github_token (oikeudet 600) tai ympäristömuuttujassa GITHUB_TOKEN.
  * Ilman avainta: REST-rajapinta, julkisten repojen commitit viikoittain (stats/commit_activity).

Vain Pythonin vakiokirjasto. Jos haku epäonnistuu, edellinen tiedosto jää voimaan.
"""
from __future__ import annotations

# Tietovirtakaavio (scripts/tietovirta.py): milloin ajetaan ja mitä muuta kuin URL-osoitteita luetaan/kirjoitetaan
AJO = "cron-daily"


import json
import os
import sys
import tempfile
import time
import urllib.error
import urllib.request
from datetime import date, datetime, timedelta, timezone

USER = "ManalasDungeon"
OUT = os.environ.get("GITHUB_OUT", "/home3/manalasd/public_html/data/github.json")
TOKEN_FILE = os.environ.get("GITHUB_TOKEN_FILE", "/home3/manalasd/scripts/github_token")
API = "https://api.github.com"
UA = "manalasdungeon-portfolio/1.0 (+https://manalasdungeon.lv)"
REPOS_SHOWN = 4
LANGS_SHOWN = 6

# GitHubin kielivärit (REST ei palauta niitä; GraphQL palauttaa)
LANG_COLORS = {
    "PHP": "#4F5D95", "CSS": "#663399", "JavaScript": "#f1e05a", "TypeScript": "#3178c6",
    "Python": "#3572A5", "HTML": "#e34c26", "C#": "#178600", "Kotlin": "#A97BFF", "Java": "#b07219",
    "Shell": "#89e051", "Dockerfile": "#384d54", "SCSS": "#c6538c", "Hack": "#878787",
}

GRAPHQL_QUERY = """
query($login: String!) {
  user(login: $login) {
    contributionsCollection {
      restrictedContributionsCount
      contributionCalendar { weeks { contributionDays { date contributionCount } } }
    }
    repositories(ownerAffiliations: OWNER, privacy: PUBLIC, isFork: false, first: 50,
                 orderBy: {field: PUSHED_AT, direction: DESC}) {
      totalCount
      nodes {
        name description url pushedAt
        primaryLanguage { name color }
        languages(first: 20, orderBy: {field: SIZE, direction: DESC}) { edges { size node { name color } } }
      }
    }
  }
}
"""


# ---------- verkko ----------

def read_token() -> str | None:
    tok = os.environ.get("GITHUB_TOKEN", "").strip()
    if tok:
        return tok
    try:
        with open(TOKEN_FILE, encoding="utf-8") as f:
            return f.read().strip() or None
    except OSError:
        return None


def request(path: str, token: str | None = None, body: dict | None = None):
    """GitHub API -pyyntö -> (status, json). Avainta ei koskaan tulosteta."""
    headers = {"User-Agent": UA, "Accept": "application/vnd.github+json", "X-GitHub-Api-Version": "2022-11-28"}
    if token:
        headers["Authorization"] = f"Bearer {token}"
    data = None
    if body is not None:
        data = json.dumps(body).encode("utf-8")
        headers["Content-Type"] = "application/json"
    req = urllib.request.Request(API + path, data=data, headers=headers)
    try:
        with urllib.request.urlopen(req, timeout=30) as r:
            raw = r.read()
            return r.status, (json.loads(raw) if raw else None)
    except urllib.error.HTTPError as e:
        return e.code, None


# ---------- muunnokset (testattavat) ----------

def last_53_weeks(days: dict[str, int], today: date) -> list[dict]:
    """Päivät sunnuntaista alkaen 53 viikkoa taaksepäin tähän päivään (kuten GitHubin kalenteri)."""
    start = today - timedelta(days=(today.weekday() + 1) % 7) - timedelta(weeks=52)
    out = []
    d = start
    while d <= today:
        out.append({"date": d.isoformat(), "count": int(days.get(d.isoformat(), 0))})
        d += timedelta(days=1)
    return out


def calendar_stats(cal: list[dict], today: date) -> dict:
    """Viimeisen 365 päivän summa, aktiiviset päivät ja pisin peräkkäisten päivien putki."""
    since = (today - timedelta(days=364)).isoformat()
    year = [c for c in cal if c["date"] >= since]
    streak = best = 0
    for c in year:
        streak = streak + 1 if c["count"] > 0 else 0
        best = max(best, streak)
    return {"total": sum(c["count"] for c in year), "active_days": sum(1 for c in year if c["count"] > 0),
            "streak": best}


def language_shares(sizes: dict[str, int], colors: dict[str, str]) -> list[dict]:
    total = sum(sizes.values())
    if not total:
        return []
    ranked = sorted(sizes.items(), key=lambda kv: -kv[1])
    out = [{"name": n, "pct": round(100 * s / total, 1), "color": colors.get(n) or LANG_COLORS.get(n, "#8a8a8a")}
           for n, s in ranked[:LANGS_SHOWN]]
    rest = sum(s for _, s in ranked[LANGS_SHOWN:])
    if rest:
        out.append({"name": "Other", "pct": round(100 * rest / total, 1), "color": "#b9ad9c"})
    return out


def repo_item(name, description, url, language, color, pushed) -> dict:
    return {"name": name, "description": (description or "")[:160], "url": url,
            "language": language, "color": color or (LANG_COLORS.get(language) if language else None),
            "pushed": (pushed or "")[:10]}


def from_graphql(data: dict, today: date) -> dict:
    user = (data or {}).get("data", {}).get("user")
    if not user:
        raise RuntimeError("GraphQL ei palauttanut käyttäjää")
    cc = user["contributionsCollection"]
    days = {d["date"]: d["contributionCount"]
            for w in cc["contributionCalendar"]["weeks"] for d in w["contributionDays"]}
    sizes: dict[str, int] = {}
    colors: dict[str, str] = {}
    repos = []
    for r in user["repositories"]["nodes"]:
        if r["name"].lower() == USER.lower():          # profiilin README-repo ei ole projekti
            continue
        for e in r["languages"]["edges"]:
            sizes[e["node"]["name"]] = sizes.get(e["node"]["name"], 0) + e["size"]
            colors[e["node"]["name"]] = e["node"]["color"]
        pl = r.get("primaryLanguage") or {}
        repos.append(repo_item(r["name"], r.get("description"), r["url"], pl.get("name"), pl.get("color"), r["pushedAt"]))
    cal = last_53_weeks(days, today)
    return {"source": "graphql", "calendar": cal, **calendar_stats(cal, today),
            "private": cc.get("restrictedContributionsCount") or 0,
            "languages": language_shares(sizes, colors), "repos": repos[:REPOS_SHOWN],
            "repo_count": len(repos)}


def from_rest(repo_list: list, languages: dict[str, dict], activity: dict[str, list | None], today: date) -> dict:
    """REST: repolista, kielet repoittain ja commit_activity repoittain (None = ei saatu)."""
    sizes: dict[str, int] = {}
    days: dict[str, int] = {}
    repos = []
    got_activity = False
    for r in repo_list:
        if r.get("fork") or r.get("private") or r["name"].lower() == USER.lower():
            continue
        for lang, size in (languages.get(r["name"]) or {}).items():
            sizes[lang] = sizes.get(lang, 0) + int(size)
        weeks = activity.get(r["name"])
        if weeks:
            got_activity = True
            for w in weeks:
                start = datetime.fromtimestamp(int(w["week"]), tz=timezone.utc).date()
                for i, n in enumerate(w.get("days", [])):
                    if n:
                        key = (start + timedelta(days=i)).isoformat()
                        days[key] = days.get(key, 0) + int(n)
        repos.append(repo_item(r["name"], r.get("description"), r.get("html_url"), r.get("language"), None,
                               r.get("pushed_at")))
    repos.sort(key=lambda x: x["pushed"], reverse=True)
    out = {"source": "rest", "languages": language_shares(sizes, {}), "repos": repos[:REPOS_SHOWN],
           "repo_count": len(repos), "private": None}
    if got_activity:
        cal = last_53_weeks(days, today)
        out.update({"calendar": cal, **calendar_stats(cal, today)})
    return out


# ---------- haku ----------

def fetch_graphql(token: str, today: date) -> dict:
    status, data = request("/graphql", token, {"query": GRAPHQL_QUERY, "variables": {"login": USER}})
    if status != 200 or not data or data.get("errors"):
        raise RuntimeError(f"GraphQL: HTTP {status}" + (f", {data['errors'][0].get('message', '')}" if data and data.get("errors") else ""))
    return from_graphql(data, today)


def fetch_rest(today: date, sleep=time.sleep) -> dict:
    status, repo_list = request(f"/users/{USER}/repos?type=owner&sort=pushed&per_page=100")
    if status != 200 or not isinstance(repo_list, list):
        raise RuntimeError(f"REST repolista: HTTP {status}")
    languages, activity = {}, {}
    for r in repo_list:
        if r.get("fork") or r["name"].lower() == USER.lower():
            continue
        st, langs = request(f"/repos/{USER}/{r['name']}/languages")
        languages[r["name"]] = langs if st == 200 and isinstance(langs, dict) else {}
        weeks = None
        for _ in range(3):                      # 202 = GitHub laskee vielä tilastoa
            st, weeks = request(f"/repos/{USER}/{r['name']}/stats/commit_activity")
            if st == 200 and isinstance(weeks, list):
                break
            weeks = None
            sleep(5)
        activity[r["name"]] = weeks
    return from_rest(repo_list, languages, activity, today)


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
    today = datetime.now(timezone.utc).date()
    token = read_token()
    result = None
    if token:
        try:
            result = fetch_graphql(token, today)
        except Exception as e:                   # esim. vanhentunut avain -> julkinen REST-haku
            print(f"GraphQL epäonnistui ({e}), käytetään julkista REST-hakua", file=sys.stderr)
    if result is None:
        try:
            result = fetch_rest(today)
        except Exception as e:                   # avain ei koskaan päädy virheviestiin
            print(f"GitHub-haku epäonnistui: {e}", file=sys.stderr)
            return 1
    prev = load_previous()
    if "calendar" not in result and prev.get("calendar"):      # REST-tilasto ei valmis: vanha kalenteri
        for k in ("calendar", "total", "active_days", "streak"):
            if k in prev:
                result[k] = prev[k]
    result["updated"] = datetime.now(timezone.utc).isoformat(timespec="seconds")
    write_atomic(OUT, result)
    return 0


if __name__ == "__main__":
    sys.exit(main())
