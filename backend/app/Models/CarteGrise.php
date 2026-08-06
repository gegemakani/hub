<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CarteGrise extends Model
{
    protected $table = 'cartes_grises';

    protected $fillable = [
        'dossier_id',
        // Véhicule
        'genre',
        'marque_vehicule',
        'type_vehicule',
        'numero_chassis',
        'source_energie',
        'puissance_admin',
        'places_assises',
        'annee_mise_circulation',
        // Anciens champs (conservés pour compatibilité)
        'immatriculation',
        'modele_vehicule',
        'annee_vehicule',
        'couleur',
        'usage',
        'ancienne_immatriculation',
        'motif_duplicata',
    ];

    protected function casts(): array
    {
        return [
            'annee_vehicule'         => 'integer',
            'annee_mise_circulation' => 'integer',
            'places_assises'         => 'integer',
        ];
    }

    public function dossier(): BelongsTo
    {
        return $this->belongsTo(Dossier::class);
    }
}
