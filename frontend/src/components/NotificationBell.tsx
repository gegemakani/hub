'use client'

import { useEffect, useRef, useState } from 'react'
import { Bell, CheckCircle2, AlertTriangle, Sparkles, X } from 'lucide-react'
import toast from 'react-hot-toast'
import { useAuth } from '@/hooks/useAuth'
import { createEcho } from '@/lib/echo'

type NotificationType = 'nouveau_dossier' | 'dossier_valide' | 'dossier_rejete'

interface DossierNotification {
  id:             string
  type:           NotificationType
  message:        string
  dossier_id:     number
  numero_dossier: string
  timestamp:      string
}

const CONFIG: Record<NotificationType, {
  icon:       typeof Sparkles
  iconBg:     string
  iconColor:  string
  // [ding Hz, dong Hz]
  tones:      [number, number]
}> = {
  nouveau_dossier: {
    icon:      Sparkles,
    iconBg:    'bg-blue-50',
    iconColor: 'text-blue-600',
    tones:     [880, 660],   // A5 → E5
  },
  dossier_valide: {
    icon:      CheckCircle2,
    iconBg:    'bg-green-50',
    iconColor: 'text-green-600',
    tones:     [1047, 784],  // C6 → G5  (aigu = bonne nouvelle)
  },
  dossier_rejete: {
    icon:      AlertTriangle,
    iconBg:    'bg-red-50',
    iconColor: 'text-red-500',
    tones:     [494, 370],   // B4 → F#4  (grave = alerte)
  },
}

// ── Son ding dong ──────────────────────────────────────────────────────────────
function playDingDong(type: NotificationType) {
  if (typeof window === 'undefined') return

  const AudioCtx = window.AudioContext ?? (window as any).webkitAudioContext
  if (!AudioCtx) return

  try {
    const ctx = new AudioCtx() as AudioContext

    const playTone = (frequency: number, startTime: number, duration: number) => {
      const osc  = ctx.createOscillator()
      const gain = ctx.createGain()

      osc.type = 'sine'
      osc.frequency.setValueAtTime(frequency, startTime)

      // Enveloppe cloche : attaque ultra-rapide, décroissance exponentielle lente
      gain.gain.setValueAtTime(0, startTime)
      gain.gain.linearRampToValueAtTime(0.28, startTime + 0.008)
      gain.gain.exponentialRampToValueAtTime(0.0001, startTime + duration)

      osc.connect(gain)
      gain.connect(ctx.destination)
      osc.start(startTime)
      osc.stop(startTime + duration)

      osc.onended = () => {
        osc.disconnect()
        gain.disconnect()
      }
    }

    const [ding, dong] = CONFIG[type].tones
    const t = ctx.currentTime

    playTone(ding, t,        0.65)  // « ding »
    playTone(dong, t + 0.38, 0.75)  // « dong »

    // Ferme le contexte audio après la fin des deux tons
    setTimeout(() => ctx.close().catch(() => {}), 2400)
  } catch {
    // Navigateur sans Web Audio API — silence
  }
}

