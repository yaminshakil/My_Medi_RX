import { Button } from "@/Components/ui/button";
import StatCard from "@/Components/dashboard/StatCard";
import AppLayout from "@/Layouts/app-layout";
import { type BreadcrumbItem } from "@/types";
import { Head, Link, router } from "@inertiajs/react";
import Box from "@mui/material/Box";
import { DataGrid } from "@mui/x-data-grid";
import {
    ArcElement,
    BarElement,
    CategoryScale,
    Chart as ChartJS,
    Legend,
    LinearScale,
    LineElement,
    PointElement,
    TimeScale,
    Title,
    Tooltip,
} from "chart.js";
import "chartjs-adapter-date-fns";
import { CalendarDays, Pill, UsersRound } from "lucide-react";
import { useState } from "react";
import { Bar, Line } from "react-chartjs-2";
import { useText } from "@/lib/bilingual";

ChartJS.register(
    CategoryScale,
    LinearScale,
    BarElement,
    Title,
    Tooltip,
    Legend,
    ArcElement,
    PointElement,
    LineElement,
    TimeScale,
);

export const loptions = {
    responsive: true,
    plugins: {
        legend: {
            position: "top",
        },
        title: {
            display: true,
            text: "Monthly Visited Patients",
        },
    },
};

export const goptions = {
    plugins: {
        title: {
            display: true,
            text: "Monthly Visited Patients",
        },
    },
    responsive: true,
    interaction: {
        mode: "index",
        intersect: false,
    },
    scales: {
        x: {
            stacked: true,
        },
        y: {
            stacked: true,
        },
    },
};

