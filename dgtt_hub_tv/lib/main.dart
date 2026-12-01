import 'dart:async';

import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:intl/date_symbol_data_local.dart';

import 'app.dart';
import 'services/certificats_service.dart';
import 'utils/error_handler.dart';

/// DGTT HUB TV — affichage de la file d'attente des usagers (Android TV).
void main() {
  runZonedGuarded<Future<void>>(() async {
    WidgetsFlutterBinding.ensureInitialized();
    ErrorHandler.installer();

    // V1.2 : autorité de certification interne (HTTPS / WSS sur le réseau local)
    await CertificatsService.installerAutoriteInterne();

    try {
      await initializeDateFormatting('fr_FR');
      await SystemChrome.setPreferredOrientations([
        DeviceOrientation.landscapeLeft,
        DeviceOrientation.landscapeRight,
      ]);
      await SystemChrome.setEnabledSystemUIMode(SystemUiMode.immersiveSticky);
    } catch (e, st) {
      // Non bloquant : l'affichage doit démarrer quoi qu'il arrive
      ErrorHandler.signaler(e, st, contexte: 'Préparation');
    }

    runApp(const DgttHubTvApp());
  }, (Object erreur, StackTrace pile) {
    ErrorHandler.signaler(erreur, pile, contexte: 'Zone');
  });
}
