"""Yksikkötestit: scripts/laatu.py ja scripts/ci_testimaarat.py. Ei verkkoa.

Aja:  python3 -m unittest discover -s tests/python -v
"""
import importlib.util
import json
import os
import tempfile
import unittest
from datetime import date, datetime, timedelta, timezone
from pathlib import Path
from unittest import mock

JUURI = Path(__file__).resolve().parents[2] / "scripts"


def lataa(nimi):
    spec = importlib.util.spec_from_file_location(nimi, JUURI / f"{nimi}.py")
    m = importlib.util.module_from_spec(spec)
    spec.loader.exec_module(m)
    return m


la = lataa("laatu")
ci = lataa("ci_testimaarat")
TANAAN = date(2026, 12, 16)


class CiTestimaarat(unittest.TestCase):
    def test_selain(self):
        self.assertEqual(ci.selain("...\n  ✓ jotain\n\n177/177 läpi · 135 s\n"), (177, 177))
        self.assertEqual(ci.selain("175/177 läpi · 140 s  (2 epäonnistui)"), (175, 177))
        self.assertIsNone(ci.selain("kaatui ennen loppua"))

    def test_phpunit_junit(self):
        xml = ('<?xml version="1.0"?><testsuites><testsuite name="x" tests="105" assertions="300" '
               'errors="1" failures="2" skipped="0"></testsuite></testsuites>')
        self.assertEqual(ci.phpunit(xml), (102, 105))
        self.assertIsNone(ci.phpunit("ei xml:ää"))

    def test_python_ja_galleria(self):
        self.assertEqual(ci.python("....\nRan 46 tests in 1.0s\n\nOK\n"), (46, 46))
        self.assertEqual(ci.python("Ran 46 tests in 1.0s\n\nFAILED (failures=1, errors=2)\n"), (43, 46))
        self.assertEqual(ci.galleria("  ✓ a\n\n22 läpi\n"), (22, 22))
        self.assertEqual(ci.galleria("21 läpi, 1 epäonnistui\n"), (21, 22))

    def test_merkinta(self):
        rivi = ci.notice({"phpunit": (105, 105), "python": None, "galleria": (22, 22)})
        self.assertEqual(rivi, "::notice title=testimaarat::phpunit=105/105 galleria=22/22")
        self.assertIsNone(ci.notice({"selain": None}))

    def test_paaohjelma_ei_kaada(self):
        with tempfile.NamedTemporaryFile("w", suffix=".txt", delete=False, encoding="utf-8") as f:
            f.write("177/177 läpi · 1 s\n")
        try:
            with mock.patch("builtins.print") as p:
                self.assertEqual(ci.main(["--selain", f.name, "--phpunit", "/ei/ole"]), 0)
            p.assert_called_once_with("::notice title=testimaarat::selain=177/177")
        finally:
            os.unlink(f.name)


class Valvontahistoria(unittest.TestCase):
    def ajo(self, aika, tulos):
        return {"created_at": aika, "conclusion": tulos}

    def test_yhdistaa_paivittain_riian_ajassa(self):
        ajot = [self.ajo("2026-12-15T22:30:00Z", "success"),   # 16.12. Riiassa
                self.ajo("2026-12-15T21:00:00Z", "failure"),   # 15.12. klo 23 Riiassa
                self.ajo("2026-12-16T05:00:00Z", "success"),
                self.ajo("2026-12-16T06:00:00Z", "cancelled")]
        d = la.merge_runs({"2026-11-01": [5, 0]}, ajot, TANAAN)
        self.assertEqual(d, {"2026-12-15": [0, 1], "2026-12-16": [2, 0]})   # yli 30 pv vanha karsittu

    def test_yhteenveto(self):
        u = la.uptime_summary({"2026-12-15": [3, 1], "2026-12-16": [4, 0], "2026-12-14": [1, 3]}, TANAAN)
        self.assertEqual(len(u["strip"]), 30)
        self.assertEqual([s["state"] for s in u["strip"][-3:]], ["fail", "warn", "ok"])
        self.assertEqual(u["strip"][0]["state"], "none")
        self.assertEqual((u["checks"], u["passed"], u["pct"]), (12, 8, 66.67))


