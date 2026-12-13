import { Link } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import { Button } from '@/components/ui/button';
import type { AppLayoutProps } from '@/types';

export function AppHeaderBackLink({
    href,
    label,
    destination = label,
}: NonNullable<AppLayoutProps['headerBack']>) {
    return (
        <Button asChild variant="ghost" className="min-w-0 font-semibold">
            <Link href={href} title={`Back to ${destination}`}>
                <ArrowLeft aria-hidden="true" />
                <span className="truncate">{label}</span>
            </Link>
        </Button>
    );
}
