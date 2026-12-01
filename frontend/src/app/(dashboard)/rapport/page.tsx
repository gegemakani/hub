'use client'

import { useState, useEffect, useCallback } from 'react'
import { useRouter } from 'next/navigation'
import { useAuth } from '@/hooks/useAuth'
import api from '@/lib/api'
import { BarChart3, Printer, Search, X, ChevronUp, ChevronDown } from 'lucide-react'
import { cn, lirePagination } from '@/lib/utils'
import type { Dossier } from '@/types'

const TYPE_LABELS: Record<string, string> = {
  carte_grise_nouvelle:  'CG Nouvelle',
  carte_grise_duplicata: 'CG Duplicata',
  permis_nouveau:        'Permis Nouveau',
  permis_duplicata:      'Permis Duplicata',
}

const SORTIE_OPTIONS = [
  { value: '',           label: 'Toutes les sorties' },
  { value: 'aucune',     label: 'Sans sortie' },
  { value: 'provisoire', label: 'Sortie provisoire' },
  { value: 'definitif',  label: 'Sortie définitive' },
]

type SortCol = 'date_soumission' | 'nom' | 'type_service' | 'statut' | 'sortie'
type SortDir = 'asc' | 'desc'

function fmt(iso?: string | null) {
  if (!iso) return '—'
  return new Date(iso).toLocaleDateString('fr-FR')
}

function SortIcon({ col, active, dir }: { col: string; active: boolean; dir: SortDir }) {
  if (!active) return <ChevronUp className="w-3 h-3 opacity-20" />
  return dir === 'asc'
    ? <ChevronUp className="w-3 h-3 text-[#055f2d]" />
    : <ChevronDown className="w-3 h-3 text-[#055f2d]" />
}

