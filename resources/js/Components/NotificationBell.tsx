import { Bell } from "lucide-react";
import type { PageProps } from "@inertiajs/core";
import { Link, router, usePage } from "@inertiajs/react";
import axios from "axios";
import { useEffect, useRef, useState } from "react";
import echo from "@/echo";
import { NotificationIcon, useTimeAgo } from "@/Components/notification-parts";
import { useText } from "@/lib/bilingual";
import { cn } from "@/lib/utils";

export interface NotificationItem {
    id: string;
    type?: string;
    title: string;
    message: string;
    color?: string | null;
    url: string | null;
    created_at: string | null;
    is_read: boolean;
}

interface NotificationProps {
    notifications: {
        unread_count: number;
        items: NotificationItem[];
    };
}

const CHECK_EVERY = 30 * 1000;
/** An unattended page stops asking, so it is still signed out in time. */
const STOP_AFTER = 30 * 60 * 1000;

/** "28 Dec 2026, 8:05 pm" */
export function useNotificationTime() {
    const { date, time } = useText();

    return (value: string | null) =>
        value === null || Number.isNaN(Date.parse(value))
            ? (value ?? "")
            : `${date(value)}, ${time(value)}`;
}

/** Fetches new notifications while someone is using the page. */
function useFreshNotifications(
    show: (fresh: NotificationProps["notifications"]) => void,
) {
    useEffect(() => {
        let lastUsed = Date.now();
        const used = () => {
            lastUsed = Date.now();
        };
        const signs = ["pointerdown", "pointermove", "keydown"];
        const timer = setInterval(async () => {
            if (document.hidden || Date.now() - lastUsed > STOP_AFTER) {
                return;
            }

            try {
                const { data } = await axios.get(route("notifications.recent"));
                if (Array.isArray(data?.items)) {
                    show(data);
                }
            } catch {
                // Offline or signed out: the next page load sorts it out.
            }
        }, CHECK_EVERY);

        signs.forEach((sign) =>
            document.addEventListener(sign, used, { passive: true }),
        );

        return () => {
            clearInterval(timer);
            signs.forEach((sign) => document.removeEventListener(sign, used));
        };
    }, []);
}

