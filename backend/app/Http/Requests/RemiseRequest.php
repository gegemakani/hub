<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RemiseRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Superviseur et administrateur (V1.1)
        return $this->user()?->peutGererRemises() ?? false;
    }

    public function rules(): array
    {
        return [
            'type_remise'         => ['required', Rule::in(['provisoire', 'definitif'])],
            'reference_document'  => ['nullable', 'string', 'max:100'],
            'observations'        => ['nullable', 'string', 'max:500'],
            'nom_recepteur'       => ['required_if:type_remise,definitif', 'nullable', 'string', 'max:150'],
            'telephone_recepteur' => ['required_if:type_remise,definitif', 'nullable', 'string', 'max:25'],
        ];
    }

    public function messages(): array
    {
        return [
            'type_remise.required'              => 'Le type de remise est obligatoire.',
            'type_remise.in'                    => 'Le type de remise doit être "provisoire" ou "definitif".',
            'nom_recepteur.required_if'         => 'Le nom du récepteur est obligatoire pour une remise définitive.',
            'telephone_recepteur.required_if'   => 'Le téléphone du récepteur est obligatoire pour une remise définitive.',
        ];
    }

    /**
     * Vérifie que le dossier est validé et n'a pas encore de remise.
     */
    public function withValidator($validator): void
    {
        $validator->after(function ($v) {
            $dossier    = $this->route('dossier');
            $typeRemise = $this->input('type_remise');

            if (! $dossier) {
                return;
            }

            if ($dossier->statut !== 'valide') {
                $v->errors()->add('dossier', 'Seuls les dossiers validés peuvent faire l\'objet d\'une remise.');
                return;
            }

            // Ce type de remise a déjà été effectué
            if ($dossier->remises()->where('type_remise', $typeRemise)->exists()) {
                $label = $typeRemise === 'provisoire' ? 'provisoire' : 'définitif';
                $v->errors()->add('dossier', "Une remise {$label} a déjà été effectuée pour ce dossier.");
                return;
            }

            // Remise provisoire impossible si un définitif a déjà été remis
            if ($typeRemise === 'provisoire' && $dossier->remises()->where('type_remise', 'definitif')->exists()) {
                $v->errors()->add('dossier', 'Un document définitif a déjà été remis. La remise provisoire n\'est plus possible.');
            }
        });
    }
}
