import { Badge, PromptInput, cn } from '@particle-academy/react-fancy';
import type { PromptMention } from '@particle-academy/react-fancy';
import { Link, router, usePage } from '@inertiajs/react';
import { useEffect, useState } from 'react';

type Latest = {
    key: string;
    status: 'queued' | 'running' | 'done' | 'failed';
    planner: string;
    proposals: number;
    refused: number;
    error: string | null;
    intent: string;
};

type OverseerProps = {
    mode: string;
    planner: string;
    awaitingReview: number;
    inFlight: boolean;
    latest: Latest | null;
    mentions: PromptMention[];
};

const EXAMPLES = [
    'Prove every email connector can send in fake mode.',
    'Design a two-step flow: create a Stripe customer, then email them with Resend.',
    'Which connectors have no golden yet? Propose one graph for each.',
];

/**
 * The Overseer as a companion on every page — a trigger and a flyout, never a
 * destination.
 *
 * Fancy's shape, adopted after they built the destination first and threw the
 * page away: the moment somebody wants a sharper trial is the moment they are
 * reading a verdict, and a navigation costs them the thing they were reacting
 * to. The trigger floats bottom-right on every lab page; the layout reserves the
 * space it floats in so it never covers a control.
 *
 * Approval stays on its own page. A chat confirmation approves a sentence ABOUT
 * a proposal; the review page approves the proposal, with its frozen spec digest
 * beside it. This surface asks and reports — it never accepts.
 */
