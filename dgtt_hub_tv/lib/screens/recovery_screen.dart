import 'dart:async';

import 'package:flutter/material.dart';

import '../theme/app_theme.dart';
import '../widgets/header_widget.dart';
import 'splash_screen.dart';

/// Écran de secours institutionnel : affiché après une erreur irrécupérable,
/// il relance automatiquement l'application au bout de quelques secondes.
class RecoveryScreen extends StatefulWidget {
  const RecoveryScreen({super.key, required this.message, this.delai = const Duration(seconds: 15)});

  final String message;
  final Duration delai;

  @override
  State<RecoveryScreen> createState() => _RecoveryScreenState();
}

class _RecoveryScreenState extends State<RecoveryScreen> {
  late int _restant = widget.delai.inSeconds;
  Timer? _timer;

  @override
  void initState() {
    super.initState();
    _timer = Timer.periodic(const Duration(seconds: 1), (_) {
      if (!mounted) return;
      if (_restant <= 1) {
        _timer?.cancel();
        unawaited(Navigator.of(context).pushReplacement(MaterialPageRoute<void>(builder: (_) => const SplashScreen())));
      } else {
        setState(() => _restant--);
      }
    });
  }

  @override
  void dispose() {
    _timer?.cancel();
    super.dispose();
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
                  Image.asset('assets/images/logo_dgtt.png', height: 100 * e,
                      errorBuilder: (_, _, _) => const SizedBox.shrink()),
                  SizedBox(height: 40 * e),
                  Icon(Icons.autorenew_rounded, color: AppColors.accent, size: 90 * e),
                  SizedBox(height: 24 * e),
                  Text(
                    'AFFICHAGE EN COURS DE RÉTABLISSEMENT',
                    style: TextStyle(color: AppColors.texte, fontSize: 46 * e, fontWeight: FontWeight.w900),
                  ),
                  SizedBox(height: 14 * e),
                  Text(widget.message, style: TextStyle(color: AppColors.texteSecondaire, fontSize: 26 * e)),
                  SizedBox(height: 10 * e),
                  Text(
                    'Redémarrage automatique dans $_restant s',
                    style: TextStyle(color: AppColors.texteDiscret, fontSize: 24 * e),
                  ),
                ],
              ),
            ),
          ),
        ],
      ),
    );
  }
}
