'use client'

import { useState, useEffect, useRef, useCallback } from 'react'
import { createEcho } from '@/lib/echo'

// Compatibilité navigateurs TV (webkit prefix)
declare global {
  interface Window { webkitAudioContext?: typeof AudioContext }
}
const AudioContextCtor: typeof AudioContext | undefined =
  typeof window !== 'undefined'
    ? (window.AudioContext ?? window.webkitAudioContext)
    : undefined

// ── Constantes ─────────────────────────────────────────────────────────────

const MAX_TICKETS = 15
const BANNER_TTL = 8_000
const ACTIVE_TTL = 5_000
const EN_COURS_TTL = 30_000
const DISPLAY_QUEUE_POLL_MS = 5_000
/** Un appel récupéré par polling n'est annoncé vocalement que s'il date de moins de 60 s */
const RECENT_CALL_SPEAK_MS = 60_000
const WS_RECONNECT_DELAYS = [5_000, 15_000, 30_000, 60_000]
const DISPLAY_QUEUE_STORAGE_KEY = 'display_queue_tickets_v2'

// Palette de couleurs des badges guichet (index = numéro guichet - 1)
const GUICHET_PALETTE = [
  '#3b82f6', // Guichet 1 — bleu
  '#06b6d4', // Guichet 2 — cyan
  '#22c55e', // Guichet 3 — vert
  '#a855f7', // Guichet 4 — violet
  '#f59e0b', // Guichet 5 — ambre
  '#ef4444', // Guichet 6 — rouge
  '#ec4899', // Guichet 7 — rose
  '#8b5cf6', // Guichet 8 — indigo
]

// ── Types ──────────────────────────────────────────────────────────────────

type TicketStatus = 'active' | 'en_cours' | 'traite'

interface Ticket {
  id: string        // clé technique stable : numéro de dossier, ou « pre-{id} » (V1.2, borne) — jamais affichée
  numero: string
  nom: string
  annonce?: string  // V1.2 : civilité + nom annoncés (demandes de la borne)
  guichet: string
  priorite: boolean
  calledAt: number
  status: TicketStatus
  displayNum: number  // numéro d'ordre journalier (1er appelé = 1, etc.)
}

interface IncomingCallPayload {
  numero: string
  cle?: string | null      // V1.2 : identité de l'appel (pre-{id} pour la borne)
  annonce?: string | null  // V1.2 : texte annoncé (« Monsieur Jean DUPONT »)
  nom: string
  guichet: string | number
  priorite?: boolean
  called_at?: string | null
}

interface IncomingRemovalPayload {
  numero: string
  cle?: string | null
  removed_at?: string | null
}

// ── Utilitaires ────────────────────────────────────────────────────────────

function getStatus(calledAt: number): TicketStatus {
  const age = Date.now() - calledAt
  if (age < ACTIVE_TTL) return 'active'
  if (age < EN_COURS_TTL) return 'en_cours'
  return 'traite'
}

function formatClock(d: Date, withSeconds = true) {
  return d.toLocaleTimeString('fr-FR', {
    hour: '2-digit',
    minute: '2-digit',
    ...(withSeconds ? { second: '2-digit' } : {}),
  })
}

/** Normalise pour comparaisons insensibles aux accents/casse */
function normalizeG(g: string) {
  return g.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/\s+/g, '')
}

/** Vrai si le guichet est un guichet spécial (non numéroté) */
function isSpecialGuichet(guichet: string): boolean {
  const digits = guichet.replace(/\D/g, '')
  return digits.length === 0 || isNaN(parseInt(digits, 10))
}

/**
 * Libellé du badge :
 *   "Guichet 01" | "G03" → "3"    → affiché "Guichet n°3"
 *   "Caisse" | "CAISSE"  → "Caisse"
 *   "Biométrie" | "BIO"  → "Biométrie"
 */
