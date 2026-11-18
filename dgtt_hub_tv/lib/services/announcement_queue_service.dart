import 'dart:async';
import 'dart:collection';

import '../models/ticket_model.dart';
import '../utils/logger.dart';

/// File FIFO des annonces vocales.
///
/// - une seule annonce à la fois, jamais de chevauchement ;
/// - séquence : sonnerie → annonce → pause → annonce répétée ;
/// - aucun appel perdu pendant la lecture d'une annonce précédente ;
/// - un dossier retiré de l'écran est retiré de la file ;
/// - chaque étape est bornée dans le temps : une panne audio ne bloque
///   jamais la file.
class AnnouncementQueueService {
  AnnouncementQueueService({
    required Future<void> Function() sonnerie,
    required Future<void> Function(TicketModel ticket) parler,
    this.pauseEntreRepetitions = const Duration(seconds: 1),
    this.pauseEntreAnnonces = const Duration(milliseconds: 600),
    this.delaiMaxEtape = const Duration(seconds: 30),
  })  : _sonnerie = sonnerie,
        _parler = parler;

  final Future<void> Function() _sonnerie;
  final Future<void> Function(TicketModel ticket) _parler;
  final Duration pauseEntreRepetitions;
  final Duration pauseEntreAnnonces;
  final Duration delaiMaxEtape;

  final Queue<TicketModel> _file = Queue<TicketModel>();
  bool _enCours = false;
  bool _actif = true;
  Completer<void>? _vide;

  int get enAttente => _file.length;
  bool get enCours => _enCours;

  void ajouter(TicketModel ticket) {
    if (!_actif) return;
    // Un même dossier n'est présent qu'une fois dans la file (rappel = mise à jour)
    _file.removeWhere((t) => t.numero == ticket.numero);
    _file.addLast(ticket);
    unawaited(_traiter());
  }

  void retirer(String numero) => _file.removeWhere((t) => t.numero == numero);

  /// Termine quand la file est vide (utile pour les tests).
  Future<void> attendreFin() {
    if (!_enCours && _file.isEmpty) return Future.value();
    _vide ??= Completer<void>();
    return _vide!.future;
  }

  Future<void> _etape(Future<void> Function() action, String nom) async {
    try {
      await action().timeout(delaiMaxEtape);
    } catch (e) {
      Logger.avert('Annonce : étape « $nom » interrompue ($e)');
    }
  }

  Future<void> _traiter() async {
    if (_enCours) return;
    _enCours = true;
    try {
      while (_file.isNotEmpty && _actif) {
        final ticket = _file.removeFirst();
        await _etape(_sonnerie, 'sonnerie');
        await _etape(() => _parler(ticket), 'annonce');
        await Future<void>.delayed(pauseEntreRepetitions);
        await _etape(() => _parler(ticket), 'répétition');
        await Future<void>.delayed(pauseEntreAnnonces);
      }
    } finally {
      _enCours = false;
      _vide?.complete();
      _vide = null;
    }
  }

  void arreter() {
    _actif = false;
    _file.clear();
  }

  void reprendre() => _actif = true;
}
