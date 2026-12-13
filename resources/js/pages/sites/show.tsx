import { Form, Head, Link } from '@inertiajs/react';
import { ChevronDown, FileText, Sparkles } from 'lucide-react';
import { Pagination } from '@/builder/pagination';
import type { Paginated, PageSummary, SiteSummary } from '@/builder/types';
import { AddPageDialog } from '@/components/add-page-dialog';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { WorkspacePage } from '@/components/workspace-page';
import { dashboard } from '@/routes';
import * as pages from '@/routes/pages';
import { index as proposalsIndex } from '@/routes/proposals';
import './show.css';

type Props = {
    site: SiteSummary;
    pages: Paginated<
        PageSummary & {
            seo_title: string | null;
            seo_description: string | null;
        }
    >;
};

export default function Site({ site, pages: pageList }: Props) {
    return (
        <WorkspacePage>
            <Head title={`Pages · ${site.name}`} />
            <header className="flex flex-wrap items-end justify-between gap-4 border-b pb-5">
                <div className="min-w-0 space-y-1">
                    <p className="text-sm font-medium wrap-anywhere text-muted-foreground">
                        {site.name}
                    </p>
                    <h1 className="font-serif text-4xl tracking-tight sm:text-5xl">
                        Pages
                    </h1>
                </div>
                <div className="flex flex-wrap gap-2">
                    <AddPageDialog key={site.id} siteId={site.id} />
                    <Button asChild variant="outline">
                        <Link href={proposalsIndex(site.id)}>
                            <Sparkles aria-hidden="true" />
                            Generate pages with AI
                        </Link>
                    </Button>
                </div>
            </header>
            <section className="space-y-4" aria-label="Website pages">
                {pageList.data.length === 0 && (
                    <p className="text-sm text-muted-foreground">
                        This website has no pages yet.
                    </p>
                )}
                <ul className="space-y-3">
                    {pageList.data.map((page) => {
                        const params = { site: site.id, page: page.id };

                        return (
                            <li
                                key={page.id}
                                className="overflow-hidden rounded-xl border bg-card"
                            >
                                <div className="flex flex-wrap items-center justify-between gap-4 p-4 sm:p-5">
                                    <div className="flex min-w-0 items-center gap-3">
                                        <span
                                            className="workspace-icon grid size-10 shrink-0 place-items-center rounded-lg"
                                            aria-hidden="true"
                                        >
                                            <FileText size={19} />
                                        </span>
                                        <div className="min-w-0">
                                            <h2 className="font-serif text-xl leading-tight tracking-tight wrap-anywhere">
                                                {page.title}
                                            </h2>
                                            <p className="text-sm wrap-anywhere text-muted-foreground">
                                                /{page.slug}
                                            </p>
                                        </div>
                                    </div>
                                    <div className="flex flex-wrap gap-2">
                                        <Button asChild variant="outline">
                                            <a
                                                href={pages.preview.url(params)}
                                                target="_blank"
                                                rel="noopener noreferrer"
                                            >
                                                Preview draft
                                            </a>
                                        </Button>
                                        <Button asChild>
                                            <Link href={pages.edit(params)}>
                                                Edit page
                                            </Link>
                                        </Button>
                                        <Button asChild variant="outline">
                                            <Link
                                                href={pages.revisions(params)}
                                            >
                                                Revision history
                                            </Link>
                                        </Button>
                                    </div>
                                </div>
                                <details className="website-page-settings border-t px-4 py-2 text-sm sm:px-5">
                                    <summary className="flex w-fit cursor-pointer items-center gap-2 rounded-sm py-1 font-medium text-muted-foreground focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring">
                                        <ChevronDown
                                            size={15}
                                            aria-hidden="true"
                                        />
                                        Page settings
                                    </summary>
                                    <Form
                                        {...pages.update.form(params)}
                                        errorBag={`page-${page.id}`}
                                        className="my-4 grid max-w-sm gap-2"
                                    >
                                        {({ errors, processing }) => (
                                            <>
                                                <Label
                                                    htmlFor={`title-${page.id}`}
                                                >
                                                    Title
                                                </Label>
                                                <Input
                                                    id={`title-${page.id}`}
                                                    name="title"
                                                    defaultValue={page.title}
                                                    required
                                                    maxLength={120}
                                                />
                                                <InputError
                                                    message={errors.title}
                                                />
                                                <Label
                                                    htmlFor={`slug-${page.id}`}
                                                >
                                                    Page URL path
                                                </Label>
                                                <Input
                                                    id={`slug-${page.id}`}
                                                    name="slug"
                                                    defaultValue={page.slug}
                                                    pattern="[a-z0-9]+(-[a-z0-9]+)*"
                                                    required
                                                    maxLength={120}
                                                />
                                                <InputError
                                                    message={errors.slug}
                                                />
                                                <Label
                                                    htmlFor={`seo-title-${page.id}`}
                                                >
                                                    Search title
                                                </Label>
                                                <Input
                                                    id={`seo-title-${page.id}`}
                                                    name="seo_title"
                                                    defaultValue={
                                                        page.seo_title ?? ''
                                                    }
                                                    placeholder={`${page.title} · ${site.name}`}
                                                    maxLength={120}
                                                />
                                                <InputError
                                                    message={errors.seo_title}
                                                />
                                                <Label
                                                    htmlFor={`seo-description-${page.id}`}
                                                >
                                                    Search description
                                                </Label>
                                                <textarea
                                                    id={`seo-description-${page.id}`}
                                                    name="seo_description"
                                                    defaultValue={
                                                        page.seo_description ??
                                                        ''
                                                    }
                                                    maxLength={320}
                                                    rows={3}
                                                    className="rounded-md border bg-background p-2"
                                                />
                                                <InputError
                                                    message={
                                                        errors.seo_description
                                                    }
                                                />
                                                <Button
                                                    className="w-fit"
                                                    variant="outline"
                                                    disabled={processing}
                                                >
                                                    Save page settings
                                                </Button>
                                            </>
                                        )}
                                    </Form>
                                    <Form
                                        {...pages.destroy.form(params)}
                                        onBefore={() =>
                                            window.confirm(
                                                `Permanently delete “${page.title}” and its draft?`,
                                            )
                                        }
                                    >
                                        {({ processing }) => (
                                            <Button
                                                variant="destructive"
                                                disabled={processing}
                                            >
                                                Delete page
                                            </Button>
                                        )}
                                    </Form>
                                </details>
                            </li>
                        );
                    })}
                </ul>
                <Pagination {...pageList} />
            </section>
        </WorkspacePage>
    );
}

Site.layout = ({ site }: Props) => ({
    site,
    headerBack: {
        href: dashboard(),
        label: 'Your websites',
    },
});
