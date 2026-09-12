import { Badge, Callout } from '@particle-academy/react-fancy';
import { Link } from '@inertiajs/react';
import { AppLayout } from '@/layouts/AppLayout';
import { statusColor } from '@/Pages/flows/Show';

type RunEvent = { type?: string; nodeId?: string; level?: string; message?: string; status?: string; portId?: string };

type Run = {
    id: number;
    key: string;
    status: string;
    flow: string;
    flowId: number | null;
    nodes: number;
    startedAt: string | null;
    finishedAt: string | null;
    schema: { graph?: { nodes?: Array<{ id: string; kind: string; label?: string }> } };
    outputs: Record<string, unknown>;
    nodeOutputs: Record<string, unknown>;
    events: RunEvent[];
    error: string | null;
    initialInputs: Record<string, unknown>;
};

type Props = { run: Run };

/**
 * One run: what it produced, per node.
 *
 * Per NODE rather than only the terminal output, because "the workflow completed"
 * is not the question a lab asks. A run can complete having skipped the connector
 * under test, and the only way to see that is to look at what each node actually
 * published.
 */
export default function RunShow({ run }: Props) {
    const nodes = run.schema.graph?.nodes ?? [];
    const logs = run.events.filter((event) => event.type === 'log');

    return (
        <AppLayout title={`Run ${run.key}`}>
            <div className="flex flex-wrap items-end justify-between gap-3">
                <div>
                    <Link href="/runs" className="text-xs text-zinc-500 hover:text-violet-600">
                        ← Runs
                    </Link>
                    <h1 className="mt-1 font-mono text-xl font-bold text-zinc-900 dark:text-zinc-100">{run.key}</h1>
                    <p className="mt-1 text-sm text-zinc-500">
                        {run.flowId ? (
                            <Link href={`/flows/${run.flowId}`} className="hover:text-violet-600">
                                {run.flow}
                            </Link>
                        ) : (
                            run.flow
                        )}
                        {run.startedAt ? ` · started ${new Date(run.startedAt).toLocaleString()}` : ''}
                    </p>
                </div>
                <Badge color={statusColor(run.status)} variant="soft">
                    {run.status}
                </Badge>
            </div>

            {run.error && (
                <Callout className="mt-6" color="rose" title="The run failed">
                    <p className="font-mono text-xs">{run.error}</p>
                </Callout>
            )}

            <section className="mt-8">
                <h2 className="text-xs font-semibold uppercase tracking-wider text-zinc-400">What each node published</h2>
                <div className="mt-3 space-y-3">
                    {nodes.map((node) => {
                        const value = run.outputs[node.id] ?? run.nodeOutputs[node.id];
                        const ran = value !== undefined;

                        return (
                            <div
                                key={node.id}
                                className="overflow-hidden rounded-xl border border-zinc-200 bg-white dark:border-zinc-800 dark:bg-zinc-900"
                            >
                                <div className="flex flex-wrap items-center justify-between gap-2 border-b border-zinc-100 px-4 py-2 dark:border-zinc-800">
                                    <div>
                                        <span className="font-medium text-zinc-900 dark:text-zinc-100">{node.label ?? node.id}</span>
                                        <span className="ml-2 font-mono text-xs text-zinc-500">{node.kind}</span>
                                    </div>
                                    {/* "did not run" is said out loud. A node with no output and a
                                        node that published null are different answers, and a blank
                                        row would read as the second. */}
                                    <Badge color={ran ? 'emerald' : 'zinc'} variant="soft">
                                        {ran ? 'published' : 'did not run'}
                                    </Badge>
                                </div>
                                {ran && (
                                    <pre className="overflow-x-auto px-4 py-3 font-mono text-xs text-zinc-700 dark:text-zinc-300">
                                        {JSON.stringify(value, null, 2)}
                                    </pre>
                                )}
                            </div>
                        );
                    })}
                </div>
            </section>

            {logs.length > 0 && (
                <section className="mt-8">
                    <h2 className="text-xs font-semibold uppercase tracking-wider text-zinc-400">Run log</h2>
                    <ul className="mt-3 divide-y divide-zinc-100 overflow-hidden rounded-xl border border-zinc-200 bg-white dark:divide-zinc-800 dark:border-zinc-800 dark:bg-zinc-900">
                        {logs.map((event, index) => (
                            <li key={index} className="flex flex-wrap gap-2 px-4 py-2 font-mono text-xs">
                                <Badge color={event.level === 'warn' ? 'amber' : event.level === 'error' ? 'rose' : 'zinc'} variant="soft">
                                    {event.level ?? 'info'}
                                </Badge>
                                {event.nodeId && <span className="text-zinc-400">{event.nodeId}</span>}
                                <span className="text-zinc-700 dark:text-zinc-300">{event.message}</span>
                            </li>
                        ))}
                    </ul>
                </section>
            )}
        </AppLayout>
    );
}
