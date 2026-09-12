import { Badge, Button, Callout } from '@particle-academy/react-fancy';
import { Link, router, usePage } from '@inertiajs/react';
import { useState } from 'react';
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

type Tool = { cost: string; readOnly: boolean; describes: string };

type Props = { proposals: Proposal[]; tools: Record<string, Tool>; intent: string };

/**
 * The Overseer's review surface.
 *
 * It designs test workflows and stops. ACCEPTING is what creates a flow, and it
 * happens here — in a request a person made. An agent that could both design a
 * test and enact it would have no reviewable step, and in a lab whose output is a
 * verdict about somebody else's API, the reviewable step is the product.
 */
export default function OverseerIndex({ proposals, tools, intent }: Props) {
    const { props } = usePage<{ status?: string | null; refused?: Array<{ title: string; why: string }> }>();
    const [rejecting, setRejecting] = useState<number | null>(null);
    const [reason, setReason] = useState('');

    const open = proposals.filter((p) => p.status === 'proposed');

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
                <Button id="plan-proposals" onClick={() => router.post('/overseer/plan')} color="violet">
                    Design proposals
                </Button>
            </div>

            {props.status && (
                <Callout className="mt-6" color="sky" title="Planning pass">
                    <p className="text-sm">{props.status}</p>
                </Callout>
            )}

            {/* The refusals, in the connector's own words. A connector the Overseer
                could not design a runnable test for is a finding about that
                connector's config surface — its schema does not describe what it
                actually accepts — and it is the half worth reading. */}
            {props.refused && props.refused.length > 0 && (
                <Callout
                    className="mt-4"
                    color="amber"
                    title={`${props.refused.length} connector(s) refused every config the planner could synthesize`}
                >
                    <ul className="space-y-1.5 text-sm">
                        {props.refused.map((entry) => (
                            <li key={entry.title}>
                                <strong>{entry.title}</strong>
                                <span className="ml-2 font-mono text-xs text-zinc-600 dark:text-zinc-400">{entry.why}</span>
                            </li>
                        ))}
                    </ul>
                </Callout>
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
