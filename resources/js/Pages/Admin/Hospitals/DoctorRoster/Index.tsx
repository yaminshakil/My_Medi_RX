import Panel from "@/Components/dashboard/Panel";
import ExportButtons from "@/Components/hospital/export-buttons";
import FlashBanner from "@/Components/hospital/FlashBanner";
import InputError from "@/Components/input-error";
import { Pagination } from "@/Components/pagination";
import { ConfirmButton, Field, fieldClass } from "@/Components/patient/ui";
import { Button } from "@/Components/ui/button";
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from "@/Components/ui/dialog";
import { Tabs, TabsContent, TabsList, TabsTrigger } from "@/Components/ui/tabs";
import AppLayout from "@/Layouts/app-layout";
import { useText } from "@/lib/bilingual";
import { Head, router, useForm } from "@inertiajs/react";
import dayjs from "dayjs";
import { Pencil, Plus, Trash2 } from "lucide-react";
import { type FormEvent, type ReactNode, useState } from "react";
import DoctorAssignmentFields, {
    type Assignment,
    type ShiftOption,
} from "./DoctorAssignmentFields";

type Kind = "availability" | "shifts" | "rosters" | "leaves";

type Named = { id: number; name: string } | null;

type Paginated<T> = {
    data: T[];
    from: number | null;
    to: number | null;
    total: number;
    links: { url: string | null; label: string; active: boolean }[];
};

type Shift = ShiftOption & {
    break_start: string | null;
    break_end: string | null;
};

type Entry = {
    id: number;
    hospital_id: number;
    department_id: number;
    doctor_id: number;
    shift_id: number | null;
    start_time: string;
    end_time: string;
    room_label: string | null;
    doctor?: Named;
    department?: Named;
    shift?: Named;
};

type Availability = Entry & {
    day_of_week: number;
    slot_duration: number;
    max_patients: number | null;
    is_available: boolean;
};

type Roster = Entry & {
    roster_date: string;
    status: string;
    notes: string | null;
};

type Leave = {
    id: number;
    start_date: string;
    end_date: string;
    start_time: string | null;
    end_time: string | null;
    leave_type: string;
    reason: string | null;
    status: string;
    booked: number;
    doctor?: Named;
};

type Props = {
    shifts: Shift[];
    availabilities: Paginated<Availability>;
    rosters: Paginated<Roster>;
    leaves: Paginated<Leave>;
    filters: { hospital_id: number | null };
    hospitals: { id: number; hospital_name: string }[];
};

type Editing =
    | { kind: "shifts"; item: Shift | null }
    | { kind: "availability"; item: Availability | null }
    | { kind: "rosters"; item: Roster | null }
    | { kind: "leaves"; item: null };

const DAYS: [string, string][] = [
    ["Sunday", "রবিবার"],
    ["Monday", "সোমবার"],
    ["Tuesday", "মঙ্গলবার"],
    ["Wednesday", "বুধবার"],
    ["Thursday", "বৃহস্পতিবার"],
    ["Friday", "শুক্রবার"],
    ["Saturday", "শনিবার"],
];

const clock = (time?: string | null) => (time ?? "").slice(0, 5);
const day = (value: string) => dayjs(value).format("YYYY-MM-DD");

/** An end at or before the start is on the next day. */
const isOvernight = (start: string, end: string) =>
    start !== "" && end !== "" && clock(end) <= clock(start);

