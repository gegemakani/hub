'use client'

import { Suspense } from 'react'
import { lirePagination } from '@/lib/utils'
import { useEffect, useState } from 'react'
import { useSearchParams } from 'next/navigation'
import api from '@/lib/api'
import type { Dossier } from '@/types'

const TYPE_LABELS: Record<string, string> = {
  carte_grise_nouvelle:  'CG Nouvelle',
  carte_grise_duplicata: 'CG Duplicata',
  permis_nouveau:        'Permis Nouveau',
  permis_duplicata:      'Permis Duplicata',
}

function fmt(iso?: string | null) {
  if (!iso) return '—'
  return new Date(iso).toLocaleDateString('fr-FR')
}

function sortieLabel(d: Dossier): string {
  if (d.remise_definitive)  return 'Définitive'
  if (d.remise_provisoire)  return 'Provisoire'
  return 'Aucune'
}

function statutLabel(s: string) {
  if (s === 'en_attente') return 'En attente'
  if (s === 'valide')     return 'Validé'
  if (s === 'rejete')     return 'Rejeté'
  return s
}

export default function RapportImprimerPage() {
  return (
    <Suspense fallback={<div style={{ padding: 40, textAlign: 'center', fontFamily: 'Arial', fontSize: 14 }}>Chargement…</div>}>
      <RapportImprimer />
    </Suspense>
  )
}

