import 'package:flutter/material.dart';

import '../models/ticket_model.dart';
import '../theme/app_theme.dart';
import '../utils/date_formatter.dart';
import '../utils/guichet_utils.dart';

/// Zone principale : l'appel en cours, en très grand.
/// Sans appel : « EN ATTENTE DU PROCHAIN APPEL » (jamais d'écran vide).
class CurrentCallWidget extends StatelessWidget {
  const CurrentCallWidget({super.key, required this.ticket, required this.estNouveau, this.animer = false});

  final TicketModel? ticket;
  final bool estNouveau;

  /// Pulsation de la pastille « APPEL EN COURS » (quelques secondes seulement).
  final bool animer;

  @override
  Widget build(BuildContext context) {
    final e = Echelle.de(context);
    final t = ticket;

    return Container(
      decoration: BoxDecoration(
        color: AppColors.carte,
        borderRadius: BorderRadius.circular(28 * e),
        border: Border.all(
          color: t != null && estNouveau ? AppColors.accent : AppColors.bordure,
          width: (t != null && estNouveau ? 4 : 2) * e,
        ),
        boxShadow: [
          if (t != null && estNouveau)
            BoxShadow(color: AppColors.accent.withValues(alpha: 0.25), blurRadius: 40 * e, spreadRadius: 2 * e),
        ],
      ),
      padding: EdgeInsets.symmetric(horizontal: 48 * e, vertical: 36 * e),
      child: AnimatedSwitcher(
        duration: const Duration(milliseconds: 550),
        switchInCurve: Curves.easeOutBack,
        switchOutCurve: Curves.easeIn,
        transitionBuilder: (enfant, animation) => FadeTransition(
          opacity: animation,
          child: ScaleTransition(scale: Tween(begin: 0.92, end: 1.0).animate(animation), child: enfant),
        ),
        child: t == null ? _Attente(key: const ValueKey('attente'), e: e) : _Appel(key: ValueKey(t.cleAppel), ticket: t, e: e, estNouveau: estNouveau, animer: animer),
      ),
    );
  }
}

class _Attente extends StatelessWidget {
  const _Attente({super.key, required this.e});

  final double e;

  @override
  Widget build(BuildContext context) {
    return Center(
      child: Column(
        mainAxisSize: MainAxisSize.min,
        children: [
          Icon(Icons.hourglass_top_rounded, color: AppColors.texteSecondaire, size: 110 * e),
          SizedBox(height: 28 * e),
          Text(
            'EN ATTENTE DU PROCHAIN APPEL',
            textAlign: TextAlign.center,
            style: TextStyle(
              color: AppColors.texte,
              fontSize: 58 * e,
              fontWeight: FontWeight.w800,
              letterSpacing: 2 * e,
            ),
          ),
          SizedBox(height: 14 * e),
          Text(
            'Veuillez patienter, vous serez appelé(e) à l’écran',
            style: TextStyle(color: AppColors.texteSecondaire, fontSize: 28 * e),
          ),
        ],
      ),
    );
  }
}

class _Appel extends StatelessWidget {
  const _Appel({super.key, required this.ticket, required this.e, required this.estNouveau, required this.animer});

  final TicketModel ticket;
  final double e;
  final bool estNouveau;
  final bool animer;

