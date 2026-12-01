<?php

namespace App\Http\Requests;

use App\Services\DoublonPermisService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ValidationRequest extends FormRequest
{
    /**
     * Doublons détectés lors de la validation (renseigné par withValidator,
     * réutilisé par le contrôleur pour la traçabilité).
     *
     * @var array<int, array<string, mixed>>
     */
    public array $doublonsDetectes = [];

    public function authorize(): bool
    {
        // Validateur, Superviseur et Administrateur peuvent traiter les dossiers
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
            // V1.1 : confirmation explicite requise pour valider malgré un doublon
            'confirmer_doublons' => ['sometimes', 'boolean'],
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
                return;
            }

            // ── Détection des doublons de permis (côté serveur) ─────────────
            if ($dossier && $dossier->est_permis) {
                $this->doublonsDetectes = app(DoublonPermisService::class)->pourDossier($dossier);

                if (
                    $this->input('decision') === 'valide'
                    && $this->doublonsDetectes !== []
                    && ! $this->boolean('confirmer_doublons')
                ) {
                    $numeros = collect($this->doublonsDetectes)->pluck('numero_dossier')->unique()->implode(', ');
                    $v->errors()->add(
                        'doublons',
                        "Doublon de permis détecté avec le(s) dossier(s) {$numeros}. "
                        . 'Vérifiez les informations puis confirmez explicitement la validation.'
                    );
                }
            }
        });
    }
}
