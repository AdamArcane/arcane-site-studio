import { Passkeys } from '@laravel/passkeys';
import { usePasskeyRegister } from '@laravel/passkeys/react';
import { useState, useSyncExternalStore } from 'react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { edit } from '@/routes/security';

type Props = {
    origins: string[];
    onSuccess: () => void;
};

const subscribe = () => () => {};
const getBrowserOrigin = () => window.location.origin;
const getServerOrigin = () => '';

export default function PasskeyRegistration({ origins, onSuccess }: Props) {
    const [showForm, setShowForm] = useState(false);
    const currentOrigin = useSyncExternalStore(
        subscribe,
        getBrowserOrigin,
        getServerOrigin,
    );

    if (currentOrigin && !origins.includes(currentOrigin)) {
        const securityUrl = new URL(edit.url(), origins[0]);

        return (
            <p className="text-sm text-muted-foreground">
                <a
                    href={securityUrl.href}
                    className="underline underline-offset-4"
                >
                    Open Security on {securityUrl.host}
                </a>{' '}
                to add a passkey.
            </p>
        );
    }

    if (!currentOrigin || !window.isSecureContext || !Passkeys.isSupported()) {
        return (
            <p className="text-sm text-muted-foreground">
                Open Arcane Sites over HTTPS in a browser that supports passkeys
                to add one.
            </p>
        );
    }

    if (!showForm) {
        return (
            <Button variant="outline" onClick={() => setShowForm(true)}>
                Add passkey
            </Button>
        );
    }

    return (
        <PasskeyForm
            onCancel={() => setShowForm(false)}
            onSuccess={() => {
                setShowForm(false);
                onSuccess();
            }}
        />
    );
}

function PasskeyForm({
    onCancel,
    onSuccess,
}: {
    onSuccess: () => void;
    onCancel: () => void;
}) {
    const [name, setName] = useState('');
    const { register, isLoading, error } = usePasskeyRegister({ onSuccess });

    const handleSubmit = async (event: React.FormEvent) => {
        event.preventDefault();

        if (!isLoading && name.trim()) {
            await register(name.trim());
        }
    };

    return (
        <form
            onSubmit={handleSubmit}
            className="space-y-4 rounded-lg border border-border bg-muted/50 p-4"
        >
            <div className="grid gap-2">
                <Label htmlFor="passkey-name">Passkey name</Label>
                <Input
                    id="passkey-name"
                    value={name}
                    onChange={(event) => setName(event.target.value)}
                    placeholder="e.g., MacBook Pro or iPhone"
                    className="mt-1 w-full border-foreground/20 text-base sm:text-sm"
                    aria-describedby="passkey-name-help"
                    maxLength={255}
                    disabled={isLoading}
                    required
                    autoFocus
                />
                <p
                    id="passkey-name-help"
                    className="text-xs text-muted-foreground"
                >
                    A name helps you identify this passkey later.
                </p>
            </div>

            <InputError message={error ?? undefined} role="alert" />

            <div className="flex flex-wrap gap-2">
                <Button type="submit" disabled={isLoading || !name.trim()}>
                    {isLoading && <Spinner />}
                    {isLoading
                        ? 'Waiting for your passkey…'
                        : 'Register passkey'}
                </Button>
                <Button
                    type="button"
                    variant="ghost"
                    onClick={onCancel}
                    disabled={isLoading}
                >
                    Cancel
                </Button>
            </div>
        </form>
    );
}
