import { Form, Head, Link } from '@inertiajs/react';
import {
    ArrowUpRight,
    ChevronDown,
    FileText,
    Image,
    Inbox,
    PanelsTopLeft,
    Palette,
    Plus,
    Rocket,
    Sparkles,
} from 'lucide-react';
import { Pagination } from '@/builder/pagination';
import type { Paginated, PageSummary, SiteSummary } from '@/builder/types';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { WorkspaceHeader, WorkspacePage } from '@/components/workspace-page';
import { dashboard } from '@/routes';
import { index as inbox } from '@/routes/contact-inbox';
import * as pages from '@/routes/pages';
import { index as proposalsIndex } from '@/routes/proposals';
import { index as publishing } from '@/routes/publications';
import { edit as chromeEdit } from '@/routes/site-chrome';
import { index as mediaIndex } from '@/routes/site-media';
import { edit as themeEdit } from '@/routes/site-theme';
import * as sites from '@/routes/sites';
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
    const tools = [
        {
            title: 'Generate pages with AI',
            icon: Sparkles,
            href: proposalsIndex(site.id),
        },
        { title: 'Site theme', icon: Palette, href: themeEdit(site.id) },
        {
            title: 'Header and footer',
            icon: PanelsTopLeft,
            href: chromeEdit(site.id),
        },
        { title: 'Media library', icon: Image, href: mediaIndex(site.id) },
        { title: 'Publishing', icon: Rocket, href: publishing(site.id) },
        { title: 'Contact inbox', icon: Inbox, href: inbox(site.id) },
    ];

    return (
        <WorkspacePage>
            <Head title={site.name} />
            <WorkspaceHeader
                title={site.name}
                back={{ href: dashboard(), label: 'Your websites' }}
            />
            <nav
                aria-label="Website tools"
                className="grid grid-cols-2 gap-2 sm:grid-cols-3 xl:grid-cols-6"
            >
                {tools.map(({ title, icon: Icon, href }) => (
                    <Link
                        key={title}
                        href={href}
                        className="website-tool group flex min-w-0 items-center gap-2.5 rounded-xl border bg-card p-3 text-sm font-semibold focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                    >
                        <span
                            className="workspace-icon grid size-8 shrink-0 place-items-center rounded-lg"
                            aria-hidden="true"
                        >
                            <Icon size={16} />
                        </span>
                        <span className="min-w-0 wrap-anywhere">{title}</span>
                        <ArrowUpRight
                            className="website-tool-arrow ml-auto hidden shrink-0 xl:block"
                            size={14}
                            aria-hidden="true"
                        />
                    </Link>
                ))}
            </nav>
            <section className="space-y-4" aria-labelledby="site-pages-title">
                <h2
                    id="site-pages-title"
                    className="font-serif text-3xl tracking-tight"
                >
                    Pages
                </h2>
                <Form
                    {...pages.store.form(site.id)}
                    errorBag="createPage"
                    className="grid gap-3 rounded-xl border bg-card p-4 sm:grid-cols-[minmax(0,1fr)_minmax(0,1fr)_auto] sm:p-5"
                >
                    {({ errors, processing }) => (
                        <>
                            <div className="grid min-w-0 gap-2">
                                <Label htmlFor="new-title">Page title</Label>
                                <Input
                                    id="new-title"
                                    name="title"
                                    maxLength={120}
                                    required
                                />
                                <InputError message={errors.title} />
                            </div>
                            <div className="grid min-w-0 gap-2">
                                <Label htmlFor="new-slug">Slug</Label>
                                <Input
                                    id="new-slug"
                                    name="slug"
                                    placeholder="about-us"
                                    pattern="[a-z0-9]+(-[a-z0-9]+)*"
                                    maxLength={120}
                                    required
                                />
                                <InputError message={errors.slug} />
                            </div>
                            <Button
                                className="h-10 sm:mt-[22px]"
                                disabled={processing}
                            >
                                <Plus aria-hidden="true" />
                                Add page
                            </Button>
                        </>
                    )}
                </Form>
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
                                            <h3 className="font-serif text-xl leading-tight tracking-tight wrap-anywhere">
                                                {page.title}
                                            </h3>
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
                                                Preview
                                            </a>
                                        </Button>
                                        <Button asChild>
                                            <Link href={pages.edit(params)}>
                                                Edit design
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
                                                    Slug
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
            <section
                className="space-y-5 rounded-xl border bg-card p-4 sm:p-6"
                aria-labelledby="website-settings-title"
            >
                <h2
                    id="website-settings-title"
                    className="font-serif text-3xl tracking-tight"
                >
                    Website settings
                </h2>
                <Form
                    {...sites.update.form(site.id)}
                    errorBag="siteSettings"
                    className="grid max-w-sm gap-2"
                >
                    {({ errors, processing }) => (
                        <>
                            <Label htmlFor="website-name">Website name</Label>
                            <Input
                                id="website-name"
                                name="name"
                                defaultValue={site.name}
                                required
                                maxLength={120}
                            />
                            <InputError message={errors.name} />
                            <Button
                                className="w-fit"
                                variant="outline"
                                disabled={processing}
                            >
                                Save website name
                            </Button>
                        </>
                    )}
                </Form>
                <Form
                    {...sites.destroy.form(site.id)}
                    className="border-t pt-5"
                    onBefore={() =>
                        window.confirm(
                            `Permanently delete “${site.name}” and all its pages?`,
                        )
                    }
                >
                    {({ processing }) => (
                        <Button variant="destructive" disabled={processing}>
                            Delete website
                        </Button>
                    )}
                </Form>
            </section>
        </WorkspacePage>
    );
}
