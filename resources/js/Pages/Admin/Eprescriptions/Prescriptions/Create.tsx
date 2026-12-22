import AddVital from "@/Components/AddVital";
import { CommonModal } from "@/Components/CommonModal";
import DictateButton from "@/Components/dictate-button";
import GynaeHistoryForm from "@/Components/GynaeHistoryForm";
import GynaeHistorySidebar from "@/Components/GynaeHistorySidebar";
import {
    Empty,
    Field,
    type Message,
    Notice,
    Panel,
    fieldClass,
} from "@/Components/patient/ui";
import { Button } from "@/Components/ui/button";
import AppLayout from "@/Layouts/app-layout";
import { today, useText } from "@/lib/bilingual";
import { type PrescribedMedicine, emptyMedicine } from "@/lib/prescription";
import { Head, Link, router, useForm } from "@inertiajs/react";
import axios from "axios";
import { FileText, LoaderCircle, PlusIcon, X } from "lucide-react";
import { useEffect, useRef, useState } from "react";
import AddMedicine from "./AddMedicine";
import Footer from "./Footer";
import PatientPicker, { type SelectedPatient, type Vital } from "./Header";
import InstructionSelector from "./InstructionSelector";
import MedicationsList from "./MedicationsList";

type Named = { name: string };
type Option = { label: string; value: string };
type GynaeHistory = Record<string, string | boolean>;

type Props = {
    doctor: {
        medicine_doses: Option[];
        medicine_durations: Option[];
        chamber: {
            header_left: string | null;
            header_right: string | null;
            footer_info: string | null;
            chamber_logo: string | null;
        } | null;
    };
    /** Only for a follow-up: the earlier prescription it starts from, and its patient. */
    previous?: {
        data: {
            diagnosis: string | null;
            symptoms: Named[] | null;
            onexaminations: Named[] | null;
            investigations: Named[] | null;
            instructions: string | null;
            follow_up_advice: string | null;
            medications: (Partial<PrescribedMedicine> & {
                medicine?: {
                    brand_name: string;
                    generic_name: string | null;
                } | null;
            })[];
            gynae_history: Record<string, unknown> | null;
        };
    };
    patient?: SelectedPatient | null;
    appointment_id?: number | null;
};

const NO_GYNAE_HISTORY: GynaeHistory = {
    marital_status: "",
    marriage_duration: "",
    consanguinity: "",
    menarche_age: "",
    lmp: "",
    cycle: "",
    flow: "",
    dysmenorrhea: false,
    contraceptive_use: false,
    gravida: "",
    para: "",
    abortion: "",
    living_children: "",
    edd: "",
    anc: "",
    other_history: "",
};

const NO_VITALS = {
    patient_id: "" as number | "",
    blood_pressure: "",
    heart_rate: "",
    temperature: "",
    respiratory_rate: "",
    oxygen_saturation: "",
    weight: "",
    height: "",
    bmi: "",
    notes: "",
};

const COMMON_TESTS = [
    "CBC",
    "RBS",
    "HbA1c",
    "Serum Creatinine",
    "Lipid Profile",
    "SGPT (ALT)",
    "TSH",
    "Urine R/M/E",
    "Chest X-ray P/A",
    "ECG",
    "USG Whole Abdomen",
    "Dengue NS1",
];

const NEXT_VISITS: [number, string, string][] = [
    [7, "7 days", "৭ দিন"],
    [15, "15 days", "১৫ দিন"],
    [30, "1 month", "১ মাস"],
    [90, "3 months", "৩ মাস"],
];

function inDays(days: number): string {
    const day = new Date(`${today()}T00:00:00Z`);
    day.setUTCDate(day.getUTCDate() + days);

    return day.toISOString().slice(0, 10);
}

