"""Yksikkötestit: scripts/laika_dati.py (Vitrupen säädata). Vain vakiokirjasto.

Aja:  python3 -m unittest discover -s tests/python -v
"""
import importlib.util
import json
import os
import tempfile
import unittest
import urllib.parse
from datetime import datetime, timedelta, timezone
from pathlib import Path
from unittest import mock

SKRIPTI = Path(__file__).resolve().parents[2] / "scripts" / "laika_dati.py"
spec = importlib.util.spec_from_file_location("laika_dati", SKRIPTI)
ld = importlib.util.module_from_spec(spec)
spec.loader.exec_module(ld)

# LVĢMC:n operatiivisen CSV:n muoto: BOM, otsikkorivi ilman lainausmerkkejä, arvot lainausmerkeissä
CSV = "﻿STATION_ID,ABBREVIATION,DATETIME,VALUE\n" + "\n".join([
    '"RIAI99PA","HTDRY","2026.12.11 19:00:00","-0.6"',
    '"RIAI99PA","HTDRY","2026.12.11 20:00:00","-1.1"',
    '"RIAI99PA","HWNDS","2026.12.11 20:00:00","3.1"',
    '"RIAI99PA","HWSMX","2026.12.11 20:00:00","5"',
    '"RIAI99PA","HWDAV","2026.12.11 20:00:00","999"',
    '"RIAI99PA","HRLH","2026.12.11 21:00:00","91"',
    '"RIAI99PA","HPRSL","2026.12.11 15:00:00","990"',
    '"RIAI99PA","LITOT","2026.12.11 20:00:00","0"',
    '"RIGU99MS","HTDRY","2026.12.11 22:00:00","4.0"',
    '"RIAI99PA","HPRAB","2026.12.11 20:00:00","ei"',
    '"RIPR99PA","HTDRY","2026.12.11 20:00:00","-3.4"',
    '"RIPR99PA","HWNDS","2026.12.11 20:00:00","1.2"',
])


class HavaintoTest(unittest.TestCase):
    def test_tuoreimmat_arvot_ainazista(self):
        obs = ld.parse_observation(CSV)
        self.assertEqual(obs["station"], "Ainaži")
        self.assertEqual(obs["time"], "2026-12-11 22:00")      # tuoreimman lämpötilan aika, UTC -> Riika (talvi +2)
        self.assertEqual(obs["temp"], -1.1)                     # ei vanhempaa 19:00-arvoa
        self.assertEqual(obs["wind"], 3.1)
        self.assertEqual(obs["gust"], 5.0)
        self.assertEqual(obs["humidity"], 91.0)                 # eri tunnilta, mutta tuore
        self.assertIsNone(obs["wind_dir"])                      # 999 = vaihteleva suunta

    def test_vanhat_ja_muut_arvot_jaavat_pois(self):
        obs = ld.parse_observation(CSV)
        self.assertNotIn("pressure", obs)                       # 5 h vanha
        self.assertNotIn("precip", obs)                         # ei numero
        self.assertNotIn("LITOT", obs)                          # ei käytössä

    def test_asema_puuttuu(self):
        with self.assertRaises(RuntimeError):
            ld.parse_observation('STATION_ID,ABBREVIATION,DATETIME,VALUE\n"RIGU99MS","HTDRY","2026.12.11 20:00:00","1"')


class AikaTest(unittest.TestCase):
    def test_utc_latvian_aikaan(self):
        self.assertEqual(ld.lv_time("2026.12.14 17:00:00"), "2026-12-14 19:00")   # talviaika +2
        self.assertEqual(ld.lv_time("2026.07.01 12:00:00"), "2026-07-01 15:00")   # kesäaika +3
        self.assertEqual(ld.lv_time("2026.12.31 23:00:00"), "2027-01-01 01:00")   # vuodenvaihde


