import { Empty, Panel } from "@/Components/patient/ui";
import { StatusTag } from "@/Components/pharmacy/labels";
import { Button } from "@/Components/ui/button";
import { useText } from "@/lib/bilingual";
import { Link } from "@inertiajs/react";
import {
    CalendarClock,
    ClipboardList,
    Clock3,
    type LucideIcon,
    PackageCheck,
    TriangleAlert,
} from "lucide-react";
import { type ReactNode } from "react";

export type Operations = {
    status: string | null;
    rejectionReason: string | null;
    expiryDays: number;
    expired: number;
    todayPrescriptions: number;
    pendingPrescriptions: number;
    medicinesDispensedToday: number;
    lowStockDrugs: number;
    expiringSoon: number;
    lowStockItems: {
        id: number;
        medicine_name: string;
        strength: string | null;
        stock_quantity: number;
        reorder_level: number;
    }[];
    expiringSoonItems: {
        id: number;
        medicine_name: string;
        strength: string | null;
        stock_quantity: number;
        expiry_date: string | null;
    }[];
    recentPrescriptions: {
        id: number;
        prescription_number: string | null;
        status: string;
        received_at: string | null;
    }[];
};

function Row({ href, children }: { href: string; children: ReactNode }) {
    return (
        <li>
            <Link
                href={href}
                className="flex items-center justify-between gap-3 rounded-md px-2 py-3 text-sm hover:bg-muted"
            >
                {children}
            </Link>
        </li>
    );
}

