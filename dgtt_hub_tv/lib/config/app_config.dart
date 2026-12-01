/// Constantes de fonctionnement de DGTT HUB TV.
///
/// Les valeurs reproduisent le comportement de la page web `/display/queue`
/// (référence fonctionnelle).
class AppConfig {
  const AppConfig._();

  static const String nomApplication = 'DGTT HUB TV';
  static const String version = '1.0.0';

  /// Nombre d'appels affichés (identique à l'écran web).
  static const int maxTickets = 15;

  /// Un appel récupéré par l'API n'est annoncé vocalement que s'il est récent.
  static const Duration ageMaxAnnonce = Duration(seconds: 60);

  /// Mise en évidence visuelle d'un nouvel appel.
  static const Duration dureeNouveau = Duration(seconds: 30);

  /// Interrogation de l'API REST : rapide quand le WebSocket est coupé,
  /// lente (réconciliation) quand il est connecté.
  static const Duration pollingSansWebSocket = Duration(seconds: 5);
  static const Duration pollingAvecWebSocket = Duration(seconds: 30);

  /// Reconnexion progressive : 5 s, 15 s, 30 s puis 60 s.
  static const List<Duration> delaisReconnexion = [
    Duration(seconds: 5),
    Duration(seconds: 15),
    Duration(seconds: 30),
    Duration(seconds: 60),
  ];

  /// Délai avant de qualifier une indisponibilité serveur de « prolongée ».
  static const Duration indisponibiliteProlongee = Duration(minutes: 3);

  static const Duration timeoutHttp = Duration(seconds: 10);
  static const Duration timeoutConnexionWs = Duration(seconds: 10);

  /// Canal et événements Laravel Reverb (backend DGTT Hub, inchangés).
  static const String canal = 'queue-display';
  static const String evenementAppel = 'TicketCalled';
  static const String evenementRetrait = 'TicketRemoved';

  /// Message institutionnel du pied de page.
  static const String messagePiedDePage =
      'MERCI DE PRÉPARER VOS DOCUMENTS ET DE VOUS DIRIGER VERS LE GUICHET INDIQUÉ.';
}
