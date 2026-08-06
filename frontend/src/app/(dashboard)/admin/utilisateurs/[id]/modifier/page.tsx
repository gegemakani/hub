'use client'

import { useState, useEffect } from 'react'
import { useParams, useRouter } from 'next/navigation'
import { useAuth } from '@/hooks/useAuth'
import { adminApi } from '@/lib/api'
import api from '@/lib/api'
import toast from 'react-hot-toast'
import { ArrowLeft, Save, Eye, EyeOff } from 'lucide-react'
import type { Utilisateur, Guichet } from '@/types'

const ROLES = [
  { value: 'guichetier',  label: 'Guichetier',  desc: 'Crée les dossiers' },
  { value: 'validateur',  label: 'Validateur',  desc: 'Valide les dossiers' },
  { value: 'superviseur', label: 'Superviseur', desc: 'Valide + PDF + Réouverture' },
]

export default function ModifierUtilisateurPage() {
  const { id } = useParams()
  const router = useRouter()
  const { isAdministrateur } = useAuth()

  const [user, setUser]       = useState<Utilisateur | null>(null)
  const [guichets, setGuichets] = useState<Guichet[]>([])
  const [loading, setLoading] = useState(true)

  const [nom, setNom]           = useState('')
  const [prenom, setPrenom]     = useState('')
  const [email, setEmail]       = useState('')
  const [role, setRole]         = useState('')
  const [guichetId, setGuichetId] = useState<string>('')
  const [actif, setActif]       = useState(true)
  const [password, setPassword] = useState('')
  const [showPassword, setShowPassword] = useState(false)
  const [submitting, setSubmitting] = useState(false)
  const [errors, setErrors]     = useState<Record<string, string[]>>({})

  useEffect(() => {
    Promise.all([
      adminApi.list({ per_page: 200 }),
      api.get('/api/guichets'),
    ]).then(([usersRes, guichetsRes]) => {
      const found = usersRes.data.data.find((u: Utilisateur) => u.id === Number(id))
      if (found) {
        setUser(found)
        setNom(found.nom)
        setPrenom(found.prenom ?? '')
        setEmail(found.email)
        setRole(found.role)
        setActif(found.actif)
        setGuichetId(found.guichet_id ? String(found.guichet_id) : '')
      }
      setGuichets(guichetsRes.data.data ?? guichetsRes.data)
    }).finally(() => setLoading(false))
  }, [id])

  if (!isAdministrateur) return null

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
      const payload: Record<string, unknown> = { nom, prenom, email, role, actif, guichet_id: Number(guichetId) || null }
      if (password.trim()) payload.password = password
      await adminApi.update(Number(id), payload as any)
      toast.success('Compte mis à jour avec succès.')
      router.push('/admin/utilisateurs')
    } catch (err: any) {
      if (err?.response?.status === 422) {
        setErrors(err.response.data.errors ?? {})
      } else {
        toast.error(err?.response?.data?.message || 'Erreur lors de la mise à jour.')
      }
    } finally {
      setSubmitting(false)
    }
  }

  if (loading) return (
    <div className="flex items-center justify-center h-64">
      <div className="w-6 h-6 border-2 border-[#055f2d] border-t-transparent rounded-full animate-spin" />
    </div>
  )

  if (!user) return (
    <div className="text-center py-16 text-gray-500">Utilisateur introuvable.</div>
  )

  return (
    <div className="max-w-xl">
      <div className="flex items-center gap-3 mb-6">
        <button onClick={() => router.back()} className="btn-secondary py-2 px-2">
          <ArrowLeft className="w-4 h-4" />
        </button>
        <div>
          <h1 className="text-xl font-bold text-gray-900">Modifier le compte</h1>
          <p className="text-sm text-gray-500">{[user.prenom, user.nom].filter(Boolean).join(' ')}</p>
        </div>
      </div>

      <form onSubmit={handleSubmit} className="card space-y-5">

        <div className="grid grid-cols-2 gap-4">
          <div>
            <label className="label">Prénom</label>
            <input value={prenom} onChange={e => setPrenom(e.target.value)} className="input" />
            {fieldError('prenom')}
          </div>
          <div>
            <label className="label">Nom <span className="text-red-500">*</span></label>
            <input value={nom} onChange={e => setNom(e.target.value)} className="input" required />
            {fieldError('nom')}
          </div>
        </div>

        <div>
          <label className="label">Adresse email <span className="text-red-500">*</span></label>
          <input type="email" value={email} onChange={e => setEmail(e.target.value)} className="input" required />
          {fieldError('email')}
        </div>

        <div>
          <label className="label">Rôle <span className="text-red-500">*</span></label>
          <div className="grid grid-cols-3 gap-3">
            {ROLES.map(r => (
              <label
                key={r.value}
                className={`flex flex-col p-3 rounded-lg border-2 cursor-pointer transition-all ${
                  role === r.value ? 'border-[#055f2d] bg-green-50' : 'border-gray-200 hover:border-gray-300'
                }`}
              >
                <input type="radio" name="role" value={r.value} checked={role === r.value} onChange={() => setRole(r.value)} className="sr-only" />
                <span className={`text-sm font-semibold ${role === r.value ? 'text-[#055f2d]' : 'text-gray-700'}`}>{r.label}</span>
                <span className="text-xs text-gray-500 mt-0.5">{r.desc}</span>
              </label>
            ))}
          </div>
          {fieldError('role')}
        </div>

        {/* Guichet — obligatoire pour tous les rôles */}
        <div>
          <label className="label">Guichet assigné <span className="text-red-500">*</span></label>
          <select
            value={guichetId}
            onChange={e => setGuichetId(e.target.value)}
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

        <div>
          <label className="label">Statut du compte</label>
          <div className="flex gap-3">
            {[{ v: true, l: 'Actif' }, { v: false, l: 'Inactif' }].map(({ v, l }) => (
              <label key={l} className={`flex items-center gap-2 px-4 py-2.5 rounded-lg border-2 cursor-pointer transition-all ${
                actif === v ? 'border-[#055f2d] bg-green-50 text-[#055f2d] font-semibold' : 'border-gray-200 text-gray-600'
              }`}>
                <input type="radio" checked={actif === v} onChange={() => setActif(v)} className="sr-only" />
                {l}
              </label>
            ))}
          </div>
        </div>

        <div>
          <label className="label">Nouveau mot de passe <span className="text-gray-400 font-normal">(laisser vide pour ne pas changer)</span></label>
          <div className="relative">
            <input
              type={showPassword ? 'text' : 'password'}
              value={password}
              onChange={e => setPassword(e.target.value)}
              className="input pr-10"
              placeholder="Minimum 8 caractères"
              minLength={password ? 8 : undefined}
            />
            <button type="button" onClick={() => setShowPassword(v => !v)} className="absolute right-3 top-1/2 -translate-y-1/2 text-gray-400 hover:text-gray-600">
              {showPassword ? <EyeOff className="w-4 h-4" /> : <Eye className="w-4 h-4" />}
            </button>
          </div>
          {fieldError('password')}
        </div>

        <div className="flex gap-3 justify-end pt-2 border-t border-gray-100">
          <button type="button" onClick={() => router.back()} className="btn-secondary">Annuler</button>
          <button type="submit" disabled={submitting} className="btn-primary">
            <Save className="w-4 h-4" />
            {submitting ? 'Enregistrement...' : 'Enregistrer'}
          </button>
        </div>
      </form>
    </div>
  )
}