function guichetBadgeLabel(guichet: string): string {
  if (!isSpecialGuichet(guichet)) {
    return `Guichet n°${parseInt(guichet.replace(/\D/g, ''), 10)}`
  }
  const n = normalizeG(guichet)
  if (n.includes('cais')) return 'Caisse'
  if (n.includes('bio')) return 'Biométrie'
  return guichet
}

/**
 * Destination pour TTS et ticker :
 *   numéroté   → "au guichet numéro 3"
 *   Caisse     → "à la Caisse"
 *   Biométrie  → "à la Biométrie"
 */
function guichetDestination(guichet: string): string {
  if (!isSpecialGuichet(guichet)) {
    return `au guichet numéro ${parseInt(guichet.replace(/\D/g, ''), 10)}`
  }
  const n = normalizeG(guichet)
  if (n.includes('cais')) return 'à la Caisse'
  if (n.includes('bio')) return 'à la Biométrie'
  return `au guichet ${guichet}`
}

/** Couleur du badge : numéroté → palette indexée, spécial → hash */
function guichetColor(guichet: string): string {
  if (!isSpecialGuichet(guichet)) {
    const n = parseInt(guichet.replace(/\D/g, ''), 10)
    return GUICHET_PALETTE[(n - 1) % GUICHET_PALETTE.length]
  }
  let hash = 0
  for (const c of guichet) hash = (hash * 31 + c.charCodeAt(0)) | 0
  return GUICHET_PALETTE[Math.abs(hash) % GUICHET_PALETTE.length]
}

/** Voix masculine française parmi les voix fournies */
function pickMaleVoice(voices: SpeechSynthesisVoice[]): SpeechSynthesisVoice | null {
  const french = voices.filter(v => v.lang.startsWith('fr'))
  const keywords = ['thomas', 'paul', 'nicolas', 'henri', 'pierre', 'male', 'homme']
  return (
    french.find(v => keywords.some(k => v.name.toLowerCase().includes(k)))
    ?? french[0]
    ?? null
  )
}

/** Sonnerie ding-dong (~1.6 s) via Web Audio API */
function playDoorbell(ctx: AudioContext): Promise<void> {
  return new Promise(resolve => {
    try {
      const resume = ctx.state === 'suspended' ? ctx.resume() : Promise.resolve()
      resume.then(() => {
        const tone = (freq: number, start: number, dur: number, vol = 0.6) => {
          const osc = ctx.createOscillator()
          const gain = ctx.createGain()
          osc.connect(gain)
          gain.connect(ctx.destination)
          osc.type = 'sine'
          osc.frequency.value = freq
          gain.gain.setValueAtTime(vol, start)
          gain.gain.exponentialRampToValueAtTime(0.001, start + dur)
          osc.start(start)
          osc.stop(start + dur)
        }
        const t = ctx.currentTime
        tone(587, t, 0.7)
        tone(494, t + 0.55, 0.9)
        setTimeout(resolve, 1_600)
      }).catch(() => resolve())
    } catch { resolve() }
  })
}

// ── Composant principal ────────────────────────────────────────────────────

