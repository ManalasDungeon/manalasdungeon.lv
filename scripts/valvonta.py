#!/usr/bin/env python3
"""Sivuston valvonta: ajetaan GitHub Actionsissa puolen tunnin välein (.github/workflows/valvonta.yml).

Valvonta on tarkoituksella palvelimen ULKOPUOLELLA: jos palvelin kaatuu, se ei voi itse ilmoittaa siitä.
Kun jokin tarkistus epäonnistuu, skripti päättyy virheeseen ja GitHub lähettää sähköpostin
epäonnistuneesta ajosta. Salasanoja tai sähköpostiasetuksia ei tarvita.

Tarkistukset:
  - sivut vastaavat (200), oikea kieli, sivu on kokonainen eikä siinä ole PHP-virhettä
  - Vitrupen ja Vidzemen säädata on tuore (palvelimen sääcron toimii)
  - HTTPS-varmenteen voimassaoloa on jäljellä riittävästi (molemmat sivustot)
  - manāsvietās.lv (henkilökohtaiset sivut, sama palvelin ja tietokanta): etusivu, blogi, Vitrupe, Vidzeme, RSS
  - security.txt:n Expires-päivä ei ole lähellä

Vain Pythonin vakiokirjasto. Paikallinen ajo:  python3 scripts/valvonta.py
Toiseen osoitteeseen (esim. testikopio):       VALVONTA_URL=http://127.0.0.1:8095 python3 scripts/valvonta.py
"""
from __future__ import annotations

# Tietovirtakaavio (scripts/tietovirta.py): milloin ajetaan ja mitä muuta kuin URL-osoitteita luetaan/kirjoitetaan
AJO = "actions-schedule"
TULOKSET = ["email"]


import os
import re
import socket
import ssl
import sys
import time
import urllib.error
import urllib.request
from datetime import datetime, timedelta, timezone
from urllib.parse import urlsplit

SIVUSTO = os.environ.get("VALVONTA_URL", "https://manalasdungeon.lv").rstrip("/")
# Henkilökohtainen sivusto (blogi, Vitrupe, Vidzeme, vieraskirja) samalla palvelimella ja samalla tietokannalla
MV = os.environ.get("VALVONTA_MV_URL", "https://xn--mansviets-7bbf.lv").rstrip("/")
UA = "manalasdungeon-valvonta/1.0 (+https://github.com/ManalasDungeon/manalasdungeon.lv)"
AIKARAJA = 20                 # s / pyyntö
YRITYKSET = 3                 # hetkellinen katkos ei vielä hälytä
YRITYSVALI = float(os.environ.get("VALVONTA_YRITYSVALI", "20"))

# Sivut, joiden sääosion päivitysaika tarkistetaan (sama Python-cron kirjoittaa molemmat; sivut manāsvietās.lv:llä)
SAA_SIVUT = {"mv:/vitrupe/": "Vitrupen säädata", "mv:/vidzeme": "Vidzemen säädata"}
SAA_MAX_IKA = timedelta(hours=3)        # sääcron ajaa kerran tunnissa: yksi väliin jäänyt ajo ei hälytä
VARMENNE_MIN_PAIVAA = 14                # AutoSSL uusii yleensä ~30 pv ennen; alle 14 pv = uusinta ei toimi
SECURITY_TXT_MIN_PAIVAA = 30            # Expires uusitaan käsin kerran vuodessa

# (polku, sivun kieli tai None, pakollinen sisältö); "mv:"-alkuiset manāsvietās.lv:llä
SIVUT = [
    ("/", "lv", "</html>"),
    ("/?lang=en", "en", "</html>"),
    ("/?lang=fi", "fi", "</html>"),
    ("/galleria/", None, "</html>"),
    ("/portfolio", "lv", "</html>"),        # työnhaun kannalta tärkein sivu
    ("/sitemap.xml", None, "<urlset"),
    ("mv:/", "lv", "</html>"),
    ("mv:/blogi", "lv", "</html>"),         # käyttää tietokantaa: kaatuu, jos tietokanta ei vastaa
    ("mv:/vitrupe/", "lv", "</html>"),
    ("mv:/vidzeme", "lv", "</html>"),
    ("mv:/rss", None, "<rss"),
    ("mv:/sitemap.xml", None, "<urlset"),
]