export default function NotificationBell() {
    const { t, number } = useText();
    const when = useNotificationTime();
    const ago = useTimeAgo();
    const { auth, notifications } = usePage<PageProps & NotificationProps>()
        .props;

    const [isOpen, setIsOpen] = useState(false);
    const [items, setItems] = useState<NotificationItem[]>(
        notifications?.items ?? [],
    );
    const [unreadCount, setUnreadCount] = useState<number>(
        notifications?.unread_count ?? 0,
    );

    useFreshNotifications((fresh) => {
        setItems(fresh.items);
        setUnreadCount(fresh.unread_count);
    });

    const notificationRef = useRef<HTMLDivElement>(null);

    /*
     * 1. Keep local React state synchronized with updated Inertia props
     */
    useEffect(() => {
        if (notifications) {
            setItems(notifications.items ?? []);
            setUnreadCount(notifications.unread_count ?? 0);
        }
    }, [notifications]);

    /*
     * 2. Listen for real-time Laravel Broadcast notifications
     */

    useEffect(() => {
        // 2. Check if auth.user.id exists
        if (!auth?.user?.id) {
            console.warn(
                "⚠️ No auth.user.id found! Echo subscription skipped.",
            );
            return;
        }

        const channelName = `App.Models.User.${auth.user.id}`;
        const channel = echo.private(channelName);

        channel.notification((notification: any) => {
            setItems((prev) => [
                {
                    id: notification.id,
                    title: notification.title,
                    message: notification.message,
                    type: notification.type,
                    url: notification.url ?? null,
                    is_read: false,
                    created_at:
                        notification.created_at ?? new Date().toISOString(),
                },
                ...prev,
            ]);
            setUnreadCount((c) => c + 1);
        });

        return () => {
            echo.leave(channelName);
        };
    }, [auth?.user?.id]);

    /*
     * 3. Close dropdown when clicking outside
     */
    useEffect(() => {
        const handleClickOutside = (event: MouseEvent) => {
            if (
                notificationRef.current &&
                !notificationRef.current.contains(event.target as Node)
            ) {
                setIsOpen(false);
            }
        };

        document.addEventListener("mousedown", handleClickOutside);
        return () => {
            document.removeEventListener("mousedown", handleClickOutside);
        };
    }, []);

    /*
     * Handle clicking an item in the dropdown
     */
    const handleNotificationClick = (item: NotificationItem) => {
        const visit = () => {
            setIsOpen(false);

            if (item.url) {
                router.visit(item.url);
            }
        };

        if (item.is_read) {
            visit();
            return;
        }

        router.post(
            route("notifications.read", item.id),
            {},
            { preserveScroll: true, preserveState: true, onSuccess: visit },
        );
    };

    return (
        <div ref={notificationRef} className="relative">
            {/* Bell Button */}
            <button
                type="button"
                onClick={() => setIsOpen((prev) => !prev)}
                className="relative rounded-full p-2 transition-colors hover:bg-muted"
                aria-label={t("Notifications", "নোটিফিকেশন")}
                aria-expanded={isOpen}
            >
                <Bell size={22} />

                {unreadCount > 0 && (
                    <span className="absolute -right-1 -top-1 flex h-5 min-w-5 items-center justify-center rounded-full bg-red-600 px-1 text-xs font-bold text-white shadow-sm ring-2 ring-background">
                        {unreadCount > 99
                            ? `${number(99)}+`
                            : number(unreadCount)}
                    </span>
                )}
            </button>

            {/* Dropdown Menu */}
            {isOpen && (
                <div className="fixed inset-x-3 top-16 z-50 overflow-hidden sm:absolute sm:inset-x-auto sm:right-0 sm:top-12 sm:w-96 rounded-lg border border-border bg-popover text-popover-foreground shadow-lg">
                    <div className="border-b border-border p-3 font-semibold flex justify-between items-center">
                        <span>{t("Notifications", "নোটিফিকেশন")}</span>
                        {unreadCount > 0 && (
                            <span className="text-xs bg-red-100 text-red-700 dark:bg-red-950 dark:text-red-200 px-2 py-0.5 rounded-full">
                                {t(
                                    `${unreadCount} new`,
                                    `নতুন ${number(unreadCount)}টি`,
                                )}
                            </span>
                        )}
                    </div>

                    <div className="max-h-[min(24rem,70dvh)] overflow-y-auto">
                        {items.length === 0 ? (
                            <div className="p-5 text-center text-sm text-muted-foreground">
                                {t(
                                    "No notifications yet",
                                    "এখনো কোনো নোটিফিকেশন নেই",
                                )}
                            </div>
                        ) : (
                            items.map((notification) => (
                                <button
                                    type="button"
                                    key={notification.id}
                                    onClick={() =>
                                        handleNotificationClick(notification)
                                    }
                                    className={cn(
                                        "flex w-full items-start gap-3 border-b border-border p-3 text-left transition-colors last:border-b-0 hover:bg-muted",
                                        !notification.is_read &&
                                            "bg-primary/5 dark:bg-primary/10",
                                    )}
                                >
                                    <NotificationIcon
                                        item={notification}
                                        className="size-9"
                                    />
                                    <span className="min-w-0 flex-1">
                                        <span
                                            className={cn(
                                                "block text-sm break-words",
                                                !notification.is_read &&
                                                    "font-semibold",
                                            )}
                                        >
                                            {notification.title}
                                        </span>
                                        <span className="mt-0.5 line-clamp-2 block text-xs break-words text-muted-foreground">
                                            {notification.message}
                                        </span>
                                        <span className="mt-1 block text-xs text-muted-foreground">
                                            {ago(notification.created_at) ??
                                                when(notification.created_at)}
                                        </span>
                                    </span>
                                    {!notification.is_read && (
                                        <span className="mt-1.5 size-2 shrink-0 rounded-full bg-primary">
                                            <span className="sr-only">
                                                {t("Unread", "পড়া হয়নি")}
                                            </span>
                                        </span>
                                    )}
                                </button>
                            ))
                        )}
                    </div>

                    <div className="flex items-center justify-between gap-2 border-t border-border p-2 text-sm">
                        <Link
                            href={route("notifications.index")}
                            onClick={() => setIsOpen(false)}
                            className="rounded-md px-2 py-1.5 font-medium text-primary hover:bg-muted"
                        >
                            {t("See all", "সব দেখুন")}
                        </Link>
                        {unreadCount > 0 && (
                            <button
                                type="button"
                                onClick={() =>
                                    router.post(
                                        route("notifications.read-all"),
                                        {},
                                        {
                                            preserveScroll: true,
                                            preserveState: true,
                                        },
                                    )
                                }
                                className="rounded-md px-2 py-1.5 font-medium hover:bg-muted"
                            >
                                {t("Mark all as read", "সব পড়া হয়েছে")}
                            </button>
                        )}
                    </div>
                </div>
            )}
        </div>
    );
}
