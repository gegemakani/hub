import 'package:flutter/material.dart';

import '../config/app_config.dart';
import '../models/ticket_model.dart';
import '../theme/app_theme.dart';
import '../utils/date_formatter.dart';
import '../utils/guichet_utils.dart';

/// Historique des 15 derniers appels (le plus récent en premier).
class RecentCallsWidget extends StatelessWidget {
  const RecentCallsWidget({super.key, required this.tickets, required this.estNouveau, this.perime = false});

  final List<TicketModel> tickets;
  final bool Function(TicketModel) estNouveau;

  /// Données non actualisées (serveur injoignable).
  final bool perime;

  @override
  Widget build(BuildContext context) {
    final e = Echelle.de(context);

    return Container(
      decoration: BoxDecoration(
        color: AppColors.carte,
        borderRadius: BorderRadius.circular(28 * e),
        border: Border.all(color: AppColors.bordure, width: 2 * e),
      ),
      padding: EdgeInsets.fromLTRB(28 * e, 24 * e, 28 * e, 16 * e),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Row(
            children: [
              Icon(Icons.history_rounded, color: AppColors.accent, size: 32 * e),
              SizedBox(width: 12 * e),
              Expanded(
                child: Text(
                  'DERNIERS APPELS',
                  maxLines: 1,
                  overflow: TextOverflow.ellipsis,
                  style: TextStyle(color: AppColors.texte, fontSize: 30 * e, fontWeight: FontWeight.w800, letterSpacing: 1.5 * e),
                ),
              ),
              Text(
                '${tickets.length} / ${AppConfig.maxTickets}',
                style: TextStyle(color: AppColors.texteDiscret, fontSize: 20 * e),
              ),
            ],
          ),
          if (perime) ...[
            SizedBox(height: 8 * e),
            Text(
              'Données non actualisées',
              style: TextStyle(color: AppColors.alerte, fontSize: 18 * e, fontStyle: FontStyle.italic),
            ),
          ],
          SizedBox(height: 14 * e),
          Expanded(
            child: tickets.isEmpty
                ? Center(
                    child: Text(
                      'Aucun appel pour le moment',
                      style: TextStyle(color: AppColors.texteDiscret, fontSize: 24 * e),
                    ),
                  )
                : LayoutBuilder(
                    builder: (context, contraintes) {
                      final hauteurLigne = 62 * e;
                      final visibles = (contraintes.maxHeight / hauteurLigne).floor().clamp(1, AppConfig.maxTickets);
                      final liste = tickets.take(visibles).toList();
                      return Column(
                        children: [
                          for (var i = 0; i < liste.length; i++)
                            SizedBox(
                              height: hauteurLigne,
                              child: _Ligne(ticket: liste[i], premier: i == 0, nouveau: estNouveau(liste[i]), e: e),
                            ),
                        ],
                      );
                    },
                  ),
          ),
        ],
      ),
    );
  }
}

class _Ligne extends StatelessWidget {
  const _Ligne({required this.ticket, required this.premier, required this.nouveau, required this.e});

  final TicketModel ticket;
  final bool premier;
  final bool nouveau;
  final double e;

  @override
  Widget build(BuildContext context) {
    final couleur = GuichetUtils.couleur(ticket.guichet);
    return AnimatedContainer(
      duration: const Duration(milliseconds: 400),
      margin: EdgeInsets.only(bottom: 6 * e),
      padding: EdgeInsets.symmetric(horizontal: 14 * e),
      decoration: BoxDecoration(
        color: premier ? AppColors.carteClaire : Colors.transparent,
        borderRadius: BorderRadius.circular(12 * e),
        border: Border(left: BorderSide(color: couleur, width: 6 * e)),
      ),
      child: Row(
        children: [
          SizedBox(
            width: 78 * e,
            child: Text(
              DateFormatter.heure(ticket.calledAt),
              style: TextStyle(
                color: AppColors.texteSecondaire,
                fontSize: 22 * e,
                fontWeight: FontWeight.w600,
                fontFeatures: const [FontFeature.tabularFigures()],
              ),
            ),
          ),
          Expanded(
            child: Text(
              ticket.nom.toUpperCase(),
              maxLines: 1,
              overflow: TextOverflow.ellipsis,
              style: TextStyle(
                color: AppColors.texte,
                fontSize: 25 * e,
                fontWeight: premier ? FontWeight.w800 : FontWeight.w600,
              ),
            ),
          ),
          if (nouveau)
            Container(
              margin: EdgeInsets.only(left: 12 * e, right: 10 * e),
              padding: EdgeInsets.symmetric(horizontal: 10 * e, vertical: 3 * e),
              decoration: BoxDecoration(color: AppColors.accent, borderRadius: BorderRadius.circular(8 * e)),
              child: Text('NOUVEAU',
                  style: TextStyle(color: AppColors.fond, fontSize: 14 * e, fontWeight: FontWeight.w900)),
            ),
          Container(
            constraints: BoxConstraints(minWidth: 150 * e),
            padding: EdgeInsets.symmetric(horizontal: 14 * e, vertical: 6 * e),
            decoration: BoxDecoration(color: couleur, borderRadius: BorderRadius.circular(30 * e)),
            child: Text(
              GuichetUtils.libelle(ticket.guichet),
              textAlign: TextAlign.center,
              style: TextStyle(color: Colors.white, fontSize: 20 * e, fontWeight: FontWeight.w800),
            ),
          ),
        ],
      ),
    );
  }
}
