import 'dart:async';
import 'dart:math';
import 'dart:typed_data';

import 'package:audioplayers/audioplayers.dart';
import 'package:flutter_tts/flutter_tts.dart';

import '../utils/logger.dart';

/// Sonnerie et synthèse vocale.
///
/// Stratégie :
///  1. moteur TTS LOCAL du téléviseur avec une voix française (prioritaire) ;
///  2. à défaut de voix française, audio fourni par l'endpoint existant
///     `GET /api/tts` du serveur DGTT Hub ;
///  3. à défaut, voix par défaut du téléviseur.
/// Aucune méthode ne lève d'exception : une panne audio n'affecte jamais
/// l'affichage.
class AudioService {
  final FlutterTts _tts = FlutterTts();
  final AudioPlayer _lecteur = AudioPlayer(playerId: 'dgtt-annonces');

  bool _ttsPret = false;
  bool _voixFrancaise = false;
  late final Uint8List _sonnerie = genererSonnerie();

  bool get voixFrancaiseDisponible => _voixFrancaise;

  Future<void> initialiser() async {
    try {
      await _lecteur.setReleaseMode(ReleaseMode.stop);
    } catch (e) {
      Logger.avert('Audio : configuration du lecteur impossible ($e)');
    }
    await _initialiserTts();
  }

  Future<void> _initialiserTts() async {
    try {
      await _tts.awaitSpeakCompletion(true);
      _voixFrancaise = false;
      for (final langue in const ['fr-FR', 'fr-CA', 'fr-BE', 'fr-CH', 'fr']) {
        final dispo = await _tts.isLanguageAvailable(langue);
        if (dispo == true) {
          await _tts.setLanguage(langue);
          _voixFrancaise = true;
          break;
        }
      }
      await _tts.setSpeechRate(0.45);
      await _tts.setPitch(1.0);
      await _tts.setVolume(1.0);
      _ttsPret = true;
      Logger.info('TTS prêt (voix française : ${_voixFrancaise ? 'oui' : 'non'})');
    } catch (e) {
      _ttsPret = false;
      Logger.avert('TTS indisponible ($e)');
    }
  }

  /// Sonnerie « ding-dong » (~1,6 s), générée localement.
  Future<void> jouerSonnerie() async {
    try {
      final fin = _lecteur.onPlayerComplete.first;
      await _lecteur.play(BytesSource(_sonnerie, mimeType: 'audio/wav'));
      await fin.timeout(const Duration(seconds: 4));
    } catch (e) {
      Logger.avert('Sonnerie impossible ($e)');
    }
  }

  /// Prononce [texte]. [urlSecours] : audio serveur si pas de voix française.
  Future<void> annoncer(String texte, {Uri? urlSecours}) async {
    if (_ttsPret && _voixFrancaise) {
      if (await _parlerLocal(texte)) return;
    }
    if (urlSecours != null && await _lireUrl(urlSecours)) return;
    if (_ttsPret) await _parlerLocal(texte);
  }

  Future<bool> _parlerLocal(String texte) async {
    try {
      final resultat = await _tts.speak(texte).timeout(const Duration(seconds: 25));
      return resultat == 1 || resultat == true;
    } catch (e) {
      Logger.avert('TTS : erreur ($e), réinitialisation');
      try {
        await _tts.stop();
      } catch (_) {}
      await _initialiserTts();
      return false;
    }
  }

  Future<bool> _lireUrl(Uri url) async {
    try {
      final fin = _lecteur.onPlayerComplete.first;
      await _lecteur.play(UrlSource(url.toString()));
      await fin.timeout(const Duration(seconds: 25));
      return true;
    } catch (e) {
      Logger.avert('Audio serveur indisponible ($e)');
      try {
        await _lecteur.stop();
      } catch (_) {}
      return false;
    }
  }

  Future<void> arreter() async {
    try {
      await _tts.stop();
      await _lecteur.stop();
    } catch (_) {}
  }

  Future<void> liberer() async {
    await arreter();
    try {
      await _lecteur.dispose();
    } catch (_) {}
  }

  /// WAV PCM 16 bits mono 22,05 kHz : deux notes (ré 587 Hz puis si 494 Hz)
  /// à décroissance exponentielle — même sonnerie que l'écran web.
  static Uint8List genererSonnerie({int frequence = 22050}) {
    const duree = 1.6;
    final n = (frequence * duree).round();
    final echantillons = Float64List(n);

    void note(double hz, double debut, double longueur, double volume) {
      final i0 = (debut * frequence).round();
      final i1 = min(n, ((debut + longueur) * frequence).round());
      for (var i = i0; i < i1; i++) {
        final t = (i - i0) / frequence;
        final enveloppe = volume * pow(0.001 / volume, t / longueur);
        echantillons[i] += enveloppe * sin(2 * pi * hz * t);
      }
    }

    note(587, 0.0, 0.7, 0.6);
    note(494, 0.55, 0.9, 0.6);

    final donnees = ByteData(44 + n * 2);
    void ecrireTexte(int offset, String s) {
      for (var i = 0; i < s.length; i++) {
        donnees.setUint8(offset + i, s.codeUnitAt(i));
      }
    }

    ecrireTexte(0, 'RIFF');
    donnees.setUint32(4, 36 + n * 2, Endian.little);
    ecrireTexte(8, 'WAVE');
    ecrireTexte(12, 'fmt ');
    donnees.setUint32(16, 16, Endian.little);
    donnees.setUint16(20, 1, Endian.little); // PCM
    donnees.setUint16(22, 1, Endian.little); // mono
    donnees.setUint32(24, frequence, Endian.little);
    donnees.setUint32(28, frequence * 2, Endian.little);
    donnees.setUint16(32, 2, Endian.little);
    donnees.setUint16(34, 16, Endian.little);
    ecrireTexte(36, 'data');
    donnees.setUint32(40, n * 2, Endian.little);
    for (var i = 0; i < n; i++) {
      final v = (echantillons[i].clamp(-1.0, 1.0) * 32767).round();
      donnees.setInt16(44 + i * 2, v, Endian.little);
    }
    return donnees.buffer.asUint8List();
  }
}
