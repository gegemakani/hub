// ────────────────────────────────────────────────────────────────────────────
// Enum-like const objects (utilisables comme valeurs ET types)
// ────────────────────────────────────────────────────────────────────────────

export const ROLES = {
  ADMINISTRATEUR: 'administrateur',
  GUICHETIER:     'guichetier',
  VALIDATEUR:     'validateur',
  SUPERVISEUR:    'superviseur',
  APPELANT:       'appelant',
} as const
export type Role = (typeof ROLES)[keyof typeof ROLES]

export const TYPE_SERVICES = {
  CG_NOUVELLE:  'carte_grise_nouvelle',
  CG_DUPLICATA: 'carte_grise_duplicata',
  PERMIS_NEUF:  'permis_nouveau',
  PERMIS_DUP:   'permis_duplicata',
} as const
export type TypeService = (typeof TYPE_SERVICES)[keyof typeof TYPE_SERVICES]

export const STATUTS = {
  EN_ATTENTE: 'en_attente',
  VALIDE:     'valide',
  REJETE:     'rejete',
} as const
export type StatutDossier = (typeof STATUTS)[keyof typeof STATUTS]

export const CATEGORIES_PERMIS = ['A', 'A1', 'B', 'C', 'D', 'E', 'F', 'G'] as const
export type CategoriePermis = (typeof CATEGORIES_PERMIS)[number]

export const TYPES_REMISE = {
  PROVISOIRE: 'provisoire',
  DEFINITIF:  'definitif',
} as const
export type TypeRemise = (typeof TYPES_REMISE)[keyof typeof TYPES_REMISE]

// ────────────────────────────────────────────────────────────────────────────
// Entités (réponses API)
// ────────────────────────────────────────────────────────────────────────────

export interface Utilisateur {
  id:           number
  nom:          string
  prenom:       string | null
  nom_complet:  string
  email:        string
  role:         Role
  role_libelle: string
  guichet_id:   number | null
  guichet?:     Guichet
  actif:        boolean
  created_at:   string
}

export interface Guichet {
  id:      number
  numero:  string
  libelle: string
  actif:   boolean
}

export interface Usager {
  id:               number
  nom:              string
  prenom:           string | null
  nom_complet:      string
  date_naissance:   string | null   // 'YYYY-MM-DD'
  lieu_naissance:   string | null
  nationalite:      string | null
  adresse:          string | null
  telephone:        string | null
  numero_cni:       string | null
  profession:       string | null
  created_at:       string
  dossiers_count?:  number
  dossiers?:        Dossier[]
}

export interface PermisCategorie {
  id:             number
  categorie:      CategoriePermis
  description:    string
  numero_permis:  string
  date_obtention: string    // 'YYYY-MM-DD'
  departement:    string
}

export interface Permis {
  id:                   number
  dossier_id:           number
  ancien_numero_permis: string | null
  motif_duplicata:      string | null
  codification:         string | null
  liste_categories:     string
  categories:           PermisCategorie[]
}

export interface CarteGrise {
  id:                        number
  dossier_id:                number
  genre:                     string | null
  marque_vehicule:           string | null
  type_vehicule:             string | null
  numero_chassis:            string | null
  source_energie:            string | null
  puissance_admin:           string | null
  places_assises:            number | null
  annee_mise_circulation:    number | null
  ancienne_immatriculation:  string | null
  motif_duplicata:           string | null
}

export interface Validation {
  id:              number
  dossier_id:      number
  decision:        'valide' | 'rejete'
  decision_label:  string
  est_valide:      boolean
  commentaire:     string | null
  date_validation: string
  superviseur?:    Utilisateur
}

export interface Remise {
  id:                   number
  dossier_id:           number
  type_remise:          TypeRemise
  type_remise_label:    string
  est_definitif:        boolean
  reference_document:   string | null
  observations:         string | null
  nom_recepteur:        string | null
  telephone_recepteur:  string | null
  date_remise:          string
  agent?:               Utilisateur
}

