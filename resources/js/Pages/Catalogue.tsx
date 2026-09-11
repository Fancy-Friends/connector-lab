import { Badge, Callout } from '@particle-academy/react-fancy';
import { AppLayout } from '@/layouts/AppLayout';

type Package = { slot: 'php' | 'ui'; name: string; version: string; installed: string | null; current: boolean };
type Kind = { kind: string; title: string; role: string };
type Provider = { service: string; title: string; domain: string | null; packages: Package[]; kinds: Kind[]; current: boolean };

type Props = {
    providers: Provider[];
    totals: { providers: number; kinds: number; currentProviders: number; currentKinds: number };
    index: { url: string; snapshotAt: string };
    problems: string[];
};

/**
 * Every connector the index lists, and whether the lab runs the version it names.
 *
 * Nothing here names a provider: the list, the packages and the versions all
 * come from the index snapshot and the lockfiles.
 */
export default function Catalogue({ providers, totals, index, problems }: Props) {
    const allCurrent = problems.length === 0;

    return (
        <AppLayout title="Connector catalogue">
            <div className="flex flex-wrap items-center gap-3">
                <h1 className="text-2xl font-bold text-zinc-900 dark:text-zinc-100">Connector catalogue</h1>
                <Badge color={allCurrent ? 'emerald' : 'rose'} variant="soft">
                    {allCurrent ? 'current with the index' : `${problems.length} package(s) behind`}
                </Badge>
            </div>

            <p className="mt-2 text-sm text-zinc-500 tabular-nums">
                <strong className="text-zinc-800 dark:text-zinc-200">
                    {totals.currentProviders}/{totals.providers}
                </strong>{' '}
                providers and{' '}
                <strong className="text-zinc-800 dark:text-zinc-200">
                    {totals.currentKinds}/{totals.kinds}
                </strong>{' '}
                node kinds are installed at the version the index names.
            </p>
            <p className="mt-1 text-xs text-zinc-400">
                From the public index{' '}
                <a href={index.url} className="underline decoration-dotted" target="_blank" rel="noopener">
                    {index.url}
                </a>
                , snapshot taken {new Date(index.snapshotAt).toLocaleString()}. Refresh it with{' '}
                <code className="rounded bg-zinc-100 px-1 font-mono dark:bg-zinc-800">php artisan lab:index:pull</code>.
            </p>

            {!allCurrent && (
                <div className="mt-6">
                    <Callout color="rose">
                        <p className="font-medium">The lab is not running what the index names:</p>
                        <ul className="mt-2 list-disc space-y-0.5 pl-5 font-mono text-xs">
                            {problems.map((p) => (
                                <li key={p}>{p}</li>
                            ))}
                        </ul>
                    </Callout>
                </div>
            )}

            <div className="mt-8 grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                {providers.map((p) => (
                    <section
                        key={p.service}
                        className={`rounded-xl border bg-white p-5 dark:bg-zinc-900 ${
                            p.current ? 'border-zinc-200 dark:border-zinc-800' : 'border-rose-300 dark:border-rose-800'
                        }`}
                    >
                        <header className="flex items-start justify-between gap-2">
                            <div>
                                <h2 className="font-semibold text-zinc-900 dark:text-zinc-100">{p.title}</h2>
                                {p.domain && <p className="text-xs text-zinc-500">{p.domain}</p>}
                            </div>
                            <Badge color={p.current ? 'emerald' : 'rose'} variant="soft" size="sm" dot>
                                {p.current ? 'current' : 'behind'}
                            </Badge>
                        </header>

                        <dl className="mt-4 space-y-1.5 text-xs">
                            {p.packages.map((pkg) => (
                                <div key={pkg.name} className="flex items-baseline justify-between gap-3 font-mono">
                                    <dt className="truncate text-zinc-600 dark:text-zinc-400" title={pkg.name}>
                                        {pkg.name}
                                    </dt>
                                    <dd className={`shrink-0 tabular-nums ${pkg.current ? 'text-zinc-500' : 'text-rose-600 dark:text-rose-400'}`}>
                                        {pkg.current ? pkg.version : `${pkg.installed ?? 'missing'} → ${pkg.version}`}
                                    </dd>
                                </div>
                            ))}
                        </dl>

                        <ul className="mt-4 flex flex-wrap gap-1.5">
                            {p.kinds.map((k) => (
                                <li key={k.kind}>
                                    <Badge color={k.role === 'trigger' ? 'amber' : 'violet'} variant="outline" size="sm">
                                        <span title={k.kind}>{k.title}</span>
                                    </Badge>
                                </li>
                            ))}
                        </ul>
                    </section>
                ))}
            </div>
        </AppLayout>
    );
}
