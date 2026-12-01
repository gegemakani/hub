import 'package:flutter/foundation.dart';

import '../config/app_config.dart';
import '../services/websocket_service.dart';

/// Niveau de gravité de l'état de connexion (pilote l'indicateur visuel).
enum NiveauConnexion { nominal, degrade, horsLigne }

/// État de la liaison avec le serveur DGTT, distinguant :
///  - la présence d'un réseau local (Wi-Fi / Ethernet) ;
///  - l'accessibilité réelle du serveur (réponses de l'API REST) ;
///  - la liaison temps réel (WebSocket Reverb).
class ConnectivityProvider extends ChangeNotifier {
  ConnectivityProvider({DateTime Function()? horloge}) : _horloge = horloge ?? DateTime.now;

  final DateTime Function() _horloge;

  bool _reseau = true;
  bool? _serveurJoignable; // null = pas encore contacté
  EtatWebSocket _websocket = EtatWebSocket.deconnecte;
  DateTime? _debutIndisponibilite;
  DateTime? _derniereSynchro;

  bool get reseau => _reseau;
  bool? get serveurJoignable => _serveurJoignable;
  EtatWebSocket get websocket => _websocket;
  DateTime? get derniereSynchro => _derniereSynchro;

  void majReseau(bool disponible) {
    if (_reseau == disponible) return;
    _reseau = disponible;
    notifyListeners();
  }

  void majWebSocket(EtatWebSocket etat) {
    if (_websocket == etat) return;
    _websocket = etat;
    notifyListeners();
  }

  /// Réévalue les messages dépendant du temps (indisponibilité prolongée).
  void rafraichir() {
    if (_serveurJoignable == false) notifyListeners();
  }

  void synchroReussie() {
    _serveurJoignable = true;
    _debutIndisponibilite = null;
    _derniereSynchro = _horloge();
    notifyListeners();
  }

  void synchroEchouee() {
    _serveurJoignable = false;
    _debutIndisponibilite ??= _horloge();
    notifyListeners();
  }

  /// Les données affichées ne sont plus actualisées.
  bool get donneesPerimees => _serveurJoignable == false || !_reseau;

  NiveauConnexion get niveau {
    if (!_reseau || _serveurJoignable == false) return NiveauConnexion.horsLigne;
    if (_websocket != EtatWebSocket.connecte || _serveurJoignable == null) return NiveauConnexion.degrade;
    return NiveauConnexion.nominal;
  }

  /// Message à afficher, ou null si tout est nominal.
  String? get message {
    if (!_reseau) return 'CONNEXION INTERNET INDISPONIBLE – TENTATIVE DE RECONNEXION';
    if (_serveurJoignable == false) {
      final debut = _debutIndisponibilite;
      if (debut != null && _horloge().difference(debut) >= AppConfig.indisponibiliteProlongee) {
        return 'LE SERVEUR DGTT EST TEMPORAIREMENT INDISPONIBLE. RECONNEXION AUTOMATIQUE EN COURS.';
      }
      return 'IMPOSSIBLE DE JOINDRE LE SERVEUR DGTT – RECONNEXION EN COURS';
    }
    if (_serveurJoignable == null) return 'CONNEXION AU SERVEUR EN COURS...';
    if (_websocket != EtatWebSocket.connecte) return 'TEMPS RÉEL INDISPONIBLE – ACTUALISATION AUTOMATIQUE';
    return null;
  }
}
