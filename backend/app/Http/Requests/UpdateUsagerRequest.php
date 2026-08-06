<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateUsagerRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $usagerId = $this->route('usager')?->id;

        return [
            'nom'            => ['sometimes', 'string', 'max:100', 'regex:/^[\p{L}\s\-\']+$/u'],
            'prenom'         => ['sometimes', 'nullable', 'string', 'max:100', 'regex:/^(?: |[\p{L}\s\-\']+)$/u'],
            'date_naissance' => ['sometimes', 'date', 'before:today', 'after:1900-01-01'],
            'lieu_naissance' => ['sometimes', 'string', 'max:150'],
            'sexe'           => ['sometimes', Rule::in(['M', 'F'])],
            'nationalite'    => ['nullable', 'string', 'max:80'],
            'adresse'        => ['sometimes', 'string', 'max:255'],
            'telephone'      => ['nullable', 'string', 'max:25', 'regex:/^[+\d\s\-().]+$/'],
            'numero_cni'     => [
                'nullable',
                'string',
                'max:50',
                Rule::unique('usagers', 'numero_cni')->ignore($usagerId),
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'nom.regex'         => 'Le nom ne doit contenir que des lettres, espaces, tirets ou apostrophes.',
            'prenom.regex'      => 'Le prénom ne doit contenir que des lettres, espaces, tirets ou apostrophes.',
            'date_naissance.before' => 'La date de naissance doit être antérieure à aujourd\'hui.',
            'sexe.in'           => 'Le sexe doit être M ou F.',
            'telephone.regex'   => 'Le numéro de téléphone n\'est pas valide.',
            'numero_cni.unique' => 'Ce numéro de CNI est déjà enregistré.',
        ];
    }
}
