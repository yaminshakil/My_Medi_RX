import { Button } from "@/Components/ui/button";
import AppLayout from "@/Layouts/app-layout";
import { useText } from "@/lib/bilingual";
import { useWord } from "@/lib/words";
import { type AppPageProps, type BreadcrumbItem } from "@/types";
import { Head, Link, usePage } from "@inertiajs/react";
import {
    Activity,
    Baby,
    CalendarDays,
    CheckCircle2,
    Clock3,
    Droplet,
    HeartPulse,
    Pill,
} from "lucide-react";
import type { LucideIcon } from "lucide-react";

type PatientDashboardInfo = {
    name: string;
    totalappoinments: number;
    newappointments: number;
    upcomingAppointments: number;
    totalprescriptions: number;
    activePrescriptions: number;
    medications: {
        active: number;
        today: {
            total: number;
            taken: number;
            missed: number;
            upcoming: number;
            skipped: number;
            snoozed: number;
        };
        adherence: {
            total: number;
            taken: number;
            missed: number;
            skipped: number;
            percentage: number | null;
        };
    };
    vitals: {
        recordedAt: string | null;
        bloodPressure: string | null;
        heartRate: number | null;
        oxygenSaturation: number | null;
        temperature: number | string | null;
        weight: number | string | null;
        bmi: number | string | null;
    };
    pregnancy: {
        status: "not_started" | "inactive" | "needs_review" | "active";
        currentWeek?: number;
        daysToGo?: number;
        estimatedDueDate?: string;
    };
    cycle: {
        status: "not_started" | "inactive" | "active";
        currentCycleDay?: number | null;
        phase?: string;
        nextPeriod?: string | null;
    };
};

type SummaryCardProps = {
    title: string;
    value: number | string;
    description: string;
    icon: LucideIcon;
    href: string;
};

function SummaryCard({
    title,
    value,
    description,
    icon: Icon,
    href,
}: SummaryCardProps) {
    const { number } = useText();

    return (
        <Link
            href={href}
            className="group rounded-xl border border-sidebar-border/70 bg-card p-5 transition hover:border-primary/40 hover:shadow-sm dark:border-sidebar-border"
        >
            <div className="flex items-start justify-between gap-4">
                <div>
                    <p className="text-sm font-medium text-muted-foreground">
                        {title}
                    </p>
                    <p className="mt-2 text-3xl font-semibold text-foreground">
                        {typeof value === "number" ? number(value) : value}
                    </p>
                </div>
                <span className="rounded-lg bg-primary/10 p-3 text-primary">
                    <Icon className="size-5" aria-hidden="true" />
                </span>
            </div>
            <p className="mt-4 text-sm text-muted-foreground">{description}</p>
        </Link>
    );
}

function HealthMetric({
    label,
    value,
    unit,
}: {
    label: string;
    value: number | string | null;
    unit?: string;
}) {
    const { number } = useText();

    return (
        <div className="rounded-lg bg-muted/50 p-3">
            <p className="text-xs text-muted-foreground">{label}</p>
            <p className="mt-1 font-semibold text-foreground">
                {value === null
                    ? "—"
                    : typeof value === "string" && Number.isNaN(Number(value))
                      ? value.replace(/\d+/g, (digits) =>
                            number(Number(digits)),
                        )
                      : number(Number(value))}
                {value !== null && unit ? ` ${unit}` : ""}
            </p>
        </div>
    );
}

