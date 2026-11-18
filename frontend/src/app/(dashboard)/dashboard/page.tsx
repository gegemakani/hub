'use client'

import { useEffect, useState } from 'react'
import { useAuth } from '@/hooks/useAuth'
import api from '@/lib/api'
import { FolderOpen, Clock, CheckCircle, XCircle, TrendingUp } from 'lucide-react'
import { cn } from '@/lib/utils'
import type { Dossier, Usager } from '@/types'

interface Stats {
  total_dossiers: number
  en_attente: number
  valides: number
  rejetes: number
  total_usagers: number
}

export default function DashboardPage() {
  const { user } = useAuth()
  const [stats, setStats] = useState<Stats | null>(null)
  const [recentDossiers, setRecentDossiers] = useState<Dossier[]>([])
  const [loading, setLoading] = useState(true)

  useEffect(() => {
    async function fetchData() {
      try {
        const [recentRes, enAttenteRes, valideRes, rejeteRes, usagersRes] = await Promise.all([
          api.get('/api/dossiers', { params: { per_page: 5 } }),
          api.get('/api/dossiers', { params: { statut: 'en_attente', per_page: 1 } }),
          api.get('/api/dossiers', { params: { statut: 'valide',     per_page: 1 } }),
          api.get('/api/dossiers', { params: { statut: 'rejete',     per_page: 1 } }),
          api.get('/api/usagers',  { params: { per_page: 1 } }),
        ])

        const getTotal = (res: { data: { meta?: { total?: number }; total?: number } }) =>
          res.data.meta?.total ?? res.data.total ?? 0

        setRecentDossiers(recentRes.data.data as Dossier[])
        setStats({
          total_dossiers: getTotal(recentRes),
          en_attente:     getTotal(enAttenteRes),
          valides:        getTotal(valideRes),
          rejetes:        getTotal(rejeteRes),
          total_usagers:  getTotal(usagersRes),
        })
      } finally {
        setLoading(false)
      }
    }
    fetchData()
  }, [])

  const statCards = [
    { label: 'Total dossiers', value: stats?.total_dossiers ?? 0, icon: FolderOpen, color: 'bg-blue-50 text-blue-700', border: 'border-blue-200' },
    { label: 'En attente', value: stats?.en_attente ?? 0, icon: Clock, color: 'bg-amber-50 text-amber-700', border: 'border-amber-200' },
    { label: 'Validés', value: stats?.valides ?? 0, icon: CheckCircle, color: 'bg-green-50 text-green-700', border: 'border-green-200' },
    { label: 'Rejetés', value: stats?.rejetes ?? 0, icon: XCircle, color: 'bg-red-50 text-red-700', border: 'border-red-200' },
  ]

  return (
    <div>
      {/* Header */}
      <div className="mb-8">
        <h1 className="text-2xl font-bold text-gray-900">
          Bonjour, {user?.prenom} 👋
        </h1>
        <p className="text-gray-500 text-sm mt-1">
          {user?.role === 'administrateur'
            ? 'Tableau de bord Administrateur'
            : user?.role === 'superviseur' ? 'Tableau de bord Superviseur' : 'Tableau de bord Agent Guichet'}
          {' '}— {new Date().toLocaleDateString('fr-FR', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' })}
        </p>
      </div>

      {/* Stats */}
      {loading ? (
        <div className="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-5 gap-4 mb-8">
          {[...Array(5)].map((_, i) => (
            <div key={i} className="card animate-pulse h-24 bg-gray-100" />
          ))}
        </div>
      ) : (
        <div className="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-5 gap-4 mb-8">
          {statCards.map((s) => (
            <div key={s.label} className={cn('card border', s.border)}>
              <div className={cn('w-9 h-9 rounded-lg flex items-center justify-center mb-3', s.color)}>
                <s.icon className="w-5 h-5" />
              </div>
              <p className="text-2xl font-bold text-gray-900">{s.value}</p>
              <p className="text-xs text-gray-500 mt-0.5">{s.label}</p>
            </div>
          ))}
        </div>
      )}

      {/* Dossiers récents */}
      <div className="card">
        <div className="flex items-center justify-between mb-5">
          <h2 className="font-semibold text-gray-900 flex items-center gap-2">
            <TrendingUp className="w-4 h-4 text-[#055f2d]" />
            Dossiers récents
          </h2>
          <a href="/dossiers" className="text-sm text-[#055f2d] hover:underline font-medium">
            Voir tout →
          </a>
        </div>

        {loading ? (
          <div className="space-y-3">
            {[...Array(5)].map((_, i) => (
              <div key={i} className="h-12 bg-gray-100 rounded animate-pulse" />
            ))}
          </div>
        ) : recentDossiers.length === 0 ? (
          <p className="text-center text-gray-400 py-8 text-sm">Aucun dossier pour l'instant</p>
        ) : (
          <div className="overflow-x-auto">
            <table className="w-full text-sm">
              <thead>
                <tr className="border-b border-gray-100">
                  <th className="pb-3 text-left text-xs font-medium text-gray-500 uppercase">N° Dossier</th>
                  <th className="pb-3 text-left text-xs font-medium text-gray-500 uppercase">Usager</th>
                  <th className="pb-3 text-left text-xs font-medium text-gray-500 uppercase">Service</th>
                  <th className="pb-3 text-left text-xs font-medium text-gray-500 uppercase">Statut</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-gray-50">
                {recentDossiers.map((d) => (
                  <tr key={d.id} className="hover:bg-gray-50">
                    <td className="py-3 font-mono text-xs text-[#055f2d] font-semibold">
                      <a href={`/dossiers/${d.id}`} className="hover:underline">{d.numero_dossier}</a>
                    </td>
                    <td className="py-3 text-gray-700">
                      {d.usager?.prenom} {d.usager?.nom}
                    </td>
                    <td className="py-3 text-gray-500 text-xs capitalize">
                      {d.type_service.replace(/_/g, ' ')}
                    </td>
                    <td className="py-3">
                      <span className={cn('inline-flex px-2 py-0.5 rounded-full text-xs font-medium', {
                        'bg-amber-100 text-amber-800': d.statut === 'en_attente',
                        'bg-green-100 text-green-800': d.statut === 'valide',
                        'bg-red-100 text-red-800': d.statut === 'rejete',
                      })}>
                        {d.statut === 'en_attente' ? 'En attente' : d.statut === 'valide' ? 'Validé' : 'Rejeté'}
                      </span>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}
      </div>
    </div>
  )
}
