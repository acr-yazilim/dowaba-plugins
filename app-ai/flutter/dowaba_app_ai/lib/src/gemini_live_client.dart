import 'dart:async';
import 'dart:convert';
import 'dart:io';
import 'dart:typed_data';

import 'business_tool_client.dart';
import 'models.dart';

typedef AppAiLocalToolHandler = Future<Map<String, dynamic>> Function(
  AppAiToolCall call,
);

typedef AppAiSocketConnector = Future<AppAiSocket> Function(Uri uri);

abstract class AppAiSocket {
  Stream<dynamic> get stream;
  int? get closeCode;
  String? get closeReason;
  void add(String data);
  Future<void> close([int? code, String? reason]);
}

class _IoAppAiSocket implements AppAiSocket {
  _IoAppAiSocket(this._socket);

  final WebSocket _socket;

  @override
  Stream<dynamic> get stream => _socket;

  @override
  int? get closeCode => _socket.closeCode;

  @override
  String? get closeReason => _socket.closeReason;

  @override
  void add(String data) => _socket.add(data);

  @override
  Future<void> close([int? code, String? reason]) => _socket.close(code, reason);
}

/// Zero-dependency Gemini Live WebSocket client for DoWaba App AI.
///
/// Works identically for direct Gemini connections and DoWaba Voice Gateway
/// sessions (`transport: "gateway"`). Automatically routes `business.tools`
/// to `AppAiBusinessToolClient` and all other tools to `onLocalToolCall`.
class DowabaGeminiLiveClient {
  DowabaGeminiLiveClient({
    AppAiBusinessToolClient? businessToolClient,
    AppAiSocketConnector? socketConnector,
    this.onAudioReceived,
    this.onTranscript,
    this.onInterrupted,
    this.onTurnComplete,
    this.onStateChanged,
    this.onClosed,
    this.onLocalToolCall,
    this.onError,
  })  : _businessToolClient = businessToolClient ?? AppAiBusinessToolClient(),
        _socketConnector = socketConnector ?? _defaultConnect;

  final AppAiBusinessToolClient _businessToolClient;
  final AppAiSocketConnector _socketConnector;

  final void Function(Uint8List pcm24k)? onAudioReceived;
  final void Function(AppAiTranscriptEvent event)? onTranscript;
  final void Function()? onInterrupted;
  final void Function()? onTurnComplete;
  final void Function(AppAiConnectionState state)? onStateChanged;
  final void Function(AppAiCloseReason reason, int? code, String? message)?
      onClosed;
  final AppAiLocalToolHandler? onLocalToolCall;
  final void Function(String sanitizedMessage)? onError;

  AppAiSocket? _socket;
  StreamSubscription<dynamic>? _subscription;
  AppAiSessionToken? _session;
  AppAiConnectionState _state = AppAiConnectionState.disconnected;
  bool _manualClose = false;
  int _generation = 0;
  final Set<String> _cancelledToolCallIds = <String>{};

  AppAiConnectionState get state => _state;
  AppAiSessionToken? get session => _session;

  /// Masks `access_token`, `token`, and `key` query values for safe logging.
  static String maskWsUrl(String rawUrl) {
    final uri = Uri.tryParse(rawUrl);
    if (uri == null) return rawUrl.split('?').first;
    if (!uri.hasQuery) return uri.toString();
    final masked = <String, String>{};
    uri.queryParameters.forEach((k, v) {
      final lk = k.toLowerCase();
      masked[k] = (lk.contains('token') || lk.contains('key')) ? '***' : v;
    });
    return uri.replace(queryParameters: masked).toString();
  }

  /// Appends `access_token` while preserving existing query parameters.
  static Uri buildSocketUri(AppAiSessionToken session) {
    final base = Uri.parse(session.wsUrl.trim());
    final params = Map<String, String>.from(base.queryParameters);
    params['access_token'] = session.token;
    return base.replace(queryParameters: params);
  }

