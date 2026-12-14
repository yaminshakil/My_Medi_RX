import { Breadcrumbs } from "@/Components/breadcrumbs";
import { SidebarTrigger } from "@/Components/ui/sidebar";
import { type BreadcrumbItem as BreadcrumbItemType } from "@/types";
import { usePage } from "@inertiajs/react";
import { Globe } from "lucide-react";
import NotificationBell from "@/Components/NotificationBell";
import LanguageSwitcher from "@/Components/LanguageSwitcher";
import AppearanceToggleDropdown from "@/Components/appearance-dropdown";

export function AppSidebarHeader({
    breadcrumbs = [],
}: {
    breadcrumbs?: BreadcrumbItemType[];
}) {
    const { props } = usePage();
    return (
        <header className="sticky top-0 z-20 flex h-16 shrink-0 items-center justify-between gap-2 border-b border-border bg-background/85 px-4 backdrop-blur-md transition-[width,height] ease-linear group-has-data-[collapsible=icon]/sidebar-wrapper:h-12 md:px-6">
            <div className="flex items-center gap-2">
                <SidebarTrigger className="-ml-1" />
                <Breadcrumbs breadcrumbs={breadcrumbs} />
            </div>
            <div className="flex items-center gap-1 sm:gap-2">
                <NotificationBell />
                <a
                    target="_blank"
                    rel="noreferrer"
                    href={props.ziggy.url}
                    title="Open website"
                    className="inline-flex h-9 w-9 items-center justify-center rounded-md text-[var(--base-color-text)] transition-colors hover:bg-accent"
                >
                    <Globe className="h-5 w-5" />
                    <span className="sr-only">Open website</span>
                </a>
                <AppearanceToggleDropdown />
                <LanguageSwitcher />
            </div>
        </header>
    );
}
