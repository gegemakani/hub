<?php

namespace App\Http\Requests;

use App\Models\Dossier;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IndexDossierRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'page'          => ['nullable', 'integer', 'min:1'],
            'per_page'      => ['nullable', 'integer', 'min:1', 'max:' . env('PAGINATION_MAX', 100)],
            'search'        => ['nullable', 'string', 'max:100'],
            'statut'        => ['nullable', Rule::in(['en_attente', 'valide', 'rejete'])],
            'type_service'  => ['nullable', Rule::in(array_keys(Dossier::PREFIXES))],
            'guichet_id'    => ['nullable', 'integer', 'exists:guichets,id'],
            'date_debut'    => ['nullable', 'date'],
            'date_fin'      => ['nullable', 'date', 'after_or_equal:date_debut'],
            'sort_by'       => ['nullable', Rule::in(['date_soumission', 'numero_dossier', 'statut'])],
            'sort_dir'      => ['nullable', Rule::in(['asc', 'desc'])],
        ];
    }

    public function messages(): array
    {
        return [
            'statut.in'        => 'Statut invalide. Valeurs acceptées : en_attente, valide, rejete.',
            'type_service.in'  => 'Type de service invalide.',
            'date_fin.after_or_equal' => 'La date de fin doit être postérieure ou égale à la date de début.',
        ];
    }
}
