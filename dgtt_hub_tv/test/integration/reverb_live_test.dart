// Test d'intégration RÉEL : application TV ↔ backend Laravel + Laravel Reverb.
//
// À lancer uniquement contre un environnement de TEST (jamais la production) :
//   DGTT_LIVE_API=http://127.0.0.1:8000 DGTT_LIVE_WS_PORT=8080 \
//   DGTT_LIVE_EMAIL=super@dgtt.gov DGTT_LIVE_PASSWORD=password \
//   flutter test test/integration/reverb_live_test.dart
//
// Le test crée un usager et un dossier, le valide, l'appelle (→ TicketCalled
// reçu en temps réel), puis enregistre une remise (→ TicketRemoved).
import 'dart:async';
import 'dart:convert';
import 'dart:io';

import 'package:dgtt_hub_tv/config/server_config.dart';
import 'package:dgtt_hub_tv/models/queue_event_model.dart';
import 'package:dgtt_hub_tv/providers/queue_provider.dart';
import 'package:dgtt_hub_tv/services/api_service.dart';
import 'package:dgtt_hub_tv/services/websocket_service.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;

final env = Platform.environment;
final api = env['DGTT_LIVE_API'];

void main() {
  test('appel puis remise : TicketCalled et TicketRemoved reçus en temps réel', () async {
    final base = api!;
    final config = ServerConfig(
      apiBaseUrl: base,
      wsHost: Uri.parse(base).host,
      wsPort: int.parse(env['DGTT_LIVE_WS_PORT'] ?? '8080'),
      wsSecure: false,
      reverbKey: env['DGTT_LIVE_KEY'] ?? 'dgtt-reverb-key',
    );

    // ── Agent superviseur (actions côté guichet) ────────────────────────────
    final login = await http.post(Uri.parse('$base/api/auth/login'),
        headers: {'Content-Type': 'application/json', 'Accept': 'application/json'},
        body: jsonEncode({'email': env['DGTT_LIVE_EMAIL'], 'password': env['DGTT_LIVE_PASSWORD']}));
    final token = jsonDecode(login.body)['token'] as String;
    final h = {'Authorization': 'Bearer $token', 'Content-Type': 'application/json', 'Accept': 'application/json'};

    Future<Map<String, dynamic>> post(String chemin, Map<String, dynamic> corps) async {
      final r = await http.post(Uri.parse('$base/api$chemin'), headers: h, body: jsonEncode(corps));
      expect(r.statusCode, inInclusiveRange(200, 201), reason: '$chemin → ${r.body}');
      return jsonDecode(r.body) as Map<String, dynamic>;
    }

    final suffixe = DateTime.now().millisecondsSinceEpoch.toString().substring(7);
    final usager = await post('/usagers', {'nom': 'INTEGRATION', 'prenom': 'Test Tv', 'adresse': 'Brazzaville'});
    final dossier = await post('/dossiers', {
      'usager_id': usager['data']['id'],
      'type_service': 'permis_nouveau',
      'permis': {
        'categories': [
          {'categorie': 'B', 'numero_permis': 'TV-$suffixe', 'date_obtention': '2020-01-01', 'departement': 'Pool'},
        ],
      },
    });
    final id = dossier['data']['id'];
    final numero = dossier['data']['numero_dossier'] as String;
    await post('/dossiers/$id/valider', {'decision': 'valide'});

    // ── Application TV : WebSocket + file d'attente ─────────────────────────
    final annonces = <String>[];
    final file = QueueProvider(annoncer: (t) => annonces.add(t.numero), retirerAnnonce: (_) {});
    final ws = WebSocketService();
    final abonne = Completer<void>();
    ws.connexions.listen((_) {
      if (!abonne.isCompleted) abonne.complete();
    });
    final appelRecu = Completer<void>();
    final retraitRecu = Completer<void>();
    ws.evenements.listen((e) {
      if (e.donnees['numero'] != numero) return;
      if (e.type == TypeEvenementFile.appel) {
        file.surAppel(e.donnees);
        if (!appelRecu.isCompleted) appelRecu.complete();
      } else {
        file.surRetrait(numero);
        if (!retraitRecu.isCompleted) retraitRecu.complete();
      }
    });

    ws.demarrer(config);
    await abonne.future.timeout(const Duration(seconds: 15));
    expect(ws.etat.value, EtatWebSocket.connecte);

    // 1. Appel au guichet → événement temps réel
    final debut = DateTime.now();
    await post('/dossiers/$id/appeler', {});
    await appelRecu.future.timeout(const Duration(seconds: 10));
    final latence = DateTime.now().difference(debut);
    expect(file.appelEnCours!.numero, numero);
    expect(file.appelEnCours!.nom, 'Test Tv INTEGRATION');
    expect(annonces, [numero]);

    // 2. L'API REST (resynchronisation) renvoie le même appel : aucune ré-annonce
    final liste = await ApiService().derniersAppels(config);
    expect(liste.map((t) => t.numero), contains(numero));
    file.appliquerServeur(liste);
    expect(annonces, [numero]);

    // 3. Remise → TicketRemoved → retiré de l'écran
    await post('/dossiers/$id/remise', {'type_remise': 'provisoire'});
    await retraitRecu.future.timeout(const Duration(seconds: 10));
    expect(file.tickets.where((t) => t.numero == numero), isEmpty);

    // ignore: avoid_print
    print('Intégration OK — dossier $numero, latence appel → écran : ${latence.inMilliseconds} ms');
    await ws.arreter();
  }, skip: api == null ? 'Définir DGTT_LIVE_API pour lancer le test réel' : false, timeout: const Timeout(Duration(minutes: 2)));
}
