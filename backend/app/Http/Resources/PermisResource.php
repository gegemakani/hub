<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin \App\Models\Permis
 */
class PermisResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'                   => $this->id,
            'ancien_numero_permis' => $this->ancien_numero_permis,
            'motif_duplicata'      => $this->motif_duplicata,
            'codification'         => $this->codification,
            'liste_categories'     => $this->relationLoaded('categories') ? $this->liste_categories : '',
            'categories'           => $this->relationLoaded('categories')
                                        ? $this->categories->map(fn ($c) => [
                                            'id'             => $c->id,
                                            'categorie'      => trim($c->categorie),
                                            'description'    => trim($c->description),
                                            'numero_permis'  => $c->numero_permis,
                                            'date_obtention' => $c->date_obtention?->format('Y-m-d'),
                                            'departement'    => $c->departement,
                                          ])->values()->all()
                                        : [],
        ];
    }
}
