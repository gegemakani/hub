import 'dart:async';
import 'dart:convert';

import 'package:dgtt_hub_tv/config/server_config.dart';
import 'package:dgtt_hub_tv/models/queue_event_model.dart';
import 'package:dgtt_hub_tv/services/websocket_service.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:stream_channel/stream_channel.dart';
import 'package:web_socket_channel/web_socket_channel.dart';

/// Faux serveur Reverb : permet de simuler le protocole Pusher et les coupures.
class FauxCanal with StreamChannelMixin<dynamic> implements WebSocketChannel {
  FauxCanal({this.echecConnexion = false});

  final bool echecConnexion;
  final StreamController<dynamic> versClient = StreamController<dynamic>();
  final List<Map<String, dynamic>> recus = [];
  late final _sink = _FauxSink(this);

  @override
  Future<void> get ready => echecConnexion ? Future.error(Exception('refusé')) : Future.value();

  @override
  Stream<dynamic> get stream => versClient.stream;

  @override
  WebSocketSink get sink => _sink;

  @override
  String? get protocol => null;
  @override
  int? get closeCode => null;
  @override
  String? get closeReason => null;

  void serveur(Map<String, dynamic> message) => versClient.add(jsonEncode(message));
  Future<void> couper() => versClient.close();
}

class _FauxSink implements WebSocketSink {
  _FauxSink(this.canal);
  final FauxCanal canal;
  @override
  void add(dynamic data) => canal.recus.add(jsonDecode(data as String) as Map<String, dynamic>);
  @override
  Future<void> close([int? closeCode, String? closeReason]) async {}
  @override
  void addError(Object error, [StackTrace? stackTrace]) {}
  @override
  Future<void> addStream(Stream<dynamic> stream) async {}
  @override
  Future<void> get done => Future.value();
}

const config = ServerConfig(apiBaseUrl: 'http://serveur:8000', wsHost: 'serveur', wsPort: 8080, wsSecure: false, reverbKey: 'cle');

Future<void> attendre([int ms = 20]) => Future<void>.delayed(Duration(milliseconds: ms));

void main() {
  test('protocole Pusher : abonnement à queue-display, ping/pong, événements', () async {
    final canaux = <FauxCanal>[];
    Uri? urlUtilisee;
    final ws = WebSocketService(fabrique: (u) {
      urlUtilisee = u;
      final c = FauxCanal();
      canaux.add(c);
      return c;
    });
    final evenements = <QueueEventModel>[];
    ws.evenements.listen(evenements.add);
    var connexions = 0;
    ws.connexions.listen((_) => connexions++);

    ws.demarrer(config);
    await attendre();
    expect(urlUtilisee.toString(), startsWith('ws://serveur:8080/app/cle?protocol=7'));

    final c = canaux.single;
    c.serveur({'event': 'pusher:connection_established', 'data': jsonEncode({'socket_id': '1.2', 'activity_timeout': 30})});
    await attendre();
    expect(c.recus.last, {'event': 'pusher:subscribe', 'data': {'channel': 'queue-display'}});

    c.serveur({'event': 'pusher_internal:subscription_succeeded', 'channel': 'queue-display', 'data': '{}'});
    await attendre();
    expect(ws.etat.value, EtatWebSocket.connecte);
    expect(connexions, 1);

    c.serveur({'event': 'pusher:ping', 'data': '{}'});
    await attendre();
    expect(c.recus.last['event'], 'pusher:pong');

    c.serveur({
      'event': 'TicketCalled',
      'channel': 'queue-display',
      'data': jsonEncode({'numero': 'PC-1', 'nom': 'X', 'guichet': 'Guichet 04', 'called_at': '2026-11-18T10:00:00Z'}),
    });
    c.serveur({'event': 'TicketRemoved', 'channel': 'queue-display', 'data': jsonEncode({'numero': 'PC-1'})});
    await attendre();
    expect(evenements.map((e) => e.type), [TypeEvenementFile.appel, TypeEvenementFile.retrait]);

    await ws.arreter();
  });

  test('reconnexion automatique après coupure, avec délais progressifs', () async {
    final canaux = <FauxCanal>[];
    final ws = WebSocketService(
      fabrique: (u) {
        // 1re connexion OK, 2e refusée, 3e OK
        final c = FauxCanal(echecConnexion: canaux.length == 1);
        canaux.add(c);
        return c;
      },
      delais: const [Duration(milliseconds: 30), Duration(milliseconds: 60), Duration(milliseconds: 90)],
    );
    var connexions = 0;
    ws.connexions.listen((_) => connexions++);

    void abonner(FauxCanal c) {
      c.serveur({'event': 'pusher:connection_established', 'data': jsonEncode({'socket_id': '1'})});
      c.serveur({'event': 'pusher_internal:subscription_succeeded', 'channel': 'queue-display', 'data': '{}'});
    }

    ws.demarrer(config);
    await attendre();
    abonner(canaux[0]);
    await attendre();
    expect(ws.etat.value, EtatWebSocket.connecte);

    await canaux[0].couper(); // coupure serveur
    await attendre();
    expect(ws.etat.value, isNot(EtatWebSocket.connecte));

    await attendre(250); // 2e tentative échoue, 3e réussit
    expect(canaux.length, 3);
    abonner(canaux[2]);
    await attendre();
    expect(ws.etat.value, EtatWebSocket.connecte);
    expect(connexions, 2); // la reconnexion déclenche une resynchronisation REST

    await ws.arreter();
  });
  test("reconnexions immédiates répétées : une seule connexion ouverte", () async {
    final canaux = <FauxCanal>[];
    final ws = WebSocketService(fabrique: (u) { final c = FauxCanal(echecConnexion: canaux.isEmpty); canaux.add(c); return c; },
        delais: const [Duration(seconds: 30)]);
    ws.demarrer(config);
    await attendre();
    expect(ws.etat.value, EtatWebSocket.deconnecte); // 1re tentative refusée, attente de 30 s
    ws.reconnecterMaintenant();
    ws.reconnecterMaintenant(); // retour réseau signalé deux fois
    ws.reconnecterMaintenant();
    await attendre(50);
    expect(canaux.length, 2); // une seule nouvelle connexion, pas trois
    await ws.arreter();
  });
}
