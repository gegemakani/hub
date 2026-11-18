import 'dart:async';

import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:provider/provider.dart';

import '../providers/connectivity_provider.dart';
import '../providers/queue_provider.dart';
import '../theme/app_theme.dart';
import '../widgets/connection_status_widget.dart';
import '../widgets/current_call_widget.dart';
import '../widgets/footer_widget.dart';
import '../widgets/header_widget.dart';
import '../widgets/recent_calls_widget.dart';
import 'settings_screen.dart';

/// Écran principal d'affichage de la file d'attente.
///
/// Télécommande : touche MENU (ou appui long de 3 s sur OK) → configuration
/// protégée par code PIN. Aucune autre interaction n'est nécessaire.
class TvQueueScreen extends StatefulWidget {
  const TvQueueScreen({super.key});

  @override
  State<TvQueueScreen> createState() => _TvQueueScreenState();
}

class _TvQueueScreenState extends State<TvQueueScreen> {
  Timer? _rafraichissement;
  DateTime? _appuiOkDepuis;

  @override
  void initState() {
    super.initState();
    // Met à jour les mentions « NOUVEAU » qui expirent avec le temps
    _rafraichissement = Timer.periodic(const Duration(seconds: 5), (_) {
      if (mounted) setState(() {});
    });
  }

  @override
  void dispose() {
    _rafraichissement?.cancel();
    super.dispose();
  }

  KeyEventResult _surTouche(FocusNode _, KeyEvent evenement) {
    final cle = evenement.logicalKey;
    if (evenement is KeyDownEvent &&
        (cle == LogicalKeyboardKey.contextMenu || cle == LogicalKeyboardKey.settings || cle == LogicalKeyboardKey.f1)) {
      _ouvrirConfiguration();
      return KeyEventResult.handled;
    }
    final estOk = cle == LogicalKeyboardKey.select || cle == LogicalKeyboardKey.enter;
    if (estOk) {
      if (evenement is KeyDownEvent) _appuiOkDepuis = DateTime.now();
      if (evenement is KeyRepeatEvent && _appuiOkDepuis != null &&
          DateTime.now().difference(_appuiOkDepuis!) > const Duration(seconds: 3)) {
        _appuiOkDepuis = null;
        _ouvrirConfiguration();
      }
      if (evenement is KeyUpEvent) _appuiOkDepuis = null;
      return KeyEventResult.handled;
    }
    return KeyEventResult.ignored;
  }

  void _ouvrirConfiguration() {
    unawaited(Navigator.of(context).push(MaterialPageRoute<void>(builder: (_) => const SettingsScreen())));
  }

  @override
  Widget build(BuildContext context) {
    final e = Echelle.de(context);
    final file = context.watch<QueueProvider>();
    final perime = context.select<ConnectivityProvider, bool>((c) => c.donneesPerimees);
    final enCours = file.appelEnCours;

    return Focus(
      autofocus: true,
      onKeyEvent: _surTouche,
      child: Scaffold(
        body: DecoratedBox(
          decoration: const BoxDecoration(
            gradient: LinearGradient(
              begin: Alignment.topCenter,
              end: Alignment.bottomCenter,
              colors: [AppColors.fond, AppColors.fondProfond],
            ),
          ),
          child: Column(
            children: [
              const BandeauNational(),
              Expanded(
                child: Padding(
                  padding: Echelle.margesSecurite(context),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    children: [
                      const HeaderWidget(),
                      SizedBox(height: 22 * e),
                      const ConnectionStatusWidget(),
                      Expanded(
                        child: Row(
                          crossAxisAlignment: CrossAxisAlignment.stretch,
                          children: [
                            Expanded(
                              flex: 60,
                              child: CurrentCallWidget(
                                ticket: enCours,
                                estNouveau: enCours != null && file.estNouveau(enCours),
                                // Animation limitée à 10 s : économise le GPU des téléviseurs d'entrée de gamme
                                animer: enCours != null &&
                                    DateTime.now().difference(enCours.calledAt) < const Duration(seconds: 10),
                              ),
                            ),
                            SizedBox(width: 24 * e),
                            Expanded(
                              flex: 40,
                              child: RecentCallsWidget(
                                tickets: file.tickets,
                                estNouveau: file.estNouveau,
                                perime: perime,
                              ),
                            ),
                          ],
                        ),
                      ),
                      SizedBox(height: 20 * e),
                      const FooterWidget(indicateur: ConnectionIndicator()),
                    ],
                  ),
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}
