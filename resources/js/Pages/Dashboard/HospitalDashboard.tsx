import Panel from "@/Components/dashboard/Panel";
import StatCard from "@/Components/dashboard/StatCard";
import { Button } from "@/Components/ui/button";
import AppLayout from "@/Layouts/app-layout";
import { type Text, useText } from "@/lib/bilingual";
import { cn } from "@/lib/utils";
import { type BreadcrumbItem } from "@/types";
import { Head, Link, usePoll } from "@inertiajs/react";
import {
    BadgeCheck,
    Building2,
    CalendarCheck2,
    CalendarDays,
    CalendarPlus,
    CalendarX2,
    ClipboardCheck,
    FileText,
    ListOrdered,
    LogIn,
    MapPin,
    Pill,
    Stethoscope,
    UserX,
    UsersRound,
} from "lucide-react";
import type { LucideIcon } from "lucide-react";

type Hospital = {
    name: string;
    address: string;
    email: string | null;
    phone: string | null;
    verificationStatus: string;
    setupUrl: string | null;
};

type Chamber = {
    id: number;
    name: string;
    city: string;
    address: string;
    fee: string;
    isActive: boolean;
    doctor: {
        name: string;
        email: string;
    } | null;
};

type HospitalDashboardProps = {
    hospital: Hospital | null;
    stats: {
        totalDoctors: number;
        totalChambers: number;
        activeChambers: number;
        todayAppointments: number;
        pendingAppointments: number;
    };
    chambers: Chamber[];
    live: Live | null;
};

type DutyState = "on_duty" | "later" | "finished" | "on_leave";

type Live = {
    metrics: {
        registeredPatients: number;
        appointmentsToday: number;
        completedToday: number;
        remainingToday: number;
        doctorsOnDutyNow: number;
        doctorsRosteredToday: number;
        doctorsOnLeave: number;
        waitingNow: number;
        withDoctorNow: number;
    };
    onDuty: {
        doctorId: number;
        doctor: string;
        department: string | null;
        room: string | null;
        from: string | null;
        to: string | null;
        state: DutyState;
    }[];
    activity: {
        type: string;
        title: string;
        detail: string | null;
        at: string;
    }[];
    updatedAt: string;
};

const dutyLabels: Record<
    DutyState,
    { label: [string, string]; className: string }
> = {
    on_duty: {
        label: ["On duty now", "এখন ডিউটিতে"],
        className:
            "bg-emerald-100 text-emerald-800 dark:bg-emerald-400/15 dark:text-emerald-200",
    },
    later: {
        label: ["Later today", "আজ পরে"],
        className:
            "bg-sky-100 text-sky-800 dark:bg-sky-400/15 dark:text-sky-200",
    },
    finished: {
        label: ["Shift ended", "ডিউটি শেষ"],
        className:
            "bg-neutral-100 text-neutral-700 dark:bg-neutral-800 dark:text-neutral-300",
    },
    on_leave: {
        label: ["On leave", "ছুটিতে"],
        className:
            "bg-amber-100 text-amber-800 dark:bg-amber-400/15 dark:text-amber-200",
    },
};

const activityIcons: Record<string, { icon: LucideIcon; className: string }> = {
    booking: {
        icon: CalendarPlus,
        className: "text-sky-700 dark:text-sky-300",
    },
    cancellation: {
        icon: CalendarX2,
        className: "text-rose-700 dark:text-rose-300",
    },
    no_show: { icon: UserX, className: "text-amber-700 dark:text-amber-300" },
    check_in: {
        icon: LogIn,
        className: "text-violet-700 dark:text-violet-300",
    },
    consultation: {
        icon: CalendarCheck2,
        className: "text-emerald-700 dark:text-emerald-300",
    },
    prescription: { icon: Pill, className: "text-teal-700 dark:text-teal-300" },
    document: { icon: FileText, className: "text-blue-700 dark:text-blue-300" },
    discharge: {
        icon: ClipboardCheck,
        className: "text-emerald-700 dark:text-emerald-300",
    },
};

