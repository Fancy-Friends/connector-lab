import { Badge, Button, Callout } from '@particle-academy/react-fancy';
import { FlowEditor } from '@particle-academy/fancy-flow';
import { importWorkflow } from '@particle-academy/fancy-flow/schema';
import { Link, router, usePage } from '@inertiajs/react';
import { useMemo, useState } from 'react';
import type { FlowGraph } from '@particle-academy/fancy-flow/engine';
import { AppLayout } from '@/layouts/AppLayout';
import { registerConnectorKinds } from '@/lib/kinds';
import '@particle-academy/fancy-flow/styles.css';

type Run = { id: number; key: string; status: string; startedAt: string | null };
type Kind = { kind: string; title: string; service: string; role: string };
type Flow = { id: number; name: string; version: number; schema: Record<string, unknown> };

type ParityLane = {
    lane: string;
    engine: string;
    engineVersion: string | null;
    ok: boolean;
    error: string | null;
    goldenFailures: string[];
    durationMs: number | null;
    satisfiedGolden: boolean;
};

type Parity = {
    batch: string;
    digest: string;
    stale: boolean;
    at: string | null;
    agree: boolean;
    hadGolden: boolean;
    lanes: ParityLane[];
};

type Props = { flow: Flow; kinds: Kind[]; runs: Run[]; parity: Parity | null };

// Registered once, at module scope: the editor's palette is the registry, and
// re-registering on every render would rebuild it under the component.
registerConnectorKinds();

/**
 * The editor — the engine's own `<FlowEditor>` over the engine's own stored graph.
 *
 * Two separate buttons, because they answer different questions and merging them
 * would lose the distinction the lab exists for:
 *
 *  - **Run** queues a durable run on the PHP lane. That is the automation.
 *  - **Check parity** runs the same graph on every ready lane and compares each
 *    against the authored golden. That is the measurement.
 */
