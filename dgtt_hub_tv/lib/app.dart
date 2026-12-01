import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_localizations/flutter_localizations.dart';
import 'package:provider/provider.dart';

import 'config/app_config.dart';
import 'providers/connectivity_provider.dart';
import 'providers/queue_provider.dart';
import 'screens/splash_screen.dart';
import 'services/orchestrateur_service.dart';
import 'theme/app_theme.dart';

class DgttHubTvApp extends StatefulWidget {
  const DgttHubTvApp({super.key, this.orchestrateur});

  /// Injectable pour les tests.
  final OrchestrateurService? orchestrateur;

  @override
  State<DgttHubTvApp> createState() => _DgttHubTvAppState();
}

class _DgttHubTvAppState extends State<DgttHubTvApp> {
  late final OrchestrateurService _orchestrateur = widget.orchestrateur ?? OrchestrateurService();

  @override
  void dispose() {
    _orchestrateur.liberer();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    return MultiProvider(
      providers: [
        Provider<OrchestrateurService>.value(value: _orchestrateur),
        ChangeNotifierProvider<QueueProvider>.value(value: _orchestrateur.file),
        ChangeNotifierProvider<ConnectivityProvider>.value(value: _orchestrateur.etat),
      ],
      child: MaterialApp(
        title: AppConfig.nomApplication,
        debugShowCheckedModeBanner: false,
        theme: AppTheme.theme,
        locale: const Locale('fr', 'FR'),
        supportedLocales: const [Locale('fr', 'FR')],
        localizationsDelegates: const [
          GlobalMaterialLocalizations.delegate,
          GlobalWidgetsLocalizations.delegate,
          GlobalCupertinoLocalizations.delegate,
        ],
        // Télécommande : le bouton central (« select ») active l'élément focalisé
        shortcuts: {
          ...WidgetsApp.defaultShortcuts,
          const SingleActivator(LogicalKeyboardKey.select): const ActivateIntent(),
        },
        home: const SplashScreen(),
      ),
    );
  }
}
