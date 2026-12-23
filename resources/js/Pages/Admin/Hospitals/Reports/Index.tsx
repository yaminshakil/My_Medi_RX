import Panel from "@/Components/dashboard/Panel";
import StatCard from "@/Components/dashboard/StatCard";
import { Button } from "@/Components/ui/button";
import { Input } from "@/Components/ui/input";
import { Label } from "@/Components/ui/label";
import { useIsDark } from "@/Components/hooks/use-is-dark";
import AppLayout from "@/Layouts/app-layout";
import { Head, router, usePage } from "@inertiajs/react";
import {
    BarElement,
    CategoryScale,
    Chart as ChartJS,
    Legend,
    LinearScale,
    LineElement,
    PointElement,
    Tooltip,
} from "chart.js";
import {
    CalendarCheck2,
    CalendarDays,
    Download,
    FileSpreadsheet,
    Percent,
    UserPlus,
    UsersRound,
    UserX,
} from "lucide-react";
import { type FormEvent, type ReactNode, useState } from "react";
import { Chart } from "react-chartjs-2";

ChartJS.register(
    CategoryScale,
    LinearScale,
    BarElement,
    LineElement,
    PointElement,
    Tooltip,
    Legend,
);

type Outcomes = {
    appointments: number;
    completed: number;
    cancelled: number;
    absent: number;
    upcoming: number;
    fulfilment_rate: number | null;
};

type TrendRow = Outcomes & {
    period: string;
    label: string;
    unique_patients: number;
};

type DoctorRow = Outcomes & {
    doctor_id: number;
    name: string;
    departments: string | null;
    unique_patients: number;
    prescriptions: number;
};

type DepartmentRow = Outcomes & {
    department_id: number | null;
    name: string;
    code: string | null;
    doctors: number | null;
    share_of_visits: number | null;
    rostered_shifts: number;
    rostered_hours: number;
    visits_per_shift: number | null;
};

type Report = {
    hospital: { id: number; name: string };
    period: {
        from: string;
        to: string;
        group_by: "day" | "month";
        days: number;
    };
    summary: Outcomes & {
        unique_patients: number;
        new_patients: number;
        walk_ins: number;
        cancellation_rate: number | null;
        no_show_rate: number | null;
    };
    trend: TrendRow[];
    doctors: DoctorRow[];
    departments: DepartmentRow[];
    blood: {
        group: string;
        component: string;
        in_stock: number;
        collected: number;
        issued: number;
        discarded: number;
        expired: number;
    }[];
    attendance: {
        doctor_id: number;
        name: string;
        days: number;
        visits: number;
        hours: number;
        open: number;
    }[];
};

type Filters = {
    hospital_id: number | null;
    from: string;
    to: string;
    group_by: "day" | "month";
};

type Props = {
    report: Report | null;
    hospitals: { id: number; hospital_name: string }[];
    filters: Filters;
    maxRangeDays: number;
};

const rate = (value: number | null) => (value === null ? "—" : `${value}%`);

const isoDate = (date: Date) => {
    const local = new Date(date.getTime() - date.getTimezoneOffset() * 60000);
    return local.toISOString().slice(0, 10);
};

const presets = [
    { label: "Last 7 days", days: 7 },
    { label: "Last 30 days", days: 30 },
    { label: "Last 90 days", days: 90 },
    { label: "Last 12 months", days: 365 },
];

