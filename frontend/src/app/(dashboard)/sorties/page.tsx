'use client'

import { useState, useEffect, useCallback } from 'react'
import { lirePagination } from '@/lib/utils'
import toast from 'react-hot-toast'
import api from '@/lib/api'
import { useAuth } from '@/hooks/useAuth'
import { PackageCheck, CheckCircle2, Clock, AlertTriangle } from 'lucide-react'
import type { Dossier, PaginatedResponse } from '@/types'

/* ── Modal de confirmation / formulaire remise ─────────────────────────────── */
function RemiseModal({
  dossier,
  type,
  onConfirm,
  onCancel,
  loading,
}: {
  dossier: Dossier
  type: 'provisoire' | 'definitif'
  onConfirm: (payload: { nom_recepteur?: string; telephone_recepteur?: string }) => void
  onCancel: () => void
  loading: boolean
}) {
  const isDefinitif = type === 'definitif'
  const [nomRecepteur, setNomRecepteur] = useState('')
  const [telRecepteur, setTelRecepteur] = useState('')

  const canSubmit = !isDefinitif || (nomRecepteur.trim().length > 0 && telRecepteur.trim().length > 0)

  return (
    <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/40 backdrop-blur-sm">
      <div className="bg-white rounded-xl shadow-xl w-full max-w-sm mx-4 p-6">
        <div className="flex items-start gap-3 mb-4">
          <div className={`flex-shrink-0 w-10 h-10 rounded-full flex items-center justify-center ${isDefinitif ? 'bg-green-100' : 'bg-amber-100'}`}>
            <AlertTriangle className={`w-5 h-5 ${isDefinitif ? 'text-green-600' : 'text-amber-600'}`} />
          </div>
          <div>
            <h3 className="text-base font-semibold text-gray-900">
              Sortie {isDefinitif ? 'définitive' : 'provisoire'}
            </h3>
            <p className="text-sm text-gray-500 mt-1">
              Remise <span className="font-medium">{isDefinitif ? 'définitive' : 'provisoire'}</span> du titre pour&nbsp;:
            </p>
          </div>
        </div>

        <div className="bg-gray-50 rounded-lg px-4 py-3 mb-4 space-y-1">
          <div className="text-xs text-gray-500">Dossier</div>
          <div className="font-mono text-sm font-semibold text-[#055f2d]">{dossier.numero_dossier}</div>
          <div className="text-sm font-medium text-gray-800 mt-1">
            {dossier.usager ? (dossier.usager.nom_complet || dossier.usager.nom) : '—'}
          </div>
        </div>

        {isDefinitif && (
          <div className="space-y-3 mb-4">
            <p className="text-xs text-amber-700 bg-amber-50 border border-amber-200 rounded-lg px-3 py-2">
              Renseignez les informations de la personne qui reçoit le document.
            </p>
            <div>
              <label className="block text-xs font-medium text-gray-700 mb-1">
                Nom du récepteur <span className="text-red-500">*</span>
              </label>
              <input
                value={nomRecepteur}
                onChange={e => setNomRecepteur(e.target.value)}
                className="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-[#055f2d]"
                placeholder="Nom complet"
              />
            </div>
            <div>
              <label className="block text-xs font-medium text-gray-700 mb-1">
                Téléphone du récepteur <span className="text-red-500">*</span>
              </label>
              <input
                value={telRecepteur}
                onChange={e => setTelRecepteur(e.target.value)}
                className="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-[#055f2d]"
                placeholder="06 XXX XXX"
              />
            </div>
          </div>
        )}

        <div className="flex gap-3 justify-end">
          <button
            onClick={onCancel}
            disabled={loading}
            className="btn-secondary text-sm py-2 px-4 disabled:opacity-50"
          >
            Annuler
          </button>
          <button
            onClick={() => onConfirm(isDefinitif ? { nom_recepteur: nomRecepteur.trim(), telephone_recepteur: telRecepteur.trim() } : {})}
            disabled={loading || !canSubmit}
            className={`inline-flex items-center gap-2 px-4 py-2 text-sm font-medium rounded-lg text-white transition-colors disabled:opacity-50 ${
              isDefinitif ? 'bg-[#055f2d] hover:bg-[#044d24]' : 'bg-amber-600 hover:bg-amber-700'
            }`}
          >
            {loading
              ? <span className="w-4 h-4 border-2 border-white border-t-transparent rounded-full animate-spin" />
              : isDefinitif ? <CheckCircle2 className="w-4 h-4" /> : <Clock className="w-4 h-4" />
            }
            {loading ? 'Enregistrement…' : 'Confirmer'}
          </button>
        </div>
      </div>
    </div>
  )
}

