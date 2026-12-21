import {
    Field,
    type Message,
    Notice,
    fieldClass,
} from "@/Components/patient/ui";
import { Button } from "@/Components/ui/button";
import { today, useText } from "@/lib/bilingual";
import { problem, send } from "@/lib/patient-api";
import { Plus, X } from "lucide-react";
import { type FormEvent, useState } from "react";

export type DoseTime = { time: string; dose_amount: number | string };

export type MedicineDraft = {
    medicine_name: string;
    strength: string;
    dosage_unit: string;
    start_date: string;
    end_date: string;
    total_quantity: string;
    refill_threshold: string;
    instructions: string;
    schedules: DoseTime[];
    days_of_week: number[];
};

const UNITS: [string, string][] = [
    ["tablet", "ট্যাবলেট"],
    ["capsule", "ক্যাপসুল"],
    ["ml", "মিলি"],
    ["drop", "ড্রপ"],
    ["puff", "পাফ"],
    ["injection", "ইনজেকশন"],
    ["sachet", "স্যাশে"],
];

// Sunday first, as the reminders count them.
const DAYS: [string, string][] = [
    ["Sun", "রবি"],
    ["Mon", "সোম"],
    ["Tue", "মঙ্গল"],
    ["Wed", "বুধ"],
    ["Thu", "বৃহঃ"],
    ["Fri", "শুক্র"],
    ["Sat", "শনি"],
];

const NEXT_TIMES = ["08:00", "20:00", "14:00", "22:00"];

export function emptyDraft(): MedicineDraft {
    return {
        medicine_name: "",
        strength: "",
        dosage_unit: "tablet",
        start_date: today(),
        end_date: "",
        total_quantity: "",
        refill_threshold: "5",
        instructions: "",
        schedules: [{ time: "08:00", dose_amount: 1 }],
        days_of_week: [],
    };
}