  Future<void> connect(AppAiSessionToken session) async {
    final gen = ++_generation;
    await _closeSocketOnly();

    _session = session;
    _manualClose = false;
    _cancelledToolCallIds.clear();
    _setState(AppAiConnectionState.connecting);

    final uri = buildSocketUri(session);
    try {
      final socket = await _socketConnector(uri);
      if (gen != _generation || _manualClose) {
        await socket.close(1000, 'cancelled');
        return;
      }

      _socket = socket;
      _subscription = socket.stream.listen(
        (dynamic message) {
          if (gen != _generation) return;
          unawaited(_handleFrame(message));
        },
        onError: (Object err) {
          if (gen != _generation) return;
          _setState(AppAiConnectionState.error);
          onError?.call(_sanitize(err.toString(), session));
        },
        onDone: () {
          if (gen != _generation) return;
          final code = socket.closeCode;
          final reasonText = socket.closeReason;
          final reason = _manualClose
              ? AppAiCloseReason.normal
              : AppAiCloseReason.fromCloseCode(code);
          _subscription = null;
          _socket = null;
          _setState(AppAiConnectionState.disconnected);
          onClosed?.call(reason, code, reasonText);
        },
        cancelOnError: false,
      );

      // Minimal setup: never send systemInstruction/tools from device because
      // server-locked ephemeral tokens ignore client setup overrides.
      if (session.model.isNotEmpty) {
        final modelName = session.model.startsWith('models/')
            ? session.model
            : 'models/${session.model}';
        socket.add(jsonEncode({
          'setup': {'model': modelName},
        }));
      }

      _setState(AppAiConnectionState.connected);
    } catch (err) {
      if (gen != _generation) return;
      _setState(AppAiConnectionState.error);
      onError?.call(_sanitize(err.toString(), session));
      rethrow;
    }
  }

  /// Sends a 16 kHz mono PCM16 microphone chunk to Gemini Live.
  void sendPcm16kAudio(Uint8List pcm16k) {
    final socket = _socket;
    if (socket == null) return;
    socket.add(jsonEncode({
      'realtimeInput': {
        'mediaChunks': [
          {
            'mimeType': 'audio/pcm;rate=16000',
            'data': base64Encode(pcm16k),
          },
        ],
      },
    }));
  }

  /// Sends a plain text turn from the user.
  void sendText(String text) {
    final socket = _socket;
    if (socket == null || text.isEmpty) return;
    socket.add(jsonEncode({
      'clientContent': {
        'turns': [
          {
            'role': 'user',
            'parts': [
              {'text': text},
            ],
          },
        ],
        'turnComplete': true,
      },
    }));
  }

  Future<void> disconnect() async {
    _manualClose = true;
    ++_generation;
    await _closeSocketOnly();
    _setState(AppAiConnectionState.disconnected);
  }

  Future<void> _closeSocketOnly() async {
    final sub = _subscription;
    final sock = _socket;
    _subscription = null;
    _socket = null;
    await sub?.cancel();
    if (sock != null) {
      try {
        await sock.close(1000, 'client_closed');
      } catch (_) {}
    }
  }

