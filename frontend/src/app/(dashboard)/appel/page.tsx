'use client'

import { useState, useEffect, useCallback } from 'react'
import { dossiersApi } from '@/lib/api'
import { useAuth } from '@/hooks/useAuth'
import { Search, PhoneCall, CheckCircle, Loader2 } from 'lucide-react'
import { cn, formatDateTime, TYPE_SERVICE_LABELS } from '@/lib/utils'
import toast from 'react-hot-toast'
import type { Dossier, PaginatedResponse } from '@/types'

export default function AppelPage() {
  const { user } = useAuth()
  const [dossiers, setDossiers] = useState<Dossier[]>([])
  const [loading, setLoading] = useState(true)
  const [search, setSearch] = useState('')
  const [calling, setCalling] = useState<number | null>(null)
  const [called, setCalled] = useState<Set<number>>(new Set())

  const today = new Date().toISOString().slice(0, 10)

  const fetchDossiers = useCallback(async () => {
    setLoading(true)
    try {
      const { data } = await dossiersApi.list({
        statut: 'valide',
        date_debut: today,
        date_fin: today,
        per_page: 100,
        sort_by: 'date_soumission',
        sort_dir: 'asc',
        ...(search ? { search } : {}),
      })
      setDossiers((data as PaginatedResponse<Dossier>).data)
    } finally {
      setLoading(false)
    }
  }, [search, today])

  useEffect(() => { fetchDossiers() }, [fetchDossiers])

  // Auto-refresh toutes les 30 secondes
  useEffect(() => {
    const interval = setInterval(fetchDossiers, 30_000)
    return () => clearInterval(interval)
  }, [fetchDossiers])

  async function handleAppel(dossier: Dossier) {
    if (calling) return
    setCalling(dossier.id)
    try {
      const { data } = await dossiersApi.appeler(dossier.id)
      toast.success(data.message)
      setCalled(prev => new Set(prev).add(dossier.id))
    } catch (err: unknown) {
      const msg = (err as { response?: { data?: { message?: string } } })?.response?.data?.message
      toast.error(msg || 'Erreur lors de l\'appel.')
    } finally {
      setCalling(null)
    }
  }

  return (
    <div>
      {/* En-tête */}
      <div className="flex items-center justify-between mb-6">
        <div>
          <h1 className="text-2xl font-bold text-gray-900 flex items-center gap-2">
            <PhoneCall className="w-6 h-6 text-[#055f2d]" />
            Appel des usagers
          </h1>
          <p className="text-sm text-gray-500 mt-0.5">
            Dossiers validés du jour — {user?.guichet?.libelle ?? `Guichet ${user?.guichet?.numero}`}
          </p>
        </div>
        <div className="text-right">
          <p className="text-xs text-gray-400">Aujourd'hui</p>
          <p className="text-sm font-semibold text-gray-700">
            {new Date().toLocaleDateString('fr-FR', { weekday: 'long', day: 'numeric', month: 'long' })}
          </p>
        </div>
      </div>

      {/* Barre de recherche */}
      <div className="card mb-5">
        <div className="relative">
          <Search className="absolute left-3 top-1/2 -translate-y-1/2 w-4 h-4 text-gray-400" />
          <input
            type="text"
            placeholder="Rechercher par numéro ou nom d'usager..."
            value={search}
            onChange={e => setSearch(e.target.value)}
            className="input pl-9"
          />
        </div>
      </div>

      {/* Liste */}
      <div className="card overflow-hidden p-0">
        {loading ? (
          <div className="p-8 text-center">
            <div className="w-6 h-6 border-2 border-[#055f2d] border-t-transparent rounded-full animate-spin mx-auto mb-3" />
            <p className="text-sm text-gray-500">Chargement...</p>
          </div>
        ) : dossiers.length === 0 ? (
          <div className="p-12 text-center">
            <CheckCircle className="w-10 h-10 text-gray-300 mx-auto mb-3" />
            <p className="text-gray-500 text-sm font-medium">Aucun dossier validé aujourd'hui</p>
            <p className="text-gray-400 text-xs mt-1">Les dossiers validés apparaîtront ici</p>
          </div>
        ) : (
          <>
            <div className="px-4 py-2 bg-gray-50 border-b border-gray-100">
              <p className="text-xs text-gray-500">{dossiers.length} dossier{dossiers.length > 1 ? 's' : ''} validé{dossiers.length > 1 ? 's' : ''}</p>
            </div>
            <ul className="divide-y divide-gray-50">
              {dossiers.map(d => {
                const wasCalled = called.has(d.id)
                return (
                  <li
                    key={d.id}
                    className={cn(
                      'flex items-center gap-4 px-4 py-3 transition-colors',
                      wasCalled ? 'bg-green-50' : 'hover:bg-gray-50'
                    )}
                  >
                    {/* Numéro dossier */}
                    <span className="font-mono text-sm font-bold text-[#055f2d] w-28 flex-shrink-0">
                      {d.numero_dossier}
                    </span>

                    {/* Usager + service */}
                    <div className="flex-1 min-w-0">
                      <p className="text-sm font-medium text-gray-900 truncate">
                        {d.usager?.prenom} {d.usager?.nom}
                      </p>
                      <p className="text-xs text-gray-500 truncate">
                        {TYPE_SERVICE_LABELS[d.type_service]} · {formatDateTime(d.date_soumission)}
                      </p>
                    </div>

                    {/* Statut "appelé" */}
                    {wasCalled && (
                      <span className="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-xs font-medium bg-green-100 text-green-700">
                        <CheckCircle className="w-3 h-3" />
                        Appelé
                      </span>
                    )}

                    {/* Bouton Appeler */}
                    <button
                      onClick={() => handleAppel(d)}
                      disabled={calling === d.id}
                      className={cn(
                        'flex items-center gap-1.5 px-4 py-2 rounded-lg text-sm font-semibold transition-all flex-shrink-0',
                        wasCalled
                          ? 'bg-gray-100 text-gray-500 hover:bg-green-100 hover:text-green-700'
                          : 'bg-[#055f2d] text-white hover:bg-[#044a23] shadow-sm'
                      )}
                    >
                      {calling === d.id ? (
                        <Loader2 className="w-4 h-4 animate-spin" />
                      ) : (
                        <PhoneCall className="w-4 h-4" />
                      )}
                      {wasCalled ? 'Rappeler' : 'Appeler'}
                    </button>
                  </li>
                )
              })}
            </ul>
          </>
        )}
      </div>
    </div>
  )
}
