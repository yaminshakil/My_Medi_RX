import DictateButton from "@/Components/dictate-button";
import PatientInvitation, {
    type Invitation,
} from "@/Components/doctor/patient-invitation";
import AdherenceCalendar from "@/Components/patient/adherence-calendar";
import {
    ConfirmButton,
    Empty,
    Field,
    type Message,
    Notice,
    Panel,
    fieldClass,
} from "@/Components/patient/ui";
import { Badge } from "@/Components/ui/badge";
import { Button } from "@/Components/ui/button";
import { today, useText } from "@/lib/bilingual";
import { useWord } from "@/lib/words";
import { router, useForm } from "@inertiajs/react";
import axios, { type AxiosRequestConfig } from "axios";
import { FileText, Flag, Lock } from "lucide-react";
import { type FormEvent, useMemo, useState } from "react";

type Note = {
    id: number;
    note: string;
    is_flagged: boolean;
    follow_up_on: string | null;
    created_at: string;
};

export type PatientRecordProps = {
    invitation: Invitation | null;
    categories: { value: string; label: string }[];
    history: {
        id: number;
        category: string;
        title: string;
        status: string;
        severity: string | null;
        since: number | null;
        notes: string | null;
    }[];
    reports: {
        id: number;
        category: string;
        title: string;
        date: string;
        hospital: string | null;
        notes: string | null;
    }[];
    visits: {
        id: number;
        date: string;
        doctor: string | null;
        status: string;
    }[];
    /** Null for anyone who is not a doctor. */
    notes: Note[] | null;
};

const HISTORY: Record<string, [string, string]> = {
    allergy: ["Allergies", "অ্যালার্জি"],
    chronic_condition: ["Long-term illness", "দীর্ঘমেয়াদি রোগ"],
    surgery: ["Operations", "অস্ত্রোপচার"],
    family_history: ["Family history", "পারিবারিক ইতিহাস"],
    lifestyle: ["Habits", "অভ্যাস"],
};

/** Everything about a patient beyond details, vitals and prescriptions. */
export default function PatientRecord({
    patientId,
    invitation,
    categories,
    history,
    reports,
    visits,
    notes,
}: PatientRecordProps & { patientId: number }) {
    const { t, date } = useText();
    const word = useWord();
    const readAdherence = useMemo(
        () =>
            async <T,>(
                path: string,
                config: AxiosRequestConfig = {},
            ): Promise<T> =>
                (
                    await axios.get<T>(
                        `/admin/patients/${patientId}/${path}`,
                        config,
                    )
                ).data,
        [patientId],
    );
    const groups = Object.entries(HISTORY)
        .map(([category, [english, bangla]]) => ({
            category,
            name: t(english, bangla),
            entries: history.filter((entry) => entry.category === category),
        }))
        .filter(({ entries }) => entries.length > 0);

    return (
        <>
            {invitation && (
                <Panel
                    title={t(
                        "This patient has no account yet",
                        "এই রোগীর এখনো অ্যাকাউন্ট নেই",
                    )}
                >
                    <PatientInvitation invitation={invitation} />
                </Panel>
            )}

            {notes && <PrivateNotes patientId={patientId} notes={notes} />}

            <div className="grid gap-6 lg:grid-cols-2">
                <Panel title={t("Medical history", "রোগের ইতিহাস")}>
                    {groups.length === 0 ? (
                        <Empty>
                            {t("Nothing recorded.", "কিছু লেখা নেই।")}
                        </Empty>
                    ) : (
                        <dl className="grid gap-4 text-sm">
                            {groups.map(({ category, name, entries }) => (
                                <div key={category}>
                                    <dt
                                        className={
                                            category === "allergy"
                                                ? "font-semibold text-destructive"
                                                : "font-semibold text-foreground"
                                        }
                                    >
                                        {name}
                                    </dt>
                                    {entries.map((entry) => (
                                        <dd
                                            key={entry.id}
                                            className="mt-1 text-foreground"
                                        >
                                            {entry.title}
                                            <span className="text-muted-foreground">
                                                {[
                                                    entry.severity,
                                                    entry.status,
                                                    entry.since,
                                                ]
                                                    .filter(Boolean)
                                                    .map((part) => ` · ${part}`)
                                                    .join("")}
                                                {entry.notes &&
                                                    ` — ${entry.notes}`}
                                            </span>
                                        </dd>
                                    ))}
                                </div>
                            ))}
                        </dl>
                    )}
                </Panel>

                <Panel title={t("Consultations", "সাক্ষাতের তালিকা")}>
                    {visits.length === 0 ? (
                        <Empty>
                            {t(
                                "No appointments.",
                                "কোনো অ্যাপয়েন্টমেন্ট নেই।",
                            )}
                        </Empty>
                    ) : (
                        <ul className="max-h-80 divide-y divide-border overflow-y-auto text-sm">
                            {visits.map((visit) => (
                                <li
                                    key={visit.id}
                                    className="flex flex-wrap justify-between gap-2 py-2.5"
                                >
                                    <span className="text-foreground">
                                        {date(visit.date)}
                                        <span className="text-muted-foreground">
                                            {visit.doctor &&
                                                ` · ${visit.doctor}`}
                                        </span>
                                    </span>
                                    <Badge
                                        variant="outline"
                                        className="capitalize"
                                    >
                                        {word(visit.status)}
                                    </Badge>
                                </li>
                            ))}
                        </ul>
                    )}
                </Panel>

                <TestReports
                    patientId={patientId}
                    categories={categories}
                    reports={reports}
                />

                <AdherenceCalendar
                    version={0}
                    read={readAdherence}
                    title={t("Medicine taking", "ওষুধ খাওয়ার নিয়মিততা")}
                />
            </div>
        </>
    );
}

