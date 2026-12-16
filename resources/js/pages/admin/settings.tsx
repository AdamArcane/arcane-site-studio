import { Form, Head } from '@inertiajs/react';
import { WorkspaceHeader, WorkspacePage } from '@/components/workspace-page';
import { Button } from '@/components/ui/button';
import InputError from '@/components/input-error';
import { Label } from '@/components/ui/label';
import { models as updateModels, update } from '@/routes/admin/settings';
import { refresh as refreshModels } from '@/routes/admin/settings/models';

type Models = 'page_model' | 'suggestion_model';

type Props = {
    registrationEnabled: boolean;
    models: Record<Models, string | null>;
    defaultModels: Record<Models, string>;
    availableModels: Record<string, string>;
    canRefreshModels: boolean;
};

const modelFields: { name: Models; label: string }[] = [
    { name: 'page_model', label: 'Page generation and page edits' },
    { name: 'suggestion_model', label: 'Text suggestions' },
];

export default function AdminSettings({
    registrationEnabled,
    models,
    defaultModels,
    availableModels,
    canRefreshModels,
}: Props) {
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
            <section className="space-y-3 rounded-xl border bg-card p-5">
                <h2 className="font-serif text-2xl tracking-tight">
                    AI models
                </h2>
                <p className="text-sm text-muted-foreground">
                    Changes apply to the next AI request. Larger models cost
                    more for each request.
                </p>
                <Form {...updateModels.form()} className="space-y-4">
                    {({ processing, errors }) => (
                        <>
                            {modelFields.map(({ name, label }) => (
                                <div key={name} className="grid max-w-md gap-2">
                                    <Label htmlFor={name}>{label}</Label>
                                    <select
                                        id={name}
                                        name={name}
                                        defaultValue={models[name] ?? ''}
                                        aria-invalid={Boolean(errors[name])}
                                        className="h-9 w-full rounded-md border border-input bg-background px-3 text-base focus-visible:outline-2 focus-visible:outline-ring md:text-sm"
                                    >
                                        <option value="">
                                            Default (
                                            {availableModels[
                                                defaultModels[name]
                                            ] ?? defaultModels[name]}
                                            )
                                        </option>
                                        {Object.entries({
                                            ...availableModels,
                                            ...(models[name] &&
                                                !availableModels[
                                                    models[name]
                                                ] && {
                                                    [models[name]]:
                                                        models[name],
                                                }),
                                        }).map(([id, title]) => (
                                            <option key={id} value={id}>
                                                {title}
                                            </option>
                                        ))}
                                    </select>
                                    <InputError message={errors[name]} />
                                </div>
                            ))}
                            <Button variant="outline" disabled={processing}>
                                Save models
                            </Button>
                        </>
                    )}
                </Form>
                {canRefreshModels && (
                    <Form
                        {...refreshModels.form()}
                        options={{ preserveScroll: true }}
                        className="space-y-2 border-t pt-4"
                    >
                        {({ processing }) => (
                            <>
                                <p className="text-sm text-muted-foreground">
                                    Get the latest list from your OpenAI
                                    account. It can include models that do not
                                    work here, so try an AI feature after
                                    choosing a new one.
                                </p>
                                <Button variant="ghost" disabled={processing}>
                                    {processing
                                        ? 'Updating list…'
                                        : 'Update model list'}
                                </Button>
                            </>
                        )}
                    </Form>
                )}
            </section>
        </WorkspacePage>
    );
}
