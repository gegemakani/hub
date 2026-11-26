'use client'

import { useCallback, useEffect, useMemo, useState } from 'react'
import { useRouter } from 'next/navigation'
import toast from 'react-hot-toast'
import {
  Inbox, Search, Phone, MapPin, Clock, Volume2, PlayCircle, Undo2, XCircle, Shuffle, ShieldCheck,
  AlertTriangle, Loader2, RefreshCw, User, FileText, History,
} from 'lucide-react'
import { preenregistrementsApi, supervisionApi } from '@/lib/api'
import { createEcho } from '@/lib/echo'
import { useAuth } from '@/hooks/useAuth'
import { Modal } from '@/components/ui/Modal'
import { signalerDisponibilite } from '@/components/DisponibiliteAgent'
import { cn, formatDateTime } from '@/lib/utils'
import { STATUT_PRE_COLORS, STATUT_PRE_LABELS, EVENEMENT_LABELS, demandeLibelle } from '@/lib/preenregistrement'
import type { GuichetSupervision, Preenregistrement, StatutPreenregistrement } from '@/types'

/**
 * V1.2 — DEMANDES PRÉENREGISTRÉES (borne d'accueil).
 * Le guichetier ne voit que les demandes affectées à son guichet (contrôlé par
 * l'API) ; superviseur et administrateur voient tout et peuvent réaffecter.
 * Aucun numéro de ticket : les usagers sont identifiés par leur nom.
 */
const FILTRES: { valeur: '' | StatutPreenregistrement; libelle: string }[] = [
  { valeur: '', libelle: 'Actives' },
  { valeur: 'en_attente_affectation', libelle: "En attente d'affectation" },
  { valeur: 'affectee', libelle: 'Affectées' },
  { valeur: 'en_cours', libelle: 'En cours' },
  { valeur: 'appelee', libelle: 'Appelées' },
  { valeur: 'traitee', libelle: 'Traitées' },
  { valeur: 'annulee', libelle: 'Annulées' },
  { valeur: 'abandonnee', libelle: 'Abandonnées' },
]

