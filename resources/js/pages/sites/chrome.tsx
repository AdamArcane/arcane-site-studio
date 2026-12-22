import { Head, useForm } from '@inertiajs/react';
import { Monitor, Plus, Smartphone, X } from 'lucide-react';
import { useLayoutEffect, useRef, useState } from 'react';
import type { FormEvent } from 'react';
import type { LinkItem } from '@/builder/block-fields';
import { SiteFooter, SiteHeader } from '@/builder/site-chrome';
import type { ChromeDesign, ChromeSettings } from '@/builder/site-chrome';
import { SiteMediaProvider, useSiteMedia } from '@/builder/site-media';
import { themeStyle } from '@/builder/theme';
import type { SiteDesign } from '@/builder/theme';
import '@/builder/site.css';
import type { SiteSummary } from '@/builder/types';
import { AssetPicker } from '@/components/asset-picker';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { WorkspaceHeader, WorkspacePage } from '@/components/workspace-page';
import { siteToolLayout } from '@/layouts/app/site-tool-layout';
import { update } from '@/routes/site-chrome';

type Props = {
    site: SiteSummary;
    chrome: ChromeSettings;
    design: SiteDesign;
    pages: ChromeDesign['navigation'];
};

function LinkFields({
    title,
    name,
    items,
    change,
    error,
    max = 12,
}: {
    title: string;
    name: string;
    items: LinkItem[];
    change: (items: LinkItem[]) => void;
    error: (field: string) => string | undefined;
    max?: number;
}) {
    return (
        <fieldset className="min-w-0 space-y-3">
            <legend className="mb-2 font-medium">{title}</legend>
            {items.map((item, index) => (
                <div
                    key={index}
                    className="grid gap-2 rounded-lg border bg-background p-3 sm:grid-cols-[minmax(0,1fr)_minmax(0,1.4fr)_auto] xl:grid-cols-[minmax(0,1fr)_auto]"
                >
                    {(['label', 'url'] as const).map((field) => (
                        <div
                            key={field}
                            className="grid min-w-0 gap-1.5 xl:col-start-1"
                        >
                            <Label htmlFor={`${name}-${index}-${field}`}>
                                {field === 'label' ? 'Label' : 'Link'}
                            </Label>
                            <Input
                                id={`${name}-${index}-${field}`}
                                value={item[field]}
                                placeholder={
                                    field === 'url'
                                        ? '/about or https://…'
                                        : undefined
                                }
                                maxLength={field === 'label' ? 80 : 2048}
                                required
                                onChange={(event) =>
                                    change(
                                        items.map((link, position) =>
                                            position === index
                                                ? {
                                                      ...link,
                                                      [field]:
                                                          event.target.value,
                                                  }
                                                : link,
                                        ),
                                    )
                                }
                            />
                            <InputError
                                message={error(`${name}.${index}.${field}`)}
                            />
                        </div>
                    ))}
                    <Button
                        type="button"
                        variant="ghost"
                        size="icon"
                        className="sm:mt-5 xl:col-start-2 xl:row-start-1"
                        aria-label={`Remove ${title.toLowerCase()} item ${index + 1}`}
                        onClick={() =>
                            change(
                                items.filter(
                                    (_, position) => position !== index,
                                ),
                            )
                        }
                    >
                        <X aria-hidden="true" />
                    </Button>
                </div>
            ))}
            <InputError message={error(name)} />
            <Button
                type="button"
                variant="outline"
                disabled={items.length >= max}
                onClick={() => change([...items, { label: '', url: '' }])}
            >
                <Plus aria-hidden="true" /> Add link
            </Button>
        </fieldset>
    );
}

const toneOptions = {
    page: 'Page color',
    accent: 'Accent',
    dark: 'Dark',
};

function Choice<Value extends string>({
    legend,
    options,
    value,
    change,
}: {
    legend: string;
    options: Record<Value, string>;
    value: Value;
    change: (value: Value) => void;
}) {
    return (
        <fieldset>
            <legend className="mb-2 text-sm font-medium">{legend}</legend>
            <div className="flex flex-wrap gap-2">
                {(Object.entries(options) as [Value, string][]).map(
                    ([key, label]) => (
                        <label
                            key={key}
                            className="cursor-pointer rounded-md border bg-background px-3 py-2 text-sm has-checked:border-primary has-checked:bg-primary has-checked:text-primary-foreground has-focus-visible:outline-2 has-focus-visible:outline-offset-2"
                        >
                            <input
                                type="radio"
                                className="sr-only"
                                name={legend}
                                checked={value === key}
                                onChange={() => change(key)}
                            />
                            {label}
                        </label>
                    ),
                )}
            </div>
        </fieldset>
    );
}

const desktopWidth = 1100;

