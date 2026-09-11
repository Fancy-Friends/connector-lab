import { Link } from '@inertiajs/react';
import { Badge } from '@particle-academy/react-fancy';
import { AppLayout } from '@/layouts/AppLayout';

type Connector = { service: string; title: string; domain: string | null; package: string; version: string | null };
type Rigging = { name: string; title: string; from: string };

type Props = {
    connectors: Connector[];
    rigging: Rigging[];
    riggingSource: { commit: string | null; exportedAt: string | null };
};

/**
 * The Docs Library: what each connector ships, and how the estate is rigged.
 *
 * Connector docs come from the installed packages; the rigging docs are
 * Weaver's, exported into the lab. Both open here, rendered — never as a
 * download.
 */
export default function Index({ connectors, rigging, riggingSource }: Props) {
    return (
        <AppLayout title="Docs Library">
            <h1 className="text-2xl font-bold text-zinc-900 dark:text-zinc-100">Docs Library</h1>
            <p className="mt-1 text-sm text-zinc-500">
                Every document here is rendered in the lab by react-fancy&apos;s <code className="font-mono">ContentRenderer</code>.
            </p>

            <section className="mt-8">
                <h2 className="text-lg font-semibold text-zinc-900 dark:text-zinc-100">Connectors</h2>
                <p className="mt-1 text-sm text-zinc-500">The README each installed connector package ships — what an agent or a person reads to set it up.</p>
                <ul className="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                    {connectors.map((c) => (
                        <li key={c.service}>
                            <Link
                                href={`/docs/connectors/${c.service}`}
                                className="flex h-full flex-col rounded-xl border border-zinc-200 bg-white p-4 transition hover:border-violet-300 hover:shadow-sm dark:border-zinc-800 dark:bg-zinc-900 dark:hover:border-violet-700"
                            >
                                <span className="flex items-center justify-between gap-2">
                                    <span className="font-medium text-zinc-900 dark:text-zinc-100">{c.title}</span>
                                    {c.domain && (
                                        <Badge color="zinc" variant="soft" size="sm">
                                            {c.domain}
                                        </Badge>
                                    )}
                                </span>
                                <span className="mt-1 truncate font-mono text-xs text-zinc-500" title={c.package}>
                                    {c.package} {c.version ?? '(not installed)'}
                                </span>
                            </Link>
                        </li>
                    ))}
                </ul>
            </section>

            <section className="mt-10">
                <h2 className="text-lg font-semibold text-zinc-900 dark:text-zinc-100">Rigging</h2>
                <p className="mt-1 text-sm text-zinc-500">
                    How Weaver keeps the connectors current, secure and correct.
                    {riggingSource.commit && (
                        <> Exported from weaver.agi @ <code className="font-mono">{riggingSource.commit.slice(0, 7)}</code>.</>
                    )}
                </p>
                {rigging.length === 0 ? (
                    <p className="mt-4 text-sm text-rose-600">Nothing exported yet. Run npm run lab:docs in weaver.agi.</p>
                ) : (
                    <ul className="mt-4 divide-y divide-zinc-200 rounded-xl border border-zinc-200 bg-white dark:divide-zinc-800 dark:border-zinc-800 dark:bg-zinc-900">
                        {rigging.map((d) => (
                            <li key={d.name}>
                                <Link href={`/docs/rigging/${d.name}`} className="flex items-baseline justify-between gap-4 px-4 py-3 hover:bg-zinc-50 dark:hover:bg-zinc-800/50">
                                    <span className="font-medium text-zinc-900 dark:text-zinc-100">{d.title}</span>
                                    <span className="shrink-0 font-mono text-xs text-zinc-500">{d.from}</span>
                                </Link>
                            </li>
                        ))}
                    </ul>
                )}
            </section>
        </AppLayout>
    );
}
