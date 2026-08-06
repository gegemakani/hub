import { NextRequest, NextResponse } from 'next/server'

/**
 * GET /api/tts?text=...
 *
 * Proxy côté serveur Next.js vers le backend Laravel TTS.
 * - En production (Docker) : backend utilise espeak-ng → retourne WAV
 * - En dev (Windows)       : backend fait appel à Google TTS → retourne MP3
 *
 * Avantage : URL relative /api/tts accessible depuis n'importe quel appareil
 * (TV, PC, mobile) sans dépendre de NEXT_PUBLIC_API_URL côté navigateur.
 */
export async function GET(req: NextRequest) {
  const text = (req.nextUrl.searchParams.get('text') ?? '').trim()
  if (!text || text.length > 300) {
    return new NextResponse(null, { status: 400 })
  }

  // INTERNAL_API_URL = URL interne Docker (http://nginx:80)
  // NEXT_PUBLIC_API_URL = URL dev (http://localhost:8000)
  const backend =
    process.env.INTERNAL_API_URL ??
    process.env.NEXT_PUBLIC_API_URL ??
    'http://localhost:8000'

  try {
    const upstream = await fetch(
      `${backend}/api/tts?text=${encodeURIComponent(text)}`,
      { headers: { 'Accept': 'audio/wav, audio/mpeg' }, cache: 'no-store' }
    )
    if (!upstream.ok) throw new Error(`backend TTS ${upstream.status}`)

    const buf = await upstream.arrayBuffer()
    const ct  = upstream.headers.get('Content-Type') ?? 'audio/wav'

    return new NextResponse(buf, {
      headers: {
        'Content-Type':  ct,
        'Cache-Control': 'public, max-age=3600',
      },
    })
  } catch {
    return new NextResponse(null, { status: 502 })
  }
}
