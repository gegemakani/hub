'use client'

import { useEffect } from 'react'
import { useRouter, usePathname } from 'next/navigation'
import Link from 'next/link'
import { useAuth } from '@/hooks/useAuth'
import {
  LayoutDashboard, FolderOpen, LogOut, Truck,
  ClipboardCheck, ChevronRight, UserCog, PackageCheck, BarChart3, PhoneCall,
  PieChart, Store, ScrollText, Inbox, Activity, MonitorSmartphone,
} from 'lucide-react'
import { cn } from '@/lib/utils'
import NotificationBell from '@/components/NotificationBell'
import DisponibiliteAgent from '@/components/DisponibiliteAgent'
import { authApi } from '@/lib/api'
import { useAuthStore } from '@/store/authStore'
import type { Utilisateur } from '@/types'

const navItems = [
  {
    href: '/dashboard',
    label: 'Tableau de bord',
    icon: LayoutDashboard,
    roles: ['guichetier', 'validateur', 'superviseur', 'administrateur'],
  },
  {
    href: '/dossiers',
    label: 'Dossiers',
    icon: FolderOpen,
    roles: ['guichetier', 'validateur', 'superviseur', 'administrateur'],
  },
  {
    href: '/preenregistrements',
    label: 'Demandes préenregistrées',
    icon: Inbox,
    roles: ['guichetier', 'superviseur', 'administrateur'],
  },
  {
    href: '/supervision',
    label: 'Supervision accueil',
    icon: Activity,
    roles: ['superviseur', 'administrateur'],
  },
  {
    href: '/validations',
    label: 'Validations',
    icon: ClipboardCheck,
    roles: ['validateur', 'superviseur', 'administrateur'],
  },
  {
    href: '/sorties',
    label: 'Sorties',
    icon: PackageCheck,
    roles: ['superviseur', 'administrateur'],
  },
  {
    href: '/rapport',
    label: 'Rapport',
    icon: BarChart3,
    roles: ['superviseur', 'administrateur'],
  },
  {
    href: '/admin/statistiques',
    label: 'Statistiques & BI',
    icon: PieChart,
    roles: ['administrateur'],
  },
  {
    href: '/admin/utilisateurs',
    label: 'Utilisateurs',
    icon: UserCog,
    roles: ['administrateur'],
  },
  {
    href: '/admin/guichets',
    label: 'Guichets',
    icon: Store,
    roles: ['administrateur'],
  },
  {
    href: '/admin/bornes',
    label: "Bornes d'accueil",
    icon: MonitorSmartphone,
    roles: ['administrateur'],
  },
  {
    href: '/admin/journal',
    label: "Journal d'audit",
    icon: ScrollText,
    roles: ['administrateur'],
  },
  {
    href: '/appel',
    label: 'Appel usagers',
    icon: PhoneCall,
    roles: ['guichetier', 'validateur', 'superviseur', 'administrateur', 'appelant'],
  },
]

const ROLE_LABELS: Record<string, string> = {
  administrateur: 'Administrateur',
  guichetier: 'Guichetier',
  validateur: 'Validateur',
  superviseur: 'Superviseur',
  appelant: 'Appelant',
}

