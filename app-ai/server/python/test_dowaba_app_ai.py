import hashlib
import hmac
import json
import pathlib
import threading
import unittest
from http.server import BaseHTTPRequestHandler, HTTPServer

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


class _EchoHandler(BaseHTTPRequestHandler):
    """Returns the request exactly as it arrived, so the test can check what urllib really sent."""

    def do_DELETE(self) -> None:
        body = self.rfile.read(int(self.headers.get("Content-Length") or 0)).decode("utf-8")
        headers = {name.lower(): value for name, value in self.headers.items()}
        if self.path.endswith("/500"):  # cut-off answer
            self.send_response(200)
            self.send_header("Content-Length", "100")
            self.end_headers()
            self.wfile.write(b'{"ok":')
            return
        if self.path.endswith("/409"):
            self.send_response(409)
            self.end_headers()
            self.wfile.write(b'{"ok":false,"error":"open_holds_exist","retry_after":300}')
            return
        answer = json.dumps({"method": self.command, "path": self.path, "headers": headers, "body": body}).encode()
        self.send_response(200)
        self.send_header("Content-Length", str(len(answer)))
        self.end_headers()
        self.wfile.write(answer)

    def log_message(self, *args: object) -> None:
        pass


class TestDeleteUser(unittest.TestCase):
    def setUp(self) -> None:
        self.calls: list[tuple[str, str, dict[str, str], bytes]] = []

    def _client(self, secret: str = "dwsk_secret", status: int = 200, answer: str = '{"ok":true}') -> AppAiClient:
        def transport(method: str, url: str, headers: dict[str, str], body: bytes) -> tuple[int, str]:
            self.calls.append((method, url, headers, body))
            return status, answer

        return AppAiClient("dwa_test", secret, transport=transport)

    def test_builds_exactly_the_requests_signed_in_the_shared_vectors(self) -> None:
        vectors = {v["name"]: v for v in json.loads(VECTOR_PATH.read_text(encoding="utf-8"))["vectors"]}
        for name, args in (("delete_user_without_body", (4512,)), ("delete_user_forfeit_credit", (4512, True))):
            with self.subTest(name):
                self.calls.clear()
                vec = vectors[name]
                self._client(vec["secret"]).delete_user(*args)
                self.assertEqual(len(self.calls), 1)
                method, url, _, body = self.calls[0]
                self.assertEqual(method, vec["method"])
                self.assertEqual(url, "https://dowaba.com/" + vec["path"])
                self.assertEqual(body, vec["body"].encode())

    def test_burns_credit_only_for_a_literal_true(self) -> None:
        for value in (False, None, "false", "true", 1, {}):
            with self.subTest(value=value):
                self.calls.clear()
                self._client().delete_user(4512, value)  # type: ignore[arg-type]
                self.assertEqual(self.calls[0][3], b"")

    def test_rejects_a_bad_id_without_sending_a_request(self) -> None:
        # The API answers an unknown id with 404, which callers read as "already deleted".
        for bad_id in (None, True, 0, -5, 4.5, "", "user_42", "42/keys", "42\n", "0042", 10**15, 2**53, [4512]):
            with self.subTest(bad_id=bad_id):
                with self.assertRaises(ValueError):
                    self._client().delete_user(bad_id, True)  # type: ignore[arg-type]
                self.assertEqual(self.calls, [])

    def test_reports_every_documented_refusal_with_its_details(self) -> None:
        for status, code, extra in (
            (404, "not_found", {}),
            (409, "end_user_balance_exists", {"balance": 84.28, "currency": "TRY"}),
            (409, "open_holds_exist", {"retry_after": 300}),
            (409, "account_not_managed_by_app", {}),
        ):
            with self.subTest(code):
                answer = {"ok": False, "error": code, "message": "x", **extra}
                with self.assertRaises(AppAiError) as ctx:
                    self._client(status=status, answer=json.dumps(answer)).delete_user(4512)
                self.assertEqual((ctx.exception.status_code, ctx.exception.error_code), (status, code))
                self.assertEqual(ctx.exception.response, answer)

    def _wire_client(self) -> AppAiClient:
        server = HTTPServer(("127.0.0.1", 0), _EchoHandler)
        self.addCleanup(server.server_close)
        self.addCleanup(server.shutdown)
        threading.Thread(target=server.serve_forever, daemon=True).start()
        return AppAiClient("dwa_wire", "dwsk_wire", f"http://127.0.0.1:{server.server_port}")

    def test_accepts_numbers_and_digit_strings_up_to_15_digits(self) -> None:
        for user_id in (1, "4512", 10**15 - 1):
            with self.subTest(user_id=user_id):
                self.calls.clear()
                self._client().delete_user(user_id)  # type: ignore[arg-type]
                self.assertEqual(self.calls[0][1], f"https://dowaba.com/api/v1/app-ai/users/{user_id}")

    def test_real_http_errors_and_lost_connections(self) -> None:
        client = self._wire_client()
        with self.assertRaises(AppAiError) as refused:
            client.delete_user(409)
        self.assertEqual((refused.exception.status_code, refused.exception.error_code), (409, "open_holds_exist"))
        with self.assertRaises(AppAiError) as cut_off:
            client.delete_user(500)
        self.assertEqual(cut_off.exception.error_code, "transport_error")

    def test_signature_covers_exactly_what_urllib_puts_on_the_wire(self) -> None:
        client = self._wire_client()
        for forfeit, expected_body in ((False, ""), (True, '{"forfeit_credit":true}')):
            with self.subTest(forfeit=forfeit):
                sent = client.delete_user(4512, forfeit)
                self.assertEqual(
                    (sent["method"], sent["path"], sent["body"]),
                    ("DELETE", "/api/v1/app-ai/users/4512", expected_body),
                )
                head = sent["headers"]
                canonical = "\n".join([
                    "v1", "DELETE", "api/v1/app-ai/users/4512", "",
                    head["x-dowaba-timestamp"], head["x-dowaba-nonce"],
                    hashlib.sha256(expected_body.encode()).hexdigest(),
                ])
                expected = hmac.new(b"dwsk_wire", canonical.encode(), hashlib.sha256).hexdigest()
                self.assertEqual(head["x-dowaba-signature"], expected)
                self.assertEqual(head["content-type"], "application/json")


if __name__ == "__main__":
    unittest.main()
