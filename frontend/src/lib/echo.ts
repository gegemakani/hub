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
  })
}
