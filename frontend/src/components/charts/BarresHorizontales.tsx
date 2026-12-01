'use client'

import { useState } from 'react'
import { cn } from '@/lib/utils'

export interface BarreItem {
  cle:     string
  libelle: string
  valeur:  number
  /** Détail affiché au survol (ex. « 12 validés · 3 rejetés ») */
  detail?: string
}

interface Props {
  items:       BarreItem[]
  /** Nombre maximum de barres ; le reste est regroupé dans « Autres » */
  max?:        number
  unite?:      string
  vide?:       string
  className?:  string
}

const SERIE = '#2a78d6' // série unique : teinte séquentielle par défaut (validée)

/**
 * Barres horizontales à série unique (magnitude par catégorie).
 * Barres fines, extrémité arrondie, piste discrète, valeur en texte neutre,
 * infobulle au survol avec zone de survol plus grande que la barre.
 */
export default function BarresHorizontales({ items, max = 12, unite = 'dossier', vide = 'Aucune donnée', className }: Props) {
  const [survol, setSurvol] = useState<string | null>(null)

  if (items.length === 0) {
    return <p className="text-sm text-gray-400 py-6 text-center">{vide}</p>
  }

  const tries = [...items].sort((a, b) => b.valeur - a.valeur)
  const visibles = tries.slice(0, max)
  const reste = tries.slice(max)
  if (reste.length > 0) {
    visibles.push({
      cle: '__autres',
      libelle: `Autres (${reste.length})`,
      valeur: reste.reduce((s, i) => s + i.valeur, 0),
    })
  }
  const plafond = Math.max(...visibles.map(i => i.valeur), 1)
  const total = visibles.reduce((s, i) => s + i.valeur, 0)

  return (
    <ul className={cn('space-y-1', className)} role="list">
      {visibles.map(item => {
        const pct = total > 0 ? Math.round((item.valeur / total) * 100) : 0
        const actif = survol === item.cle
        return (
          <li
            key={item.cle}
            className={cn('relative grid grid-cols-[minmax(0,9rem)_1fr_auto] items-center gap-3 px-2 py-1.5 rounded-md transition-colors',
              actif && 'bg-gray-50')}
            onMouseEnter={() => setSurvol(item.cle)}
            onMouseLeave={() => setSurvol(null)}
            onFocus={() => setSurvol(item.cle)}
            onBlur={() => setSurvol(null)}
            tabIndex={0}
            aria-label={`${item.libelle} : ${item.valeur} ${unite}${item.valeur > 1 ? 's' : ''} (${pct} %)`}
          >
            <span className="text-xs text-gray-700 truncate" title={item.libelle}>{item.libelle}</span>
            <span className="h-2 rounded-full bg-gray-100 overflow-hidden" aria-hidden>
              <span
                className="block h-full rounded-full transition-[width] duration-300"
                style={{
                  width: `${Math.max((item.valeur / plafond) * 100, item.valeur > 0 ? 2 : 0)}%`,
                  background: SERIE,
                  opacity: survol && !actif ? 0.45 : 1,
                }}
              />
            </span>
            <span className="text-xs font-semibold text-gray-900 tabular-nums w-10 text-right">
              {item.valeur.toLocaleString('fr-FR')}
            </span>

            {actif && (
              <span className="pointer-events-none absolute right-14 -top-8 z-10 whitespace-nowrap rounded-md bg-gray-900 px-2.5 py-1.5 text-[11px] text-white shadow-lg">
                <strong className="font-semibold">{item.libelle}</strong>
                {' · '}{item.valeur.toLocaleString('fr-FR')} {unite}{item.valeur > 1 ? 's' : ''} ({pct} %)
                {item.detail && <span className="block text-gray-300">{item.detail}</span>}
              </span>
            )}
          </li>
        )
      })}
    </ul>
  )
}
