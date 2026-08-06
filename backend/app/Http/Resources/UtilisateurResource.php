<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use App\Http\Resources\GuichetResource;

/**
 * @mixin \App\Models\Utilisateur
 */
class UtilisateurResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $role = strtolower(trim((string) $this->role));

        return [
            'id'           => $this->id,
            'nom'          => $this->nom,
            'prenom'       => $this->prenom,
            'nom_complet'  => $this->nom_complet,
            'email'        => $this->email,
            'role'         => $role,
            'role_libelle' => $this->role_libelle,
            'guichet_id'   => $this->guichet_id,
            'guichet'      => new GuichetResource($this->whenLoaded('guichet')),
            'actif'        => $this->actif,
            'created_at'   => $this->created_at?->toIso8601String(),
        ];
    }
}
