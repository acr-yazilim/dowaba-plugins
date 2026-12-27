/// Sunucunuzdan dönen açılış adresinin denetimi (mobil-kit.md § 4-5).
///
/// Yalnız beklenen biçim kabul edilir: `https://<host>/asistan-ekrani/<43 karakter bilet>`,
/// kullanıcı bilgisi, port, sorgu ve parça yok. Başka bir adres web görünümünde açılmaz.
class TicketUrl {
  static final RegExp _path = RegExp(r'^/asistan-ekrani/[A-Za-z0-9_-]{43}$');

  /// Geçerliyse ayrıştırılmış adres, değilse null.
  static Uri? parse(String value, {String host = 'dowaba.com'}) {
    final uri = Uri.tryParse(value.trim());
    if (uri == null) return null;
    if (uri.scheme != 'https' || uri.host != host.toLowerCase() || uri.userInfo.isNotEmpty) return null;
    if (uri.hasPort && uri.port != 443) return null;
    if (uri.hasQuery || uri.hasFragment || !_path.hasMatch(uri.path)) return null;
    return uri;
  }

  /// Web görünümünün içinde kalabilecek gezinme: aynı ana makine, `/asistan-ekrani` altı.
  static bool staysInside(Uri uri, {String host = 'dowaba.com'}) {
    return uri.scheme == 'https' &&
        uri.host == host.toLowerCase() &&
        (uri.path == '/asistan-ekrani' || uri.path.startsWith('/asistan-ekrani/'));
  }
}
