/**
 * Fabrique un client Laravel Echo connecté à Reverb (protocole Pusher).
 * À n'appeler que côté navigateur (guard typeof window).
 */
export async function createEcho() {
  if (typeof window === 'undefined') {
    throw new Error('Echo ne peut être utilisé que côté navigateur.')
  }

  const [{ default: Echo }, { default: Pusher }] = await Promise.all([
    import('laravel-echo'),
    import('pusher-js'),
  ])

  // pusher-js a besoin de trouver Pusher sur window
  ;(window as any).Pusher = Pusher

  return new Echo({
    broadcaster:        'reverb',
    key:                process.env.NEXT_PUBLIC_REVERB_APP_KEY  ?? 'dgtt-reverb-key',
    wsHost:             process.env.NEXT_PUBLIC_REVERB_HOST     || window.location.hostname,
    wsPort:             Number(process.env.NEXT_PUBLIC_REVERB_PORT   ?? 8080),
    wssPort:            Number(process.env.NEXT_PUBLIC_REVERB_PORT   ?? 8080),
    forceTLS:           (process.env.NEXT_PUBLIC_REVERB_SCHEME  ?? 'http') === 'https',
    enabledTransports:  ['ws', 'wss'],
    disableStats:       true,
    // V1.2 — canaux privés (supervision, guichet.{id}) : autorisation par la
    // session de l'agent (cookie HttpOnly + jeton CSRF), sous /api.
    authorizer: (channel: { name: string }) => ({
      authorize: (socketId: string, callback: (error: Error | null, data: any) => void) => {
        import('@/lib/api').then(({ default: api }) =>
          api.post('/api/broadcasting/auth', { socket_id: socketId, channel_name: channel.name })
            .then(({ data }) => callback(null, data))
            .catch((e) => callback(e instanceof Error ? e : new Error(String(e)), null)),
        )
      },
    }),
  } as any)
}
