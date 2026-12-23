<?php

namespace App\Http\Requests\Auth;

use App\Models\Company;
use App\Support\CompanyHost;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

/**
 * "Créer mon espace": the company, its address, the first Admin, how it pays,
 * and consent to the terms and to how personal data is processed (loi 09-08).
 */
class SignUpRequest extends FormRequest
{
    /** A DNS label: lower-case letters, digits and inner hyphens. */
    public const SLUG_PATTERN = '/^[a-z0-9](?:[a-z0-9-]*[a-z0-9])?$/';

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            // On one address there is no subdomain to choose: made from the name.
            'slug' => CompanyHost::single()
                ? CompanyHost::slugFor(is_string($name = $this->input('company_name')) ? $name : '')
                : strtolower(trim((string) $this->input('slug'))),
            'email' => strtolower(trim((string) $this->input('email'))),
        ]);
    }

    /** @return array<string, mixed> */
    public static function slugRules(): array
    {
        return [
            'slug' => ['required', 'string', 'min:3', 'max:40', 'regex:'.self::SLUG_PATTERN, Rule::notIn(CompanyHost::RESERVED), Rule::unique('companies', 'slug')],
        ];
    }

    /** @return array<string, string> */
    public static function slugMessages(): array
    {
        return [
            'slug.required' => 'Choisissez l’adresse de votre espace.',
            'slug.min' => 'L’adresse doit compter au moins 3 caractères.',
            'slug.max' => 'L’adresse doit compter au plus 40 caractères.',
            'slug.regex' => 'Lettres minuscules sans accent, chiffres et tirets uniquement (pas de tiret au début ni à la fin).',
            'slug.not_in' => 'Cette adresse est réservée. Choisissez-en une autre.',
            'slug.unique' => 'Cette adresse est déjà prise. Choisissez-en une autre.',
        ];
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'company_name' => ['required', 'string', 'max:150'],
            ...self::slugRules(),
            'name' => ['required', 'string', 'max:255'],
            // One person, one company: e-mail addresses are unique across the whole
            // platform, so this reads every company's users on purpose.
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users', 'email')],
            'password' => ['required', 'confirmed', Password::defaults()],
            'billing_cycle' => ['required', Rule::in([Company::MONTHLY, Company::YEARLY])],
            'terms' => ['accepted'],
            'privacy' => ['accepted'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            ...self::slugMessages(),
            'email.unique' => CompanyHost::single()
                ? 'Cette adresse e-mail a déjà un compte. Connectez-vous.'
                : 'Cette adresse e-mail a déjà un compte. Connectez-vous depuis l’adresse de votre entreprise.',
            'terms.accepted' => 'Acceptez les conditions d’utilisation pour continuer.',
            'privacy.accepted' => 'Confirmez avoir lu la notice sur les données personnelles.',
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['company_name' => 'nom de l’entreprise', 'name' => 'nom', 'billing_cycle' => 'formule'];
    }
}
