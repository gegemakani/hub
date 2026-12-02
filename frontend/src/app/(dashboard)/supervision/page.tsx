'use client'

import { useCallback, useEffect, useState } from 'react'
import Link from 'next/link'
import toast from 'react-hot-toast'
import {
  Activity, AlertTriangle, BarChart3, Download, History, Loader2, PauseCircle, Power, RefreshCw, Wifi, WifiOff,
} from 'lucide-react'
import { supervisionApi } from '@/lib/api'
import { createEcho } from '@/lib/echo'
import { Modal } from '@/components/ui/Modal'
import BarresHorizontales from '@/components/charts/BarresHorizontales'
import ColonnesEmpilees from '@/components/charts/ColonnesEmpilees'
import { cn, formatDateTime, libelleGuichet } from '@/lib/utils'
import { DISPO_COLORS, DISPO_LABELS } from '@/lib/preenregistrement'
import type { AgentSupervision, GuichetSupervision, StatistiquesAccueil, SyntheseSupervision } from '@/types'

/**
 * V1.2 — Supervision de l'accueil (superviseur, administrateur).
 * La CONNEXION et la DISPONIBILITÉ sont toujours affichées séparément.
 */
const ORIGINES: Record<string, string> = {
  agent: 'Action de l\'agent', connexion: 'Connexion', deconnexion: 'Déconnexion', presence_expiree: 'Présence expirée',
  administrateur: 'Intervention administrative', prise_en_charge: 'Prise en charge', fin_traitement: 'Fin de traitement',
}

function minutes(v: number | null | undefined) {
  return v === null || v === undefined ? '—' : `${v.toLocaleString('fr-FR', { maximumFractionDigits: 1 })} min`
}

