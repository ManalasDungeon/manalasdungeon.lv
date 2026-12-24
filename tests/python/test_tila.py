"""Yksikkötestit: scripts/tila.py (tilapaneelin keräin). Ei verkkoa eikä oikeaa palvelinta.

Aja:  python3 -m unittest discover -s tests/python -v
"""
import importlib.util
import json
import os
import sys
import tempfile
import unittest
from datetime import datetime, timedelta, timezone
from pathlib import Path
from unittest import mock

SCRIPTS = Path(__file__).resolve().parents[2] / "scripts"
sys.path.insert(0, str(SCRIPTS))
spec = importlib.util.spec_from_file_location("tila", SCRIPTS / "tila.py")
tila = importlib.util.module_from_spec(spec)
spec.loader.exec_module(tila)

NOW = datetime(2026, 12, 17, 14, 30, tzinfo=timezone.utc)
CHROME = "Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0 Safari/537.36"


def rivi(ip, aika, pyynto, status=200, tavut=1000, ua=CHROME):
    return f'{ip} - - [{aika.strftime("%d/%b/%Y:%H:%M:%S %z")}] "{pyynto} HTTP/2" {status} {tavut} "-" "{ua}"'


class Palvelin(unittest.TestCase):
    def setUp(self):
        self.dir = tempfile.mkdtemp()

    def kirjoita(self, nimi, teksti):
        Path(self.dir, nimi).write_text(teksti, encoding="ascii")

    def test_loadavg(self):
        self.kirjoita("loadavg", "0.84 0.62 0.51 3/412 12345\n")
        self.assertEqual(tila.read_loadavg(self.dir), {"load": [0.84, 0.62, 0.51], "procs": [3, 412]})

    def test_meminfo_prosentit(self):
        self.kirjoita("meminfo", "MemTotal:  8000000 kB\nMemFree: 100000 kB\nMemAvailable: 2000000 kB\n"
                                 "SwapTotal: 1000000 kB\nSwapFree: 750000 kB\n")
        m = tila.read_meminfo(self.dir)
        self.assertEqual((m["pct"], m["swap_pct"], m["avail_kb"]), (75.0, 25.0, 2000000))

    def test_meminfo_ilman_swapia_ja_puuttuva(self):
        self.kirjoita("meminfo", "MemTotal: 1000 kB\nMemFree: 500 kB\nCached: 250 kB\n")
        self.assertEqual(tila.read_meminfo(self.dir)["pct"], 25.0)
        self.assertIsNone(tila.read_meminfo(self.dir)["swap_pct"])
        self.assertIsNone(tila.read_meminfo("/ei/ole"))
        self.assertIsNone(tila.read_loadavg("/ei/ole"))

    def test_uptime(self):
        self.kirjoita("uptime", "123456.78 99999.00\n")
        self.assertEqual(tila.read_uptime(self.dir), 123456)

    def test_uapi_jasennys(self):
        data = {"result": {"status": 1, "data": [
            {"id": "disk_usage", "description": "Disk Usage", "usage": 524288000, "maximum": 2097152000, "formatter": "format_bytes"},
            {"id": "bandwidth", "description": "Bandwidth", "usage": "1048576", "maximum": None, "formatter": "format_bytes"},
            {"id": "lvecpu", "description": "CPU Usage", "usage": 3, "maximum": 100, "formatter": "percent"},
            {"id": "lvememphy", "description": "Physical Memory", "usage": "0", "maximum": "1073741824", "formatter": "format_bytes", "error": None},
            {"id": "mailing_lists", "description": "Mailing Lists", "usage": 0, "maximum": "200", "formatter": None},
            {"id": "rikki", "usage": "ei luku"},
            {"id": "ei_kayttoa", "maximum": 5},
        ]}}
        u = tila.parse_uapi(json.dumps(data))
        self.assertEqual([x["id"] for x in u], ["disk_usage", "bandwidth", "lvecpu", "lvememphy"])   # postilistat ym. pois
        self.assertIsNone(u[1]["max"])
        self.assertEqual(u[2]["max"], 100)
        self.assertEqual(tila.disk_pct(u), 25.0)
        self.assertIsNone(tila.disk_pct([]))

    def test_kansioiden_koot(self):
        os.makedirs(f"{self.dir}/galleria/kuvat")
        Path(self.dir, "galleria/kuvat/a.webp").write_bytes(b"x" * 300)
        Path(self.dir, "index.php").write_bytes(b"x" * 10)
        os.makedirs(f"{self.dir}/data")
        Path(self.dir, "data/tila.json").write_bytes(b"x" * 20)
        d = tila.dir_sizes(self.dir)
        self.assertEqual(d["total"], 330)
        self.assertEqual(d["items"][0], ["galleria/", 300])


