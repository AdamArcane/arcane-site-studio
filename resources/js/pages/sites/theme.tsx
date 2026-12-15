import { Head, useForm } from '@inertiajs/react';
import { Render } from '@puckeditor/core';
import type { FormEvent } from 'react';
import { builderConfig } from '@/builder/components';
import type { BuilderDocument } from '@/builder/components';
import { fonts, radii, rhythms, themeStyle } from '@/builder/theme';
import type { FontKey, RadiusKey, RhythmKey, SiteTheme } from '@/builder/theme';
import { themePresets } from '@/builder/theme-presets';
import type { SiteSummary } from '@/builder/types';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { siteToolLayout } from '@/layouts/app/site-tool-layout';
import { update } from '@/routes/site-theme';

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
    const form = useForm<SiteTheme & { radius: RadiusKey; rhythm: RhythmKey }>({
        ...theme,
        radius: theme.radius ?? 'soft',
        rhythm: theme.rhythm ?? 'plain',
    });
    const groups = [
        ['system', 'System'],
        ['sans', 'Sans serif'],
        ['serif', 'Serif'],
    ] as const;
    const sample: BuilderDocument = {
        root: { props: {} },
        content: [
            {
                type: 'Hero',
                props: {
                    id: 'theme-hero',
                    layout: 'centered',
                    eyebrow: 'Welcome',
                    assetId: null,
                    alt: null,
                    heading: site.name,
                    body: 'A short introduction that shows how your fonts and colors work together.',
                    linkLabel: 'Get started',
                    linkUrl: '#section-about',
                    secondaryLabel: 'Learn more',
                    secondaryUrl: '#section-about',
                },
            },
            {
                type: 'Text',
                props: {
                    id: 'theme-text',
                    heading: 'About us',
                    body: 'Share what makes your business different.',
                },
            },
            {
                type: 'Text',
                props: {
                    id: 'theme-text-2',
                    heading: 'What we do',
                    body: 'Alternating sections keep a long page easy to scan.',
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
            <WorkspaceHeader title="Site theme">
                <p className="text-sm">
                    These colors and fonts apply to every page on this website.
                </p>
            </WorkspaceHeader>
            <div className="grid gap-6 md:grid-cols-[16.5rem_minmax(0,1fr)]">
                <form
                    onSubmit={save}
                    className="flex flex-col gap-5 self-start rounded-xl border bg-card p-5"
                >
                    <fieldset className="grid gap-2">
                        <legend className="mb-1 text-sm font-medium">
                            Start from a look
                        </legend>
                        <div className="grid grid-cols-2 gap-2">
                            {themePresets.map((preset) => (
                                <button
                                    key={preset.id}
                                    type="button"
                                    onClick={() =>
                                        form.setData({
                                            ...preset.theme,
                                            radius:
                                                preset.theme.radius ?? 'soft',
                                            rhythm:
                                                preset.theme.rhythm ?? 'plain',
                                        })
                                    }
                                    className="group grid gap-1.5 rounded-lg border p-2 text-left transition hover:border-foreground/40 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                                    style={themeStyle(preset.theme)}
                                >
                                    <span
                                        aria-hidden="true"
                                        className="flex h-10 items-end rounded-md px-2 pb-1 text-lg leading-none"
                                        style={{
                                            background: preset.theme.accent,
                                            color: 'var(--site-accent-ink)',
                                            fontFamily:
                                                'var(--site-heading-font)',
                                            fontWeight:
                                                'var(--site-heading-weight)' as never,
                                        }}
                                    >
                                        Aa
                                    </span>
                                    <span className="text-xs font-medium">
                                        {preset.label}
                                    </span>
                                </button>
                            ))}
                        </div>
                    </fieldset>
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
                                        event.target.value as FontKey,
                                    )
                                }
                            >
                                {groups.map(([group, label]) => (
                                    <optgroup key={group} label={label}>
                                        {(
                                            Object.entries(fonts) as [
                                                FontKey,
                                                (typeof fonts)[FontKey],
                                            ][]
                                        )
                                            .filter(
                                                ([, font]) =>
                                                    font.group === group,
                                            )
                                            .map(([value, font]) => (
                                                <option
                                                    key={value}
                                                    value={value}
                                                >
                                                    {font.label}
                                                </option>
                                            ))}
                                    </optgroup>
                                ))}
                            </select>
                            <InputError message={form.errors[field]} />
                        </div>
                    ))}
                    <div className="grid gap-2">
                        <Label htmlFor="radius">Corners</Label>
                        <select
                            id="radius"
                            className="h-10 rounded-md border bg-background px-3 text-sm"
                            value={form.data.radius}
                            onChange={(event) =>
                                form.setData(
                                    'radius',
                                    event.target.value as RadiusKey,
                                )
                            }
                        >
                            {Object.entries(radii).map(([value, radius]) => (
                                <option key={value} value={value}>
                                    {radius.label}
                                </option>
                            ))}
                        </select>
                        <InputError message={form.errors.radius} />
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor="rhythm">Section backgrounds</Label>
                        <select
                            id="rhythm"
                            className="h-10 rounded-md border bg-background px-3 text-sm"
                            value={form.data.rhythm}
                            onChange={(event) =>
                                form.setData(
                                    'rhythm',
                                    event.target.value as RhythmKey,
                                )
                            }
                        >
                            {Object.entries(rhythms).map(([value, label]) => (
                                <option key={value} value={value}>
                                    {label}
                                </option>
                            ))}
                        </select>
                        <p className="text-xs text-muted-foreground">
                            A block's own background choice always wins.
                        </p>
                        <InputError message={form.errors.rhythm} />
                    </div>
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
                        config={builderConfig(
                            { theme: form.data, images: [] },
                            sample,
                        )}
                        data={sample}
                    />
                </section>
            </div>
        </WorkspacePage>
    );
}

Theme.layout = siteToolLayout;