export default function DoctorRosterIndex({
    shifts,
    availabilities,
    rosters,
    leaves,
    filters,
    hospitals,
}: Props) {
    const { t, number, date } = useText();
    const [tab, setTab] = useState<Kind>("availability");
    const [editing, setEditing] = useState<Editing | null>(null);
    const title = t("Doctor hours and duty", "ডাক্তারের সময় ও ডিউটি");
    const hospitalId = filters.hospital_id ?? hospitals[0]?.id;

    const statuses: Record<string, string> = {
        scheduled: t("Scheduled", "নির্ধারিত"),
        completed: t("Completed", "সম্পন্ন"),
        cancelled: t("Cancelled", "বাতিল"),
        pending: t("Waiting for approval", "অনুমোদনের অপেক্ষায়"),
        approved: t("Approved", "অনুমোদিত"),
        rejected: t("Rejected", "নামঞ্জুর"),
    };
    const leaveTypes = useLeaveTypes();
    const hours = (start: string, end: string) =>
        `${clock(start)}–${clock(end)}${isOvernight(start, end) ? ` (${t("next day", "পরের দিন")})` : ""}`;

    const actions = (edit: () => void, url: string) => (
        <div className="flex flex-wrap gap-2">
            <Button size="sm" variant="outline" onClick={edit}>
                <Pencil />
                {t("Edit", "সম্পাদনা")}
            </Button>
            <ConfirmButton
                question={t("Delete? Press again", "মুছে ফেলবেন? আবার চাপুন")}
                onConfirm={() => router.delete(url, { preserveScroll: true })}
            >
                <Trash2 />
                {t("Delete", "মুছুন")}
            </ConfirmButton>
        </div>
    );
    const addButton = (label: string, next: Editing) => (
        <Button size="sm" onClick={() => setEditing(next)}>
            <Plus />
            {label}
        </Button>
    );

    return (
        <AppLayout>
            <Head title={title} />
            <section className="mx-auto w-full max-w-[1400px] space-y-5 p-4 sm:p-6">
                <header className="flex flex-col gap-3 lg:flex-row lg:items-end lg:justify-between">
                    <div>
                        <h1 className="text-2xl font-semibold text-foreground">
                            {title}
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            {t(
                                "Shifts, weekly hours, duty on a date, and leave.",
                                "শিফট, সাপ্তাহিক সময়, তারিখ অনুযায়ী ডিউটি ও ছুটি।",
                            )}
                        </p>
                    </div>
                    <div className="flex flex-wrap items-center gap-2">
                        {hospitals.length > 1 && (
                            <select
                                aria-label={t("Hospital", "হাসপাতাল")}
                                className={`${fieldClass} w-auto max-w-full`}
                                value={filters.hospital_id ?? ""}
                                onChange={(event) =>
                                    router.get(
                                        route("admin.doctor-roster.index"),
                                        event.target.value
                                            ? {
                                                  hospital_id:
                                                      event.target.value,
                                              }
                                            : {},
                                    )
                                }
                            >
                                <option value="">
                                    {t("All hospitals", "সব হাসপাতাল")}
                                </option>
                                {hospitals.map((hospital) => (
                                    <option
                                        key={hospital.id}
                                        value={hospital.id}
                                    >
                                        {hospital.hospital_name}
                                    </option>
                                ))}
                            </select>
                        )}
                        {hospitalId &&
                            (hospitals.length === 1 || filters.hospital_id) && (
                                <ExportButtons
                                    list="roster"
                                    hospitalId={hospitalId}
                                    from={dayjs()
                                        .startOf("month")
                                        .format("YYYY-MM-DD")}
                                    to={dayjs()
                                        .endOf("month")
                                        .format("YYYY-MM-DD")}
                                />
                            )}
                    </div>
                </header>

                {editing === null && (
                    <FlashBanner errorKeys={["leave", "status", "roster"]} />
                )}

                <Tabs
                    value={tab}
                    onValueChange={(value) => setTab(value as Kind)}
                >
                    <TabsList className="flex h-auto flex-wrap">
                        <TabsTrigger value="availability">
                            {t("Weekly hours", "সাপ্তাহিক সময়")}
                        </TabsTrigger>
                        <TabsTrigger value="shifts">
                            {t("Shifts", "শিফট")}
                        </TabsTrigger>
                        <TabsTrigger value="rosters">
                            {t("Duty roster", "ডিউটি রোস্টার")}
                        </TabsTrigger>
                        <TabsTrigger value="leaves">
                            {t("Leave requests", "ছুটির আবেদন")}
                        </TabsTrigger>
                    </TabsList>

                    <TabsContent value="availability">
                        <Panel
                            title={t("Weekly hours", "সাপ্তাহিক সময়")}
                            actions={addButton(
                                t("Add hours", "সময় যোগ করুন"),
                                {
                                    kind: "availability",
                                    item: null,
                                },
                            )}
                        >
                            <Table
                                empty={t(
                                    "No weekly hours yet.",
                                    "এখনো কোনো সাপ্তাহিক সময় নেই।",
                                )}
                                head={[
                                    t("Doctor", "ডাক্তার"),
                                    t("Department", "বিভাগ"),
                                    t("Shift", "শিফট"),
                                    t("Day", "দিন"),
                                    t("Hours", "সময়"),
                                    t("Per patient", "রোগী প্রতি"),
                                    "",
                                ]}
                                rows={availabilities.data.map((item) => ({
                                    key: item.id,
                                    cells: [
                                        item.doctor?.name ?? "—",
                                        item.department?.name ?? "—",
                                        item.shift?.name ?? "—",
                                        t(...DAYS[item.day_of_week]),
                                        item.is_available
                                            ? hours(
                                                  item.start_time,
                                                  item.end_time,
                                              )
                                            : `${hours(item.start_time, item.end_time)} · ${t("Off", "বন্ধ")}`,
                                        `${number(item.slot_duration)} ${t("min", "মিনিট")}`,
                                        actions(
                                            () =>
                                                setEditing({
                                                    kind: "availability",
                                                    item,
                                                }),
                                            route(
                                                "admin.doctor-availabilities.destroy",
                                                item.id,
                                            ),
                                        ),
                                    ],
                                }))}
                            />
                            <Pagination items={availabilities} />
                        </Panel>
                    </TabsContent>

                    <TabsContent value="shifts">
                        <Panel
                            title={t("Shifts", "শিফট")}
                            actions={addButton(
                                t("Add shift", "শিফট যোগ করুন"),
                                {
                                    kind: "shifts",
                                    item: null,
                                },
                            )}
                        >
                            <Table
                                empty={t(
                                    "No shifts yet.",
                                    "এখনো কোনো শিফট নেই।",
                                )}
                                head={[
                                    t("Name", "নাম"),
                                    t("Hours", "সময়"),
                                    t("Break", "বিরতি"),
                                    t("Status", "অবস্থা"),
                                    "",
                                ]}
                                rows={shifts.map((item) => ({
                                    key: item.id,
                                    cells: [
                                        item.name,
                                        hours(item.start_time, item.end_time),
                                        item.break_start && item.break_end
                                            ? `${clock(item.break_start)}–${clock(item.break_end)}`
                                            : "—",
                                        item.is_active
                                            ? t("In use", "চালু")
                                            : t("Not in use", "বন্ধ"),
                                        actions(
                                            () =>
                                                setEditing({
                                                    kind: "shifts",
                                                    item,
                                                }),
                                            route(
                                                "admin.doctor-shifts.destroy",
                                                item.id,
                                            ),
                                        ),
                                    ],
                                }))}
                            />
                        </Panel>
                    </TabsContent>

                    <TabsContent value="rosters">
                        <Panel
                            title={t("Duty roster", "ডিউটি রোস্টার")}
                            actions={addButton(t("Give duty", "ডিউটি দিন"), {
                                kind: "rosters",
                                item: null,
                            })}
                        >
                            <Table
                                empty={t(
                                    "No duty yet.",
                                    "এখনো কোনো ডিউটি নেই।",
                                )}
                                head={[
                                    t("Date", "তারিখ"),
                                    t("Doctor", "ডাক্তার"),
                                    t("Department", "বিভাগ"),
                                    t("Hours", "সময়"),
                                    t("Room", "রুম"),
                                    t("Status", "অবস্থা"),
                                    "",
                                ]}
                                rows={rosters.data.map((item) => ({
                                    key: item.id,
                                    cells: [
                                        date(item.roster_date),
                                        item.doctor?.name ?? "—",
                                        item.department?.name ?? "—",
                                        hours(item.start_time, item.end_time),
                                        item.room_label ?? "—",
                                        statuses[item.status] ?? item.status,
                                        actions(
                                            () =>
                                                setEditing({
                                                    kind: "rosters",
                                                    item,
                                                }),
                                            route(
                                                "admin.doctor-rosters.destroy",
                                                item.id,
                                            ),
                                        ),
                                    ],
                                }))}
                            />
                            <Pagination items={rosters} />
                        </Panel>
                    </TabsContent>

                    <TabsContent value="leaves">
                        <Panel
                            title={t("Leave requests", "ছুটির আবেদন")}
                            actions={addButton(
                                t("Ask for leave", "ছুটির আবেদন করুন"),
                                {
                                    kind: "leaves",
                                    item: null,
                                },
                            )}
                        >
                            <Table
                                empty={t(
                                    "No leave requests yet.",
                                    "এখনো কোনো ছুটির আবেদন নেই।",
                                )}
                                head={[
                                    t("Doctor", "ডাক্তার"),
                                    t("Dates", "তারিখ"),
                                    t("Type", "ধরন"),
                                    t("Status", "অবস্থা"),
                                    "",
                                ]}
                                rows={leaves.data.map((item) => ({
                                    key: item.id,
                                    cells: [
                                        item.doctor?.name ?? "—",
                                        <>
                                            {date(item.start_date)} –{" "}
                                            {date(item.end_date)}
                                            {item.start_time &&
                                                item.end_time &&
                                                ` · ${clock(item.start_time)}–${clock(item.end_time)}`}
                                            {item.reason && (
                                                <span className="block text-xs text-muted-foreground">
                                                    {item.reason}
                                                </span>
                                            )}
                                        </>,
                                        leaveTypes[item.leave_type] ??
                                            item.leave_type,
                                        <>
                                            {statuses[item.status] ??
                                                item.status}
                                            {item.booked > 0 && (
                                                <span className="mt-1 block rounded-md border border-amber-300 bg-amber-50 px-2 py-1 text-xs text-amber-900 dark:border-amber-700 dark:bg-amber-950 dark:text-amber-100">
                                                    {t(
                                                        `${item.booked} patients are booked on these days`,
                                                        `এই দিনগুলোতে ${number(item.booked)} জন রোগীর বুকিং আছে`,
                                                    )}
                                                </span>
                                            )}
                                        </>,
                                        item.status === "pending" && (
                                            <LeaveDecision leave={item} />
                                        ),
                                    ],
                                }))}
                            />
                            <Pagination items={leaves} />
                        </Panel>
                    </TabsContent>
                </Tabs>
            </section>

            <Dialog
                open={editing !== null}
                onOpenChange={(open) => !open && setEditing(null)}
            >
                <DialogContent className="max-h-[92vh] overflow-y-auto sm:max-w-2xl">
                    {editing && (
                        <EntryForm
                            key={`${editing.kind}-${editing.item?.id ?? "new"}`}
                            editing={editing}
                            hospitals={hospitals}
                            shifts={shifts}
                            startHospital={
                                filters.hospital_id ??
                                (hospitals.length === 1
                                    ? hospitals[0].id
                                    : null)
                            }
                            onDone={() => setEditing(null)}
                        />
                    )}
                </DialogContent>
            </Dialog>
        </AppLayout>
    );
}