class PaaohjelmaTest(unittest.TestCase):
    def setUp(self):
        self.kansio = tempfile.TemporaryDirectory()
        self.out = os.path.join(self.kansio.name, "data", "laiks.json")
        self.patch = mock.patch.object(ld, "OUT", self.out)
        self.patch.start()

    def tearDown(self):
        self.patch.stop()
        self.kansio.cleanup()

    def aja(self, havainto, ennuste, meri):
        with mock.patch.object(ld, "get_observation", havainto), \
             mock.patch.object(ld, "get_forecast", ennuste), \
             mock.patch.object(ld, "get_sea", meri), \
             mock.patch.object(ld, "get_sea_measured", getattr(self, "mitattu", lambda: None)), \
             mock.patch.object(ld, "update_vidzeme", lambda: []), \
             mock.patch.object(ld, "get_hourly", getattr(self, "tunnit", lambda: None)), \
             mock.patch.object(ld, "get_sea_hourly", lambda: None), \
             mock.patch.object(ld, "get_aurora", lambda: {"kp": 2.0, "level": "unlikely"}):
            return ld.main()

    def test_tuntisarja_mukaan_ja_kaatuessa_pois(self):
        self.tunnit = lambda: {"time": ["2026-12-15 10:00"], "temp": [1.5], "wind": [3.0], "dir": [200]}
        self.aja(lambda: {"temp": 1.0}, lambda: ({"temp": 2.0}, [{"date": "x"}]), lambda: {"water_temp": 3.5})
        self.assertEqual(json.loads(Path(self.out).read_text(encoding="utf-8"))["hourly"]["temp"], [1.5])

        def kaatuu():
            raise OSError("ei yhteyttä")
        self.tunnit = kaatuu
        rc = self.aja(lambda: {"temp": 1.0}, lambda: ({"temp": 2.0}, [{"date": "x"}]), lambda: {"water_temp": 3.5})
        self.assertEqual(rc, 0)                                        # kaaviodata ei kaada ajoa
        self.assertNotIn("hourly", json.loads(Path(self.out).read_text(encoding="utf-8")))   # vanhaa ei näytetä

    def test_kirjoittaa_jsonin(self):
        rc = self.aja(lambda: {"station": "Ainaži", "temp": 1.0},
                      lambda: ({"temp": 2.0, "code": 3}, [{"date": "2026-12-14", "code": 3}]),
                      lambda: {"water_temp": 3.5})
        self.assertEqual(rc, 0)
        data = json.loads(Path(self.out).read_text(encoding="utf-8"))
        self.assertEqual(data["current"]["temp"], 2.0)
        self.assertEqual(data["sea"]["water_temp"], 3.5)
        self.assertIn("updated", data)
        self.assertEqual(data["beach"]["mode"], "winter")                # rantaindeksi mukana
        self.assertEqual(oct(os.stat(self.out).st_mode & 0o777), "0o644")   # PHP saa lukea

    def test_kaatunut_lahde_sailyttaa_edelliset_tiedot(self):
        self.aja(lambda: {"temp": 1.0}, lambda: ({"temp": 2.0}, [{"date": "x"}]), lambda: {"water_temp": 3.5})

        def kaatuu():
            raise OSError("ei yhteyttä")
        rc = self.aja(lambda: {"temp": 5.0}, kaatuu, kaatuu)
        self.assertEqual(rc, 0)
        data = json.loads(Path(self.out).read_text(encoding="utf-8"))
        self.assertEqual(data["observation"]["temp"], 5.0)      # päivittyi
        self.assertEqual(data["current"]["temp"], 2.0)          # edellinen jäi voimaan
        self.assertEqual(data["sea"]["water_temp"], 3.5)

    def test_kaikki_kaatuvat_ei_kirjoiteta(self):
        def kaatuu():
            raise OSError("ei yhteyttä")
        rc = self.aja(kaatuu, kaatuu, kaatuu)
        self.assertEqual(rc, 1)
        self.assertFalse(os.path.exists(self.out))



HYDRO = "\ufeffSTATION_ID,ABBREVIATION,DATETIME,VALUE\n" + "\n".join([
    '"HD073052","LIMEN","2026.12.14 08:00:00","88"',
    '"HD073052","LIMEN","2026.12.14 20:00:00","90"',
    '"HD073052","LIMEN","2026.12.15 08:00:00","95"',
    '"HD073052","WTEMD","2026.12.15 08:00:00","0.4"',
    '"HD073062","LIMEN","2026.12.14 09:00:00","120"',
    '"HD073062","LIMEN","2026.12.15 08:00:00","118"',
    '"HD073003","LIMEN","2026.12.15 08:00:00","93"',
    '"SALACGRI","SEHL","2026.12.15 08:00:00","512"',
])


def fake_fetch(url, timeout=60):
    return (HYDRO if "hidro" in url else CSV).encode("utf-8")


