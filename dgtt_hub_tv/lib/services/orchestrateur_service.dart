import 'dart:async';

import 'package:flutter/services.dart';
import 'package:flutter/widgets.dart';
import 'package:wakelock_plus/wakelock_plus.dart';

import '../config/app_config.dart';
import '../config/server_config.dart';
import '../models/queue_event_model.dart';
import '../models/ticket_model.dart';
import '../providers/connectivity_provider.dart';
import '../providers/queue_provider.dart';
import '../utils/guichet_utils.dart';
import '../utils/logger.dart';
import 'announcement_queue_service.dart';
import 'api_service.dart';
import 'audio_service.dart';
import 'connectivity_service.dart';
import 'local_storage_service.dart';
import 'websocket_service.dart';

/// Chef d'orchestre de l'application : relie les services aux états,
/// gère les reconnexions et le cycle de vie Android TV.
///
/// À chaque rétablissement (réseau, WebSocket, retour au premier plan) :
/// reconnexion Reverb → réabonnement `queue-display` → récupération REST des
/// derniers appels → réconciliation → aucune ré-annonce des anciens appels.
class OrchestrateurService with WidgetsBindingObserver {
  OrchestrateurService({
    LocalStorageService? stockage,
    ApiService? api,
    WebSocketService? websocket,
    AudioService? audio,
    ConnectivityService? connectivite,
  })  : stockage = stockage ?? LocalStorageService(),
        api = api ?? ApiService(),
        websocket = websocket ?? WebSocketService(),
        audio = audio ?? AudioService(),
        connectivite = connectivite ?? ConnectivityService() {
    annonces = AnnouncementQueueService(
      sonnerie: this.audio.jouerSonnerie,
      parler: _parler,
    );
    file = QueueProvider(
      annoncer: annonces.ajouter,
      retirerAnnonce: annonces.retirer,
      persister: this.stockage.enregistrerTickets,
    );
  }

  final LocalStorageService stockage;
  final ApiService api;
  final WebSocketService websocket;
  final AudioService audio;
  final ConnectivityService connectivite;
  late final AnnouncementQueueService annonces;
  late final QueueProvider file;
  final ConnectivityProvider etat = ConnectivityProvider();

  ServerConfig config = ServerConfig.parDefaut();

  final List<StreamSubscription<dynamic>> _abonnements = [];
  Timer? _polling;
  Timer? _rafraichissementEtat;
  bool _synchroEnCours = false;
  bool _demarre = false;

  /// Étapes lentes du démarrage (stockage, audio). Ne lève jamais.
  Future<void> initialiser() async {
    try {
      await stockage.initialiser();
      config = stockage.chargerConfig();
      file.restaurer(stockage.chargerTickets());
    } catch (e, st) {
      Logger.erreur('Initialisation du stockage', e, st);
    }
    await audio.initialiser();
  }

  void demarrer() {
    if (_demarre) return;
    _demarre = true;
    WidgetsBinding.instance.addObserver(this);
    _activerModeAffichage();

    connectivite.demarrer();
    _abonnements
      ..add(connectivite.changements.listen(_surReseau))
      ..add(websocket.evenements.listen(_surEvenement))
      ..add(websocket.connexions.listen((_) => unawaited(synchroniser())));
    websocket.etat.addListener(_surEtatWebSocket);

    unawaited(connectivite.verifier().then(etat.majReseau));
    websocket.demarrer(config);
    unawaited(synchroniser());
    _planifierPolling();

    // Rafraîchit les messages dépendant du temps (indisponibilité prolongée)
    _rafraichissementEtat = Timer.periodic(const Duration(seconds: 30), (_) => etat.rafraichir());
  }

  /// Récupère la liste faisant foi depuis l'API REST et la réconcilie.
  Future<void> synchroniser() async {
    if (_synchroEnCours) return;
    _synchroEnCours = true;
    try {
      final enAttente = await api.derniersAppels(config);
      file.appliquerServeur(enAttente);
      etat.synchroReussie();
    } catch (e) {
      etat.synchroEchouee();
      Logger.avert('Synchronisation impossible ($e)');
    } finally {
      _synchroEnCours = false;
    }
  }

  /// Nouvelle configuration serveur saisie sur le téléviseur.
  Future<void> appliquerConfig(ServerConfig nouvelle) async {
    config = nouvelle;
    await stockage.enregistrerConfig(nouvelle);
    Logger.info('Configuration serveur mise à jour : ${nouvelle.apiBaseUrlNormalisee}');
    websocket.demarrer(nouvelle);
    await synchroniser();
  }

  void _surEvenement(QueueEventModel evenement) {
    switch (evenement.type) {
      case TypeEvenementFile.appel:
        file.surAppel(evenement.donnees);
      case TypeEvenementFile.retrait:
        // V1.2 : identité = « cle » (pre-{id} pour la borne), à défaut le numéro de dossier
        final cle = evenement.donnees['cle']?.toString();
        final numero = (cle != null && cle.isNotEmpty) ? cle : evenement.donnees['numero']?.toString();
        if (numero != null && numero.isNotEmpty) file.surRetrait(numero);
    }
  }

  void _surEtatWebSocket() {
    etat.majWebSocket(websocket.etat.value);
    _planifierPolling();
  }

  void _surReseau(bool disponible) {
    etat.majReseau(disponible);
    if (disponible) {
      Logger.info('Réseau rétabli');
      websocket.reconnecterMaintenant();
      unawaited(synchroniser());
    } else {
      Logger.avert('Réseau perdu');
    }
  }

  /// API interrogée toutes les 5 s sans WebSocket (mode dégradé),
  /// toutes les 30 s avec (réconciliation de sécurité).
  void _planifierPolling() {
    _polling?.cancel();
    final periode = websocket.etat.value == EtatWebSocket.connecte
        ? AppConfig.pollingAvecWebSocket
        : AppConfig.pollingSansWebSocket;
    _polling = Timer.periodic(periode, (_) => unawaited(synchroniser()));
  }

  Future<void> _parler(TicketModel ticket) {
    // V1.2 : « Monsieur Jean Dupont, veuillez vous rendre au guichet 3. »
    final texte = GuichetUtils.texteAnnonce(ticket.annonce ?? ticket.nom, ticket.guichet);
    return audio.annoncer(texte, urlSecours: config.urlTts(texte));
  }

  void _activerModeAffichage() {
    unawaited(SystemChrome.setEnabledSystemUIMode(SystemUiMode.immersiveSticky).catchError((_) {}));
    unawaited(WakelockPlus.enable().catchError((Object e) => Logger.avert('Wakelock : $e')));
  }

  @override
  void didChangeAppLifecycleState(AppLifecycleState state) {
    if (state == AppLifecycleState.resumed) {
      Logger.info('Retour au premier plan : reprise des communications');
      _activerModeAffichage();
      websocket.reconnecterMaintenant();
      unawaited(synchroniser());
    }
  }

  Future<void> liberer() async {
    WidgetsBinding.instance.removeObserver(this);
    websocket.etat.removeListener(_surEtatWebSocket);
    _polling?.cancel();
    _rafraichissementEtat?.cancel();
    for (final a in _abonnements) {
      await a.cancel();
    }
    annonces.arreter();
    await websocket.liberer();
    await audio.liberer();
    await connectivite.liberer();
    api.fermer();
  }
}
