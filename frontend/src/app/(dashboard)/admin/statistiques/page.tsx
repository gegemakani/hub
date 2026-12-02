'use client'

import { useCallback, useEffect, useState } from 'react'
import { useRouter } from 'next/navigation'
import toast from 'react-hot-toast'
import {
  PieChart, FileSpreadsheet, FileText, RotateCcw, Filter, FolderOpen, CheckCircle,
  Clock, XCircle, PackageOpen, PackageX, Copy, Timer, Loader2,
} from 'lucide-react'
import { useAuth } from '@/hooks/useAuth'
import { statistiquesApi } from '@/lib/api'
import { StatCard } from '@/components/ui/StatCard'
import BarresHorizontales from '@/components/charts/BarresHorizontales'
import ColonnesEmpilees, { type Serie } from '@/components/charts/ColonnesEmpilees'
import type { StatFiltres, StatistiquesResponse } from '@/types'
import { libelleGuichet } from '@/lib/utils'

// Palette catégorielle validée (ordre fixe, 3 séries) — voir compte rendu V1.1
const SERIES_STATUT: Serie[] = [
  { cle: 'valides',    libelle: 'Validés',    couleur: '#2a78d6' },
  { cle: 'en_attente', libelle: 'En attente', couleur: '#eb6834' },
  { cle: 'rejetes',    libelle: 'Rejetés',    couleur: '#1baf7a' },
]

const MOIS = ['janv.', 'févr.', 'mars', 'avr.', 'mai', 'juin', 'juil.', 'août', 'sept.', 'oct.', 'nov.', 'déc.']

const FILTRES_VIDES: StatFiltres = {
  date_debut: '', date_fin: '', type_service: '', statut: '',
  guichet_id: '', agent_id: '', categorie: '', departement: '',
}

function heures(v: number | null): string {
  if (v === null) return '—'
  if (v >= 48) return `${(v / 24).toLocaleString('fr-FR', { maximumFractionDigits: 1 })} j`
  return `${v.toLocaleString('fr-FR', { maximumFractionDigits: 1 })} h`
}

const n = (v: number) => v.toLocaleString('fr-FR')

