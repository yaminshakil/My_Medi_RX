import { type Message, Notice, PageIntro } from "@/Components/patient/ui";
import { Badge } from "@/Components/ui/badge";
import AppLayout from "@/Layouts/app-layout";
import { useText } from "@/lib/bilingual";
import { cn } from "@/lib/utils";
import { Head, router, usePage } from "@inertiajs/react";
import { type LucideIcon } from "lucide-react";
import { type ReactNode, useEffect, useRef, useState } from "react";

type Flash = { message?: { success?: string; error?: string } };

/** What the last action answered, in place of a pop-up. */
export function useFlash(): Message {
    const { flash } = usePage().props as unknown as { flash?: Flash };

    if (flash?.message?.error) {
        return { kind: "bad", text: flash.message.error };
    }

    return flash?.message?.success
        ? { kind: "good", text: flash.message.success }
        : null;
}

export function AdminPage({
    icon,
    title,
    intro,
    href,
    parent,
    children,
}: {
    icon: LucideIcon;
    title: string;
    intro: ReactNode;
    href: string;
    parent?: { title: string; href: string };
    children: ReactNode;
}) {
    const flash = useFlash();

    return (
        <AppLayout breadcrumbs={[...(parent ? [parent] : []), { title, href }]}>
            <Head title={title} />
            <div className="mx-auto w-full max-w-7xl space-y-6 p-4 sm:p-6">
                <PageIntro icon={icon} title={title}>
                    {intro}
                </PageIntro>
                <Notice message={flash} />
                {children}
            </div>
        </AppLayout>
    );
}

const TONES = {
    good: "border-emerald-300 bg-emerald-50 text-emerald-900 dark:border-emerald-800 dark:bg-emerald-950 dark:text-emerald-100",
    warn: "border-amber-300 bg-amber-50 text-amber-900 dark:border-amber-800 dark:bg-amber-950 dark:text-amber-100",
    bad: "border-rose-300 bg-rose-50 text-rose-900 dark:border-rose-800 dark:bg-rose-950 dark:text-rose-100",
    info: "border-sky-300 bg-sky-50 text-sky-900 dark:border-sky-800 dark:bg-sky-950 dark:text-sky-100",
    plain: "border-border bg-muted text-foreground",
};

export type Tone = keyof typeof TONES;

export function Tag({ tone, children }: { tone: Tone; children: ReactNode }) {
    return (
        <Badge variant="outline" className={cn("rounded-full", TONES[tone])}>
            {children}
        </Badge>
    );
}

type Label = [english: string, bangla: string, tone: Tone];

const STATUSES: Record<string, Label> = {
    pending: ["Waiting", "অপেক্ষায়", "warn"],
    approved: ["Approved", "অনুমোদিত", "good"],
    rejected: ["Rejected", "বাতিল", "bad"],
    active: ["Active", "সক্রিয়", "good"],
    inactive: ["Inactive", "নিষ্ক্রিয়", "plain"],
    suspended: ["Suspended", "স্থগিত", "bad"],
    draft: ["Draft", "খসড়া", "plain"],
    scheduled: ["Scheduled", "নির্ধারিত", "info"],
    published: ["Published", "প্রকাশিত", "good"],
    ended: ["Ended", "শেষ", "plain"],
    confirmed: ["Confirmed", "নিশ্চিত", "good"],
    absent: ["Did not come", "অনুপস্থিত", "warn"],
    received: ["Received", "এসেছে", "info"],
    processing: ["Being prepared", "প্রস্তুত হচ্ছে", "warn"],
    dispensed: ["Dispensed", "দেওয়া হয়েছে", "good"],
    issued: ["Issued", "ইস্যু হয়েছে", "good"],
    completed: ["Completed", "সম্পন্ন", "good"],
    cancelled: ["Cancelled", "বাতিল", "plain"],
    deleted: ["Deleted", "মুছে ফেলা", "bad"],
    open: ["To check", "দেখা বাকি", "warn"],
    resolved: ["Resolved", "সমাধান হয়েছে", "good"],
    dismissed: ["No problem", "সমস্যা নেই", "plain"],
    low: ["Low", "কম", "info"],
    medium: ["Medium", "মাঝারি", "warn"],
    high: ["High", "বেশি", "bad"],
    info: ["Info", "তথ্য", "plain"],
    warning: ["Warning", "সতর্কতা", "warn"],
    error: ["Error", "ত্রুটি", "bad"],
};

export function useStatusLabel() {
    const { t } = useText();

    return (status: string) =>
        STATUSES[status] ? t(STATUSES[status][0], STATUSES[status][1]) : status;
}

export function StatusTag({ status }: { status: string }) {
    const label = useStatusLabel();

    return <Tag tone={STATUSES[status]?.[2] ?? "plain"}>{label(status)}</Tag>;
}

export function Problem({ children }: { children?: ReactNode }) {
    return children ? (
        <span
            role="alert"
            className="text-xs font-normal text-rose-700 dark:text-rose-300"
        >
            {children}
        </span>
    ) : null;
}

/** A number with its name; no chart needed. */
export function Figure({
    label,
    value,
    note,
}: {
    label: string;
    value: ReactNode;
    note?: ReactNode;
}) {
    return (
        <div className="min-w-0 rounded-xl border border-sidebar-border/70 bg-card p-4 dark:border-sidebar-border">
            <p className="text-sm text-muted-foreground">{label}</p>
            <p className="mt-1 text-2xl font-semibold break-words text-foreground">
                {value}
            </p>
            {note && (
                <p className="mt-1 text-xs text-muted-foreground">{note}</p>
            )}
        </div>
    );
}

export function DataTable({
    heads,
    children,
}: {
    heads: ReactNode[];
    children: ReactNode;
}) {
    return (
        <div className="overflow-x-auto">
            <table className="w-full text-left text-sm text-foreground">
                <thead>
                    <tr className="border-b text-muted-foreground">
                        {heads.map((head, index) => (
                            <th
                                key={index}
                                scope="col"
                                className="px-3 py-2 font-medium whitespace-nowrap first:pl-0"
                            >
                                {head}
                            </th>
                        ))}
                    </tr>
                </thead>
                <tbody className="divide-y [&_td]:px-3 [&_td]:py-3 [&_td]:align-top [&_td:first-child]:pl-0">
                    {children}
                </tbody>
            </table>
        </div>
    );
}

/** Filters that reload the list; typing waits a moment first. */
export function useFilters<T extends Record<string, string | undefined>>(
    url: string,
    initial: T,
) {
    const [values, setValues] = useState<T>(initial);
    const timer = useRef<ReturnType<typeof setTimeout>>(undefined);

    useEffect(() => () => clearTimeout(timer.current), []);

    const set = (key: keyof T, value: string, wait = 0) => {
        const next = { ...values, [key]: value };
        setValues(next);
        clearTimeout(timer.current);
        timer.current = setTimeout(
            () =>
                router.get(
                    url,
                    Object.fromEntries(
                        Object.entries(next).filter(([, item]) => item),
                    ) as Record<string, string>,
                    {
                        preserveState: true,
                        preserveScroll: true,
                        replace: true,
                    },
                ),
            wait,
        );
    };

    return { values, set };
}

/** An ISO time as Bangladesh time for a date-and-time field. */
export function forInput(value: string | null): string {
    return value
        ? new Intl.DateTimeFormat("sv-SE", {
              timeZone: "Asia/Dhaka",
              dateStyle: "short",
              timeStyle: "short",
          })
              .format(new Date(value))
              .replace(" ", "T")
        : "";
}
