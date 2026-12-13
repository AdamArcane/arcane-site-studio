import { Form } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { brief as briefRoute, store } from '@/routes/proposals';

type Answers = {
    kind: string;
    name: string;
    description: string;
    goal: string;
    audience: string;
    pages: string;
    tone: string;
    appearance: string;
};
const labels = [
    'Site type',
    'About the site',
    'Goals',
    'Pages',
    'Style',
    'Review',
];
const fieldClass =
    'block w-full rounded-md border bg-background p-3 text-base focus-visible:outline-2 focus-visible:outline-ring';

export function WebsiteWizard({
    siteId,
    siteName,
    requestKey,
}: {
    siteId: number;
    siteName: string;
    requestKey: string;
}) {
    const [step, setStep] = useState(0);
    const [answers, setAnswers] = useState<Answers>({
        kind: '',
        name: siteName,
        description: '',
        goal: '',
        audience: '',
        pages: '',
        tone: '',
        appearance: '',
    });
    const [brief, setBrief] = useState('');
    const [edited, setEdited] = useState(false);
    const [error, setError] = useState('');
    const [loading, setLoading] = useState(false);
    const [customPage, setCustomPage] = useState('');
    const pages = answers.pages
        .split(',')
        .map((page) => page.trim())
        .filter(Boolean);
    const commonPages = [
        'About',
        'Services',
        'Projects',
        'Portfolio',
        'Gallery',
        'Blog',
        'FAQ',
        'Contact',
    ];
    const togglePage = (page: string) => {
        if (pages.includes(page)) {
            set('pages', pages.filter((item) => item !== page).join(', '));
            setError('');
            return;
        }
        if (pages.length >= 5) {
            setError('Choose up to five pages, including Home.');
            return;
        }
        set('pages', [...pages, page].join(', '));
        setError('');
    };
    const heading = useRef<HTMLHeadingElement>(null);
    useEffect(() => {
        if (step > 0) heading.current?.focus();
    }, [step]);
    const set = (key: keyof Answers, value: string) => {
        setAnswers((current) => ({ ...current, [key]: value }));
        setEdited(false);
    };
    const next = async () => {
        if (step === 0 && !answers.kind) {
            setError('Choose the kind of website you are making.');
            return;
        }
        if (
            step === 1 &&
            (!answers.name.trim() || answers.description.trim().length < 20)
        ) {
            setError(
                'Enter a name and at least 20 characters about your website.',
            );
            return;
        }
        if (step === 3 && pages.length < 2) {
            setError('Choose at least one page in addition to Home.');
            return;
        }
        setError('');
        if (step === 4 && !edited) {
            setLoading(true);
            try {
                const cookie = document.cookie
                    .split('; ')
                    .find((entry) => entry.startsWith('XSRF-TOKEN='));
                const response = await fetch(briefRoute.url(siteId), {
                    method: 'POST',
                    headers: {
                        Accept: 'application/json',
                        'Content-Type': 'application/json',
                        'X-XSRF-TOKEN': decodeURIComponent(
                            cookie?.slice('XSRF-TOKEN='.length) ?? '',
                        ),
                    },
                    body: JSON.stringify(answers),
                });
                const result = await response.json();
                if (!response.ok)
                    throw new Error(
                        result.message ?? 'Could not prepare the brief.',
                    );
                setBrief(result.brief);
            } catch {
                setError('Could not prepare your brief. Please try again.');
                return;
            } finally {
                setLoading(false);
            }
        }
        setStep(step + 1);
    };
    const back = () => {
        setError('');
        setStep(step - 1);
    };
    const textField = (
        key: keyof Answers,
        label: string,
        hint: string,
        maxLength: number,
        multiline = false,
    ) => (
        <div className="space-y-2">
            <Label htmlFor={key}>{label}</Label>
            <p id={`${key}-hint`} className="text-sm text-muted-foreground">
                {hint}
            </p>
            {multiline ? (
                <textarea
                    id={key}
                    aria-describedby={`${key}-hint`}
                    className={`${fieldClass} min-h-28`}
                    maxLength={maxLength}
                    value={answers[key]}
                    onChange={(e) => set(key, e.target.value)}
                />
            ) : (
                <input
                    id={key}
                    aria-describedby={`${key}-hint`}
                    className={fieldClass}
                    maxLength={maxLength}
                    value={answers[key]}
                    onChange={(e) => set(key, e.target.value)}
                />
            )}
        </div>
    );
    return (
        <div className="space-y-6 rounded-xl border bg-card p-5 sm:p-7">
            <div>
                <p className="text-sm font-medium text-muted-foreground">
                    Step {step + 1} of {labels.length}
                </p>
                <h2
                    ref={heading}
                    className="mt-1 font-serif text-2xl"
                    tabIndex={-1}
                >
                    {labels[step]}
                </h2>
                <div className="mt-3 flex gap-1" aria-hidden="true">
                    {labels.map((label, index) => (
                        <span
                            key={label}
                            className={`h-1.5 flex-1 rounded-full ${index <= step ? 'bg-primary' : 'bg-muted'}`}
                        />
                    ))}
                </div>
            </div>
            {step === 0 && (
                <fieldset className="space-y-3">
                    <legend className="mb-2 text-sm text-muted-foreground">
                        What kind of website are you making?
                    </legend>
                    {[
                        ['Business', 'Promote a business or organization'],
                        ['Personal', 'Share your work, interests, or story'],
                        ['Other', 'Create something else'],
                    ].map(([value, hint]) => (
                        <label
                            key={value}
                            className="flex cursor-pointer items-start gap-3 rounded-lg border p-4 has-[:checked]:border-primary has-[:checked]:bg-primary/5"
                        >
                            <input
                                type="radio"
                                name="kind"
                                value={value}
                                checked={answers.kind === value}
                                onChange={() => {
                                    setAnswers((current) => ({
                                        ...current,
                                        kind: value,
                                        pages:
                                            current.kind === value
                                                ? current.pages
                                                : value === 'Business'
                                                  ? 'Home, Services, Contact'
                                                  : value === 'Personal'
                                                    ? 'Home, About, Projects'
                                                    : 'Home, About',
                                    }));
                                    setEdited(false);
                                    setError('');
                                }}
                                className="mt-1 accent-primary"
                            />
                            <span>
                                <strong className="block">{value}</strong>
                                <span className="text-sm text-muted-foreground">
                                    {hint}
                                </span>
                            </span>
                        </label>
                    ))}
                </fieldset>
            )}
            {step === 1 && (
                <div className="space-y-5">
                    {textField(
                        'name',
                        'Name to use on the website',
                        'A person, business, organization, or project name.',
                        120,
                    )}
                    {textField(
                        'description',
                        'Tell us about it',
                        answers.kind === 'Business'
                            ? 'Describe what you do and the services you offer. Include a service area if relevant.'
                            : 'Share the work, interests, story, or subject you want visitors to know about.',
                        1000,
                        true,
                    )}
                </div>
            )}
            {step === 2 && (
                <div className="space-y-5">
                    {textField(
                        'goal',
                        'What should this site help you do? (optional)',
                        'For example, attract inquiries, showcase projects, or share your interests.',
                        400,
                        true,
                    )}
                    {textField(
                        'audience',
                        'Who is it for? (optional)',
                        'Describe the people you want to reach.',
                        300,
                    )}
                </div>
            )}
            {step === 3 && (
                <div className="space-y-5">
                    <fieldset className="space-y-2">
                        <legend className="font-medium">
                            Which pages would you like?
                        </legend>
                        <p className="mb-3 text-sm text-muted-foreground">
                            Choose up to five pages. Home is always included.
                            You can change pages later.
                        </p>
                        <label className="flex items-center gap-3 rounded-lg border p-3">
                            <input
                                type="checkbox"
                                checked
                                disabled
                                className="accent-primary"
                            />{' '}
                            Home{' '}
                            <span className="text-sm text-muted-foreground">
                                Included
                            </span>
                        </label>
                        {commonPages.map((page) => (
                            <label
                                key={page}
                                className="flex cursor-pointer items-center gap-3 rounded-lg border p-3 has-[:checked]:border-primary has-[:checked]:bg-primary/5"
                            >
                                <input
                                    type="checkbox"
                                    checked={pages.includes(page)}
                                    onChange={() => togglePage(page)}
                                    className="accent-primary"
                                />
                                {page}
                            </label>
                        ))}
                        {pages
                            .filter(
                                (page) =>
                                    page !== 'Home' &&
                                    !commonPages.includes(page),
                            )
                            .map((page) => (
                                <label
                                    key={page}
                                    className="flex cursor-pointer items-center gap-3 rounded-lg border p-3"
                                >
                                    <input
                                        type="checkbox"
                                        checked
                                        onChange={() => togglePage(page)}
                                        className="accent-primary"
                                    />
                                    {page}
                                </label>
                            ))}
                    </fieldset>
                    <div className="space-y-2">
                        <Label htmlFor="custom-page">Add a custom page</Label>
                        <div className="flex gap-2">
                            <input
                                id="custom-page"
                                className={fieldClass}
                                maxLength={60}
                                value={customPage}
                                onChange={(event) =>
                                    setCustomPage(event.target.value)
                                }
                                placeholder="For example, Events"
                            />
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() => {
                                    const value = customPage.trim();
                                    if (!value || value.includes(',')) {
                                        setError(
                                            'Enter a page name without commas.',
                                        );
                                        return;
                                    }
                                    if (
                                        pages.some(
                                            (page) =>
                                                page.toLowerCase() ===
                                                value.toLowerCase(),
                                        )
                                    ) {
                                        setError(
                                            'That page is already selected.',
                                        );
                                        return;
                                    }
                                    if (pages.length >= 5) {
                                        setError(
                                            'Choose up to five pages, including Home.',
                                        );
                                        return;
                                    }
                                    togglePage(value);
                                    setCustomPage('');
                                }}
                            >
                                Add
                            </Button>
                        </div>
                    </div>
                    <p className="text-sm text-muted-foreground">
                        {pages.length} of 5 pages selected.
                    </p>
                </div>
            )}
            {step === 4 && (
                <div className="space-y-5">
                    <div className="space-y-2">
                        <Label htmlFor="tone">Voice (optional)</Label>
                        <select
                            id="tone"
                            className={fieldClass}
                            value={answers.tone}
                            onChange={(e) => set('tone', e.target.value)}
                        >
                            <option value="">No preference</option>
                            <option>Friendly</option>
                            <option>Professional</option>
                            <option>Creative</option>
                            <option>Warm and conversational</option>
                            <option>Clear and direct</option>
                        </select>
                    </div>
                    {textField(
                        'appearance',
                        'Style or other details (optional)',
                        'Share preferred colors or anything else to include. You can add your own images later.',
                        600,
                        true,
                    )}
                </div>
            )}
            {step === 5 && (
                <Form {...store.form(siteId)} className="space-y-4">
                    {({ errors, processing }) => (
                        <>
                            <input
                                type="hidden"
                                name="request_key"
                                value={requestKey}
                            />
                            <Label htmlFor="brief">
                                Review and edit your website brief
                            </Label>
                            <p
                                id="brief-hint"
                                className="text-sm text-muted-foreground"
                            >
                                Your brief and website name are sent to OpenAI.
                                Review them before generating; the proposal
                                stays private until you publish.
                            </p>
                            <p className="text-sm text-muted-foreground">
                                Changing earlier answers rebuilds this brief and
                                removes edits made here.
                            </p>
                            <textarea
                                id="brief"
                                name="brief"
                                aria-describedby="brief-hint"
                                className={`${fieldClass} min-h-64`}
                                minLength={20}
                                maxLength={4000}
                                required
                                value={brief}
                                onChange={(e) => {
                                    setBrief(e.target.value);
                                    setEdited(true);
                                }}
                            />
                            <InputError message={errors.brief} />
                            <div className="flex flex-wrap gap-3">
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={back}
                                >
                                    Back
                                </Button>
                                <Button disabled={processing}>
                                    {processing
                                        ? 'Submitting…'
                                        : 'Generate proposal'}
                                </Button>
                            </div>
                        </>
                    )}
                </Form>
            )}
            {error && (
                <p role="alert" className="text-sm text-destructive">
                    {error}
                </p>
            )}
            {step < 5 && (
                <div className="flex flex-wrap gap-3">
                    {step > 0 && (
                        <Button type="button" variant="outline" onClick={back}>
                            Back
                        </Button>
                    )}
                    <Button type="button" disabled={loading} onClick={next}>
                        {loading ? 'Preparing…' : 'Continue'}
                    </Button>
                </div>
            )}
        </div>
    );
}
