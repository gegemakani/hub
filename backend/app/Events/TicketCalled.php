<?php

namespace App\Events;

use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Broadcasted chaque fois qu'un usager est appelé à un guichet.
 *
 * Déclencheurs :
 *   - ValidationController::store()  → décision "rejete"
 *   - PdfController::dossier()       → impression superviseur
 */
class TicketCalled implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(
        public readonly string $numero,
        public readonly string $nom,
        public readonly string $guichet,
        public readonly bool   $priorite = false,
        public readonly ?string $calledAt = null,
        // V1.2 : texte annoncé (civilité + prénom + nom) pour les demandes de la borne
        public readonly ?string $annonce = null,
        // V1.2 : clé technique d'identité de l'appel (jamais affichée) :
        // numéro de dossier, ou « pre-{id} » pour une demande de la borne
        public readonly ?string $cle = null,
    ) {}

    public function broadcastOn(): array
    {
        return [new Channel('queue-display')];
    }

    public function broadcastAs(): string
    {
        return 'TicketCalled';
    }

    public function broadcastWith(): array
    {
        return [
            'numero'   => $this->numero,
            'nom'      => $this->nom,
            'guichet'  => $this->guichet,
            'priorite' => $this->priorite,
            'called_at' => $this->calledAt,
            'annonce'   => $this->annonce,
            'cle'       => $this->cle ?? $this->numero,
        ];
    }
}
