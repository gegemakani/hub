<?php

namespace App\Http\Requests;

use App\Models\PermisCategorie;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreDossierRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Guichetier, superviseur et administrateur (V1.1)
        return $this->user()?->peutCreerDossier() ?? false;
    }

    public function rules(): array
    {
        $typeService = $this->input('type_service');
        $isPermis = in_array($typeService, ['permis_nouveau', 'permis_duplicata']);
        $isCg = in_array($typeService, ['carte_grise_nouvelle', 'carte_grise_duplicata']);

        $rules = [
            'usager_id' => ['required', 'integer', 'exists:usagers,id'],
            'type_service' => [
                'required',
                Rule::in([
                    'carte_grise_nouvelle',
                    'carte_grise_duplicata',
                    'permis_nouveau',
                    'permis_duplicata',
                ])
            ],
            'guichet_id' => ['sometimes', 'nullable', 'integer', 'exists:guichets,id'],
            // V1.2 — dossier issu d'une demande préenregistrée à la borne
            'preenregistrement_id' => ['sometimes', 'nullable', 'integer', 'exists:preenregistrements,id'],
        ];

        // ── Carte grise ───────────────────────────────────────────────────────
        if ($isCg) {
            $rules = array_merge($rules, [
                'carte_grise' => ['required', 'array'],
                'carte_grise.genre' => ['nullable', 'string', 'max:80'],
                'carte_grise.marque_vehicule' => ['nullable', 'string', 'max:80'],
                'carte_grise.type_vehicule' => ['nullable', 'string', 'max:80'],
                'carte_grise.numero_chassis' => ['nullable', 'string', 'max:17'],
                'carte_grise.source_energie' => ['nullable', 'string', 'max:80'],
                'carte_grise.puissance_admin' => ['nullable', 'string', 'max:50'],
                'carte_grise.places_assises' => ['nullable', 'integer', 'min:1', 'max:200'],
                'carte_grise.annee_mise_circulation' => ['nullable', 'integer', 'min:1900', 'max:' . (date('Y') + 1)],
                // Champs duplicata
                'carte_grise.ancienne_immatriculation' => ['nullable', 'string', 'max:20'],
                'carte_grise.motif_duplicata' => [
                    $typeService === 'carte_grise_duplicata' ? 'required' : 'nullable',
                    'string',
                    'max:255',
                ],
            ]);
        }

        // ── Permis nouveau / duplicata ─────────────────────────────────────────
        if ($isPermis) {
            $rules = array_merge($rules, [
                'permis' => ['required', 'array'],
                'permis.codification' => ['nullable', 'string', 'max:255'],
                'permis.ancien_numero_permis' => [
                    $typeService === 'permis_duplicata' ? 'required' : 'nullable',
                    'string',
                    'max:50',
                ],
                'permis.motif_duplicata' => [
                    $typeService === 'permis_duplicata' ? 'required' : 'nullable',
                    'string',
                    'max:255',
                ],
                'permis.categories' => ['required', 'array', 'min:1', 'max:8'],
                'permis.categories.*.categorie' => [
                    'required',
                    'string',
                    Rule::in(PermisCategorie::CATEGORIES),
                ],
                'permis.categories.*.numero_permis' => ['required', 'string', 'max:50'],
                'permis.categories.*.date_obtention' => [
                    'required',
                    'date',
                    'before_or_equal:today',
                    'after:1950-01-01',
                ],
                'permis.categories.*.departement' => ['required', 'string', 'max:100'],
            ]);
        }

        return $rules;
    }

    public function messages(): array
    {
        return [
            'usager_id.required' => 'L\'usager est obligatoire.',
            'usager_id.exists' => 'Cet usager n\'existe pas.',
            'guichet_id.required' => 'Le guichet est obligatoire.',
            'guichet_id.exists' => 'Ce guichet n\'existe pas ou n\'est pas actif.',
            'type_service.required' => 'Le type de service est obligatoire.',
            'type_service.in' => 'Type de service non reconnu.',
            'carte_grise.required' => 'Les informations véhicule sont obligatoires.',
            'carte_grise.numero_chassis.max' => 'Le numéro de châssis ne doit pas dépasser 17 caractères.',
            'carte_grise.motif_duplicata.required' => 'Le motif du duplicata est obligatoire.',
            'permis.required' => 'Les informations de permis sont obligatoires.',
            'permis.categories.required' => 'Au moins une catégorie de permis est requise.',
            'permis.categories.min' => 'Au moins une catégorie de permis est requise.',
            'permis.categories.*.categorie.required' => 'La catégorie est obligatoire.',
            'permis.categories.*.categorie.in' => 'Catégorie invalide (A, A1, B, C, D, E, F, G).',
            'permis.categories.*.numero_permis.required' => 'Le numéro de permis est obligatoire.',
            'permis.categories.*.date_obtention.required' => 'La date d\'obtention est obligatoire.',
            'permis.categories.*.date_obtention.before_or_equal' => 'La date d\'obtention ne peut pas être dans le futur.',
            'permis.categories.*.departement.required' => 'Le lieu est obligatoire.',
            'permis.ancien_numero_permis.required' => 'L\'ancien numéro de permis est obligatoire pour un duplicata.',
            'permis.motif_duplicata.required' => 'Le motif du duplicata est obligatoire.',
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($v) {
            $user = $this->user();

            // Le guichetier doit avoir un guichet assigné à son compte.
            if ($user?->isGuichetier() && !$user->guichet_id) {
                $v->errors()->add('guichet', 'Votre compte n\'est pas assigné à un guichet. Contactez l\'administrateur.');
            }

            // Le superviseur / l'administrateur peut utiliser son guichet assigné si aucun guichet n'est fourni.
            if ($user?->peutChoisirGuichet() && !$this->filled('guichet_id') && !$user->guichet_id) {
                $v->errors()->add('guichet_id', 'Veuillez sélectionner un guichet ou attribuer un guichet à votre compte.');
            }

            $categories = collect($this->input('permis.categories', []))
                ->pluck('categorie')
                ->filter();

            if ($categories->count() !== $categories->unique()->count()) {
                $v->errors()->add('permis.categories', 'Chaque catégorie ne peut apparaître qu\'une seule fois.');
            }
        });
    }
}
