import BmdcNumberField, { formatBmdc } from "@/Components/bmdc-number-field";
import Panel from "@/Components/dashboard/Panel";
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
import { Head, Link, router, useForm } from "@inertiajs/react";
import axios from "axios";
import {
    CalendarClock,
    Mail,
    Pencil,
    Plus,
    Search,
    Trash2,
} from "lucide-react";
import { type FormEvent, useState } from "react";

type Session = {
    day: string;
    start_time: string;
    end_time: string;
    slot_duration: number | string;
};

type DoctorRow = {
    id: number;
    name: string;
    registration_no: string | null;
    qualification: string | null;
    specialization: string | null;
    designation: string | null;
    gender: string | null;
    phone: string | null;
    email: string | null;
    invited: boolean;
    state: "on_duty" | "later" | "finished" | "on_leave" | null;
    departments: {
        id: number;
        name: string;
        room: string | null;
        extension: string | null;
    }[];
    fee: string | number | null;
    followup_fee: string | number | null;
    schedules: Session[];
};

type Props = {
    hospital: HospitalOption | null;
    hospitals: HospitalOption[];
    filters: { search: string };
    departments: { id: number; name: string }[];
    doctors: Paginated<DoctorRow> | null;
};

type Found = {
    name: string;
    qualification: string | null;
    specialization: string | null;
    designation: string | null;
    listed: boolean;
};

const DAYS: [string, string][] = [
    ["Sunday", "রবিবার"],
    ["Monday", "সোমবার"],
    ["Tuesday", "মঙ্গলবার"],
    ["Wednesday", "বুধবার"],
    ["Thursday", "বৃহস্পতিবার"],
    ["Friday", "শুক্রবার"],
    ["Saturday", "শনিবার"],
];