export default function HospitalReports({
    report,
    hospitals,
    filters,
    maxRangeDays,
}: Props) {
    const { errors } = usePage().props as { errors: Record<string, string> };
    const [form, setForm] = useState<Filters>(filters);
    const isDark = useIsDark();

    const query = (values: Filters) =>
        Object.fromEntries(
            Object.entries(values).filter(
                ([, value]) => value !== null && value !== "",
            ),
        ) as Record<string, string>;

    const apply = (values: Filters) => {
        router.get(route("hospital.reports.index"), query(values), {
            preserveState: true,
            preserveScroll: true,
        });
    };

    const submit = (event: FormEvent) => {
        event.preventDefault();
        apply(form);
    };

    const applyPreset = (days: number) => {
        const to = new Date();
        const from = new Date();
        from.setDate(to.getDate() - (days - 1));
        const next = {
            ...form,
            from: isoDate(from),
            to: isoDate(to),
            group_by: (days > 62 ? "month" : "day") as Filters["group_by"],
        };
        setForm(next);
        apply(next);
    };

    const exportUrl = (format: "csv" | "pdf") =>
        route("hospital.reports.export", { format, ...query(filters) });

    const muted = isDark ? "#b3bdcc" : "#5b6475";

    return (
        <AppLayout>
            <Head title="Hospital Reports" />

            <section className="mx-auto w-full max-w-[1600px] space-y-5 p-4 sm:p-6">
                <header className="flex flex-col gap-3 lg:flex-row lg:items-end lg:justify-between">
                    <div>
                        <h1 className="text-2xl font-semibold text-foreground">
                            Hospital Reports
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            {report
                                ? `${report.hospital.name} · ${formatDate(report.period.from)} to ${formatDate(report.period.to)}`
                                : "Patient visits, appointment outcomes, doctor workload and department utilization."}
                        </p>
                    </div>
                    {report && (
                        <div className="flex gap-2">
                            <Button asChild variant="outline">
                                <a href={exportUrl("csv")}>
                                    <FileSpreadsheet />
                                    Export CSV
                                </a>
                            </Button>
                            <Button
                                asChild
                                className="bg-[var(--btn-base-color)] hover:bg-[var(--btn-base-hover-color)]"
                            >
                                <a href={exportUrl("pdf")}>
                                    <Download />
                                    Export PDF
                                </a>
                            </Button>
                        </div>
                    )}
                </header>

                <Panel bodyClassName="space-y-4">
                    <form
                        onSubmit={submit}
                        className="grid gap-3 sm:grid-cols-2 lg:grid-cols-[minmax(0,2fr)_repeat(3,minmax(0,1fr))_auto] lg:items-end"
                    >
                        {hospitals.length > 0 && (
                            <Field label="Hospital" htmlFor="hospital_id">
                                <select
                                    id="hospital_id"
                                    value={form.hospital_id ?? ""}
                                    onChange={(event) =>
                                        setForm({
                                            ...form,
                                            hospital_id: event.target.value
                                                ? Number(event.target.value)
                                                : null,
                                        })
                                    }
                                    className="h-9 w-full rounded-md border border-input bg-background px-3 text-sm text-foreground shadow-xs outline-none focus-visible:ring-[3px] focus-visible:ring-ring/50"
                                >
                                    {hospitals.map((hospital) => (
                                        <option
                                            key={hospital.id}
                                            value={hospital.id}
                                        >
                                            {hospital.hospital_name}
                                        </option>
                                    ))}
                                </select>
                            </Field>
                        )}
                        <Field label="From" htmlFor="from" error={errors.from}>
                            <Input
                                id="from"
                                type="date"
                                value={form.from}
                                max={form.to}
                                onChange={(event) =>
                                    setForm({
                                        ...form,
                                        from: event.target.value,
                                    })
                                }
                            />
                        </Field>
                        <Field label="To" htmlFor="to" error={errors.to}>
                            <Input
                                id="to"
                                type="date"
                                value={form.to}
                                min={form.from}
                                onChange={(event) =>
                                    setForm({ ...form, to: event.target.value })
                                }
                            />
                        </Field>
                        <Field label="Group by" htmlFor="group_by">
                            <select
                                id="group_by"
                                value={form.group_by}
                                onChange={(event) =>
                                    setForm({
                                        ...form,
                                        group_by: event.target
                                            .value as Filters["group_by"],
                                    })
                                }
                                className="h-9 w-full rounded-md border border-input bg-background px-3 text-sm text-foreground shadow-xs outline-none focus-visible:ring-[3px] focus-visible:ring-ring/50"
                            >
                                <option value="day">Day</option>
                                <option value="month">Month</option>
                            </select>
                        </Field>
                        <Button
                            type="submit"
                            className="bg-[var(--btn-base-color)] hover:bg-[var(--btn-base-hover-color)]"
                        >
                            Apply
                        </Button>
                    </form>
                    <div className="flex flex-wrap items-center gap-2 text-sm">
                        <span className="text-muted-foreground">
                            Quick range:
                        </span>
                        {presets.map((preset) => (
                            <button
                                key={preset.days}
                                type="button"
                                onClick={() => applyPreset(preset.days)}
                                className="rounded-full border border-border px-3 py-1 text-foreground transition-colors hover:bg-muted"
                            >
                                {preset.label}
                            </button>
                        ))}
                        <span className="text-xs text-muted-foreground">
                            Up to {maxRangeDays} days.
                        </span>
                    </div>
                </Panel>

                {!report ? (
                    <Panel>
                        <p className="py-8 text-center text-sm text-muted-foreground">
                            {hospitals.length === 0
                                ? "There is no hospital to report on yet. Register a hospital first to see its reports."
                                : "Choose a hospital to see its report."}
                        </p>
                    </Panel>
                ) : (
                    <>
                        <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3 2xl:grid-cols-6">
                            <StatCard
                                label="Appointments"
                                value={report.summary.appointments}
                                icon={CalendarDays}
                                tone="brand"
                                hint={`${report.summary.upcoming} still pending or confirmed`}
                            />
                            <StatCard
                                label="Completed visits"
                                value={report.summary.completed}
                                icon={CalendarCheck2}
                                tone="emerald"
                                hint={`${report.summary.walk_ins} walk-ins without an appointment`}
                            />
                            <StatCard
                                label="Unique patients"
                                value={report.summary.unique_patients}
                                icon={UsersRound}
                                tone="teal"
                            />
                            <StatCard
                                label="New patients"
                                value={report.summary.new_patients}
                                icon={UserPlus}
                                tone="violet"
                                hint="First completed visit in this period"
                            />
                            <StatCard
                                label="Fulfilment rate"
                                value={rate(report.summary.fulfilment_rate)}
                                icon={Percent}
                                tone="amber"
                                hint={`Cancelled: ${rate(report.summary.cancellation_rate)}`}
                            />
                            <StatCard
                                label="No-show rate"
                                value={rate(report.summary.no_show_rate)}
                                icon={UserX}
                                tone="rose"
                                hint={`${report.summary.absent} missed appointments`}
                            />
                        </div>

                        <Panel
                            title={`Patient visits by ${report.period.group_by}`}
                        >
                            <div className="h-[320px]">
                                <Chart
                                    type="bar"
                                    data={{
                                        labels: report.trend.map(
                                            (row) => row.label,
                                        ),
                                        datasets: [
                                            {
                                                type: "bar" as const,
                                                label: "Completed visits",
                                                data: report.trend.map(
                                                    (row) => row.completed,
                                                ),
                                                backgroundColor: isDark
                                                    ? "#5b9ae8"
                                                    : "#2f6fd0",
                                                borderRadius: 4,
                                                order: 2,
                                            },
                                            {
                                                type: "bar" as const,
                                                label: "Cancelled or no-show",
                                                data: report.trend.map(
                                                    (row) =>
                                                        row.cancelled +
                                                        row.absent,
                                                ),
                                                backgroundColor: isDark
                                                    ? "#f08a8a"
                                                    : "#e05a5a",
                                                borderRadius: 4,
                                                order: 2,
                                            },
                                            {
                                                type: "line" as const,
                                                label: "Unique patients",
                                                data: report.trend.map(
                                                    (row) =>
                                                        row.unique_patients,
                                                ),
                                                borderColor: isDark
                                                    ? "#5fd4b8"
                                                    : "#0f8f75",
                                                backgroundColor: isDark
                                                    ? "#5fd4b8"
                                                    : "#0f8f75",
                                                tension: 0.3,
                                                pointRadius: 2,
                                                order: 1,
                                            },
                                        ],
                                    }}
                                    options={{
                                        responsive: true,
                                        maintainAspectRatio: false,
                                        interaction: {
                                            mode: "index",
                                            intersect: false,
                                        },
                                        plugins: {
                                            legend: {
                                                position: "bottom",
                                                labels: { color: muted },
                                            },
                                        },
                                        scales: {
                                            x: {
                                                ticks: {
                                                    color: muted,
                                                    maxRotation: 0,
                                                    autoSkip: true,
                                                },
                                                grid: { display: false },
                                            },
                                            y: {
                                                beginAtZero: true,
                                                ticks: {
                                                    color: muted,
                                                    precision: 0,
                                                },
                                            },
                                        },
                                    }}
                                />
                            </div>
                        </Panel>

                        <Panel title="Doctor workload" bodyClassName="p-0">
                            <ReportTable
                                empty="No doctors are linked to this hospital yet."
                                headers={[
                                    "Doctor",
                                    "Departments",
                                    "Appointments",
                                    "Consultations",
                                    "Unique patients",
                                    "Prescriptions",
                                    "Cancelled",
                                    "No-shows",
                                    "Fulfilment",
                                ]}
                                rows={report.doctors.map((row) => [
                                    <span className="font-medium text-foreground">
                                        {row.name}
                                    </span>,
                                    row.departments ?? "—",
                                    row.appointments,
                                    row.completed,
                                    row.unique_patients,
                                    row.prescriptions,
                                    row.cancelled,
                                    row.absent,
                                    rate(row.fulfilment_rate),
                                ])}
                                keys={report.doctors.map(
                                    (row) => row.doctor_id,
                                )}
                            />
                        </Panel>

                        <Panel
                            title="Department utilization"
                            bodyClassName="p-0"
                        >
                            <ReportTable
                                empty="This hospital has no departments yet."
                                headers={[
                                    "Department",
                                    "Doctors",
                                    "Appointments",
                                    "Completed visits",
                                    "Share of visits",
                                    "Rostered shifts",
                                    "Rostered hours",
                                    "Visits per shift",
                                    "Fulfilment",
                                ]}
                                rows={report.departments.map((row) => [
                                    <span className="font-medium text-foreground">
                                        {row.name}
                                        {row.code && (
                                            <span className="ml-1 text-muted-foreground">
                                                ({row.code})
                                            </span>
                                        )}
                                    </span>,
                                    row.doctors ?? "—",
                                    row.appointments,
                                    row.completed,
                                    <ShareBar value={row.share_of_visits} />,
                                    row.rostered_shifts,
                                    row.rostered_hours,
                                    row.visits_per_shift ?? "—",
                                    rate(row.fulfilment_rate),
                                ])}
                                keys={report.departments.map(
                                    (row) => row.department_id ?? "unassigned",
                                )}
                            />
                        </Panel>

                        <Panel title="Blood bank" bodyClassName="p-0">
                            <ReportTable
                                empty="No blood units in this period."
                                headers={[
                                    "Blood group",
                                    "Component",
                                    "In stock now",
                                    "Collected",
                                    "Issued",
                                    "Discarded",
                                    "Expired",
                                ]}
                                rows={report.blood.map((row) => [
                                    <span className="font-medium text-foreground">
                                        {row.group}
                                    </span>,
                                    row.component,
                                    row.in_stock,
                                    row.collected,
                                    row.issued,
                                    row.discarded,
                                    row.expired,
                                ])}
                                keys={report.blood.map(
                                    (row) => `${row.group} ${row.component}`,
                                )}
                            />
                        </Panel>

                        <Panel title="Doctor attendance" bodyClassName="p-0">
                            <ReportTable
                                empty="No check-ins in this period."
                                headers={[
                                    "Doctor",
                                    "Days",
                                    "Check-ins",
                                    "Hours",
                                    "Not checked out",
                                ]}
                                rows={report.attendance.map((row) => [
                                    <span className="font-medium text-foreground">
                                        {row.name}
                                    </span>,
                                    row.days,
                                    row.visits,
                                    row.hours,
                                    row.open,
                                ])}
                                keys={report.attendance.map(
                                    (row) => row.doctor_id,
                                )}
                            />
                        </Panel>

                        <p className="text-xs text-muted-foreground">
                            A visit is a completed appointment, or a walk-in the
                            doctor has seen. Fulfilment rate = completed
                            appointments ÷ (completed + cancelled + no-shows),
                            without walk-ins; appointments still pending or
                            confirmed are left out. An appointment counts toward
                            the department the doctor was rostered in that day,
                            otherwise the doctor's first department at this
                            hospital.
                        </p>
                    </>
                )}
            </section>
        </AppLayout>
    );
}

