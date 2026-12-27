import 'dart:convert';

/// Barındırılan ekranın uygulamaya gönderdiği olay (mobil-kit.md § 6).
/// Kanal: JavaScript kanalı `DowabaKit`; ileti JSON metnidir.
class DowabaAssistantEvent {
  const DowabaAssistantEvent(this.type, {this.code, this.url});

  /// `ready`, `session_expired`, `open_url`, `error`.
  final String type;
  final String? code;
  final Uri? url;

  static const known = {'ready', 'session_expired', 'open_url', 'error'};

  /// Bozuk ya da bilinmeyen ileti null döner (yok sayılır).
  static DowabaAssistantEvent? parse(String message) {
    Object? data;
    try {
      data = jsonDecode(message);
    } catch (_) {
      return null;
    }
    if (data is! Map || data['type'] is! String || !known.contains(data['type'])) return null;
    final type = data['type'] as String;
    final code = data['code'] is String ? data['code'] as String : null;
    Uri? url;
    if (type == 'open_url') {
      url = data['url'] is String ? Uri.tryParse(data['url'] as String) : null;
      if (url == null || (url.scheme != 'https' && url.scheme != 'http')) return null;
    }
    return DowabaAssistantEvent(type, code: code, url: url);
  }

  @override
  String toString() => 'DowabaAssistantEvent($type${code != null ? ', $code' : ''})';
}
