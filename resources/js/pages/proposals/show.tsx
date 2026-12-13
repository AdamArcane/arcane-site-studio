import { Form, Head, Link, router, usePoll } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { proposalStatus } from '@/builder/proposal-status';
import type { ProposalStatus } from '@/builder/proposal-status';
import type { SiteSummary } from '@/builder/types';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { siteToolLayout } from '@/layouts/app/site-tool-layout';
import { edit as editPage } from '@/routes/pages';
import { apply, edit, index } from '@/routes/proposals';
import { show as showSite } from '@/routes/sites';

import { WorkspaceHeader, WorkspacePage } from '@/components/workspace-page';

type Props = {
    site: SiteSummary;
    proposal: {
        id: number;
        status: ProposalStatus;
        version: number;
        brief: string;
        queueDelayed: boolean;
    };
    pages: {
        title: string;
        slug: string;
        replaces: string | null;
        saved: boolean;
        savedPageId: number | null;
    }[];
};

const generationPhrases = [
    'Feeding the hamster…',
    'Combobulating…',
    'Untangling the pixels…',
    'Teaching the pixels to line up…',
];

function GenerationActivity({
    queued,
    delayed,
}: {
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
        <section className="flex items-start gap-4 rounded-xl border bg-card p-4 sm:gap-5 sm:p-6">
            <div className="grid size-11 shrink-0 place-items-center rounded-full bg-primary/10 text-primary sm:size-12">
                <Spinner
                    aria-hidden="true"
                    className="size-6 motion-reduce:animate-none"
                />
            </div>
            <div className="min-w-0 space-y-2">
                <h2 className="font-serif text-2xl tracking-tight">
                    {queued ? 'Waiting to start' : 'Generating your pages'}
                </h2>
                <p className="text-sm text-muted-foreground">
                    {queued
                        ? 'Your page generation request is in the queue.'
                        : 'We’re using your website brief to create the selected pages.'}{' '}
                    You can leave and return here anytime.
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

export default function ReviewProposal({ site, proposal, pages }: Props) {
    const isGenerating =
        proposal.status === 'queued' || proposal.status === 'generating';
    const { start, stop } = usePoll(
        2500,
        { only: ['proposal', 'pages'] },
        { autoStart: false },
    );
    const params = { site: site.id, proposal: proposal.id };
    const siteCacheTag = `site:${site.id}`;
    const heading = isGenerating
        ? 'Generate pages'
        : proposal.status === 'failed'
          ? 'Page generation failed'
          : 'Generated pages';
    const ready = proposal.status === 'ready';
    const savedPages = pages.filter((page) => page.saved);
    const visiblePages = ready ? pages : savedPages;

    useEffect(() => {
        if (isGenerating) {
            start();
        } else if (
            proposal.status === 'ready' ||
            proposal.status === 'applied'
        ) {
            router.flushByCacheTags(siteCacheTag);
        }

        return stop;
    }, [isGenerating, proposal.status, siteCacheTag, start, stop]);

    return (
        <WorkspacePage compact>
            <Head title={heading} />
            <WorkspaceHeader
                title={heading}
                back={{ href: index(site.id), label: 'Back to Generate pages' }}
            >
                <p
                    role="status"
                    className={isGenerating ? 'sr-only' : 'text-sm font-medium'}
                >
                    {proposal.status === 'applied'
                        ? 'Saved as drafts'
                        : proposalStatus[proposal.status]}
                </p>
            </WorkspaceHeader>
            {isGenerating && (
                <GenerationActivity
                    key={proposal.id}
                    queued={proposal.status === 'queued'}
                    delayed={proposal.queueDelayed}
                />
            )}
            {proposal.status === 'failed' && (
                <div className="space-y-3">
                    <p>
                        Generation failed. Your website drafts are unchanged.
                        You can try generating pages again.
                    </p>
                    <Button asChild variant="outline">
                        <Link href={index(site.id)}>Try again</Link>
                    </Button>
                </div>
            )}
            {(ready || proposal.status === 'applied') && (
                <div className="space-y-3">
                    {savedPages.length > 0 && (
                        <p>New pages are available in Pages as drafts.</p>
                    )}
                    {ready && (
                        <p>
                            Review any remaining changes before saving them to
                            your website drafts.
                        </p>
                    )}
                    <Button asChild>
                        <Link href={showSite(site.id)}>Go to Pages</Link>
                    </Button>
                </div>
            )}
            {visiblePages.length > 0 && (
                <section className="space-y-4">
                    <ul className="space-y-3">
                        {visiblePages.map((page, position) => (
                            <li
                                key={page.slug}
                                className="flex flex-wrap items-center justify-between gap-3 rounded-xl border bg-card p-4"
                            >
                                <div className="min-w-0">
                                    <h3 className="font-semibold wrap-anywhere">
                                        {page.title}
                                    </h3>
                                    <p className="text-sm wrap-anywhere text-muted-foreground">
                                        /{page.slug}
                                    </p>
                                    <p className="mt-1 text-sm">
                                        {page.saved
                                            ? page.savedPageId
                                                ? 'Saved as a new draft'
                                                : 'Draft removed'
                                            : page.replaces
                                              ? `Update for the ${page.replaces} draft`
                                              : 'Waiting for review'}
                                    </p>
                                </div>
                                {page.savedPageId ? (
                                    <Button asChild variant="outline">
                                        <Link
                                            href={editPage({
                                                site: site.id,
                                                page: page.savedPageId,
                                            })}
                                        >
                                            Edit page
                                        </Link>
                                    </Button>
                                ) : (
                                    !page.saved &&
                                    ready && (
                                        <Button asChild variant="outline">
                                            <Link
                                                href={edit({
                                                    ...params,
                                                    index: position,
                                                })}
                                                aria-label={`Review ${page.title} in Puck`}
                                            >
                                                Review in Puck
                                            </Link>
                                        </Button>
                                    )
                                )}
                            </li>
                        ))}
                    </ul>
                    {ready && (
                        <Form
                            {...apply.form(params)}
                            invalidateCacheTags={siteCacheTag}
                            className="space-y-2"
                        >
                            {({ errors, processing }) => (
                                <>
                                    <input
                                        type="hidden"
                                        name="version"
                                        value={proposal.version}
                                    />
                                    <InputError message={errors.version} />
                                    <Button disabled={processing}>
                                        Apply reviewed changes
                                    </Button>
                                </>
                            )}
                        </Form>
                    )}
                </section>
            )}
            <details className="rounded-xl border p-4">
                <summary className="cursor-pointer font-medium">
                    Website brief
                </summary>
                <p className="mt-3 text-sm wrap-anywhere whitespace-pre-wrap">
                    {proposal.brief}
                </p>
            </details>
        </WorkspacePage>
    );
}

ReviewProposal.layout = siteToolLayout;