export interface Reouverture {
  id:                number
  dossier_id:        number
  raison:            string
  preuve_image_url:  string | null
  date_reouverture:  string
  superviseur?:      Utilisateur
}

export interface Dossier {
  id:                   number
  numero_dossier:       string
  type_service:         TypeService
  type_service_label:   string
  statut:               StatutDossier
  statut_label:         string
  motif_rejet:          string | null
  est_permis:           boolean
  est_carte_grise:      boolean
  date_soumission:      string
  created_at:           string
  // Relations (conditionnelles)
  usager?:                Usager
  guichet?:               Guichet
  agent?:                 Utilisateur
  validation?:            Validation
  remise_provisoire?:     Remise
  remise_definitive?:     Remise
  carteGrise?:            CarteGrise
  permis?:                Permis
  derniereReouverture?:   Reouverture
  // File d'appel (V1.1)
  appels_count?:          number
  dernier_appel?:         DernierAppel | null
}

export interface DernierAppel {
  guichet:   string
  origine:   'appel' | 'impression' | 'rejet'
  called_at: string
}

// ── Doublons de permis (V1.1) ─────────────────────────────────────────────

export interface DoublonPermis {
  categorie:              string
  numero_permis_saisi:    string
  departement_saisi:      string
  dossier_id:             number
  numero_dossier:         string
  type_service:           TypeService
  type_service_label:     string
  statut:                 StatutDossier
  statut_label:           string
  date_soumission:        string | null
  archive:                boolean
  numero_permis_existant: string
  departement_existant:   string
  usager:                 string | null
}

export interface DoublonsResponse {
  data:               DoublonPermis[]
  total:              number
  dossiers_distincts: number
}

// ── Statistiques & BI (V1.1) ──────────────────────────────────────────────

export interface StatFiltres {
  date_debut?:   string
  date_fin?:     string
  type_service?: TypeService | ''
  statut?:       StatutDossier | ''
  guichet_id?:   number | ''
  agent_id?:     number | ''
  categorie?:    CategoriePermis | ''
  departement?:  string
}

export interface StatIndicateurs {
  total_dossiers:           number
  valides:                  number
  en_attente:               number
  rejetes:                  number
  provisoires_non_retires:  number
  definitifs_non_retires:   number
  doublons_detectes:        number
  delai_moyen_validation_h: number | null
  delai_moyen_remise_h:     number | null
  delai_moyen_global_h:     number | null
}

export interface StatPeriode {
  periode:    string
  total:      number
  valides:    number
  en_attente: number
  rejetes:    number
}

export interface StatistiquesResponse {
  filtres:   StatFiltres
  genere_le: string
  data: {
    indicateurs:   StatIndicateurs
    par_service:   Array<{ type_service: TypeService; libelle: string; total: number; valides: number; en_attente: number; rejetes: number; delai_validation_h: number | null }>
    par_categorie: Array<{ categorie: CategoriePermis; description: string; total: number }>
    par_departement: Array<{ departement: string; total: number }>
    par_agent: Array<{
      utilisateur_id: number; nom: string; role: string | null; guichet: string | null
      dossiers_crees: number; crees_valides: number; crees_rejetes: number
      decisions: number; validations: number; rejets: number; delai_moyen_h: number | null
      remises_provisoires: number; remises_definitives: number
    }>
    par_guichet: Array<{
      guichet_id: number; numero: string; libelle: string; total: number; valides: number
      en_attente: number; rejetes: number; remis_definitif: number; delai_validation_h: number | null
    }>
    evolution_mensuelle: StatPeriode[]
    evolution_annuelle:  StatPeriode[]
  }
  options: {
    services:     Array<{ value: TypeService; label: string }>
    statuts:      Array<{ value: StatutDossier; label: string }>
    categories:   CategoriePermis[]
    guichets:     Guichet[]
    agents:       Array<{ id: number; nom: string; role: string }>
    departements: string[]
  }
}

// ── Administration (V1.1) ─────────────────────────────────────────────────

