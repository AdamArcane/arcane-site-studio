import { Link, usePage } from '@inertiajs/react';
import type { PropsWithChildren } from 'react';
import { Button } from '@/components/ui/button';
import { WorkspaceHeader, WorkspacePage } from '@/components/workspace-page';
import { useCurrentUrl } from '@/hooks/use-current-url';
import { cn, toUrl } from '@/lib/utils';
import { edit as editAppearance } from '@/routes/appearance';
import { edit as editBilling } from '@/routes/billing';
import { edit } from '@/routes/profile';
import { edit as editSecurity } from '@/routes/security';
import type { NavItem } from '@/types';

const sidebarNavItems: NavItem[] = [
    {
        title: 'Profile',
        href: edit(),
        icon: null,
    },
    {
        title: 'Security',
        href: editSecurity(),
        icon: null,
    },
    {
        title: 'Appearance',
        href: editAppearance(),
        icon: null,
    },
];

export default function SettingsLayout({ children }: PropsWithChildren) {
    const { isCurrentOrParentUrl } = useCurrentUrl();
    const { billing } = usePage().props;
    const items: NavItem[] = billing
        ? [
              ...sidebarNavItems,
              { title: 'Plan and billing', href: editBilling(), icon: null },
          ]
        : sidebarNavItems;

    return (
        <WorkspacePage>
            <WorkspaceHeader title="Settings">
                <p className="text-sm">
                    Manage your profile and account settings.
                </p>
            </WorkspaceHeader>
            <div className="grid items-start gap-5 lg:grid-cols-[12rem_minmax(0,1fr)] lg:gap-7">
                <nav
                    className="flex flex-wrap gap-1.5 rounded-xl border bg-card p-2.5 lg:flex-col"
                    aria-label="Settings"
                >
                    {items.map((item) => {
                        const active = isCurrentOrParentUrl(item.href);
                        return (
                            <Button
                                key={toUrl(item.href)}
                                size="sm"
                                variant={active ? 'default' : 'ghost'}
                                asChild
                                className={cn(
                                    'justify-start px-3',
                                    active && 'font-semibold',
                                )}
                            >
                                <Link
                                    href={item.href}
                                    aria-current={active ? 'page' : undefined}
                                >
                                    {item.title}
                                </Link>
                            </Button>
                        );
                    })}
                </nav>
                <section className="max-w-3xl min-w-0 space-y-10 rounded-xl border bg-card p-5 sm:p-7">
                    {children}
                </section>
            </div>
        </WorkspacePage>
    );
}
