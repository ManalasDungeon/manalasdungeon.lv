#!/usr/bin/env python3
"""
Vitrupes Pludmale – laika dati
Hakee kerran tunnissa:
  * LVĢMC:n havainnot Ainažin asemalta (data.gov.lv, CC0)
  * Open-Meteo: nykyinen sää + 3 päivän ennuste Vitrupeen
  * Open-Meteo Marine: aallot ja meriveden lämpö (malli)
  * LVĢMC:n Salacgrīvan meriasema: mitattu meriveden lämpö, joka korvaa malliarvon, kun se on tuore
  * Tuntisarjat kaavioihin (edelliset ja seuraavat 24 h): lämpötila, tuuli, merenpinta ja aallot
ja kirjoittaa ne tiedostoon laiks.json, jonka PHP-sivu lukee.

Samalla ajolla Vidzeme-sivun kaupungit (Salacgrīva, Limbaži, Cēsis, Valmiera):
  * Open-Meteo: nykyinen sää + 3 päivän ennuste jokaiselle (yksi pyyntö)
  * LVĢMC-havainto, jos asema on alle ~15 km päässä (Ainaži, Priekuļi)
  * LVĢMC-jokiasemat: Gaujan ja Salacan vedenkorkeus, 24 h muutos ja veden lämpö
-> vidzeme.json (API ja manāsvietās.lv:n vidzeme- ja karttasivu lukevat).

Vitrupelle lasketaan lisäksi rantapäivän indeksi 0–10 (beach_index) ja
revontulivahti (aurora): NOAA SWPC:n Kp-ennuste + Open-Meteon pilvisyys tulevalle yölle.
Auringonnousu ja -lasku lasketaan PHP:ssä (date_sun_info), eivät tarvitse cronia.

Vain Pythonin vakiokirjasto – pip-asennuksia ei tarvita.
Cron (kerran tunnissa, esim. 20 min yli):
  20 * * * * /home3/manalasd/virtualenv/pytest/3.13/bin/python /home3/manalasd/scripts/laika_dati.py

Repossa: scripts/laika_dati.py. cPanel-deploy (.cpanel.yml) kopioi sen kotikansioon ~/scripts/
verkkojuuren ulkopuolelle. Testit: tests/python/test_laika_dati.py.
"""
# Tietovirtakaavio (scripts/tietovirta.py): milloin ajetaan ja mitä muuta kuin URL-osoitteita luetaan/kirjoitetaan
AJO = "cron-hourly"

import csv
import io
import json
import os
import sys
import tempfile
import urllib.parse
import urllib.request
from datetime import datetime, timedelta, timezone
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

# Revontulet: NOAA SWPC:n planetaarinen Kp (havaittu + 3 vrk ennuste, 3 h jaksot, UTC; julkista dataa)
KP_URL = "https://services.swpc.noaa.gov/products/noaa-planetary-k-index-forecast.json"
# Vitrupen leveyspiirillä (57,6° N) revontulet näkyvät pohjoistaivaalla yleensä Kp 5:stä alkaen
AURORA_LEVELS = [(6, "good"), (5, "possible"), (4, "camera")]     # muuten "unlikely"
AURORA_CLOUDED = 85          # yön keskipilvisyys %, jonka yli taivas on käytännössä peitossa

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

# LVĢMC:n jokiasemat (hidro_operativie_dati.csv, sama muoto kuin meteodata, ~48 h)
HYDRO_URL = (
    "https://data.gov.lv/dati/dataset/40d80be5-0c09-47c4-80f3-fad4bec19f33/"
    "resource/de5f06e9-6f44-497d-8ec2-72a2483608e8/download/hidro_operativie_dati.csv"
)
# (id, joki, asema, STATION_ID) – Gauja kulkee Valmieran ja Siguldan kautta, Salaca Mazsalacan
RIVERS = [
    ("gauja_valmiera", "Gauja", "Valmiera", "HD073052"),
    ("gauja_sigulda",  "Gauja", "Sigulda",  "HD073062"),
    ("salaca",         "Salaca", "Mazsalaca", "HD073003"),
]
RIVER_TREND_CM = 3          # yli ±3 cm vuorokaudessa = nousee / laskee
# Meriveden lämpö mitataan Salacgrīvan meriasemalla (~15 km Vitrupesta, SEDUT = meriveden lämpö °C, tunnin keskiarvo).
# Mittaus korvaa Open-Meteon mallin, kun se on tuore; muuten jää malliarvo.
SEA_STATION = ("SALACGRI", "Salacgrīva")
SEA_MAX_AGE_H = 6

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

