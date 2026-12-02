import 'package:dgtt_hub_tv/models/ticket_model.dart';
import 'package:dgtt_hub_tv/providers/connectivity_provider.dart';
import 'package:dgtt_hub_tv/providers/queue_provider.dart';
import 'package:dgtt_hub_tv/screens/tv_queue_screen.dart';
import 'package:dgtt_hub_tv/theme/app_theme.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:intl/date_symbol_data_local.dart';
import 'package:provider/provider.dart';

Widget ecran(QueueProvider file, ConnectivityProvider etat) => MultiProvider(
      providers: [
        ChangeNotifierProvider.value(value: file),
        ChangeNotifierProvider.value(value: etat),
      ],
      child: MaterialApp(theme: AppTheme.theme, home: const TvQueueScreen()),
    );

QueueProvider fileAvec(List<TicketModel> tickets) {
  final f = QueueProvider(annoncer: (_) {}, retirerAnnonce: (_) {});
  f.restaurer(tickets);
  return f;
}

TicketModel t(String numero, String nom, String guichet, {int minutes = 0}) => TicketModel(
      numero: numero,
      nom: nom,
      guichet: guichet,
      calledAt: DateTime.now().subtract(Duration(minutes: minutes)),
    );

Future<void> taille(WidgetTester tester, Size s) async {
  tester.view.physicalSize = s;
  tester.view.devicePixelRatio = 1;
  addTearDown(tester.view.reset);
}

void main() {
  setUpAll(() => initializeDateFormatting('fr_FR'));

  testWidgets('sans appel : « EN ATTENTE DU PROCHAIN APPEL » (jamais vide)', (tester) async {
    await taille(tester, const Size(1920, 1080));
    await tester.pumpWidget(ecran(fileAvec([]), ConnectivityProvider()));
    await tester.pump(const Duration(seconds: 1));
    expect(find.text('EN ATTENTE DU PROCHAIN APPEL'), findsOneWidget);
    expect(find.text('ACCUEIL ET ORIENTATION DES USAGERS'), findsOneWidget);
    expect(find.textContaining('MERCI DE PRÉPARER VOS DOCUMENTS'), findsOneWidget);
  });

  testWidgets('appel en cours : nom en majuscules et guichet', (tester) async {
    await taille(tester, const Size(1920, 1080));
    final file = fileAvec([t('PC-N-2026-00006', 'Jean-Pierre Mabiala', 'Guichet 04')]);
    await tester.pumpWidget(ecran(file, ConnectivityProvider()));
    await tester.pump(const Duration(seconds: 1));
    expect(find.text('APPEL EN COURS'), findsOneWidget);
    expect(find.text('JEAN-PIERRE MABIALA'), findsWidgets);
    expect(find.text('GUICHET N°4'), findsWidgets);
  });

  testWidgets('caisse et biométrie distinguées', (tester) async {
    await taille(tester, const Size(1920, 1080));
    final file = fileAvec([
      t('A', 'Usager Un', 'Caisse'),
      t('B', 'Usager Deux', 'Biométrie', minutes: 1),
    ]);
    await tester.pumpWidget(ecran(file, ConnectivityProvider()));
    await tester.pump(const Duration(seconds: 1));
    expect(find.text('SE RENDRE À : CAISSE'), findsOneWidget);
    expect(find.text('BIOMÉTRIE'), findsOneWidget);
  });

  testWidgets('serveur injoignable : message affiché, appels conservés', (tester) async {
    await taille(tester, const Size(1920, 1080));
    final etat = ConnectivityProvider()..synchroEchouee();
    await tester.pumpWidget(ecran(fileAvec([t('A', 'Usager Un', 'Guichet 02')]), etat));
    await tester.pump(const Duration(seconds: 1));
    expect(find.text('IMPOSSIBLE DE JOINDRE LE SERVEUR DGTT – RECONNEXION EN COURS'), findsOneWidget);
    expect(find.text('USAGER UN'), findsWidgets);
    expect(find.text('Données non actualisées'), findsOneWidget);
  });

  for (final s in const [Size(1280, 720), Size(1920, 1080), Size(3840, 2160)]) {
    testWidgets('15 appels sans débordement en ${s.width.toInt()}×${s.height.toInt()}', (tester) async {
      await taille(tester, s);
      final file = fileAvec([
        for (var i = 0; i < 15; i++)
          t('N$i', 'Prénom Composé Nom De Famille Très Long $i', i.isEven ? 'Guichet ${i % 12 + 1}' : 'Caisse', minutes: i),
      ]);
      await tester.pumpWidget(ecran(file, ConnectivityProvider()..majReseau(false)));
      await tester.pump(const Duration(seconds: 1));
      expect(tester.takeException(), isNull); // aucun débordement de mise en page
      expect(find.text('DERNIERS APPELS'), findsOneWidget);
    });
  }
}
