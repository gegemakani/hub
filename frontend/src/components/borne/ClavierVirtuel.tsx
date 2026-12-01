'use client'

import { Delete, Space, ArrowBigUp } from 'lucide-react'
import { useState } from 'react'
import { cn } from '@/lib/utils'

/**
 * V1.2 — Clavier virtuel de la borne (AZERTY, accents usuels, pavé téléphone).
 * Grandes touches, retour visuel au toucher, aucune dépendance externe.
 */
const LIGNES_TEXTE = [
  ['A', 'Z', 'E', 'R', 'T', 'Y', 'U', 'I', 'O', 'P'],
  ['Q', 'S', 'D', 'F', 'G', 'H', 'J', 'K', 'L', 'M'],
  ['W', 'X', 'C', 'V', 'B', 'N', 'É', 'È', 'Ç', '-'],
]
const LIGNES_CHIFFRES = [['1', '2', '3'], ['4', '5', '6'], ['7', '8', '9'], ['+', '0', ' ']]

type Props = {
  mode: 'texte' | 'adresse' | 'telephone'
  onTouche: (c: string) => void
  onEffacer: () => void
}

export default function ClavierVirtuel({ mode, onTouche, onEffacer }: Props) {
  const [majuscules, setMajuscules] = useState(true)
  const touche = 'select-none rounded-xl bg-white border-2 border-gray-200 shadow-sm text-gray-900 font-bold active:scale-95 active:bg-green-100 active:border-[#055f2d] transition-transform'

  if (mode === 'telephone') {
    return (
      <div className="grid grid-cols-3 gap-3 max-w-md mx-auto">
        {LIGNES_CHIFFRES.flat().map((c) => (
          <button key={c === ' ' ? 'espace' : c} type="button" onClick={() => onTouche(c)} className={cn(touche, 'h-16 text-3xl')}>
            {c === ' ' ? <Space className="w-7 h-7 mx-auto" /> : c}
          </button>
        ))}
        <button type="button" onClick={onEffacer} className={cn(touche, 'h-16 col-span-3 text-xl bg-gray-100 flex items-center justify-center gap-2')}>
          <Delete className="w-6 h-6" /> Effacer
        </button>
      </div>
    )
  }

  const lignes = mode === 'adresse'
    ? [['1', '2', '3', '4', '5', '6', '7', '8', '9', '0'], ...LIGNES_TEXTE]
    : LIGNES_TEXTE
  const casse = (c: string) => (majuscules ? c : c.toLowerCase())

  return (
    <div className="space-y-2.5 max-w-4xl mx-auto">
      {lignes.map((ligne, i) => (
        <div key={i} className="flex justify-center gap-2">
          {ligne.map((c) => (
            <button key={c} type="button" onClick={() => onTouche(casse(c))} className={cn(touche, 'w-[8.5%] h-16 text-2xl')}>
              {casse(c)}
            </button>
          ))}
        </div>
      ))}
      <div className="flex justify-center gap-2">
        <button type="button" onClick={() => setMajuscules(!majuscules)}
          className={cn(touche, 'w-[15%] h-16 flex items-center justify-center', majuscules && 'bg-green-50 border-[#055f2d]')}>
          <ArrowBigUp className="w-7 h-7" />
        </button>
        <button type="button" onClick={() => onTouche("'")} className={cn(touche, 'w-[8.5%] h-16 text-2xl')}>&apos;</button>
        {mode === 'adresse' && (
          <button type="button" onClick={() => onTouche(',')} className={cn(touche, 'w-[8.5%] h-16 text-2xl')}>,</button>
        )}
        <button type="button" onClick={() => onTouche(' ')} className={cn(touche, 'flex-1 max-w-[40%] h-16 text-lg')}>Espace</button>
        <button type="button" onClick={onEffacer} className={cn(touche, 'w-[18%] h-16 bg-gray-100 flex items-center justify-center gap-2 text-lg')}>
          <Delete className="w-6 h-6" /> Effacer
        </button>
      </div>
    </div>
  )
}