def open_meteo(temp):
    """Yhden pisteen Open-Meteo-vastaus (sama muoto kuin listan alkiot usean pisteen haussa)."""
    return {"current": {"time": "2026-12-15T10:00", "temperature_2m": temp, "weather_code": 3,
                        "wind_speed_10m": 3.0, "wind_direction_10m": 200, "wind_gusts_10m": 6.0},
            "daily": {"time": ["2026-12-15", "2026-12-16", "2026-12-17"], "weather_code": [3, 61, 71],
                      "temperature_2m_max": [1.0, 2.0, 0.5], "temperature_2m_min": [-2.0, -1.0, -4.0],
                      "precipitation_sum": [0.0, 2.1, 1.0], "wind_speed_10m_max": [4.0, 6.0, 5.0]}}


class VidzemeTest(unittest.TestCase):
    def setUp(self):
        self.kansio = tempfile.TemporaryDirectory()
        self.out = os.path.join(self.kansio.name, "data", "vidzeme.json")
        self.patch = mock.patch.object(ld, "VIDZEME_OUT", self.out)
        self.patch.start()
        ld._lvgmc_cache.clear()
        ld._hydro_cache.clear()

    def tearDown(self):
        self.patch.stop()
        self.kansio.cleanup()
        ld._lvgmc_cache.clear()
        ld._hydro_cache.clear()

    def lue(self):
        return json.loads(Path(self.out).read_text(encoding="utf-8"))

    def test_toinen_asema(self):
        obs = ld.parse_observation(CSV, "RIPR99PA", "Priekuļi")
        self.assertEqual(obs["station"], "Priekuļi")
        self.assertEqual(obs["temp"], -3.4)

    def test_yksi_pyynto_kaikille_kaupungeille(self):
        self.assertIn("latitude=57.753%2C57.513%2C57.312%2C57.538", ld.TOWNS_URL)
        with mock.patch.object(ld, "fetch_json", lambda url: [open_meteo(t) for t in (1.0, 2.0, 3.0, 4.0)]):
            towns = ld.get_towns()
        self.assertEqual(list(towns), ["salacgriva", "limbazi", "cesis", "valmiera"])
        self.assertEqual(towns["cesis"]["current"]["temp"], 3.0)
        self.assertEqual(len(towns["valmiera"]["forecast"]), 3)

    def test_vaara_maara_pisteita(self):
        with mock.patch.object(ld, "fetch_json", lambda url: [open_meteo(1.0)]):
            with self.assertRaises(RuntimeError):
                ld.get_towns()

    def test_kirjoittaa_kaupungit_ja_havainnot(self):
        with mock.patch.object(ld, "fetch_json", lambda url: [open_meteo(t) for t in (1.0, 2.0, 3.0, 4.0)]), \
             mock.patch.object(ld, "fetch", fake_fetch):
            self.assertEqual(ld.update_vidzeme(), [])
        data = self.lue()
        self.assertEqual([t["id"] for t in data["towns"]], ["salacgriva", "limbazi", "cesis", "valmiera"])
        self.assertEqual(data["towns"][0]["observation"]["station"], "Ainaži")
        self.assertEqual(data["towns"][2]["observation"]["temp"], -3.4)
        self.assertNotIn("observation", data["towns"][1])            # Limbaži: ei lähellä asemaa
        self.assertEqual([r["id"] for r in data["rivers"]], ["gauja_valmiera", "gauja_sigulda", "salaca"])
        self.assertIn("updated", data)

    def test_ennusteen_kaatuessa_vanhat_tiedot_jaavat(self):
        with mock.patch.object(ld, "fetch_json", lambda url: [open_meteo(t) for t in (1.0, 2.0, 3.0, 4.0)]), \
             mock.patch.object(ld, "fetch", fake_fetch):
            ld.update_vidzeme()
        ennen = self.lue()
        ld._lvgmc_cache.clear()
        ld._hydro_cache.clear()

        def kaatuu(*a, **k):
            raise OSError("ei yhteyttä")
        with mock.patch.object(ld, "fetch_json", kaatuu), mock.patch.object(ld, "fetch", kaatuu):
            virheet = ld.update_vidzeme()
        self.assertEqual(len(virheet), 3)
        self.assertEqual(self.lue(), ennen)                            # tiedostoa ei kosketa



