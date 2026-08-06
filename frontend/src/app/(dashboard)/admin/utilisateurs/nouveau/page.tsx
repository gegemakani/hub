'use client'

import { useState, useEffect } from 'react'
import { useRouter } from 'next/navigation'
import { useAuth } from '@/hooks/useAuth'
import { adminApi } from '@/lib/api'
import api from '@/lib/api'
import toast from 'react-hot-toast'
import { ArrowLeft, UserPlus, Eye, EyeOff } from 'lucide-react'
import type { Guichet } from '@/types'

export default function NouvelUtilisateurPage() {
  const router = useRouter()
  const { isAdministrateur } = useAuth()

  const [guichets, setGuichets] = useState<Guichet[]>([])
  const [form, setForm] = useState({
    nom:        '',
    prenom:     '',
    email:      '',
    password:   '',
    role:       'guichetier' as 'guichetier' | 'validateur' | 'superviseur' | 'appelant',
    guichet_id: '' as string | number,
  })
  const [showPassword, setShowPassword] = useState(false)
  const [submitting, setSubmitting] = useState(false)
  const [errors, setErrors] = useState<Record<string, string[]>>({})

  useEffect(() => {
    api.get('/api/guichets').then(r => setGuichets(r.data.data ?? r.data)).catch(() => {})
  }, [])

  if (!isAdministrateur) return null

  function set(field: string, value: string | number) {
    setForm(prev => ({ ...prev, [field]: value }))
    setErrors(prev => ({ ...prev, [field]: [] }))
  }

  async function handleSubmit(e: React.FormEvent) {
    e.preventDefault()
    setSubmitting(true)
    setErrors({})
    try {
      const payload: Record<string, unknown> = {
        nom:        form.nom,
        prenom:     form.prenom,
        email:      form.email,
        password:   form.password,
        role:       form.role,
        guichet_id: Number(form.guichet_id),
      }
      await adminApi.create(payload as any)
      toast.success(`Compte de ${[form.prenom, form.nom].filter(Boolean).join(' ')} créé avec succès.`)
      router.push('/admin/utilisateurs')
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

  function fieldError(field: string) {
    const msgs = errors[field]
    if (!msgs?.length) return null
    return <p className="text-xs text-red-500 mt-1">{msgs[0]}</p>
  }

  return (
    <div className="max-w-xl">
      {/* Header */}
      <div className="flex items-center gap-3 mb-6">
        <button onClick={() => router.back()} className="btn-secondary py-2 px-2">
          <ArrowLeft className="w-4 h-4" />
        </button>
        <div>
          <h1 className="text-xl font-bold text-gray-900 flex items-center gap-2">
            <UserPlus className="w-5 h-5 text-[#055f2d]" /> Nouvel utilisateur
          </h1>
          <p className="text-sm text-gray-500">Créer un compte Guichetier, Validateur, Superviseur ou Appelant</p>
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

        {/* Email */}
        <div>
          <label className="label">Adresse email <span className="text-red-500">*</span></label>
          <input
            type="email"
            value={form.email}
            onChange={e => set('email', e.target.value)}
            className="input"
            placeholder="agent@dgtt.gov"
            required
          />
          {fieldError('email')}
        </div>

        {/* Mot de passe */}
        <div>
          <label className="label">Mot de passe <span className="text-red-500">*</span></label>
          <div className="relative">
            <input
              type={showPassword ? 'text' : 'password'}
              value={form.password}
              onChange={e => set('password', e.target.value)}
              className="input pr-10"
              placeholder="Minimum 8 caractères"
              required
              minLength={8}
            />
            <button
              type="button"
              onClick={() => setShowPassword(v => !v)}
              className="absolute right-3 top-1/2 -translate-y-1/2 text-gray-400 hover:text-gray-600"
            >
              {showPassword ? <EyeOff className="w-4 h-4" /> : <Eye className="w-4 h-4" />}
            </button>
          </div>
          {fieldError('password')}
        </div>

        {/* Rôle */}
        <div>
          <label className="label">Rôle <span className="text-red-500">*</span></label>
          <div className="grid grid-cols-2 gap-3">
            {(['guichetier', 'validateur', 'superviseur', 'appelant'] as const).map(r => {
              const labels: Record<string, string> = {
                guichetier:  'Guichetier',
                validateur:  'Validateur',
                superviseur: 'Superviseur',
                appelant:    'Appelant',
              }
              const descs: Record<string, string> = {
                guichetier:  'Crée les dossiers',
                validateur:  'Valide les dossiers',
                superviseur: 'Valide + PDF + Réouverture',
                appelant:    'Appel écran file d\'attente',
              }
              return (
                <label
                  key={r}
                  className={`flex flex-col p-3 rounded-lg border-2 cursor-pointer transition-all ${
                    form.role === r
                      ? 'border-[#055f2d] bg-green-50'
                      : 'border-gray-200 hover:border-gray-300'
                  }`}
                >
                  <input
                    type="radio"
                    name="role"
                    value={r}
                    checked={form.role === r}
                    onChange={() => set('role', r)}
                    className="sr-only"
                  />
                  <span className={`text-sm font-semibold ${form.role === r ? 'text-[#055f2d]' : 'text-gray-700'}`}>
                    {labels[r]}
                  </span>
                  <span className="text-xs text-gray-500 mt-0.5">{descs[r]}</span>
                </label>
              )
            })}
          </div>
          {fieldError('role')}
        </div>

        {/* Guichet — obligatoire pour tous les rôles */}
        <div>
          <label className="label">Guichet assigné <span className="text-red-500">*</span></label>
          <select
            value={form.guichet_id}
            onChange={e => set('guichet_id', e.target.value)}
            className="select"
            required
          >
            <option value="">-- Sélectionner un guichet --</option>
            {guichets.map(g => (
              <option key={g.id} value={g.id}>{g.libelle}</option>
            ))}
          </select>
          {fieldError('guichet_id')}
        </div>

        {/* Actions */}
        <div className="flex gap-3 justify-end pt-2 border-t border-gray-100">
          <button type="button" onClick={() => router.back()} className="btn-secondary">
            Annuler
          </button>
          <button type="submit" disabled={submitting} className="btn-primary">
            {submitting ? 'Création...' : 'Créer le compte'}
          </button>
        </div>
      </form>
    </div>
  )
}
