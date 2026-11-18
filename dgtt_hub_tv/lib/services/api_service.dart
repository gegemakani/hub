import 'dart:convert';

import 'package:http/http.dart' as http;

import '../config/app_config.dart';
import '../config/server_config.dart';
import '../models/ticket_model.dart';

class ApiException implements Exception {
  const ApiException(this.message);
  final String message;
  @override
  String toString() => message;
}

/// Accès à l'API REST publique de DGTT Hub (aucune authentification).
///
/// Utilise uniquement `GET /api/display/queue/recent` : la liste des appels
/// en attente, calculée par le serveur depuis la base (endpoint existant,
/// identique à celui de l'écran web).
class ApiService {
  ApiService({http.Client? client}) : _client = client ?? http.Client();

  final http.Client _client;

  Future<List<TicketModel>> derniersAppels(ServerConfig config, {int limite = AppConfig.maxTickets}) async {
    final url = config.urlFileAttente.replace(queryParameters: {'limit': '$limite'});
    final reponse = await _client
        .get(url, headers: const {'Accept': 'application/json'})
        .timeout(AppConfig.timeoutHttp);

    if (reponse.statusCode != 200) {
      throw ApiException('Réponse HTTP ${reponse.statusCode}');
    }

    final corps = jsonDecode(utf8.decode(reponse.bodyBytes));
    if (corps is! Map<String, dynamic> || corps['data'] is! List) {
      throw const ApiException('Réponse inattendue du serveur');
    }

    final maintenant = DateTime.now();
    return (corps['data'] as List)
        .whereType<Map<String, dynamic>>()
        .map((j) => TicketModel.depuisJson(j, maintenant: maintenant))
        .whereType<TicketModel>()
        .toList();
  }

  void fermer() => _client.close();
}