function timeAgo(
    iso: string,
    now: Date,
    { t, number, dateTime }: Text,
): string {
    const minutes = Math.round(
        (now.getTime() - new Date(iso).getTime()) / 60000,
    );
    const hours = Math.floor(minutes / 60);

    if (minutes < 1) {
        return t("just now", "এইমাত্র");
    }
    if (minutes < 60) {
        return t(`${minutes} min ago`, `${number(minutes)} মিনিট আগে`);
    }
    if (hours < 24) {
        return t(`${hours} h ago`, `${number(hours)} ঘণ্টা আগে`);
    }

    return dateTime(iso);
}

const verificationLabels: Record<string, [string, string]> = {
    approved: ["Verified", "যাচাই করা"],
    under_review: ["Under review", "যাচাই চলছে"],
    rejected: ["Verification rejected", "যাচাই গৃহীত হয়নি"],
    suspended: ["Suspended", "স্থগিত"],
    pending: ["Verification pending", "যাচাই বাকি"],
};

export default function HospitalDashboard({
    hospital,
    stats,
    chambers,
    live,
}: HospitalDashboardProps) {
    const { t, number } = useText();
    const breadcrumbs: BreadcrumbItem[] = [
        { title: t("Dashboard", "ড্যাশবোর্ড"), href: "/admin/dashboard" },
    ];
    usePoll(15000, { only: ["live"] });

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={t("Hospital Dashboard", "হাসপাতালের ড্যাশবোর্ড")} />
            <main className="flex flex-1 flex-col gap-6 p-4 md:p-6">
                <section className="overflow-hidden rounded-2xl bg-gradient-to-r from-teal-800 via-teal-700 to-cyan-700 p-6 text-white shadow-sm md:p-8">
                    <div className="flex flex-col gap-5 md:flex-row md:items-center md:justify-between">
                        <div className="flex items-start gap-4">
                            <div className="rounded-xl bg-white/15 p-3">
                                <Building2
                                    className="size-7"
                                    aria-hidden="true"
                                />
                            </div>
                            <div>
                                <p className="text-sm font-medium text-teal-100">
                                    {t(
                                        "Hospital overview",
                                        "হাসপাতালের সারাংশ",
                                    )}
                                </p>
                                <h1 className="mt-1 text-2xl font-semibold tracking-tight md:text-3xl">
                                    {hospital?.name ??
                                        t(
                                            "Hospital dashboard",
                                            "হাসপাতালের ড্যাশবোর্ড",
                                        )}
                                </h1>
                                <p className="mt-2 max-w-2xl text-sm text-teal-50/90">
                                    {hospital
                                        ? hospital.address
                                        : t(
                                              "No hospital profile is currently linked to your account.",
                                              "আপনার অ্যাকাউন্টে এখনো কোনো হাসপাতাল যুক্ত নেই।",
                                          )}
                                </p>
                            </div>
                        </div>
                        {hospital && (
                            <div className="flex w-fit items-center gap-2 rounded-full bg-white/15 px-3 py-2 text-sm font-medium">
                                <BadgeCheck
                                    className="size-4"
                                    aria-hidden="true"
                                />
                                {t(
                                    ...(verificationLabels[
                                        hospital.verificationStatus
                                    ] ?? verificationLabels.pending),
                                )}
                            </div>
                        )}
                    </div>
                    {hospital && (hospital.email || hospital.phone) && (
                        <div className="mt-5 flex flex-wrap gap-x-6 gap-y-2 border-t border-white/15 pt-4 text-sm text-teal-50/90">
                            {hospital.email && <span>{hospital.email}</span>}
                            {hospital.phone && <span>{hospital.phone}</span>}
                        </div>
                    )}
                </section>

                {(!hospital || hospital.setupUrl) && (
                    <Panel
                        title={
                            hospital
                                ? t(
                                      "Finish your verification",
                                      "যাচাই শেষ করুন",
                                  )
                                : t(
                                      "Register your hospital",
                                      "হাসপাতাল নিবন্ধন করুন",
                                  )
                        }
                    >
                        <p className="text-sm text-muted-foreground">
                            {hospital
                                ? t(
                                      "Upload your medical licence and health authority approval. The hospital tools open as soon as an administrator approves them.",
                                      "মেডিকেল লাইসেন্স ও স্বাস্থ্য কর্তৃপক্ষের অনুমোদনপত্র দিন। অ্যাডমিন অনুমোদন করলেই হাসপাতালের পাতাগুলো খুলবে।",
                                  )
                                : t(
                                      "Enter the hospital's details and place on the map, then upload its licences. An administrator reviews them.",
                                      "হাসপাতালের তথ্য ও মানচিত্রে অবস্থান দিন, তারপর লাইসেন্স দিন। অ্যাডমিন তা যাচাই করবেন।",
                                  )}
                        </p>
                        <Button asChild className="mt-4">
                            <Link
                                href={
                                    hospital?.setupUrl ??
                                    route("hospital.create")
                                }
                            >
                                {hospital
                                    ? t(
                                          "Open verification",
                                          "যাচাইয়ের পাতা খুলুন",
                                      )
                                    : t(
                                          "Register hospital",
                                          "হাসপাতাল নিবন্ধন",
                                      )}
                            </Link>
                        </Button>
                    </Panel>
                )}

                {live && (
                    <LiveOverview
                        live={live}
                        totalDoctors={stats.totalDoctors}
                    />
                )}

                {hospital && !hospital.setupUrl && (
                    <section className="rounded-2xl border border-sidebar-border/70 bg-white shadow-sm dark:border-sidebar-border dark:bg-neutral-900">
                        <div className="flex flex-col gap-1 border-b border-sidebar-border/70 px-5 py-4 dark:border-sidebar-border sm:flex-row sm:items-center sm:justify-between">
                            <div>
                                <h2 className="text-lg font-semibold text-foreground">
                                    {t(
                                        "Chambers and doctors",
                                        "চেম্বার ও ডাক্তার",
                                    )}
                                </h2>
                                <p className="text-sm text-muted-foreground">
                                    {t(
                                        "Doctors connected to your hospital through their chambers.",
                                        "চেম্বারের মাধ্যমে আপনার হাসপাতালে যুক্ত ডাক্তার।",
                                    )}
                                </p>
                            </div>
                            <span className="text-sm text-muted-foreground">
                                {t(
                                    `${chambers.length} chambers`,
                                    `${number(chambers.length)}টি চেম্বার`,
                                )}
                            </span>
                        </div>

                        {chambers.length > 0 ? (
                            <div className="grid gap-4 p-4 md:grid-cols-2 xl:grid-cols-3">
                                {chambers.map((chamber) => (
                                    <article
                                        key={chamber.id}
                                        className="rounded-xl border border-sidebar-border/70 p-4 dark:border-sidebar-border"
                                    >
                                        <div className="flex items-start justify-between gap-3">
                                            <div className="flex min-w-0 items-center gap-3">
                                                <div className="rounded-lg bg-teal-50 p-2.5 text-teal-700 dark:bg-teal-950 dark:text-teal-300">
                                                    <Stethoscope
                                                        className="size-5"
                                                        aria-hidden="true"
                                                    />
                                                </div>
                                                <div className="min-w-0">
                                                    <h3 className="truncate font-semibold text-foreground">
                                                        {chamber.name}
                                                    </h3>
                                                    <p className="mt-0.5 truncate text-sm text-muted-foreground">
                                                        {chamber.doctor?.name ??
                                                            t(
                                                                "Doctor not assigned",
                                                                "ডাক্তার ঠিক করা হয়নি",
                                                            )}
                                                    </p>
                                                </div>
                                            </div>
                                            <span
                                                className={`shrink-0 rounded-full px-2.5 py-1 text-xs font-medium ${
                                                    chamber.isActive
                                                        ? "bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-300"
                                                        : "bg-neutral-100 text-neutral-700 dark:bg-neutral-800 dark:text-neutral-300"
                                                }`}
                                            >
                                                {chamber.isActive
                                                    ? t("Active", "চালু")
                                                    : t("Inactive", "বন্ধ")}
                                            </span>
                                        </div>

                                        <div className="mt-4 flex flex-col gap-2 border-t border-sidebar-border/70 pt-3 text-sm text-muted-foreground dark:border-sidebar-border">
                                            <p className="flex items-start gap-2">
                                                <MapPin
                                                    className="mt-0.5 size-4 shrink-0"
                                                    aria-hidden="true"
                                                />
                                                <span>
                                                    {[
                                                        chamber.address,
                                                        chamber.city,
                                                    ]
                                                        .filter(Boolean)
                                                        .join(", ") ||
                                                        t(
                                                            "No address provided",
                                                            "ঠিকানা দেওয়া হয়নি",
                                                        )}
                                                </span>
                                            </p>
                                            {chamber.doctor?.email && (
                                                <p className="truncate pl-6">
                                                    {chamber.doctor.email}
                                                </p>
                                            )}
                                            <p className="pl-6 font-medium text-foreground">
                                                {t(
                                                    `BDT ${number(Number(chamber.fee))} consultation fee`,
                                                    `ফি ৳${number(Number(chamber.fee))}`,
                                                )}
                                            </p>
                                        </div>
                                    </article>
                                ))}
                            </div>
                        ) : (
                            <div className="flex flex-col items-center px-6 py-12 text-center">
                                <div className="rounded-full bg-teal-50 p-3 text-teal-700 dark:bg-teal-950 dark:text-teal-300">
                                    <Building2
                                        className="size-6"
                                        aria-hidden="true"
                                    />
                                </div>
                                <h3 className="mt-4 font-semibold text-foreground">
                                    {t(
                                        "No doctors yet",
                                        "এখনো কোনো ডাক্তার নেই",
                                    )}
                                </h3>
                                <p className="mt-1 max-w-md text-sm text-muted-foreground">
                                    {t(
                                        "Add your doctors by BMDC number on the Hospital Doctors page.",
                                        "হাসপাতালের ডাক্তার পাতায় বিএমডিসি নম্বর দিয়ে ডাক্তার যোগ করুন।",
                                    )}
                                </p>
                            </div>
                        )}
                    </section>
                )}
            </main>
        </AppLayout>
    );
}