MERI = "\ufeffSTATION_ID,ABBREVIATION,DATETIME,VALUE\n" + "\n".join([
    '"SALACGRI","SEDUT","2026.12.21 07:00:00","2.9"',
    '"SALACGRI","SEDUT","2026.12.21 08:00:00","3.1"',
    '"SALACGRI","SEDUT","2026.12.21 09:00:00","99"',        # viallinen lukema ohitetaan
    '"SALACGRI","SEHL","2026.12.21 09:00:00","489"',
    '"HD073009","WTEMD","2026.12.21 09:00:00","1.8"',
])


class MerilampoTest(unittest.TestCase):
    NYT = datetime(2026, 12, 21, 9, 30, tzinfo=timezone.utc)

    def test_tuorein_mittaus(self):
        m = ld.parse_sea_temp(MERI, now=self.NYT)
        self.assertEqual(m, {"water_temp": 3.1, "time": "2026-12-21 10:00", "station": "Salacgrīva"})   # UTC -> Riika

    def test_vanha_tai_puuttuva(self):
        self.assertIsNone(ld.parse_sea_temp(MERI, now=self.NYT + timedelta(hours=7)))   # yli 6 h vanha
        self.assertIsNone(ld.parse_sea_temp(CSV, now=self.NYT))                        # asemaa ei ole

    def test_yhdistaminen(self):
        mitattu = {"water_temp": 3.1, "time": "2026-12-21 10:00", "station": "Salacgrīva"}
        s = ld.merge_sea({"water_temp": 4.6, "wave_height": 0.4}, mitattu)
        self.assertEqual((s["water_temp"], s["water_source"], s["water_station"], s["water_temp_model"]),
                         (3.1, "lvgmc", "Salacgrīva", 4.6))
        self.assertEqual(s["wave_height"], 0.4)                        # aallot mallista
        malli = ld.merge_sea({"water_temp": 4.6}, None)
        self.assertEqual((malli["water_temp"], malli["water_source"]), (4.6, "model"))
        self.assertNotIn("water_station", malli)
        # mallihaku kaatui ja mittaus puuttuu: edellisen ajon mittausta ei näytetä mallina
        vanha = ld.merge_sea(s, None)
        self.assertEqual((vanha["water_temp"], vanha["water_source"]), (4.6, "model"))

    def test_paaohjelma_kayttaa_mittausta(self):
        with tempfile.TemporaryDirectory() as k, mock.patch.object(ld, "OUT", os.path.join(k, "laiks.json")):
            with mock.patch.object(ld, "get_observation", lambda: {"temp": 1.0}), \
                 mock.patch.object(ld, "get_forecast", lambda: ({"temp": 2.0}, [{"date": "x", "tmax": 2.0}])), \
                 mock.patch.object(ld, "get_sea", lambda: {"water_temp": 4.6}), \
                 mock.patch.object(ld, "get_sea_measured", lambda: {"water_temp": 3.1, "time": "t", "station": "Salacgrīva"}), \
                 mock.patch.object(ld, "update_vidzeme", lambda: []), \
                 mock.patch.object(ld, "get_hourly", lambda: None), \
                 mock.patch.object(ld, "get_sea_hourly", lambda: None), \
                 mock.patch.object(ld, "get_aurora", lambda: None):
                self.assertEqual(ld.main(), 0)
            data = json.loads(Path(k, "laiks.json").read_text(encoding="utf-8"))
        self.assertEqual((data["sea"]["water_temp"], data["sea"]["water_source"]), (3.1, "lvgmc"))
        self.assertEqual(data["beach"]["water_temp"], 3.1)            # rantaindeksi käyttää mittausta


class JoetTest(unittest.TestCase):
    def test_vedenkorkeus_muutos_ja_suunta(self):
        r = {x["id"]: x for x in ld.parse_rivers(HYDRO)}
        v = r["gauja_valmiera"]
        self.assertEqual((v["river"], v["station"], v["level"]), ("Gauja", "Valmiera", 95.0))
        self.assertEqual((v["change"], v["trend"]), (7, "up"))         # 24 h sitten 88 cm
        self.assertEqual(v["water_temp"], 0.4)
        self.assertEqual(v["time"], "2026-12-15 10:00")                # UTC -> Riika
        s = r["gauja_sigulda"]
        self.assertEqual((s["change"], s["trend"]), (-2, "steady"))     # 23 h: alle 3 cm
        self.assertIsNone(r["salaca"]["change"])                       # ei vuorokauden takaista arvoa
        self.assertNotIn("water_temp", r["salaca"])

    def test_ei_asemia(self):
        with self.assertRaises(RuntimeError):
            ld.parse_rivers(CSV)


