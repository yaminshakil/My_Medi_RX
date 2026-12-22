import { AdminPage, DataTable, Figure } from "@/Components/admin/ui";
import { Empty, Panel } from "@/Components/patient/ui";
import { Button } from "@/Components/ui/button";
import { useText } from "@/lib/bilingual";
import { Link } from "@inertiajs/react";
import { ChartColumn } from "lucide-react";
import { type ReactNode } from "react";
import {
    Bar,
    BarChart,
    CartesianGrid,
    Legend,
    Line,
    LineChart,
    ResponsiveContainer,
    Tooltip,
    XAxis,
    YAxis,
} from "recharts";

type Row = Record<string, string | number | null> & { date: string };

type Props = {
    report: {
        interval: string;
        from: string;
        growth: {
            totalPatients: number;
            totalDoctors: number;
            approvedDoctors: number;
            series: Row[];
        };
        prescriptions: {
            total: number;
            inPeriod: number;
            scans: number;
            redeemed: number;
            scanSources: Record<string, number>;
            series: Row[];
        };
        regions: { region: string | null; total: number }[];
        adherence: {
            rate: number | null;
            taken: number;
            missed: number;
            skipped: number;
            patients: number;
            finishedCourses: number;
            completedCourses: number;
            completionRate: number | null;
            completedFrom: number;
            series: Row[];
        };
    };
    canExport: boolean;
};

type Series = { key: string; name: string; color: string };

/** Slots of a palette checked for colour-blind readers, light and dark. */
const COLORS =
    "[--series-1:#257de0] [--series-2:#f47230] dark:[--series-1:#338ced] dark:[--series-2:#e76624]";

const tooltipStyle = {
    backgroundColor: "var(--card)",
    border: "1px solid var(--border)",
    borderRadius: 8,
    color: "var(--foreground)",
};

function Trend({
    rows,
    series,
    label,
    percent = false,
}: {
    rows: Row[];
    series: Series[];
    label: (date: string) => string;
    percent?: boolean;
}) {
    const { t, number } = useText();
    const show = (value: unknown) =>
        value === null || value === undefined
            ? "—"
            : `${number(Number(value))}${percent ? "%" : ""}`;
    const axis = { fontSize: 12, fill: "var(--muted-foreground)" };
    const shared = (
        <>
            <CartesianGrid vertical={false} stroke="var(--border)" />
            <XAxis
                dataKey="date"
                tickFormatter={label}
                tick={axis}
                tickLine={false}
                axisLine={{ stroke: "var(--border)" }}
                minTickGap={24}
            />
            <YAxis
                width={44}
                allowDecimals={false}
                domain={percent ? [0, 100] : [0, "auto"]}
                tickFormatter={show}
                tick={axis}
                tickLine={false}
                axisLine={false}
            />
            <Tooltip
                contentStyle={tooltipStyle}
                itemStyle={{ color: "var(--foreground)" }}
                labelFormatter={(value) => label(String(value))}
                formatter={(value) => show(value)}
                cursor={
                    percent
                        ? { stroke: "var(--muted-foreground)" }
                        : { fill: "var(--muted)", opacity: 0.5 }
                }
            />
            {series.length > 1 && (
                <Legend
                    itemSorter={null}
                    formatter={(value) => (
                        <span className="text-sm text-foreground">{value}</span>
                    )}
                />
            )}
        </>
    );
    const margin = { top: 8, right: 8, bottom: 0, left: 0 };

    return (
        <>
            <div className={`h-64 w-full ${COLORS}`}>
                <ResponsiveContainer width="100%" height="100%">
                    {percent ? (
                        <LineChart data={rows} margin={margin}>
                            {shared}
                            {series.map((item) => (
                                <Line
                                    key={item.key}
                                    dataKey={item.key}
                                    name={item.name}
                                    stroke={item.color}
                                    strokeWidth={2}
                                    dot={{ r: 3, fill: item.color }}
                                    activeDot={{ r: 5 }}
                                    isAnimationActive={false}
                                />
                            ))}
                        </LineChart>
                    ) : (
                        <BarChart data={rows} margin={margin} barGap={2}>
                            {shared}
                            {series.map((item) => (
                                <Bar
                                    key={item.key}
                                    dataKey={item.key}
                                    name={item.name}
                                    fill={item.color}
                                    radius={[4, 4, 0, 0]}
                                    maxBarSize={24}
                                    isAnimationActive={false}
                                />
                            ))}
                        </BarChart>
                    )}
                </ResponsiveContainer>
            </div>
            <details className="mt-3 text-sm text-muted-foreground">
                <summary className="cursor-pointer">
                    {t("Show as a table", "টেবিলে দেখুন")}
                </summary>
                <div className="mt-2 max-h-72 overflow-y-auto">
                    <DataTable
                        heads={[
                            t("From", "শুরু"),
                            ...series.map((item) => item.name),
                        ]}
                    >
                        {rows.map((row) => (
                            <tr key={row.date}>
                                <td>{label(row.date)}</td>
                                {series.map((item) => (
                                    <td key={item.key}>
                                        {show(row[item.key])}
                                    </td>
                                ))}
                            </tr>
                        ))}
                    </DataTable>
                </div>
            </details>
        </>
    );
}

