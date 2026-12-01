'use client'

import { useEffect, useRef, useState } from 'react'

export default function CalibratePage() {
  const canvasRef  = useRef<HTMLCanvasElement>(null)
  const [pdf, setPdf]       = useState<'CG' | 'PC'>('CG')
  const [scale, setScale]   = useState(1.5)
  const [clicks, setClicks] = useState<Array<{ label: string; x: number; y: number; xPct: number; yPct: number }>>([])
  const [size, setSize]     = useState<{ w: number; h: number } | null>(null)

  useEffect(() => {
    const canvas = canvasRef.current
    if (!canvas) return

    let renderTask: any = null
    let cancelled = false

    import('pdfjs-dist').then(pdfjsLib => {
      if (cancelled) return
      pdfjsLib.GlobalWorkerOptions.workerSrc = '/pdf.worker.min.mjs'

      pdfjsLib.getDocument({ url: `/templates/${pdf}.pdf` }).promise.then(doc => {
        if (cancelled) return
        doc.getPage(1).then(page => {
          if (cancelled) return
          const vp = page.getViewport({ scale })
          canvas.width  = vp.width
          canvas.height = vp.height
          setSize({ w: vp.width, h: vp.height })
          const ctx = canvas.getContext('2d')!
          renderTask = page.render({ canvas, canvasContext: ctx, viewport: vp })
        })
      })
    })

    return () => {
      cancelled = true
      renderTask?.cancel()
    }
  }, [pdf, scale])

  const handleClick = (e: React.MouseEvent<HTMLCanvasElement>) => {
    if (!size) return
    const rect = canvasRef.current!.getBoundingClientRect()
    const x = e.clientX - rect.left
    const y = e.clientY - rect.top
    const xPct = +(x / size.w * 100).toFixed(2)
    const yPct = +(y / size.h * 100).toFixed(2)
    const label = prompt('Nom du champ (ex: nom, prenom, date_naissance) :') ?? `champ_${clicks.length + 1}`
    setClicks(c => [...c, { label, x: +x.toFixed(1), y: +y.toFixed(1), xPct, yPct }])
  }

  const copyJSON = () => {
    navigator.clipboard.writeText(JSON.stringify(clicks, null, 2)).then(() => alert('JSON copié !'))
  }

  return (
    <div style={{ fontFamily: 'monospace', background: '#111', minHeight: '100vh', padding: 16 }}>
      {/* Toolbar */}
      <div style={{ display: 'flex', gap: 10, marginBottom: 12, alignItems: 'center', flexWrap: 'wrap' }}>
        <span style={{ color: '#fff', fontWeight: 'bold' }}>CALIBRATION PDF</span>
        {(['CG', 'PC'] as const).map(t => (
          <button key={t} onClick={() => { setPdf(t); setClicks([]) }}
            style={{ padding: '4px 12px', background: pdf === t ? '#3b82f6' : '#374151', color: '#fff', border: 'none', borderRadius: 4, cursor: 'pointer' }}>
            {t}
          </button>
        ))}
        <select value={scale} onChange={e => setScale(+e.target.value)}
          style={{ padding: '4px 8px', background: '#374151', color: '#fff', border: 'none', borderRadius: 4 }}>
          {[1, 1.5, 2].map(s => <option key={s} value={s}>Zoom {s}x</option>)}
        </select>
        <button onClick={() => setClicks([])}
          style={{ padding: '4px 10px', background: '#7f1d1d', color: '#fff', border: 'none', borderRadius: 4, cursor: 'pointer' }}>
          Effacer
        </button>
        <button onClick={copyJSON}
          style={{ padding: '4px 10px', background: '#065f46', color: '#fff', border: 'none', borderRadius: 4, cursor: 'pointer' }}>
          Copier JSON
        </button>
        <span style={{ color: '#9ca3af', fontSize: 12 }}>
          {size ? `${size.w}×${size.h}px` : 'Chargement...'}
        </span>
      </div>

      <div style={{ display: 'flex', gap: 16, alignItems: 'flex-start' }}>
        {/* Canvas PDF */}
        <div style={{ position: 'relative', flexShrink: 0 }}>
          <canvas ref={canvasRef} onClick={handleClick}
            style={{ cursor: 'crosshair', display: 'block', border: '2px solid #3b82f6' }} />
          {/* Points rouges sur les clics */}
          {size && clicks.map((c, i) => (
            <div key={i} style={{
              position: 'absolute',
              left: c.x - 5, top: c.y - 5,
              width: 10, height: 10,
              borderRadius: '50%', background: '#ef4444',
              pointerEvents: 'none',
            }}>
              <span style={{
                position: 'absolute', left: 14, top: -4,
                fontSize: 10, color: '#ef4444', whiteSpace: 'nowrap',
                background: 'rgba(0,0,0,.7)', padding: '1px 4px', borderRadius: 2,
              }}>{c.label}</span>
            </div>
          ))}
        </div>

        {/* Tableau des coordonnées */}
        <div style={{ color: '#fff', fontSize: 12, flex: 1, minWidth: 300 }}>
          <div style={{ marginBottom: 8, color: '#9ca3af' }}>
            → Clique sur chaque ligne du formulaire, donne un nom au champ
          </div>
          <table style={{ borderCollapse: 'collapse', width: '100%' }}>
            <thead>
              <tr>
                {['#', 'label', 'x', 'y', 'x%', 'y%'].map(h => (
                  <th key={h} style={{ padding: '4px 8px', background: '#1f2937', textAlign: 'left', border: '1px solid #374151' }}>{h}</th>
                ))}
              </tr>
            </thead>
            <tbody>
              {clicks.map((c, i) => (
                <tr key={i}>
                  <td style={td}>{i + 1}</td>
                  <td style={{ ...td, color: '#60a5fa' }}>{c.label}</td>
                  <td style={td}>{c.x}</td>
                  <td style={td}>{c.y}</td>
                  <td style={{ ...td, color: '#34d399' }}>{c.xPct}%</td>
                  <td style={{ ...td, color: '#34d399' }}>{c.yPct}%</td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      </div>
    </div>
  )
}

const td: React.CSSProperties = {
  padding: '3px 8px', border: '1px solid #374151',
}
