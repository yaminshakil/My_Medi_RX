import { AdminPage, StatusTag } from "@/Components/admin/ui";
import { NotificationIcon, useTimeAgo } from "@/Components/notification-parts";
import {
    type NotificationItem,
    useNotificationTime,
} from "@/Components/NotificationBell";
import { Pagination } from "@/Components/pagination";
import { Empty, Panel } from "@/Components/patient/ui";
import { Button } from "@/Components/ui/button";
import { today, useText } from "@/lib/bilingual";
import { cn } from "@/lib/utils";
import { useWord } from "@/lib/words";
import type { PageProps } from "@inertiajs/core";
import { Link, router, usePage } from "@inertiajs/react";
import {
    ArrowRight,
    Bell,
    CheckCheck,
    MailCheck,
    MailOpen,
} from "lucide-react";

type Detail = {
    name: string;
    kind: "text" | "date" | "time" | "status";
    value: string;
};
type Item = NotificationItem & { details: Detail[] };
type Show = "all" | "unread" | "read";
type Props = { show: Show; total: number; list: { data: Item[] } };

const LABELS: Record<string, [english: string, bangla: string]> = {
    name: ["Name", "নাম"],
    patient: ["Patient", "রোগী"],
    doctor: ["Doctor", "ডাক্তার"],
    owner: ["Owner", "মালিক"],
    role: ["Account type", "অ্যাকাউন্টের ধরন"],
    email: ["Email", "ইমেইল"],
    phone: ["Phone", "ফোন"],
    address: ["Address", "ঠিকানা"],
    chamber: ["Chamber", "চেম্বার"],
    number: ["Number", "নম্বর"],
    registration: ["Registration no.", "নিবন্ধন নম্বর"],
    bmdc: ["BMDC no.", "বিএমডিসি নম্বর"],
    date: ["Date", "তারিখ"],
    time: ["Time", "সময়"],
    received: ["Received", "পাওয়ার তারিখ"],
    followup: ["Follow-up", "ফলো-আপ"],
    medicines: ["Medicines", "ওষুধের সংখ্যা"],
    status: ["Status now", "বর্তমান অবস্থা"],
};

function Details({ details }: { details: Detail[] }) {
    const { t, date, clock, number } = useText();
    const word = useWord();

    const show = ({ name, kind, value }: Detail) => {
        if (kind === "status") {
            return <StatusTag status={value} />;
        }
        if (kind === "date") {
            return date(value);
        }
        if (kind === "time") {
            return clock(value);
        }
        if (name === "medicines") {
            return number(Number(value));
        }

        return name === "role" ? word(value) : value;
    };

    return (
        <dl className="mt-3 grid grid-cols-2 gap-x-4 gap-y-3 rounded-lg border border-border bg-muted/40 p-3 lg:grid-cols-3">
            {details.map((detail) => (
                <div key={detail.name} className="min-w-0">
                    <dt className="text-xs text-muted-foreground">
                        {t(
                            ...(LABELS[detail.name] ?? [
                                detail.name,
                                detail.name,
                            ]),
                        )}
                    </dt>
                    <dd className="mt-0.5 text-sm font-medium break-words text-foreground">
                        {show(detail)}
                    </dd>
                </div>
            ))}
        </dl>
    );
}

function Entry({ item }: { item: Item }) {
    const { t } = useText();
    const when = useNotificationTime();
    const ago = useTimeAgo()(item.created_at);
    const mark = (as: "read" | "unread", onSuccess?: () => void) =>
        router.post(
            route(`notifications.${as}`, item.id),
            {},
            { preserveScroll: true, onSuccess },
        );
    const open = () => {
        const visit = () => item.url && router.visit(item.url);

        if (item.is_read) {
            visit();
        } else {
            mark("read", visit);
        }
    };

    return (
        <li
            className={cn(
                "flex gap-3 rounded-xl border p-4 sm:gap-4",
                item.is_read
                    ? "border-border"
                    : "border-primary/30 bg-primary/5 dark:bg-primary/10",
            )}
        >
            <NotificationIcon item={item} />
            <div className="min-w-0 flex-1">
                <div className="flex flex-wrap items-center gap-x-2 gap-y-1">
                    <h3
                        className={cn(
                            "text-sm break-words text-foreground sm:text-base",
                            item.is_read ? "font-medium" : "font-semibold",
                        )}
                    >
                        {item.title}
                    </h3>
                    {!item.is_read && (
                        <span className="rounded-full bg-primary px-2 py-0.5 text-xs font-medium text-primary-foreground">
                            {t("Unread", "পড়া হয়নি")}
                        </span>
                    )}
                </div>
                <p className="mt-1 text-sm break-words text-muted-foreground">
                    {item.message}
                </p>
                {item.details.length > 0 && <Details details={item.details} />}
                <div className="mt-3 flex flex-wrap items-center justify-between gap-2">
                    <time
                        dateTime={item.created_at ?? undefined}
                        className="text-xs text-muted-foreground"
                    >
                        {ago && `${ago} · `}
                        {when(item.created_at)}
                    </time>
                    <div className="flex flex-wrap gap-2">
                        <Button
                            variant="ghost"
                            size="sm"
                            onClick={() =>
                                mark(item.is_read ? "unread" : "read")
                            }
                        >
                            {item.is_read ? <MailOpen /> : <MailCheck />}
                            {item.is_read
                                ? t("Mark as unread", "পড়া হয়নি করুন")
                                : t("Mark as read", "পড়া হয়েছে করুন")}
                        </Button>
                        {item.url && (
                            <Button variant="outline" size="sm" onClick={open}>
                                {t("Open", "খুলুন")}
                                <ArrowRight />
                            </Button>
                        )}
                    </div>
                </div>
            </div>
        </li>
    );
}

