import { Form, Head, Link, router, usePage } from '@inertiajs/react';
import { Archive } from 'lucide-react';
import { useState } from 'react';
import type { KeyboardEvent } from 'react';
import type { SiteSummary } from '@/builder/types';
import InputError from '@/components/input-error';
import { PlusBenefits } from '@/components/plus-benefits';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { WorkspaceHeader, WorkspacePage } from '@/components/workspace-page';
import { siteToolLayout } from '@/layouts/app/site-tool-layout';
import { edit as billing } from '@/routes/billing';
import { edit as editCss } from '@/routes/site-css';
import { edit as editSeo } from '@/routes/site-seo';
import * as sites from '@/routes/sites';
import { archive as archiveSite } from '@/routes/sites';

type TextField =
    | 'kind'
    | 'description'
    | 'location'
    | 'offerings'
    | 'differentiators'
    | 'goal'
    | 'audience'
    | 'tone'
    | 'appearance';
type WebsiteDetails = Partial<Record<TextField, string | null>>;
type Props = {
    subscribed: boolean;
    site: SiteSummary & {
        website_brief: string | null;
        website_details: WebsiteDetails | null;
    };
    previousDetails: WebsiteDetails | null;
    kinds: string[];
    tones: string[];
};

const tabs = [
    { id: 'type', label: 'Site type', fields: ['kind'] },
    {
        id: 'about',
        label: 'About',
        fields: ['description', 'location', 'offerings', 'differentiators'],
    },
    { id: 'goals', label: 'Goals', fields: ['goal', 'audience'] },
    { id: 'style', label: 'Style', fields: ['tone', 'appearance'] },
] as const;

type Tab = (typeof tabs)[number]['id'];

const controlClass =
    'w-full rounded-md border bg-background p-3 text-base focus-visible:outline-2 focus-visible:outline-ring';

export default function WebsiteSettings(props: Props) {
    return <WebsiteSettingsForm key={props.site.id} {...props} />;
}

