<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin \App\Models\Guichet
 */
class GuichetResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'      => $this->id,
            'numero'  => $this->numero,
            'libelle' => $this->libelle,
            'actif'   => $this->actif,
        ];
    }
}
