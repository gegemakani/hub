/// Appel d'un usager affiché à l'écran.
///
/// Correspond à la charge utile publique de l'événement `TicketCalled`
/// et aux lignes de `GET /api/display/queue/recent` :
/// `{ numero, nom, guichet, priorite, called_at }`.
/// Aucune donnée sensible (CNI, téléphone…) n'est transmise par le serveur.
class TicketModel {
  const TicketModel({
    required this.numero,
    required this.nom,
    required this.guichet,
    required this.calledAt,
    this.priorite = false,
  });

  /// Numéro de dossier — identifiant stable de l'appel.
  final String numero;
  final String nom;
  final String guichet;
  final bool priorite;
  final DateTime calledAt;

  /// Clé d'unicité d'un appel précis (un même dossier peut être rappelé).
  String get cleAppel => '$numero@${calledAt.millisecondsSinceEpoch}';

  /// Construit un ticket depuis la charge utile serveur.
  /// [maintenant] sert si `called_at` est absent (anciens événements).
  static TicketModel? depuisJson(Map<String, dynamic> j, {DateTime? maintenant}) {
    final numero = (j['numero'] ?? '').toString().trim();
    if (numero.isEmpty) return null;
    final nom = (j['nom'] ?? '').toString().trim();
    final calledAt = DateTime.tryParse((j['called_at'] ?? '').toString())?.toLocal() ??
        (maintenant ?? DateTime.now());

    return TicketModel(
      numero: numero,
      nom: nom.isEmpty ? numero : nom,
      guichet: (j['guichet'] ?? '').toString().trim(),
      priorite: j['priorite'] == true,
      calledAt: calledAt,
    );
  }

  Map<String, dynamic> versJson() => {
        'numero': numero,
        'nom': nom,
        'guichet': guichet,
        'priorite': priorite,
        'called_at': calledAt.toUtc().toIso8601String(),
      };

  @override
  bool operator ==(Object other) =>
      other is TicketModel && other.numero == numero && other.calledAt == calledAt;

  @override
  int get hashCode => Object.hash(numero, calledAt);
}