function RapportImprimer() {
  const params = useSearchParams()
  const [dossiers, setDossiers] = useState<Dossier[]>([])
  const [loading,  setLoading]  = useState(true)

  const dateDebut   = params.get('date_debut')   ?? ''
  const dateFin     = params.get('date_fin')     ?? ''
  const typeService = params.get('type_service') ?? ''
  const statut      = params.get('statut')       ?? ''
  const typeSortie  = params.get('sortie')       ?? ''
  const search      = params.get('search')       ?? ''
  const sortCol     = params.get('sort_col')     ?? 'date_soumission'
  const sortDir     = params.get('sort_dir')     ?? 'desc'

  useEffect(() => {
    const p: Record<string, string> = { per_page: '100', sort_by: 'date_soumission', sort_dir: 'desc' }
    if (dateDebut)   p.date_debut   = dateDebut
    if (dateFin)     p.date_fin     = dateFin
    if (typeService) p.type_service = typeService
    if (statut)      p.statut       = statut
    if (search)      p.search       = search

    ;(async () => {
      try {
        const first = await api.get('/api/dossiers', { params: { ...p, page: '1' } })
        const lastPage: number = lirePagination(first.data).lastPage
        let all: Dossier[] = first.data.data ?? []

        if (lastPage > 1) {
          const pages = await Promise.all(
            Array.from({ length: lastPage - 1 }, (_, i) =>
              api.get('/api/dossiers', { params: { ...p, page: String(i + 2) } })
            )
          )
          pages.forEach(r => { all = all.concat(r.data.data ?? []) })
        }

        // Filtre sortie côté client
        if (typeSortie === 'aucune')     all = all.filter(d => !d.remise_provisoire && !d.remise_definitive)
        if (typeSortie === 'provisoire') all = all.filter(d => !!d.remise_provisoire && !d.remise_definitive)
        if (typeSortie === 'definitif')  all = all.filter(d => !!d.remise_definitive)

        // Tri
        all.sort((a, b) => {
          let va = '', vb = ''
          if (sortCol === 'date_soumission') { va = a.date_soumission ?? ''; vb = b.date_soumission ?? '' }
          if (sortCol === 'nom') { va = `${a.usager?.nom ?? ''}${a.usager?.prenom ?? ''}`; vb = `${b.usager?.nom ?? ''}${b.usager?.prenom ?? ''}` }
          if (sortCol === 'type_service') { va = a.type_service; vb = b.type_service }
          if (sortCol === 'statut')       { va = a.statut; vb = b.statut }
          if (sortCol === 'sortie') {
            const sv = (d: Dossier) => d.remise_definitive ? '2' : d.remise_provisoire ? '1' : '0'
            va = sv(a); vb = sv(b)
          }
          const cmp = va.localeCompare(vb, 'fr')
          return sortDir === 'asc' ? cmp : -cmp
        })

        setDossiers(all)
      } finally {
        setLoading(false)
      }
    })()
  }, []) // eslint-disable-line

  // Résumé des filtres actifs
  const filtreTexte = [
    dateDebut && `Du ${fmt(dateDebut)}`,
    dateFin   && `au ${fmt(dateFin)}`,
    typeService && TYPE_LABELS[typeService],
    statut && statutLabel(statut),
    typeSortie && ({ aucune: 'Sans sortie', provisoire: 'Sortie provisoire', definitif: 'Sortie définitive' }[typeSortie]),
    search && `"${search}"`,
  ].filter(Boolean).join(' · ')

  // Compteurs
  const nbProvisoire = dossiers.filter(d => !!d.remise_provisoire && !d.remise_definitive).length
  const nbDefinitif  = dossiers.filter(d => !!d.remise_definitive).length
  const nbAucune     = dossiers.filter(d => !d.remise_provisoire && !d.remise_definitive).length
  const nbValides    = dossiers.filter(d => d.statut === 'valide').length
  const nbAttente    = dossiers.filter(d => d.statut === 'en_attente').length
  const nbRejetes    = dossiers.filter(d => d.statut === 'rejete').length

  if (loading) return (
    <div style={{ padding: 40, textAlign: 'center', fontFamily: 'Arial', fontSize: 14 }}>
      Chargement du rapport…
    </div>
  )

  return (
    <>
      <style>{`
        @page { size: A4 landscape; margin: 12mm 14mm; }
        @media print { .no-print { display: none !important; } }
        @media screen {
          body { background: #f3f4f6; font-family: Arial, sans-serif; }
          .page { background: #fff; max-width: 277mm; margin: 0 auto; padding: 12mm 14mm; box-shadow: 0 2px 16px rgba(0,0,0,.15); }
        }
        table { border-collapse: collapse; width: 100%; }
        th, td { border: 1px solid #d1d5db; padding: 4px 7px; font-size: 9pt; text-align: left; }
        th { background: #f9fafb; font-weight: bold; font-size: 8pt; text-transform: uppercase; color: #374151; }
        tr:nth-child(even) td { background: #f9fafb; }
      `}</style>

      {/* Toolbar */}
      <div className="no-print" style={{
        background: '#111827', padding: '8px 16px',
        display: 'flex', gap: 8, alignItems: 'center', fontFamily: 'Arial',
        position: 'sticky', top: 0, zIndex: 50,
      }}>
        <button onClick={() => window.close()} style={btnS('#374151', '#d1d5db')}>← Fermer</button>
        <button onClick={() => window.print()} style={btnS('#fff', '#111')}>🖨 Imprimer</button>
        <span style={{ color: '#6b7280', fontSize: 11, marginLeft: 4, fontFamily: 'monospace' }}>
          {dossiers.length} dossier{dossiers.length !== 1 ? 's' : ''}
        </span>
      </div>

      <div className="page">
        {/* En-tête */}
        <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'flex-start', marginBottom: 8 }}>
          <div>
            <div style={{ fontSize: '13pt', fontWeight: 'bold', marginBottom: 2 }}>
              RAPPORT D'ACTIVITÉ — DGTT
            </div>
            <div style={{ fontSize: '9pt', color: '#6b7280' }}>
              Généré le {new Date().toLocaleDateString('fr-FR', { day: '2-digit', month: 'long', year: 'numeric' })}
              {filtreTexte && ` · ${filtreTexte}`}
            </div>
          </div>
          <div style={{ textAlign: 'right', fontSize: '9pt', color: '#374151' }}>
            <strong>{dossiers.length}</strong> dossier{dossiers.length !== 1 ? 's' : ''}
          </div>
        </div>

        {/* Statistiques */}
        <div style={{ display: 'flex', gap: 8, marginBottom: 10, flexWrap: 'wrap' }}>
          {[
            { label: 'Validés',          val: nbValides,    color: '#065f46', bg: '#ecfdf5' },
            { label: 'En attente',       val: nbAttente,    color: '#92400e', bg: '#fffbeb' },
            { label: 'Rejetés',          val: nbRejetes,    color: '#991b1b', bg: '#fef2f2' },
            { label: 'Sortie définitive',val: nbDefinitif,  color: '#1e3a5f', bg: '#eff6ff' },
            { label: 'Sortie provisoire',val: nbProvisoire, color: '#78350f', bg: '#fef3c7' },
            { label: 'Sans sortie',      val: nbAucune,     color: '#374151', bg: '#f9fafb' },
          ].map(s => (
            <div key={s.label} style={{
              border: `1px solid ${s.color}30`, background: s.bg,
              borderRadius: 6, padding: '5px 10px', minWidth: 90,
            }}>
              <div style={{ fontSize: '14pt', fontWeight: 'bold', color: s.color }}>{s.val}</div>
              <div style={{ fontSize: '7.5pt', color: s.color }}>{s.label}</div>
            </div>
          ))}
        </div>

        {/* Tableau */}
        <table>
          <thead>
            <tr>
              <th style={{ width: 28 }}>#</th>
              <th style={{ width: 68 }}>Date</th>
              <th style={{ width: 85 }}>N° Dossier</th>
              <th>Nom</th>
              <th>Prénom</th>
              <th style={{ width: 90 }}>Service</th>
              <th style={{ width: 62 }}>Statut</th>
              <th style={{ width: 72 }}>Sortie</th>
              <th style={{ width: 68 }}>Date sortie</th>
            </tr>
          </thead>
          <tbody>
            {dossiers.map((d, i) => {
              const dateSortie = d.remise_definitive?.date_remise ?? d.remise_provisoire?.date_remise
              return (
                <tr key={d.id}>
                  <td style={{ color: '#9ca3af', textAlign: 'center' }}>{i + 1}</td>
                  <td style={{ fontFamily: 'monospace', fontSize: '8.5pt' }}>{fmt(d.date_soumission)}</td>
                  <td style={{ fontFamily: 'monospace', fontSize: '8.5pt', fontWeight: 'bold', color: '#055f2d' }}>{d.numero_dossier}</td>
                  <td style={{ fontWeight: 'bold' }}>{d.usager?.nom?.toUpperCase() ?? '—'}</td>
                  <td>{d.usager?.prenom ?? '—'}</td>
                  <td style={{ fontSize: '8pt' }}>{TYPE_LABELS[d.type_service] ?? d.type_service_label}</td>
                  <td style={{ fontSize: '8pt' }}>{statutLabel(d.statut)}</td>
                  <td style={{ fontSize: '8pt', fontWeight: 'bold' }}>{sortieLabel(d)}</td>
                  <td style={{ fontFamily: 'monospace', fontSize: '8.5pt' }}>{fmt(dateSortie)}</td>
                </tr>
              )
            })}
          </tbody>
        </table>

        <div style={{ marginTop: 10, fontSize: '8pt', color: '#9ca3af', textAlign: 'right' }}>
          DGTT — Direction Générale des Transports Terrestres · Confidentiel
        </div>
      </div>
    </>
  )
}

function btnS(bg: string, color: string): React.CSSProperties {
  return {
    padding: '5px 14px', cursor: 'pointer', borderRadius: 4,
    border: '1px solid #4b5563', background: bg, color,
    fontWeight: 'bold', fontSize: 12, fontFamily: 'Arial',
  }
}
