import 'dart:collection';

import 'package:flutter/foundation.dart';

/// Journal technique en mémoire (diagnostic), borné pour ne pas grossir
/// pendant un fonctionnement de plusieurs jours. Ne contient aucune donnée
/// personnelle au-delà du numéro de dossier.
class Logger {
  Logger._();

  static const int _max = 300;
  static final ListQueue<String> _entrees = ListQueue<String>();

  static List<String> get entrees => List.unmodifiable(_entrees);

  static void info(String msg) => _ecrire('INFO', msg);
  static void avert(String msg) => _ecrire('AVERT', msg);
  static void erreur(String msg, [Object? e, StackTrace? st]) =>
      _ecrire('ERREUR', e == null ? msg : '$msg : $e');

  static void _ecrire(String niveau, String msg) {
    final ligne = '${DateTime.now().toIso8601String()} [$niveau] $msg';
    _entrees.addLast(ligne);
    while (_entrees.length > _max) {
      _entrees.removeFirst();
    }
    if (kDebugMode) debugPrint(ligne);
  }
}