export default function EprescriptionDashboard(props) {
    const { t } = useText();
    const [open, setOpen] = useState(false);

    const medicinecolumns = [
        { field: "id", headerName: "ID", sortable: true, width: 20 },
        { field: "brand_name", headerName: t("Name", "নাম"), width: 150 },
        {
            field: "company_name",
            headerName: t("Company Name", "কোম্পানির নাম"),
            width: 300,
        },
        {
            field: "total_used",
            headerName: t("Total Used", "মোট ব্যবহার"),
            width: 100,
        },
    ];

    const columns = [
        { field: "id", headerName: "ID", sortable: true, width: 20 },
        {
            field: "company_name",
            headerName: t("Company Name", "কোম্পানির নাম"),
            width: 450,
        },
        { field: "total_used", headerName: t("Total", "মোট"), width: 100 },
    ];

    const handleCreatePrescription = (e) => {
        e.preventDefault();
        router.get(route("prescriptions.saveandnew"));
    };

    const labels = props?.eprescriptions?.monthlyPrescribes?.original.map(
        (item) => item.month,
    );
    const totalprescribs =
        props?.eprescriptions?.monthlyPrescribes?.original.map(
            (item) => item.total,
        );

    const ldata = {
        labels,
        datasets: [
            {
                label: t("Total Prescriptions", "মোট প্রেসক্রিপশন"),
                data: totalprescribs,
                borderColor: "rgb(255, 99, 132)",
                backgroundColor: "rgba(255, 99, 132, 0.5)",
                tension: 0.1,
            },
        ],
    };

    const data = {
        labels,
        datasets: [
            {
                label: t("Total Prescriptions", "মোট প্রেসক্রিপশন"),
                data: totalprescribs,
                backgroundColor: "rgba(255, 99, 132, 0.5)",
            },
        ],
    };

    const dailydata = {
        labels: props?.eprescriptions?.dailyPrescriptionformattedData
            ?.dailyPrescriptionlabels,
        datasets: [
            {
                label: t(
                    "Prescription Last 30 Days",
                    "গত ৩০ দিনের প্রেসক্রিপশন",
                ),
                data: props?.eprescriptions?.dailyPrescriptionformattedData
                    ?.dailyPrescriptiondataset,
                borderColor: "rgb(75, 192, 192)",
                tension: 0.1,
            },
        ],
    };

    const dailyoptions = {
        scales: {
            x: {
                type: "time",
                time: {
                    unit: "day", // Display data by day
                    displayFormats: {
                        day: "MMM d", // Format for displaying days (e.g., Aug 1)
                    },
                    tooltipFormat: "PPP", // Format for tooltips (e.g., August 1, 2025)
                },
                title: {
                    display: true,
                    text: "Date",
                },
            },
            y: {
                title: {
                    display: true,
                    text: "Daily Prescription",
                },
            },
        },
        responsive: true, // Make the chart responsive to its container
        maintainAspectRatio: false, // Still recommended to set this
    };

    const breadcrumbs: BreadcrumbItem[] = [
        {
            title: t("Dashboard", "ড্যাশবোর্ড"),
            href: "/dashboard",
        },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={t("Dashboard", "ড্যাশবোর্ড")} />
            <section className="mx-auto w-full max-w-[1600px] p-4 sm:p-6">
                <div className="flex flex-col md:flex-row md:justify-end md:space-x-4">
                    <div className="mb-4 md:mb-0">
                        <Button
                            className="w-full text-white md:w-auto"
                            onClick={(e) => handleCreatePrescription(e)}
                        >
                            {t("+ Create Prescription", "+ নতুন প্রেসক্রিপশন")}
                        </Button>
                    </div>

                    <div className="relative mb-4">
                        <Button
                            className="w-full text-white md:w-auto"
                            onClick={() => setOpen(!open)}
                        >
                            {t("Switch Chamber", "চেম্বার বদলান")}
                            <svg
                                className="-mr-1 ml-2 h-5 w-5"
                                fill="none"
                                viewBox="0 0 24 24"
                                stroke="currentColor"
                            >
                                <path
                                    strokeLinecap="round"
                                    strokeLinejoin="round"
                                    strokeWidth="2"
                                    d="M19 9l-7 7-7-7"
                                />
                            </svg>
                        </Button>

                        {open && (
                            <div className="ring-opacity-5 absolute right-0 mt-2 w-full rounded-md bg-white shadow-lg ring-1 ring-black md:w-56">
                                <div className="py-1">
                                    {props.chambers.map((chamber) => (
                                        <Link
                                            key={chamber.id}
                                            href={route(
                                                "chambers.setDefault",
                                                chamber.id,
                                            )}
                                            className={`${
                                                chamber.is_active
                                                    ? "bg-[var(--btn-base-color)] text-white"
                                                    : ""
                                            } block px-4 py-2 text-sm text-gray-700 hover:bg-[var(--btn-base-hover-color)]`}
                                        >
                                            {chamber.name}
                                        </Link>
                                    ))}
                                </div>
                            </div>
                        )}
                    </div>
                </div>
                <div className="mb-6 grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3 2xl:grid-cols-6">
                    <StatCard
                        label={t("Medicines", "ওষুধ")}
                        value={props?.eprescriptions?.totalmedicine}
                        icon={Pill}
                        tone="brand"
                    />
                    <StatCard
                        label={t("Patients", "রোগী")}
                        value={props?.eprescriptions?.totalpatients}
                        icon={UsersRound}
                        tone="teal"
                    />
                    <StatCard
                        label={t("Total Prescriptions", "মোট প্রেসক্রিপশন")}
                        value={props?.eprescriptions?.totalprescription}
                        icon={Pill}
                        tone="brand"
                    />
                    <StatCard
                        label={t("Today's Prescriptions", "আজকের প্রেসক্রিপশন")}
                        value={props?.eprescriptions?.todaytotalprescription}
                        icon={Pill}
                        tone="amber"
                    />
                    <StatCard
                        label={t(
                            "Today's New Prescriptions",
                            "আজকের নতুন প্রেসক্রিপশন",
                        )}
                        value={props?.eprescriptions?.todaynewprescriptions}
                        icon={Pill}
                        tone="amber"
                    />
                    <StatCard
                        label={t(
                            "Today's Old Prescriptions",
                            "আজকের পুরোনো রোগীর প্রেসক্রিপশন",
                        )}
                        value={props?.eprescriptions?.todayoldprescriptions}
                        icon={Pill}
                        tone="amber"
                    />
                </div>
                <div className="mb-6 grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
                    <StatCard
                        label={t("Total Appointments", "মোট অ্যাপয়েন্টমেন্ট")}
                        value={
                            props?.eprescriptions?.appointments
                                ?.totalappointments
                        }
                        icon={CalendarDays}
                        tone="violet"
                    />
                    <StatCard
                        label={t(
                            "Today's Appointments",
                            "আজকের অ্যাপয়েন্টমেন্ট",
                        )}
                        value={
                            props?.eprescriptions?.appointments
                                ?.todaysappointments
                        }
                        icon={CalendarDays}
                        tone="violet"
                    />
                    <StatCard
                        label={t(
                            "Today's Online Appointments",
                            "আজকের অনলাইন অ্যাপয়েন্টমেন্ট",
                        )}
                        value={
                            props?.eprescriptions?.appointments
                                ?.todayonlineappointments
                        }
                        icon={CalendarDays}
                        tone="violet"
                    />
                    <StatCard
                        label={t(
                            "Today's Chamber Appointments",
                            "আজকের চেম্বার অ্যাপয়েন্টমেন্ট",
                        )}
                        value={
                            props?.eprescriptions?.appointments
                                ?.todayofflineappointments
                        }
                        icon={CalendarDays}
                        tone="violet"
                    />
                </div>

                <div className="mb-6 grid grid-cols-1 gap-4">
                    <div className="h-[320px] w-full rounded-xl border border-border bg-card p-4 text-card-foreground shadow-[var(--shadow-card)] sm:p-5">
                        <Line options={dailyoptions} data={dailydata} />
                    </div>
                </div>

                <div className="mb-6 grid grid-cols-1 gap-4 lg:grid-cols-2">
                    <div className="w-full rounded-xl border border-border bg-card p-4 text-card-foreground shadow-[var(--shadow-card)] sm:p-5">
                        <Line options={loptions} data={ldata} />
                    </div>
                    <div className="w-full rounded-xl border border-border bg-card p-4 text-card-foreground shadow-[var(--shadow-card)] sm:p-5">
                        <Bar options={goptions} data={data} />
                    </div>
                </div>

                <div className="mb-6 grid grid-cols-1 gap-4 lg:grid-cols-2">
                    <div className="w-full rounded-xl border border-border bg-card p-4 text-card-foreground shadow-[var(--shadow-card)] sm:p-5">
                        <h2 className="mb-3 text-base font-semibold text-foreground">
                            {t(
                                "Top Ten Medicines",
                                "সবচেয়ে বেশি দেওয়া দশটি ওষুধ",
                            )}
                        </h2>
                        <Box sx={{ height: 470, width: "100%" }}>
                            <DataGrid
                                dataSet="Commodity"
                                density="compact"
                                rows={props?.eprescriptions?.toptenmedicines}
                                columns={medicinecolumns}
                                pageSize={10}
                                hideFooter
                                bulkActionButtons={false}
                            />
                        </Box>
                    </div>
                    <div className="w-full rounded-xl border border-border bg-card p-4 text-card-foreground shadow-[var(--shadow-card)] sm:p-5">
                        <h2 className="mb-3 text-base font-semibold text-foreground">
                            {t("Top Ten Companies", "শীর্ষ দশ কোম্পানি")}
                        </h2>
                        <Box sx={{ height: 470, width: "100%" }}>
                            <DataGrid
                                dataSet="Commodity"
                                density="compact"
                                rows={props?.eprescriptions?.toptencompanies}
                                columns={columns}
                                pageSize={10}
                                hideFooter
                                bulkActionButtons={false}
                            />
                        </Box>
                    </div>
                </div>
            </section>
        </AppLayout>
    );
}
