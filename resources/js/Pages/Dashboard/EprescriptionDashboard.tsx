import { Button } from "@/Components/ui/button";
import StatCard from "@/Components/dashboard/StatCard";
import PrescriptionCharts from "@/Components/dashboard/prescription-charts";
import TopTenTables from "@/Components/dashboard/top-ten-tables";
import AppLayout from "@/Layouts/app-layout";
import { type BreadcrumbItem } from "@/types";
import { Head, Link, router } from "@inertiajs/react";
import { CalendarDays, Pill, UsersRound } from "lucide-react";
import { useState } from "react";
import { useText } from "@/lib/bilingual";

export default function EprescriptionDashboard(props) {
    const { t } = useText();
    const [open, setOpen] = useState(false);

    const handleCreatePrescription = (e) => {
        e.preventDefault();
        router.get(route("prescriptions.saveandnew"));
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

                <PrescriptionCharts figures={props?.eprescriptions} />
                <TopTenTables
                    medicines={props?.eprescriptions?.toptenmedicines}
                    companies={props?.eprescriptions?.toptencompanies}
                />
            </section>
        </AppLayout>
    );
}
