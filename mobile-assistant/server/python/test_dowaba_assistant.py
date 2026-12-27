"""sdk/server/python — python3 -m unittest (bu dizinde). Ortak vektör: ../test-vector.json"""
import hashlib
import hmac
import json
import os
import unittest

import dowaba_assistant as d

VEC = json.load(open(os.path.join(os.path.dirname(os.path.abspath(__file__)), "..", "test-vector.json"), encoding="utf-8"))


def sahte(status, body, kayit):
    def transport(url, headers, raw):
        kayit.append((url, headers, raw))
        return status, json.dumps(body).encode()
    return transport


class Testler(unittest.TestCase):
    def test_imza_ortak_vektor(self):
        s = VEC["signature"]
        self.assertEqual(d.sign(s["timestamp"], s["body"], s["widget_secret"]), s["expected"])

    def test_create_ticket_istegi(self):
        kayit = []
        t = d.create_ticket("dsk_test", "gizli", "u-42", name="Ayşe", locale="tr", code_challenge="ch", email="",
                            base_url="https://dowaba.com/", now=lambda: 1760000000.9,
                            transport=sahte(201, {"url": "https://dowaba.com/asistan-ekrani/abc", "expires_in": 120}, kayit))
        self.assertEqual(t, {"url": "https://dowaba.com/asistan-ekrani/abc", "expires_in": 120})
        url, headers, raw = kayit[0]
        self.assertEqual(url, "https://dowaba.com/api/assistant/tickets")
        self.assertEqual(raw.decode(), '{"user_id":"u-42","name":"Ayşe","locale":"tr","code_challenge":"ch"}')
        self.assertEqual(headers["X-Dowaba-Timestamp"], "1760000000")
        beklenen = hmac.new(b"gizli", b"1760000000." + raw, hashlib.sha256).hexdigest()
        self.assertEqual(headers["X-Dowaba-Signature"], beklenen)
        self.assertNotIn("gizli", json.dumps(headers))

    def test_tam_sayi_kimlik(self):
        kayit = []
        d.create_ticket("k", "s", 42, transport=sahte(201, {"url": "https://dowaba.com/asistan-ekrani/x"}, kayit))
        self.assertEqual(kayit[0][2], b'{"user_id":42}')

    def test_hata_kodu(self):
        with self.assertRaises(d.DowabaAssistantError) as c:
            d.create_ticket("k", "s", "1", transport=sahte(403, {"error": "hosted_assistant_disabled"}, []))
        self.assertEqual((c.exception.code, c.exception.status), ("hosted_assistant_disabled", 403))

    def test_eksik_ayar(self):
        with self.assertRaises(d.DowabaAssistantError):
            d.create_ticket("", "s", "1")
        with self.assertRaises(d.DowabaAssistantError):
            d.create_ticket("k", "s", "")

    def test_revoke(self):
        kayit = []
        d.revoke_sessions("k", "s", "u-1", transport=sahte(200, {"success": True}, kayit))
        self.assertEqual(kayit[0][0], "https://dowaba.com/api/assistant/tickets/revoke")


if __name__ == "__main__":
    unittest.main()
