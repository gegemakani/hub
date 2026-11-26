import { create } from 'zustand'
import { persist, createJSONStorage } from 'zustand/middleware'
import type { Utilisateur } from '@/types'

// ────────────────────────────────────────────────────────────────────────────
// Types
// ────────────────────────────────────────────────────────────────────────────

interface AuthState {
  user:  Utilisateur | null
  // Actions
  setAuth:   (user: Utilisateur) => void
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
// Store — V1.2 : AUCUN jeton côté navigateur. L'authentification repose sur
// le cookie de session HttpOnly (Sanctum SPA). Seul le profil affiché
// (nom, rôle) est mémorisé ; il est revalidé par /api/auth/me au chargement
// et effacé à la première réponse 401.
// ────────────────────────────────────────────────────────────────────────────

export const useAuthStore = create<AuthState>()(
  persist(
    (set, get) => ({
      user:  null,

      setAuth: (user) => set({
        user: {
          ...user,
          role: String(user.role).trim().toLowerCase() as Utilisateur['role'],
        },
      }),

      clearAuth: () => set({ user: null }),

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
      isAuthenticated:  () => !!get().user,
    }),
    {
      name:    'dgtt-auth',       // clé localStorage
      storage: createJSONStorage(() => localStorage),
      // Ne persiste que le strict nécessaire
      partialize: (state) => ({ user: state.user }),
      onRehydrateStorage: () => (state) => {
        if (state?.user?.role) {
          state.user.role = String(state.user.role).trim().toLowerCase() as Utilisateur['role']
        }
      },
    }
  )
)
