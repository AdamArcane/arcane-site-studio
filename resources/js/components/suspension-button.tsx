import { Form } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import type { RouteFormDefinition } from '@/wayfinder';

export function SuspensionButton({
    form,
    suspended,
    name,
    warning,
}: {
    form: RouteFormDefinition<'post'>;
    suspended: boolean;
    name: string;
    /** What suspending does, shown before it happens. */
    warning: string;
}) {
    const action = suspended ? 'Reinstate' : 'Suspend';

    return (
        <Form
            {...form}
            options={{ preserveScroll: true }}
            onBefore={() =>
                window.confirm(
                    suspended
                        ? `Reinstate ${name}?`
                        : `Suspend ${name}? ${warning}`,
                )
            }
        >
            {({ processing }) => (
                <>
                    <input
                        type="hidden"
                        name="suspended"
                        value={suspended ? '0' : '1'}
                    />
                    <Button
                        variant="outline"
                        size="sm"
                        disabled={processing}
                        aria-label={`${action} ${name}`}
                    >
                        {action}
                    </Button>
                </>
            )}
        </Form>
    );
}
