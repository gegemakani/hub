<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class StoreUtilisateurRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isAdministrateur() ?? false;
    }

    public function rules(): array
    {
        return [
            'nom'        => ['required', 'string', 'max:100'],
            'prenom'     => ['nullable', 'string', 'max:100'],
            'email'      => ['required', 'email', 'unique:utilisateurs,email'],
            'password'   => ['required', 'string', Password::min(8)],
            'role'       => ['required', Rule::in(['guichetier', 'validateur', 'superviseur', 'appelant'])],
            'guichet_id' => [
                'required',
                'integer',
                'exists:guichets,id,actif,1',
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'nom.required'        => 'Le nom est obligatoire.',
            'email.required'      => 'L\'adresse email est obligatoire.',
            'email.email'         => 'L\'adresse email n\'est pas valide.',
            'email.unique'        => 'Cette adresse email est déjà utilisée.',
            'password.required'   => 'Le mot de passe est obligatoire.',
            'role.required'       => 'Le rôle est obligatoire.',
            'role.in'             => 'Le rôle doit être guichetier, validateur, superviseur ou appelant.',
            'guichet_id.required' => 'Le guichet est obligatoire.',
            'guichet_id.exists'   => 'Ce guichet n\'existe pas ou n\'est pas actif.',
        ];
    }
}
