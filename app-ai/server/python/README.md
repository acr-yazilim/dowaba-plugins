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

## Test

```bash
python3 -m unittest -v
```