class RantaindeksiTest(unittest.TestCase):
    def test_ihanteellinen_kesapaiva(self):
        b = ld.beach_index({"wind": 3, "code": 0}, {"tmax": 26, "code": 0}, {"water_temp": 21, "wave_height": 0.3})
        self.assertEqual((b["score"], b["mode"], b["reasons"]), (10, "summer", []))

    def test_tavallinen_latvian_kesa(self):
        b = ld.beach_index({"wind": 5}, {"tmax": 22, "code": 2}, {"water_temp": 18.5, "wave_height": 0.6})
        self.assertEqual(b["score"], 6)
        self.assertEqual(len(b["reasons"]), 2)

    def test_talvi(self):
        b = ld.beach_index({"wind": 4, "code": 3}, {"tmax": 1, "code": 3}, {"water_temp": 3.0, "wave_height": 0.4})
        self.assertEqual((b["score"], b["mode"]), (0, "winter"))
        self.assertEqual(b["reasons"], ["air_cold", "water_cold"])
        self.assertEqual(b["water_temp"], 3.0)

    def test_ukkonen_ja_puuttuvat_arvot(self):
        b = ld.beach_index({"wind": None}, {"tmax": 25, "code": 95}, None)
        self.assertEqual((b["score"], b["reasons"]), (5, ["thunder"]))



def yo_data(alku="2026-12-15T00:00", tunnit=48, pimea=lambda h: h < 7 or h >= 15, pilvet=40):
    """Open-Meteon tuntidata (UTC): oletuksena pimeää klo 15–07 UTC (talvi)."""
    t0 = datetime.fromisoformat(alku)
    times = [(t0 + timedelta(hours=i)).strftime("%Y-%m-%dT%H:%M") for i in range(tunnit)]
    return {"time": times,
            "cloud_cover": [pilvet(i) if callable(pilvet) else pilvet for i in range(tunnit)],
            "is_day": [0 if pimea((t0 + timedelta(hours=i)).hour) else 1 for i in range(tunnit)]}


def kp(*arvot, alku="2026-12-15T00:00"):
    t0 = datetime.fromisoformat(alku)
    return [{"time_tag": (t0 + timedelta(hours=3 * i)).strftime("%Y-%m-%dT%H:%M:%S"), "kp": v,
             "observed": "predicted"} for i, v in enumerate(arvot)]


class RevontuletTest(unittest.TestCase):
    NYT = datetime(2026, 12, 15, 10, 0, tzinfo=timezone.utc)     # päivä: yö alkaa 15 UTC (17 Riika)

    def test_tuleva_yo_ja_kp(self):
        # Kp: 00,03,...,21 UTC ja seuraava päivä; yön (15–07 UTC) suurin 5.33 klo 21 UTC
        rivit = kp(2, 2, 3, 3, 4, 3.67, 3, 5.33, 4, 2.67, 2, 2, 6.67)
        a = ld.aurora_watch(rivit, yo_data(), self.NYT)
        self.assertEqual((a["start"], a["end"]), ("2026-12-15 17:00", "2026-12-16 09:00"))
        self.assertEqual((a["kp"], a["level"], a["kp_time"]), (5.3, "possible", "2026-12-15 23:00"))
        self.assertEqual((a["clouds"], a["clouded"], a["bright"]), (40, False, False))
        self.assertEqual(a["kp_now"], 3.0)                            # 10 UTC osuu jaksoon 09–12 (4. rivi)

    def test_nykyhetken_kp_puuttuu(self):
        a = ld.aurora_watch(kp(5, alku="2026-12-15T12:00") + kp(5, alku="2026-12-15T15:00"), yo_data(), self.NYT)
        self.assertIsNone(a["kp_now"])                                # ei jaksoa, johon 10 UTC osuu

    def test_tasot(self):
        for arvo, taso in ((6.0, "good"), (5.0, "possible"), (4.33, "camera"), (3.67, "unlikely")):
            a = ld.aurora_watch(kp(*([arvo] * 16)), yo_data(), self.NYT)
            self.assertEqual(a["level"], taso, arvo)

    def test_yolla_alkaa_nyt_ja_pilvet(self):
        nyt = datetime(2026, 12, 15, 22, 30, tzinfo=timezone.utc)
        a = ld.aurora_watch(kp(*([3] * 16)), yo_data(pilvet=95), nyt)
        self.assertEqual(a["start"], "2026-12-16 00:00")             # 22 UTC = 00 Riika
        self.assertTrue(a["clouded"])

    def test_valoisat_yot(self):
        a = ld.aurora_watch(kp(*([7] * 16), alku="2026-06-20T00:00"),
                            yo_data("2026-06-20T00:00", pimea=lambda h: 20 <= h or h < 1),
                            datetime(2026, 6, 20, 12, tzinfo=timezone.utc))
        self.assertTrue(a["bright"])
        self.assertEqual(a["level"], "good")

    def test_ei_yota_tai_kp(self):
        with self.assertRaises(RuntimeError):
            ld.aurora_watch(kp(5), yo_data(pimea=lambda h: False), self.NYT)
        with self.assertRaises(RuntimeError):
            ld.aurora_watch([{"time_tag": "rikki"}], yo_data(), self.NYT)


