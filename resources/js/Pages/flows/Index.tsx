import { Badge, Button } from '@particle-academy/react-fancy';
import { Link, router } from '@inertiajs/react';
import { AppLayout } from '@/layouts/AppLayout';

type Flow = { id: number; name: string; version: number; nodes: number; runs: number; updatedAt: string | null };
type Template = { name: string; title: string; kinds: string[] };

type Props = { flows: Flow[]; templates: Template[] };

/**
 * The automations.
 *
 * The templates are the PARITY graphs, not a separate set of examples: a flow
 * created from one is the same document the lanes compare, so a defect visible in
 * the editor is a defect the parity suite is already running.
 */
export default function FlowsIndex({ flows, templates }: Props) {
    return (
        <AppLayout title="Flows">
            <div className="flex flex-wrap items-end justify-between gap-3">
                <div>
                    <h1 className="text-2xl font-bold text-zinc-900 dark:text-zinc-100">Flows</h1>
                    <p className="mt-1 text-sm text-zinc-500">
                        Stored in the engine&rsquo;s own <code className="font-mono text-xs">fancy_flow_workflows</code> table. Runs are
                        queued, not executed in the request.
                    </p>
                </div>
                <Button
                    id="new-empty-flow"
                    onClick={() => router.post('/flows', { name: 'Untitled flow' })}
                    color="zinc"
                    variant="outline"
                >
                    New empty flow
                </Button>
            </div>

            <section className="mt-8">
                <h2 className="text-xs font-semibold uppercase tracking-wider text-zinc-400">Start from a parity graph</h2>
                <div className="mt-3 grid gap-3 sm:grid-cols-2">
                    {templates.map((template) => (
                        <div
                            key={template.name}
                            className="flex flex-col gap-3 rounded-xl border border-zinc-200 bg-white p-4 dark:border-zinc-800 dark:bg-zinc-900"
                        >
                            <div>
                                <p className="font-medium text-zinc-900 dark:text-zinc-100">{template.title}</p>
                                <p className="mt-1 font-mono text-xs text-zinc-500">{template.kinds.join(' · ')}</p>
                            </div>
                            <Button
                                id={`new-flow-${template.name}`}
                                onClick={() => router.post('/flows', { from: template.name })}
                                color="violet"
                                variant="soft"
                                className="self-start"
                            >
                                Create
                            </Button>
                        </div>
                    ))}
                </div>
            </section>

            <section className="mt-10">
                <h2 className="text-xs font-semibold uppercase tracking-wider text-zinc-400">Your flows</h2>

                {flows.length === 0 ? (
                    <p className="mt-3 rounded-xl border border-dashed border-zinc-300 p-8 text-center text-sm text-zinc-500 dark:border-zinc-700">
                        No flows yet. Create one from a parity graph above — an empty list and a broken page look the same, so this says
                        which.
                    </p>
                ) : (
                    <ul className="mt-3 divide-y divide-zinc-200 overflow-hidden rounded-xl border border-zinc-200 bg-white dark:divide-zinc-800 dark:border-zinc-800 dark:bg-zinc-900">
                        {flows.map((flow) => (
                            <li key={flow.id} className="flex flex-wrap items-center justify-between gap-3 px-4 py-3">
                                <div>
                                    <Link
                                        href={`/flows/${flow.id}`}
                                        className="font-medium text-zinc-900 hover:text-violet-600 dark:text-zinc-100"
                                    >
                                        {flow.name}
                                    </Link>
                                    <p className="mt-0.5 text-xs text-zinc-500 tabular-nums">
                                        v{flow.version} · {flow.nodes} node{flow.nodes === 1 ? '' : 's'} · {flow.runs} run
                                        {flow.runs === 1 ? '' : 's'}
                                    </p>
                                </div>
                                <Badge color={flow.nodes > 0 ? 'zinc' : 'amber'} variant="soft">
                                    {flow.nodes > 0 ? 'ready' : 'empty canvas'}
                                </Badge>
                            </li>
                        ))}
                    </ul>
                )}
            </section>
        </AppLayout>
    );
}