/** The saved theme around the unsaved settings, at desktop or phone width. */
function Preview({
    chrome,
    design,
}: {
    chrome: ChromeDesign;
    design: SiteDesign;
}) {
    const [device, setDevice] = useState<'desktop' | 'phone'>(() =>
        typeof window !== 'undefined' && window.innerWidth < 640
            ? 'phone'
            : 'desktop',
    );
    const [scale, setScale] = useState(1);
    const frame = useRef<HTMLDivElement>(null);
    const images = useSiteMedia()?.images ?? design.images;
    const rendered = { ...design, images };

    useLayoutEffect(() => {
        const element = frame.current;

        if (!element) {
            return;
        }

        const observer = new ResizeObserver(() =>
            setScale(Math.min(1, element.clientWidth / desktopWidth)),
        );
        observer.observe(element);

        return () => observer.disconnect();
    }, []);

    return (
        <section
            aria-label="Preview"
            className="min-w-0 space-y-3 xl:sticky xl:top-4 xl:order-last"
        >
            <div className="flex items-center justify-between gap-3">
                <h2 className="font-serif text-2xl tracking-tight">Preview</h2>
                <div className="flex gap-1" role="group" aria-label="Width">
                    {(
                        [
                            ['desktop', 'Desktop', Monitor],
                            ['phone', 'Phone', Smartphone],
                        ] as const
                    ).map(([key, label, Icon]) => (
                        <Button
                            key={key}
                            type="button"
                            size="sm"
                            variant={device === key ? 'default' : 'outline'}
                            aria-pressed={device === key}
                            onClick={() => setDevice(key)}
                        >
                            <Icon aria-hidden="true" /> {label}
                        </Button>
                    ))}
                </div>
            </div>
            <div ref={frame} className="overflow-hidden rounded-xl border">
                <div
                    className="mx-auto"
                    // Links show as they will look, but stay on this screen.
                    onClickCapture={(event) => {
                        if ((event.target as Element).closest('a')) {
                            event.preventDefault();
                        }
                    }}
                    style={{
                        ...themeStyle(design.theme),
                        background: 'var(--site-surface)',
                        color: 'var(--site-ink)',
                        width: device === 'desktop' ? desktopWidth : '100%',
                        maxWidth: device === 'phone' ? 390 : undefined,
                        zoom: device === 'desktop' ? scale : 1,
                    }}
                >
                    <SiteHeader
                        chrome={chrome}
                        design={rendered}
                        editing={false}
                    />
                    {chrome.settings?.headerHidden && (
                        <p className="border-b border-dashed px-[8%] py-3 text-center text-sm opacity-60">
                            Header hidden
                        </p>
                    )}
                    <div
                        aria-hidden="true"
                        className="space-y-3 px-[8%] py-12 opacity-15"
                    >
                        <div className="h-6 w-1/2 rounded bg-current" />
                        <div className="h-3 w-3/4 rounded bg-current" />
                        <div className="h-3 w-2/3 rounded bg-current" />
                    </div>
                    <SiteFooter
                        chrome={chrome}
                        design={rendered}
                        editing={false}
                    />
                </div>
            </div>
            <p className="text-sm text-muted-foreground">
                Page content is a placeholder. Save to keep these changes.
            </p>
        </section>
    );
}

export default function Chrome(props: Props) {
    return (
        <SiteMediaProvider key={props.design.siteId} design={props.design}>
            <ChromeForm {...props} />
        </SiteMediaProvider>
    );
}