/** What a pharmacy needs to act on today. Every number opens the list behind it. */
export default function OperationsDashboard({
    operations,
}: {
    operations: Operations;
}) {
    const { t, number, dateTime, date } = useText();
    const stock = (status: string) =>
        route("admin.inventory.index", { stock_status: status });
    const orders = route("pharmacy.prescriptions.index");

    const counters: [string, number, LucideIcon, string][] = [
        [
            t("New prescriptions today", "আজকের নতুন প্রেসক্রিপশন"),
            operations.todayPrescriptions,
            ClipboardList,
            `${orders}?status=all`,
        ],
        [
            t("Waiting to be fulfilled", "ওষুধ দেওয়া বাকি"),
            operations.pendingPrescriptions,
            Clock3,
            orders,
        ],
        [
            t("Units dispensed today", "আজ দেওয়া ওষুধ (ইউনিট)"),
            operations.medicinesDispensedToday,
            PackageCheck,
            route("pharmacy.stock-history", { type: "dispensed" }),
        ],
        [
            t("Low-stock medicines", "স্টক কম"),
            operations.lowStockDrugs,
            TriangleAlert,
            stock("low"),
        ],
        [
            t(
                `Expiring within ${operations.expiryDays} days`,
                `${number(operations.expiryDays)} দিনে মেয়াদ শেষ`,
            ),
            operations.expiringSoon,
            CalendarClock,
            stock("expiring"),
        ],
    ];

    return (
        <>
            {operations.status !== "approved" && (
                <Panel
                    title={
                        operations.status === null
                            ? t(
                                  "Register your pharmacy",
                                  "আপনার ফার্মেসি নিবন্ধন করুন",
                              )
                            : operations.status === "suspended"
                              ? t(
                                    "Your pharmacy is suspended",
                                    "আপনার ফার্মেসি স্থগিত",
                                )
                              : operations.status === "rejected"
                                ? t(
                                      "Your pharmacy needs a change",
                                      "আপনার ফার্মেসির তথ্যে সংশোধন দরকার",
                                  )
                                : t(
                                      "Your pharmacy is waiting for approval",
                                      "আপনার ফার্মেসি অনুমোদনের অপেক্ষায়",
                                  )
                    }
                    hint={
                        operations.rejectionReason ??
                        t(
                            "Add your details, drug licence and pharmacist. Prescriptions open after an administrator approves them.",
                            "আপনার তথ্য, ড্রাগ লাইসেন্স ও ফার্মাসিস্ট যোগ করুন। অ্যাডমিন অনুমোদন দিলে প্রেসক্রিপশন চালু হবে।",
                        )
                    }
                    action={
                        <Button asChild>
                            <Link href={route("pharmacy.profile")}>
                                {t(
                                    "Open pharmacy profile",
                                    "ফার্মেসির প্রোফাইল খুলুন",
                                )}
                            </Link>
                        </Button>
                    }
                />
            )}
            {operations.expired > 0 && (
                <Link
                    href={stock("expired")}
                    className="rounded-lg border border-red-300 bg-red-50 px-4 py-3 text-sm font-medium text-red-900 hover:underline dark:border-red-800 dark:bg-red-950 dark:text-red-100"
                >
                    {t(
                        `${operations.expired} medicines have expired stock on the shelf. Remove it.`,
                        `${number(operations.expired)}টি ওষুধের মেয়াদোত্তীর্ণ স্টক তাকে আছে। সরিয়ে ফেলুন।`,
                    )}
                </Link>
            )}
            <section
                aria-label={t("Today", "আজ")}
                className="grid gap-4 sm:grid-cols-2 xl:grid-cols-5"
            >
                {counters.map(([label, value, Icon, href]) => (
                    <Link
                        key={label}
                        href={href}
                        className="flex items-center justify-between gap-4 rounded-xl border border-sidebar-border/70 bg-card p-5 hover:border-primary dark:border-sidebar-border"
                    >
                        <span>
                            <span className="block text-sm text-muted-foreground">
                                {label}
                            </span>
                            <span className="mt-2 block text-3xl font-semibold tabular-nums">
                                {number(value)}
                            </span>
                        </span>
                        <Icon
                            className="size-6 shrink-0 text-primary"
                            aria-hidden="true"
                        />
                    </Link>
                ))}
            </section>
            <div className="grid gap-4 xl:grid-cols-3">
                <Panel
                    title={t("Latest prescriptions", "সর্বশেষ প্রেসক্রিপশন")}
                >
                    {operations.recentPrescriptions.length === 0 ? (
                        <Empty>
                            {t(
                                "No prescriptions yet.",
                                "এখনো কোনো প্রেসক্রিপশন নেই।",
                            )}
                        </Empty>
                    ) : (
                        <ul className="divide-y">
                            {operations.recentPrescriptions.map((order) => (
                                <Row
                                    key={order.id}
                                    href={route(
                                        "pharmacy.prescriptions.show",
                                        order.id,
                                    )}
                                >
                                    <span>
                                        <span className="block font-medium">
                                            {order.prescription_number}
                                        </span>
                                        <span className="text-muted-foreground">
                                            {order.received_at &&
                                                dateTime(order.received_at)}
                                        </span>
                                    </span>
                                    <StatusTag status={order.status} />
                                </Row>
                            ))}
                        </ul>
                    )}
                </Panel>
                <Panel title={t("Low stock", "স্টক কম")}>
                    {operations.lowStockItems.length === 0 ? (
                        <Empty>
                            {t(
                                "Nothing is running low.",
                                "কোনো ওষুধের স্টক কম নেই।",
                            )}
                        </Empty>
                    ) : (
                        <ul className="divide-y">
                            {operations.lowStockItems.map((item) => (
                                <Row
                                    key={item.id}
                                    href={route(
                                        "admin.inventory.show",
                                        item.id,
                                    )}
                                >
                                    <span className="font-medium">
                                        {item.medicine_name} {item.strength}
                                    </span>
                                    <span className="whitespace-nowrap tabular-nums">
                                        {number(item.stock_quantity)}{" "}
                                        {t("left", "বাকি")}
                                    </span>
                                </Row>
                            ))}
                        </ul>
                    )}
                </Panel>
                <Panel title={t("Expiring soon", "মেয়াদ শেষের পথে")}>
                    {operations.expiringSoonItems.length === 0 ? (
                        <Empty>
                            {t(
                                "Nothing expires soon.",
                                "শিগগির কোনো ওষুধের মেয়াদ শেষ হচ্ছে না।",
                            )}
                        </Empty>
                    ) : (
                        <ul className="divide-y">
                            {operations.expiringSoonItems.map((item) => (
                                <Row
                                    key={item.id}
                                    href={route(
                                        "admin.inventory.show",
                                        item.id,
                                    )}
                                >
                                    <span className="font-medium">
                                        {item.medicine_name} {item.strength}
                                    </span>
                                    <span className="whitespace-nowrap">
                                        {item.expiry_date &&
                                            date(item.expiry_date)}
                                    </span>
                                </Row>
                            ))}
                        </ul>
                    )}
                </Panel>
            </div>
        </>
    );
}