export interface GuichetAdmin extends Guichet {
  type?:               'enrolement' | 'information' | 'autre'   // V1.2 : rôle dans la borne
  dossiers_count:      number
  dossiers_en_attente: number
  agents_count:        number
}

export interface JournalEntree {
  id:          number
  date:        string
  utilisateur: string | null
  role:        string | null
  action:      string
  methode:     string | null
  url:         string | null
  cible_type:  string | null
  cible_id:    number | null
  statut_http: number | null
  donnees:     Record<string, unknown> | null
  ip:          string | null
}

// ────────────────────────────────────────────────────────────────────────────
// Réponses API génériques
// ────────────────────────────────────────────────────────────────────────────

export interface PaginatedResponse<T> {
  data:          T[]
  current_page:  number
  last_page:     number
  per_page:      number
  total:         number
  from:          number | null
  to:            number | null
}

export interface AuthResponse {
  message:     string
  /** V1.2 : en mode SPA (cookie de session), aucun jeton n'est renvoyé */
  token?:      string
  token_type?: string
  expires_in?: number
  utilisateur: Utilisateur
}

// ────────────────────────────────────────────────────────────────────────────
// Payloads (requêtes → API)
// ────────────────────────────────────────────────────────────────────────────

export interface StoreUsagerPayload {
  nom:              string
  prenom?:          string | null
  date_naissance?:  string
  lieu_naissance?:  string
  nationalite?:     string
  adresse?:         string
  telephone?:       string
  numero_cni?:      string
  profession?:      string
}
export type UpdateUsagerPayload = Partial<StoreUsagerPayload>

export interface CarteGrisePayload {
  genre?:                    string
  marque_vehicule?:          string
  type_vehicule?:            string
  numero_chassis?:           string
  source_energie?:           string
  puissance_admin?:          string
  places_assises?:           number
  annee_mise_circulation?:   number
  ancienne_immatriculation?: string
  motif_duplicata?:          string
}

export interface PermisCategoriePayload {
  categorie:      CategoriePermis
  numero_permis:  string
  date_obtention: string
  departement:    string
}

export interface PermisPayload {
  ancien_numero_permis?: string
  motif_duplicata?:      string
  categories:            PermisCategoriePayload[]
}

export interface StoreDossierPayload {
  usager_id:    number
  guichet_id:   number
  type_service: TypeService
  carte_grise?: CarteGrisePayload
  permis?:      PermisPayload
}

export interface ValidateDossierPayload {
  decision:    'valide' | 'rejete'
  commentaire?: string
  /** V1.1 : confirmation explicite requise pour valider malgré un doublon */
  confirmer_doublons?: boolean
}

export interface RemisePayload {
  type_remise:          TypeRemise
  reference_document?:  string
  observations?:        string
  nom_recepteur?:       string
  telephone_recepteur?: string
}

export interface StoreUtilisateurPayload {
  nom:        string
  prenom?:    string | null
  email:      string
  password:   string
  role:       'guichetier' | 'validateur' | 'superviseur' | 'appelant'
  guichet_id: number
}

export type UpdateUtilisateurPayload = Partial<Omit<StoreUtilisateurPayload, 'role'> & { role: Role; actif: boolean }>

// ────────────────────────────────────────────────────────────────────────────
// Filtres de liste
// ────────────────────────────────────────────────────────────────────────────

export interface DossierFilters {
  page?:         number
  per_page?:     number
  search?:       string
  statut?:       StatutDossier | ''
  type_service?: TypeService | ''
  guichet_id?:   number | ''
  date_debut?:   string
  date_fin?:     string
  sort_by?:      'date_soumission' | 'numero_dossier' | 'statut'
  sort_dir?:     'asc' | 'desc'
}

export interface UsagerFilters {
  page?:     number
  per_page?: number
  search?:   string
  sort_by?:  string
}

// ────────────────────────────────────────────────────────────────────────────
// Stats dashboard
// ────────────────────────────────────────────────────────────────────────────

export interface DashboardStats {
  total_dossiers: number
  en_attente:     number
  valides:        number
  rejetes:        number
  total_usagers:  number
  remises:        number
}

