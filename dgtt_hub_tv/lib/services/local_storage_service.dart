import 'dart:convert';

import 'package:shared_preferences/shared_preferences.dart';

import '../config/server_config.dart';
import '../models/ticket_model.dart';
import '../utils/logger.dart';

/// Conservation locale : configuration serveur et derniers appels connus
/// (affichés immédiatement au démarrage et pendant une coupure).
class LocalStorageService {
  static const _cleConfig = 'dgtt_tv_config_v1';
  static const _cleTickets = 'dgtt_tv_tickets_v1';

  SharedPreferences? _prefs;

  Future<void> initialiser() async {
    _prefs ??= await SharedPreferences.getInstance();
  }

  ServerConfig chargerConfig() =>
      ServerConfig.decoder(_prefs?.getString(_cleConfig)) ?? ServerConfig.parDefaut();

  Future<void> enregistrerConfig(ServerConfig config) async {
    await _prefs?.setString(_cleConfig, config.encoder());
  }

  List<TicketModel> chargerTickets() {
    try {
      final brut = _prefs?.getString(_cleTickets);
      if (brut == null) return const [];
      return (jsonDecode(brut) as List)
          .whereType<Map<String, dynamic>>()
          .map(TicketModel.depuisJson)
          .whereType<TicketModel>()
          .toList();
    } catch (e) {
      Logger.avert('Stockage : appels locaux illisibles, ignorés ($e)');
      return const [];
    }
  }

  Future<void> enregistrerTickets(List<TicketModel> tickets) async {
    try {
      await _prefs?.setString(_cleTickets, jsonEncode(tickets.map((t) => t.versJson()).toList()));
    } catch (e) {
      Logger.avert('Stockage : enregistrement impossible ($e)');
    }
  }
}
