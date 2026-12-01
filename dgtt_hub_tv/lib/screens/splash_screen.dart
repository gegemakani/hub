import 'dart:async';

import 'package:flutter/material.dart';
import 'package:provider/provider.dart';

import '../config/app_config.dart';
import '../services/orchestrateur_service.dart';
import '../theme/app_theme.dart';
import '../utils/error_handler.dart';
import '../widgets/header_widget.dart';
import 'recovery_screen.dart';
import 'tv_queue_screen.dart';

/// Écran de démarrage institutionnel. Initialise les services puis bascule
/// vers l'écran de file d'attente. En cas d'échec : écran de secours
/// (jamais d'écran blanc).
class SplashScreen extends StatefulWidget {
  const SplashScreen({super.key});

  @override
  State<SplashScreen> createState() => _SplashScreenState();
}

class _SplashScreenState extends State<SplashScreen> {
  String _etape = 'Démarrage de l’application…';

  @override
  void initState() {
    super.initState();
    unawaited(_demarrer());
  }

  Future<void> _demarrer() async {
    final orchestrateur = context.read<OrchestrateurService>();
    try {
      final minimum = Future<void>.delayed(const Duration(milliseconds: 1800));
      setState(() => _etape = 'Chargement de la configuration…');
      await orchestrateur.initialiser().timeout(const Duration(seconds: 20));
      if (!mounted) return;
      setState(() => _etape = 'Connexion au serveur DGTT…');
      orchestrateur.demarrer();
      await minimum;
      if (!mounted) return;
      await Navigator.of(context).pushReplacement(
        PageRouteBuilder<void>(
          pageBuilder: (_, _, _) => const TvQueueScreen(),
          transitionsBuilder: (_, a, _, enfant) => FadeTransition(opacity: a, child: enfant),
          transitionDuration: const Duration(milliseconds: 600),
        ),
      );
    } catch (e, st) {
      ErrorHandler.signaler(e, st, contexte: 'Démarrage');
      if (!mounted) return;
      await Navigator.of(context).pushReplacement(
        MaterialPageRoute<void>(builder: (_) => const RecoveryScreen(message: 'Le démarrage a été interrompu.')),
      );
    }
  }

  @override
  Widget build(BuildContext context) {
    final e = Echelle.de(context);
    return Scaffold(
      body: Column(
        children: [
          const BandeauNational(hauteur: 8),
          Expanded(
            child: Center(
              child: Column(
                mainAxisSize: MainAxisSize.min,
                children: [
                  Image.asset('assets/images/armoirie.png', height: 170 * e,
                      errorBuilder: (_, _, _) => SizedBox(height: 170 * e)),
                  SizedBox(height: 28 * e),
                  Image.asset('assets/images/logo_dgtt.png', height: 110 * e,
                      errorBuilder: (_, _, _) => const SizedBox.shrink()),
                  SizedBox(height: 24 * e),
                  Text(
                    AppConfig.nomApplication,
                    style: TextStyle(color: AppColors.texte, fontSize: 64 * e, fontWeight: FontWeight.w900, letterSpacing: 6 * e),
                  ),
                  SizedBox(height: 8 * e),
                  Text(
                    'Accueil et orientation des usagers',
                    style: TextStyle(color: AppColors.texteSecondaire, fontSize: 28 * e),
                  ),
                  SizedBox(height: 56 * e),
                  SizedBox(
                    width: 420 * e,
                    child: LinearProgressIndicator(
                      minHeight: 6 * e,
                      color: AppColors.accent,
                      backgroundColor: AppColors.carteClaire,
                      borderRadius: BorderRadius.circular(6 * e),
                    ),
                  ),
                  SizedBox(height: 20 * e),
                  Text(_etape, style: TextStyle(color: AppColors.texteSecondaire, fontSize: 24 * e)),
                ],
              ),
            ),
          ),
          Padding(
            padding: EdgeInsets.only(bottom: 24 * e),
            child: Text('Version ${AppConfig.version}',
                style: TextStyle(color: AppColors.texteDiscret, fontSize: 18 * e)),
          ),
        ],
      ),
    );
  }
}
