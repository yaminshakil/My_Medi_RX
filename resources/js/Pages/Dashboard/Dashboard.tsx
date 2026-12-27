import DoctorFilterChart from "@/Components/DoctorFilterChart";
import StatCard from "@/Components/dashboard/StatCard";
import PrescriptionCharts from "@/Components/dashboard/prescription-charts";
import TopTenTables from "@/Components/dashboard/top-ten-tables";
import AppLayout from "@/Layouts/app-layout";
import { useText } from "@/lib/bilingual";
import { type BreadcrumbItem } from "@/types";
import { Head, usePage } from "@inertiajs/react";
import { CalendarDays, Pill, UsersRound } from "lucide-react";

export default function Dashboard() {
    const { eprescriptions } = usePage().props;

    const { t } = useText();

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
                <div className="mb-6 grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-5">
                    <StatCard
                        label={t("Patients", "রোগী")}
                        value={eprescriptions?.totalpatients}
                        icon={UsersRound}
                        tone="teal"
                    />
                    <StatCard
                        label={t("Total Prescriptions", "মোট প্রেসক্রিপশন")}
                        value={eprescriptions?.totalprescription}
                        icon={Pill}
                        tone="brand"
                    />
                    <StatCard
                        label={t("Today's Prescriptions", "আজকের প্রেসক্রিপশন")}
                        value={eprescriptions?.todaytotalprescription}
                        icon={Pill}
                        tone="amber"
                    />
                    <StatCard
                        label={t(
                            "Today's New Prescriptions",
                            "আজকের নতুন প্রেসক্রিপশন",
                        )}
                        value={eprescriptions?.todaynewprescriptions}
                        icon={Pill}
                        tone="amber"
                    />
                    <StatCard
                        label={t(
                            "Today's Old Prescriptions",
                            "আজকের পুরোনো রোগীর প্রেসক্রিপশন",
                        )}
                        value={eprescriptions?.todayoldprescriptions}
                        icon={Pill}
                        tone="amber"
                    />
                </div>
                <div className="mb-6 grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
                    <StatCard
                        label={t("Total Appointments", "মোট অ্যাপয়েন্টমেন্ট")}
                        value={eprescriptions?.appointments?.totalappointments}
                        icon={CalendarDays}
                        tone="violet"
                    />
                    <StatCard
                        label={t(
                            "Today's Appointments",
                            "আজকের অ্যাপয়েন্টমেন্ট",
                        )}
                        value={eprescriptions?.appointments?.todaysappointments}
                        icon={CalendarDays}
                        tone="violet"
                    />
                    <StatCard
                        label={t(
                            "Today's Online Appointments",
                            "আজকের অনলাইন অ্যাপয়েন্টমেন্ট",
                        )}
                        value={
                            eprescriptions?.appointments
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

                <PrescriptionCharts figures={eprescriptions} />
                <TopTenTables
                    medicines={eprescriptions?.toptenmedicines}
                    companies={eprescriptions?.toptencompanies}
                />
            </section>
        </AppLayout>
    );
}
