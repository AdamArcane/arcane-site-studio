import { Form } from '@inertiajs/react';
import { ChevronDown } from 'lucide-react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { update } from '@/routes/contact-notifications';

export type NotificationSettings = {
    enabled: boolean;
    email: string | null;
    verified: boolean;
    accountEmail: string;
};

export function ContactNotifications({
    siteId,
    settings: { enabled, email, verified, accountEmail },
}: {
    siteId: number;
    settings: NotificationSettings;
}) {
    const pending = enabled && email !== null && !verified;
    const recipient = email !== null && verified ? email : accountEmail;

    return (
        <details className="workspace-disclosure rounded-xl border bg-card p-4 text-sm wrap-anywhere">
            <summary className="flex cursor-pointer items-start justify-between gap-3 [&::-webkit-details-marker]:hidden">
                <span className="grid min-w-0 gap-1">
                    <span className="font-medium">
                        {enabled
                            ? `New messages are emailed to ${recipient}`
                            : 'Email notifications are off'}
                    </span>
                    {pending && (
                        <span className="text-muted-foreground">
                            Waiting for {email} to be confirmed.
                        </span>
                    )}
                </span>
                <ChevronDown
                    size={16}
                    className="mt-0.5 shrink-0 text-primary"
                    aria-hidden="true"
                />
            </summary>
            <Form
                {...update.form(siteId)}
                options={{ preserveScroll: true }}
                className="mt-4 space-y-4 border-t pt-4"
            >
                {({ errors, processing }) => (
                    <>
                        <input type="hidden" name="enabled" value="0" />
                        <label className="flex items-center gap-2 py-1">
                            <input
                                type="checkbox"
                                name="enabled"
                                value="1"
                                defaultChecked={enabled}
                                className="size-4 accent-primary"
                            />
                            Email me new messages
                        </label>
                        <div className="max-w-md space-y-2">
                            <Label htmlFor="notification-email">Send to</Label>
                            <Input
                                id="notification-email"
                                name="email"
                                type="email"
                                maxLength={254}
                                defaultValue={email ?? ''}
                                placeholder={accountEmail}
                                aria-describedby="notification-email-hint"
                            />
                            <p
                                id="notification-email-hint"
                                className="text-muted-foreground"
                            >
                                Leave blank to use your account email. Another
                                address gets a confirmation link first. Visitors
                                who reply to a confirmation email reach this
                                address too.
                                {pending && ' Save again to resend it.'}
                            </p>
                            <InputError message={errors.email} role="alert" />
                        </div>
                        <Button size="sm" disabled={processing}>
                            {processing ? 'Saving…' : 'Save'}
                        </Button>
                    </>
                )}
            </Form>
        </details>
    );
}
