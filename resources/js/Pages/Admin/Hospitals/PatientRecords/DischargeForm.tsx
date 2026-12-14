import Panel from "@/Components/dashboard/Panel";
import FlashBanner from "@/Components/hospital/FlashBanner";
import { Button } from "@/Components/ui/button";
import { Input } from "@/Components/ui/input";
import { Label } from "@/Components/ui/label";
import { Textarea } from "@/Components/ui/textarea";
import AppLayout from "@/Layouts/app-layout";
import { Head, Link, useForm } from "@inertiajs/react";
import { ArrowLeft, Lock, Plus, Save, Trash2 } from "lucide-react";
import { type FormEvent, type ReactNode } from "react";

type Medication = {
    name: string;
    dose: string;
    frequency: string;
    duration: string;
    instructions: string;
};

type SummaryData = {
    doctor_id: number | "";
    department_id: number | "";
    ward_bed: string;
    admission_date: string;
    discharge_date: string;
    admission_diagnosis: string;
    final_diagnosis: string;
    presenting_complaints: string;
    hospital_course: string;
    procedures: string;
    investigations: string;
    condition_at_discharge: string;
    discharge_medications: Medication[];
    follow_up_instructions: string;
    follow_up_date: string;
    finalize: boolean;
};

type Option = { id: number; name: string };

type Props = {
    hospital: { id: number; hospital_name: string };
    hospitalQuery: Record<string, string | number>;
    patient: {
        uuid: string;
        name: string;
        patient_number: string;
        age: string | null;
        gender: string | null;
    };
    summary:
        (Partial<Record<keyof SummaryData, unknown>> & { uuid: string }) | null;
    doctors: Option[];
    departments: Option[];
    conditions: { value: string; label: string }[];
};

const emptyMedication = (): Medication => ({
    name: "",
    dose: "",
    frequency: "",
    duration: "",
    instructions: "",
});

const today = () => new Date().toISOString().slice(0, 10);

const text = (value: unknown) => (typeof value === "string" ? value : "");

