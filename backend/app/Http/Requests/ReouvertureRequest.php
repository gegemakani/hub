<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ReouvertureRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->peutReouvrir() ?? false;
    }

    public function rules(): array
    {
        return [
            'raison'       => ['required', 'string', 'min:10', 'max:2000'],
            'preuve_image' => ['required', 'file', 'image', 'mimes:jpeg,png,jpg,webp', 'max:5120'],
        ];
    }

    public function messages(): array
    {
        return [
            'raison.required'         => 'La raison de la réouverture est obligatoire.',
            'raison.min'              => 'La raison doit contenir au moins :min caractères.',
            'preuve_image.required'   => 'Une preuve image est obligatoire pour la réouverture.',
            'preuve_image.image'      => 'Le fichier doit être une image.',
            'preuve_image.mimes'      => 'L\'image doit être au format JPEG, PNG, JPG ou WebP.',
            'preuve_image.max'        => 'L\'image ne peut pas dépasser 5 Mo.',
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($v) {
            $dossier = $this->route('dossier');
            if ($dossier && $dossier->statut !== 'rejete') {
                $v->errors()->add('dossier', 'Seul un dossier rejeté peut être réouvert.');
            }
        });
    }
}
