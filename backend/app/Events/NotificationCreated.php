<?php

namespace App\Events;

use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class NotificationCreated implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(
        public readonly string $type,
        public readonly string $message,
        public readonly int $dossier_id,
        public readonly string $numero_dossier,
        public readonly string $timestamp,
    ) {}

    public function broadcastOn(): array
    {
        return [new Channel('dgtt-notifications')];
    }

    public function broadcastAs(): string
    {
        return 'NotificationCreated';
    }

    public function broadcastWith(): array
    {
        return [
            'type' => $this->type,
            'message' => $this->message,
            'dossier_id' => $this->dossier_id,
            'numero_dossier' => $this->numero_dossier,
            'timestamp' => $this->timestamp,
        ];
    }
}