function Figures({ children }: { children: ReactNode }) {
    return (
        <div className="grid grid-cols-2 gap-4 lg:grid-cols-4">{children}</div>
    );
}

export default function Analytics({ report, canExport }: Props) {
    const { t, number, isBangla, date } = useText();
    const { growth, prescriptions, adherence, regions, interval } = report;
    const names: Record<string, string> = {
        daily: t("Daily", "দৈনিক"),
        weekly: t("Weekly", "সাপ্তাহিক"),
        monthly: t("Monthly", "মাসিক"),
    };
    const label = (value: string) =>
        new Intl.DateTimeFormat(isBangla ? "bn-BD" : "en-GB", {
            timeZone: "UTC",
            month: "short",
            ...(interval === "monthly"
                ? { year: "2-digit" }
                : { day: "numeric" }),
        }).format(new Date(value));
    const since = t(`since ${date(report.from)}`, `${date(report.from)} থেকে`);
    const percent = (value: number | null) =>
        value === null ? "—" : `${number(value)}%`;
    const sum = (rows: Row[], key: string) =>
        rows.reduce((total, row) => total + Number(row[key] ?? 0), 0);
    const mostInRegion = Math.max(1, ...regions.map((item) => item.total));
    const blue = "var(--series-1)";
    const orange = "var(--series-2)";

    return (
        <AdminPage
            icon={ChartColumn}
            title={t("Analytics", "পরিসংখ্যান")}
            intro={t(
                "Growth of the platform, prescriptions, and how well patients take their medicine.",
                "প্ল্যাটফর্মের বৃদ্ধি, প্রেসক্রিপশন এবং রোগীরা কতটা নিয়মিত ওষুধ খান।",
            )}
            href={route("admin.analytics")}
        >
            <div className="flex flex-wrap items-center justify-between gap-3">
                <nav
                    className="flex flex-wrap gap-2"
                    aria-label={t("Time steps", "সময়ের ধাপ")}
                >
                    {Object.entries(names).map(([key, name]) => (
                        <Button
                            key={key}
                            asChild
                            size="sm"
                            variant={key === interval ? "default" : "outline"}
                        >
                            <Link
                                href={route("admin.analytics", {
                                    interval: key,
                                })}
                                preserveScroll
                                aria-current={
                                    key === interval ? "true" : undefined
                                }
                            >
                                {name}
                            </Link>
                        </Button>
                    ))}
                </nav>
                {canExport && (
                    <div className="flex gap-2">
                        {["csv", "pdf"].map((format) => (
                            <Button
                                key={format}
                                asChild
                                size="sm"
                                variant="outline"
                            >
                                <a
                                    href={route(
                                        "admin.platform-reports.download",
                                        {
                                            report: "analytics",
                                            format,
                                            interval,
                                        },
                                    )}
                                >
                                    {format.toUpperCase()}
                                </a>
                            </Button>
                        ))}
                    </div>
                )}
            </div>
            <Panel title={t("User growth", "ব্যবহারকারী বৃদ্ধি")}>
                <div className="space-y-6">
                    <Figures>
                        <Figure
                            label={t("All patients", "মোট রোগী")}
                            value={number(growth.totalPatients)}
                        />
                        <Figure
                            label={t("New patients", "নতুন রোগী")}
                            value={number(sum(growth.series, "patients"))}
                            note={since}
                        />
                        <Figure
                            label={t("All doctors", "মোট ডাক্তার")}
                            value={number(growth.totalDoctors)}
                            note={t(
                                `${number(growth.approvedDoctors)} approved`,
                                `${number(growth.approvedDoctors)} জন অনুমোদিত`,
                            )}
                        />
                        <Figure
                            label={t("New doctors", "নতুন ডাক্তার")}
                            value={number(sum(growth.series, "doctors"))}
                            note={since}
                        />
                    </Figures>
                    <Trend
                        rows={growth.series}
                        label={label}
                        series={[
                            {
                                key: "patients",
                                name: t("New patients", "নতুন রোগী"),
                                color: blue,
                            },
                            {
                                key: "doctors",
                                name: t("New doctors", "নতুন ডাক্তার"),
                                color: orange,
                            },
                        ]}
                    />
                </div>
            </Panel>
            <Panel title={t("Prescriptions", "প্রেসক্রিপশন")}>
                <div className="space-y-6">
                    <Figures>
                        <Figure
                            label={t("All prescriptions", "মোট প্রেসক্রিপশন")}
                            value={number(prescriptions.total)}
                        />
                        <Figure
                            label={t("Written", "লেখা হয়েছে")}
                            value={number(prescriptions.inPeriod)}
                            note={since}
                        />
                        <Figure
                            label={t("QR scans", "QR স্ক্যান")}
                            value={number(prescriptions.scans)}
                            note={since}
                        />
                        <Figure
                            label={t(
                                "Redeemed with QR",
                                "QR দিয়ে ব্যবহার হয়েছে",
                            )}
                            value={number(prescriptions.redeemed)}
                            note={t(
                                "prescriptions scanned by a pharmacy or the patient's app",
                                "ফার্মেসি বা রোগীর অ্যাপে স্ক্যান করা প্রেসক্রিপশন",
                            )}
                        />
                    </Figures>
                    <Trend
                        rows={prescriptions.series}
                        label={label}
                        series={[
                            {
                                key: "prescriptions",
                                name: t("Prescriptions", "প্রেসক্রিপশন"),
                                color: blue,
                            },
                            {
                                key: "scans",
                                name: t("QR scans", "QR স্ক্যান"),
                                color: orange,
                            },
                        ]}
                    />
                </div>
            </Panel>
            <Panel
                title={t(
                    "Prescriptions by region",
                    "এলাকা অনুযায়ী প্রেসক্রিপশন",
                )}
                hint={t(
                    `City of the chamber, or of the patient, ${since}`,
                    `চেম্বারের বা রোগীর শহর, ${since}`,
                )}
            >
                {regions.length === 0 ? (
                    <Empty>
                        {t(
                            "No prescriptions in this time.",
                            "এই সময়ে কোনো প্রেসক্রিপশন নেই।",
                        )}
                    </Empty>
                ) : (
                    <ul className={`space-y-3 ${COLORS}`}>
                        {regions.map((item) => (
                            <li
                                key={item.region ?? "none"}
                                className="grid grid-cols-[minmax(5rem,10rem)_1fr_auto] items-center gap-3 text-sm text-foreground"
                            >
                                <span className="break-words">
                                    {item.region ??
                                        t("Not recorded", "লেখা নেই")}
                                </span>
                                <span
                                    className="h-3 rounded-r"
                                    style={{
                                        width: `${(item.total / mostInRegion) * 100}%`,
                                        minWidth: 4,
                                        backgroundColor: item.region
                                            ? blue
                                            : "var(--muted-foreground)",
                                    }}
                                />
                                <span className="font-medium tabular-nums">
                                    {number(item.total)}
                                </span>
                            </li>
                        ))}
                    </ul>
                )}
            </Panel>
            <Panel
                title={t("Taking medicine regularly", "নিয়মিত ওষুধ সেবন")}
                hint={t(
                    `Doses taken out of doses taken or missed. A finished course is complete when at least ${number(adherence.completedFrom)}% of its doses were taken.`,
                    `খাওয়া ও বাদ পড়া ডোজের মধ্যে কত শতাংশ খাওয়া হয়েছে। অন্তত ${number(adherence.completedFrom)}% ডোজ খেলে কোর্স সম্পূর্ণ ধরা হয়।`,
                )}
            >
                <div className="space-y-6">
                    <Figures>
                        <Figure
                            label={t("Doses taken", "ওষুধ খাওয়ার হার")}
                            value={percent(adherence.rate)}
                            note={since}
                        />
                        <Figure
                            label={t("Taken / missed", "খেয়েছেন / বাদ")}
                            value={`${number(adherence.taken)} / ${number(adherence.missed)}`}
                            note={t(
                                `${number(adherence.skipped)} skipped on purpose`,
                                `${number(adherence.skipped)}টি ইচ্ছা করে বাদ`,
                            )}
                        />
                        <Figure
                            label={t("Courses completed", "সম্পূর্ণ কোর্স")}
                            value={percent(adherence.completionRate)}
                            note={t(
                                `${number(adherence.completedCourses)} of ${number(adherence.finishedCourses)} finished courses`,
                                `শেষ হওয়া ${number(adherence.finishedCourses)}টির মধ্যে ${number(adherence.completedCourses)}টি`,
                            )}
                        />
                        <Figure
                            label={t(
                                "Patients who track doses",
                                "ডোজ লিখে রাখা রোগী",
                            )}
                            value={number(adherence.patients)}
                        />
                    </Figures>
                    <Trend
                        percent
                        rows={adherence.series}
                        label={label}
                        series={[
                            {
                                key: "rate",
                                name: t("Doses taken", "ওষুধ খাওয়ার হার"),
                                color: blue,
                            },
                        ]}
                    />
                </div>
            </Panel>
        </AdminPage>
    );
}
