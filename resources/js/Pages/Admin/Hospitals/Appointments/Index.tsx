import Panel from "@/Components/dashboard/Panel";
import NewPatientForm from "@/Components/doctor/new-patient-form";
import ExportButtons from "@/Components/hospital/export-buttons";
import FlashBanner from "@/Components/hospital/FlashBanner";
import HospitalPageHeader, {
    type HospitalOption,
    type Paginated,
} from "@/Components/hospital/page-header";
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
import AppLayout from "@/Layouts/app-layout";
import { useText } from "@/lib/bilingual";
import { problem } from "@/lib/patient-api";
import { cn } from "@/lib/utils";
import { Head, Link, router, useForm } from "@inertiajs/react";
import axios from "axios";
import { CalendarClock, CalendarPlus, ListOrdered, Search } from "lucide-react";
import { type FormEvent, useEffect, useState } from "react";

type Status = "pending" | "confirmed" | "completed" | "cancelled" | "absent";
type View = "day" | "upcoming" | "past";

type PatientOption = {
    uuid: string;
    name: string;
    patient_number: string;
    phone: string | null;
};

type Chamber = {
    id: number;
    doctor_id: number;
    doctor: string;
    specialization: string | null;
    fee: string | number | null;
};

type Row = {
    id: number;
    number: string;
    date: string;
    time: string | null;
    status: Status;
    notes: string | null;
    chamber_id: number;
    doctor: string | null;
    patient: PatientOption | null;
    in_queue: boolean;
    next: Status[];
};

type Props = {
    hospital: HospitalOption | null;
    hospitals: HospitalOption[];
    filters: {
        view: View;
        date: string;
        status?: Status | null;
        doctor_id?: string | number | null;
        search?: string | null;
    };
    canExport: boolean;
    today: string;
    chambers: Chamber[];
    appointments: Paginated<Row> | null;
};

type Query = Record<string, string | number>;

const STATUS_STYLE: Record<Status, string> = {
    pending:
        "border-amber-300 bg-amber-50 text-amber-900 dark:border-amber-700 dark:bg-amber-950 dark:text-amber-100",
    confirmed:
        "border-sky-300 bg-sky-50 text-sky-900 dark:border-sky-700 dark:bg-sky-950 dark:text-sky-100",
    completed:
        "border-emerald-300 bg-emerald-50 text-emerald-900 dark:border-emerald-700 dark:bg-emerald-950 dark:text-emerald-100",
    cancelled:
        "border-rose-300 bg-rose-50 text-rose-900 dark:border-rose-700 dark:bg-rose-950 dark:text-rose-100",
    absent: "border-border bg-muted text-foreground",
};

