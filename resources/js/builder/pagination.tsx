import { Link } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import type { Paginated } from './types';

export function Pagination({
    prev_page_url: previous,
    next_page_url: next,
}: Paginated<unknown>) {
    if (!previous && !next) {
        return null;
    }

    return (
        <nav aria-label="Pagination" className="flex gap-2">
            {previous && (
                <Button asChild variant="outline">
                    <Link href={previous}>Previous</Link>
                </Button>
            )}
            {next && (
                <Button asChild variant="outline">
                    <Link href={next}>Next</Link>
                </Button>
            )}
        </nav>
    );
}