const TYPE_LABELS: Record<string, string> = {
  carte_grise_nouvelle:  'CG Nouvelle',
  carte_grise_duplicata: 'CG Duplicata',
  permis_nouveau:        'Permis Nouveau',
  permis_duplicata:      'Permis Duplicata',
}

function formatDate(iso?: string | null) {
  if (!iso) return '—'
  return new Date(iso).toLocaleDateString('fr-FR', { day: '2-digit', month: '2-digit', year: 'numeric' })
}

type Pending = { dossier: Dossier; type: 'provisoire' | 'definitif' }

export default function SortiesPage() {
  const { peutGererRemises } = useAuth()
  const [dossiers, setDossiers]     = useState<Dossier[]>([])
  const [loading, setLoading]       = useState(true)
  const [page, setPage]             = useState(1)
  const [lastPage, setLastPage]     = useState(1)
  const [submitting, setSubmitting] = useState(false)
  const [pending, setPending]       = useState<Pending | null>(null)

  const fetchDossiers = useCallback(async (p = 1) => {
    setLoading(true)
    try {
      const { data } = await api.get<PaginatedResponse<Dossier>>('/api/dossiers', {
        params: { statut: 'valide', per_page: 20, page: p, sort_by: 'date_soumission', sort_dir: 'desc' },
      })
      setDossiers(data.data)
      setLastPage(lirePagination(data).lastPage)
      setPage(p)
    } catch {
      toast.error('Impossible de charger les dossiers.')
    } finally {
      setLoading(false)
    }
  }, [])

  useEffect(() => { fetchDossiers(1) }, [fetchDossiers])

  // Rafraîchissement automatique toutes les 30 s
  useEffect(() => {
    const t = setInterval(() => fetchDossiers(page), 30_000)
    return () => clearInterval(t)
  }, [fetchDossiers, page])

  function demanderSortie(dossier: Dossier, type: 'provisoire' | 'definitif') {
    setPending({ dossier, type })
  }

  async function confirmerSortie(extraPayload: { nom_recepteur?: string; telephone_recepteur?: string } = {}) {
    if (!pending) return
    setSubmitting(true)
    try {
      await api.post(`/api/dossiers/${pending.dossier.id}/remise`, {
        type_remise: pending.type,
        ...extraPayload,
      })
      toast.success(`Sortie ${pending.type === 'provisoire' ? 'provisoire' : 'définitive'} enregistrée — ${pending.dossier.numero_dossier}`)
      setPending(null)
      fetchDossiers(page)
    } catch (err: unknown) {
      const e = err as { response?: { data?: { errors?: Record<string, string[]>; message?: string } } }
      const msg = e?.response?.data?.errors?.dossier?.[0]
             ?? e?.response?.data?.errors?.nom_recepteur?.[0]
             ?? e?.response?.data?.errors?.telephone_recepteur?.[0]
             ?? e?.response?.data?.message
             ?? 'Erreur lors de la sortie.'
      toast.error(msg)
    } finally {
      setSubmitting(false)
    }
  }

  if (!peutGererRemises) return (
    <div className="flex items-center justify-center h-64">
      <p className="text-gray-500 text-sm">Accès réservé au superviseur et à l&apos;administrateur.</p>
    </div>
  )

  return (
    <div>
      {pending && (
        <RemiseModal
          dossier={pending.dossier}
          type={pending.type}
          onConfirm={confirmerSortie}
          onCancel={() => setPending(null)}
          loading={submitting}
        />
      )}
      <div className="mb-6">
        <h1 className="text-2xl font-bold text-gray-900 flex items-center gap-2">
          <PackageCheck className="w-6 h-6 text-[#055f2d]" />
          Sorties
        </h1>
        <p className="text-sm text-gray-500 mt-1">Délivrance des titres aux usagers — dossiers validés</p>
      </div>

      <div className="card p-0 overflow-hidden">
        {loading ? (
          <div className="flex items-center justify-center h-40">
            <div className="w-6 h-6 border-2 border-[#055f2d] border-t-transparent rounded-full animate-spin" />
          </div>
        ) : dossiers.length === 0 ? (
          <div className="text-center py-16 text-gray-500">
            <PackageCheck className="w-10 h-10 text-gray-300 mx-auto mb-3" />
            <p className="text-sm">Aucun dossier validé</p>
          </div>
        ) : (
          <>
            <div className="overflow-x-auto">
              <table className="w-full text-sm">
                <thead className="bg-gray-50 border-b border-gray-100">
                  <tr>
                    <th className="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">N° Dossier</th>
                    <th className="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Usager</th>
                    <th className="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Service</th>
                    <th className="px-4 py-3 text-center text-xs font-medium text-gray-500 uppercase border-l border-gray-200">
                      Provisoire
                    </th>
                    <th className="px-4 py-3 text-center text-xs font-medium text-gray-500 uppercase border-l border-gray-200">
                      Définitif
                    </th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-gray-50">
                  {dossiers.map(d => {
                    const rp = d.remise_provisoire
                    const rd = d.remise_definitive
                    const hasDefinitif  = !!rd
                    const hasProvisoire = !!rp

                    return (
                      <tr key={d.id} className="hover:bg-gray-50">
                        <td className="px-4 py-3 font-mono text-xs font-medium text-[#055f2d]">
                          {d.numero_dossier}
                        </td>
                        <td className="px-4 py-3 text-gray-900 font-medium">
                          {d.usager ? (d.usager.nom_complet || d.usager.nom) : '—'}
                        </td>
                        <td className="px-4 py-3 text-gray-500 text-xs">
                          {TYPE_LABELS[d.type_service] ?? d.type_service_label}
                        </td>

                        {/* ── Provisoire ── */}
                        <td className="px-4 py-3 text-center border-l border-gray-100">
                          {hasProvisoire ? (
                            <div className="inline-flex flex-col items-center gap-0.5">
                              <span className="inline-flex items-center gap-1 text-xs text-amber-700 font-medium">
                                <CheckCircle2 className="w-4 h-4" /> Remis
                              </span>
                              <span className="text-xs text-gray-400">{formatDate(rp?.date_remise)}</span>
                            </div>
                          ) : hasDefinitif ? (
                            // Définitif déjà remis → provisoire impossible
                            <span className="text-gray-300 text-xs">N/A</span>
                          ) : (
                            <button
                              onClick={() => demanderSortie(d, 'provisoire')}
                              className="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-medium rounded-lg border border-amber-300 text-amber-700 bg-amber-50 hover:bg-amber-100 transition-colors"
                            >
                              <Clock className="w-3.5 h-3.5" />
                              Sortie
                            </button>
                          )}
                        </td>

                        {/* ── Définitif ── */}
                        <td className="px-4 py-3 text-center border-l border-gray-100">
                          {hasDefinitif ? (
                            <div className="inline-flex flex-col items-center gap-0.5">
                              <span className="inline-flex items-center gap-1 text-xs text-green-700 font-medium">
                                <CheckCircle2 className="w-4 h-4" /> Remis
                              </span>
                              <span className="text-xs text-gray-400">{formatDate(rd?.date_remise)}</span>
                            </div>
                          ) : (
                            <button
                              onClick={() => demanderSortie(d, 'definitif')}
                              className="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-medium rounded-lg border border-[#055f2d] text-[#055f2d] bg-green-50 hover:bg-green-100 transition-colors"
                            >
                              <CheckCircle2 className="w-3.5 h-3.5" />
                              Sortie
                            </button>
                          )}
                        </td>
                      </tr>
                    )
                  })}
                </tbody>
              </table>
            </div>

            {lastPage > 1 && (
              <div className="px-4 py-3 border-t border-gray-100 flex items-center justify-between">
                <p className="text-xs text-gray-500">Page {page} sur {lastPage}</p>
                <div className="flex gap-2">
                  <button disabled={page === 1} onClick={() => fetchDossiers(page - 1)}
                    className="btn-secondary text-xs py-1 px-2 disabled:opacity-40">Précédent</button>
                  <button disabled={page === lastPage} onClick={() => fetchDossiers(page + 1)}
                    className="btn-secondary text-xs py-1 px-2 disabled:opacity-40">Suivant</button>
                </div>
              </div>
            )}
          </>
        )}
      </div>
    </div>
  )
}
