'use client'

import { useCallback, useEffect, useState } from 'react'
import { useRouter } from 'next/navigation'
import toast from 'react-hot-toast'
import { Store, Plus, Pencil, Power, Check, X } from 'lucide-react'
import { useAuth } from '@/hooks/useAuth'
import { adminGuichetsApi } from '@/lib/api'
import { cn } from '@/lib/utils'
import type { GuichetAdmin } from '@/types'

function messageErreur(err: unknown, defaut: string): string {
  const e = err as { response?: { data?: { message?: string; errors?: Record<string, string[]> } } }
  const errors = e?.response?.data?.errors
  return (errors && Object.values(errors)[0]?.[0]) ?? e?.response?.data?.message ?? defaut
}

/**
 * Gestion des guichets (administrateur).
 * Pas de suppression : un guichet est désactivé afin de préserver l'historique
 * des dossiers qui y sont rattachés.
 */
export default function GuichetsPage() {
  const { isAdministrateur, loading: authLoading } = useAuth()
  const router = useRouter()

  const [guichets, setGuichets] = useState<GuichetAdmin[]>([])
  const [loading, setLoading] = useState(true)
  const [nouveau, setNouveau] = useState({ numero: '', libelle: '' })
  const [edition, setEdition] = useState<{ id: number; numero: string; libelle: string } | null>(null)
  const [enCours, setEnCours] = useState(false)

  useEffect(() => {
    if (!authLoading && !isAdministrateur) router.replace('/dashboard')
  }, [authLoading, isAdministrateur, router])

  const charger = useCallback(async () => {
    setLoading(true)
    try {
      const { data } = await adminGuichetsApi.list()
      setGuichets(data.data)
    } catch {
      toast.error('Impossible de charger les guichets.')
    } finally {
      setLoading(false)
    }
  }, [])

  useEffect(() => { if (isAdministrateur) charger() }, [charger, isAdministrateur])

  async function creer(e: React.FormEvent) {
    e.preventDefault()
    setEnCours(true)
    try {
      const { data } = await adminGuichetsApi.create(nouveau)
      toast.success(data.message)
      setNouveau({ numero: '', libelle: '' })
      charger()
    } catch (err) {
      toast.error(messageErreur(err, 'Création impossible.'))
    } finally {
      setEnCours(false)
    }
  }

  async function enregistrer() {
    if (!edition) return
    // (V1.2 : le type de guichet se modifie directement dans la colonne « Type »)
    setEnCours(true)
    try {
      const { data } = await adminGuichetsApi.update(edition.id, { numero: edition.numero, libelle: edition.libelle })
      toast.success(data.message)
      setEdition(null)
      charger()
    } catch (err) {
      toast.error(messageErreur(err, 'Modification impossible.'))
    } finally {
      setEnCours(false)
    }
  }

  /** V1.2 — Type du guichet pour la borne d'accueil */
  async function changerType(g: GuichetAdmin, type: 'enrolement' | 'information' | 'autre') {
    try {
      await adminGuichetsApi.update(g.id, { type })
      toast.success(`Guichet ${g.numero} : type mis à jour.`)
      charger()
    } catch (err: any) {
      toast.error(err?.response?.data?.message || 'Modification impossible.')
    }
  }

  async function basculer(g: GuichetAdmin) {
    if (g.actif && g.agents_count > 0 &&
      !window.confirm(`${g.agents_count} agent(s) sont rattachés à ${g.libelle}. Désactiver ce guichet ?`)) return
    try {
      const { data } = await adminGuichetsApi.update(g.id, { actif: !g.actif })
      toast.success(data.message)
      charger()
    } catch (err) {
      toast.error(messageErreur(err, 'Modification impossible.'))
    }
  }

  if (!isAdministrateur) return null

  return (
    <div>
      <div className="mb-6">
        <h1 className="text-2xl font-bold text-gray-900 flex items-center gap-2">
          <Store className="w-6 h-6 text-[#055f2d]" /> Guichets
        </h1>
        <p className="text-sm text-gray-500 mt-0.5">
          {guichets.length} guichet{guichets.length > 1 ? 's' : ''} — un guichet n&apos;est jamais supprimé, il est désactivé
        </p>
      </div>

      <form onSubmit={creer} className="card mb-5 flex flex-col sm:flex-row gap-3 sm:items-end">
        <label className="text-xs text-gray-500 sm:w-40">Numéro
          <input className="input mt-1 uppercase" maxLength={10} required placeholder="G13"
            value={nouveau.numero} onChange={e => setNouveau(v => ({ ...v, numero: e.target.value }))} />
        </label>
        <label className="text-xs text-gray-500 flex-1">Libellé
          <input className="input mt-1" maxLength={100} required placeholder="Guichet 13"
            value={nouveau.libelle} onChange={e => setNouveau(v => ({ ...v, libelle: e.target.value }))} />
        </label>
        <button type="submit" disabled={enCours} className="btn-primary">
          <Plus className="w-4 h-4" /> Ajouter
        </button>
      </form>

      <div className="card p-0 overflow-hidden">
        <table className="w-full text-sm">
          <thead className="bg-gray-50 text-xs text-gray-500">
            <tr>
              <th className="px-5 py-2 text-left font-medium">Numéro</th>
              <th className="px-3 py-2 text-left font-medium">Libellé</th>
              <th className="px-3 py-2 text-left font-medium">Type (borne)</th>
              <th className="px-3 py-2 text-right font-medium">Agents</th>
              <th className="px-3 py-2 text-right font-medium">Dossiers</th>
              <th className="px-3 py-2 text-right font-medium">En attente</th>
              <th className="px-3 py-2 text-left font-medium">État</th>
              <th className="px-5 py-2 text-right font-medium">Actions</th>
            </tr>
          </thead>
          <tbody className="divide-y divide-gray-50">
            {loading && guichets.length === 0 && (
              <tr><td colSpan={7} className="px-5 py-8 text-center text-gray-400">Chargement…</td></tr>
            )}
            {guichets.map(g => {
              const enEdition = edition?.id === g.id
              return (
                <tr key={g.id} className={cn('hover:bg-gray-50', !g.actif && 'text-gray-400')}>
                  <td className="px-5 py-2 font-mono font-semibold">
                    {enEdition
                      ? <input className="input py-1 uppercase w-24" maxLength={10} value={edition.numero} onChange={e => setEdition({ ...edition, numero: e.target.value })} />
                      : g.numero}
                  </td>
                  <td className="px-3 py-2">
                    {enEdition
                      ? <input className="input py-1" maxLength={100} value={edition.libelle} onChange={e => setEdition({ ...edition, libelle: e.target.value })} />
                      : g.libelle}
                  </td>
                  <td className="px-3 py-2">
                    {/* V1.2 : enrôlement = rotation de la borne ; information = demandes de renseignement (G07) ; autre = hors borne */}
                    <select value={g.type ?? 'enrolement'} onChange={e => changerType(g, e.target.value as 'enrolement' | 'information' | 'autre')}
                      className="select py-1 text-xs">
                      <option value="enrolement">Enrôlement (rotation)</option>
                      <option value="information">Information</option>
                      <option value="autre">Hors borne</option>
                    </select>
                  </td>
                  <td className="px-3 py-2 text-right tabular-nums">{g.agents_count}</td>
                  <td className="px-3 py-2 text-right tabular-nums">{g.dossiers_count}</td>
                  <td className="px-3 py-2 text-right tabular-nums">{g.dossiers_en_attente}</td>
                  <td className="px-3 py-2">
                    <span className={cn('inline-flex px-2 py-0.5 rounded-full text-xs font-semibold',
                      g.actif ? 'bg-green-100 text-green-800' : 'bg-gray-100 text-gray-500')}>
                      {g.actif ? 'Actif' : 'Inactif'}
                    </span>
                  </td>
                  <td className="px-5 py-2">
                    <div className="flex justify-end gap-1">
                      {enEdition ? (
                        <>
                          <button onClick={enregistrer} disabled={enCours} className="btn-secondary py-1 px-2" title="Enregistrer"><Check className="w-4 h-4 text-green-700" /></button>
                          <button onClick={() => setEdition(null)} className="btn-secondary py-1 px-2" title="Annuler"><X className="w-4 h-4" /></button>
                        </>
                      ) : (
                        <>
                          <button onClick={() => setEdition({ id: g.id, numero: g.numero, libelle: g.libelle })} className="btn-secondary py-1 px-2" title="Modifier"><Pencil className="w-4 h-4" /></button>
                          <button onClick={() => basculer(g)} className="btn-secondary py-1 px-2" title={g.actif ? 'Désactiver' : 'Réactiver'}>
                            <Power className={cn('w-4 h-4', g.actif ? 'text-red-600' : 'text-green-700')} />
                          </button>
                        </>
                      )}
                    </div>
                  </td>
                </tr>
              )
            })}
          </tbody>
        </table>
      </div>
    </div>
  )
}
