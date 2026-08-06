import type { Metadata } from 'next'
import localFont from 'next/font/local'
import { Toaster } from 'react-hot-toast'
import './globals.css'

const inter = localFont({
  src: [
    { path: '../fonts/Inter-Regular.woff2',    weight: '400', style: 'normal' },
    { path: '../fonts/Inter-Medium.woff2',     weight: '500', style: 'normal' },
    { path: '../fonts/Inter-SemiBold.woff2',   weight: '600', style: 'normal' },
    { path: '../fonts/Inter-Bold.woff2',       weight: '700', style: 'normal' },
  ],
  variable: '--font-inter',
})

export const metadata: Metadata = {
  title: 'DGTT Hub — Gestion des Usagers',
  description: 'Système de gestion des usagers de la Direction Générale des Transports Terrestres',
  icons: {
    icon: '/armoirie.png',
    shortcut: '/armoirie.png',
    apple: '/armoirie.png',
  },
}

export default function RootLayout({ children }: { children: React.ReactNode }) {
  return (
    <html lang="fr">
      <body className={inter.className}>
        {children}
        <Toaster
          position="top-right"
          toastOptions={{
            duration: 4000,
            style: { fontSize: '14px' },
          }}
        />
      </body>
    </html>
  )
}
