import { useState, useSyncExternalStore } from 'react';
import type { FormEvent } from 'react';

export type ContactTarget = { url: string; publication: number };

export function ContactForm({
    id,
    target,
}: {
    id: string;
    target?: ContactTarget;
}) {
    const [sending, setSending] = useState(false);
    // False in server HTML, where submitting would put the message in the URL.
    const interactive = useSyncExternalStore(
        () => () => {},
        () => true,
        () => false,
    );
    const [feedback, setFeedback] = useState<{
        text: string;
        error: boolean;
    } | null>(null);

    async function send(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (!target || sending) {
            return;
        }

        const form = event.currentTarget;
        setSending(true);
        setFeedback(null);
        try {
            const response = await fetch(target.url, {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                },
                body: JSON.stringify({
                    ...Object.fromEntries(new FormData(form)),
                    form: id,
                    publication: target.publication,
                }),
            });

            if (response.ok) {
                form.reset();
                setFeedback({ text: 'Message received.', error: false });
            } else if (response.status === 422) {
                const result = await response.json();
                setFeedback({ text: result.message, error: true });
            } else if (response.status === 429) {
                setFeedback({
                    text: 'Please wait a minute and try again.',
                    error: true,
                });
            } else if (response.status === 404 || response.status === 409) {
                setFeedback({
                    text: 'This page has changed. Refresh the page before trying again.',
                    error: true,
                });
            } else {
                setFeedback({
                    text: 'Could not send the message. Please try again.',
                    error: true,
                });
            }
        } catch {
            setFeedback({
                text: 'Could not send the message. Please try again.',
                error: true,
            });
        } finally {
            setSending(false);
        }
    }

    return (
        <form className="site-contact-form" onSubmit={send}>
            <fieldset disabled={!interactive || !target || sending}>
                <label>
                    Name
                    <input
                        name="name"
                        autoComplete="name"
                        required
                        maxLength={120}
                    />
                </label>
                <label>
                    Email
                    <input
                        name="email"
                        type="email"
                        autoComplete="email"
                        required
                        maxLength={254}
                    />
                </label>
                <label>
                    Message
                    <textarea
                        name="message"
                        rows={5}
                        required
                        maxLength={4000}
                    />
                </label>
                <label hidden>
                    Website
                    <input name="website" tabIndex={-1} autoComplete="off" />
                </label>
                <button
                    className="site-button"
                    data-part="button"
                    type="submit"
                >
                    {sending ? 'Sending…' : 'Send message'}
                </button>
            </fieldset>
            {!target && (
                <p>Visitors can send messages from the published site.</p>
            )}
            {feedback && (
                <p role={feedback.error ? 'alert' : 'status'}>
                    {feedback.text}
                </p>
            )}
        </form>
    );
}