  @override
  Widget build(BuildContext context) {
    final couleur = GuichetUtils.couleur(ticket.guichet);
    final type = GuichetUtils.type(ticket.guichet);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        Row(
          children: [
            _Pastille(actif: animer, e: e),
            SizedBox(width: 24 * e),
            Expanded(
              child: Text(
                // V1.2 : aucun numéro pour les usagers de la borne (appel par le nom)
                ticket.numeroDossier.isNotEmpty
                    ? 'Dossier ${ticket.numeroDossier}  ·  ${DateFormatter.heure(ticket.calledAt)}'
                    : DateFormatter.heure(ticket.calledAt),
                textAlign: TextAlign.right,
                maxLines: 1,
                overflow: TextOverflow.ellipsis,
                style: TextStyle(color: AppColors.texteDiscret, fontSize: 24 * e, fontWeight: FontWeight.w500),
              ),
            ),
          ],
        ),
        Expanded(
          child: Center(
            child: FittedBox(
              fit: BoxFit.scaleDown,
              child: ConstrainedBox(
                constraints: BoxConstraints(maxWidth: 1400 * e),
                child: Text(
                  ticket.nom.toUpperCase(),
                  textAlign: TextAlign.center,
                  maxLines: 2,
                  style: TextStyle(
                    color: AppColors.texte,
                    fontSize: 104 * e,
                    fontWeight: FontWeight.w900,
                    height: 1.1,
                    letterSpacing: 1.5 * e,
                  ),
                ),
              ),
            ),
          ),
        ),
        FittedBox(
          fit: BoxFit.scaleDown,
          child: Container(
            padding: EdgeInsets.symmetric(horizontal: 56 * e, vertical: 22 * e),
            decoration: BoxDecoration(
              color: couleur,
              borderRadius: BorderRadius.circular(100 * e),
              boxShadow: [BoxShadow(color: couleur.withValues(alpha: 0.45), blurRadius: 30 * e)],
            ),
            child: Row(
              mainAxisSize: MainAxisSize.min,
              children: [
                Icon(GuichetUtils.icone(ticket.guichet), color: Colors.white, size: 64 * e),
                SizedBox(width: 24 * e),
                Text(
                  type == TypeGuichet.guichet ? GuichetUtils.libelle(ticket.guichet) : 'SE RENDRE À : ${GuichetUtils.libelle(ticket.guichet)}',
                  style: TextStyle(
                    color: Colors.white,
                    fontSize: 72 * e,
                    fontWeight: FontWeight.w900,
                    letterSpacing: 2 * e,
                  ),
                ),
              ],
            ),
          ),
        ),
        SizedBox(height: 8 * e),
      ],
    );
  }
}

/// « APPEL EN COURS » — pulse tant que l'appel est récent.
class _Pastille extends StatefulWidget {
  const _Pastille({required this.actif, required this.e});

  final bool actif;
  final double e;

  @override
  State<_Pastille> createState() => _PastilleState();
}

class _PastilleState extends State<_Pastille> with SingleTickerProviderStateMixin {
  late final AnimationController _c =
      AnimationController(vsync: this, duration: const Duration(milliseconds: 900));

  @override
  void initState() {
    super.initState();
    if (widget.actif) _c.repeat(reverse: true);
  }

  @override
  void didUpdateWidget(covariant _Pastille ancien) {
    super.didUpdateWidget(ancien);
    if (widget.actif && !_c.isAnimating) _c.repeat(reverse: true);
    if (!widget.actif && _c.isAnimating) {
      _c.stop();
      _c.value = 1;
    }
  }

  @override
  void dispose() {
    _c.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final e = widget.e;
    return FadeTransition(
      opacity: widget.actif ? Tween(begin: 0.55, end: 1.0).animate(_c) : const AlwaysStoppedAnimation(1),
      child: Container(
        padding: EdgeInsets.symmetric(horizontal: 26 * e, vertical: 10 * e),
        decoration: BoxDecoration(
          color: widget.actif ? AppColors.accent : AppColors.carteClaire,
          borderRadius: BorderRadius.circular(40 * e),
        ),
        child: Row(
          mainAxisSize: MainAxisSize.min,
          children: [
            Icon(Icons.campaign_rounded, color: widget.actif ? AppColors.fond : AppColors.texteSecondaire, size: 34 * e),
            SizedBox(width: 12 * e),
            Text(
              'APPEL EN COURS',
              style: TextStyle(
                color: widget.actif ? AppColors.fond : AppColors.texteSecondaire,
                fontSize: 30 * e,
                fontWeight: FontWeight.w900,
                letterSpacing: 2 * e,
              ),
            ),
          ],
        ),
      ),
    );
  }
}
