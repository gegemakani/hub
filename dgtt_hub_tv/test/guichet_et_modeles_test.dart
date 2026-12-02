import 'dart:convert';

import 'package:dgtt_hub_tv/config/server_config.dart';
import 'package:dgtt_hub_tv/models/queue_event_model.dart';
import 'package:dgtt_hub_tv/models/ticket_model.dart';
import 'package:dgtt_hub_tv/services/audio_service.dart';
import 'package:dgtt_hub_tv/utils/guichet_utils.dart';
import 'package:flutter_test/flutter_test.dart';

void main() {
  group('GuichetUtils (règles portées de /display/queue)', () {
    test('guichets numérotés', () {
      expect(GuichetUtils.libelle('Guichet 04'), 'GUICHET N°4');
      expect(GuichetUtils.libelle('G4'), 'GUICHET N°4');
      expect(GuichetUtils.destinationVocale('Guichet 04'), 'au guichet numéro 4');
      expect(GuichetUtils.couleur('Guichet 04'), GuichetUtils.palette[3]); // violet, comme le web
      expect(GuichetUtils.couleur('G09'), GuichetUtils.palette[0]); // cycle de 8
    });

    test('caisse et biométrie', () {
      expect(GuichetUtils.type('Caisse'), TypeGuichet.caisse);
      expect(GuichetUtils.type('CAISSE'), TypeGuichet.caisse);
      expect(GuichetUtils.libelle('Caisse'), 'CAISSE');
      expect(GuichetUtils.destinationVocale('Caisse'), 'à la caisse');
      expect(GuichetUtils.type('Biométrie'), TypeGuichet.biometrie);
      expect(GuichetUtils.type('BIO'), TypeGuichet.biometrie);
      expect(GuichetUtils.libelle('BIO'), 'BIOMÉTRIE');
      expect(GuichetUtils.destinationVocale('Biométrie'), 'au service de biométrie');
    });

    test('texte de l’annonce', () {
      expect(
        GuichetUtils.texteAnnonce('JEAN-PIERRE MABIALA', 'Guichet 04'),
        'Jean-Pierre Mabiala, veuillez vous rendre au guichet numéro 4.',
      );
      expect(
        GuichetUtils.texteAnnonce('Marie LOEMBA', 'Caisse'),
        'Marie Loemba, veuillez vous rendre à la caisse.',
      );
    });
  });

  group('Modèles', () {
    test('TicketModel depuis la charge utile serveur', () {
      final t = TicketModel.depuisJson({
        'numero': 'PC-N-2026-00006',
        'nom': 'Marie LOEMBA',
        'guichet': 'Guichet 04',
        'priorite': false,
        'called_at': '2026-11-18T20:03:31+01:00',
      })!;
      expect(t.numero, 'PC-N-2026-00006');
      expect(t.calledAt.toUtc(), DateTime.utc(2026, 11, 18, 19, 3, 31));
      expect(TicketModel.depuisJson(t.versJson()), t);
    });

    test('TicketModel sans numéro rejeté, sans called_at daté maintenant', () {
      expect(TicketModel.depuisJson({'nom': 'X'}), isNull);
      final m = DateTime(2026, 1, 1, 10);
      expect(TicketModel.depuisJson({'numero': 'A', 'guichet': 'G1'}, maintenant: m)!.calledAt, m);
    });

    test('QueueEventModel décode un message Pusher', () {
      final e = QueueEventModel.depuisMessage({
        'event': 'TicketCalled',
        'channel': 'queue-display',
        'data': jsonEncode({'numero': 'A', 'nom': 'B', 'guichet': 'G1'}),
      })!;
      expect(e.type, TypeEvenementFile.appel);
      expect(e.donnees['numero'], 'A');

      expect(QueueEventModel.depuisMessage({'event': 'TicketRemoved', 'channel': 'queue-display', 'data': '{"numero":"A"}'})!.type,
          TypeEvenementFile.retrait);
      expect(QueueEventModel.depuisMessage({'event': 'TicketCalled', 'channel': 'autre', 'data': '{}'}), isNull);
      expect(QueueEventModel.depuisMessage({'event': 'pusher:ping'}), isNull);
    });
  });

  group('ServerConfig', () {
    test('URL WebSocket Reverb (protocole Pusher 7)', () {
      const c = ServerConfig(apiBaseUrl: 'https://dgtt.gouv.cg/', wsHost: '', wsPort: 443, wsSecure: true, reverbKey: 'cle');
      expect(c.urlWebSocket.toString(), startsWith('wss://dgtt.gouv.cg:443/app/cle?protocol=7'));
      expect(c.urlFileAttente.toString(), 'https://dgtt.gouv.cg/api/display/queue/recent');
      expect(c.estChiffree, isTrue);
      expect(c.valider(), isNull);
    });

    test('validation et persistance', () {
      const c = ServerConfig(apiBaseUrl: 'pas une url', wsHost: '', wsPort: 0, wsSecure: false, reverbKey: '');
      expect(c.valider(), isNotNull);
      const ok = ServerConfig(apiBaseUrl: 'http://192.168.1.50:8000', wsHost: '', wsPort: 8080, wsSecure: false, reverbKey: 'k');
      expect(ServerConfig.decoder(ok.encoder())!.apiBaseUrl, ok.apiBaseUrl);
      expect(ok.estChiffree, isFalse);
    });
  });

  test('Sonnerie : fichier WAV valide de 1,6 s', () {
    final wav = AudioService.genererSonnerie();
    expect(String.fromCharCodes(wav.sublist(0, 4)), 'RIFF');
    expect(String.fromCharCodes(wav.sublist(8, 12)), 'WAVE');
    expect(wav.length, 44 + (22050 * 1.6).round() * 2);
  });
}
