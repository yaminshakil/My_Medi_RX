import { useText } from "@/lib/bilingual";
import { NavFooter } from "@/Components/nav-footer";
import { NavMain } from "@/Components/nav-main";
import { NavUser } from "@/Components/nav-user";
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuItem,
    useSidebar,
} from "@/Components/ui/sidebar";
import { NavItemWithSubmenu, type NavItem } from "@/types";
import { Link, usePage } from "@inertiajs/react";
import { X } from "lucide-react";

const footerNavItems: NavItem[] = [];

export function AppSidebar() {
    const { t } = useText();
    const { props } = usePage();
    const { isMobile, setOpenMobile } = useSidebar();
    const menus = props.menus || {};
    const mainNavItems: NavItemWithSubmenu[] = menus;
    const { appSettings } = usePage().props as {
        appSettings: Record<string, string>;
    };
    const logoUrl = appSettings?.dashboard_logo
        ? `/storage/${appSettings?.dashboard_logo}`
        : "/default/dashboard_logo.png";

    return (
        <Sidebar
            collapsible="icon"
            variant="inset"
            className="bg-[var(--base-color)] dark:bg-gray-800"
        >
            <SidebarHeader className="bg-[var(--base-color)] dark:bg-gray-800">
                <SidebarMenu>
                    <SidebarMenuItem>
                        {isMobile && (
                            <button
                                type="button"
                                onClick={() => setOpenMobile(false)}
                                aria-label={t("Close menu", "মেনু বন্ধ করুন")}
                                className="absolute top-1 right-0 z-10 inline-flex size-11 items-center justify-center rounded-md text-white hover:bg-white/15"
                            >
                                <X aria-hidden className="size-5" />
                            </button>
                        )}
                        <Link href={route("dashboard")} prefetch>
                            <img
                                src={logoUrl}
                                alt="Logo"
                                className="mx-auto my-4 h-auto w-full max-w-[160px]"
                            />
                        </Link>
                    </SidebarMenuItem>
                </SidebarMenu>
            </SidebarHeader>

            <SidebarContent className="bg-[var(--base-color)] dark:bg-gray-800">
                <NavMain items={mainNavItems} />
            </SidebarContent>

            <SidebarFooter className="bg-[var(--base-color)] dark:bg-gray-800">
                <NavFooter items={footerNavItems} className="mt-auto" />
                <NavUser />
            </SidebarFooter>
        </Sidebar>
    );
}
