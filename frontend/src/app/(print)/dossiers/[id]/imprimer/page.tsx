'use client'

import { useEffect, useState } from 'react'
import { useParams } from 'next/navigation'
import api from '@/lib/api'
import type { Dossier } from '@/types'

const fmtDate = (v?: string | null) =>
  v ? new Date(v).toLocaleDateString('fr-FR') : ''

const s = (v?: string | number | null) => (v != null ? String(v).toUpperCase() : '')

/* ══════════════════════════════════════════════════════════════════════════
   Remplissage PDF avec pdf-lib
══════════════════════════════════════════════════════════════════════════ */

async function fillCG(dossier: Dossier): Promise<string> {
  const { PDFDocument, StandardFonts, rgb } = await import('pdf-lib')
  const cg = dossier.carteGrise

  const templateBytes = await fetch('/templates/CG.pdf').then(r => r.arrayBuffer())
  const pdfDoc = await PDFDocument.load(templateBytes)
  const page = pdfDoc.getPages()[0]
  const bold = await pdfDoc.embedFont(StandardFonts.HelveticaBold)

  // Coordonnées calibrées (y = distance depuis le bas de la page, en points PDF)
  // Page A4 = 595.28 × 841.89 pt
  const W = 595.28
  const H = 841.89

  // Petite fonction helper : xPct, yPct → coordonnées PDF
  const pt = (xPct: number, yPct: number) => ({
    x: xPct / 100 * W,
    y: (1 - yPct / 100) * H,
  })

  const draw = (
    text: string,
    xPct: number, yPct: number,
    opts: { size?: number } = {}
  ) => {
    if (!text) return
    const { x, y } = pt(xPct, yPct)
    page.drawText(text, {
      x, y,
      size: opts.size ?? 10,
      font: bold,
      color: rgb(0, 0, 0),
    })
  }

  draw(s(dossier.agent?.nom_complet), 27.77, 27.6)
  draw(s(cg?.ancienne_immatriculation), 16.46, 45.41, { size: 16 })
  draw(s(dossier.usager?.nom), 17.02, 52.3)
  draw(s(dossier.usager?.prenom), 17.81, 54.68)
  draw(s(dossier.usager?.profession), 21.39, 56.97)
  draw(s(dossier.usager?.telephone), 65.96, 56.97)
  draw(s(dossier.usager?.adresse), 17.81, 59.51)
  draw(s(cg?.genre), 18.25, 66)
  draw(s(cg?.marque_vehicule), 18.14, 68.46)
  draw(s(cg?.type_vehicule), 56.11, 68.61)
  draw(s(cg?.numero_chassis), 22.62, 70.67)
  draw(s(cg?.source_energie), 68.42, 73.21)
  draw(s(cg?.puissance_admin), 33.26, 75.82)
  draw(s(cg?.places_assises), 68.76, 75.66)
  draw(s(cg?.annee_mise_circulation), 39.42, 80.73)
  draw(new Date().toLocaleDateString('fr-FR'), 77.27, 90.63)

  const bytes = await pdfDoc.save()
  return URL.createObjectURL(new Blob([bytes.buffer as ArrayBuffer], { type: 'application/pdf' }))
}