export default function HospitalDoctors({
    hospital,
    hospitals,
    filters,
    departments,
    doctors,
}: Props) {
    const { t, clock, number } = useText();
    const [search, setSearch] = useState(filters.search);
    const [editing, setEditing] = useState<DoctorRow | "new" | null>(null);
    const query: Record<string, number> =
        hospitals.length > 0 && hospital ? { hospital_id: hospital.id } : {};
    const url = route("hospital.doctors.index");

    const states = {
        on_duty: t("On duty now", "এখন দায়িত্বে"),
        later: t("Later today", "আজ পরে আসবেন"),
        finished: t("Finished today", "আজকের দায়িত্ব শেষ"),
        on_leave: t("On leave", "ছুটিতে"),
    };

    return (
        <AppLayout>
            <Head title={t("Hospital doctors", "হাসপাতালের ডাক্তার")} />
            <section className="mx-auto w-full max-w-[1400px] space-y-5 p-4 sm:p-6">
                <HospitalPageHeader
                    title={t("Hospital doctors", "হাসপাতালের ডাক্তার")}
                    hospital={hospital}
                    hospitals={hospitals}
                    url={url}
                >
                    {hospital && (
                        <>
                            <Button asChild variant="outline">
                                <Link href="/admin/doctor-roster">
                                    <CalendarClock />
                                    {t("Roster and leave", "রোস্টার ও ছুটি")}
                                </Link>
                            </Button>
                            <Button onClick={() => setEditing("new")}>
                                <Plus />
                                {t("Add doctor", "ডাক্তার যোগ করুন")}
                            </Button>
                        </>
                    )}
                </HospitalPageHeader>

                <FlashBanner errorKeys={["doctor"]} />

                {doctors && (
                    <Panel bodyClassName="p-0 sm:p-0">
                        <form
                            className="flex gap-2 border-b border-border p-4"
                            onSubmit={(event) => {
                                event.preventDefault();
                                router.get(
                                    url,
                                    { ...query, search: search.trim() },
                                    { preserveState: true },
                                );
                            }}
                        >
                            <input
                                type="search"
                                className={fieldClass}
                                aria-label={t(
                                    "Search doctors",
                                    "ডাক্তার খুঁজুন",
                                )}
                                placeholder={t(
                                    "Name, BMDC number or specialization",
                                    "নাম, বিএমডিসি নম্বর বা বিশেষত্ব",
                                )}
                                value={search}
                                onChange={(event) =>
                                    setSearch(event.target.value)
                                }
                            />
                            <Button type="submit" variant="outline">
                                <Search />
                                {t("Search", "খুঁজুন")}
                            </Button>
                        </form>
                        {doctors.data.length === 0 ? (
                            <p className="px-5 py-10 text-center text-sm text-muted-foreground">
                                {filters.search
                                    ? t(
                                          "No doctor matches this search.",
                                          "এই খোঁজে কোনো ডাক্তার পাওয়া যায়নি।",
                                      )
                                    : t(
                                          "No doctors yet. Add the first one by BMDC number.",
                                          "এখনো কোনো ডাক্তার নেই। বিএমডিসি নম্বর দিয়ে প্রথম জনকে যোগ করুন।",
                                      )}
                            </p>
                        ) : (
                            <ul className="divide-y divide-border">
                                {doctors.data.map((doctor) => (
                                    <li
                                        key={doctor.id}
                                        className="flex flex-col gap-3 p-4 sm:px-5 xl:flex-row xl:items-start"
                                    >
                                        <div className="min-w-0 flex-1 space-y-1 text-sm text-muted-foreground">
                                            <p className="flex flex-wrap items-center gap-2 text-base font-semibold text-foreground">
                                                {doctor.name}
                                                {doctor.state && (
                                                    <span className="rounded-full border border-border bg-muted px-2 py-0.5 text-xs font-medium">
                                                        {states[doctor.state]}
                                                    </span>
                                                )}
                                                {doctor.invited && (
                                                    <span className="rounded-full border border-amber-300 bg-amber-50 px-2 py-0.5 text-xs font-medium text-amber-900 dark:border-amber-700 dark:bg-amber-950 dark:text-amber-100">
                                                        {t(
                                                            "Invitation sent",
                                                            "আমন্ত্রণ পাঠানো হয়েছে",
                                                        )}
                                                    </span>
                                                )}
                                            </p>
                                            <p>
                                                {[
                                                    doctor.registration_no &&
                                                        `BMDC ${doctor.registration_no}`,
                                                    doctor.qualification,
                                                    doctor.specialization,
                                                    doctor.designation,
                                                ]
                                                    .filter(Boolean)
                                                    .join(" · ")}
                                            </p>
                                            {doctor.departments.map(
                                                (department) => (
                                                    <p key={department.id}>
                                                        {[
                                                            department.name,
                                                            department.room &&
                                                                `${t("Room", "রুম")} ${department.room}`,
                                                            department.extension &&
                                                                `${t("Ext.", "এক্স.")} ${department.extension}`,
                                                        ]
                                                            .filter(Boolean)
                                                            .join(" · ")}
                                                    </p>
                                                ),
                                            )}
                                            <p>
                                                {doctor.schedules
                                                    .map(
                                                        (session) =>
                                                            `${t(...DAYS[Number(session.day)])} ${clock(session.start_time)}–${clock(session.end_time)}`,
                                                    )
                                                    .join(", ") ||
                                                    t(
                                                        "No visiting days set",
                                                        "রোগী দেখার দিন দেওয়া হয়নি",
                                                    )}
                                                {doctor.fee !== null &&
                                                    ` · ৳${number(Number(doctor.fee))}`}
                                            </p>
                                        </div>
                                        <div className="flex flex-wrap gap-2">
                                            {doctor.invited && (
                                                <Button
                                                    size="sm"
                                                    variant="outline"
                                                    onClick={() =>
                                                        router.post(
                                                            route(
                                                                "hospital.doctors.invite",
                                                                doctor.id,
                                                            ),
                                                            query,
                                                            {
                                                                preserveScroll: true,
                                                            },
                                                        )
                                                    }
                                                >
                                                    <Mail />
                                                    {t(
                                                        "Invite again",
                                                        "আবার আমন্ত্রণ",
                                                    )}
                                                </Button>
                                            )}
                                            <Button
                                                size="sm"
                                                variant="outline"
                                                onClick={() =>
                                                    setEditing(doctor)
                                                }
                                            >
                                                <Pencil />
                                                {t("Edit", "সম্পাদনা")}
                                            </Button>
                                            <ConfirmButton
                                                question={t(
                                                    "Remove? Press again",
                                                    "বাদ দেবেন? আবার চাপুন",
                                                )}
                                                onConfirm={() =>
                                                    router.delete(
                                                        route(
                                                            "hospital.doctors.destroy",
                                                            {
                                                                doctor: doctor.id,
                                                                ...query,
                                                            },
                                                        ),
                                                        {
                                                            preserveScroll: true,
                                                        },
                                                    )
                                                }
                                            >
                                                <Trash2 />
                                                {t("Remove", "বাদ দিন")}
                                            </ConfirmButton>
                                        </div>
                                    </li>
                                ))}
                            </ul>
                        )}
                        <div className="px-4 pb-4">
                            <Pagination items={doctors} />
                        </div>
                    </Panel>
                )}
            </section>

            <Dialog
                open={editing !== null}
                onOpenChange={(open) => !open && setEditing(null)}
            >
                <DialogContent className="max-h-[92vh] overflow-y-auto sm:max-w-3xl">
                    {editing && (
                        <DoctorForm
                            key={editing === "new" ? "new" : editing.id}
                            doctor={editing === "new" ? null : editing}
                            departments={departments}
                            query={query}
                            onDone={() => setEditing(null)}
                        />
                    )}
                </DialogContent>
            </Dialog>
        </AppLayout>
    );
}