function LiveOverview({
    live,
    totalDoctors,
}: {
    live: Live;
    totalDoctors: number;
}) {
    const text = useText();
    const { t, number, clock, time } = text;
    const { metrics } = live;
    const now = new Date(live.updatedAt);

    return (
        <>
            <section
                aria-label={t("Today at a glance", "আজ এক নজরে")}
                className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4"
            >
                <StatCard
                    label={t("Registered patients", "নিবন্ধিত রোগী")}
                    value={metrics.registeredPatients}
                    icon={UsersRound}
                    tone="brand"
                    href={route("hospital.records.index")}
                    hint={t(
                        "Everyone seen or booked at this hospital",
                        "এই হাসপাতালে দেখানো বা বুকিং দেওয়া সবাই",
                    )}
                />
                <StatCard
                    label={t("Appointments today", "আজকের অ্যাপয়েন্টমেন্ট")}
                    value={metrics.appointmentsToday}
                    icon={CalendarDays}
                    tone="amber"
                    hint={t(
                        `${metrics.completedToday} completed · ${metrics.remainingToday} still to come`,
                        `${number(metrics.completedToday)}টি সম্পন্ন · ${number(metrics.remainingToday)}টি বাকি`,
                    )}
                />
                <StatCard
                    label={t("Doctors on duty now", "এখন ডিউটিতে থাকা ডাক্তার")}
                    value={metrics.doctorsOnDutyNow}
                    icon={Stethoscope}
                    tone="emerald"
                    hint={
                        t(
                            `${metrics.doctorsRosteredToday} rostered today · ${totalDoctors} in total`,
                            `আজ রোস্টারে ${number(metrics.doctorsRosteredToday)} জন · মোট ${number(totalDoctors)} জন`,
                        ) +
                        (metrics.doctorsOnLeave
                            ? t(
                                  ` · ${metrics.doctorsOnLeave} on leave`,
                                  ` · ছুটিতে ${number(metrics.doctorsOnLeave)} জন`,
                              )
                            : "")
                    }
                />
                <StatCard
                    label={t("In the queue now", "এখন সিরিয়ালে")}
                    value={metrics.waitingNow}
                    icon={ListOrdered}
                    tone="violet"
                    href={route("hospital.queue.index")}
                    hint={t(
                        `waiting · ${metrics.withDoctorNow} with a doctor`,
                        `অপেক্ষায় · ডাক্তারের কাছে ${number(metrics.withDoctorNow)} জন`,
                    )}
                />
            </section>

            <div className="grid gap-6 xl:grid-cols-[minmax(0,2fr)_minmax(0,3fr)]">
                <Panel
                    title={t("On duty today", "আজ ডিউটিতে")}
                    actions={
                        <span className="text-xs text-muted-foreground">
                            {t(
                                "From the roster and visiting hours",
                                "রোস্টার ও রোগী দেখার সময় থেকে",
                            )}
                        </span>
                    }
                    bodyClassName="p-0"
                >
                    {live.onDuty.length === 0 ? (
                        <p className="px-5 py-8 text-center text-sm text-muted-foreground">
                            {t(
                                "No doctors are rostered for today.",
                                "আজ কোনো ডাক্তারের ডিউটি নেই।",
                            )}
                        </p>
                    ) : (
                        <ul className="divide-y divide-border">
                            {live.onDuty.map((row, index) => (
                                <li
                                    key={`${row.doctorId}-${row.from}-${index}`}
                                    className="flex items-center gap-3 px-5 py-3"
                                >
                                    <div className="min-w-0 flex-1">
                                        <p className="truncate font-medium text-foreground">
                                            {row.doctor}
                                        </p>
                                        <p className="truncate text-xs text-muted-foreground">
                                            {[
                                                row.from && row.to
                                                    ? t(
                                                          `${row.from}–${row.to}`,
                                                          `${clock(row.from)}–${clock(row.to)}`,
                                                      )
                                                    : row.state === "on_leave"
                                                      ? t("All day", "সারা দিন")
                                                      : null,
                                                row.department,
                                                row.room,
                                            ]
                                                .filter(Boolean)
                                                .join(" · ")}
                                        </p>
                                    </div>
                                    <span
                                        className={cn(
                                            "shrink-0 rounded-full px-2.5 py-1 text-xs font-medium",
                                            dutyLabels[row.state].className,
                                        )}
                                    >
                                        {t(...dutyLabels[row.state].label)}
                                    </span>
                                </li>
                            ))}
                        </ul>
                    )}
                </Panel>

                <Panel
                    title={t("Recent activity", "সাম্প্রতিক কার্যক্রম")}
                    actions={
                        <span className="flex items-center gap-1.5 text-xs text-muted-foreground">
                            <span className="relative flex size-2">
                                <span className="absolute inline-flex size-full animate-ping rounded-full bg-emerald-500 opacity-60 motion-reduce:animate-none" />
                                <span className="relative inline-flex size-2 rounded-full bg-emerald-500" />
                            </span>
                            {t(
                                `Live · updated ${time(live.updatedAt)}`,
                                `লাইভ · হালনাগাদ ${time(live.updatedAt)}`,
                            )}
                        </span>
                    }
                    bodyClassName="p-0"
                >
                    {live.activity.length === 0 ? (
                        <p className="px-5 py-8 text-center text-sm text-muted-foreground">
                            {t(
                                "Nothing has happened in the last 7 days yet.",
                                "গত ৭ দিনে কোনো কার্যক্রম নেই।",
                            )}
                        </p>
                    ) : (
                        <ol className="max-h-[440px] divide-y divide-border overflow-y-auto">
                            {live.activity.map((event, index) => {
                                const { icon: Icon, className } =
                                    activityIcons[event.type] ??
                                    activityIcons.booking;

                                return (
                                    <li
                                        key={`${event.type}-${event.at}-${index}`}
                                        className="flex items-start gap-3 px-5 py-3"
                                    >
                                        <Icon
                                            className={cn(
                                                "mt-0.5 size-4 shrink-0",
                                                className,
                                            )}
                                            aria-hidden="true"
                                        />
                                        <div className="min-w-0 flex-1">
                                            <p className="text-sm font-medium text-foreground">
                                                {event.title}
                                            </p>
                                            {event.detail && (
                                                <p className="truncate text-xs text-muted-foreground">
                                                    {event.detail}
                                                </p>
                                            )}
                                        </div>
                                        <time
                                            dateTime={event.at}
                                            className="shrink-0 text-xs text-muted-foreground"
                                        >
                                            {timeAgo(event.at, now, text)}
                                        </time>
                                    </li>
                                );
                            })}
                        </ol>
                    )}
                </Panel>
            </div>
        </>
    );
}
