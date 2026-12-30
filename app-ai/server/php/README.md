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

## Kisiyi silme

Geri alinamaz. `dowaba_user_id` degerini kendi veritabaninizdan okuyun; telefondan gelen numarayla silmeyin.

```php
try {
    $client->deleteUser($dowabaUserId);
} catch (AppAiException $e) {
    if ($e->errorCode !== 'not_found') { // not_found: kisi daha once silinmis
        throw $e;
    }
}
// Kisi silindi: dowaba_user_id degerini kendi veritabaninizdan da silin.
```

Su yanitlarda kisi **silinmemistir**:

- `end_user_balance_exists`: kullanilmamis kredi var. `$e->response['balance']` ve `$e->response['currency']` degerini kullaniciya gosterin. Kullanici kredisinin yanmasini kabul ederse `$client->deleteUser($dowabaUserId, true)` cagirin; yanan kredi kimseye geri donmez.
- `open_holds_exist`: acik konusma var. `$e->response['retry_after']` saniye sonra yeniden deneyin.
- `account_not_managed_by_app`: hesap artik bir DoWaba hesabi; DoWaba destegine yazin.

Baglanti koparsa (`transport_error`) sonuc belli degildir. Ayni cagriyi yeniden gonderin; kisi silinmisse `not_found` doner.

## Test

```bash
php tests/run.php
```
