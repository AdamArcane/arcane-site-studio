import { Link } from '@inertiajs/react';
import {
    SidebarGroup,
    SidebarGroupLabel,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
    useSidebar,
} from '@/components/ui/sidebar';
import { useCurrentUrl } from '@/hooks/use-current-url';
import type { NavItem } from '@/types';

export function NavMain({
    items,
    label,
    activeItem,
    cacheTag,
}: {
    items: NavItem[];
    label?: string;
    activeItem?: string;
    cacheTag?: string;
}) {
    const { isCurrentUrl } = useCurrentUrl();
    const { setOpenMobile } = useSidebar();

    return (
        <SidebarGroup
            role="navigation"
            aria-label={label ?? 'Main navigation'}
            className="px-2 py-0"
        >
            {label && (
                <SidebarGroupLabel
                    title={label}
                    className="block content-center truncate"
                >
                    {label}
                </SidebarGroupLabel>
            )}
            <SidebarMenu>
                {items.map((item) => (
                    <SidebarMenuItem key={item.title}>
                        <SidebarMenuButton
                            asChild
                            isActive={
                                activeItem === item.title ||
                                isCurrentUrl(item.href)
                            }
                            tooltip={{ children: item.title }}
                        >
                            <Link
                                href={item.href}
                                onClick={() => setOpenMobile(false)}
                                aria-current={
                                    isCurrentUrl(item.href)
                                        ? 'page'
                                        : activeItem === item.title
                                          ? 'location'
                                          : undefined
                                }
                                prefetch
                                cacheTags={cacheTag}
                            >
                                {item.icon && <item.icon />}
                                <span>{item.title}</span>
                            </Link>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                ))}
            </SidebarMenu>
        </SidebarGroup>
    );
}