class Tyot(unittest.TestCase):
    def test_tilat(self):
        self.assertEqual(tila.job_state(60, 30 * 60), "ok")
        self.assertEqual(tila.job_state(60, 2 * 3600 + 200), "ok")
        self.assertEqual(tila.job_state(60, 3 * 3600), "late")
        self.assertEqual(tila.job_state(None, 10 * 86400), "ok")      # julkaisussa ajettava ei myöhästy
        self.assertEqual(tila.job_state(60, None), "missing")

    def test_tiedostojen_iat(self):
        d = tempfile.mkdtemp()
        f = Path(d, "laatu.json")
        f.write_text("{}")
        t = NOW.timestamp() - 3 * 3600
        os.utime(f, (t, t))
        j = tila.jobs_status(NOW, [("tila", 5, None), ("laatu", 60, str(f)), ("puuttuu", 60, f"{d}/ei.json"),
                                   ("varmuuskopio", 10080, f"{d}/*.json")])
        self.assertEqual([x["state"] for x in j], ["ok", "late", "missing", "ok"])
        self.assertEqual(j[1]["age"], 3 * 3600)
        self.assertEqual(j[0]["age"], 0)

    def test_varmuuskopiot_uusin_ensin(self):
        d = tempfile.mkdtemp()
        for i, n in enumerate(["a.sql.gz", "b.sql.gz"]):
            p = Path(d, n)
            p.write_bytes(b"x" * (i + 1))
            os.utime(p, (1000 + i, 1000 + i))
        b = tila.backups(f"{d}/*")
        self.assertEqual([x["name"] for x in b], ["b.sql.gz", "a.sql.gz"])
        self.assertEqual(b[0]["bytes"], 2)


class Onnistuminen(unittest.TestCase):
    def test_historia_karttuu_ja_rajautuu(self):
        jobs = [{"id": "laatu", "state": "ok"}, {"id": "laika_dati", "state": "late"}, {"id": "tila", "state": "ok"},
                {"id": "kasvu", "state": "ok"}]
        h = tila.job_history(None, jobs, NOW)
        paiva = NOW.astimezone(tila.RIGA).date().isoformat()
        self.assertEqual(h, {"laatu": {paiva: [1, 1]}, "laika_dati": {paiva: [0, 1]}})   # tila ja kasvu eivät mukana
        h = tila.job_history(h, [{"id": "laatu", "state": "late"}], NOW + timedelta(minutes=5))
        self.assertEqual(h["laatu"][paiva], [1, 2])
        self.assertNotIn("laika_dati", h)                                    # työ poistui listasta → historia pois
        vanha = {"laatu": {"2026-01-01": [5, 5], "2026-11-18": [10, 10], "2026-11-17": [1, 1], "rikki": 3}}
        h = tila.job_history(vanha, [{"id": "laatu", "state": "ok"}], NOW)
        self.assertEqual(sorted(h["laatu"]), ["2026-11-18", paiva])           # 30 päivää: 18.11.–17.12.

    def test_prosentti(self):
        h = {"laatu": {"2026-12-16": [288, 288], "2026-12-17": [140, 144]}}
        self.assertEqual(tila.on_time_pct(h, "laatu"), (99.1, 2))
        self.assertEqual(tila.on_time_pct(h, "puuttuu"), (None, 0))
        self.assertEqual(tila.on_time_pct({"x": {"2026-12-17": [0, 0]}}, "x"), (None, 1))

    def test_collect_lisaa_prosentin(self):
        tyot = [{"id": "laatu", "every": 60, "last": None, "age": 10, "state": "ok"},
                {"id": "tila", "every": 5, "last": None, "age": 0, "state": "ok"}]
        with mock.patch.object(tila, "backups", return_value=[]), \
             mock.patch.object(tila, "jobs_status", side_effect=lambda *a, **k: [dict(t) for t in tyot]), \
             mock.patch.object(tila, "dir_sizes", return_value={"total": 0, "items": []}):
            kw = dict(measure_fn=lambda: None, uapi_fn=lambda: None, logs=[], lines=[], cert_fn=lambda: None,
                      php_fn=lambda: {}, sectxt_fn=lambda now=None: None)
            pub, priv = tila.collect(NOW, {}, {"job_history": {"laatu": {"2026-12-16": [3, 4]}}}, **kw)
        laatu = next(j for j in pub["jobs"] if j["id"] == "laatu")
        self.assertEqual((laatu["ok_pct"], laatu["ok_days"]), (80.0, 2))     # 3/4 eilen + 1/1 tänään
        self.assertNotIn("ok_pct", next(j for j in pub["jobs"] if j["id"] == "tila"))
        self.assertNotIn("job_history", pub)                                  # historia vain yksityiseen
        self.assertIn("job_history", priv)