function formatDate(value: string) {
    return new Date(`${value}T00:00:00`).toLocaleDateString(undefined, {
        day: "numeric",
        month: "short",
        year: "numeric",
    });
}

function Field({
    label,
    htmlFor,
    error,
    children,
}: {
    label: string;
    htmlFor: string;
    error?: string;
    children: ReactNode;
}) {
    return (
        <div className="space-y-1.5">
            <Label htmlFor={htmlFor} className="text-muted-foreground">
                {label}
            </Label>
            {children}
            {error && (
                <p className="text-xs text-red-700 dark:text-red-300">
                    {error}
                </p>
            )}
        </div>
    );
}

function ShareBar({ value }: { value: number | null }) {
    if (value === null) {
        return <span>—</span>;
    }

    return (
        <span className="inline-flex items-center justify-end gap-2">
            <span className="h-1.5 w-16 overflow-hidden rounded-full bg-muted">
                <span
                    className="block h-full rounded-full bg-[var(--base-color-text)]"
                    style={{ width: `${Math.min(value, 100)}%` }}
                />
            </span>
            {value}%
        </span>
    );
}

function ReportTable({
    headers,
    rows,
    keys,
    empty,
}: {
    headers: string[];
    rows: ReactNode[][];
    keys: (string | number)[];
    empty: string;
}) {
    return (
        <div className="overflow-x-auto">
            <table className="w-full text-left text-sm text-foreground">
                <thead className="border-b border-border bg-muted text-xs font-semibold tracking-wide text-muted-foreground uppercase">
                    <tr>
                        {headers.map((header, index) => (
                            <th
                                key={header}
                                scope="col"
                                className={`px-4 py-3 whitespace-nowrap ${index > 1 ? "text-right" : ""}`}
                            >
                                {header}
                            </th>
                        ))}
                    </tr>
                </thead>
                <tbody className="divide-y divide-border">
                    {rows.length === 0 ? (
                        <tr>
                            <td
                                colSpan={headers.length}
                                className="px-4 py-8 text-center text-muted-foreground"
                            >
                                {empty}
                            </td>
                        </tr>
                    ) : (
                        rows.map((cells, rowIndex) => (
                            <tr
                                key={keys[rowIndex]}
                                className="hover:bg-muted/60"
                            >
                                {cells.map((cell, index) => (
                                    <td
                                        key={index}
                                        className={`px-4 py-3 whitespace-nowrap tabular-nums ${index > 1 ? "text-right" : ""}`}
                                    >
                                        {cell}
                                    </td>
                                ))}
                            </tr>
                        ))
                    )}
                </tbody>
            </table>
        </div>
    );
}
