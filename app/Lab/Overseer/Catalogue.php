<?php

declare(strict_types=1);

namespace App\Lab\Overseer;

use App\Lab\ConnectorIndex;
use App\Lab\Lanes\LaneRegistry;
use App\Lab\Parity\ParitySuite;
use FancyFlow\Mcp\Server\FlowBuilderServer;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

/**
 * Everything the Overseer is allowed to KNOW — and nothing it can change.
 *
 * Every entry is a `describe_*`: read-only, and free. Both properties are
 * declared rather than implied, and a test asserts them, because the failure they
 * prevent is the one that cannot be seen afterwards. A planner with a tool that
 * writes has produced something other than a proposal, and a planner whose tools
 * cost something will be given a budget, and a budget is a reason to guess
 * instead of look.
 *
 * Derived from the index, the parity suite and the lane registry — the same
 * sources the rest of the lab reads. The Overseer holds no catalogue of its own,
 * so it cannot propose a graph for a connector that is not installed.
 */
final class Catalogue
{
    /** The engine's own kinds, which every host has and no connector ships. */
    public const ENGINE_KINDS = [
        'manual_trigger', 'webhook_trigger', 'schedule_trigger', 'branch', 'for_each',
        'merge', 'subflow', 'switch_case', 'transform', 'wait', 'log', 'output', 'webhook_out',
        'note', 'subgraph', 'user_input', 'rich_user_input', 'human_approval', 'notify',
        'memory_store', 'data_store', 'variable', 'llm_call', 'llm_router', 'tool_use',
        'embed_search', 'api_request', 'agent', 'lane', 'terminal_lane',
        'terminal_run', 'terminal_send', 'terminal_await',
    ];

    /**
     * The tools, each declaring what it costs and that it cannot write.
     *
     * @return array<string, array{cost: string, readOnly: bool, describes: string}>
     */
    public static function tools(): array
    {
        return [
            'describe_connectors' => ['cost' => 'free', 'readOnly' => true, 'describes' => 'every installed connector, its kinds and which packages carry them'],
            'describe_kind' => ['cost' => 'free', 'readOnly' => true, 'describes' => 'one kind: its role, its service, its side effects and what it needs configured'],
            'describe_goldens' => ['cost' => 'free', 'readOnly' => true, 'describes' => 'the authored expectations that already exist, so a proposal does not duplicate one'],
            'describe_lanes' => ['cost' => 'free', 'readOnly' => true, 'describes' => 'the language lanes, their engines and which of them can currently run'],
        ] + self::flowTools();
    }

    /**
     * The `fancy-flow-mcp` tools the package itself declares read-only.
     *
     * Derived, twice over: the candidate list is `FlowBuilderServer::$tools`, read
     * by reflection off the server's own declaration, and the filter is the
     * `#[IsReadOnly]` attribute on each class. Never a list of names here — a
     * write tool that arrives in a later version without the attribute is simply
     * never offered, and a read-only one that arrives is offered without an edit.
     *
     * What this withholds, and why it matters more here than in most hosts: of
     * the nine writes, seven touch a scratch draft and would be survivable under
     * the propose-only guard, but `run_workflow` EXECUTES a graph and
     * `delete_workflow` destroys one. For a connector lab, the first is the
     * difference between a planner sketching a graph and a planner firing real
     * calls at Stripe. FlowMcpSurfaceTest pins that both are declared writes.
     *
     * @return array<string, array{cost: string, readOnly: bool, describes: string}>
     */
    public static function flowTools(): array
    {
        $declared = (new \ReflectionClass(FlowBuilderServer::class))
            ->getProperty('tools')
            ->getDefaultValue();

        $tools = [];
        foreach ((array) $declared as $class) {
            if ((new \ReflectionClass($class))->getAttributes(IsReadOnly::class) === []) {
                continue;
            }
            $tool = app($class);
            $tools[$tool->name()] = ['cost' => 'free', 'readOnly' => true, 'describes' => $tool->description()];
        }

        return $tools;
    }

    /**
     * The read-only flow tool CLASSES, for wrapping.
     *
     * @return list<class-string<Tool>>
     */
    public static function flowToolClasses(): array
    {
        $declared = (new \ReflectionClass(FlowBuilderServer::class))
            ->getProperty('tools')
            ->getDefaultValue();

        return array_values(array_filter(
            (array) $declared,
            static fn (string $class): bool => (new \ReflectionClass($class))
                ->getAttributes(IsReadOnly::class) !== [],
        ));
    }

    /** @return list<array<string,mixed>> */
    public static function describeConnectors(): array
    {
        return array_map(static fn (array $item): array => [
            'kind' => $item['kind'],
            'title' => $item['title'] ?? $item['kind'],
            'service' => $item['service'],
            'serviceTitle' => $item['serviceTitle'] ?? $item['service'],
            'role' => $item['role'],
            'sideEffects' => $item['sideEffects'] ?? null,
            'sandbox' => $item['sandbox']['kind'] ?? null,
            // Said out loud because it changes what a test can prove: a connector
            // whose only estate is the real one cannot be exercised for real at all,
            // and a proposal that implies otherwise is worse than none.
            'sandboxSelectable' => (bool) ($item['sandbox']['selectable'] ?? false),
            'environments' => $item['environments'] ?? [],
        ], ConnectorIndex::fromSnapshot()->items);
    }

    /** @return array<string,mixed>|null */
    public static function describeKind(string $kind): ?array
    {
        foreach (self::describeConnectors() as $item) {
            if ($item['kind'] === $kind) {
                return $item;
            }
        }

        return null;
    }

    /** @return list<array<string,mixed>> */
    public static function describeGoldens(): array
    {
        $described = [];
        foreach (ParitySuite::load()->graphs() as $graph) {
            $described[] = [
                'graph' => $graph->name,
                'title' => $graph->title,
                'covers' => $graph->connectorKinds(),
                'assertions' => count($graph->golden?->equals ?? []) + count($graph->golden?->matches ?? []),
                'why' => $graph->golden?->why,
            ];
        }

        return $described;
    }

    /** @return list<array<string,mixed>> */
    public static function describeLanes(LaneRegistry $lanes): array
    {
        return array_values(array_map(static fn ($lane): array => [
            'lane' => $lane->name(),
            'language' => $lane->language(),
            'engine' => $lane->engine(),
            'version' => $lane->engineVersion(),
            'canRun' => $lane->unavailable() === null,
        ], $lanes->all()));
    }

    /**
     * The kinds a proposal can build a runnable graph around.
     *
     * ACTIONS only. A trigger is started by the provider — a webhook it sends, a
     * poll we schedule — so a graph that begins with one cannot be run by pressing
     * Run, and proposing it would produce something that looks testable and is
     * not.
     *
     * @return list<string>
     */
    public static function actionKinds(): array
    {
        $kinds = [];
        foreach (self::describeConnectors() as $item) {
            if ($item['role'] === 'action') {
                $kinds[] = $item['kind'];
            }
        }

        return $kinds;
    }

    public static function isConnectorKind(string $kind): bool
    {
        return ! in_array(str_replace('@particle-academy/', '', $kind), self::ENGINE_KINDS, true);
    }
}
