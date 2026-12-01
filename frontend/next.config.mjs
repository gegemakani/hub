/** @type {import('next').NextConfig} */
const nextConfig = {
  transpilePackages: ['pdfjs-dist'],

  // V1.2 : ne pas annoncer la technologie utilisée (en-tête X-Powered-By)
  poweredByHeader: false,

  webpack: (config) => {
    // pdfjs-dist tente de require('canvas') côté serveur — on l'ignore côté client
    config.resolve.alias['canvas'] = false
    return config
  },
  // Génère un bundle autonome pour Docker (node server.js)
  output: 'standalone',

  // Autoriser les images locales (public/) et l'API backend
  images: {
    unoptimized: true,  // pas de serveur d'optimisation requis pour les images statiques
  },

  async rewrites() {
    // INTERNAL_API_URL : utilisé par le serveur Next.js (Docker → service nginx)
    // NEXT_PUBLIC_API_URL : fallback dev local (http://localhost:8000)
    const apiBase =
      process.env.INTERNAL_API_URL ||
      process.env.NEXT_PUBLIC_API_URL ||
      'http://localhost:8000'

    return [
      {
        source:      '/api/:path*',
        destination: `${apiBase}/api/:path*`,
      },
      {
        // V1.2 — cookie CSRF de Sanctum (authentification SPA par cookie)
        source:      '/sanctum/:path*',
        destination: `${apiBase}/sanctum/:path*`,
      },
    ]
  },
}

export default nextConfig
