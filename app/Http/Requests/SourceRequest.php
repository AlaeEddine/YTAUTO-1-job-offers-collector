<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * Validation du formulaire de source à crawler, y compris la
 * cohérence de la configuration JSON des sélecteurs et de la pagination.
 */
class SourceRequest extends FormRequest
{
    /** @var array<string, mixed>|null Sélecteurs décodés et normalisés. */
    protected ?array $decodedSelectors = null;

    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:200'],
            'start_url' => ['required', 'string', 'url:http,https', 'max:500'],
            'site_type' => ['required', 'in:job_board,company,agency,other'],
            'frequency_minutes' => ['required', 'integer', 'min:15', 'max:20160'],
            'delay_seconds' => ['required', 'integer', 'min:1', 'max:120'],
            'max_pages_per_run' => ['required', 'integer', 'min:1', 'max:100'],
            'is_active' => ['nullable', 'boolean'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'selectors_json' => ['required', 'string'],
            'pagination_method' => ['required', 'in:none,next_link,page_url,load_more,click_pages'],
            'pagination_next_selector' => ['nullable', 'string', 'max:300'],
            'pagination_page_url' => ['nullable', 'string', 'max:500'],
            'pagination_start_page' => ['nullable', 'integer', 'min:0', 'max:1000'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'name.required' => 'Le nom du site est obligatoire.',
            'start_url.required' => 'L\'URL de départ est obligatoire.',
            'start_url.url' => 'L\'URL de départ doit être une adresse http(s) valide.',
            'frequency_minutes.min' => 'La fréquence minimale est de 15 minutes.',
            'selectors_json.required' => 'La configuration des sélecteurs est obligatoire.',
        ];
    }

    protected function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            // Sélecteurs : JSON décodable, structure minimale et normalisation.
            $selectors = json_decode((string) $this->input('selectors_json'), true);
            $valid = is_array($selectors)
                && is_string($selectors['list']['container'] ?? null)
                && trim((string) $selectors['list']['container']) !== ''
                && is_array($selectors['list']['fields'] ?? null)
                && array_key_exists('title', $selectors['list']['fields']);

            if ($valid) {
                $normalize = function (array &$fields) use (&$valid): void {
                    foreach ($fields as $key => $spec) {
                        if (is_string($spec)) {
                            // Chaîne directe acceptée comme sélecteur simple.
                            $fields[$key] = ['selector' => $spec];
                        } elseif (! is_array($spec) || ! is_string($spec['selector'] ?? null)) {
                            $valid = false;

                            return;
                        }
                    }
                };
                $normalize($selectors['list']['fields']);
                if (isset($selectors['detail']['fields']) && is_array($selectors['detail']['fields'])) {
                    $normalize($selectors['detail']['fields']);
                }
            }

            if (! $valid) {
                $validator->errors()->add(
                    'selectors_json',
                    'Configuration des sélecteurs invalide : « list.container » et « list.fields.title » sont attendus (chaque champ est soit une chaîne, soit un objet { selector, attr?, regex?, multiple?, fallback? }).'
                );
            } else {
                $this->decodedSelectors = $selectors;
            }

            // Pagination : paramètres exigés selon la méthode choisie.
            $method = (string) $this->input('pagination_method');
            if (in_array($method, ['next_link', 'load_more', 'click_pages'], true)
                && trim((string) $this->input('pagination_next_selector')) === '') {
                $validator->errors()->add(
                    'pagination_next_selector',
                    'Un sélecteur CSS est nécessaire pour la pagination choisie.'
                );
            }
            if ($method === 'page_url') {
                $template = trim((string) $this->input('pagination_page_url'));
                if ($template === '' || ! str_contains($template, '{page}')) {
                    $validator->errors()->add(
                        'pagination_page_url',
                        'Le modèle d\'URL doit contenir le marqueur {page}.'
                    );
                } elseif (! preg_match('~^https?://~i', $template)) {
                    $validator->errors()->add(
                        'pagination_page_url',
                        'Le modèle d\'URL doit être une adresse http(s) valide.'
                    );
                }
            }
        });
    }

    /** Configuration normalisée des sélecteurs, enregistrée en JSON. */
    public function selectorsConfig(): array
    {
        $selectors = $this->decodedSelectors ?? json_decode((string) $this->input('selectors_json'), true);

        return is_array($selectors) ? $selectors : ['list' => ['container' => '', 'fields' => []]];
    }

    /** Configuration normalisée de la pagination, enregistrée en JSON. */
    public function paginationConfig(): array
    {
        $method = (string) $this->input('pagination_method', 'none');
        $config = ['method' => $method];

        if (in_array($method, ['next_link', 'load_more', 'click_pages'], true)) {
            $config['next_selector'] = trim((string) $this->input('pagination_next_selector'));
        }
        if ($method === 'page_url') {
            $config['page_url_template'] = trim((string) $this->input('pagination_page_url'));
            $config['start_page'] = (int) $this->input('pagination_start_page', 1);
        }

        return $config;
    }
}
