import { Link } from '@inertiajs/react';
import { createUsePuck } from '@puckeditor/core';
import {
    BriefcaseBusiness,
    PencilLine,
    Scissors,
    Smile,
    Sparkles,
    SpellCheck,
    TextQuote,
} from 'lucide-react';
import { createContext, useContext, useEffect, useRef, useState } from 'react';
import type { Allowance } from '@/components/ai-allowance';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { store } from '@/routes/field-rewrites';
import { rewriteKey } from './rewrite-fields';

export type Rewriting = { allowance: Allowance };

/** Absent where suggestions are unavailable, which hides the control. */
export const RewriteContext = createContext<{
    page: { site: number; page: number };
    allowance: Allowance;
    setAllowance: (allowance: Allowance) => void;
    onNavigate: () => boolean;
} | null>(null);

const useFieldPuck = createUsePuck();

const actions = [
    ['shorten', 'Shorten', Scissors],
    ['lengthen', 'Make longer', TextQuote],
    ['fix', 'Fix spelling and grammar', SpellCheck],
    ['friendlier', 'Friendlier', Smile],
    ['professional', 'More professional', BriefcaseBusiness],
    ['custom', 'Your own instruction…', PencilLine],
] as const;

type Action = (typeof actions)[number][0];

export function FieldRewrite({
    name,
    value,
    readOnly,
    onChange,
}: {
    name?: string;
    value: unknown;
    readOnly?: boolean;
    onChange: (value: string) => void;
}) {
    const context = useContext(RewriteContext);
    const type = useFieldPuck((state) => state.selectedItem?.type);
    const id = useFieldPuck((state) => state.selectedItem?.props.id);
    const field = type && name ? rewriteKey(type, name) : null;

    if (!context || !type || !field || readOnly) {
        return null;
    }

    return (
        <Suggestions
            key={`${id}:${name}`}
            context={context}
            type={type}
            field={field}
            value={typeof value === 'string' ? value : ''}
            onChange={onChange}
        />
    );
}

