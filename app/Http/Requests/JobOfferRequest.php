<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Validation du formulaire d'offre d'emploi (saisie manuelle ou modification).
 */
class JobOfferRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:300'],
            'company' => ['nullable', 'string', 'max:200'],
            'location' => ['nullable', 'string', 'max:200'],
            'contract_type' => ['nullable', 'string', 'max:60'],
            'experience' => ['nullable', 'string', 'max:100'],
            'education_level' => ['nullable', 'string', 'max:100'],
            'skills' => ['nullable', 'string', 'max:2000'],
            'description' => ['nullable', 'string'],
            'salary_min' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
            'salary_max' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
            'salary_currency' => ['nullable', 'string', 'max:10'],
            'salary_periodicity' => ['nullable', 'in:mensuel,annuel,hebdomadaire,journalier,horaire'],
            'published_at' => ['nullable', 'date'],
            'application_deadline' => ['nullable', 'date'],
            'original_url' => ['nullable', 'string', 'url:http,https', 'max:600'],
            'is_active' => ['nullable', 'boolean'],
            'force' => ['nullable', 'boolean'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'title.required' => 'L\'intitulé du poste est obligatoire.',
            'original_url.url' => 'L\'URL originale doit être une adresse http(s) valide.',
            'salary_min.numeric' => 'Le salaire minimum doit être un nombre.',
            'salary_max.numeric' => 'Le salaire maximum doit être un nombre.',
            'salary_max.min' => 'Le salaire maximum doit être supérieur ou égal au minimum.',
        ];
    }

    protected function prepareForValidation(): void
    {
        $min = $this->input('salary_min');
        $max = $this->input('salary_max');

        // Cohérence de la fourchette salariale : min <= max.
        if ($min !== null && $min !== '' && $max !== null && $max !== '' && (float) $max < (float) $min) {
            $this->merge(['salary_min' => $max, 'salary_max' => $min]);
        }
    }
}
