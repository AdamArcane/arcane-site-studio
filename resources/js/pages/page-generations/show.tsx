import { Head, Link, usePoll } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import type { SiteSummary } from '@/builder/types';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { WorkspaceHeader, WorkspacePage } from '@/components/workspace-page';
import { siteToolLayout } from '@/layouts/app/site-tool-layout';
import { show as showSite } from '@/routes/sites';

type Props = {
    site: SiteSummary;
    generation: {
        id: number;
        title: string;
        slug: string;
        status: 'queued' | 'generating' | 'ready' | 'failed';
        queueDelayed: boolean;
        pageGone: boolean;
    };
};

const generationPhrases = [
    'Feeding the hamster…',
    'Combobulating…',
    'Untangling the pixels…',
    'Teaching the pixels to line up…',
];

function GenerationActivity({
    title,
    queued,
    delayed,
}: {
    title: string;
    queued: boolean;
    delayed: boolean;
}) {
    const [phraseIndex, setPhraseIndex] = useState(0);

    useEffect(() => {
        if (queued) {
            return;
        }

        const timer = window.setInterval(() => {
            setPhraseIndex((index) => (index + 1) % generationPhrases.length);
        }, 6000);

        return () => window.clearInterval(timer);
    }, [queued]);

    return (
        <section
            className="flex items-start gap-4 rounded-xl border bg-card p-4 sm:gap-5 sm:p-6"
            aria-live="polite"
        >
            <div className="grid size-11 shrink-0 place-items-center rounded-full bg-primary/10 text-primary sm:size-12">
                <Spinner
                    aria-hidden="true"
                    className="size-6 motion-reduce:animate-none"
                />
            </div>
            <div className="min-w-0 space-y-2">
                <h2 className="font-serif text-2xl tracking-tight wrap-anywhere">
                    {queued ? 'Waiting to start' : `Writing “${title}”`}
                </h2>
                <p className="text-sm text-muted-foreground">
                    {queued
                        ? 'Your request is in the queue.'
                        : 'We’re using your website details to write this page.'}{' '}
                    It opens in the editor as a private draft when it’s ready.
                    You can leave and come back anytime.
                </p>
                {delayed && (
                    <p className="text-sm text-muted-foreground">
                        This request is taking longer to start than expected.
                        The queue worker may be offline.
                    </p>
                )}
                {!queued && (
                    <p
                        aria-hidden="true"
                        className="text-sm font-medium text-primary"
                    >
                        {generationPhrases[phraseIndex]}
                    </p>
                )}
            </div>
        </section>
    );
}

export default function PageGeneration({ site, generation }: Props) {
    const working =
        generation.status === 'queued' || generation.status === 'generating';
    const { start, stop } = usePoll(
        2500,
        { only: ['generation'] },
        { autoStart: false },
    );

    useEffect(() => {
        if (working) {
            start();
        } else {
            stop();
        }

        return stop;
    }, [working, start, stop]);

    return (
        <WorkspacePage compact>
            <Head title="Generate page" />
            <WorkspaceHeader
                title={working ? 'Generating page' : generation.title}
            />
            {working && (
                <GenerationActivity
                    title={generation.title}
                    queued={generation.status === 'queued'}
                    delayed={generation.queueDelayed}
                />
            )}
            {generation.status === 'failed' && (
                <section className="space-y-4 rounded-xl border bg-card p-5 sm:p-7">
                    <h2 className="font-serif text-2xl tracking-tight">
                        Page generation failed
                    </h2>
                    <p className="text-sm text-muted-foreground">
                        We couldn’t write “{generation.title}”. Nothing was
                        added to your website and this attempt didn’t use your
                        allowance. The URL path /{generation.slug} may have been
                        taken in the meantime. You can try again from Pages.
                    </p>
                    <Button asChild>
                        <Link href={showSite(site.id)}>Back to pages</Link>
                    </Button>
                </section>
            )}
            {generation.pageGone && (
                <section className="space-y-4 rounded-xl border bg-card p-5 sm:p-7">
                    <h2 className="font-serif text-2xl tracking-tight">
                        This page is no longer available
                    </h2>
                    <p className="text-sm text-muted-foreground">
                        “{generation.title}” was generated, then deleted. You
                        can generate it again from Pages.
                    </p>
                    <Button asChild>
                        <Link href={showSite(site.id)}>Back to pages</Link>
                    </Button>
                </section>
            )}
        </WorkspacePage>
    );
}

PageGeneration.layout = siteToolLayout;
