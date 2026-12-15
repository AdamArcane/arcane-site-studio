import { Form } from '@inertiajs/react';
import { useState } from 'react';
import type { ReactNode } from 'react';
import { PageChoices } from '@/builder/page-choices';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { store } from '@/routes/proposals';

function rememberedPages(key: string): string[] {
    try {
        const pages: unknown = JSON.parse(sessionStorage.getItem(key) ?? '[]');

        return Array.isArray(pages) &&
            pages.every((page) => typeof page === 'string')
            ? pages.slice(0, 4)
            : [];
    } catch {
        return [];
    }
}

function rememberPages(key: string, pages: string[]) {
    try {
        if (pages.length) {
            sessionStorage.setItem(key, JSON.stringify(pages));
        } else {
            sessionStorage.removeItem(key);
        }
    } catch {
        // The current form still works when browser storage is unavailable.
    }
}

export function PageSelection({
    siteId,
    requestKey,
    submissionBlock,
    note,
}: {
    siteId: number;
    requestKey: string;
    submissionBlock: string | null;
    note?: ReactNode;
}) {
    const storageKey = `generation-pages:${siteId}`;
    const [pages, setPages] = useState(() => rememberedPages(storageKey));

    return (
        <Form
            {...store.form(siteId)}
            className="space-y-5 rounded-xl border bg-card p-5 sm:p-7"
            onBefore={() => !submissionBlock && pages.length > 0}
            onSuccess={() => rememberPages(storageKey, [])}
        >
            {({ errors, processing }) => (
                <>
                    <input
                        type="hidden"
                        name="request_key"
                        value={requestKey}
                    />
                    {pages.map((page) => (
                        <input
                            key={page}
                            type="hidden"
                            name="pages[]"
                            value={page}
                        />
                    ))}
                    <PageChoices
                        pages={pages}
                        onChange={(selection) => {
                            setPages(selection);
                            rememberPages(storageKey, selection);
                        }}
                        title="Which pages would you like?"
                        disabled={processing}
                    />
                    <InputError
                        message={
                            errors.pages ??
                            Object.entries(errors).find(([key]) =>
                                key.startsWith('pages.'),
                            )?.[1]
                        }
                    />
                    <InputError
                        message={errors.website_brief ?? errors.generation}
                    />
                    {note}
                    <div className="flex flex-wrap items-center gap-3">
                        <Button
                            type="submit"
                            disabled={
                                processing ||
                                !pages.length ||
                                Boolean(submissionBlock)
                            }
                            aria-describedby={
                                submissionBlock
                                    ? 'generation-unavailable'
                                    : undefined
                            }
                        >
                            {processing && (
                                <Spinner
                                    aria-hidden="true"
                                    className="motion-reduce:animate-none"
                                />
                            )}
                            {processing ? 'Starting…' : 'Generate pages'}
                        </Button>
                        <p
                            className="text-sm text-muted-foreground"
                            aria-live="polite"
                        >
                            {pages.length + 1} of 5 pages selected
                        </p>
                    </div>
                    {submissionBlock && (
                        <p
                            id="generation-unavailable"
                            className="text-sm text-muted-foreground"
                        >
                            {submissionBlock}
                        </p>
                    )}
                </>
            )}
        </Form>
    );
}