class Palautustesti(unittest.TestCase):
    def test_tulos_ja_tila(self):
        d = tempfile.mkdtemp()
        f = Path(d, "palautustesti.json")
        self.assertIsNone(tila.restore_result(str(f)))
        f.write_text(json.dumps({"time": "2026-12-21T02:30:00+00:00", "ok": True, "tables": 6, "rows": 1234,
                                 "errors": [], "backup": "manalas-2026-12-21.sql.gz"}), encoding="utf-8")
        r = tila.restore_result(str(f))
        self.assertEqual(r, {"time": "2026-12-21T02:30:00+00:00", "ok": True, "tables": 6, "rows": 1234})   # ei tiedostonimiä julkiseen
        jobs = [{"id": "palautustesti", "state": "ok"}, {"id": "laatu", "state": "ok"}]
        tila.apply_restore(jobs, r, [])
        self.assertEqual(jobs[0]["state"], "ok")
        tila.apply_restore(jobs, dict(r, ok=False), ["zinas: 5 riviä odotettu, 4 palautui"])
        self.assertEqual((jobs[0]["state"], jobs[0]["virhe"]), ("late", "zinas: 5 riviä odotettu, 4 palautui"))
        self.assertEqual(jobs[1]["state"], "ok")
        aihe, teksti = tila.alert_message([jobs[0]], [])
        self.assertIn("Epäonnistui: palautustesti", aihe)
        self.assertNotIn("myöhässä", aihe)
        self.assertIn("zinas: 5 riviä odotettu", teksti)

    def test_valinnainen_tyo_vasta_ensimmaisen_ajon_jalkeen(self):
        d = tempfile.mkdtemp()
        polku = f"{d}/palautustesti.json"
        tyot = [("palautustesti", 10080, polku), ("laatu", 60, f"{d}/laatu.json")]
        ids = [j["id"] for j in tila.jobs_status(NOW, tyot)]
        self.assertEqual(ids, ["laatu"])                                      # testikantaa ei vielä luotu → ei hälytystä
        Path(polku).write_text("{}", encoding="utf-8")
        self.assertEqual([j["id"] for j in tila.jobs_status(NOW, tyot)], ["palautustesti", "laatu"])

    def test_varmuuskopiolista_vain_sql_gz(self):
        d = tempfile.mkdtemp()
        for n in ("manalas-2026-12-14.sql.gz", "manalas-2026-12-14.json", "palautustesti.json"):
            Path(d, n).write_text("x", encoding="utf-8")
        self.assertEqual([b["name"] for b in tila.backups(f"{d}/manalas-*.sql.gz")], ["manalas-2026-12-14.sql.gz"])


