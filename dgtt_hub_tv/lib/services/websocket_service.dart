import 'dart:async';
import 'dart:convert';
import 'dart:math';

import 'package:flutter/foundation.dart';
import 'package:web_socket_channel/io.dart';
import 'package:web_socket_channel/web_socket_channel.dart';

import '../config/app_config.dart';
import '../config/server_config.dart';
import '../models/queue_event_model.dart';
import '../utils/logger.dart';

enum EtatWebSocket { deconnecte, connexion, connecte }

typedef FabriqueCanal = WebSocketChannel Function(Uri url);

/// Client Laravel Reverb (protocole Pusher v7) écrit sans SDK tiers.
///
/// - s'abonne au canal PUBLIC `queue-display` (aucune authentification) ;
/// - répond aux `pusher:ping` et envoie ses propres pings en cas d'inactivité ;
/// - se reconnecte automatiquement : 5 s, 15 s, 30 s puis 60 s ;
/// - signale chaque (ré)abonnement réussi via [connexions] pour déclencher
///   une resynchronisation REST (événements manqués pendant la coupure).
class WebSocketService {
  WebSocketService({FabriqueCanal? fabrique, List<Duration>? delais})
      : _fabrique = fabrique ?? _fabriqueParDefaut,
        _delais = delais ?? AppConfig.delaisReconnexion;

  static WebSocketChannel _fabriqueParDefaut(Uri url) => IOWebSocketChannel.connect(
        url,
        connectTimeout: AppConfig.timeoutConnexionWs,
        // V1.2 : Reverb n'accepte que les origines autorisées (REVERB_ALLOWED_ORIGINS)
        headers: {'Origin': origineDepuis(url)},
      );

  /// Origine HTTP(S) équivalente à l'adresse WebSocket (wss → https, ws → http).
  @visibleForTesting
  static String origineDepuis(Uri url) {
    final schema = url.scheme == 'wss' ? 'https' : 'http';
    final defaut = schema == 'https' ? 443 : 80;
    final port = (url.hasPort && url.port != defaut) ? ':${url.port}' : '';
    return '$schema://${url.host}$port';
  }

  final FabriqueCanal _fabrique;
  final List<Duration> _delais;

  final ValueNotifier<EtatWebSocket> etat = ValueNotifier(EtatWebSocket.deconnecte);
  final StreamController<QueueEventModel> _evenements = StreamController.broadcast();
  final StreamController<void> _connexions = StreamController.broadcast();

  Stream<QueueEventModel> get evenements => _evenements.stream;
  Stream<void> get connexions => _connexions.stream;

  ServerConfig? _config;
  WebSocketChannel? _canal;
  StreamSubscription<dynamic>? _abonnement;
  Timer? _timerReconnexion;
  Timer? _timerActivite;
  Timer? _timerPong;
  Duration _delaiActivite = const Duration(seconds: 30);
  int _tentative = 0;
  bool _actif = false;
  int _generation = 0;

  /// Prochaine attente avant reconnexion (pour les tests et l'affichage).
  Duration get prochainDelai => _delais[min(_tentative, _delais.length - 1)];

  void demarrer(ServerConfig config) {
    _config = config;
    _actif = true;
    _tentative = 0;
    _timerReconnexion?.cancel();
    unawaited(_fermer().then((_) => _connecter()));
  }

  Future<void> arreter() async {
    _actif = false;
    _timerReconnexion?.cancel();
    _annulerTimersActivite();
    await _fermer();
    etat.value = EtatWebSocket.deconnecte;
  }

  /// Reconnexion immédiate (retour réseau, retour au premier plan).
  void reconnecterMaintenant() {
    // Déjà connecté ou tentative déjà en cours : rien à faire (évite les connexions en double)
    if (!_actif || etat.value != EtatWebSocket.deconnecte) return;
    _timerReconnexion?.cancel();
    _tentative = 0;
    etat.value = EtatWebSocket.connexion; // posé immédiatement : bloque les appels suivants
    unawaited(_fermer().then((_) => _connecter()));
  }