PHP_VIRHE = re.compile(
    r"(?:<b>)?(Fatal error|Parse error|Warning|Notice|Deprecated)(?:</b>)?:\s.{0,400}?\bon line\s+(?:<b>)?\d+",
    re.S,
)
HTML_KIELI = re.compile(r"<html\b[^>]*\blang=[\"']([a-zA-Z-]+)", re.I)
SAA_AIKA = re.compile(r"<time\b[^>]*class=[\"'][^\"']*\blaiks__atjaunots\b[^>]*datetime=[\"']([^\"']+)", re.I)
EXPIRES = re.compile(r"^\s*Expires:\s*(\S+)\s*$", re.I | re.M)


# ---------- puhtaat tarkistusfunktiot (yksikkötestattavat) ----------

def sivun_ongelmat(status: int, runko: str, kieli: str | None, pakollinen: str) -> list[str]:
    """Palauttaa sivun ongelmat (tyhjä lista = kunnossa)."""
    if status != 200:
        return [f"HTTP {status}"]
    ongelmat = []
    m = PHP_VIRHE.search(runko)
    if m:
        ongelmat.append(f"PHP-virhe: {m.group(1)}")
    if pakollinen not in runko:
        ongelmat.append(f"sivu on vajaa (puuttuu {pakollinen})")
    if kieli:
        k = HTML_KIELI.search(runko)
        if not k or k.group(1).lower() != kieli:
            ongelmat.append(f"väärä kieli: {k.group(1) if k else 'ei lang-määritettä'} (odotettiin {kieli})")
    return ongelmat


def saan_paivitysaika(html: str) -> datetime | None:
    """Vitrupen sääosion päivitysaika <time class="laiks__atjaunots" datetime="...">-elementistä."""
    m = SAA_AIKA.search(html)
    if not m:
        return None
    try:
        t = datetime.fromisoformat(m.group(1))
    except ValueError:
        return None
    return t if t.tzinfo else t.replace(tzinfo=timezone.utc)


def saan_ongelma(html: str, nyt: datetime) -> str | None:
    t = saan_paivitysaika(html)
    if t is None:
        return "sääosio puuttuu sivulta (data puuttuu tai sitä ei voi lukea)"
    ika = nyt - t
    if ika > SAA_MAX_IKA:
        tunnit = ika.total_seconds() / 3600
        return f"säädata on {tunnit:.1f} h vanha (raja {SAA_MAX_IKA.total_seconds() / 3600:.0f} h): tarkista sääcron"
    return None


def security_txt_expires(teksti: str) -> datetime | None:
    m = EXPIRES.search(teksti)
    if not m:
        return None
    try:
        return datetime.fromisoformat(m.group(1).replace("Z", "+00:00"))
    except ValueError:
        return None


