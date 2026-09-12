<?php

declare(strict_types=1);

namespace App\Lab\Parity;

/**
 * An AUTHORED expectation for one parity graph.
 *
 * The whole reason this class exists rather than a cross-lane diff: three
 * engines agreeing proves they agree. It says nothing about whether any of them
 * is right, and a faker that drifted in the shared definition would move all
 * three together, silently, in the one place the comparison is load-bearing.
 *
 * So every value here was read off the provider's own faker fixture by a human.
 * `why` carries the argument for each golden's trustworthiness and is required —
 * a golden nobody can justify is a number somebody copied out of a test run.
 */
final class Golden
{
    /**
     * @param  array<string,mixed>  $equals  dotted path => the exact value, compared STRICTLY
     * @param  array<string,string>  $matches  dotted path => a regex, for values that cannot be authored
     * @param  list<string>  $deterministic  paths that must be identical between two runs of the same graph
     */
    public function __construct(
        public readonly string $flow,
        public readonly string $why,
        public readonly array $equals,
        public readonly array $matches,
        public readonly array $deterministic = [],
        public readonly ?string $source = null,
    ) {}

    /** @param array<string,mixed> $raw */
    public static function fromArray(array $raw): self
    {
        return new self(
            flow: (string) ($raw['flow'] ?? ''),
            why: (string) ($raw['why'] ?? ''),
            equals: (array) ($raw['equals'] ?? []),
            matches: (array) ($raw['matches'] ?? []),
            deterministic: array_values((array) ($raw['deterministic'] ?? [])),
            source: isset($raw['source']) ? (string) $raw['source'] : null,
        );
    }

    /**
     * What is wrong with this outcome — one sentence per failure, each NAMING the
     * path.
     *
     * An empty list is the pass. A parity failure that says only "the lanes
     * disagree" sends somebody to read three engines; one that says
     * `out.data.created` sends them to one field.
     *
     * @param  array<string,mixed>  $outputs  a run's outputs, keyed by node id
     * @return list<string>
     */
    public function check(array $outputs): array
    {
        $failures = [];

        foreach ($this->equals as $path => $want) {
            $found = self::at($outputs, (string) $path);
            if (! $found['present']) {
                $failures[] = "{$path}: expected ".self::show($want).', and nothing was published there';

                continue;
            }
            // STRICT: `"1767225600"` and `1767225600` are different answers, and a
            // loose comparison would pass a runtime that stringified its numbers.
            if ($found['value'] !== $want) {
                $failures[] = "{$path}: expected ".self::show($want).', got '.self::show($found['value']);
            }
        }

        foreach ($this->matches as $path => $pattern) {
            $found = self::at($outputs, (string) $path);
            if (! $found['present']) {
                $failures[] = "{$path}: expected a value matching /{$pattern}/, and nothing was published there";

                continue;
            }
            if (! is_string($found['value']) || preg_match('/'.$pattern.'/', $found['value']) !== 1) {
                $failures[] = "{$path}: ".self::show($found['value'])." does not match /{$pattern}/";
            }
        }

        return $failures;
    }

    /**
     * Read a dotted path, distinguishing ABSENT from null.
     *
     * `??` cannot: a path that was never published and one published as null
     * both arrive as null, so a lane that ran nothing would satisfy every golden
     * whose expected value happened to be null.
     *
     * @param  array<string,mixed>  $outputs
     * @return array{present: bool, value: mixed}
     */
    private static function at(array $outputs, string $path): array
    {
        $cursor = $outputs;
        foreach (explode('.', $path) as $segment) {
            if (! is_array($cursor) || ! array_key_exists($segment, $cursor)) {
                return ['present' => false, 'value' => null];
            }
            $cursor = $cursor[$segment];
        }

        return ['present' => true, 'value' => $cursor];
    }

    private static function show(mixed $value): string
    {
        return match (true) {
            is_string($value) => '"'.$value.'"',
            is_bool($value) => $value ? 'true' : 'false',
            $value === null => 'null',
            is_scalar($value) => (string) $value,
            default => json_encode($value) ?: 'a structure',
        };
    }
}