  Future<void> _connecter() async {
    final config = _config;
    if (!_actif || config == null) return;
    final generation = ++_generation;
    etat.value = EtatWebSocket.connexion;

    try {
      final canal = _fabrique(config.urlWebSocket);
      _canal = canal;
      try {
        await canal.ready.timeout(AppConfig.timeoutConnexionWs);
      } catch (_) {
        unawaited(canal.sink.close().catchError((_) {}));
        rethrow;
      }
      if (generation != _generation) {
        // Tentative devenue obsolète entre-temps : on ferme ce socket pour ne rien laisser ouvert
        unawaited(canal.sink.close().catchError((_) {}));
        return;
      }

      _abonnement = canal.stream.listen(
        _surMessage,
        onError: (Object e) {
          Logger.avert('WebSocket : erreur $e');
          _planifierReconnexion();
        },
        onDone: () {
          Logger.avert('WebSocket : connexion fermée (code ${canal.closeCode})');
          _planifierReconnexion();
        },
        cancelOnError: true,
      );
      _rearmerActivite();
    } catch (e) {
      Logger.avert('WebSocket : échec de connexion ($e)');
      if (generation == _generation) _planifierReconnexion();
    }
  }

  void _surMessage(dynamic brut) {
    _rearmerActivite();

    Map<String, dynamic> message;
    try {
      message = jsonDecode(brut as String) as Map<String, dynamic>;
    } catch (_) {
      return;
    }

    switch (message['event']) {
      case 'pusher:connection_established':
        try {
          final d = jsonDecode(message['data'] as String) as Map<String, dynamic>;
          final t = (d['activity_timeout'] as num?)?.toInt();
          if (t != null && t > 0) _delaiActivite = Duration(seconds: t);
        } catch (_) {}
        _envoyer({'event': 'pusher:subscribe', 'data': {'channel': AppConfig.canal}});
        break;

      case 'pusher_internal:subscription_succeeded':
        if (message['channel'] == AppConfig.canal) {
          _tentative = 0;
          etat.value = EtatWebSocket.connecte;
          Logger.info('WebSocket : abonné au canal ${AppConfig.canal}');
          _connexions.add(null);
        }
        break;

      case 'pusher:ping':
        _envoyer({'event': 'pusher:pong', 'data': {}});
        break;

      case 'pusher:pong':
        break;

      case 'pusher:error':
        Logger.avert('Reverb : ${message['data']}');
        break;

      default:
        final evenement = QueueEventModel.depuisMessage(message);
        if (evenement != null) _evenements.add(evenement);
    }
  }

  void _envoyer(Map<String, dynamic> message) {
    try {
      _canal?.sink.add(jsonEncode(message));
    } catch (e) {
      Logger.avert('WebSocket : envoi impossible ($e)');
    }
  }

  /// Si aucun message n'arrive pendant `activity_timeout`, envoie un ping ;
  /// sans réponse sous 30 s, la connexion est considérée comme perdue.
  void _rearmerActivite() {
    _annulerTimersActivite();
    _timerActivite = Timer(_delaiActivite, () {
      _envoyer({'event': 'pusher:ping', 'data': {}});
      _timerPong = Timer(const Duration(seconds: 30), () {
        Logger.avert('WebSocket : pas de réponse au ping, reconnexion');
        _planifierReconnexion();
      });
    });
  }

  void _annulerTimersActivite() {
    _timerActivite?.cancel();
    _timerPong?.cancel();
  }

  void _planifierReconnexion() {
    if (!_actif) return;
    if (_timerReconnexion?.isActive ?? false) return;
    _annulerTimersActivite();
    _generation++;
    unawaited(_fermer());
    etat.value = EtatWebSocket.deconnecte;

    final delai = prochainDelai;
    _tentative++;
    Logger.info('WebSocket : nouvelle tentative dans ${delai.inSeconds} s');
    _timerReconnexion = Timer(delai, _connecter);
  }

  Future<void> _fermer() async {
    final abonnement = _abonnement;
    final canal = _canal;
    _abonnement = null;
    _canal = null;
    try {
      await abonnement?.cancel();
    } catch (_) {}
    try {
      await canal?.sink.close().timeout(const Duration(seconds: 3));
    } catch (_) {}
  }

  Future<void> liberer() async {
    await arreter();
    await _evenements.close();
    await _connexions.close();
    etat.dispose();
  }
}
