# DoWaba App AI — Python Sunucu SDK

Sifir bagimlilikli Python 3.10+ istemcisi (yalniz standart kutuphane).

```python
import os
from dowaba_app_ai import AppAiClient

client = AppAiClient(
    app_id=os.environ["DOWABA_APP_ID"],
    secret=os.environ["DOWABA_APP_SECRET"],
)

user = client.sync_user("user_42", name="Ayse")
hold = client.hold_credit(user["dowaba_user_id"], hold_id=9001, provider="gemini", max_seconds=300)
session = client.mint_voice_session_token({
    "dowaba_user_id": user["dowaba_user_id"],
    "provider": "gemini",
    "allow_platform": True,
    "hold_id": hold["hold_id"],
    "transcription": True,
    "site_id": 135,  # opsiyonel
    "system_prompt": "Bilmedigin bilgiyi uydurma; bilmedigini acikca soyle.",
})
```

## Kisiyi silme

Geri alinamaz. `dowaba_user_id` degerini kendi veritabaninizdan okuyun; telefondan gelen numarayla silmeyin.

```python
from dowaba_app_ai import AppAiError

try:
    client.delete_user(user["dowaba_user_id"])
except AppAiError as err:
    if err.error_code != "not_found":  # not_found: kisi daha once silinmis
        raise
# Kisi silindi: dowaba_user_id degerini kendi veritabaninizdan da silin.
```

Su yanitlarda kisi **silinmemistir**:

- `end_user_balance_exists`: kullanilmamis kredi var. `err.response["balance"]` ve `err.response["currency"]` degerini kullaniciya gosterin. Kullanici kredisinin yanmasini kabul ederse `client.delete_user(user["dowaba_user_id"], True)` cagirin; yanan kredi kimseye geri donmez.
- `open_holds_exist`: acik konusma var. `err.response["retry_after"]` saniye sonra yeniden deneyin.
- `account_not_managed_by_app`: hesap artik bir DoWaba hesabi; DoWaba destegine yazin.

Baglanti koparsa (`transport_error`) sonuc belli degildir. Ayni cagriyi yeniden gonderin; kisi silinmisse `not_found` doner.

## Test

```bash
python3 -m unittest -v
```
