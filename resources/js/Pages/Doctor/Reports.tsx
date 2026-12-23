import { Empty, PageIntro, Panel } from "@/Components/patient/ui";
import { Badge } from "@/Components/ui/badge";
import { Button } from "@/Components/ui/button";
import { Input } from "@/Components/ui/input";
import { Label } from "@/Components/ui/label";
import AppLayout from "@/Layouts/app-layout";
import { useText } from "@/lib/bilingual";
import { Head, Link } from "@inertiajs/react";
import { ChartColumn, Download, Flag } from "lucide-react";
import { useState } from "react";

type Summary = {
    patients: number;
    prescriptions: number;
    new_visits: number;
    follow_up_visits: number;
};

type Props = {
    report: {
        daily: Summary;
        monthly: Summary;
        adherence: {
            period_days: number;
            taken: number;
            missed: number;
            skipped: number;
            percentage: number | null;
        };
        patient_adherence: {
            patient_id: number;
            patient_name: string;
            patient_number: string;
            taken: number;
            missed: number;
            percentage: number;
        }[];
        recent_prescriptions: {
            id: number;
            prescription_number: string;
            diagnosis: string | null;
            is_followup: boolean;
            created_at: string;
            patient: { name: string } | null;
        }[];
    };
    followUps: {
        id: number;
        patient_id: number;
        patient: string;
        note: string;
        follow_up_on: string | null;
    }[];
};

