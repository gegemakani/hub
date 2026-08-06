'use client'

import { useState } from 'react'
import { useRouter } from 'next/navigation'
import { useForm } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { z } from 'zod'
import { Eye, EyeOff, Lock, Mail } from 'lucide-react'
import Image from 'next/image'
import { useAuth } from '@/hooks/useAuth'

const schema = z.object({
  email:    z.string().email('Email invalide'),
  password: z.string().min(1, 'Mot de passe requis'),
})

type FormData = z.infer<typeof schema>

export default function LoginPage() {
  const [showPwd, setShowPwd] = useState(false)
  const [loading, setLoading] = useState(false)
  const [message, setMessage] = useState<{ type: 'success' | 'error'; text: string } | null>(null)
  const { login } = useAuth()
  const router = useRouter()

  const { register, handleSubmit, formState: { errors } } = useForm<FormData>({
    resolver: zodResolver(schema),
  })

  async function onSubmit(data: FormData) {
    setLoading(true)
    try {
      const user = await login(data.email, data.password)
      setMessage({ type: 'success', text: `Bienvenue, ${user.prenom || user.nom} !` })
      router.push(user.role === 'administrateur' ? '/admin/utilisateurs' : '/dashboard')
    } catch (err: any) {
      setMessage({ type: 'error', text: err?.response?.data?.message || 'Identifiants incorrects.' })
    } finally {
      setLoading(false)
    }
  }

  return (
    <div className="min-h-screen relative flex items-center justify-center">

      {/* Arrière-plan */}
      <div className="absolute inset-0 z-0">
        <Image
          src="/background.png"
          alt="DGTT"
          fill
          className="object-cover"
          priority
        />
        <div className="absolute inset-0 bg-black/50" />
      </div>

      {/* Contenu centré — largeur fixe 560px */}
      <div className="relative z-10 px-4" style={{ width: '100%', maxWidth: '560px' }}>

        {/* Logo */}
        <div className="flex justify-center mb-8">
          <Image
            src="/logo.png"
            alt="DGTT — Direction Générale des Transports Terrestres"
            width={300}
            height={100}
            className="object-contain drop-shadow-lg"
            priority
          />
        </div>

        {/* Card connexion */}
        <div className="bg-white rounded-2xl shadow-2xl" style={{ padding: '48px' }}>
          <h2 className="text-2xl font-bold text-gray-800 mb-8 text-center">
            Connexion
          </h2>

          <form onSubmit={handleSubmit(onSubmit)} className="space-y-6">

            {/* Email */}
            <div>
              <label className="block text-sm font-medium text-gray-700 mb-2">
                Adresse email
              </label>
              <div className="relative">
                <Mail className="absolute left-4 top-1/2 -translate-y-1/2 w-5 h-5 text-gray-400" />
                <input
                  {...register('email')}
                  type="email"
                  placeholder="agent@dgtt.gov"
                  autoComplete="email"
                  style={{ paddingLeft: '44px', paddingTop: '14px', paddingBottom: '14px', fontSize: '16px' }}
                  className="w-full border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-[#055f2d] focus:border-transparent transition"
                />
              </div>
              {errors.email && (
                <p className="text-red-500 text-sm mt-1">{errors.email.message}</p>
              )}
            </div>

            {/* Mot de passe */}
            <div>
              <label className="block text-sm font-medium text-gray-700 mb-2">
                Mot de passe
              </label>
              <div className="relative">
                <Lock className="absolute left-4 top-1/2 -translate-y-1/2 w-5 h-5 text-gray-400" />
                <input
                  {...register('password')}
                  type={showPwd ? 'text' : 'password'}
                  placeholder="••••••••"
                  autoComplete="current-password"
                  style={{ paddingLeft: '44px', paddingRight: '44px', paddingTop: '14px', paddingBottom: '14px', fontSize: '16px' }}
                  className="w-full border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-[#055f2d] focus:border-transparent transition"
                />
                <button
                  type="button"
                  onClick={() => setShowPwd(!showPwd)}
                  className="absolute right-4 top-1/2 -translate-y-1/2 text-gray-400 hover:text-gray-600"
                >
                  {showPwd ? <EyeOff className="w-5 h-5" /> : <Eye className="w-5 h-5" />}
                </button>
              </div>
              {errors.password && (
                <p className="text-red-500 text-sm mt-1">{errors.password.message}</p>
              )}
            </div>

            {/* Bouton */}
            <button
              type="submit"
              disabled={loading}
              style={{ paddingTop: '14px', paddingBottom: '14px', fontSize: '16px' }}
              className="w-full flex items-center justify-center gap-2 bg-[#055f2d] text-white rounded-lg font-semibold hover:bg-[#044a23] focus:outline-none focus:ring-2 focus:ring-[#055f2d] focus:ring-offset-2 transition-colors disabled:opacity-50 disabled:cursor-not-allowed"
            >
              {loading ? 'Connexion...' : 'Se connecter'}
            </button>
          </form>

          {/* Message retour */}
          {message && (
            <div className={`mt-5 p-4 rounded-lg text-sm text-center font-medium ${
              message.type === 'success'
                ? 'bg-green-50 text-green-700 border border-green-200'
                : 'bg-red-50 text-red-700 border border-red-200'
            }`}>
              {message.text}
            </div>
          )}
        </div>

        {/* Pied de page */}
        <p className="text-center text-white/60 text-xs mt-6">
          © {new Date().getFullYear()} Direction Générale des Transports Terrestres — République du Congo
        </p>
      </div>
    </div>
  )
}
