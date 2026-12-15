import { Link, useHttp } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import type { FormEvent } from 'react';
import { proposalStatus } from '@/builder/proposal-status';
import type { ProposalStatus } from '@/builder/proposal-status';
import { AiAllowance } from '@/components/ai-allowance';
import type { Allowance } from '@/components/ai-allowance';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { index, show, store } from '@/routes/page-edits';

export type AiEditPage = { site: number; page: number };

type Proposal = {
    id: number;
    instruction: string;
    status: ProposalStatus;
    source_version: number;
};

type EditList = {
    generationAvailable: boolean;
    requestKey: string;
    allowance: Allowance;
    proposals: Proposal[];
};

export function AiEditsPanel({
    page,
    active,
    savedVersion,
    isSaving,
    onNavigate,
}: {
    page: AiEditPage;
    active: boolean;
    savedVersion: number;
    isSaving: boolean;
    onNavigate: () => boolean;
}) {
    const url = index.url(page);
    const [edits, setEdits] = useState<EditList | null>(null);
    const [loadFailed, setLoadFailed] = useState(false);
    const [refresh, setRefresh] = useState(0);
    const [submitError, setSubmitError] = useState('');
    const form = useHttp<
        { instruction: string; version: number; request_key: string },
        { proposal: Proposal; requestKey: string }
    >({ instruction: '', version: savedVersion, request_key: '' });

    useEffect(() => {
        if (!active) {
            return;
        }

        const controller = new AbortController();
        let timer: ReturnType<typeof setTimeout>;
        async function load() {
            try {
                const response = await fetch(url, {
                    headers: { Accept: 'application/json' },
                    signal: controller.signal,
                });
                if (!response.ok) {
                    throw new Error('Could not load edit requests');
                }
                const next: EditList = await response.json();
                if (controller.signal.aborted) {
                    return;
                }
                setEdits((previous) => ({
                    ...next,
                    requestKey: previous?.requestKey ?? next.requestKey,
                }));
                setLoadFailed(false);
                if (
                    next.proposals.some(
                        ({ status }) =>
                            status === 'queued' || status === 'generating',
                    )
                ) {
                    timer = setTimeout(load, 2500);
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
    }, [active, url, refresh]);

    async function requestEdit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (!edits || form.processing || isSaving) {
            return;
        }
        setSubmitError('');
        form.transform(({ instruction }) => ({
            instruction,
            version: savedVersion,
            request_key: edits.requestKey,
        }));
        try {
            const result = await form.submit(store(page));
            if (result) {
                form.setData('instruction', '');
                setEdits({
                    ...edits,
                    requestKey: result.requestKey,
                    proposals: [
                        result.proposal,
                        ...edits.proposals.filter(
                            ({ id }) => id !== result.proposal.id,
                        ),
                    ].slice(0, 5),
                });
                setRefresh((count) => count + 1);
            }
        } catch {
            setSubmitError('Could not confirm the request. Try again.');
        }
    }

    const error =
        form.errors.instruction ??
        form.errors.version ??
        form.errors.request_key ??
        submitError;

    return (
        <div hidden={!active} className="space-y-5 px-3 pb-4 text-sm">
            {loadFailed && (
                <div className="space-y-2">
                    <p role="status">Could not load edit requests.</p>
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
            {!edits && !loadFailed && (
                <p role="status" className="text-muted-foreground">
                    Loading edit requests…
                </p>
            )}
            {edits && (
                <>
                    {edits.generationAvailable ? (
                        <form onSubmit={requestEdit} className="space-y-3">
                            <Label htmlFor="editor-ai-instruction">
                                What would you like to change?
                            </Label>
                            <p
                                id="editor-ai-hint"
                                className="text-muted-foreground"
                            >
                                OpenAI receives your request and the saved page
                                sections from version {savedVersion}.
                            </p>
                            <textarea
                                id="editor-ai-instruction"
                                value={form.data.instruction}
                                onChange={(event) =>
                                    form.setData(
                                        'instruction',
                                        event.target.value,
                                    )
                                }
                                aria-describedby={
                                    error
                                        ? 'editor-ai-hint editor-ai-error'
                                        : 'editor-ai-hint'
                                }
                                className="block min-h-28 w-full rounded-md border bg-background p-2 text-base focus-visible:outline-2 focus-visible:outline-ring"
                                placeholder="Shorten the headline and clarify the call to action."
                                maxLength={4000}
                                readOnly={form.processing}
                                required
                            />
                            <InputError
                                id="editor-ai-error"
                                role="alert"
                                message={error}
                            />
                            <AiAllowance
                                allowance={edits.allowance}
                                unit="AI page edit"
                                onNavigate={onNavigate}
                            />
                            <Button
                                type="submit"
                                size="sm"
                                disabled={
                                    form.processing ||
                                    isSaving ||
                                    edits.allowance?.remaining === 0 ||
                                    !form.data.instruction.trim()
                                }
                            >
                                {form.processing
                                    ? 'Requesting…'
                                    : 'Request edit'}
                            </Button>
                        </form>
                    ) : (
                        <p role="status" className="rounded-md border p-3">
                            AI editing requires an OpenAI API key.
                        </p>
                    )}

                    <section className="space-y-2 border-t pt-4">
                        <h3 className="font-semibold">Recent edit requests</h3>
                        {edits.proposals.length ? (
                            <ul className="divide-y rounded-md border">
                                {edits.proposals.map((proposal) => (
                                    <li
                                        key={proposal.id}
                                        className="space-y-1 p-2.5"
                                    >
                                        <Link
                                            href={show({
                                                ...page,
                                                editProposal: proposal.id,
                                            })}
                                            onBefore={onNavigate}
                                            className="line-clamp-2 font-medium wrap-anywhere underline"
                                        >
                                            {proposal.instruction}
                                        </Link>
                                        <p
                                            role="status"
                                            className="text-muted-foreground"
                                        >
                                            {proposalStatus[proposal.status]} ·
                                            Version {proposal.source_version}
                                        </p>
                                    </li>
                                ))}
                            </ul>
                        ) : (
                            <p className="text-muted-foreground">
                                No edit requests yet.
                            </p>
                        )}
                        <Link
                            href={url}
                            onBefore={onNavigate}
                            className="inline-block py-2 font-medium underline"
                        >
                            View all edit requests
                        </Link>
                    </section>
                </>
            )}
        </div>
    );
}
