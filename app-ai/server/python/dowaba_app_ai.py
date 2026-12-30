"""DoWaba App AI v1 — zero-dependency Python 3.10+ server client.

Signs every request with HMAC-SHA256 v1. Keep your dwsk_... secret strictly
on your server; never ship it inside a mobile app or browser bundle.
"""

from __future__ import annotations

import hashlib
import hmac
import http.client
import json
import re
import secrets
import time
import urllib.error
import urllib.parse
import urllib.request
from typing import Any, Callable

_WRITE_METHODS = frozenset({"POST", "PUT", "PATCH", "DELETE"})

Transport = Callable[[str, str, dict[str, str], bytes], tuple[int, str]]


class AppAiError(RuntimeError):
    def __init__(
        self,
        error_code: str,
        status_code: int,
        message: str,
        response: dict[str, Any] | None = None,
    ) -> None:
        super().__init__(message)
        self.error_code = error_code
        self.status_code = status_code
        self.response = response or {}


class _NoRedirectHandler(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, req: Any, fp: Any, code: int, msg: str, headers: Any, newurl: str) -> None:
        return None


def canonical_query(params: dict[str, Any] | None) -> str:
    """RFC3986 sorted query string matching PHP AppAiAuth::canonicalQuery()."""
    if not params:
        return ""
    pairs: list[tuple[str, str]] = []

    def _append(prefix: str, value: Any) -> None:
        if value is None:
            return
        if isinstance(value, list):
            for idx, item in enumerate(value):
                _append(f"{prefix}[{idx}]", item)
            return
        if isinstance(value, dict):
            for k in sorted(value.keys(), key=str):
                _append(f"{prefix}[{k}]", value[k])
            return
        if isinstance(value, bool):
            pairs.append((prefix, "1" if value else "0"))
        else:
            pairs.append((prefix, str(value)))

    for key in sorted(params.keys(), key=str):
        _append(str(key), params[key])

    return urllib.parse.urlencode(pairs, quote_via=urllib.parse.quote, safe="-_.~")


