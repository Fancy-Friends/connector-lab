import { Badge, Button, Callout } from '@particle-academy/react-fancy';
import { Link, router, usePage } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { AppLayout } from '@/layouts/AppLayout';

type Proposal = {
    id: number;
    title: string;
    rationale: string;
    planner: string;
    covers: string[];
    nodes: number;
    specDigest: string;
    graphDigest: string;
    status: 'proposed' | 'accepted' | 'rejected';
    workflowId: number | null;
    reason: string | null;
    at: string | null;
};

type Batch = {
    id: number;
    key: string;
    planner: string;
    status: 'queued' | 'running' | 'done' | 'failed';
    proposals: number;
    uncovered: string[];
    outsideBrief: string[];
    refused: Array<{ title: string; covers: string[]; why: string }>;
    error: string | null;
    specDigest: string;
    startedAt: string | null;
    finishedAt: string | null;
    at: string | null;
};

type Tool = { cost: string; readOnly: boolean; describes: string };

type Props = { batches: Batch[]; proposals: Proposal[]; tools: Record<string, Tool>; intent: string };

const BATCH_COLOR: Record<Batch['status'], 'sky' | 'amber' | 'emerald' | 'rose'> = {
    queued: 'sky',
    running: 'amber',
    done: 'emerald',
    failed: 'rose',
};

/**
 * The Overseer's review surface.
 *
 * It designs test workflows and stops. ACCEPTING is what creates a flow, and it
 * happens here — in a request a person made. An agent that could both design a
 * test and enact it would have no reviewable step, and in a lab whose output is a
 * verdict about somebody else's API, the reviewable step is the product.
 *
 * A planning pass is QUEUED and this page reads its ROW. Nothing is planned in the
 * request: a pass runs 28 fake-mode graphs before it stores anything, and one of
 * those in a request holds a PHP worker for the duration. While a pass is queued
 * or running the page polls, so the person who pressed the button sees it land.
 */
