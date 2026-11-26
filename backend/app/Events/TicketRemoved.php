<?php

namespace App\Events;

use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class TicketRemoved implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(
        public readonly string $numero,
        public readonly ?string $removedAt = null,
        public readonly ?string $cle = null,   // V1.2 : clé technique (voir TicketCalled)
    ) {}

    public function broadcastOn(): array
    {
        return [new Channel('queue-display')];
    }

    public function broadcastAs(): string
    {
        return 'TicketRemoved';
    }

    public function broadcastWith(): array
    {
        return [
            'numero' => $this->numero,
            'removed_at' => $this->removedAt,
            'cle' => $this->cle ?? $this->numero,
        ];
    }
}