/** The earlier history in the words and types this form uses. */
function earlierHistory(saved: Record<string, unknown> | null): GynaeHistory {
    const history = { ...NO_GYNAE_HISTORY };

    for (const key of Object.keys(history)) {
        const value = saved?.[key];

        if (typeof history[key] === "boolean") {
            history[key] = value === true;
        } else if (key === "consanguinity") {
            history[key] = value === true ? "Yes" : "";
        } else if (value !== null && value !== undefined) {
            history[key] = String(value).slice(
                0,
                key === "edd" || key === "lmp" ? 10 : undefined,
            );
        }
    }

    return history;
}

const filled = (list: Named[]) => list.filter(({ name }) => name?.trim());

export default function Create({
    doctor,
    previous,
    patient: earlierPatient,
    appointment_id: followUpAppointment,
}: Props) {
    const { t, isBangla } = useText();
    const earlier = previous?.data;
    const [patient, setPatient] = useState<SelectedPatient | null>(
        earlierPatient ?? null,
    );
    const [medicine, setMedicine] = useState(emptyMedicine);
    const [editing, setEditing] = useState<number | null>(null);
    const [dialog, setDialog] = useState<"vitals" | "gynae" | null>(null);
    const [message, setMessage] = useState<Message>(null);
    const [addingAppointment, setAddingAppointment] = useState(false);
    const messageBox = useRef<HTMLDivElement>(null);

    const { data, setData, transform, post, processing } = useForm({
        language: isBangla ? "bn" : "en",
        followup_date: "",
        diagnosis: earlier?.diagnosis ?? "",
        symptoms: earlier?.symptoms?.length ? earlier.symptoms : [{ name: "" }],
        medications: (earlier?.medications ?? []).map(
            ({ medicine: details, ...saved }): PrescribedMedicine => ({
                medicine_id: saved.medicine_id ?? null,
                brand_name: details?.brand_name ?? "",
                generic_name: details?.generic_name ?? "",
                type: saved.type ?? "",
                strength: saved.strength ?? "",
                dosage: saved.dosage ?? "",
                duration: saved.duration ?? "",
                meal_time: saved.meal_time ?? "",
                advice: saved.advice ?? "",
            }),
        ),
        instructions: earlier?.instructions ?? "",
        follow_up_advice: earlier?.follow_up_advice ?? "",
        onexaminations: earlier?.onexaminations ?? ([] as Named[]),
        investigations: earlier?.investigations ?? ([] as Named[]),
        gynae_history: earlierHistory(earlier?.gynae_history ?? null),
    });
    const vitals = useForm(NO_VITALS);
    const appointmentId = followUpAppointment ?? patient?.appointment?.id;
    const chamber = doctor.chamber;

    const say = (next: Message) => {
        setMessage(next);
        requestAnimationFrame(() =>
            messageBox.current?.scrollIntoView({
                behavior: "smooth",
                block: "center",
            }),
        );
    };

    /** Reads the patient again after adding vitals or an appointment. */
    const refreshPatient = async () => {
        if (!patient) {
            return;
        }

        const { data: found } = await axios.get<SelectedPatient[]>(
            route("prescriptions.patients"),
            { params: { patient_id: patient.id } },
        );
        setPatient(found[0] ?? null);
    };

    const addAppointment = () => {
        if (!patient) {
            return;
        }

        router.post(
            route("prescriptions.saveandnew.quickAppointment", patient.id),
            {},
            {
                preserveScroll: true,
                preserveState: true,
                onStart: () => setAddingAppointment(true),
                onSuccess: refreshPatient,
                onFinish: () => setAddingAppointment(false),
            },
        );
    };

    const saveMedicine = () => {
        const medications = [...data.medications];
        medications.splice(
            editing ?? medications.length,
            editing === null ? 0 : 1,
            medicine,
        );
        setData("medications", medications);
        setMedicine(emptyMedicine);
        setEditing(null);
    };

    const missing = [
        !chamber && t("an active chamber", "একটি চালু চেম্বার"),
        !patient && t("a patient", "রোগী"),
        patient &&
            !appointmentId &&
            t("an appointment for this patient", "এই রোগীর অ্যাপয়েন্টমেন্ট"),
        filled(data.symptoms).length === 0 &&
            t("the main complaint", "প্রধান সমস্যা"),
        data.medications.length === 0 &&
            t("at least one medicine", "কমপক্ষে একটি ওষুধ"),
        !data.followup_date &&
            t("the next visit date", "পরবর্তী সাক্ষাতের তারিখ"),
    ].filter(Boolean);

    const save = () => {
        if (missing.length > 0) {
            say({
                kind: "bad",
                text: `${t("Still needed:", "আরও লাগবে:")} ${missing.join(", ")}`,
            });

            return;
        }

        // A medicine typed but not added would be lost without a word.
        if (medicine.medicine_id) {
            say({
                kind: "bad",
                text: t(
                    `${medicine.brand_name} is not in the list yet. Press "Add medicine" or clear it first.`,
                    `${medicine.brand_name} এখনো তালিকায় নেই। "ওষুধ যোগ করুন" চাপুন অথবা মুছে দিন।`,
                ),
            });

            return;
        }

        transform((form) => ({
            ...form,
            symptoms: filled(form.symptoms),
            onexaminations: filled(form.onexaminations),
            investigations: filled(form.investigations),
            patient_id: patient?.id,
            appointment_id: appointmentId,
            vital_id: patient?.vital?.id ?? null,
            status: "issued",
            is_followup: Boolean(previous),
        }));
        post(route("prescriptions.store"), {
            preserveScroll: true,
            onError: (errors) =>
                say({
                    kind: "bad",
                    text: t(
                        Object.values(errors)[0] ??
                            "The prescription was not saved. Please try again.",
                        "প্রেসক্রিপশন সংরক্ষণ হয়নি। ওষুধ, তারিখ ও চেম্বার ঠিক আছে কি না দেখে আবার চেষ্টা করুন।",
                    ),
                }),
        });
    };

    const saveVitals = () =>
        vitals.post(route("vitals.store"), {
            preserveScroll: true,
            preserveState: true,
            onSuccess: () => {
                setDialog(null);
                vitals.reset();
                refreshPatient();
            },
        });

    const title = previous
        ? t("Follow-up prescription", "ফলো-আপ প্রেসক্রিপশন")
        : t("New prescription", "নতুন প্রেসক্রিপশন");

    return (
        <AppLayout breadcrumbs={[{ title, href: "/admin/prescriptions" }]}>
            <Head title={title} />
            <div className="flex flex-1 flex-col gap-6 p-4 md:p-6">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <h1 className="text-2xl font-semibold text-foreground">
                        {title}
                    </h1>
                    <label className="flex items-center gap-2 text-sm text-foreground">
                        {t("Print in", "প্রিন্টের ভাষা")}
                        <select
                            className={`${fieldClass} w-auto`}
                            value={data.language}
                            onChange={(event) =>
                                setData("language", event.target.value)
                            }
                        >
                            <option value="en">English</option>
                            <option value="bn">বাংলা</option>
                        </select>
                    </label>
                </div>

                {!chamber && (
                    <Panel
                        title={t(
                            "Add your chamber first",
                            "আগে আপনার চেম্বার যোগ করুন",
                        )}
                        hint={t(
                            "Its name and address are printed at the top of every prescription.",
                            "প্রতিটি প্রেসক্রিপশনের উপরে চেম্বারের নাম ও ঠিকানা ছাপা হয়।",
                        )}
                    >
                        <Button asChild>
                            <Link href={route("chambers.index")}>
                                {t("Open chambers", "চেম্বার খুলুন")}
                            </Link>
                        </Button>
                    </Panel>
                )}

                {chamber && (
                    <div className="flex flex-wrap items-center justify-between gap-4 rounded-xl border bg-white p-4 text-slate-900">
                        <RichText content={chamber.header_left} />
                        {chamber.chamber_logo && (
                            <img
                                src={`/storage/${chamber.chamber_logo}`}
                                alt=""
                                className="h-16 object-contain"
                            />
                        )}
                        <RichText content={chamber.header_right} />
                    </div>
                )}

                <PatientPicker
                    patient={patient}
                    onSelect={setPatient}
                    onAddAppointment={addAppointment}
                    addingAppointment={addingAppointment}
                    isFollowUp={Boolean(previous)}
                />

                <div className="grid items-start gap-6 lg:grid-cols-[20rem_minmax(0,1fr)]">
                    <div className="grid min-w-0 gap-6">
                        <Panel>
                            <div className="grid gap-6">
                                <NameList
                                    title={t("Main complaint", "প্রধান সমস্যা")}
                                    placeholder={t(
                                        "e.g. Fever for 3 days",
                                        "যেমন ৩ দিন ধরে জ্বর",
                                    )}
                                    list={data.symptoms}
                                    onChange={(list) =>
                                        setData("symptoms", list)
                                    }
                                />
                                <Vitals
                                    vital={patient?.vital ?? null}
                                    canAdd={patient !== null}
                                    onAdd={() => {
                                        vitals.setData(
                                            "patient_id",
                                            patient?.id ?? "",
                                        );
                                        setDialog("vitals");
                                    }}
                                />
                                <NameList
                                    title={t(
                                        "On examination",
                                        "শারীরিক পরীক্ষায়",
                                    )}
                                    placeholder={t(
                                        "e.g. Throat red",
                                        "যেমন গলা লাল",
                                    )}
                                    list={data.onexaminations}
                                    onChange={(list) =>
                                        setData("onexaminations", list)
                                    }
                                />
                                <div>
                                    <div className="mb-2 flex items-center justify-between gap-2">
                                        <h2 className="text-sm font-semibold text-foreground">
                                            {t(
                                                "Gynaecological history",
                                                "স্ত্রীরোগ সংক্রান্ত ইতিহাস",
                                            )}
                                        </h2>
                                        <Button
                                            type="button"
                                            size="sm"
                                            variant="outline"
                                            onClick={() => setDialog("gynae")}
                                        >
                                            {t("Open", "খুলুন")}
                                        </Button>
                                    </div>
                                    <GynaeHistorySidebar
                                        gynaeHistory={data.gynae_history}
                                        setGynaeHistory={(
                                            history: GynaeHistory,
                                        ) => setData("gynae_history", history)}
                                    />
                                </div>
                                <div className="grid gap-1.5">
                                    <div className="flex items-center justify-between gap-2">
                                        <label
                                            htmlFor="diagnosis"
                                            className="text-sm font-semibold text-foreground"
                                        >
                                            {t("Diagnosis", "রোগ নির্ণয়")}
                                        </label>
                                        <DictateButton
                                            label={t(
                                                "Diagnosis",
                                                "রোগ নির্ণয়",
                                            )}
                                            value={data.diagnosis}
                                            onChange={(text) =>
                                                setData("diagnosis", text)
                                            }
                                        />
                                    </div>
                                    <textarea
                                        id="diagnosis"
                                        rows={3}
                                        className={fieldClass}
                                        value={data.diagnosis}
                                        onChange={(event) =>
                                            setData(
                                                "diagnosis",
                                                event.target.value,
                                            )
                                        }
                                    />
                                </div>
                            </div>
                        </Panel>
                        {patient && (
                            <EarlierReports
                                key={patient.id}
                                patientId={patient.id}
                            />
                        )}
                    </div>

                    <Panel>
                        <div className="grid gap-6">
                            <div className="grid gap-3">
                                <h2 className="text-lg font-semibold text-foreground">
                                    {t("Medicines", "ওষুধ")}
                                </h2>
                                <AddMedicine
                                    medicine={medicine}
                                    onChange={setMedicine}
                                    isEditing={editing !== null}
                                    onSave={saveMedicine}
                                    onCancel={() => {
                                        setMedicine(emptyMedicine);
                                        setEditing(null);
                                    }}
                                    doses={doctor.medicine_doses}
                                    durations={doctor.medicine_durations}
                                />
                                <MedicationsList
                                    medications={data.medications}
                                    onReorder={(list) => {
                                        setData("medications", list);
                                        setEditing(null);
                                    }}
                                    onEdit={(index) => {
                                        setEditing(index);
                                        setMedicine(data.medications[index]);
                                    }}
                                    onRemove={(index) => {
                                        setData(
                                            "medications",
                                            data.medications.filter(
                                                (_, other) => other !== index,
                                            ),
                                        );

                                        if (editing !== null) {
                                            setEditing(null);
                                            setMedicine(emptyMedicine);
                                        }
                                    }}
                                />
                            </div>

                            <NameList
                                title={t(
                                    "Recommended tests",
                                    "প্রয়োজনীয় পরীক্ষা",
                                )}
                                placeholder={t(
                                    "Name of the test",
                                    "পরীক্ষার নাম",
                                )}
                                suggestions={COMMON_TESTS}
                                list={data.investigations}
                                onChange={(list) =>
                                    setData("investigations", list)
                                }
                            />

                            <InstructionSelector
                                value={data.instructions}
                                onChange={(text) =>
                                    setData("instructions", text)
                                }
                            />

                            <div className="grid gap-4 md:grid-cols-2">
                                <div className="grid content-start gap-2">
                                    <Field
                                        label={t(
                                            "Next visit",
                                            "পরবর্তী সাক্ষাৎ",
                                        )}
                                    >
                                        <input
                                            type="date"
                                            min={today()}
                                            className={fieldClass}
                                            value={data.followup_date}
                                            onChange={(event) =>
                                                setData(
                                                    "followup_date",
                                                    event.target.value,
                                                )
                                            }
                                        />
                                    </Field>
                                    <div className="flex flex-wrap gap-1.5">
                                        {NEXT_VISITS.map(
                                            ([days, english, bangla]) => (
                                                <Button
                                                    key={days}
                                                    type="button"
                                                    size="sm"
                                                    variant="outline"
                                                    onClick={() =>
                                                        setData(
                                                            "followup_date",
                                                            inDays(days),
                                                        )
                                                    }
                                                >
                                                    {t(english, bangla)}
                                                </Button>
                                            ),
                                        )}
                                    </div>
                                </div>
                                <div className="grid content-start gap-1.5">
                                    <div className="flex items-center justify-between gap-2">
                                        <label
                                            htmlFor="follow-up-advice"
                                            className="text-sm font-medium text-foreground"
                                        >
                                            {t(
                                                "Advice for the next visit",
                                                "পরবর্তী সাক্ষাতের পরামর্শ",
                                            )}
                                        </label>
                                        <DictateButton
                                            label={t(
                                                "Advice for the next visit",
                                                "পরবর্তী সাক্ষাতের পরামর্শ",
                                            )}
                                            value={data.follow_up_advice}
                                            onChange={(text) =>
                                                setData(
                                                    "follow_up_advice",
                                                    text,
                                                )
                                            }
                                        />
                                    </div>
                                    <textarea
                                        id="follow-up-advice"
                                        rows={3}
                                        className={fieldClass}
                                        value={data.follow_up_advice}
                                        onChange={(event) =>
                                            setData(
                                                "follow_up_advice",
                                                event.target.value,
                                            )
                                        }
                                    />
                                </div>
                            </div>

                            <div
                                ref={messageBox}
                                className="grid gap-3 border-t pt-5"
                            >
                                <Notice message={message} />
                                <Button
                                    type="button"
                                    size="lg"
                                    className="justify-self-end"
                                    disabled={processing}
                                    onClick={save}
                                >
                                    {processing && (
                                        <LoaderCircle
                                            className="size-4 animate-spin"
                                            aria-hidden="true"
                                        />
                                    )}
                                    {t(
                                        "Issue prescription",
                                        "প্রেসক্রিপশন ইস্যু করুন",
                                    )}
                                </Button>
                            </div>
                        </div>
                    </Panel>
                </div>
                {chamber?.footer_info && (
                    <Footer content={chamber.footer_info} />
                )}
            </div>

            <CommonModal
                isOpen={dialog === "vitals"}
                title={t("Add vitals", "শারীরিক মাপ যোগ করুন")}
                confirmText={t("Save", "সংরক্ষণ")}
                cancelText={t("Cancel", "বাতিল")}
                onConfirm={saveVitals}
                onCancel={() => setDialog(null)}
                onClose={() => setDialog(null)}
            >
                {vitals.hasErrors && (
                    <Notice
                        message={{
                            kind: "bad",
                            text: t(
                                Object.values(vitals.errors)[0] ?? "",
                                "সংরক্ষণ হয়নি। সংখ্যাগুলো ঠিক আছে কি না দেখুন।",
                            ),
                        }}
                    />
                )}
                <AddVital
                    vitalData={vitals.data}
                    setVitalData={vitals.setData}
                    onHandleChange={(event: {
                        target: { name: string; value: string };
                    }) =>
                        vitals.setData(
                            event.target.name as keyof typeof NO_VITALS,
                            event.target.value,
                        )
                    }
                />
            </CommonModal>
            <CommonModal
                isOpen={dialog === "gynae"}
                title={t(
                    "Gynaecological history",
                    "স্ত্রীরোগ সংক্রান্ত ইতিহাস",
                )}
                confirmText={t("Done", "হয়ে গেছে")}
                cancelText={t("Close", "বন্ধ করুন")}
                onConfirm={() => setDialog(null)}
                onCancel={() => setDialog(null)}
                onClose={() => setDialog(null)}
            >
                <GynaeHistoryForm data={data} setData={setData} />
            </CommonModal>
        </AppLayout>
    );
}

