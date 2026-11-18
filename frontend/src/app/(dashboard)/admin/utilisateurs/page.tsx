'use client'

import { useState, useEffect, useCallback } from 'react'
import Link from 'next/link'
import { useRouter } from 'next/navigation'
import { useAuth } from '@/hooks/useAuth'
import { adminApi } from '@/lib/api'
import toast from 'react-hot-toast'
import {
  UserCog, Plus, Search, CheckCircle, XCircle,
  ChevronLeft, ChevronRight, Pencil, Trash2,
} from 'lucide-react'
import { cn, lirePagination } from '@/lib/utils'
import type { Utilisateur } from '@/types'

const ROLE_LABELS: Record<string, string> = {
  guichetier:  'Guichetier',
  validateur:  'Validateur',
  superviseur: 'Superviseur',
}

const ROLE_COLORS: Record<string, string> = {
  guichetier:  'bg-blue-100 text-blue-700',
  validateur:  'bg-purple-100 text-purple-700',
  superviseur: 'bg-green-100 text-green-700',
}

export default function UtilisateursPage() {
  const { isAdministrateur, loading: authLoading } = useAuth()
  const router = useRouter()

  const [utilisateurs, setUtilisateurs] = useState<Utilisateur[]>([])
  const [loading, setLoading]   = useState(true)
  const [search, setSearch]     = useState('')
  const [roleFilter, setRole]   = useState('')
  const [page, setPage]         = useState(1)
  const [lastPage, setLastPage] = useState(1)
  const [total, setTotal]       = useState(0)

  useEffect(() => {
    if (!authLoading && !isAdministrateur) router.replace('/dashboard')
  }, [isAdministrateur, authLoading, router])

  const fetchUsers = useCallback(async () => {
    setLoading(true)
    try {
      const { data } = await adminApi.list({
        page,
        search: search || undefined,
        role:   roleFilter || undefined,
      })
      setUtilisateurs(data.data)
      setLastPage(lirePagination(data).lastPage)
      setTotal(lirePagination(data).total)
    } finally {
      setLoading(false)
    }
  }, [page, search, roleFilter])

  useEffect(() => { if (isAdministrateur) fetchUsers() }, [fetchUsers, isAdministrateur])

  async function toggleActif(u: Utilisateur) {
    try {
      await adminApi.update(u.id, { actif: !u.actif })
      toast.success(`Compte ${!u.actif ? 'activé' : 'désactivé'}.`)
      fetchUsers()
    } catch {
      toast.error('Erreur lors de la mise à jour.')
    }
  }

  async function handleDelete(u: Utilisateur) {
    if (!confirm(`Supprimer le compte de ${[u.prenom, u.nom].filter(Boolean).join(' ')} ?`)) return
    try {
      await adminApi.destroy(u.id)
      toast.success('Compte supprimé.')
      fetchUsers()
    } catch (err: any) {
      toast.error(err?.response?.data?.message || 'Erreur lors de la suppression.')
    }
  }

  return (
    <div>
      {/* Header */}
      <div className="flex items-center justify-between mb-6">
        <div>
          <h1 className="text-2xl font-bold text-gray-900 flex items-center gap-2">
            <UserCog className="w-6 h-6 text-[#055f2d]" /> Gestion des utilisateurs
          </h1>
          <p className="text-sm text-gray-500 mt-0.5">{total} utilisateur{total > 1 ? 's' : ''} enregistré{total > 1 ? 's' : ''}</p>
        </div>
        <Link href="/admin/utilisateurs/nouveau" className="btn-primary">
          <Plus className="w-4 h-4" /> Nouvel utilisateur
        </Link>
      </div>

      {/* Filtres */}
      <div className="card mb-5 flex flex-wrap gap-3">
        <div className="flex-1 min-w-48 relative">
          <Search className="absolute left-3 top-1/2 -translate-y-1/2 w-4 h-4 text-gray-400" />
          <input
            value={search}
            onChange={e => { setSearch(e.target.value); setPage(1) }}
            placeholder="Rechercher par nom, email..."
            className="input pl-9"
          />
        </div>
        <select
          value={roleFilter}
          onChange={e => { setRole(e.target.value); setPage(1) }}
          className="input w-44"
        >
          <option value="">Tous les rôles</option>
          <option value="guichetier">Guichetier</option>
          <option value="validateur">Validateur</option>
          <option value="superviseur">Superviseur</option>
        </select>
      </div>

      {/* Table */}
      <div className="card overflow-hidden p-0">
        {loading ? (
          <div className="p-8 text-center">
            <div className="w-6 h-6 border-2 border-[#055f2d] border-t-transparent rounded-full animate-spin mx-auto mb-3" />
            <p className="text-sm text-gray-500">Chargement...</p>
          </div>
        ) : utilisateurs.length === 0 ? (
          <div className="p-12 text-center">
            <UserCog className="w-10 h-10 text-gray-300 mx-auto mb-3" />
            <p className="text-gray-500 font-medium">Aucun utilisateur trouvé</p>
          </div>
        ) : (
          <>
            <div className="overflow-x-auto">
              <table className="w-full text-sm">
                <thead className="bg-gray-50 border-b border-gray-100">
                  <tr>
                    {['Utilisateur', 'Email', 'Rôle', 'Statut', 'Actions'].map(h => (
                      <th key={h} className="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">{h}</th>
                    ))}
                  </tr>
                </thead>
                <tbody className="divide-y divide-gray-50">
                  {utilisateurs.map(u => (
                    <tr key={u.id} className="hover:bg-gray-50 transition-colors">
                      <td className="px-4 py-3">
                        <div className="flex items-center gap-3">
                          <div className="w-8 h-8 rounded-full bg-[#055f2d] flex items-center justify-center flex-shrink-0">
                            <span className="text-xs font-bold text-white">{u.prenom?.[0]}{u.nom[0]}</span>
                          </div>
                          <div>
                            <p className="font-medium text-gray-900">{[u.prenom, u.nom].filter(Boolean).join(' ')}</p>
                            <p className="text-xs text-gray-400">ID #{u.id}</p>
                          </div>
                        </div>
                      </td>
                      <td className="px-4 py-3 text-gray-600">{u.email}</td>
                      <td className="px-4 py-3">
                        <span className={cn('inline-flex px-2.5 py-0.5 rounded-full text-xs font-semibold', ROLE_COLORS[u.role] ?? 'bg-gray-100 text-gray-600')}>
                          {ROLE_LABELS[u.role] ?? u.role}
                        </span>
                      </td>
                      <td className="px-4 py-3">
                        <button
                          onClick={() => toggleActif(u)}
                          className={cn('inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-xs font-semibold transition-colors',
                            u.actif ? 'bg-green-100 text-green-700 hover:bg-green-200' : 'bg-red-100 text-red-700 hover:bg-red-200'
                          )}
                        >
                          {u.actif ? <CheckCircle className="w-3 h-3" /> : <XCircle className="w-3 h-3" />}
                          {u.actif ? 'Actif' : 'Inactif'}
                        </button>
                      </td>
                      <td className="px-4 py-3">
                        <div className="flex items-center gap-2">
                          <Link
                            href={`/admin/utilisateurs/${u.id}/modifier`}
                            className="p-1.5 text-gray-400 hover:text-[#055f2d] hover:bg-blue-50 rounded-lg transition-colors"
                            title="Modifier"
                          >
                            <Pencil className="w-4 h-4" />
                          </Link>
                          <button
                            onClick={() => handleDelete(u)}
                            className="p-1.5 text-gray-400 hover:text-red-600 hover:bg-red-50 rounded-lg transition-colors"
                            title="Supprimer"
                          >
                            <Trash2 className="w-4 h-4" />
                          </button>
                        </div>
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
