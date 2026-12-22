import {
    AdminPage,
    DataTable,
    Figure,
    StatusTag,
    useFilters,
    useStatusLabel,
} from "@/Components/admin/ui";
import { Pagination } from "@/Components/pagination";
import { Empty, Field, Panel, fieldClass } from "@/Components/patient/ui";
import { useText } from "@/lib/bilingual";
import { ScrollText } from "lucide-react";

type Props = {
    logs: {
        data: {
            id: number;
            category: string;
            level: string;
            action: string;
            description: string | null;
            user_name: string | null;
            details: Record<string, unknown> | null;
            ip_address: string | null;
            created_at: string;
        }[];
    };
    filters: Record<string, string | undefined>;
    categories: string[];
    server: {
        php: string;
        laravel: string;
        debug: boolean;
        maintenance: boolean;
        diskFree: number | null;
        failedJobs: number | null;
        waitingJobs: number | null;
        scheduleRanAt: string | null;
        errorsToday: number;
        failedSignIns: number;
    };
};

export default function SystemLogs({
    logs,
    filters,
    categories,
    server,
}: Props) {
    const { t, number, dateTime } = useText();
    const label = useStatusLabel();
    const url = route("admin.system-logs");
    const { values, set } = useFilters(url, {
        category: filters.category ?? "",
        level: filters.level ?? "",
        search: filters.search ?? "",
        from: filters.from ?? "",
        to: filters.to ?? "",
    });
    const names: Record<string, string> = {
        admin: t("Staff actions", "স্টাফের কাজ"),
        security: t("Security", "নিরাপত্তা"),
        prescription: t("Prescriptions", "প্রেসক্রিপশন"),
        error: t("Errors", "ত্রুটি"),
        server: t("Server", "সার্ভার"),
    };
    const count = (value: number | null) =>
        value === null ? "—" : number(value);

    return (
        <AdminPage
            icon={ScrollText}
            title={t("System logs", "সিস্টেম লগ")}
            intro={t(
                "Errors, sign-ins, server tasks and what staff changed. Entries are kept for one year.",
                "ত্রুটি, সাইন-ইন, সার্ভারের কাজ ও স্টাফরা যা বদলেছেন। তথ্য এক বছর রাখা হয়।",
            )}
            href={url}
        >
            <div className="grid grid-cols-2 gap-4 lg:grid-cols-4">
                <Figure
                    label={t("Errors today", "আজকের ত্রুটি")}
                    value={number(server.errorsToday)}
                />
                <Figure
                    label={t("Failed sign-ins today", "আজকের ব্যর্থ সাইন-ইন")}
                    value={number(server.failedSignIns)}
                />
                <Figure
                    label={t("Failed tasks", "ব্যর্থ কাজ")}
                    value={count(server.failedJobs)}
                    note={t(
                        `${count(server.waitingJobs)} waiting`,
                        `${count(server.waitingJobs)}টি অপেক্ষায়`,
                    )}
                />
                <Figure
                    label={t("Free disk space", "খালি জায়গা")}
                    value={
                        server.diskFree === null
                            ? "—"
                            : `${number(server.diskFree)} GB`
                    }
                    note={`PHP ${server.php} · Laravel ${server.laravel}`}
                />
            </div>
            <p className="text-sm text-muted-foreground">
                {server.scheduleRanAt
                    ? t(
                          `Scheduled tasks last ran: ${dateTime(server.scheduleRanAt)}`,
                          `নির্ধারিত কাজ সর্বশেষ চলেছে: ${dateTime(server.scheduleRanAt)}`,
                      )
                    : t(
                          "Scheduled tasks have not run yet. Add the scheduled task in your hosting panel.",
                          "নির্ধারিত কাজ এখনো চলেনি। হোস্টিং প্যানেলে scheduled task যোগ করুন।",
                      )}
                {server.debug &&
                    t(
                        " Debug mode is on; turn it off on the live site.",
                        " Debug mode চালু আছে; লাইভ সাইটে বন্ধ রাখুন।",
                    )}
            </p>
            <Panel title={t("Entries", "তালিকা")}>
                <div className="mb-4 grid gap-4 sm:grid-cols-2 lg:grid-cols-3 2xl:grid-cols-5">
                    <Field label={t("Search", "খুঁজুন")}>
                        <input
                            type="search"
                            className={fieldClass}
                            value={values.search}
                            onChange={(event) =>
                                set("search", event.target.value, 400)
                            }
                        />
                    </Field>
                    <Field label={t("Kind", "ধরন")}>
                        <select
                            className={fieldClass}
                            value={values.category}
                            onChange={(event) =>
                                set("category", event.target.value)
                            }
                        >
                            <option value="">{t("All", "সব")}</option>
                            {categories.map((category) => (
                                <option key={category} value={category}>
                                    {names[category] ?? category}
                                </option>
                            ))}
                        </select>
                    </Field>
                    <Field label={t("Level", "মাত্রা")}>
                        <select
                            className={fieldClass}
                            value={values.level}
                            onChange={(event) =>
                                set("level", event.target.value)
                            }
                        >
                            <option value="">{t("All", "সব")}</option>
                            {["info", "warning", "error"].map((level) => (
                                <option key={level} value={level}>
                                    {label(level)}
                                </option>
                            ))}
                        </select>
                    </Field>
                    <Field label={t("From", "শুরু")}>
                        <input
                            type="date"
                            className={fieldClass}
                            value={values.from}
                            onChange={(event) =>
                                set("from", event.target.value)
                            }
                        />
                    </Field>
                    <Field label={t("To", "শেষ")}>
                        <input
                            type="date"
                            className={fieldClass}
                            value={values.to}
                            onChange={(event) => set("to", event.target.value)}
                        />
                    </Field>
                </div>
                {logs.data.length === 0 ? (
                    <Empty>
                        {t("No entry matches.", "মিলে যায় এমন কিছু নেই।")}
                    </Empty>
                ) : (
                    <DataTable
                        heads={[
                            t("Time", "সময়"),
                            t("Kind", "ধরন"),
                            t("What happened", "কী হয়েছে"),
                            t("Person", "ব্যক্তি"),
                            t("Level", "মাত্রা"),
                        ]}
                    >
                        {logs.data.map((log) => (
                            <tr key={log.id}>
                                <td className="whitespace-nowrap">
                                    {dateTime(log.created_at)}
                                </td>
                                <td className="whitespace-nowrap">
                                    {names[log.category] ?? log.category}
                                </td>
                                <td className="min-w-64">
                                    <p className="font-medium">{log.action}</p>
                                    <p className="text-xs break-words text-muted-foreground">
                                        {log.description}
                                    </p>
                                    {log.details &&
                                        Object.keys(log.details).length > 0 && (
                                            <details className="mt-1 text-xs text-muted-foreground">
                                                <summary className="cursor-pointer">
                                                    {t("Details", "বিস্তারিত")}
                                                </summary>
                                                <pre className="mt-1 max-w-xl break-all whitespace-pre-wrap">
                                                    {JSON.stringify(
                                                        log.details,
                                                        null,
                                                        2,
                                                    )}
                                                </pre>
                                            </details>
                                        )}
                                </td>
                                <td>
                                    {log.user_name ?? "—"}
                                    <span className="block text-xs text-muted-foreground">
                                        {log.ip_address}
                                    </span>
                                </td>
                                <td>
                                    <StatusTag status={log.level} />
                                </td>
                            </tr>
                        ))}
                    </DataTable>
                )}
                <Pagination items={logs} />
            </Panel>
        </AdminPage>
    );
}
