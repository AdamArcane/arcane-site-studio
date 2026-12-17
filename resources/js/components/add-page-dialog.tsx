import { Form } from '@inertiajs/react';
import {
    FilePlus2,
    LayoutTemplate,
    LoaderCircle,
    Plus,
    Sparkles,
} from 'lucide-react';
import { useEffect, useId, useRef, useState } from 'react';
import type { ReactNode } from 'react';
import { AiAllowance } from '@/components/ai-allowance';
import type { Allowance } from '@/components/ai-allowance';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { store } from '@/routes/pages';
import { store as generate } from '@/routes/page-generations';

export type PageGenerationOptions = {
    available: boolean;
    hasBrief: boolean;
    suspended: boolean;
    allowance: Allowance;
    requestKey: string;
    stockPhotos: boolean;
};

type Start = 'template' | 'ai' | 'blank';

const starts: {
    value: Start;
    label: string;
    description: string;
    icon: typeof Plus;
}[] = [
    {
        value: 'template',
        label: 'Use a template',
        description: 'Start from a ready-made page layout.',
        icon: LayoutTemplate,
    },
    {
        value: 'ai',
        label: 'Generate with AI',
        description: 'Write a first draft from your website details.',
        icon: Sparkles,
    },
    {
        value: 'blank',
        label: 'Start from scratch',
        description: 'Open an empty page in the editor.',
        icon: FilePlus2,
    },
];

function suggestedPath(title: string) {
    return title
        .normalize('NFKD')
        .toLowerCase()
        .replace(/\p{Mark}/gu, '')
        .replace(/[^a-z0-9]+/g, '-')
        .replace(/^-/, '')
        .slice(0, 120)
        .replace(/-$/, '');
}

function generationBlock(options: PageGenerationOptions): ReactNode {
    if (options.suspended) {
        return 'This website is suspended, so AI generation is unavailable.';
    }

    if (!options.available) {
        return 'AI generation is unavailable until an OpenAI API key is configured.';
    }

    if (options.allowance?.remaining === 0) {
        return 'No AI page generations are left.';
    }

    return null;
}