function RichText({ content }: { content: string | null }) {
    return (
        <div
            className="ql-editor min-w-0 flex-1 basis-52 !p-0"
            dangerouslySetInnerHTML={{ __html: content ?? "" }}
        />
    );
}

function NameList({
    title,
    placeholder,
    list,
    onChange,
    suggestions = [],
}: {
    title: string;
    placeholder: string;
    list: Named[];
    onChange: (list: Named[]) => void;
    suggestions?: string[];
}) {
    const { t } = useText();
    const change = (index: number, name: string) =>
        onChange(
            list.map((item, other) => (other === index ? { name } : item)),
        );
    const unused = suggestions.filter(
        (name) => !list.some((item) => item.name === name),
    );

    return (
        <div>
            <div className="mb-2 flex items-center justify-between gap-2">
                <h2 className="text-sm font-semibold text-foreground">
                    {title}
                </h2>
                <Button
                    type="button"
                    size="sm"
                    variant="outline"
                    aria-label={t(`Add: ${title}`, `যোগ করুন: ${title}`)}
                    onClick={() => onChange([...list, { name: "" }])}
                >
                    <PlusIcon className="size-4" aria-hidden="true" />
                    {t("Add", "যোগ")}
                </Button>
            </div>
            {unused.length > 0 && (
                <div className="mb-3 flex flex-wrap gap-1.5">
                    {unused.map((name) => (
                        <button
                            key={name}
                            type="button"
                            className="rounded-full border border-input bg-background px-3 py-1 text-xs font-medium text-foreground hover:bg-accent"
                            onClick={() =>
                                onChange([...filled(list), { name }])
                            }
                        >
                            + {name}
                        </button>
                    ))}
                </div>
            )}
            <ul className="grid gap-2">
                {list.map((item, index) => (
                    <li key={index} className="flex items-center gap-1">
                        <input
                            className={fieldClass}
                            aria-label={title}
                            placeholder={placeholder}
                            value={item.name ?? ""}
                            onChange={(event) =>
                                change(index, event.target.value)
                            }
                        />
                        <DictateButton
                            label={title}
                            value={item.name}
                            onChange={(name) => change(index, name)}
                        />
                        <button
                            type="button"
                            aria-label={t(
                                `Remove: ${item.name || title}`,
                                `বাদ দিন: ${item.name || title}`,
                            )}
                            className="rounded-md p-1.5 text-destructive hover:bg-accent"
                            onClick={() =>
                                onChange(
                                    list.filter((_, other) => other !== index),
                                )
                            }
                        >
                            <X className="size-4" aria-hidden="true" />
                        </button>
                    </li>
                ))}
            </ul>
        </div>
    );
}

