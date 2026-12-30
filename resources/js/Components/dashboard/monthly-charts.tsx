import { useIsDark } from "@/Components/hooks/use-is-dark";
import { useText } from "@/lib/bilingual";
import {
    BarElement,
    CategoryScale,
    Chart as ChartJS,
    type ChartOptions,
    Legend,
    LinearScale,
    Tooltip,
} from "chart.js";
import { type ReactNode } from "react";
import { Bar } from "react-chartjs-2";
import Panel from "./Panel";

ChartJS.register(CategoryScale, LinearScale, BarElement, Tooltip, Legend);

export type MonthFigures = {
    /** "2026-12" */
    month: string;
    new_patients: number;
    returning_patients: number;
    prescriptions: number;
};

type Series = { label: string; color: string; values: number[] };

function MonthCard({
    title,
    hint,
    empty,
    count,
    months,
    series,
}: {
    title: string;
    hint: string;
    empty: string;
    /** What this month and last month came to, in words. */
    count: (total: number) => ReactNode;
    months: string[];
    series: Series[];
}) {
    const { t, number, region, month: monthName } = useText();
    const name = (month: string) =>
        monthName(Number(month.slice(0, 4)), Number(month.slice(5)));
    const totals = months.map((_, index) =>
        series.reduce((sum, { values }) => sum + values[index], 0),
    );
    const now = totals[totals.length - 1] ?? 0;
    const before = totals[totals.length - 2] ?? 0;

    const options: ChartOptions<"bar"> = {
        locale: region,
        responsive: true,
        maintainAspectRatio: false,
        interaction: { mode: "index", intersect: false },
        plugins: {
            legend: {
                display: series.length > 1,
                align: "start",
                labels: { boxWidth: 12, boxHeight: 12 },
            },
            tooltip: {
                callbacks: {
                    title: ([item]) =>
                        item ? name(months[item.dataIndex]) : "",
                    footer: ([item]) =>
                        item && series.length > 1
                            ? `${t("Total", "মোট")}: ${number(totals[item.dataIndex])}`
                            : "",
                },
            },
        },
        scales: {
            x: {
                stacked: true,
                grid: { display: false },
                // Twelve short names; the table and the tooltip give the year.
                ticks: { autoSkip: false, font: { size: 11 } },
            },
            y: {
                stacked: true,
                beginAtZero: true,
                ticks: { precision: 0 },
            },
        },
    };

    return (
        <Panel title={title} className="min-w-0">
            <p className="text-sm text-muted-foreground">{hint}</p>
            {totals.every((total) => total === 0) ? (
                <p className="mt-4 rounded-lg bg-muted/50 p-4 text-sm text-muted-foreground">
                    {empty}
                </p>
            ) : (
                <>
                    <p className="mt-3 text-2xl font-semibold text-foreground">
                        {count(now)}
                    </p>
                    <p className="text-sm text-muted-foreground">
                        {t("This month so far", "এই মাসে এখন পর্যন্ত")} ·{" "}
                        {t("last month", "গত মাসে")} {number(before)}
                    </p>
                    <div className="mt-4 h-64">
                        <Bar
                            role="img"
                            aria-label={title}
                            options={options}
                            data={{
                                labels: months.map((month) =>
                                    new Intl.DateTimeFormat(region, {
                                        timeZone: "UTC",
                                        month: "short",
                                    }).format(new Date(`${month}-01`)),
                                ),
                                datasets: series.map((item) => ({
                                    label: item.label,
                                    data: item.values,
                                    backgroundColor: item.color,
                                    borderRadius: 4,
                                    maxBarThickness: 28,
                                })),
                            }}
                        />
                    </div>
                    <details className="mt-3 text-sm">
                        <summary className="cursor-pointer text-muted-foreground hover:text-foreground">
                            {t("Show as a table", "টেবিল আকারে দেখুন")}
                        </summary>
                        <div className="mt-2 overflow-x-auto">
                            <table className="w-full text-left">
                                <thead>
                                    <tr className="border-b border-border text-muted-foreground">
                                        <th className="py-2 pr-3 font-medium">
                                            {t("Month", "মাস")}
                                        </th>
                                        {series.map(({ label }) => (
                                            <th
                                                key={label}
                                                className="py-2 pr-3 font-medium"
                                            >
                                                {label}
                                            </th>
                                        ))}
                                    </tr>
                                </thead>
                                <tbody>
                                    {months
                                        .map((month, index) => (
                                            <tr
                                                key={month}
                                                className="border-b border-border last:border-0"
                                            >
                                                <td className="py-2 pr-3">
                                                    {name(month)}
                                                </td>
                                                {series.map((item) => (
                                                    <td
                                                        key={item.label}
                                                        className="py-2 pr-3 tabular-nums"
                                                    >
                                                        {number(
                                                            item.values[index],
                                                        )}
                                                    </td>
                                                ))}
                                            </tr>
                                        ))
                                        .reverse()}
                                </tbody>
                            </table>
                        </div>
                    </details>
                </>
            )}
        </Panel>
    );
}