function useLeaveTypes(): Record<string, string> {
    const { t } = useText();

    return {
        annual: t("Annual leave", "বার্ষিক ছুটি"),
        sick: t("Sick leave", "অসুস্থতার ছুটি"),
        emergency: t("Emergency", "জরুরি"),
        other: t("Other", "অন্যান্য"),
    };
}

function LeaveDecision({ leave }: { leave: Leave }) {
    const { t, number } = useText();
    const approve = () =>
        router.patch(
            route("admin.doctor-leaves.approve", leave.id),
            { confirmed: leave.booked > 0 },
            { preserveScroll: true },
        );

    return (
        <div className="flex flex-wrap gap-2">
            {leave.booked > 0 ? (
                <ConfirmButton
                    question={t(
                        `${leave.booked} patients are booked. Approve anyway? Press again`,
                        `${number(leave.booked)} জন রোগীর বুকিং আছে। তবু অনুমোদন দেবেন? আবার চাপুন`,
                    )}
                    onConfirm={approve}
                >
                    {t("Approve", "অনুমোদন দিন")}
                </ConfirmButton>
            ) : (
                <Button size="sm" onClick={approve}>
                    {t("Approve", "অনুমোদন দিন")}
                </Button>
            )}
            <ConfirmButton
                question={t(
                    "Reject? Press again",
                    "নামঞ্জুর করবেন? আবার চাপুন",
                )}
                onConfirm={() =>
                    router.patch(
                        route("admin.doctor-leaves.reject", leave.id),
                        {},
                        { preserveScroll: true },
                    )
                }
            >
                {t("Reject", "নামঞ্জুর")}
            </ConfirmButton>
        </div>
    );
}

