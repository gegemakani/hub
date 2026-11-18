<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin \App\Models\Dossier
 */
class DossierResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'numero_dossier' => $this->numero_dossier,
            'type_service' => $this->type_service,
            'type_service_label' => $this->type_service_label,
            'statut' => $this->statut,
            'statut_label' => $this->statut_label,
            'motif_rejet' => $this->motif_rejet,
            'est_permis' => $this->est_permis,
            'est_carte_grise' => $this->est_carte_grise,
            'guichet_id' => $this->guichet_id,
            // Indique si l'utilisateur courant peut modifier ce dossier
            // Superviseur / administrateur → toujours vrai ; validateur → uniquement en_attente
            'peut_etre_modifie' => $request->user()?->peutModifierToutStatut()
                || $this->statut === 'en_attente',
            'date_soumission' => $this->date_soumission?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),

            // Relations conditionnelles (eager-loaded uniquement)
            'usager' => new UsagerResource($this->whenLoaded('usager')),
            'guichet' => new GuichetResource($this->whenLoaded('guichet')),
            'agent' => new UtilisateurResource($this->whenLoaded('agent')),
            'validation' => new ValidationResource($this->whenLoaded('validation')),
            'remise_provisoire' => new RemiseResource($this->whenLoaded('remiseProvisoire')),
            'remise_definitive' => new RemiseResource($this->whenLoaded('remiseDefinitive')),
            'carteGrise' => new CarteGriseResource($this->whenLoaded('carteGrise')),
            'permis' => new PermisResource($this->whenLoaded('permis')),
            'derniereReouverture' => new ReouvertureResource($this->whenLoaded('derniereReouverture')),
            // File d'appel (V1.1)
            'appels_count' => $this->whenCounted('appels'),
            'dernier_appel' => $this->whenLoaded('dernierAppel', fn () => $this->dernierAppel ? [
                'guichet'   => $this->dernierAppel->guichet,
                'origine'   => $this->dernierAppel->origine,
                'called_at' => $this->dernierAppel->called_at?->toIso8601String(),
            ] : null),
        ];
    }
}
