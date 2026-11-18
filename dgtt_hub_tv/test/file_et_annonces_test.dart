import 'package:dgtt_hub_tv/models/ticket_model.dart';
import 'package:dgtt_hub_tv/providers/connectivity_provider.dart';
import 'package:dgtt_hub_tv/providers/queue_provider.dart';
import 'package:dgtt_hub_tv/services/announcement_queue_service.dart';
import 'package:dgtt_hub_tv/services/websocket_service.dart';
import 'package:flutter_test/flutter_test.dart';

Map<String, dynamic> appel(String numero, DateTime date, {String guichet = 'Guichet 04'}) => {
      'numero': numero,
      'nom': 'USAGER $numero',
      'guichet': guichet,
      'priorite': false,
      'called_at': date.toUtc().toIso8601String(),
    };

TicketModel ticket(String numero, DateTime date) => TicketModel.depuisJson(appel(numero, date))!;

void main() {
  late DateTime maintenant;
  late List<String> annonces;
  late List<String> retraitsAnnonce;
  late QueueProvider file;

  setUp(() {
    maintenant = DateTime(2026, 11, 18, 10);
    annonces = [];
    retraitsAnnonce = [];
    file = QueueProvider(
      annoncer: (t) => annonces.add(t.numero),
      retirerAnnonce: retraitsAnnonce.add,
      horloge: () => maintenant,
    );
  });

  group('QueueProvider — affichage', () {
    test('le dernier appel est en tête, les autres sont conservés', () {
      file.surAppel(appel('A', maintenant.subtract(const Duration(minutes: 2))));
      file.surAppel(appel('B', maintenant));
      expect(file.tickets.map((t) => t.numero), ['B', 'A']);
      expect(file.appelEnCours!.numero, 'B');
      expect(annonces, ['A', 'B']);
    });

    test('pas de doublon ni de ré-annonce pour un même appel', () {
      final d = maintenant;
      expect(file.surAppel(appel('A', d)), isTrue);
      expect(file.surAppel(appel('A', d)), isFalse); // même événement reçu deux fois
      expect(file.tickets.length, 1);
      expect(annonces, ['A']);
    });

    test('un rappel du même dossier est réaffiché et réannoncé', () {
      file.surAppel(appel('A', maintenant.subtract(const Duration(minutes: 5))));
      file.surAppel(appel('B', maintenant.subtract(const Duration(minutes: 1))));
      file.surAppel(appel('A', maintenant));
      expect(file.tickets.map((t) => t.numero), ['A', 'B']);
      expect(annonces, ['A', 'B', 'A']);
    });

    test('au plus 15 appels', () {
      for (var i = 0; i < 20; i++) {
        file.surAppel(appel('N$i', maintenant.add(Duration(seconds: i))));
      }
      expect(file.tickets.length, 15);
      expect(file.tickets.first.numero, 'N19');
    });

    test('TicketRemoved retire uniquement le dossier concerné et son annonce', () {
      file.surAppel(appel('A', maintenant));
      file.surAppel(appel('B', maintenant.add(const Duration(seconds: 1))));
      file.surRetrait('A');
      expect(file.tickets.map((t) => t.numero), ['B']);
      expect(retraitsAnnonce, ['A']);
    });

    test('restauration locale : affichée sans annonce', () {
      file.restaurer([ticket('A', maintenant)]);
      expect(file.tickets.length, 1);
      expect(annonces, isEmpty);
      // le même appel reçu ensuite n'est pas ré-annoncé
      file.surAppel(appel('A', maintenant));
      expect(annonces, isEmpty);
    });
  });

  group('QueueProvider — réconciliation avec le serveur', () {
    test('après reconnexion : anciens appels affichés SANS annonce, récents annoncés', () {
      file.appliquerServeur([
        ticket('ANCIEN', maintenant.subtract(const Duration(minutes: 10))),
        ticket('RECENT', maintenant.subtract(const Duration(seconds: 20))),
      ]);
      expect(file.tickets.map((t) => t.numero), ['RECENT', 'ANCIEN']);
      expect(annonces, ['RECENT']);
    });

    test('le serveur fait foi : un dossier remis pendant la coupure disparaît', () {
      file.surAppel(appel('A', maintenant));
      file.surAppel(appel('B', maintenant.add(const Duration(seconds: 1))));
      file.appliquerServeur([ticket('B', maintenant.add(const Duration(seconds: 1)))]);
      expect(file.tickets.map((t) => t.numero), ['B']);
      expect(retraitsAnnonce, ['A']);
    });

    test('synchronisations répétées : aucune ré-annonce', () {
      final liste = [ticket('A', maintenant)];
      file.appliquerServeur(liste);
      file.appliquerServeur(liste);
      file.appliquerServeur(liste);
      expect(annonces, ['A']);
    });

    test('liste serveur vide : écran en attente', () {
      file.surAppel(appel('A', maintenant));
      file.appliquerServeur([]);
      expect(file.appelEnCours, isNull);
    });
  });

  group('AnnouncementQueueService', () {
    test('FIFO, sonnerie + annonce + répétition, jamais de chevauchement', () async {
      final journal = <String>[];
      var enCours = 0;
      var maxSimultane = 0;

      Future<void> etape(String nom) async {
        enCours++;
        if (enCours > maxSimultane) maxSimultane = enCours;
        journal.add(nom);
        await Future<void>.delayed(const Duration(milliseconds: 5));
        enCours--;
      }

      final service = AnnouncementQueueService(
        sonnerie: () => etape('ding'),
        parler: (t) => etape('parle ${t.numero}'),
        pauseEntreRepetitions: Duration.zero,
        pauseEntreAnnonces: Duration.zero,
      );

      service.ajouter(ticket('A', maintenant));
      service.ajouter(ticket('B', maintenant)); // arrive pendant la lecture de A : pas perdu
      await service.attendreFin();

      expect(journal, ['ding', 'parle A', 'parle A', 'ding', 'parle B', 'parle B']);
      expect(maxSimultane, 1);
    });

    test('une erreur ou un blocage audio ne bloque pas la file', () async {
      final journal = <String>[];
      final service = AnnouncementQueueService(
        sonnerie: () async => throw Exception('pas de son'),
        parler: (t) async {
          if (t.numero == 'BLOQUE') await Future<void>.delayed(const Duration(seconds: 5));
          journal.add(t.numero);
        },
        pauseEntreRepetitions: Duration.zero,
        pauseEntreAnnonces: Duration.zero,
        delaiMaxEtape: const Duration(milliseconds: 50),
      );
      service.ajouter(ticket('BLOQUE', maintenant));
      service.ajouter(ticket('SUIVANT', maintenant));
      await service.attendreFin();
      expect(journal, ['SUIVANT', 'SUIVANT']);
    });

    test('un dossier retiré de l’écran est retiré de la file vocale', () async {
      final journal = <String>[];
      final service = AnnouncementQueueService(
        sonnerie: () async {},
        parler: (t) async {
          journal.add(t.numero);
          await Future<void>.delayed(const Duration(milliseconds: 10));
        },
        pauseEntreRepetitions: Duration.zero,
        pauseEntreAnnonces: Duration.zero,
      );
      service.ajouter(ticket('A', maintenant));
      service.ajouter(ticket('B', maintenant));
      service.retirer('B');
      await service.attendreFin();
      expect(journal, ['A', 'A']);
    });
  });

  group('ConnectivityProvider — messages', () {
    test('messages selon la situation', () {
      var t = DateTime(2026, 1, 1, 10);
      final c = ConnectivityProvider(horloge: () => t);
      expect(c.message, 'CONNEXION AU SERVEUR EN COURS...');

      c.synchroReussie();
      c.majWebSocket(EtatWebSocket.connecte);
      expect(c.message, isNull);
      expect(c.niveau, NiveauConnexion.nominal);

      c.synchroEchouee();
      expect(c.message, 'IMPOSSIBLE DE JOINDRE LE SERVEUR DGTT – RECONNEXION EN COURS');
      expect(c.donneesPerimees, isTrue);

      t = t.add(const Duration(minutes: 4));
      expect(c.message, startsWith('LE SERVEUR DGTT EST TEMPORAIREMENT INDISPONIBLE'));

      c.majReseau(false);
      expect(c.message, 'CONNEXION INTERNET INDISPONIBLE – TENTATIVE DE RECONNEXION');
      expect(c.niveau, NiveauConnexion.horsLigne);
    });
  });
}