export default function StatistiquesPage() {
  const { isAdministrateur, loading: authLoading } = useAuth()
  const router = useRouter()

  const [filtres, setFiltres] = useState<StatFiltres>(FILTRES_VIDES)
  const [appliques, setAppliques] = useState<StatFiltres>(FILTRES_VIDES)
  const [res, setRes] = useState<StatistiquesResponse | null>(null)
  const [loading, setLoading] = useState(true)
  const [export_, setExport] = useState<'xlsx' | 'pdf' | null>(null)

  useEffect(() => {
    if (!authLoading && !isAdministrateur) router.replace('/dashboard')
  }, [authLoading, isAdministrateur, router])

  const charger = useCallback(async (f: StatFiltres) => {
    setLoading(true)
    try {
      const { data } = await statistiquesApi.get(f)
      setRes(data)
    } catch (err: unknown) {
      const e = err as { response?: { data?: { message?: string } } }
      toast.error(e?.response?.data?.message ?? 'Impossible de charger les statistiques.')
    } finally {
      setLoading(false)
    }
  }, [])

  useEffect(() => { if (isAdministrateur) charger(appliques) }, [charger, appliques, isAdministrateur])

  function maj<K extends keyof StatFiltres>(cle: K, valeur: StatFiltres[K]) {
    setFiltres(f => ({ ...f, [cle]: valeur }))
  }

  async function exporter(format: 'xlsx' | 'pdf') {
    setExport(format)
    try {
      await statistiquesApi.exporter(appliques, format)
      toast.success(format === 'xlsx' ? 'Export Excel téléchargé.' : 'Export PDF téléchargé.')
    } catch {
      toast.error("Échec de l'export.")
    } finally {
      setExport(null)
    }
  }

  if (!isAdministrateur) return null

  const d = res?.data
  const i = d?.indicateurs
  const o = res?.options
  const nbFiltres = Object.values(appliques).filter(v => v !== '' && v !== undefined).length

  return (
    <div>
      {/* En-tête */}
      <div className="flex flex-wrap items-start justify-between gap-3 mb-5">
        <div>
          <h1 className="text-2xl font-bold text-gray-900 flex items-center gap-2">
            <PieChart className="w-6 h-6 text-[#055f2d]" /> Statistiques &amp; BI
          </h1>
          <p className="text-sm text-gray-500 mt-0.5">
            Indicateurs de pilotage {nbFiltres > 0 ? `— ${nbFiltres} filtre${nbFiltres > 1 ? 's' : ''} appliqué${nbFiltres > 1 ? 's' : ''}` : '— tout l’historique'}
            {res && ` · mis à jour à ${new Date(res.genere_le).toLocaleTimeString('fr-FR', { hour: '2-digit', minute: '2-digit' })}`}
          </p>
        </div>
        <div className="flex gap-2">
          <button onClick={() => exporter('xlsx')} disabled={!!export_ || loading} className="btn-secondary">
            {export_ === 'xlsx' ? <Loader2 className="w-4 h-4 animate-spin" /> : <FileSpreadsheet className="w-4 h-4 text-green-700" />} Excel
          </button>
          <button onClick={() => exporter('pdf')} disabled={!!export_ || loading} className="btn-secondary">
            {export_ === 'pdf' ? <Loader2 className="w-4 h-4 animate-spin" /> : <FileText className="w-4 h-4 text-red-700" />} PDF
          </button>
        </div>
      </div>

      {/* Filtres multicritères — une seule rangée au-dessus des graphiques */}
      <form
        className="card mb-6"
        onSubmit={e => { e.preventDefault(); setAppliques(filtres) }}
      >
        <div className="grid grid-cols-2 md:grid-cols-4 xl:grid-cols-8 gap-3">
          <label className="text-xs text-gray-500">Du
            <input type="date" className="input mt-1" value={filtres.date_debut} onChange={e => maj('date_debut', e.target.value)} />
          </label>
          <label className="text-xs text-gray-500">Au
            <input type="date" className="input mt-1" value={filtres.date_fin} onChange={e => maj('date_fin', e.target.value)} />
          </label>
          <label className="text-xs text-gray-500">Service
            <select className="select mt-1 w-full" value={filtres.type_service} onChange={e => maj('type_service', e.target.value as StatFiltres['type_service'])}>
              <option value="">Tous</option>
              {o?.services.map(s => <option key={s.value} value={s.value}>{s.label}</option>)}
            </select>
          </label>
          <label className="text-xs text-gray-500">Statut
            <select className="select mt-1 w-full" value={filtres.statut} onChange={e => maj('statut', e.target.value as StatFiltres['statut'])}>
              <option value="">Tous</option>
              {o?.statuts.map(s => <option key={s.value} value={s.value}>{s.label}</option>)}
            </select>
          </label>
          <label className="text-xs text-gray-500">Guichet
            <select className="select mt-1 w-full" value={filtres.guichet_id} onChange={e => maj('guichet_id', e.target.value ? Number(e.target.value) : '')}>
              <option value="">Tous</option>
              {o?.guichets.map(g => <option key={g.id} value={g.id}>{g.libelle || g.numero}{!g.actif ? ' (inactif)' : ''}</option>)}
            </select>
          </label>
          <label className="text-xs text-gray-500">Agent
            <select className="select mt-1 w-full" value={filtres.agent_id} onChange={e => maj('agent_id', e.target.value ? Number(e.target.value) : '')}>
              <option value="">Tous</option>
              {o?.agents.map(a => <option key={a.id} value={a.id}>{a.nom}</option>)}
            </select>
          </label>
          <label className="text-xs text-gray-500">Catégorie
            <select className="select mt-1 w-full" value={filtres.categorie} onChange={e => maj('categorie', e.target.value as StatFiltres['categorie'])}>
              <option value="">Toutes</option>
              {o?.categories.map(c => <option key={c} value={c}>{c}</option>)}
            </select>
          </label>
          <label className="text-xs text-gray-500">Département
            <select className="select mt-1 w-full" value={filtres.departement} onChange={e => maj('departement', e.target.value)}>
              <option value="">Tous</option>
              {o?.departements.map(dep => <option key={dep} value={dep}>{dep}</option>)}
            </select>
          </label>
        </div>
        <div className="flex justify-end gap-2 mt-3">
          <button type="button" className="btn-secondary" onClick={() => { setFiltres(FILTRES_VIDES); setAppliques(FILTRES_VIDES) }}>
            <RotateCcw className="w-4 h-4" /> Réinitialiser
          </button>
          <button type="submit" className="btn-primary">
            <Filter className="w-4 h-4" /> Appliquer
          </button>
        </div>
      </form>

      {/* Indicateurs clés */}
      <div className="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-4">
        <StatCard label="Dossiers au total" value={i ? n(i.total_dossiers) : '—'} icon={FolderOpen} color="blue" loading={loading && !i} />
        <StatCard label="Dossiers validés" value={i ? n(i.valides) : '—'} icon={CheckCircle} color="green" loading={loading && !i} />
        <StatCard label="Dossiers en attente" value={i ? n(i.en_attente) : '—'} icon={Clock} color="amber" loading={loading && !i} />
        <StatCard label="Dossiers rejetés" value={i ? n(i.rejetes) : '—'} icon={XCircle} color="red" loading={loading && !i} />
      </div>
      <div className="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-4">
        <StatCard label="Provisoires non retirés" value={i ? n(i.provisoires_non_retires) : '—'} icon={PackageOpen} color="purple" loading={loading && !i} />
        <StatCard label="Définitifs non retirés" value={i ? n(i.definitifs_non_retires) : '—'} icon={PackageX} color="purple" loading={loading && !i} />
        <StatCard label="Doublons détectés" value={i ? n(i.doublons_detectes) : '—'} icon={Copy} color="amber" loading={loading && !i} />
        <StatCard label="Délai moyen de décision" value={i ? heures(i.delai_moyen_validation_h) : '—'} icon={Timer} color="gray" loading={loading && !i} />
      </div>
      {i && (
        <p className="text-xs text-gray-500 mb-6">
          Délai moyen décision → remise définitive : <strong className="text-gray-800">{heures(i.delai_moyen_remise_h)}</strong>
          {' · '}délai moyen total soumission → remise définitive : <strong className="text-gray-800">{heures(i.delai_moyen_global_h)}</strong>
        </p>
      )}

      <div className={loading ? 'opacity-60 transition-opacity' : 'transition-opacity'}>
        {/* Évolutions */}
        <div className="grid grid-cols-1 xl:grid-cols-3 gap-5 mb-5">
          <section className="card xl:col-span-2">
            <h2 className="font-semibold text-gray-900 mb-1">Évolution mensuelle</h2>
            <p className="text-xs text-gray-500 mb-4">Dossiers soumis par mois, par statut</p>
            <ColonnesEmpilees
              titre="Évolution mensuelle des dossiers par statut"
              series={SERIES_STATUT}
              colonnes={(d?.evolution_mensuelle ?? []).map(p => {
                const [a, m] = p.periode.split('-')
                return { periode: p.periode, libelle: `${MOIS[Number(m) - 1]} ${a.slice(2)}`, valeurs: { valides: p.valides, en_attente: p.en_attente, rejetes: p.rejetes } }
              })}
            />
          </section>
          <section className="card">
            <h2 className="font-semibold text-gray-900 mb-1">Évolution annuelle</h2>
            <p className="text-xs text-gray-500 mb-4">Dossiers soumis par année</p>
            <ColonnesEmpilees
              titre="Évolution annuelle des dossiers par statut"
              series={SERIES_STATUT}
              colonnes={(d?.evolution_annuelle ?? []).map(p => ({
                periode: p.periode, libelle: p.periode, valeurs: { valides: p.valides, en_attente: p.en_attente, rejetes: p.rejetes },
              }))}
            />
          </section>
        </div>

        {/* Répartitions */}
        <div className="grid grid-cols-1 lg:grid-cols-3 gap-5 mb-5">
          <section className="card">
            <h2 className="font-semibold text-gray-900 mb-3">Par service</h2>
            <BarresHorizontales items={(d?.par_service ?? []).map(s => ({
              cle: s.type_service, libelle: s.libelle, valeur: s.total,
              detail: `${n(s.valides)} validés · ${n(s.en_attente)} en attente · ${n(s.rejetes)} rejetés · décision en ${heures(s.delai_validation_h)}`,
            }))} />
          </section>
          <section className="card">
            <h2 className="font-semibold text-gray-900 mb-3">Par catégorie de permis</h2>
            <BarresHorizontales items={(d?.par_categorie ?? []).map(c => ({
              cle: c.categorie, libelle: `${c.categorie} — ${c.description}`, valeur: c.total,
            }))} />
          </section>
          <section className="card">
            <h2 className="font-semibold text-gray-900 mb-3">Par département</h2>
            <BarresHorizontales items={(d?.par_departement ?? []).map(dp => ({
              cle: dp.departement, libelle: dp.departement, valeur: dp.total,
            }))} max={10} />
          </section>
        </div>

        {/* Performances */}
        <section className="card mb-5 p-0 overflow-hidden">
          <div className="px-5 pt-5 pb-3">
            <h2 className="font-semibold text-gray-900">Performances par guichet</h2>
          </div>
          <div className="overflow-x-auto">
            <table className="w-full text-sm">
              <thead className="bg-gray-50 text-xs text-gray-500">
                <tr>
                  <th className="px-5 py-2 text-left font-medium">Guichet</th>
                  <th className="px-3 py-2 text-right font-medium">Total</th>
                  <th className="px-3 py-2 text-right font-medium">Validés</th>
                  <th className="px-3 py-2 text-right font-medium">En attente</th>
                  <th className="px-3 py-2 text-right font-medium">Rejetés</th>
                  <th className="px-3 py-2 text-right font-medium">Remis (déf.)</th>
                  <th className="px-5 py-2 text-right font-medium">Délai décision</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-gray-50">
                {(d?.par_guichet ?? []).length === 0 && (
                  <tr><td colSpan={7} className="px-5 py-6 text-center text-gray-400">Aucune donnée</td></tr>
                )}
                {d?.par_guichet.map(g => (
                  <tr key={g.guichet_id} className="hover:bg-gray-50">
                    <td className="px-5 py-2 font-medium text-gray-900">{g.libelle} <span className="text-xs text-gray-400 font-mono">{g.numero}</span></td>
                    <td className="px-3 py-2 text-right tabular-nums font-semibold">{n(g.total)}</td>
                    <td className="px-3 py-2 text-right tabular-nums">{n(g.valides)}</td>
                    <td className="px-3 py-2 text-right tabular-nums">{n(g.en_attente)}</td>
                    <td className="px-3 py-2 text-right tabular-nums">{n(g.rejetes)}</td>
                    <td className="px-3 py-2 text-right tabular-nums">{n(g.remis_definitif)}</td>
                    <td className="px-5 py-2 text-right tabular-nums text-gray-600">{heures(g.delai_validation_h)}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        </section>

        <section className="card mb-5 p-0 overflow-hidden">
          <div className="px-5 pt-5 pb-3">
            <h2 className="font-semibold text-gray-900">Performances par agent</h2>
            <p className="text-xs text-gray-500">Dossiers créés, décisions rendues et remises effectuées sur le périmètre filtré</p>
          </div>
          <div className="overflow-x-auto">
            <table className="w-full text-sm">
              <thead className="bg-gray-50 text-xs text-gray-500">
                <tr>
                  <th className="px-5 py-2 text-left font-medium">Agent</th>
                  <th className="px-3 py-2 text-left font-medium">Rôle</th>
                  <th className="px-3 py-2 text-right font-medium">Créés</th>
                  <th className="px-3 py-2 text-right font-medium">Décisions</th>
                  <th className="px-3 py-2 text-right font-medium">Validations</th>
                  <th className="px-3 py-2 text-right font-medium">Rejets</th>
                  <th className="px-3 py-2 text-right font-medium">Délai décision</th>
                  <th className="px-3 py-2 text-right font-medium">Remises prov.</th>
                  <th className="px-5 py-2 text-right font-medium">Remises déf.</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-gray-50">
                {(d?.par_agent ?? []).length === 0 && (
                  <tr><td colSpan={9} className="px-5 py-6 text-center text-gray-400">Aucune donnée</td></tr>
                )}
                {d?.par_agent.map(a => (
                  <tr key={a.utilisateur_id} className="hover:bg-gray-50">
                    <td className="px-5 py-2 font-medium text-gray-900">{a.nom}{a.guichet && <span className="block text-xs text-gray-400 font-normal">{libelleGuichet(a.guichet)}</span>}</td>
                    <td className="px-3 py-2 text-gray-600">{a.role ?? '—'}</td>
                    <td className="px-3 py-2 text-right tabular-nums">{n(a.dossiers_crees)}</td>
                    <td className="px-3 py-2 text-right tabular-nums">{n(a.decisions)}</td>
                    <td className="px-3 py-2 text-right tabular-nums">{n(a.validations)}</td>
                    <td className="px-3 py-2 text-right tabular-nums">{n(a.rejets)}</td>
                    <td className="px-3 py-2 text-right tabular-nums text-gray-600">{heures(a.delai_moyen_h)}</td>
                    <td className="px-3 py-2 text-right tabular-nums">{n(a.remises_provisoires)}</td>
                    <td className="px-5 py-2 text-right tabular-nums">{n(a.remises_definitives)}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        </section>

        <p className="text-[11px] text-gray-400">
          Définitions — « Titre provisoire non retiré » : dossier validé sans aucune remise.
          « Titre définitif non retiré » : dossier validé sans remise définitive.
          « Doublon » : dossier de permis dont une catégorie (numéro + catégorie + département) existe déjà dans un dossier antérieur, archivé ou non.
          Les dossiers archivés sont exclus des autres indicateurs.
        </p>
      </div>
    </div>
  )
}
