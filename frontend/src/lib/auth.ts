import Cookies from 'js-cookie'
import type { Utilisateur } from '@/types'

export function getToken(): string | undefined {
  return Cookies.get('dgtt_token')
}

export function getUser(): Utilisateur | null {
  const raw = Cookies.get('dgtt_user')
  if (!raw) return null
  try { return JSON.parse(raw) } catch { return null }
}

export function setAuth(token: string, user: Utilisateur): void {
  Cookies.set('dgtt_token', token, { expires: 7 })
  Cookies.set('dgtt_user', JSON.stringify(user), { expires: 7 })
}

export function clearAuth(): void {
  Cookies.remove('dgtt_token')
  Cookies.remove('dgtt_user')
}

export function isAuthenticated(): boolean {
  return !!getToken()
}
