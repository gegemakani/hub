import 'package:flutter/material.dart';
import 'package:provider/provider.dart';

import '../config/server_config.dart';
import '../services/orchestrateur_service.dart';
import '../theme/app_theme.dart';
import '../utils/logger.dart';

/// Configuration du serveur sur le téléviseur, protégée par code PIN.
/// Permet de changer d'adresse serveur sans reconstruire l'APK.
class SettingsScreen extends StatefulWidget {
  const SettingsScreen({super.key});

  @override
  State<SettingsScreen> createState() => _SettingsScreenState();
}

class _SettingsScreenState extends State<SettingsScreen> {
  bool _deverrouille = false;
  final _pin = TextEditingController();
  String? _erreurPin;

  late final OrchestrateurService _orch = context.read<OrchestrateurService>();
  late final _api = TextEditingController(text: _orch.config.apiBaseUrl);
  late final _hote = TextEditingController(text: _orch.config.wsHost);
  late final _port = TextEditingController(text: '${_orch.config.wsPort}');
  late final _cle = TextEditingController(text: _orch.config.reverbKey);
  late bool _wss = _orch.config.wsSecure;

  String? _resultat;
  bool _enCours = false;

  @override
  void dispose() {
    for (final c in [_pin, _api, _hote, _port, _cle]) {
      c.dispose();
    }
    super.dispose();
  }

  ServerConfig _lireFormulaire() => ServerConfig(
        apiBaseUrl: _api.text.trim(),
        wsHost: _hote.text.trim(),
        wsPort: int.tryParse(_port.text.trim()) ?? 0,
        wsSecure: _wss,
        reverbKey: _cle.text.trim(),
      );

  void _verifierPin() {
    if (_pin.text.trim() == ServerConfig.codePin) {
      setState(() => _deverrouille = true);
    } else {
      setState(() => _erreurPin = 'Code incorrect');
      Logger.avert('Configuration : code PIN incorrect');
    }
  }

  Future<void> _tester() async {
    final config = _lireFormulaire();
    final erreur = config.valider();
    if (erreur != null) {
      setState(() => _resultat = '❌ $erreur');
      return;
    }
    setState(() {
      _enCours = true;
      _resultat = 'Test en cours…';
    });
    try {
      final appels = await _orch.api.derniersAppels(config);
      setState(() => _resultat = '✅ Serveur joignable — ${appels.length} appel(s) en attente.'
          '${config.estChiffree ? '' : '\n⚠ Liaison NON chiffrée (HTTP/WS) : réservé au réseau local.'}');
    } catch (e) {
      setState(() => _resultat = '❌ Serveur injoignable : $e');
    } finally {
      setState(() => _enCours = false);
    }
  }

  Future<void> _enregistrer() async {
    final config = _lireFormulaire();
    final erreur = config.valider();
    if (erreur != null) {
      setState(() => _resultat = '❌ $erreur');
      return;
    }
    await _orch.appliquerConfig(config);
    if (mounted) Navigator.of(context).pop();
  }

