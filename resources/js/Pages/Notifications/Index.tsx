import { AdminPage } from "@/Components/admin/ui";
import {
    type NotificationItem,
    useNotificationTime,
} from "@/Components/NotificationBell";
import { Pagination } from "@/Components/pagination";
import { Empty, Panel } from "@/Components/patient/ui";
import { Button } from "@/Components/ui/button";
import { useText } from "@/lib/bilingual";
import { cn } from "@/lib/utils";
import type { PageProps } from "@inertiajs/core";
import { router, usePage } from "@inertiajs/react";
import { Bell } from "lucide-react";

type Props = {
    list: { data: (NotificationItem & { is_read: boolean })[] };
};

export default function Index({ list }: Props) {
    const { t } = useText();
    const when = useNotificationTime();
    const { notifications } = usePage<
        PageProps & { notifications: { unread_count: number } }
    >().props;

    const open = (item: Props["list"]["data"][number]) => {
        const visit = () => item.url && router.visit(item.url);

        if (item.is_read) {
            visit();
            return;
        }

        router.post(
            route("notifications.read", item.id),
            {},
            { preserveScroll: true, onSuccess: visit },
        );
    };

    return (
        <AdminPage
            icon={Bell}
            title={t("Notifications", "নোটিফিকেশন")}
            intro={t(
                "Everything you have been told, newest first.",
                "আপনার সব নোটিফিকেশন, নতুনগুলো আগে।",
            )}
            href="/admin/notifications"
        >
            <Panel
                title={t("All notifications", "সব নোটিফিকেশন")}
                action={
                    notifications.unread_count > 0 && (
                        <Button
                            variant="outline"
                            size="sm"
                            onClick={() =>
                                router.post(
                                    route("notifications.read-all"),
                                    {},
                                    { preserveScroll: true },
                                )
                            }
                        >
                            {t("Mark all as read", "সব পড়া হয়েছে")}
                        </Button>
                    )
                }
            >
                {list.data.length === 0 ? (
                    <Empty>
                        {t(
                            "No notifications yet.",
                            "এখনো কোনো নোটিফিকেশন নেই।",
                        )}
                    </Empty>
                ) : (
                    <ul className="mb-4 divide-y divide-border">
                        {list.data.map((item) => (
                            <li key={item.id}>
                                <button
                                    type="button"
                                    onClick={() => open(item)}
                                    className="flex w-full items-start gap-3 rounded-lg p-3 text-left transition-colors hover:bg-muted"
                                >
                                    <span
                                        aria-hidden
                                        className={cn(
                                            "mt-1.5 size-2 shrink-0 rounded-full",
                                            !item.is_read && "bg-primary",
                                        )}
                                    />
                                    <span className="min-w-0 flex-1">
                                        <span
                                            className={cn(
                                                "block break-words text-sm text-foreground",
                                                !item.is_read &&
                                                    "font-semibold",
                                            )}
                                        >
                                            {item.title}
                                            {!item.is_read && (
                                                <span className="sr-only">
                                                    {t(" (new)", " (নতুন)")}
                                                </span>
                                            )}
                                        </span>
                                        <span className="mt-0.5 block break-words text-sm text-muted-foreground">
                                            {item.message}
                                        </span>
                                        <span className="mt-1 block text-xs text-muted-foreground">
                                            {when(item.created_at)}
                                        </span>
                                    </span>
                                </button>
                            </li>
                        ))}
                    </ul>
                )}
                <Pagination items={list} />
            </Panel>
        </AdminPage>
    );
}
