import 'dart:convert';
import 'dart:io';

import 'package:dowaba_app_ai/dowaba_app_ai.dart';
import 'package:flutter/material.dart';

void main() {
  runApp(const MaterialApp(home: AppAiVoiceDemoPage()));
}

class AppAiVoiceDemoPage extends StatefulWidget {
  const AppAiVoiceDemoPage({super.key});

  @override
  State<AppAiVoiceDemoPage> createState() => _AppAiVoiceDemoPageState();
}

class _AppAiVoiceDemoPageState extends State<AppAiVoiceDemoPage> {
  final List<String> _lines = [];
  DowabaGeminiLiveClient? _client;
  String _status = 'Bagli degil';

  Future<void> _startSession() async {
    // Sunucunuzun App AI session-token donduren ucunu buraya yazin.
    final httpClient = HttpClient();
    try {
      final req = await httpClient.postUrl(
        Uri.parse('https://example.com/api/voice/session'),
      );
      req.headers.set('Content-Type', 'application/json');
      req.add(utf8.encode(jsonEncode({'user_id': 'demo_user'})));
      final resp = await req.close();
      final body = await resp.transform(utf8.decoder).join();
      final token = AppAiSessionToken.fromJson(
        jsonDecode(body) as Map<String, dynamic>,
      );

      final client = DowabaGeminiLiveClient(
        onAudioReceived: (pcm24k) {
          // 24 kHz PCM16 mono sesi ses calariniza iletin.
        },
        onTranscript: (event) {
          setState(() => _lines.add('${event.speaker}: ${event.text}'));
        },
        onLocalToolCall: (call) async {
          return {'ok': true, 'handled_by': 'flutter_app', 'tool': call.name};
        },
        onStateChanged: (state) {
          setState(() => _status = state.name);
        },
        onClosed: (reason, code, _) {
          setState(() => _status = 'Kapandi: ${reason.name} ($code)');
        },
      );

      _client = client;
      await client.connect(token);
    } finally {
      httpClient.close(force: true);
    }
  }

  @override
  void dispose() {
    _client?.disconnect();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: const Text('DoWaba App AI Demo')),
      body: Padding(
        padding: const EdgeInsets.all(16),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            Text('Durum: $_status'),
            const SizedBox(height: 12),
            ElevatedButton(
              onPressed: _startSession,
              child: const Text('Sesli Oturum Baslat'),
            ),
            const SizedBox(height: 12),
            Expanded(
              child: ListView.builder(
                itemCount: _lines.length,
                itemBuilder: (_, idx) => Text(_lines[idx]),
              ),
            ),
          ],
        ),
      ),
    );
  }
}
