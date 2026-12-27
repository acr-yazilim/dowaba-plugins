# dowaba_assistant örnek uygulaması

```bash
flutter create --platforms=android,ios --org com.ornek .   # platform klasörleri depoda tutulmaz
flutter run --dart-define=TICKET_ENDPOINT=http://BILGISAYAR_IP:8787/dowaba-ticket
```

Bilet ucu için: `sdk/server/node/example-server.js`. Dowaba'da sitenin "hazır asistan ekranı" anahtarı açık olmalı.

## Xcode 27 notları (15.10.2026'da ölçüldü, Flutter 3.41.6)

1. `flutter create` iOS hedefini 13.0 yazar; Xcode 27 en az 15.0 ister. `ios/Podfile` içinde
   `platform :ios, '15.0'` yazın, `post_install` bloğuna şunu ekleyin ve Runner hedefinde
   `IPHONEOS_DEPLOYMENT_TARGET = 15.0` yapın:
   ```ruby
   target.build_configurations.each do |config|
     config.build_settings['IPHONEOS_DEPLOYMENT_TARGET'] = '15.0'
   end
   ```
2. `flutter build ios --simulator` bu sürüm çiftinde mimari denetiminde takılabilir
   ("does not contain architectures arm64 x86_64"). `flutter run -d <simülatör>` ya da şu komut çalışır:
   ```bash
   xcodebuild -workspace ios/Runner.xcworkspace -scheme Runner -sdk iphonesimulator \
     -destination 'generic/platform=iOS Simulator' ARCHS=arm64 ONLY_ACTIVE_ARCH=YES build
   ```
