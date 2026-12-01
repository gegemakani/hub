'use client'

import Link from 'next/link'
import { AlertTriangle, Archive } from 'lucide-react'
import { cn, formatDateTime, STATUT_COLORS } from '@/lib/utils'
import type { DoublonPermis } from '@/types'

interface Props {
  doublons: DoublonPermis[]
  compact?: boolean
}

/**
 * Alerte affichée au validateur lorsqu'un dossier de permis concorde
 * (numéro + catégorie + département) avec un dossier existant.
 * La détection est faite côté serveur (GET /api/dossiers/{id}/doublons).
 */
export default function DoublonsAlerte({ doublons, compact = false }: Props) {
  if (doublons.length === 0) return null

  const nbDossiers = new Set(doublons.map(d => d.dossier_id)).size

  return (
    <div className="rounded-xl border border-amber-300 bg-amber-50 p-4" role="alert">
      <div className="flex items-start gap-3">
        <AlertTriangle className="w-5 h-5 text-amber-600 flex-shrink-0 mt-0.5" />
        <div className="flex-1 min-w-0">
          <p className="font-semibold text-amber-900 text-sm">
            Doublon de permis détecté — {nbDossiers} dossier{nbDossiers > 1 ? 's' : ''} existant{nbDossiers > 1 ? 's' : ''}
          </p>
          {!compact && (
            <p className="text-xs text-amber-800 mt-0.5">
              Même numéro de permis, même catégorie et même département. Vérifiez avant de valider.
            </p>
          )}

          <div className="mt-3 overflow-x-auto">
            <table className="w-full text-xs">
              <thead>
                <tr className="text-left text-amber-900/70">
                  <th className="py-1 pr-3 font-medium">Cat.</th>
                  <th className="py-1 pr-3 font-medium">N° permis</th>
                  <th className="py-1 pr-3 font-medium">Département</th>
                  <th className="py-1 pr-3 font-medium">Dossier existant</th>
                  <th className="py-1 pr-3 font-medium">Soumis le</th>
                  <th className="py-1 font-medium">Statut</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-amber-200">
                {doublons.map((d, i) => (
                  <tr key={`${d.dossier_id}-${d.categorie}-${i}`} className="text-amber-950">
                    <td className="py-1.5 pr-3 font-semibold">{d.categorie}</td>
                    <td className="py-1.5 pr-3 font-mono">{d.numero_permis_existant}</td>
                    <td className="py-1.5 pr-3">{d.departement_existant}</td>
                    <td className="py-1.5 pr-3">
                      {d.archive ? (
                        <span className="inline-flex items-center gap-1 font-mono">
                          {d.numero_dossier}
                          <span className="inline-flex items-center gap-0.5 px-1.5 py-0.5 rounded bg-gray-200 text-gray-700 font-sans text-[10px]">
                            <Archive className="w-3 h-3" /> archivé
                          </span>
                        </span>
                      ) : (
                        <Link href={`/dossiers/${d.dossier_id}`} className="font-mono text-[#055f2d] underline hover:no-underline" target="_blank">
                          {d.numero_dossier}
                        </Link>
                      )}
                      {d.usager && <span className="block text-[11px] text-amber-800/80">{d.usager}</span>}
                    </td>
                    <td className="py-1.5 pr-3 whitespace-nowrap">{d.date_soumission ? formatDateTime(d.date_soumission) : '—'}</td>
                    <td className="py-1.5">
                      <span className={cn('inline-flex px-2 py-0.5 rounded-full text-[11px] font-semibold', STATUT_COLORS[d.statut])}>
                        {d.statut_label}
                      </span>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        </div>
      </div>
    </div>
  )
}
