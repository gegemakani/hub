import 'dart:convert';

import '../config/app_config.dart';

/// Type d'événement reçu sur le canal `queue-display`.
enum TypeEvenementFile { appel, retrait }

/// Événement métier extrait d'un message Pusher/Reverb.
class QueueEventModel {
  const QueueEventModel({required this.type, required this.donnees});

  final TypeEvenementFile type;
  final Map<String, dynamic> donnees;

  /// Décode un message applicatif Pusher :
  /// `{"event":"TicketCalled","channel":"queue-display","data":"{...}"}`.
  /// Retourne null pour tout autre message (protocole, autre canal…).
  static QueueEventModel? depuisMessage(Map<String, dynamic> message) {
    if (message['channel'] != AppConfig.canal) return null;

    final evenement = message['event'];
    final TypeEvenementFile? type = switch (evenement) {
      AppConfig.evenementAppel => TypeEvenementFile.appel,
      AppConfig.evenementRetrait => TypeEvenementFile.retrait,
      _ => null,
    };
    if (type == null) return null;

    final brut = message['data'];
    Map<String, dynamic>? donnees;
    if (brut is String) {
      try {
        donnees = jsonDecode(brut) as Map<String, dynamic>;
      } catch (_) {
        return null;
      }
    } else if (brut is Map<String, dynamic>) {
      donnees = brut;
    }
    if (donnees == null) return null;

    return QueueEventModel(type: type, donnees: donnees);
  }
}
