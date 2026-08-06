<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ReouvertureResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'               => $this->id,
            'dossier_id'       => $this->dossier_id,
            'raison'           => $this->raison,
            'preuve_image_url' => $this->preuve_image
                ? asset('storage/' . $this->preuve_image)
                : null,
            'date_reouverture' => $this->date_reouverture?->toIso8601String(),
            'superviseur'      => new UtilisateurResource($this->whenLoaded('superviseur')),
        ];
    }
}