# Revontulivahdille tuntipilvisyys ja päivä/yö (UTC, jotta täsmää NOAA:n aikoihin)
NIGHT_URL = "https://api.open-meteo.com/v1/forecast?" + urllib.parse.urlencode({
    "latitude": LAT,
    "longitude": LON,
    "hourly": "cloud_cover,is_day",
    "timezone": "UTC",
    "forecast_days": 2,
})

MARINE_URL = "https://marine-api.open-meteo.com/v1/marine?" + urllib.parse.urlencode({
    "latitude": SEA_LAT,
    "longitude": SEA_LON,
    "current": "wave_height,wave_direction,wave_period,sea_surface_temperature",
    "timezone": "Europe/Riga",
})

# Aikasarjakaaviot: tunneittain edelliset 24 h ja seuraavat 24 h (omat pyynnöt, jotta kaavion data
# ei voi kaataa nykyhetkeä tai päiväennustetta; past_hours/forecast_hours koskevat vain tuntidataa)
HOURLY_PARAMS = {
    "hourly": "temperature_2m,wind_speed_10m,wind_direction_10m,weather_code",
    "wind_speed_unit": "ms",
    "timezone": "Europe/Riga",
    "past_hours": 24,
    "forecast_hours": 25,
}
HOURLY_URL = "https://api.open-meteo.com/v1/forecast?" + urllib.parse.urlencode(
    {"latitude": LAT, "longitude": LON, **HOURLY_PARAMS})
TOWNS_HOURLY_URL = "https://api.open-meteo.com/v1/forecast?" + urllib.parse.urlencode({
    "latitude": ",".join(str(t[2]) for t in TOWNS),
    "longitude": ",".join(str(t[3]) for t in TOWNS),
    **HOURLY_PARAMS,
})
# Merenpinta (vuorovesi + ilmanpaine + tuuli, mallista; ei navigointiin) ja aallonkorkeus
MARINE_HOURLY_URL = "https://marine-api.open-meteo.com/v1/marine?" + urllib.parse.urlencode({
    "latitude": SEA_LAT,
    "longitude": SEA_LON,
    "hourly": "sea_level_height_msl,wave_height",
    "timezone": "Europe/Riga",
    "past_hours": 24,
    "forecast_hours": 25,
})

USER_AGENT = "VitrupesPludmale/1.0 (+https://xn--mansviets-7bbf.lv/vitrupe/)"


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


def parse_hourly(data, fields):
    """Open-Meteon tuntidata -> {"time": ["YYYY-MM-DD HH:MM", ...], avain: [arvo|None, ...]}.

    fields: [(Open-Meteon nimi, oma avain, kerroin, desimaalit)]. Palauttaa None, jos aikoja ei ole
    tai mikään sarja ei sisällä yhtään arvoa (esim. rannikkopiste mallin ulkopuolella).
    """
    h = (data or {}).get("hourly") or {}
    times = h.get("time") or []
    if not times:
        return None
    out = {"time": [str(t).replace("T", " ") for t in times]}
    any_value = False
    for src, dst, factor, digits in fields:
        vals = list(h.get(src) or [])[:len(times)]
        vals += [None] * (len(times) - len(vals))
        conv = []
        for v in vals:
            if isinstance(v, (int, float)):
                x = round(v * factor, digits)
                conv.append(int(x) if digits == 0 else x)
                any_value = True
            else:
                conv.append(None)
        out[dst] = conv
    return out if any_value else None


