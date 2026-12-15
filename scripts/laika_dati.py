#!/usr/bin/env python3
"""
Vitrupes Pludmale – laika dati
Hakee kerran tunnissa:
  * LVĢMC:n havainnot Ainažin asemalta (data.gov.lv, CC0)
  * Open-Meteo: nykyinen sää + 3 päivän ennuste Vitrupeen
  * Open-Meteo Marine: aallot ja meriveden lämpö
ja kirjoittaa ne tiedostoon laiks.json, jonka PHP-sivu lukee.

Samalla ajolla Vidzeme-sivun kaupungit (Salacgrīva, Limbaži, Cēsis, Valmiera):
  * Open-Meteo: nykyinen sää + 3 päivän ennuste jokaiselle (yksi pyyntö)
  * LVĢMC-havainto, jos asema on alle ~15 km päässä (Ainaži, Priekuļi)
-> vidzeme.json (vidzeme.php lukee).

Vain Pythonin vakiokirjasto – pip-asennuksia ei tarvita.
Cron (kerran tunnissa, esim. 20 min yli):
  20 * * * * /home3/manalasd/virtualenv/pytest/3.13/bin/python /home3/manalasd/scripts/laika_dati.py

Repossa: scripts/laika_dati.py. cPanel-deploy (.cpanel.yml) kopioi sen kotikansioon ~/scripts/
verkkojuuren ulkopuolelle. Testit: tests/python/test_laika_dati.py.
"""
import csv
import io
import json
import os
import sys
import tempfile
import urllib.parse
import urllib.request
from datetime import datetime, timezone
from zoneinfo import ZoneInfo

# --- Asetukset -------------------------------------------------------------
# Testeissä ja käsiajossa kohteen voi vaihtaa ympäristömuuttujalla LAIKS_OUT
OUT = os.environ.get("LAIKS_OUT", "/home3/manalasd/public_html/vitrupe/data/laiks.json")
VIDZEME_OUT = os.environ.get("VIDZEME_OUT", "/home3/manalasd/public_html/vitrupe/data/vidzeme.json")

# Vidzeme-sivun kaupungit: (id, nimi, lat, lon, lähin LVĢMC-asema tai None).
# Asema vain, jos se on lähellä: Ainaži–Salacgrīva ~13 km, Priekuļi–Cēsis ~5 km.
# Limbažin ja Valmieran lähimmät asemat ovat 25–30 km päässä -> pelkkä ennustemallin arvo.
TOWNS = [
    ("salacgriva", "Salacgrīva", 57.753, 24.359, ("RIAI99PA", "Ainaži")),
    ("limbazi",    "Limbaži",    57.513, 24.713, None),
    ("cesis",      "Cēsis",      57.312, 25.274, ("RIPR99PA", "Priekuļi")),
    ("valmiera",   "Valmiera",   57.538, 25.426, None),
]

# Vitrupe (rannikko) ja piste hieman merelle päin aaltodataa varten
LAT, LON = 57.62, 24.38
SEA_LAT, SEA_LON = 57.62, 24.30

STATION_ID = "RIAI99PA"      # LVĢMC Ainaži (lähin rannikkoasema)
STATION_NAME = "Ainaži"

LVGMC_URL = (
    "https://data.gov.lv/dati/dataset/40d80be5-0c09-47c4-80f3-fad4bec19f33/"
    "resource/17460efb-ae99-4d1d-8144-1068f184b05f/download/meteo_operativie_dati.csv"
)

# LVĢMC-parametrit -> JSON-avaimet
LVGMC_PARAMS = {
    "HTDRY": "temp",        # tunnin keskilämpötila °C
    "HWNDS": "wind",        # tunnin keskituuli m/s
    "HWSMX": "gust",        # tunnin maksimipuuska m/s
    "HWDAV": "wind_dir",    # tunnin keskimääräinen tuulen suunta °
    "HPRAB": "precip",      # tunnin sademäärä mm
    "HRLH": "humidity",     # suhteellinen kosteus %
    "HPRSL": "pressure",    # ilmanpaine merenpinnan tasolla hPa
    "VSBAV": "visibility",  # näkyvyys m
}

FORECAST_URL = "https://api.open-meteo.com/v1/forecast?" + urllib.parse.urlencode({
    "latitude": LAT,
    "longitude": LON,
    "current": "temperature_2m,relative_humidity_2m,weather_code,"
               "wind_speed_10m,wind_direction_10m,wind_gusts_10m",
    "daily": "weather_code,temperature_2m_max,temperature_2m_min,"
             "precipitation_sum,wind_speed_10m_max",
    "wind_speed_unit": "ms",
    "timezone": "Europe/Riga",
    "forecast_days": 3,
})

