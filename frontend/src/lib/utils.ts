import { clsx, type ClassValue } from 'clsx'
import { twMerge } from 'tailwind-merge'
import type { StatutDossier, TypeService } from '@/types'

// ── Tailwind class merger ─────────────────────────────────────────────────

export function cn(...inputs: ClassValue[]) {
  return twMerge(clsx(inputs))
}

// ── Formatage dates ───────────────────────────────────────────────────────

export function formatDate(dateStr: string | null | undefined): string {
  if (!dateStr) return '—'
  return new Date(dateStr).toLocaleDateString('fr-FR', {
    day:   '2-digit',
    month: '2-digit',
    year:  'numeric',
  })
}

export function formatDateTime(dateStr: string | null | undefined): string {
  if (!dateStr) return '—'
  return new Date(dateStr).toLocaleDateString('fr-FR', {
    day:    '2-digit',
    month:  '2-digit',
    year:   'numeric',
    hour:   '2-digit',
    minute: '2-digit',
  })
}

export function formatDateLong(dateStr: string | null | undefined): string {
  if (!dateStr) return '—'
  return new Date(dateStr).toLocaleDateString('fr-FR', {
    weekday: 'long',
    day:     'numeric',
    month:   'long',
    year:    'numeric',
  })
}

// ── Labels & couleurs statut ──────────────────────────────────────────────

export const STATUT_LABELS: Record<StatutDossier, string> = {
  en_attente: 'En attente',
  valide:     'Validé',
  rejete:     'Rejeté',
}

export const STATUT_COLORS: Record<StatutDossier, string> = {
  en_attente: 'bg-amber-100  text-amber-800  border-amber-200',
  valide:     'bg-green-100  text-green-800  border-green-200',
  rejete:     'bg-red-100    text-red-800    border-red-200',
}

export const STATUT_DOT: Record<StatutDossier, string> = {
  en_attente: 'bg-amber-500',
  valide:     'bg-green-500',
  rejete:     'bg-red-500',
}

// ── Labels type service ───────────────────────────────────────────────────

export const TYPE_SERVICE_LABELS: Record<TypeService, string> = {
  carte_grise_nouvelle:  'Carte Grise Nouvelle',
  carte_grise_duplicata: 'Carte Grise Duplicata',
  permis_nouveau:        'Permis Nouveau',
  permis_duplicata:      'Permis Duplicata',
}

export const TYPE_SERVICE_ICONS: Record<TypeService, string> = {
  carte_grise_nouvelle:  '🚗',
  carte_grise_duplicata: '📋',
  permis_nouveau:        '🪪',
  permis_duplicata:      '📄',
}

// ── Catégories permis ─────────────────────────────────────────────────────

export const CATEGORIES_PERMIS = ['A', 'A1', 'B', 'C', 'D', 'E', 'F', 'G'] as const

export const CATEGORIE_DESCRIPTIONS: Record<string, string> = {
  A:  'Motocyclettes (> 50 cm³)',
  A1: 'Motocyclettes légères (≤ 125 cm³)',
  B:  'Voitures particulières',
  C:  'Poids lourds (> 3,5 t)',
  D:  'Autobus et autocars',
  E:  'Véhicules avec remorque',
  F:  'Tricycles à moteur',
  G:  'Engins agricoles',
}

// ── Extrait le message d'erreur Axios/API ─────────────────────────────────

export function getErrorMessage(error: unknown): string {
  if (typeof error === 'object' && error !== null && 'response' in error) {
    const resp = (error as { response: { data?: { message?: string; errors?: Record<string, string[]> } } }).response
    if (resp?.data?.message) return resp.data.message
    if (resp?.data?.errors) {
      return Object.values(resp.data.errors).flat().join(' ')
    }
  }
  if (error instanceof Error) return error.message
  return 'Une erreur inattendue est survenue.'
}

// ── Initiales d'un utilisateur ────────────────────────────────────────────

export function getInitials(prenom: string, nom: string): string {
  return `${prenom[0] ?? ''}${nom[0] ?? ''}`.toUpperCase()
}
