import { Link, usePage } from '@inertiajs/react';
import {
    ChartColumn,
    Circle,
    CircleArrowUp,
    ExternalLink,
    FileText,
    Globe,
    Image,
    Inbox,
    LayoutGrid,
    PanelsTopLeft,
    Palette,
    Rocket,
    Search,
    Settings,
    Users,
} from 'lucide-react';
import AppLogo from '@/components/app-logo';
import { NavMain } from '@/components/nav-main';
import { NavUser } from '@/components/nav-user';
import { PlanStatus } from '@/components/plan-status';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { dashboard } from '@/routes';
import {
    accounts as adminAccounts,
    settings as adminSettings,
    usage as adminUsage,
    websites as adminWebsites,
} from '@/routes/admin';
import { edit as billing } from '@/routes/billing';
import { index as inbox } from '@/routes/contact-inbox';
import { index as publishing } from '@/routes/publications';
import { edit as chrome } from '@/routes/site-chrome';
import { show as analytics } from '@/routes/site-analytics';
import { edit as seo } from '@/routes/site-seo';
import { index as media } from '@/routes/site-media';
import { edit as theme } from '@/routes/site-theme';
import { settings, show } from '@/routes/sites';
import { useCurrentUrl } from '@/hooks/use-current-url';
import type { AppLayoutProps, NavItem } from '@/types';

const mainNavItems: NavItem[] = [
    {
        title: 'Your websites',
        href: dashboard(),
        icon: LayoutGrid,
    },
];

export function AppSidebar({ site }: Pick<AppLayoutProps, 'site'>) {
    return (
        <Sidebar collapsible="icon" variant="inset">
            <SidebarHeader>
                <SidebarMenu>
                    <SidebarMenuItem>
                        <SidebarMenuButton size="lg" asChild>
                            <Link href={dashboard()} prefetch>
                                <AppLogo />
                            </Link>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                </SidebarMenu>
            </SidebarHeader>

            <SidebarContent className="gap-4">
                <NavMain items={mainNavItems} />
                {site && <WebsiteNavigation site={site} />}
                <AdminNavigation />
            </SidebarContent>

            <SidebarFooter>
                {site && <SitePublicationFooter />}
                <PlanStatus />
                <NavUser />
            </SidebarFooter>
        </Sidebar>
    );
}

function AdminNavigation() {
    const { auth } = usePage().props;

    if (!auth.user.is_admin) {
        return null;
    }

    return (
        <NavMain
            label="Admin"
            items={[
                { title: 'AI usage', href: adminUsage(), icon: ChartColumn },
                { title: 'Accounts', href: adminAccounts(), icon: Users },
                { title: 'All websites', href: adminWebsites(), icon: Globe },
                { title: 'Settings', href: adminSettings(), icon: Settings },
            ]}
        />
    );
}

function SitePublicationFooter() {
    const { sitePublication, planStatus } = usePage<{
        sitePublication: {
            published: boolean;
            suspended: boolean;
            url: string | null;
            upgrade: boolean;
        } | null;
        planStatus: unknown;
    }>().props;

    if (!sitePublication) {
        return null;
    }

    const { published, suspended, url, upgrade } = sitePublication;
    let status = published ? 'Published' : 'Unpublished';
    if (suspended) {
        status = 'Suspended';
    }

    return (
        <SidebarMenu className="border-b border-sidebar-border pb-2">
            <SidebarMenuItem>
                {url ? (
                    <SidebarMenuButton
                        asChild
                        tooltip={{ children: 'View site' }}
                    >
                        <a href={url} target="_blank" rel="noopener noreferrer">
                            <ExternalLink aria-hidden="true" />
                            <span>
                                View site
                                <span className="sr-only">
                                    {' '}
                                    (opens in a new tab)
                                </span>
                            </span>
                        </a>
                    </SidebarMenuButton>
                ) : (
                    <div
                        className="flex h-8 items-center gap-2 px-2 text-sm text-sidebar-foreground/70"
                        title={status}
                    >
                        <Circle
                            className="size-4 shrink-0"
                            aria-hidden="true"
                        />
                        <span className="group-data-[collapsible=icon]:sr-only">
                            {status}
                        </span>
                    </div>
                )}
            </SidebarMenuItem>
            {upgrade && !planStatus && (
                <SidebarMenuItem>
                    <SidebarMenuButton
                        asChild
                        tooltip={{ children: 'Upgrade to Plus' }}
                        className="font-medium text-primary"
                    >
                        <Link href={billing()}>
                            <CircleArrowUp aria-hidden="true" />
                            <span>Upgrade to Plus</span>
                        </Link>
                    </SidebarMenuButton>
                </SidebarMenuItem>
            )}
        </SidebarMenu>
    );
}

function WebsiteNavigation({
    site,
}: {
    site: NonNullable<AppLayoutProps['site']>;
}) {
    const { currentUrl } = useCurrentUrl();
    const siteUrl = show.url(site.id);
    const items: NavItem[] = [
        { title: 'Pages', href: show(site.id), icon: FileText },
        { title: 'Site theme', href: theme(site.id), icon: Palette },
        {
            title: 'Header and footer',
            href: chrome(site.id),
            icon: PanelsTopLeft,
        },
        { title: 'Search and sharing', href: seo(site.id), icon: Search },
        { title: 'Media library', href: media(site.id), icon: Image },
        { title: 'Publishing', href: publishing(site.id), icon: Rocket },
        { title: 'Analytics', href: analytics(site.id), icon: ChartColumn },
        { title: 'Contact inbox', href: inbox(site.id), icon: Inbox },
        { title: 'Website settings', href: settings(site.id), icon: Settings },
    ];
    const activeItem =
        currentUrl.startsWith(`${siteUrl}/pages/`) ||
        currentUrl.startsWith(`${siteUrl}/page-generations/`)
            ? 'Pages'
            : undefined;

    return (
        <NavMain
            label={site.name}
            items={items}
            activeItem={activeItem}
            cacheTag={`site:${site.id}`}
        />
    );
}