export default function PreenregistrementsPage() {
  const router = useRouter()
  const { user, isSuperviseur, isAdministrateur } = useAuth()
  const superviseur = isSuperviseur || isAdministrateur
  const [demandes, setDemandes] = useState<Preenregistrement[]>([])
  const [chargement, setChargement] = useState(true)
  const [statut, setStatut] = useState<'' | StatutPreenregistrement>('')
  const [recherche, setRecherche] = useState('')
  const [aReaffecter, setAReaffecter] = useState(false)
  const [selection, setSelection] = useState<Preenregistrement | null>(null)
  const [action, setAction] = useState<string | null>(null)
  const [cloture, setCloture] = useState<{ statut: 'annulee' | 'abandonnee'; motif: string } | null>(null)
  const [reaffectation, setReaffectation] = useState<{ guichet_id: string; motif: string } | null>(null)
  const [maintien, setMaintien] = useState<string | null>(null)
  const [guichets, setGuichets] = useState<GuichetSupervision[]>([])

  const charger = useCallback(async () => {
    try {
      const { data } = await preenregistrementsApi.list({
        statut: statut || undefined, search: recherche.trim() || undefined, a_reaffecter: aReaffecter || undefined,
      })
      setDemandes(data.data)
    } catch (err: any) {
      toast.error(err?.response?.data?.message || 'Impossible de charger les demandes.')
    } finally {
      setChargement(false)
    }
  }, [statut, recherche, aReaffecter])

  const ouvrir = useCallback(async (id: number) => {
    try {
      const { data } = await preenregistrementsApi.get(id)
      setSelection(data.data)
    } catch (err: any) {
      toast.error(err?.response?.data?.message || 'Demande inaccessible.')
      setSelection(null)
    }
  }, [])

  useEffect(() => { const t = setTimeout(charger, 250); return () => clearTimeout(t) }, [charger])

  // Temps réel : canal privé du guichet (agent) ou de supervision
  useEffect(() => {
    if (!user) return
    const canal = superviseur ? 'supervision' : user.guichet_id ? `guichet.${user.guichet_id}` : null
    if (!canal) return
    let echo: any = null
    let actif = true
    createEcho().then((e) => {
      if (!actif) { e.disconnect(); return }
      echo = e
      e.private(canal).listen('.PreenregistrementMisAJour', (p: { id: number }) => {
        charger()
        setSelection((s) => { if (s && s.id === p.id) ouvrir(p.id); return s })
      })
    }).catch(() => {})
    const filet = setInterval(charger, 30_000)   // filet de sécurité si le temps réel est coupé
    return () => { actif = false; echo?.disconnect(); clearInterval(filet) }
  }, [user, superviseur, charger, ouvrir])

  useEffect(() => {
    if (superviseur) supervisionApi.guichets().then(({ data }) => setGuichets(data.data)).catch(() => {})
  }, [superviseur])

  async function executer(nom: string, appel: () => Promise<{ data: { message?: string; data?: Preenregistrement } }>, ensuite?: (p?: Preenregistrement) => void) {
    setAction(nom)
    try {
      const { data } = await appel()
      if (data.message) toast.success(data.message)
      if (data.data) setSelection((s) => (s ? { ...s, ...data.data } : s))
      charger()
      signalerDisponibilite()   // prise en charge, libération, clôture : l'état de l'agent a pu changer
      ensuite?.(data.data)
    } catch (err: any) {
      toast.error(err?.response?.data?.message || 'Action impossible.')
    } finally {
      setAction(null)
    }
  }

  function commencer(p: Preenregistrement) {
    executer('commencer', () => preenregistrementsApi.prendreEnCharge(p.id),
      () => router.push(`/dossiers/nouveau?preenregistrement=${p.id}`))
  }

  const guichetsEnrolement = useMemo(() => guichets.filter((g) => g.type === 'enrolement' && g.actif), [guichets])
  const estAMoi = selection && (superviseur || selection.guichet?.id === user?.guichet_id)
  const active = selection && ['affectee', 'en_cours', 'appelee'].includes(selection.statut)

  return (
    <div className="space-y-5">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <div>
          <h1 className="text-xl font-bold text-gray-900 flex items-center gap-2">
            <Inbox className="w-5 h-5 text-[#055f2d]" /> Demandes préenregistrées
          </h1>
          <p className="text-sm text-gray-500">
            {superviseur ? 'Toutes les demandes issues de la borne d\'accueil' : 'Demandes affectées à votre guichet par la borne d\'accueil'}
          </p>
        </div>
        <button onClick={charger} className="btn-secondary"><RefreshCw className="w-4 h-4" /> Actualiser</button>
      </div>

      {/* Filtres */}
      <div className="card space-y-3">
        <div className="relative">
          <Search className="w-4 h-4 text-gray-400 absolute left-3 top-1/2 -translate-y-1/2" />
          <input value={recherche} onChange={(e) => setRecherche(e.target.value)} className="input pl-9"
            placeholder="Rechercher par nom, prénom ou téléphone…" />
        </div>
        <div className="flex flex-wrap gap-2">
          {FILTRES.map((f) => (
            <button key={f.valeur} onClick={() => setStatut(f.valeur)}
              className={cn('px-3 py-1.5 rounded-full text-xs font-semibold border transition-colors',
                statut === f.valeur ? 'bg-[#055f2d] text-white border-[#055f2d]' : 'bg-white text-gray-600 border-gray-200 hover:bg-gray-50')}>
              {f.libelle}
            </button>
          ))}
          {superviseur && (
            <button onClick={() => setAReaffecter(!aReaffecter)}
              className={cn('px-3 py-1.5 rounded-full text-xs font-semibold border transition-colors inline-flex items-center gap-1',
                aReaffecter ? 'bg-red-600 text-white border-red-600' : 'bg-white text-red-700 border-red-200 hover:bg-red-50')}>
              <AlertTriangle className="w-3 h-3" /> À réaffecter
            </button>
          )}
        </div>
      </div>

      <div className="grid grid-cols-1 lg:grid-cols-5 gap-5">
        {/* Liste */}
        <div className="lg:col-span-3 card p-0 overflow-hidden">
          {chargement ? (
            <div className="p-10 text-center text-gray-400"><Loader2 className="w-6 h-6 animate-spin mx-auto" /></div>
          ) : demandes.length === 0 ? (
            <div className="p-10 text-center text-sm text-gray-500">Aucune demande pour ce filtre.</div>
          ) : (
            <ul className="divide-y divide-gray-100">
              {demandes.map((p) => (
                <li key={p.id}>
                  <button onClick={() => ouvrir(p.id)}
                    className={cn('w-full text-left px-4 py-3 hover:bg-gray-50 transition-colors flex items-start gap-3',
                      selection?.id === p.id && 'bg-green-50/60')}>
                    <div className="w-9 h-9 rounded-full bg-gray-100 flex items-center justify-center shrink-0">
                      <User className="w-4 h-4 text-gray-500" />
                    </div>
                    <div className="flex-1 min-w-0">
                      <div className="flex items-center gap-2 flex-wrap">
                        <p className="font-semibold text-gray-900 truncate">{p.civilite_libelle} {p.prenom} {p.nom}</p>
                        {p.a_reaffecter && <span className="text-[10px] font-bold bg-red-100 text-red-700 px-1.5 py-0.5 rounded">À RÉAFFECTER</span>}
                      </div>
                      <p className="text-xs text-gray-500 mt-0.5">
                        {demandeLibelle(p.service, p.type_demande)}{p.motif_libelle ? ` · ${p.motif_libelle}` : ''}
                      </p>
                      <p className="text-xs text-gray-400 mt-0.5 flex items-center gap-3">
                        <span className="inline-flex items-center gap-1"><Clock className="w-3 h-3" /> {formatDateTime(p.arrivee_at)}</span>
                        <span className="inline-flex items-center gap-1"><Phone className="w-3 h-3" /> {p.telephone}</span>
                      </p>
                    </div>
                    <div className="text-right shrink-0">
                      <span className={cn('inline-block text-[11px] font-semibold px-2 py-0.5 rounded-full', STATUT_PRE_COLORS[p.statut])}>
                        {STATUT_PRE_LABELS[p.statut]}
                      </span>
                      <p className="text-xs text-gray-500 mt-1">{p.guichet ? `Guichet ${p.guichet.numero}` : '—'}</p>
                    </div>
                  </button>
                </li>
              ))}
            </ul>
          )}
        </div>

        {/* Détail */}
        <div className="lg:col-span-2">
          {!selection ? (
            <div className="card text-center text-sm text-gray-500 py-12">Sélectionnez une demande pour l&apos;ouvrir.</div>
          ) : (
            <div className="card space-y-4">
              <div className="flex items-start justify-between gap-3">
                <div>
                  <p className="text-lg font-bold text-gray-900">{selection.civilite_libelle} {selection.prenom} {selection.nom}</p>
                  <p className="text-sm text-gray-500">{demandeLibelle(selection.service, selection.type_demande)}</p>
                </div>
                <span className={cn('text-xs font-semibold px-2 py-1 rounded-full', STATUT_PRE_COLORS[selection.statut])}>
                  {STATUT_PRE_LABELS[selection.statut]}
                </span>
              </div>

              <dl className="grid grid-cols-2 gap-x-4 gap-y-2 text-sm">
                <dt className="text-gray-500 flex items-center gap-1"><Phone className="w-3.5 h-3.5" /> Téléphone</dt><dd className="font-medium">{selection.telephone}</dd>
                <dt className="text-gray-500 flex items-center gap-1"><MapPin className="w-3.5 h-3.5" /> Adresse</dt><dd className="font-medium">{selection.adresse}</dd>
                {selection.motif_texte && (<><dt className="text-gray-500">Motif du duplicata</dt><dd className="font-medium">{selection.motif_texte}</dd></>)}
                <dt className="text-gray-500">Arrivée</dt><dd>{formatDateTime(selection.arrivee_at)}</dd>
                <dt className="text-gray-500">Guichet affecté</dt><dd>{selection.guichet ? `${selection.guichet.numero} — ${selection.guichet.libelle}` : 'En attente'}</dd>
                {selection.agent && (<><dt className="text-gray-500">Agent</dt><dd>{selection.agent.nom_complet}</dd></>)}
                <dt className="text-gray-500">Appels</dt>
                <dd>{selection.nb_appels > 0 ? `${selection.nb_appels} — dernier à ${formatDateTime(selection.dernier_appel_at)}` : 'Aucun'}</dd>
                {selection.dossier && (<><dt className="text-gray-500">Dossier officiel</dt>
                  <dd><a href={`/dossiers/${selection.dossier.id}`} className="text-[#055f2d] font-semibold hover:underline">{selection.dossier.numero_dossier ?? 'Ouvrir'}</a></dd></>)}
              </dl>

              {/* Actions de l'agent */}
              {active && estAMoi && (
                <div className="flex flex-wrap gap-2 pt-3 border-t border-gray-100">
                  <button onClick={() => commencer(selection)} disabled={!!action} className="btn-primary">
                    {action === 'commencer' ? <Loader2 className="w-4 h-4 animate-spin" /> : <PlayCircle className="w-4 h-4" />}
                    {selection.statut === 'en_cours' ? "REPRENDRE L'ENRÔLEMENT" : "COMMENCER L'ENRÔLEMENT"}
                  </button>
                  <button onClick={() => executer('appeler', () => preenregistrementsApi.appeler(selection.id))} disabled={!!action} className="btn-secondary">
                    <Volume2 className="w-4 h-4" /> {selection.nb_appels > 0 ? 'RAPPELER' : 'APPELER'}
                  </button>
                  {selection.statut === 'en_cours' && (
                    <button onClick={() => executer('liberer', () => preenregistrementsApi.liberer(selection.id))} disabled={!!action} className="btn-secondary">
                      <Undo2 className="w-4 h-4" /> Libérer
                    </button>
                  )}
                  <button onClick={() => setCloture({ statut: 'abandonnee', motif: '' })} disabled={!!action} className="btn-secondary text-red-700">
                    <XCircle className="w-4 h-4" /> Clôturer
                  </button>
                </div>
              )}

              {/* Décisions du superviseur */}
              {superviseur && selection && ['en_attente_affectation', 'affectee', 'appelee'].includes(selection.statut) && (
                <div className="flex flex-wrap gap-2 pt-3 border-t border-gray-100">
                  <button onClick={() => setReaffectation({ guichet_id: '', motif: '' })} className="btn-secondary"><Shuffle className="w-4 h-4" /> Réaffecter</button>
                  {selection.a_reaffecter && (
                    <button onClick={() => setMaintien('')} className="btn-secondary"><ShieldCheck className="w-4 h-4" /> Maintenir l&apos;affectation</button>
                  )}
                </div>
              )}

              {/* Historique */}
              {selection.evenements && selection.evenements.length > 0 && (
                <div className="pt-3 border-t border-gray-100">
                  <p className="text-xs font-semibold text-gray-500 mb-2 flex items-center gap-1"><History className="w-3.5 h-3.5" /> Historique</p>
                  <ol className="space-y-1.5">
                    {selection.evenements.map((e, i) => (
                      <li key={i} className="text-xs text-gray-600 flex gap-2">
                        <span className="text-gray-400 shrink-0">{formatDateTime(e.date)}</span>
                        <span>
                          {EVENEMENT_LABELS[e.evenement] ?? e.evenement}
                          {e.details?.guichet ? ` — ${String(e.details.guichet)}` : ''}
                          {e.details?.motif ? ` (${String(e.details.motif)})` : ''}
                          {e.auteur ? ` · ${e.auteur}` : ''}
                        </span>
                      </li>
                    ))}
                  </ol>
                </div>
              )}
              {selection.statut === 'traitee' && (
                <p className="text-xs text-green-700 flex items-center gap-1"><FileText className="w-3.5 h-3.5" /> Demande traitée : le dossier officiel a été créé.</p>
              )}
            </div>
          )}
        </div>
      </div>

      {/* Clôture motivée */}
      <Modal open={!!cloture} onClose={() => setCloture(null)} title="Clôturer la demande" description="La demande reste dans l'historique ; aucun dossier n'est créé.">
        {cloture && selection && (
          <div className="space-y-4">
            <select value={cloture.statut} onChange={(e) => setCloture({ ...cloture, statut: e.target.value as 'annulee' | 'abandonnee' })} className="select w-full">
              <option value="abandonnee">Abandonnée (usager parti, absent après appels)</option>
              <option value="annulee">Annulée (demande erronée, doublon…)</option>
            </select>
            <textarea value={cloture.motif} onChange={(e) => setCloture({ ...cloture, motif: e.target.value })} className="input min-h-[80px]" placeholder="Motif (obligatoire)" />
            <div className="flex justify-end gap-2">
              <button onClick={() => setCloture(null)} className="btn-secondary">Annuler</button>
              <button disabled={cloture.motif.trim().length < 3 || !!action} className="btn-danger"
                onClick={() => executer('cloturer', () => preenregistrementsApi.cloturer(selection.id, cloture.statut, cloture.motif.trim()), () => setCloture(null))}>
                Confirmer
              </button>
            </div>
          </div>
        )}
      </Modal>

      {/* Réaffectation justifiée */}
      <Modal open={!!reaffectation} onClose={() => setReaffectation(null)} title="Réaffecter la demande" description="L'affectation actuelle est clôturée et conservée dans l'historique.">
        {reaffectation && selection && (
          <div className="space-y-4">
            <select value={reaffectation.guichet_id} onChange={(e) => setReaffectation({ ...reaffectation, guichet_id: e.target.value })} className="select w-full">
              <option value="">Remettre en file d&apos;affectation automatique</option>
              {guichetsEnrolement.map((g) => (
                <option key={g.id} value={g.id}>
                  {g.numero} — {g.libelle} {g.eligible ? '(disponible)' : '(non disponible)'}
                </option>
              ))}
            </select>
            <textarea value={reaffectation.motif} onChange={(e) => setReaffectation({ ...reaffectation, motif: e.target.value })} className="input min-h-[80px]" placeholder="Justification (obligatoire)" />
            <div className="flex justify-end gap-2">
              <button onClick={() => setReaffectation(null)} className="btn-secondary">Annuler</button>
              <button disabled={reaffectation.motif.trim().length < 3 || !!action} className="btn-primary"
                onClick={() => executer('reaffecter', () => preenregistrementsApi.reaffecter(selection.id, {
                  guichet_id: reaffectation.guichet_id ? Number(reaffectation.guichet_id) : null, motif: reaffectation.motif.trim(),
                }), () => { setReaffectation(null); ouvrir(selection.id) })}>
                Réaffecter
              </button>
            </div>
          </div>
        )}
      </Modal>

      {/* Maintien justifié */}
      <Modal open={maintien !== null} onClose={() => setMaintien(null)} title="Maintenir l'affectation" description="L'agent est en pause ou déconnecté : la demande lui reste attribuée.">
        {maintien !== null && selection && (
          <div className="space-y-4">
            <textarea value={maintien} onChange={(e) => setMaintien(e.target.value)} className="input min-h-[80px]" placeholder="Justification (obligatoire)" />
            <div className="flex justify-end gap-2">
              <button onClick={() => setMaintien(null)} className="btn-secondary">Annuler</button>
              <button disabled={maintien.trim().length < 3 || !!action} className="btn-primary"
                onClick={() => executer('maintenir', () => preenregistrementsApi.maintenir(selection.id, maintien.trim()), () => { setMaintien(null); ouvrir(selection.id) })}>
                Maintenir
              </button>
            </div>
          </div>
        )}
      </Modal>
    </div>
  )
}
