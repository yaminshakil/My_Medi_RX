import { useText } from "@/lib/bilingual";
import {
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
import { Line } from "react-chartjs-2";
import MonthlyCharts, { type MonthFigures } from "./monthly-charts";

ChartJS.register(
    CategoryScale,
    LinearScale,
    Title,
    Tooltip,
    Legend,
    PointElement,
    LineElement,
    TimeScale,
);

export type PrescriptionFigures = {
    monthly?: MonthFigures[];
    dailyPrescriptionformattedData?: {
        dailyPrescriptionlabels: string[];
        dailyPrescriptiondataset: number[];
    };
};

const card =
    "w-full rounded-xl border border-border bg-card p-4 text-card-foreground shadow-[var(--shadow-card)] sm:p-5";

/** Prescriptions by day, then patients and prescriptions by month, on the doctor and admin dashboards. */
export default function PrescriptionCharts({
    figures,
}: {
    figures?: PrescriptionFigures;
}) {
    const { t, region } = useText();
    const daily = figures?.dailyPrescriptionformattedData;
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
                beginAtZero: true,
                ticks: { precision: 0 },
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

            <MonthlyCharts months={figures?.monthly ?? []} />
        </>
    );
}