/** The last twelve months: how many patients were seen, and how many prescriptions written. */
export default function MonthlyCharts({ months }: { months: MonthFigures[] }) {
    const { t, number } = useText();
    const isDark = useIsDark();
    const blue = isDark ? "#338ced" : "#257de0";
    const orange = isDark ? "#e76624" : "#f47230";
    const names = months.map(({ month }) => month);

    return (
        <div className="mb-6 grid grid-cols-1 items-start gap-4 lg:grid-cols-2">
            <MonthCard
                title={t("Patients seen each month", "প্রতি মাসে দেখা রোগী")}
                hint={t(
                    "Patients whose appointment was completed or who got a prescription. Each patient counts once a month.",
                    "যাদের অ্যাপয়েন্টমেন্ট সম্পন্ন হয়েছে বা প্রেসক্রিপশন দেওয়া হয়েছে। একজন রোগী মাসে একবারই গোনা হয়।",
                )}
                empty={t(
                    "No patient has been seen in the last 12 months. The chart appears after the first completed appointment or prescription.",
                    "গত ১২ মাসে কোনো রোগী দেখা হয়নি। প্রথম অ্যাপয়েন্টমেন্ট সম্পন্ন হলে বা প্রেসক্রিপশন দেওয়া হলে এখানে চার্ট দেখা যাবে।",
                )}
                count={(total) =>
                    t(
                        `${number(total)} ${total === 1 ? "patient" : "patients"}`,
                        `${number(total)} জন রোগী`,
                    )
                }
                months={names}
                series={[
                    {
                        label: t("New patients", "নতুন রোগী"),
                        color: blue,
                        values: months.map((item) => item.new_patients),
                    },
                    {
                        label: t("Returning patients", "পুরোনো রোগী"),
                        color: orange,
                        values: months.map((item) => item.returning_patients),
                    },
                ]}
            />
            <MonthCard
                title={t(
                    "Prescriptions each month",
                    "প্রতি মাসের প্রেসক্রিপশন",
                )}
                hint={t(
                    "Every prescription written. One patient can get several.",
                    "লেখা সব প্রেসক্রিপশন। একজন রোগী একাধিক পেতে পারেন।",
                )}
                empty={t(
                    "No prescription has been written in the last 12 months.",
                    "গত ১২ মাসে কোনো প্রেসক্রিপশন লেখা হয়নি।",
                )}
                count={(total) =>
                    t(
                        `${number(total)} ${total === 1 ? "prescription" : "prescriptions"}`,
                        `${number(total)}টি প্রেসক্রিপশন`,
                    )
                }
                months={names}
                series={[
                    {
                        label: t("Prescriptions", "প্রেসক্রিপশন"),
                        color: blue,
                        values: months.map((item) => item.prescriptions),
                    },
                ]}
            />
        </div>
    );
}