export default function PatientDashboard() {
    const { patientinfo } = usePage<
        AppPageProps & { patientinfo: PatientDashboardInfo }
    >().props;
    const { medications, vitals, pregnancy, cycle } = patientinfo;
    const { t, number, date } = useText();
    const word = useWord();
    const breadcrumbs: BreadcrumbItem[] = [
        { title: t("Dashboard", "ড্যাশবোর্ড"), href: "/admin/dashboard" },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={t("Patient Dashboard", "রোগীর ড্যাশবোর্ড")} />
            <div className="flex flex-1 flex-col gap-6 p-4 md:p-6">
                <section className="rounded-xl bg-primary p-6 text-primary-foreground md:p-8">
                    <p className="text-sm font-medium text-primary-foreground/80">
                        {t("Patient dashboard", "রোগীর ড্যাশবোর্ড")}
                    </p>
                    <h1 className="mt-2 text-2xl font-semibold md:text-3xl">
                        {t("Welcome back,", "স্বাগতম,")} {patientinfo.name}
                    </h1>
                    <p className="mt-2 max-w-2xl text-sm text-primary-foreground/80">
                        {t(
                            "Your appointments, medications, and health information at a glance.",
                            "আপনার অ্যাপয়েন্টমেন্ট, ওষুধ ও স্বাস্থ্যের তথ্য এক নজরে।",
                        )}
                    </p>
                </section>

                <section className="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                    <SummaryCard
                        title={t("Appointments", "অ্যাপয়েন্টমেন্ট")}
                        value={patientinfo.totalappoinments}
                        description={t(
                            `${patientinfo.upcomingAppointments} upcoming`,
                            `সামনে ${number(patientinfo.upcomingAppointments)}টি`,
                        )}
                        icon={CalendarDays}
                        href={route("appointments.index")}
                    />
                    <SummaryCard
                        title={t(
                            "Pending appointments",
                            "অপেক্ষমাণ অ্যাপয়েন্টমেন্ট",
                        )}
                        value={patientinfo.newappointments}
                        description={t(
                            "Awaiting confirmation",
                            "নিশ্চিত হওয়ার অপেক্ষায়",
                        )}
                        icon={Clock3}
                        href={route("appointments.index")}
                    />
                    <SummaryCard
                        title={t("Prescriptions", "প্রেসক্রিপশন")}
                        value={patientinfo.totalprescriptions}
                        description={t(
                            `${patientinfo.activePrescriptions} active`,
                            `চলমান ${number(patientinfo.activePrescriptions)}টি`,
                        )}
                        icon={Pill}
                        href={route("prescriptions.index")}
                    />
                    <SummaryCard
                        title={t(
                            "Blood bank & donors",
                            "ব্লাড ব্যাংক ও রক্তদাতা",
                        )}
                        value={t("Open", "খুলুন")}
                        description={t(
                            "Find live blood availability or request donors",
                            "রক্ত খুঁজুন বা রক্তদাতা চান",
                        )}
                        icon={Droplet}
                        href={route("patient.blood-bank.index")}
                    />
                </section>

                <section className="grid gap-6 xl:grid-cols-2">
                    <article className="rounded-xl border border-sidebar-border/70 bg-card p-5 dark:border-sidebar-border">
                        <div className="flex flex-wrap items-center justify-between gap-4">
                            <div>
                                <h2 className="text-lg font-semibold text-foreground">
                                    {t("Medication overview", "ওষুধের সারাংশ")}
                                </h2>
                                <p className="mt-1 text-sm text-muted-foreground">
                                    {t(
                                        "Today’s scheduled doses and recent adherence",
                                        "আজকের ডোজ ও সাম্প্রতিক নিয়মিততা",
                                    )}
                                </p>
                            </div>
                            <Button asChild>
                                <Link href={route("patient.care.medicines")}>
                                    <Pill
                                        className="size-4"
                                        aria-hidden="true"
                                    />
                                    {t("Take today’s medicines", "আজকের ওষুধ")}
                                </Link>
                            </Button>
                        </div>
                        <div className="mt-5 grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-5">
                            <HealthMetric
                                label={t("Active medicines", "চলমান ওষুধ")}
                                value={medications.active}
                            />
                            <HealthMetric
                                label={t("Due today", "আজকের ডোজ")}
                                value={medications.today.total}
                            />
                            <HealthMetric
                                label={t("Taken today", "আজ নেওয়া")}
                                value={medications.today.taken}
                            />
                            <HealthMetric
                                label={t("Upcoming today", "আজ সামনে আছে")}
                                value={medications.today.upcoming}
                            />
                            <HealthMetric
                                label={t("Missed today", "আজ বাদ পড়েছে")}
                                value={medications.today.missed}
                            />
                        </div>
                        <div className="mt-5 flex items-center gap-3 rounded-lg bg-muted/50 p-4">
                            <CheckCircle2
                                className="size-5 shrink-0 text-emerald-600 dark:text-emerald-400"
                                aria-hidden="true"
                            />
                            <p className="text-sm text-foreground">
                                {t("30-day adherence:", "৩০ দিনের নিয়মিততা:")}{" "}
                                <span className="font-semibold">
                                    {medications.adherence.percentage === null
                                        ? t(
                                              "No dose history",
                                              "ডোজের ইতিহাস নেই",
                                          )
                                        : `${number(medications.adherence.percentage)}%`}
                                </span>
                                {medications.adherence.total > 0 && (
                                    <span className="text-muted-foreground">
                                        {" "}
                                        ({number(medications.adherence.taken)}/
                                        {number(medications.adherence.total)}{" "}
                                        {t("doses", "ডোজ")})
                                    </span>
                                )}
                            </p>
                        </div>
                    </article>

                    <article className="rounded-xl border border-sidebar-border/70 bg-card p-5 dark:border-sidebar-border">
                        <div className="flex items-center justify-between gap-4">
                            <div>
                                <h2 className="text-lg font-semibold text-foreground">
                                    {t(
                                        "Latest vitals",
                                        "সর্বশেষ স্বাস্থ্য পরিমাপ",
                                    )}
                                </h2>
                                <p className="mt-1 text-sm text-muted-foreground">
                                    {vitals.recordedAt
                                        ? t(
                                              `Recorded ${date(vitals.recordedAt)}`,
                                              `পরিমাপ ${date(vitals.recordedAt)}`,
                                          )
                                        : t(
                                              "Your latest recorded health metrics",
                                              "আপনার সর্বশেষ স্বাস্থ্য পরিমাপ",
                                          )}
                                </p>
                            </div>
                            <HeartPulse
                                className="size-5 text-primary"
                                aria-hidden="true"
                            />
                        </div>
                        {vitals.recordedAt ? (
                            <div className="mt-5 grid grid-cols-2 gap-3 sm:grid-cols-3">
                                <HealthMetric
                                    label={t("Blood pressure", "রক্তচাপ")}
                                    value={vitals.bloodPressure}
                                    unit={t("mmHg", "মিমি পারদ")}
                                />
                                <HealthMetric
                                    label={t("Heart rate", "হৃৎস্পন্দন")}
                                    value={vitals.heartRate}
                                    unit={t("bpm", "বার/মিনিট")}
                                />
                                <HealthMetric
                                    label={t("Oxygen", "অক্সিজেন")}
                                    value={vitals.oxygenSaturation}
                                    unit="%"
                                />
                                <HealthMetric
                                    label={t("Temperature", "তাপমাত্রা")}
                                    value={vitals.temperature}
                                    unit="°C"
                                />
                                <HealthMetric
                                    label={t("Weight", "ওজন")}
                                    value={vitals.weight}
                                    unit={t("kg", "কেজি")}
                                />
                                <HealthMetric
                                    label={t("BMI", "বিএমআই")}
                                    value={vitals.bmi}
                                />
                            </div>
                        ) : (
                            <div className="mt-5 rounded-lg bg-muted/50 p-4 text-sm text-muted-foreground">
                                {t(
                                    "No vital readings have been recorded yet.",
                                    "এখনো কোনো পরিমাপ নেই।",
                                )}
                            </div>
                        )}
                    </article>
                </section>

                <section className="grid gap-6 lg:grid-cols-2">
                    <article className="rounded-xl border border-sidebar-border/70 bg-card p-5 dark:border-sidebar-border">
                        <div className="flex items-center gap-3">
                            <span className="rounded-lg bg-pink-100 p-2 text-pink-700 dark:bg-pink-950 dark:text-pink-300">
                                <Baby className="size-5" aria-hidden="true" />
                            </span>
                            <div>
                                <h2 className="text-lg font-semibold text-foreground">
                                    {t("Pregnancy tracking", "গর্ভাবস্থা")}
                                </h2>
                                <p className="text-sm text-muted-foreground">
                                    {t(
                                        "Your pregnancy profile summary",
                                        "আপনার গর্ভাবস্থার সারাংশ",
                                    )}
                                </p>
                            </div>
                        </div>
                        <div className="mt-5">
                            {pregnancy.status === "active" ? (
                                <>
                                    <p className="text-2xl font-semibold text-foreground">
                                        {t("Week", "সপ্তাহ")}{" "}
                                        {number(pregnancy.currentWeek ?? 0)}
                                    </p>
                                    <p className="mt-1 text-sm text-muted-foreground">
                                        {t(
                                            "Estimated due date:",
                                            "সম্ভাব্য প্রসবের তারিখ:",
                                        )}{" "}
                                        {pregnancy.estimatedDueDate &&
                                            date(pregnancy.estimatedDueDate)}
                                    </p>
                                </>
                            ) : (
                                <p className="text-sm text-muted-foreground">
                                    {pregnancy.status === "inactive"
                                        ? t(
                                              "Pregnancy tracking is inactive.",
                                              "গর্ভাবস্থার হিসাব বন্ধ আছে।",
                                          )
                                        : pregnancy.status === "needs_review"
                                          ? t(
                                                "Review your pregnancy dates to see an accurate summary.",
                                                "সঠিক সারাংশের জন্য তারিখগুলো দেখে নিন।",
                                            )
                                          : t(
                                                "No pregnancy tracking profile has been set up.",
                                                "গর্ভাবস্থার প্রোফাইল তৈরি করা হয়নি।",
                                            )}
                                </p>
                            )}
                        </div>
                    </article>

                    <article className="rounded-xl border border-sidebar-border/70 bg-card p-5 dark:border-sidebar-border">
                        <div className="flex items-center gap-3">
                            <span className="rounded-lg bg-violet-100 p-2 text-violet-700 dark:bg-violet-950 dark:text-violet-300">
                                <Activity
                                    className="size-5"
                                    aria-hidden="true"
                                />
                            </span>
                            <div>
                                <h2 className="text-lg font-semibold text-foreground">
                                    {t("Menstrual cycle", "মাসিক চক্র")}
                                </h2>
                                <p className="text-sm text-muted-foreground">
                                    {t(
                                        "Cycle phase and next-period estimate",
                                        "চক্রের ধাপ ও পরের মাসিকের সম্ভাব্য দিন",
                                    )}
                                </p>
                            </div>
                        </div>
                        <div className="mt-5">
                            {cycle.status === "active" ? (
                                <>
                                    <p className="text-2xl font-semibold text-foreground">
                                        {cycle.phase && word(cycle.phase)}
                                    </p>
                                    <p className="mt-1 text-sm text-muted-foreground">
                                        {cycle.currentCycleDay
                                            ? `${t("Cycle day", "চক্রের দিন")} ${number(cycle.currentCycleDay)}`
                                            : t(
                                                  "Cycle day unavailable",
                                                  "চক্রের দিন জানা নেই",
                                              )}
                                        {cycle.nextPeriod
                                            ? ` · ${t("Next period:", "পরের মাসিক:")} ${date(cycle.nextPeriod)}`
                                            : ""}
                                    </p>
                                </>
                            ) : (
                                <p className="text-sm text-muted-foreground">
                                    {cycle.status === "inactive"
                                        ? t(
                                              "Menstrual cycle tracking is inactive.",
                                              "মাসিক চক্রের হিসাব বন্ধ আছে।",
                                          )
                                        : t(
                                              "No menstrual cycle profile has been set up.",
                                              "মাসিক চক্রের প্রোফাইল তৈরি করা হয়নি।",
                                          )}
                                </p>
                            )}
                        </div>
                    </article>
                </section>
            </div>
        </AppLayout>
    );
}