  Future<void> _handleFrame(dynamic raw) async {
    String text;
    if (raw is String) {
      text = raw;
    } else if (raw is List<int>) {
      text = utf8.decode(raw, allowMalformed: true);
    } else {
      return;
    }

    Map<String, dynamic> data;
    try {
      final decoded = jsonDecode(text);
      if (decoded is! Map) return;
      data = Map<String, dynamic>.from(decoded);
    } catch (_) {
      return;
    }

    final cancellation = data['toolCallCancellation'];
    if (cancellation is Map && cancellation['ids'] is List) {
      for (final id in cancellation['ids'] as List) {
        if (id != null) _cancelledToolCallIds.add(id.toString());
      }
      return;
    }

    final toolCall = data['toolCall'];
    if (toolCall is Map && toolCall['functionCalls'] is List) {
      await _handleToolCalls(toolCall['functionCalls'] as List);
      return;
    }

    final serverContent = data['serverContent'];
    if (serverContent is Map) {
      if (serverContent['interrupted'] == true) {
        onInterrupted?.call();
      }

      final inputTx = serverContent['inputTranscription'];
      if (inputTx is Map && inputTx['text'] != null) {
        final t = inputTx['text'].toString();
        if (t.isNotEmpty) {
          onTranscript?.call(AppAiTranscriptEvent(speaker: 'user', text: t));
        }
      }

      final outputTx = serverContent['outputTranscription'];
      if (outputTx is Map && outputTx['text'] != null) {
        final t = outputTx['text'].toString();
        if (t.isNotEmpty) {
          onTranscript
              ?.call(AppAiTranscriptEvent(speaker: 'assistant', text: t));
        }
      }

      final modelTurn = serverContent['modelTurn'];
      if (modelTurn is Map && modelTurn['parts'] is List) {
        for (final part in modelTurn['parts'] as List) {
          if (part is! Map) continue;
          final inlineData = part['inlineData'];
          if (inlineData is Map && inlineData['data'] != null) {
            final mime = (inlineData['mimeType'] ?? '').toString().toLowerCase();
            if (mime.isEmpty || mime.startsWith('audio/')) {
              try {
                onAudioReceived?.call(base64Decode(inlineData['data'].toString()));
              } catch (_) {}
            }
          }
        }
      }

      if (serverContent['turnComplete'] == true) {
        onTurnComplete?.call();
      }
    }
  }

  Future<void> _handleToolCalls(List<dynamic> rawCalls) async {
    final session = _session;
    final socket = _socket;
    if (session == null || socket == null) return;

    final responses = <Map<String, dynamic>>[];

    for (final item in rawCalls) {
      if (item is! Map) continue;
      final id = item['id']?.toString();
      final name = (item['name'] ?? '').toString();
      if (name.isEmpty) continue;
      if (id != null && _cancelledToolCallIds.remove(id)) continue;

      final rawArgs = item['args'];
      final args = rawArgs is Map
          ? Map<String, dynamic>.from(rawArgs)
          : <String, dynamic>{};

      final call = AppAiToolCall(id: id, name: name, args: args);
      Map<String, dynamic> result;

      if (session.hasBusiness && session.business!.hasTool(name)) {
        result = await _businessToolClient.execute(session.business!, call);
      } else if (onLocalToolCall != null) {
        try {
          result = await onLocalToolCall!(call);
        } catch (_) {
          result = const {'ok': false, 'error': 'local_tool_failed'};
        }
      } else {
        result = const {'ok': false, 'error': 'tool_handler_missing'};
      }

      if (id != null && _cancelledToolCallIds.remove(id)) continue;

      responses.add({
        if (id != null) 'id': id,
        'name': name,
        'response': result,
      });
    }

    if (responses.isNotEmpty && _socket == socket) {
      socket.add(jsonEncode({
        'toolResponse': {'functionResponses': responses},
      }));
    }
  }

  void _setState(AppAiConnectionState next) {
    if (_state == next) return;
    _state = next;
    onStateChanged?.call(next);
  }

  static String _sanitize(String raw, AppAiSessionToken session) {
    var text = raw;
    if (session.token.isNotEmpty) {
      text = text.replaceAll(session.token, '***');
    }
    final toolToken = session.business?.toolToken ?? '';
    if (toolToken.isNotEmpty) {
      text = text.replaceAll(toolToken, '***');
    }
    return text.replaceAllMapped(
      RegExp(r'((?:access_token|token|api_?key|key)=)[^&\s]+',
          caseSensitive: false),
      (m) => '${m.group(1)}***',
    );
  }

  static Future<AppAiSocket> _defaultConnect(Uri uri) async {
    final socket = await WebSocket.connect(uri.toString());
    return _IoAppAiSocket(socket);
  }
}