WEATHER_FIELDS = [("temperature_2m", "temp", 1, 1), ("wind_speed_10m", "wind", 1, 1), ("wind_direction_10m", "dir", 1, 0),
                  ("weather_code", "code", 1, 0)]      # säätyyppi: karttasivun aikaliukuri
SEA_FIELDS = [("sea_level_height_msl", "level", 100, 0), ("wave_height", "waves", 1, 1)]   # merenpinta cm


def get_hourly():
    return parse_hourly(fetch_json(HOURLY_URL), WEATHER_FIELDS)


def get_sea_hourly():
    return parse_hourly(fetch_json(MARINE_HOURLY_URL), SEA_FIELDS)


def get_towns_hourly():
    """Kaupunkien tuntisarjat yhdellä pyynnöllä -> {id: sarja}."""
    data = fetch_json(TOWNS_HOURLY_URL)
    if isinstance(data, dict):
        data = [data]
    if len(data) != len(TOWNS):
        raise RuntimeError(f"Open-Meteo palautti {len(data)} pistettä, odotettiin {len(TOWNS)}")
    out = {}
    for (tid, *_rest), d in zip(TOWNS, data):
        series = parse_hourly(d, WEATHER_FIELDS)
        if series:
            out[tid] = series
    return out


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


def parse_rivers(text):
    """Jokiasemien vedenkorkeus (LIMEN, cm), muutos ~24 h ja veden lämpö (WTEMD) -> lista.

    Muutos lasketaan arvoon, joka on lähimpänä 24 h ennen tuoreinta (20–28 h väliltä);
    jos sellaista ei ole, muutosta ja suuntaa ei näytetä.
    """
    wanted = {r[3] for r in RIVERS}
    series = {}  # (asema, suure) -> {aika: arvo}
    text = text.lstrip("\ufeff")
    for row in csv.DictReader(io.StringIO(text)):
        st, ab = row.get("STATION_ID"), row.get("ABBREVIATION")
        if st not in wanted or ab not in ("LIMEN", "WTEMD"):
            continue
        try:
            series.setdefault((st, ab), {})[row.get("DATETIME", "")] = float(row.get("VALUE", ""))
        except ValueError:
            continue

    fmt = "%Y.%m.%d %H:%M:%S"
    out = []
    for rid, river, place, st in RIVERS:
        levels = series.get((st, "LIMEN"))
        if not levels:
            continue
        t_last = max(levels)
        dt_last = datetime.strptime(t_last, fmt)
        item = {"id": rid, "river": river, "station": place, "time": lv_time(t_last),
                "level": levels[t_last], "change": None, "trend": None}
        best = None
        for t, v in levels.items():
            age = (dt_last - datetime.strptime(t, fmt)).total_seconds() / 3600
            if 20 <= age <= 28 and (best is None or abs(age - 24) < best[0]):
                best = (abs(age - 24), v)
        if best is not None:
            change = round(levels[t_last] - best[1])
            item["change"] = change
            item["trend"] = "up" if change > RIVER_TREND_CM else "down" if change < -RIVER_TREND_CM else "steady"
        # Kaavioon tasatunnit viimeiseltä 48 tunnilta (vanhimmasta uusimpaan)
        item["series"] = [[lv_time(t), v] for t, v in sorted(levels.items())
                          if t.endswith(":00:00") and (dt_last - datetime.strptime(t, fmt)).total_seconds() <= 48 * 3600]
        temps = series.get((st, "WTEMD"))
        if temps:
            t_temp = max(temps)
            age = (dt_last - datetime.strptime(t_temp, fmt)).total_seconds() / 3600
            if abs(age) <= 3:
                item["water_temp"] = temps[t_temp]
        out.append(item)
    if not out:
        raise RuntimeError("Jokiasemia ei löytynyt LVĢMC:n hydrodatasta")
    return out


