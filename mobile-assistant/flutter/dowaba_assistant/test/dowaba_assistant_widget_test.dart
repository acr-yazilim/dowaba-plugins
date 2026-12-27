// DowabaAssistant bileşeni — sahte WebView platformuyla uçtan uca davranış (mobil-kit.md § 6-7).
import 'dart:async';
import 'dart:convert';

import 'package:dowaba_assistant/dowaba_assistant.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:webview_flutter_platform_interface/webview_flutter_platform_interface.dart';

class _FakePlatform extends WebViewPlatform {
  _FakeController? controller;
  _FakeNavigation? navigation;

  @override
  PlatformWebViewController createPlatformWebViewController(PlatformWebViewControllerCreationParams params) =>
      controller = _FakeController(params);

  @override
  PlatformNavigationDelegate createPlatformNavigationDelegate(PlatformNavigationDelegateCreationParams params) =>
      navigation = _FakeNavigation(params);

  @override
  PlatformWebViewWidget createPlatformWebViewWidget(PlatformWebViewWidgetCreationParams params) => _FakeWidget(params);
}

class _FakeController extends PlatformWebViewController {
  _FakeController(super.params) : super.implementation();

  final List<Uri> loaded = [];
  final List<String> scripts = [];
  final Map<String, void Function(JavaScriptMessage)> channels = {};

  void post(Map<String, Object?> event) => channels['DowabaKit']!(JavaScriptMessage(message: jsonEncode(event)));

  @override
  Future<void> setJavaScriptMode(JavaScriptMode javaScriptMode) async {}
  @override
  Future<void> setBackgroundColor(Color color) async {}
  @override
  Future<void> addJavaScriptChannel(JavaScriptChannelParams params) async =>
      channels[params.name] = params.onMessageReceived;
  @override
  Future<void> setPlatformNavigationDelegate(PlatformNavigationDelegate handler) async {}
  @override
  Future<void> loadRequest(LoadRequestParams params) async => loaded.add(params.uri);
  @override
  Future<void> runJavaScript(String javaScript) async => scripts.add(javaScript);
}

class _FakeNavigation extends PlatformNavigationDelegate {
  _FakeNavigation(super.params) : super.implementation();

  FutureOr<NavigationDecision> Function(NavigationRequest)? onRequest;
  void Function(WebResourceError)? onError;

  @override
  Future<void> setOnNavigationRequest(NavigationRequestCallback onNavigationRequest) async =>
      onRequest = onNavigationRequest;
  @override
  Future<void> setOnWebResourceError(WebResourceErrorCallback onWebResourceError) async => onError = onWebResourceError;
  @override
  Future<void> setOnPageStarted(PageEventCallback onPageStarted) async {}
  @override
  Future<void> setOnPageFinished(PageEventCallback onPageFinished) async {}
  @override
  Future<void> setOnProgress(ProgressCallback onProgress) async {}
  @override
  Future<void> setOnUrlChange(UrlChangeCallback onUrlChange) async {}
  @override
  Future<void> setOnHttpAuthRequest(HttpAuthRequestCallback onHttpAuthRequest) async {}
  @override
  Future<void> setOnHttpError(HttpResponseErrorCallback onHttpError) async {}
}

class _FakeWidget extends PlatformWebViewWidget {
  _FakeWidget(super.params) : super.implementation();
  @override
  Widget build(BuildContext context) => const SizedBox.expand(key: Key('webview'));
}

final _bilet = 'B' * 43;
final _url = 'https://dowaba.com/asistan-ekrani/$_bilet';