// ── Composant ──────────────────────────────────────────────────────────────────
export default function NotificationBell() {
  const { user } = useAuth()
  const [count,         setCount]         = useState(0)
  const [isOpen,        setIsOpen]        = useState(false)
  const [notifications, setNotifications] = useState<DossierNotification[]>([])
  const echoRef    = useRef<Awaited<ReturnType<typeof createEcho>> | null>(null)
  const wrapperRef = useRef<HTMLDivElement>(null)

  const role       = String(user?.role ?? '').trim().toLowerCase()
  const isEligible = role === 'validateur' || role === 'superviseur'

  // ── Connexion WebSocket ────────────────────────────────────────────────────
  useEffect(() => {
    if (!isEligible) return

    let mounted = true

    createEcho()
      .then((echo) => {
        if (!mounted) { echo.disconnect(); return }

        echoRef.current = echo

        echo.channel('dgtt-notifications')
          .listen('.NotificationCreated', (payload: any) => {
            const notification: DossierNotification = {
              id:             `${payload.type}-${payload.dossier_id}-${payload.timestamp}`,
              type:           payload.type as NotificationType,
              message:        payload.message,
              dossier_id:     payload.dossier_id,
              numero_dossier: payload.numero_dossier,
              timestamp:      payload.timestamp,
            }

            setNotifications((prev) => [notification, ...prev].slice(0, 8))
            setCount((prev) => prev + 1)
            playDingDong(notification.type)
            toast.success(notification.message, { duration: 4000 })
          })
      })
      .catch(() => {
        // Connexion WebSocket impossible — dégradation silencieuse
      })

    return () => {
      mounted = false
      try { echoRef.current?.leaveChannel('dgtt-notifications') } catch { /* noop */ }
      try { echoRef.current?.disconnect()                       } catch { /* noop */ }
    }
  }, [isEligible])

  // ── Fermeture au clic extérieur ────────────────────────────────────────────
  useEffect(() => {
    if (!isOpen) return

    function handleOutside(e: MouseEvent) {
      if (wrapperRef.current && !wrapperRef.current.contains(e.target as Node)) {
        setIsOpen(false)
      }
    }

    document.addEventListener('mousedown', handleOutside)
    return () => document.removeEventListener('mousedown', handleOutside)
  }, [isOpen])

  if (!isEligible) return null

  function handleToggle() {
    setIsOpen((prev) => !prev)
    setCount(0)
  }

  return (
    <div ref={wrapperRef} className="relative inline-flex items-center">

      {/* Bouton cloche */}
      <button
        type="button"
        onClick={handleToggle}
        className="relative inline-flex items-center justify-center w-11 h-11 rounded-full bg-white text-gray-700 shadow-sm border border-gray-200 hover:bg-gray-50 transition-colors"
        aria-label={`Notifications${count > 0 ? ` (${count})` : ''}`}
      >
        <Bell className={`w-5 h-5 ${count > 0 ? 'text-[#055f2d]' : 'text-gray-500'}`} />

        {count > 0 && (
          <span className="absolute -top-1 -right-1 min-w-[1.25rem] h-5 rounded-full bg-red-600 text-white text-[10px] font-bold flex items-center justify-center px-1 shadow">
            {count > 9 ? '9+' : count}
          </span>
        )}
      </button>

      {/* Panneau déroulant */}
      {isOpen && (
        <div className="absolute right-0 top-full mt-2 w-80 bg-white border border-gray-200 rounded-2xl shadow-xl z-50 overflow-hidden">

          {/* En-tête */}
          <div className="flex items-center justify-between px-4 py-3 border-b border-gray-100">
            <div className="flex items-center gap-2">
              <Bell className="w-4 h-4 text-gray-500" />
              <span className="text-sm font-semibold text-gray-900">Notifications</span>
            </div>
            <button
              type="button"
              onClick={() => setIsOpen(false)}
              className="text-gray-400 hover:text-gray-700 transition-colors"
            >
              <X className="w-4 h-4" />
            </button>
          </div>

          {/* Liste */}
          {notifications.length === 0 ? (
            <div className="flex flex-col items-center gap-2 py-8 text-gray-400">
              <Bell className="w-7 h-7 opacity-30" />
              <p className="text-sm">Aucune notification récente</p>
            </div>
          ) : (
            <ul className="divide-y divide-gray-100 max-h-96 overflow-y-auto">
              {notifications.map((n) => {
                const cfg  = CONFIG[n.type]
                const Icon = cfg.icon
                return (
                  <li key={n.id} className="flex items-start gap-3 px-4 py-3 hover:bg-gray-50 transition-colors">
                    <span className={`mt-0.5 inline-flex h-8 w-8 flex-shrink-0 items-center justify-center rounded-full ${cfg.iconBg} ${cfg.iconColor}`}>
                      <Icon className="w-4 h-4" />
                    </span>
                    <div className="min-w-0">
                      <p className="text-sm font-medium text-gray-900 leading-snug">{n.message}</p>
                      <p className="text-xs text-gray-400 mt-0.5">
                        {new Date(n.timestamp).toLocaleString('fr-FR', {
                          day:    '2-digit',
                          month:  '2-digit',
                          year:   'numeric',
                          hour:   '2-digit',
                          minute: '2-digit',
                        })}
                      </p>
                    </div>
                  </li>
                )
              })}
            </ul>
          )}

          {/* Pied */}
          {notifications.length > 0 && (
            <div className="px-4 py-2 border-t border-gray-100 bg-gray-50">
              <button
                type="button"
                onClick={() => { setNotifications([]); setIsOpen(false) }}
                className="text-xs text-gray-500 hover:text-gray-700 transition-colors"
              >
                Effacer toutes les notifications
              </button>
            </div>
          )}
        </div>
      )}
    </div>
  )
}