_hydro_cache = {}


def hydro_text():
    """LVĢMC:n hydro-CSV (48 h kaikilta asemilta) haetaan vain kerran ajoa kohden."""
    if "text" not in _hydro_cache:
        _hydro_cache["text"] = fetch(HYDRO_URL, timeout=90).decode("utf-8-sig")
    return _hydro_cache["text"]


def get_rivers():
    return parse_rivers(hydro_text())


def parse_sea_temp(text, now=None, station=SEA_STATION, max_age_h=SEA_MAX_AGE_H):
    """Meriaseman tuorein meriveden lämpö (SEDUT) -> {"water_temp", "time", "station"} tai None.

    None, jos asemaa tai arvoa ei ole tai tuorein mittaus on yli max_age_h tuntia vanha
    (LVĢMC:n ajat ovat UTC:tä). Selvästi vialliset lukemat (alle −2 tai yli 35 °C) ohitetaan.
    """
    now = now or datetime.now(timezone.utc)
    sid, name = station
    best = None
    for row in csv.DictReader(io.StringIO(text.lstrip("\ufeff"))):
        if row.get("STATION_ID") != sid or row.get("ABBREVIATION") != "SEDUT":
            continue
        t = row.get("DATETIME", "")
        try:
            v = float(row.get("VALUE", ""))
        except ValueError:
            continue
        if -2 <= v <= 35 and (best is None or t > best[0]):
            best = (t, v)
    if best is None:
        return None
    try:
        utc = datetime.strptime(best[0], "%Y.%m.%d %H:%M:%S").replace(tzinfo=timezone.utc)
    except ValueError:
        return None
    if (now - utc).total_seconds() > max_age_h * 3600:
        return None
    return {"water_temp": best[1], "time": lv_time(best[0]), "station": name}


def get_sea_measured():
    return parse_sea_temp(hydro_text())


def merge_sea(sea, measured):
    """Mitattu meriveden lämpö malliarvon tilalle. water_source kertoo sivuille lähteen:
    "lvgmc" (+ water_station, water_time) tai "model" (Open-Meteo)."""
    sea = dict(sea or {})
    if measured:
        if sea.get("water_temp") is not None:
            sea["water_temp_model"] = sea["water_temp"]
        sea.update({"water_temp": measured["water_temp"], "water_source": "lvgmc",
                    "water_station": measured["station"], "water_time": measured["time"]})
    else:
        if sea.get("water_source") == "lvgmc":     # edellisen ajon mittaus: palautetaan sen malliarvo
            sea["water_temp"] = sea.get("water_temp_model")
        for k in ("water_station", "water_time", "water_temp_model"):
            sea.pop(k, None)
        if sea.get("water_temp") is not None:
            sea["water_source"] = "model"
    return sea


def beach_index(current, today, sea):
    """Rantapäivän indeksi 0–10 Vitrupelle (uiminen ja rannalla oleskelu).

    Lähtee kymmenestä ja vähentää: ilma (päivän ylin), vesi, tuuli (nyt), aallot ja
    sää (päivän säätila). Palauttaa pisteet, tilan (summer/winter) ja enintään
    kaksi suurinta syytä, jotka sivu kääntää teksteiksi.
    """
    def band(v, steps):
        # steps: [(raja, miinus), ...] nousevassa järjestyksessä; v alle rajan -> miinus
        if v is None:
            return 0
        for limit, minus in steps:
            if v < limit:
                return minus
        return 0

    air = (today or {}).get("tmax", (current or {}).get("temp"))
    water = (sea or {}).get("water_temp")
    wind = (current or {}).get("wind")
    waves = (sea or {}).get("wave_height")
    code = int((today or {}).get("code", (current or {}).get("code", 0)) or 0)

    minus = {
        "air_cold":   band(air, [(12, 7), (16, 5), (20, 3), (24, 1)]),
        "water_cold": band(water, [(13, 4), (16, 3), (18, 2), (20, 1)]),
        "windy":      0 if wind is None else (5 if wind > 10 else 3 if wind > 7 else 1 if wind > 4 else 0),
        "waves":      0 if waves is None else (2 if waves > 1.0 else 1 if waves > 0.5 else 0),
        "weather":    5 if code >= 95 else 3 if (61 <= code <= 67 or 80 <= code <= 86 or 71 <= code <= 77)
                      else 2 if 51 <= code <= 57 else 1 if code in (3, 45, 48) else 0,
    }
    if minus["weather"] >= 5:
        reason_weather = "thunder"
    elif minus["weather"] >= 2:
        reason_weather = "precip"
    else:
        reason_weather = "cloudy"
    score = max(0, min(10, 10 - sum(minus.values())))
    reasons = [k if k != "weather" else reason_weather
               for k, v in sorted(minus.items(), key=lambda kv: -kv[1]) if v > 0][:2]
    winter = (water is not None and water < 10) or (air is not None and air < 8)
    return {"score": score, "mode": "winter" if winter else "summer", "reasons": reasons,
            "water_temp": water, "air": air}