export default function DischargeForm({
    hospital,
    hospitalQuery,
    patient,
    summary,
    doctors,
    departments,
    conditions,
}: Props) {
    const form = useForm<SummaryData>({
        doctor_id: (summary?.doctor_id as number | null) ?? "",
        department_id: (summary?.department_id as number | null) ?? "",
        ward_bed: text(summary?.ward_bed),
        admission_date: text(summary?.admission_date),
        discharge_date: text(summary?.discharge_date) || today(),
        admission_diagnosis: text(summary?.admission_diagnosis),
        final_diagnosis: text(summary?.final_diagnosis),
        presenting_complaints: text(summary?.presenting_complaints),
        hospital_course: text(summary?.hospital_course),
        procedures: text(summary?.procedures),
        investigations: text(summary?.investigations),
        condition_at_discharge:
            text(summary?.condition_at_discharge) || "improved",
        discharge_medications: (
            summary?.discharge_medications as Medication[] | undefined
        )?.map((medication) => ({
            ...emptyMedication(),
            ...medication,
        })) ?? [emptyMedication()],
        follow_up_instructions: text(summary?.follow_up_instructions),
        follow_up_date: text(summary?.follow_up_date),
        finalize: false,
    });

    const errors = form.errors as Record<string, string | undefined>;

    const backUrl = route("hospital.records.show", {
        patient: patient.uuid,
        ...hospitalQuery,
    });

    const save = (finalize: boolean) => {
        form.transform((data) => ({ ...data, finalize }));

        const options = {
            preserveScroll: true,
            onError: () =>
                window.requestAnimationFrame(() =>
                    document
                        .querySelector("[data-field-error]")
                        ?.scrollIntoView({
                            behavior: "smooth",
                            block: "center",
                        }),
                ),
        };

        if (summary) {
            form.put(
                route("hospital.records.summaries.update", {
                    summary: summary.uuid,
                    ...hospitalQuery,
                }),
                options,
            );
        } else {
            form.post(
                route("hospital.records.summaries.store", {
                    patient: patient.uuid,
                    ...hospitalQuery,
                }),
                options,
            );
        }
    };

    const submit = (event: FormEvent) => {
        event.preventDefault();
        save(false);
    };

    const setMedication = (
        index: number,
        field: keyof Medication,
        value: string,
    ) =>
        form.setData(
            "discharge_medications",
            form.data.discharge_medications.map((medication, row) =>
                row === index ? { ...medication, [field]: value } : medication,
            ),
        );

    return (
        <AppLayout>
            <Head
                title={`${summary ? "Edit" : "New"} discharge summary · ${patient.name}`}
            />

            <form
                onSubmit={submit}
                className="mx-auto w-full max-w-[1100px] space-y-5 p-4 sm:p-6"
            >
                <div>
                    <Link
                        href={backUrl}
                        className="inline-flex items-center gap-1 text-sm text-muted-foreground hover:text-foreground"
                    >
                        <ArrowLeft className="size-4" />
                        Back to {patient.name}
                    </Link>
                    <h1 className="mt-2 text-2xl font-semibold text-foreground">
                        {summary
                            ? "Edit discharge summary"
                            : "New discharge summary"}
                    </h1>
                    <p className="text-sm text-muted-foreground">
                        {[
                            patient.name,
                            patient.patient_number,
                            patient.age,
                            patient.gender,
                            hospital.hospital_name,
                        ]
                            .filter(Boolean)
                            .join(" · ")}
                    </p>
                </div>

                <FlashBanner errorKeys={["summary"]} />

                <Panel title="Admission">
                    <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                        <Field
                            label="Admission date"
                            htmlFor="admission_date"
                            error={errors.admission_date}
                            required
                        >
                            <Input
                                id="admission_date"
                                type="date"
                                max={today()}
                                value={form.data.admission_date}
                                onChange={(event) =>
                                    form.setData(
                                        "admission_date",
                                        event.target.value,
                                    )
                                }
                            />
                        </Field>
                        <Field
                            label="Discharge date"
                            htmlFor="discharge_date"
                            error={errors.discharge_date}
                            required
                        >
                            <Input
                                id="discharge_date"
                                type="date"
                                max={today()}
                                min={form.data.admission_date || undefined}
                                value={form.data.discharge_date}
                                onChange={(event) =>
                                    form.setData(
                                        "discharge_date",
                                        event.target.value,
                                    )
                                }
                            />
                        </Field>
                        <Field
                            label="Ward / bed"
                            htmlFor="ward_bed"
                            error={errors.ward_bed}
                        >
                            <Input
                                id="ward_bed"
                                maxLength={100}
                                value={form.data.ward_bed}
                                onChange={(event) =>
                                    form.setData("ward_bed", event.target.value)
                                }
                                placeholder="e.g. Ward 3, Bed 12"
                            />
                        </Field>
                        <Field
                            label="Attending doctor"
                            htmlFor="doctor_id"
                            error={errors.doctor_id}
                            hint="Needed before finalizing."
                        >
                            <Select
                                id="doctor_id"
                                value={form.data.doctor_id}
                                onChange={(value) =>
                                    form.setData(
                                        "doctor_id",
                                        value === "" ? "" : Number(value),
                                    )
                                }
                                placeholder="Choose a doctor"
                                options={doctors.map((doctor) => ({
                                    value: doctor.id,
                                    label: doctor.name,
                                }))}
                            />
                        </Field>
                        <Field
                            label="Department"
                            htmlFor="department_id"
                            error={errors.department_id}
                        >
                            <Select
                                id="department_id"
                                value={form.data.department_id}
                                onChange={(value) =>
                                    form.setData(
                                        "department_id",
                                        value === "" ? "" : Number(value),
                                    )
                                }
                                placeholder="No department"
                                options={departments.map((department) => ({
                                    value: department.id,
                                    label: department.name,
                                }))}
                            />
                        </Field>
                        <Field
                            label="Condition at discharge"
                            htmlFor="condition_at_discharge"
                            error={errors.condition_at_discharge}
                            required
                        >
                            <Select
                                id="condition_at_discharge"
                                value={form.data.condition_at_discharge}
                                onChange={(value) =>
                                    form.setData(
                                        "condition_at_discharge",
                                        String(value),
                                    )
                                }
                                options={conditions}
                            />
                        </Field>
                    </div>
                </Panel>

                <Panel title="Clinical details" bodyClassName="space-y-4">
                    <LongText
                        form={form}
                        name="presenting_complaints"
                        label="Presenting complaints"
                        error={errors.presenting_complaints}
                        rows={2}
                        max={5000}
                    />
                    <div className="grid gap-4 md:grid-cols-2">
                        <LongText
                            form={form}
                            name="admission_diagnosis"
                            label="Admission diagnosis"
                            error={errors.admission_diagnosis}
                            rows={2}
                            max={2000}
                        />
                        <LongText
                            form={form}
                            name="final_diagnosis"
                            label="Final diagnosis"
                            error={errors.final_diagnosis}
                            rows={2}
                            max={2000}
                            required
                        />
                    </div>
                    <LongText
                        form={form}
                        name="hospital_course"
                        label="Course in hospital and treatment"
                        error={errors.hospital_course}
                        rows={5}
                        max={10000}
                        required
                    />
                    <div className="grid gap-4 md:grid-cols-2">
                        <LongText
                            form={form}
                            name="procedures"
                            label="Procedures performed"
                            error={errors.procedures}
                            rows={3}
                            max={5000}
                        />
                        <LongText
                            form={form}
                            name="investigations"
                            label="Key investigations and results"
                            error={errors.investigations}
                            rows={3}
                            max={5000}
                        />
                    </div>
                </Panel>

                <Panel
                    title="Medicines on discharge"
                    actions={
                        <Button
                            type="button"
                            size="sm"
                            variant="outline"
                            disabled={
                                form.data.discharge_medications.length >= 30
                            }
                            onClick={() =>
                                form.setData("discharge_medications", [
                                    ...form.data.discharge_medications,
                                    emptyMedication(),
                                ])
                            }
                        >
                            <Plus />
                            Add medicine
                        </Button>
                    }
                    bodyClassName="space-y-3"
                >
                    {errors.discharge_medications && (
                        <p
                            data-field-error
                            className="text-xs text-red-700 dark:text-red-300"
                        >
                            {errors.discharge_medications}
                        </p>
                    )}
                    {form.data.discharge_medications.length === 0 && (
                        <p className="text-sm text-muted-foreground">
                            No medicines on discharge.
                        </p>
                    )}
                    {form.data.discharge_medications.map(
                        (medication, index) => (
                            <div
                                key={index}
                                className="grid gap-2 rounded-lg border border-border p-3 sm:grid-cols-2 lg:grid-cols-[2fr_1fr_1fr_1fr_2fr_auto]"
                            >
                                {(
                                    [
                                        [
                                            "name",
                                            "Medicine",
                                            "e.g. Amoxicillin 500 mg",
                                            150,
                                        ],
                                        ["dose", "Dose", "1 tablet", 100],
                                        [
                                            "frequency",
                                            "How often",
                                            "3 times daily",
                                            100,
                                        ],
                                        [
                                            "duration",
                                            "For how long",
                                            "5 days",
                                            100,
                                        ],
                                        [
                                            "instructions",
                                            "Instructions",
                                            "After meals",
                                            255,
                                        ],
                                    ] as const
                                ).map(([field, label, placeholder, max]) => (
                                    <div key={field} className="space-y-1">
                                        <Label
                                            htmlFor={`med-${index}-${field}`}
                                            className="text-xs text-muted-foreground"
                                        >
                                            {label}
                                        </Label>
                                        <Input
                                            id={`med-${index}-${field}`}
                                            value={medication[field]}
                                            maxLength={max}
                                            placeholder={placeholder}
                                            onChange={(event) =>
                                                setMedication(
                                                    index,
                                                    field,
                                                    event.target.value,
                                                )
                                            }
                                        />
                                        {errors[
                                            `discharge_medications.${index}.${field}`
                                        ] && (
                                            <p
                                                data-field-error
                                                className="text-xs text-red-700 dark:text-red-300"
                                            >
                                                {
                                                    errors[
                                                        `discharge_medications.${index}.${field}`
                                                    ]
                                                }
                                            </p>
                                        )}
                                    </div>
                                ))}
                                <div className="flex items-end">
                                    <Button
                                        type="button"
                                        size="sm"
                                        variant="ghost"
                                        aria-label={`Remove medicine ${index + 1}`}
                                        title="Remove medicine"
                                        onClick={() =>
                                            form.setData(
                                                "discharge_medications",
                                                form.data.discharge_medications.filter(
                                                    (_, row) => row !== index,
                                                ),
                                            )
                                        }
                                    >
                                        <Trash2 />
                                    </Button>
                                </div>
                            </div>
                        ),
                    )}
                    <p className="text-xs text-muted-foreground">
                        Rows without a medicine name are left out.
                    </p>
                </Panel>

                <Panel
                    title="Follow-up"
                    bodyClassName="grid gap-4 md:grid-cols-[minmax(0,1fr)_220px]"
                >
                    <LongText
                        form={form}
                        name="follow_up_instructions"
                        label="Advice and follow-up instructions"
                        error={errors.follow_up_instructions}
                        rows={3}
                        max={5000}
                    />
                    <Field
                        label="Next visit"
                        htmlFor="follow_up_date"
                        error={errors.follow_up_date}
                    >
                        <Input
                            id="follow_up_date"
                            type="date"
                            min={form.data.discharge_date || undefined}
                            value={form.data.follow_up_date}
                            onChange={(event) =>
                                form.setData(
                                    "follow_up_date",
                                    event.target.value,
                                )
                            }
                        />
                    </Field>
                </Panel>

                <div className="flex flex-col-reverse gap-2 border-t border-border pt-4 sm:flex-row sm:items-center sm:justify-end">
                    <p className="text-xs text-muted-foreground sm:mr-auto">
                        A finalized summary is locked and can no longer be
                        edited or deleted.
                    </p>
                    <Button asChild variant="outline">
                        <Link href={backUrl}>Cancel</Link>
                    </Button>
                    <Button
                        type="submit"
                        variant="outline"
                        disabled={form.processing}
                    >
                        <Save />
                        Save draft
                    </Button>
                    <Button
                        type="button"
                        disabled={form.processing}
                        onClick={() => save(true)}
                        className="bg-[var(--btn-base-color)] hover:bg-[var(--btn-base-hover-color)]"
                    >
                        <Lock />
                        Save and finalize
                    </Button>
                </div>
            </form>
        </AppLayout>
    );
}

