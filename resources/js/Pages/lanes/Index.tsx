import { Badge, Callout } from '@particle-academy/react-fancy';
import { AppLayout } from '@/layouts/AppLayout';

type Lane = {
    name: string;
    language: string;
    engine: string;
    version: string | null;
    unavailable: string | null;
    notes: string[];
    pending: { why: string; closedBy: string; decidedOn: string } | null;
};

type Row = {
    id: number;
    batch: string;
    graph: string;
    digest: string;
    lane: string;
    version: string | null;
    ok: boolean;
    satisfiedGolden: boolean;
    goldenFailures: string[];
    error: string | null;
    durationMs: number | null;
    at: string | null;
};

type Props = { lanes: Lane[]; recent: Row[] };

/**
 * The lanes — one engine per language, all reading the same WorkflowSchema.
 *
 * The page leads with what CANNOT run, because that is the fact a reader is most
 * likely to get wrong: a lab showing three lanes and quietly comparing two looks
 * identical to one comparing three.
 */
export default function LanesIndex({ lanes, recent }: Props) {
    const blocked = lanes.filter((lane) => lane.unavailable !== null);
    const limited = lanes.filter((lane) => lane.unavailable === null && lane.notes.length > 0);

    return (
        <AppLayout title="Language lanes">
            <h1 className="text-2xl font-bold text-zinc-900 dark:text-zinc-100">Language lanes</h1>
            <p className="mt-1 text-sm text-zinc-500">
                One engine per language, every one running the same WorkflowSchema unchanged. A lane is judged against an authored golden
                first, and against the other lanes second — three engines agreeing proves they agree, not that any is right.
            </p>

            {blocked.length > 0 && (
                <Callout className="mt-6" color="rose" title={`${blocked.length} lane(s) cannot run`}>
                    <ul className="space-y-1 text-sm">
                        {blocked.map((lane) => (
                            <li key={lane.name}>
                                <strong>{lane.language}</strong> — {lane.unavailable}
                            </li>
                        ))}
                    </ul>
                </Callout>
            )}

            {limited.map((lane) => (
                <Callout
                    key={lane.name}
                    className="mt-6"
                    color="amber"
                    title={`${lane.language} parity is unproven — declared, not skipped`}
                >
                    {lane.pending ? (
                        <div className="space-y-2 text-sm">
                            <p>{lane.pending.why}</p>
                            <p>
                                <strong>Closed by:</strong> {lane.pending.closedBy}
                            </p>
                            <p className="text-xs text-zinc-500">Decided {lane.pending.decidedOn}</p>
                        </div>
                    ) : (
                        <p className="text-sm">
                            The engine is fine. These packages carry the request builders and no{' '}
                            <code className="font-mono text-xs">flow</code> module, so their nodes cannot run on this lane — which is a gap
                            in the generator, not in the engine.
                        </p>
                    )}
                    <ul className="mt-2 max-h-40 space-y-0.5 overflow-y-auto font-mono text-xs text-zinc-600 dark:text-zinc-400">
                        {lane.notes.map((note) => (
                            <li key={note}>{note}</li>
                        ))}
                    </ul>
                </Callout>
            ))}

            <div className="mt-8 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                {lanes.map((lane) => (
                    <div
                        key={lane.name}
                        className="rounded-xl border border-zinc-200 bg-white p-4 dark:border-zinc-800 dark:bg-zinc-900"
                    >
                        <div className="flex items-center justify-between gap-2">
                            <h2 className="font-semibold text-zinc-900 dark:text-zinc-100">{lane.language}</h2>
                            <Badge color={lane.unavailable ? 'rose' : lane.notes.length > 0 ? 'amber' : 'emerald'} variant="soft">
                                {lane.unavailable ? 'blocked' : lane.notes.length > 0 ? 'partial' : 'ready'}
                            </Badge>
                        </div>
                        <p className="mt-2 font-mono text-xs text-zinc-500">{lane.engine}</p>
                        <p className="mt-1 font-mono text-xs tabular-nums text-zinc-700 dark:text-zinc-300">
                            {lane.version ?? 'version unreadable'}
                        </p>
                    </div>
                ))}
            </div>

            <section className="mt-10">
                <h2 className="text-xs font-semibold uppercase tracking-wider text-zinc-400">Recent lane runs</h2>
                {recent.length === 0 ? (
                    <p className="mt-3 text-sm text-zinc-500">
                        Nothing recorded yet. Open a flow and press <strong>Check parity</strong>.
                    </p>
                ) : (
                    <div className="mt-3 overflow-x-auto rounded-xl border border-zinc-200 bg-white dark:border-zinc-800 dark:bg-zinc-900">
                        <table className="w-full text-left text-sm">
                            <thead className="border-b border-zinc-200 text-xs uppercase tracking-wider text-zinc-400 dark:border-zinc-800">
                                <tr>
                                    <th className="px-4 py-2 font-semibold">Graph</th>
                                    <th className="px-4 py-2 font-semibold">Digest</th>
                                    <th className="px-4 py-2 font-semibold">Lane</th>
                                    <th className="px-4 py-2 font-semibold">Engine</th>
                                    <th className="px-4 py-2 font-semibold">Verdict</th>
                                    <th className="px-4 py-2 font-semibold">ms</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-zinc-100 dark:divide-zinc-800">
                                {recent.map((row) => (
                                    <tr key={row.id}>
                                        <td className="px-4 py-2">{row.graph}</td>
                                        {/* The digest, because a lane is judged against the graph it
                                            actually ran — two rows with different digests never
                                            disagreed, they ran different documents. */}
                                        <td className="px-4 py-2 font-mono text-xs text-zinc-500">{row.digest}</td>
                                        <td className="px-4 py-2">{row.lane}</td>
                                        <td className="px-4 py-2 font-mono text-xs tabular-nums text-zinc-500">{row.version ?? '?'}</td>
                                        <td className="px-4 py-2">
                                            <Badge color={row.satisfiedGolden ? 'emerald' : 'rose'} variant="soft">
                                                {row.satisfiedGolden ? 'golden' : row.ok ? 'ran, wrong' : 'failed'}
                                            </Badge>
                                            {(row.goldenFailures.length > 0 || row.error) && (
                                                <span className="ml-2 font-mono text-xs text-rose-600">
                                                    {row.error ?? row.goldenFailures[0]}
                                                </span>
                                            )}
                                        </td>
                                        <td className="px-4 py-2 font-mono text-xs tabular-nums text-zinc-500">{row.durationMs ?? '—'}</td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}
            </section>
        </AppLayout>
    );
}
