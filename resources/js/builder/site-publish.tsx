import { Form, Link } from '@inertiajs/react';
import { ArrowUpRight, Globe2, Rocket } from 'lucide-react';
import { useState } from 'react';
import type { PagePublication } from '@/builder/publish-page-dialog';
import { ReadinessList } from '@/builder/readiness';
import type { Issue } from '@/builder/readiness';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { edit } from '@/routes/pages';
import { index, store } from '@/routes/publications';

export type SitePublish = {
    live: boolean;
    suspended: boolean;
    url: string | null;
    source: string;
    changes: string[];
    checks: Record<number, Issue[]>;
    pages: { id: number; title: string }[];
};

type Props = {
    siteId: number;
    publication: Pick<
        PagePublication,
        'domain' | 'subdomain' | 'version' | 'homepageId'
    >;
    status: SitePublish;
};

/** Where a website stands, and the one button that makes it match its drafts. */
export function SitePublishPanel({ siteId, publication, status }: Props) {
    const [open, setOpen] = useState(false);
    const { live, suspended, changes } = status;
    const pending = !suspended && (!live || changes.length > 0);
    const unfinished = status.pages.filter(
        (page) => (status.checks[page.id]?.length ?? 0) > 0,
    );

    let title = 'Your website is up to date';
    let detail = 'Visitors see your latest saved changes.';
    if (suspended) {
        title = 'This website is suspended';
        detail = 'Nothing can be published while it is suspended.';
    } else if (!live) {
        title = 'Your website is not published yet';
        detail = 'Publish it when you are ready for visitors.';
    } else if (changes.length > 0) {
        title = 'You have unpublished changes';
        detail =
            changes.length === 1
                ? changes[0]
                : `${changes.length} changes are saved but not visible to visitors.`;
    }

    return (
        <section
            aria-label="Publishing status"
            className={`flex flex-wrap items-center justify-between gap-4 rounded-xl border p-5 ${pending ? 'border-primary/40 bg-primary/5' : 'bg-card'}`}
        >
            <div className="flex min-w-0 items-center gap-3">
                <span
                    className="workspace-icon grid size-10 shrink-0 place-items-center rounded-lg"
                    aria-hidden="true"
                >
                    <Globe2 size={19} />
                </span>
                <div className="min-w-0">
                    <h2 className="font-medium">{title}</h2>
                    <p className="text-sm wrap-anywhere text-muted-foreground">
                        {detail}
                    </p>
                </div>
            </div>
            <div className="flex w-full flex-wrap gap-2 sm:w-auto">
                {live && !suspended && status.url && (
                    <Button
                        asChild
                        variant="outline"
                        className="h-11 flex-1 sm:flex-none"
                    >
                        <a
                            href={status.url}
                            target="_blank"
                            rel="noopener noreferrer"
                        >
                            View website
                            <ArrowUpRight aria-hidden="true" />
                        </a>
                    </Button>
                )}
                {pending && (
                    <Dialog open={open} onOpenChange={setOpen}>
                        <DialogTrigger asChild>
                            <Button className="h-11 flex-1 sm:flex-none">
                                <Rocket aria-hidden="true" />
                                {live ? 'Publish changes' : 'Publish website'}
                            </Button>
                        </DialogTrigger>
                        <DialogContent className="max-h-[calc(100dvh-2rem)] overflow-y-auto">
                            <DialogHeader>
                                <DialogTitle>
                                    {live
                                        ? 'Publish changes'
                                        : 'Publish website'}
                                </DialogTitle>
                                <DialogDescription>
                                    {live
                                        ? 'Everything saved goes live together:'
                                        : 'All your saved pages become public.'}
                                </DialogDescription>
                            </DialogHeader>
                            <Form
                                {...store.form(siteId)}
                                invalidateCacheTags={`site:${siteId}`}
                                errorBag="publish"
                                options={{ preserveScroll: true }}
                                onSuccess={() => setOpen(false)}
                                className="space-y-4"
                            >
                                {({ errors, processing }) => (
                                    <>
                                        <input
                                            type="hidden"
                                            name="source"
                                            value={status.source}
                                        />
                                        <input
                                            type="hidden"
                                            name="version"
                                            value={publication.version}
                                        />
                                        {live ? (
                                            <>
                                                <ul className="max-h-48 list-disc space-y-1 overflow-y-auto pl-5 text-sm wrap-anywhere">
                                                    {changes.map(
                                                        (change, position) => (
                                                            <li key={position}>
                                                                {change}
                                                            </li>
                                                        ),
                                                    )}
                                                </ul>
                                                <input
                                                    type="hidden"
                                                    name="homepage"
                                                    value={
                                                        publication.homepageId ??
                                                        ''
                                                    }
                                                />
                                            </>
                                        ) : (
                                            <>
                                                {publication.subdomain ===
                                                    null && (
                                                    <div className="grid gap-2">
                                                        <Label htmlFor="site-subdomain">
                                                            Subdomain
                                                        </Label>
                                                        <div className="flex flex-wrap items-center gap-2">
                                                            <Input
                                                                id="site-subdomain"
                                                                name="subdomain"
                                                                required
                                                                maxLength={63}
                                                                pattern="[a-z0-9](?:[a-z0-9\-]{0,61}[a-z0-9])?"
                                                                autoCapitalize="none"
                                                                spellCheck={
                                                                    false
                                                                }
                                                                className="max-w-48"
                                                            />
                                                            <span className="text-sm wrap-anywhere text-muted-foreground">
                                                                .
                                                                {
                                                                    publication.domain
                                                                }
                                                            </span>
                                                        </div>
                                                    </div>
                                                )}
                                                <div className="grid gap-2">
                                                    <Label htmlFor="site-homepage">
                                                        Homepage
                                                    </Label>
                                                    <select
                                                        id="site-homepage"
                                                        name="homepage"
                                                        defaultValue={
                                                            publication.homepageId ??
                                                            undefined
                                                        }
                                                        className="h-10 w-full rounded-md border border-input bg-background px-3 text-sm focus-visible:ring-2 focus-visible:ring-ring"
                                                    >
                                                        {status.pages.map(
                                                            (page) => (
                                                                <option
                                                                    key={
                                                                        page.id
                                                                    }
                                                                    value={
                                                                        page.id
                                                                    }
                                                                >
                                                                    {page.title}
                                                                </option>
                                                            ),
                                                        )}
                                                    </select>
                                                </div>
                                            </>
                                        )}
                                        {unfinished.map((page) => (
                                            <div
                                                key={page.id}
                                                className="space-y-1"
                                            >
                                                <p className="text-sm font-medium wrap-anywhere">
                                                    {page.title}
                                                </p>
                                                <ReadinessList
                                                    issues={
                                                        status.checks[page.id]
                                                    }
                                                    editUrl={edit.url({
                                                        site: siteId,
                                                        page: page.id,
                                                    })}
                                                />
                                            </div>
                                        ))}
                                        <InputError
                                            role="alert"
                                            message={
                                                errors.subdomain ??
                                                errors.homepage ??
                                                errors.source ??
                                                errors.version ??
                                                errors.publication
                                            }
                                        />
                                        <p className="text-sm text-muted-foreground">
                                            Restore earlier versions in{' '}
                                            <Link
                                                href={index(siteId)}
                                                className="underline underline-offset-4"
                                            >
                                                Publishing
                                            </Link>
                                            .
                                        </p>
                                        <DialogFooter>
                                            <Button
                                                type="button"
                                                variant="outline"
                                                disabled={processing}
                                                onClick={() => setOpen(false)}
                                            >
                                                Cancel
                                            </Button>
                                            <Button
                                                type="submit"
                                                disabled={processing}
                                            >
                                                {processing
                                                    ? 'Publishing…'
                                                    : unfinished.length > 0
                                                      ? 'Publish anyway'
                                                      : 'Publish'}
                                            </Button>
                                        </DialogFooter>
                                    </>
                                )}
                            </Form>
                        </DialogContent>
                    </Dialog>
                )}
            </div>
        </section>
    );
}
