import DoctorFilterChart from "@/Components/DoctorFilterChart";
import StatCard from "@/Components/dashboard/StatCard";
import AppLayout from "@/Layouts/app-layout";
import { type BreadcrumbItem } from "@/types";
import { Head, usePage } from "@inertiajs/react";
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
import { Bar, Line } from "react-chartjs-2";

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

export default function Dashboard() {
    const { eprescriptions } = usePage().props;

    const medicinecolumns = [
        { field: "id", headerName: "ID", sortable: true, width: 20 },
        { field: "brand_name", headerName: "Name", width: 150 },
        { field: "company_name", headerName: "Company Name", width: 300 },
        { field: "total_used", headerName: "Total Used", width: 100 },
    ];

    const columns = [
        { field: "id", headerName: "ID", sortable: true, width: 20 },
        { field: "company_name", headerName: "Company Name", width: 450 },
        { field: "total_used", headerName: "Total", width: 100 },
    ];

    const labels = eprescriptions?.monthlyPrescribes?.original.map(
        (item) => item.month,
    );
    const totalprescribs = eprescriptions?.monthlyPrescribes?.original.map(
        (item) => item.total,
    );

    const ldata = {
        labels,
        datasets: [
            {
                label: "Total Prescriptions",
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
                label: "Total Prescriptions",
                data: totalprescribs,
                backgroundColor: "rgba(255, 99, 132, 0.5)",
            },
        ],
    };

    const dailydata = {
        labels: eprescriptions?.dailyPrescriptionformattedData
            ?.dailyPrescriptionlabels,
        datasets: [
            {
                label: "Prescription Last 30 Days",
                data: eprescriptions?.dailyPrescriptionformattedData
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
            title: "Dashboard",
            href: "/dashboard",
        },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Dashboard" />
            <section className="mx-auto w-full max-w-[1600px] p-4 sm:p-6">
                <div className="mb-6 grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-5">
                    <StatCard
                        label="Patients"
                        value={eprescriptions?.totalpatients}
                        icon={UsersRound}
                        tone="teal"
                    />
                    <StatCard
                        label="Total Prescriptions"
                        value={eprescriptions?.totalprescription}
                        icon={Pill}
                        tone="brand"
                    />
                    <StatCard
                        label="Today's Prescriptions"
                        value={eprescriptions?.todaytotalprescription}
                        icon={Pill}
                        tone="amber"
                    />
                    <StatCard
                        label="Today's New Prescriptions"
                        value={eprescriptions?.todaynewprescriptions}
                        icon={Pill}
                        tone="amber"
                    />
                    <StatCard
                        label="Today's Old Prescriptions"
                        value={eprescriptions?.todayoldprescriptions}
                        icon={Pill}
                        tone="amber"
                    />
                </div>
                <div className="mb-6 grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
                    <StatCard
                        label="Total Appointments"
                        value={eprescriptions?.appointments?.totalappointments}
                        icon={CalendarDays}
                        tone="violet"
                    />
                    <StatCard
                        label="Today's Appointments"
                        value={eprescriptions?.appointments?.todaysappointments}
                        icon={CalendarDays}
                        tone="violet"
                    />
                    <StatCard
                        label="Today's Online Appointments"
                        value={
                            eprescriptions?.appointments
                                ?.todayonlineappointments
                        }
                        icon={CalendarDays}
                        tone="violet"
                    />
                    <StatCard
                        label="Today's Chamber Appointments"
                        value={
                            eprescriptions?.appointments
                                ?.todayofflineappointments
                        }
                        icon={CalendarDays}
                        tone="violet"
                    />
                </div>

                <div className="mb-6 grid grid-cols-1 gap-4">
                    <div className="h-[340px] w-full rounded-xl border border-border bg-card p-4 text-card-foreground shadow-[var(--shadow-card)] sm:p-5">
                        <DoctorFilterChart
                            data={eprescriptions?.dailychartData}
                            doctorsMap={eprescriptions?.doctorsMap}
                        />
                    </div>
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

                <div className="grid grid-cols-1 gap-6 lg:grid-cols-2">
                    <div className="w-full rounded-xl border border-border bg-card p-4 text-card-foreground shadow-[var(--shadow-card)] sm:p-5">
                        <h2 className="mb-3 text-base font-semibold text-foreground">
                            Top Ten Medicines
                        </h2>
                        <Box sx={{ height: 470, width: "100%" }}>
                            <DataGrid
                                dataSet="Commodity"
                                density="compact"
                                rows={eprescriptions?.toptenmedicines}
                                columns={medicinecolumns}
                                pageSize={10}
                                rowsPerPageOptions={[5]}
                                bulkActionButtons={false}
                            />
                        </Box>
                    </div>
                    <div className="w-full rounded-xl border border-border bg-card p-4 text-card-foreground shadow-[var(--shadow-card)] sm:p-5">
                        <h2 className="mb-3 text-base font-semibold text-foreground">
                            Top Ten Companies
                        </h2>
                        <Box sx={{ height: 470, width: "100%" }}>
                            <DataGrid
                                dataSet="Commodity"
                                density="compact"
                                rows={eprescriptions?.toptencompanies}
                                columns={columns}
                                pageSize={10}
                                rowsPerPageOptions={[5]}
                                bulkActionButtons={false}
                            />
                        </Box>
                    </div>
                </div>
            </section>
        </AppLayout>
    );
}