# Open-Meteo hyväksyy useita pisteitä pilkuilla erotettuina ja palauttaa listan samassa järjestyksessä
TOWNS_URL = "https://api.open-meteo.com/v1/forecast?" + urllib.parse.urlencode({
    "latitude": ",".join(str(t[2]) for t in TOWNS),
    "longitude": ",".join(str(t[3]) for t in TOWNS),
    "current": "temperature_2m,weather_code,wind_speed_10m,wind_direction_10m,wind_gusts_10m",
    "daily": "weather_code,temperature_2m_max,temperature_2m_min,"
             "precipitation_sum,wind_speed_10m_max",
    "wind_speed_unit": "ms",
    "timezone": "Europe/Riga",
    "forecast_days": 3,
})

MARINE_URL = "https://marine-api.open-meteo.com/v1/marine?" + urllib.parse.urlencode({
    "latitude": SEA_LAT,
    "longitude": SEA_LON,
    "current": "wave_height,wave_direction,wave_period,sea_surface_temperature",
    "timezone": "Europe/Riga",
})

USER_AGENT = "VitrupesPludmale/1.0 (+https://manalasdungeon.lv/vitrupe/)"


# --- Apufunktiot -----------------------------------------------------------
def fetch(url, timeout=60):
    req = urllib.request.Request(url, headers={"User-Agent": USER_AGENT})
    with urllib.request.urlopen(req, timeout=timeout) as resp:
        return resp.read()


def fetch_json(url):
    return json.loads(fetch(url).decode("utf-8"))


RIGA = ZoneInfo("Europe/Riga")


def lv_time(s):
    """LVĢMC:n aika on UTC:tä (tarkistettu 12/2026: havainto näkyi aina ~2 h ajoaikaa
    jäljessä talviaikana). Muunnetaan Latvian aikaan:
    '2026.12.11 20:00:00' (UTC) -> '2026-12-11 22:00'."""
    utc = datetime.strptime(s, "%Y.%m.%d %H:%M:%S").replace(tzinfo=timezone.utc)
    return utc.astimezone(RIGA).strftime("%Y-%m-%d %H:%M")


# --- Lähteet ---------------------------------------------------------------
def parse_observation(text, station_id=STATION_ID, station_name=STATION_NAME):
    """Aseman (oletus Ainaži) tuoreimmat arvot LVĢMC:n CSV-tekstistä (viimeiset 48 h).

    Suureet päivittyvät eri tahtiin (esim. kosteus voi olla tunnin edellä muita),
    joten jokaisesta otetaan oma tuorein arvonsa. Mukaan otetaan vain arvot, jotka
    ovat enintään 3 tuntia vanhempia kuin tuorein lämpötila, jotta näkyvissä ei ole
    vanhentuneita lukemia.
    """
    latest = {}  # avain -> (aika, arvo)
    text = text.lstrip("\ufeff")  # BOM pois, muuten 1. sarakkeen nimi on "\ufeffSTATION_ID"
    for row in csv.DictReader(io.StringIO(text)):
        if row.get("STATION_ID") != station_id:
            continue
        key = LVGMC_PARAMS.get(row.get("ABBREVIATION"))
        if not key:
            continue
        t = row.get("DATETIME", "")
        try:
            value = float(row.get("VALUE", ""))
        except ValueError:
            continue
        # Muoto VVVV.KK.PP HH:MM:SS järjestyy oikein merkkijonona
        if key not in latest or t > latest[key][0]:
            latest[key] = (t, value)

    if not latest:
        raise RuntimeError(f"Asemaa {station_id} ei löytynyt LVĢMC-datasta")

    ref = latest["temp"][0] if "temp" in latest else max(t for t, _ in latest.values())
    ref_dt = datetime.strptime(ref, "%Y.%m.%d %H:%M:%S")
    obs = {"station": station_name, "time": lv_time(ref)}
    for key, (t, value) in latest.items():
        age_h = (ref_dt - datetime.strptime(t, "%Y.%m.%d %H:%M:%S")).total_seconds() / 3600
        if age_h <= 3:
            obs[key] = value
    if obs.get("wind_dir") is not None and obs["wind_dir"] > 360:  # 999 = vaihteleva suunta
        obs["wind_dir"] = None
    return obs


_lvgmc_cache = {}


def lvgmc_text():
    """LVĢMC:n CSV (48 h kaikilta asemilta) haetaan vain kerran ajoa kohden."""
    if "text" not in _lvgmc_cache:
        _lvgmc_cache["text"] = fetch(LVGMC_URL, timeout=90).decode("utf-8-sig")
    return _lvgmc_cache["text"]


def get_observation():
    return parse_observation(lvgmc_text())


def get_forecast():
    return parse_forecast(fetch_json(FORECAST_URL))


