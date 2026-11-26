import 'package:dgtt_hub_tv/models/ticket_model.dart';
import 'package:dgtt_hub_tv/providers/queue_provider.dart';
import 'package:dgtt_hub_tv/utils/guichet_utils.dart';
import 'package:flutter_test/flutter_test.dart';

/// V1.2 — Appels des usagers préenregistrés à la borne : par le NOM,
/// sans numéro de dossier ni de ticket.
Map<String, dynamic> appelBorne(int id, String nom, String annonce, DateTime date) => {
      'numero': '',
      'cle': 'pre-$id',
      'nom': nom,
      'annonce': annonce,
      'guichet': 'Guichet G03',
      'priorite': false,
      'called_at': date.toUtc().toIso8601String(),
    };

void main() {
  final maintenant = DateTime(2026, 11, 27, 10);

  test('un appel de la borne sans numéro est accepté et identifié par sa clé', () {
    final t = TicketModel.depuisJson(appelBorne(12, 'Jean DUPONT', 'Monsieur Jean DUPONT', maintenant))!;
    expect(t.numero, 'pre-12');
    expect(t.numeroDossier, isEmpty, reason: 'aucun numéro affiché');
    expect(t.annonce, 'Monsieur Jean DUPONT');
  });

  test('les anciens appels de dossiers restent compatibles', () {
    final t = TicketModel.depuisJson({'numero': 'PC-N-2026-00009', 'nom': 'Grace MOUANDA', 'guichet': 'Caisse', 'called_at': maintenant.toIso8601String()})!;
    expect(t.numero, 'PC-N-2026-00009');
    expect(t.numeroDossier, 'PC-N-2026-00009');
    expect(t.annonce, isNull);
  });

  test('un appel sans clé ni numéro est ignoré', () {
    expect(TicketModel.depuisJson({'numero': '', 'nom': 'X', 'guichet': 'G01'}), isNull);
  });

  test('deux usagers de la borne ne se confondent pas et un rappel ne crée pas de doublon', () {
    final annonces = <String>[];
    final file = QueueProvider(annoncer: (t) => annonces.add(t.numero), retirerAnnonce: (_) {}, horloge: () => maintenant);
    file.surAppel(appelBorne(1, 'Jean DUPONT', 'Monsieur Jean DUPONT', maintenant.subtract(const Duration(minutes: 1))));
    file.surAppel(appelBorne(2, 'Grâce MOUANDA', 'Madame Grâce MOUANDA', maintenant));
    file.surAppel(appelBorne(1, 'Jean DUPONT', 'Monsieur Jean DUPONT', maintenant.add(const Duration(seconds: 30))));
    expect(file.tickets.map((t) => t.numero), ['pre-1', 'pre-2']);
    expect(annonces, ['pre-1', 'pre-2', 'pre-1'], reason: 'le rappel est annoncé à nouveau');

    file.surRetrait('pre-1');
    expect(file.tickets.map((t) => t.numero), ['pre-2']);
  });

  test("l'annonce utilise la civilité et le nom, jamais de numéro", () {
    final t = TicketModel.depuisJson(appelBorne(7, 'Jean DUPONT', 'Monsieur Jean DUPONT', maintenant))!;
    final texte = GuichetUtils.texteAnnonce(t.annonce ?? t.nom, t.guichet);
    expect(texte, startsWith('Monsieur Jean Dupont, veuillez vous rendre'));
    expect(texte, isNot(contains('pre-')));
  });

  test('la sauvegarde locale conserve la clé et l\'annonce', () {
    final t = TicketModel.depuisJson(appelBorne(3, 'Jean DUPONT', 'Monsieur Jean DUPONT', maintenant))!;
    final relu = TicketModel.depuisJson(t.versJson())!;
    expect(relu.numero, 'pre-3');
    expect(relu.annonce, 'Monsieur Jean DUPONT');
    expect(relu.numeroDossier, isEmpty);
  });
}
