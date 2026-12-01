import 'dart:async';

import 'package:flutter/foundation.dart';

import '../config/app_config.dart';
import '../models/ticket_model.dart';
import '../utils/logger.dart';

/// État de la file d'attente affichée — logique métier portée de `/display/queue`.
///
/// Règles :
///  - au plus 15 appels, le plus récent en premier (= appel en cours) ;
///  - dédoublonnage par numéro de dossier et horodatage d'appel : un appel
///    déjà vu (WebSocket puis API, reconnexion…) n'est jamais réaffiché ni
///    réannoncé ; un RAPPEL du même dossier (horodatage plus récent) l'est ;
///  - un appel récupéré par l'API n'est annoncé que s'il a moins de 60 s ;
///  - le serveur fait foi : un dossier absent de sa liste (remis entre-temps)
///    est retiré de l'écran ;
///  - un nouvel appel ne supprime jamais les autres.
class QueueProvider extends ChangeNotifier {
  QueueProvider({
    required void Function(TicketModel ticket) annoncer,
    required void Function(String numero) retirerAnnonce,
    Future<void> Function(List<TicketModel> tickets)? persister,
    DateTime Function()? horloge,
  })  : _annoncer = annoncer,
        _retirerAnnonce = retirerAnnonce,
        _persister = persister,
        _horloge = horloge ?? DateTime.now;

  final void Function(TicketModel ticket) _annoncer;
  final void Function(String numero) _retirerAnnonce;
  final Future<void> Function(List<TicketModel> tickets)? _persister;
  final DateTime Function() _horloge;

  List<TicketModel> _tickets = const [];

  /// Dernier horodatage d'appel vu par dossier (anti-doublon).
  final Map<String, DateTime> _vus = {};

  /// Clé du dernier appel arrivé en direct (déclenche l'animation).
  String? _cleDernierNouveau;

  List<TicketModel> get tickets => _tickets;
  TicketModel? get appelEnCours => _tickets.isEmpty ? null : _tickets.first;
  String? get cleDernierNouveau => _cleDernierNouveau;

  bool estNouveau(TicketModel t) => _horloge().difference(t.calledAt) < AppConfig.dureeNouveau;

  /// Restaure les appels conservés localement (sans annonce vocale).
  void restaurer(List<TicketModel> sauvegardes) {
    for (final t in sauvegardes) {
      _vus[t.numero] = _plusRecent(_vus[t.numero], t.calledAt);
    }
    _tickets = _trier(sauvegardes);
    notifyListeners();
  }

  /// Événement `TicketCalled` (WebSocket) ou ligne de l'API.
  /// [silencieux] : affiché sans annonce vocale.
  bool surAppel(Map<String, dynamic> donnees, {bool silencieux = false}) {
    final ticket = TicketModel.depuisJson(donnees, maintenant: _horloge());
    if (ticket == null) return false;
    return _integrer(ticket, silencieux: silencieux);
  }

  bool _integrer(TicketModel ticket, {required bool silencieux}) {
    final dejaVu = _vus[ticket.numero];
    if (dejaVu != null && !ticket.calledAt.isAfter(dejaVu)) return false;
    _vus[ticket.numero] = ticket.calledAt;

    _tickets = _trier([ticket, ..._tickets.where((t) => t.numero != ticket.numero)]);

    if (!silencieux) {
      _cleDernierNouveau = ticket.cleAppel;
      _annoncer(ticket);
    }
    _enregistrer();
    notifyListeners();
    return true;
  }

  /// Événement `TicketRemoved`.
  void surRetrait(String numero) {
    _retirerAnnonce(numero);
    _vus.remove(numero);
    final avant = _tickets.length;
    _tickets = _tickets.where((t) => t.numero != numero).toList();
    if (_tickets.length != avant) {
      _enregistrer();
      notifyListeners();
    }
  }

  /// Applique la liste faisant foi renvoyée par le serveur.
  void appliquerServeur(List<TicketModel> enAttente) {
    final numeros = enAttente.map((t) => t.numero).toSet();

    // 1. Retire ce qui n'est plus en attente (remis pendant une coupure, etc.)
    final retires = _tickets.where((t) => !numeros.contains(t.numero)).toList();
    for (final t in retires) {
      _retirerAnnonce(t.numero);
      _vus.remove(t.numero);
    }
    var change = retires.isNotEmpty;
    if (change) {
      _tickets = _tickets.where((t) => numeros.contains(t.numero)).toList();
    }

    // 2. Ajoute les appels manquants, du plus ancien au plus récent ;
    //    seuls les appels récents sont annoncés.
    final maintenant = _horloge();
    final tries = [...enAttente]..sort((a, b) => a.calledAt.compareTo(b.calledAt));
    for (final t in tries) {
      final recent = maintenant.difference(t.calledAt) < AppConfig.ageMaxAnnonce;
      final dejaVu = _vus[t.numero];
      if (dejaVu != null && !t.calledAt.isAfter(dejaVu)) continue;
      _vus[t.numero] = t.calledAt;
      _tickets = _trier([t, ..._tickets.where((x) => x.numero != t.numero)]);
      if (recent) {
        _cleDernierNouveau = t.cleAppel;
        _annoncer(t);
      }
      change = true;
    }

    _purgerVus();
    if (change) {
      _enregistrer();
      notifyListeners();
    }
  }

  List<TicketModel> _trier(List<TicketModel> liste) {
    final copie = [...liste]..sort((a, b) => b.calledAt.compareTo(a.calledAt));
    return copie.length > AppConfig.maxTickets ? copie.sublist(0, AppConfig.maxTickets) : copie;
  }

  /// Borne la mémoire anti-doublon (fonctionnement de plusieurs jours).
  void _purgerVus() {
    if (_vus.length <= 500) return;
    final affiches = _tickets.map((t) => t.numero).toSet();
    final limite = _horloge().subtract(const Duration(days: 2));
    _vus.removeWhere((numero, date) => !affiches.contains(numero) && date.isBefore(limite));
  }

  static DateTime _plusRecent(DateTime? a, DateTime b) => (a == null || b.isAfter(a)) ? b : a;

  void _enregistrer() {
    final persister = _persister;
    if (persister == null) return;
    unawaited(persister(_tickets).catchError((Object e) {
      Logger.avert('File : enregistrement local impossible ($e)');
    }));
  }
}
