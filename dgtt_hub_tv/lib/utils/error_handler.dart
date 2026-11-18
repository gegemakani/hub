import 'dart:ui';

import 'package:flutter/foundation.dart';
import 'package:flutter/material.dart';

import '../theme/app_theme.dart';
import 'logger.dart';

/// Gestion globale des erreurs : aucune exception ne doit produire un écran
/// blanc ni arrêter l'application.
///
/// Niveaux couverts :
///  - erreurs du framework (rendu, mise en page) : FlutterError.onError ;
///  - erreurs asynchrones non interceptées : PlatformDispatcher.onError ;
///  - erreurs de zone : runZonedGuarded (main.dart) ;
///  - widget en erreur : ErrorWidget.builder (bloc discret, jamais blanc).
class ErrorHandler {
  const ErrorHandler._();

  static int nombreErreurs = 0;

  static void installer() {
    FlutterError.onError = (FlutterErrorDetails details) {
      signaler(details.exception, details.stack, contexte: details.context?.toString());
      if (kDebugMode) FlutterError.presentError(details);
    };

    PlatformDispatcher.instance.onError = (Object erreur, StackTrace pile) {
      signaler(erreur, pile, contexte: 'PlatformDispatcher');
      return true; // erreur traitée : pas d'arrêt de l'application
    };

    ErrorWidget.builder = (FlutterErrorDetails details) {
      signaler(details.exception, details.stack, contexte: 'ErrorWidget');
      return const _BlocErreur();
    };
  }

  static void signaler(Object erreur, StackTrace? pile, {String? contexte}) {
    nombreErreurs++;
    Logger.erreur('Exception${contexte != null ? ' ($contexte)' : ''}', erreur, pile);
  }
}

/// Remplace un widget défaillant par un bloc sobre aux couleurs de l'application.
class _BlocErreur extends StatelessWidget {
  const _BlocErreur();

  @override
  Widget build(BuildContext context) {
    return const ColoredBox(
      color: AppColors.carte,
      child: Center(
        child: Padding(
          padding: EdgeInsets.all(8),
          child: Text(
            'Affichage momentanément indisponible',
            textDirection: TextDirection.ltr,
            style: TextStyle(color: AppColors.texteDiscret, fontSize: 14, decoration: TextDecoration.none),
          ),
        ),
      ),
    );
  }
}
