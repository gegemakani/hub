<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin \App\Models\Validation
 */
class ValidationResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'              => $this->id,
            'decision'        => $this->decision,
            'decision_label'  => $this->decision_label,
            'est_valide'      => $this->est_valide,
            'commentaire'     => $this->commentaire,
            'date_validation' => $this->date_validation?->toIso8601String(),
            'superviseur'     => new UtilisateurResource($this->whenLoaded('superviseur')),
        ];
    }
}