export function OverseerCompanion() {
    const { props } = usePage<{ overseer?: OverseerProps; status?: string | null }>();
    const overseer = props.overseer;
    const [open, setOpen] = useState(false);

    // Poll only while a pass is in flight, so the dot goes quiet on its own.
    useEffect(() => {
        if (!overseer?.inFlight) return;
        const timer = setInterval(() => router.reload({ only: ['overseer'] }), 3_000);
        return () => clearInterval(timer);
    }, [overseer?.inFlight]);

    if (!overseer) return null;

    const dot = overseer.inFlight
        ? 'bg-amber-400 animate-pulse'
        : overseer.awaitingReview > 0
          ? 'bg-amber-500'
          : 'bg-emerald-500';

    const submit = (text: string) => {
        const brief = text.trim();
        if (brief.length < 3) return;
        // What was @-mentioned, matched against the picker's own names. The server
        // validates every id against what this host can run.
        const kinds = overseer.mentions.filter((m) => brief.includes(`@${m.name}`)).map((m) => m.id);
        router.post('/overseer/brief', { brief, kinds }, { preserveScroll: true, only: ['overseer', 'status', 'errors'] });
    };

    return (
        <>
            {/* The trigger: avatar, name, one-line purpose, status dot. The dot is
                the reason a second click never reads as "nothing happened". */}
            <button
                id="overseer-trigger"
                type="button"
                onClick={() => setOpen((v) => !v)}
                aria-expanded={open}
                aria-controls="overseer-flyout"
                className="fixed bottom-5 right-5 z-40 flex items-center gap-3 rounded-full border border-zinc-200 bg-white py-2 pl-2 pr-4 shadow-lg transition hover:shadow-xl dark:border-zinc-700 dark:bg-zinc-900"
            >
                <span className="grid h-8 w-8 place-items-center rounded-full bg-violet-600 font-mono text-xs font-bold text-white">O</span>
                <span className="text-left">
                    <span className="block text-sm font-semibold text-zinc-900 dark:text-zinc-100">Overseer</span>
                    <span className="block text-[11px] text-zinc-500">designs test workflows · you decide</span>
                </span>
                <span aria-hidden className={cn('ml-1 h-2.5 w-2.5 rounded-full', dot)} />
                {overseer.awaitingReview > 0 && (
                    <Badge color="amber" variant="soft">
                        {overseer.awaitingReview} to review
                    </Badge>
                )}
            </button>

            {open && (
                <aside
                    id="overseer-flyout"
                    aria-label="Overseer"
                    className="fixed inset-y-0 right-0 z-50 flex w-full max-w-md flex-col border-l border-zinc-200 bg-white shadow-2xl dark:border-zinc-800 dark:bg-zinc-950"
                >
                    {/* The header states the SESSION, not just a name: whether it
                        remembers changes how a person uses it. Ours does not — one
                        fresh session per pass — so say so. */}
                    <header className="flex items-center justify-between border-b border-zinc-200 px-4 py-3 dark:border-zinc-800">
                        <div>
                            <p className="text-sm font-semibold text-zinc-900 dark:text-zinc-100">
                                Overseer · {overseer.mode} · {overseer.planner}
                            </p>
                            <p className="text-[11px] text-zinc-500">one fresh session per pass · proposes only · fake mode always</p>
                        </div>
                        <button
                            id="overseer-close"
                            type="button"
                            onClick={() => setOpen(false)}
                            className="rounded-md px-2 py-1 text-sm text-zinc-500 hover:bg-zinc-100 dark:hover:bg-zinc-800"
                            aria-label="Close"
                        >
                            ✕
                        </button>
                    </header>

                    <div className="flex-1 overflow-y-auto px-4 py-4">
                        {props.status && (
                            <p className="mb-3 rounded-lg bg-sky-50 px-3 py-2 text-xs text-sky-800 dark:bg-sky-950/40 dark:text-sky-200">
                                {props.status}
                            </p>
                        )}

                        {overseer.latest ? (
                            <section className="rounded-xl border border-zinc-200 p-3 dark:border-zinc-800">
                                <div className="flex flex-wrap items-center gap-2">
                                    <Badge
                                        color={
                                            overseer.latest.status === 'done'
                                                ? 'emerald'
                                                : overseer.latest.status === 'failed'
                                                  ? 'rose'
                                                  : 'amber'
                                        }
                                        variant="soft"
                                    >
                                        {overseer.latest.status}
                                    </Badge>
                                    <span className="text-xs text-zinc-500 tabular-nums">
                                        {overseer.latest.proposals} proposal{overseer.latest.proposals === 1 ? '' : 's'}
                                        {overseer.latest.refused > 0 ? ` · ${overseer.latest.refused} refused` : ''}
                                        {' · '}
                                        {overseer.latest.planner}
                                    </span>
                                </div>
                                {overseer.latest.intent && (
                                    <p className="mt-2 text-sm text-zinc-700 dark:text-zinc-300">“{overseer.latest.intent}”</p>
                                )}
                                {overseer.latest.error && (
                                    <p className="mt-2 font-mono text-xs text-rose-600">{overseer.latest.error}</p>
                                )}
                                <Link href="/overseer" className="mt-2 inline-block text-sm text-violet-600 hover:underline">
                                    {overseer.awaitingReview > 0 ? `Review ${overseer.awaitingReview} proposal${overseer.awaitingReview === 1 ? '' : 's'} →` : 'Open the review page →'}
                                </Link>
                            </section>
                        ) : (
                            /* The empty state asks a QUESTION. It frames this as finding
                               something out rather than filling a form. */
                            <section>
                                <h2 className="text-lg font-semibold text-zinc-900 dark:text-zinc-100">What should we learn?</h2>
                                <p className="mt-1 text-sm text-zinc-500">
                                    Describe what to prove. Mention a connector with <code className="font-mono">@</code> to scope it.
                                </p>
                            </section>
                        )}

                        <ul className="mt-4 space-y-2">
                            {EXAMPLES.map((example) => (
                                <li key={example}>
                                    <button
                                        type="button"
                                        onClick={() => submit(example)}
                                        className="w-full rounded-lg border border-dashed border-zinc-300 px-3 py-2 text-left text-sm text-zinc-600 hover:border-violet-400 hover:text-zinc-900 dark:border-zinc-700 dark:text-zinc-400 dark:hover:text-zinc-100"
                                    >
                                        {example}
                                    </button>
                                </li>
                            ))}
                        </ul>
                    </div>

                    <div className="border-t border-zinc-200 p-3 dark:border-zinc-800">
                        <PromptInput
                            budgetTokens={2000}
                            mentions={overseer.mentions}
                            placeholder="What should we learn? Mention a connector with @…"
                            showHint
                            onSubmit={(text) => submit(text)}
                        />
                    </div>
                </aside>
            )}
        </>
    );
}