/** Adds one medicine, typed by hand or checked after a photo was read. */
export default function MedicineForm({
    draft = emptyDraft(),
    source = "manual",
    onSaved,
    onCancel,
}: {
    draft?: MedicineDraft;
    source?: "manual" | "ocr_scan";
    onSaved: () => void;
    onCancel: () => void;
}) {
    const text = useText();
    const { t } = text;
    const [form, setForm] = useState(draft);
    const [saving, setSaving] = useState(false);
    const [message, setMessage] = useState<Message>(null);

    const set = <K extends keyof MedicineDraft>(
        key: K,
        value: MedicineDraft[K],
    ) => setForm((current) => ({ ...current, [key]: value }));

    const setTime = (index: number, change: Partial<DoseTime>) =>
        set(
            "schedules",
            form.schedules.map((dose, position) =>
                position === index ? { ...dose, ...change } : dose,
            ),
        );

    const save = async (event: FormEvent) => {
        event.preventDefault();
        setSaving(true);
        setMessage(null);

        try {
            await send("medicines", {
                ...form,
                source,
                end_date: form.end_date || null,
                total_quantity: form.total_quantity || null,
                refill_threshold: form.refill_threshold || 0,
                days_of_week: form.days_of_week.length
                    ? form.days_of_week
                    : null,
            });
            onSaved();
        } catch (error) {
            setMessage({
                kind: "bad",
                text: problem(
                    error,
                    text,
                    t(
                        "The medicine was not saved. Check the name, dates and times.",
                        "ওষুধটি সেভ হয়নি। নাম, তারিখ ও সময় দেখে নিন।",
                    ),
                ),
            });
            setSaving(false);
        }
    };

    return (
        <form onSubmit={save} className="grid gap-4">
            <div className="grid gap-4 sm:grid-cols-[2fr_1fr]">
                <Field label={t("Medicine name", "ওষুধের নাম")}>
                    <input
                        className={fieldClass}
                        value={form.medicine_name}
                        onChange={(event) =>
                            set("medicine_name", event.target.value)
                        }
                        maxLength={255}
                        required
                        autoFocus
                    />
                </Field>
                <Field label={t("Strength", "শক্তি")}>
                    <input
                        className={fieldClass}
                        value={form.strength}
                        onChange={(event) =>
                            set("strength", event.target.value)
                        }
                        placeholder="500 mg"
                        maxLength={100}
                    />
                </Field>
            </div>

            <fieldset className="grid gap-3 rounded-lg border border-sidebar-border/70 p-3">
                <legend className="px-1 text-sm font-medium text-foreground">
                    {t("When and how much", "কখন ও কতটুকু")}
                </legend>
                {form.schedules.map((dose, index) => (
                    <div key={index} className="flex items-center gap-2">
                        <input
                            type="time"
                            aria-label={t("Time", "সময়")}
                            className={fieldClass}
                            value={dose.time}
                            onChange={(event) =>
                                setTime(index, { time: event.target.value })
                            }
                            required
                        />
                        <input
                            type="number"
                            aria-label={t("Amount", "পরিমাণ")}
                            className={fieldClass}
                            value={dose.dose_amount}
                            onChange={(event) =>
                                setTime(index, {
                                    dose_amount: event.target.value,
                                })
                            }
                            min="0.25"
                            step="0.25"
                            required
                        />
                        <Button
                            type="button"
                            variant="ghost"
                            size="icon"
                            aria-label={t(
                                "Remove this time",
                                "এই সময় বাদ দিন",
                            )}
                            onClick={() =>
                                set(
                                    "schedules",
                                    form.schedules.filter(
                                        (_, position) => position !== index,
                                    ),
                                )
                            }
                        >
                            <X className="size-4" aria-hidden="true" />
                        </Button>
                    </div>
                ))}
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        disabled={form.schedules.length >= 12}
                        onClick={() =>
                            set("schedules", [
                                ...form.schedules,
                                {
                                    time:
                                        NEXT_TIMES.find(
                                            (time) =>
                                                !form.schedules.some(
                                                    (dose) =>
                                                        dose.time === time,
                                                ),
                                        ) ?? "",
                                    dose_amount: 1,
                                },
                            ])
                        }
                    >
                        <Plus className="size-4" aria-hidden="true" />
                        {t("Add a time", "সময় যোগ করুন")}
                    </Button>
                    <select
                        aria-label={t("Kind", "ধরন")}
                        className={`${fieldClass} w-auto`}
                        value={form.dosage_unit}
                        onChange={(event) =>
                            set("dosage_unit", event.target.value)
                        }
                    >
                        {UNITS.map(([unit, bangla]) => (
                            <option key={unit} value={unit}>
                                {t(unit, bangla)}
                            </option>
                        ))}
                    </select>
                </div>
                <div>
                    <p className="mb-2 text-xs text-muted-foreground">
                        {t(
                            "Every day, or only on the days you pick:",
                            "প্রতিদিন, অথবা শুধু বেছে নেওয়া দিনগুলোতে:",
                        )}
                    </p>
                    <div className="flex flex-wrap gap-1.5">
                        {DAYS.map(([english, bangla], day) => {
                            const chosen = form.days_of_week.includes(day);

                            return (
                                <button
                                    key={day}
                                    type="button"
                                    aria-pressed={chosen}
                                    onClick={() =>
                                        set(
                                            "days_of_week",
                                            chosen
                                                ? form.days_of_week.filter(
                                                      (other) => other !== day,
                                                  )
                                                : [...form.days_of_week, day],
                                        )
                                    }
                                    className={`rounded-full border px-3 py-1.5 text-xs font-medium ${
                                        chosen
                                            ? "border-primary bg-primary text-primary-foreground"
                                            : "border-input text-foreground"
                                    }`}
                                >
                                    {t(english, bangla)}
                                </button>
                            );
                        })}
                    </div>
                </div>
            </fieldset>

            <div className="grid gap-4 sm:grid-cols-2">
                <Field label={t("Start", "শুরু")}>
                    <input
                        type="date"
                        className={fieldClass}
                        value={form.start_date}
                        onChange={(event) =>
                            set("start_date", event.target.value)
                        }
                        required
                    />
                </Field>
                <Field
                    label={t("Last day", "শেষ দিন")}
                    hint={t(
                        "Leave empty for a medicine you keep taking.",
                        "নিয়মিত খাওয়ার ওষুধ হলে খালি রাখুন।",
                    )}
                >
                    <input
                        type="date"
                        className={fieldClass}
                        value={form.end_date}
                        min={form.start_date}
                        onChange={(event) =>
                            set("end_date", event.target.value)
                        }
                    />
                </Field>
                <Field
                    label={t("How many do you have?", "কতগুলো আছে?")}
                    hint={t(
                        "Used to tell you when to buy more.",
                        "কখন কিনতে হবে তা জানাতে লাগবে।",
                    )}
                >
                    <input
                        type="number"
                        min="0"
                        className={fieldClass}
                        value={form.total_quantity}
                        onChange={(event) =>
                            set("total_quantity", event.target.value)
                        }
                    />
                </Field>
                <Field label={t("Remind me to buy at", "কতটি থাকলে জানাবে")}>
                    <input
                        type="number"
                        min="0"
                        className={fieldClass}
                        value={form.refill_threshold}
                        onChange={(event) =>
                            set("refill_threshold", event.target.value)
                        }
                    />
                </Field>
            </div>

            <Field label={t("Notes", "নোট")}>
                <input
                    className={fieldClass}
                    value={form.instructions}
                    onChange={(event) =>
                        set("instructions", event.target.value)
                    }
                    placeholder={t("After food", "খাবারের পরে")}
                    maxLength={500}
                />
            </Field>

            <Notice message={message} />
            <div className="flex justify-end gap-2">
                <Button type="button" variant="outline" onClick={onCancel}>
                    {t("Cancel", "বাতিল")}
                </Button>
                <Button type="submit" disabled={saving}>
                    {saving
                        ? t("Saving…", "সেভ হচ্ছে…")
                        : t("Save medicine", "ওষুধ সেভ করুন")}
                </Button>
            </div>
        </form>
    );
}
