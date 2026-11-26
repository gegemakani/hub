import 'package:dgtt_hub_tv/services/websocket_service.dart';
import 'package:flutter_test/flutter_test.dart';

/// V1.2 — l'en-tête Origin envoyé à Reverb correspond au serveur configuré.
void main() {
  test('wss sur le port standard → https sans port', () {
    expect(WebSocketService.origineDepuis(Uri.parse('wss://dgtt-hub.local/app/cle')), 'https://dgtt-hub.local');
    expect(WebSocketService.origineDepuis(Uri.parse('wss://dgtt-hub.local:443/app/cle')), 'https://dgtt-hub.local');
  });

  test('port non standard conservé', () {
    expect(WebSocketService.origineDepuis(Uri.parse('wss://192.168.10.10:8443/app/cle')), 'https://192.168.10.10:8443');
  });

  test('ws (test isolé explicitement autorisé) → http', () {
    expect(WebSocketService.origineDepuis(Uri.parse('ws://192.168.10.10:8080/app/cle')), 'http://192.168.10.10:8080');
  });
}
