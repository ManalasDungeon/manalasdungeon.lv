#!/usr/bin/env python3
"""Ulkoisten linkkien kuukausitarkistus: hakee sivuston sivut sivukartoista, poimii ulkoiset linkit
(matkailusivut, yritykset, profiilit) ja tarkistaa, vastaavatko ne yhä. Rikkinäisistä lähtee sähköposti
virhevahdin osoitteeseen (~/scripts/virhevahti_osoite; ilman sitä tuloste menee cronin Cron Email -viestinä).

Cron (kerran kuukaudessa):
    15 6 1 * * /home3/manalasd/virtualenv/pytest/3.13/bin/python /home3/manalasd/scripts/linkkivahti.py
Tarkistus käsin, lähettämättä mitään:
    python linkkivahti.py --tarkista

Rikki = 404/410, palvelinvirhe 5xx tai yhteys ei onnistu kahdella yrityksellä (toinen minuutin päästä).
401/403/429 ja LinkedInin 999 eivät ole rikki: moni sivusto torjuu automaattiset pyynnöt, vaikka sivu toimii selaimessa.
"""
from __future__ import annotations

import argparse
import html
import json
import os
import re
import sys
import time
import urllib.error
import urllib.request
from urllib.parse import urljoin, urlsplit

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
import virhevahti as vv  # noqa: E402  (sähköposti ja vastaanottaja samasta paikasta)

SITE = os.environ.get("LINKKIVAHTI_SITE", "https://manalasdungeon.lv/")
# manāsvietās.lv (henkilökohtaiset sivut, siirretty 12/2026): sen sivujen ulkoiset linkit valvotaan täältä
SITEMAPS = ["sitemap.xml", "https://xn--mansviets-7bbf.lv/sitemap.xml", "https://xn--mansviets-7bbf.lv/vitrupe/sitemap.xml"]
OMAT = {"manalasdungeon.lv", "www.manalasdungeon.lv", "xn--mansviets-7bbf.lv"}
UA = "Mozilla/5.0 (compatible; manalasdungeon-linkkivahti/1.0; +https://manalasdungeon.lv/)"
AIKARAJA = 15
VALI = 0.5            # sekuntia pyyntöjen välillä (ei kuormiteta kenenkään palvelinta)
UUSINTA = 60          # rikkinäiset tarkistetaan uudelleen minuutin päästä
EI_RIKKI = {401, 403, 405, 429, 999}   # 999 = LinkedInin vastaus automaattisille pyynnöille
# Ajon tulos tilaseurannalle (scripts/tila.py: työ "linkkivahti"): aika, tarkistettujen ja rikkinäisten määrä
TULOS = os.environ.get("LINKKIVAHTI_TULOS", os.path.join(os.path.dirname(os.path.abspath(__file__)), ".linkkivahti_tulos.json"))


def fetch(url: str, method: str = "GET", timeout: int = AIKARAJA) -> tuple[int, str]:
    """(HTTP-tila, teksti) — tila 0 = yhteysvirhe."""
    req = urllib.request.Request(url, method=method, headers={"User-Agent": UA, "Accept": "text/html,*/*"})
    try:
        with urllib.request.urlopen(req, timeout=timeout) as r:
            body = r.read(2_000_000) if method == "GET" else b""
            return r.status, body.decode("utf-8", "replace")
    except urllib.error.HTTPError as e:
        return e.code, ""
    except Exception:  # noqa: BLE001  (DNS, TLS, aikakatkaisu: kaikki = ei yhteyttä)
        return 0, ""


def sitemap_urls(xml: str) -> list[str]:
    return [html.unescape(u.strip()) for u in re.findall(r"<loc>([^<]+)</loc>", xml)]


def external_links(page_html: str, base: str) -> set[str]:
    """Sivun ulkoiset http(s)-linkit ilman #-osaa. Omat osoitteet, mailto: ja tel: jätetään pois."""
    out = set()
    for href in re.findall(r"""<a\s[^>]*?href=["']([^"']+)["']""", page_html, flags=re.I):
        u = urljoin(base, html.unescape(href)).split("#")[0]
        p = urlsplit(u)
        if p.scheme in ("http", "https") and p.hostname and p.hostname.lower() not in OMAT:
            out.add(u)
    return out


