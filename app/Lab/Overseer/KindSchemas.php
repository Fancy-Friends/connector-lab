<?php

declare(strict_types=1);

namespace App\Lab\Overseer;

use RuntimeException;

/**
 * What each kind REQUIRES configured — the answer PHP cannot get any other way.
 *
 * The PHP kind is runtime-only by decision (executor and ports, no
 * `configSchema`), so the authoring surface lives in the TypeScript `-ui`
 * packages. `php artisan lab:kinds:write` crosses that boundary once and stores
 * the result here as generated data.
 *
 * This class exists because of a defect the browser found and no test had: the
 * planner proposed 25 graphs carrying only `mode: fake`, every one imported
 * cleanly, and the first one run died on `playlist_item_insert: "playlistId" is
 * required`. Importing is not running, and a proposal that cannot run is not a
 * proposal.
 */
final class KindSchemas
{
    /** @param array<string, array{name: string, fields: list<array<string,mixed>>}> $kinds */
    private function __construct(private readonly array $kinds) {}

    public static function load(?string $path = null): self
    {
        $path ??= base_path('resources/connectors/kind-schemas.json');

        if (! is_file($path)) {
            throw new RuntimeException("no kind schemas at {$path}. Run `php artisan lab:kinds:write`.");
        }

        $decoded = json_decode((string) file_get_contents($path), true);

        if (! is_array($decoded) || $decoded === []) {
            throw new RuntimeException("{$path} holds no kind schemas. Run `php artisan lab:kinds:write`.");
        }

        return new self($decoded);
    }

    /** @return list<array<string,mixed>> */
    public function fieldsFor(string $kind): array
    {
        return $this->kinds[$kind]['fields'] ?? [];
    }

    public function knows(string $kind): bool
    {
        return isset($this->kinds[$kind]);
    }

    /**
     * A config that satisfies every REQUIRED field of this kind, in fake mode.
     *
     * Values come from each field's own `example`, which the provider definition
     * authored — so a filled config reads like something a person would write
     * rather than like filler. Where a field has no example, the value says what it
     * is: a config nobody can interpret is worse in a proposal than in a test,
     * because a reviewer is meant to read it.
     *
     * `mode` is pinned to `fake` whatever the schema's default says. `auto` means
     * "sandbox locally, live in production", and a proposal must not carry a value
     * whose meaning depends on where it is later run.
     *
     * @return array<string,mixed>
     */
    public function fakeConfigFor(string $kind): array
    {
        $config = ['mode' => 'fake'];

        foreach ($this->fieldsFor($kind) as $field) {
            $key = (string) ($field['key'] ?? '');

            if ($key === '' || $key === 'mode' || ! ($field['required'] ?? false)) {
                continue;
            }

            $config[$key] = self::valueFor($field);
        }

        return $config;
    }

    /**
     * The OPTIONAL fields, in schema order, as candidates for repair.
     *
     * A connector's real requirement is not always expressible in its config
     * schema. Amazon SES needs a `text` OR an `html` body — the kit's
     * `requireOneOf` — and neither field can be marked `required`, so a config
     * built from `required` alone is refused by the connector with both fields
     * legitimately unset.
     *
     * The connector is therefore the only authority on whether a config is
     * sufficient, and this is the list the Overseer walks when it asks.
     *
     * @return list<array<string,mixed>>
     */
    public function optionalFieldsFor(string $kind): array
    {
        return array_values(array_filter(
            $this->fieldsFor($kind),
            static fn (array $field): bool => ! ($field['required'] ?? false)
                && ! in_array($field['key'] ?? '', ['mode', 'connection'], true),
        ));
    }

    /** @param array<string,mixed> $field */
    public static function fill(array $field): mixed
    {
        return self::valueFor($field);
    }

    /** @param array<string,mixed> $field */
    private static function valueFor(array $field): mixed
    {
        $type = (string) ($field['type'] ?? 'expression');
        $label = (string) ($field['label'] ?? $field['key']);

        // A select must be one of ITS OWN options. An example string there would
        // pass the required check and fail the provider's.
        if ($type === 'select' && ($field['options'] ?? []) !== []) {
            return $field['default'] ?? $field['options'][0];
        }

        if ($field['default'] !== null) {
            return $field['default'];
        }

        // An authored example, unless it is an expression referring to data no
        // trigger in this graph supplies — `{{ $json.email }}` reads a payload a
        // manual trigger does not have, and would arrive at the provider empty.
        $example = $field['example'] ?? null;
        if (is_string($example) && $example !== '' && ! str_contains($example, '{{')) {
            return $example;
        }

        // A QUANTITY gets a number, whatever the field's declared type.
        //
        // Not a guess about the schema — an observation about it. Stripe's and
        // Square's `amount` are `type: expression` with the example
        // `{{ $json.total_cents }}`: an expression is how a host threads a value in
        // from a trigger, so the declared type says how the field is FILLED and
        // nothing about what the provider will accept. Both connectors refuse a
        // string with `"amount" must be a positive whole number in the currency's
        // smallest unit`.
        //
        // Deliberately a short, explicit list rather than a pattern over the
        // example: a rule loose enough to infer types from example text is loose
        // enough to invent them. Anything not on it falls through, gets refused by
        // the connector, and is REPORTED — which is the outcome this class is
        // designed around.
        if (self::namesAQuantity($field)) {
            return 1000;
        }

        return match ($type) {
            'number' => 1,
            'boolean' => false,
            'keyvalue' => ['lab' => 'connector-lab'],
            'textarea' => "A lab fixture for {$label}. Fake mode: this never leaves the machine.",
            default => "lab-fixture-{$field['key']}",
        };
    }

    /** @param array<string,mixed> $field */
    private static function namesAQuantity(array $field): bool
    {
        return in_array(
            strtolower((string) ($field['key'] ?? '')),
            ['amount', 'quantity', 'count', 'limit', 'price', 'total', 'size'],
            true,
        );
    }
}
