'use client'

import { useEffect, useState } from 'react'
import { useParams, useRouter } from 'next/navigation'
import Link from 'next/link'
import api from '@/lib/api'
import { ArrowLeft, User, FolderOpen, AlertCircle } from 'lucide-react'
import { formatDate, formatDateTime, TYPE_SERVICE_LABELS, STATUT_LABELS, STATUT_COLORS, cn, libelleGuichet } from '@/lib/utils'
import type { Usager, Dossier } from '@/types'

export default function UsagerDetailPage() {
  const { id } = useParams()
  const router  = useRouter()
  const [usager, setUsager]   = useState<Usager | null>(null)
  const [dossiers, setDossiers] = useState<Dossier[]>([])
  const [loading, setLoading] = useState(true)

  useEffect(() => {
    async function load() {
      try {
        const [uRes, dRes] = await Promise.all([
          api.get(`/api/usagers/${id}`),
          api.get(`/api/dossiers`, { params: { usager_id: id } }),
        ])
        setUsager(uRes.data)
        setDossiers(dRes.data.data)
      } finally {
        setLoading(false)
      }
    }
    load()
  }, [id])

  if (loading) return (
    <div className="flex items-center justify-center h-64">
      <div className="w-6 h-6 border-2 border-[#055f2d] border-t-transparent rounded-full animate-spin" />
    </div>
  )

  if (!usager) return (
    <div className="text-center py-16">
      <AlertCircle className="w-10 h-10 text-gray-300 mx-auto mb-3" />
      <p className="text-gray-500">Usager introuvable</p>
    </div>
  )

  return (
    <div className="max-w-4xl">
      <div className="flex items-center gap-3 mb-6">
        <button onClick={() => router.back()} className="btn-secondary py-2 px-2">
          <ArrowLeft className="w-4 h-4" />
        </button>
        <div>
          <h1 className="text-xl font-bold text-gray-900">{usager.prenom} {usager.nom}</h1>
          <p className="text-sm text-gray-500">Fiche usager</p>
        </div>
      </div>

      <div className="grid grid-cols-3 gap-5">
        {/* Identité */}
        <div className="col-span-2">
          <div className="card">
            <h2 className="font-semibold text-gray-900 mb-4 flex items-center gap-2">
              <User className="w-4 h-4 text-[#055f2d]" /> Identité
            </h2>
            <dl className="grid grid-cols-2 gap-x-6 gap-y-4 text-sm">
              {[
                ['Nom', usager.nom],
                ['Prénom', usager.prenom],
                ['Nationalité', usager.nationalite || 'N/A'],
                ['Adresse', usager.adresse || 'N/A'],
                ['Téléphone', usager.telephone || 'N/A'],
                ['N° CNI', usager.numero_cni || 'N/A'],
              ].map(([label, value]) => (
                <div key={label as string}>
                  <dt className="text-xs text-gray-500">{label}</dt>
                  <dd className="font-medium text-gray-900 mt-0.5">{value}</dd>
                </div>
              ))}
            </dl>
          </div>
        </div>

        {/* Résumé */}
        <div className="space-y-4">
          <div className="card border border-blue-100">
            <p className="text-3xl font-bold text-gray-900">{dossiers.length}</p>
            <p className="text-xs text-gray-500 mt-0.5">Dossier{dossiers.length > 1 ? 's' : ''} au total</p>
          </div>
          <div className="card border border-amber-100">
            <p className="text-3xl font-bold text-amber-700">{dossiers.filter(d => d.statut === 'en_attente').length}</p>
            <p className="text-xs text-gray-500 mt-0.5">En attente</p>
          </div>
          <div className="card border border-green-100">
            <p className="text-3xl font-bold text-green-700">{dossiers.filter(d => d.statut === 'valide').length}</p>
            <p className="text-xs text-gray-500 mt-0.5">Validé{dossiers.filter(d => d.statut === 'valide').length > 1 ? 's' : ''}</p>
          </div>
        </div>
      </div>

      {/* Dossiers */}
      <div className="card mt-5">
        <h2 className="font-semibold text-gray-900 mb-4 flex items-center gap-2">
          <FolderOpen className="w-4 h-4 text-[#055f2d]" /> Dossiers ({dossiers.length})
        </h2>
        {dossiers.length === 0 ? (
          <p className="text-center text-gray-400 py-8 text-sm">Aucun dossier pour cet usager</p>
        ) : (
          <div className="overflow-x-auto">
            <table className="w-full text-sm">
              <thead className="bg-gray-50">
                <tr>
                  {['N° Dossier', 'Service', 'Guichet', 'Date', 'Statut', ''].map(h => (
                    <th key={h} className="px-3 py-2.5 text-left text-xs font-medium text-gray-500 uppercase">{h}</th>
                  ))}
                </tr>
              </thead>
              <tbody className="divide-y divide-gray-50">
                {dossiers.map(d => (
                  <tr key={d.id} className="hover:bg-gray-50">
                    <td className="px-3 py-3 font-mono text-xs font-semibold text-[#055f2d]">
                      {d.numero_dossier}
                    </td>
                    <td className="px-3 py-3 text-xs text-gray-500">{TYPE_SERVICE_LABELS[d.type_service]}</td>
                    <td className="px-3 py-3 text-xs text-gray-500">{libelleGuichet(d.guichet?.numero)}</td>
                    <td className="px-3 py-3 text-xs text-gray-500 whitespace-nowrap">
                      {formatDateTime(d.date_soumission)}
                    </td>
                    <td className="px-3 py-3">
                      <span className={cn('inline-flex px-2 py-0.5 rounded-full text-xs font-medium', STATUT_COLORS[d.statut])}>
                        {STATUT_LABELS[d.statut]}
                      </span>
                    </td>
                    <td className="px-3 py-3">
                      <Link href={`/dossiers/${d.id}`} className="text-[#055f2d] hover:underline text-xs font-medium">
                        Voir →
                      </Link>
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