function EntryForm({
    editing,
    hospitals,
    shifts,
    startHospital,
    onDone,
}: {
    editing: Editing;
    hospitals: Props["hospitals"];
    shifts: Shift[];
    startHospital: number | null;
    onDone: () => void;
}) {
    const { t } = useText();
    const { kind, item } = editing;
    const leaveTypes = useLeaveTypes();
    const today = dayjs().format("YYYY-MM-DD");
    const entry = kind === "availability" || kind === "rosters" ? item : null;
    const shift = kind === "shifts" ? item : null;
    const weekly = kind === "availability" ? item : null;
    const duty = kind === "rosters" ? item : null;

    // One form for all four kinds; only the fields of this kind are sent.
    const form = useForm({
        hospital_id: String(item?.hospital_id ?? startHospital ?? ""),
        department_id: String(entry?.department_id ?? ""),
        doctor_id: String(entry?.doctor_id ?? ""),
        shift_id: String(entry?.shift_id ?? ""),
        name: shift?.name ?? "",
        start_time: item
            ? clock(item.start_time)
            : kind === "leaves"
              ? ""
              : "09:00",
        end_time: item
            ? clock(item.end_time)
            : kind === "leaves"
              ? ""
              : "17:00",
        break_start: clock(shift?.break_start),
        break_end: clock(shift?.break_end),
        is_active: shift?.is_active ?? true,
        day_of_week: String(weekly?.day_of_week ?? 0),
        slot_duration: String(weekly?.slot_duration ?? 15),
        max_patients: String(weekly?.max_patients ?? ""),
        is_available: weekly?.is_available ?? true,
        room_label: entry?.room_label ?? "",
        roster_date: duty ? day(duty.roster_date) : today,
        status: duty?.status ?? "scheduled",
        notes: duty?.notes ?? "",
        start_date: today,
        end_date: today,
        leave_type: "annual",
        reason: "",
    });
    const { data, setData, errors } = form;
    type FieldName = keyof typeof data;

    const fields: Record<Kind, FieldName[]> = {
        shifts: [
            "hospital_id",
            "name",
            "start_time",
            "end_time",
            "break_start",
            "break_end",
            "is_active",
        ],
        availability: [
            "hospital_id",
            "department_id",
            "doctor_id",
            "shift_id",
            "day_of_week",
            "start_time",
            "end_time",
            "slot_duration",
            "max_patients",
            "room_label",
            "is_available",
        ],
        rosters: [
            "hospital_id",
            "department_id",
            "doctor_id",
            "shift_id",
            "roster_date",
            "start_time",
            "end_time",
            "room_label",
            "status",
            "notes",
        ],
        leaves: [
            "hospital_id",
            "doctor_id",
            "start_date",
            "end_date",
            "start_time",
            "end_time",
            "leave_type",
            "reason",
        ],
    };
    const routes = {
        shifts: "admin.doctor-shifts",
        availability: "admin.doctor-availabilities",
        rosters: "admin.doctor-rosters",
        leaves: "admin.doctor-leaves",
    };
    const titles = {
        shifts: item
            ? t("Edit shift", "শিফট সম্পাদনা")
            : t("Add shift", "শিফট যোগ করুন"),
        availability: item
            ? t("Edit weekly hours", "সাপ্তাহিক সময় সম্পাদনা")
            : t("Add weekly hours", "সাপ্তাহিক সময় যোগ করুন"),
        rosters: item
            ? t("Edit duty", "ডিউটি সম্পাদনা")
            : t("Give duty", "ডিউটি দিন"),
        leaves: t("Ask for leave", "ছুটির আবেদন"),
    };

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.transform(
            (values) =>
                Object.fromEntries(
                    fields[kind].map((name) => [name, values[name]]),
                ) as typeof values,
        );
        const options = { preserveScroll: true, onSuccess: onDone };

        if (item) {
            form.put(route(`${routes[kind]}.update`, item.id), options);
        } else {
            form.post(route(`${routes[kind]}.store`), options);
        }
    };

    const input = (
        name: FieldName,
        label: string,
        type = "text",
        required = false,
        extra: Record<string, unknown> = {},
    ) => (
        <Field label={required ? `${label} *` : label}>
            <input
                type={type}
                className={fieldClass}
                required={required}
                value={String(data[name])}
                onChange={(event) => setData(name, event.target.value)}
                {...extra}
            />
            <InputError message={errors[name]} />
        </Field>
    );
    const check = (name: "is_active" | "is_available", label: string) => (
        <label className="flex items-center gap-2 text-sm sm:col-span-2">
            <input
                type="checkbox"
                className="size-4 accent-primary"
                checked={data[name]}
                onChange={(event) => setData(name, event.target.checked)}
            />
            {label}
        </label>
    );
    const assignment: Assignment = {
        hospital_id: data.hospital_id,
        department_id: data.department_id,
        doctor_id: data.doctor_id,
        shift_id: data.shift_id,
    };

    return (
        <form onSubmit={submit} className="space-y-5">
            <div>
                <DialogTitle>{titles[kind]}</DialogTitle>
                <DialogDescription>
                    {kind === "leaves"
                        ? t(
                              "Leave the hours empty for whole days.",
                              "পুরো দিনের ছুটি হলে সময় খালি রাখুন।",
                          )
                        : t(
                              "For a night shift, choose an end earlier than the start. It then ends the next day.",
                              "রাতের শিফটে শেষের সময় শুরুর আগে দিন। তাহলে সেটি পরের দিন শেষ হবে।",
                          )}
                </DialogDescription>
            </div>
            <InputError message={(errors as Record<string, string>).roster} />
            <div className="grid gap-4 sm:grid-cols-2">
                {kind === "shifts" ? (
                    <>
                        {hospitals.length > 1 && (
                            <Field label={`${t("Hospital", "হাসপাতাল")} *`}>
                                <select
                                    className={fieldClass}
                                    required
                                    disabled={item !== null}
                                    value={data.hospital_id}
                                    onChange={(event) =>
                                        setData(
                                            "hospital_id",
                                            event.target.value,
                                        )
                                    }
                                >
                                    <option value="">
                                        {t("Choose", "বেছে নিন")}
                                    </option>
                                    {hospitals.map((hospital) => (
                                        <option
                                            key={hospital.id}
                                            value={hospital.id}
                                        >
                                            {hospital.hospital_name}
                                        </option>
                                    ))}
                                </select>
                                <InputError message={errors.hospital_id} />
                            </Field>
                        )}
                        {input(
                            "name",
                            t("Shift name", "শিফটের নাম"),
                            "text",
                            true,
                            {
                                maxLength: 100,
                                placeholder: t("Morning", "সকাল"),
                            },
                        )}
                    </>
                ) : (
                    <DoctorAssignmentFields
                        hospitals={hospitals}
                        shifts={kind === "leaves" ? [] : shifts}
                        value={assignment}
                        errors={errors}
                        lockHospital={item !== null}
                        showShift={kind !== "leaves"}
                        onChange={(value) =>
                            setData((current) => ({ ...current, ...value }))
                        }
                        onShift={(chosen) =>
                            setData((current) => ({
                                ...current,
                                shift_id: String(chosen.id),
                                start_time: clock(chosen.start_time),
                                end_time: clock(chosen.end_time),
                            }))
                        }
                    />
                )}

                {kind === "availability" && (
                    <Field label={`${t("Day", "দিন")} *`}>
                        <select
                            className={fieldClass}
                            value={data.day_of_week}
                            onChange={(event) =>
                                setData("day_of_week", event.target.value)
                            }
                        >
                            {DAYS.map((name, index) => (
                                <option key={name[0]} value={index}>
                                    {t(...name)}
                                </option>
                            ))}
                        </select>
                        <InputError message={errors.day_of_week} />
                    </Field>
                )}
                {kind === "rosters" &&
                    input("roster_date", t("Date", "তারিখ"), "date", true)}
                {kind === "leaves" && (
                    <>
                        {input(
                            "start_date",
                            t("First day", "প্রথম দিন"),
                            "date",
                            true,
                        )}
                        {input(
                            "end_date",
                            t("Last day", "শেষ দিন"),
                            "date",
                            true,
                            {
                                min: data.start_date,
                            },
                        )}
                    </>
                )}
                {input(
                    "start_time",
                    t("Starts", "শুরু"),
                    "time",
                    kind !== "leaves",
                )}
                {input(
                    "end_time",
                    kind !== "leaves" &&
                        isOvernight(data.start_time, data.end_time)
                        ? t("Ends (next day)", "শেষ (পরের দিন)")
                        : t("Ends", "শেষ"),
                    "time",
                    kind !== "leaves",
                )}
                {kind === "shifts" && (
                    <>
                        {input(
                            "break_start",
                            t("Break starts", "বিরতি শুরু"),
                            "time",
                        )}
                        {input(
                            "break_end",
                            t("Break ends", "বিরতি শেষ"),
                            "time",
                        )}
                        {check(
                            "is_active",
                            t("This shift is in use", "এই শিফট চালু আছে"),
                        )}
                    </>
                )}
                {kind === "availability" && (
                    <>
                        {input(
                            "slot_duration",
                            t("Minutes per patient", "রোগী প্রতি মিনিট"),
                            "number",
                            true,
                            { min: 5, max: 120 },
                        )}
                        {input(
                            "max_patients",
                            t("Most patients a day", "দিনে সর্বোচ্চ রোগী"),
                            "number",
                            false,
                            { min: 1, max: 1000 },
                        )}
                    </>
                )}
                {(kind === "availability" || kind === "rosters") &&
                    input("room_label", t("Room", "রুম"), "text", false, {
                        maxLength: 100,
                    })}
                {kind === "availability" &&
                    check(
                        "is_available",
                        t(
                            "The doctor sees patients at this time",
                            "এই সময়ে ডাক্তার রোগী দেখেন",
                        ),
                    )}
                {kind === "rosters" && (
                    <>
                        <Field label={`${t("Status", "অবস্থা")} *`}>
                            <select
                                className={fieldClass}
                                value={data.status}
                                onChange={(event) =>
                                    setData("status", event.target.value)
                                }
                            >
                                <option value="scheduled">
                                    {t("Scheduled", "নির্ধারিত")}
                                </option>
                                <option value="completed">
                                    {t("Completed", "সম্পন্ন")}
                                </option>
                                <option value="cancelled">
                                    {t("Cancelled", "বাতিল")}
                                </option>
                            </select>
                            <InputError message={errors.status} />
                        </Field>
                        {input("notes", t("Notes", "নোট"), "text", false, {
                            maxLength: 2000,
                        })}
                    </>
                )}
                {kind === "leaves" && (
                    <>
                        <Field label={`${t("Type", "ধরন")} *`}>
                            <select
                                className={fieldClass}
                                value={data.leave_type}
                                onChange={(event) =>
                                    setData("leave_type", event.target.value)
                                }
                            >
                                {Object.entries(leaveTypes).map(
                                    ([value, label]) => (
                                        <option key={value} value={value}>
                                            {label}
                                        </option>
                                    ),
                                )}
                            </select>
                            <InputError message={errors.leave_type} />
                        </Field>
                        {input("reason", t("Reason", "কারণ"), "text", false, {
                            maxLength: 2000,
                        })}
                    </>
                )}
            </div>
            <div className="flex justify-end gap-2">
                <Button type="button" variant="outline" onClick={onDone}>
                    {t("Close", "বন্ধ করুন")}
                </Button>
                <Button disabled={form.processing}>
                    {t("Save", "সেভ করুন")}
                </Button>
            </div>
        </form>
    );
}

function Table({
    head,
    rows,
    empty,
}: {
    head: string[];
    rows: { key: number; cells: ReactNode[] }[];
    empty: string;
}) {
    if (rows.length === 0) {
        return (
            <p className="py-8 text-center text-sm text-muted-foreground">
                {empty}
            </p>
        );
    }

    return (
        <div className="overflow-x-auto">
            <table className="w-full text-sm">
                <thead>
                    <tr className="border-b text-left text-muted-foreground">
                        {head.map((name, index) => (
                            <th key={index} className="p-2 font-medium">
                                {name}
                            </th>
                        ))}
                    </tr>
                </thead>
                <tbody>
                    {rows.map((row) => (
                        <tr key={row.key} className="border-b align-top">
                            {row.cells.map((cell, index) => (
                                <td key={index} className="p-2">
                                    {cell}
                                </td>
                            ))}
                        </tr>
                    ))}
                </tbody>
            </table>
        </div>
    );
}
