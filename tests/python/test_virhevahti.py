"""Yksikkötestit: scripts/virhevahti.py (PHP-virhelokien vahti). Ei verkkoa eikä oikeaa sähköpostia.

Aja:  python3 -m unittest discover -s tests/python -v
"""
import importlib.util
import json
import os
import tempfile
import unittest
from datetime import datetime, timedelta, timezone
from pathlib import Path
from unittest import mock

spec = importlib.util.spec_from_file_location("virhevahti", Path(__file__).resolve().parents[2] / "scripts" / "virhevahti.py")
vv = importlib.util.module_from_spec(spec)
spec.loader.exec_module(vv)

LOKI = """[16-Dec-2026 14:03:11 Europe/Riga] PHP Warning:  Undefined variable $x in /home3/manalasd/public_html/index.php on line 12
[16-Dec-2026 14:05:40 Europe/Riga] PHP Warning:  Undefined variable $x in /home3/manalasd/public_html/index.php on line 12
[16-Dec-2026 14:06:02 Europe/Riga] PHP Fatal error:  Uncaught Error: Call to undefined function foo() in /home3/manalasd/public_html/blogi.php:88
Stack trace:
#0 {main}
  thrown in /home3/manalasd/public_html/blogi.php on line 88
[16-Dec-2026 14:07:00 Europe/Riga] PHP Deprecated:  strlen(): Passing null to parameter #1 ($string) of type string is deprecated in /home3/manalasd/public_html/cv.php on line 5
jotain muuta, ei PHP-riviä
"""


class Jasennys(unittest.TestCase):
    def test_ryhmittely_ja_tasot(self):
        e = vv.parse(LOKI)
        self.assertEqual(len(e), 3)
        varoitus = next(x for x in e.values() if x["level"] == "Warning")
        self.assertEqual((varoitus["count"], varoitus["line"], varoitus["last"]), (2, "12", "16-Dec-2026 14:05:40 Europe/Riga"))
        fatal = next(x for x in e.values() if x["level"] == "Fatal error")
        self.assertEqual((fatal["file"], fatal["line"]), ("/home3/manalasd/public_html/blogi.php", "88"))
        self.assertTrue(fatal["msg"].startswith("Uncaught Error: Call to undefined function foo()"))

    def test_sivuston_oma_kirjaus(self):
        loki = ("[05-Nov-2026 16:26:40 Europe/Riga] passkey manage: SQLSTATE[42S02]: Base table or view not found: "
                "1146 Table 'x.admin_passkeys' doesn't exist\n"
                "[05-Nov-2026 16:30:11 Europe/Riga] passkey manage: SQLSTATE[42S02]: Base table or view not found: "
                "1146 Table 'x.admin_passkeys' doesn't exist\n"
                "#0 /home3/x/passkey/manage.php(17): PDO->query()\n")
        e = list(vv.parse(loki).values())
        self.assertEqual(len(e), 1)
        self.assertEqual((e[0]["level"], e[0]["count"], e[0]["file"]), ("Sovellusvirhe", 2, None))
        _, teksti = vv.format_report(vv.to_report(vv.parse(loki), {}, datetime.now(timezone.utc)), "x")
        self.assertIn("• Sovellusvirhe ×2\n  passkey manage: SQLSTATE", teksti)

    def test_sama_virhe_eri_arvoilla_yksi_allekirjoitus(self):
        a = vv.signature("Warning", "Undefined array key 'abc' (id 15)", "/x.php", "3")
        b = vv.signature("Warning", "Undefined array key 'xyz' (id 99)", "/x.php", "3")
        self.assertEqual(a, b)
        self.assertNotEqual(a, vv.signature("Warning", "Undefined array key 'abc'", "/x.php", "4"))

    def test_raportti_vakavimmat_ensin_ja_toisto_vuorokauden_paasta(self):
        nyt = datetime(2026, 12, 16, 15, tzinfo=timezone.utc)
        e = vv.parse(LOKI)
        varoitus = next(s for s, x in e.items() if x["level"] == "Warning")
        items = vv.to_report(e, {varoitus: (nyt - timedelta(hours=2)).isoformat()}, nyt)
        self.assertEqual([i["level"] for i in items], ["Fatal error", "Deprecated"])   # varoitus ilmoitettu juuri
        items = vv.to_report(e, {varoitus: (nyt - timedelta(hours=25)).isoformat()}, nyt)
        self.assertEqual(len(items), 3)
        aihe, teksti = vv.format_report(items, "manalasdungeon.lv")
        self.assertIn("3 uutta, joista 1 vakavaa", aihe)
        self.assertIn("blogi.php:88", teksti)
        self.assertNotIn("/home3/", teksti)                                            # polku lyhennetty


