'use client'

import { useEffect, useRef, useState } from 'react'
import { Table2, BarChart3 } from 'lucide-react'

export interface Serie {
  cle:     string
  libelle: string
  couleur: string
}

export interface Colonne {
  periode: string
  libelle: string
  valeurs: Record<string, number>
}

interface Props {
  colonnes: Colonne[]
  series:   Serie[]
  titre:    string
  vide?:    string
}

const HAUTEUR = 220
const MARGE_G = 36
const MARGE_B = 28
const ECART = 2 // espace (couleur de fond) entre segments empilés

function graduation(max: number): number[] {
  if (max <= 0) return [0]
  const brut = max / 4
  const p = Math.pow(10, Math.floor(Math.log10(brut)))
  const pas = [1, 2, 5, 10].map(m => m * p).find(s => s >= brut) ?? brut
  const out: number[] = []
  for (let v = 0; v <= max + pas * 0.001; v += pas) out.push(Math.round(v))
  if (out[out.length - 1] < max) out.push(out[out.length - 1] + pas)
  return out
}

/**
 * Colonnes empilées (évolution dans le temps, une série par statut).
 * Légende toujours présente, infobulle au survol, vue tableau alternative
 * (accessibilité : l'identité ne repose jamais sur la seule couleur).
 */
export default function ColonnesEmpilees({ colonnes, series, titre, vide = 'Aucune donnée' }: Props) {
  const [survol, setSurvol] = useState<number | null>(null)
  const [vueTableau, setVueTableau] = useState(false)

  // Largeur réelle du conteneur : le SVG est dessiné à l'échelle 1:1 (pas d'étirement)
  const conteneur = useRef<HTMLDivElement>(null)
  const [largeurDispo, setLargeurDispo] = useState(0)
  useEffect(() => {
    const el = conteneur.current
    if (!el) return
    const ro = new ResizeObserver(([e]) => setLargeurDispo(Math.floor(e.contentRect.width)))
    ro.observe(el)
    return () => ro.disconnect()
  }, [vueTableau, colonnes.length])

  const totaux = colonnes.map(c => series.reduce((s, se) => s + (c.valeurs[se.cle] ?? 0), 0))
  const ticks = graduation(Math.max(...totaux, 0))
  const plafond = ticks[ticks.length - 1] || 1

  // Au-delà de la largeur disponible (longues périodes), défilement horizontal
  const largeurMin = Math.max(colonnes.length * 34 + MARGE_G + 8, largeurDispo || 320)
  const zoneH = HAUTEUR - MARGE_B
  const pasX = (largeurMin - MARGE_G - 8) / Math.max(colonnes.length, 1)
  const largeurBarre = Math.min(Math.max(pasX * 0.6, 8), 40)

  return (
    <div>
      <div className="flex items-center justify-between mb-3 gap-3">
        <div className="flex flex-wrap items-center gap-x-4 gap-y-1" aria-label={`Légende — ${titre}`}>
          {series.map(s => (
            <span key={s.cle} className="inline-flex items-center gap-1.5 text-xs text-gray-600">
              <span className="w-2.5 h-2.5 rounded-sm" style={{ background: s.couleur }} aria-hidden />
              {s.libelle}
            </span>
          ))}
        </div>
        <button
          type="button"
          onClick={() => setVueTableau(v => !v)}
          className="inline-flex items-center gap-1 text-xs text-gray-500 hover:text-gray-800"
        >
          {vueTableau ? <><BarChart3 className="w-3.5 h-3.5" /> Graphique</> : <><Table2 className="w-3.5 h-3.5" /> Tableau</>}
        </button>
      </div>

      {colonnes.length === 0 ? (
        <p className="text-sm text-gray-400 py-10 text-center">{vide}</p>
      ) : vueTableau ? (
        <div className="overflow-x-auto">
          <table className="w-full text-xs">
            <thead>
              <tr className="text-left text-gray-500 border-b border-gray-100">
                <th className="py-1.5 pr-3 font-medium">Période</th>
                {series.map(s => <th key={s.cle} className="py-1.5 pr-3 font-medium text-right">{s.libelle}</th>)}
                <th className="py-1.5 font-medium text-right">Total</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-gray-50">
              {colonnes.map((c, i) => (
                <tr key={c.periode}>
                  <td className="py-1.5 pr-3 text-gray-700">{c.libelle}</td>
                  {series.map(s => <td key={s.cle} className="py-1.5 pr-3 text-right tabular-nums">{(c.valeurs[s.cle] ?? 0).toLocaleString('fr-FR')}</td>)}
                  <td className="py-1.5 text-right font-semibold tabular-nums">{totaux[i].toLocaleString('fr-FR')}</td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      ) : (
        <div ref={conteneur} className="relative overflow-x-auto">
          <svg
            viewBox={`0 0 ${largeurMin} ${HAUTEUR}`}
            width={largeurMin}
            height={HAUTEUR}
            className="block"
            role="img"
            aria-label={titre}
            onMouseLeave={() => setSurvol(null)}
          >
            {/* Grille horizontale discrète */}
            {ticks.map(t => {
              const y = zoneH - (t / plafond) * (zoneH - 8)
              return (
                <g key={t}>
                  <line x1={MARGE_G} x2={largeurMin - 4} y1={y} y2={y} stroke="#eceae6" strokeWidth={1} />
                  <text x={MARGE_G - 6} y={y + 3} textAnchor="end" fontSize={10} fill="#8a8984">{t.toLocaleString('fr-FR')}</text>
                </g>
              )
            })}

            {colonnes.map((c, i) => {
              const cx = MARGE_G + pasX * i + pasX / 2
              const x = cx - largeurBarre / 2
              let yCourant = zoneH
              const segments = series
                .map(s => ({ s, v: c.valeurs[s.cle] ?? 0 }))
                .filter(seg => seg.v > 0)
              const actif = survol === i
              return (
                <g key={c.periode} opacity={survol !== null && !actif ? 0.5 : 1}>
                  {/* zone de survol plus large que la barre */}
                  <rect
                    x={MARGE_G + pasX * i}
                    y={0}
                    width={pasX}
                    height={zoneH}
                    fill={actif ? '#f4f3f0' : 'transparent'}
                    onMouseEnter={() => setSurvol(i)}
                  />
                  {segments.map((seg, k) => {
                    const h = (seg.v / plafond) * (zoneH - 8)
                    const haut = k === segments.length - 1
                    const y = yCourant - h
                    const hVisible = Math.max(h - (k > 0 ? ECART : 0), 1)
                    yCourant = y
                    return (
                      <rect
                        key={seg.s.cle}
                        x={x}
                        y={y}
                        width={largeurBarre}
                        height={hVisible}
                        rx={haut ? 4 : 0}
                        fill={seg.s.couleur}
                        pointerEvents="none"
                      />
                    )
                  })}
                  <text x={cx} y={HAUTEUR - 10} textAnchor="middle" fontSize={10} fill="#52514e">
                    {c.libelle}
                  </text>
                </g>
              )
            })}
            <line x1={MARGE_G} x2={largeurMin - 4} y1={zoneH} y2={zoneH} stroke="#c3c2b7" strokeWidth={1} />
          </svg>

          {survol !== null && colonnes[survol] && (
            <div
              className="pointer-events-none absolute top-2 z-10 rounded-md bg-gray-900 px-3 py-2 text-[11px] text-white shadow-lg"
              style={{
                left: `${Math.min(((MARGE_G + pasX * survol + pasX) / largeurMin) * 100, 70)}%`,
              }}
            >
              <p className="font-semibold mb-1">{colonnes[survol].libelle} · {totaux[survol].toLocaleString('fr-FR')} dossiers</p>
              {series.map(s => (
                <p key={s.cle} className="flex items-center gap-1.5">
                  <span className="w-2 h-2 rounded-sm" style={{ background: s.couleur }} />
                  {s.libelle} : <span className="font-semibold tabular-nums">{(colonnes[survol].valeurs[s.cle] ?? 0).toLocaleString('fr-FR')}</span>
                </p>
              ))}
            </div>
          )}
        </div>
      )}
    </div>
  )
}