def paivia_jaljella(loppu: datetime, nyt: datetime) -> int:
    return int((loppu - nyt).total_seconds() // 86400)


# ---------- verkko ----------

def hae(polku: str) -> tuple[int, str]:
    """GET; uudelleenyritys verkkovirheillä ja 5xx-vastauksilla. Palauttaa (status, runko)."""
    viimeisin: tuple[int, str] = (0, "")
    for yritys in range(YRITYKSET):
        if yritys:
            time.sleep(YRITYSVALI)
        url = MV + polku[3:] if polku.startswith("mv:") else SIVUSTO + polku
        req = urllib.request.Request(url, headers={"User-Agent": UA, "Accept-Language": "lv"})
        try:
            with urllib.request.urlopen(req, timeout=AIKARAJA) as r:
                return r.status, r.read().decode("utf-8", "replace")
        except urllib.error.HTTPError as e:
            viimeisin = (e.code, e.read().decode("utf-8", "replace"))
            if e.code < 500:
                return viimeisin
        except (urllib.error.URLError, OSError) as e:
            syy = getattr(e, "reason", e)
            viimeisin = (0, f"yhteysvirhe: {syy}")
    return viimeisin


def varmenteen_loppu(host: str, portti: int = 443) -> datetime:
    ctx = ssl.create_default_context()
    ctx.minimum_version = ssl.TLSVersion.TLSv1_2      # TLS 1.0 ja 1.1 eivät kelpaa (CodeQL py/insecure-protocol)
    with socket.create_connection((host, portti), timeout=AIKARAJA) as s:
        with ctx.wrap_socket(s, server_hostname=host) as t:
            cert = t.getpeercert()
    return datetime.fromtimestamp(ssl.cert_time_to_seconds(cert["notAfter"]), tz=timezone.utc)


# ---------- ajo ----------

def aja() -> list[tuple[str, bool, str]]:
    tulokset: list[tuple[str, bool, str]] = []
    nyt = datetime.now(timezone.utc)
    saa_html: dict[str, str] = {}

    for polku, kieli, pakollinen in SIVUT:
        status, runko = hae(polku)
        if status == 0:
            tulokset.append((polku, False, runko))
            continue
        ongelmat = sivun_ongelmat(status, runko, kieli, pakollinen)
        tulokset.append((polku, not ongelmat, "; ".join(ongelmat) or "OK"))
        if polku in SAA_SIVUT and status == 200:
            saa_html[polku] = runko

    for polku, nimi in SAA_SIVUT.items():
        if polku not in saa_html:
            tulokset.append((nimi, False, f"sivu {polku} ei vastannut"))
            continue
        o = saan_ongelma(saa_html[polku], nyt)
        t = saan_paivitysaika(saa_html[polku])
        tulokset.append((nimi, o is None, o or f"päivitetty {t:%d.%m.%Y %H:%M}"))

    status, teksti = hae("/.well-known/security.txt")
    exp = security_txt_expires(teksti) if status == 200 else None
    if exp is None:
        tulokset.append(("security.txt", False, f"Expires puuttuu tai sivu ei vastaa (HTTP {status})"))
    else:
        pv = paivia_jaljella(exp, nyt)
        tulokset.append(("security.txt", pv >= SECURITY_TXT_MIN_PAIVAA,
                         f"Expires {exp:%d.%m.%Y}, {pv} pv jäljellä" + ("" if pv >= SECURITY_TXT_MIN_PAIVAA else ": uusi päivämäärä")))

    for osoite, nimi in ((SIVUSTO, "HTTPS-varmenne"), (MV, "HTTPS-varmenne manāsvietās.lv")):
        osa = urlsplit(osoite)
        if osa.scheme != "https":
            continue
        try:
            loppu = varmenteen_loppu(osa.hostname or "", osa.port or 443)
            pv = paivia_jaljella(loppu, nyt)
            tulokset.append((nimi, pv >= VARMENNE_MIN_PAIVAA,
                             f"voimassa {loppu:%d.%m.%Y} asti, {pv} pv" + ("" if pv >= VARMENNE_MIN_PAIVAA else ": AutoSSL ei ole uusinut")))
        except (OSError, ssl.SSLError, KeyError, ValueError) as e:
            tulokset.append((nimi, False, f"tarkistus epäonnistui: {e}"))
    return tulokset


def raportoi(tulokset: list[tuple[str, bool, str]]) -> int:
    virheita = 0
    for nimi, ok, viesti in tulokset:
        print(f"{'✓' if ok else '✗'} {nimi}: {viesti}")
        if not ok:
            virheita += 1
            if os.environ.get("GITHUB_ACTIONS"):
                print(f"::error title=Valvonta: {nimi}::{viesti}")
    yhteenveto = os.environ.get("GITHUB_STEP_SUMMARY")
    if yhteenveto:
        with open(yhteenveto, "a", encoding="utf-8") as f:
            f.write(f"### Valvonta {SIVUSTO}: " + ("kaikki kunnossa\n\n" if not virheita else f"{virheita} ongelmaa\n\n"))
            f.write("| | Kohde | Tulos |\n|---|---|---|\n")
            for nimi, ok, viesti in tulokset:
                f.write(f"| {'✅' if ok else '❌'} | `{nimi}` | {viesti.replace('|', '/')} |\n")
    print(f"\n{len(tulokset) - virheita}/{len(tulokset)} kunnossa")
    return 1 if virheita else 0


if __name__ == "__main__":
    sys.exit(raportoi(aja()))