class Lahteet(unittest.TestCase):
    """Sisällön vanheneminen ja hälytykset (kartoituksen kohta 11 + kehityslistan kohta 4)."""

    def lahteet(self, havainto, joki, ps="2026-12-17T03:35:00+00:00"):
        d = tempfile.mkdtemp()
        Path(d, "laiks.json").write_text(json.dumps({"observation": {"time": havainto}, "current": {"time": "2026-12-17 16:15"}}))
        Path(d, "vidzeme.json").write_text(json.dumps({"rivers": [{"time": joki}, {"time": "2026-12-16 08:00"}, {}]}))
        Path(d, "laatu.json").write_text(json.dumps({"pagespeed": {"time": ps}}))
        return [("laika_dati", "havainto", f"{d}/laiks.json", ("observation", "time"), timedelta(hours=3)),
                ("laika_dati", "ennuste", f"{d}/laiks.json", ("current", "time"), timedelta(hours=3)),
                ("laika_dati", "joet", f"{d}/vidzeme.json", ("rivers", "*", "time"), timedelta(hours=6)),
                ("laatu", "pagespeed", f"{d}/laatu.json", ("pagespeed", "time"), timedelta(hours=50)),
                ("laatu", "puuttuu", f"{d}/ei.json", ("x",), timedelta(hours=1))]

    def test_ajat(self):
        # Riian aika (UTC+2 talvella): 16:00 Riika = 14:00 UTC
        self.assertEqual(tila.parse_time("2026-12-17 16:00"), datetime(2026, 12, 17, 14, 0, tzinfo=timezone.utc))
        self.assertEqual(tila.parse_time("2026-12-17T14:00:00Z"), datetime(2026, 12, 17, 14, 0, tzinfo=timezone.utc))
        self.assertEqual(tila.parse_time("2026-12-17T14:00:00"), datetime(2026, 12, 17, 14, 0, tzinfo=timezone.utc))
        self.assertIsNone(tila.parse_time("eilen"))
        self.assertIsNone(tila.parse_time(None))

    def test_lahteiden_tila(self):
        s = {x["id"]: x for x in tila.sources_status(NOW, self.lahteet("2026-12-17 16:00", "2026-12-17 15:00"))}
        self.assertEqual(s["havainto"]["state"], "ok")                  # 30 min vanha
        self.assertEqual(s["havainto"]["age"], 1800)
        self.assertEqual(s["joet"]["time"], "2026-12-17T15:00:00+02:00")  # tuorein listasta, tyhjä rivi ohitetaan
        self.assertEqual(s["pagespeed"]["state"], "ok")
        self.assertNotIn("puuttuu", s)                                    # puuttuvan tiedoston hoitaa työn oma tila
        s = {x["id"]: x for x in tila.sources_status(NOW, self.lahteet("2026-12-17 11:00", "2026-12-17 07:00", ps=None))}
        self.assertEqual((s["havainto"]["state"], s["joet"]["state"], s["pagespeed"]["state"]), ("stale", "stale", "missing"))

    def test_tyo_myohassa_kun_sisalto_vanhaa(self):
        d = tempfile.mkdtemp()
        f = Path(d, "laiks.json")
        f.write_text("{}")
        os.utime(f, (NOW.timestamp() - 600, NOW.timestamp() - 600))        # tiedosto tuore
        lahteet = [{"id": "havainto", "job": "laika_dati", "time": "2026-12-17T09:00:00+02:00", "age": 1, "state": "stale"},
                   {"id": "ennuste", "job": "laika_dati", "time": "2026-12-17T16:00:00+02:00", "age": 1, "state": "ok"}]
        j = tila.jobs_status(NOW, [("laika_dati", 60, str(f)), ("laatu", 60, str(f))], sources=lahteet)
        self.assertEqual((j[0]["state"], j[0]["stale"], j[0]["data"]), ("late", ["havainto"], "2026-12-17T09:00:00+02:00"))
        self.assertEqual(j[1]["state"], "ok")
        self.assertNotIn("stale", j[1])

    def test_halytys_kerran_vuorokaudessa_ja_korjautuminen(self):
        myoh = [{"id": "laika_dati", "state": "late", "last": "x", "stale": ["havainto"], "data": "y"},
                {"id": "tila", "state": "late"}, {"id": "laatu", "state": "ok"}]
        tila_, huonot, ok = tila.job_alerts(myoh, None, NOW)
        self.assertEqual([j["id"] for j in huonot], ["laika_dati"])        # tila ei hälytä itsestään
        self.assertEqual(ok, [])
        self.assertEqual(tila_["laika_dati"]["sent"], NOW.isoformat(timespec="seconds"))
        _, huonot, _ = tila.job_alerts(myoh, tila_, NOW + timedelta(hours=5))
        self.assertEqual(huonot, [])                                       # ei uudelleen samana päivänä
        t2, huonot, _ = tila.job_alerts(myoh, tila_, NOW + timedelta(hours=25))
        self.assertEqual([j["id"] for j in huonot], ["laika_dati"])
        self.assertEqual(t2["laika_dati"]["since"], NOW.isoformat(timespec="seconds"))   # alkuhetki säilyy
        t3, huonot, ok = tila.job_alerts([{"id": "laika_dati", "state": "ok"}], t2, NOW + timedelta(hours=26))
        self.assertEqual((t3, huonot, [j["id"] for j in ok]), ({}, [], ["laika_dati"]))
        aihe, teksti = tila.alert_message(myoh[:1], [])
        self.assertIn("Taustatyö myöhässä: laika_dati", aihe)
        self.assertIn("tiedot ovat vanhentuneet (havainto)", teksti)
        aihe, _ = tila.alert_message([], [{"id": "laika_dati"}])
        self.assertIn("taas kunnossa", aihe)

    def test_lahetys_ja_apukentat_pois(self):
        priv = {"alerts": {}, "_huonot": [{"id": "laatu", "state": "missing", "last": None}], "_korjautuneet": []}
        with mock.patch.object(tila.vv, "send") as send, mock.patch.object(tila.vv, "read_rcpt", return_value=None):
            tila.send_alerts(priv)
        self.assertEqual(send.call_count, 1)
        self.assertIn("laatu: ei ajoja", send.call_args[0][1])
        self.assertNotIn("_huonot", priv)
        with mock.patch.object(tila.vv, "send", side_effect=OSError("sendmail")):
            tila.send_alerts({"_huonot": [{"id": "x", "state": "late"}]})    # virhe ei kaada