export default function RapportPage() {
  const { user, peutConsulterRapports } = useAuth()
  const router   = useRouter()

  // Filtres
  const [dateDebut,    setDateDebut]    = useState('')
  const [dateFin,      setDateFin]      = useState('')
  const [typeService,  setTypeService]  = useState('')
  const [statut,       setStatut]       = useState('')
  const [typeSortie,   setTypeSortie]   = useState('')
  const [search,       setSearch]       = useState('')

  // Tri
  const [sortCol, setSortCol] = useState<SortCol>('date_soumission')
  const [sortDir, setSortDir] = useState<SortDir>('desc')

  // Données
  const [dossiers, setDossiers] = useState<Dossier[]>([])
  const [loading,  setLoading]  = useState(false)
  const [total,    setTotal]    = useState(0)

  // Redirection si ni superviseur ni administrateur
  useEffect(() => {
    if (user && !peutConsulterRapports) router.replace('/dashboard')
  }, [user, peutConsulterRapports, router])

  const fetchData = useCallback(async () => {
    setLoading(true)
    try {
      const base: Record<string, string> = {
        per_page: '100',
        sort_by:  'date_soumission',
        sort_dir: 'desc',
      }
      if (dateDebut)   base.date_debut   = dateDebut
      if (dateFin)     base.date_fin     = dateFin
      if (typeService) base.type_service = typeService
      if (statut)      base.statut       = statut
      if (search)      base.search       = search

      // Première page
      const first = await api.get('/api/dossiers', { params: { ...base, page: '1' } })
      const lastPage: number = lirePagination(first.data).lastPage
      let all: Dossier[] = first.data.data ?? []

      // Pages suivantes en parallèle
      if (lastPage > 1) {
        const pages = await Promise.all(
          Array.from({ length: lastPage - 1 }, (_, i) =>
            api.get('/api/dossiers', { params: { ...base, page: String(i + 2) } })
          )
        )
        pages.forEach(r => { all = all.concat(r.data.data ?? []) })
      }

      setDossiers(all)
      setTotal(lirePagination(first.data).total || all.length)
    } finally {
      setLoading(false)
    }
  }, [dateDebut, dateFin, typeService, statut, search])

  useEffect(() => { fetchData() }, [fetchData])

  function toggleSort(col: SortCol) {
    if (sortCol === col) setSortDir(d => d === 'asc' ? 'desc' : 'asc')
    else { setSortCol(col); setSortDir('asc') }
  }

  // Filtrage sortie côté client (car l'API ne supporte pas ce filtre)
  const filtered = dossiers.filter(d => {
    if (!typeSortie) return true
    if (typeSortie === 'aucune')     return !d.remise_provisoire && !d.remise_definitive
    if (typeSortie === 'provisoire') return !!d.remise_provisoire && !d.remise_definitive
    if (typeSortie === 'definitif')  return !!d.remise_definitive
    return true
  })

  // Tri côté client
  const sorted = [...filtered].sort((a, b) => {
    let va: string = '', vb: string = ''
    if (sortCol === 'date_soumission') { va = a.date_soumission ?? ''; vb = b.date_soumission ?? '' }
    if (sortCol === 'nom') {
      va = `${a.usager?.nom ?? ''} ${a.usager?.prenom ?? ''}`
      vb = `${b.usager?.nom ?? ''} ${b.usager?.prenom ?? ''}`
    }
    if (sortCol === 'type_service') { va = a.type_service; vb = b.type_service }
    if (sortCol === 'statut')       { va = a.statut; vb = b.statut }
    if (sortCol === 'sortie') {
      const sortieVal = (d: Dossier) =>
        d.remise_definitive ? '2' : d.remise_provisoire ? '1' : '0'
      va = sortieVal(a); vb = sortieVal(b)
    }
    const cmp = va.localeCompare(vb, 'fr')
    return sortDir === 'asc' ? cmp : -cmp
  })

  function buildPrintUrl() {
    const p = new URLSearchParams()
    if (dateDebut)   p.set('date_debut',   dateDebut)
    if (dateFin)     p.set('date_fin',     dateFin)
    if (typeService) p.set('type_service', typeService)
    if (statut)      p.set('statut',       statut)
    if (typeSortie)  p.set('sortie',       typeSortie)
    if (search)      p.set('search',       search)
    p.set('sort_col', sortCol)
    p.set('sort_dir', sortDir)
    return `/rapport/imprimer?${p.toString()}`
  }

  function resetFiltres() {
    setDateDebut(''); setDateFin(''); setTypeService(''); setStatut(''); setTypeSortie(''); setSearch('')
  }

  const thBtn = (col: SortCol, label: string) => (
    <button
      onClick={() => toggleSort(col)}
      className="flex items-center gap-1 text-xs font-medium text-gray-500 uppercase hover:text-gray-800 transition-colors"
    >
      {label}
      <SortIcon col={col} active={sortCol === col} dir={sortDir} />
    </button>
  )

  const sortieLabel = (d: Dossier) => {
    if (d.remise_definitive)  return { label: 'Définitive', color: 'bg-green-100 text-green-800' }
    if (d.remise_provisoire)  return { label: 'Provisoire', color: 'bg-amber-100 text-amber-800' }
    return { label: 'Aucune', color: 'bg-gray-100 text-gray-500' }
  }

  if (!peutConsulterRapports) return null

  return (
    <div>
      {/* Header */}
      <div className="mb-6 flex items-start justify-between gap-4">
        <div>
          <h1 className="text-2xl font-bold text-gray-900 flex items-center gap-2">
            <BarChart3 className="w-6 h-6 text-[#055f2d]" />
            Rapport d'activité
          </h1>
          <p className="text-sm text-gray-500 mt-1">
            {sorted.length} dossier{sorted.length !== 1 ? 's' : ''} · {total} au total
          </p>
        </div>
        <button
          onClick={() => window.open(buildPrintUrl(), '_blank')}
          className="flex items-center gap-2 px-4 py-2 bg-[#055f2d] text-white text-sm font-medium rounded-lg hover:bg-[#044d24] transition-colors"
        >
          <Printer className="w-4 h-4" />
          Imprimer / PDF
        </button>
      </div>

      {/* Filtres */}
      <div className="card mb-5">
        <div className="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-6 gap-3">
          {/* Recherche */}
          <div className="lg:col-span-2 relative">
            <Search className="absolute left-2.5 top-1/2 -translate-y-1/2 w-4 h-4 text-gray-400" />
            <input
              type="text"
              placeholder="Nom, numéro dossier…"
              value={search}
              onChange={e => setSearch(e.target.value)}
              className="input pl-8 w-full"
            />
          </div>

          {/* Date début */}
          <div>
            <label className="block text-xs text-gray-500 mb-1">Du</label>
            <input type="date" value={dateDebut} onChange={e => setDateDebut(e.target.value)} className="input w-full" />
          </div>

          {/* Date fin */}
          <div>
            <label className="block text-xs text-gray-500 mb-1">Au</label>
            <input type="date" value={dateFin} onChange={e => setDateFin(e.target.value)} className="input w-full" />
          </div>

          {/* Type service */}
          <div>
            <label className="block text-xs text-gray-500 mb-1">Service</label>
            <select value={typeService} onChange={e => setTypeService(e.target.value)} className="input w-full">
              <option value="">Tous</option>
              {Object.entries(TYPE_LABELS).map(([v, l]) => (
                <option key={v} value={v}>{l}</option>
              ))}
            </select>
          </div>

          {/* Statut */}
          <div>
            <label className="block text-xs text-gray-500 mb-1">Statut</label>
            <select value={statut} onChange={e => setStatut(e.target.value)} className="input w-full">
              <option value="">Tous</option>
              <option value="en_attente">En attente</option>
              <option value="valide">Validé</option>
              <option value="rejete">Rejeté</option>
            </select>
          </div>

          {/* Sortie */}
          <div className="lg:col-span-2">
            <label className="block text-xs text-gray-500 mb-1">Mention de sortie</label>
            <div className="flex gap-2 flex-wrap">
              {SORTIE_OPTIONS.map(opt => (
                <button
                  key={opt.value}
                  onClick={() => setTypeSortie(opt.value)}
                  className={cn(
                    'px-3 py-1.5 text-xs font-medium rounded-lg border transition-colors',
                    typeSortie === opt.value
                      ? 'bg-[#055f2d] text-white border-[#055f2d]'
                      : 'bg-white text-gray-600 border-gray-200 hover:border-gray-400'
                  )}
                >
                  {opt.label}
                </button>
              ))}
            </div>
          </div>

          {/* Reset */}
          <div className="flex items-end">
            <button onClick={resetFiltres} className="flex items-center gap-1.5 text-xs text-gray-500 hover:text-gray-800 transition-colors">
              <X className="w-3.5 h-3.5" />
              Réinitialiser
            </button>
          </div>
        </div>
      </div>

      {/* Tableau */}
      <div className="card p-0 overflow-hidden">
        {loading ? (
          <div className="flex items-center justify-center h-40">
            <div className="w-6 h-6 border-2 border-[#055f2d] border-t-transparent rounded-full animate-spin" />
          </div>
        ) : sorted.length === 0 ? (
          <div className="text-center py-16 text-gray-400 text-sm">
            Aucun dossier pour ces critères
          </div>
        ) : (
          <div className="overflow-x-auto">
            <table className="w-full text-sm">
              <thead className="bg-gray-50 border-b border-gray-100">
                <tr>
                  <th className="px-4 py-3 text-left">{thBtn('date_soumission', 'Date')}</th>
                  <th className="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">N° Dossier</th>
                  <th className="px-4 py-3 text-left">{thBtn('nom', 'Usager')}</th>
                  <th className="px-4 py-3 text-left">{thBtn('type_service', 'Service')}</th>
                  <th className="px-4 py-3 text-left">{thBtn('statut', 'Statut')}</th>
                  <th className="px-4 py-3 text-left">{thBtn('sortie', 'Sortie')}</th>
                  <th className="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Date sortie</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-gray-50">
                {sorted.map((d, i) => {
                  const sv = sortieLabel(d)
                  const dateSortie = d.remise_definitive?.date_remise ?? d.remise_provisoire?.date_remise
                  return (
                    <tr key={d.id} className={cn('hover:bg-gray-50', i % 2 === 0 ? '' : 'bg-gray-50/50')}>
                      <td className="px-4 py-2.5 text-gray-500 text-xs whitespace-nowrap">{fmt(d.date_soumission)}</td>
                      <td className="px-4 py-2.5 font-mono text-xs font-medium text-[#055f2d]">{d.numero_dossier}</td>
                      <td className="px-4 py-2.5 text-gray-900 font-medium">
                        {d.usager ? (d.usager.nom_complet || d.usager.nom) : '—'}
                      </td>
                      <td className="px-4 py-2.5 text-gray-500 text-xs">{TYPE_LABELS[d.type_service] ?? d.type_service_label}</td>
                      <td className="px-4 py-2.5">
                        <span className={cn('inline-flex px-2 py-0.5 rounded-full text-xs font-medium', {
                          'bg-amber-100 text-amber-800': d.statut === 'en_attente',
                          'bg-green-100 text-green-800': d.statut === 'valide',
                          'bg-red-100 text-red-800':    d.statut === 'rejete',
                        })}>
                          {d.statut === 'en_attente' ? 'En attente' : d.statut === 'valide' ? 'Validé' : 'Rejeté'}
                        </span>
                      </td>
                      <td className="px-4 py-2.5">
                        <span className={cn('inline-flex px-2 py-0.5 rounded-full text-xs font-medium', sv.color)}>
                          {sv.label}
                        </span>
                      </td>
                      <td className="px-4 py-2.5 text-gray-500 text-xs whitespace-nowrap">{fmt(dateSortie)}</td>
                    </tr>
                  )
                })}
              </tbody>
            </table>
          </div>
        )}
      </div>
    </div>
  )
}