export default function Reports({ report, followUps }: Props) {
    const { t, number, date, dateTime } = useText();
    const [from, setFrom] = useState("");
    const [to, setTo] = useState("");
    const { adherence } = report;
    const title = t("Statistics and reports", "পরিসংখ্যান ও রিপোর্ট");
    const rows: [string, keyof Summary][] = [
        [t("Patients seen", "রোগী দেখা"), "patients"],
        [t("New visits", "নতুন রোগী"), "new_visits"],
        [t("Follow-ups", "ফলো-আপ"), "follow_up_visits"],
        [t("Prescriptions", "প্রেসক্রিপশন"), "prescriptions"],
    ];

    return (
        <AppLayout breadcrumbs={[{ title, href: "/doctor/reports" }]}>
            <Head title={title} />
            <div className="flex flex-1 flex-col gap-6 p-4 md:p-6">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <PageIntro icon={ChartColumn} title={title}>
                        {t(
                            "Only your own patients and issued prescriptions are counted.",
                            "শুধু আপনার রোগী ও ইস্যু করা প্রেসক্রিপশন গণনা হয়।",
                        )}
                    </PageIntro>
                    <div className="flex flex-wrap items-end gap-2">
                        <div className="grid gap-1">
                            <Label htmlFor="from">{t("From", "শুরু")}</Label>
                            <Input
                                id="from"
                                type="date"
                                value={from}
                                max={to || undefined}
                                onChange={(event) =>
                                    setFrom(event.target.value)
                                }
                            />
                        </div>
                        <div className="grid gap-1">
                            <Label htmlFor="to">{t("To", "শেষ")}</Label>
                            <Input
                                id="to"
                                type="date"
                                value={to}
                                min={from || undefined}
                                onChange={(event) => setTo(event.target.value)}
                            />
                        </div>
                        {(["pdf", "csv"] as const).map((format) => (
                            <Button key={format} variant="outline" asChild>
                                <a
                                    href={route("doctor.reports.export", {
                                        format,
                                        ...(from && { from }),
                                        ...(to && { to }),
                                    })}
                                    target="_blank"
                                    rel="noreferrer"
                                >
                                    <Download
                                        className="size-4"
                                        aria-hidden="true"
                                    />
                                    {format.toUpperCase()}
                                </a>
                            </Button>
                        ))}
                    </div>
                </div>

                <div className="grid gap-6 lg:grid-cols-2">
                    {(
                        [
                            [t("Today", "আজ"), report.daily],
                            [t("This month", "এই মাস"), report.monthly],
                        ] as [string, Summary][]
                    ).map(([name, summary]) => (
                        <Panel key={name} title={name}>
                            <dl className="grid grid-cols-2 gap-4">
                                {rows.map(([label, key]) => (
                                    <div key={key}>
                                        <dt className="text-sm text-muted-foreground">
                                            {label}
                                        </dt>
                                        <dd className="text-2xl font-semibold text-foreground">
                                            {number(summary[key])}
                                        </dd>
                                    </div>
                                ))}
                            </dl>
                        </Panel>
                    ))}
                </div>

                <div className="grid gap-6 lg:grid-cols-2">
                    <Panel
                        title={t(
                            "Do patients take their medicines?",
                            "রোগীরা কি ওষুধ খাচ্ছেন?",
                        )}
                        hint={t(
                            `Last ${adherence.period_days} days, medicines you prescribed`,
                            `গত ${number(adherence.period_days)} দিন, আপনার দেওয়া ওষুধ`,
                        )}
                    >
                        {adherence.percentage === null ? (
                            <Empty>
                                {t(
                                    "No doses marked yet.",
                                    "এখনো কোনো ডোজ চিহ্নিত হয়নি।",
                                )}
                            </Empty>
                        ) : (
                            <>
                                <p className="text-3xl font-semibold text-foreground">
                                    {number(adherence.percentage)}%
                                </p>
                                <p className="mt-1 text-sm text-muted-foreground">
                                    {number(adherence.taken)}{" "}
                                    {t("taken", "নেওয়া")} ·{" "}
                                    {number(adherence.missed)}{" "}
                                    {t("missed", "বাদ")} ·{" "}
                                    {number(adherence.skipped)}{" "}
                                    {t("skipped", "নেওয়া হয়নি")}
                                </p>
                                <ul className="mt-4 grid gap-3">
                                    {report.patient_adherence.map((patient) => (
                                        <li
                                            key={patient.patient_id}
                                            className="text-sm"
                                        >
                                            <div className="flex justify-between gap-3">
                                                <Link
                                                    href={route(
                                                        "patients.show",
                                                        patient.patient_id,
                                                    )}
                                                    className="font-medium text-foreground underline-offset-2 hover:underline"
                                                >
                                                    {patient.patient_name}
                                                </Link>
                                                <span>
                                                    {number(patient.percentage)}
                                                    %
                                                </span>
                                            </div>
                                            <div className="mt-1 h-2 overflow-hidden rounded-full bg-muted">
                                                <div
                                                    className="h-full rounded-full bg-emerald-600"
                                                    style={{
                                                        width: `${patient.percentage}%`,
                                                    }}
                                                />
                                            </div>
                                        </li>
                                    ))}
                                </ul>
                            </>
                        )}
                    </Panel>

                    <Panel
                        title={t(
                            "Flagged for follow-up",
                            "ফলো-আপের জন্য চিহ্নিত",
                        )}
                        hint={t(
                            "From your private notes",
                            "আপনার ব্যক্তিগত নোট থেকে",
                        )}
                    >
                        {followUps.length === 0 ? (
                            <Empty>
                                {t(
                                    "Nothing flagged. You can flag a note on a patient's page.",
                                    "কিছু চিহ্নিত নেই। রোগীর পাতায় নোট চিহ্নিত করতে পারেন।",
                                )}
                            </Empty>
                        ) : (
                            <ul className="divide-y divide-border">
                                {followUps.map((item) => (
                                    <li key={item.id} className="py-3 text-sm">
                                        <div className="flex flex-wrap justify-between gap-2">
                                            <Link
                                                href={route(
                                                    "patients.show",
                                                    item.patient_id,
                                                )}
                                                className="flex items-center gap-1.5 font-medium text-foreground underline-offset-2 hover:underline"
                                            >
                                                <Flag
                                                    className="size-4 text-amber-600 dark:text-amber-400"
                                                    aria-hidden="true"
                                                />
                                                {item.patient}
                                            </Link>
                                            {item.follow_up_on && (
                                                <span>
                                                    {date(item.follow_up_on)}
                                                </span>
                                            )}
                                        </div>
                                        <p className="mt-1 text-muted-foreground">
                                            {item.note}
                                        </p>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </Panel>
                </div>

                <Panel
                    title={t("Latest prescriptions", "সর্বশেষ প্রেসক্রিপশন")}
                    hint={t(
                        "The CSV file has every prescription.",
                        "সিএসভি ফাইলে সব প্রেসক্রিপশন আছে।",
                    )}
                >
                    {report.recent_prescriptions.length === 0 ? (
                        <Empty>
                            {t(
                                "No prescriptions yet.",
                                "এখনো কোনো প্রেসক্রিপশন নেই।",
                            )}
                        </Empty>
                    ) : (
                        <ul className="divide-y divide-border">
                            {report.recent_prescriptions.map((item) => (
                                <li
                                    key={item.id}
                                    className="flex flex-wrap items-center justify-between gap-2 py-3 text-sm"
                                >
                                    <span>
                                        <span className="font-medium text-foreground">
                                            {item.patient?.name}
                                        </span>
                                        <span className="block text-muted-foreground">
                                            {item.prescription_number}
                                            {item.diagnosis &&
                                                ` · ${item.diagnosis}`}
                                        </span>
                                    </span>
                                    <span className="flex items-center gap-2 text-muted-foreground">
                                        <Badge variant="outline">
                                            {item.is_followup
                                                ? t("Follow-up", "ফলো-আপ")
                                                : t("New", "নতুন")}
                                        </Badge>
                                        {dateTime(item.created_at)}
                                    </span>
                                </li>
                            ))}
                        </ul>
                    )}
                </Panel>
            </div>
        </AppLayout>
    );
}
