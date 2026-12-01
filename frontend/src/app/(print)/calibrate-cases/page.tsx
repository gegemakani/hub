'use client'

import { useEffect, useRef, useState } from 'react'

interface CaseBox {
  label: string
  x: number
  y: number
  width: number
  height: number
  xPct: number
  yPct: number
  wPct: number
  hPct: number
}

export default function CalibrateBoxesPage() {
  const canvasRef = useRef<HTMLCanvasElement>(null)
  const [zoom, setZoom] = useState(1.5)
  const [boxes, setBoxes] = useState<CaseBox[]>([])
  const [size, setSize] = useState<{ w: number; h: number } | null>(null)
  const [drawing, setDrawing] = useState<{ startX: number; startY: number; currentX: number; currentY: number } | null>(null)
  const [draggingBox, setDraggingBox] = useState<number | null>(null)
  const [draggingHandle, setDraggingHandle] = useState<'tl' | 'br' | null>(null)
  const [pdfPage, setPdfPage] = useState<any>(null)

  // Charger le PDF
  useEffect(() => {
    const canvas = canvasRef.current
    if (!canvas) return

    let cancelled = false

    import('pdfjs-dist').then(pdfjsLib => {
      if (cancelled) return
      pdfjsLib.GlobalWorkerOptions.workerSrc = '/pdf.worker.min.mjs'

      pdfjsLib.getDocument({ url: '/templates/PC.pdf' }).promise.then(doc => {
        if (cancelled) return
        doc.getPage(1).then(page => {
          if (cancelled) return
          setPdfPage(page)
          renderPDF(page, canvas, zoom)
        })
      })
    })

    return () => {
      cancelled = true
    }
  }, [])

  const renderPDF = (page: any, canvas: HTMLCanvasElement, scaleValue: number) => {
    const viewport = page.getViewport({ scale: scaleValue })
    canvas.width = viewport.width
    canvas.height = viewport.height
    setSize({ w: viewport.width, h: viewport.height })

    const ctx = canvas.getContext('2d')!
    page.render({ canvas, canvasContext: ctx, viewport }).promise
  }

  const handleZoomChange = (newScale: number) => {
    setZoom(newScale)
    if (pdfPage) {
      renderPDF(pdfPage, canvasRef.current!, newScale)
    }
  }

  const handleCanvasMouseDown = (e: React.MouseEvent<HTMLCanvasElement>) => {
    if (!size) return
    const rect = canvasRef.current!.getBoundingClientRect()
    const x = e.clientX - rect.left
    const y = e.clientY - rect.top

    // Vérifier si on clique sur une poignée existante
    for (let i = 0; i < boxes.length; i++) {
      const box = boxes[i]
      const tlDist = Math.sqrt((x - box.x) ** 2 + (y - box.y) ** 2)
      const brDist = Math.sqrt((x - (box.x + box.width)) ** 2 + (y - (box.y + box.height)) ** 2)

      if (tlDist < 12) {
        setDraggingBox(i)
        setDraggingHandle('tl')
        return
      }
      if (brDist < 12) {
        setDraggingBox(i)
        setDraggingHandle('br')
        return
      }
    }

    // Sinon, commencer à dessiner
    setDrawing({ startX: x, startY: y, currentX: x, currentY: y })
  }

  const handleCanvasMouseMove = (e: React.MouseEvent<HTMLCanvasElement>) => {
    if (!size) return
    const rect = canvasRef.current!.getBoundingClientRect()
    const x = e.clientX - rect.left
    const y = e.clientY - rect.top

    if (draggingBox !== null && draggingHandle) {
      const updatedBoxes = [...boxes]
      const box = updatedBoxes[draggingBox]

      if (draggingHandle === 'tl') {
        box.width += box.x - x
        box.height += box.y - y
        box.x = Math.max(0, x)
        box.y = Math.max(0, y)
      } else if (draggingHandle === 'br') {
        box.width = Math.max(10, x - box.x)
        box.height = Math.max(10, y - box.y)
      }

      box.xPct = +(box.x / size.w * 100).toFixed(2)
      box.yPct = +(box.y / size.h * 100).toFixed(2)
      box.wPct = +(box.width / size.w * 100).toFixed(2)
      box.hPct = +(box.height / size.h * 100).toFixed(2)

      setBoxes(updatedBoxes)
    } else if (drawing) {
      setDrawing({ ...drawing, currentX: x, currentY: y })
    }

    // Changer le curseur
    if (!drawing && !draggingBox) {
      let isOverHandle = false
      for (let i = 0; i < boxes.length; i++) {
        const box = boxes[i]
        const tlDist = Math.sqrt((x - box.x) ** 2 + (y - box.y) ** 2)
        const brDist = Math.sqrt((x - (box.x + box.width)) ** 2 + (y - (box.y + box.height)) ** 2)
        if (tlDist < 12 || brDist < 12) {
          isOverHandle = true
          break
        }
      }
      canvasRef.current!.style.cursor = isOverHandle ? 'grab' : 'crosshair'
    }
  }

  const handleCanvasMouseUp = (e: React.MouseEvent<HTMLCanvasElement>) => {
    if (!size || !drawing) {
      setDraggingBox(null)
      setDraggingHandle(null)
      return
    }

    const width = Math.abs(drawing.currentX - drawing.startX)
    const height = Math.abs(drawing.currentY - drawing.startY)

    if (width > 10 && height > 10) {
      const label = prompt('Nom de la catégorie (ex: A, A1, B, etc.):')
      if (label) {
        const startX = Math.min(drawing.currentX, drawing.startX)
        const startY = Math.min(drawing.currentY, drawing.startY)

        const newBox: CaseBox = {
          label,
          x: startX,
          y: startY,
          width,
          height,
          xPct: +(startX / size.w * 100).toFixed(2),
          yPct: +(startY / size.h * 100).toFixed(2),
          wPct: +(width / size.w * 100).toFixed(2),
          hPct: +(height / size.h * 100).toFixed(2),
        }
        setBoxes([...boxes, newBox])
      }
    }

    setDrawing(null)
    setDraggingBox(null)
    setDraggingHandle(null)
  }

  const removeBox = (index: number) => {
    setBoxes(boxes.filter((_, i) => i !== index))
  }

  const copyJSON = () => {
    const result = boxes.map(b => ({
      label: b.label,
      xPct: b.xPct,
      yPct: b.yPct,
      wPct: b.wPct,
      hPct: b.hPct,
    }))
    navigator.clipboard.writeText(JSON.stringify(result, null, 2)).then(() => alert('JSON copié !'))
  }

  return (
    <div style={{ fontFamily: 'monospace', background: '#111', minHeight: '100vh', padding: 16 }}>
      {/* Toolbar */}
      <div style={{ display: 'flex', gap: 10, marginBottom: 12, alignItems: 'center', flexWrap: 'wrap' }}>
        <span style={{ color: '#fff', fontWeight: 'bold' }}>CALIBRATION CASES DU PERMIS</span>
        <select value={zoom} onChange={e => handleZoomChange(+e.target.value)}
          style={{ padding: '4px 8px', background: '#374151', color: '#fff', border: 'none', borderRadius: 4, cursor: 'pointer' }}>
          {[1, 1.5, 2, 2.5].map(s => <option key={s} value={s}>Zoom {s}x</option>)}
        </select>
        <button onClick={() => setBoxes([])}
          style={{ padding: '4px 10px', background: '#7f1d1d', color: '#fff', border: 'none', borderRadius: 4, cursor: 'pointer' }}>
          Effacer tout
        </button>
        <button onClick={copyJSON}
          style={{ padding: '4px 10px', background: '#065f46', color: '#fff', border: 'none', borderRadius: 4, cursor: 'pointer' }}>
          Copier JSON
        </button>
        <span style={{ color: '#9ca3af', fontSize: 12 }}>
          {boxes.length} case(s)
        </span>
      </div>

      <div style={{ display: 'flex', gap: 16, alignItems: 'flex-start' }}>
        {/* Canvas PDF */}
        <div style={{ position: 'relative', flexShrink: 0 }}>
          <canvas
            ref={canvasRef}
            onMouseDown={handleCanvasMouseDown}
            onMouseMove={handleCanvasMouseMove}
            onMouseUp={handleCanvasMouseUp}
            onMouseLeave={handleCanvasMouseUp}
            style={{ display: 'block', border: '2px solid #3b82f6', cursor: 'crosshair' }}
          />

          {/* Dessiner la sélection en cours */}
          {drawing && (
            <div style={{
              position: 'absolute',
              left: Math.min(drawing.startX, drawing.currentX),
              top: Math.min(drawing.startY, drawing.currentY),
              width: Math.abs(drawing.currentX - drawing.startX),
              height: Math.abs(drawing.currentY - drawing.startY),
              border: '2px dashed #3b82f6',
              background: 'rgba(59, 130, 246, 0.1)',
              borderRadius: 2,
              pointerEvents: 'none',
            }} />
          )}

          {/* Dessiner les cases existantes */}
          {boxes.map((box, i) => (
            <div key={i} style={{
              position: 'absolute',
              left: box.x,
              top: box.y,
              width: box.width,
              height: box.height,
              border: '2px solid #ef4444',
              borderRadius: 2,
              pointerEvents: 'none',
              boxSizing: 'border-box',
            }}>
              {/* Label */}
              <span style={{
                position: 'absolute',
                left: 4,
                top: -20,
                fontSize: 11,
                color: '#ef4444',
                background: 'rgba(0,0,0,.8)',
                padding: '2px 6px',
                borderRadius: 2,
                whiteSpace: 'nowrap',
                fontWeight: 'bold',
              }}>
                {box.label}
              </span>

              {/* Poignée haut-gauche */}
              <div style={{
                position: 'absolute',
                left: -8,
                top: -8,
                width: 16,
                height: 16,
                background: '#3b82f6',
                borderRadius: '50%',
                border: '2px solid white',
                boxShadow: '0 0 4px rgba(0,0,0,.5)',
              }} />

              {/* Poignée bas-droit */}
              <div style={{
                position: 'absolute',
                right: -8,
                bottom: -8,
                width: 16,
                height: 16,
                background: '#3b82f6',
                borderRadius: '50%',
                border: '2px solid white',
                boxShadow: '0 0 4px rgba(0,0,0,.5)',
              }} />
            </div>
          ))}
        </div>

        {/* Tableau des cases */}
        <div style={{ color: '#fff', fontSize: 12, flex: 1, minWidth: 400, maxHeight: '80vh', overflowY: 'auto' }}>
          <div style={{ marginBottom: 8, color: '#9ca3af', fontSize: 11 }}>
            ① Cliquez et glissez pour dessiner un rectangle<br />
            ② Donnez un nom à la catégorie (A, A1, B, etc.)<br />
            ③ Utilisez les poignées pour ajuster<br />
            ④ Copiez le JSON quand c'est bon
          </div>

          {boxes.length === 0 ? (
            <div style={{ padding: 16, background: '#1f2937', borderRadius: 4, color: '#9ca3af', textAlign: 'center', marginTop: 16 }}>
              Aucune case pour le moment<br />
              Commencez à dessiner des rectangles...
            </div>
          ) : (
            <>
              <table style={{ borderCollapse: 'collapse', width: '100%', marginBottom: 12 }}>
                <thead>
                  <tr>
                    {['#', 'label', 'x%', 'y%', 'w%', 'h%', 'action'].map(h => (
                      <th key={h} style={{ padding: '6px 4px', background: '#1f2937', textAlign: 'left', fontSize: 11, border: '1px solid #374151', fontWeight: 'bold' }}>{h}</th>
                    ))}
                  </tr>
                </thead>
                <tbody>
                  {boxes.map((b, i) => (
                    <tr key={i}>
                      <td style={{ ...td, color: '#9ca3af' }}>{i + 1}</td>
                      <td style={{ ...td, color: '#60a5fa', fontWeight: 'bold' }}>{b.label}</td>
                      <td style={{ ...td, color: '#34d399' }}>{b.xPct}</td>
                      <td style={{ ...td, color: '#34d399' }}>{b.yPct}</td>
                      <td style={{ ...td, color: '#fbbf24' }}>{b.wPct}</td>
                      <td style={{ ...td, color: '#fbbf24' }}>{b.hPct}</td>
                      <td style={{ ...td, width: 50, padding: '3px 4px' }}>
                        <button onClick={() => removeBox(i)}
                          style={{ background: '#7f1d1d', color: '#fff', border: 'none', borderRadius: 2, padding: '2px 6px', cursor: 'pointer', fontSize: 10 }}>
                          ✕
                        </button>
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>

              <div style={{ padding: 10, background: '#1f2937', borderRadius: 4 }}>
                <div style={{ marginBottom: 8, color: '#9ca3af', fontSize: 11 }}>JSON à utiliser :</div>
                <pre style={{
                  background: '#0f172a',
                  padding: 8,
                  borderRadius: 3,
                  color: '#34d399',
                  fontSize: 10,
                  overflow: 'auto',
                  maxHeight: 300,
                  border: '1px solid #374151',
                  margin: 0,
                }}>
{JSON.stringify(boxes.map(b => ({
  label: b.label,
  xPct: b.xPct,
  yPct: b.yPct,
  wPct: b.wPct,
  hPct: b.hPct,
})), null, 2)}
                </pre>
              </div>
            </>
          )}
        </div>
      </div>
    </div>
  )
}

const td: React.CSSProperties = {
  padding: '4px 6px',
  border: '1px solid #374151',
  fontSize: 11,
}
