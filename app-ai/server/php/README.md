# DoWaba App AI — PHP Sunucu SDK

Sifir bagimlilikli PHP 8.1+ istemcisi (`curl` ve `json` eklentileri yeterlidir).

## Kurulum

Dosyalari projenize alin veya Composer autoload'una `Dowaba\AppAi\` -> `src/` olarak ekleyin.

## Kullanim

```php
<?php

use Dowaba\AppAi\AppAiClient;
use Dowaba\AppAi\AppAiException;

$client = new AppAiClient(
    appId: getenv('DOWABA_APP_ID'),
    secret: getenv('DOWABA_APP_SECRET'),
);

$user = $client->syncUser('user_42', ['name' => 'Ayse']);
$dowabaUserId = (int) $user['dowaba_user_id'];

$hold = $client->holdCredit($dowabaUserId, [
    'hold_id' => 9001,
    'provider' => 'gemini',
    'max_seconds' => 300,
]);

$session = $client->mintVoiceSessionToken([
    'dowaba_user_id' => $dowabaUserId,
    'provider' => 'gemini',
    'allow_platform' => true,
    'hold_id' => $hold['hold_id'],
    'transcription' => true,
    'site_id' => 135, // opsiyonel: kendi DoWaba isletmenize baglar
    'system_prompt' => 'Bilmedigin bilgiyi uydurma; bilmedigini acikca soyle.',
]);
```

## Test

```bash
php tests/run.php
```