function Field({
    label,
    htmlFor,
    error,
    hint,
    required,
    children,
}: {
    label: string;
    htmlFor: string;
    error?: string;
    hint?: string;
    required?: boolean;
    children: ReactNode;
}) {
    return (
        <div className="space-y-1.5">
            <Label htmlFor={htmlFor} className="text-muted-foreground">
                {label}
                {required && (
                    <span className="text-red-700 dark:text-red-300"> *</span>
                )}
            </Label>
            {children}
            {hint && !error && (
                <p className="text-xs text-muted-foreground">{hint}</p>
            )}
            {error && (
                <p
                    data-field-error
                    className="text-xs text-red-700 dark:text-red-300"
                >
                    {error}
                </p>
            )}
        </div>
    );
}

function Select({
    id,
    value,
    onChange,
    options,
    placeholder,
}: {
    id: string;
    value: string | number;
    onChange: (value: string | number) => void;
    options: { value: string | number; label: string }[];
    placeholder?: string;
}) {
    return (
        <select
            id={id}
            value={value}
            onChange={(event) => onChange(event.target.value)}
            className="h-9 w-full rounded-md border border-input bg-background px-3 text-sm text-foreground shadow-xs"
        >
            {placeholder !== undefined && (
                <option value="">{placeholder}</option>
            )}
            {options.map((option) => (
                <option key={option.value} value={option.value}>
                    {option.label}
                </option>
            ))}
        </select>
    );
}

type TextField =
    | "presenting_complaints"
    | "admission_diagnosis"
    | "final_diagnosis"
    | "hospital_course"
    | "procedures"
    | "investigations"
    | "follow_up_instructions";

function LongText({
    form,
    name,
    label,
    error,
    rows,
    max,
    required,
}: {
    form: ReturnType<typeof useForm<SummaryData>>;
    name: TextField;
    label: string;
    error?: string;
    rows: number;
    max: number;
    required?: boolean;
}) {
    return (
        <Field label={label} htmlFor={name} error={error} required={required}>
            <Textarea
                id={name}
                rows={rows}
                maxLength={max}
                value={form.data[name]}
                onChange={(event) => form.setData(name, event.target.value)}
            />
        </Field>
    );
}
