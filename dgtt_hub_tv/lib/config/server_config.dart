import 'dart:convert';

/// Paramètres de connexion au serveur DGTT Hub.
///
/// Valeurs par défaut fournies à la compilation (`--dart-define`), puis
/// modifiables sur le téléviseur depuis l'écran de configuration protégé par
/// code PIN — sans reconstruire l'APK.
///
/// Aucun mot de passe ni jeton d'agent : l'écran n'utilise que des
/// ressources publiques (API `display/queue/recent` et canal public
/// `queue-display`). La clé Reverb est une clé PUBLIQUE (protocole Pusher).
class ServerConfig {
  const ServerConfig({
    required this.apiBaseUrl,
    required this.wsHost,
    required this.wsPort,
    required this.wsSecure,
    required this.reverbKey,
  });

  /// Ex. : https://dgtt.gouv.cg  ou  http://192.168.1.50:8000
  final String apiBaseUrl;

  /// Hôte Reverb (vide = même hôte que l'API).
  final String wsHost;
  final int wsPort;

  /// true = wss:// (production), false = ws:// (réseau local sans TLS).
  final bool wsSecure;

  /// Clé publique de l'application Reverb (REVERB_APP_KEY).
  final String reverbKey;

  static const String _defApi =
      String.fromEnvironment('DGTT_API_URL', defaultValue: 'https://dgtt-hub.local');
  static const String _defWsHost = String.fromEnvironment('DGTT_WS_HOST');
  static const int _defWsPort = int.fromEnvironment('DGTT_WS_PORT', defaultValue: 443);
  static const String _defWsScheme =
      String.fromEnvironment('DGTT_WS_SCHEME', defaultValue: 'wss');
  static const String _defKey =
      String.fromEnvironment('DGTT_REVERB_KEY', defaultValue: 'dgtt-reverb-key');

  /// Code PIN de l'écran de configuration (à définir à la compilation).
  static const String codePin = String.fromEnvironment('DGTT_CONFIG_PIN', defaultValue: '2468');

  factory ServerConfig.parDefaut() => ServerConfig(
        apiBaseUrl: _defApi,
        wsHost: _defWsHost,
        wsPort: _defWsPort,
        wsSecure: _defWsScheme == 'wss',
        reverbKey: _defKey,
      );

  String get apiBaseUrlNormalisee => apiBaseUrl.trim().replaceAll(RegExp(r'/+$'), '');

  /// Hôte WebSocket effectif.
  String get wsHostEffectif {
    if (wsHost.trim().isNotEmpty) return wsHost.trim();
    return Uri.tryParse(apiBaseUrlNormalisee)?.host ?? '';
  }

  Uri get urlFileAttente =>
      Uri.parse('$apiBaseUrlNormalisee/api/display/queue/recent');

  Uri urlTts(String texte) =>
      Uri.parse('$apiBaseUrlNormalisee/api/tts').replace(queryParameters: {'text': texte});

  /// URL de connexion Pusher/Reverb.
  Uri get urlWebSocket => Uri(
        scheme: wsSecure ? 'wss' : 'ws',
        host: wsHostEffectif,
        port: wsPort,
        path: '/app/$reverbKey',
        queryParameters: const {
          'protocol': '7',
          'client': 'dgtt-hub-tv',
          'version': '1.0.0',
          'flash': 'false',
        },
      );

  /// true si la configuration utilise uniquement des liaisons chiffrées.
  bool get estChiffree => apiBaseUrlNormalisee.startsWith('https://') && wsSecure;

  /// Message d'erreur si la configuration est invalide, sinon null.
  String? valider() {
    final uri = Uri.tryParse(apiBaseUrlNormalisee);
    if (uri == null || !(uri.scheme == 'https' || uri.scheme == 'http') || uri.host.isEmpty) {
      return 'Adresse du serveur invalide (ex. https://dgtt.gouv.cg).';
    }
    if (wsHostEffectif.isEmpty) return 'Hôte WebSocket invalide.';
    if (wsPort <= 0 || wsPort > 65535) return 'Port WebSocket invalide.';
    if (reverbKey.trim().isEmpty) return 'Clé Reverb obligatoire.';
    return null;
  }

  ServerConfig copyWith({
    String? apiBaseUrl,
    String? wsHost,
    int? wsPort,
    bool? wsSecure,
    String? reverbKey,
  }) =>
      ServerConfig(
        apiBaseUrl: apiBaseUrl ?? this.apiBaseUrl,
        wsHost: wsHost ?? this.wsHost,
        wsPort: wsPort ?? this.wsPort,
        wsSecure: wsSecure ?? this.wsSecure,
        reverbKey: reverbKey ?? this.reverbKey,
      );

  Map<String, dynamic> toJson() => {
        'apiBaseUrl': apiBaseUrl,
        'wsHost': wsHost,
        'wsPort': wsPort,
        'wsSecure': wsSecure,
        'reverbKey': reverbKey,
      };

  factory ServerConfig.fromJson(Map<String, dynamic> j) {
    final d = ServerConfig.parDefaut();
    return ServerConfig(
      apiBaseUrl: (j['apiBaseUrl'] as String?) ?? d.apiBaseUrl,
      wsHost: (j['wsHost'] as String?) ?? d.wsHost,
      wsPort: (j['wsPort'] as num?)?.toInt() ?? d.wsPort,
      wsSecure: (j['wsSecure'] as bool?) ?? d.wsSecure,
      reverbKey: (j['reverbKey'] as String?) ?? d.reverbKey,
    );
  }

  String encoder() => jsonEncode(toJson());

  static ServerConfig? decoder(String? brut) {
    if (brut == null || brut.isEmpty) return null;
    try {
      return ServerConfig.fromJson(jsonDecode(brut) as Map<String, dynamic>);
    } catch (_) {
      return null;
    }
  }
}