function TestReports({
    patientId,
    categories,
    reports,
}: Pick<PatientRecordProps, "categories" | "reports"> & {
    patientId: number;
}) {
    const { t, date } = useText();
    const [adding, setAdding] = useState(false);
    const { data, setData, post, processing, errors, reset } = useForm<{
        category: string;
        title: string;
        document_date: string;
        file: File | null;
    }>({
        category: categories[0]?.value ?? "",
        title: "",
        document_date: "",
        file: null,
    });

    const save = (event: FormEvent) => {
        event.preventDefault();
        post(route("patients.reports.store", patientId), {
            preserveScroll: true,
            forceFormData: true,
            onSuccess: () => {
                reset();
                setAdding(false);
            },
        });
    };

    return (
        <Panel
            title={t("Test reports", "পরীক্ষার রিপোর্ট")}
            action={
                <Button
                    type="button"
                    size="sm"
                    variant="outline"
                    onClick={() => setAdding(!adding)}
                >
                    {adding
                        ? t("Close", "বন্ধ করুন")
                        : t("Add report", "রিপোর্ট যোগ করুন")}
                </Button>
            }
        >
            {adding && (
                <form
                    onSubmit={save}
                    className="mb-5 grid gap-4 rounded-lg bg-muted/50 p-4 sm:grid-cols-2"
                >
                    <Field
                        label={t("Name of the test", "পরীক্ষার নাম")}
                        hint={errors.title}
                    >
                        <input
                            required
                            maxLength={150}
                            className={fieldClass}
                            placeholder="CBC"
                            value={data.title}
                            onChange={(event) =>
                                setData("title", event.target.value)
                            }
                        />
                    </Field>
                    <Field label={t("Type", "ধরন")} hint={errors.category}>
                        <select
                            className={fieldClass}
                            value={data.category}
                            onChange={(event) =>
                                setData("category", event.target.value)
                            }
                        >
                            {categories.map(({ value, label }) => (
                                <option key={value} value={value}>
                                    {label}
                                </option>
                            ))}
                        </select>
                    </Field>
                    <Field
                        label={t("Test date", "পরীক্ষার তারিখ")}
                        hint={errors.document_date}
                    >
                        <input
                            type="date"
                            max={today()}
                            className={fieldClass}
                            value={data.document_date}
                            onChange={(event) =>
                                setData("document_date", event.target.value)
                            }
                        />
                    </Field>
                    <Field
                        label={t("File", "ফাইল")}
                        hint={
                            errors.file ??
                            t(
                                "PDF or picture, up to 20 MB",
                                "পিডিএফ বা ছবি, সর্বোচ্চ ২০ এমবি",
                            )
                        }
                    >
                        <input
                            type="file"
                            required
                            accept="application/pdf,image/jpeg,image/png,image/webp"
                            className={fieldClass}
                            onChange={(event) =>
                                setData("file", event.target.files?.[0] ?? null)
                            }
                        />
                    </Field>
                    <Button
                        type="submit"
                        className="justify-self-start"
                        disabled={processing}
                    >
                        {t("Save report", "রিপোর্ট সংরক্ষণ")}
                    </Button>
                </form>
            )}
            {reports.length === 0 ? (
                <Empty>{t("No reports yet.", "এখনো কোনো রিপোর্ট নেই।")}</Empty>
            ) : (
                <ul className="max-h-80 divide-y divide-border overflow-y-auto text-sm">
                    {reports.map((report) => (
                        <li key={report.id} className="py-2.5">
                            <a
                                href={route("patients.reports.show", report.id)}
                                target="_blank"
                                rel="noreferrer"
                                className="inline-flex items-center gap-1.5 font-medium text-foreground underline-offset-2 hover:underline"
                            >
                                <FileText
                                    className="size-4 text-muted-foreground"
                                    aria-hidden="true"
                                />
                                {report.title}
                            </a>
                            <span className="block text-muted-foreground">
                                {[
                                    date(report.date),
                                    report.category,
                                    report.hospital,
                                    report.notes,
                                ]
                                    .filter(Boolean)
                                    .join(" · ")}
                            </span>
                        </li>
                    ))}
                </ul>
            )}
        </Panel>
    );
}

