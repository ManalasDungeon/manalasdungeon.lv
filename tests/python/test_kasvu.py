"""Yksikkötestit: scripts/kasvu.py (arkkitehtuurisivun kasvukaavio git-historiasta). Ei verkkoa.

Aja:  python3 -m unittest discover -s tests/python -v
"""
import importlib.util
import json
import os
import subprocess
import tempfile
import unittest
from datetime import date
from pathlib import Path

SKRIPTI = Path(__file__).resolve().parents[2] / "scripts" / "kasvu.py"
spec = importlib.util.spec_from_file_location("kasvu", SKRIPTI)
kv = importlib.util.module_from_spec(spec)
spec.loader.exec_module(kv)

LOKI = """C 2026-12-03 Etusivu: jotain
5\t1\tindex.php
2\t0\ttests/run.js

C 2026-12-01 PHPUnit-yksikkötestit (PHPUnit) ja staattinen analyysi
10\t0\ttests/php/FooTest.php
-\t-\tkuva.webp
C 2026-11-30 manalasdungeon.lv: sivuston lähdekoodi ja automaattiset testit
100\t0\tindex.php
40\t0\tmanala.css
93\t0\tfonts/licenses/Lora-LICENSE
12\t0\tscripts/laika_dati.py
7\t0\t.htaccess
30\t0\ttests/fixtures/overlay/vitrupe/data/laiks.json
"""


class Luokittelu(unittest.TestCase):
    def test_kategoriat(self):
        self.assertEqual(kv.category("index.php"), "PHP")
        self.assertEqual(kv.category("vitrupe/css/index.css"), "CSS")
        self.assertEqual(kv.category("scripts/kasvu.py"), "Python")
        self.assertEqual(kv.category("tests/python/test_kasvu.py"), "tests")
        self.assertEqual(kv.category(".github/workflows/testit.yml"), "tests")
        self.assertEqual(kv.category(".htaccess"), "other")
        for ohita in ("fonts/licenses/Lora-LICENSE", "fonts/x.woff2", "kuvat/a.webp", "pdf/cv.pdf",
                      "tests/fixtures/overlay/data/github.json", "tests/php/composer.lock"):
            self.assertIsNone(kv.category(ohita), ohita)


class Rakenne(unittest.TestCase):
    def test_paivasarja_kumulatiivinen_ja_aukot_taytetty(self):
        d = kv.build(*kv.parse_log(LOKI), date(2026, 12, 4))
        self.assertEqual([x["date"] for x in d["days"]][:2], ["2026-11-30", "2026-12-01"])
        self.assertEqual(len(d["days"]), 5)                          # 30.11.–4.12.
        p = {x["date"]: x for x in d["days"]}
        self.assertEqual((p["2026-11-30"]["PHP"], p["2026-11-30"]["CSS"], p["2026-11-30"]["Python"],
                          p["2026-11-30"]["other"], p["2026-11-30"]["tests"]), (100, 40, 12, 7, 0))
        self.assertEqual(p["2026-12-02"]["commits"], 0)              # tyhjä päivä täytetty
        self.assertEqual((p["2026-12-04"]["PHP"], p["2026-12-04"]["tests"]), (104, 12))
        self.assertEqual((d["commits"], d["active_days"], d["code_lines"], d["test_lines"]), (3, 3, 163, 12))

    def test_virstanpylvaat(self):
        d = kv.build(*kv.parse_log(LOKI), date(2026, 12, 4))
        self.assertEqual(d["milestones"], [{"key": "start", "date": "2026-11-30"}, {"key": "phpunit", "date": "2026-12-01"}])

    def test_paivamaaravirstanpylvas_vain_jaksolla_ja_aikajarjestyksessa(self):
        loki = "C 2026-12-17 Tilapaneeli /statuss: tila\n\nC 2026-12-15 Sääapufunktioille tyypit (PHPStan taso 6)\n"
        d = kv.build(*kv.parse_log(loki), date(2026, 12, 20))
        self.assertEqual([m["key"] for m in d["milestones"]], ["phpstan6", "status", "tests500"])
        self.assertEqual([m["key"] for m in kv.build(*kv.parse_log(loki), date(2026, 12, 18))["milestones"]],
                         ["phpstan6", "status"])

    def test_kronikka_ja_viimeisimmat_shan_kanssa(self):
        loki = ("C 2026-12-19 caacfc8 Karttasivu: Vidzeme dzīvajā kartē (/karte)\n\n"
                "C 2026-12-19 2e55ebc Etusivun hiukkasmaisema Vitrupen sään mukaan\n\n"
                "C 2026-12-18 f84e5b6 Julkinen JSON-API ja dokumentaatiosivu\n\n"
                "C 2026-11-21 f2de876 manalasdungeon.lv: sivuston lähdekoodi ja automaattiset testit\n")
        d = kv.build(*kv.parse_log(loki), date(2026, 12, 20))
        self.assertEqual([(c["key"], c["sha"]) for c in d["chronicle"]],
                         [("start", "f2de876"), ("api", "f84e5b6"), ("particles", "2e55ebc"), ("map", "caacfc8"), ("tests500", "")])
        self.assertEqual(d["recent"][0], {"date": "2026-12-19", "sha": "caacfc8", "subject": "Karttasivu: Vidzeme dzīvajā kartē (/karte)"})
        self.assertEqual(len(d["recent"]), 4)
        self.assertEqual(d["milestones"][0], {"key": "start", "date": "2026-11-21"})   # virstanpylväät ennallaan (ei shaa)

    def test_tyhja_historia(self):
        with self.assertRaises(RuntimeError):
            kv.build({}, {}, [], date(2026, 12, 4))


class OikeaRepo(unittest.TestCase):
    def test_ajo_git_repossa_ei_kaada(self):
        if not kv.find_git():
            self.skipTest("git puuttuu")
        with tempfile.TemporaryDirectory() as k:
            env = {**os.environ, "GIT_AUTHOR_NAME": "T", "GIT_AUTHOR_EMAIL": "t@x", "GIT_COMMITTER_NAME": "T",
                   "GIT_COMMITTER_EMAIL": "t@x"}
            run = lambda *a: subprocess.run(["git", "-C", k, *a], check=True, capture_output=True, env=env)
            run("init", "-q")
            Path(k, "index.php").write_text("<?php\necho 1;\n")
            run("add", ".")
            run("commit", "-qm", "alku")
            out = os.path.join(k, "data", "kasvu.json")
            self.assertEqual(kv.main(["--repo", k, "--out", out]), 0)
            self.assertEqual(json.loads(Path(out).read_text())["totals"]["PHP"], 2)
            self.assertEqual(kv.main(["--repo", os.path.join(k, "ei_ole"), "--out", out + "2"]), 0)   # virhe ei kaada


if __name__ == "__main__":
    unittest.main()
