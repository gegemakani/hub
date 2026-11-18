'use client'

import { useState, useEffect } from 'react'
import { useRouter } from 'next/navigation'
import toast from 'react-hot-toast'
import { useAuthStore } from '@/store/authStore'
import { authApi } from '@/lib/api'
import type { Utilisateur } from '@/types'

export function useAuth() {
  const router = useRouter()
  const {
    user, token, setAuth, clearAuth,
    isAdministrateur, isGuichetier, isValidateur, isSuperviseur,
    peutValider, peutImprimerPdf, peutReouvrir,
    peutCreerDossier, peutGererRemises, peutConsulterRapports, peutChoisirGuichet,
    isAuthenticated,
  } = useAuthStore()

  // Détecte la fin de l'hydratation Zustand (localStorage → state)
  const [hydrated, setHydrated] = useState(false)
  useEffect(() => { setHydrated(true) }, [])

  async function login(email: string, password: string): Promise<Utilisateur> {
    const { data } = await authApi.login(email, password)
    setAuth(data.token, data.utilisateur)
    return data.utilisateur
  }

  async function logout(): Promise<void> {
    try {
      await authApi.logout()
    } catch {
      // ignore — le token est peut-être déjà expiré
    } finally {
      clearAuth()
      toast.success('Vous avez été déconnecté.')
      router.replace('/login')
    }
  }

  return {
    user,
    token,
    login,
    logout,
    loading:          !hydrated,
    isAdministrateur: isAdministrateur(),
    isGuichetier:     isGuichetier(),
    isValidateur:     isValidateur(),
    isSuperviseur:    isSuperviseur(),
    peutValider:      peutValider(),
    peutImprimerPdf:  peutImprimerPdf(),
    peutReouvrir:     peutReouvrir(),
    peutCreerDossier: peutCreerDossier(),
    peutGererRemises: peutGererRemises(),
    peutConsulterRapports: peutConsulterRapports(),
    peutChoisirGuichet:    peutChoisirGuichet(),
    isAuthenticated:  isAuthenticated(),
  }
}
