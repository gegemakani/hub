'use client'

import { useState, useEffect, useCallback } from 'react'
import { fileAppelApi, dossiersApi, guichetsApi } from '@/lib/api'
import { useAuth } from '@/hooks/useAuth'
import { Search, PhoneCall, CheckCircle, Loader2, Clock } from 'lucide-react'
import { cn, formatDateTime, TYPE_SERVICE_LABELS, libelleGuichet } from '@/lib/utils'
import toast from 'react-hot-toast'
import type { Dossier, Guichet } from '@/types'

/**
 * File d'appel persistante (V1.1).
 * Liste tous les dossiers validés n'ayant fait l'objet d'aucune remise
 * (provisoire ou définitive), quelle que soit leur date. Les informations
 * d'appel proviennent du serveur : elles survivent à l'actualisation de la
 * page, à la déconnexion/reconnexion et au changement de date.
 */
export default function AppelPage() {
  const { user, peutChoisirGuichet } = useAuth()
  const [dossiers, setDossiers] = useState<Dossier[]>([])
  const [total, setTotal] = useState(0)
  const [loading, setLoading] = useState(true)
  const [search, setSearch] = useState('')
  const [calling, setCalling] = useState<number | null>(null)

  // Guichet d'appel : celui du compte, ou choisi (superviseur / administrateur)
  const [guichets, setGuichets] = useState<Guichet[]>([])
  const [guichetId, setGuichetId] = useState<string>('')
  const sansGuichet = !user?.guichet_id
  const afficherSelecteur = peutChoisirGuichet

  useEffect(() => {
    if (!afficherSelecteur) return
    guichetsApi.list().then(({ data }) => {
      setGuichets(data.data)
      if (user?.guichet_id) setGuichetId(String(user.guichet_id))
    }).catch(() => toast.error('Impossible de charger les guichets.'))
  }, [afficherSelecteur, user?.guichet_id])

  const fetchDossiers = useCallback(async (silencieux = false) => {
    if (!silencieux) setLoading(true)
    try {
      const { data } = await fileAppelApi.list({ per_page: 100, ...(search ? { search } : {}) })
      setDossiers(data.data)
      // Les collections de resources Laravel placent la pagination dans `meta`
      const meta = (data as unknown as { meta?: { total?: number } }).meta
      setTotal(meta?.total ?? data.total ?? data.data.length)
    } catch {
      if (!silencieux) toast.error('Impossible de charger la file d\'appel.')
    } finally {
      if (!silencieux) setLoading(false)
    }
  }, [search])

  useEffect(() => { fetchDossiers() }, [fetchDossiers])

  // Auto-refresh toutes les 30 secondes
  useEffect(() => {
    const interval = setInterval(() => fetchDossiers(true), 30_000)
    return () => clearInterval(interval)
  }, [fetchDossiers])

  async function handleAppel(dossier: Dossier) {
    if (calling) return
    if (afficherSelecteur && sansGuichet && !guichetId) {
      toast.error('Sélectionnez le guichet vers lequel appeler l\'usager.')
      return
    }
    setCalling(dossier.id)
    try {
      const { data } = await dossiersApi.appeler(dossier.id, guichetId ? Number(guichetId) : undefined)
      if (data.temps_reel === false) toast(data.message, { icon: '⚠️' })
      else toast.success(data.message)
      fetchDossiers(true)
    } catch (err: unknown) {
      const msg = (err as { response?: { data?: { message?: string } } })?.response?.data?.message
      toast.error(msg || 'Erreur lors de l\'appel.')
      fetchDossiers(true)
    } finally {
      setCalling(null)
    }
  }

  const libelleGuichetCompte = user?.guichet ? libelleGuichet(user.guichet.numero || user.guichet.libelle) : null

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
            Dossiers validés en attente de remise
            {libelleGuichetCompte && !afficherSelecteur ? ` — ${libelleGuichetCompte}` : ''}
          </p>
        </div>
        <div className="text-right">
          <p className="text-xs text-gray-400">Aujourd&apos;hui</p>
          <p className="text-sm font-semibold text-gray-700">
            {new Date().toLocaleDateString('fr-FR', { weekday: 'long', day: 'numeric', month: 'long' })}
          </p>
        </div>
      </div>

      {/* Recherche + guichet */}
      <div className="card mb-5 flex flex-col sm:flex-row gap-3">
        <div className="relative flex-1">
          <Search className="absolute left-3 top-1/2 -translate-y-1/2 w-4 h-4 text-gray-400" />
          <input
            type="text"
            placeholder="Rechercher par numéro ou nom d'usager..."
            value={search}
            onChange={e => setSearch(e.target.value)}
            className="input pl-9"
          />
        </div>
        {afficherSelecteur && (
          <select
            value={guichetId}
            onChange={e => setGuichetId(e.target.value)}
            className="select sm:w-56"
            aria-label="Guichet d'appel"
          >
            <option value="">{sansGuichet ? '-- Guichet d\'appel --' : 'Mon guichet'}</option>
            {guichets.map(g => (
              <option key={g.id} value={g.id}>{g.libelle || `Guichet ${g.numero}`}</option>
            ))}
          </select>
        )}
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
            <p className="text-gray-500 text-sm font-medium">Aucun dossier en attente d&apos;appel</p>
            <p className="text-gray-400 text-xs mt-1">Les dossiers validés restent ici jusqu&apos;à leur remise</p>
          </div>
        ) : (
          <>
            <div className="px-4 py-2 bg-gray-50 border-b border-gray-100">
              <p className="text-xs text-gray-500">
                {total} dossier{total > 1 ? 's' : ''} en attente de remise
                {total > dossiers.length && ` — ${dossiers.length} affichés, affinez la recherche`}
              </p>
            </div>
            <ul className="divide-y divide-gray-50">
              {dossiers.map(d => {
                const nbAppels = d.appels_count ?? 0
                const wasCalled = nbAppels > 0
                return (
                  <li
                    key={d.id}
                    className={cn(
                      'flex items-center gap-4 px-4 py-3 transition-colors',
                      wasCalled ? 'bg-green-50' : 'hover:bg-gray-50'
                    )}
                  >
                    {/* Numéro dossier */}
                    <span className="font-mono text-sm font-bold text-[#055f2d] w-36 flex-shrink-0">
                      {d.numero_dossier}
                    </span>

                    {/* Usager + service */}
                    <div className="flex-1 min-w-0">
                      <p className="text-sm font-medium text-gray-900 truncate">
                        {d.usager?.prenom} {d.usager?.nom}
                      </p>
                      <p className="text-xs text-gray-500 truncate">
                        {TYPE_SERVICE_LABELS[d.type_service]} · soumis le {formatDateTime(d.date_soumission)}
                      </p>
                    </div>

                    {/* Statut d'appel persistant */}
                    {wasCalled && d.dernier_appel && (
                      <span
                        className="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-xs font-medium bg-green-100 text-green-700"
                        title={`Dernier appel : ${formatDateTime(d.dernier_appel.called_at)} — ${libelleGuichet(d.dernier_appel.guichet)}`}
                      >
                        <Clock className="w-3 h-3" />
                        Appelé {nbAppels > 1 ? `${nbAppels} fois` : ''} · {formatDateTime(d.dernier_appel.called_at)}
                      </span>
                    )}

                    {/* Bouton Appeler */}
                    <button
                      onClick={() => handleAppel(d)}
                      disabled={calling === d.id}
                      className={cn(
                        'flex items-center gap-1.5 px-4 py-2 rounded-lg text-sm font-semibold transition-all flex-shrink-0',
                        wasCalled
                          ? 'bg-gray-100 text-gray-600 hover:bg-green-100 hover:text-green-700'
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
