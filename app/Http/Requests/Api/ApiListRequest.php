<?php

namespace App\Http\Requests\Api;

use Carbon\Carbon;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;
use Throwable;

/**
 * The parameters of a list of the API (T7): its own filters, and those of
 * every list. A misspelt or empty one is refused rather than ignored: the
 * program would believe it filtered.
 */
abstract class ApiListRequest extends FormRequest
{
    public const MAX = 100;

    /** @return array<string, list<mixed>> The rules of the list's own parameters. */
    abstract protected function filters(): array;

    /** @return array<string, list<mixed>> */
    final public function rules(): array
    {
        return array_map(fn (array $rules) => ['sometimes', 'required', ...$rules], [
            ...$this->filters(),
            'limit' => ['integer', 'between:1,'.self::MAX],
            // Written by « next »: the last id of the page before.
            'after' => ['integer', 'min:0'],
        ]);
    }

    /** Parameters are in the address: a body sent with a GET is never read. */
    public function validationData(): array
    {
        return $this->query();
    }

    /** @return array<string, string> Parameters are named as they are written. */
    final public function attributes(): array
    {
        $names = array_keys($this->rules());

        return array_combine($names, $names);
    }

    /** @return array<string, string> */
    final public function messages(): array
    {
        return [
            'required' => ':attribute est vide : donnez une valeur ou retirez ce paramètre.',
            'date_format' => ':attribute doit être une date écrite AAAA-MM-JJ, comme 2026-12-24.',
        ];
    }

    /** @return list<callable> */
    public function after(): array
    {
        return [function (Validator $validator) {
            foreach (array_diff(array_map(strval(...), array_keys($this->query())), array_keys($this->rules())) as $name) {
                $validator->errors()->add($name, "Paramètre inconnu : {$name}.");
            }
        }];
    }

    public function limit(): int
    {
        return (int) $this->validated('limit', self::MAX);
    }

    /** The last id of the page before, 0 for the first page. */
    public function afterId(): int
    {
        return (int) $this->validated('after', 0);
    }

    /** A date, or a date and time as programs write it (ISO 8601); without an offset, it is UTC. */
    protected static function moment(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) {
            $isMoment = is_string($value)
                && preg_match('/^(\d{4})-(\d{2})-(\d{2})(T\d{2}:\d{2}(:\d{2}(\.\d{1,6})?)?(Z|[+-]\d{2}:\d{2})?)?$/D', $value, $parts) === 1
                && checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1]);
            try {
                $isMoment = $isMoment && Carbon::parse($value)->year > 0;
            } catch (Throwable) {
                $isMoment = false;
            }
            if (! $isMoment) {
                $fail("{$attribute} doit être une date (2026-12-24) ou une date et heure ISO 8601 (2026-12-24T08:00:00Z).");
            }
        };
    }

    /** The parameter as a moment in the database's time (UTC), null when it was not sent. */
    protected function momentOf(string $name): ?Carbon
    {
        $value = $this->validated($name);

        return $value === null ? null : Carbon::parse($value, 'UTC')->setTimezone(config('app.timezone'));
    }
}