export function AddPageDialog({
    siteId,
    generation,
    templates,
}: {
    siteId: number;
    generation: PageGenerationOptions;
    templates: { id: string; label: string; description: string }[];
}) {
    const [start, setStart] = useState<Start>('template');
    const [title, setTitle] = useState('');
    const [selectedTemplate, setSelectedTemplate] = useState('');
    const [customPath, setCustomPath] = useState<string | null>(null);
    const [moreBelow, setMoreBelow] = useState(false);
    const scrollArea = useRef<HTMLDivElement>(null);
    const scrollContent = useRef<HTMLDivElement>(null);
    const [open, setOpen] = useState(false);
    const id = useId();
    const path =
        customPath ?? (suggestedPath(title) || (title.trim() ? 'page' : ''));
    const block = start === 'ai' ? generationBlock(generation) : null;
    const ai = start === 'ai';
    const template = start === 'template';

    function updateScrollHint() {
        const area = scrollArea.current;
        if (area) {
            setMoreBelow(
                area.scrollHeight - area.clientHeight - area.scrollTop > 2,
            );
        }
    }

    useEffect(() => {
        if (!open || !scrollArea.current || !scrollContent.current) return;
        const observer = new ResizeObserver(updateScrollHint);
        observer.observe(scrollArea.current);
        observer.observe(scrollContent.current);
        updateScrollHint();
        return () => observer.disconnect();
    }, [open, start]);

    return (
        <Dialog
            onOpenChange={(open) => {
                setOpen(open);
                if (open) {
                    setStart('template');
                    setTitle('');
                    setSelectedTemplate('');
                    setCustomPath(null);
                }
            }}
        >
            <DialogTrigger asChild>
                <Button>
                    <Plus aria-hidden="true" /> Add page
                </Button>
            </DialogTrigger>
            <DialogContent className="flex max-h-[92dvh] flex-col overflow-hidden sm:max-w-xl">
                <DialogHeader>
                    <DialogTitle>Add page</DialogTitle>
                    <DialogDescription>
                        Every new page is a private draft that opens in the page
                        editor.
                    </DialogDescription>
                </DialogHeader>
                <Form
                    {...(ai ? generate.form(siteId) : store.form(siteId))}
                    errorBag="createPage"
                    className="flex min-h-0 flex-1 flex-col"
                >
                    {({ errors, processing, clearErrors }) => (
                        <>
                            <div
                                ref={scrollArea}
                                onScroll={updateScrollHint}
                                className="min-h-0 overflow-y-auto overscroll-contain pr-1"
                            >
                                <div
                                    ref={scrollContent}
                                    className="space-y-5 pb-4"
                                >
                                    <fieldset className="grid gap-2">
                                        <legend className="mb-2 text-sm font-medium">
                                            How do you want to start?
                                        </legend>
                                        <div className="grid gap-2 sm:grid-cols-3">
                                            {starts.map((option) => {
                                                return (
                                                    <label
                                                        key={option.value}
                                                        className="relative grid cursor-pointer grid-cols-[auto_1fr] gap-x-3 gap-y-0.5 rounded-lg border bg-card p-3 text-sm transition-colors hover:bg-accent/50 has-checked:border-primary has-checked:bg-primary/5 has-checked:ring-1 has-checked:ring-primary has-focus-visible:ring-[3px] has-focus-visible:ring-ring/50 sm:flex sm:min-h-24 sm:flex-col sm:gap-1.5"
                                                    >
                                                        <input
                                                            type="radio"
                                                            name={`${id}-start`}
                                                            value={option.value}
                                                            checked={
                                                                start ===
                                                                option.value
                                                            }
                                                            onChange={() => {
                                                                setStart(
                                                                    option.value,
                                                                );
                                                                clearErrors();
                                                            }}
                                                            className="sr-only"
                                                        />
                                                        <span className="row-span-2 flex items-start justify-between gap-2">
                                                            <option.icon
                                                                aria-hidden="true"
                                                                className="size-[18px] text-primary"
                                                            />
                                                        </span>
                                                        <span className="font-medium">
                                                            {option.label}
                                                        </span>
                                                        <span className="text-xs text-muted-foreground">
                                                            {option.description}
                                                        </span>
                                                    </label>
                                                );
                                            })}
                                        </div>
                                    </fieldset>

                                    {template && (
                                        <fieldset className="grid gap-2">
                                            <legend className="mb-2 text-sm font-medium">
                                                Choose a page template
                                            </legend>
                                            <div className="grid grid-cols-2 gap-2">
                                                {templates.map((entry) => (
                                                    <label
                                                        key={entry.id}
                                                        className="cursor-pointer rounded-lg border p-3 text-sm hover:bg-accent/50 has-checked:border-primary has-checked:bg-primary/5 has-checked:ring-1 has-checked:ring-primary has-focus-visible:ring-[3px] has-focus-visible:ring-ring/50"
                                                    >
                                                        <input
                                                            type="radio"
                                                            name="template"
                                                            value={entry.id}
                                                            checked={
                                                                selectedTemplate ===
                                                                entry.id
                                                            }
                                                            required
                                                            onChange={() => {
                                                                setSelectedTemplate(
                                                                    entry.id,
                                                                );
                                                                clearErrors(
                                                                    'template',
                                                                );
                                                                if (
                                                                    !title ||
                                                                    templates.some(
                                                                        (
                                                                            item,
                                                                        ) =>
                                                                            item.label ===
                                                                            title,
                                                                    )
                                                                ) {
                                                                    setTitle(
                                                                        entry.label,
                                                                    );
                                                                }
                                                            }}
                                                            className="sr-only"
                                                        />
                                                        <span className="block font-medium">
                                                            {entry.label}
                                                        </span>
                                                        <span className="mt-1 block text-xs text-muted-foreground">
                                                            {entry.description}
                                                        </span>
                                                    </label>
                                                ))}
                                            </div>
                                            <p className="text-xs text-muted-foreground">
                                                Replace the guidance copy with
                                                your own details in the editor.
                                            </p>
                                            <InputError
                                                message={errors.template}
                                            />
                                        </fieldset>
                                    )}
                                    {
                                        <>
                                            <div className="grid gap-2">
                                                <Label htmlFor="new-title">
                                                    Page title
                                                </Label>
                                                <Input
                                                    id="new-title"
                                                    name="title"
                                                    placeholder="About us"
                                                    value={title}
                                                    onChange={(event) => {
                                                        setTitle(
                                                            event.target.value,
                                                        );
                                                        clearErrors('title');
                                                        if (
                                                            customPath === null
                                                        ) {
                                                            clearErrors('slug');
                                                        }
                                                    }}
                                                    maxLength={120}
                                                    required
                                                    aria-invalid={Boolean(
                                                        errors.title,
                                                    )}
                                                    aria-describedby={
                                                        errors.title
                                                            ? 'new-title-error'
                                                            : undefined
                                                    }
                                                />
                                                <InputError
                                                    id="new-title-error"
                                                    message={errors.title}
                                                />
                                            </div>
                                            <div className="grid gap-2">
                                                <Label htmlFor="new-path">
                                                    Page URL path
                                                </Label>
                                                <div className="flex items-center gap-2">
                                                    <span
                                                        aria-hidden="true"
                                                        className="text-muted-foreground"
                                                    >
                                                        /
                                                    </span>
                                                    <Input
                                                        id="new-path"
                                                        name="slug"
                                                        value={path}
                                                        onChange={(event) => {
                                                            setCustomPath(
                                                                event.target
                                                                    .value,
                                                            );
                                                            clearErrors('slug');
                                                        }}
                                                        pattern="[a-z0-9]+(-[a-z0-9]+)*"
                                                        title="Use lowercase letters, numbers, and hyphens."
                                                        maxLength={120}
                                                        required
                                                        aria-invalid={Boolean(
                                                            errors.slug,
                                                        )}
                                                        aria-describedby="new-path-help"
                                                    />
                                                </div>
                                                <div
                                                    id="new-path-help"
                                                    aria-live="polite"
                                                >
                                                    {errors.slug ? (
                                                        <InputError
                                                            message={
                                                                errors.slug
                                                            }
                                                        />
                                                    ) : (
                                                        <p className="text-sm text-muted-foreground">
                                                            Suggested from the
                                                            title. You can
                                                            change it.
                                                        </p>
                                                    )}
                                                </div>
                                            </div>
                                        </>
                                    }

                                    {ai && (
                                        <div className="grid gap-2">
                                            <input
                                                type="hidden"
                                                name="request_key"
                                                value={generation.requestKey}
                                            />
                                            {!generation.hasBrief && (
                                                <div className="mb-3 grid gap-2">
                                                    <Label htmlFor="new-description">
                                                        What is this website
                                                        about?
                                                    </Label>
                                                    <textarea
                                                        id="new-description"
                                                        name="description"
                                                        rows={4}
                                                        required
                                                        minLength={20}
                                                        maxLength={4000}
                                                        placeholder="We are a walking group in Leeds that explores local trails at weekends."
                                                        className="min-h-24 w-full rounded-md border border-input bg-transparent px-3 py-2 text-base shadow-xs outline-none placeholder:text-muted-foreground focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 aria-invalid:border-destructive md:text-sm"
                                                        aria-invalid={Boolean(
                                                            errors.description,
                                                        )}
                                                    />
                                                    <p className="text-xs text-muted-foreground">
                                                        Saved to your website
                                                        settings for next time.
                                                    </p>
                                                    <InputError
                                                        message={
                                                            errors.description
                                                        }
                                                    />
                                                </div>
                                            )}
                                            <Label htmlFor="new-instruction">
                                                What should this page cover?{' '}
                                                <span className="font-normal text-muted-foreground">
                                                    (optional)
                                                </span>
                                            </Label>
                                            <textarea
                                                id="new-instruction"
                                                name="instruction"
                                                rows={3}
                                                maxLength={1000}
                                                placeholder="Our story, the team, and how we got started"
                                                className="min-h-20 w-full rounded-md border border-input bg-transparent px-3 py-2 text-base shadow-xs outline-none placeholder:text-muted-foreground focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 aria-invalid:border-destructive md:text-sm"
                                                aria-invalid={Boolean(
                                                    errors.instruction,
                                                )}
                                            />
                                            <InputError
                                                message={errors.instruction}
                                            />
                                            <div
                                                className="space-y-1"
                                                aria-live="polite"
                                            >
                                                {(block ||
                                                    errors.generation) && (
                                                    <p
                                                        role="alert"
                                                        className="text-sm text-destructive"
                                                    >
                                                        {errors.generation ??
                                                            block}
                                                    </p>
                                                )}
                                                <AiAllowance
                                                    allowance={
                                                        generation.allowance
                                                    }
                                                    unit="AI page generation"
                                                />
                                                <p className="text-xs text-muted-foreground">
                                                    Your website name, details,
                                                    and these notes are sent to
                                                    OpenAI. The result is a
                                                    private draft you can edit
                                                    before publishing.
                                                    {generation.stockPhotos &&
                                                        ' Pictures come from Pexels, which receives a short search phrase for each. Check they suit your page.'}
                                                </p>
                                            </div>
                                        </div>
                                    )}
                                </div>
                            </div>
                            <div className="shrink-0 border-t pt-3">
                                {moreBelow && (
                                    <p
                                        className="mb-2 text-center text-xs text-muted-foreground"
                                        aria-hidden="true"
                                    >
                                        Scroll down for more ↓
                                    </p>
                                )}
                                <DialogFooter className="flex-row justify-end">
                                    <DialogClose asChild>
                                        <Button
                                            type="button"
                                            variant="outline"
                                            disabled={processing}
                                        >
                                            Cancel
                                        </Button>
                                    </DialogClose>
                                    <Button
                                        type="submit"
                                        disabled={
                                            processing ||
                                            (template && !selectedTemplate) ||
                                            (ai && block !== null)
                                        }
                                    >
                                        {processing ? (
                                            <LoaderCircle
                                                aria-hidden="true"
                                                className="motion-safe:animate-spin"
                                            />
                                        ) : (
                                            ai && (
                                                <Sparkles aria-hidden="true" />
                                            )
                                        )}
                                        {processing
                                            ? ai
                                                ? 'Starting…'
                                                : 'Creating page…'
                                            : ai
                                              ? 'Generate page'
                                              : 'Create page'}
                                    </Button>
                                </DialogFooter>
                            </div>
                        </>
                    )}
                </Form>
            </DialogContent>
        </Dialog>
    );
}
