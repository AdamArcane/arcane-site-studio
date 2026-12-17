import { Link } from '@inertiajs/react';
import { useGetPuck } from '@puckeditor/core';
import { ArrowUp, Undo2, X } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import type { FormEvent, KeyboardEvent } from 'react';
import type { Allowance } from '@/components/ai-allowance';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { index, store, update } from '@/routes/assistant';
import { mergeBlocks } from './assistant-merge';
import type { Change } from './assistant-merge';
import type { BuilderDocument } from './components';
import { sendJson } from './send-json';
import { useSiteMedia } from './site-media';
import { prepareTextBodies, saveTextBodies } from './text-body';
import type { SiteImage } from './theme';

export type AssistantPage = { site: number; page: number };

/** How the panel reaches the draft that the editor owns. */
export type AssistantDraft = {
    /** Saves pending edits and returns the draft version, or null on failure. */
    save: () => Promise<number | null>;
    /** Records a document just put in the editor and saves it. */
    commit: (
        document: BuilderDocument,
        restorePoint: boolean,
    ) => Promise<boolean>;
};

type Outcome = { changes: string[]; skipped: string[]; undone: boolean };

type Message = {
    id: number;
    message: string;
    reply: string | null;
    status: 'queued' | 'generating' | 'ready' | 'failed';
    pageTitle: string | null;
    onThisPage: boolean;
    createdAt: string;
    applied: boolean;
    outcome: Outcome | null;
    change: {
        base: BuilderDocument;
        result: BuilderDocument;
        images: SiteImage[];
    } | null;
};

type Conversation = {
    available: boolean;
    requestKey: string;
    allowance: Allowance;
    editAllowance: Allowance;
    messages: Message[];
};

/** A change older than this waits for the owner to ask for it. */
const AUTO_APPLY_MS = 60 * 60 * 1000;

const examples = [
    'How do I publish this page?',
    'Make the headline shorter and friendlier.',
    'Add a call to action at the end.',
];

const verbs: Record<Change['kind'], string> = {
    added: 'Added',
    updated: 'Updated',
    removed: 'Removed',
    moved: 'Moved',
};

const normalize = (document: BuilderDocument) =>
    saveTextBodies(prepareTextBodies(document));