export default function QueueDisplayPage() {
  const [tickets, setTickets] = useState<Ticket[]>([])
  const [latestTicket, setLatestTicket] = useState<Ticket | null>(null)
  const [soundEnabled, setSoundEnabled] = useState(false)
  const soundEnabledRef = useRef(false)   // ref miroir — toujours à jour sans re-render
  const soundInitRef = useRef(false)
  const [clock, setClock] = useState(new Date())
  const [wsStatus, setWsStatus] = useState<'connecting' | 'connected' | 'polling'>('connecting')

  const tableRef = useRef<HTMLDivElement>(null)
  const bannerTimer = useRef<ReturnType<typeof setTimeout> | null>(null)
  const echoRef = useRef<Awaited<ReturnType<typeof createEcho>> | null>(null)
  const audioCtxRef = useRef<AudioContext | null>(null)
  const wsReconnectTimerRef = useRef<ReturnType<typeof setTimeout> | null>(null)
  const wsAttemptRef = useRef(0)

  // File d'attente des annonces (FIFO)
  const ttsQueueRef = useRef<Ticket[]>([])
  const ttsPlayingRef = useRef(false)

  // Numérotation journalière + dédoublonnage
  const callOrderRef = useRef<Map<string, number>>(new Map()) // numero → ordre
  const lastCallAtByIdRef = useRef<Map<string, number>>(new Map())
  const dailyCounterRef = useRef(0)
  const lastDateRef = useRef('')

  useEffect(() => {
    if (typeof window === 'undefined') return
    soundEnabledRef.current = true
    soundInitRef.current = true
    setSoundEnabled(true)
    // TV remotes fire keydown (not click) — écouter tous les types d'interaction
    const EVENTS = ['click', 'touchstart', 'keydown', 'pointerdown'] as const
    const onInteraction = () => {
      initAudioCtx()
      EVENTS.forEach(ev => document.removeEventListener(ev, onInteraction))
    }
    EVENTS.forEach(ev => document.addEventListener(ev, onInteraction))
    return () => EVENTS.forEach(ev => document.removeEventListener(ev, onInteraction))
  }, [])

  useEffect(() => {
    if (typeof window === 'undefined') return

    try {
      const raw = localStorage.getItem(DISPLAY_QUEUE_STORAGE_KEY)
      if (!raw) return

      const today = new Date().toDateString()
      const stored = JSON.parse(raw) as { date?: string; tickets?: Ticket[] } | Ticket[]

      // V1.1 : plus de réinitialisation à minuit — les appels non remis restent
      // affichés. Le serveur (polling) reste la référence et retire les dossiers remis.
      if (Array.isArray(stored)) {
        localStorage.removeItem(DISPLAY_QUEUE_STORAGE_KEY)
        return
      }

      const parsed = stored.tickets
      if (!Array.isArray(parsed) || parsed.length === 0) return

      const restored = parsed
        .map(ticket => ({
          ...ticket,
          status: getStatus(ticket.calledAt),
        }))
        .sort((a, b) => b.calledAt - a.calledAt)
        .slice(0, MAX_TICKETS)

      setTickets(restored)
      setLatestTicket(restored[0] ?? null)

      // Reconstitue l'ordre d'affichage pour conserver la stabilité après refresh.
      const orderMap = new Map<string, number>()
      let maxOrder = 0
      for (const t of restored) {
        orderMap.set(t.id, t.displayNum)
        if (t.displayNum > maxOrder) maxOrder = t.displayNum
        lastCallAtByIdRef.current.set(t.id, t.calledAt)
      }
      callOrderRef.current = orderMap
      dailyCounterRef.current = maxOrder
      lastDateRef.current = today
    } catch {
      localStorage.removeItem(DISPLAY_QUEUE_STORAGE_KEY)
    }
  }, [])

  useEffect(() => {
    if (typeof window === 'undefined') return
    const today = new Date().toDateString()
    localStorage.setItem(DISPLAY_QUEUE_STORAGE_KEY, JSON.stringify({ date: today, tickets: tickets.slice(0, MAX_TICKETS) }))
  }, [tickets])

  useEffect(() => {
    const t = setInterval(() => setClock(new Date()), 1_000)
    return () => clearInterval(t)
  }, [])

  // Charge les voix TTS dès qu'elles sont disponibles (asynchrone sur Chrome/Edge)
  useEffect(() => {
    if (tickets.length === 0) return
    const t = setInterval(() => {
      setTickets(prev => prev.map((tk, i) => ({
        ...tk,
        // Le dernier appelé (index 0) reste actif jusqu'au prochain appel
        status: i === 0 ? 'active' : getStatus(tk.calledAt),
      })))
    }, 1_000)
    return () => clearInterval(t)
  }, [tickets.length])

  // Keep-alive : réveille l'AudioContext toutes les 10 s si suspendu
  useEffect(() => {
    if (!soundEnabled) return
    const t = setInterval(() => {
      const ctx = audioCtxRef.current
      if (ctx && ctx.state === 'suspended') ctx.resume().catch(() => { })
    }, 10_000)
    return () => clearInterval(t)
  }, [soundEnabled])

  const speak = useCallback((ticket: Ticket) => {
    if (typeof window === 'undefined') return
    if (!soundEnabledRef.current) return

    // Ajoute à la file — dédoublonnage par id
    if (!ttsQueueRef.current.some(t => t.id === ticket.id)) {
      ttsQueueRef.current.push(ticket)
    }
    if (!ttsPlayingRef.current) playNextInQueue()
  }, []) // eslint-disable-line

  function playNextInQueue() {
    const ticket = ttsQueueRef.current.shift()
    if (!ticket) { ttsPlayingRef.current = false; return }
    ttsPlayingRef.current = true

    const ctx = audioCtxRef.current
    const nomLisible = (ticket.annonce || ticket.nom)
      .toLowerCase()
      .replace(/\b\w/g, c => c.toUpperCase())
    const msg = `${nomLisible}, veuillez vous rendre ${guichetDestination(ticket.guichet)}`

    const speakViaAudio = (onDone?: () => void) => {
      const audioCtx = audioCtxRef.current
      if (!audioCtx) { onDone?.(); return }

      fetch(`/api/tts?text=${encodeURIComponent(msg)}`)
        .then(res => { if (!res.ok) throw new Error(`TTS ${res.status}`); return res.arrayBuffer() })
        .then(buf => audioCtx.decodeAudioData(buf))
        .then(audioBuf => {
          const source = audioCtx.createBufferSource()
          source.buffer = audioBuf
          source.connect(audioCtx.destination)
          source.onended = () => onDone?.()
          source.start(0)
        })
        .catch(() => onDone?.())
    }

    const announce = () => {
      // Lecture × 2 avec 1 s de pause, puis passage au suivant
      speakViaAudio(() => setTimeout(() => speakViaAudio(() => playNextInQueue()), 1_000))
    }

    if (ctx) {
      const wake = ctx.state === 'suspended' ? ctx.resume() : Promise.resolve()
      wake.then(() => playDoorbell(ctx)).then(announce).catch(announce)
    } else {
      announce()
    }
  }

  /**
   * @param silent  true pour un appel ancien récupéré du serveur (rechargement,
   *                reprise après coupure) : affiché sans annonce vocale ni bandeau.
   */
  const handleNewTicket = useCallback((data: IncomingCallPayload, silent = false) => {
    const parsedCalledAt = data.called_at ? Date.parse(data.called_at) : NaN
    const calledAt = Number.isFinite(parsedCalledAt) ? parsedCalledAt : Date.now()
    const cle = data.cle || data.numero
    if (!cle) return
    const lastSeen = lastCallAtByIdRef.current.get(cle)
    if (typeof lastSeen === 'number' && calledAt <= lastSeen) return
    lastCallAtByIdRef.current.set(cle, calledAt)

    // V1.1 : plus de remise à zéro à minuit (les dossiers non remis restent affichés).
    // Le compteur d'ordre ne repart à zéro que lorsque l'écran est vide.
    lastDateRef.current = new Date().toDateString()

    // Attribue le numéro d'ordre (stable si rappel du même usager)
    let displayNum: number
    if (callOrderRef.current.has(cle)) {
      displayNum = callOrderRef.current.get(cle)!
    } else {
      dailyCounterRef.current += 1
      displayNum = dailyCounterRef.current
      callOrderRef.current.set(cle, displayNum)
    }

    const ticket: Ticket = {
      id: cle,                   // clé stable (jamais affichée)
      numero: data.numero,
      nom: data.nom,
      annonce: data.annonce ?? undefined,
      guichet: String(data.guichet),
      priorite: data.priorite ?? false,
      calledAt,
      status: 'active',
      displayNum,
    }

    // Supprime l'ancienne entrée si présente, insère à sa place chronologique
    setTickets(prev => [ticket, ...prev.filter(t => t.id !== cle)]
      .sort((a, b) => b.calledAt - a.calledAt)
      .slice(0, MAX_TICKETS))

    if (silent) {
      setLatestTicket(cur => (!cur || cur.calledAt < calledAt ? ticket : cur))
      return
    }

    setLatestTicket(ticket)
    if (bannerTimer.current) clearTimeout(bannerTimer.current)
    bannerTimer.current = setTimeout(() => { }, BANNER_TTL)
    if (tableRef.current) tableRef.current.scrollTop = 0
    speak(ticket)
  }, [speak])

  /** Retire de l'écran les tickets que le serveur ne considère plus comme en attente. */
  const reconcileWithServer = useCallback((numerosEnAttente: Set<string>) => {
    setTickets(prev => {
      const next = prev.filter(t => numerosEnAttente.has(t.id))
      if (next.length === prev.length) return prev
      for (const t of prev) {
        if (!numerosEnAttente.has(t.id)) lastCallAtByIdRef.current.delete(t.id)
      }
      ttsQueueRef.current = ttsQueueRef.current.filter(t => numerosEnAttente.has(t.id))
      setLatestTicket(next[0] ?? null)
      if (next.length === 0) {
        dailyCounterRef.current = 0
        callOrderRef.current = new Map()
      }
      return next
    })
  }, [])

  const handleTicketRemoved = useCallback((data: IncomingRemovalPayload) => {
    const cle = data?.cle || data?.numero
    if (!cle) return

    setTickets(prev => {
      const next = prev.filter(t => t.id !== cle)
      setLatestTicket(next[0] ?? null)
      return next
    })

    ttsQueueRef.current = ttsQueueRef.current.filter(t => t.id !== cle)
    lastCallAtByIdRef.current.delete(cle)
  }, [])

  useEffect(() => {
    let mounted = true

    const scheduleReconnect = () => {
      if (!mounted) return
      const delay = WS_RECONNECT_DELAYS[Math.min(wsAttemptRef.current, WS_RECONNECT_DELAYS.length - 1)]
      wsAttemptRef.current++
      wsReconnectTimerRef.current = setTimeout(() => {
        if (!mounted) return
        if (echoRef.current) {
          try { echoRef.current.leaveChannel('queue-display') } catch { /* ignore */ }
          try { echoRef.current.disconnect() } catch { /* ignore */ }
          echoRef.current = null
        }
        connect()
      }, delay)
    }

    const connect = () => {
      if (!mounted) return
      setWsStatus('connecting')
      createEcho()
        .then(echo => {
          if (!mounted) { echo.disconnect(); return }
          echoRef.current = echo

          // Surveille l'état de connexion Pusher/Reverb pour afficher le bon statut
          // et déclencher une reconnexion automatique si le WS tombe.
          // eslint-disable-next-line @typescript-eslint/no-explicit-any
          const pusher = (echo.connector as any)?.pusher
          if (pusher?.connection) {
            pusher.connection.bind('state_change', ({ current }: { current: string }) => {
              if (!mounted) return
              if (current === 'connected') {
                setWsStatus('connected')
                wsAttemptRef.current = 0
                if (wsReconnectTimerRef.current) {
                  clearTimeout(wsReconnectTimerRef.current)
                  wsReconnectTimerRef.current = null
                }
              } else if (['unavailable', 'failed', 'disconnected'].includes(current)) {
                setWsStatus('polling')
                scheduleReconnect()
              }
            })
          } else {
            // Pas d'accès au connector Pusher : on suppose connecté
            setWsStatus('connected')
          }

          echo
            .channel('queue-display')
            .listen('.TicketCalled', handleNewTicket)
            .listen('.TicketRemoved', handleTicketRemoved)
        })
        .catch(err => {
          console.error('[Echo]', err)
          if (!mounted) return
          setWsStatus('polling')
          scheduleReconnect()
        })
    }

    connect()

    return () => {
      mounted = false
      if (wsReconnectTimerRef.current) clearTimeout(wsReconnectTimerRef.current)
      if (echoRef.current) {
        try { echoRef.current.leaveChannel('queue-display') } catch { /* ignore */ }
        try { echoRef.current.disconnect() } catch { /* ignore */ }
        echoRef.current = null
      }
    }
  }, [handleNewTicket, handleTicketRemoved])

  useEffect(() => {

    let stopped = false
    const pullRecentCalls = async () => {
      try {
        const res = await fetch(`/api/display/queue/recent?limit=${MAX_TICKETS}`, {
          cache: 'no-store',
          headers: { Accept: 'application/json' },
        })
        if (!res.ok || stopped) return

        const payload = await res.json() as { data?: IncomingCallPayload[] }
        if (!Array.isArray(payload?.data)) return
        const rows = payload.data

        // 1. Retire ce qui a été remis (ou n'est plus en attente) pendant une coupure WS
        reconcileWithServer(new Set(rows.map(r => r.cle || r.numero)))

        // 2. Ajoute les appels manquants ; seuls les appels récents sont annoncés
        rows
          .slice()
          .sort((a, b) => Date.parse(a.called_at ?? '') - Date.parse(b.called_at ?? ''))
          .forEach(row => {
            const age = Date.now() - Date.parse(row.called_at ?? '')
            handleNewTicket(row, !(age < RECENT_CALL_SPEAK_MS))
          })
      } catch {
        // Le WS reste prioritaire; le polling est un filet de sécurité silencieux.
      }
    }

    pullRecentCalls()
    const t = setInterval(pullRecentCalls, DISPLAY_QUEUE_POLL_MS)
    return () => {
      stopped = true
      clearInterval(t)
    }
  }, [handleNewTicket, reconcileWithServer])

  function initAudioCtx() {
    try {
      if (AudioContextCtor && !audioCtxRef.current) {
        audioCtxRef.current = new AudioContextCtor()
        audioCtxRef.current.resume().catch(() => { })
      }
    } catch { /* ignore */ }
  }

  function toggleFullscreen() {
    if (!document.fullscreenElement) {
      document.documentElement.requestFullscreen().catch(() => { })
    } else {
      document.exitFullscreen().catch(() => { })
    }
  }

  // ══════════════════════════════════════════════════════════════════════════
  // Écran d'affichage principal
  // Grille unifiée : logo(200px) | N°(140px) | Usager(1fr) | Guichet(200px)
  // ══════════════════════════════════════════════════════════════════════════

  const COLS = '200px 140px 1fr 200px'

  return (
    <div style={{ background: '#0d1b3e' }}
      className="h-screen flex flex-col overflow-hidden select-none text-white">

      {/* ── Header = Logo + Entêtes de colonnes dans la même grille ───────── */}
      <header
        style={{
          background: '#1a3a6b',
          borderBottom: '3px solid #2563eb',
          display: 'grid',
          gridTemplateColumns: COLS,
          alignItems: 'center',
          height: '72px',
          paddingRight: '1.5rem',
          flexShrink: 0,
        }}
      >
        {/* Colonne 1 : Logo DGTT */}
        <div style={{ paddingLeft: '1.5rem' }} className="flex items-center gap-3">
          <div style={{
            background: '#eab308', color: '#0d1b3e',
            width: '44px', height: '44px', borderRadius: '10px',
            display: 'flex', alignItems: 'center', justifyContent: 'center',
            fontWeight: 900, fontSize: '1.1rem', flexShrink: 0,
          }}>
            D
          </div>
          <div>
            <p style={{ fontWeight: 900, fontSize: '1rem', letterSpacing: '0.15em', lineHeight: 1.1 }}>
              DGTT
            </p>
            <p style={{ color: '#93c5fd', fontSize: '0.65rem', lineHeight: 1.2 }}>
              File d&apos;attente
            </p>
          </div>
        </div>

        {/* Colonne 2 : N° */}
        <span style={{
          color: '#93c5fd', fontSize: '0.75rem', fontWeight: 700,
          textTransform: 'uppercase', letterSpacing: '0.12em'
        }}>
          N°
        </span>

        {/* Colonne 3 : Usager */}
        <span style={{
          color: '#93c5fd', fontSize: '0.75rem', fontWeight: 700,
          textTransform: 'uppercase', letterSpacing: '0.12em'
        }}>
          Usager
        </span>

        {/* Colonne 4 : Guichet (centré) */}
        <span style={{
          color: '#93c5fd', fontSize: '0.75rem', fontWeight: 700,
          textTransform: 'uppercase', letterSpacing: '0.12em',
          textAlign: 'center'
        }}>
          Guichet
        </span>
      </header>

      {/* ── Liste des tickets ─────────────────────────────────────────────── */}
      <div ref={tableRef} className="flex-1 overflow-hidden">
        {tickets.length === 0 ? (
          <div className="h-full flex flex-col items-center justify-center gap-4">
            <p style={{ color: '#1e3a8a', fontSize: '1.5rem', fontWeight: 600 }}>
              En attente d&apos;appels…
            </p>
          </div>
        ) : (
          tickets.map((t, i) => {
            const isActive = t.status === 'active'
            const isEnCours = t.status === 'en_cours'
            const shortNum = String(t.displayNum).padStart(2, '0')
            const badgeLabel = guichetBadgeLabel(t.guichet)
            const badgeColor = guichetColor(t.guichet)

            return (
              <div
                key={t.id}
                className={isActive ? 'display-flash' : ''}
                style={{
                  display: 'grid',
                  gridTemplateColumns: COLS,
                  alignItems: 'center',
                  minHeight: '72px',
                  paddingRight: '1.5rem',
                  background: isActive
                    ? '#162d6b'
                    : i % 2 === 0 ? '#111f4d' : '#0d1b3e',
                  borderLeft: isActive
                    ? '6px solid #eab308'
                    : '6px solid transparent',
                  borderBottom: '1px solid #1a2d5a',
                  opacity: !isActive && !isEnCours ? 0.4 : 1,
                  transition: 'opacity 0.6s ease, background 0.6s ease',
                }}
              >
                {/* Col 1 : vide (zone logo) */}
                <div />

                {/* Col 2 : N° */}
                <span style={{
                  fontFamily: 'monospace',
                  fontWeight: 900,
                  fontSize: '1.9rem',
                  color: isActive ? '#eab308' : isEnCours ? '#93c5fd' : '#4b6cb7',
                  letterSpacing: '0.04em',
                }}>
                  {shortNum}
                  {t.priorite && (
                    <span style={{ fontSize: '0.85rem', marginLeft: '0.4rem' }}>⭐</span>
                  )}
                </span>

                {/* Col 3 : Nom usager */}
                <span style={{
                  fontWeight: isActive ? 700 : 400,
                  fontSize: '1.2rem',
                  color: isActive ? '#ffffff' : '#94a3b8',
                }}>
                  {t.nom}
                </span>

                {/* Col 4 : Badge guichet */}
                <div style={{ display: 'flex', justifyContent: 'center' }}>
                  <span style={{
                    background: badgeColor,
                    color: '#fff',
                    fontWeight: 700,
                    fontSize: '0.9rem',
                    padding: '0.3rem 1.1rem',
                    borderRadius: '999px',
                    whiteSpace: 'nowrap',
                    letterSpacing: '0.02em',
                  }}>
                    {badgeLabel}
                  </span>
                </div>
              </div>
            )
          })
        )}
      </div>

      {/* ── Ticker — dernier appel ────────────────────────────────────────── */}
      <div style={{
        background: '#07102a',
        borderTop: '2px solid #1e3a8a',
        display: 'flex',
        alignItems: 'center',
        gap: '0.75rem',
        padding: '0.7rem 1.5rem',
        flexShrink: 0,
      }}>
        {latestTicket ? (
          <>
            <span style={{ color: '#eab308', fontSize: '1.5rem', lineHeight: 1, fontWeight: 700 }}>
              →
            </span>
            <span style={{ color: '#eab308', fontWeight: 700, fontSize: '1.05rem' }}>
              {latestTicket.nom}, veuillez vous rendre{' '}
              {guichetDestination(latestTicket.guichet)}.
            </span>
            {latestTicket.priorite && (
              <span style={{ color: '#f59e0b', fontSize: '0.8rem', marginLeft: '0.5rem' }}>
                ⭐ PRIORITAIRE
              </span>
            )}
          </>
        ) : (
          <span style={{ color: '#1e3a8a', fontStyle: 'italic', fontSize: '0.95rem' }}>
            En attente d&apos;appel…
          </span>
        )}
      </div>

      {/* ── Pied de page ─────────────────────────────────────────────────── */}
      <footer style={{
        background: '#060d20',
        borderTop: '1px solid #0f1e4a',
        display: 'flex',
        alignItems: 'center',
        justifyContent: 'space-between',
        padding: '0.5rem 1.5rem',
        flexShrink: 0,
      }}>
        {/* Heure */}
        <span style={{
          fontFamily: 'monospace', fontWeight: 700, fontSize: '1.5rem',
          color: '#ffffff', fontVariantNumeric: 'tabular-nums'
        }}>
          {formatClock(clock, false)}
        </span>

        {/* Message */}
        <span style={{ color: '#93c5fd', fontStyle: 'italic', fontSize: '0.9rem' }}>
          Merci de votre patience
        </span>

        {/* Indicateur connexion WS / Polling */}
        {(() => {
          const isConnected = wsStatus === 'connected'
          const isConnecting = wsStatus === 'connecting'
          const label = isConnected ? 'DIRECT' : isConnecting ? 'LIAISON…' : 'RELAIS'
          const dotColor = isConnected ? '#4ade80' : isConnecting ? '#facc15' : '#fb923c'
          const textColor = isConnected ? '#4ade80' : isConnecting ? '#facc15' : '#fb923c'
          return (
            <div style={{
              display: 'flex', alignItems: 'center', gap: '0.35rem',
              fontSize: '0.65rem', fontWeight: 700,
              letterSpacing: '0.08em', color: textColor,
              opacity: 0.85,
            }}>
              <span style={{
                width: '7px', height: '7px', borderRadius: '50%',
                background: dotColor,
                display: 'inline-block',
                boxShadow: isConnected ? `0 0 6px ${dotColor}` : 'none',
                animation: isConnecting ? 'pulse 1.2s ease-in-out infinite' : 'none',
              }} />
              {label}
            </div>
          )
        })()}

        {/* Contrôles discrets */}
        <div style={{ display: 'flex', gap: '0.5rem', alignItems: 'center' }}>
          <button
            onClick={() => {
              const next = !soundEnabledRef.current
              soundEnabledRef.current = next
              setSoundEnabled(next)
              if (next && !audioCtxRef.current) initAudioCtx()
            }}
            title={soundEnabled ? 'Couper le son' : 'Activer le son'}
            style={{
              background: 'transparent',
              border: 'none',
              color: soundEnabled ? '#86efac' : '#4b6cb7',
              fontSize: '1.1rem',
              cursor: 'pointer',
              padding: '0.25rem',
            }}
          >
            {soundEnabled ? '🔊' : '🔇'}
          </button>
          <button
            onClick={() => speak({
              id: 'test', numero: 'TEST-001', nom: 'Usager Test',
              guichet: '1', priorite: false, calledAt: Date.now(), status: 'active', displayNum: 1
            })}
            title="Tester le son"
            style={{
              background: 'transparent', border: 'none',
              color: '#4b6cb7', fontSize: '1.1rem', cursor: 'pointer', padding: '0.25rem',
            }}
          >
            🎵
          </button>
          <button
            onClick={toggleFullscreen}
            title="Plein écran"
            style={{
              background: 'transparent',
              border: 'none',
              color: '#4b6cb7',
              fontSize: '1.1rem',
              cursor: 'pointer',
              padding: '0.25rem',
            }}
          >
            ⛶
          </button>
        </div>
      </footer>

    </div>
  )
}
