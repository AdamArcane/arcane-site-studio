import { Form, Head, Link } from '@inertiajs/react';
import { Pagination } from '@/builder/pagination';
import type { Paginated, PageSummary, SiteSummary } from '@/builder/types';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { dashboard } from '@/routes';
import { index as inbox } from '@/routes/contact-inbox';
import * as pages from '@/routes/pages';
import { index as proposalsIndex } from '@/routes/proposals';
import { index as publishing } from '@/routes/publications';
import { index as mediaIndex } from '@/routes/site-media';
import { edit as themeEdit } from '@/routes/site-theme';
import * as sites from '@/routes/sites';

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
        <main className="mx-auto w-full max-w-5xl space-y-8 p-5 sm:p-10">
            <Head title={site.name} />
            <header>
                <Link
                    href={dashboard()}
                    className="text-sm text-muted-foreground underline"
                >
                    Your websites
                </Link>
                <h1 className="mt-3 font-serif text-4xl tracking-tight wrap-anywhere">
                    {site.name}
                </h1>
            </header>
            <div className="flex flex-wrap gap-2">
                <Button asChild>
                    <Link href={proposalsIndex(site.id)}>
                        Generate pages with AI
                    </Link>
                </Button>
                <Button asChild variant="outline">
                    <Link href={themeEdit(site.id)}>Site theme</Link>
                </Button>
                <Button asChild variant="outline">
                    <Link href={mediaIndex(site.id)}>Media library</Link>
                </Button>
                <Button asChild variant="outline">
                    <Link href={publishing(site.id)}>Publishing</Link>
                </Button>
                <Button asChild variant="outline">
                    <Link href={inbox(site.id)}>Contact inbox</Link>
                </Button>
            </div>
            <section className="space-y-4">
                <h2 className="text-xl font-semibold">Pages</h2>
                <Form
                    {...pages.store.form(site.id)}
                    errorBag="createPage"
                    className="flex flex-wrap items-start gap-3 rounded-xl border bg-card p-4"
                >
                    {({ errors, processing }) => (
                        <>
                            <div className="grid min-w-36 flex-1 gap-2">
                                <Label htmlFor="new-title">Page title</Label>
                                <Input
                                    id="new-title"
                                    name="title"
                                    maxLength={120}
                                    required
                                />
                                <InputError message={errors.title} />
                            </div>
                            <div className="grid min-w-36 flex-1 gap-2">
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
                            <Button className="mt-5" disabled={processing}>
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
                                className="rounded-xl border bg-card p-4"
                            >
                                <div className="flex flex-wrap items-center justify-between gap-3">
                                    <div className="min-w-0">
                                        <h3 className="font-semibold wrap-anywhere">
                                            {page.title}
                                        </h3>
                                        <p className="text-sm wrap-anywhere text-muted-foreground">
                                            /{page.slug}
                                        </p>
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
                                <details className="mt-3 text-sm">
                                    <summary className="cursor-pointer font-medium">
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
            <section className="space-y-4 border-t pt-6">
                <h2 className="text-xl font-semibold">Website settings</h2>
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
        </main>
    );
}