class Tietoturva(unittest.TestCase):
    def test_otsakkeet(self):
        h = {"strict-transport-security": "max-age=31536000; includeSubDomains", "content-security-policy": "default-src 'self'",
             "x-frame-options": "SAMEORIGIN", "x-content-type-options": "nosniff", "referrer-policy": "strict-origin"}
        r = tila.check_headers(h)
        self.assertTrue(r["HSTS"] and r["CSP"] and r["nosniff"])
        self.assertFalse(r["Permissions-Policy"])                                # puuttuu
        self.assertFalse(tila.check_headers({"x-content-type-options": "sniff"})["nosniff"])
        self.assertFalse(tila.check_headers({"strict-transport-security": "foo"})["HSTS"])

    def test_varmenne(self):
        c = {"notAfter": "Mar  1 12:00:00 2027 GMT", "issuer": ((("countryName", "US"),), (("organizationName", "Let's Encrypt"),))}
        v = tila.parse_cert(c, NOW.timestamp())
        self.assertEqual((v["days"], v["issuer"]), (73, "Let's Encrypt"))
        self.assertIsNone(tila.parse_cert({}, NOW.timestamp()))

    def test_security_txt(self):
        d = tempfile.mkdtemp()
        f = Path(d, "security.txt")
        f.write_text("# kommentti\nContact: mailto:x@example.com\nExpires: 2027-11-28T00:00:00.000Z\n", encoding="utf-8")
        s = tila.security_txt(str(f), NOW)
        self.assertEqual((s["days"], s["expires"]), (345, "2027-11-28T00:00:00+00:00"))
        f.write_text("Contact: mailto:x@example.com\n", encoding="utf-8")
        self.assertIsNone(tila.security_txt(str(f), NOW))
        self.assertIsNone(tila.security_txt(f"{d}/ei.txt", NOW))

    def test_php_versiot_12_tunnin_valein(self):
        kutsut = []
        def php():
            kutsut.append(1)
            return {"8.4": "8.4.29"}
        kw = dict(measure_fn=lambda: None, uapi_fn=lambda: None, logs=[], lines=[], cert_fn=lambda: None,
                  php_fn=php, sectxt_fn=lambda now=None: None)
        with mock.patch.object(tila, "backups", return_value=[]), mock.patch.object(tila, "jobs_status", return_value=[]), \
             mock.patch.object(tila, "dir_sizes", return_value={"total": 0, "items": []}):
            _, priv = tila.collect(NOW, {}, {}, **kw)
            self.assertEqual(priv["php_latest"]["versions"], {"8.4": "8.4.29"})
            _, priv2 = tila.collect(NOW + timedelta(hours=5), {}, priv, **kw)
            self.assertEqual(len(kutsut), 1)                                     # alle 12 h -> ei uutta hakua
            _, priv2 = tila.collect(NOW + timedelta(hours=12), {}, priv, **kw)
            self.assertEqual(len(kutsut), 2)                                     # 12 h -> haetaan uudelleen
            _, priv2 = tila.collect(NOW + timedelta(hours=13), {}, priv2, **kw)
            self.assertEqual(len(kutsut), 2)                                     # tuore -> ei uutta hakua
            _, priv3 = tila.collect(NOW + timedelta(hours=25), {}, priv2, **dict(kw, php_fn=lambda: {}))
            self.assertEqual(priv3["php_latest"], priv2["php_latest"])           # haku epäonnistui -> edellinen

    def test_otsakkeet_julkiseen_osaan(self):
        resp = {"ttfb_ms": 50, "total_ms": 60, "status": 200, "bytes": 9, "headers": {"HSTS": True, "CSP": True}}
        with mock.patch.object(tila, "backups", return_value=[]), mock.patch.object(tila, "jobs_status", return_value=[]), \
             mock.patch.object(tila, "dir_sizes", return_value={"total": 0, "items": []}):
            pub, _ = tila.collect(NOW, {}, {}, measure_fn=lambda: dict(resp), uapi_fn=lambda: None, logs=[], lines=[],
                                  cert_fn=lambda: {"days": 60}, php_fn=lambda: {}, sectxt_fn=lambda now=None: {"days": 300})
        self.assertEqual(pub["security"], {"cert": {"days": 60}, "headers": {"HSTS": True, "CSP": True}, "securitytxt": {"days": 300}})
        self.assertNotIn("headers", pub["response"])


class Virheet(unittest.TestCase):
    def test_vain_24h_ja_ryhmittely(self):
        d = tempfile.mkdtemp()
        loki = Path(d, "public_html", "error_log")
        loki.parent.mkdir()
        loki.write_text(
            "[15-Dec-2026 10:00:00 UTC] PHP Warning:  Vanha in /x/a.php on line 1\n"
            "[17-Dec-2026 12:00:00 UTC] PHP Warning:  Undefined variable $x in /h/public_html/a.php on line 3\n"
            "[17-Dec-2026 13:00:00 UTC] PHP Warning:  Undefined variable $x in /h/public_html/a.php on line 3\n"
            "[17-Dec-2026 15:10:00 Europe/Riga] PHP Fatal error:  Uncaught Error in /h/public_html/b.php:9\n"
            "Stack trace:\n#0 {main}\n"
            "[17-Dec-2026 14:00:00 UTC] passkey api: SQLSTATE[HY000]\n", encoding="utf-8")
        e = tila.errors_summary([str(loki)], NOW, home=d)
        self.assertEqual(e["total"], 4)
        self.assertEqual(e["levels"], {"Warning": 2, "Fatal error": 1, "Sovellusvirhe": 1})
        self.assertEqual(e["logs"][0]["log"], "error_log")
        self.assertEqual(e["logs"][0]["n24"], 4)
        self.assertEqual(e["top"][0]["level"], "Fatal error")                  # vakavin ensin
        varoitus = next(x for x in e["top"] if x["level"] == "Warning")
        self.assertEqual(varoitus["count"], 2)                                  # sama virhe kahdesti -> yksi rivi

    def test_aikaleima(self):
        self.assertEqual(tila.err_time("17-Dec-2026 15:10:00 Europe/Riga"), datetime(2026, 12, 17, 13, 10, tzinfo=timezone.utc))
        self.assertIsNone(tila.err_time("ei aika"))


