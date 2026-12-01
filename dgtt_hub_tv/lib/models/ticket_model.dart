/// Appel d'un usager affiché à l'écran.
///
/// Correspond à la charge utile publique de l'événement `TicketCalled`
/// et aux lignes de `GET /api/display/queue/recent` :
/// `{ numero, cle, nom, annonce, guichet, priorite, called_at }`.
/// Aucune donnée sensible (CNI, téléphone…) n'est transmise par le serveur.
///
/// V1.2 — les usagers préenregistrés à la borne sont appelés par leur NOM,
/// sans numéro : `numero` est alors vide et `cle` (« pre-{id} ») sert
/// d'identité technique, jamais affichée.
class TicketModel {
  const TicketModel({
    required this.numero,
    required this.nom,
    required this.guichet,
    required this.calledAt,
    this.priorite = false,
    this.numeroDossier = '',
    this.annonce,
  });

  /// Identité stable de l'appel (clé technique, jamais affichée) :
  /// numéro de dossier, ou « pre-{id} » pour une demande de la borne.
  final String numero;

  /// Numéro de dossier affiché (vide pour une demande de la borne).
  final String numeroDossier;
  final String nom;

  /// Texte annoncé (civilité + nom) ; à défaut, le nom.
  final String? annonce;
  final String guichet;
  final bool priorite;
  final DateTime calledAt;

  /// Clé d'unicité d'un appel précis (un même usager peut être rappelé).
  String get cleAppel => '$numero@${calledAt.millisecondsSinceEpoch}';

  /// Construit un ticket depuis la charge utile serveur.
  /// [maintenant] sert si `called_at` est absent (anciens événements).
  static TicketModel? depuisJson(Map<String, dynamic> j, {DateTime? maintenant}) {
    final numeroDossier = (j['numero'] ?? '').toString().trim();
    final cle = (j['cle'] ?? '').toString().trim();
    final identite = cle.isNotEmpty ? cle : numeroDossier;
    if (identite.isEmpty) return null;
    final nom = (j['nom'] ?? '').toString().trim();
    if (nom.isEmpty && numeroDossier.isEmpty) return null; // rien à afficher ni à annoncer
    final annonce = (j['annonce'] ?? '').toString().trim();
    final calledAt = DateTime.tryParse((j['called_at'] ?? '').toString())?.toLocal() ??
        (maintenant ?? DateTime.now());

    return TicketModel(
      numero: identite,
      numeroDossier: numeroDossier,
      nom: nom.isEmpty ? numeroDossier : nom,
      annonce: annonce.isEmpty ? null : annonce,
      guichet: (j['guichet'] ?? '').toString().trim(),
      priorite: j['priorite'] == true,
      calledAt: calledAt,
    );
  }

  Map<String, dynamic> versJson() => {
        'cle': numero,
        'numero': numeroDossier,
        'nom': nom,
        if (annonce != null) 'annonce': annonce,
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
