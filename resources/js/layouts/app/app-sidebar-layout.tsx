import { usePage } from '@inertiajs/react';
import { AppContent } from '@/components/app-content';
import { AppShell } from '@/components/app-shell';
import { AppSidebar } from '@/components/app-sidebar';
import { AppSidebarHeader } from '@/components/app-sidebar-header';
import type { AppLayoutProps } from '@/types';

export default function AppSidebarLayout({
    children,
    breadcrumbs = [],
    headerBack,
    site,
}: AppLayoutProps) {
    const { sitePublication } = usePage<{
        sitePublication: { suspended: boolean } | null;
    }>().props;

    return (
        <AppShell variant="sidebar">
            <AppSidebar site={site} />
            <AppContent variant="sidebar" className="min-w-0 overflow-x-clip">
                <AppSidebarHeader
                    breadcrumbs={breadcrumbs}
                    headerBack={headerBack}
                />
                {sitePublication?.suspended && (
                    <p
                        role="status"
                        className="mx-4 mt-4 rounded-lg border border-destructive/40 bg-destructive/10 px-4 py-3 text-sm"
                    >
                        This website has been suspended. It is offline, and
                        publishing and AI tools are unavailable. You can still
                        edit drafts and read messages.
                    </p>
                )}
                {children}
            </AppContent>
        </AppShell>
    );
}
