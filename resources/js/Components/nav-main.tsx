import {
    Collapsible,
    CollapsibleContent,
    CollapsibleTrigger,
} from "@/Components/ui/collapsible";
import {
    SidebarGroup,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
    SidebarMenuSub,
    SidebarMenuSubButton,
    SidebarMenuSubItem,
    useSidebar,
} from "@/Components/ui/sidebar";
import { useText } from "@/lib/bilingual";
import { useWord } from "@/lib/words";
import { NavItemWithSubmenu } from "@/types";
import { Link, usePage } from "@inertiajs/react";
import * as LucideIcons from "lucide-react";
import { ChevronDown, Search, X, type LucideIcon } from "lucide-react";
import { useEffect, useRef, useState } from "react";

/** The search box appears only when the menu is long enough to need it. */
const SEARCH_FROM = 9;

type MenuLink = { title: string; href: string; icon?: string };
type MenuEntry = { title: string; icon?: string; links: MenuLink[] };

function MenuIcon({ name }: { name?: string }) {
    const icons = LucideIcons as unknown as Record<string, LucideIcon>;
    const Icon = (name && icons[name]) || LucideIcons.Circle;

    return <Icon aria-hidden />;
}

/** One entry per menu item; a group holding a single page becomes that page. */
function toEntries(
    items: NavItemWithSubmenu[],
    word: (value: string) => string,
): MenuEntry[] {
    return items
        .map((item) => {
            const { href, icon } = item as unknown as MenuLink;
            const title = word(item.title);
            const links = ((item.submenu ?? []) as unknown as MenuLink[]).map(
                (link) => ({ ...link, title: word(link.title) }),
            );

            if (href) {
                return { title, icon, links: [{ title, href, icon }] };
            }

            return {
                title: links.length === 1 ? links[0].title : title,
                icon,
                links,
            };
        })
        .filter((entry) => entry.links.length > 0);
}

