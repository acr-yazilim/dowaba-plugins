import 'package:dowaba_assistant/dowaba_assistant.dart';
import 'package:flutter_test/flutter_test.dart';

void main() {
  test('bilinen olaylar ayrıştırılır', () {
    expect(DowabaAssistantEvent.parse('{"type":"ready"}')!.type, 'ready');
    final e = DowabaAssistantEvent.parse('{"type":"session_expired","code":"ticket_used"}')!;
    expect(e.type, 'session_expired');
    expect(e.code, 'ticket_used');
    final u = DowabaAssistantEvent.parse('{"type":"open_url","url":"https://ornek.com/a"}')!;
    expect(u.url.toString(), 'https://ornek.com/a');
  });

  test('bozuk, bilinmeyen ya da tehlikeli ileti yok sayılır', () {
    for (final m in [
      'metin',
      '[]',
      '{}',
      '{"type":1}',
      '{"type":"bilinmeyen"}',
      '{"type":"open_url"}',
      '{"type":"open_url","url":"javascript:alert(1)"}',
      '{"type":"open_url","url":"file:///etc/passwd"}',
    ]) {
      expect(DowabaAssistantEvent.parse(m), isNull, reason: m);
    }
  });
}