  @override
  Widget build(BuildContext context) {
    final e = Echelle.de(context);
    final style = TextStyle(color: AppColors.texte, fontSize: 24 * e);

    InputDecoration deco(String label, {String? aide}) => InputDecoration(
          labelText: label,
          helperText: aide,
          labelStyle: TextStyle(color: AppColors.texteSecondaire, fontSize: 20 * e),
          helperStyle: TextStyle(color: AppColors.texteDiscret, fontSize: 16 * e),
          filled: true,
          fillColor: AppColors.carte,
          border: OutlineInputBorder(borderRadius: BorderRadius.circular(12 * e)),
          focusedBorder: OutlineInputBorder(
            borderRadius: BorderRadius.circular(12 * e),
            borderSide: BorderSide(color: AppColors.accent, width: 3 * e),
          ),
        );

    return Scaffold(
      appBar: AppBar(
        backgroundColor: AppColors.entete,
        title: Text('Configuration du serveur', style: TextStyle(fontSize: 28 * e)),
      ),
      body: FocusTraversalGroup(
        child: SingleChildScrollView(
          padding: EdgeInsets.symmetric(horizontal: 160 * e, vertical: 40 * e),
          child: !_deverrouille
              ? Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text('Saisissez le code PIN de configuration', style: style),
                    SizedBox(height: 20 * e),
                    SizedBox(
                      width: 420 * e,
                      child: TextField(
                        controller: _pin,
                        autofocus: true,
                        obscureText: true,
                        keyboardType: TextInputType.number,
                        style: style,
                        decoration: deco('Code PIN').copyWith(errorText: _erreurPin),
                        onSubmitted: (_) => _verifierPin(),
                      ),
                    ),
                    SizedBox(height: 24 * e),
                    Row(children: [
                      FilledButton(onPressed: _verifierPin, child: Text('Valider', style: TextStyle(fontSize: 22 * e))),
                      SizedBox(width: 16 * e),
                      OutlinedButton(onPressed: () => Navigator.of(context).pop(), child: Text('Retour', style: TextStyle(fontSize: 22 * e))),
                    ]),
                  ],
                )
              : Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: [
                    TextField(controller: _api, autofocus: true, style: style,
                        decoration: deco('Adresse du serveur DGTT Hub', aide: 'Ex. https://dgtt.gouv.cg ou http://192.168.1.50:8000')),
                    SizedBox(height: 18 * e),
                    Row(children: [
                      Expanded(
                        flex: 3,
                        child: TextField(controller: _hote, style: style,
                            decoration: deco('Hôte Reverb (WebSocket)', aide: 'Vide = même hôte que le serveur')),
                      ),
                      SizedBox(width: 18 * e),
                      Expanded(
                        child: TextField(controller: _port, style: style, keyboardType: TextInputType.number,
                            decoration: deco('Port', aide: '443 (wss) / 8080 (ws)')),
                      ),
                    ]),
                    SizedBox(height: 18 * e),
                    TextField(controller: _cle, style: style,
                        decoration: deco('Clé publique Reverb', aide: 'Valeur REVERB_APP_KEY du serveur (clé publique)')),
                    SizedBox(height: 12 * e),
                    SwitchListTile(
                      value: _wss,
                      onChanged: (v) => setState(() => _wss = v),
                      title: Text('Liaison WebSocket chiffrée (wss://)', style: style),
                      subtitle: Text('Obligatoire en production', style: TextStyle(color: AppColors.texteDiscret, fontSize: 18 * e)),
                    ),
                    SizedBox(height: 18 * e),
                    Row(children: [
                      FilledButton.icon(
                        onPressed: _enCours ? null : _tester,
                        icon: const Icon(Icons.network_check),
                        label: Text('Tester la connexion', style: TextStyle(fontSize: 22 * e)),
                      ),
                      SizedBox(width: 16 * e),
                      FilledButton.icon(
                        onPressed: _enCours ? null : _enregistrer,
                        icon: const Icon(Icons.save),
                        label: Text('Enregistrer', style: TextStyle(fontSize: 22 * e)),
                      ),
                      SizedBox(width: 16 * e),
                      OutlinedButton(
                        onPressed: () => Navigator.of(context).pop(),
                        child: Text('Annuler', style: TextStyle(fontSize: 22 * e)),
                      ),
                    ]),
                    if (_resultat != null) ...[
                      SizedBox(height: 20 * e),
                      Text(_resultat!, style: style),
                    ],
                    SizedBox(height: 32 * e),
                    Text('Journal technique (diagnostic)',
                        style: TextStyle(color: AppColors.texteSecondaire, fontSize: 20 * e)),
                    SizedBox(height: 8 * e),
                    Container(
                      padding: EdgeInsets.all(14 * e),
                      color: AppColors.fondProfond,
                      child: Text(
                        Logger.entrees.reversed.take(25).join('\n'),
                        style: TextStyle(color: AppColors.texteDiscret, fontSize: 14 * e, fontFamily: 'monospace'),
                      ),
                    ),
                  ],
                ),
        ),
      ),
    );
  }
}
