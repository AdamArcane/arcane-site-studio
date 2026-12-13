import { Moon, Sun } from 'lucide-react';
import { AppHeaderBackLink } from '@/components/app-header-back-link';
import { Breadcrumbs } from '@/components/breadcrumbs';
import { Button } from '@/components/ui/button';
import { SidebarTrigger } from '@/components/ui/sidebar';
import { useAppearance } from '@/hooks/use-appearance';
import type { AppLayoutProps } from '@/types';

export function AppSidebarHeader({
    breadcrumbs = [],
    headerBack,
}: Pick<AppLayoutProps, 'breadcrumbs' | 'headerBack'>) {
    const { resolvedAppearance, updateAppearance } = useAppearance();
    const isDark = resolvedAppearance === 'dark';

    return (
        <header className="flex h-16 shrink-0 items-center gap-2 border-b border-sidebar-border/50 px-6 transition-[width,height] ease-linear group-has-data-[collapsible=icon]/sidebar-wrapper:h-12 md:px-4">
            <div className="flex min-w-0 items-center gap-2">
                <SidebarTrigger className="-ml-1 shrink-0" />
                <Breadcrumbs breadcrumbs={breadcrumbs} />
                {headerBack && <AppHeaderBackLink {...headerBack} />}
            </div>
            <Button
                type="button"
                variant="ghost"
                size="icon"
                className="ml-auto shrink-0"
                aria-label={
                    isDark ? 'Switch to light mode' : 'Switch to dark mode'
                }
                title={isDark ? 'Switch to light mode' : 'Switch to dark mode'}
                onClick={() => updateAppearance(isDark ? 'light' : 'dark')}
            >
                {isDark ? (
                    <Sun aria-hidden="true" />
                ) : (
                    <Moon aria-hidden="true" />
                )}
            </Button>
        </header>
    );
}
