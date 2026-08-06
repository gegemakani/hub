'use client'

import { useState } from 'react'
import { useRouter } from 'next/navigation'
import { usagersApi } from '@/lib/api'
import toast from 'react-hot-toast'
import { ArrowLeft, UserPlus } from 'lucide-react'
import type { StoreUsagerPayload } from '@/types'

export default function NouvelUsagerPage() {
  const router = useRouter()
  const [submitting, setSubmitting] = useState(false)
  const [errors, setErrors] = useState<Record<string, string[]>>({})

  const [form, setForm] = useState<StoreUsagerPayload>({
    nom:         '',
    prenom:      '',
    nationalite: 'Congolaise',
    adresse:     '',
    telephone:   '',
    numero_cni:  '',
  })

  function set(field: keyof StoreUsagerPayload, value: string) {
    setForm(prev => ({ ...prev, [field]: value }))
    setErrors(prev => ({ ...prev, [field]: [] }))
  }

  function fieldError(field: string) {
    const msgs = errors[field]
    if (!msgs?.length) return null
    return <p className="text-xs text-red-500 mt-1">{msgs[0]}</p>
  }

  async function handleSubmit(e: React.FormEvent) {
    e.preventDefault()
    setSubmitting(true)
    setErrors({})
    try {
      const { data } = await usagersApi.create(form)
      toast.success(`Usager ${data.data.nom_complet} créé avec succès.`)
      router.push('/usagers')
    } catch (err: any) {
      if (err?.response?.status === 422) {
        setErrors(err.response.data.errors ?? {})
      } else {
        toast.error(err?.response?.data?.message || 'Erreur lors de la création.')
      }
    } finally {
      setSubmitting(false)
    }
  }

  return (
    <div className="max-w-2xl">
      {/* Header */}
      <div className="flex items-center gap-3 mb-6">
        <button onClick={() => router.back()} className="btn-secondary py-2 px-2">
          <ArrowLeft className="w-4 h-4" />
        </button>
        <div>
          <h1 className="text-xl font-bold text-gray-900 flex items-center gap-2">
            <UserPlus className="w-5 h-5 text-[#055f2d]" /> Nouvel usager
          </h1>
          <p className="text-sm text-gray-500">Enregistrer un nouveau citoyen</p>
        </div>
      </div>

      <form onSubmit={handleSubmit} className="card space-y-5">

        {/* Prénom + Nom */}
        <div className="grid grid-cols-2 gap-4">
          <div>
            <label className="label">Prénom</label>
            <input
              value={form.prenom ?? ''}
              onChange={e => set('prenom', e.target.value)}
              className="input"
              placeholder="Jean-Paul"
            />
            {fieldError('prenom')}
          </div>
          <div>
            <label className="label">Nom <span className="text-red-500">*</span></label>
            <input
              value={form.nom}
              onChange={e => set('nom', e.target.value)}
              className="input"
              placeholder="MBEMBA"
              required
            />
            {fieldError('nom')}
          </div>
        </div>

        {/* Nationalité */}
        <div>
          <label className="label">Nationalité</label>
          <input
            value={form.nationalite ?? ''}
            onChange={e => set('nationalite', e.target.value)}
            className="input"
            placeholder="Congolaise"
          />
          {fieldError('nationalite')}
        </div>

        {/* Adresse */}
        <div>
          <label className="label">Adresse <span className="text-red-500">*</span></label>
          <input
            value={form.adresse}
            onChange={e => set('adresse', e.target.value)}
            className="input"
            placeholder="Rue Matsoua, Bacongo, Brazzaville"
            required
          />
          {fieldError('adresse')}
        </div>

        {/* Téléphone + CNI */}
        <div className="grid grid-cols-2 gap-4">
          <div>
            <label className="label">Téléphone</label>
            <input
              value={form.telephone ?? ''}
              onChange={e => set('telephone', e.target.value)}
              className="input"
              placeholder="+242 06 XXX XX XX"
            />
            {fieldError('telephone')}
          </div>
          <div>
            <label className="label">Numéro CNI</label>
            <input
              value={form.numero_cni ?? ''}
              onChange={e => set('numero_cni', e.target.value)}
              className="input"
              placeholder="1234567890"
            />
            {fieldError('numero_cni')}
          </div>
        </div>

        {/* Actions */}
        <div className="flex gap-3 justify-end pt-2 border-t border-gray-100">
          <button type="button" onClick={() => router.back()} className="btn-secondary">
            Annuler
          </button>
          <button type="submit" disabled={submitting} className="btn-primary">
            <UserPlus className="w-4 h-4" />
            {submitting ? 'Enregistrement...' : 'Enregistrer l\'usager'}
          </button>
        </div>
      </form>
    </div>
  )
}
