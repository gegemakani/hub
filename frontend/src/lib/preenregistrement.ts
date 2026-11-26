import type { StatutDisponibilite, StatutPreenregistrement } from '@/types'

/** V1.2 — Libellés et couleurs du cycle de vie des demandes préenregistrées. */
export const STATUT_PRE_LABELS: Record<StatutPreenregistrement, string> = {
  en_attente_affectation: "En attente d'affectation",
  affectee:   'Affectée',
  en_cours:   'En cours',
  appelee:    'Appelée',
  traitee:    'Traitée',
  annulee:    'Annulée',
  abandonnee: 'Abandonnée',
}

export const STATUT_PRE_COLORS: Record<StatutPreenregistrement, string> = {
  en_attente_affectation: 'bg-orange-100 text-orange-800',
  affectee:   'bg-sky-100 text-sky-800',
  en_cours:   'bg-blue-100 text-blue-800',
  appelee:    'bg-violet-100 text-violet-800',
  traitee:    'bg-green-100 text-green-800',
  annulee:    'bg-gray-200 text-gray-700',
  abandonnee: 'bg-red-100 text-red-700',
}

export const DISPO_LABELS: Record<StatutDisponibilite, string> = {
  connecte_non_disponible: 'Connecté — non disponible',
  disponible: 'Disponible',
  occupe:     'Occupé',
  en_pause:   'En pause',
  deconnecte: 'Déconnecté',
}

export const DISPO_COLORS: Record<StatutDisponibilite, string> = {
  connecte_non_disponible: 'bg-gray-100 text-gray-700',
  disponible: 'bg-green-100 text-green-800',
  occupe:     'bg-blue-100 text-blue-800',
  en_pause:   'bg-amber-100 text-amber-800',
  deconnecte: 'bg-red-100 text-red-700',
}

export const EVENEMENT_LABELS: Record<string, string> = {
  creation: 'Enregistrée à la borne',
  affectation: 'Affectation automatique',
  reaffectation: 'Réaffectation',
  retour_file: "Retour en file d'affectation",
  maintien_affectation: 'Affectation maintenue',
  prise_en_charge: 'Prise en charge',
  appel: 'Appel',
  liberation: 'Libérée par l\'agent',
  traitement: 'Dossier officiel créé',
  annulation: 'Annulée',
  abandon: 'Abandonnée',
}

export function demandeLibelle(service: string, type: string): string {
  const s = service === 'permis' ? 'Permis de conduire' : 'Carte grise'
  return `${s} — ${type === 'duplicata' ? 'Duplicata' : service === 'permis' ? 'Nouveau' : 'Nouvelle'}`
}
