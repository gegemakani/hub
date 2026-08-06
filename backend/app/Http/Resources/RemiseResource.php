<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin \App\Models\Remise
 */
class RemiseResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'                  => $this->id,
            'type_remise'         => $this->type_remise,
            'type_remise_label'   => $this->type_remise_label,
            'est_definitif'       => $this->est_definitif,
            'reference_document'  => $this->reference_document,
            'observations'        => $this->observations,
            'nom_recepteur'       => $this->nom_recepteur,
            'telephone_recepteur' => $this->telephone_recepteur,
            'date_remise'         => $this->date_remise?->toIso8601String(),
            'agent'               => new UtilisateurResource($this->whenLoaded('agent')),
        ];
    }
}
