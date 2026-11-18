import 'package:flutter/material.dart';
import 'package:provider/provider.dart';

import '../providers/connectivity_provider.dart';
import '../theme/app_theme.dart';
import '../utils/date_formatter.dart';

/// Indicateur de connexion discret (pastille + libellé court) placé dans le pied de page.
class ConnectionIndicator extends StatelessWidget {
  const ConnectionIndicator({super.key});

  @override
  Widget build(BuildContext context) {
    final e = Echelle.de(context);
    final etat = context.watch<ConnectivityProvider>();
    final (couleur, libelle) = switch (etat.niveau) {
      NiveauConnexion.nominal => (AppColors.succes, 'EN LIGNE'),
      NiveauConnexion.degrade => (AppColors.alerte, 'LIAISON…'),
      NiveauConnexion.horsLigne => (AppColors.danger, 'HORS LIGNE'),
    };
    return Row(
      mainAxisSize: MainAxisSize.min,
      children: [
        Container(
          width: 14 * e,
          height: 14 * e,
          decoration: BoxDecoration(color: couleur, shape: BoxShape.circle),
        ),
        SizedBox(width: 10 * e),
        Text(libelle, style: TextStyle(color: couleur, fontSize: 18 * e, fontWeight: FontWeight.w800, letterSpacing: 1 * e)),
      ],
    );
  }
}

/// Bandeau d'information affiché au-dessus du contenu quand la liaison est
/// dégradée. Ne remplace JAMAIS l'interface : les appels restent visibles.
class ConnectionStatusWidget extends StatelessWidget {
  const ConnectionStatusWidget({super.key});

  @override
  Widget build(BuildContext context) {
    final e = Echelle.de(context);
    final etat = context.watch<ConnectivityProvider>();
    final message = etat.message;

    return AnimatedSwitcher(
      duration: const Duration(milliseconds: 300),
      child: message == null
          ? const SizedBox.shrink()
          : Container(
              key: ValueKey(message),
              margin: EdgeInsets.only(bottom: 14 * e),
              padding: EdgeInsets.symmetric(horizontal: 24 * e, vertical: 10 * e),
              decoration: BoxDecoration(
                color: (etat.niveau == NiveauConnexion.horsLigne ? AppColors.danger : AppColors.alerte)
                    .withValues(alpha: 0.18),
                borderRadius: BorderRadius.circular(14 * e),
                border: Border.all(
                  color: etat.niveau == NiveauConnexion.horsLigne ? AppColors.danger : AppColors.alerte,
                  width: 1.5 * e,
                ),
              ),
              child: Row(
                children: [
                  SizedBox(
                    width: 22 * e,
                    height: 22 * e,
                    child: CircularProgressIndicator(strokeWidth: 3 * e, color: AppColors.texte),
                  ),
                  SizedBox(width: 18 * e),
                  Expanded(
                    child: Text(
                      message,
                      style: TextStyle(color: AppColors.texte, fontSize: 22 * e, fontWeight: FontWeight.w700),
                    ),
                  ),
                  if (etat.donneesPerimees && etat.derniereSynchro != null)
                    Text(
                      'Dernière actualisation : ${DateFormatter.heure(etat.derniereSynchro!)}',
                      style: TextStyle(color: AppColors.texteSecondaire, fontSize: 18 * e),
                    ),
                ],
              ),
            ),
    );
  }
}
