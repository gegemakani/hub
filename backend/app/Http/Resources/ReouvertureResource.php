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
            // V1.2 : URL de l'API authentifiée et journalisée (plus d'URL publique /storage)
            'preuve_image_url' => $this->preuve_image
                ? '/api/dossiers/' . $this->dossier_id . '/reouvertures/' . $this->id . '/preuve'
                : null,
            'date_reouverture' => $this->date_reouverture?->toIso8601String(),
            'superviseur'      => new UtilisateurResource($this->whenLoaded('superviseur')),
        ];
    }
}
