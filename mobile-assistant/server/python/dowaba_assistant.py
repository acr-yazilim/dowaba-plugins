"""Dowaba Mobil Entegrasyon Kiti — sunucu kitaplığı (Python 3.9+, bağımlılık yok).

Mobil uygulamanız asistanı açacağı zaman sunucunuz Dowaba'dan tek kullanımlık bir açılış
adresi alır ve uygulamaya verir. Widget Secret yalnız imza için kullanılır; ağdan geçmez.
Sözleşme: https://dowaba.com/uygulama-ici-asistan

    from dowaba_assistant import create_ticket
    ticket = create_ticket(
        api_key="dsk_...",
        widget_secret=os.environ["DOWABA_WIDGET_SECRET"],
        user_id=current_user.id,
        name=current_user.name,
        locale="tr",
        code_challenge=request.json.get("code_challenge"),  # Dowaba mobil paketi gönderir
    )
    return {"url": ticket["url"]}
"""

from __future__ import annotations

import hashlib
import hmac
import json
import time
import urllib.error
import urllib.request
from typing import Any, Callable, Dict, Optional, Tuple, Union

__all__ = ["create_ticket", "revoke_sessions", "sign", "DowabaAssistantError"]

# Test için değiştirilebilir: (url, headers, body) -> (status, body)
Transport = Callable[[str, Dict[str, str], bytes], Tuple[int, bytes]]


class DowabaAssistantError(Exception):
    def __init__(self, code: str, status: int, message: str) -> None:
        super().__init__(message)
        self.code = code
        self.status = status


def sign(timestamp: int, body: str, secret: str) -> str:
    """hex(HMAC-SHA256("<timestamp>.<gövde>", widget_secret))"""
    return hmac.new(secret.encode("utf-8"), f"{timestamp}.{body}".encode("utf-8"), hashlib.sha256).hexdigest()


def _urllib_transport(url: str, headers: Dict[str, str], body: bytes) -> Tuple[int, bytes]:
    class _NoRedirect(urllib.request.HTTPRedirectHandler):
        def redirect_request(self, *args, **kwargs):  # yönlendirme izlenmez
            return None

    opener = urllib.request.build_opener(_NoRedirect)
    request = urllib.request.Request(url, data=body, headers=headers, method="POST")
    try:
        with opener.open(request, timeout=10) as response:
            return response.status, response.read()
    except urllib.error.HTTPError as e:
        return e.code, e.read()
    except urllib.error.URLError as e:
        raise DowabaAssistantError("network", 0, f"Dowaba bağlantı hatası: {e.reason}") from e


def _user_id(user_id: Union[str, int]) -> Union[str, int]:
    return user_id if isinstance(user_id, int) and not isinstance(user_id, bool) else str(user_id)


def _post(api_key: str, widget_secret: str, path: str, payload: Dict[str, Any], base_url: str,
          transport: Optional[Transport], now: Optional[Callable[[], float]]) -> Dict[str, Any]:
    if not api_key or not widget_secret:
        raise DowabaAssistantError("config", 0, "Dowaba: api_key ve widget_secret gerekli.")
    body = json.dumps(payload, ensure_ascii=False, separators=(",", ":"))
    ts = int((now or time.time)())
    headers = {
        "Content-Type": "application/json",
        "Accept": "application/json",
        "X-Api-Key": api_key,
        "X-Dowaba-Timestamp": str(ts),
        "X-Dowaba-Signature": sign(ts, body, widget_secret),
    }
    status, raw = (transport or _urllib_transport)(base_url.rstrip("/") + path, headers, body.encode("utf-8"))
    try:
        data = json.loads(raw.decode("utf-8") or "{}")
    except ValueError:
        data = {}
    if not isinstance(data, dict):
        data = {}
    if status < 200 or status >= 300:
        code = data.get("error") if isinstance(data.get("error"), str) else f"http_{status}"
        raise DowabaAssistantError(code, status, f"Dowaba isteği başarısız: {code}")
    return data


def create_ticket(api_key: str, widget_secret: str, user_id: Union[str, int], *, name: Optional[str] = None,
                  email: Optional[str] = None, locale: Optional[str] = None, code_challenge: Optional[str] = None,
                  base_url: str = "https://dowaba.com", transport: Optional[Transport] = None,
                  now: Optional[Callable[[], float]] = None) -> Dict[str, Any]:
    """Kullanıcı için açılış bileti üretir: {"url": ..., "expires_in": ...}"""
    if user_id is None or user_id == "":
        raise DowabaAssistantError("config", 0, "Dowaba: user_id gerekli.")
    payload: Dict[str, Any] = {"user_id": _user_id(user_id)}
    for key, value in (("name", name), ("email", email), ("locale", locale), ("code_challenge", code_challenge)):
        if value:
            payload[key] = str(value)
    data = _post(api_key, widget_secret, "/api/assistant/tickets", payload, base_url, transport, now)
    if not isinstance(data.get("url"), str):
        raise DowabaAssistantError("invalid_response", 0, "Dowaba: beklenmeyen yanıt.")
    return {"url": data["url"], "expires_in": int(data.get("expires_in") or 0)}


def revoke_sessions(api_key: str, widget_secret: str, user_id: Union[str, int], *,
                    base_url: str = "https://dowaba.com", transport: Optional[Transport] = None,
                    now: Optional[Callable[[], float]] = None) -> None:
    """Kullanıcının bütün açık asistan oturumlarını kapatır (çıkış, hesap silme, yetki kaldırma)."""
    _post(api_key, widget_secret, "/api/assistant/tickets/revoke", {"user_id": _user_id(user_id)}, base_url, transport, now)
