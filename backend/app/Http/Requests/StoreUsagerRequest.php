<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreUsagerRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'nom'             => ['required', 'string', 'max:100', 'regex:/^[\p{L}\s\-\']+$/u'],
            'prenom'          => ['nullable', 'string', 'max:100', 'regex:/^[\p{L}\s\-\']+$/u'],
            'date_naissance'  => ['nullable', 'date', 'before:today'],
            'lieu_naissance'  => ['nullable', 'string', 'max:150'],
            'nationalite'     => ['nullable', 'string', 'max:80'],
            'adresse'         => ['required', 'string', 'max:255'],
            'telephone'       => ['nullable', 'string', 'max:25', 'regex:/^[+\d\s\-().]+$/'],
            'numero_cni'      => ['nullable', 'string', 'max:50', 'unique:usagers,numero_cni'],
            'profession'      => ['nullable', 'string', 'max:100'],
        ];
    }

    public function messages(): array
    {
        return [
            'nom.required'      => 'Le nom est obligatoire.',
            'nom.regex'         => 'Le nom ne doit contenir que des lettres, espaces, tirets ou apostrophes.',
            'prenom.regex'      => 'Le prénom ne doit contenir que des lettres, espaces, tirets ou apostrophes.',
            'telephone.regex'   => 'Le numéro de téléphone n\'est pas valide.',
            'adresse.required'  => 'L\'adresse est obligatoire.',
            'numero_cni.unique' => 'Ce numéro de CNI est déjà enregistré.',
        ];
    }

    /**
     * Normalise nom et prénom en majuscules/capitalisés avant validation.
     * Le prénom peut être : un espace seul (pas de prénom) ou un nom normal.
     */
    protected function prepareForValidation(): void
    {
        $prenom = $this->prenom;

        if ($prenom === null || trim((string) $prenom) === '') {
            $prenom = null;
        } else {
            $prenom = ucwords(mb_strtolower(trim($prenom)));
        }

        $this->merge([
            'nom'    => $this->nom ? mb_strtoupper(trim($this->nom)) : $this->nom,
            'prenom' => $prenom,
        ]);
    }
}
