import 'package:flutter/material.dart';

/// Identité visuelle — reprend l'écran web `/display/queue`
/// (fond bleu nuit institutionnel, accents jaunes) et les couleurs nationales.
class AppColors {
  const AppColors._();

  static const Color fond = Color(0xFF0D1B3E);
  static const Color fondProfond = Color(0xFF07122B);
  static const Color carte = Color(0xFF13244F);
  static const Color carteClaire = Color(0xFF1B3166);
  static const Color entete = Color(0xFF1E3A8A);
  static const Color bordure = Color(0xFF2A4A9A);
  static const Color accent = Color(0xFFFACC15);
  static const Color accentFonce = Color(0xFFEAB308);
  static const Color texte = Color(0xFFFFFFFF);
  static const Color texteSecondaire = Color(0xFF93C5FD);
  static const Color texteDiscret = Color(0xFF94A3B8);
  static const Color succes = Color(0xFF4ADE80);
  static const Color alerte = Color(0xFFFB923C);
  static const Color danger = Color(0xFFEF4444);

  // Drapeau de la République du Congo
  static const Color vertCongo = Color(0xFF009543);
  static const Color jauneCongo = Color(0xFFFBDE4A);
  static const Color rougeCongo = Color(0xFFDC241F);
}

/// Mise à l'échelle : toutes les dimensions sont exprimées pour un écran
/// 1080 p et multipliées par ce facteur (720 p → 0,67 ; 4K → 2).
class Echelle {
  const Echelle._();

  static double de(BuildContext context) {
    final taille = MediaQuery.sizeOf(context);
    final parHauteur = taille.height / 1080;
    final parLargeur = taille.width / 1920;
    return (parHauteur < parLargeur ? parHauteur : parLargeur).clamp(0.4, 4.0);
  }

  /// Marges de sécurité TV (overscan) : 5 % horizontal, 4 % vertical.
  static EdgeInsets margesSecurite(BuildContext context) {
    final t = MediaQuery.sizeOf(context);
    return EdgeInsets.symmetric(horizontal: t.width * 0.035, vertical: t.height * 0.035);
  }
}

class AppTheme {
  const AppTheme._();

  static ThemeData get theme => ThemeData(
        useMaterial3: true,
        brightness: Brightness.dark,
        scaffoldBackgroundColor: AppColors.fond,
        canvasColor: AppColors.fond,
        colorScheme: const ColorScheme.dark(
          primary: AppColors.accent,
          surface: AppColors.carte,
          onPrimary: AppColors.fond,
          onSurface: AppColors.texte,
        ),
        fontFamily: 'Roboto',
        focusColor: AppColors.accent.withValues(alpha: 0.35),
      );
}
