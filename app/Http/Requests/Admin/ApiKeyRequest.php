<?php

namespace App\Http\Requests\Admin;

use App\Enums\ApiPermission;
use App\Models\ApiKey;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * The Administrateur connects a program (T7), or changes a connected one.
 * What a key reads is chosen once: its row stays the record of what the
 * program could read, so reading something else takes a new key.
 */
class ApiKeyRequest extends FormRequest
{
    /** The key being changed; null for a new one. */
    private function key(): ?ApiKey
    {
        $key = $this->route('key');

        return $key instanceof ApiKey ? $key : null;
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100'],
            'purpose' => ['required', 'string', 'max:200'],
            'provider' => ['nullable', 'string', 'max:150'],
            'permissions' => $this->key() ? ['prohibited'] : ['required', 'array', 'list'],
            'permissions.*' => [Rule::enum(ApiPermission::class)],
            // Left as it is, the end date may be past: correcting a name must not bring a key back.
            'expires_on' => ['required', 'date_format:Y-m-d', ...($this->endDateChanges() ? ['after:today', 'before_or_equal:'.self::lastDay()->toDateString()] : [])],
            'cndp_authorised_on' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'password' => ['required', 'current_password'],
        ];
    }

    /** @return list<callable> */
    public function after(): array
    {
        return [function (Validator $validator) {
            $chosen = $this->permissions();
            if (in_array('reasons', $chosen, true) && array_intersect(['leaves', 'absences'], $chosen) === []) {
                $validator->errors()->add('permissions', __('Le motif complète les demandes de congé ou les absences : cochez l’une des deux.'));
            }

            // A new key, or one that had expired and works again.
            if ($this->key()?->state() !== ApiKey::ACTIVE && $this->endDateChanges() && ApiKey::query()->working()->count() >= config('api.max_keys')) {
                $validator->errors()->add($this->key() ? 'expires_on' : 'name', __('Vous avez déjà :max clés qui fonctionnent : retirez d’abord celles qui ne servent plus.', ['max' => config('api.max_keys')]));
            }
        }];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        $tooLong = __('Une clé dure :max mois au plus : choisissez une date jusqu’au :date.', ['max' => config('api.max_months'), 'date' => self::lastDay()->format('d/m/Y')]);

        return [
            'permissions.required' => __('Cochez au moins un type de données.'),
            'permissions.prohibited' => __('Ce que lit une clé ne change pas : créez-en une autre.'),
            'expires_on.after' => __('La date de fin doit être après aujourd’hui.'),
            'expires_on.before_or_equal' => $tooLong,
            'cndp_authorised_on.before_or_equal' => __('La date de l’autorisation ne peut pas être dans le futur.'),
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['name' => 'nom du logiciel', 'purpose' => 'usage', 'provider' => 'prestataire', 'expires_on' => 'date de fin', 'cndp_authorised_on' => 'date de l’autorisation'];
    }

    /** The last end date that can be chosen today. */
    public static function lastDay(): Carbon
    {
        return today()->addMonthsNoOverflow((int) config('api.max_months'));
    }

    /** @return array{name: string, purpose: string, provider: string|null, expires_on: string, cndp_authorised_on: string|null} */
    public function details(): array
    {
        return [
            'name' => $this->validated('name'),
            'purpose' => $this->validated('purpose'),
            'provider' => $this->validated('provider'),
            'expires_on' => $this->validated('expires_on'),
            'cndp_authorised_on' => $this->validated('cndp_authorised_on'),
        ];
    }

    /** @return list<string> What was ticked, once each and in the order of the page. */
    public function permissions(): array
    {
        return array_values(array_intersect(ApiPermission::values(), array_filter((array) $this->input('permissions'), 'is_string')));
    }

    private function endDateChanges(): bool
    {
        return $this->key()?->expires_on->toDateString() !== $this->input('expires_on');
    }
}
