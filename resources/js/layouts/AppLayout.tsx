import { OverseerCompanion } from '../components/OverseerCompanion';
import { ThemeToggle } from '../components/ThemeToggle';
import { Head, Link, usePage } from '@inertiajs/react';
import { cn } from '@particle-academy/react-fancy';
import type { ReactNode } from 'react';

/**
 * The one navigation, on every lab page.
 *
 * Every feature and every document is reachable from here or from the page it
 * lands on. The lab has no login (the owner, 2026-09-11), so there is no user
 * menu and no sign-out. LabShellTest checks each entry resolves and that every
 * lab page renders inside this layout.
 */
const NAV = [
    { label: 'Dashboard', href: '/dashboard' },
    { label: 'Flows', href: '/flows' },
    { label: 'Runs', href: '/runs' },
    { label: 'Overseer', href: '/overseer' },
    { label: 'Lanes', href: '/lanes' },
    { label: 'Catalogue', href: '/catalogue' },
    { label: 'Docs', href: '/docs' },
];

export function AppLayout({ title, children }: { title?: string; children: ReactNode }) {
    const { url } = usePage();

    return (
        <div className="flex min-h-screen flex-col bg-zinc-50 dark:bg-zinc-950">
            {title && <Head title={title} />}
            <header className="border-b border-zinc-200 bg-white dark:border-zinc-800 dark:bg-zinc-900">
                <div className="mx-auto flex max-w-6xl flex-wrap items-center justify-between gap-3 px-6 py-3">
                    <div className="flex flex-wrap items-center gap-6">
                        <Link href="/dashboard" className="flex items-center gap-2 font-semibold text-zinc-900 dark:text-zinc-100">
                            <span className="grid h-7 w-7 place-items-center rounded-md bg-violet-600 font-mono text-xs font-bold tracking-tight text-white">
                                ff
                            </span>
                            Connector Lab
                        </Link>
                        <nav aria-label="Lab" className="flex items-center gap-1">
                            {NAV.map((item) => {
                                const active = url === item.href || url.startsWith(`${item.href}/`) || url.startsWith(`${item.href}?`);
                                return (
                                    <Link
                                        key={item.href}
                                        href={item.href}
                                        aria-current={active ? 'page' : undefined}
                                        className={cn(
                                            'rounded-md px-3 py-1.5 text-sm font-medium transition-colors',
                                            active
                                                ? 'bg-zinc-100 text-zinc-900 dark:bg-zinc-800 dark:text-zinc-100'
                                                : 'text-zinc-500 hover:text-zinc-800 dark:hover:text-zinc-200',
                                        )}
                                    >
                                        {item.label}
                                    </Link>
                                );
                            })}
                        </nav>
                    </div>
                    <ThemeToggle />
                </div>
            </header>
            {/* pb-28 reserves the space the Overseer trigger floats in. Without it
                the pill covers the last control on a long page — visible enough to
                look present, not clickable. */}
            <main className="mx-auto w-full max-w-6xl flex-1 px-6 pb-28 pt-10">{children}</main>
            <OverseerCompanion />
        </div>
    );
}
