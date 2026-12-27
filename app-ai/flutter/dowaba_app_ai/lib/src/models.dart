enum AppAiConnectionState {
  disconnected,
  connecting,
  connected,
  error,
}

enum AppAiCloseReason {
  normal,
  creditExhausted,
  maxDuration,
  limitExceeded,
  upstreamError,
  shutdown,
  unknown;

  static AppAiCloseReason fromCloseCode(int? code) => switch (code) {
        1000 => AppAiCloseReason.normal,
        4402 => AppAiCloseReason.creditExhausted,
        4408 => AppAiCloseReason.maxDuration,
        1008 || 1009 => AppAiCloseReason.limitExceeded,
        1011 => AppAiCloseReason.upstreamError,
        1012 => AppAiCloseReason.shutdown,
        _ => AppAiCloseReason.unknown,
      };
}

class AppAiBusinessSession {
  const AppAiBusinessSession({
    required this.siteId,
    required this.toolUrl,
    required this.toolToken,
    required this.tools,
    this.expiresAt,
  });

  final int siteId;
  final String toolUrl;
  final String toolToken;
  final List<String> tools;
  final DateTime? expiresAt;

  bool hasTool(String name) => tools.contains(name);

  factory AppAiBusinessSession.fromJson(Map<String, dynamic> json) {
    final rawTools = json['tools'];
    final toolList = rawTools is List
        ? rawTools.map((e) => e.toString()).where((e) => e.isNotEmpty).toList()
        : <String>[];

    final siteIdRaw = json['site_id'];
    final siteId = siteIdRaw is int
        ? siteIdRaw
        : int.tryParse(siteIdRaw?.toString() ?? '') ?? 0;

    return AppAiBusinessSession(
      siteId: siteId,
      toolUrl: (json['tool_url'] ?? '').toString(),
      toolToken: (json['tool_token'] ?? '').toString(),
      tools: List.unmodifiable(toolList),
      expiresAt: json['expires_at'] != null
          ? DateTime.tryParse(json['expires_at'].toString())
          : null,
    );
  }
}

class AppAiSessionToken {
  const AppAiSessionToken({
    required this.token,
    required this.wsUrl,
    required this.provider,
    required this.model,
    required this.voiceId,
    required this.keySource,
    required this.maxDurationSeconds,
    this.transport,
    this.expiresAt,
    this.business,
  });

  final String token;
  final String wsUrl;
  final String provider;
  final String model;
  final String voiceId;
  final String keySource;
  final int maxDurationSeconds;
  final String? transport;
  final DateTime? expiresAt;
  final AppAiBusinessSession? business;

  bool get isGateway => transport == 'gateway';
  bool get hasBusiness =>
      business != null &&
      business!.toolUrl.isNotEmpty &&
      business!.toolToken.isNotEmpty;

  factory AppAiSessionToken.fromJson(Map<String, dynamic> json) {
    final token = (json['token'] ?? '').toString();
    final wsUrl = (json['ws_url'] ?? '').toString();
    if (token.isEmpty || wsUrl.isEmpty) {
      throw const FormatException('token and ws_url are required.');
    }

    final rawMax = json['max_duration_seconds'];
    final maxDuration = rawMax is int
        ? rawMax
        : int.tryParse(rawMax?.toString() ?? '') ?? 300;

    final rawBusiness = json['business'];
    AppAiBusinessSession? business;
    if (rawBusiness is Map<String, dynamic>) {
      business = AppAiBusinessSession.fromJson(rawBusiness);
    } else if (rawBusiness is Map) {
      business = AppAiBusinessSession.fromJson(
        Map<String, dynamic>.from(rawBusiness),
      );
    }

    return AppAiSessionToken(
      token: token,
      wsUrl: wsUrl,
      provider: (json['provider'] ?? 'gemini').toString(),
      model: (json['model'] ?? '').toString(),
      voiceId: (json['voice_id'] ?? '').toString(),
      keySource: (json['key_source'] ?? 'platform').toString(),
      maxDurationSeconds: maxDuration > 0 ? maxDuration : 300,
      transport: json['transport']?.toString(),
      expiresAt: json['expires_at'] != null
          ? DateTime.tryParse(json['expires_at'].toString())
          : null,
      business: business,
    );
  }
}

class AppAiTranscriptEvent {
  const AppAiTranscriptEvent({
    required this.speaker,
    required this.text,
  });

  /// 'user' or 'assistant'
  final String speaker;
  final String text;
}

class AppAiToolCall {
  const AppAiToolCall({
    required this.id,
    required this.name,
    required this.args,
  });

  final String? id;
  final String name;
  final Map<String, dynamic> args;
}