class UptimeRobot(unittest.TestCase):
    def test_paivavalit(self):
        r = la.day_ranges(TANAAN)
        self.assertEqual(len(r), 30)
        self.assertEqual(r[-1][0], "2026-12-16")
        alku = datetime.fromtimestamp(r[0][1], tz=la.TZ)
        self.assertEqual((alku.date(), alku.hour), (date(2026, 11, 17), 0))      # keskiyö Riiassa
        self.assertEqual(r[1][1] - r[0][1], 86400)

    def test_yhteenveto(self):
        r = la.day_ranges(TANAAN)
        luotu = r[27][1] + 3600                                                 # 3 viimeistä päivää valvottu
        mon = {"create_datetime": luotu, "interval": 300, "status": 2, "custom_uptime_ratio": "99.861",
               "custom_uptime_ranges": "-".join(["0.000"] * 27 + ["100.000", "99.583", "90.000"])}
        u = la.uptimerobot_summary(mon, r)
        self.assertEqual(u["source"], "uptimerobot")
        self.assertEqual([s["state"] for s in u["strip"][-4:]], ["none", "ok", "warn", "fail"])
        self.assertEqual((u["pct"], u["status"], u["interval"]), (99.861, "up", 300))

    def test_osoitteen_muodot(self):
        for u in ("https://manalasdungeon.lv", "http://www.manalasdungeon.lv/", "manalasdungeon.lv",
                  "HTTPS://ManalasDungeon.lv:443/portfolio"):
            self.assertEqual(la._host(u), "manalasdungeon.lv", u)
        self.assertNotEqual(la._host("https://digiopastus.heinola.fi"), "manalasdungeon.lv")

    def test_haku_valitsee_sivuston_valvonnan(self):
        vastaus = {"stat": "ok", "monitors": [
            {"url": "https://digiopastus.heinola.fi", "custom_uptime_ranges": "", "status": 2},
            {"url": "https://manalasdungeon.lv/", "custom_uptime_ratio": "100.000", "status": 2,
             "create_datetime": 0, "custom_uptime_ranges": "-".join(["100.000"] * 30)}]}
        nahty = {}
        def http(url, method="GET", headers=None, timeout=30, form=None):
            nahty.update(form or {})
            return 200, vastaus
        with mock.patch.object(la, "http_json", http):
            u = la.fetch_uptimerobot("avain", TANAAN)
        self.assertEqual(u["pct"], 100.0)
        self.assertEqual(nahty["custom_uptime_ratios"], "30")
        self.assertEqual(nahty["custom_uptime_ranges"].count("-"), 29)


class Testiajo(unittest.TestCase):
    AJO = {"workflow_runs": [{"id": 77, "conclusion": "success", "updated_at": "2026-12-16T08:00:00Z",
                              "head_sha": "abcdef123", "html_url": "https://github.com/x/actions/runs/77"}]}

    def gh(self, merkinnat):
        def f(path):
            if "/workflows/testit.yml/runs" in path:
                return 200, self.AJO
            if path.endswith("/jobs"):
                return 200, {"jobs": [{"name": "testit", "conclusion": "success", "check_run_url": "https://api.github.com/repos/x/check-runs/11"},
                                      {"name": "php", "conclusion": "success", "check_run_url": "https://api.github.com/repos/x/check-runs/12"},
                                      {"name": "zap", "conclusion": "success", "check_run_url": ""}]}
            if "/commits/abcdef123/check-runs" in path:
                return 200, {"check_runs": [{"name": "Analyze (python)", "conclusion": "success"},
                                            {"name": "Analyze (actions)", "conclusion": "success"}, {"name": "zap", "conclusion": "success"}]}
            return 200, merkinnat.get(path.rsplit("/", 2)[-2], [])
        return f

    def test_maarat_merkinnoista(self):
        merk = {"11": [{"title": "testimaarat", "message": "selain=177/177"}],
                "12": [{"title": "testimaarat", "message": "phpunit=105/105 python=46/46 galleria=22/22"},
                       {"title": "muu", "message": "selain=1/1"}]}
        with mock.patch.object(la, "gh", self.gh(merk)):
            t = la.fetch_latest_tests(None)
        self.assertEqual(t["counts"], {"selain": [177, 177], "phpunit": [105, 105], "python": [46, 46],
                                       "galleria": [22, 22]})
        self.assertEqual((t["conclusion"], t["sha"]), ("success", "abcdef1"))
        self.assertEqual(t["security"], {"zap": "success", "codeql": "success", "codeql_langs": 2})

    def test_tietoturvaskannaukset(self):
        self.assertEqual(la.security_scans([{"name": "zap", "conclusion": "failure"}], []),
                         {"zap": "failure", "codeql": None, "codeql_langs": 0})
        kesken = [{"name": "Analyze (python)", "conclusion": None}, {"name": "Analyze (js)", "conclusion": "success"}]
        self.assertIsNone(la.security_scans([], kesken)["codeql"])                 # kesken: haetaan myöhemmin
        self.assertEqual(la.security_scans([], [{"name": "Analyze (python)", "conclusion": "failure"}])["codeql"], "failure")

    def test_sama_ajo_ei_hae_uudelleen(self):
        edellinen = {"id": 77, "counts": {"selain": [1, 1]}, "security": {"zap": "success", "codeql": "success"}}
        kutsut = []
        def f(path):
            kutsut.append(path)
            return 200, self.AJO
        with mock.patch.object(la, "gh", f):
            self.assertIs(la.fetch_latest_tests(edellinen), edellinen)
        self.assertEqual(len(kutsut), 1)


