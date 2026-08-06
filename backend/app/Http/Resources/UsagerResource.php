<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin \App\Models\Usager
 */
class UsagerResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'              => $this->id,
            'nom'             => $this->nom,
            'prenom'          => $this->prenom,
            'nom_complet'     => $this->nom_complet,
            'date_naissance'  => $this->date_naissance?->format('Y-m-d'),
            'lieu_naissance'  => $this->lieu_naissance,
            'nationalite'     => $this->nationalite,
            'adresse'         => $this->adresse,
            'telephone'       => $this->telephone,
            'numero_cni'      => $this->numero_cni,
            'profession'      => $this->profession,
            'created_at'      => $this->created_at?->toIso8601String(),

            // Chargé uniquement si la relation est eager-loadée
            'dossiers_count' => $this->whenCounted('dossiers'),
            'dossiers'       => DossierResource::collection($this->whenLoaded('dossiers')),
        ];
    }
}
