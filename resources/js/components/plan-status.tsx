import { Link, usePage } from '@inertiajs/react';
import { AlertCircle, BadgeCheck, Sparkles } from 'lucide-react';
import {
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
    useSidebar,
} from '@/components/ui/sidebar';
import { useIsMobile } from '@/hooks/use-mobile';
import { edit as billing } from '@/routes/billing';

/** The account's plan, with a bright prompt to upgrade while it is Free. */
export function PlanStatus() {
    const { planStatus } = usePage().props;
    const { state } = useSidebar();
    const isMobile = useIsMobile();

    if (!planStatus) {
        return null;
    }

    const collapsed = state === 'collapsed' && !isMobile;
    const { plan, status, endsAt, canUpgrade } = planStatus;

    if (plan === 'free') {
        // Checkout is not open to this account, so there is nothing to promote.
        if (!canUpgrade) {
            return (
                <SidebarMenu>
                    <SidebarMenuItem>
                        <SidebarMenuButton
                            asChild
                            tooltip={{ children: 'Free plan' }}
                        >
                            <Link href={billing()}>
                                <BadgeCheck aria-hidden="true" />
                                <span>Free plan</span>
                            </Link>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                </SidebarMenu>
            );
        }

        if (collapsed) {
            return (
                <SidebarMenu>
                    <SidebarMenuItem>
                        <SidebarMenuButton
                            asChild
                            tooltip={{ children: 'Free plan: upgrade to Plus' }}
                            className="bg-gradient-to-br from-amber-300 to-orange-400 text-neutral-950 hover:from-amber-200 hover:to-orange-300 hover:text-neutral-950"
                        >
                            <Link href={billing()}>
                                <Sparkles aria-hidden="true" />
                                <span>Upgrade to Plus</span>
                            </Link>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                </SidebarMenu>
            );
        }

        return (
            <Link
                href={billing()}
                className="group relative block overflow-hidden rounded-lg bg-gradient-to-br from-amber-300 via-amber-400 to-orange-400 p-3 text-neutral-950 shadow-md ring-1 ring-amber-200/60 transition hover:shadow-lg hover:brightness-105 focus-visible:ring-2 focus-visible:ring-neutral-950 focus-visible:outline-none motion-safe:hover:-translate-y-px"
            >
                <span className="flex items-center gap-2 text-xs font-semibold tracking-wide uppercase">
                    <Sparkles
                        className="size-4 shrink-0 motion-safe:animate-pulse"
                        aria-hidden="true"
                    />
                    Free plan
                </span>
                <span className="mt-1 block text-sm leading-snug font-semibold">
                    Upgrade to Plus for custom domains and more websites
                </span>
                <span className="mt-2 inline-flex items-center rounded-md bg-neutral-950 px-2.5 py-1 text-xs font-semibold text-white group-hover:bg-neutral-800">
                    Upgrade to Plus
                </span>
            </Link>
        );
    }

    const date = endsAt ? new Date(endsAt).toLocaleDateString() : null;
    const overdue = status === 'past_due';
    const cancelled = status === 'cancelled';
    let label = 'Plus plan';
    let detail: string | null = null;
    if (overdue) {
        label = 'Plus: payment overdue';
        detail = 'Update your billing';
    } else if (cancelled && date) {
        detail = `Ends ${date}`;
    }

    const Icon = overdue ? AlertCircle : BadgeCheck;

    return (
        <SidebarMenu>
            <SidebarMenuItem>
                <SidebarMenuButton
                    asChild
                    tooltip={{
                        children: detail ? `${label}. ${detail}` : label,
                    }}
                    className={
                        overdue
                            ? 'text-destructive hover:text-destructive'
                            : undefined
                    }
                >
                    <Link href={billing()}>
                        <Icon
                            className={overdue ? '' : 'text-amber-500'}
                            aria-hidden="true"
                        />
                        <span className="flex min-w-0 flex-col leading-tight">
                            <span className="truncate font-medium">
                                {label}
                            </span>
                            {detail && (
                                <span className="truncate text-xs text-sidebar-foreground/70">
                                    {detail}
                                </span>
                            )}
                        </span>
                    </Link>
                </SidebarMenuButton>
            </SidebarMenuItem>
        </SidebarMenu>
    );
}
