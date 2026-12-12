import { Link } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import type { ComponentProps, ReactNode } from 'react';
import { cn } from '@/lib/utils';
import './workspace-page.css';

export function WorkspacePage({
    children,
    compact = false,
    standalone = false,
}: {
    children: ReactNode;
    compact?: boolean;
    standalone?: boolean;
}) {
    const Tag = standalone ? 'main' : 'div';

    return (
        <Tag className="arcane-surface workspace-page min-w-0 flex-1">
            <div
                className={cn(
                    'mx-auto w-full space-y-6 p-4 sm:space-y-8 sm:p-8 lg:p-10',
                    compact ? 'max-w-5xl' : 'max-w-7xl',
                )}
            >
                {children}
            </div>
        </Tag>
    );
}

export function WorkspaceHeader({
    title,
    back,
    children,
}: {
    title: ReactNode;
    back?: { href: ComponentProps<typeof Link>['href']; label: ReactNode };
    children?: ReactNode;
}) {
    return (
        <header className="workspace-banner space-y-3 sm:space-y-4">
            {back && (
                <Link
                    href={back.href}
                    className="workspace-back inline-flex w-fit max-w-full items-center gap-2 rounded-sm text-sm font-medium wrap-anywhere focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-white"
                >
                    <ArrowLeft
                        size={16}
                        className="shrink-0"
                        aria-hidden="true"
                    />
                    {back.label}
                </Link>
            )}
            <h1 className="max-w-4xl font-serif text-[clamp(2.6rem,5vw,4.5rem)] leading-[1.02] tracking-[-0.045em] wrap-anywhere">
                {title}
            </h1>
            {children && (
                <div className="workspace-header-detail">{children}</div>
            )}
        </header>
    );
}
