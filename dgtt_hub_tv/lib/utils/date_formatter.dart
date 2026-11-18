import 'package:intl/intl.dart';

/// Formatage des dates et heures en français (package intl).
class DateFormatter {
  const DateFormatter._();

  static final DateFormat _heure = DateFormat('HH:mm', 'fr_FR');
  static final DateFormat _heureSec = DateFormat('HH:mm:ss', 'fr_FR');
  static final DateFormat _date = DateFormat('EEEE d MMMM y', 'fr_FR');

  static String heure(DateTime d) => _heure.format(d);
  static String heureSecondes(DateTime d) => _heureSec.format(d);

  /// « MERCREDI 18 NOVEMBRE 2026 »
  static String dateLongue(DateTime d) => _date.format(d).toUpperCase();
}