class AppAiClient:
    def __init__(
        self,
        app_id: str,
        secret: str,
        base_url: str = "https://dowaba.com",
        timeout_seconds: int = 15,
        transport: Transport | None = None,
    ) -> None:
        if not app_id.strip() or not secret.strip():
            raise ValueError("DoWaba App AI: app_id and secret are required.")
        self._app_id = app_id.strip()
        self._secret = secret.strip()
        self._base_url = base_url.rstrip("/")
        self._timeout = timeout_seconds
        self._transport = transport or self._urllib_transport

    def sign_headers(
        self,
        method: str,
        path: str,
        raw_body: str | bytes = "",
        query: dict[str, Any] | None = None,
        timestamp: str | None = None,
        nonce: str | None = None,
    ) -> dict[str, str]:
        upper_method = method.upper()
        clean_path = path.lstrip("/")
        body_bytes = raw_body.encode("utf-8") if isinstance(raw_body, str) else raw_body
        ts = timestamp if timestamp is not None else str(int(time.time()))
        req_nonce = nonce if nonce is not None else secrets.token_hex(16)
        cq = canonical_query(query)
        body_hash = hashlib.sha256(body_bytes).hexdigest()

        canonical = "\n".join(["v1", upper_method, clean_path, cq, ts, req_nonce, body_hash])
        signature = hmac.new(
            self._secret.encode("utf-8"),
            canonical.encode("utf-8"),
            hashlib.sha256,
        ).hexdigest()

        headers = {
            "Accept": "application/json",
            "X-Dowaba-App-Id": self._app_id,
            "X-Dowaba-Timestamp": ts,
            "X-Dowaba-Nonce": req_nonce,
            "X-Dowaba-Signature": signature,
        }
        if body_bytes or upper_method in _WRITE_METHODS:
            headers["Content-Type"] = "application/json"
        return headers

    def sync_user(
        self,
        external_user_id: str,
        *,
        email: str | None = None,
        name: str | None = None,
    ) -> dict[str, Any]:
        payload: dict[str, Any] = {"external_user_id": external_user_id}
        if email:
            payload["email"] = email
        if name:
            payload["name"] = name
        return self.request("POST", "api/v1/app-ai/users/sync", payload)

    def delete_user(self, dowaba_user_id: int, forfeit_credit: bool = False) -> dict[str, Any]:
        """Permanently deletes an end user and their data. This cannot be undone.

        Unused credit blocks the deletion (409 ``end_user_balance_exists``). Pass ``forfeit_credit=True`` only when
        that credit may be burned: it is returned to nobody. On a retry, 404 ``not_found`` means the user is already
        deleted.
        """
        # The API answers an unknown id with the same 404 as a deleted user, so a bad id must not be sent.
        if not re.fullmatch(r"[1-9][0-9]{0,14}", str(dowaba_user_id)):
            raise ValueError("DoWaba App AI: dowaba_user_id must be a positive integer.")
        return self.request(
            "DELETE",
            f"api/v1/app-ai/users/{dowaba_user_id}",
            # Only a literal True burns credit; "false" or 1 must not.
            {"forfeit_credit": True} if forfeit_credit is True else None,
        )

    def get_keys(self, dowaba_user_id: int) -> dict[str, Any]:
        return self.request("GET", f"api/v1/app-ai/users/{dowaba_user_id}/keys")

    def update_key(
        self,
        dowaba_user_id: int,
        provider: str,
        api_key: str | None,
        *,
        byo_key_declaration_accepted: bool = False,
    ) -> dict[str, Any]:
        return self.request(
            "PUT",
            f"api/v1/app-ai/users/{dowaba_user_id}/keys",
            {
                "provider": provider,
                "api_key": api_key,
                "byo_key_declaration_accepted": bool(byo_key_declaration_accepted),
            },
        )

    def get_voice_catalog(self) -> dict[str, Any]:
        return self.request("GET", "api/v1/app-ai/voice/catalog")

    def mint_voice_session_token(self, payload: dict[str, Any]) -> dict[str, Any]:
        return self.request("POST", "api/v1/app-ai/voice/session-token", payload)

    def release_concurrency(
        self,
        *,
        release_token: str | None = None,
        hold_id: int | None = None,
    ) -> dict[str, Any]:
        payload: dict[str, Any] = {}
        if release_token:
            payload["release_token"] = release_token
        if hold_id is not None:
            payload["hold_id"] = int(hold_id)
        return self.request("POST", "api/v1/app-ai/voice/release-concurrency", payload)

    def get_credit_summary(self, dowaba_user_id: int) -> dict[str, Any]:
        return self.request("GET", f"api/v1/app-ai/users/{dowaba_user_id}/credit/summary")

    def topup_credit(
        self,
        dowaba_user_id: int,
        *,
        reference: str,
        amount_try: float | int,
        source: str = "owner_wallet",
        external_price_try: float | int | None = None,
    ) -> dict[str, Any]:
        payload: dict[str, Any] = {
            "source": source,
            "reference": reference,
            "amount_try": amount_try,
        }
        if external_price_try is not None:
            payload["external_price_try"] = external_price_try
        return self.request("POST", f"api/v1/app-ai/users/{dowaba_user_id}/credit/topup", payload)

    def revoke_credit(
        self,
        *,
        source: str | None = None,
        store: str | None = None,
        reference: str | None = None,
        transaction_key: str | None = None,
        reason: str | None = None,
        dowaba_user_id: int | None = None,
    ) -> dict[str, Any]:
        payload: dict[str, Any] = {}
        for k, v in (
            ("source", source),
            ("store", store),
            ("reference", reference),
            ("transaction_key", transaction_key),
            ("reason", reason),
            ("dowaba_user_id", dowaba_user_id),
        ):
            if v is not None and v != "":
                payload[k] = v
        return self.request("POST", "api/v1/app-ai/credit/revoke", payload)

    def hold_credit(
        self,
        dowaba_user_id: int,
        *,
        hold_id: int,
        provider: str,
        model: str | None = None,
        max_seconds: int | None = None,
        min_seconds: int | None = None,
    ) -> dict[str, Any]:
        payload: dict[str, Any] = {"hold_id": int(hold_id), "provider": provider}
        if model:
            payload["model"] = model
        if max_seconds is not None:
            payload["max_seconds"] = int(max_seconds)
        if min_seconds is not None:
            payload["min_seconds"] = int(min_seconds)
        return self.request("POST", f"api/v1/app-ai/users/{dowaba_user_id}/credit/hold", payload)

    def settle_credit(
        self,
        dowaba_user_id: int,
        *,
        hold_id: int,
        billable_seconds: int,
        provider: str | None = None,
        model: str | None = None,
    ) -> dict[str, Any]:
        payload: dict[str, Any] = {
            "hold_id": int(hold_id),
            "billable_seconds": int(billable_seconds),
        }
        if provider:
            payload["provider"] = provider
        if model:
            payload["model"] = model
        return self.request("POST", f"api/v1/app-ai/users/{dowaba_user_id}/credit/settle", payload)

    def release_credit(self, dowaba_user_id: int, hold_id: int) -> dict[str, Any]:
        return self.request(
            "POST",
            f"api/v1/app-ai/users/{dowaba_user_id}/credit/release",
            {"hold_id": int(hold_id)},
        )

    def request(
        self,
        method: str,
        path: str,
        payload: dict[str, Any] | None = None,
        query: dict[str, Any] | None = None,
    ) -> dict[str, Any]:
        upper_method = method.upper()
        clean_path = path.lstrip("/")
        cq = canonical_query(query)
        if cq and upper_method in _WRITE_METHODS:
            raise ValueError("DoWaba App AI: query string is forbidden on write requests.")

        raw_bytes = (
            json.dumps(payload, ensure_ascii=False, separators=(",", ":")).encode("utf-8")
            if payload is not None
            else b""
        )
        url = f"{self._base_url}/{clean_path}" + (f"?{cq}" if cq else "")
        headers = self.sign_headers(upper_method, clean_path, raw_bytes, query)

        status, body = self._transport(upper_method, url, headers, raw_bytes)
        decoded: Any = None
        if body:
            try:
                decoded = json.loads(body)
            except json.JSONDecodeError:
                decoded = None

        data = decoded if isinstance(decoded, dict) else {}
        if status < 200 or status >= 300:
            code = str(data.get("error") or data.get("code") or "http_error")
            message = str(data.get("message") or f"DoWaba App AI request failed (HTTP {status}).")
            raise AppAiError(code, status, message, data)

        if not isinstance(decoded, dict):
            raise AppAiError("invalid_response", status, "DoWaba App AI returned non-JSON response.")
        return decoded

    def _urllib_transport(
        self,
        method: str,
        url: str,
        headers: dict[str, str],
        raw_bytes: bytes,
    ) -> tuple[int, str]:
        opener = urllib.request.build_opener(_NoRedirectHandler())
        req = urllib.request.Request(
            url,
            data=raw_bytes if method in _WRITE_METHODS else None,
            headers=headers,
            method=method,
        )
        try:
            try:
                resp = opener.open(req, timeout=self._timeout)
            except urllib.error.HTTPError as err:
                resp = err
            with resp:
                return resp.getcode(), resp.read().decode("utf-8", errors="replace")
        # OSError covers URLError and timeouts; HTTPException covers an answer that is cut off while being read.
        except (OSError, http.client.HTTPException) as err:
            reason = getattr(err, "reason", None) or err
            raise AppAiError("transport_error", 0, f"DoWaba App AI connection failed: {reason}") from err
