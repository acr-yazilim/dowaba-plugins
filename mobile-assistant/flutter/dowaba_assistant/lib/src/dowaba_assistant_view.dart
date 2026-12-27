import 'dart:async';

import 'package:flutter/foundation.dart';
import 'package:flutter/material.dart';
import 'package:url_launcher/url_launcher.dart';
import 'package:webview_flutter/webview_flutter.dart';

import 'bridge_event.dart';
import 'pkce.dart';
import 'renewal_policy.dart';
import 'ticket_url.dart';

/// Sunucunuzdan açılış adresi isteyen fonksiyon. [codeChallenge] değerini sunucunuza gönderin;
/// sunucunuz onu Dowaba bilet isteğine `code_challenge` olarak ekler ve dönen `url`'yi verir.
typedef DowabaTicketProvider = Future<String> Function(String codeChallenge);

/// Kalıcı hata. [code]: `ticket_provider_failed`, `invalid_ticket_url`, `timeout`, `network`,
/// `session_expired`, `page_error`, `unsupported_platform`.
class DowabaAssistantError {
  const DowabaAssistantError(this.code, [this.detail]);
  final String code;
  final Object? detail;

  @override
  String toString() => 'DowabaAssistantError($code)';
}

/// Ekranı dışarıdan yönetmek için: yeniden aç ve çıkış.
class DowabaAssistantController {
  _DowabaAssistantState? _state;

  /// Yeni bilet alıp ekranı baştan açar.
  Future<void> reload() async => _state?._open(resetRenewals: true);

  /// Barındırılan oturumu kapatır. Kullanıcı uygulamanızdan çıkış yaptığında çağırın; sunucunuzda da
  /// `revokeSessions` (kitaplık) ile kullanıcının bütün oturumlarını kapatın.
  Future<void> logout() async => _state?._logout();
}

/// Dowaba asistanını uygulamanızın içinde tam ekran açar (mobil-kit.md).
///
/// ```dart
/// DowabaAssistant(
///   ticketProvider: (challenge) => myApi.dowabaTicket(challenge), // sunucunuz { url } döner
/// )
/// ```
/// Sekmeler arasında durum korunur (AutomaticKeepAlive). Web derlemesinde desteklenmez; web
/// uygulamaları Dowaba widget gömme yolunu kullanır.
class DowabaAssistant extends StatefulWidget {
  const DowabaAssistant({
    super.key,
    required this.ticketProvider,
    this.host = 'dowaba.com',
    this.controller,
    this.loadingBuilder,
    this.errorBuilder,
    this.onEvent,
    this.onOpenUrl,
    this.maxRenewals = 3,
    this.ticketTimeout = const Duration(seconds: 20),
    this.readyTimeout = const Duration(seconds: 20),
    this.backgroundColor = const Color(0xFF18181B),
  });

  final DowabaTicketProvider ticketProvider;

  /// Barındırılan ekranın ana makinesi. Yalnız bu adresten gelen bilet açılır.
  final String host;
  final DowabaAssistantController? controller;
  final WidgetBuilder? loadingBuilder;
  final Widget Function(BuildContext context, DowabaAssistantError error, VoidCallback retry)? errorBuilder;

  /// Sayfadan gelen her olay (ready, session_expired, open_url, error).
  final void Function(DowabaAssistantEvent event)? onEvent;

  /// Dış bağlantıyı siz açmak isterseniz. Verilmezse sistem tarayıcısında açılır.
  final Future<void> Function(Uri url)? onOpenUrl;

  /// 60 saniyede en çok kaç kez kendiliğinden yeni bilet alınır.
  final int maxRenewals;
  final Duration ticketTimeout;
  final Duration readyTimeout;
  final Color backgroundColor;

  @override
  State<DowabaAssistant> createState() => _DowabaAssistantState();
}

enum _Phase { loading, ready, error }

class _DowabaAssistantState extends State<DowabaAssistant> with AutomaticKeepAliveClientMixin {
  WebViewController? _web;
  late RenewalPolicy _renewals;
  _Phase _phase = _Phase.loading;
  DowabaAssistantError? _error;
  Timer? _readyTimer;
  int _generation = 0;

  @override
  bool get wantKeepAlive => true;

  @override
  void initState() {
    super.initState();
    _renewals = RenewalPolicy(maxRenewals: widget.maxRenewals);
    widget.controller?._state = this;
    if (kIsWeb) {
      _phase = _Phase.error;
      _error = const DowabaAssistantError('unsupported_platform');
      return;
    }
    _web = _buildController();
    _open();
  }

  @override
  void didUpdateWidget(covariant DowabaAssistant oldWidget) {
    super.didUpdateWidget(oldWidget);
    if (oldWidget.controller != widget.controller) {
      oldWidget.controller?._state = null;
      widget.controller?._state = this;
    }
  }

  @override
  void dispose() {
    _readyTimer?.cancel();
    if (widget.controller?._state == this) widget.controller?._state = null;
    super.dispose();
  }

