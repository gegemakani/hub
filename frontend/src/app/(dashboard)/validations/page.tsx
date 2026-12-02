'use client'

import { useState, useEffect, useCallback } from 'react'
import Link from 'next/link'
import api from '@/lib/api'
import { useAuth } from '@/hooks/useAuth'
import { useRouter } from 'next/navigation'
import { ClipboardCheck, Clock, CheckCircle, ChevronLeft, ChevronRight } from 'lucide-react'
import { formatDateTime, TYPE_SERVICE_LABELS, lirePagination, libelleGuichet } from '@/lib/utils'
import type { Dossier, PaginatedResponse } from '@/types'

export default function ValidationsPage() {
  const { loading: authLoading, peutValider } = useAuth()
  const router = useRouter()
  const [dossiers, setDossiers] = useState<Dossier[]>([])
  const [loading, setLoading]   = useState(true)
  const [page, setPage]         = useState(1)
  const [lastPage, setLastPage] = useState(1)
  const [total, setTotal]       = useState(0)

  useEffect(() => {
    if (!authLoading && !peutValider) {
      router.replace('/dashboard')
    }
  }, [peutValider, authLoading, router])

  const fetchDossiers = useCallback(async () => {
    setLoading(true)
    try {
      const { data } = await api.get<PaginatedResponse<Dossier>>('/api/dossiers', {
        params: { statut: 'en_attente', page },
      })
      setDossiers(data.data)
      setLastPage(lirePagination(data).lastPage)
      setTotal(lirePagination(data).total)
    } finally { setLoading(false) }
  }, [page])

  useEffect(() => { if (peutValider) fetchDossiers() }, [fetchDossiers, peutValider])

  // Rafraîchissement automatique toutes les 30 s
  useEffect(() => {
    if (!peutValider) return
    const t = setInterval(() => fetchDossiers(), 30_000)
    return () => clearInterval(t)
  }, [fetchDossiers, peutValider])

  return (
    <div>
      <div className="mb-6">
        <h1 className="text-2xl font-bold text-gray-900 flex items-center gap-2">
          <ClipboardCheck className="w-6 h-6 text-[#055f2d]" /> File de validation
        </h1>
        <p className="text-sm text-gray-500 mt-0.5">{total} dossier{total > 1 ? 's' : ''} en attente de validation</p>
      </div>

      {/* Stats rapides */}
      <div className="grid grid-cols-3 gap-4 mb-6">
        <div className="card border border-amber-200 flex items-center gap-4">
          <div className="w-10 h-10 bg-amber-50 rounded-lg flex items-center justify-center">
            <Clock className="w-5 h-5 text-amber-600" />
          </div>
          <div>
            <p className="text-2xl font-bold text-gray-900">{total}</p>
            <p className="text-xs text-gray-500">En attente</p>
          </div>
        </div>
        <div className="card border border-green-200 flex items-center gap-4">
          <div className="w-10 h-10 bg-green-50 rounded-lg flex items-center justify-center">
            <CheckCircle className="w-5 h-5 text-green-600" />
          </div>
          <div>
            <p className="text-xs text-gray-500">Action rapide : valider depuis le détail</p>
          </div>
        </div>
        <div className="card border border-blue-200 flex items-center gap-4">
          <div className="w-10 h-10 bg-blue-50 rounded-lg flex items-center justify-center">
            <ClipboardCheck className="w-5 h-5 text-blue-600" />
          </div>
          <div>
            <p className="text-xs text-gray-500">Cliquer sur un dossier pour le traiter</p>
          </div>
        </div>
      </div>

      <div className="card overflow-hidden p-0">
        {loading ? (
          <div className="p-8 text-center">
            <div className="w-6 h-6 border-2 border-[#055f2d] border-t-transparent rounded-full animate-spin mx-auto mb-3" />
            <p className="text-sm text-gray-500">Chargement...</p>
          </div>
        ) : dossiers.length === 0 ? (
          <div className="p-12 text-center">
            <CheckCircle className="w-10 h-10 text-green-300 mx-auto mb-3" />
            <p className="text-gray-500 font-medium">Aucun dossier en attente</p>
            <p className="text-gray-400 text-sm mt-1">Tous les dossiers ont été traités</p>
          </div>
        ) : (
          <>
            <div className="overflow-x-auto">
              <table className="w-full text-sm">
                <thead className="bg-gray-50 border-b border-gray-100">
                  <tr>
                    {['N° Dossier', 'Usager', 'Service', 'Guichet', 'Agent', 'Soumis le', 'Action'].map(h => (
                      <th key={h} className="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">{h}</th>
                    ))}
                  </tr>
                </thead>
                <tbody className="divide-y divide-gray-50">
                  {dossiers.map(d => (
                    <tr key={d.id} className="hover:bg-amber-50 transition-colors">
                      <td className="px-4 py-3 font-mono text-xs font-semibold text-[#055f2d]">
                        {d.numero_dossier}
                      </td>
                      <td className="px-4 py-3 font-medium text-gray-900">
                        {d.usager?.prenom} {d.usager?.nom}
                      </td>
                      <td className="px-4 py-3 text-gray-500 text-xs">
                        {TYPE_SERVICE_LABELS[d.type_service]}
                      </td>
                      <td className="px-4 py-3 text-gray-500 text-xs">{libelleGuichet(d.guichet?.numero)}</td>
                      <td className="px-4 py-3 text-gray-500 text-xs">
                        {d.agent?.prenom} {d.agent?.nom}
                      </td>
                      <td className="px-4 py-3 text-gray-500 text-xs whitespace-nowrap">
                        {formatDateTime(d.date_soumission)}
                      </td>
                      <td className="px-4 py-3">
                        <Link
                          href={`/dossiers/${d.id}`}
                          className="inline-flex items-center gap-1 px-3 py-1.5 bg-[#055f2d] text-white text-xs rounded-lg hover:bg-[#044a23] transition-colors font-medium"
                        >
                          <ClipboardCheck className="w-3 h-3" /> Traiter
                        </Link>
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
            <div className="px-4 py-3 border-t border-gray-100 flex items-center justify-between">
              <p className="text-xs text-gray-500">Page {page} sur {lastPage}</p>
              <div className="flex gap-2">
                <button onClick={() => setPage(p => p - 1)} disabled={page <= 1} className="btn-secondary py-1 px-2 disabled:opacity-40">
                  <ChevronLeft className="w-4 h-4" />
                </button>
                <button onClick={() => setPage(p => p + 1)} disabled={page >= lastPage} className="btn-secondary py-1 px-2 disabled:opacity-40">
                  <ChevronRight className="w-4 h-4" />
                </button>
              </div>
            </div>
          </>
        )}
      </div>
    </div>
  )
}