async function fillPC(dossier: Dossier): Promise<string> {
  const { PDFDocument, StandardFonts, rgb } = await import('pdf-lib')
  const permis = dossier.permis

  const templateBytes = await fetch('/templates/PC.pdf').then(r => r.arrayBuffer())
  const pdfDoc = await PDFDocument.load(templateBytes)
  const page = pdfDoc.getPages()[0]
  const bold = await pdfDoc.embedFont(StandardFonts.HelveticaBold)

  const W = 595.28
  const H = 841.89

  const draw = (
    text: string,
    xPct: number, yPct: number,
    opts: { size?: number } = {}
  ) => {
    if (!text) return
    page.drawText(text, {
      x: xPct / 100 * W,
      y: (1 - yPct / 100) * H,
      size: opts.size ?? 10,
      font: bold,
      color: rgb(0, 0, 0),
    })
  }

  // Identité
  draw(s(dossier.agent?.nom_complet).toUpperCase(), 26.09, 29.18)
  draw(s(dossier.usager?.nom).toUpperCase(), 16.46, 44.86)
  draw(s(dossier.usager?.prenom), 17.81, 47.08)
  draw(fmtDate(dossier.usager?.date_naissance), 17.81, 49.45)
  draw(s(dossier.usager?.lieu_naissance), 57.45, 49.45)
  draw(s(dossier.usager?.nationalite), 18.48, 51.67)
  draw(s(dossier.usager?.telephone), 67.19, 51.91)
  draw(s(dossier.usager?.adresse), 18.48, 54.04)

  // Catégories
  const catMap = Object.fromEntries(
    (permis?.categories ?? []).map(c => [c.categorie.trim(), c])
  )

  const cats: Array<{ key: string; numX: number; numY: number; dateX: number; dateY: number; deptX: number; deptY: number }> = [
    { key: 'A',  numX: 14.56, numY: 67.19, dateX: 48.27, dateY: 66.95, deptX: 71.22, deptY: 66.87 },
    { key: 'A1', numX: 14.56, numY: 69.17, dateX: 48.83, dateY: 69.33, deptX: 71.11, deptY: 69.25 },
    { key: 'B',  numX: 14.45, numY: 71.54, dateX: 49.05, dateY: 71.47, deptX: 71.22, deptY: 71.70 },
    { key: 'C',  numX: 14.45, numY: 73.76, dateX: 48.94, dateY: 73.76, deptX: 71.56, deptY: 74.32 },
    { key: 'D',  numX: 14.67, numY: 76.22, dateX: 49.61, dateY: 76.45, deptX: 71.56, deptY: 76.22 },
    { key: 'E',  numX: 15.01, numY: 78.59, dateX: 49.72, dateY: 78.67, deptX: 72.12, deptY: 78.83 },
    { key: 'F',  numX: 14.89, numY: 80.81, dateX: 50.39, dateY: 81.28, deptX: 72.46, deptY: 80.73 },
    { key: 'G',  numX: 14.67, numY: 82.79, dateX: 50.95, dateY: 82.95, deptX: 72.46, deptY: 82.95 },
  ]

  // Cases à cocher des catégories (coordonnées calibrées exactes)
  const checkboxes: Array<{ label: string; xPct: number; yPct: number; wPct: number; hPct: number }> = [
    { label: 'A1', xPct: 35.41, yPct: 62.74, wPct: 7.26, hPct: 2.61 },
    { label: 'A', xPct: 42.6, yPct: 62.79, wPct: 7.19, hPct: 2.61 },
    { label: 'B', xPct: 49.72, yPct: 62.74, wPct: 7.32, hPct: 2.71 },
    { label: 'C', xPct: 56.91, yPct: 62.74, wPct: 7.19, hPct: 2.71 },
    { label: 'D', xPct: 64.1, yPct: 62.79, wPct: 7.12, hPct: 2.61 },
    { label: 'E', xPct: 71.29, yPct: 62.79, wPct: 7.19, hPct: 2.66 },
    { label: 'F', xPct: 78.35, yPct: 62.74, wPct: 7.26, hPct: 2.71 },
    { label: 'G', xPct: 85.34, yPct: 62.74, wPct: 7.39, hPct: 2.71 },
  ]

  const redColor = rgb(1, 0, 0)

  // Dessiner les bordures rouges autour des cases sélectionnées
  for (const checkbox of checkboxes) {
    if (catMap[checkbox.label]) {
      page.drawRectangle({
        x: (checkbox.xPct / 100) * W,
        y: (1 - (checkbox.yPct + checkbox.hPct) / 100) * H,
        width: (checkbox.wPct / 100) * W,
        height: (checkbox.hPct / 100) * H,
        borderColor: redColor,
        borderWidth: 2,
      })
    }
  }

  for (const row of cats) {
    const c = catMap[row.key]
    if (!c) continue
    draw(s(c.numero_permis),        row.numX,  row.numY)
    draw(fmtDate(c.date_obtention), row.dateX, row.dateY)
    draw(s(c.departement),          row.deptX, row.deptY)
  }

  // Bas de page
  draw(s(permis?.codification),                        21.28, 86.27)
  draw(new Date().toLocaleDateString('fr-FR'),         77.05, 91.97)

  const bytes = await pdfDoc.save()
  return URL.createObjectURL(new Blob([bytes.buffer as ArrayBuffer], { type: 'application/pdf' }))
}

