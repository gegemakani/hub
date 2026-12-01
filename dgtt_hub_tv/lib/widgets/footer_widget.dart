import 'package:flutter/material.dart';

import '../config/app_config.dart';
import '../theme/app_theme.dart';

/// Pied de page : message institutionnel.
class FooterWidget extends StatelessWidget {
  const FooterWidget({super.key, this.indicateur});

  /// Indicateur discret d'état de connexion (à droite).
  final Widget? indicateur;

  @override
  Widget build(BuildContext context) {
    final e = Echelle.de(context);
    return Container(
      padding: EdgeInsets.symmetric(horizontal: 32 * e, vertical: 18 * e),
      decoration: BoxDecoration(
        color: AppColors.fondProfond,
        borderRadius: BorderRadius.circular(20 * e),
        border: Border.all(color: AppColors.bordure, width: 1.5 * e),
      ),
      child: Row(
        children: [
          Icon(Icons.info_outline_rounded, color: AppColors.accent, size: 34 * e),
          SizedBox(width: 18 * e),
          Expanded(
            child: Text(
              AppConfig.messagePiedDePage,
              maxLines: 1,
              overflow: TextOverflow.ellipsis,
              style: TextStyle(
                color: AppColors.accent,
                fontSize: 27 * e,
                fontWeight: FontWeight.w700,
                letterSpacing: 0.8 * e,
              ),
            ),
          ),
          if (indicateur != null) ...[SizedBox(width: 18 * e), indicateur!],
        ],
      ),
    );
  }
}
