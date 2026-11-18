'use client'

import { useState, useEffect, useCallback } from 'react'
import { lirePagination } from '@/lib/utils'
import api from '@/lib/api'
import { Search, Users, ChevronLeft, ChevronRight, Plus } from 'lucide-react'
import type { Usager, PaginatedResponse } from '@/types'
import Link from 'next/link'
import { useAuth } from '@/hooks/useAuth'

export default function UsagersPage() {
  const { isGuichetier, isAdministrateur } = useAuth()
  const [usagers, setUsagers] = useState<Usager[]>([])
  const [loading, setLoading] = useState(true)
  const [page, setPage]       = useState(1)
  const [lastPage, setLastPage] = useState(1)
  const [total, setTotal]     = useState(0)
  const [search, setSearch]   = useState('')

  const fetch = useCallback(async () => {
    setLoading(true)
    try {
      const params: any = { page }
      if (search) params.search = search
      const { data } = await api.get<PaginatedResponse<Usager>>('/api/usagers', { params })
      setUsagers(data.data)
      setLastPage(lirePagination(data).lastPage)
      setTotal(lirePagination(data).total)
    } finally { setLoading(false) }
  }, [page, search])

  useEffect(() => { fetch() }, [fetch])

  return (
    <div>
      <div className="flex items-center justify-between mb-6">
        <div>
          <h1 className="text-2xl font-bold text-gray-900">Usagers</h1>
          <p className="text-sm text-gray-500 mt-0.5">{total} usager{total > 1 ? 's' : ''} enregistré{total > 1 ? 's' : ''}</p>
        </div>
        {(isGuichetier || isAdministrateur) && (
          <Link href="/usagers/nouveau" className="btn-primary">
            <Plus className="w-4 h-4" /> Nouvel usager
          </Link>
        )}
      </div>

      {/* Search */}
      <div className="card mb-5">
        <div className="relative">
          <Search className="absolute left-3 top-1/2 -translate-y-1/2 w-4 h-4 text-gray-400" />
          <input
            type="text"
            placeholder="Rechercher par nom, prénom ou CNI..."
            value={search}
            onChange={e => { setSearch(e.target.value); setPage(1) }}
            className="input pl-9"
          />
        </div>
      </div>

      <div className="card overflow-hidden p-0">
        {loading ? (
          <div className="p-8 text-center">
            <div className="w-6 h-6 border-2 border-[#055f2d] border-t-transparent rounded-full animate-spin mx-auto mb-3" />
            <p className="text-sm text-gray-500">Chargement...</p>
          </div>
        ) : usagers.length === 0 ? (
          <div className="p-12 text-center">
            <Users className="w-10 h-10 text-gray-300 mx-auto mb-3" />
            <p className="text-gray-500 text-sm">Aucun usager trouvé</p>
          </div>
        ) : (
          <>
            <div className="overflow-x-auto">
              <table className="w-full text-sm">
                <thead className="bg-gray-50 border-b border-gray-100">
                  <tr>
                    {['Nom complet', 'CNI', 'Téléphone', 'Dossiers', ''].map(h => (
                      <th key={h} className="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">{h}</th>
                    ))}
                  </tr>
                </thead>
                <tbody className="divide-y divide-gray-50">
                  {usagers.map(u => (
                    <tr key={u.id} className="hover:bg-gray-50">
                      <td className="px-4 py-3 font-medium text-gray-900">{u.prenom} {u.nom}</td>
                      <td className="px-4 py-3 text-gray-500 text-xs font-mono">{u.numero_cni || '—'}</td>
                      <td className="px-4 py-3 text-gray-500 text-xs">{u.telephone || '—'}</td>
                      <td className="px-4 py-3 text-center">
                        <Link href={`/dossiers?search=${encodeURIComponent(u.nom)}`} className="text-xs text-[#055f2d] hover:underline">
                          Voir
                        </Link>
                      </td>
                      <td className="px-4 py-3">
                        <Link href={`/usagers/${u.id}`} className="text-[#055f2d] hover:underline text-xs font-medium">
                          Détail →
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
