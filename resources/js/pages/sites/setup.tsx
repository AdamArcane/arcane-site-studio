import { Head, Link, useForm } from '@inertiajs/react';
import { LoaderCircle } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import type { ComponentProps, FormEvent } from 'react';
import { fonts } from '@/builder/theme';
import { themePresets } from '@/builder/theme-presets';
import type { SiteSummary } from '@/builder/types';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { WorkspaceHeader, WorkspacePage } from '@/components/workspace-page';
import { siteToolLayout } from '@/layouts/app/site-tool-layout';
import { store } from '@/routes/site-setup';
import { show } from '@/routes/sites';

type Purpose = keyof typeof wording;

const publicNumber =
    'Anyone can see this, so only add a number you are happy to share.';

const wording = {
    work: {
        description: 'What do you do, and who is it for?',
        example:
            'I make sourdough and celebration cakes to order for people in my neighbourhood.',
        offerings: 'What do you offer?',
        offeringsExample: 'Sourdough bread\nCelebration cakes\nBaking classes',
        reason: 'Why do people choose you?',
        story: 'How did you get started?',
        phoneHelp: undefined,
        hours: 'Opening hours',
    },
    hobby: {
        description: 'What is your hobby, club, or project?',
        example:
            'We are a friendly walking group that explores local trails at weekends.',
        offerings: 'What do you do or make?',
        offeringsExample: 'Weekend walks\nBeginner evenings\nAn annual trip',
        reason: 'What do you love about it?',
        story: 'How did it start?',
        phoneHelp: publicNumber,
        hours: 'When you meet',
    },
    family: {
        description: 'Who or what is this website for?',
        example:
            'A place for our family to share news, photos, and plans for the summer reunion.',
        offerings: 'What would you like to share?',
        offeringsExample: 'Family news\nPhotos\nReunion plans',
        reason: 'Anything else visitors should know?',
        story: 'Is there a story to tell?',
        phoneHelp: publicNumber,
        hours: undefined,
    },
};

type Props = {
    site: SiteSummary;
    goals: Record<string, string>;
    purposes: Record<
        Purpose,
        { label: string; services: string; portfolio: string }
    >;
    pageChoices: { id: string; label: string; description: string }[];
};

const steps = [
    {
        title: 'About your website',
        fields: [
            'purpose',
            'description',
            'offerings',
            'differentiators',
            'story',
        ],
    },
    {
        title: 'How people reach you',
        fields: ['goal', 'phone', 'location', 'address', 'hours'],
    },
    { title: 'Look and pages', fields: ['theme', 'pages'] },
] as const;

const card =
    'cursor-pointer rounded-lg border bg-card p-3 text-sm hover:bg-accent/50 has-checked:border-primary has-checked:bg-primary/5 has-checked:ring-1 has-checked:ring-primary has-focus-visible:ring-[3px] has-focus-visible:ring-ring/50';

function Field({
    id,
    label,
    optional = false,
    help,
    error,
    rows,
    ...props
}: ComponentProps<'input'> & {
    id: string;
    label: string;
    optional?: boolean;
    help?: string;
    error?: string;
    rows?: number;
}) {
    const shared = {
        id,
        required: !optional,
        'aria-invalid': Boolean(error),
        'aria-describedby': help ? `${id}-help` : undefined,
    };

    return (
        <div className="grid gap-2">
            <Label htmlFor={id}>
                {label}{' '}
                {optional && (
                    <span className="font-normal text-muted-foreground">
                        (optional)
                    </span>
                )}
            </Label>
            {help && (
                <p id={`${id}-help`} className="text-sm text-muted-foreground">
                    {help}
                </p>
            )}
            {rows ? (
                <textarea
                    {...(props as ComponentProps<'textarea'>)}
                    {...shared}
                    rows={rows}
                    className="w-full rounded-md border border-input bg-transparent px-3 py-2 text-base shadow-xs outline-none placeholder:text-muted-foreground focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 aria-invalid:border-destructive md:text-sm"
                />
            ) : (
                <Input {...props} {...shared} />
            )}
            <InputError message={error} />
        </div>
    );
}

