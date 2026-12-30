# Changelog

PHP, Node.js ve Python sunucu paketleri ayni surum numarasini tasir. Bicim: [Keep a Changelog](https://keepachangelog.com/), [SemVer](https://semver.org/).

## [0.2.0] - 2026-12-31

### Added
- Kisiyi kalici olarak silme: PHP ve Node.js `deleteUser`, Python `delete_user` (`DELETE /api/v1/app-ai/users/{id}`). Ikinci parametre kalan kredinin yanmasini onaylar; varsayilani kapalidir.
- Gecersiz kisi numarasi istek gonderilmeden reddedilir: API bilinmeyen numaraya da "silinmis" anlamina gelen `404 not_found` yanitini verir.
- `test-vector.json`: govdesiz ve govdeli `DELETE` imza vektorleri.

### Fixed
- Node.js ve Python: yanit okunurken baglanti koparsa artik `transport_error` kodlu paket hatasi doner.

## [0.1.0]

- Ilk surum.
