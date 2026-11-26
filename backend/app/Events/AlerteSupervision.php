<?php

namespace App\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * V1.2 — Alerte destinée aux superviseurs : aucun guichet disponible,
 * agent déconnecté ou en pause avec des demandes affectées…
 */
class AlerteSupervision implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets;

    public const AUCUN_GUICHET       = 'aucun_guichet_disponible';
    public const AGENT_DECONNECTE    = 'agent_deconnecte_avec_demandes';
    public const AGENT_EN_PAUSE      = 'agent_en_pause_avec_demandes';

    public function __construct(
        public readonly string $type,
        public readonly string $message,
        public readonly array $contexte = [],
    ) {}

    public function broadcastOn(): array
    {
        return [new PrivateChannel('supervision')];
    }

    public function broadcastAs(): string
    {
        return 'AlerteSupervision';
    }

    public function broadcastWith(): array
    {
        return [
            'type'      => $this->type,
            'message'   => $this->message,
            'contexte'  => $this->contexte,
            'timestamp' => now()->toIso8601String(),
        ];
    }
}
