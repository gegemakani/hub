<?php

namespace App\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * V1.2 — Changement d'état d'un agent (connexion, disponibilité, pause…).
 * Canaux privés : supervision + guichet de l'agent.
 */
class DisponibiliteModifiee implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets;

    public function __construct(
        public readonly int $utilisateurId,
        public readonly ?int $guichetId,
        public readonly ?string $ancienStatut,
        public readonly string $statut,
        public readonly string $origine,
        public readonly string $depuis,
    ) {}

    public function broadcastOn(): array
    {
        $canaux = [new PrivateChannel('supervision')];
        if ($this->guichetId) {
            $canaux[] = new PrivateChannel("guichet.{$this->guichetId}");
        }

        return $canaux;
    }

    public function broadcastAs(): string
    {
        return 'DisponibiliteModifiee';
    }

    public function broadcastWith(): array
    {
        return [
            'utilisateur_id' => $this->utilisateurId,
            'guichet_id'     => $this->guichetId,
            'ancien_statut'  => $this->ancienStatut,
            'statut'         => $this->statut,
            'origine'        => $this->origine,
            'depuis'         => $this->depuis,
        ];
    }
}
