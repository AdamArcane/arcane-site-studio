import { Head, Link, useForm } from '@inertiajs/react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import type { SiteSummary } from '@/builder/types';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { WorkspaceHeader, WorkspacePage } from '@/components/workspace-page';
import { siteToolLayout } from '@/layouts/app/site-tool-layout';
import { edit as billing } from '@/routes/billing';
import { preview, update } from '@/routes/site-css';

type Props = {
    site: SiteSummary;
    css: string;
    allowed: boolean;
    upgrade: boolean;
    maxLength: number;
    pages: { id: number; title: string }[];
};

const examples = [
    ['[data-block="hero"]', 'Every block of one type'],
    ['[data-part="heading"]', 'Also button, card, and image'],
    ['.custom-highlight', 'Blocks you gave the class “highlight”'],
    ['#section-faq h2', 'Inside the block with the anchor “faq”'],
] as const;

export default function CustomCss({
    site,
    css,
    allowed,
    upgrade,
    maxLength,
    pages,
}: Props) {
    const form = useForm({ css });
    const [pageId, setPageId] = useState(pages[0]?.id);
    const [version, setVersion] = useState(0);

    function save(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        form.put(update.url(site.id), {
            preserveScroll: true,
            onSuccess: () => setVersion((current) => current + 1),
        });
    }

    return (
        <WorkspacePage>
            <Head title={`Custom CSS · ${site.name}`} />
            <WorkspaceHeader title="Custom CSS">
                <p className="text-sm">
                    Style your whole website. Saving updates the preview only;
                    use Publish site settings to put it live.
                </p>
            </WorkspaceHeader>
            {!allowed && (
                <div className="grid gap-3 rounded-xl border bg-card p-5">
                    <p className="text-sm">
                        Custom CSS is part of Plus.
                        {css &&
                            ' Your saved CSS is kept, but your published website does not use it.'}
                    </p>
                    {upgrade && (
                        <Button asChild className="w-fit">
                            <Link href={billing()}>Upgrade to Plus</Link>
                        </Button>
                    )}
                </div>
            )}
            {(allowed || css) && (
                <div className="grid gap-6 lg:grid-cols-[minmax(0,26rem)_minmax(0,1fr)]">
                    <form
                        onSubmit={save}
                        className="flex min-w-0 flex-col gap-3 self-start rounded-xl border bg-card p-5"
                    >
                        <Label htmlFor="css">CSS</Label>
                        <textarea
                            id="css"
                            className="h-80 w-full resize-y rounded-md border bg-background p-3 font-mono text-[0.8125rem] leading-relaxed focus-visible:outline-2 focus-visible:outline-ring"
                            value={form.data.css}
                            maxLength={maxLength}
                            readOnly={!allowed}
                            spellCheck={false}
                            autoCapitalize="off"
                            autoComplete="off"
                            placeholder={
                                '[data-block="hero"] [data-part="heading"] {\n    letter-spacing: -0.02em;\n}'
                            }
                            onChange={(event) =>
                                form.setData('css', event.target.value)
                            }
                        />
                        <InputError message={form.errors.css} />
                        {allowed && (
                            <div className="flex items-center gap-3">
                                <Button
                                    disabled={form.processing || !form.isDirty}
                                >
                                    {form.processing ? 'Saving…' : 'Save CSS'}
                                </Button>
                                {form.isDirty && (
                                    <span className="text-xs text-muted-foreground">
                                        Unsaved changes
                                    </span>
                                )}
                            </div>
                        )}
                        <dl className="mt-2 grid gap-2 border-t pt-4 text-xs">
                            {examples.map(([selector, meaning]) => (
                                <div key={selector}>
                                    <dt>
                                        <code>{selector}</code>
                                    </dt>
                                    <dd className="text-muted-foreground">
                                        {meaning}
                                    </dd>
                                </div>
                            ))}
                        </dl>
                        <p className="text-xs text-muted-foreground">
                            Some built-in styles are more specific. If a rule
                            has no effect, add <code>!important</code>.
                        </p>
                    </form>
                    <section
                        aria-label="Draft preview"
                        className="min-w-0 self-start overflow-hidden rounded-xl border bg-card"
                    >
                        <div className="flex items-center justify-between gap-3 border-b px-4 py-2">
                            <h2 className="font-serif text-xl tracking-tight">
                                Preview
                            </h2>
                            <select
                                aria-label="Preview page"
                                className="h-9 max-w-48 rounded-md border bg-background px-2 text-sm"
                                value={pageId}
                                onChange={(event) =>
                                    setPageId(Number(event.target.value))
                                }
                            >
                                {pages.map((page) => (
                                    <option key={page.id} value={page.id}>
                                        {page.title}
                                    </option>
                                ))}
                            </select>
                        </div>
                        {pageId ? (
                            <iframe
                                key={`${pageId}-${version}`}
                                title="Draft page with your saved CSS"
                                src={preview.url([site.id, pageId])}
                                sandbox="allow-scripts allow-same-origin"
                                className="h-[70dvh] w-full bg-white"
                            />
                        ) : (
                            <p className="p-5 text-sm">
                                Add a page to see a preview.
                            </p>
                        )}
                    </section>
                </div>
            )}
        </WorkspacePage>
    );
}

CustomCss.layout = siteToolLayout;
