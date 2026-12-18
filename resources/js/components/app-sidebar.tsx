import { Link } from '@inertiajs/react';
import {
    ClipboardList,
    LayoutDashboard,
    Mail,
    Megaphone,
    Users,
    UtensilsCrossed,
} from 'lucide-react';
import AppLogo from '@/components/app-logo';
import { NavMain } from '@/components/nav-main';
import { NavUser } from '@/components/nav-user';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import type { NavItem } from '@/types';

/**
 * The client-approved admin sections, served by the AppLayout shell.
 * Plain string hrefs (not route objects) keep the sidebar independent of
 * generated wayfinder shapes.
 */
const mainNavItems: NavItem[] = [
    {
        title: 'Dashboard',
        href: '/admin',
        icon: LayoutDashboard,
    },
    {
        title: 'Menu List',
        href: '/admin/menu',
        icon: UtensilsCrossed,
    },
    {
        title: 'Order List',
        href: '/admin/orders',
        icon: ClipboardList,
    },
    {
        title: 'Customers',
        href: '/admin/customers',
        icon: Users,
    },
    {
        title: 'Promotions',
        href: '/admin/promotions',
        icon: Megaphone,
    },
    {
        title: 'Contact Us',
        href: '/admin/contact-settings',
        icon: Mail,
    },
];

export function AppSidebar() {
    return (
        <Sidebar collapsible="icon" variant="inset">
            <SidebarHeader>
                <SidebarMenu>
                    <SidebarMenuItem>
                        <SidebarMenuButton size="lg" asChild>
                            <Link href="/admin" prefetch>
                                <AppLogo />
                            </Link>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                </SidebarMenu>
            </SidebarHeader>

            <SidebarContent>
                <NavMain items={mainNavItems} />
            </SidebarContent>

            <SidebarFooter>
                <NavUser />
            </SidebarFooter>
        </Sidebar>
    );
}