export default function HospitalAppointments({
    hospital,
    hospitals,
    filters,
    canExport,
    today,
    chambers,
    appointments,
}: Props) {
    const { t, date } = useText();
    const [search, setSearch] = useState(filters.search ?? "");
    const [open, setOpen] = useState<Row | "new" | null>(null);
    const url = route("hospital.appointments.index");
    const query: Query =
        hospitals.length > 0 && hospital ? { hospital_id: hospital.id } : {};

    const statuses: Record<Status, string> = {
        pending: t("Pending", "অপেক্ষমাণ"),
        confirmed: t("Confirmed", "নিশ্চিত"),
        completed: t("Completed", "সম্পন্ন"),
        cancelled: t("Cancelled", "বাতিল"),
        absent: t("Did not come", "আসেননি"),
    };
    const actions: Record<Status, string> = {
        pending: "",
        confirmed: t("Confirm", "নিশ্চিত করুন"),
        completed: t("Complete", "সম্পন্ন করুন"),
        cancelled: t("Cancel", "বাতিল করুন"),
        absent: t("Did not come", "আসেননি"),
    };

    const show = (changes: Record<string, string>) => {
        const all: Query = {
            ...query,
            view: filters.view,
            date: filters.date,
            status: filters.status ?? "",
            doctor_id: filters.doctor_id ?? "",
            search: search.trim(),
            ...changes,
        };

        router.get(
            url,
            Object.fromEntries(
                Object.entries(all).filter(([, value]) => value !== ""),
            ),
            { preserveState: true, replace: true },
        );
    };

    const setStatus = (row: Row, status: Status) =>
        router.patch(
            route("hospital.appointments.status", row.id),
            { ...query, status },
            { preserveScroll: true },
        );

    return (
        <AppLayout>
            <Head
                title={t(
                    "Hospital appointments",
                    "হাসপাতালের অ্যাপয়েন্টমেন্ট",
                )}
            />
            <section className="mx-auto w-full max-w-[1400px] space-y-5 p-4 sm:p-6">
                <HospitalPageHeader
                    title={t(
                        "Hospital appointments",
                        "হাসপাতালের অ্যাপয়েন্টমেন্ট",
                    )}
                    hospital={hospital}
                    hospitals={hospitals}
                    url={url}
                >
                    {hospital && (
                        <>
                            <Button asChild variant="outline">
                                <Link
                                    href={route("hospital.queue.index", query)}
                                >
                                    <ListOrdered />
                                    {t("OPD queue", "ওপিডি সারি")}
                                </Link>
                            </Button>
                            {canExport && (
                                <ExportButtons
                                    list="appointments"
                                    hospitalId={hospital.id}
                                    from={filters.date}
                                />
                            )}
                            <Button
                                onClick={() => setOpen("new")}
                                disabled={chambers.length === 0}
                            >
                                <CalendarPlus />
                                {t("Book appointment", "অ্যাপয়েন্টমেন্ট নিন")}
                            </Button>
                        </>
                    )}
                </HospitalPageHeader>

                <FlashBanner errorKeys={["appointment"]} />

                {hospital && chambers.length === 0 && (
                    <p className="text-sm text-muted-foreground">
                        {t(
                            "Add your doctors and their visiting days first, then you can book.",
                            "আগে ডাক্তার ও তাঁদের রোগী দেখার দিন যোগ করুন, তারপর বুকিং করা যাবে।",
                        )}{" "}
                        <Link
                            className="font-medium text-primary underline"
                            href={route("hospital.doctors.index", query)}
                        >
                            {t("Hospital doctors", "হাসপাতালের ডাক্তার")}
                        </Link>
                    </p>
                )}

                {appointments && (
                    <Panel bodyClassName="p-0 sm:p-0">
                        <form
                            className="grid items-end gap-3 border-b border-border p-4 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-[1fr_1fr_1fr_1.4fr_2fr_auto]"
                            onSubmit={(event) => {
                                event.preventDefault();
                                show({});
                            }}
                        >
                            <Field label={t("Show", "দেখান")}>
                                <select
                                    className={fieldClass}
                                    value={filters.view}
                                    onChange={(event) =>
                                        show({ view: event.target.value })
                                    }
                                >
                                    <option value="day">
                                        {t("One day", "এক দিন")}
                                    </option>
                                    <option value="upcoming">
                                        {t("Upcoming", "সামনে")}
                                    </option>
                                    <option value="past">
                                        {t("Past", "আগের")}
                                    </option>
                                </select>
                            </Field>
                            <Field label={t("Date", "তারিখ")}>
                                <input
                                    type="date"
                                    className={fieldClass}
                                    disabled={filters.view !== "day"}
                                    value={filters.date}
                                    onChange={(event) =>
                                        show({
                                            date: event.target.value || today,
                                        })
                                    }
                                />
                            </Field>
                            <Field label={t("Status", "অবস্থা")}>
                                <select
                                    className={fieldClass}
                                    value={filters.status ?? ""}
                                    onChange={(event) =>
                                        show({ status: event.target.value })
                                    }
                                >
                                    <option value="">{t("All", "সব")}</option>
                                    {Object.entries(statuses).map(
                                        ([value, label]) => (
                                            <option key={value} value={value}>
                                                {label}
                                            </option>
                                        ),
                                    )}
                                </select>
                            </Field>
                            <Field label={t("Doctor", "ডাক্তার")}>
                                <select
                                    className={fieldClass}
                                    value={filters.doctor_id ?? ""}
                                    onChange={(event) =>
                                        show({ doctor_id: event.target.value })
                                    }
                                >
                                    <option value="">
                                        {t("All doctors", "সব ডাক্তার")}
                                    </option>
                                    {chambers.map((chamber) => (
                                        <option
                                            key={chamber.id}
                                            value={chamber.doctor_id}
                                        >
                                            {chamber.doctor}
                                        </option>
                                    ))}
                                </select>
                            </Field>
                            <Field
                                label={t("Patient or number", "রোগী বা নম্বর")}
                            >
                                <input
                                    type="search"
                                    className={fieldClass}
                                    placeholder={t(
                                        "Name, mobile or appointment number",
                                        "নাম, মোবাইল বা অ্যাপয়েন্টমেন্ট নম্বর",
                                    )}
                                    value={search}
                                    onChange={(event) =>
                                        setSearch(event.target.value)
                                    }
                                />
                            </Field>
                            <Button type="submit" variant="outline">
                                <Search />
                                {t("Search", "খুঁজুন")}
                            </Button>
                        </form>

                        {appointments.data.length === 0 ? (
                            <p className="px-5 py-10 text-center text-sm text-muted-foreground">
                                {t(
                                    "No appointments here.",
                                    "এখানে কোনো অ্যাপয়েন্টমেন্ট নেই।",
                                )}
                            </p>
                        ) : (
                            <ul className="divide-y divide-border">
                                {appointments.data.map((row) => (
                                    <li
                                        key={row.id}
                                        className="flex flex-col gap-3 p-4 sm:px-5 xl:flex-row xl:items-center"
                                    >
                                        <div className="w-36 shrink-0 text-sm">
                                            <p className="font-semibold text-foreground">
                                                {row.time ?? "—"}
                                            </p>
                                            <p className="text-muted-foreground">
                                                {date(row.date)}
                                            </p>
                                        </div>
                                        <div className="min-w-0 flex-1 text-sm text-muted-foreground">
                                            <p className="flex flex-wrap items-center gap-2 font-semibold text-foreground">
                                                {row.patient?.name ??
                                                    t(
                                                        "Patient removed",
                                                        "রোগী নেই",
                                                    )}
                                                <span
                                                    className={cn(
                                                        "rounded-full border px-2 py-0.5 text-xs font-medium",
                                                        STATUS_STYLE[
                                                            row.status
                                                        ],
                                                    )}
                                                >
                                                    {statuses[row.status]}
                                                </span>
                                            </p>
                                            <p>
                                                {[
                                                    row.doctor,
                                                    row.patient?.phone,
                                                    row.number,
                                                ]
                                                    .filter(Boolean)
                                                    .join(" · ")}
                                            </p>
                                            {row.notes && <p>{row.notes}</p>}
                                        </div>
                                        <div className="flex flex-wrap gap-2">
                                            {row.in_queue && (
                                                <Button
                                                    asChild
                                                    size="sm"
                                                    variant="outline"
                                                >
                                                    <Link
                                                        href={route(
                                                            "hospital.queue.index",
                                                            query,
                                                        )}
                                                    >
                                                        <ListOrdered />
                                                        {t(
                                                            "In the queue",
                                                            "সারিতে আছেন",
                                                        )}
                                                    </Link>
                                                </Button>
                                            )}
                                            {!row.in_queue &&
                                                [
                                                    "pending",
                                                    "confirmed",
                                                ].includes(row.status) && (
                                                    <Button
                                                        size="sm"
                                                        variant="outline"
                                                        onClick={() =>
                                                            setOpen(row)
                                                        }
                                                    >
                                                        <CalendarClock />
                                                        {t(
                                                            "Move",
                                                            "সময় বদলান",
                                                        )}
                                                    </Button>
                                                )}
                                            {row.next.map((status) =>
                                                status === "cancelled" ||
                                                status === "absent" ? (
                                                    <ConfirmButton
                                                        key={status}
                                                        question={t(
                                                            "Press again to confirm",
                                                            "নিশ্চিত হতে আবার চাপুন",
                                                        )}
                                                        onConfirm={() =>
                                                            setStatus(
                                                                row,
                                                                status,
                                                            )
                                                        }
                                                    >
                                                        {actions[status]}
                                                    </ConfirmButton>
                                                ) : (
                                                    <Button
                                                        key={status}
                                                        size="sm"
                                                        onClick={() =>
                                                            setStatus(
                                                                row,
                                                                status,
                                                            )
                                                        }
                                                    >
                                                        {actions[status]}
                                                    </Button>
                                                ),
                                            )}
                                        </div>
                                    </li>
                                ))}
                            </ul>
                        )}
                        <div className="px-4 pb-4">
                            <Pagination items={appointments} />
                        </div>
                    </Panel>
                )}
            </section>

            <Dialog
                open={open !== null}
                onOpenChange={(isOpen) => !isOpen && setOpen(null)}
            >
                <DialogContent className="max-h-[92vh] overflow-y-auto sm:max-w-2xl">
                    {open && (
                        <BookingForm
                            key={open === "new" ? "new" : open.id}
                            moving={open === "new" ? null : open}
                            chambers={chambers}
                            today={today}
                            query={query}
                            onDone={() => setOpen(null)}
                        />
                    )}
                </DialogContent>
            </Dialog>
        </AppLayout>
    );
}