class Liikenne(unittest.TestCase):
    def test_tunnit_robotit_ja_tilakoodit(self):
        t = NOW - timedelta(minutes=10)
        lines = [
            rivi("1.1.1.1", t, "GET /joga?lang=fi"),
            rivi("1.1.1.1", t, "GET /joga.css?v=1"),                              # tiedosto, ei sivu
            rivi("2.2.2.2", t - timedelta(hours=2), "GET /portfolio"),
            rivi("3.3.3.3", t, "GET /", ua="Mozilla/5.0 (compatible; Googlebot/2.1)"),
            rivi("4.4.4.4", t, "GET /wp-login.php", status=404, ua="python-requests/2.31"),
            rivi("1.1.1.1", t, "POST /laskuri.php", status=204, tavut=0),
            rivi("5.5.5.5", t, "GET /", ua="manalasdungeon-tila/1.0"),               # oma mittaus
            rivi("1.1.1.1", t, "GET /statuss?osa=1"),                                # paneelin päivitys
            rivi("6.6.6.6", NOW - timedelta(hours=30), "GET /vanha"),
            "roskaa",
        ]
        pub, priv = tila.traffic_summary(lines, NOW)
        self.assertEqual(pub["requests"], 6)
        self.assertEqual((pub["human"], pub["bot"]), (2, 1))
        self.assertEqual(pub["status"], {"2xx": 5, "4xx": 1})
        self.assertEqual(pub["hours"][-1], [1, 1])
        self.assertEqual(pub["hours"][-3], [1, 0])
        self.assertEqual(priv["top_404"], [("/wp-login.php", 1)])
        self.assertEqual(dict(priv["top_pages"]), {"/joga": 1, "/portfolio": 1})
        self.assertEqual(priv["unique_ips"], 2)
        self.assertIn("Googlebot", dict(priv["bots"]))
        self.assertNotIn("1.1.1.1", json.dumps([pub, priv]))                     # ei IP-osoitteita

    def test_vain_oman_verkkotunnuksen_lokit(self):
        d = tempfile.mkdtemp()
        for n, txt in [("manalasdungeon.lv-ssl_log", "a\nb\n"), ("manalasdungeon.lv-bytes_log", "x\n"),
                       ("digiopastus.manalasdungeon.lv", "y\n"), ("manasvietas.lv-ssl_log", "z\n")]:
            Path(d, n).write_text(txt)
        self.assertEqual(list(tila.access_lines([f"{d}/manalasdungeon.lv*"])), ["a", "b"])

    def test_robottitunnistus(self):
        self.assertTrue(tila.is_bot("curl/8.0"))
        self.assertTrue(tila.is_bot(None))
        self.assertTrue(tila.is_bot("Mozilla/5.0 HeadlessChrome/120"))
        self.assertFalse(tila.is_bot(CHROME))
        self.assertEqual(tila.bot_family("Mozilla/5.0 (compatible; bingbot/2.0)"), "bingbot")


    def test_puuttuva_otsake_halytetaan(self):
        self.assertIsNone(tila.header_issue(None))                               # ei mittausta → ei hälytystä
        self.assertEqual(tila.header_issue({"HSTS": True, "CSP": True})["state"], "ok")
        v = tila.header_issue({"HSTS": True, "CSP": False, "nosniff": False})
        self.assertEqual((v["id"], v["state"], v["missing"]), ("turvaotsakkeet", "puuttuu", ["CSP", "nosniff"]))
        aihe, teksti = tila.alert_message([v], [])
        self.assertIn("Tietoturvaotsake puuttuu: CSP, nosniff", aihe)
        self.assertNotIn("Taustatyö", aihe)
        self.assertIn(".htaccess", teksti)
        aihe, _ = tila.alert_message([v, {"id": "laatu", "state": "missing"}], [])
        self.assertIn("Taustatyö myöhässä: laatu · Tietoturvaotsake puuttuu: CSP, nosniff", aihe)
        aihe, _ = tila.alert_message([], [{"id": "turvaotsakkeet"}])
        self.assertIn("taas kunnossa: turvaotsakkeet", aihe)

    def test_voimassaolo_halytetaan(self):
        """Varmenne alle 14 pv tai security.txt alle 30 pv → hälytettävä kohde; ei mittausta → None."""
        self.assertIsNone(tila.validity_issue(None, None))
        self.assertEqual(tila.validity_issue({"days": 79}, {"days": 338})["state"], "ok")
        self.assertEqual(tila.validity_issue({"days": 14}, {"days": 30})["state"], "ok")
        v = tila.validity_issue({"days": 9, "expires": "2027-01-02"}, {"days": 20, "expires": "2027-01-13"})
        self.assertEqual((v["id"], v["state"]), ("voimassaolo", "vanhenee"))
        self.assertEqual([x["mika"] for x in v["expiring"]], ["HTTPS-varmenne", "security.txt"])
        aihe, teksti = tila.alert_message([v], [])
        self.assertIn("Vanhenee pian: HTTPS-varmenne 9 pv, security.txt 20 pv", aihe)
        self.assertNotIn("Taustatyö", aihe)
        self.assertIn("AutoSSL", teksti)
        self.assertIn("Expires", teksti)
        self.assertEqual(tila.validity_issue(None, {"days": 5})["expiring"][0]["mika"], "security.txt")

    def test_voimassaolo_valvonnassa(self):
        """collect(): vanheneva varmenne hälytetään; mittauksen epäonnistuessa aiempi tila säilyy."""
        kw = dict(uapi_fn=lambda: None, logs=[], lines=[], php_fn=lambda: {}, measure_fn=lambda: None)
        with mock.patch.object(tila, "backups", return_value=[]), mock.patch.object(tila, "jobs_status", return_value=[]), \
             mock.patch.object(tila, "dir_sizes", return_value={"total": 0, "items": []}):
            _, priv = tila.collect(NOW, {}, {}, cert_fn=lambda: {"days": 6}, sectxt_fn=lambda now=None: {"days": 200}, **kw)
            self.assertEqual([j["id"] for j in priv["_huonot"]], ["voimassaolo"])
            _, priv2 = tila.collect(NOW, {}, {"alerts": priv["alerts"]}, cert_fn=lambda: None, sectxt_fn=lambda now=None: None, **kw)
            self.assertIn("voimassaolo", priv2["alerts"])
            self.assertEqual(priv2["_korjautuneet"], [])

    def test_otsakkeet_valvonnassa(self):
        """collect(): puuttuva otsake tuoreessa mittauksessa → hälytettävä; korjaantuminen ilmoitetaan."""
        resp = {"ttfb_ms": 50, "total_ms": 60, "status": 200, "bytes": 9, "headers": {"HSTS": True, "CSP": False}}
        kw = dict(uapi_fn=lambda: None, logs=[], lines=[], cert_fn=lambda: None, php_fn=lambda: {}, sectxt_fn=lambda now=None: None)
        with mock.patch.object(tila, "backups", return_value=[]), mock.patch.object(tila, "jobs_status", return_value=[]), \
             mock.patch.object(tila, "dir_sizes", return_value={"total": 0, "items": []}):
            _, priv = tila.collect(NOW, {}, {}, measure_fn=lambda: dict(resp, headers=dict(resp["headers"])), **kw)
            self.assertEqual([j["id"] for j in priv["_huonot"]], ["turvaotsakkeet"])
            self.assertIn("turvaotsakkeet", priv["alerts"])
            # mittaus epäonnistuu: vanhoista otsakkeista ei hälytetä uudelleen eikä ilmoiteta korjautuneeksi
            _, priv2 = tila.collect(NOW + timedelta(minutes=5), {}, priv, measure_fn=lambda: None, **kw)
            self.assertEqual((priv2["_huonot"], priv2["_korjautuneet"]), ([], []))
            self.assertEqual(priv2["alerts"]["turvaotsakkeet"], priv["alerts"]["turvaotsakkeet"])   # tila säilyy
            ok = {"ttfb_ms": 50, "total_ms": 60, "status": 200, "bytes": 9, "headers": {"HSTS": True, "CSP": True}}
            _, priv3 = tila.collect(NOW + timedelta(minutes=10), {}, priv2, measure_fn=lambda: dict(ok, headers=dict(ok["headers"])), **kw)
            self.assertEqual([j["id"] for j in priv3["_korjautuneet"]], ["turvaotsakkeet"])