/** Today, yesterday, or everything before that. */
function useGroups(items: Item[]) {
    const { t } = useText();
    const day = (value: string | number) =>
        new Intl.DateTimeFormat("en-CA", { timeZone: "Asia/Dhaka" }).format(
            new Date(value),
        );
    const yesterday = day(Date.parse(today()) - 12 * 60 * 60 * 1000);
    const names = [
        t("Today", "আজ"),
        t("Yesterday", "গতকাল"),
        t("Earlier", "আগের"),
    ];
    const groupOf = (item: Item) => {
        const on = item.created_at && day(item.created_at);

        return on === today() ? 0 : on === yesterday ? 1 : 2;
    };

    return names
        .map((name, index) => ({
            name,
            items: items.filter((item) => groupOf(item) === index),
        }))
        .filter((group) => group.items.length > 0);
}

export default function Index({ show, total, list }: Props) {
    const { t, number } = useText();
    const groups = useGroups(list.data);
    const unread = usePage<
        PageProps & { notifications: { unread_count: number } }
    >().props.notifications.unread_count;
    const tabs: [Show, string, number][] = [
        ["all", t("All", "সব"), total],
        ["unread", t("Unread", "পড়া হয়নি"), unread],
        ["read", t("Read", "পড়া হয়েছে"), total - unread],
    ];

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
            <Panel>
                <div className="mb-5 flex flex-wrap items-center justify-between gap-3">
                    <nav
                        aria-label={t("Show", "দেখান")}
                        className="flex max-w-full gap-1 overflow-x-auto rounded-lg bg-muted p-1"
                    >
                        {tabs.map(([key, label, count]) => (
                            <Link
                                key={key}
                                href={route(
                                    "notifications.index",
                                    key === "all" ? {} : { show: key },
                                )}
                                preserveScroll
                                aria-current={show === key ? "page" : undefined}
                                className={cn(
                                    "flex items-center gap-2 rounded-md px-3 py-1.5 text-sm font-medium whitespace-nowrap transition-colors",
                                    show === key
                                        ? "bg-background text-foreground shadow-sm"
                                        : "text-muted-foreground hover:text-foreground",
                                )}
                            >
                                {label}
                                <span className="text-xs">{number(count)}</span>
                            </Link>
                        ))}
                    </nav>
                    {unread > 0 && (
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
                            <CheckCheck />
                            {t("Mark all as read", "সব পড়া হয়েছে")}
                        </Button>
                    )}
                </div>
                {groups.length === 0 ? (
                    <Empty>
                        {show === "unread"
                            ? t(
                                  "You have read everything.",
                                  "আপনার সব নোটিফিকেশন পড়া হয়েছে।",
                              )
                            : show === "read"
                              ? t(
                                    "You have not read any notifications yet.",
                                    "এখনো কোনো নোটিফিকেশন পড়া হয়নি।",
                                )
                              : t(
                                    "No notifications yet.",
                                    "এখনো কোনো নোটিফিকেশন নেই।",
                                )}
                    </Empty>
                ) : (
                    <div className="mb-4 space-y-6">
                        {groups.map((group) => (
                            <section key={group.name}>
                                <h2 className="mb-2 text-sm font-semibold text-muted-foreground">
                                    {group.name}
                                </h2>
                                <ul className="space-y-3">
                                    {group.items.map((item) => (
                                        <Entry key={item.id} item={item} />
                                    ))}
                                </ul>
                            </section>
                        ))}
                    </div>
                )}
                <Pagination items={list} />
            </Panel>
        </AdminPage>
    );
}
