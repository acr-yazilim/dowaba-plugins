import 'dart:convert';
import 'dart:math';

import 'package:crypto/crypto.dart';

/// PKCE (RFC 7636, S256) doğrulayıcısı ve özeti.
///
/// Doğrulayıcı uygulamanın belleğinde kalır ve açılış adresinin `#v=` parçasında sayfaya gider
/// (parça sunucuya ve günlüklere hiç gitmez). Özet ([challenge]) sunucunuz üzerinden bilete bağlanır.
/// Sızan bir açılış adresi doğrulayıcı olmadan açılmaz. Sözleşme: mobil-kit.md § 3-4.
class Pkce {
  Pkce._(this.verifier, this.challenge);

  /// 43 karakter, base64url (32 rastgele bayt).
  final String verifier;

  /// base64url(SHA-256(verifier)), dolgusuz, 43 karakter.
  final String challenge;

  factory Pkce.generate([Random? random]) {
    final rnd = random ?? Random.secure();
    final bytes = List<int>.generate(32, (_) => rnd.nextInt(256));
    final verifier = _b64url(bytes);
    return Pkce._(verifier, challengeFor(verifier));
  }

  static String challengeFor(String verifier) => _b64url(sha256.convert(ascii.encode(verifier)).bytes);

  static String _b64url(List<int> bytes) => base64Url.encode(bytes).replaceAll('=', '');
}
