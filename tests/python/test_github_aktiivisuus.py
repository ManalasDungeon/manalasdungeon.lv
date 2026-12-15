"""Yksikkötestit: scripts/github_aktiivisuus.py. Ei verkkoa: GitHubin vastaukset ovat testidataa.

Aja:  python3 -m unittest discover -s tests/python -v
"""
import importlib.util
import json
import os
import tempfile
import unittest
from datetime import date, datetime, timezone
from pathlib import Path
from unittest import mock

SKRIPTI = Path(__file__).resolve().parents[2] / "scripts" / "github_aktiivisuus.py"
spec = importlib.util.spec_from_file_location("github_aktiivisuus", SKRIPTI)
gh = importlib.util.module_from_spec(spec)
spec.loader.exec_module(gh)

TANAAN = date(2026, 12, 15)          # tiistai


def graphql_vastaus():
    paivat = [{"date": "2026-12-13", "contributionCount": 3}, {"date": "2026-12-14", "contributionCount": 5},
              {"date": "2026-12-15", "contributionCount": 2}, {"date": "2026-11-01", "contributionCount": 1}]
    kieli = lambda n, c, s: {"size": s, "node": {"name": n, "color": c}}
    return {"data": {"user": {
        "contributionsCollection": {"restrictedContributionsCount": 40,
                                    "contributionCalendar": {"weeks": [{"contributionDays": paivat}]}},
        "repositories": {"totalCount": 4, "nodes": [
            {"name": "manalasdungeon.lv", "description": "Trilingual site", "url": "https://github.com/x/m",
             "pushedAt": "2026-12-15T09:24:40Z", "primaryLanguage": {"name": "PHP", "color": "#4F5D95"},
             "languages": {"edges": [kieli("PHP", "#4F5D95", 600), kieli("CSS", "#663399", 300)]}},
            {"name": "ManalasDungeon", "description": None, "url": "https://github.com/x/p",
             "pushedAt": "2026-11-21T08:02:38Z", "primaryLanguage": None, "languages": {"edges": []}},
            {"name": "WiFi_AnaLyz", "description": None, "url": "https://github.com/x/w",
             "pushedAt": "2026-06-03T04:16:43Z", "primaryLanguage": {"name": "C#", "color": "#178600"},
             "languages": {"edges": [kieli("C#", "#178600", 100)]}},
        ]}}}}


class Kalenteri(unittest.TestCase):
    def test_53_viikkoa_sunnuntaista(self):
        cal = gh.last_53_weeks({"2026-12-15": 2}, TANAAN)
        self.assertEqual(cal[0]["date"], "2025-12-14")                  # sunnuntai 52 viikkoa sitten
        self.assertEqual(datetime.fromisoformat(cal[0]["date"]).weekday(), 6)
        self.assertEqual(cal[-1], {"date": "2026-12-15", "count": 2})
        self.assertEqual(len(cal), 52 * 7 + 3)

    def test_tilastot(self):
        cal = gh.last_53_weeks({"2026-12-13": 1, "2026-12-14": 4, "2026-12-15": 2, "2026-12-01": 3}, TANAAN)
        self.assertEqual(gh.calendar_stats(cal, TANAAN), {"total": 10, "active_days": 4, "streak": 3})

    def test_kielet_ja_muut(self):
        osuudet = gh.language_shares({f"L{i}": 10 for i in range(8)} | {"PHP": 20}, {"PHP": "#4F5D95"})
        self.assertEqual(osuudet[0], {"name": "PHP", "pct": 20.0, "color": "#4F5D95"})
        self.assertEqual(len(osuudet), 7)                               # 6 + muut
        self.assertEqual(osuudet[-1]["name"], "Other")
        self.assertAlmostEqual(sum(o["pct"] for o in osuudet), 100, delta=0.2)
        self.assertEqual(gh.language_shares({}, {}), [])


class GraphQL(unittest.TestCase):
    def test_muunnos(self):
        d = gh.from_graphql(graphql_vastaus(), TANAAN)
        self.assertEqual(d["source"], "graphql")
        self.assertEqual((d["total"], d["active_days"], d["streak"], d["private"]), (11, 4, 3, 40))
        self.assertEqual([r["name"] for r in d["repos"]], ["manalasdungeon.lv", "WiFi_AnaLyz"])  # profiilirepo pois
        self.assertEqual(d["repo_count"], 2)
        self.assertEqual(d["repos"][0]["pushed"], "2026-12-15")
        self.assertEqual([l["name"] for l in d["languages"]], ["PHP", "CSS", "C#"])

    def test_virhe(self):
        with mock.patch.object(gh, "request", lambda *a, **k: (401, None)):
            with self.assertRaises(RuntimeError):
                gh.fetch_graphql("x", TANAAN)


