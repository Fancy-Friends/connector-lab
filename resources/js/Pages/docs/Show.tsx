import { Link } from '@inertiajs/react';
import { ContentRenderer } from '@particle-academy/react-fancy';
import { AppLayout } from '@/layouts/AppLayout';

type Props = {
    title: string;
    markdown: string;
    source: string;
    back: { href: string; label: string };
};

/**
 * One document, rendered by react-fancy's ContentRenderer — as shipped.
 *
 * Rendering real connector READMEs and Weaver's own docs through it is part of
 * what the lab is for: if it renders something badly, that is a finding for
 * Fancy, not something to patch around here.
 */
export default function Show({ title, markdown, source, back }: Props) {
    return (
        <AppLayout title={title}>
            <nav className="text-sm">
                <Link href={back.href} className="text-violet-600 hover:underline dark:text-violet-400">
                    ← {back.label}
                </Link>
            </nav>
            <p className="mt-3 text-xs text-zinc-500">{source}</p>

            <article className="mt-6 max-w-3xl text-zinc-800 dark:text-zinc-200">
                <ContentRenderer value={markdown} format="markdown" />
            </article>
        </AppLayout>
    );
}
