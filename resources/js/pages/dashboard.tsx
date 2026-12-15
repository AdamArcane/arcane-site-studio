import { Form, Head, Link } from '@inertiajs/react';
import { useState } from 'react';
import { ArrowUpRight, PanelsTopLeft, Plus } from 'lucide-react';
import { Pagination } from '@/builder/pagination';
import type { Paginated, SiteSummary } from '@/builder/types';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { WorkspacePage } from '@/components/workspace-page';
import { dashboard } from '@/routes';
import { edit as billing } from '@/routes/billing';
import { show, store } from '@/routes/sites';
import './dashboard.css';

type Props = {
    templates: { id: string; label: string; description: string }[];
    sites: Paginated<
        SiteSummary & { pages_count: number; suspended_at: string | null }
    >;
    upgradeToAdd: { name: string; count: number } | null;
};

function siteInitial(name: string) {
    // Preserve emoji and other composed characters from website names.
    const segments = new Intl.Segmenter(undefined, { granularity: 'grapheme' });
    return segments.segment(name).containing(0)?.segment.toLocaleUpperCase();
}

export default function Dashboard({ sites, templates, upgradeToAdd }: Props) {
    const [template, setTemplate] = useState('');
    const chosen = templates.find((entry) => entry.id === template);

    return (
        <WorkspacePage>
            <Head title="Your websites" />
            <header className="workspace-banner websites-banner">
                <h1 className="font-serif text-[clamp(2.6rem,5vw,4.5rem)] leading-none tracking-[-0.05em]">
                    Your websites
                </h1>
                {upgradeToAdd ? (
                    <div className="grid min-w-0 justify-items-start gap-3">
                        <p className="text-sm wrap-anywhere">
                            {upgradeToAdd.count === 1
                                ? `Your account includes one Free website. Upgrade ${upgradeToAdd.name} to Plus to add another.`
                                : `Your account includes one Free website, and you have ${upgradeToAdd.count}. Upgrade them to Plus to add another.`}
                        </p>
                        <Button asChild className="websites-create h-11">
                            <Link href={billing()}>See Plus</Link>
                        </Button>
                    </div>
                ) : (
                    <Form {...store.form()} className="grid min-w-0 gap-2.5">
                        {({ errors, processing }) => (
                            <>
                                <Label htmlFor="site-name">Website name</Label>
                                <div className="flex flex-col gap-2 min-[480px]:flex-row">
                                    <Input
                                        id="site-name"
                                        name="name"
                                        placeholder="e.g. Studio North"
                                        maxLength={120}
                                        required
                                        aria-invalid={Boolean(errors.name)}
                                        aria-describedby={
                                            errors.name
                                                ? 'website-name-error'
                                                : undefined
                                        }
                                        className="websites-name-input h-11 min-w-0 text-base sm:text-sm"
                                    />
                                    <Button
                                        disabled={processing}
                                        className="websites-create h-11 shrink-0"
                                    >
                                        <Plus aria-hidden="true" />
                                        Create website
                                    </Button>
                                </div>
                                <Label htmlFor="site-template">
                                    Start from
                                </Label>
                                <select
                                    id="site-template"
                                    name="template"
                                    value={template}
                                    onChange={(event) =>
                                        setTemplate(event.target.value)
                                    }
                                    aria-describedby="site-template-help"
                                    className="websites-name-input h-11 min-w-0 rounded-md border bg-background px-3 text-base sm:text-sm"
                                >
                                    <option value="">
                                        A blank website with one page
                                    </option>
                                    {templates.map((entry) => (
                                        <option key={entry.id} value={entry.id}>
                                            {entry.label}
                                        </option>
                                    ))}
                                </select>
                                <p
                                    id="site-template-help"
                                    className="text-sm opacity-85"
                                >
                                    {chosen
                                        ? `${chosen.description} Everything is editable, and you can change the look later.`
                                        : 'Or pick a starting point with ready-made pages and a matching look.'}
                                </p>
                                <InputError
                                    id="website-name-error"
                                    message={errors.name}
                                    className="websites-create-error"
                                />
                            </>
                        )}
                    </Form>
                )}
            </header>

            {sites.data.length ? (
                <ul className="grid gap-4 sm:grid-cols-2 lg:gap-5 xl:grid-cols-3">
                    {sites.data.map((site) => (
                        <li key={site.id} className="min-w-0">
                            <Link
                                href={show(site.id)}
                                className="websites-card group block h-full overflow-hidden rounded-xl border bg-card focus-visible:outline-2 focus-visible:outline-offset-3 focus-visible:outline-ring"
                            >
                                <div
                                    className="websites-cover"
                                    aria-hidden="true"
                                >
                                    <div className="websites-browser">
                                        <div className="websites-browser-bar">
                                            <span />
                                            <span />
                                            <span />
                                        </div>
                                        <div className="websites-browser-hero">
                                            <span className="websites-monogram">
                                                {siteInitial(site.name)}
                                            </span>
                                            <span className="websites-browser-lines">
                                                <span />
                                                <span />
                                            </span>
                                        </div>
                                    </div>
                                </div>
                                <div className="flex items-center justify-between gap-3 p-5">
                                    <div className="min-w-0">
                                        <h2 className="font-serif text-2xl leading-tight tracking-tight wrap-anywhere">
                                            {site.name}
                                        </h2>
                                        <p className="mt-1 text-sm text-muted-foreground">
                                            {site.pages_count}{' '}
                                            {site.pages_count === 1
                                                ? 'page'
                                                : 'pages'}
                                            {site.suspended_at && (
                                                <span className="font-medium text-destructive">
                                                    {' · Suspended'}
                                                </span>
                                            )}
                                        </p>
                                    </div>
                                    <span
                                        className="workspace-icon grid size-9 shrink-0 place-items-center rounded-full"
                                        aria-hidden="true"
                                    >
                                        <ArrowUpRight size={17} />
                                    </span>
                                </div>
                            </Link>
                        </li>
                    ))}
                </ul>
            ) : (
                <section className="websites-empty grid justify-items-center gap-3 rounded-xl border border-dashed p-8 text-center sm:p-12">
                    <span
                        className="workspace-icon grid size-11 place-items-center rounded-lg"
                        aria-hidden="true"
                    >
                        <PanelsTopLeft size={21} />
                    </span>
                    <h2 className="font-serif text-2xl tracking-tight">
                        Start with your first website
                    </h2>
                    <p className="text-sm text-muted-foreground">
                        Create a website above to start editing its homepage.
                    </p>
                </section>
            )}
            <Pagination {...sites} />
        </WorkspacePage>
    );
}

Dashboard.layout = {
    breadcrumbs: [{ title: 'Your websites', href: dashboard() }],
};
