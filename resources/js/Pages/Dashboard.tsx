import { Link } from '@inertiajs/react';
import { Badge, Callout } from '@particle-academy/react-fancy';
import type { ReactNode } from 'react';
import { AppLayout } from '@/layouts/AppLayout';

type Props = {
    totals: { providers: number; kinds: number; currentProviders: number; currentKinds: number };
    problems: string[];
    index: { url: string; snapshotAt: string };
    docs: { connectors: number; rigging: number; riggingCommit: string | null };
    features: { title: string; href: string; summary: string }[];
    rigging: { title: string; href: string }[];
    runtime: { php: string; laravel: string; database: string; queue: string; cache: string; mail: string };
};

/** The lab's front page: where things stand, and a way into everything. */
export default function Dashboard({ totals, problems, index, docs, features, rigging, runtime }: Props) {
    const current = problems.length === 0;

    const stats = [
        { label: 'Providers current', value: `${totals.currentProviders}/${totals.providers}`, ok: totals.currentProviders === totals.providers },
        { label: 'Node kinds current', value: `${totals.currentKinds}/${totals.kinds}`, ok: totals.currentKinds === totals.kinds },
        { label: 'Connector docs', value: String(docs.connectors), ok: true },
        { label: 'Rigging docs', value: String(docs.rigging), ok: docs.rigging > 0 },
    ];

    return (
        <AppLayout title="Dashboard">
            <div className="flex flex-wrap items-center gap-3">
                <h1 className="text-2xl font-bold text-zinc-900 dark:text-zinc-100">Connector Lab</h1>
                <Badge color={current ? 'emerald' : 'rose'} variant="soft">
                    {current ? 'current with the index' : `${problems.length} package(s) behind`}
                </Badge>
            </div>
            <p className="mt-1 max-w-2xl text-sm text-zinc-500">
                Every Fancy-Friends connector, installed from the packages it actually published, and exercised here.
            </p>

            <dl className="mt-8 grid grid-cols-2 gap-px overflow-hidden rounded-xl border border-zinc-200 bg-zinc-200 md:grid-cols-4 dark:border-zinc-800 dark:bg-zinc-800">
                {stats.map((s) => (
                    <div key={s.label} className="bg-white px-5 py-4 dark:bg-zinc-900">
                        <dt className="text-xs font-medium tracking-wide text-zinc-500 uppercase">{s.label}</dt>
                        <dd className={`mt-1 text-2xl font-semibold tabular-nums ${s.ok ? 'text-zinc-900 dark:text-zinc-100' : 'text-rose-600 dark:text-rose-400'}`}>
                            {s.value}
                        </dd>
                    </div>
                ))}
            </dl>

            {!current && (
                <div className="mt-6">
                    <Callout color="rose">
                        <p className="font-medium">Not running what the index names — the Catalogue lists each package.</p>
                    </Callout>
                </div>
            )}

            <div className="mt-8 grid gap-4 md:grid-cols-2">
                {features.map((f) => (
                    <Link
                        key={f.href}
                        href={f.href}
                        className="group rounded-xl border border-zinc-200 bg-white p-5 transition hover:border-violet-300 hover:shadow-sm dark:border-zinc-800 dark:bg-zinc-900 dark:hover:border-violet-700"
                    >
                        <span className="flex items-center justify-between">
                            <span className="font-semibold text-zinc-900 dark:text-zinc-100">{f.title}</span>
                            <span className="text-violet-500 transition group-hover:translate-x-0.5">→</span>
                        </span>
                        <span className="mt-1.5 block text-sm text-zinc-500">{f.summary}</span>
                    </Link>
                ))}
            </div>

            <div className="mt-8 grid gap-6 md:grid-cols-5">
                <section className="md:col-span-3">
                    <h2 className="text-sm font-semibold text-zinc-900 dark:text-zinc-100">Rigging</h2>
                    <p className="mt-0.5 text-xs text-zinc-500">
                        How the connectors are kept current, secure and correct.
                        {docs.riggingCommit && <> From weaver.agi @ <code className="font-mono">{docs.riggingCommit.slice(0, 7)}</code>.</>}
                    </p>
                    <ul className="mt-3 divide-y divide-zinc-200 rounded-xl border border-zinc-200 bg-white dark:divide-zinc-800 dark:border-zinc-800 dark:bg-zinc-900">
                        {rigging.map((d) => (
                            <li key={d.href}>
                                <Link href={d.href} className="block px-4 py-2.5 text-sm text-zinc-800 hover:bg-zinc-50 dark:text-zinc-200 dark:hover:bg-zinc-800/50">
                                    {d.title}
                                </Link>
                            </li>
                        ))}
                    </ul>
                </section>

                <section className="md:col-span-2">
                    <h2 className="text-sm font-semibold text-zinc-900 dark:text-zinc-100">This lab</h2>
                    <dl className="mt-3 space-y-2 rounded-xl border border-zinc-200 bg-white p-4 text-xs dark:border-zinc-800 dark:bg-zinc-900">
                        <Row label="Index">
                            <a href={index.url} target="_blank" rel="noopener" className="underline decoration-dotted">
                                public index
                            </a>{' '}
                            · snapshot {new Date(index.snapshotAt).toLocaleDateString()}
                        </Row>
                        <Row label="PHP / Laravel">
                            {runtime.php} / {runtime.laravel}
                        </Row>
                        <Row label="Database">{runtime.database}</Row>
                        <Row label="Queue / cache">
                            {runtime.queue} / {runtime.cache}
                        </Row>
                        <Row label="Mail">{runtime.mail}</Row>
                    </dl>
                </section>
            </div>
        </AppLayout>
    );
}

function Row({ label, children }: { label: string; children: ReactNode }) {
    return (
        <div className="flex items-baseline justify-between gap-3">
            <dt className="text-zinc-500">{label}</dt>
            <dd className="text-right font-mono text-zinc-800 dark:text-zinc-200">{children}</dd>
        </div>
    );
}