def _utc(s):
    """'2026-12-15T21:00' tai '2026-12-15T21:00:00' (UTC) -> aware datetime"""
    return datetime.fromisoformat(s[:16]).replace(tzinfo=timezone.utc)


def _riga(dt):
    return dt.astimezone(ZoneInfo("Europe/Riga"))


def aurora_watch(kp_rows, hourly, now):
    """Revontulivahti tulevalle yölle Vitrupessa.

    kp_rows: NOAA:n lista {"time_tag", "kp", "observed"} (3 h jaksot, UTC)
    hourly:  Open-Meteon {"time": [...], "cloud_cover": [...], "is_day": [...]} (UTC)
    now:     aware datetime

    Yö = yhtenäinen jakso tunteja, joilla is_day = 0, alkaen nyt tai seuraavasta pimeästä
    tunnista (alku enintään 18 h päästä, loppu aamulla). Valoisina öinä (n. 10.5.–5.8.) taivas ei pimene
    tarpeeksi, joten silloin palautetaan bright = True.
    """
    times = [_utc(t) for t in hourly.get("time", [])]
    clouds = hourly.get("cloud_cover", [])
    is_day = hourly.get("is_day", [])
    hour_now = now.replace(minute=0, second=0, microsecond=0)

    window = []
    for i, t in enumerate(times):
        if t < hour_now or (not window and t > now + timedelta(hours=18)):
            continue                                # yön pitää alkaa 18 h sisällä, jatkua saa aamuun
        if i < len(is_day) and is_day[i] == 0:
            window.append(i)
        elif window:
            break                                   # yö päättyi
    if not window:
        raise RuntimeError("Tulevaa yötä ei löytynyt tuntidatasta")

    start = times[window[0]]
    end = times[window[-1]] + timedelta(hours=1)
    cc = [clouds[i] for i in window if i < len(clouds) and clouds[i] is not None]
    cloud_avg = round(sum(cc) / len(cc)) if cc else None

    best = None
    for row in kp_rows:
        try:
            t = _utc(str(row["time_tag"]))
            kp = float(row["kp"])
        except (KeyError, TypeError, ValueError):
            continue
        if t < end and t + timedelta(hours=3) > start and (best is None or kp > best[0]):
            best = (kp, t, row.get("observed"))
    if best is None:
        raise RuntimeError("Kp-arvoa ei löytynyt tulevalle yölle")

    # Nykyhetken Kp (3 h jakso, johon nyt osuu): taivaspaneelin, kartan ja hiukkasten revontulet
    kp_now = None
    for row in kp_rows:
        try:
            t = _utc(str(row["time_tag"]))
            if t <= now < t + timedelta(hours=3):
                kp_now = round(float(row["kp"]), 2)
        except (KeyError, TypeError, ValueError):
            continue

    kp = round(best[0], 1)
    level = next((name for limit, name in AURORA_LEVELS if kp >= limit), "unlikely")
    local = _riga(start)
    bright = (local.month, local.day) >= (5, 10) and (local.month, local.day) <= (8, 5)
    return {
        "kp": kp,
        "kp_time": _riga(best[1]).strftime("%Y-%m-%d %H:%M"),
        "kp_type": best[2],
        "level": level,
        "clouds": cloud_avg,
        "clouded": cloud_avg is not None and cloud_avg >= AURORA_CLOUDED,
        "start": local.strftime("%Y-%m-%d %H:%M"),
        "end": _riga(end).strftime("%Y-%m-%d %H:%M"),
        "bright": bright,
        "kp_now": kp_now,
    }


