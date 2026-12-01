'use client'

import { Fragment, useCallback, useEffect, useState } from 'react'
import { useRouter } from 'next/navigation'
import toast from 'react-hot-toast'
import { ScrollText, Search, ChevronDown, ChevronRight } from 'lucide-react'
import { useAuth } from '@/hooks/useAuth'
import { journalApi } from '@/lib/api'
import { Pagination } from '@/components/ui/Pagination'
import { cn, formatDateTime } from '@/lib/utils'
import type { JournalEntree } from '@/types'

/** Journal d'audit (lecture seule) : opérations administrateur et validations malgré doublon. */
export default function JournalPage() {
  const { isAdministrateur, loading: authLoading } = useAuth()
  const router = useRouter()

  const [entrees, setEntrees] = useState<JournalEntree[]>([])
  const [page, setPage] = useState(1)
  const [lastPage, setLastPage] = useState(1)
  const [total, setTotal] = useState(0)
  const [perPage, setPerPage] = useState(30)
  const [action, setAction] = useState('')
  const [dateDebut, setDateDebut] = useState('')
  const [dateFin, setDateFin] = useState('')
  const [ouvert, setOuvert] = useState<number | null>(null)
  const [loading, setLoading] = useState(true)

  useEffect(() => {
    if (!authLoading && !isAdministrateur) router.replace('/dashboard')
  }, [authLoading, isAdministrateur, router])

  const charger = useCallback(async () => {
    setLoading(true)
    try {
      const { data } = await journalApi.list({
        page,
        ...(action ? { action } : {}),
        ...(dateDebut ? { date_debut: dateDebut } : {}),
        ...(dateFin ? { date_fin: dateFin } : {}),
      })
      setEntrees(data.data)
      setLastPage(data.last_page)
      setTotal(data.total)
      setPerPage(data.per_page)
    } catch {
      toast.error('Impossible de charger le journal.')
    } finally {
      setLoading(false)
    }
  }, [page, action, dateDebut, dateFin])

  useEffect(() => { if (isAdministrateur) charger() }, [charger, isAdministrateur])

  if (!isAdministrateur) return null

  return (
    <div>
      <div className="mb-6">
        <h1 className="text-2xl font-bold text-gray-900 flex items-center gap-2">
          <ScrollText className="w-6 h-6 text-[#055f2d]" /> Journal d&apos;audit
        </h1>
        <p className="text-sm text-gray-500 mt-0.5">
          {total} opération{total > 1 ? 's' : ''} tracée{total > 1 ? 's' : ''} — journal en ajout seul, non modifiable
        </p>
      </div>

      <div className="card mb-5 grid grid-cols-1 sm:grid-cols-4 gap-3">
        <div className="relative sm:col-span-2">
          <Search className="absolute left-3 top-1/2 -translate-y-1/2 w-4 h-4 text-gray-400" />
          <input className="input pl-9" placeholder="Filtrer par action (ex. valider, remise, utilisateurs)…"
            value={action} onChange={e => { setPage(1); setAction(e.target.value) }} />
        </div>
        <input type="date" className="input" value={dateDebut} onChange={e => { setPage(1); setDateDebut(e.target.value) }} aria-label="Du" />
        <input type="date" className="input" value={dateFin} onChange={e => { setPage(1); setDateFin(e.target.value) }} aria-label="Au" />
      </div>

      <div className="card p-0 overflow-hidden">
        <table className="w-full text-sm">
          <thead className="bg-gray-50 text-xs text-gray-500">
            <tr>
              <th className="w-8" />
              <th className="px-3 py-2 text-left font-medium">Date</th>
              <th className="px-3 py-2 text-left font-medium">Utilisateur</th>
              <th className="px-3 py-2 text-left font-medium">Action</th>
              <th className="px-3 py-2 text-left font-medium">Cible</th>
              <th className="px-3 py-2 text-right font-medium">Résultat</th>
              <th className="px-5 py-2 text-left font-medium">IP</th>
            </tr>
          </thead>
          <tbody className="divide-y divide-gray-50">
            {!loading && entrees.length === 0 && (
              <tr><td colSpan={7} className="px-5 py-8 text-center text-gray-400">Aucune entrée</td></tr>
            )}
            {entrees.map(e => (
              <Fragment key={e.id}>
                <tr className="hover:bg-gray-50 cursor-pointer" onClick={() => setOuvert(ouvert === e.id ? null : e.id)}>
                  <td className="pl-3 text-gray-400">{ouvert === e.id ? <ChevronDown className="w-4 h-4" /> : <ChevronRight className="w-4 h-4" />}</td>
                  <td className="px-3 py-2 whitespace-nowrap text-gray-600">{formatDateTime(e.date)}</td>
                  <td className="px-3 py-2">{e.utilisateur ?? '—'}<span className="block text-xs text-gray-400">{e.role}</span></td>
                  <td className="px-3 py-2 font-mono text-xs">{e.methode && <span className="text-gray-400 mr-1">{e.methode}</span>}{e.action}</td>
                  <td className="px-3 py-2 text-xs text-gray-600">{e.cible_type ? `${e.cible_type} #${e.cible_id}` : '—'}</td>
                  <td className="px-3 py-2 text-right">
                    {e.statut_http && (
                      <span className={cn('inline-flex px-2 py-0.5 rounded-full text-xs font-semibold',
                        e.statut_http < 300 ? 'bg-green-100 text-green-800' : e.statut_http < 500 ? 'bg-amber-100 text-amber-800' : 'bg-red-100 text-red-800')}>
                        {e.statut_http}
                      </span>
                    )}
                  </td>
                  <td className="px-5 py-2 text-xs text-gray-500 font-mono">{e.ip ?? '—'}</td>
                </tr>
                {ouvert === e.id && (
                  <tr className="bg-gray-50">
                    <td />
                    <td colSpan={6} className="px-3 py-3">
                      <p className="text-xs text-gray-500 mb-1 font-mono break-all">{e.url}</p>
                      <pre className="text-xs bg-white border border-gray-200 rounded-lg p-3 overflow-x-auto max-h-64">
                        {e.donnees ? JSON.stringify(e.donnees, null, 2) : 'Aucune donnée'}
                      </pre>
                    </td>
                  </tr>
                )}
              </Fragment>
            ))}
          </tbody>
        </table>
      </div>

      {lastPage > 1 && (
        <div className="mt-4">
          <Pagination page={page} lastPage={lastPage} total={total} perPage={perPage} onChange={setPage} />
        </div>
      )}
    </div>
  )
}
