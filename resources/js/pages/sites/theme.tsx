import { Head, Link, useForm } from '@inertiajs/react';
import { Render } from '@puckeditor/core';
import type { FormEvent } from 'react';
import { builderConfig } from '@/builder/components';
import type { BuilderDocument } from '@/builder/components';
import { fonts } from '@/builder/theme';
import type { SiteTheme } from '@/builder/theme';
import type { SiteSummary } from '@/builder/types';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { update } from '@/routes/site-theme';
import { show } from '@/routes/sites';

type Props = {
    site: SiteSummary;
    theme: SiteTheme;
};

const colors = { accent: 'Brand color', surface: 'Page background' } as const;
const typography = {
    headingFont: 'Heading font',
    bodyFont: 'Body font',
} as const;

export default function Theme({ site, theme }: Props) {
    const form = useForm(theme);
    const sample: BuilderDocument = {
        root: { props: {} },
        content: [
            {
                type: 'Hero',
                props: { id: 'theme-hero', heading: site.name, body: null },
            },
            {
                type: 'Text',
                props: {
                    id: 'theme-text',
                    heading: 'About us',
                    body: 'Share what makes your business different.',
                },
            },
        ],
    };

    function save(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        form.put(update.url(site.id), { preserveScroll: true });
    }

    return (
        <main className="mx-auto w-full max-w-5xl space-y-6 p-5 sm:p-10">
            <Head title={`Site theme · ${site.name}`} />
            <header className="space-y-3">
                <Link
                    href={show(site.id)}
                    className="text-sm text-muted-foreground underline"
                >
                    {site.name}
                </Link>
                <h1 className="font-serif text-4xl tracking-tight">
                    Site theme
                </h1>
                <p className="text-sm text-muted-foreground">
                    These colors and fonts apply to every page on this website.
                </p>
            </header>
            <div className="grid gap-6 md:grid-cols-[15rem_minmax(0,1fr)]">
                <form
                    onSubmit={save}
                    className="flex flex-col gap-5 self-start rounded-xl border bg-card p-5"
                >
                    {(['accent', 'surface'] as const).map((field) => (
                        <div key={field} className="grid gap-2">
                            <Label htmlFor={field}>{colors[field]}</Label>
                            <div className="flex items-center gap-3">
                                <input
                                    className="h-9 w-12 cursor-pointer"
                                    id={field}
                                    type="color"
                                    value={form.data[field]}
                                    onChange={(event) =>
                                        form.setData(field, event.target.value)
                                    }
                                />
                                <output
                                    htmlFor={field}
                                    className="font-mono text-xs text-muted-foreground"
                                >
                                    {form.data[field]}
                                </output>
                            </div>
                            <InputError message={form.errors[field]} />
                        </div>
                    ))}
                    {(['headingFont', 'bodyFont'] as const).map((field) => (
                        <div key={field} className="grid gap-2">
                            <Label htmlFor={field}>{typography[field]}</Label>
                            <select
                                id={field}
                                className="rounded-md border bg-background p-2 text-sm"
                                value={form.data[field]}
                                onChange={(event) =>
                                    form.setData(
                                        field,
                                        event.target
                                            .value as keyof typeof fonts,
                                    )
                                }
                            >
                                {Object.entries(fonts).map(([value, font]) => (
                                    <option key={value} value={value}>
                                        {font.label}
                                    </option>
                                ))}
                            </select>
                            <InputError message={form.errors[field]} />
                        </div>
                    ))}
                    <Button className="self-start" disabled={form.processing}>
                        Save theme
                    </Button>
                </form>
                <section
                    aria-label="Theme preview"
                    className="overflow-hidden rounded-xl border"
                >
                    <Render
                        config={builderConfig({
                            siteId: site.id,
                            theme: form.data,
                            images: [],
                        })}
                        data={sample}
                    />
                </section>
            </div>
        </main>
    );
}