def check(url: str, fetcher=fetch) -> int:
    """HTTP-tila: ensin HEAD (kevyt), GET jos palvelin ei hyväksy HEADia tai vastaa virheellä."""
    status, _ = fetcher(url, "HEAD")
    if status == 0 or status >= 400:
        status, _ = fetcher(url, "GET")
    return status


def is_broken(status: int) -> bool:
    return status == 0 or (status >= 400 and status not in EI_RIKKI)


def collect(fetcher=fetch) -> dict[str, set[str]]:
    """{ulkoinen osoite: sivut, joilla se on}."""
    links: dict[str, set[str]] = {}
    pages: list[str] = []
    for sm in SITEMAPS:
        status, xml = fetcher(urljoin(SITE, sm), "GET")
        if status == 200:
            pages += sitemap_urls(xml)
    for page in dict.fromkeys(pages):
        status, body = fetcher(page, "GET")
        if status != 200:
            continue
        for u in external_links(body, page):
            links.setdefault(u, set()).add(urlsplit(page).path + (("?" + urlsplit(page).query) if urlsplit(page).query else ""))
        time.sleep(VALI)
    return links


def run(fetcher=fetch, sleep=time.sleep) -> tuple[int, list[tuple[str, int, list[str]]]]:
    """(tarkistettujen määrä, [(osoite, tila, sivut)] rikkinäisistä)."""
    links = collect(fetcher)
    broken = []
    for u in sorted(links):
        st = check(u, fetcher)
        if is_broken(st):
            broken.append(u)
        sleep(VALI)
    if broken:
        sleep(UUSINTA)
    result = []
    for u in broken:
        st = check(u, fetcher)
        if is_broken(st):
            result.append((u, st, sorted(links[u])))
    return len(links), result


def report(total: int, broken: list[tuple[str, int, list[str]]]) -> tuple[str, str]:
    subject = f"manalasdungeon.lv: {len(broken)} rikkinäistä ulkoista linkkiä"
    rivit = [f"Tarkistettu {total} ulkoista linkkiä. Rikki ({len(broken)}):", ""]
    for u, st, sivut in broken:
        tila = "ei yhteyttä" if st == 0 else f"HTTP {st}"
        rivit.append(f"• {u}\n  {tila} — sivuilla: {', '.join(sivut[:4])}{' …' if len(sivut) > 4 else ''}")
    return subject, "\n".join(rivit)


def save_result(total: int, broken: int, path: str = TULOS, now: float | None = None) -> None:
    """Tallentaa ajon tuloksen tilaseurantaa varten (atominen kirjoitus; virhe ei kaada tarkistusta)."""
    data = {"time": time.strftime("%Y-%m-%dT%H:%M:%SZ", time.gmtime(now if now is not None else time.time())),
            "checked": total, "broken": broken}
    try:
        tmp = path + ".tmp"
        with open(tmp, "w", encoding="utf-8") as f:
            json.dump(data, f)
        os.replace(tmp, path)
    except OSError as e:
        print(f"linkkivahti: tulosta ei voitu tallentaa: {e}", file=sys.stderr)


def main(argv: list[str] | None = None) -> int:
    ap = argparse.ArgumentParser(description=__doc__.split("\n")[0])
    ap.add_argument("--tarkista", action="store_true", help="näytä tulos, älä lähetä sähköpostia")
    a = ap.parse_args(argv)
    total, broken = run()
    if not a.tarkista:
        save_result(total, len(broken))
    if not broken:
        print(f"OK: {total} ulkoista linkkiä, ei rikkinäisiä")
        return 0
    subject, body = report(total, broken)
    if a.tarkista:
        print(f"{subject}\n\n{body}")
    else:
        vv.send(subject, body, vv.read_rcpt())
    return 1


if __name__ == "__main__":
    sys.exit(main())