export default function Setup({ site, goals, purposes, pageChoices }: Props) {
    const [step, setStep] = useState(0);
    const heading = useRef<HTMLHeadingElement>(null);
    const moved = useRef(false);
    const form = useForm({
        purpose: 'work' as Purpose,
        description: '',
        offerings: '',
        differentiators: '',
        story: '',
        goal: 'message',
        phone: '',
        location: '',
        address: '',
        hours: '',
        look: themePresets[0].id,
        pages: ['services', 'about', 'contact'],
    });
    const { data, setData, errors, processing } = form;
    const last = step === steps.length - 1;
    const words = wording[data.purpose];

    useEffect(() => {
        if (moved.current) {
            heading.current?.focus();
        }
    }, [step]);

    function go(next: number) {
        moved.current = true;
        setStep(next);
    }

    function text(
        name: Exclude<keyof typeof data, 'pages' | 'look' | 'purpose'>,
    ) {
        return {
            id: `setup-${name}`,
            name,
            value: data[name],
            error: errors[name],
            onChange: (event: { target: { value: string } }) => {
                setData(name, event.target.value);
                form.clearErrors(name);
            },
        };
    }

    function submit(event: FormEvent) {
        event.preventDefault();
        // The browser has already checked this step's required fields.
        if (!last) {
            go(step + 1);
            return;
        }

        form.transform(({ look, ...answers }) => ({
            ...answers,
            hours: words.hours ? answers.hours : '',
            theme: themePresets.find(({ id }) => id === look)!.theme,
        }));
        form.post(store.url(site.id), {
            invalidateCacheTags: `site:${site.id}`,
            onError: (errors) => {
                const first = steps.findIndex(({ fields }) =>
                    fields.some((field) => field in errors),
                );
                if (first >= 0) {
                    go(first);
                }
            },
        });
    }

    return (
        <WorkspacePage compact>
            <Head title={`Set up ${site.name}`} />
            <WorkspaceHeader title="Set up your website" />
            <form onSubmit={submit} className="mx-auto max-w-2xl space-y-6">
                <div className="space-y-2">
                    <p className="text-sm text-muted-foreground">
                        Step {step + 1} of {steps.length}
                    </p>
                    <div className="flex gap-1.5" aria-hidden="true">
                        {steps.map(({ title }, index) => (
                            <span
                                key={title}
                                className={`h-1.5 flex-1 rounded-full ${index <= step ? 'bg-primary' : 'bg-muted'}`}
                            />
                        ))}
                    </div>
                    <h2
                        ref={heading}
                        tabIndex={-1}
                        className="pt-2 font-serif text-3xl tracking-tight outline-none"
                    >
                        {steps[step].title}
                    </h2>
                </div>

                <div className="space-y-5 rounded-xl border bg-card p-5">
                    {step === 0 && (
                        <>
                            <fieldset className="grid gap-2">
                                <legend className="mb-2 text-sm font-medium">
                                    What is this website for?
                                </legend>
                                <div className="grid gap-2 sm:grid-cols-3">
                                    {(Object.keys(purposes) as Purpose[]).map(
                                        (value) => (
                                            <label
                                                key={value}
                                                className={`${card} flex items-center gap-2`}
                                            >
                                                <input
                                                    type="radio"
                                                    name="purpose"
                                                    value={value}
                                                    checked={
                                                        data.purpose === value
                                                    }
                                                    onChange={() =>
                                                        setData(
                                                            'purpose',
                                                            value,
                                                        )
                                                    }
                                                    className="accent-primary"
                                                />
                                                {purposes[value].label}
                                            </label>
                                        ),
                                    )}
                                </div>
                                <InputError message={errors.purpose} />
                            </fieldset>
                            <Field
                                {...text('description')}
                                label={words.description}
                                help="This goes on your homepage, so write it the way you would say it."
                                placeholder={words.example}
                                rows={4}
                                minLength={20}
                                maxLength={4000}
                            />
                            <Field
                                {...text('offerings')}
                                label={words.offerings}
                                help="One per line. Each becomes a card."
                                placeholder={words.offeringsExample}
                                rows={4}
                                maxLength={1200}
                                optional
                            />
                            <Field
                                {...text('differentiators')}
                                label={words.reason}
                                rows={3}
                                maxLength={800}
                                optional
                            />
                            <Field
                                {...text('story')}
                                label={words.story}
                                help="Used on the About page."
                                rows={3}
                                maxLength={4000}
                                optional
                            />
                        </>
                    )}

                    {step === 1 && (
                        <>
                            <fieldset className="grid gap-2">
                                <legend className="mb-2 text-sm font-medium">
                                    What should visitors do?
                                </legend>
                                <div className="grid gap-2 sm:grid-cols-2">
                                    {Object.entries(goals).map(
                                        ([value, label]) => (
                                            <label
                                                key={value}
                                                className={`${card} flex items-center gap-2`}
                                            >
                                                <input
                                                    type="radio"
                                                    name="goal"
                                                    value={value}
                                                    checked={
                                                        data.goal === value
                                                    }
                                                    onChange={() =>
                                                        setData('goal', value)
                                                    }
                                                    className="accent-primary"
                                                />
                                                {label}
                                            </label>
                                        ),
                                    )}
                                </div>
                            </fieldset>
                            <Field
                                {...text('phone')}
                                type="tel"
                                label="Phone number"
                                help={words.phoneHelp}
                                maxLength={30}
                                pattern={'\\+?[0-9][0-9 \\(\\).\\-]{2,29}'}
                                title="Use digits, spaces, and + ( ) . -"
                                optional={data.goal !== 'call'}
                            />
                            <Field
                                {...text('location')}
                                label="Town or area"
                                maxLength={200}
                                optional
                            />
                            <Field
                                {...text('address')}
                                label="Street address"
                                help="Shown to visitors. Leave it blank if you do not want it public."
                                rows={2}
                                maxLength={500}
                                optional
                            />
                            {words.hours && (
                                <Field
                                    {...text('hours')}
                                    label={words.hours}
                                    rows={3}
                                    maxLength={800}
                                    optional
                                />
                            )}
                        </>
                    )}

                    {step === 2 && (
                        <>
                            <fieldset className="grid gap-2">
                                <legend className="mb-2 text-sm font-medium">
                                    Choose a look
                                </legend>
                                <div className="grid grid-cols-2 gap-2 sm:grid-cols-4">
                                    {themePresets.map(
                                        ({ id, label, theme }) => (
                                            <label key={id} className={card}>
                                                <input
                                                    type="radio"
                                                    name="look"
                                                    value={id}
                                                    checked={data.look === id}
                                                    onChange={() =>
                                                        setData('look', id)
                                                    }
                                                    className="sr-only"
                                                />
                                                <span
                                                    aria-hidden="true"
                                                    className="mb-2 flex h-20 flex-col justify-between rounded-md border p-2 text-neutral-900"
                                                    style={{
                                                        background:
                                                            theme.surface,
                                                        fontFamily:
                                                            fonts[
                                                                theme
                                                                    .headingFont
                                                            ].family,
                                                        color: isDark(
                                                            theme.surface,
                                                        )
                                                            ? '#fff'
                                                            : undefined,
                                                    }}
                                                >
                                                    <span className="text-2xl leading-none">
                                                        Aa
                                                    </span>
                                                    <span
                                                        className="h-3 w-2/3 rounded-full"
                                                        style={{
                                                            background:
                                                                theme.accent,
                                                        }}
                                                    />
                                                </span>
                                                <span className="font-medium">
                                                    {label}
                                                </span>
                                            </label>
                                        ),
                                    )}
                                </div>
                                <InputError message={errors.pages} />
                            </fieldset>
                            <fieldset className="grid gap-2">
                                <legend className="mb-2 text-sm font-medium">
                                    Which pages do you want besides Home?
                                </legend>
                                <div className="grid gap-2 sm:grid-cols-2">
                                    {pageChoices.map((page) => (
                                        <label
                                            key={page.id}
                                            className={`${card} flex gap-3`}
                                        >
                                            <input
                                                type="checkbox"
                                                checked={data.pages.includes(
                                                    page.id,
                                                )}
                                                onChange={(event) =>
                                                    setData(
                                                        'pages',
                                                        event.target.checked
                                                            ? [
                                                                  ...data.pages,
                                                                  page.id,
                                                              ]
                                                            : data.pages.filter(
                                                                  (id) =>
                                                                      id !==
                                                                      page.id,
                                                              ),
                                                    )
                                                }
                                                className="mt-1 accent-primary"
                                            />
                                            <span>
                                                <span className="block font-medium">
                                                    {page.id === 'services' ||
                                                    page.id === 'portfolio'
                                                        ? purposes[
                                                              data.purpose
                                                          ][page.id]
                                                        : page.label}
                                                </span>
                                                <span className="text-xs text-muted-foreground">
                                                    {page.id === 'services'
                                                        ? 'A short list of what you do or share.'
                                                        : page.description}
                                                </span>
                                            </span>
                                        </label>
                                    ))}
                                </div>
                            </fieldset>
                        </>
                    )}
                </div>

                <div className="flex flex-wrap items-center justify-between gap-3">
                    <Button asChild variant="ghost">
                        <Link href={show(site.id)}>Skip setup</Link>
                    </Button>
                    <div className="flex gap-2">
                        {step > 0 && (
                            <Button
                                type="button"
                                variant="outline"
                                disabled={processing}
                                onClick={() => go(step - 1)}
                            >
                                Back
                            </Button>
                        )}
                        <Button type="submit" disabled={processing}>
                            {processing && (
                                <LoaderCircle
                                    aria-hidden="true"
                                    className="motion-safe:animate-spin"
                                />
                            )}
                            {processing
                                ? 'Building…'
                                : last
                                  ? 'Build my website'
                                  : 'Next'}
                        </Button>
                    </div>
                </div>
            </form>
        </WorkspacePage>
    );
}

function isDark(hex: string) {
    const [r, g, b] = [1, 3, 5].map((at) =>
        parseInt(hex.slice(at, at + 2), 16),
    );

    return r * 0.299 + g * 0.587 + b * 0.114 < 128;
}

Setup.layout = siteToolLayout;