function Suggestions({
    context,
    type,
    field,
    value,
    onChange,
}: {
    context: NonNullable<React.ContextType<typeof RewriteContext>>;
    type: string;
    field: string;
    value: string;
    onChange: (value: string) => void;
}) {
    const [open, setOpen] = useState(false);
    const [custom, setCustom] = useState(false);
    const [instruction, setInstruction] = useState('');
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState('');
    const [result, setResult] = useState<{
        source: string;
        text: string;
        action: Action;
    } | null>(null);
    const request = useRef<AbortController | null>(null);
    const toggle = useRef<HTMLButtonElement>(null);
    const instructionBox = useRef<HTMLInputElement>(null);
    // A suggestion for text that has since changed no longer applies.
    const suggestion = result?.source === value ? result : null;
    // The server allows only attribute-free formatting tags in this field.
    const formatted = field === 'bodyHtml';
    const empty = !(formatted ? value.replace(/<[^>]*>/g, '') : value).trim();
    const spent = context.allowance?.remaining === 0;

    useEffect(() => () => request.current?.abort(), []);

    function close() {
        request.current?.abort();
        setOpen(false);
        setCustom(false);
        setBusy(false);
        setError('');
        setResult(null);
        toggle.current?.focus();
    }

    function choose(action: Action) {
        setOpen(true);
        setCustom(action === 'custom');
        setError('');
        setResult(null);
        if (action !== 'custom' && !empty && !spent) {
            void suggest(action);
        }
    }

    async function suggest(action: Action) {
        if (busy) {
            return;
        }
        const controller = new AbortController();
        request.current = controller;
        setBusy(true);
        setError('');
        setResult(null);

        const cookie = document.cookie
            .split('; ')
            .find((entry) => entry.startsWith('XSRF-TOKEN='));

        try {
            const response = await fetch(store.url(context.page), {
                method: 'POST',
                signal: controller.signal,
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-XSRF-TOKEN': decodeURIComponent(
                        cookie?.slice('XSRF-TOKEN='.length) ?? '',
                    ),
                },
                body: JSON.stringify({
                    block_type: type,
                    field,
                    text: value,
                    action,
                    instruction: action === 'custom' ? instruction : null,
                }),
            });
            const body = await response.json();
            if (!response.ok) {
                setError(
                    response.status === 429
                        ? 'That is a lot of requests. Wait a minute and try again.'
                        : (body.message ?? 'Could not get a suggestion.'),
                );
                return;
            }
            context.setAllowance(body.allowance);
            setResult({ source: value, text: body.suggestion, action });
        } catch {
            if (!controller.signal.aborted) {
                setError('Could not get a suggestion. Try again.');
            }
        } finally {
            if (request.current === controller) {
                setBusy(false);
            }
        }
    }

    return (
        <div
            className="min-w-0 text-sm"
            onKeyDown={(event) => {
                // Escape in the option list closes only the list.
                if (
                    open &&
                    event.key === 'Escape' &&
                    event.currentTarget.contains(event.target as Node)
                ) {
                    event.stopPropagation();
                    close();
                }
            }}
        >
            {/* Not a select: that closes when the keyboard does. */}
            <DropdownMenu>
                {/* Sits at the end of the field's label, above its box. */}
                <DropdownMenuTrigger asChild>
                    <Button
                        ref={toggle}
                        type="button"
                        variant="ghost"
                        size="icon"
                        className="absolute -top-1.5 right-0 size-8"
                        disabled={busy}
                        aria-label="Improve with AI"
                        title="Improve with AI"
                    >
                        <Sparkles size={16} aria-hidden="true" />
                    </Button>
                </DropdownMenuTrigger>
                <DropdownMenuContent
                    align="end"
                    // The instruction box takes focus instead of the icon.
                    onCloseAutoFocus={(event) => {
                        if (instructionBox.current) {
                            event.preventDefault();
                            instructionBox.current.focus();
                        }
                    }}
                >
                    {actions.map(([action, label, Icon]) => (
                        <DropdownMenuItem
                            key={action}
                            onSelect={() => choose(action)}
                        >
                            <Icon aria-hidden="true" />
                            {label}
                        </DropdownMenuItem>
                    ))}
                </DropdownMenuContent>
            </DropdownMenu>
            {open && (
                <div className="editor-suggestion mb-3 grid min-w-0 grid-cols-1 gap-2 rounded-md border p-2">
                    {empty && <p role="status">Write something first.</p>}
                    {custom && !empty && (
                        <div className="flex gap-1">
                            <input
                                ref={instructionBox}
                                value={instruction}
                                maxLength={300}
                                aria-label="Your own instruction"
                                placeholder="Say what to change"
                                className="min-w-0 flex-1 rounded-md border bg-background px-2 text-base md:text-sm"
                                onChange={(event) =>
                                    setInstruction(event.target.value)
                                }
                                onKeyDown={(event) => {
                                    if (
                                        event.key === 'Enter' &&
                                        instruction.trim() &&
                                        !spent
                                    ) {
                                        event.preventDefault();
                                        void suggest('custom');
                                    }
                                }}
                            />
                            <Button
                                type="button"
                                size="sm"
                                disabled={busy || spent || !instruction.trim()}
                                onClick={() => void suggest('custom')}
                            >
                                Suggest
                            </Button>
                        </div>
                    )}
                    <div
                        aria-live="polite"
                        className="grid min-w-0 grid-cols-1 gap-2"
                    >
                        {busy && (
                            <p className="text-muted-foreground">
                                Writing a suggestion…
                            </p>
                        )}
                        {error && <p className="text-destructive">{error}</p>}
                        {suggestion && (
                            <>
                                {formatted ? (
                                    <div
                                        className="space-y-2 rounded-md bg-muted p-2 wrap-anywhere [&_ol]:list-decimal [&_ol]:pl-5 [&_ul]:list-disc [&_ul]:pl-5"
                                        dangerouslySetInnerHTML={{
                                            __html: suggestion.text,
                                        }}
                                    />
                                ) : (
                                    <p className="rounded-md bg-muted p-2 wrap-anywhere whitespace-pre-wrap">
                                        {suggestion.text}
                                    </p>
                                )}
                                <div className="flex flex-wrap gap-1">
                                    <Button
                                        type="button"
                                        size="sm"
                                        onClick={() => {
                                            onChange(suggestion.text);
                                            close();
                                        }}
                                    >
                                        Use
                                    </Button>
                                    <Button
                                        type="button"
                                        variant="outline"
                                        size="sm"
                                        disabled={busy || spent}
                                        onClick={() =>
                                            void suggest(suggestion.action)
                                        }
                                    >
                                        Try again
                                    </Button>
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        size="sm"
                                        onClick={close}
                                    >
                                        Discard
                                    </Button>
                                </div>
                            </>
                        )}
                    </div>
                    {spent && (
                        <p className="text-muted-foreground">
                            No AI text suggestions are left.{' '}
                            <Link
                                href="/settings/billing"
                                onBefore={context.onNavigate}
                                className="underline"
                            >
                                See your plan
                            </Link>
                        </p>
                    )}
                    {!suggestion && (
                        <Button
                            type="button"
                            variant="ghost"
                            size="sm"
                            className="w-fit"
                            onClick={close}
                        >
                            Close
                        </Button>
                    )}
                </div>
            )}
        </div>
    );
}