function Vitals({
    vital,
    canAdd,
    onAdd,
}: {
    vital: Vital | null;
    canAdd: boolean;
    onAdd: () => void;
}) {
    const { t } = useText();
    const names: [string, string][] = [
        ["blood_pressure", t("Blood pressure", "রক্তচাপ")],
        ["heart_rate", t("Heart rate", "হৃদস্পন্দন")],
        ["temperature", t("Temperature", "তাপমাত্রা")],
        ["oxygen_saturation", "SpO₂"],
        ["respiratory_rate", t("Breathing rate", "শ্বাসের হার")],
        ["weight", t("Weight", "ওজন")],
        ["height", t("Height", "উচ্চতা")],
        ["bmi", "BMI"],
        ["notes", t("Notes", "নোট")],
    ];

    return (
        <div>
            <div className="mb-2 flex items-center justify-between gap-2">
                <h2 className="text-sm font-semibold text-foreground">
                    {t("Vitals", "শারীরিক মাপ")}
                </h2>
                <Button
                    type="button"
                    size="sm"
                    variant="outline"
                    disabled={!canAdd}
                    onClick={onAdd}
                >
                    <PlusIcon className="size-4" aria-hidden="true" />
                    {vital ? t("New reading", "নতুন মাপ") : t("Add", "যোগ")}
                </Button>
            </div>
            {vital && (
                <dl className="grid grid-cols-2 gap-x-4 gap-y-1.5 text-sm">
                    {names
                        .filter(([key]) => vital[key])
                        .map(([key, name]) => (
                            <div key={key}>
                                <dt className="text-xs text-muted-foreground">
                                    {name}
                                </dt>
                                <dd className="text-foreground">
                                    {vital[key]}
                                </dd>
                            </div>
                        ))}
                </dl>
            )}
        </div>
    );
}