// ────────────────────────────────────────────────────────────────────────────
// V1.2 — Borne, préenregistrement, disponibilité des agents
// ────────────────────────────────────────────────────────────────────────────

export type StatutDisponibilite = 'connecte_non_disponible' | 'disponible' | 'occupe' | 'en_pause' | 'deconnecte'

export interface EtatDisponibilite {
  concerne:         boolean
  statut:           StatutDisponibilite
  statut_libelle:   string
  depuis:           string | null
  presence_recente: boolean
  heartbeat:        number
  guichet:          { id: number; numero: string; libelle: string; type: string } | null
  demandes:         { affectees: number; en_cours: number | null }
}

export type StatutPreenregistrement =
  | 'en_attente_affectation' | 'affectee' | 'en_cours' | 'appelee' | 'traitee' | 'annulee' | 'abandonnee'

export interface UsagerCorrespondant {
  id: number; nom: string; prenom: string | null; telephone: string | null; adresse: string | null
  numero_cni: string | null; date_naissance: string | null; meme_telephone: boolean
}

export interface Preenregistrement {
  id:                 number   // identifiant technique interne — jamais présenté comme un ticket
  civilite:           'monsieur' | 'madame'
  civilite_libelle:   string | null
  nom:                string
  prenom:             string
  telephone:          string
  adresse:            string
  service:            'permis' | 'carte_grise'
  service_libelle:    string
  type_demande:       'nouveau' | 'duplicata'
  type_service:       string
  motif_duplicata:    string | null
  motif_libelle:      string | null
  motif_precision:    string | null
  motif_texte:        string | null
  statut:             StatutPreenregistrement
  a_reaffecter:       boolean
  guichet:            { id: number; numero: string; libelle: string } | null
  agent:              { id: number; nom_complet: string } | null
  usager_id:          number | null
  dossier:            { id: number; numero_dossier?: string } | null
  nb_appels:          number
  dernier_appel_at:   string | null
  arrivee_at:         string
  affectee_at:        string | null
  prise_en_charge_at: string | null
  traitee_at:         string | null
  evenements?: { evenement: string; ancien_statut: string | null; nouveau_statut: string; auteur: string | null; details: Record<string, unknown> | null; date: string }[]
  affectations?: { guichet: string; agent: string | null; mode: string; motif: string | null; auteur: string; debut: string; fin: string | null }[]
  usagers_correspondants?: UsagerCorrespondant[]
}

export interface AgentSupervision {
  id: number; nom_complet: string; role: string
  connexion: 'connecte' | 'deconnecte'
  statut: StatutDisponibilite; statut_libelle: string
  depuis: string | null; derniere_activite: string | null
}

export interface GuichetSupervision {
  id: number; numero: string; libelle: string; type: string; actif: boolean; eligible: boolean
  demandes: { affectees: number; en_cours: number; traitees_jour: number; a_reaffecter: number }
  agents: AgentSupervision[]
}

export interface SyntheseSupervision {
  disponibles: number; non_disponibles: number; occupes: number; en_pause: number
  guichets_eligibles: number; en_attente_affectation: number; a_reaffecter: number
}

export interface StatistiquesAccueil {
  indicateurs: {
    total: number; permis_nouveau: number; permis_duplicata: number; carte_grise_nouvelle: number; carte_grise_duplicata: number
    demandes_information: number; en_attente_affectation: number; affectees: number; en_cours: number; traitees: number
    annulees: number; abandonnees: number
    temps_moyen_attente_min: number | null; temps_moyen_prise_en_charge_min: number | null; temps_moyen_traitement_min: number | null
  }
  agents: { disponibles: number; non_disponibles: number; occupes: number; en_pause: number; guichets_disponibles: number }
  par_jour: { jour: string; total: number; traitees: number }[]
  par_guichet: { guichet: string; total: number; traitees: number; temps_prise_en_charge_min: number | null }[]
  par_agent: { agent: string; traitees: number; temps_traitement_min: number | null }[]
}