class PageSpeedJaObservatory(unittest.TestCase):
    def test_pagespeed(self):
        d = {"lighthouseResult": {"categories": {"performance": {"score": 0.97}, "accessibility": {"score": 1},
                                                  "best-practices": {"score": 0.96}, "seo": {"score": 1.0}}}}
        self.assertEqual(la.parse_pagespeed(d), {"performance": 97, "accessibility": 100,
                                                 "best-practices": 96, "seo": 100})
        with self.assertRaises(RuntimeError):
            la.parse_pagespeed({"lighthouseResult": {"categories": {"seo": {"score": None}}}})

    def test_observatory(self):
        d = {"grade": "A+", "score": 115, "tests_passed": 10, "tests_quantity": 10, "error": None,
             "details_url": "https://developer.mozilla.org/en-US/observatory/analyze?host=manalasdungeon.lv",
             "scanned_at": "2026-12-16T08:00:00Z"}
        o = la.parse_observatory(d)
        self.assertEqual((o["grade"], o["score"], o["passed"], o["total"]), ("A+", 115, 10, 10))
        with self.assertRaises(RuntimeError):
            la.parse_observatory({"error": "invalid-hostname"})

    def test_kerran_vuorokaudessa(self):
        nyt = datetime(2026, 12, 16, 8, tzinfo=timezone.utc)
        self.assertTrue(la.due(None, nyt))
        self.assertFalse(la.due({"time": "2026-12-16T01:00:00+00:00"}, nyt))
        self.assertTrue(la.due({"time": "2026-12-15T11:00:00+00:00"}, nyt))


class Paaohjelma(unittest.TestCase):
    def test_uptimerobot_avaimella_ja_virheet_eivat_kaada(self):
        with tempfile.TemporaryDirectory() as k:
            out = os.path.join(k, "data", "laatu.json")
            avain = os.path.join(k, "ur")
            Path(avain).write_text("ur-avain")
            def http(url, method="GET", headers=None, timeout=30, form=None):
                if "uptimerobot" in url:
                    return 200, {"stat": "ok", "monitors": [{"url": "https://manalasdungeon.lv", "status": 2,
                                 "custom_uptime_ratio": "100.000", "create_datetime": 0,
                                 "custom_uptime_ranges": "-".join(["100.000"] * 30)}]}
                return 503, None                                      # PageSpeed ja Observatory alhaalla
            with mock.patch.object(la, "OUT", out), mock.patch.object(la, "UR_KEY_FILE", avain), \
                 mock.patch.object(la, "GH_TOKEN_FILE", os.path.join(k, "ei")), \
                 mock.patch.dict(os.environ, {"GITHUB_TOKEN": "", "UPTIMEROBOT_KEY": "", "PAGESPEED_KEY": ""}), \
                 mock.patch.object(la, "http_json", http), \
                 mock.patch.object(la, "gh", lambda p: (500, None)), mock.patch("builtins.print"):
                self.assertEqual(la.main(), 0)
            d = json.loads(Path(out).read_text(encoding="utf-8"))
            self.assertEqual(d["uptime"]["source"], "uptimerobot")
            self.assertNotIn("pagespeed", d)
            self.assertNotIn("ur-avain", Path(out).read_text(encoding="utf-8"))


if __name__ == "__main__":
    unittest.main()