type Report = { id: number; category: string; title: string; date: string };

/** The test reports the patient or a hospital has already uploaded. */
function EarlierReports({ patientId }: { patientId: number }) {
    const { t, date } = useText();
    const [reports, setReports] = useState<Report[] | null>(null);
    const [failed, setFailed] = useState(false);

    useEffect(() => {
        const request = new AbortController();
        axios
            .get<{ data: Report[] }>(
                route("patients.reports.index", patientId),
                { signal: request.signal },
            )
            .then(({ data }) => setReports(data.data))
            .catch((error) => !axios.isCancel(error) && setFailed(true));

        return () => request.abort();
    }, [patientId]);

    return (
        <Panel title={t("Earlier test reports", "আগের পরীক্ষার রিপোর্ট")}>
            {failed ? (
                <Empty>
                    {t(
                        "The reports could not be loaded.",
                        "রিপোর্ট আনা যায়নি।",
                    )}
                </Empty>
            ) : reports?.length === 0 ? (
                <Empty>{t("No reports yet.", "এখনো কোনো রিপোর্ট নেই।")}</Empty>
            ) : (
                <ul className="grid max-h-72 gap-3 overflow-y-auto text-sm">
                    {reports?.map((report) => (
                        <li key={report.id}>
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
                            <span className="block text-xs text-muted-foreground">
                                {date(report.date)} · {report.category}
                            </span>
                        </li>
                    ))}
                </ul>
            )}
        </Panel>
    );
}
