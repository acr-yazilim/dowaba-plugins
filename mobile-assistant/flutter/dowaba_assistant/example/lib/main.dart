// Dowaba Mobil Entegrasyon Kiti — örnek uygulama.
//
// Uygulama, KENDİ sunucunuzdaki bir uçtan açılış adresi ister. Sunucu, Dowaba sunucu
// kitaplığıyla bileti üretir (bkz. sdk/server/node/example-server.js). Uygulama hiçbir sır taşımaz.
//
// Çalıştırma:
//   flutter create --platforms=android,ios .
//   flutter run --dart-define=TICKET_ENDPOINT=https://sunucunuz.example/dowaba-ticket
import 'dart:convert';

import 'package:dowaba_assistant/dowaba_assistant.dart';
import 'package:flutter/material.dart';
import 'package:http/http.dart' as http;

const ticketEndpoint = String.fromEnvironment('TICKET_ENDPOINT');

void main() => runApp(const OrnekUygulama());

class OrnekUygulama extends StatelessWidget {
  const OrnekUygulama({super.key});

  @override
  Widget build(BuildContext context) => MaterialApp(
        title: 'Dowaba Asistan Örneği',
        theme: ThemeData(colorSchemeSeed: const Color(0xFF667EEA), useMaterial3: true),
        home: const AnaSayfa(),
      );
}

class AnaSayfa extends StatefulWidget {
  const AnaSayfa({super.key});

  @override
  State<AnaSayfa> createState() => _AnaSayfaState();
}

class _AnaSayfaState extends State<AnaSayfa> {
  int _sekme = 0;
  final _asistan = DowabaAssistantController();

  /// Sunucunuz: POST {code_challenge} → { "url": "https://dowaba.com/asistan-ekrani/..." }.
  /// Gerçek uygulamada isteğe kendi oturum anahtarınızı (Authorization) ekleyin; sunucu kullanıcıyı ondan tanır.
  Future<String> _bilet(String codeChallenge) async {
    if (ticketEndpoint.isEmpty) {
      throw StateError('TICKET_ENDPOINT verilmedi (--dart-define).');
    }
    final res = await http.post(
      Uri.parse(ticketEndpoint),
      headers: {'Content-Type': 'application/json'},
      body: jsonEncode({'code_challenge': codeChallenge}),
    );
    if (res.statusCode != 200) throw StateError('Sunucu ${res.statusCode} döndü.');
    return (jsonDecode(res.body) as Map<String, dynamic>)['url'] as String;
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(
        title: Text(_sekme == 0 ? 'Ana sayfa' : 'Asistan'),
        actions: [
          if (_sekme == 1)
            IconButton(tooltip: 'Çıkış', icon: const Icon(Icons.logout), onPressed: _asistan.logout),
        ],
      ),
      // IndexedStack: sekme değişince sohbet baştan yüklenmez.
      body: IndexedStack(
        index: _sekme,
        children: [
          const Center(child: Text('Uygulamanızın kendi ekranı')),
          DowabaAssistant(
            controller: _asistan,
            ticketProvider: _bilet,
            onEvent: (e) => debugPrint('Dowaba olayı: $e'),
          ),
        ],
      ),
      bottomNavigationBar: NavigationBar(
        selectedIndex: _sekme,
        onDestinationSelected: (i) => setState(() => _sekme = i),
        destinations: const [
          NavigationDestination(icon: Icon(Icons.home_outlined), label: 'Ana sayfa'),
          NavigationDestination(icon: Icon(Icons.chat_bubble_outline), label: 'Asistan'),
        ],
      ),
    );
  }
}