class Ajo(unittest.TestCase):
    def setUp(self):
        self.k = tempfile.TemporaryDirectory()
        self.juuri = Path(self.k.name)
        self.loki = self.juuri / "public_html" / "error_log"
        self.loki.parent.mkdir(parents=True)
        self.p = [mock.patch.object(vv, "STATE", str(self.juuri / "scripts" / ".tila.json")),
                  mock.patch.object(vv, "RCPT_FILE", str(self.juuri / "scripts" / "osoite")),
                  mock.patch.object(vv, "PATTERNS", [str(self.juuri / "public_html" / "**" / "error_log")])]
        for p in self.p:
            p.start()

    def tearDown(self):
        for p in self.p:
            p.stop()
        self.k.cleanup()

    def aja(self):
        lahetetty = []
        with mock.patch.object(vv, "send", lambda aihe, teksti, rcpt: lahetetty.append((aihe, rcpt))):
            self.assertEqual(vv.main([]), 0)
        return lahetetty

    def test_vain_uudet_rivit_ja_ei_vanhaa_historiaa(self):
        self.loki.write_text(LOKI)
        self.assertEqual(self.aja(), [])                         # ensimmäinen ajo: vanha historia ohitetaan
        with open(self.loki, "a") as f:
            f.write("[16-Dec-2026 15:00:00 UTC] PHP Parse error:  syntax error, unexpected '}' in "
                    "/home3/manalasd/public_html/uusi.php on line 7\n")
        l = self.aja()
        self.assertEqual(len(l), 1)
        self.assertIn("1 uutta, joista 1 vakavaa", l[0][0])
        self.assertIsNone(l[0][1])                               # ei osoitetiedostoa -> tulostus cronille
        self.assertEqual(self.aja(), [])                         # ei uusia rivejä
        tila = json.loads(Path(vv.STATE).read_text())
        self.assertEqual(oct(os.stat(vv.STATE).st_mode & 0o777), "0o600")
        self.assertEqual(len(tila["alerted"]), 1)

    def test_kierratetty_loki_luetaan_alusta(self):
        self.loki.write_text("x\n" * 50)
        self.aja()
        self.loki.write_text("[16-Dec-2026 15:00:00 UTC] PHP Warning:  a in /x/public_html/a.php on line 1\n")
        self.assertEqual(len(self.aja()), 1)

    def test_osoite_tiedostosta_ja_tarkistus(self):
        Path(vv.RCPT_FILE).parent.mkdir(parents=True, exist_ok=True)
        Path(vv.RCPT_FILE).write_text("omistaja@example.com\n")
        self.assertEqual(vv.read_rcpt(), "omistaja@example.com")
        Path(vv.RCPT_FILE).write_text("ei osoite")
        self.assertIsNone(vv.read_rcpt())
        self.loki.write_text("")
        with mock.patch("builtins.print") as p:
            self.assertEqual(vv.main(["--tarkista"]), 0)
        self.assertIn("Lokeja löytyi 1", p.call_args_list[0][0][0])

    def test_lahetysvirhe_ei_tallenna_tilaa(self):
        self.loki.write_text("")
        self.aja()
        with open(self.loki, "a") as f:
            f.write("[16-Dec-2026 15:00:00 UTC] PHP Warning:  b in /x/public_html/b.php on line 2\n")
        def kaatuu(*a):
            raise OSError("sendmail puuttuu")
        with mock.patch.object(vv, "send", kaatuu), mock.patch("builtins.print"):
            self.assertEqual(vv.main([]), 1)
        self.assertEqual(len(self.aja()), 1)                     # yritetään uudelleen seuraavalla ajolla


if __name__ == "__main__":
    unittest.main()
