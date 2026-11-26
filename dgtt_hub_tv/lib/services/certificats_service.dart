import 'dart:convert';
import 'dart:io';

import 'package:flutter/services.dart';

import '../utils/logger.dart';

/// V1.2 — Confiance dans l'autorité de certification interne de la DGTT.
///
/// Sur un réseau local sans nom de domaine public, le serveur DGTT Hub
/// présente un certificat émis par une autorité interne
/// (scripts/tls/creer-autorite-interne.sh). Pour que l'application vérifie ce
/// certificat — sans JAMAIS désactiver la vérification — le certificat PUBLIC
/// de l'autorité peut être embarqué dans l'APK :
///
///     dgtt_hub_tv/assets/certs/dgtt-ca.pem
///
/// Il est alors ajouté aux autorités de confiance du [SecurityContext] par
/// défaut, utilisé par les appels REST (package http) et le WebSocket (WSS).
/// Les autorités publiques du système restent reconnues (Let's Encrypt…).
/// La lecture audio native (Android) utilise la même autorité via
/// network_security_config, généré à la compilation (android/app/build.gradle.kts).
///
/// Un certificat invalide, expiré ou émis pour un autre nom reste REFUSÉ :
/// aucun rappel de contournement des erreurs de certificat n'est installé.
class CertificatsService {
  const CertificatsService._();

  static const String cheminAutorite = 'assets/certs/dgtt-ca.pem';

  /// Ajoute l'autorité interne si elle est embarquée. Retourne `true` si elle
  /// a été installée. Ne lève jamais d'exception (démarrage non bloquant).
  static Future<bool> installerAutoriteInterne({
    AssetBundle? bundle,
    SecurityContext? contexte,
  }) async {
    final String pem;
    try {
      pem = await (bundle ?? rootBundle).loadString(cheminAutorite);
    } catch (_) {
      Logger.info('TLS : aucune autorité interne embarquée (autorités publiques uniquement)');
      return false;
    }

    if (!pem.contains('-----BEGIN CERTIFICATE-----')) {
      Logger.avert('TLS : $cheminAutorite ne contient pas de certificat PEM, ignoré');
      return false;
    }

    try {
      (contexte ?? SecurityContext.defaultContext).setTrustedCertificatesBytes(utf8.encode(pem));
      Logger.info('TLS : autorité de certification interne installée');
      return true;
    } on TlsException catch (e) {
      // Déjà présente (redémarrage à chaud) : la confiance est effective
      if (e.osError?.message.contains('ALREADY') ?? e.toString().contains('ALREADY')) return true;
      Logger.avert('TLS : autorité interne invalide ($e)');
      return false;
    } catch (e) {
      Logger.avert('TLS : autorité interne invalide ($e)');
      return false;
    }
  }
}
