'use client'

import { useCallback, useEffect, useRef, useState } from 'react'
import Link from 'next/link'
import toast from 'react-hot-toast'
import { CheckCircle2, Coffee, Power, UserCheck, Loader2, Inbox } from 'lucide-react'
import { disponibiliteApi } from '@/lib/api'
import { createEcho } from '@/lib/echo'
import type { EtatDisponibilite, StatutDisponibilite } from '@/types'
import { cn, libelleGuichet } from '@/lib/utils'

/**
 * V1.2 — Contrôle de disponibilité de l'agent de guichet.
 *
 * Connexion ≠ disponibilité : l'agent connecté ne reçoit AUCUN usager tant
 * qu'il n'a pas cliqué sur « PASSER EN DISPONIBLE ». Le heartbeat (présence
 * technique) ne modifie jamais ce statut.
 */
/** Événement navigateur émis après une action qui modifie l'état de l'agent */
export const SIGNAL_DISPONIBILITE = 'dgtt:disponibilite'
export function signalerDisponibilite() {
  if (typeof window !== 'undefined') window.dispatchEvent(new Event(SIGNAL_DISPONIBILITE))
}

const STYLES: Record<StatutDisponibilite, { fond: string; texte: string; point: string }> = {
  disponible:              { fond: 'bg-green-50 border-green-300',  texte: 'text-green-800',  point: 'bg-green-500' },
  occupe:                  { fond: 'bg-blue-50 border-blue-300',    texte: 'text-blue-800',   point: 'bg-blue-500' },
  en_pause:                { fond: 'bg-amber-50 border-amber-300',  texte: 'text-amber-800',  point: 'bg-amber-500' },
  connecte_non_disponible: { fond: 'bg-gray-50 border-gray-300',    texte: 'text-gray-700',   point: 'bg-gray-400' },
  deconnecte:              { fond: 'bg-red-50 border-red-300',      texte: 'text-red-800',    point: 'bg-red-500' },
}