export function AssistantPanel({
    page,
    active,
    panel,
    onClose,
    draft,
    selectedBlock,
    onViewBlock,
    onNavigate,
}: {
    page: AssistantPage;
    active: boolean;
    /** Which small-screen panel is open; a hidden log cannot be scrolled. */
    panel: string;
    onClose: () => void;
    draft: AssistantDraft;
    selectedBlock: { id: string; label: string } | null;
    onViewBlock: (id: string) => void;
    onNavigate: () => boolean;
}) {
    const getPuck = useGetPuck();
    const url = index.url(page);
    const [conversation, setConversation] = useState<Conversation | null>(null);
    const [loadFailed, setLoadFailed] = useState(false);
    const [refresh, setRefresh] = useState(0);
    const [text, setText] = useState('');
    const [sending, setSending] = useState(false);
    const [error, setError] = useState('');
    const [applyError, setApplyError] = useState('');
    const media = useSiteMedia();
    // Snapshots for Undo and View, kept while this editor is open.
    const [applied, setApplied] = useState<
        Record<
            number,
            {
                before: BuilderDocument;
                after: BuilderDocument;
                first: string | null;
            }
        >
    >({});
    const handled = useRef(new Set<number>());
    const log = useRef<HTMLDivElement>(null);

    useEffect(() => {
        const controller = new AbortController();
        let timer: ReturnType<typeof setTimeout>;
        async function load() {
            try {
                const response = await fetch(url, {
                    headers: { Accept: 'application/json' },
                    signal: controller.signal,
                });
                if (!response.ok) {
                    throw new Error('Could not load the conversation');
                }
                const next: Conversation = await response.json();
                if (controller.signal.aborted) {
                    return;
                }
                setConversation(next);
                setLoadFailed(false);
                if (next.messages.some(isWorking)) {
                    timer = setTimeout(load, 2000);
                }
            } catch {
                if (!controller.signal.aborted) {
                    setLoadFailed(true);
                }
            }
        }

        void load();
        return () => {
            controller.abort();
            clearTimeout(timer);
        };
    }, [url, refresh]);

    function labelOf(change: Change) {
        const label =
            getPuck().config.components[change.type]?.label ?? change.type;

        return `${verbs[change.kind]} ${label}`;
    }

    /** Puts blocks in the editor as one undoable step and saves them. */
    async function write(content: BuilderDocument['content']) {
        const { appState, dispatch } = getPuck();
        const next = prepareTextBodies({
            ...(appState.data as BuilderDocument),
            content,
        });
        dispatch({ type: 'setData', data: next, recordHistory: true });

        return draft.commit(next, true);
    }

    async function record(id: number, outcome: Outcome) {
        const result = await sendJson<{ message: Message }>(
            update.url({ ...page, assistantMessage: id }),
            'PATCH',
            outcome,
        );
        setConversation(
            (previous) =>
                previous && {
                    ...previous,
                    messages: previous.messages.map((message) =>
                        message.id === id ? result.message : message,
                    ),
                },
        );
    }

    async function apply({ id, change }: Message) {
        if (!change) {
            return;
        }
        handled.current.add(id);
        setApplyError('');
        try {
            if ((await draft.save()) === null) {
                throw new Error('Save failed');
            }
            change.images.forEach((image) => media?.addImage(image));
            const current = normalize(
                getPuck().appState.data as BuilderDocument,
            );
            const merged = mergeBlocks(
                normalize(change.base).content,
                normalize(change.result).content,
                current.content,
            );
            if (merged.changes.length && !(await write(merged.content))) {
                throw new Error('Save failed');
            }
            setApplied((previous) => ({
                ...previous,
                [id]: {
                    before: current,
                    after: { ...current, content: merged.content },
                    first:
                        merged.changes.find(({ kind }) => kind !== 'removed')
                            ?.id ?? null,
                },
            }));
            await record(id, {
                changes: merged.changes.map(labelOf),
                skipped: merged.skipped.map(labelOf),
                undone: false,
            });
        } catch {
            handled.current.delete(id);
            setApplyError(
                'The change could not be saved. Check your connection and try again.',
            );
        }
    }

    async function undo(message: Message) {
        const snapshot = applied[message.id];
        if (!snapshot || !message.outcome) {
            return;
        }
        setApplyError('');
        const merged = mergeBlocks(
            snapshot.after.content,
            snapshot.before.content,
            normalize(getPuck().appState.data as BuilderDocument).content,
        );
        try {
            if (merged.changes.length && !(await write(merged.content))) {
                throw new Error('Save failed');
            }
            await record(message.id, {
                ...message.outcome,
                skipped: merged.skipped.map(labelOf),
                undone: true,
            });
        } catch {
            setApplyError(
                'Undo could not be saved. Check your connection and try again.',
            );
        }
    }

    const messages = conversation?.messages ?? [];
    const waiting = messages.find(
        (message) =>
            message.change &&
            Date.now() - Date.parse(message.createdAt) < AUTO_APPLY_MS,
    );

    useEffect(() => {
        if (waiting && !handled.current.has(waiting.id)) {
            void apply(waiting);
        }
    });

    const last = messages.at(-1);
    useEffect(() => {
        if (active && log.current) {
            log.current.scrollTop = log.current.scrollHeight;
        }
    }, [active, panel, last?.id, last?.status, last?.applied]);

    const busy = sending || messages.some(isWorking);
    const blocked =
        busy || !conversation || conversation.allowance?.remaining === 0;

    async function send(event?: FormEvent) {
        event?.preventDefault();
        if (blocked || !text.trim()) {
            return;
        }
        setSending(true);
        setError('');
        try {
            const version = await draft.save();
            if (version === null) {
                setError('Save the draft first, then send your message.');
                return;
            }
            const result = await sendJson<{ message: Message }>(
                store.url(page),
                'POST',
                {
                    message: text.trim(),
                    version,
                    request_key: conversation.requestKey,
                    block_id: selectedBlock?.id ?? null,
                },
            );
            setText('');
            setConversation({
                ...conversation,
                messages: [...conversation.messages, result.message],
            });
            setRefresh((count) => count + 1);
        } catch (exception) {
            setError(
                exception instanceof Error
                    ? exception.message
                    : 'Could not send your message. Try again.',
            );
        } finally {
            setSending(false);
        }
    }

    function sendOnEnter(event: KeyboardEvent<HTMLTextAreaElement>) {
        if (
            event.key === 'Enter' &&
            !event.shiftKey &&
            !event.nativeEvent.isComposing
        ) {
            event.preventDefault();
            void send();
        }
    }

    return (
        <div hidden={!active} className="editor-assistant">
            <div className="editor-panel-header editor-inspector-header editor-assistant-header">
                <h2>Assistant</h2>
                <Button
                    type="button"
                    size="sm"
                    variant="outline"
                    className="editor-inspector-close"
                    aria-label="Close assistant"
                    onClick={onClose}
                >
                    <X aria-hidden="true" />
                    Close
                </Button>
            </div>
            <div
                ref={log}
                className="editor-assistant-log"
                role="log"
                aria-label="Conversation"
                tabIndex={0}
            >
                {loadFailed && (
                    <div className="space-y-2">
                        <p role="alert">Could not load the conversation.</p>
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            onClick={() => setRefresh((count) => count + 1)}
                        >
                            Retry
                        </Button>
                    </div>
                )}
                {!conversation && !loadFailed && (
                    <p role="status" className="text-muted-foreground">
                        Loading the conversation…
                    </p>
                )}
                {conversation && !messages.length && (
                    <div className="space-y-3">
                        <p>
                            Ask how something works, or ask for a change to this
                            page. Changes appear in the editor, and you can undo
                            them.
                            {media?.stockImages &&
                                ' Photos it adds are stock photos from Pexels.'}
                        </p>
                        {conversation.available && (
                            <ul className="space-y-2">
                                {examples.map((example) => (
                                    <li key={example}>
                                        <button
                                            type="button"
                                            className="editor-assistant-example"
                                            onClick={() => setText(example)}
                                        >
                                            {example}
                                        </button>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </div>
                )}
                {messages.map((message) => (
                    <div key={message.id} className="space-y-2">
                        {!message.onThisPage && (
                            <p className="text-xs text-muted-foreground">
                                On {message.pageTitle ?? 'an archived page'}
                            </p>
                        )}
                        <p className="editor-assistant-mine">
                            <span className="sr-only">You: </span>
                            {message.message}
                        </p>
                        {isWorking(message) && (
                            <p className="flex items-center gap-2 text-muted-foreground">
                                <Spinner /> Working on it…
                            </p>
                        )}
                        {message.status === 'failed' && (
                            <div className="space-y-1">
                                <p className="text-destructive">
                                    I couldn’t finish that. Nothing changed.
                                </p>
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    onClick={() => setText(message.message)}
                                >
                                    Edit and resend
                                </Button>
                            </div>
                        )}
                        {message.reply && (
                            <p className="wrap-anywhere whitespace-pre-line">
                                <span className="sr-only">Assistant: </span>
                                {message.reply}
                            </p>
                        )}
                        {message.change && (
                            <Button
                                type="button"
                                size="sm"
                                variant="outline"
                                onClick={() => void apply(message)}
                            >
                                Apply change
                            </Button>
                        )}
                        {message.outcome && (
                            <div className="editor-assistant-changes">
                                <p className="font-medium">
                                    {message.outcome.undone
                                        ? 'Undone'
                                        : message.outcome.changes.length
                                          ? 'Changed in your draft'
                                          : 'Nothing changed'}
                                </p>
                                {!message.outcome.undone && (
                                    <ul>
                                        {message.outcome.changes.map(
                                            (change, position) => (
                                                <li key={position}>{change}</li>
                                            ),
                                        )}
                                    </ul>
                                )}
                                {message.outcome.skipped.length > 0 && (
                                    <p>
                                        Left as you had it:{' '}
                                        {message.outcome.skipped.join(', ')}.
                                    </p>
                                )}
                                {applied[message.id] &&
                                    !message.outcome.undone &&
                                    message.outcome.changes.length > 0 && (
                                        <div className="flex gap-2 pt-1">
                                            {applied[message.id].first && (
                                                <Button
                                                    type="button"
                                                    size="sm"
                                                    variant="outline"
                                                    onClick={() =>
                                                        onViewBlock(
                                                            applied[message.id]
                                                                .first!,
                                                        )
                                                    }
                                                >
                                                    View
                                                </Button>
                                            )}
                                            <Button
                                                type="button"
                                                size="sm"
                                                variant="outline"
                                                onClick={() =>
                                                    void undo(message)
                                                }
                                            >
                                                <Undo2 aria-hidden="true" />
                                                Undo
                                            </Button>
                                        </div>
                                    )}
                            </div>
                        )}
                    </div>
                ))}
            </div>

            <div className="editor-assistant-composer">
                <InputError
                    id="editor-assistant-error"
                    role="alert"
                    message={error || applyError}
                />
                {conversation && !conversation.available ? (
                    <p role="status" className="rounded-md border p-3">
                        The assistant requires an OpenAI API key.
                    </p>
                ) : (
                    <form onSubmit={send} className="space-y-2">
                        <Label
                            htmlFor="editor-assistant-message"
                            className="sr-only"
                        >
                            Message the assistant
                        </Label>
                        {selectedBlock && (
                            <p className="text-xs text-muted-foreground">
                                About the selected {selectedBlock.label} block
                            </p>
                        )}
                        <div className="editor-assistant-input">
                            <textarea
                                id="editor-assistant-message"
                                value={text}
                                onChange={(event) =>
                                    setText(event.target.value)
                                }
                                onKeyDown={sendOnEnter}
                                aria-describedby="editor-assistant-privacy"
                                placeholder="Ask or request a change"
                                rows={1}
                                maxLength={2000}
                            />
                            <Button
                                type="submit"
                                size="icon"
                                className="rounded-full"
                                aria-label="Send"
                                disabled={blocked || !text.trim()}
                            >
                                {sending ? (
                                    <Spinner />
                                ) : (
                                    <ArrowUp aria-hidden="true" />
                                )}
                            </Button>
                        </div>
                        <p
                            id="editor-assistant-privacy"
                            className="text-center text-xs text-muted-foreground"
                        >
                            OpenAI processes your chat and page text.
                        </p>
                        {conversation?.allowance?.remaining === 0 && (
                            <p className="text-sm text-muted-foreground">
                                No AI assistant messages are left.{' '}
                                <Link
                                    href="/settings/billing"
                                    onBefore={onNavigate}
                                    className="underline"
                                >
                                    See your plan
                                </Link>
                            </p>
                        )}
                        {conversation?.editAllowance?.remaining === 0 && (
                            <p className="text-sm text-muted-foreground">
                                No AI page edits are left, so the assistant can
                                answer questions but not change the page.{' '}
                                <Link
                                    href="/settings/billing"
                                    onBefore={onNavigate}
                                    className="underline"
                                >
                                    See your plan
                                </Link>
                            </p>
                        )}
                    </form>
                )}
            </div>
        </div>
    );
}

function isWorking({ status }: Message) {
    return status === 'queued' || status === 'generating';
}