class Rest(unittest.TestCase):
    REPOT = [
        {"name": "manalasdungeon.lv", "fork": False, "private": False, "description": "Site",
         "html_url": "https://github.com/x/m", "language": "PHP", "pushed_at": "2026-12-15T09:24:40Z"},
        {"name": "ManalasDungeon", "fork": False, "private": False, "pushed_at": "2026-11-21T08:00:00Z"},
        {"name": "jokufork", "fork": True, "private": False, "pushed_at": "2026-12-01T00:00:00Z"},
    ]

    def test_muunnos_viikkodatasta(self):
        viikko = int(datetime(2026, 12, 13, tzinfo=timezone.utc).timestamp())   # sunnuntai
        d = gh.from_rest(self.REPOT, {"manalasdungeon.lv": {"PHP": 3, "CSS": 1}},
                         {"manalasdungeon.lv": [{"week": viikko, "total": 7, "days": [3, 4, 0, 0, 0, 0, 0]}]}, TANAAN)
        self.assertEqual(d["source"], "rest")
        self.assertEqual((d["total"], d["streak"]), (7, 2))
        self.assertEqual([r["name"] for r in d["repos"]], ["manalasdungeon.lv"])
        self.assertEqual(d["languages"][0], {"name": "PHP", "pct": 75.0, "color": "#4F5D95"})
        self.assertIsNone(d["private"])

    def test_tilasto_kesken_ei_kalenteria(self):
        d = gh.from_rest(self.REPOT, {}, {"manalasdungeon.lv": None}, TANAAN)
        self.assertNotIn("calendar", d)

    def test_haku_odottaa_202(self):
        vastaukset = {"/users/ManalasDungeon/repos?type=owner&sort=pushed&per_page=100": [(200, self.REPOT)],
                      "/repos/ManalasDungeon/manalasdungeon.lv/languages": [(200, {"PHP": 10})],
                      "/repos/ManalasDungeon/manalasdungeon.lv/stats/commit_activity": [(202, None), (200, [])]}
        def req(path, token=None, body=None):
            return vastaukset[path].pop(0)
        nukuttu = []
        with mock.patch.object(gh, "request", req):
            d = gh.fetch_rest(TANAAN, sleep=nukuttu.append)
        self.assertEqual(nukuttu, [5])
        self.assertEqual(d["languages"][0]["name"], "PHP")


class Paaohjelma(unittest.TestCase):
    def setUp(self):
        self.kansio = tempfile.TemporaryDirectory()
        self.out = os.path.join(self.kansio.name, "data", "github.json")
        self.p = [mock.patch.object(gh, "OUT", self.out),
                  mock.patch.object(gh, "TOKEN_FILE", os.path.join(self.kansio.name, "ei_ole")),
                  mock.patch.dict(os.environ, {"GITHUB_TOKEN": ""})]
        for p in self.p:
            p.start()

    def tearDown(self):
        for p in self.p:
            p.stop()
        self.kansio.cleanup()

    def test_avain_tiedostosta_ja_graphql(self):
        Path(gh.TOKEN_FILE).write_text("salainen\n")
        nahty = {}
        def req(path, token=None, body=None):
            nahty["token"] = token
            return 200, graphql_vastaus()
        with mock.patch.object(gh, "request", req), mock.patch("builtins.print"):
            self.assertEqual(gh.main(), 0)
        self.assertEqual(nahty["token"], "salainen")
        teksti = Path(self.out).read_text(encoding="utf-8")
        self.assertNotIn("salainen", teksti)                      # avain ei koskaan tiedostoon
        self.assertEqual(json.loads(teksti)["source"], "graphql")

    def test_vanhentunut_avain_varalla_rest(self):
        Path(gh.TOKEN_FILE).write_text("vanha")
        def req(path, token=None, body=None):
            if path == "/graphql":
                return 401, None
            if path.startswith("/users/"):
                return 200, [{"name": "manalasdungeon.lv", "fork": False, "pushed_at": "2026-12-15T00:00:00Z",
                              "html_url": "https://github.com/x/m", "language": "PHP"}]
            return (200, {"PHP": 5}) if path.endswith("/languages") else (200, [])
        with mock.patch.object(gh, "request", req), mock.patch("builtins.print"):
            self.assertEqual(gh.main(), 0)
        self.assertEqual(json.loads(Path(self.out).read_text())["source"], "rest")

    def test_virhe_ei_kirjoita(self):
        with mock.patch.object(gh, "request", lambda *a, **k: (500, None)), mock.patch("builtins.print"):
            self.assertEqual(gh.main(), 1)
        self.assertFalse(os.path.exists(self.out))


if __name__ == "__main__":
    unittest.main()