def parse_forecast(data):
    """Open-Meteon vastaus -> (nykyhetki, päivät)."""
    cur = data.get("current", {})
    current = {
        "time": cur.get("time", "").replace("T", " "),
        "temp": cur.get("temperature_2m"),
        "humidity": cur.get("relative_humidity_2m"),
        "code": cur.get("weather_code"),
        "wind": cur.get("wind_speed_10m"),
        "wind_dir": cur.get("wind_direction_10m"),
        "gust": cur.get("wind_gusts_10m"),
    }
    d = data.get("daily", {})
    days = []
    for i, date in enumerate(d.get("time", [])):
        days.append({
            "date": date,
            "code": d["weather_code"][i],
            "tmax": d["temperature_2m_max"][i],
            "tmin": d["temperature_2m_min"][i],
            "precip": d["precipitation_sum"][i],
            "wind": d["wind_speed_10m_max"][i],
        })
    return current, days


def get_sea():
    data = fetch_json(MARINE_URL)
    cur = data.get("current", {})
    return {
        "time": cur.get("time", "").replace("T", " "),
        "wave_height": cur.get("wave_height"),
        "wave_dir": cur.get("wave_direction"),
        "wave_period": cur.get("wave_period"),
        "water_temp": cur.get("sea_surface_temperature"),
    }


def get_towns():
    """Kaupunkien ennusteet yhdellä pyynnöllä -> {id: {name, current, forecast}}."""
    data = fetch_json(TOWNS_URL)
    if isinstance(data, dict):          # yksi piste palauttaa olion, useampi listan
        data = [data]
    if len(data) != len(TOWNS):
        raise RuntimeError(f"Open-Meteo palautti {len(data)} pistettä, odotettiin {len(TOWNS)}")
    towns = {}
    for (tid, name, _lat, _lon, _st), d in zip(TOWNS, data):
        current, days = parse_forecast(d)
        towns[tid] = {"name": name, "current": current, "forecast": days}
    return towns


def get_town_observations():
    """Lähimpien asemien havainnot -> {id: havainto}. Puuttuva asema ei kaada muita."""
    text = lvgmc_text()
    out = {}
    for tid, _name, _lat, _lon, station in TOWNS:
        if station:
            try:
                out[tid] = parse_observation(text, station[0], station[1])
            except RuntimeError:
                pass
    return out


def update_vidzeme():
    """vidzeme.json: kaupungit samassa järjestyksessä kuin sivulla. Vanhat arvot säilyvät virheessä."""
    prev = {t.get("id"): t for t in load_previous(VIDZEME_OUT).get("towns", []) if isinstance(t, dict)}
    errors = []
    try:
        towns = get_towns()
    except Exception as e:
        towns = {}
        errors.append(f"Open-Meteo (Vidzeme): {e}")
    try:
        obs = get_town_observations()
    except Exception as e:
        obs = {}
        errors.append(f"LVĢMC (Vidzeme): {e}")

    result = []
    for tid, name, _lat, _lon, station in TOWNS:
        row = dict(prev.get(tid, {}))
        row.update({"id": tid, "name": name})
        if tid in towns:
            row.update(towns[tid])
        if tid in obs:
            row["observation"] = obs[tid]
        elif not station:
            row.pop("observation", None)
        if row.get("current"):
            result.append(row)

    if towns:                            # ilman tuoretta ennustetta päivitysaikaa ei siirretä
        write_atomic(VIDZEME_OUT, {
            "towns": result,
            "updated": datetime.now(timezone.utc).isoformat(timespec="seconds"),
        })
    return errors


# --- Pääohjelma ------------------------------------------------------------
def load_previous(path=None):
    try:
        with open(path or OUT, encoding="utf-8") as f:
            return json.load(f)
    except (OSError, ValueError):
        return {}


def write_atomic(path, data):
    directory = os.path.dirname(path)
    os.makedirs(directory, exist_ok=True)
    fd, tmp = tempfile.mkstemp(dir=directory, suffix=".tmp")
    with os.fdopen(fd, "w", encoding="utf-8") as f:
        json.dump(data, f, ensure_ascii=False, indent=1)
    os.chmod(tmp, 0o644)
    os.replace(tmp, path)


def main():
    result = load_previous()  # jos jokin lähde kaatuu, vanha arvo jää voimaan
    errors = []

    try:
        result["observation"] = get_observation()
    except Exception as e:
        errors.append(f"LVĢMC: {e}")

    try:
        result["current"], result["forecast"] = get_forecast()
    except Exception as e:
        errors.append(f"Open-Meteo forecast: {e}")

    try:
        result["sea"] = get_sea()
    except Exception as e:
        errors.append(f"Open-Meteo marine: {e}")

    if len(errors) < 3:
        result["updated"] = datetime.now(timezone.utc).isoformat(timespec="seconds")
        write_atomic(OUT, result)

    vidzeme_errors = update_vidzeme()

    for err in errors + vidzeme_errors:
        print(err, file=sys.stderr)
    return 1 if len(errors) == 3 else 0


if __name__ == "__main__":
    sys.exit(main())