function PrivateNotes({
    patientId,
    notes,
}: {
    patientId: number;
    notes: Note[];
}) {
    const { t, date } = useText();
    const empty = { note: "", is_flagged: false, follow_up_on: "" };
    const [editing, setEditing] = useState<number | null>(null);
    const [message, setMessage] = useState<Message>(null);
    const { data, setData, post, put, processing } = useForm(empty);

    const close = () => {
        setEditing(null);
        setData(empty);
    };

    const save = (event: FormEvent) => {
        event.preventDefault();
        setMessage(null);
        const options = {
            preserveScroll: true,
            onSuccess: close,
            onError: () =>
                setMessage({
                    kind: "bad",
                    text: t(
                        "The note was not saved. Please try again.",
                        "নোটটি সংরক্ষণ হয়নি। আবার চেষ্টা করুন।",
                    ),
                }),
        };

        if (editing) {
            put(route("doctor.notes.update", editing), options);
        } else {
            post(route("doctor.notes.store", patientId), options);
        }
    };

    return (
        <Panel
            title={t("My private notes", "আমার ব্যক্তিগত নোট")}
            hint={
                <span className="inline-flex items-center gap-1.5">
                    <Lock className="size-3.5" aria-hidden="true" />
                    {t(
                        "Only you can read these. The patient and other doctors never see them.",
                        "শুধু আপনিই পড়তে পারবেন। রোগী বা অন্য ডাক্তার কখনো দেখতে পাবেন না।",
                    )}
                </span>
            }
        >
            <div className="grid gap-5">
                <Notice message={message} />
                <form onSubmit={save} className="grid gap-3">
                    <div className="flex items-start gap-2">
                        <textarea
                            required
                            rows={3}
                            maxLength={5000}
                            aria-label={t("Note", "নোট")}
                            placeholder={t("Write a note…", "নোট লিখুন…")}
                            className={fieldClass}
                            value={data.note}
                            onChange={(event) =>
                                setData("note", event.target.value)
                            }
                        />
                        <DictateButton
                            label={t("Note", "নোট")}
                            value={data.note}
                            onChange={(note) => setData("note", note)}
                        />
                    </div>
                    <div className="flex flex-wrap items-center gap-4 text-sm">
                        <label className="flex items-center gap-2 text-foreground">
                            <input
                                type="checkbox"
                                className="size-4"
                                checked={data.is_flagged}
                                onChange={(event) =>
                                    setData("is_flagged", event.target.checked)
                                }
                            />
                            {t("Flag for follow-up", "ফলো-আপের জন্য চিহ্নিত")}
                        </label>
                        <label className="flex items-center gap-2 text-foreground">
                            {t("on", "তারিখ")}
                            <input
                                type="date"
                                className={`${fieldClass} w-auto`}
                                value={data.follow_up_on}
                                onChange={(event) =>
                                    setData("follow_up_on", event.target.value)
                                }
                            />
                        </label>
                        <Button type="submit" size="sm" disabled={processing}>
                            {editing
                                ? t("Save changes", "পরিবর্তন সংরক্ষণ")
                                : t("Add note", "নোট যোগ করুন")}
                        </Button>
                        {editing && (
                            <Button
                                type="button"
                                size="sm"
                                variant="ghost"
                                onClick={close}
                            >
                                {t("Cancel", "বাতিল")}
                            </Button>
                        )}
                    </div>
                </form>
                {notes.length > 0 && (
                    <ul className="divide-y divide-border text-sm">
                        {notes.map((note) => (
                            <li
                                key={note.id}
                                className="flex flex-wrap items-start justify-between gap-3 py-3"
                            >
                                <div className="min-w-0 flex-1 basis-60">
                                    <p className="break-words whitespace-pre-wrap text-foreground">
                                        {note.note}
                                    </p>
                                    <p className="mt-1 flex flex-wrap items-center gap-1.5 text-muted-foreground">
                                        {date(note.created_at)}
                                        {note.is_flagged && (
                                            <span className="inline-flex items-center gap-1 font-medium text-amber-700 dark:text-amber-300">
                                                <Flag
                                                    className="size-3.5"
                                                    aria-hidden="true"
                                                />
                                                {t("Follow up", "ফলো-আপ")}
                                            </span>
                                        )}
                                        {note.follow_up_on &&
                                            date(note.follow_up_on)}
                                    </p>
                                </div>
                                <span className="flex gap-2">
                                    <Button
                                        type="button"
                                        size="sm"
                                        variant="outline"
                                        onClick={() => {
                                            setEditing(note.id);
                                            setData({
                                                note: note.note,
                                                is_flagged: note.is_flagged,
                                                follow_up_on:
                                                    note.follow_up_on ?? "",
                                            });
                                        }}
                                    >
                                        {t("Edit", "সম্পাদনা")}
                                    </Button>
                                    <ConfirmButton
                                        question={t("Delete?", "মুছবেন?")}
                                        onConfirm={() =>
                                            router.delete(
                                                route(
                                                    "doctor.notes.destroy",
                                                    note.id,
                                                ),
                                                { preserveScroll: true },
                                            )
                                        }
                                    >
                                        {t("Delete", "মুছুন")}
                                    </ConfirmButton>
                                </span>
                            </li>
                        ))}
                    </ul>
                )}
            </div>
        </Panel>
    );
}
