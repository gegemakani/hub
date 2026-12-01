<?php

namespace App\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * V1.2 — Une demande préenregistrée a changé (création, affectation, appel…).
 * Charge utile volontairement minimale (aucune donnée personnelle) :
 * les écrans rechargent le détail par l'API, avec contrôle des droits.
 */
class PreenregistrementMisAJour implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets;

    public function __construct(
        public readonly int $preenregistrementId,
        public readonly string $statut,
        public readonly ?int $guichetId,
        public readonly ?int $ancienGuichetId,
        public readonly string $evenement,
    ) {}

    public function broadcastOn(): array
    {
        $canaux = [new PrivateChannel('supervision')];
        foreach (array_unique(array_filter([$this->guichetId, $this->ancienGuichetId])) as $g) {
            $canaux[] = new PrivateChannel("guichet.{$g}");
        }

        return $canaux;
    }

    public function broadcastAs(): string
    {
        return 'PreenregistrementMisAJour';
    }

    public function broadcastWith(): array
    {
        return [
            'id'         => $this->preenregistrementId,
            'statut'     => $this->statut,
            'guichet_id' => $this->guichetId,
            'evenement'  => $this->evenement,
        ];
    }
}
