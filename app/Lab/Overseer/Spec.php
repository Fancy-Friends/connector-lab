<?php

declare(strict_types=1);

namespace App\Lab\Overseer;

/**
 * The brief, frozen.
 *
 * A proposal is an answer to a specific question. A brief that can be edited
 * afterwards turns every proposal into an answer to a question nobody can read
 * any more — so the Spec is immutable, every change returns a new one, and a
 * proposal records the DIGEST of the exact brief it answered.
 *
 * The digest is over canonical JSON (keys sorted at every depth) so it moves when
 * the brief moves and not when a key order does.
 */
final class Spec
{
    /**
     * @param  list<string>  $kinds  the connector kinds to cover; empty means every action kind
     * @param  list<string>  $lanes  the lanes the resulting flows are meant to be compared on
     */
    private function __construct(
        public readonly string $intent,
        public readonly array $kinds,
        public readonly string $mode,
        public readonly array $lanes,
    ) {}

    public static function coverEverything(): self
    {
        return new self(
            intent: 'One runnable test workflow per connector action, in fake mode, so every '
                .'installed connector is exercised on every language lane and a connector that '
                .'stops working is visible before anybody depends on it.',
            kinds: [],
            // FAKE, and not a parameter a caller can widen. The Overseer designs
            // tests; a test that reaches a real provider can charge a card, send an
            // email or publish a post, and "unlikely" is not the standard. A real
            // estate is reached by a person choosing it on a flow, never by a
            // proposal.
            mode: 'fake',
            lanes: ['php', 'node', 'python'],
        );
    }

    /**
     * Rehydrate a brief from its stored array — the inverse of {@see toArray()}.
     *
     * A queued pass reads its brief off the batch row, so the round trip has to
     * be exact: the digest is computed over `toArray()`, and a brief that came
     * back different would answer a question with a digest that no longer names
     * it.
     *
     * @param  array<string,mixed>  $raw
     */
    public static function fromArray(array $raw): self
    {
        return new self(
            intent: (string) ($raw['intent'] ?? ''),
            kinds: array_values((array) ($raw['kinds'] ?? [])),
            mode: (string) ($raw['mode'] ?? 'fake'),
            lanes: array_values((array) ($raw['lanes'] ?? [])),
        );
    }

    /**
     * A brief a PERSON typed, as a Spec.
     *
     * The intent is their words; the kinds are what they `@`-mentioned, or
     * nothing, which means every action kind. The mode is NOT theirs to set —
     * "run this against the live account" typed into a composer still yields a
     * fake-mode brief, because a real estate is chosen on a flow by a person
     * looking at it, never by a sentence a planner will act on.
     *
     * @param  list<string>  $kinds
     */
    public static function for(string $intent, array $kinds = []): self
    {
        return new self(
            intent: trim($intent),
            kinds: array_values(array_unique(array_filter($kinds, 'is_string'))),
            mode: 'fake',
            lanes: ['php', 'node', 'python'],
        );
    }

    /** @param list<string> $kinds */
    public function only(array $kinds): self
    {
        return new self($this->intent, array_values($kinds), $this->mode, $this->lanes);
    }

    /** @return array<string,mixed> */
    public function toArray(): array
    {
        return [
            'intent' => $this->intent,
            'kinds' => $this->kinds,
            'mode' => $this->mode,
            'lanes' => $this->lanes,
        ];
    }

    public function digest(): string
    {
        return hash('sha256', self::canonical($this->toArray()));
    }

    /** The kinds this brief actually asks for, resolved against what is installed. */
    public function resolvedKinds(): array
    {
        $available = Catalogue::actionKinds();

        if ($this->kinds === []) {
            return $available;
        }

        // INTERSECTED, not trusted. A brief naming a kind this host has not
        // installed would otherwise produce a proposal that cannot import, and the
        // reviewer would be the one to discover it.
        return array_values(array_intersect($this->kinds, $available));
    }

    private static function canonical(mixed $value): string
    {
        if (is_array($value)) {
            if (! array_is_list($value)) {
                ksort($value);
            }
            $parts = [];
            foreach ($value as $key => $item) {
                $parts[] = json_encode((string) $key).':'.self::canonical($item);
            }

            return array_is_list($value) ? '['.implode(',', $parts).']' : '{'.implode(',', $parts).'}';
        }

        return (string) json_encode($value, JSON_UNESCAPED_SLASHES);
    }
}
