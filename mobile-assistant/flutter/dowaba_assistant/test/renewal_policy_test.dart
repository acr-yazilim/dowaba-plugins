import 'package:dowaba_assistant/src/renewal_policy.dart';
import 'package:flutter_test/flutter_test.dart';

void main() {
  test('pencerede en çok N yenileme, pencere geçince yeniden izin', () {
    var now = DateTime(2026, 10, 15, 12);
    final p = RenewalPolicy(maxRenewals: 3, clock: () => now);
    expect([p.tryRenew(), p.tryRenew(), p.tryRenew()], [true, true, true]);
    expect(p.tryRenew(), isFalse);
    now = now.add(const Duration(seconds: 61));
    expect(p.tryRenew(), isTrue);
  });

  test('reset sayacı sıfırlar', () {
    final p = RenewalPolicy(maxRenewals: 1);
    expect(p.tryRenew(), isTrue);
    expect(p.tryRenew(), isFalse);
    p.reset();
    expect(p.tryRenew(), isTrue);
  });
}
