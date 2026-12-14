"""Yksikkötestit: scripts/laika_dati.py (Vitrupen säädata). Vain vakiokirjasto.

Aja:  python3 -m unittest discover -s tests/python -v
"""
import importlib.util
import json
import os
import tempfile
import unittest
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
             mock.patch.object(ld, "get_sea", meri):
            return ld.main()

    def test_kirjoittaa_jsonin(self):
        rc = self.aja(lambda: {"station": "Ainaži", "temp": 1.0},
                      lambda: ({"temp": 2.0, "code": 3}, [{"date": "2026-12-14", "code": 3}]),
                      lambda: {"water_temp": 3.5})
        self.assertEqual(rc, 0)
        data = json.loads(Path(self.out).read_text(encoding="utf-8"))
        self.assertEqual(data["current"]["temp"], 2.0)
        self.assertEqual(data["sea"]["water_temp"], 3.5)
        self.assertIn("updated", data)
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


if __name__ == "__main__":
    unittest.main()
