import { Breadcrumbs } from "@/Components/breadcrumbs";
import { SidebarTrigger } from "@/Components/ui/sidebar";
import { useText } from "@/lib/bilingual";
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
    const { t } = useText();
    return (
        <header className="sticky top-0 z-20 flex h-16 shrink-0 items-center justify-between gap-2 border-b border-border bg-background/85 px-3 backdrop-blur-md transition-[width,height] ease-linear group-has-data-[collapsible=icon]/sidebar-wrapper:h-12 md:px-6">
            <div className="flex min-w-0 flex-1 items-center gap-2">
                <SidebarTrigger
                    title={t(
                        "Show or hide the menu (Ctrl+B)",
                        "মেনু দেখান বা লুকান (Ctrl+B)",
                    )}
                    className="-ml-1 size-9 shrink-0 max-md:size-11 [&_svg]:size-5!"
                />
                <Breadcrumbs breadcrumbs={breadcrumbs} />
            </div>
            <div className="flex shrink-0 items-center gap-0.5 sm:gap-2">
                <NotificationBell />
                <a
                    target="_blank"
                    rel="noreferrer"
                    href={props.ziggy.url}
                    title={t("Open website", "ওয়েবসাইট খুলুন")}
                    className="inline-flex h-9 w-9 items-center justify-center rounded-md text-[var(--base-color-text)] transition-colors hover:bg-accent"
                >
                    <Globe className="h-5 w-5" />
                    <span className="sr-only">
                        {t("Open website", "ওয়েবসাইট খুলুন")}
                    </span>
                </a>
                <AppearanceToggleDropdown />
                <LanguageSwitcher />
            </div>
        </header>
    );
}