export default function SupervisionPage() {
  const [onglet, setOnglet] = useState<'guichets' | 'tableau'>('guichets')
  const [guichets, setGuichets] = useState<GuichetSupervision[]>([])
  const [synthese, setSynthese] = useState<SyntheseSupervision | null>(null)
  const [chargement, setChargement] = useState(true)
  const [alertes, setAlertes] = useState<{ message: string; timestamp: string }[]>([])
  const [intervention, setIntervention] = useState<{ agent: AgentSupervision; statut: string; motif: string } | null>(null)
  const [historique, setHistorique] = useState<{ agent: AgentSupervision; lignes: Awaited<ReturnType<typeof supervisionApi.historique>>['data']['data'] } | null>(null)

  const charger = useCallback(async () => {
    try {
      const { data } = await supervisionApi.guichets()
      setGuichets(data.data); setSynthese(data.synthese)
    } catch (err: any) {
      toast.error(err?.response?.data?.message || 'Chargement impossible.')
    } finally {
      setChargement(false)
    }
  }, [])

  useEffect(() => {
    charger()
    let echo: any = null
    let actif = true
    createEcho().then((e) => {
      if (!actif) { e.disconnect(); return }
      echo = e
      e.private('supervision')
        .listen('.DisponibiliteModifiee', () => charger())
        .listen('.PreenregistrementMisAJour', () => charger())
        .listen('.AlerteSupervision', (a: { message: string; timestamp: string }) => {
          toast.error(a.message, { duration: 8000 })
          setAlertes((l) => [a, ...l].slice(0, 20))
        })
    }).catch(() => {})
    const filet = setInterval(charger, 30_000)
    return () => { actif = false; echo?.disconnect(); clearInterval(filet) }
  }, [charger])

  async function intervenir() {
    if (!intervention) return
    try {
      await supervisionApi.forcerStatut(intervention.agent.id, intervention.statut, intervention.motif.trim())
      toast.success('Statut modifié et tracé.')
      setIntervention(null); charger()
    } catch (err: any) {
      toast.error(err?.response?.data?.message || 'Intervention impossible.')
    }
  }

  async function voirHistorique(agent: AgentSupervision) {
    try {
      const { data } = await supervisionApi.historique(agent.id)
      setHistorique({ agent, lignes: data.data })
    } catch { toast.error('Historique indisponible.') }
  }

  return (
    <div className="space-y-5">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <div>
          <h1 className="text-xl font-bold text-gray-900 flex items-center gap-2"><Activity className="w-5 h-5 text-[#055f2d]" /> Supervision de l&apos;accueil</h1>
          <p className="text-sm text-gray-500">Guichets, agents, demandes préenregistrées — la connexion ne vaut jamais disponibilité.</p>
        </div>
        <div className="flex gap-2">
          <button onClick={() => setOnglet('guichets')} className={onglet === 'guichets' ? 'btn-primary' : 'btn-secondary'}><Activity className="w-4 h-4" /> Guichets et agents</button>
          <button onClick={() => setOnglet('tableau')} className={onglet === 'tableau' ? 'btn-primary' : 'btn-secondary'}><BarChart3 className="w-4 h-4" /> Tableau de bord</button>
        </div>
      </div>

      {onglet === 'tableau' ? <TableauDeBord guichets={guichets} /> : (
        <>
          {synthese && (
            <div className="grid grid-cols-2 md:grid-cols-4 lg:grid-cols-7 gap-3">
              {([
                ['Disponibles', synthese.disponibles, 'text-green-700'],
                ['Connectés non disponibles', synthese.non_disponibles, 'text-gray-700'],
                ['Occupés', synthese.occupes, 'text-blue-700'],
                ['En pause', synthese.en_pause, 'text-amber-700'],
                ['Guichets éligibles', synthese.guichets_eligibles, 'text-[#055f2d]'],
                ["En attente d'affectation", synthese.en_attente_affectation, synthese.en_attente_affectation ? 'text-orange-600' : 'text-gray-700'],
                ['À réaffecter', synthese.a_reaffecter, synthese.a_reaffecter ? 'text-red-600' : 'text-gray-700'],
              ] as const).map(([l, v, c]) => (
                <div key={l} className="card py-3">
                  <p className={cn('text-2xl font-bold', c)}>{v}</p>
                  <p className="text-xs text-gray-500">{l}</p>
                </div>
              ))}
            </div>
          )}

          {(synthese?.a_reaffecter ?? 0) > 0 && (
            <Link href="/preenregistrements" className="card flex items-center gap-2 border-red-200 bg-red-50 text-red-800 text-sm font-medium">
              <AlertTriangle className="w-4 h-4" /> {synthese!.a_reaffecter} demande(s) affectée(s) à un agent en pause ou déconnecté : décision requise (maintien ou réaffectation).
            </Link>
          )}

          <div className="card p-0 overflow-x-auto">
            {chargement ? <div className="p-10 text-center"><Loader2 className="w-6 h-6 animate-spin mx-auto text-gray-400" /></div> : (
              <table className="w-full text-sm">
                <thead className="bg-gray-50 text-xs text-gray-500 uppercase">
                  <tr>
                    <th className="text-left px-4 py-2">Guichet</th>
                    <th className="text-left px-4 py-2">Agent</th>
                    <th className="text-left px-4 py-2">Connexion</th>
                    <th className="text-left px-4 py-2">Disponibilité</th>
                    <th className="text-left px-4 py-2">Dernière activité</th>
                    <th className="text-right px-4 py-2">Affectées</th>
                    <th className="text-right px-4 py-2">En cours</th>
                    <th className="text-right px-4 py-2">Traitées (jour)</th>
                    <th className="px-4 py-2" />
                  </tr>
                </thead>
                <tbody className="divide-y divide-gray-100">
                  {guichets.map((g) => {
                    const agents = g.agents.length ? g.agents : [null]
                    return agents.map((a, i) => (
                      <tr key={`${g.id}-${a?.id ?? 'vide'}`} className={cn(!g.actif && 'opacity-50')}>
                        {i === 0 && (
                          <td className="px-4 py-2 align-top" rowSpan={agents.length}>
                            <p className="font-bold">{libelleGuichet(g.numero)}</p>
                            <p className="text-xs text-gray-500">{g.libelle}</p>
                            <p className="text-[11px] mt-1">
                              {g.type === 'information' ? <span className="text-sky-700 font-semibold">Réservé à l&apos;information</span>
                                : g.type === 'autre' ? <span className="text-gray-500">Hors borne</span>
                                : g.eligible ? <span className="text-green-700 font-semibold">● Éligible</span> : <span className="text-gray-400">Non éligible</span>}
                              {!g.actif && <span className="text-red-600 ml-1">(suspendu)</span>}
                            </p>
                          </td>
                        )}
                        <td className="px-4 py-2">{a ? a.nom_complet : <span className="text-gray-400">Aucun agent affecté</span>}</td>
                        <td className="px-4 py-2">
                          {a && (a.connexion === 'connecte'
                            ? <span className="inline-flex items-center gap-1 text-green-700"><Wifi className="w-3.5 h-3.5" /> Connecté</span>
                            : <span className="inline-flex items-center gap-1 text-gray-400"><WifiOff className="w-3.5 h-3.5" /> Déconnecté</span>)}
                        </td>
                        <td className="px-4 py-2">
                          {a && <span className={cn('text-xs font-semibold px-2 py-0.5 rounded-full', DISPO_COLORS[a.statut])}>{DISPO_LABELS[a.statut]}</span>}
                        </td>
                        <td className="px-4 py-2 text-xs text-gray-500">{a?.derniere_activite ? formatDateTime(a.derniere_activite) : '—'}</td>
                        {i === 0 && (<>
                          <td className="px-4 py-2 text-right align-top" rowSpan={agents.length}>{g.demandes.affectees}{g.demandes.a_reaffecter > 0 && <span className="text-red-600"> ({g.demandes.a_reaffecter}!)</span>}</td>
                          <td className="px-4 py-2 text-right align-top" rowSpan={agents.length}>{g.demandes.en_cours}</td>
                          <td className="px-4 py-2 text-right align-top" rowSpan={agents.length}>{g.demandes.traitees_jour}</td>
                        </>)}
                        <td className="px-4 py-2 text-right whitespace-nowrap">
                          {a && (
                            <div className="inline-flex gap-1">
                              <button title="Historique" onClick={() => voirHistorique(a)} className="p-1.5 rounded hover:bg-gray-100"><History className="w-4 h-4 text-gray-500" /></button>
                              {a.statut !== 'deconnecte' && a.statut !== 'en_pause' && (
                                <button title="Mettre en pause" onClick={() => setIntervention({ agent: a, statut: 'en_pause', motif: '' })} className="p-1.5 rounded hover:bg-amber-50"><PauseCircle className="w-4 h-4 text-amber-600" /></button>
                              )}
                              {a.statut !== 'deconnecte' && (
                                <button title="Retirer de la distribution" onClick={() => setIntervention({ agent: a, statut: 'connecte_non_disponible', motif: '' })} className="p-1.5 rounded hover:bg-gray-100"><Power className="w-4 h-4 text-gray-600" /></button>
                              )}
                            </div>
                          )}
                        </td>
                      </tr>
                    ))
                  })}
                </tbody>
              </table>
            )}
          </div>

          {alertes.length > 0 && (
            <div className="card">
              <p className="text-sm font-semibold text-gray-700 mb-2">Alertes de la session</p>
              <ul className="space-y-1">
                {alertes.map((a, i) => <li key={i} className="text-xs text-red-700">{formatDateTime(a.timestamp)} — {a.message}</li>)}
              </ul>
            </div>
          )}
          <button onClick={charger} className="btn-secondary"><RefreshCw className="w-4 h-4" /> Actualiser</button>
        </>
      )}

      <Modal open={!!intervention} onClose={() => setIntervention(null)} title="Intervention sur le statut de l'agent"
        description="Intervention journalisée. Seul l'agent peut se déclarer disponible.">
        {intervention && (
          <div className="space-y-4">
            <p className="text-sm">
              {intervention.agent.nom_complet} → <strong>{DISPO_LABELS[intervention.statut as keyof typeof DISPO_LABELS]}</strong>
            </p>
            <textarea value={intervention.motif} onChange={(e) => setIntervention({ ...intervention, motif: e.target.value })} className="input min-h-[80px]" placeholder="Motif (obligatoire)" />
            <div className="flex justify-end gap-2">
              <button onClick={() => setIntervention(null)} className="btn-secondary">Annuler</button>
              <button onClick={intervenir} disabled={intervention.motif.trim().length < 3} className="btn-primary">Confirmer</button>
            </div>
          </div>
        )}
      </Modal>

      <Modal open={!!historique} onClose={() => setHistorique(null)} title={`Historique — ${historique?.agent.nom_complet ?? ''}`} size="lg">
        {historique && (
          <div className="max-h-[60vh] overflow-y-auto">
            <table className="w-full text-xs">
              <thead className="text-gray-500"><tr><th className="text-left py-1">Date</th><th className="text-left">Changement</th><th className="text-left">Origine</th><th className="text-left">Guichet</th><th className="text-left">Motif / auteur</th></tr></thead>
              <tbody className="divide-y divide-gray-100">
                {historique.lignes.map((h, i) => (
                  <tr key={i}>
                    <td className="py-1 pr-2 whitespace-nowrap">{formatDateTime(h.date)}</td>
                    <td className="pr-2">{h.ancien_statut ? DISPO_LABELS[h.ancien_statut as keyof typeof DISPO_LABELS] : '—'} → <strong>{DISPO_LABELS[h.nouveau_statut as keyof typeof DISPO_LABELS]}</strong></td>
                    <td className="pr-2">{ORIGINES[h.origine] ?? h.origine}</td>
                    <td className="pr-2">{h.guichet ?? '—'}</td>
                    <td>{[h.motif, h.auteur].filter(Boolean).join(' · ') || '—'}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}
      </Modal>
    </div>
  )
}

// ── Tableau de bord des demandes préenregistrées ────────────────────────────

function TableauDeBord({ guichets }: { guichets: GuichetSupervision[] }) {
  const debutMois = new Date(); debutMois.setDate(1)
  const [filtres, setFiltres] = useState({
    date_debut: debutMois.toISOString().slice(0, 10), date_fin: new Date().toISOString().slice(0, 10),
    service: '', type_demande: '', guichet_id: '', agent_id: '', statut: '',
  })
  const [stats, setStats] = useState<StatistiquesAccueil | null>(null)
  const [chargement, setChargement] = useState(false)
  const [export_, setExport] = useState<string | null>(null)

  const charger = useCallback(async () => {
    setChargement(true)
    try {
      const { data } = await supervisionApi.statistiques(filtres)
      setStats(data.data)
    } catch (err: any) {
      toast.error(err?.response?.data?.message || 'Statistiques indisponibles.')
    } finally { setChargement(false) }
  }, [filtres])

  useEffect(() => { charger() }, []) // eslint-disable-line

  async function exporter(format: 'xlsx' | 'pdf') {
    setExport(format)
    try { await supervisionApi.exporter(filtres, format) } catch { toast.error('Export impossible.') } finally { setExport(null) }
  }

  const agents = guichets.flatMap((g) => g.agents)
  const i = stats?.indicateurs
  const set = (k: keyof typeof filtres, v: string) => setFiltres((f) => ({ ...f, [k]: v }))

  return (
    <div className="space-y-5">
      <div className="card grid grid-cols-2 md:grid-cols-4 lg:grid-cols-8 gap-3 items-end">
        <div><label className="label">Du</label><input type="date" value={filtres.date_debut} onChange={(e) => set('date_debut', e.target.value)} className="input" /></div>
        <div><label className="label">Au</label><input type="date" value={filtres.date_fin} onChange={(e) => set('date_fin', e.target.value)} className="input" /></div>
        <div><label className="label">Service</label>
          <select value={filtres.service} onChange={(e) => set('service', e.target.value)} className="select w-full"><option value="">Tous</option><option value="permis">Permis</option><option value="carte_grise">Carte grise</option></select></div>
        <div><label className="label">Type</label>
          <select value={filtres.type_demande} onChange={(e) => set('type_demande', e.target.value)} className="select w-full"><option value="">Tous</option><option value="nouveau">Nouveau</option><option value="duplicata">Duplicata</option></select></div>
        <div><label className="label">Guichet</label>
          <select value={filtres.guichet_id} onChange={(e) => set('guichet_id', e.target.value)} className="select w-full"><option value="">Tous</option>{guichets.map((g) => <option key={g.id} value={g.id}>{libelleGuichet(g.numero)}</option>)}</select></div>
        <div><label className="label">Agent</label>
          <select value={filtres.agent_id} onChange={(e) => set('agent_id', e.target.value)} className="select w-full"><option value="">Tous</option>{agents.map((a) => <option key={a.id} value={a.id}>{a.nom_complet}</option>)}</select></div>
        <div><label className="label">Statut</label>
          <select value={filtres.statut} onChange={(e) => set('statut', e.target.value)} className="select w-full">
            <option value="">Tous</option><option value="en_attente_affectation">En attente</option><option value="affectee">Affectée</option><option value="en_cours">En cours</option>
            <option value="appelee">Appelée</option><option value="traitee">Traitée</option><option value="annulee">Annulée</option><option value="abandonnee">Abandonnée</option>
          </select></div>
        <button onClick={charger} disabled={chargement} className="btn-primary justify-center">{chargement ? <Loader2 className="w-4 h-4 animate-spin" /> : 'Appliquer'}</button>
      </div>

      <div className="flex justify-end gap-2">
        <button onClick={() => exporter('xlsx')} disabled={!!export_} className="btn-secondary"><Download className="w-4 h-4" /> Excel</button>
        <button onClick={() => exporter('pdf')} disabled={!!export_} className="btn-secondary"><Download className="w-4 h-4" /> PDF</button>
      </div>

      {i && stats && (
        <>
          <div className="grid grid-cols-2 md:grid-cols-4 lg:grid-cols-6 gap-3">
            {([
              ['Total des demandes', i.total], ['Nouveaux permis', i.permis_nouveau], ['Duplicatas de permis', i.permis_duplicata],
              ['Nouvelles cartes grises', i.carte_grise_nouvelle], ['Duplicatas de cartes grises', i.carte_grise_duplicata], ["Demandes d'information", i.demandes_information],
              ["En attente d'affectation", i.en_attente_affectation], ['Affectées', i.affectees], ['En cours', i.en_cours],
              ['Traitées', i.traitees], ['Abandonnées', i.abandonnees], ['Annulées', i.annulees],
            ] as const).map(([l, v]) => (
              <div key={l} className="card py-3"><p className="text-2xl font-bold text-gray-900">{v}</p><p className="text-xs text-gray-500">{l}</p></div>
            ))}
          </div>
          <div className="grid grid-cols-1 md:grid-cols-3 gap-3">
            {([
              ["Temps moyen d'attente", i.temps_moyen_attente_min, "Arrivée à la borne → affectation"],
              ['Temps moyen de prise en charge', i.temps_moyen_prise_en_charge_min, "Arrivée → début de l'enrôlement"],
              ['Temps moyen de traitement', i.temps_moyen_traitement_min, 'Début de l\'enrôlement → dossier créé'],
            ] as const).map(([l, v, d]) => (
              <div key={l} className="card"><p className="text-2xl font-bold text-[#055f2d]">{minutes(v)}</p><p className="text-sm font-medium">{l}</p><p className="text-xs text-gray-400">{d}</p></div>
            ))}
          </div>
          <div className="grid grid-cols-2 md:grid-cols-5 gap-3">
            {([
              ['Agents disponibles', stats.agents.disponibles], ['Connectés non disponibles', stats.agents.non_disponibles],
              ['Agents occupés', stats.agents.occupes], ['Agents en pause', stats.agents.en_pause], ['Guichets effectivement disponibles', stats.agents.guichets_disponibles],
            ] as const).map(([l, v]) => (
              <div key={l} className="card py-3"><p className="text-xl font-bold">{v}</p><p className="text-xs text-gray-500">{l} (instantané)</p></div>
            ))}
          </div>
          <div className="grid grid-cols-1 lg:grid-cols-2 gap-5">
            <div className="card">
              <ColonnesEmpilees titre="Demandes par jour"
                series={[{ cle: 'traitees', libelle: 'Traitées', couleur: '#055f2d' }, { cle: 'autres', libelle: 'Autres statuts', couleur: '#9fc5ad' }]}
                colonnes={stats.par_jour.map((j) => ({ periode: j.jour, libelle: j.jour.slice(8, 10) + '/' + j.jour.slice(5, 7), valeurs: { traitees: j.traitees, autres: j.total - j.traitees } }))} />
            </div>
            <div className="card">
              <p className="text-sm font-semibold text-gray-700 mb-3">Demandes par guichet</p>
              <BarresHorizontales unite="demande" items={stats.par_guichet.map((g) => ({
                cle: g.guichet, libelle: g.guichet, valeur: g.total, detail: `${g.traitees} traitée(s) · prise en charge ${minutes(g.temps_prise_en_charge_min)}`,
              }))} />
            </div>
          </div>
          <div className="card">
            <p className="text-sm font-semibold text-gray-700 mb-3">Demandes traitées par agent</p>
            <BarresHorizontales unite="demande" items={stats.par_agent.map((a) => ({
              cle: a.agent, libelle: a.agent, valeur: a.traitees, detail: `traitement moyen ${minutes(a.temps_traitement_min)}`,
            }))} />
          </div>
        </>
      )}
    </div>
  )
}
