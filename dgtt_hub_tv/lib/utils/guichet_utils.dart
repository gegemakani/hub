import 'package:flutter/material.dart';

/// Nature du point de service vers lequel l'usager est appelé.
enum TypeGuichet { guichet, caisse, biometrie, autre }

/// Règles d'affichage et d'annonce des guichets — portées fidèlement depuis
/// la page web `/display/queue` (fonctions guichetBadgeLabel, guichetDestination,
/// guichetColor).
class GuichetUtils {
  const GuichetUtils._();

  /// Palette identique à l'écran web (index = numéro de guichet - 1).
  static const List<Color> palette = [
    Color(0xFF3B82F6), // 1 bleu
    Color(0xFF06B6D4), // 2 cyan
    Color(0xFF22C55E), // 3 vert
    Color(0xFFA855F7), // 4 violet
    Color(0xFFF59E0B), // 5 ambre
    Color(0xFFEF4444), // 6 rouge
    Color(0xFFEC4899), // 7 rose
    Color(0xFF8B5CF6), // 8 indigo
  ];

  static const Color couleurCaisse = Color(0xFFEAB308);
  static const Color couleurBiometrie = Color(0xFF14B8A6);

  static String _normaliser(String g) {
    const accents = {'é': 'e', 'è': 'e', 'ê': 'e', 'à': 'a', 'â': 'a', 'î': 'i', 'ô': 'o', 'û': 'u', 'ç': 'c'};
    var s = g.toLowerCase();
    accents.forEach((k, v) => s = s.replaceAll(k, v));
    return s.replaceAll(RegExp(r'\s+'), '');
  }

  static int? numero(String guichet) {
    final chiffres = guichet.replaceAll(RegExp(r'\D'), '');
    if (chiffres.isEmpty) return null;
    return int.tryParse(chiffres);
  }

  static TypeGuichet type(String guichet) {
    if (numero(guichet) != null) return TypeGuichet.guichet;
    final n = _normaliser(guichet);
    if (n.contains('cais')) return TypeGuichet.caisse;
    if (n.contains('bio')) return TypeGuichet.biometrie;
    return TypeGuichet.autre;
  }

  /// Libellé affiché : « GUICHET 04 », « CAISSE », « BIOMÉTRIE ».
  static String libelle(String guichet) {
    switch (type(guichet)) {
      case TypeGuichet.guichet:
        return 'GUICHET ${numero(guichet)!.toString().padLeft(2, '0')}';
      case TypeGuichet.caisse:
        return 'CAISSE';
      case TypeGuichet.biometrie:
        return 'BIOMÉTRIE';
      case TypeGuichet.autre:
        return guichet.toUpperCase();
    }
  }

  /// Destination parlée : « au guichet numéro 4 », « à la caisse »,
  /// « au service de biométrie ».
  static String destinationVocale(String guichet) {
    switch (type(guichet)) {
      case TypeGuichet.guichet:
        return 'au guichet numéro ${numero(guichet)}';
      case TypeGuichet.caisse:
        return 'à la caisse';
      case TypeGuichet.biometrie:
        return 'au service de biométrie';
      case TypeGuichet.autre:
        return 'au guichet $guichet';
    }
  }

  static Color couleur(String guichet) {
    switch (type(guichet)) {
      case TypeGuichet.guichet:
        final n = numero(guichet)!;
        return palette[((n - 1) % palette.length + palette.length) % palette.length];
      case TypeGuichet.caisse:
        return couleurCaisse;
      case TypeGuichet.biometrie:
        return couleurBiometrie;
      case TypeGuichet.autre:
        var h = 0;
        for (final c in guichet.codeUnits) {
          h = (h * 31 + c) & 0x7fffffff;
        }
        return palette[h % palette.length];
    }
  }

  static IconData icone(String guichet) {
    switch (type(guichet)) {
      case TypeGuichet.caisse:
        return Icons.payments_rounded;
      case TypeGuichet.biometrie:
        return Icons.fingerprint_rounded;
      case TypeGuichet.guichet:
      case TypeGuichet.autre:
        return Icons.storefront_rounded;
    }
  }

  /// Nom lisible pour la synthèse vocale : « Jean-Pierre Mabiala ».
  static String nomPourAnnonce(String nom) {
    return nom
        .toLowerCase()
        .split(RegExp(r'\s+'))
        .where((m) => m.isNotEmpty)
        .map((mot) => mot
            .split('-')
            .map((p) => p.isEmpty ? p : p[0].toUpperCase() + p.substring(1))
            .join('-'))
        .join(' ');
  }

  /// Texte complet de l'annonce vocale.
  static String texteAnnonce(String nom, String guichet) =>
      '${nomPourAnnonce(nom)}, veuillez vous rendre ${destinationVocale(guichet)}.';
}