function ChromeForm({ site, chrome, design, pages }: Props) {
    const form = useForm({
        headerLayout: 'split',
        headerTone: 'page',
        headerSticky: false,
        headerHidden: false,
        headerTitleHidden: false,
        footerLayout: 'simple',
        footerTone: 'page',
        footerCopyright: false,
        socialLinks: [],
        ...chrome,
        headerButton: chrome.headerButton ?? { label: '', url: '' },
    } as Required<ChromeSettings> & { headerButton: LinkItem });
    const { headerButton } = form.data;
    const hasButton = Boolean(headerButton.label || headerButton.url);
    const { headerHidden } = form.data;
    // Visitors lose the menu with the header, so owners are told when there is one.
    const hasMenu =
        form.data.showNavigation &&
        (form.data.navigation.length > 0 ||
            pages.filter((page) => page.header !== false).length > 1);
    const error = (field: string) =>
        form.errors[field as keyof typeof form.errors];
    function save(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        form.transform((data) => ({
            ...data,
            headerButton: hasButton ? data.headerButton : null,
        }));
        form.put(update.url(site.id), { preserveScroll: true });
    }

    return (
        <WorkspacePage>
            <Head title={`Header and footer · ${site.name}`} />
            <WorkspaceHeader title="Header and footer">
                <p className="text-sm">
                    These settings apply across your website. Publish a new
                    version to make them live.
                </p>
            </WorkspaceHeader>
            <div className="grid items-start gap-5 xl:grid-cols-[minmax(0,26rem)_minmax(0,1fr)]">
                <Preview
                    chrome={{
                        name: site.name,
                        settings: {
                            ...form.data,
                            headerButton: hasButton ? headerButton : null,
                        },
                        navigation: pages.map((page, index) => ({
                            ...page,
                            current: index === 0,
                        })),
                    }}
                    design={design}
                />
                <form onSubmit={save} className="min-w-0 space-y-5">
                    <section className="min-w-0 space-y-5 rounded-xl border bg-card p-5 sm:p-7">
                        <h2 className="font-serif text-2xl tracking-tight">
                            Header
                        </h2>
                        <div className="grid gap-1.5">
                            <Label className="flex items-center gap-2">
                                <input
                                    type="checkbox"
                                    checked={headerHidden}
                                    aria-describedby="header-hidden-help"
                                    onChange={(event) =>
                                        form.setData(
                                            'headerHidden',
                                            event.target.checked,
                                        )
                                    }
                                />
                                Hide the header
                            </Label>
                            <p
                                id="header-hidden-help"
                                className="text-sm text-muted-foreground"
                            >
                                Leaves the header off every page, including its
                                menu and button. The footer stays.
                            </p>
                            {headerHidden && hasMenu && (
                                <p
                                    role="status"
                                    className="rounded-md border border-amber-500/50 bg-amber-500/10 p-3 text-sm"
                                >
                                    Your header currently holds the website’s
                                    navigation links. Hidden, visitors will have
                                    no menu on any page. Add footer links so
                                    they can still find their way around.
                                </p>
                            )}
                            <InputError message={form.errors.headerHidden} />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="site-logo">Logo</Label>
                            <AssetPicker
                                id="site-logo"
                                label="Logo"
                                value={form.data.logoId}
                                onChange={(id) =>
                                    form.setData((data) => ({
                                        ...data,
                                        logoId: id,
                                        // A header needs a logo or a title.
                                        headerTitleHidden: id
                                            ? data.headerTitleHidden
                                            : false,
                                    }))
                                }
                            />
                            <InputError message={form.errors.logoId} />
                        </div>
                        {form.data.logoId && (
                            <div className="grid gap-2">
                                <Label htmlFor="logo-description">
                                    Logo description (optional)
                                </Label>
                                <Input
                                    id="logo-description"
                                    value={form.data.logoAlt ?? ''}
                                    maxLength={250}
                                    onChange={(event) =>
                                        form.setData(
                                            'logoAlt',
                                            event.target.value || null,
                                        )
                                    }
                                />
                                <InputError message={form.errors.logoAlt} />
                            </div>
                        )}
                        <div className="grid gap-1.5">
                            <Label className="flex items-center gap-2">
                                <input
                                    type="checkbox"
                                    checked={
                                        form.data.headerTitleHidden &&
                                        Boolean(form.data.logoId)
                                    }
                                    disabled={!form.data.logoId}
                                    aria-describedby="title-hidden-help"
                                    onChange={(event) =>
                                        form.setData(
                                            'headerTitleHidden',
                                            event.target.checked,
                                        )
                                    }
                                />
                                Hide the website title in the header
                            </Label>
                            <p
                                id="title-hidden-help"
                                className="text-sm text-muted-foreground"
                            >
                                {form.data.logoId
                                    ? 'Shows only the logo. Screen readers still hear the website name, and the footer keeps the title.'
                                    : 'Choose a logo first. Without one, the title is all the header has to show.'}
                            </p>
                            <InputError
                                message={form.errors.headerTitleHidden}
                            />
                        </div>
                        {!headerHidden && (
                            <>
                                <Choice
                                    legend="Header layout"
                                    options={{
                                        split: 'Logo left',
                                        centered: 'Centered',
                                        middle: 'Links in middle',
                                    }}
                                    value={form.data.headerLayout}
                                    change={(value) =>
                                        form.setData('headerLayout', value)
                                    }
                                />
                                <Choice
                                    legend="Header background"
                                    options={toneOptions}
                                    value={form.data.headerTone}
                                    change={(value) =>
                                        form.setData('headerTone', value)
                                    }
                                />
                                <Label className="flex items-center gap-2">
                                    <input
                                        type="checkbox"
                                        checked={form.data.headerSticky}
                                        onChange={(event) =>
                                            form.setData(
                                                'headerSticky',
                                                event.target.checked,
                                            )
                                        }
                                    />
                                    Keep header visible while scrolling
                                </Label>
                                <fieldset className="min-w-0">
                                    <legend className="mb-2 text-sm font-medium">
                                        Header button (optional)
                                    </legend>
                                    <div className="grid gap-2 sm:grid-cols-2">
                                        {(['label', 'url'] as const).map(
                                            (field) => (
                                                <div
                                                    key={field}
                                                    className="grid content-start gap-1.5"
                                                >
                                                    <Label
                                                        htmlFor={`button-${field}`}
                                                    >
                                                        {field === 'label'
                                                            ? 'Label'
                                                            : 'Link'}
                                                    </Label>
                                                    <Input
                                                        id={`button-${field}`}
                                                        value={
                                                            headerButton[field]
                                                        }
                                                        placeholder={
                                                            field === 'label'
                                                                ? 'Book now'
                                                                : '/contact or https://…'
                                                        }
                                                        maxLength={
                                                            field === 'label'
                                                                ? 40
                                                                : 2048
                                                        }
                                                        required={hasButton}
                                                        onChange={(event) =>
                                                            form.setData(
                                                                'headerButton',
                                                                {
                                                                    ...headerButton,
                                                                    [field]:
                                                                        event
                                                                            .target
                                                                            .value,
                                                                },
                                                            )
                                                        }
                                                    />
                                                    <InputError
                                                        message={error(
                                                            `headerButton.${field}`,
                                                        )}
                                                    />
                                                </div>
                                            ),
                                        )}
                                    </div>
                                </fieldset>
                                <Label className="flex items-center gap-2">
                                    <input
                                        type="checkbox"
                                        checked={form.data.showNavigation}
                                        onChange={(event) =>
                                            form.setData(
                                                'showNavigation',
                                                event.target.checked,
                                            )
                                        }
                                    />
                                    Show navigation
                                </Label>
                                {form.data.showNavigation && (
                                    <>
                                        <p className="text-sm text-muted-foreground">
                                            Leave the navigation list empty to
                                            use your website’s page list.
                                        </p>
                                        <LinkFields
                                            title="Navigation links"
                                            name="navigation"
                                            items={form.data.navigation}
                                            change={(items) =>
                                                form.setData(
                                                    'navigation',
                                                    items,
                                                )
                                            }
                                            error={(field) =>
                                                form.errors[
                                                    field as keyof typeof form.errors
                                                ]
                                            }
                                        />
                                    </>
                                )}
                            </>
                        )}
                    </section>
                    <section className="min-w-0 space-y-5 rounded-xl border bg-card p-5 sm:p-7">
                        <h2 className="font-serif text-2xl tracking-tight">
                            Footer
                        </h2>
                        <Choice
                            legend="Footer layout"
                            options={{
                                simple: 'Simple',
                                centered: 'Centered',
                                columns: 'Columns',
                            }}
                            value={form.data.footerLayout}
                            change={(value) =>
                                form.setData('footerLayout', value)
                            }
                        />
                        <Choice
                            legend="Footer background"
                            options={toneOptions}
                            value={form.data.footerTone}
                            change={(value) =>
                                form.setData('footerTone', value)
                            }
                        />
                        <div className="grid gap-2">
                            <Label htmlFor="footer-text">Footer text</Label>
                            <textarea
                                id="footer-text"
                                rows={3}
                                className="w-full rounded-md border bg-background p-2 text-sm"
                                maxLength={500}
                                value={form.data.footerText ?? ''}
                                onChange={(event) =>
                                    form.setData(
                                        'footerText',
                                        event.target.value || null,
                                    )
                                }
                            />
                            <InputError message={form.errors.footerText} />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="footer-phone">Phone</Label>
                            <Input
                                id="footer-phone"
                                type="tel"
                                value={form.data.phone ?? ''}
                                maxLength={31}
                                onChange={(event) =>
                                    form.setData(
                                        'phone',
                                        event.target.value || null,
                                    )
                                }
                            />
                            <InputError message={form.errors.phone} />
                        </div>
                        <LinkFields
                            title="Footer links"
                            name="footerLinks"
                            items={form.data.footerLinks}
                            change={(items) =>
                                form.setData('footerLinks', items)
                            }
                            error={(field) =>
                                form.errors[field as keyof typeof form.errors]
                            }
                        />
                        <LinkFields
                            title="Social profiles"
                            name="socialLinks"
                            max={8}
                            items={form.data.socialLinks}
                            change={(items) =>
                                form.setData('socialLinks', items)
                            }
                            error={error}
                        />
                        <Label className="flex items-center gap-2">
                            <input
                                type="checkbox"
                                checked={form.data.footerCopyright}
                                onChange={(event) =>
                                    form.setData(
                                        'footerCopyright',
                                        event.target.checked,
                                    )
                                }
                            />
                            Show copyright line
                        </Label>
                    </section>
                    <Button disabled={form.processing}>
                        Save header and footer
                    </Button>
                </form>
            </div>
        </WorkspacePage>
    );
}

Chrome.layout = siteToolLayout;
