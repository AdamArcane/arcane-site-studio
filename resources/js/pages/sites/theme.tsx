import { Head, useForm } from '@inertiajs/react';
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

import { WorkspaceHeader, WorkspacePage } from '@/components/workspace-page';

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
        <WorkspacePage>
            <Head title={`Site theme · ${site.name}`} />
            <WorkspaceHeader
                title="Site theme"
                back={{ href: show(site.id), label: site.name }}
            >
                <p className="text-sm">
                    These colors and fonts apply to every page on this website.
                </p>
            </WorkspaceHeader>
            <div className="grid gap-6 md:grid-cols-[16.5rem_minmax(0,1fr)]">
                <form
                    onSubmit={save}
                    className="flex flex-col gap-5 self-start rounded-xl border bg-card p-5"
                >
                    {(['accent', 'surface'] as const).map((field) => (
                        <div key={field} className="grid gap-2">
                            <Label htmlFor={field}>{colors[field]}</Label>
                            <div className="flex items-center gap-3">
                                <input
                                    className="h-10 w-14 cursor-pointer rounded-md border bg-background p-1"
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
                                className="h-10 rounded-md border bg-background px-3 text-sm"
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
                    className="overflow-hidden rounded-xl border bg-card"
                >
                    <h2 className="border-b px-5 py-3 font-serif text-xl tracking-tight">
                        Theme preview
                    </h2>
                    <Render
                        config={builderConfig({
                            theme: form.data,
                            images: [],
                        })}
                        data={sample}
                    />
                </section>
            </div>
        </WorkspacePage>
    );
}