export default function FlowShow({ flow, kinds, runs, parity }: Props) {
    const { props } = usePage<{ status?: string | null }>();

    const initial = useMemo<FlowGraph | undefined>(() => {
        const imported = importWorkflow(flow.schema, { lenient: true });
        return imported.graph;
    }, [flow.schema]);

    const [graph, setGraph] = useState<FlowGraph | undefined>(initial);
    const [saving, setSaving] = useState(false);

    const save = () => {
        if (!graph) return;
        setSaving(true);
        router.put(
            `/flows/${flow.id}`,
            // Sent as the schema the engines read, with the version they both
            // require — a document without it runs on PHP and is refused by the
            // TypeScript and Python engines.
            {
                schema: {
                    version: 1,
                    name: flow.name,
                    graph: {
                        nodes: graph.nodes.map((node) => ({
                            id: node.id,
                            kind: node.type,
                            label: (node.data as { label?: string })?.label,
                            config: (node.data as { config?: Record<string, unknown> })?.config ?? {},
                            position: { x: Math.round(node.position.x), y: Math.round(node.position.y) },
                        })),
                        edges: graph.edges.map((edge) => ({
                            id: edge.id,
                            source: edge.source,
                            target: edge.target,
                            sourceHandle: edge.sourceHandle ?? undefined,
                            targetHandle: edge.targetHandle ?? undefined,
                        })),
                    },
                },
            },
            { preserveScroll: true, onFinish: () => setSaving(false) },
        );
    };

    return (
        <AppLayout title={flow.name}>
            <div className="flex flex-wrap items-end justify-between gap-3">
                <div>
                    <Link href="/flows" className="text-xs text-zinc-500 hover:text-violet-600">
                        ← Flows
                    </Link>
                    <h1 className="mt-1 text-2xl font-bold text-zinc-900 dark:text-zinc-100">{flow.name}</h1>
                    <p className="mt-1 text-sm text-zinc-500 tabular-nums">
                        version {flow.version} · {kinds.length} connector kinds installed
                    </p>
                </div>
                <div className="flex flex-wrap gap-2">
                    <Button id="save-flow" onClick={save} disabled={saving} color="zinc" variant="outline">
                        {saving ? 'Saving…' : 'Save'}
                    </Button>
                    <Button id="check-parity" onClick={() => router.post(`/flows/${flow.id}/parity`, {}, { preserveScroll: true })} color="sky" variant="soft">
                        Check parity
                    </Button>
                    <Button id="run-flow" onClick={() => router.post(`/flows/${flow.id}/runs`)} color="violet">
                        Run
                    </Button>
                </div>
            </div>

            {props.status && (
                <Callout className="mt-6" color="sky" title="Parity check">
                    <p className="text-sm">{props.status}</p>
                </Callout>
            )}

            {parity && (
                <Callout
                    className="mt-6"
                    color={parity.stale ? 'amber' : parity.agree && parity.lanes.every((l) => l.satisfiedGolden) ? 'emerald' : 'rose'}
                    title={
                        parity.stale
                            ? 'This comparison ran against an older version of the graph'
                            : parity.agree && parity.lanes.every((l) => l.satisfiedGolden)
                              ? 'Every lane satisfied the golden, and the lanes agree'
                              : 'Parity is not clean'
                    }
                >
                    <div className="space-y-2">
                        {/* The digest, not just a timestamp. A verdict on a document
                            that has since changed is not a verdict on this one, and
                            a stale green is the reading worth preventing. */}
                        <p className="font-mono text-xs text-zinc-500">
                            graph {parity.digest}
                            {parity.at ? ` · ${new Date(parity.at).toLocaleString()}` : ''}
                        </p>
                        {!parity.hadGolden && (
                            <p className="text-xs">
                                No authored golden for this flow, so this compares the lanes with each other only — which proves they agree,
                                not that any of them is right.
                            </p>
                        )}
                        <ul className="space-y-1 text-sm">
                            {parity.lanes.map((lane) => (
                                <li key={lane.lane} className="flex flex-wrap items-center gap-2">
                                    <Badge color={lane.satisfiedGolden ? 'emerald' : 'rose'} variant="soft">
                                        {lane.lane}
                                    </Badge>
                                    <span className="font-mono text-xs text-zinc-500">
                                        {lane.engine} {lane.engineVersion ?? '?'} · {lane.durationMs ?? '?'}ms
                                    </span>
                                    {lane.error && <span className="text-xs text-rose-600">{lane.error}</span>}
                                    {lane.goldenFailures.map((failure) => (
                                        <span key={failure} className="text-xs text-rose-600">
                                            {failure}
                                        </span>
                                    ))}
                                </li>
                            ))}
                        </ul>
                    </div>
                </Callout>
            )}

            <div className="mt-6 overflow-hidden rounded-xl border border-zinc-200 bg-white dark:border-zinc-800 dark:bg-zinc-900">
                <FlowEditor value={graph} onChange={setGraph} height={680} showFeed={false} />
            </div>

            <section className="mt-8">
                <h2 className="text-xs font-semibold uppercase tracking-wider text-zinc-400">Recent runs</h2>
                {runs.length === 0 ? (
                    <p className="mt-3 text-sm text-zinc-500">No runs yet.</p>
                ) : (
                    <ul className="mt-3 divide-y divide-zinc-200 overflow-hidden rounded-xl border border-zinc-200 bg-white dark:divide-zinc-800 dark:border-zinc-800 dark:bg-zinc-900">
                        {runs.map((run) => (
                            <li key={run.id} className="flex items-center justify-between gap-3 px-4 py-2.5">
                                <Link href={`/runs/${run.id}`} className="font-mono text-xs text-zinc-700 hover:text-violet-600 dark:text-zinc-300">
                                    {run.key}
                                </Link>
                                <Badge color={statusColor(run.status)} variant="soft">
                                    {run.status}
                                </Badge>
                            </li>
                        ))}
                    </ul>
                )}
            </section>
        </AppLayout>
    );
}

export function statusColor(status: string): 'emerald' | 'rose' | 'amber' | 'sky' | 'zinc' {
    if (status === 'completed') return 'emerald';
    if (status === 'failed') return 'rose';
    if (status === 'skipped') return 'zinc';
    if (status.startsWith('awaiting')) return 'amber';
    return 'sky';
}