  WebViewController _buildController() {
    return WebViewController()
      ..setJavaScriptMode(JavaScriptMode.unrestricted)
      ..setBackgroundColor(widget.backgroundColor)
      ..addJavaScriptChannel('DowabaKit', onMessageReceived: (message) => _onBridge(message.message))
      ..setNavigationDelegate(NavigationDelegate(
        onNavigationRequest: (request) {
          final uri = Uri.tryParse(request.url);
          if (uri == null) return NavigationDecision.prevent;
          if (uri.scheme == 'about') return NavigationDecision.navigate;
          if (TicketUrl.staysInside(uri, host: widget.host)) return NavigationDecision.navigate;
          // Dış bağlantı: web görünümünde açılmaz.
          if (uri.scheme == 'https' || uri.scheme == 'http' || uri.scheme == 'mailto' || uri.scheme == 'tel') {
            _openExternal(uri);
          }
          return NavigationDecision.prevent;
        },
        onWebResourceError: (error) {
          if (error.isForMainFrame ?? true) _fail(DowabaAssistantError('network', error.description));
        },
      ));
  }

  Future<void> _open({bool resetRenewals = false}) async {
    if (_web == null) return;
    if (resetRenewals) _renewals.reset();
    final generation = ++_generation;
    _readyTimer?.cancel();
    if (mounted) {
      setState(() {
        _phase = _Phase.loading;
        _error = null;
      });
    }

    final pkce = Pkce.generate();
    String raw;
    try {
      raw = await widget.ticketProvider(pkce.challenge).timeout(widget.ticketTimeout);
    } on TimeoutException catch (e) {
      if (generation == _generation) _fail(DowabaAssistantError('timeout', e));
      return;
    } catch (e) {
      if (generation == _generation) _fail(DowabaAssistantError('ticket_provider_failed', e));
      return;
    }
    if (generation != _generation || !mounted) return;

    final url = TicketUrl.parse(raw, host: widget.host);
    if (url == null) {
      _fail(const DowabaAssistantError('invalid_ticket_url'));
      return;
    }

    // Doğrulayıcı adresin parçasında: sunucuya gitmez, sayfa onu POST gövdesine koyup adresten siler.
    await _web!.loadRequest(url.replace(fragment: 'v=${pkce.verifier}'));
    _readyTimer = Timer(widget.readyTimeout, () {
      if (mounted && generation == _generation && _phase == _Phase.loading) setState(() => _phase = _Phase.ready);
    });
  }

  void _onBridge(String message) {
    final event = DowabaAssistantEvent.parse(message);
    if (event == null || !mounted) return;
    widget.onEvent?.call(event);
    switch (event.type) {
      case 'ready':
        _readyTimer?.cancel();
        setState(() => _phase = _Phase.ready);
      case 'session_expired':
        if (_renewals.tryRenew()) {
          _open();
        } else {
          _fail(const DowabaAssistantError('session_expired'));
        }
      case 'open_url':
        _openExternal(event.url!);
      case 'error':
        _fail(DowabaAssistantError('page_error', event.code));
    }
  }

  Future<void> _openExternal(Uri uri) async {
    if (widget.onOpenUrl != null) {
      await widget.onOpenUrl!(uri);
      return;
    }
    await launchUrl(uri, mode: LaunchMode.externalApplication);
  }

  void _fail(DowabaAssistantError error) {
    _readyTimer?.cancel();
    if (!mounted) return;
    setState(() {
      _phase = _Phase.error;
      _error = error;
    });
  }

  Future<void> _logout() async {
    _generation++;
    _readyTimer?.cancel();
    final web = _web;
    if (web == null) return;
    try {
      await web.runJavaScript(
        "fetch('/asistan-ekrani/cikis',{method:'POST',credentials:'same-origin',"
        "headers:{'X-Requested-With':'XMLHttpRequest'}}).catch(function(){})",
      );
    } catch (_) {
      // Sayfa yüklü değilse sunucu tarafı iptal (revokeSessions) yeterlidir.
    }
    await web.loadRequest(Uri.parse('about:blank'));
  }

  @override
  Widget build(BuildContext context) {
    super.build(context);
    if (_phase == _Phase.error) {
      final error = _error ?? const DowabaAssistantError('page_error');
      void retry() => _open(resetRenewals: true);
      return widget.errorBuilder?.call(context, error, retry) ?? _DefaultError(error: error, onRetry: kIsWeb ? null : retry);
    }
    return Stack(
      fit: StackFit.expand,
      children: [
        if (_web != null) WebViewWidget(controller: _web!),
        if (_phase == _Phase.loading)
          widget.loadingBuilder?.call(context) ??
              ColoredBox(color: widget.backgroundColor, child: const Center(child: CircularProgressIndicator())),
      ],
    );
  }
}

class _DefaultError extends StatelessWidget {
  const _DefaultError({required this.error, this.onRetry});
  final DowabaAssistantError error;
  final VoidCallback? onRetry;

  @override
  Widget build(BuildContext context) {
    return Center(
      child: Padding(
        padding: const EdgeInsets.all(24),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            const Icon(Icons.chat_bubble_outline, size: 40),
            const SizedBox(height: 12),
            Text('Asistan açılamadı (${error.code}).', textAlign: TextAlign.center),
            if (onRetry != null) ...[
              const SizedBox(height: 12),
              FilledButton(onPressed: onRetry, child: const Text('Yeniden dene')),
            ],
          ],
        ),
      ),
    );
  }
}