/** The link for the open page: the longest one its address starts with. */
function findCurrent(entries: MenuEntry[], url: string): string | undefined {
    const path = url.split(/[?#]/)[0];

    return entries
        .flatMap((entry) => entry.links.map((link) => link.href))
        .filter((href) => path === href || path.startsWith(`${href}/`))
        .sort((a, b) => b.length - a.length)[0];
}

const linkClass =
    "font-medium text-white max-md:h-11 max-md:text-base data-[active=true]:bg-white/20 data-[active=true]:font-semibold data-[active=true]:text-white";

export function NavMain({ items = [] }: { items: NavItemWithSubmenu[] }) {
    const { url } = usePage();
    const { t } = useText();
    const word = useWord();
    const { state, isMobile, setOpen, setOpenMobile } = useSidebar();
    const [search, setSearch] = useState("");
    const currentLink = useRef<HTMLAnchorElement>(null);

    const entries = toEntries(Array.isArray(items) ? items : [], word);
    const current = findCurrent(entries, url);
    const iconsOnly = state === "collapsed" && !isMobile;
    const pages = entries.flatMap((entry) => entry.links);
    const term = iconsOnly ? "" : search.trim().toLowerCase();
    const shown = term
        ? pages
              .filter((page) => page.title.toLowerCase().includes(term))
              .map((page) => ({ ...page, links: [page] }))
        : entries;

    // Each page draws the menu again, so bring the open page's link into view.
    useEffect(() => {
        currentLink.current?.scrollIntoView({ block: "nearest" });
    }, []);

    const linkProps = (href: string) => ({
        href,
        preserveScroll: true,
        "aria-current": href === current ? ("page" as const) : undefined,
        ref: href === current ? currentLink : undefined,
        onClick: () => setOpenMobile(false),
    });

    return (
        <SidebarGroup className="px-2 py-0">
            {pages.length >= SEARCH_FROM && !iconsOnly && (
                <div className="relative mb-2">
                    <Search
                        aria-hidden
                        className="pointer-events-none absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-white/80"
                    />
                    <input
                        type="text"
                        value={search}
                        onChange={(e) => setSearch(e.target.value)}
                        onKeyDown={(e) => {
                            if (e.key === "Escape" && search) {
                                e.stopPropagation();
                                setSearch("");
                            }
                        }}
                        aria-label={t("Search the menu", "মেনুতে খুঁজুন")}
                        placeholder={t("Search menu", "মেনুতে খুঁজুন")}
                        className="h-9 w-full rounded-md border border-white/30 bg-white/10 pr-9 pl-8 text-sm text-white outline-none placeholder:text-white/80 focus-visible:ring-2 focus-visible:ring-white/70 max-md:h-11 max-md:text-base"
                    />
                    {search && (
                        <button
                            type="button"
                            onClick={() => setSearch("")}
                            aria-label={t("Clear search", "খোঁজা মুছুন")}
                            className="absolute top-1/2 right-1 inline-flex size-8 -translate-y-1/2 items-center justify-center rounded-md text-white hover:bg-white/15"
                        >
                            <X aria-hidden className="size-4" />
                        </button>
                    )}
                </div>
            )}

            <SidebarMenu>
                {shown.map((entry) => {
                    if (entry.links.length === 1) {
                        const [page] = entry.links;

                        return (
                            <SidebarMenuItem key={page.href}>
                                <SidebarMenuButton
                                    asChild
                                    isActive={page.href === current}
                                    tooltip={{ children: entry.title }}
                                    className={linkClass}
                                >
                                    <Link {...linkProps(page.href)}>
                                        <MenuIcon name={entry.icon} />
                                        <span>{entry.title}</span>
                                    </Link>
                                </SidebarMenuButton>
                            </SidebarMenuItem>
                        );
                    }

                    const holdsCurrent = entry.links.some(
                        (page) => page.href === current,
                    );

                    return (
                        <Collapsible
                            key={entry.title}
                            defaultOpen={holdsCurrent}
                            className="group/collapsible"
                        >
                            <SidebarMenuItem>
                                <CollapsibleTrigger asChild>
                                    <SidebarMenuButton
                                        isActive={iconsOnly && holdsCurrent}
                                        tooltip={{ children: entry.title }}
                                        className={linkClass}
                                        onClick={(e) => {
                                            // With only icons showing there is
                                            // no room for the group's pages.
                                            if (iconsOnly) {
                                                setOpen(true);
                                                if (
                                                    e.currentTarget.dataset
                                                        .state === "open"
                                                ) {
                                                    e.preventDefault();
                                                }
                                            }
                                        }}
                                    >
                                        <MenuIcon name={entry.icon} />
                                        <span>{entry.title}</span>
                                        <ChevronDown
                                            aria-hidden
                                            className="ml-auto transition-transform group-data-[state=open]/collapsible:rotate-180"
                                        />
                                    </SidebarMenuButton>
                                </CollapsibleTrigger>
                                <CollapsibleContent>
                                    <SidebarMenuSub className="border-white/30">
                                        {entry.links.map((page) => (
                                            <SidebarMenuSubItem key={page.href}>
                                                <SidebarMenuSubButton
                                                    asChild
                                                    isActive={
                                                        page.href === current
                                                    }
                                                    className={`${linkClass} [&>svg]:text-white`}
                                                >
                                                    <Link
                                                        {...linkProps(
                                                            page.href,
                                                        )}
                                                    >
                                                        <MenuIcon
                                                            name={page.icon}
                                                        />
                                                        <span>
                                                            {page.title}
                                                        </span>
                                                    </Link>
                                                </SidebarMenuSubButton>
                                            </SidebarMenuSubItem>
                                        ))}
                                    </SidebarMenuSub>
                                </CollapsibleContent>
                            </SidebarMenuItem>
                        </Collapsible>
                    );
                })}
            </SidebarMenu>

            {term && shown.length === 0 && (
                <p role="status" className="px-2 py-3 text-sm text-white">
                    {t(
                        `No menu item matches “${search.trim()}”.`,
                        `“${search.trim()}” নামে মেনুতে কিছু নেই।`,
                    )}
                </p>
            )}
        </SidebarGroup>
    );
}
