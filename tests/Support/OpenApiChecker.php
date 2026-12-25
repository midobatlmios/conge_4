<?php

namespace Tests\Support;

use DateTimeImmutable;
use LogicException;
use stdClass;

/**
 * Compares the API's answers (T7) with resources/openapi/v1.json. Small and
 * strict: a field the file does not describe is a problem, and so is a word of
 * the file this class does not know, which would never be checked.
 */
final class OpenApiChecker
{
    private const KNOWN = [
        'type', 'format', 'nullable', 'enum', 'required', 'properties', 'additionalProperties', 'items', 'minimum', 'maximum', 'maxLength', 'multipleOf',
        // Nothing to check in these.
        'description', 'default', 'example',
    ];

    public readonly stdClass $spec;

    public function __construct()
    {
        $this->spec = self::decode((string) file_get_contents(resource_path('openapi/v1.json')));
    }

    /** As objects: {} is not []. */
    public static function decode(string $json): stdClass
    {
        return json_decode($json, flags: JSON_THROW_ON_ERROR);
    }

    /** The part a "$ref" points to; any other part as it is. */
    public function resolve(stdClass $part): stdClass
    {
        $ref = $part->{'$ref'} ?? null;
        if ($ref === null) {
            return $part;
        }
        if (count((array) $part) > 1) {
            throw new LogicException("What is written beside {$ref} is never read.");
        }

        $found = $this->spec;
        foreach (explode('/', substr($ref, strlen('#/'))) as $name) {
            $found = $found->{$name} ?? throw new LogicException("{$ref} is not in the file.");
        }

        return $this->resolve($found);
    }

    /** @return array<string, stdClass> The parameters of $path that are in its "path" or its "query", by name. */
    public function parameters(string $path, string $in): array
    {
        $parameters = array_map($this->resolve(...), $this->spec->paths->{$path}->get->parameters ?? []);

        return array_column(array_filter($parameters, fn (stdClass $parameter) => $parameter->in === $in), null, 'name');
    }

    /** The answers described for $path: status => schema and example. @return array<int, stdClass> */
    public function answers(string $path): array
    {
        return array_map(fn (stdClass $answer) => $this->resolve($answer)->content->{'application/json'}, (array) $this->spec->paths->{$path}->get->responses);
    }

    /** @return list<string> Where $value is not what $schema says; empty when it is. */
    public function problems(mixed $value, stdClass $schema, string $at): array
    {
        $schema = $this->resolve($schema);
        $unknown = array_diff(array_keys((array) $schema), self::KNOWN);
        if ($unknown !== []) {
            return ["{$at}: « ".implode(', ', $unknown).' » is not checked by OpenApiChecker'];
        }

        $shown = json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (isset($schema->enum) && ! in_array($value, $schema->enum, true)) {
            return ["{$at}: {$shown} is not one of the codes"];
        }
        if ($value === null) {
            return ($schema->nullable ?? false) ? [] : ["{$at}: null"];
        }

        $isRight = match ($schema->type) {
            'string' => is_string($value) && $this->hasFormat($schema->format ?? null, $value) && mb_strlen($value) <= ($schema->maxLength ?? INF),
            'integer' => is_int($value) && $this->isInRange($value, $schema),
            'number' => (is_int($value) || is_float($value)) && $this->isInRange($value, $schema),
            'boolean' => is_bool($value),
            'array' => is_array($value),
            'object' => $value instanceof stdClass,
        };
        if (! $isRight) {
            return ["{$at}: {$shown} is not ".json_encode($schema)];
        }

        $problems = [];
        if (is_array($value)) {
            foreach ($value as $i => $item) {
                array_push($problems, ...$this->problems($item, $schema->items, "{$at}[{$i}]"));
            }
        }
        if ($value instanceof stdClass) {
            foreach (array_diff($schema->required ?? [], array_keys((array) $value)) as $name) {
                $problems[] = "{$at}.{$name}: missing";
            }
            foreach ((array) $value as $name => $part) {
                $described = $schema->properties->{$name} ?? $schema->additionalProperties ?? null;
                array_push($problems, ...($described === null ? ["{$at}.{$name}: not described"] : $this->problems($part, $described, "{$at}.{$name}")));
            }
        }

        return $problems;
    }

    /**
     * What $schema allows and none of $values shows: a code, true or false,
     * null, or anything but null. The comparison proves little without them.
     *
     * @param  list<mixed>  $values
     * @return list<string>
     */
    public function unseen(array $values, stdClass $schema, string $at): array
    {
        $schema = $this->resolve($schema);
        $given = array_values(array_filter($values, fn (mixed $value) => $value !== null));
        if ($given === []) {
            return ["{$at}: no value"];
        }

        $expected = [...($schema->enum ?? ($schema->type === 'boolean' ? [true, false] : [])), ...(($schema->nullable ?? false) ? [null] : [])];
        $unseen = array_map(fn (mixed $value) => "{$at}: ".json_encode($value), array_filter($expected, fn (mixed $value) => ! in_array($value, $values, true)));
        if (isset($schema->items)) {
            array_push($unseen, ...$this->unseen(array_merge(...$given), $schema->items, "{$at}[]"));
        }
        foreach ((array) ($schema->properties ?? []) as $name => $part) {
            array_push($unseen, ...$this->unseen(array_column($given, $name), $part, "{$at}.{$name}"));
        }

        return array_values(array_unique($unseen));
    }

    private function hasFormat(?string $format, string $value): bool
    {
        return match ($format) {
            null => true,
            'date' => $this->isMoment('Y-m-d', $value),
            // Always in UTC.
            'date-time' => $this->isMoment('Y-m-d\TH:i:s\Z', $value),
            'email' => filter_var($value, FILTER_VALIDATE_EMAIL) !== false,
            'uri' => filter_var($value, FILTER_VALIDATE_URL) !== false,
        };
    }

    private function isMoment(string $format, string $value): bool
    {
        $moment = DateTimeImmutable::createFromFormat($format, $value);

        return $moment !== false && $moment->format($format) === $value;
    }

    private function isInRange(int|float $value, stdClass $schema): bool
    {
        return $value >= ($schema->minimum ?? -INF)
            && $value <= ($schema->maximum ?? INF)
            && (! isset($schema->multipleOf) || fmod((float) $value, $schema->multipleOf) === 0.0);
    }
}
