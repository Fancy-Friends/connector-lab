import { Badge } from '@particle-academy/react-fancy';
import { Link } from '@inertiajs/react';
import { AppLayout } from '@/layouts/AppLayout';
import { statusColor } from '@/Pages/flows/Show';

type Run = {
    id: number;
    key: string;
    status: string;
    flow: string;
    flowId: number | null;
    nodes: number;
    startedAt: string | null;
};

type Props = { runs: Run[] };

/** Every run the engine has recorded, newest first. */
export default function RunsIndex({ runs }: Props) {
    return (
        <AppLayout title="Runs">
            <h1 className="text-2xl font-bold text-zinc-900 dark:text-zinc-100">Runs</h1>
            <p className="mt-1 text-sm text-zinc-500">
                Queued through <code className="font-mono text-xs">FancyFlow::dispatch()</code> and carried by the worker, so a run
                survives the request that started it.
            </p>

            {runs.length === 0 ? (
                <p className="mt-8 rounded-xl border border-dashed border-zinc-300 p-8 text-center text-sm text-zinc-500 dark:border-zinc-700">
                    No runs yet. Open a flow and press Run.
                </p>
            ) : (
                <ul className="mt-6 divide-y divide-zinc-200 overflow-hidden rounded-xl border border-zinc-200 bg-white dark:divide-zinc-800 dark:border-zinc-800 dark:bg-zinc-900">
                    {runs.map((run) => (
                        <li key={run.id} className="flex flex-wrap items-center justify-between gap-3 px-4 py-3">
                            <div>
                                <Link href={`/runs/${run.id}`} className="font-mono text-sm text-zinc-800 hover:text-violet-600 dark:text-zinc-200">
                                    {run.key}
                                </Link>
                                <p className="mt-0.5 text-xs text-zinc-500 tabular-nums">
                                    {run.flow} · {run.nodes} node{run.nodes === 1 ? '' : 's'}
                                    {run.startedAt ? ` · ${new Date(run.startedAt).toLocaleString()}` : ''}
                                </p>
                            </div>
                            <Badge color={statusColor(run.status)} variant="soft">
                                {run.status}
                            </Badge>
                        </li>
                    ))}
                </ul>
            )}
        </AppLayout>
    );
}