type Slots = {
    closed: string | null;
    hours: string | null;
    slots: {
        time: string;
        label: string;
        status: string;
        reason: string | null;
    }[];
};

function BookingForm({
    moving,
    chambers,
    today,
    query,
    onDone,
}: {
    moving: Row | null;
    chambers: Chamber[];
    today: string;
    query: Query;
    onDone: () => void;
}) {
    const text = useText();
    const { t, number } = text;
    const [patient, setPatient] = useState<PatientOption | null>(
        moving?.patient ?? null,
    );
    const [slots, setSlots] = useState<Slots | null>(null);
    const [slotError, setSlotError] = useState("");
    const form = useForm({
        ...query,
        chamber_id: String(moving?.chamber_id ?? ""),
        patient: "",
        appointment_date: moving && moving.date >= today ? moving.date : today,
        appointment_time: "",
        notes: "",
    });
    const { data, setData, errors, processing } = form;
    const hospitalId = query.hospital_id;
    const movingId = moving?.id;

    useEffect(() => {
        setSlots(null);
        setSlotError("");

        if (!data.chamber_id || !data.appointment_date) {
            return;
        }

        const controller = new AbortController();
        axios
            .get<Slots>(route("hospital.appointments.slots"), {
                signal: controller.signal,
                params: {
                    hospital_id: hospitalId,
                    chamber_id: data.chamber_id,
                    date: data.appointment_date,
                    ignore: movingId,
                },
            })
            .then((response) => setSlots(response.data))
            .catch((error) => {
                if (!axios.isCancel(error)) {
                    setSlotError(
                        problem(
                            error,
                            text,
                            t(
                                "The times could not be loaded. Please try again.",
                                "সময়গুলো আনা যায়নি। আবার চেষ্টা করুন।",
                            ),
                        ),
                    );
                }
            });

        return () => controller.abort();
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [data.chamber_id, data.appointment_date, hospitalId, movingId]);

    const submit = (event: FormEvent) => {
        event.preventDefault();
        const options = { preserveScroll: true, onSuccess: onDone };

        if (moving) {
            form.put(route("hospital.appointments.update", moving.id), options);
        } else {
            form.transform((values) => ({
                ...values,
                patient: patient?.uuid ?? "",
            }));
            form.post(route("hospital.appointments.store"), options);
        }
    };

    return (
        <div className="space-y-5">
            <div>
                <DialogTitle>
                    {moving
                        ? t("Move appointment", "অ্যাপয়েন্টমেন্টের সময় বদলান")
                        : t("Book an appointment", "অ্যাপয়েন্টমেন্ট নিন")}
                </DialogTitle>
                <DialogDescription>
                    {moving
                        ? `${moving.patient?.name ?? ""} · ${moving.doctor ?? ""}`
                        : t(
                              "Only times when the doctor is free can be chosen.",
                              "ডাক্তার যখন ফাঁকা আছেন, শুধু সেই সময়গুলোই বেছে নেওয়া যায়।",
                          )}
                </DialogDescription>
            </div>

            {!moving && (
                <PatientPicker
                    patient={patient}
                    query={query}
                    error={errors.patient}
                    onChange={setPatient}
                />
            )}

            <form onSubmit={submit} className="space-y-5" noValidate>
                <div className="grid gap-4 sm:grid-cols-2">
                    {!moving && (
                        <Field label={t("Doctor", "ডাক্তার")}>
                            <select
                                className={fieldClass}
                                value={data.chamber_id}
                                onChange={(event) =>
                                    setData({
                                        ...data,
                                        chamber_id: event.target.value,
                                        appointment_time: "",
                                    })
                                }
                            >
                                <option value="">
                                    {t("Choose a doctor", "ডাক্তার বেছে নিন")}
                                </option>
                                {chambers.map((chamber) => (
                                    <option key={chamber.id} value={chamber.id}>
                                        {[
                                            chamber.doctor,
                                            chamber.specialization,
                                            chamber.fee !== null &&
                                                `৳${number(Number(chamber.fee))}`,
                                        ]
                                            .filter(Boolean)
                                            .join(" · ")}
                                    </option>
                                ))}
                            </select>
                            <InputError message={errors.chamber_id} />
                        </Field>
                    )}
                    <Field label={t("Date", "তারিখ")}>
                        <input
                            type="date"
                            min={today}
                            className={fieldClass}
                            value={data.appointment_date}
                            onChange={(event) =>
                                setData({
                                    ...data,
                                    appointment_date: event.target.value,
                                    appointment_time: "",
                                })
                            }
                        />
                        <InputError message={errors.appointment_date} />
                    </Field>
                </div>

                <div>
                    <p className="mb-2 text-sm font-medium text-foreground">
                        {t("Time", "সময়")}
                    </p>
                    {!data.chamber_id ? (
                        <p className="text-sm text-muted-foreground">
                            {t(
                                "Choose a doctor to see the free times.",
                                "ফাঁকা সময় দেখতে ডাক্তার বেছে নিন।",
                            )}
                        </p>
                    ) : slotError ? (
                        <InputError message={slotError} />
                    ) : !slots ? (
                        <p className="text-sm text-muted-foreground">
                            {t("Loading…", "লোড হচ্ছে…")}
                        </p>
                    ) : slots.closed ? (
                        <p className="rounded-lg bg-muted/50 p-3 text-sm text-foreground">
                            {slots.closed}
                        </p>
                    ) : (
                        <div className="flex flex-wrap gap-2">
                            {slots.slots.map((slot) => (
                                <Button
                                    key={slot.time}
                                    type="button"
                                    size="sm"
                                    variant={
                                        data.appointment_time === slot.time
                                            ? "default"
                                            : "outline"
                                    }
                                    aria-pressed={
                                        data.appointment_time === slot.time
                                    }
                                    disabled={slot.status !== "available"}
                                    title={slot.reason ?? undefined}
                                    onClick={() =>
                                        setData("appointment_time", slot.time)
                                    }
                                >
                                    {slot.label}
                                </Button>
                            ))}
                        </div>
                    )}
                    <InputError
                        className="mt-2"
                        message={errors.appointment_time}
                    />
                </div>

                {!moving && (
                    <Field label={t("Notes (optional)", "নোট (ঐচ্ছিক)")}>
                        <textarea
                            rows={2}
                            maxLength={1000}
                            className={fieldClass}
                            value={data.notes}
                            onChange={(event) =>
                                setData("notes", event.target.value)
                            }
                        />
                        <InputError message={errors.notes} />
                    </Field>
                )}

                <div className="flex justify-end gap-2 border-t border-border pt-4">
                    <Button type="button" variant="outline" onClick={onDone}>
                        {t("Close", "বন্ধ করুন")}
                    </Button>
                    <Button type="submit" disabled={processing}>
                        {moving
                            ? t("Move", "সময় বদলান")
                            : t("Book", "বুক করুন")}
                    </Button>
                </div>
            </form>
        </div>
    );
}

function PatientPicker({
    patient,
    query,
    error,
    onChange,
}: {
    patient: PatientOption | null;
    query: Query;
    error?: string;
    onChange: (patient: PatientOption | null) => void;
}) {
    const text = useText();
    const { t } = text;
    const [term, setTerm] = useState("");
    const [matches, setMatches] = useState<PatientOption[] | null>(null);
    const [failure, setFailure] = useState("");
    const [registering, setRegistering] = useState(false);

    if (patient) {
        return (
            <div className="flex items-center justify-between gap-3 rounded-lg border border-border bg-muted/50 p-3 text-sm">
                <div>
                    <p className="font-semibold text-foreground">
                        {patient.name}
                    </p>
                    <p className="text-muted-foreground">
                        {[patient.phone, patient.patient_number]
                            .filter(Boolean)
                            .join(" · ")}
                    </p>
                </div>
                <Button
                    type="button"
                    size="sm"
                    variant="outline"
                    onClick={() => onChange(null)}
                >
                    {t("Change", "বদলান")}
                </Button>
            </div>
        );
    }

    if (registering) {
        return (
            <NewPatientForm
                typed={term}
                url={route("hospital.appointments.patients.store", query)}
                onReady={(created) => {
                    onChange(created as unknown as PatientOption);
                    setRegistering(false);
                }}
                onCancel={() => setRegistering(false)}
            />
        );
    }

    const find = async (event: FormEvent) => {
        event.preventDefault();
        setFailure("");
        setMatches(null);
        try {
            const response = await axios.get(
                route("hospital.appointments.patients"),
                { params: { ...query, search: term.trim() } },
            );
            setMatches(response.data.data);
        } catch (reason) {
            setFailure(
                problem(
                    reason,
                    text,
                    t(
                        "The search did not work. Type at least 3 characters and try again.",
                        "খোঁজা যায়নি। অন্তত ৩টি অক্ষর লিখে আবার চেষ্টা করুন।",
                    ),
                ),
            );
        }
    };

    return (
        <div className="space-y-2">
            <form onSubmit={find} className="flex items-end gap-2">
                <Field
                    label={t("Patient", "রোগী")}
                    className="flex-1"
                    hint={t(
                        "Someone who has not visited before is found by their full mobile number.",
                        "আগে না এলে রোগীকে পুরো মোবাইল নম্বর দিয়ে খুঁজুন।",
                    )}
                >
                    <div className="flex gap-2">
                        <input
                            type="search"
                            className={fieldClass}
                            placeholder={t(
                                "Name or mobile number",
                                "নাম বা মোবাইল নম্বর",
                            )}
                            value={term}
                            onChange={(event) => setTerm(event.target.value)}
                        />
                        <Button type="submit" variant="outline">
                            <Search />
                            {t("Find", "খুঁজুন")}
                        </Button>
                    </div>
                </Field>
            </form>
            <InputError message={failure || error} />
            {matches && (
                <div className="space-y-2">
                    {matches.length === 0 && (
                        <p className="text-sm text-muted-foreground">
                            {t("Nobody found.", "কাউকে পাওয়া যায়নি।")}
                        </p>
                    )}
                    <ul className="divide-y divide-border rounded-lg border border-border empty:hidden">
                        {matches.map((match) => (
                            <li key={match.uuid}>
                                <button
                                    type="button"
                                    className="w-full px-3 py-2 text-left text-sm hover:bg-muted"
                                    onClick={() => onChange(match)}
                                >
                                    <span className="font-medium text-foreground">
                                        {match.name}
                                    </span>{" "}
                                    <span className="text-muted-foreground">
                                        {[match.phone, match.patient_number]
                                            .filter(Boolean)
                                            .join(" · ")}
                                    </span>
                                </button>
                            </li>
                        ))}
                    </ul>
                    <Button
                        type="button"
                        size="sm"
                        variant="outline"
                        onClick={() => setRegistering(true)}
                    >
                        {t("Register a new patient", "নতুন রোগী নিবন্ধন করুন")}
                    </Button>
                </div>
            )}
        </div>
    );
}
