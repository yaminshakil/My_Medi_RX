import { useText } from "@/lib/bilingual";
import {
    BarElement,
    CategoryScale,
    Chart as ChartJS,
    type ChartOptions,
    Legend,
    LinearScale,
    LineElement,
    PointElement,
    TimeScale,
    Title,
    Tooltip,
} from "chart.js";
import "chartjs-adapter-date-fns";
import { Bar, Line } from "react-chartjs-2";

ChartJS.register(
    CategoryScale,
    LinearScale,
    BarElement,
    Title,
    Tooltip,
    Legend,
    PointElement,
    LineElement,
    TimeScale,
);

export type PrescriptionFigures = {
    monthlyPrescribes?: { original: { month: string; total: number }[] };
    dailyPrescriptionformattedData?: {
        dailyPrescriptionlabels: string[];
        dailyPrescriptiondataset: number[];
    };
};

const card =
    "w-full rounded-xl border border-border bg-card p-4 text-card-foreground shadow-[var(--shadow-card)] sm:p-5";

/** Prescriptions by day and by month, on the doctor and admin dashboards. */
export default function PrescriptionCharts({
    figures,
}: {
    figures?: PrescriptionFigures;
}) {
    const { t, region } = useText();
    const monthly = figures?.monthlyPrescribes?.original ?? [];
    const daily = figures?.dailyPrescriptionformattedData;
    const labels = monthly.map((item) => item.month);
    const totals = monthly.map((item) => item.total);
    const totalLabel = t("Total Prescriptions", "মোট প্রেসক্রিপশন");
    const monthlyTitle = {
        display: true,
        text: t("Monthly Visited Patients", "মাসভিত্তিক দেখা রোগী"),
    };
    const day = (value: number, options: Intl.DateTimeFormatOptions) =>
        new Intl.DateTimeFormat(region, options).format(new Date(value));

    const dailyOptions: ChartOptions<"line"> = {
        locale: region,
        responsive: true,
        maintainAspectRatio: false,
        plugins: {
            tooltip: {
                callbacks: {
                    title: ([item]) =>
                        item
                            ? day(item.parsed.x ?? 0, { dateStyle: "long" })
                            : "",
                },
            },
        },
        scales: {
            x: {
                type: "time",
                time: { unit: "day" },
                ticks: {
                    callback: (_label, index, ticks) =>
                        day(ticks[index].value, {
                            day: "numeric",
                            month: "short",
                        }),
                },
                title: { display: true, text: t("Date", "তারিখ") },
            },
            y: {
                title: {
                    display: true,
                    text: t("Daily Prescription", "দৈনিক প্রেসক্রিপশন"),
                },
            },
        },
    };

    return (
        <>
            <div className="mb-6 grid grid-cols-1 gap-4">
                <div className={`h-[320px] ${card}`}>
                    <Line
                        options={dailyOptions}
                        data={{
                            labels: daily?.dailyPrescriptionlabels,
                            datasets: [
                                {
                                    label: t(
                                        "Prescription Last 30 Days",
                                        "গত ৩০ দিনের প্রেসক্রিপশন",
                                    ),
                                    data: daily?.dailyPrescriptiondataset ?? [],
                                    borderColor: "rgb(75, 192, 192)",
                                    tension: 0.1,
                                },
                            ],
                        }}
                    />
                </div>
            </div>

            <div className="mb-6 grid grid-cols-1 gap-4 lg:grid-cols-2">
                <div className={card}>
                    <Line
                        options={{
                            locale: region,
                            responsive: true,
                            plugins: {
                                legend: { position: "top" },
                                title: monthlyTitle,
                            },
                        }}
                        data={{
                            labels,
                            datasets: [
                                {
                                    label: totalLabel,
                                    data: totals,
                                    borderColor: "rgb(255, 99, 132)",
                                    backgroundColor: "rgba(255, 99, 132, 0.5)",
                                    tension: 0.1,
                                },
                            ],
                        }}
                    />
                </div>
                <div className={card}>
                    <Bar
                        options={{
                            locale: region,
                            responsive: true,
                            plugins: { title: monthlyTitle },
                            interaction: { mode: "index", intersect: false },
                            scales: {
                                x: { stacked: true },
                                y: { stacked: true },
                            },
                        }}
                        data={{
                            labels,
                            datasets: [
                                {
                                    label: totalLabel,
                                    data: totals,
                                    backgroundColor: "rgba(255, 99, 132, 0.5)",
                                },
                            ],
                        }}
                    />
                </div>
            </div>
        </>
    );
}