void main() {
  late _FakePlatform platform;
  setUp(() {
    platform = _FakePlatform();
    WebViewPlatform.instance = platform;
  });

  Future<void> kur(WidgetTester tester, Widget child) async {
    await tester.pumpWidget(MaterialApp(home: Scaffold(body: child)));
    await tester.pump();
  }

  testWidgets('bilet istenir, adres #v= doğrulayıcısıyla açılır, ready yükleniyor ekranını kaldırır', (tester) async {
    final challenges = <String>[];
    final olaylar = <String>[];
    await kur(tester, DowabaAssistant(
      ticketProvider: (c) async {
        challenges.add(c);
        return _url;
      },
      onEvent: (e) => olaylar.add(e.type),
    ));

    expect(challenges, hasLength(1));
    final acilan = platform.controller!.loaded.single;
    expect(acilan.toString(), startsWith('$_url#v='));
    final verifier = acilan.fragment.substring(2);
    expect(Pkce.challengeFor(verifier), challenges.single, reason: 'doğrulayıcı sunucuya giden özetle eşleşmeli');
    expect(find.byType(CircularProgressIndicator), findsOneWidget);

    platform.controller!.post({'type': 'ready'});
    await tester.pump();
    expect(find.byType(CircularProgressIndicator), findsNothing);
    expect(olaylar, ['ready']);
  });

  testWidgets('session_expired yeni bilet alır; 60 sn içinde 3 kezden sonra hata', (tester) async {
    var cagri = 0;
    await kur(tester, DowabaAssistant(ticketProvider: (_) async {
      cagri++;
      return _url;
    }));
    for (var i = 0; i < 3; i++) {
      platform.controller!.post({'type': 'session_expired'});
      await tester.pump();
    }
    expect(cagri, 4);
    expect(platform.controller!.loaded, hasLength(4));

    platform.controller!.post({'type': 'session_expired'});
    await tester.pump();
    expect(cagri, 4, reason: 'döngü sınırı');
    expect(find.textContaining('session_expired'), findsOneWidget);

    await tester.tap(find.text('Yeniden dene'));
    await tester.pump();
    expect(cagri, 5, reason: 'el ile yeniden deneme sınırı sıfırlar');
  });

  testWidgets('beklenmeyen adres açılmaz', (tester) async {
    DowabaAssistantError? hata;
    await kur(tester, DowabaAssistant(
      ticketProvider: (_) async => 'https://evil.example/asistan-ekrani/$_bilet',
      errorBuilder: (context, error, retry) {
        hata = error;
        return const Text('hata');
      },
    ));
    expect(platform.controller!.loaded, isEmpty);
    expect(hata?.code, 'invalid_ticket_url');
  });

  testWidgets('bilet sağlayıcı hatası + yeniden dene', (tester) async {
    var cagri = 0;
    await kur(tester, DowabaAssistant(ticketProvider: (_) async {
      cagri++;
      if (cagri == 1) throw StateError('sunucu kapalı');
      return _url;
    }));
    expect(find.textContaining('ticket_provider_failed'), findsOneWidget);
    await tester.tap(find.text('Yeniden dene'));
    await tester.pump();
    expect(cagri, 2);
    expect(platform.controller!.loaded, hasLength(1));
  });

  testWidgets('gezinme: içeride kalır, dış adres uygulamaya gider; open_url olayı da öyle', (tester) async {
    final disari = <Uri>[];
    await kur(tester, DowabaAssistant(
      ticketProvider: (_) async => _url,
      onOpenUrl: (u) async => disari.add(u),
    ));
    final nav = platform.navigation!.onRequest!;
    expect(await nav(const NavigationRequest(url: 'https://dowaba.com/asistan-ekrani', isMainFrame: true)),
        NavigationDecision.navigate);
    expect(await nav(const NavigationRequest(url: 'https://ornek.com/x', isMainFrame: true)), NavigationDecision.prevent);
    expect(await nav(const NavigationRequest(url: 'https://dowaba.com/admin', isMainFrame: true)), NavigationDecision.prevent);

    platform.controller!.post({'type': 'open_url', 'url': 'https://ornek.com/y'});
    await tester.pump();
    expect(disari.map((u) => u.toString()), ['https://ornek.com/x', 'https://dowaba.com/admin', 'https://ornek.com/y']);
  });

  testWidgets('ana çerçeve hatası hata ekranı gösterir, alt kaynak hatası göstermez', (tester) async {
    await kur(tester, DowabaAssistant(ticketProvider: (_) async => _url));
    platform.navigation!.onError!(const WebResourceError(errorCode: -1, description: 'img', isForMainFrame: false));
    await tester.pump();
    expect(find.textContaining('network'), findsNothing);
    platform.navigation!.onError!(const WebResourceError(errorCode: -2, description: 'offline', isForMainFrame: true));
    await tester.pump();
    expect(find.textContaining('network'), findsOneWidget);
  });

  testWidgets('çıkış: sayfada cikis çağrılır, boş sayfa yüklenir; reload yeni bilet alır', (tester) async {
    var cagri = 0;
    final controller = DowabaAssistantController();
    await kur(tester, DowabaAssistant(
      controller: controller,
      ticketProvider: (_) async {
        cagri++;
        return _url;
      },
    ));
    await controller.logout();
    expect(platform.controller!.scripts.single, contains("/asistan-ekrani/cikis"));
    expect(platform.controller!.loaded.last.toString(), 'about:blank');

    await controller.reload();
    await tester.pump();
    expect(cagri, 2);
  });

  testWidgets('bilinmeyen köprü iletisi yok sayılır', (tester) async {
    final olaylar = <String>[];
    await kur(tester, DowabaAssistant(ticketProvider: (_) async => _url, onEvent: (e) => olaylar.add(e.type)));
    platform.controller!.channels['DowabaKit']!(const JavaScriptMessage(message: 'bozuk'));
    platform.controller!.post({'type': 'bilinmeyen'});
    await tester.pump();
    expect(olaylar, isEmpty);
    expect(find.byType(CircularProgressIndicator), findsOneWidget);
  });
}
