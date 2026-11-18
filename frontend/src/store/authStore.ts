import { create } from 'zustand'
import { persist, createJSONStorage } from 'zustand/middleware'
import type { Utilisateur } from '@/types'

// ────────────────────────────────────────────────────────────────────────────
// Types
// ────────────────────────────────────────────────────────────────────────────

interface AuthState {
  token: string | null
  user:  Utilisateur | null
  // Actions
  setAuth:   (token: string, user: Utilisateur) => void
  clearAuth: () => void
  // Helpers de rôle (dérivés)
  isAdministrateur: () => boolean
  isGuichetier:     () => boolean
  isValidateur:     () => boolean
  isSuperviseur:    () => boolean
  isAppelant:       () => boolean
  peutValider:      () => boolean   // validateur + superviseur + administrateur
  peutImprimerPdf:  () => boolean   // superviseur + administrateur
  peutReouvrir:     () => boolean   // superviseur uniquement
  peutCreerDossier: () => boolean   // guichetier + superviseur + administrateur
  peutGererRemises: () => boolean   // superviseur + administrateur
  peutConsulterRapports: () => boolean // superviseur + administrateur
  peutChoisirGuichet:    () => boolean // superviseur + administrateur
  isAuthenticated:  () => boolean
}

// ────────────────────────────────────────────────────────────────────────────
// Store — persisté dans localStorage via Zustand persist middleware
// ────────────────────────────────────────────────────────────────────────────

export const useAuthStore = create<AuthState>()(
  persist(
    (set, get) => ({
      token: null,
      user:  null,

      setAuth: (token, user) => set({
        token,
        user: {
          ...user,
          role: String(user.role).trim().toLowerCase() as Utilisateur['role'],
        },
      }),

      clearAuth: () => set({ token: null, user: null }),

      // Dérivés — lus à partir de l'état courant
      isAdministrateur: () => {
        const role = String(get().user?.role ?? '').trim().toLowerCase()
        return role === 'administrateur'
      },
      isGuichetier:     () => {
        const role = String(get().user?.role ?? '').trim().toLowerCase()
        return role === 'guichetier'
      },
      isValidateur:     () => {
        const role = String(get().user?.role ?? '').trim().toLowerCase()
        return role === 'validateur'
      },
      isSuperviseur:    () => {
        const role = String(get().user?.role ?? '').trim().toLowerCase()
        return role === 'superviseur'
      },
      isAppelant:       () => {
        const role = String(get().user?.role ?? '').trim().toLowerCase()
        return role === 'appelant'
      },
      peutValider:      () => {
        const role = String(get().user?.role ?? '').trim().toLowerCase()
        return ['validateur', 'superviseur', 'administrateur'].includes(role)
      },
      peutImprimerPdf:  () => {
        const role = String(get().user?.role ?? '').trim().toLowerCase()
        return ['superviseur', 'administrateur'].includes(role)
      },
      peutCreerDossier: () => {
        const role = String(get().user?.role ?? '').trim().toLowerCase()
        return ['guichetier', 'superviseur', 'administrateur'].includes(role)
      },
      peutGererRemises: () => {
        const role = String(get().user?.role ?? '').trim().toLowerCase()
        return ['superviseur', 'administrateur'].includes(role)
      },
      peutConsulterRapports: () => {
        const role = String(get().user?.role ?? '').trim().toLowerCase()
        return ['superviseur', 'administrateur'].includes(role)
      },
      peutChoisirGuichet: () => {
        const role = String(get().user?.role ?? '').trim().toLowerCase()
        return ['superviseur', 'administrateur'].includes(role)
      },
      peutReouvrir:     () => {
        const role = String(get().user?.role ?? '').trim().toLowerCase()
        return role === 'superviseur'
      },
      isAuthenticated:  () => !!get().token && !!get().user,
    }),
    {
      name:    'dgtt-auth',       // clé localStorage
      storage: createJSONStorage(() => localStorage),
      // Ne persiste que le strict nécessaire
      partialize: (state) => ({ token: state.token, user: state.user }),
      onRehydrateStorage: () => (state) => {
        if (state?.user?.role) {
          state.user.role = String(state.user.role).trim().toLowerCase() as Utilisateur['role']
        }
      },
    }
  )
)
