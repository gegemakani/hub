<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ValidationRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Validateur et Superviseur peuvent traiter les dossiers
        return $this->user()?->peutValider() ?? false;
    }

    public function rules(): array
    {
        return [
            'decision'    => ['required', Rule::in(['valide', 'rejete'])],
            'commentaire' => [
                Rule::requiredIf($this->input('decision') === 'rejete'),
                'nullable', 'string', 'min:10', 'max:1000',
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'decision.required'    => 'La décision est obligatoire.',
            'decision.in'          => 'La décision doit être "valide" ou "rejete".',
            'commentaire.required' => 'Le motif de rejet est obligatoire.',
            'commentaire.min'      => 'Le motif de rejet doit contenir au moins :min caractères.',
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($v) {
            $dossier = $this->route('dossier');
            if ($dossier && $dossier->statut !== 'en_attente') {
                $v->errors()->add('dossier', 'Ce dossier a déjà été traité (statut : ' . $dossier->statut_label . ').');
            }
        });
    }
}
