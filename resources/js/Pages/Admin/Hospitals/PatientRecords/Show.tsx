import Panel from "@/Components/dashboard/Panel";
import FlashBanner from "@/Components/hospital/FlashBanner";
import MedicalHistoryPanel, {
    AllergyAlert,
    type HistoryOptions,
    type MedicalHistory,
} from "@/Components/hospital/MedicalHistoryPanel";
import {
    AlertDialog,
    AlertDialogAction,
    AlertDialogCancel,
    AlertDialogContent,
    AlertDialogDescription,
    AlertDialogFooter,
    AlertDialogHeader,
    AlertDialogTitle,
} from "@/Components/ui/alert-dialog";
import { Badge } from "@/Components/ui/badge";
import { Button } from "@/Components/ui/button";
import { Input } from "@/Components/ui/input";
import { Label } from "@/Components/ui/label";
import { Tabs, TabsContent, TabsList, TabsTrigger } from "@/Components/ui/tabs";
import { Textarea } from "@/Components/ui/textarea";
import { MedicineList } from "@/Components/hospital/medicine-list";
import AppLayout from "@/Layouts/app-layout";
import { Head, Link, router, useForm } from "@inertiajs/react";
import {
    ArrowLeft,
    Download,
    Eye,
    FilePlus2,
    Pencil,
    Printer,
    Trash2,
    Upload,
} from "lucide-react";
import {
    type FormEvent,
    type ReactNode,
    useMemo,
    useRef,
    useState,
} from "react";

type Patient = {
    uuid: string;
    name: string;
    patient_number: string;
    phone: string | null;
    email: string | null;
    gender: string | null;
    age: string | null;
    blood_group: string | null;
    address: string | null;
    emergency: string | null;
};

type DocumentRow = {
    id: number;
    category: string;
    category_label: string;
    title: string;
    document_date: string | null;
    notes: string | null;
    original_name: string;
    mime_type: string;
    file_size: number;
    viewable: boolean;
    uploaded_by: string | null;
    uploaded_at: string | null;
};

type SummaryRow = {
    uuid: string;
    admission_date: string;
    discharge_date: string;
    length_of_stay: number;
    final_diagnosis: string;
    doctor: string | null;
    department: string | null;
    condition: string;
    status: "draft" | "finalized";
};

type PrescriptionRow = {
    uuid: string;
    number: string | null;
    date: string | null;
    doctor: string | null;
    diagnosis: string | null;
    medicines: { name: string; how: string }[];
};

type TransfusionRow = {
    id: number;
    number: string;
    issued_at: string;
    bag: string | null;
    group: string | null;
    component: string | null;
    volume: number | null;
    physician: string | null;
    indication: string | null;
    completed: boolean;
    reaction: string | null;
};

type Props = {
    hospital: { id: number; hospital_name: string };
    hospitalQuery: Record<string, string | number>;
    patient: Patient;
    documents: DocumentRow[];
    canManage: boolean;
    summaries: SummaryRow[];
    prescriptions: PrescriptionRow[];
    transfusions: TransfusionRow[];
    categories: { value: string; label: string }[];
    maxUploadMb: number;
    history: MedicalHistory;
    historyOptions: HistoryOptions;
};

const formatDate = (value: string | null) =>
    value
        ? new Date(`${value}T00:00:00`).toLocaleDateString(undefined, {
              day: "numeric",
              month: "short",
              year: "numeric",
          })
        : "—";

const formatSize = (bytes: number) =>
    bytes >= 1024 * 1024
        ? `${(bytes / 1024 / 1024).toFixed(1)} MB`
        : `${Math.max(1, Math.round(bytes / 1024))} KB`;

