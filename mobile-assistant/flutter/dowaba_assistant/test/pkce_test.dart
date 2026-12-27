import 'dart:convert';
import 'dart:io';
import 'dart:math';

import 'package:dowaba_assistant/dowaba_assistant.dart';
import 'package:flutter_test/flutter_test.dart';

void main() {
  test('RFC 7636 / ortak test vektörü: doğrulayıcıdan aynı özet', () {
    final vec = jsonDecode(File('../../server/test-vector.json').readAsStringSync()) as Map<String, dynamic>;
    final pkce = vec['pkce'] as Map<String, dynamic>;
    expect(Pkce.challengeFor(pkce['verifier'] as String), pkce['challenge']);
  });

  test('üretilen doğrulayıcı 43 karakter base64url, özet dolgusuz 43 karakter', () {
    final p = Pkce.generate();
    expect(p.verifier, matches(RegExp(r'^[A-Za-z0-9_-]{43}$')));
    expect(p.challenge, matches(RegExp(r'^[A-Za-z0-9_-]{43}$')));
    expect(p.challenge, Pkce.challengeFor(p.verifier));
  });

  test('her üretim farklı (güvenli rastgele)', () {
    final a = Pkce.generate();
    final b = Pkce.generate();
    expect(a.verifier, isNot(b.verifier));
  });

  test('sabit tohumla aynı sonuç (test için enjekte edilebilir)', () {
    expect(Pkce.generate(Random(1)).verifier, Pkce.generate(Random(1)).verifier);
  });
}
