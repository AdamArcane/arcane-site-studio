import { Form, Head } from '@inertiajs/react';
import { WorkspaceHeader, WorkspacePage } from '@/components/workspace-page';
import { Button } from '@/components/ui/button';
import { update } from '@/routes/admin/settings';

type Props = { registrationEnabled: boolean };

export default function AdminSettings({ registrationEnabled }: Props) {
    return (
        <WorkspacePage>
            <Head title="Settings · Admin" />
            <WorkspaceHeader title="Settings" />
            <section className="space-y-3 rounded-xl border bg-card p-5">
                <h2 className="font-serif text-2xl tracking-tight">
                    Registration
                </h2>
                <p className="text-sm text-muted-foreground">
                    {registrationEnabled
                        ? 'New visitors can create an account.'
                        : 'New registration is closed. Existing accounts can still sign in.'}
                </p>
                <Form
                    {...update.form()}
                    onBefore={() =>
                        window.confirm(
                            registrationEnabled
                                ? 'Close new registration?'
                                : 'Open new registration?',
                        )
                    }
                >
                    {({ processing }) => (
                        <>
                            <input
                                type="hidden"
                                name="registration_enabled"
                                value={registrationEnabled ? '0' : '1'}
                            />
                            <Button variant="outline" disabled={processing}>
                                {registrationEnabled
                                    ? 'Close registration'
                                    : 'Open registration'}
                            </Button>
                        </>
                    )}
                </Form>
            </section>
        </WorkspacePage>
    );
}