/* ══════════════════════════════════════════════════════════════════════════
   Page principale
══════════════════════════════════════════════════════════════════════════ */
export default function ImprimerDossierPage() {
  const { id } = useParams()
  const [dossier, setDossier] = useState<Dossier | null>(null)
  const [pdfUrl, setPdfUrl] = useState<string | null>(null)
  const [error, setError] = useState(false)

  // 1. Charger le dossier
  useEffect(() => {
    api.get(`/api/dossiers/${id}`)
      .then(({ data }) => setDossier(data.data ?? data))
      .catch(() => setError(true))
  }, [id])

  // 2. Générer le PDF rempli
  useEffect(() => {
    if (!dossier) return
    const fill = dossier.est_carte_grise ? fillCG : fillPC
    fill(dossier)
      .then(url => setPdfUrl(url))
      .catch(err => {
        console.error('Erreur PDF:', err)
        setError(true)
      })
  }, [dossier])

  if (error) return (
    <div style={{ padding: 40, textAlign: 'center', fontFamily: 'Arial', fontSize: 14 }}>
      Erreur lors de la génération du document.
    </div>
  )

  if (!pdfUrl) return (
    <div style={{ padding: 40, textAlign: 'center', fontFamily: 'Arial', fontSize: 14 }}>
      {dossier ? 'Génération du document…' : 'Chargement…'}
    </div>
  )

  return (
    <div style={{ display: 'flex', flexDirection: 'column', height: '100vh' }}>
      {/* Barre */}
      <div style={{
        background: '#111827', padding: '8px 16px',
        display: 'flex', gap: 8, alignItems: 'center',
        flexShrink: 0, fontFamily: 'Arial',
      }}>
        <button onClick={() => window.close()} style={btn('#374151', '#d1d5db')}>
          ← Fermer
        </button>
        <button onClick={() => {
          const iframe = document.getElementById('pdf-frame') as HTMLIFrameElement
          iframe?.contentWindow?.print()
        }} style={btn('#fff', '#111')}>
          🖨 Imprimer
        </button>
        <a href={pdfUrl} download={`${dossier?.numero_dossier}.pdf`}
          style={{ ...btn('#1d4ed8', '#fff'), textDecoration: 'none', display: 'inline-flex', alignItems: 'center' }}>
          ⬇ Télécharger
        </a>
        <span style={{ color: '#6b7280', fontSize: 11, marginLeft: 4, fontFamily: 'monospace' }}>
          {dossier?.numero_dossier} — {dossier?.type_service_label}
        </span>
      </div>

      {/* Iframe PDF */}
      <iframe
        id="pdf-frame"
        src={pdfUrl}
        style={{ flex: 1, border: 'none', width: '100%' }}
      />
    </div>
  )
}

function btn(bg: string, color: string): React.CSSProperties {
  return {
    padding: '5px 14px', cursor: 'pointer', borderRadius: 4,
    border: '1px solid #4b5563', background: bg, color,
    fontWeight: 'bold', fontSize: 12, fontFamily: 'Arial',
  }
}