if __name__ == "__main__":
    unittest.main()


class TuntisarjaTest(unittest.TestCase):
    def test_muunnos_ja_puuttuvat_arvot(self):
        data = {"hourly": {"time": ["2026-12-15T09:00", "2026-12-15T10:00", "2026-12-15T11:00"],
                           "temperature_2m": [-1.04, None, 0.56], "wind_speed_10m": [3.0, 4.26],
                           "wind_direction_10m": [200.4, 210, 220], "weather_code": [3, 71, 0]}}
        h = ld.parse_hourly(data, ld.WEATHER_FIELDS)
        self.assertEqual(h["time"], ["2026-12-15 09:00", "2026-12-15 10:00", "2026-12-15 11:00"])
        self.assertEqual(h["temp"], [-1.0, None, 0.6])
        self.assertEqual(h["wind"], [3.0, 4.3, None])                  # lyhyt sarja täytetään
        self.assertEqual(h["dir"], [200, 210, 220])
        self.assertEqual(h["code"], [3, 71, 0])                       # säätyyppi karttasivun aikaliukuriin

    def test_merenpinta_senttimetreina(self):
        h = ld.parse_hourly({"hourly": {"time": ["a", "b"], "sea_level_height_msl": [0.123, -0.05],
                                        "wave_height": [0.42, None]}}, ld.SEA_FIELDS)
        self.assertEqual((h["level"], h["waves"]), ([12, -5], [0.4, None]))

    def test_tyhja_tai_pelkat_puuttuvat(self):
        self.assertIsNone(ld.parse_hourly({}, ld.WEATHER_FIELDS))
        self.assertIsNone(ld.parse_hourly({"hourly": {"time": ["a"], "sea_level_height_msl": [None]}}, ld.SEA_FIELDS))

    def test_parametrit_vain_tuntidatalle(self):
        for url in (ld.HOURLY_URL, ld.TOWNS_HOURLY_URL, ld.MARINE_HOURLY_URL):
            self.assertIn("past_hours=24", url)
            self.assertIn("forecast_hours=25", url)
        self.assertIn("weather_code", urllib.parse.unquote(ld.TOWNS_HOURLY_URL))
        self.assertNotIn("past", ld.FORECAST_URL)                      # päiväennuste ei muutu

    def test_kaupunkien_sarjat_yhdella_pyynnolla(self):
        def piste(t):
            return {"hourly": {"time": ["2026-12-15T10:00"], "temperature_2m": [t],
                               "wind_speed_10m": [2.0], "wind_direction_10m": [90]}}
        with mock.patch.object(ld, "fetch_json", lambda url: [piste(t) for t in (1.0, 2.0, 3.0, 4.0)]):
            h = ld.get_towns_hourly()
        self.assertEqual(list(h), ["salacgriva", "limbazi", "cesis", "valmiera"])
        self.assertEqual(h["cesis"]["temp"], [3.0])

    def test_jokien_sarja_tasatunneittain(self):
        r = {x["id"]: x for x in ld.parse_rivers(HYDRO)}
        self.assertEqual(r["gauja_valmiera"]["series"],
                         [["2026-12-14 10:00", 88.0], ["2026-12-14 22:00", 90.0], ["2026-12-15 10:00", 95.0]])
