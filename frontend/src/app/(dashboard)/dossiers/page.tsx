'use client'

import { useState, useEffect, useCallback } from 'react'
import Link from 'next/link'
import api from '@/lib/api'
import { useAuth } from '@/hooks/useAuth'
import { Search, Plus, FileText, ChevronLeft, ChevronRight, Calendar, X } from 'lucide-react'
import { cn, formatDateTime, TYPE_SERVICE_LABELS, STATUT_LABELS, STATUT_COLORS, lirePagination, libelleGuichet } from '@/lib/utils'
import type { Dossier, PaginatedResponse, StatutDossier, TypeService } from '@/types'

export default function DossiersPage() {
  const { user } = useAuth()
  const [dossiers, setDossiers] = useState<Dossier[]>([])
  const [loading, setLoading] = useState(true)
  const [page, setPage] = useState(1)
  const [lastPage, setLastPage] = useState(1)
  const [total, setTotal] = useState(0)
  const [search, setSearch] = useState('')
  const [statut, setStatut] = useState<StatutDossier | ''>('')
  const [typeService, setTypeService] = useState<TypeService | ''>('')
  const [dateDebut, setDateDebut] = useState('')
  const [dateFin, setDateFin] = useState('')

  const hasDateFilter = dateDebut || dateFin

  const fetchDossiers = useCallback(async () => {
    setLoading(true)
    try {
      const params: Record<string, string | number> = { page }
      if (search) params.search = search
      if (statut) params.statut = statut
      if (typeService) params.type_service = typeService
      if (dateDebut) params.date_debut = dateDebut
      if (dateFin) params.date_fin = dateFin

      const { data } = await api.get<PaginatedResponse<Dossier>>('/api/dossiers', { params })
      setDossiers(data.data)
      setLastPage(lirePagination(data).lastPage)
      setTotal(lirePagination(data).total)
    } finally {
      setLoading(false)
    }
  }, [page, search, statut, typeService, dateDebut, dateFin])

  useEffect(() => { fetchDossiers() }, [fetchDossiers])

  return (
    <div>
      {/* Header */}
      <div className="flex items-center justify-between mb-6">
        <div>
          <h1 className="text-2xl font-bold text-gray-900">Dossiers</h1>
          <p className="text-sm text-gray-500 mt-0.5">{total} dossier{total > 1 ? 's' : ''} au total</p>
        </div>
        {(user?.role === 'guichetier' || user?.role === 'superviseur' || user?.role === 'administrateur') && (
          <Link href="/dossiers/nouveau" className="btn-primary">
            <Plus className="w-4 h-4" />
            Nouveau dossier
          </Link>
        )}
      </div>

      {/* Filtres */}
      <div className="card mb-5 space-y-3">
        <div className="flex flex-col sm:flex-row gap-3">
          <div className="relative flex-1">
            <Search className="absolute left-3 top-1/2 -translate-y-1/2 w-4 h-4 text-gray-400" />
            <input
              type="text"
              placeholder="Rechercher par numéro ou usager..."
              value={search}
              onChange={e => { setSearch(e.target.value); setPage(1) }}
              className="input pl-9"
            />
          </div>
          <select value={statut} onChange={e => { setStatut(e.target.value as StatutDossier | ''); setPage(1) }} className="select w-auto">
            <option value="">Tous les statuts</option>
            <option value="en_attente">En attente</option>
            <option value="valide">Validé</option>
            <option value="rejete">Rejeté</option>
          </select>
          <select value={typeService} onChange={e => { setTypeService(e.target.value as TypeService | ''); setPage(1) }} className="select w-auto">
            <option value="">Tous les services</option>
            <option value="carte_grise_nouvelle">Carte Grise Nouvelle</option>
            <option value="carte_grise_duplicata">Carte Grise Duplicata</option>
            <option value="permis_nouveau">Permis Nouveau</option>
            <option value="permis_duplicata">Permis Duplicata</option>
          </select>
        </div>

        {/* Filtre par date */}
        <div className="flex flex-col sm:flex-row gap-3 items-center">
          <div className="flex items-center gap-2 flex-1">
            <Calendar className="w-4 h-4 text-gray-400 flex-shrink-0" />
            <span className="text-sm text-gray-500 flex-shrink-0">Du</span>
            <input
              type="date"
              value={dateDebut}
              onChange={e => { setDateDebut(e.target.value); setPage(1) }}
              className="input flex-1"
            />
            <span className="text-sm text-gray-500 flex-shrink-0">au</span>
            <input
              type="date"
              value={dateFin}
              min={dateDebut || undefined}
              onChange={e => { setDateFin(e.target.value); setPage(1) }}
              className="input flex-1"
            />
          </div>
          {hasDateFilter && (
            <button
              onClick={() => { setDateDebut(''); setDateFin(''); setPage(1) }}
              className="flex items-center gap-1 text-xs text-gray-400 hover:text-gray-600 transition-colors flex-shrink-0"
            >
              <X className="w-3.5 h-3.5" />
              Effacer les dates
            </button>
          )}
        </div>
      </div>

      {/* Table */}
      <div className="card overflow-hidden p-0">
        {loading ? (
          <div className="p-8 text-center">
            <div className="w-6 h-6 border-2 border-[#055f2d] border-t-transparent rounded-full animate-spin mx-auto mb-3" />
            <p className="text-sm text-gray-500">Chargement...</p>
          </div>
        ) : dossiers.length === 0 ? (
          <div className="p-12 text-center">
            <FileText className="w-10 h-10 text-gray-300 mx-auto mb-3" />
            <p className="text-gray-500 text-sm">Aucun dossier trouvé</p>
            {user?.role === 'guichetier' && (
              <Link href="/dossiers/nouveau" className="btn-primary mt-4 inline-flex">
                <Plus className="w-4 h-4" /> Créer un dossier
              </Link>
            )}
          </div>
        ) : (
          <>
            <div className="overflow-x-auto">
              <table className="w-full text-sm">
                <thead className="bg-gray-50 border-b border-gray-100">
                  <tr>
                    {['N° Dossier', 'Usager', 'Service', 'Guichet', 'Agent', 'Date', 'Statut', ''].map(h => (
                      <th key={h} className="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wide">{h}</th>
                    ))}
                  </tr>
                </thead>
                <tbody className="divide-y divide-gray-50">
                  {dossiers.map(d => (
                    <tr key={d.id} className="hover:bg-gray-50 transition-colors">
                      <td className="px-4 py-3 font-mono text-xs font-semibold text-[#055f2d]">
                        {d.numero_dossier}
                      </td>
                      <td className="px-4 py-3 text-gray-900 font-medium">
                        {d.usager?.prenom} {d.usager?.nom}
                      </td>
                      <td className="px-4 py-3 text-gray-500 text-xs">
                        {TYPE_SERVICE_LABELS[d.type_service]}
                      </td>
                      <td className="px-4 py-3 text-gray-500 text-xs">
                        {libelleGuichet(d.guichet?.numero)}
                      </td>
                      <td className="px-4 py-3 text-gray-500 text-xs">
                        {d.agent?.prenom} {d.agent?.nom}
                      </td>
                      <td className="px-4 py-3 text-gray-500 text-xs whitespace-nowrap">
                        {formatDateTime(d.date_soumission)}
                      </td>
                      <td className="px-4 py-3">
                        <span className={cn('inline-flex px-2 py-0.5 rounded-full text-xs font-medium', STATUT_COLORS[d.statut])}>
                          {STATUT_LABELS[d.statut]}
                        </span>
                      </td>
                      <td className="px-4 py-3">
                        <Link href={`/dossiers/${d.id}`} className="text-[#055f2d] hover:underline text-xs font-medium">
                          Voir →
                        </Link>
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>

            {/* Pagination */}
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
