import { Field, fieldClass } from "@/Components/patient/ui";
import { Button } from "@/Components/ui/button";
import { useText } from "@/lib/bilingual";
import { problem } from "@/lib/patient-api";
import axios from "axios";
import { type FormEvent, useState } from "react";

export type FoundPatient = {
    id: number;
    name: string;
    patient_number: string;
    [detail: string]: unknown;
};

type SamePhone = {
    id: number;
    name: string;
    patient_number: string;
    phone: string;
};

/** Registers someone who is not in the system yet, without leaving the current form. */
export default function NewPatientForm({
    typed,
    url,
    onReady,
    onCancel,
}: {
    /** What was searched for, to save typing it again. */
    typed: string;
    /** Saves here instead of the prescription form's address, and hands a chosen match straight back. */
    url?: string;
    onReady: (patient: FoundPatient) => void;
    onCancel: () => void;
}) {
    const text = useText();
    const { t } = text;
    const isPhone = /^[\d০-৯+\s()-]+$/.test(typed.trim());
    const [data, setData] = useState({
        name: isPhone ? "" : typed.trim(),
        phone: isPhone ? typed.trim() : "",
        gender: "",
        age: "",
        email: "",
    });
    const [same, setSame] = useState<SamePhone[]>([]);
    const [error, setError] = useState("");
    const [busy, setBusy] = useState(false);
    const change = (values: Partial<typeof data>) => {
        setData((current) => ({ ...current, ...values }));
        setSame([]);
    };

    const save = async (isDifferent: boolean) => {
        setBusy(true);
        setError("");

        try {
            const response = await axios.post<{ patient: FoundPatient }>(
                url ?? route("prescriptions.new-patient"),
                { ...data, is_different: isDifferent },
            );
            onReady(response.data.patient);
        } catch (failure) {
            if (
                axios.isAxiosError(failure) &&
                failure.response?.status === 409
            ) {
                setSame(failure.response.data.patients);
            } else {
                setError(
                    problem(
                        failure,
                        text,
                        t(
                            "Not saved. Check the name, the 11-digit mobile number and the age.",
                            "সংরক্ষণ হয়নি। নাম, ১১ সংখ্যার মোবাইল নম্বর ও বয়স দেখুন।",
                        ),
                    ),
                );
            }
        } finally {
            setBusy(false);
        }
    };

    const choose = async (patient: SamePhone) => {
        if (url) {
            onReady(patient);

            return;
        }

        const { data: found } = await axios.get<FoundPatient[]>(
            route("prescriptions.patients"),
            { params: { patient_id: patient.id } },
        );
        onReady(found[0]);
    };

    return (
        <form
            onSubmit={(event: FormEvent) => {
                event.preventDefault();
                save(false);
            }}
            className="grid w-full gap-4 rounded-lg border bg-card p-4 text-left sm:grid-cols-2 lg:grid-cols-5"
        >
            <h2 className="text-base font-semibold text-foreground sm:col-span-2 lg:col-span-5">
                {t("New patient", "নতুন রোগী")}
            </h2>
            <Field label={t("Name", "নাম")}>
                <input
                    required
                    autoFocus={isPhone}
                    maxLength={255}
                    className={fieldClass}
                    value={data.name}
                    onChange={(event) => change({ name: event.target.value })}
                />
            </Field>
            <Field label={t("Mobile number", "মোবাইল নম্বর")}>
                <input
                    required
                    type="tel"
                    maxLength={20}
                    placeholder="01712345678"
                    className={fieldClass}
                    value={data.phone}
                    onChange={(event) => change({ phone: event.target.value })}
                />
            </Field>
            <Field label={t("Age (years)", "বয়স (বছর)")}>
                <input
                    required
                    type="number"
                    min={0}
                    max={130}
                    className={fieldClass}
                    value={data.age}
                    onChange={(event) => change({ age: event.target.value })}
                />
            </Field>
            <Field label={t("Gender", "লিঙ্গ")}>
                <select
                    required
                    className={fieldClass}
                    value={data.gender}
                    onChange={(event) => change({ gender: event.target.value })}
                >
                    <option value="">{t("Choose", "বেছে নিন")}</option>
                    <option value="male">{t("Male", "পুরুষ")}</option>
                    <option value="female">{t("Female", "মহিলা")}</option>
                    <option value="other">{t("Other", "অন্যান্য")}</option>
                </select>
            </Field>
            <Field label={t("Email (optional)", "ইমেইল (না দিলেও চলবে)")}>
                <input
                    type="email"
                    maxLength={255}
                    className={fieldClass}
                    value={data.email}
                    onChange={(event) => change({ email: event.target.value })}
                />
            </Field>

            {same.length > 0 && (
                <div
                    role="alert"
                    className="grid gap-3 rounded-lg border border-amber-400 bg-amber-50 p-3 text-sm text-amber-950 sm:col-span-2 lg:col-span-5 dark:border-amber-700 dark:bg-amber-950 dark:text-amber-100"
                >
                    <p>
                        {t(
                            "This number is already registered. Is it one of these people?",
                            "এই নম্বরটি আগেই নিবন্ধিত। তিনি কি এঁদের একজন?",
                        )}
                    </p>
                    <div className="flex flex-wrap gap-2">
                        {same.map((patient) => (
                            <Button
                                key={patient.patient_number}
                                type="button"
                                size="sm"
                                onClick={() => choose(patient)}
                            >
                                {patient.name} · {patient.patient_number}
                            </Button>
                        ))}
                        <Button
                            type="button"
                            size="sm"
                            variant="outline"
                            className="text-foreground"
                            disabled={busy}
                            onClick={() => save(true)}
                        >
                            {t("No, a different person", "না, তিনি অন্য একজন")}
                        </Button>
                    </div>
                </div>
            )}
            {error && (
                <p
                    role="alert"
                    className="text-sm text-destructive sm:col-span-2 lg:col-span-5"
                >
                    {error}
                </p>
            )}
            <div className="flex gap-2 sm:col-span-2 lg:col-span-5">
                <Button type="submit" disabled={busy}>
                    {t("Save and select", "সংরক্ষণ করে বেছে নিন")}
                </Button>
                <Button type="button" variant="outline" onClick={onCancel}>
                    {t("Cancel", "বাতিল")}
                </Button>
            </div>
        </form>
    );
}
