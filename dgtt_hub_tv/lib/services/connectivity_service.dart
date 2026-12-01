import 'dart:async';

import 'package:connectivity_plus/connectivity_plus.dart';

import '../utils/logger.dart';

/// Surveillance de l'interface réseau (Wi-Fi, Ethernet…).
///
/// N'indique QUE la présence d'un réseau local. L'accessibilité réelle du
/// serveur DGTT est déterminée séparément (réponses de l'API et du WebSocket).
class ConnectivityService {
  ConnectivityService({Connectivity? connectivity}) : _connectivity = connectivity ?? Connectivity();

  final Connectivity _connectivity;
  final StreamController<bool> _changements = StreamController.broadcast();
  StreamSubscription<List<ConnectivityResult>>? _abonnement;

  Stream<bool> get changements => _changements.stream;

  static bool _estConnecte(List<ConnectivityResult> r) =>
      r.any((c) => c != ConnectivityResult.none && c != ConnectivityResult.bluetooth);

  Future<bool> verifier() async {
    try {
      return _estConnecte(await _connectivity.checkConnectivity());
    } catch (e) {
      Logger.avert('Connectivité : vérification impossible ($e)');
      return true; // en cas de doute, on laisse l'API trancher
    }
  }

  void demarrer() {
    _abonnement ??= _connectivity.onConnectivityChanged.listen(
      (r) => _changements.add(_estConnecte(r)),
      onError: (Object e) => Logger.avert('Connectivité : $e'),
    );
  }

  Future<void> liberer() async {
    await _abonnement?.cancel();
    await _changements.close();
  }
}
