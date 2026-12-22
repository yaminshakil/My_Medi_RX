import { flagRules } from "@/Components/admin/monitor-text";
import {
    AdminPage,
    DataTable,
    Figure,
    StatusTag,
    Tag,
    useFilters,
    useStatusLabel,
} from "@/Components/admin/ui";
import { Pagination } from "@/Components/pagination";
import { Empty, Field, Panel, fieldClass } from "@/Components/patient/ui";
import { Button } from "@/Components/ui/button";
import { useText } from "@/lib/bilingual";
import { Link, router } from "@inertiajs/react";
import { ShieldAlert } from "lucide-react";
import { useState } from "react";

type Props = {
    prescriptions: {
        data: {
            id: number;
            number: string;
            patient: string | null;
            doctor: string | null;
            medicines: number;
            status: string;
            flags: {
                id: number;
                rule: string;
                severity: string;
                status: string;
            }[];
            created_at: string | null;
        }[];
    };
    filters: {
        search?: string;
        status?: string;
        flagged?: string;
        from?: string;
        to?: string;
    };
    summary: {
        today: number;
        month: number;
        openFlags: number;
        highFlags: number;
    };
};

export default function Index({ prescriptions, filters, summary }: Props) {
    const { t, number, dateTime } = useText();
    const label = useStatusLabel();
    const url = route("admin.prescription-monitor.index");
    const { values, set } = useFilters(url, {
        search: filters.search ?? "",
        status: filters.status ?? "",
        flagged: filters.flagged ?? "",
        from: filters.from ?? "",
        to: filters.to ?? "",
    });
    const [checking, setChecking] = useState(false);

    return (
        <AdminPage
            icon={ShieldAlert}
            title={t("Prescription monitoring", "প্রেসক্রিপশন পর্যবেক্ষণ")}
            intro={t(
                "Every prescription on the platform, and the ones that need a second look. A flag is a question, not proof of a mistake.",
                "প্ল্যাটফর্মের সব প্রেসক্রিপশন এবং যেগুলো আবার দেখা দরকার। চিহ্ন মানে প্রশ্ন, ভুলের প্রমাণ নয়।",
            )}
            href={url}
        >
            <div className="grid grid-cols-2 gap-4 lg:grid-cols-4">
                <Figure
                    label={t("Today", "আজ")}
                    value={number(summary.today)}
                />
                <Figure
                    label={t("This month", "এই মাসে")}
                    value={number(summary.month)}
                />
                <Figure
                    label={t("Flags to check", "দেখা বাকি চিহ্ন")}
                    value={number(summary.openFlags)}
                />
                <Figure
                    label={t("High importance", "বেশি গুরুত্বপূর্ণ")}
                    value={number(summary.highFlags)}
                />
            </div>
            <Panel
                title={t("Prescriptions", "প্রেসক্রিপশন")}
                action={
                    <Button
                        size="sm"
                        variant="outline"
                        disabled={checking}
                        onClick={() =>
                            router.post(
                                route("admin.prescription-monitor.scan"),
                                {},
                                {
                                    preserveScroll: true,
                                    onStart: () => setChecking(true),
                                    onFinish: () => setChecking(false),
                                },
                            )
                        }
                    >
                        {checking
                            ? t("Checking…", "যাচাই হচ্ছে…")
                            : t("Check again now", "এখন আবার যাচাই করুন")}
                    </Button>
                }
            >
                <div className="mb-4 grid gap-4 sm:grid-cols-2 lg:grid-cols-3 2xl:grid-cols-5">
                    <Field label={t("Search", "খুঁজুন")}>
                        <input
                            type="search"
                            className={fieldClass}
                            value={values.search}
                            placeholder={t(
                                "Number, doctor, patient",
                                "নম্বর, ডাক্তার, রোগী",
                            )}
                            onChange={(event) =>
                                set("search", event.target.value, 400)
                            }
                        />
                    </Field>
                    <Field label={t("Flags", "চিহ্ন")}>
                        <select
                            className={fieldClass}
                            value={values.flagged}
                            onChange={(event) =>
                                set("flagged", event.target.value)
                            }
                        >
                            <option value="">
                                {t("All prescriptions", "সব প্রেসক্রিপশন")}
                            </option>
                            <option value="open">
                                {t("To check", "দেখা বাকি")}
                            </option>
                            <option value="any">
                                {t("Ever flagged", "কখনো চিহ্নিত")}
                            </option>
                        </select>
                    </Field>
                    <Field label={t("Status", "অবস্থা")}>
                        <select
                            className={fieldClass}
                            value={values.status}
                            onChange={(event) =>
                                set("status", event.target.value)
                            }
                        >
                            <option value="">{t("All", "সব")}</option>
                            {[
                                "draft",
                                "issued",
                                "completed",
                                "cancelled",
                                "deleted",
                            ].map((status) => (
                                <option key={status} value={status}>
                                    {label(status)}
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
                {prescriptions.data.length === 0 ? (
                    <Empty>
                        {t(
                            "No prescription matches.",
                            "মিলে যায় এমন প্রেসক্রিপশন নেই।",
                        )}
                    </Empty>
                ) : (
                    <DataTable
                        heads={[
                            t("Number", "নম্বর"),
                            t("Doctor", "ডাক্তার"),
                            t("Patient", "রোগী"),
                            t("Medicines", "ওষুধ"),
                            t("Status", "অবস্থা"),
                            t("Flags", "চিহ্ন"),
                            "",
                        ]}
                    >
                        {prescriptions.data.map((item) => (
                            <tr key={item.id}>
                                <td className="whitespace-nowrap">
                                    <Link
                                        className="font-medium text-primary hover:underline"
                                        href={route(
                                            "admin.prescription-monitor.show",
                                            item.id,
                                        )}
                                    >
                                        {item.number}
                                    </Link>
                                    <p className="text-xs text-muted-foreground">
                                        {item.created_at &&
                                            dateTime(item.created_at)}
                                    </p>
                                </td>
                                <td>{item.doctor ?? "—"}</td>
                                <td>{item.patient ?? "—"}</td>
                                <td>{number(item.medicines)}</td>
                                <td>
                                    <StatusTag status={item.status} />
                                </td>
                                <td>
                                    <div className="flex flex-wrap gap-1">
                                        {item.flags.map((flag) => (
                                            <Tag
                                                key={flag.id}
                                                tone={
                                                    flag.status !== "open"
                                                        ? "plain"
                                                        : flag.severity ===
                                                            "high"
                                                          ? "bad"
                                                          : flag.severity ===
                                                              "medium"
                                                            ? "warn"
                                                            : "info"
                                                }
                                            >
                                                {t(
                                                    ...(flagRules[flag.rule] ??
                                                        flagRules.manual),
                                                )}
                                            </Tag>
                                        ))}
                                    </div>
                                </td>
                                <td>
                                    <Button asChild size="sm" variant="outline">
                                        <Link
                                            href={route(
                                                "admin.prescription-monitor.show",
                                                item.id,
                                            )}
                                        >
                                            {t("Open", "খুলুন")}
                                        </Link>
                                    </Button>
                                </td>
                            </tr>
                        ))}
                    </DataTable>
                )}
                <Pagination items={prescriptions} />
            </Panel>
        </AdminPage>
    );
}