export default function OverseerIndex({ batches, proposals, tools, intent }: Props) {
    const { props } = usePage<{ status?: string | null }>();
    const [rejecting, setRejecting] = useState<number | null>(null);
    const [reason, setReason] = useState('');

    const open = proposals.filter((p) => p.status === 'proposed');
    const inFlight = batches.some((b) => b.status === 'queued' || b.status === 'running');

    // Poll only while something is unsettled. A settled page polling forever is
    // a worker's worth of requests for nothing.
    useEffect(() => {
        if (!inFlight) return;
        const timer = setInterval(() => router.reload({ only: ['batches', 'proposals'] }), 2_000);
        return () => clearInterval(timer);
    }, [inFlight]);

    return (
        <AppLayout title="Overseer">
            <div className="flex flex-wrap items-end justify-between gap-3">
                <div>
                    <h1 className="text-2xl font-bold text-zinc-900 dark:text-zinc-100">Overseer</h1>
                    <p className="mt-1 max-w-2xl text-sm text-zinc-500">
                        Designs test workflows and stops there. Accepting a proposal is what creates the flow — the agent cannot create
                        one, run one, or decide whether one passed.
                    </p>
                </div>
                <Button id="plan-proposals" onClick={() => router.post('/overseer/plan')} color="violet" disabled={inFlight}>
                    {inFlight ? 'Designing…' : 'Design proposals'}
                </Button>
            </div>

            {props.status && (
                <Callout className="mt-6" color="sky" title="Planning pass">
                    <p className="text-sm">{props.status}</p>
                </Callout>
            )}

            {batches.length > 0 && (
                <section className="mt-8">
                    <h2 className="text-xs font-semibold uppercase tracking-wider text-zinc-400">Planning passes</h2>
                    <ul className="mt-3 space-y-3">
                        {batches.map((batch) => (
                            <li
                                key={batch.id}
                                id={`batch-${batch.key}`}
                                className="rounded-xl border border-zinc-200 bg-white p-4 dark:border-zinc-800 dark:bg-zinc-900"
                            >
                                <div className="flex flex-wrap items-center gap-2">
                                    <Badge color={BATCH_COLOR[batch.status]} variant="soft">
                                        {batch.status}
                                    </Badge>
                                    <span className="text-sm text-zinc-800 dark:text-zinc-200 tabular-nums">
                                        {batch.proposals} proposal{batch.proposals === 1 ? '' : 's'}
                                    </span>
                                    <span className="font-mono text-xs text-zinc-400">
                                        {batch.planner} · spec {batch.specDigest}
                                        {batch.at ? ` · ${new Date(batch.at).toLocaleString()}` : ''}
                                    </span>
                                </div>

                                {batch.error && (
                                    <p className="mt-2 font-mono text-xs text-rose-600">{batch.error}</p>
                                )}

                                {/* The refusals, in the connector's own words. A connector
                                    the Overseer could not design a runnable test for is a
                                    finding about that connector's config surface — its
                                    schema does not describe what it accepts — and it is the
                                    half worth reading. */}
                                {batch.refused.length > 0 && (
                                    <div className="mt-3 rounded-lg border border-amber-200 bg-amber-50 p-3 dark:border-amber-900 dark:bg-amber-950/40">
                                        <p className="text-xs font-semibold text-amber-800 dark:text-amber-300">
                                            {batch.refused.length} connector(s) refused every config the planner could synthesize
                                        </p>
                                        <ul className="mt-1.5 space-y-1 text-sm">
                                            {batch.refused.map((entry) => (
                                                <li key={entry.title}>
                                                    <strong>{entry.title}</strong>
                                                    <span className="ml-2 font-mono text-xs text-zinc-600 dark:text-zinc-400">{entry.why}</span>
                                                </li>
                                            ))}
                                        </ul>
                                    </div>
                                )}

                                {batch.uncovered.length > 0 && (
                                    <p className="mt-2 text-xs text-rose-600">
                                        Asked for and NOT covered: <span className="font-mono">{batch.uncovered.join(', ')}</span>
                                    </p>
                                )}
                                {batch.status === 'done' && batch.outsideBrief.length > 0 && (
                                    <p className="mt-2 text-xs text-zinc-500">
                                        Outside this brief: <span className="font-mono">{batch.outsideBrief.join(', ')}</span>
                                    </p>
                                )}
                            </li>
                        ))}
                    </ul>
                </section>
            )}

            <section className="mt-8 rounded-xl border border-zinc-200 bg-white p-4 dark:border-zinc-800 dark:bg-zinc-900">
                <h2 className="text-xs font-semibold uppercase tracking-wider text-zinc-400">What it is asked for</h2>
                <p className="mt-2 text-sm text-zinc-700 dark:text-zinc-300">{intent}</p>

                <h2 className="mt-5 text-xs font-semibold uppercase tracking-wider text-zinc-400">
                    What it is allowed to know — every tool free, every tool read-only
                </h2>
                <ul className="mt-2 space-y-1.5">
                    {Object.entries(tools).map(([name, tool]) => (
                        <li key={name} className="flex flex-wrap items-baseline gap-2 text-sm">
                            <code className="font-mono text-xs text-violet-600 dark:text-violet-400">{name}</code>
                            <Badge color="emerald" variant="soft">
                                {tool.cost}
                            </Badge>
                            {tool.readOnly && (
                                <Badge color="zinc" variant="soft">
                                    read-only
                                </Badge>
                            )}
                            <span className="text-zinc-500">{tool.describes}</span>
                        </li>
                    ))}
                </ul>
            </section>

            <section className="mt-10">
                <h2 className="text-xs font-semibold uppercase tracking-wider text-zinc-400">
                    Proposals {open.length > 0 && <span className="text-amber-600">· {open.length} awaiting review</span>}
                </h2>

                {proposals.length === 0 ? (
                    <p className="mt-3 rounded-xl border border-dashed border-zinc-300 p-8 text-center text-sm text-zinc-500 dark:border-zinc-700">
                        Nothing designed yet. Press <strong>Design proposals</strong>.
                    </p>
                ) : (
                    <ul className="mt-3 space-y-3">
                        {proposals.map((proposal) => (
                            <li
                                key={proposal.id}
                                className="rounded-xl border border-zinc-200 bg-white p-4 dark:border-zinc-800 dark:bg-zinc-900"
                            >
                                <div className="flex flex-wrap items-start justify-between gap-3">
                                    <div className="min-w-0">
                                        <div className="flex flex-wrap items-center gap-2">
                                            <span className="font-medium text-zinc-900 dark:text-zinc-100">{proposal.title}</span>
                                            <Badge
                                                color={
                                                    proposal.status === 'accepted'
                                                        ? 'emerald'
                                                        : proposal.status === 'rejected'
                                                          ? 'zinc'
                                                          : 'amber'
                                                }
                                                variant="soft"
                                            >
                                                {proposal.status}
                                            </Badge>
                                        </div>
                                        {/* The rationale, in full. A proposal a reviewer cannot
                                            evaluate without re-deriving the reasoning is one they
                                            will accept on trust, which is the failure the review
                                            step exists to prevent. */}
                                        <p className="mt-2 max-w-3xl text-sm text-zinc-600 dark:text-zinc-400">{proposal.rationale}</p>
                                        <p className="mt-2 font-mono text-xs text-zinc-400 tabular-nums">
                                            {proposal.planner} · {proposal.nodes} nodes · spec {proposal.specDigest} · graph{' '}
                                            {proposal.graphDigest}
                                        </p>
                                        {proposal.reason && (
                                            <p className="mt-1 text-xs text-zinc-500">Rejected: {proposal.reason}</p>
                                        )}
                                    </div>

                                    <div className="flex shrink-0 flex-wrap gap-2">
                                        {proposal.status === 'proposed' ? (
                                            <>
                                                <Button
                                                    id={`accept-${proposal.id}`}
                                                    onClick={() => router.post(`/overseer/proposals/${proposal.id}/accept`)}
                                                    color="emerald"
                                                    variant="soft"
                                                >
                                                    Accept
                                                </Button>
                                                <Button
                                                    id={`reject-${proposal.id}`}
                                                    onClick={() => {
                                                        setRejecting(proposal.id);
                                                        setReason('');
                                                    }}
                                                    color="zinc"
                                                    variant="outline"
                                                >
                                                    Reject
                                                </Button>
                                            </>
                                        ) : proposal.workflowId ? (
                                            <Link
                                                href={`/flows/${proposal.workflowId}`}
                                                className="text-sm text-violet-600 hover:underline"
                                            >
                                                Open the flow →
                                            </Link>
                                        ) : null}
                                    </div>
                                </div>

                                {rejecting === proposal.id && (
                                    <div className="mt-3 flex flex-wrap items-center gap-2 border-t border-zinc-100 pt-3 dark:border-zinc-800">
                                        <input
                                            id={`reason-${proposal.id}`}
                                            value={reason}
                                            onChange={(event) => setReason(event.target.value)}
                                            placeholder="Why not? A rejection with no reason reads as one nobody opened."
                                            className="min-w-0 flex-1 rounded-lg border border-zinc-300 px-3 py-1.5 text-sm dark:border-zinc-700 dark:bg-zinc-950"
                                        />
                                        <Button
                                            id={`confirm-reject-${proposal.id}`}
                                            onClick={() =>
                                                router.post(
                                                    `/overseer/proposals/${proposal.id}/reject`,
                                                    { reason },
                                                    { onSuccess: () => setRejecting(null) },
                                                )
                                            }
                                            color="rose"
                                            variant="soft"
                                        >
                                            Confirm
                                        </Button>
                                    </div>
                                )}
                            </li>
                        ))}
                    </ul>
                )}
            </section>
        </AppLayout>
    );
}
