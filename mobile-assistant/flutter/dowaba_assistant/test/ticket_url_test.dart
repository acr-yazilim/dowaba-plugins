import 'package:dowaba_assistant/dowaba_assistant.dart';
import 'package:flutter_test/flutter_test.dart';

void main() {
  final bilet = 'A' * 43;
  final iyi = 'https://dowaba.com/asistan-ekrani/$bilet';

  test('beklenen biçim kabul edilir', () {
    expect(TicketUrl.parse(iyi), isNotNull);
    expect(TicketUrl.parse('  $iyi  '), isNotNull);
    expect(TicketUrl.parse('https://dowaba.com:443/asistan-ekrani/$bilet'), isNotNull);
  });

  test('başka adresler reddedilir', () {
    for (final kotu in [
      'http://dowaba.com/asistan-ekrani/$bilet',
      'https://evil.com/asistan-ekrani/$bilet',
      'https://x.dowaba.com/asistan-ekrani/$bilet',
      'https://dowaba.com.evil.com/asistan-ekrani/$bilet',
      'https://user@dowaba.com/asistan-ekrani/$bilet',
      'https://dowaba.com:8443/asistan-ekrani/$bilet',
      '$iyi?x=1',
      '$iyi#v=abc',
      'https://dowaba.com/asistan-ekrani/kisa',
      'https://dowaba.com/asistan-ekrani/${'!' * 43}',
      'https://dowaba.com/baska/$bilet',
      'javascript:alert(1)',
      '',
    ]) {
      expect(TicketUrl.parse(kotu), isNull, reason: kotu);
    }
  });

  test('özel ana makine (test ortamı)', () {
    expect(TicketUrl.parse('https://test.dowaba.com/asistan-ekrani/$bilet', host: 'test.dowaba.com'), isNotNull);
    expect(TicketUrl.parse(iyi, host: 'test.dowaba.com'), isNull);
  });

  test('web görünümünde kalan gezinme', () {
    expect(TicketUrl.staysInside(Uri.parse('https://dowaba.com/asistan-ekrani')), isTrue);
    expect(TicketUrl.staysInside(Uri.parse(iyi)), isTrue);
    expect(TicketUrl.staysInside(Uri.parse('https://dowaba.com/admin')), isFalse);
    expect(TicketUrl.staysInside(Uri.parse('https://dowaba.com/asistan-ekranix')), isFalse);
    expect(TicketUrl.staysInside(Uri.parse('http://dowaba.com/asistan-ekrani')), isFalse);
    expect(TicketUrl.staysInside(Uri.parse('https://ornek.com/asistan-ekrani')), isFalse);
  });
}
