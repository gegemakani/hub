import { cn, STATUT_COLORS, STATUT_DOT, STATUT_LABELS } from '@/lib/utils'
import type { StatutDossier } from '@/types'

// ── Statut Dossier ────────────────────────────────────────────────────────

interface StatutBadgeProps {
  statut: StatutDossier
  withDot?: boolean
  className?: string
}

export function StatutBadge({ statut, withDot = false, className }: StatutBadgeProps) {
  return (
    <span
      className={cn(
        'inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-xs font-semibold border',
        STATUT_COLORS[statut],
        className
      )}
    >
      {withDot && (
        <span className={cn('w-1.5 h-1.5 rounded-full flex-shrink-0', STATUT_DOT[statut])} />
      )}
      {STATUT_LABELS[statut]}
    </span>
  )
}

// ── Badge générique ───────────────────────────────────────────────────────

interface BadgeProps {
  children: React.ReactNode
  variant?: 'default' | 'blue' | 'purple' | 'green' | 'amber' | 'red' | 'gray'
  className?: string
}

const BADGE_VARIANTS: Record<NonNullable<BadgeProps['variant']>, string> = {
  default: 'bg-gray-100 text-gray-700 border-gray-200',
  blue:    'bg-blue-100 text-blue-800 border-blue-200',
  purple:  'bg-purple-100 text-purple-800 border-purple-200',
  green:   'bg-green-100 text-green-800 border-green-200',
  amber:   'bg-amber-100 text-amber-800 border-amber-200',
  red:     'bg-red-100 text-red-800 border-red-200',
  gray:    'bg-gray-100 text-gray-600 border-gray-200',
}

export function Badge({ children, variant = 'default', className }: BadgeProps) {
  return (
    <span
      className={cn(
        'inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium border',
        BADGE_VARIANTS[variant],
        className
      )}
    >
      {children}
    </span>
  )
}

// ── Badge catégorie permis ────────────────────────────────────────────────

export function CategorieBadge({ categorie }: { categorie: string }) {
  return (
    <span className="inline-flex w-7 h-7 items-center justify-center rounded-full bg-[#055f2d] text-white text-xs font-bold flex-shrink-0">
      {categorie}
    </span>
  )
}