export default function DashboardLayout({ children }: { children: React.ReactNode }) {
  const { user, loading, logout } = useAuth()
  const router = useRouter()
  const pathname = usePathname()
  const role = String(user?.role ?? '').trim().toLowerCase()

  useEffect(() => {
    if (loading) return
    if (!user) {
      router.replace('/login')
      return
    }
    // V1.1 : l'administrateur a accès à tous les écrans métier (plus de redirection).
    // Redirect appelant to their dedicated page
    if (role === 'appelant' && pathname !== '/appel') {
      router.replace('/appel')
    }
  }, [user, loading, logout, router, pathname, role])

  // V1.2 : le profil mémorisé n'est qu'un cache d'affichage. Au chargement,
  // la session (cookie HttpOnly) est revalidée auprès du serveur ; un 401
  // efface le profil et renvoie vers /login (intercepteur api.ts).
  useEffect(() => {
    if (loading) return
    authApi.me()
      .then(({ data }) => {
        const profil = (data?.data ?? data) as Utilisateur
        if (profil?.id) useAuthStore.getState().setAuth(profil)
      })
      .catch(() => { /* 401 géré par l'intercepteur */ })
  }, [loading])

  if (loading || !user) {
    return (
      <div className="min-h-screen flex items-center justify-center bg-gray-50">
        <div className="flex flex-col items-center gap-3">
          <div className="w-8 h-8 border-4 border-[#055f2d] border-t-transparent rounded-full animate-spin" />
          <p className="text-sm text-gray-500">Chargement...</p>
        </div>
      </div>
    )
  }

  const filteredNav = navItems.filter(n => n.roles.includes(role))

  return (
    <div className="min-h-screen flex bg-gray-50">
      {/* Sidebar */}
      <aside className="w-64 bg-[#055f2d] flex flex-col fixed inset-y-0 left-0 z-50">
        {/* Logo */}
        <div className="p-5 border-b border-white/10">
          <div className="flex items-center gap-3">
            <div className="w-9 h-9 bg-white rounded-lg flex items-center justify-center flex-shrink-0">
              <Truck className="w-5 h-5 text-[#055f2d]" />
            </div>
            <div>
              <p className="text-white font-bold text-sm leading-tight">DGTT Hub</p>
              <p className="text-blue-300 text-xs">Gestion Usagers</p>
            </div>
          </div>
        </div>

        {/* Navigation */}
        <nav className="flex-1 p-4 space-y-1">
          {filteredNav.map((item) => {
            const active = pathname === item.href || (item.href !== '/dashboard' && pathname.startsWith(item.href))
            return (
              <Link
                key={item.href}
                href={item.href}
                className={cn(
                  'flex items-center gap-3 px-3 py-2.5 rounded-lg text-sm font-medium transition-colors group',
                  active
                    ? 'bg-white/15 text-white'
                    : 'text-blue-200 hover:bg-white/10 hover:text-white'
                )}
              >
                <item.icon className="w-4 h-4 flex-shrink-0" />
                <span className="flex-1">{item.label}</span>
                {active && <ChevronRight className="w-3 h-3 opacity-60" />}
              </Link>
            )
          })}
        </nav>

        {/* User */}
        <div className="p-4 border-t border-white/10">
          <div className="flex items-center gap-3 mb-3">
            <div className="w-8 h-8 rounded-full bg-amber-400 flex items-center justify-center flex-shrink-0">
              <span className="text-xs font-bold text-amber-900">
                {user.prenom?.[0]}{user.nom[0]}
              </span>
            </div>
            <div className="flex-1 min-w-0">
              <p className="text-white text-xs font-medium truncate">{[user.prenom, user.nom].filter(Boolean).join(' ')}</p>
              <p className="text-blue-300 text-xs truncate">
                {ROLE_LABELS[user.role] ?? user.role}
              </p>
            </div>
          </div>
          <button
            onClick={logout}
            className="flex items-center gap-2 w-full px-3 py-2 text-sm text-red-300 hover:text-red-100 hover:bg-red-500/20 rounded-lg transition-colors"
          >
            <LogOut className="w-4 h-4" />
            Déconnexion
          </button>
        </div>
      </aside>

      {/* Main */}
      <main className="flex-1 ml-64 min-h-screen">
        <div className="max-w-7xl mx-auto p-6">
          <div className="flex items-center justify-end gap-4 mb-5">
            {/* V1.2 : disponibilité explicite (agents de guichet uniquement) */}
            <div className="flex-1 min-w-0"><DisponibiliteAgent /></div>
            <NotificationBell />
          </div>
          {children}
        </div>
      </main>
    </div>
  )
}
