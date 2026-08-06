<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin \App\Models\PermisCategorie
 */
class PermisCategorieResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'             => $this->id,
            'categorie'      => $this->categorie,
            'description'    => $this->description,
            'numero_permis'  => $this->numero_permis,
            'date_obtention' => $this->date_obtention?->format('Y-m-d'),
            'departement'    => $this->departement,
        ];
    }
}
