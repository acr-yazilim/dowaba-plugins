import json
import pathlib
import unittest

from dowaba_app_ai import AppAiClient, AppAiError, canonical_query

VECTOR_PATH = pathlib.Path(__file__).resolve().parents[2] / "test-vector.json"


class TestDowabaAppAi(unittest.TestCase):
    def test_shared_hmac_vectors(self) -> None:
        data = json.loads(VECTOR_PATH.read_text(encoding="utf-8"))
        for vec in data["vectors"]:
            self.assertEqual(canonical_query(vec["query"]), vec["canonical_query"])
            client = AppAiClient("dwa_test", vec["secret"])
            headers = client.sign_headers(
                vec["method"],
                vec["path"],
                vec["body"],
                vec["query"],
                timestamp=vec["timestamp"],
                nonce=vec["nonce"],
            )
            self.assertEqual(headers["X-Dowaba-Signature"], vec["expected_signature"])
            self.assertEqual(headers["X-Dowaba-App-Id"], "dwa_test")

    def test_all_endpoints(self) -> None:
        calls: list[tuple[str, str, dict[str, str], bytes]] = []

        def transport(method: str, url: str, headers: dict[str, str], body: bytes) -> tuple[int, str]:
            calls.append((method, url, headers, body))
            return 200, '{"ok":true,"dowaba_user_id":42}'

        client = AppAiClient("dwa_demo", "dwsk_secret", "https://dowaba.com/", transport=transport)
        client.sync_user("u_42", name="Ayse")
        client.get_keys(42)
        client.update_key(42, "gemini", "AIza_example", byo_key_declaration_accepted=True)
        client.get_voice_catalog()
        client.mint_voice_session_token({"dowaba_user_id": 42, "provider": "gemini", "site_id": 135})
        client.release_concurrency(release_token="rel_1")
        client.get_credit_summary(42)
        client.topup_credit(42, reference="ord_1", amount_try=250)
        client.revoke_credit(store="apple", transaction_key="tx_1", reason="refund")
        client.hold_credit(42, hold_id=1001, provider="gemini", max_seconds=300)
        client.settle_credit(42, hold_id=1001, billable_seconds=90, provider="gemini")
        client.release_credit(42, 1001)

        self.assertEqual(len(calls), 12)
        self.assertEqual(calls[0][0], "POST")
        self.assertEqual(calls[0][1], "https://dowaba.com/api/v1/app-ai/users/sync")
        self.assertEqual(calls[0][3], b'{"external_user_id":"u_42","name":"Ayse"}')
        self.assertIn(b'"site_id":135', calls[4][3])
        self.assertEqual(calls[11][1], "https://dowaba.com/api/v1/app-ai/users/42/credit/release")

    def test_error_does_not_leak_secret(self) -> None:
        client = AppAiClient(
            "dwa_demo",
            "dwsk_never_leak",
            transport=lambda *_: (402, '{"ok":false,"error":"credit_insufficient","message":"Yetersiz bakiye"}'),
        )
        with self.assertRaises(AppAiError) as ctx:
            client.hold_credit(42, hold_id=1, provider="gemini")
        self.assertEqual(ctx.exception.error_code, "credit_insufficient")
        self.assertEqual(ctx.exception.status_code, 402)
        self.assertNotIn("dwsk_never_leak", str(ctx.exception))


if __name__ == "__main__":
    unittest.main()
