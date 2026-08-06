<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin \App\Models\CarteGrise
 */
class CarteGriseResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'                       => $this->id,
            'genre'                    => $this->genre,
            'marque_vehicule'          => $this->marque_vehicule,
            'type_vehicule'            => $this->type_vehicule,
            'numero_chassis'           => $this->numero_chassis,
            'source_energie'           => $this->source_energie,
            'puissance_admin'          => $this->puissance_admin,
            'places_assises'           => $this->places_assises,
            'annee_mise_circulation'   => $this->annee_mise_circulation,
            'ancienne_immatriculation' => $this->ancienne_immatriculation,
            'motif_duplicata'          => $this->motif_duplicata,
        ];
    }
}