class Kokonaisuus(unittest.TestCase):
    def test_historia_rajataan_24h(self):
        vanha = [[int(NOW.timestamp()) - 90000, 100, 1.0, 50.0], [int(NOW.timestamp()) - 600, 120, 0.5, 40.0], "rikki"]
        h = tila.push_history(vanha, [int(NOW.timestamp()), 110, 0.7, 45.0], NOW)
        self.assertEqual(len(h), 2)
        self.assertEqual(h[-1][1], 110)

    def test_tunneittain_vain_tunnin_valein(self):
        self.assertTrue(tila.is_due({}, "dirs_time", NOW))
        self.assertFalse(tila.is_due({"dirs_time": (NOW - timedelta(minutes=10)).isoformat()}, "dirs_time", NOW))
        self.assertTrue(tila.is_fresh((NOW - timedelta(minutes=10)).isoformat(), NOW, timedelta(minutes=15)))
        self.assertFalse(tila.is_fresh((NOW - timedelta(minutes=20)).isoformat(), NOW, timedelta(minutes=15)))
        self.assertFalse(tila.is_fresh(None, NOW, timedelta(minutes=15)))

    def test_collect_ja_kirjoitus(self):
        d = tempfile.mkdtemp()
        with mock.patch.object(tila, "read_loadavg", return_value={"load": [1.0, 0.5, 0.4], "procs": [2, 300]}), \
             mock.patch.object(tila, "read_meminfo", return_value={"total_kb": 4, "avail_kb": 1, "pct": 75.0, "swap_pct": None}), \
             mock.patch.object(tila, "read_uptime", return_value=86400), \
             mock.patch.object(tila, "backups", return_value=[]), \
             mock.patch.object(tila, "jobs_status", return_value=[]), \
             mock.patch.object(tila, "dir_sizes", return_value={"total": 0, "items": []}), \
             mock.patch.object(tila.os, "cpu_count", return_value=4):
            pub, priv = tila.collect(NOW, {}, {}, measure_fn=lambda: {"ttfb_ms": 180, "total_ms": 240, "status": 200, "bytes": 9},
                                     uapi_fn=lambda: [{"id": "disk_usage", "label": "Disk", "usage": 1, "max": 4, "fmt": ""},
                                                      {"id": "lvecpu", "label": "CPU", "usage": 6, "max": 100, "fmt": ""},
                                                      {"id": "lvememphy", "label": "Mem", "usage": 256, "max": 1024, "fmt": ""}],
                                     logs=[], lines=[], cert_fn=lambda: None, php_fn=lambda: {}, sectxt_fn=lambda now=None: None)
        self.assertEqual(pub["host"]["load_pct"], 25.0)
        self.assertEqual(pub["host"]["disk_pct"], 25.0)
        self.assertEqual((pub["host"]["cpu_pct"], pub["host"]["mem_pct"]), (6.0, 25.0))   # tilin omat, ei palvelimen
        self.assertEqual(pub["history"], [[int(NOW.timestamp()), 180, 1.0, 6.0]])
        self.assertIsNone(pub["traffic"])
        self.assertNotIn("usages", pub)                                          # rajat vain yksityiseen
        self.assertNotIn("1024", json.dumps(pub))                                 # muistiraja ei julkiseen
        self.assertEqual(priv["usages"][0]["max"], 4)
        out, pout = f"{d}/data/tila.json", f"{d}/scripts/tila_yksityinen.json"
        tila.write_atomic(out, pub, 0o644)
        tila.write_atomic(pout, priv, 0o600)
        self.assertEqual(os.stat(out).st_mode & 0o777, 0o644)
        self.assertEqual(os.stat(pout).st_mode & 0o777, 0o600)
        self.assertEqual(tila.load(out)["host"]["cpus"], 4)

    def test_uapi_edellinen_sailyy(self):
        cpu = [{"id": "lvecpu", "label": "CPU", "usage": 50, "max": 100, "fmt": ""}]
        prev = {"usages": cpu, "usages_time": (NOW - timedelta(minutes=10)).isoformat(),
                "dirs": {"total": 5, "items": []}, "dirs_time": (NOW - timedelta(minutes=10)).isoformat()}
        with mock.patch.object(tila, "backups", return_value=[]), mock.patch.object(tila, "jobs_status", return_value=[]), \
             mock.patch.object(tila, "dir_sizes", side_effect=AssertionError("ei kutsuta")):
            pub, priv = tila.collect(NOW, {}, prev, measure_fn=lambda: None, uapi_fn=lambda: None, logs=[], lines=[],
                                     cert_fn=lambda: None, php_fn=lambda: {}, sectxt_fn=lambda now=None: None)
            self.assertEqual(priv["usages"], cpu)                                # uapi epäonnistui -> edellinen
            self.assertEqual(priv["dirs"]["total"], 5)
            self.assertEqual(pub["host"]["cpu_pct"], 50.0)                       # 10 min vanha kelpaa
            prev["usages_time"] = (NOW - timedelta(minutes=40)).isoformat()
            pub, _ = tila.collect(NOW, {}, prev, measure_fn=lambda: None, uapi_fn=lambda: None, logs=[], lines=[],
                                  cert_fn=lambda: None, php_fn=lambda: {}, sectxt_fn=lambda now=None: None)
            self.assertIsNone(pub["host"]["cpu_pct"])                            # vanha luku ei julkiseen


if __name__ == "__main__":
    unittest.main()
