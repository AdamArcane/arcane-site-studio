import { router } from '@inertiajs/react';
import { toast } from 'sonner';

/** Ask first, then send the request and report a refusal where it is visible. */
export function confirmVisit(
    message: string,
    route: { url: string; method: 'delete' | 'put' },
    { data, tag }: { data?: Record<string, boolean>; tag?: string } = {},
) {
    if (!window.confirm(message)) {
        return;
    }

    router.visit(route.url, {
        method: route.method,
        data,
        preserveScroll: true,
        invalidateCacheTags: tag,
        onError: (errors) => toast.error(Object.values(errors)[0]),
    });
}