function WebsiteSettingsForm({
    site,
    previousDetails,
    kinds,
    tones,
    subscribed,
}: Props) {
    const [tab, setTab] = useState<Tab>('type');
    const [details, setDetails] = useState<WebsiteDetails>(
        site.website_details ?? {},
    );

    function setText(field: TextField, value: string) {
        setDetails((current) => ({ ...current, [field]: value }));
    }

    function focusTab(next: Tab) {
        setTab(next);
        document.getElementById(`brief-tab-${next}`)?.focus();
    }

    function handleTabKey(
        event: KeyboardEvent<HTMLButtonElement>,
        index: number,
    ) {
        const last = tabs.length - 1;
        const next = {
            ArrowLeft: index === 0 ? last : index - 1,
            ArrowRight: index === last ? 0 : index + 1,
            Home: 0,
            End: last,
        }[event.key];

        if (next !== undefined) {
            event.preventDefault();
            focusTab(tabs[next].id);
        }
    }

    function textField(
        errors: Record<string, string>,
        field: TextField,
        label: string,
        hint: string,
        maxLength: number,
        multiline = false,
    ) {
        const id = `website-${field}`;
        const name = `website_details[${field}]`;
        const error = errors[`website_details.${field}`];
        const props = {
            id,
            name,
            maxLength,
            value: details[field] ?? '',
            'aria-invalid': Boolean(error),
            'aria-describedby': error ? `${id}-hint ${id}-error` : `${id}-hint`,
        };

        return (
            <div className="grid gap-2">
                <Label htmlFor={id}>{label}</Label>
                <p id={`${id}-hint`} className="text-sm text-muted-foreground">
                    {hint}
                </p>
                {multiline ? (
                    <textarea
                        {...props}
                        className={`${controlClass} min-h-24`}
                        onChange={(event) => setText(field, event.target.value)}
                    />
                ) : (
                    <Input
                        {...props}
                        className="text-base"
                        onChange={(event) => setText(field, event.target.value)}
                    />
                )}
                <InputError id={`${id}-error`} message={error} />
            </div>
        );
    }

    return (
        <WorkspacePage>
            <Head title={`Website settings · ${site.name}`} />
            <WorkspaceHeader title="Website settings" />
            <section className="space-y-5 rounded-xl border bg-card p-4 sm:p-6">
                <Form
                    {...sites.update.form(site.id)}
                    errorBag="siteSettings"
                    invalidateCacheTags={`site:${site.id}`}
                    className="grid max-w-3xl gap-6"
                    onError={(errors) => {
                        const first = tabs.find(({ fields }) =>
                            fields.some((field) =>
                                Object.keys(errors).some(
                                    (key) =>
                                        key === `website_details.${field}` ||
                                        key.startsWith(
                                            `website_details.${field}.`,
                                        ),
                                ),
                            ),
                        );
                        if (first) {
                            focusTab(first.id);
                        }
                    }}
                >
                    {({ errors, processing }) => (
                        <>
                            <div className="grid max-w-sm gap-2">
                                <Label htmlFor="website-name">
                                    Website name
                                </Label>
                                <Input
                                    id="website-name"
                                    name="name"
                                    key={site.name}
                                    defaultValue={site.name}
                                    required
                                    maxLength={120}
                                />
                                <InputError message={errors.name} />
                            </div>
                            <div
                                id="website-brief"
                                className="space-y-4 border-t pt-5"
                            >
                                <div className="space-y-1">
                                    <h2 className="font-serif text-2xl tracking-tight">
                                        Website details
                                    </h2>
                                    <p className="text-sm text-muted-foreground">
                                        Choose a site type and describe the
                                        website to generate a brief when you
                                        save.
                                    </p>
                                </div>
                                {previousDetails && (
                                    <Button
                                        type="button"
                                        variant="outline"
                                        onClick={() => {
                                            setDetails((current) => ({
                                                ...previousDetails,
                                                ...current,
                                            }));
                                            focusTab('about');
                                        }}
                                    >
                                        Import previous brief
                                    </Button>
                                )}
                                <div
                                    role="tablist"
                                    aria-label="Website details"
                                    className="flex gap-1 overflow-x-auto border-b"
                                >
                                    {tabs.map(({ id, label }, index) => (
                                        <button
                                            key={id}
                                            id={`brief-tab-${id}`}
                                            type="button"
                                            role="tab"
                                            aria-selected={tab === id}
                                            aria-controls={`brief-panel-${id}`}
                                            tabIndex={tab === id ? 0 : -1}
                                            onClick={() => setTab(id)}
                                            onKeyDown={(event) =>
                                                handleTabKey(event, index)
                                            }
                                            className="shrink-0 rounded-t-md border-b-2 border-transparent px-2 py-2 text-sm font-medium text-muted-foreground hover:bg-muted focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-ring aria-selected:border-primary aria-selected:text-primary sm:px-4"
                                        >
                                            {label}
                                        </button>
                                    ))}
                                </div>
                                <div
                                    role="tabpanel"
                                    id="brief-panel-type"
                                    aria-labelledby="brief-tab-type"
                                    hidden={tab !== 'type'}
                                >
                                    <fieldset className="grid gap-2">
                                        <legend className="mb-2 font-medium">
                                            What kind of website are you making?
                                        </legend>
                                        {kinds.map((kind) => (
                                            <label
                                                key={kind}
                                                className="flex cursor-pointer items-center gap-3 rounded-lg border p-3 has-checked:border-primary has-checked:bg-primary/5"
                                            >
                                                <input
                                                    type="radio"
                                                    name="website_details[kind]"
                                                    value={kind}
                                                    checked={
                                                        details.kind === kind
                                                    }
                                                    className="accent-primary"
                                                    onChange={() =>
                                                        setText('kind', kind)
                                                    }
                                                />
                                                {kind}
                                            </label>
                                        ))}
                                        <InputError
                                            message={
                                                errors['website_details.kind']
                                            }
                                        />
                                    </fieldset>
                                </div>
                                <div
                                    role="tabpanel"
                                    id="brief-panel-about"
                                    aria-labelledby="brief-tab-about"
                                    hidden={tab !== 'about'}
                                >
                                    <div className="grid gap-4">
                                        {textField(
                                            errors,
                                            'description',
                                            'Tell us about it',
                                            'Describe the work, services, or story you want visitors to know about. Use at least 20 characters.',
                                            4000,
                                            true,
                                        )}
                                        {textField(
                                            errors,
                                            'offerings',
                                            'What you do or offer (optional)',
                                            'List what you offer, one per line, with a few details about each. The more specific you are, the less generic the copy.',
                                            1200,
                                            true,
                                        )}
                                        {textField(
                                            errors,
                                            'location',
                                            'Where are you? (optional)',
                                            'A town, region, or the areas you cover.',
                                            200,
                                        )}
                                        {textField(
                                            errors,
                                            'differentiators',
                                            'What sets you apart? (optional)',
                                            'Real strengths only, such as experience, what you care about, or how you do things. Nothing is added that you do not write here.',
                                            800,
                                            true,
                                        )}
                                    </div>
                                </div>
                                <div
                                    role="tabpanel"
                                    id="brief-panel-goals"
                                    aria-labelledby="brief-tab-goals"
                                    hidden={tab !== 'goals'}
                                >
                                    <div className="grid gap-4">
                                        {textField(
                                            errors,
                                            'goal',
                                            'What should this site help you do? (optional)',
                                            'For example, attract inquiries, showcase projects, or share your interests.',
                                            400,
                                            true,
                                        )}
                                        {textField(
                                            errors,
                                            'audience',
                                            'Who is it for? (optional)',
                                            'Describe the people you want to reach.',
                                            300,
                                        )}
                                    </div>
                                </div>
                                <div
                                    role="tabpanel"
                                    id="brief-panel-style"
                                    aria-labelledby="brief-tab-style"
                                    hidden={tab !== 'style'}
                                >
                                    <div className="grid gap-4">
                                        <div className="grid gap-2">
                                            <Label htmlFor="website-tone">
                                                Tone (optional)
                                            </Label>
                                            <select
                                                id="website-tone"
                                                name="website_details[tone]"
                                                className={controlClass}
                                                value={details.tone ?? ''}
                                                onChange={(event) =>
                                                    setText(
                                                        'tone',
                                                        event.target.value,
                                                    )
                                                }
                                            >
                                                <option value="">
                                                    No preference
                                                </option>
                                                {tones.map((tone) => (
                                                    <option key={tone}>
                                                        {tone}
                                                    </option>
                                                ))}
                                            </select>
                                            <InputError
                                                message={
                                                    errors[
                                                        'website_details.tone'
                                                    ]
                                                }
                                            />
                                        </div>
                                        {textField(
                                            errors,
                                            'appearance',
                                            'Style or other details (optional)',
                                            'Share preferred colors or anything else to include.',
                                            600,
                                            true,
                                        )}
                                    </div>
                                </div>
                            </div>
                            <Button
                                type="submit"
                                className="w-fit"
                                disabled={processing}
                            >
                                {processing
                                    ? 'Saving…'
                                    : 'Save website settings'}
                            </Button>
                        </>
                    )}
                </Form>
                {site.website_brief && (
                    <details className="space-y-2 border-t pt-4 text-sm">
                        <summary className="w-fit cursor-pointer font-medium text-primary">
                            View saved brief
                        </summary>
                        <p className="wrap-anywhere whitespace-pre-wrap text-muted-foreground">
                            {site.website_brief}
                        </p>
                    </details>
                )}
                <div className="space-y-3 border-t pt-5">
                    <h2 className="font-serif text-2xl tracking-tight">
                        Archive or delete
                    </h2>
                    <p className="text-sm text-muted-foreground">
                        Archiving takes the website offline and stops it
                        counting toward your website limit. Restore it any time
                        from your websites list.
                    </p>
                    <div className="flex flex-wrap gap-2">
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => {
                                if (
                                    window.confirm(
                                        subscribed
                                            ? `Archive “${site.name}”? It goes offline, but its Plus subscription keeps billing until you cancel it.`
                                            : `Archive “${site.name}”? It goes offline until you restore it.`,
                                    )
                                ) {
                                    router.put(archiveSite.url(site.id), {
                                        archived: true,
                                    });
                                }
                            }}
                        >
                            <Archive aria-hidden="true" /> Archive website
                        </Button>
                        <Form
                            {...sites.destroy.form(site.id)}
                            onBefore={() =>
                                window.confirm(
                                    subscribed
                                        ? `Permanently delete “${site.name}” and all its pages? Its Plus subscription is cancelled immediately, without a refund for unused time.`
                                        : `Permanently delete “${site.name}” and all its pages?`,
                                )
                            }
                        >
                            {({ processing }) => (
                                <Button
                                    variant="destructive"
                                    disabled={processing}
                                >
                                    Delete website
                                </Button>
                            )}
                        </Form>
                    </div>
                </div>
            </section>
            <section className="space-y-3 rounded-xl border bg-card p-4 sm:p-6">
                <h2 className="font-serif text-2xl tracking-tight">
                    Search and sharing
                </h2>
                <p className="text-sm">
                    Set your favicon, search description, and the image shown
                    when your website is shared.
                </p>
                <Button asChild variant="outline">
                    <Link href={editSeo(site.id)}>Search and sharing</Link>
                </Button>
            </section>
            <section className="space-y-3 rounded-xl border bg-card p-4 sm:p-6">
                <h2 className="font-serif text-2xl tracking-tight">Advanced</h2>
                <p className="text-sm">Style your website with your own CSS.</p>
                <Button asChild variant="outline">
                    <Link href={editCss(site.id)}>Custom CSS</Link>
                </Button>
            </section>
            <PlanSummary />
        </WorkspacePage>
    );
}

/** Shown only while this website can still be upgraded. */
function PlanSummary() {
    const { sitePublication } = usePage<{
        sitePublication: { upgrade: boolean } | null;
    }>().props;

    if (!sitePublication?.upgrade) {
        return null;
    }

    return (
        <section className="space-y-3 rounded-xl border bg-card p-4 sm:p-6">
            <h2 className="font-serif text-2xl tracking-tight">Plan</h2>
            <p className="text-sm">
                This website is on Free. Plus adds your own domain.
            </p>
            <PlusBenefits />
            <Button asChild variant="outline">
                <Link href={billing()}>See Plus</Link>
            </Button>
        </section>
    );
}

WebsiteSettings.layout = siteToolLayout;
