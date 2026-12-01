import 'dart:async';

import 'package:flutter/material.dart';

import '../theme/app_theme.dart';
import '../utils/date_formatter.dart';

/// En-tête institutionnel : logo DGTT, intitulés, date et heure.
class HeaderWidget extends StatelessWidget {
  const HeaderWidget({super.key});

  @override
  Widget build(BuildContext context) {
    final e = Echelle.de(context);
    return Row(
      children: [
        Image.asset(
          'assets/images/logo_dgtt.png',
          height: 76 * e,
          fit: BoxFit.contain,
          errorBuilder: (_, _, _) => Text('DGTT',
              style: TextStyle(color: AppColors.texte, fontSize: 48 * e, fontWeight: FontWeight.w900)),
        ),
        SizedBox(width: 28 * e),
        Container(width: 2 * e, height: 70 * e, color: AppColors.bordure),
        SizedBox(width: 28 * e),
        Expanded(
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            mainAxisSize: MainAxisSize.min,
            children: [
              Text(
                'DIRECTION GÉNÉRALE DES TRANSPORTS TERRESTRES',
                maxLines: 1,
                overflow: TextOverflow.ellipsis,
                style: TextStyle(
                  color: AppColors.texteSecondaire,
                  fontSize: 22 * e,
                  fontWeight: FontWeight.w600,
                  letterSpacing: 1.5 * e,
                ),
              ),
              SizedBox(height: 6 * e),
              Text(
                'ACCUEIL ET ORIENTATION DES USAGERS',
                maxLines: 1,
                overflow: TextOverflow.ellipsis,
                style: TextStyle(
                  color: AppColors.texte,
                  fontSize: 38 * e,
                  fontWeight: FontWeight.w800,
                  letterSpacing: 1 * e,
                ),
              ),
            ],
          ),
        ),
        const _Horloge(),
      ],
    );
  }
}

/// Horloge autonome : seul ce widget se reconstruit chaque seconde.
class _Horloge extends StatefulWidget {
  const _Horloge();

  @override
  State<_Horloge> createState() => _HorlogeState();
}

class _HorlogeState extends State<_Horloge> {
  DateTime _maintenant = DateTime.now();
  Timer? _timer;

  @override
  void initState() {
    super.initState();
    _timer = Timer.periodic(const Duration(seconds: 1), (_) {
      if (mounted) setState(() => _maintenant = DateTime.now());
    });
  }

  @override
  void dispose() {
    _timer?.cancel();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final e = Echelle.de(context);
    return Column(
      crossAxisAlignment: CrossAxisAlignment.end,
      mainAxisSize: MainAxisSize.min,
      children: [
        Text(
          DateFormatter.heure(_maintenant),
          style: TextStyle(
            color: AppColors.accent,
            fontSize: 64 * e,
            fontWeight: FontWeight.w800,
            height: 1,
            fontFeatures: const [FontFeature.tabularFigures()],
          ),
        ),
        SizedBox(height: 6 * e),
        Text(
          DateFormatter.dateLongue(_maintenant),
          style: TextStyle(color: AppColors.texteSecondaire, fontSize: 20 * e, fontWeight: FontWeight.w600),
        ),
      ],
    );
  }
}

/// Bandeau aux couleurs nationales (vert, jaune, rouge).
class BandeauNational extends StatelessWidget {
  const BandeauNational({super.key, this.hauteur = 6});

  final double hauteur;

  @override
  Widget build(BuildContext context) {
    final h = hauteur * Echelle.de(context);
    return SizedBox(
      height: h,
      child: const Row(
        children: [
          Expanded(child: ColoredBox(color: AppColors.vertCongo)),
          Expanded(child: ColoredBox(color: AppColors.jauneCongo)),
          Expanded(child: ColoredBox(color: AppColors.rougeCongo)),
        ],
      ),
    );
  }
}