export default function DisponibiliteAgent({ onDemandesChange }: { onDemandesChange?: () => void } = {}) {
  const [etat, setEtat] = useState<EtatDisponibilite | null>(null)
  const [action, setAction] = useState<string | null>(null)
  const rappel = useRef(onDemandesChange)
  rappel.current = onDemandesChange

  const heartbeat = useCallback(async () => {
    try {
      const { data } = await disponibiliteApi.presence()
      setEtat(data)
    } catch { /* 401 géré par l'intercepteur */ }
  }, [])

  // Présence technique : au chargement puis toutes les N secondes
  useEffect(() => {
    heartbeat()
    const id = setInterval(heartbeat, (etat?.heartbeat ?? 30) * 1000)
    const auRetour = () => document.visibilityState === 'visible' && heartbeat()
    document.addEventListener('visibilitychange', auRetour)
    return () => { clearInterval(id); document.removeEventListener('visibilitychange', auRetour) }
  }, [heartbeat, etat?.heartbeat])

  // Signal local : une action de cette page a changé l'état (prise en charge, dossier créé…)
  useEffect(() => {
    const surSignal = () => heartbeat()
    window.addEventListener(SIGNAL_DISPONIBILITE, surSignal)
    return () => window.removeEventListener(SIGNAL_DISPONIBILITE, surSignal)
  }, [heartbeat])

  // Temps réel : changements d'état et nouvelles demandes sur le canal privé du guichet
  const guichetId = etat?.guichet?.id
  useEffect(() => {
    if (!guichetId) return
    let echo: any = null
    let actif = true
    createEcho().then((e) => {
      if (!actif) { e.disconnect(); return }
      echo = e
      e.private(`guichet.${guichetId}`)
        .listen('.DisponibiliteModifiee', () => heartbeat())
        .listen('.PreenregistrementMisAJour', (p: { evenement: string }) => {
          if (p.evenement === 'affectation' || p.evenement === 'reaffectation') {
            toast('Nouvelle demande préenregistrée affectée à votre guichet.', { icon: '🔔' })
          }
          heartbeat()
          rappel.current?.()
        })
    }).catch(() => { /* temps réel indisponible : le heartbeat assure la synchronisation */ })
    return () => { actif = false; echo?.disconnect() }
  }, [guichetId, heartbeat])

  async function executer(nom: string, appel: () => Promise<{ data: EtatDisponibilite }>) {
    setAction(nom)
    try {
      const { data } = await appel()
      setEtat(data)
    } catch (err: any) {
      toast.error(err?.response?.data?.message || 'Action impossible.')
    } finally {
      setAction(null)
    }
  }

  if (!etat?.concerne) return null
  const style = STYLES[etat.statut]
  const bouton = 'inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-semibold transition-colors disabled:opacity-50'

  return (
    <div className={cn('flex flex-wrap items-center gap-3 border rounded-xl px-4 py-2.5', style.fond)}>
      <span className={cn('w-2.5 h-2.5 rounded-full shrink-0', style.point, etat.statut === 'disponible' && 'animate-pulse')} />
      <div className={cn('text-sm', style.texte)}>
        {etat.statut === 'disponible' ? (
          <span className="font-bold">VOUS ÊTES DISPONIBLE</span>
        ) : etat.statut === 'connecte_non_disponible' ? (
          <span>Vous êtes connecté, mais vous ne recevez pas de nouveaux usagers.</span>
        ) : etat.statut === 'occupe' ? (
          <span className="font-semibold">OCCUPÉ — usager en cours de traitement</span>
        ) : etat.statut === 'en_pause' ? (
          <span className="font-semibold">EN PAUSE — aucune nouvelle demande</span>
        ) : (
          <span className="font-semibold">Connexion perdue — rechargez la page</span>
        )}
        {etat.guichet && <span className="ml-2 text-xs opacity-75">· {libelleGuichet(etat.guichet.numero)}</span>}
      </div>

      <div className="flex items-center gap-2 ml-auto">
        {etat.demandes.affectees > 0 && (
          <Link href="/preenregistrements" className={cn(bouton, 'bg-white border border-gray-200 text-gray-700 hover:bg-gray-50')}>
            <Inbox className="w-3.5 h-3.5" /> {etat.demandes.affectees} demande(s)
          </Link>
        )}
        {etat.statut !== 'disponible' && etat.statut !== 'deconnecte' && (
          <button
            onClick={() => executer('disponible', disponibiliteApi.disponible)}
            disabled={!!action}
            className={cn(bouton, 'bg-[#055f2d] text-white hover:bg-[#044a23]')}
          >
            {action === 'disponible' ? <Loader2 className="w-3.5 h-3.5 animate-spin" /> : <UserCheck className="w-3.5 h-3.5" />}
            PASSER EN DISPONIBLE
          </button>
        )}
        {(etat.statut === 'disponible' || etat.statut === 'occupe' || etat.statut === 'connecte_non_disponible') && (
          <button
            onClick={() => executer('pause', () => disponibiliteApi.pause())}
            disabled={!!action}
            className={cn(bouton, 'bg-amber-500 text-white hover:bg-amber-600')}
          >
            {action === 'pause' ? <Loader2 className="w-3.5 h-3.5 animate-spin" /> : <Coffee className="w-3.5 h-3.5" />}
            PASSER EN PAUSE
          </button>
        )}
        {(etat.statut === 'disponible' || etat.statut === 'en_pause') && (
          <button
            onClick={() => executer('terminer', disponibiliteApi.terminer)}
            disabled={!!action}
            className={cn(bouton, 'bg-white border border-gray-300 text-gray-700 hover:bg-gray-50')}
          >
            {action === 'terminer' ? <Loader2 className="w-3.5 h-3.5 animate-spin" /> : <Power className="w-3.5 h-3.5" />}
            TERMINER LA DISPONIBILITÉ
          </button>
        )}
        {etat.statut === 'disponible' && <CheckCircle2 className="w-4 h-4 text-green-600" />}
      </div>
    </div>
  )
}
