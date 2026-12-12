import { Head, useForm } from '@inertiajs/react';
import { Plus, X } from 'lucide-react';
import type { FormEvent } from 'react';
import { imageOptions } from '@/builder/block-fields';
import type { LinkItem } from '@/builder/block-fields';
import type { ChromeSettings } from '@/builder/site-chrome';
import type { SiteDesign } from '@/builder/theme';
import type { SiteSummary } from '@/builder/types';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { WorkspaceHeader, WorkspacePage } from '@/components/workspace-page';
import { update } from '@/routes/site-chrome';
import { show } from '@/routes/sites';

type Props = { site: SiteSummary; chrome: ChromeSettings; design: SiteDesign };

function LinkFields({
    title,
    name,
    items,
    change,
    error,
}: {
    title: string;
    name: string;
    items: LinkItem[];
    change: (items: LinkItem[]) => void;
    error: (field: string) => string | undefined;
}) {
    return (
        <fieldset className="min-w-0 space-y-3">
            <legend className="mb-2 font-medium">{title}</legend>
            {items.map((item, index) => (
                <div
                    key={index}
                    className="grid gap-2 rounded-lg border bg-background p-3 sm:grid-cols-[minmax(0,1fr)_minmax(0,1.4fr)_auto]"
                >
                    {(['label', 'url'] as const).map((field) => (
                        <div key={field} className="grid min-w-0 gap-1.5">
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
                        className="sm:mt-5"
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
                disabled={items.length >= 12}
                onClick={() => change([...items, { label: '', url: '' }])}
            >
                <Plus aria-hidden="true" /> Add link
            </Button>
        </fieldset>
    );
}

export default function Chrome({ site, chrome, design }: Props) {
    const form = useForm(chrome);
    function save(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        form.put(update.url(site.id), { preserveScroll: true });
    }

    return (
        <WorkspacePage>
            <Head title={`Header and footer · ${site.name}`} />
            <WorkspaceHeader
                title="Header and footer"
                back={{ href: show(site.id), label: site.name }}
            >
                <p className="text-sm">
                    These settings apply across your website. Publish a new
                    version to make them live.
                </p>
            </WorkspaceHeader>
            <form onSubmit={save} className="space-y-5">
                <div className="grid items-start gap-5 lg:grid-cols-2">
                    <section className="min-w-0 space-y-5 rounded-xl border bg-card p-5 sm:p-7">
                        <h2 className="font-serif text-2xl tracking-tight">
                            Header
                        </h2>
                        <div className="grid gap-2">
                            <Label htmlFor="site-logo">Logo</Label>
                            <select
                                id="site-logo"
                                className="h-10 rounded-md border bg-background px-3 text-sm"
                                value={form.data.logoId ?? ''}
                                onChange={(event) =>
                                    form.setData(
                                        'logoId',
                                        event.target.value || null,
                                    )
                                }
                            >
                                <option value="">No logo</option>
                                {imageOptions(design, form.data.logoId).map(
                                    (image) => (
                                        <option key={image.id} value={image.id}>
                                            {image.name}
                                            {image.archived
                                                ? ' (archived)'
                                                : ''}
                                        </option>
                                    ),
                                )}
                            </select>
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
                                    Leave the navigation list empty to use your
                                    website’s page list.
                                </p>
                                <LinkFields
                                    title="Navigation links"
                                    name="navigation"
                                    items={form.data.navigation}
                                    change={(items) =>
                                        form.setData('navigation', items)
                                    }
                                    error={(field) =>
                                        form.errors[
                                            field as keyof typeof form.errors
                                        ]
                                    }
                                />
                            </>
                        )}
                    </section>
                    <section className="min-w-0 space-y-5 rounded-xl border bg-card p-5 sm:p-7">
                        <h2 className="font-serif text-2xl tracking-tight">
                            Footer
                        </h2>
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
                    </section>
                </div>
                <Button disabled={form.processing}>
                    Save header and footer
                </Button>
            </form>
        </WorkspacePage>
    );
}