function DoctorForm({
    doctor,
    departments,
    query,
    onDone,
}: {
    doctor: DoctorRow | null;
    departments: Props["departments"];
    query: Record<string, number>;
    onDone: () => void;
}) {
    const text = useText();
    const { t } = text;
    const department = doctor?.departments[0];
    // null: not looked up yet. "new": no account with this number.
    const [found, setFound] = useState<Found | "new" | null>(null);
    const [checking, setChecking] = useState(false);
    const [lookupError, setLookupError] = useState("");
    const form = useForm({
        ...query,
        registration_no: doctor?.registration_no ?? "",
        name: doctor?.name ?? "",
        email: doctor?.email ?? "",
        phone: doctor?.phone ?? "",
        gender: doctor?.gender?.toLowerCase() ?? "",
        qualification: doctor?.qualification ?? "",
        specialization: doctor?.specialization ?? "",
        designation: doctor?.designation ?? "",
        department_id: String(department?.id ?? ""),
        room_number: department?.room ?? "",
        extension_number: department?.extension ?? "",
        fee: String(doctor?.fee ?? ""),
        followup_fee: String(doctor?.followup_fee ?? ""),
        schedules: (doctor?.schedules ?? []).map((session) => ({
            ...session,
            day: String(session.day),
            start_time: session.start_time.slice(0, 5),
            end_time: session.end_time.slice(0, 5),
        })) as Session[],
    });
    const { data, setData, processing } = form;
    const errors = form.errors as Record<string, string | undefined>;
    const editsProfile = doctor ? doctor.invited : found === "new";
    const isReady =
        doctor !== null || found === "new" || (found !== null && !found.listed);

    const lookup = async () => {
        setChecking(true);
        setLookupError("");
        try {
            const response = await axios.get(route("hospital.doctors.lookup"), {
                params: {
                    ...query,
                    registration_no: formatBmdc(data.registration_no),
                },
            });
            setData("registration_no", response.data.registration_no);
            setFound(response.data.doctor ?? "new");
        } catch (error) {
            setLookupError(
                problem(
                    error,
                    text,
                    t(
                        "The number could not be checked. Please try again.",
                        "নম্বরটি যাচাই করা যায়নি। আবার চেষ্টা করুন।",
                    ),
                ),
            );
        } finally {
            setChecking(false);
        }
    };

    const submit = (event: FormEvent) => {
        event.preventDefault();

        if (!isReady) {
            void lookup();

            return;
        }

        const options = { preserveScroll: true, onSuccess: onDone };

        if (doctor) {
            form.put(route("hospital.doctors.update", doctor.id), options);
        } else {
            form.post(route("hospital.doctors.store"), options);
        }
    };

    const field = (
        name: Exclude<keyof typeof data, "schedules">,
        label: string,
        extra: React.InputHTMLAttributes<HTMLInputElement> = {},
    ) => (
        <Field label={label}>
            <input
                className={fieldClass}
                value={String(data[name] ?? "")}
                onChange={(event) => setData(name, event.target.value)}
                aria-invalid={!!errors[name]}
                {...extra}
            />
            <InputError message={errors[name]} />
        </Field>
    );

    const changeSession = (index: number, change: Partial<Session>) =>
        setData(
            "schedules",
            data.schedules.map((session, at) =>
                at === index ? { ...session, ...change } : session,
            ),
        );

    return (
        <form onSubmit={submit} className="space-y-5" noValidate>
            <div>
                <DialogTitle>
                    {doctor
                        ? doctor.name
                        : t("Add a doctor", "ডাক্তার যোগ করুন")}
                </DialogTitle>
                <DialogDescription>
                    {doctor
                        ? t(
                              "Work at your hospital: department, fees and visiting days.",
                              "আপনার হাসপাতালে কাজ: বিভাগ, ফি ও রোগী দেখার দিন।",
                          )
                        : t(
                              "Start with the BMDC number. A doctor who already uses Medi RX is linked, not created twice.",
                              "বিএমডিসি নম্বর দিয়ে শুরু করুন। যে ডাক্তার আগে থেকেই Medi RX ব্যবহার করেন, তাঁকে শুধু যুক্ত করা হবে।",
                          )}
                </DialogDescription>
            </div>

            {!doctor && (
                <BmdcNumberField
                    value={data.registration_no}
                    onChange={(value) => {
                        if (value !== data.registration_no) {
                            setData("registration_no", value);
                            setFound(null);
                        }
                    }}
                    error={lookupError || errors.registration_no}
                />
            )}

            {found && found !== "new" && (
                <div className="rounded-lg border border-border bg-muted/50 p-4 text-sm">
                    <p className="font-semibold text-foreground">
                        {found.name}
                    </p>
                    <p className="text-muted-foreground">
                        {[
                            found.qualification,
                            found.specialization,
                            found.designation,
                        ]
                            .filter(Boolean)
                            .join(" · ")}
                    </p>
                    {found.listed && (
                        <p className="mt-2 font-medium text-foreground">
                            {t(
                                "This doctor is already on your list.",
                                "এই ডাক্তার আগে থেকেই আপনার তালিকায় আছেন।",
                            )}
                        </p>
                    )}
                </div>
            )}

            {editsProfile && (
                <fieldset className="grid gap-4 sm:grid-cols-2">
                    {field("name", `${t("Full name", "পূর্ণ নাম")} *`)}
                    {!doctor &&
                        field("email", `${t("Email", "ইমেইল")} *`, {
                            type: "email",
                        })}
                    {field("phone", t("Mobile number", "মোবাইল নম্বর"), {
                        type: "tel",
                        placeholder: "01712345678",
                    })}
                    <Field label={t("Gender", "লিঙ্গ")}>
                        <select
                            className={fieldClass}
                            value={data.gender}
                            onChange={(event) =>
                                setData("gender", event.target.value)
                            }
                        >
                            <option value="">—</option>
                            <option value="female">
                                {t("Female", "নারী")}
                            </option>
                            <option value="male">{t("Male", "পুরুষ")}</option>
                            <option value="other">
                                {t("Other", "অন্যান্য")}
                            </option>
                        </select>
                        <InputError message={errors.gender} />
                    </Field>
                    {field(
                        "qualification",
                        `${t("Qualifications", "শিক্ষাগত যোগ্যতা")} *`,
                        { placeholder: "MBBS, FCPS" },
                    )}
                    {field(
                        "specialization",
                        `${t("Specialization", "বিশেষত্ব")} *`,
                        { placeholder: t("Cardiology", "হৃদরোগ") },
                    )}
                    {field("designation", t("Designation", "পদবি"))}
                </fieldset>
            )}

            {isReady && (
                <>
                    <fieldset className="grid gap-4 sm:grid-cols-3">
                        <Field label={t("Department", "বিভাগ")}>
                            <select
                                className={fieldClass}
                                value={data.department_id}
                                onChange={(event) =>
                                    setData("department_id", event.target.value)
                                }
                            >
                                <option value="">
                                    {t("Not assigned", "নির্ধারিত নয়")}
                                </option>
                                {departments.map((option) => (
                                    <option key={option.id} value={option.id}>
                                        {option.name}
                                    </option>
                                ))}
                            </select>
                            <InputError message={errors.department_id} />
                        </Field>
                        {field("room_number", t("Room", "রুম"), {
                            disabled: !data.department_id,
                        })}
                        {field(
                            "extension_number",
                            t("Extension", "এক্সটেনশন"),
                            { disabled: !data.department_id },
                        )}
                        {field(
                            "fee",
                            `${t("Consultation fee (BDT)", "পরামর্শ ফি (টাকা)")} *`,
                            { type: "number", min: 0 },
                        )}
                        {field(
                            "followup_fee",
                            t("Follow-up fee (BDT)", "ফলো-আপ ফি (টাকা)"),
                            { type: "number", min: 0 },
                        )}
                    </fieldset>

                    <fieldset className="space-y-3">
                        <legend className="text-sm font-semibold text-foreground">
                            {t(
                                "Weekly visiting days",
                                "সাপ্তাহিক রোগী দেখার দিন",
                            )}
                        </legend>
                        {data.schedules.map((session, index) => (
                            <div
                                key={index}
                                className="grid grid-cols-2 items-end gap-2 rounded-lg border border-border p-3 sm:grid-cols-[1.4fr_1fr_1fr_1fr_auto]"
                            >
                                <Field label={t("Day", "দিন")}>
                                    <select
                                        className={fieldClass}
                                        value={session.day}
                                        onChange={(event) =>
                                            changeSession(index, {
                                                day: event.target.value,
                                            })
                                        }
                                    >
                                        {DAYS.map((day, value) => (
                                            <option key={value} value={value}>
                                                {t(...day)}
                                            </option>
                                        ))}
                                    </select>
                                </Field>
                                <Field label={t("From", "শুরু")}>
                                    <input
                                        type="time"
                                        className={fieldClass}
                                        value={session.start_time}
                                        onChange={(event) =>
                                            changeSession(index, {
                                                start_time: event.target.value,
                                            })
                                        }
                                    />
                                </Field>
                                <Field label={t("To", "শেষ")}>
                                    <input
                                        type="time"
                                        className={fieldClass}
                                        value={session.end_time}
                                        onChange={(event) =>
                                            changeSession(index, {
                                                end_time: event.target.value,
                                            })
                                        }
                                    />
                                </Field>
                                <Field
                                    label={t("Min. each", "প্রতি রোগী (মি.)")}
                                >
                                    <input
                                        type="number"
                                        min={5}
                                        max={120}
                                        className={fieldClass}
                                        value={session.slot_duration}
                                        onChange={(event) =>
                                            changeSession(index, {
                                                slot_duration:
                                                    event.target.value,
                                            })
                                        }
                                    />
                                </Field>
                                <Button
                                    type="button"
                                    size="icon"
                                    variant="ghost"
                                    aria-label={t(
                                        "Remove this session",
                                        "এই সময়টি বাদ দিন",
                                    )}
                                    onClick={() =>
                                        setData(
                                            "schedules",
                                            data.schedules.filter(
                                                (_, at) => at !== index,
                                            ),
                                        )
                                    }
                                >
                                    <Trash2 />
                                </Button>
                                <div className="col-span-full empty:hidden">
                                    <InputError
                                        message={
                                            errors[
                                                `schedules.${index}.start_time`
                                            ] ??
                                            errors[
                                                `schedules.${index}.end_time`
                                            ] ??
                                            errors[
                                                `schedules.${index}.slot_duration`
                                            ]
                                        }
                                    />
                                </div>
                            </div>
                        ))}
                        <InputError message={errors.schedules} />
                        <Button
                            type="button"
                            size="sm"
                            variant="outline"
                            onClick={() =>
                                setData("schedules", [
                                    ...data.schedules,
                                    {
                                        day: "0",
                                        start_time: "09:00",
                                        end_time: "13:00",
                                        slot_duration: 15,
                                    },
                                ])
                            }
                        >
                            <Plus />
                            {t("Add a session", "সময় যোগ করুন")}
                        </Button>
                    </fieldset>
                </>
            )}

            <div className="flex justify-end gap-2 border-t border-border pt-4">
                <Button type="button" variant="outline" onClick={onDone}>
                    {t("Cancel", "বাতিল")}
                </Button>
                <Button
                    type="submit"
                    disabled={
                        processing ||
                        checking ||
                        (found !== null && found !== "new" && found.listed)
                    }
                >
                    {!isReady
                        ? checking
                            ? t("Checking…", "যাচাই হচ্ছে…")
                            : t("Check number", "নম্বর যাচাই করুন")
                        : doctor
                          ? t("Save", "সংরক্ষণ")
                          : t("Add doctor", "ডাক্তার যোগ করুন")}
                </Button>
            </div>
        </form>
    );
}