export default function PatientRecordShow({
    hospital,
    hospitalQuery,
    patient,
    documents,
    summaries,
    prescriptions,
    transfusions,
    categories,
    maxUploadMb,
    history,
    historyOptions,
    canManage,
}: Props) {
    const [pendingDelete, setPendingDelete] = useState<
        | { kind: "document"; id: number; label: string }
        | { kind: "summary"; uuid: string; label: string }
        | null
    >(null);

    const adminQuery: Record<string, string | number> =
        hospitalQuery.hospital_id
            ? { hospital_id: hospitalQuery.hospital_id }
            : {};

    const confirmDelete = () => {
        if (!pendingDelete) {
            return;
        }

        const url =
            pendingDelete.kind === "document"
                ? route("hospital.records.documents.destroy", {
                      document: pendingDelete.id,
                      ...adminQuery,
                  })
                : route("hospital.records.summaries.destroy", {
                      summary: pendingDelete.uuid,
                      ...adminQuery,
                  });

        router.delete(url, {
            preserveScroll: true,
            onFinish: () => setPendingDelete(null),
        });
    };

    return (
        <AppLayout>
            <Head title={`${patient.name} · Patient Records`} />

            <section className="mx-auto w-full max-w-[1400px] space-y-5 p-4 sm:p-6">
                <div>
                    <Link
                        href={route("hospital.records.index", adminQuery)}
                        className="inline-flex items-center gap-1 text-sm text-muted-foreground hover:text-foreground"
                    >
                        <ArrowLeft className="size-4" />
                        All patients
                    </Link>
                </div>

                <Panel>
                    <div className="flex flex-col gap-4">
                        <div>
                            <h1 className="text-2xl font-semibold text-foreground">
                                {patient.name}
                            </h1>
                            <p className="text-sm text-muted-foreground">
                                {patient.patient_number} ·{" "}
                                {hospital.hospital_name}
                            </p>
                        </div>
                        <dl className="grid grid-cols-2 gap-x-8 gap-y-3 text-sm sm:grid-cols-3 xl:grid-cols-6">
                            <Fact label="Age" value={patient.age} />
                            <Fact label="Sex" value={patient.gender} />
                            <Fact
                                label="Blood group"
                                value={patient.blood_group}
                            />
                            <Fact label="Phone" value={patient.phone} />
                            <Fact label="Address" value={patient.address} />
                            <Fact
                                label="Emergency contact"
                                value={patient.emergency}
                            />
                        </dl>
                        <AllergyAlert allergies={history.allergies} />
                    </div>
                </Panel>

                <FlashBanner errorKeys={["summary"]} />

                <MedicalHistoryPanel
                    history={history}
                    options={historyOptions}
                    patientUuid={patient.uuid}
                    hospitalQuery={hospitalQuery}
                    canRemove={canManage}
                />

                <Tabs defaultValue="documents" className="space-y-4">
                    <TabsList>
                        <TabsTrigger value="documents">
                            Documents ({documents.length})
                        </TabsTrigger>
                        <TabsTrigger value="summaries">
                            Discharge summaries ({summaries.length})
                        </TabsTrigger>
                        <TabsTrigger value="prescriptions">
                            Prescriptions ({prescriptions.length})
                        </TabsTrigger>
                        <TabsTrigger value="transfusions">
                            Blood given ({transfusions.length})
                        </TabsTrigger>
                    </TabsList>

                    <TabsContent value="documents">
                        <div className="grid gap-5 xl:grid-cols-[360px_minmax(0,1fr)]">
                            <UploadPanel
                                patient={patient}
                                hospitalQuery={hospitalQuery}
                                categories={categories}
                                maxUploadMb={maxUploadMb}
                            />
                            <DocumentsPanel
                                documents={documents}
                                categories={categories}
                                adminQuery={adminQuery}
                                canRemove={canManage}
                                onDelete={(document) =>
                                    setPendingDelete({
                                        kind: "document",
                                        id: document.id,
                                        label: document.title,
                                    })
                                }
                            />
                        </div>
                    </TabsContent>

                    <TabsContent value="summaries">
                        <Panel
                            title="Discharge summaries"
                            actions={
                                canManage && (
                                    <Button
                                        asChild
                                        size="sm"
                                        className="bg-[var(--btn-base-color)] hover:bg-[var(--btn-base-hover-color)]"
                                    >
                                        <Link
                                            href={route(
                                                "hospital.records.summaries.create",
                                                {
                                                    patient: patient.uuid,
                                                    ...hospitalQuery,
                                                },
                                            )}
                                        >
                                            <FilePlus2 />
                                            New summary
                                        </Link>
                                    </Button>
                                )
                            }
                            bodyClassName="p-0"
                        >
                            {summaries.length === 0 ? (
                                <p className="px-5 py-8 text-center text-sm text-muted-foreground">
                                    No discharge summaries yet.
                                </p>
                            ) : (
                                <ul className="divide-y divide-border">
                                    {summaries.map((summary) => (
                                        <li
                                            key={summary.uuid}
                                            className="flex flex-col gap-3 px-5 py-4 md:flex-row md:items-center"
                                        >
                                            <div className="min-w-0 flex-1">
                                                <div className="flex flex-wrap items-center gap-2">
                                                    <p className="font-medium text-foreground">
                                                        {
                                                            summary.final_diagnosis
                                                        }
                                                    </p>
                                                    <StatusBadge
                                                        status={summary.status}
                                                    />
                                                </div>
                                                <p className="text-xs text-muted-foreground">
                                                    {[
                                                        `${formatDate(summary.admission_date)} – ${formatDate(summary.discharge_date)}`,
                                                        `${summary.length_of_stay} ${summary.length_of_stay === 1 ? "day" : "days"}`,
                                                        summary.doctor,
                                                        summary.department,
                                                        summary.condition,
                                                    ]
                                                        .filter(Boolean)
                                                        .join(" · ")}
                                                </p>
                                            </div>
                                            <div className="flex flex-wrap gap-2">
                                                {canManage &&
                                                    summary.status ===
                                                        "draft" && (
                                                        <>
                                                            <Button
                                                                asChild
                                                                size="sm"
                                                                variant="outline"
                                                            >
                                                                <Link
                                                                    href={route(
                                                                        "hospital.records.summaries.edit",
                                                                        {
                                                                            summary:
                                                                                summary.uuid,
                                                                            ...hospitalQuery,
                                                                        },
                                                                    )}
                                                                >
                                                                    <Pencil />
                                                                    Edit
                                                                </Link>
                                                            </Button>
                                                            <Button
                                                                size="sm"
                                                                variant="outline"
                                                                aria-label="Delete draft"
                                                                title="Delete draft"
                                                                onClick={() =>
                                                                    setPendingDelete(
                                                                        {
                                                                            kind: "summary",
                                                                            uuid: summary.uuid,
                                                                            label: `the draft summary for ${summary.final_diagnosis}`,
                                                                        },
                                                                    )
                                                                }
                                                            >
                                                                <Trash2 />
                                                            </Button>
                                                        </>
                                                    )}
                                                <Button
                                                    asChild
                                                    size="sm"
                                                    variant="outline"
                                                >
                                                    <a
                                                        href={route(
                                                            "hospital.records.summaries.pdf",
                                                            {
                                                                summary:
                                                                    summary.uuid,
                                                                ...adminQuery,
                                                            },
                                                        )}
                                                        target="_blank"
                                                        rel="noreferrer"
                                                    >
                                                        <Printer />
                                                        PDF
                                                    </a>
                                                </Button>
                                            </div>
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </Panel>
                    </TabsContent>

                    <TabsContent value="prescriptions">
                        <Panel
                            title="Prescriptions written at this hospital"
                            bodyClassName="p-0"
                        >
                            {prescriptions.length === 0 ? (
                                <p className="px-5 py-8 text-center text-sm text-muted-foreground">
                                    No prescriptions from this hospital's
                                    doctors yet.
                                </p>
                            ) : (
                                <ul className="divide-y divide-border">
                                    {prescriptions.map((prescription) => (
                                        <li
                                            key={prescription.uuid}
                                            className="flex items-center gap-3 px-5 py-3"
                                        >
                                            <div className="min-w-0 flex-1">
                                                <p className="truncate font-medium text-foreground">
                                                    {prescription.diagnosis ??
                                                        "Prescription"}
                                                </p>
                                                <p className="text-xs text-muted-foreground">
                                                    {[
                                                        formatDate(
                                                            prescription.date,
                                                        ),
                                                        prescription.doctor,
                                                        prescription.number,
                                                    ]
                                                        .filter(Boolean)
                                                        .join(" · ")}
                                                </p>
                                                <MedicineList
                                                    medicines={
                                                        prescription.medicines
                                                    }
                                                />
                                            </div>
                                            <Button
                                                asChild
                                                size="sm"
                                                variant="outline"
                                            >
                                                <a
                                                    href={route(
                                                        "hospital.records.prescriptions.show",
                                                        {
                                                            patient:
                                                                patient.uuid,
                                                            prescription:
                                                                prescription.uuid,
                                                            ...hospitalQuery,
                                                        },
                                                    )}
                                                    target="_blank"
                                                    rel="noreferrer"
                                                >
                                                    <Eye />
                                                    View
                                                </a>
                                            </Button>
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </Panel>
                    </TabsContent>

                    <TabsContent value="transfusions">
                        <Panel
                            title="Blood given at this hospital"
                            bodyClassName="p-0"
                        >
                            {transfusions.length === 0 ? (
                                <p className="px-5 py-8 text-center text-sm text-muted-foreground">
                                    No blood has been issued to this patient
                                    here.
                                </p>
                            ) : (
                                <ul className="divide-y divide-border">
                                    {transfusions.map((issue) => (
                                        <li
                                            key={issue.id}
                                            className="px-5 py-3 text-sm text-muted-foreground"
                                        >
                                            <p className="font-medium text-foreground">
                                                {[
                                                    issue.group,
                                                    issue.component,
                                                    issue.volume &&
                                                        `${issue.volume} ml`,
                                                ]
                                                    .filter(Boolean)
                                                    .join(" · ")}
                                            </p>
                                            <p>
                                                {[
                                                    formatDate(issue.issued_at),
                                                    issue.physician &&
                                                        `Attending: ${issue.physician}`,
                                                    issue.bag &&
                                                        `Bag ${issue.bag}`,
                                                    issue.number,
                                                    issue.completed
                                                        ? "Transfusion completed"
                                                        : "Not marked as completed",
                                                ]
                                                    .filter(Boolean)
                                                    .join(" · ")}
                                            </p>
                                            {issue.indication && (
                                                <p>{issue.indication}</p>
                                            )}
                                            {issue.reaction && (
                                                <p className="font-medium text-rose-700 dark:text-rose-300">
                                                    Reaction: {issue.reaction}
                                                </p>
                                            )}
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </Panel>
                    </TabsContent>
                </Tabs>
            </section>

            <AlertDialog
                open={pendingDelete !== null}
                onOpenChange={(open) => {
                    if (!open) {
                        setPendingDelete(null);
                    }
                }}
            >
                <AlertDialogContent>
                    <AlertDialogHeader>
                        <AlertDialogTitle>
                            {pendingDelete?.kind === "summary"
                                ? "Delete draft summary?"
                                : "Remove document?"}
                        </AlertDialogTitle>
                        <AlertDialogDescription>
                            {pendingDelete?.kind === "summary"
                                ? `Delete ${pendingDelete.label}? Finalized summaries are never deleted.`
                                : `Remove "${pendingDelete?.label}" from this patient's record?`}
                        </AlertDialogDescription>
                    </AlertDialogHeader>
                    <AlertDialogFooter>
                        <AlertDialogCancel>Cancel</AlertDialogCancel>
                        <AlertDialogAction
                            className="bg-destructive text-white hover:bg-destructive/90"
                            onClick={confirmDelete}
                        >
                            {pendingDelete?.kind === "summary"
                                ? "Delete draft"
                                : "Remove"}
                        </AlertDialogAction>
                    </AlertDialogFooter>
                </AlertDialogContent>
            </AlertDialog>
        </AppLayout>
    );
}

function Fact({ label, value }: { label: string; value: string | null }) {
    return (
        <div className="min-w-0">
            <dt className="text-xs text-muted-foreground">{label}</dt>
            <dd className="truncate text-foreground" title={value ?? undefined}>
                {value ?? "—"}
            </dd>
        </div>
    );
}

function StatusBadge({ status }: { status: "draft" | "finalized" }) {
    return status === "finalized" ? (
        <Badge className="bg-emerald-700 text-white">Finalized</Badge>
    ) : (
        <Badge
            variant="outline"
            className="border-amber-600 text-amber-800 dark:border-amber-400 dark:text-amber-200"
        >
            Draft
        </Badge>
    );
}

function UploadPanel({
    patient,
    hospitalQuery,
    categories,
    maxUploadMb,
}: {
    patient: Patient;
    hospitalQuery: Record<string, string | number>;
    categories: { value: string; label: string }[];
    maxUploadMb: number;
}) {
    const fileInput = useRef<HTMLInputElement>(null);
    const form = useForm<{
        category: string;
        title: string;
        document_date: string;
        notes: string;
        file: File | null;
    }>({
        category: categories[0]?.value ?? "",
        title: "",
        document_date: "",
        notes: "",
        file: null,
    });

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post(
            route("hospital.records.documents.store", {
                patient: patient.uuid,
                ...hospitalQuery,
            }),
            {
                forceFormData: true,
                preserveScroll: true,
                onSuccess: () => {
                    form.reset("title", "document_date", "notes", "file");
                    if (fileInput.current) {
                        fileInput.current.value = "";
                    }
                },
            },
        );
    };

    return (
        <Panel title="Upload a document">
            <form onSubmit={submit} className="space-y-3">
                <Field
                    label="Type"
                    htmlFor="doc-category"
                    error={form.errors.category}
                >
                    <select
                        id="doc-category"
                        value={form.data.category}
                        onChange={(event) =>
                            form.setData("category", event.target.value)
                        }
                        className="h-9 w-full rounded-md border border-input bg-background px-3 text-sm text-foreground shadow-xs"
                    >
                        {categories.map((category) => (
                            <option key={category.value} value={category.value}>
                                {category.label}
                            </option>
                        ))}
                    </select>
                </Field>
                <Field
                    label="Title"
                    htmlFor="doc-title"
                    error={form.errors.title}
                >
                    <Input
                        id="doc-title"
                        value={form.data.title}
                        maxLength={150}
                        onChange={(event) =>
                            form.setData("title", event.target.value)
                        }
                        placeholder="e.g. CBC, Chest X-ray"
                    />
                </Field>
                <Field
                    label="Report date"
                    htmlFor="doc-date"
                    error={form.errors.document_date}
                >
                    <Input
                        id="doc-date"
                        type="date"
                        value={form.data.document_date}
                        max={new Date().toISOString().slice(0, 10)}
                        onChange={(event) =>
                            form.setData("document_date", event.target.value)
                        }
                    />
                </Field>
                <Field
                    label="Notes (optional)"
                    htmlFor="doc-notes"
                    error={form.errors.notes}
                >
                    <Textarea
                        id="doc-notes"
                        rows={2}
                        maxLength={1000}
                        value={form.data.notes}
                        onChange={(event) =>
                            form.setData("notes", event.target.value)
                        }
                    />
                </Field>
                <Field label="File" htmlFor="doc-file" error={form.errors.file}>
                    <Input
                        id="doc-file"
                        ref={fileInput}
                        type="file"
                        accept="application/pdf,image/jpeg,image/png,image/webp"
                        onChange={(event) =>
                            form.setData(
                                "file",
                                event.target.files?.[0] ?? null,
                            )
                        }
                    />
                    <p className="text-xs text-muted-foreground">
                        PDF, JPG, PNG or WebP, up to {maxUploadMb} MB. Stored
                        privately.
                    </p>
                </Field>
                {form.progress && (
                    <progress
                        value={form.progress.percentage}
                        max="100"
                        className="w-full"
                    />
                )}
                <Button
                    type="submit"
                    disabled={form.processing || !form.data.file}
                    className="w-full bg-[var(--btn-base-color)] hover:bg-[var(--btn-base-hover-color)]"
                >
                    <Upload />
                    {form.processing ? "Uploading…" : "Upload"}
                </Button>
            </form>
        </Panel>
    );
}

function DocumentsPanel({
    documents,
    categories,
    adminQuery,
    canRemove,
    onDelete,
}: {
    documents: DocumentRow[];
    categories: { value: string; label: string }[];
    adminQuery: Record<string, string | number>;
    canRemove: boolean;
    onDelete: (document: DocumentRow) => void;
}) {
    const [category, setCategory] = useState("all");
    const visible = useMemo(
        () =>
            category === "all"
                ? documents
                : documents.filter(
                      (document) => document.category === category,
                  ),
        [category, documents],
    );

    return (
        <Panel
            title="Documents"
            actions={
                <select
                    aria-label="Filter by type"
                    value={category}
                    onChange={(event) => setCategory(event.target.value)}
                    className="h-8 rounded-md border border-input bg-background px-2 text-sm text-foreground shadow-xs"
                >
                    <option value="all">All types</option>
                    {categories.map((item) => (
                        <option key={item.value} value={item.value}>
                            {item.label}
                        </option>
                    ))}
                </select>
            }
            bodyClassName="p-0"
        >
            {visible.length === 0 ? (
                <p className="px-5 py-8 text-center text-sm text-muted-foreground">
                    {documents.length === 0
                        ? "No documents uploaded yet."
                        : "No documents of this type."}
                </p>
            ) : (
                <ul className="divide-y divide-border">
                    {visible.map((document) => {
                        const fileUrl = route(
                            "hospital.records.documents.file",
                            {
                                document: document.id,
                                ...adminQuery,
                            },
                        );

                        return (
                            <li
                                key={document.id}
                                className="flex flex-col gap-3 px-5 py-4 sm:flex-row sm:items-center"
                            >
                                <div className="min-w-0 flex-1">
                                    <div className="flex flex-wrap items-center gap-2">
                                        <p className="font-medium text-foreground">
                                            {document.title}
                                        </p>
                                        <Badge variant="secondary">
                                            {document.category_label}
                                        </Badge>
                                    </div>
                                    <p className="truncate text-xs text-muted-foreground">
                                        {[
                                            document.document_date
                                                ? `Report date ${formatDate(document.document_date)}`
                                                : null,
                                            formatSize(document.file_size),
                                            document.uploaded_by
                                                ? `uploaded by ${document.uploaded_by}`
                                                : null,
                                            document.uploaded_at
                                                ? formatDate(
                                                      document.uploaded_at,
                                                  )
                                                : null,
                                        ]
                                            .filter(Boolean)
                                            .join(" · ")}
                                    </p>
                                    {document.notes && (
                                        <p className="mt-1 text-sm text-foreground">
                                            {document.notes}
                                        </p>
                                    )}
                                </div>
                                <div className="flex gap-2">
                                    {document.viewable && (
                                        <Button
                                            asChild
                                            size="sm"
                                            variant="outline"
                                        >
                                            <a
                                                href={fileUrl}
                                                target="_blank"
                                                rel="noreferrer"
                                            >
                                                <Eye />
                                                View
                                            </a>
                                        </Button>
                                    )}
                                    <Button
                                        asChild
                                        size="sm"
                                        variant="outline"
                                        aria-label={`Download ${document.title}`}
                                        title="Download"
                                    >
                                        <a
                                            href={`${fileUrl}${fileUrl.includes("?") ? "&" : "?"}download=1`}
                                        >
                                            <Download />
                                        </a>
                                    </Button>
                                    {canRemove && (
                                        <Button
                                            size="sm"
                                            variant="outline"
                                            aria-label={`Remove ${document.title}`}
                                            title="Remove"
                                            onClick={() => onDelete(document)}
                                        >
                                            <Trash2 />
                                        </Button>
                                    )}
                                </div>
                            </li>
                        );
                    })}
                </ul>
            )}
        </Panel>
    );
}

function Field({
    label,
    htmlFor,
    error,
    children,
}: {
    label: string;
    htmlFor: string;
    error?: string;
    children: ReactNode;
}) {
    return (
        <div className="space-y-1.5">
            <Label htmlFor={htmlFor} className="text-muted-foreground">
                {label}
            </Label>
            {children}
            {error && (
                <p className="text-xs text-red-700 dark:text-red-300">
                    {error}
                </p>
            )}
        </div>
    );
}