def get_aurora():
    kp_rows = fetch_json(KP_URL)
    if not isinstance(kp_rows, list):
        raise RuntimeError("NOAA:n Kp-data ei ole lista")
    return aurora_watch(kp_rows, fetch_json(NIGHT_URL).get("hourly", {}), datetime.now(timezone.utc))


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
    previous = load_previous(VIDZEME_OUT)
    prev = {t.get("id"): t for t in previous.get("towns", []) if isinstance(t, dict)}
    prev_rivers = previous.get("rivers", [])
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

    try:
        rivers = get_rivers()
    except Exception as e:
        rivers = None
        errors.append(f"LVĢMC hydro: {e}")

    try:                                 # kaaviodata ei ole kriittinen: virhe vain lokiin
        hourly = get_towns_hourly()
    except Exception as e:
        hourly = {}
        print(f"Open-Meteo tuntisarjat (Vidzeme): {e}", file=sys.stderr)

    result = []
    for tid, name, _lat, _lon, station in TOWNS:
        row = dict(prev.get(tid, {}))
        row.update({"id": tid, "name": name})
        if tid in towns:
            row.update(towns[tid])
        if tid in hourly:
            row["hourly"] = hourly[tid]
        else:
            row.pop("hourly", None)          # vanhaa vuorokautta ei näytetä uutena
        if tid in obs:
            row["observation"] = obs[tid]
        elif not station:
            row.pop("observation", None)
        if row.get("current"):
            result.append(row)

    if towns:                            # ilman tuoretta ennustetta päivitysaikaa ei siirretä
        write_atomic(VIDZEME_OUT, {
            "towns": result,
            "rivers": rivers if rivers is not None else prev_rivers,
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

    try:                                 # mitattu meriveden lämpö Salacgrīvasta (ei kriittinen)
        measured = get_sea_measured()
    except Exception as e:
        measured = None
        print(f"LVĢMC meriasema: {e}", file=sys.stderr)
    if result.get("sea") or measured:
        result["sea"] = merge_sea(result.get("sea"), measured)

    for key, getter in (("hourly", get_hourly), ("sea_hourly", get_sea_hourly)):
        try:                             # kaaviodata ei ole kriittinen: virhe vain lokiin
            series = getter()
        except Exception as e:
            series = None
            print(f"Tuntisarja {key}: {e}", file=sys.stderr)
        if series:
            result[key] = series
        else:
            result.pop(key, None)            # vanhaa vuorokautta ei näytetä uutena

    try:
        result["aurora"] = get_aurora()
    except Exception as e:
        result.pop("aurora", None)          # vanhaa yötä ei näytetä uutena
        print(f"Revontulivahti: {e}", file=sys.stderr)

    if result.get("current"):
        today = (result.get("forecast") or [None])[0]
        result["beach"] = beach_index(result.get("current"), today, result.get("sea"))

    if len(errors) < 3:
        result["updated"] = datetime.now(timezone.utc).isoformat(timespec="seconds")
        write_atomic(OUT, result)

    vidzeme_errors = update_vidzeme()

    for err in errors + vidzeme_errors:
        print(err, file=sys.stderr)
    return 1 if len(errors) == 3 else 0


if __name__ == "__main__":
    sys.exit(main())
