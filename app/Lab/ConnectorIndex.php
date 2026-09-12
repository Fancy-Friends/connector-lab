<?php

declare(strict_types=1);

namespace App\Lab;

use RuntimeException;

/**
 * The connector index, as the lab snapshotted it from the public endpoint.
 *
 * One item per node KIND; a provider is the set of items sharing a `service`.
 * The lab derives everything it shows from here — it carries no list of
 * providers of its own, because a second list is a second copy of a fact the
 * connectors already publish, and it would be wrong the day one ships.
 */
final class ConnectorIndex
{
    /**
     * The four packages every provider ships, named ONCE.
     *
     * This list was `['php', 'ui']` while the lab had one lane, and widening it
     * was the whole fix for a Node lane that could not run a node: `providers()`
     * is a shaping gate, and a gate that drops a fact makes the fact invisible
     * from the other side rather than absent. Each slot feeds a lane — ui draws,
     * php runs, js runs, py runs.
     */
    public const SLOTS = ['ui', 'js', 'php', 'py'];

    /** @param list<array<string,mixed>> $items the non-planned kinds */
    private function __construct(public readonly array $items) {}

    public static function snapshotPath(): string
    {
        return resource_path('connectors/index.json');
    }

    public static function fromSnapshot(?string $path = null): self
    {
        $path ??= self::snapshotPath();

        if (! is_file($path)) {
            throw new RuntimeException("no connector index at {$path}. Run `php artisan lab:index:pull`.");
        }

        return self::fromArray(json_decode((string) file_get_contents($path), true, flags: JSON_THROW_ON_ERROR));
    }

    /** @param array<string,mixed> $index */
    public static function fromArray(array $index): self
    {
        $problems = self::problems($index);

        if ($problems !== []) {
            throw new RuntimeException('the connector index is unusable: '.implode('; ', $problems));
        }

        return new self(array_values(array_filter(
            $index['items'],
            static fn (array $item): bool => $item['status'] !== 'planned',
        )));
    }

    /**
     * What stops this index being usable — empty when it is fine.
     *
     * The shape a host relies on, checked where the file ARRIVES, so a bad
     * index is refused at the pull rather than discovered by a blank page.
     *
     * @return list<string>
     */
    public static function problems(mixed $index): array
    {
        if (! is_array($index) || ! is_array($index['items'] ?? null)) {
            return ['it has no `items` array — it is not the public index shape'];
        }

        $problems = [];

        if ($index['items'] === []) {
            $problems[] = 'it is empty';
        }
        if (($index['count'] ?? null) !== count($index['items'])) {
            $problems[] = sprintf('it declares count %s but carries %d items', json_encode($index['count'] ?? null), count($index['items']));
        }

        foreach ($index['items'] as $i => $item) {
            foreach (['kind', 'service', 'serviceTitle', 'status', 'role'] as $key) {
                if (! isset($item[$key])) {
                    $problems[] = "item {$i} has no `{$key}`";
                }
            }
            foreach (self::SLOTS as $package) {
                if (empty($item['packages'][$package]['name']) || empty($item['packages'][$package]['version'])) {
                    $problems[] = "item {$i} names no {$package} package and version";
                }
            }
        }

        return $problems;
    }

    /**
     * One entry per provider, keyed and sorted by service.
     *
     * @return array<string, array{service: string, title: string, domain: ?string, packages: array<string, array{name: string, version: string}>, kinds: list<array{kind: string, title: string, role: string}>}>
     */
    public function providers(): array
    {
        $providers = [];

        foreach ($this->items as $item) {
            $service = $item['service'];
            $packages = [];
            foreach (self::SLOTS as $slot) {
                $packages[$slot] = [
                    'name' => $item['packages'][$slot]['name'],
                    'version' => $item['packages'][$slot]['version'],
                ];
            }

            $providers[$service] ??= [
                'service' => $service,
                'title' => $item['serviceTitle'],
                'domain' => $item['domain'] ?? null,
                'packages' => $packages,
                'kinds' => [],
            ];

            // Every kind of one provider ships in the same two packages. An index
            // that disagrees with itself is a defect upstream, said out loud here
            // rather than papered over by whichever item happened to come first.
            if ($providers[$service]['packages'] !== $packages) {
                throw new RuntimeException("the index names two different package sets for {$service}");
            }

            $providers[$service]['kinds'][] = [
                'kind' => $item['kind'],
                'title' => $item['title'] ?? $item['kind'],
                'role' => $item['role'],
            ];
        }

        ksort($providers);

        return $providers;
    }
}
