import Panel from "@/Components/dashboard/Panel";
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
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from "@/Components/ui/dialog";
import { Input } from "@/Components/ui/input";
import { Label } from "@/Components/ui/label";
import { Textarea } from "@/Components/ui/textarea";
import { cn } from "@/lib/utils";
import { router, useForm } from "@inertiajs/react";
import { Pencil, Plus, Trash2, TriangleAlert } from "lucide-react";
import { type FormEvent, type ReactNode, useState } from "react";

export type HistoryEntry = {
    id: number;
    category: string;
    title: string;
    status: "active" | "controlled" | "resolved";
    statusLabel: string;
    severity: "mild" | "moderate" | "severe" | null;
    severityLabel: string | null;
    sinceYear: number | null;
    notes: string | null;
    recordedAt: string;
    recordedBy: string | null;
    updatedOn: string | null;
    canEdit: boolean;
};

export type MedicalHistory = {
    sections: { category: string; label: string; entries: HistoryEntry[] }[];
    allergies: HistoryEntry[];
    total: number;
};

type Option = { value: string; label: string };

export type HistoryOptions = {
    categories: Option[];
    statuses: Option[];
    severities: Option[];
};

/** Placeholder text per section, so staff know what belongs where. */
const titleHints: Record<string, string> = {
    chronic_condition: "e.g. Type 2 diabetes, Hypertension, Asthma",
    allergy: "e.g. Penicillin, Peanuts, Latex",
    surgery: "e.g. Appendectomy, C-section, CABG",
    family_history: "e.g. Father — heart disease",
    lifestyle: "e.g. Smoker (10/day), Alcohol, Sedentary",
};

const statusClasses: Record<HistoryEntry["status"], string> = {
    active: "border-rose-300 text-rose-800 dark:border-rose-700 dark:text-rose-200",
    controlled:
        "border-emerald-300 text-emerald-800 dark:border-emerald-700 dark:text-emerald-200",
    resolved:
        "border-neutral-300 text-neutral-600 dark:border-neutral-600 dark:text-neutral-300",
};

/**
 * Red banner listing the patient's current allergies, shown at the top of the record.
 */
export function AllergyAlert({ allergies }: { allergies: HistoryEntry[] }) {
    if (allergies.length === 0) {
        return null;
    }

    return (
        <div
            role="alert"
            className="flex items-start gap-2 rounded-lg border border-red-300 bg-red-50 px-4 py-3 text-sm text-red-900 dark:border-red-800 dark:bg-red-950/60 dark:text-red-100"
        >
            <TriangleAlert
                className="mt-0.5 size-4 shrink-0"
                aria-hidden="true"
            />
            <p>
                <span className="font-semibold">Allergies: </span>
                {allergies
                    .map((allergy) =>
                        allergy.severityLabel
                            ? `${allergy.title} (${allergy.severityLabel.toLowerCase()})`
                            : allergy.title,
                    )
                    .join(", ")}
            </p>
        </div>
    );
}

/**
 * The patient's long-term history by section, with add, edit and remove for
 * the entries this hospital recorded.
 */
export default function MedicalHistoryPanel({
    history,
    options,
    patientUuid,
    hospitalQuery,
    canRemove = true,
}: {
    history: MedicalHistory;
    options: HistoryOptions;
    patientUuid: string;
    hospitalQuery: Record<string, string | number>;
    canRemove?: boolean;
}) {
    const [editing, setEditing] = useState<{
        category: string;
        entry: HistoryEntry | null;
    } | null>(null);
    const [removing, setRemoving] = useState<HistoryEntry | null>(null);

    const adminQuery: Record<string, string | number> =
        hospitalQuery.hospital_id
            ? { hospital_id: hospitalQuery.hospital_id }
            : {};

    const remove = () => {
        if (!removing) {
            return;
        }

        router.delete(
            route("hospital.records.history.destroy", {
                entry: removing.id,
                ...adminQuery,
            }),
            { preserveScroll: true, onFinish: () => setRemoving(null) },
        );
    };

    return (
        <Panel
            title="Medical history"
            actions={
                <Button
                    size="sm"
                    onClick={() =>
                        setEditing({
                            category: "chronic_condition",
                            entry: null,
                        })
                    }
                    className="bg-[var(--btn-base-color)] hover:bg-[var(--btn-base-hover-color)]"
                >
                    <Plus />
                    Add
                </Button>
            }
        >
            {history.total === 0 && (
                <p className="mb-4 text-sm text-muted-foreground">
                    No long-term history recorded yet. Add chronic conditions,
                    allergies, past surgeries, family history and habits so
                    every doctor sees them.
                </p>
            )}

            <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                {history.sections.map((section) => (
                    <section
                        key={section.category}
                        aria-label={section.label}
                        className="rounded-lg border border-border p-3"
                    >
                        <div className="mb-2 flex items-center justify-between gap-2">
                            <h3 className="text-sm font-semibold text-foreground">
                                {section.label}
                            </h3>
                            <Button
                                size="sm"
                                variant="ghost"
                                className="h-7 px-2 text-xs"
                                aria-label={`Add ${section.label.toLowerCase()}`}
                                onClick={() =>
                                    setEditing({
                                        category: section.category,
                                        entry: null,
                                    })
                                }
                            >
                                <Plus />
                                Add
                            </Button>
                        </div>
                        {section.entries.length === 0 ? (
                            <p className="text-xs text-muted-foreground">
                                None recorded.
                            </p>
                        ) : (
                            <ul className="space-y-2">
                                {section.entries.map((entry) => (
                                    <HistoryItem
                                        key={entry.id}
                                        entry={entry}
                                        onEdit={() =>
                                            setEditing({
                                                category: entry.category,
                                                entry,
                                            })
                                        }
                                        onRemove={
                                            canRemove
                                                ? () => setRemoving(entry)
                                                : undefined
                                        }
                                    />
                                ))}
                            </ul>
                        )}
                    </section>
                ))}
            </div>

            {editing && (
                <HistoryDialog
                    key={editing.entry?.id ?? `new-${editing.category}`}
                    category={editing.category}
                    entry={editing.entry}
                    options={options}
                    patientUuid={patientUuid}
                    hospitalQuery={hospitalQuery}
                    adminQuery={adminQuery}
                    onClose={() => setEditing(null)}
                />
            )}

            <AlertDialog
                open={removing !== null}
                onOpenChange={(open) => {
                    if (!open) {
                        setRemoving(null);
                    }
                }}
            >
                <AlertDialogContent>
                    <AlertDialogHeader>
                        <AlertDialogTitle>
                            Remove from history?
                        </AlertDialogTitle>
                        <AlertDialogDescription>
                            Remove "{removing?.title}" from this patient's
                            medical history? If it no longer applies, you can
                            mark it resolved instead.
                        </AlertDialogDescription>
                    </AlertDialogHeader>
                    <AlertDialogFooter>
                        <AlertDialogCancel>Cancel</AlertDialogCancel>
                        <AlertDialogAction
                            className="bg-destructive text-white hover:bg-destructive/90"
                            onClick={remove}
                        >
                            Remove
                        </AlertDialogAction>
                    </AlertDialogFooter>
                </AlertDialogContent>
            </AlertDialog>
        </Panel>
    );
}

function HistoryItem({
    entry,
    onEdit,
    onRemove,
}: {
    entry: HistoryEntry;
    onEdit: () => void;
    onRemove?: () => void;
}) {
    return (
        <li
            className={cn(
                "rounded-md bg-muted/50 px-3 py-2",
                entry.status === "resolved" && "opacity-75",
            )}
        >
            <div className="flex items-start gap-2">
                <div className="min-w-0 flex-1">
                    <div className="flex flex-wrap items-center gap-1.5">
                        <p className="font-medium text-foreground">
                            {entry.title}
                        </p>
                        <Badge
                            variant="outline"
                            className={statusClasses[entry.status]}
                        >
                            {entry.statusLabel}
                        </Badge>
                        {entry.severityLabel && (
                            <Badge
                                variant="outline"
                                className={
                                    entry.severity === "severe"
                                        ? "border-red-400 text-red-800 dark:border-red-700 dark:text-red-200"
                                        : undefined
                                }
                            >
                                {entry.severityLabel}
                            </Badge>
                        )}
                    </div>
                    <p className="text-xs text-muted-foreground">
                        {[
                            entry.sinceYear ? `Since ${entry.sinceYear}` : null,
                            entry.recordedAt,
                            entry.updatedOn
                                ? `updated ${entry.updatedOn}`
                                : null,
                        ]
                            .filter(Boolean)
                            .join(" · ")}
                    </p>
                    {entry.notes && (
                        <p className="mt-1 text-sm whitespace-pre-line text-foreground">
                            {entry.notes}
                        </p>
                    )}
                </div>
                {entry.canEdit && (
                    <div className="flex shrink-0 gap-1">
                        <Button
                            size="icon"
                            variant="ghost"
                            className="size-7"
                            aria-label={`Edit ${entry.title}`}
                            title="Edit"
                            onClick={onEdit}
                        >
                            <Pencil />
                        </Button>
                        {onRemove && (
                            <Button
                                size="icon"
                                variant="ghost"
                                className="size-7"
                                aria-label={`Remove ${entry.title}`}
                                title="Remove"
                                onClick={onRemove}
                            >
                                <Trash2 />
                            </Button>
                        )}
                    </div>
                )}
            </div>
        </li>
    );
}

function HistoryDialog({
    category,
    entry,
    options,
    patientUuid,
    hospitalQuery,
    adminQuery,
    onClose,
}: {
    category: string;
    entry: HistoryEntry | null;
    options: HistoryOptions;
    patientUuid: string;
    hospitalQuery: Record<string, string | number>;
    adminQuery: Record<string, string | number>;
    onClose: () => void;
}) {
    const form = useForm({
        category: entry?.category ?? category,
        title: entry?.title ?? "",
        status: entry?.status ?? "active",
        severity: entry?.severity ?? "",
        since_year: entry?.sinceYear ? String(entry.sinceYear) : "",
        notes: entry?.notes ?? "",
    });

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.transform((data) => ({
            ...data,
            severity: data.severity || null,
            since_year: data.since_year || null,
        }));

        const settings = { preserveScroll: true, onSuccess: onClose };

        if (entry) {
            form.put(
                route("hospital.records.history.update", {
                    entry: entry.id,
                    ...adminQuery,
                }),
                settings,
            );
        } else {
            form.post(
                route("hospital.records.history.store", {
                    patient: patientUuid,
                    ...hospitalQuery,
                }),
                settings,
            );
        }
    };

    const selectClass =
        "h-9 w-full rounded-md border border-input bg-background px-3 text-sm text-foreground shadow-xs";

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent>
                <form onSubmit={submit} className="space-y-4">
                    <DialogHeader>
                        <DialogTitle>
                            {entry
                                ? `Edit ${entry.title}`
                                : "Add to medical history"}
                        </DialogTitle>
                        <DialogDescription>
                            Every hospital that opens this patient's record will
                            see this entry.
                        </DialogDescription>
                    </DialogHeader>

                    <Field
                        label="Section"
                        htmlFor="history-category"
                        error={form.errors.category}
                    >
                        <select
                            id="history-category"
                            value={form.data.category}
                            onChange={(event) =>
                                form.setData("category", event.target.value)
                            }
                            className={selectClass}
                        >
                            {options.categories.map((option) => (
                                <option key={option.value} value={option.value}>
                                    {option.label}
                                </option>
                            ))}
                        </select>
                    </Field>

                    <Field
                        label="Name"
                        htmlFor="history-title"
                        error={form.errors.title}
                    >
                        <Input
                            id="history-title"
                            value={form.data.title}
                            maxLength={150}
                            required
                            autoFocus
                            placeholder={titleHints[form.data.category]}
                            onChange={(event) =>
                                form.setData("title", event.target.value)
                            }
                        />
                    </Field>

                    <div className="grid gap-4 sm:grid-cols-3">
                        <Field
                            label="Status"
                            htmlFor="history-status"
                            error={form.errors.status}
                        >
                            <select
                                id="history-status"
                                value={form.data.status}
                                onChange={(event) =>
                                    form.setData(
                                        "status",
                                        event.target
                                            .value as HistoryEntry["status"],
                                    )
                                }
                                className={selectClass}
                            >
                                {options.statuses.map((option) => (
                                    <option
                                        key={option.value}
                                        value={option.value}
                                    >
                                        {option.label}
                                    </option>
                                ))}
                            </select>
                        </Field>
                        <Field
                            label="Severity"
                            htmlFor="history-severity"
                            error={form.errors.severity}
                        >
                            <select
                                id="history-severity"
                                value={form.data.severity}
                                onChange={(event) =>
                                    form.setData(
                                        "severity",
                                        event.target
                                            .value as HistoryEntry["severity"] &
                                            string,
                                    )
                                }
                                className={selectClass}
                            >
                                <option value="">Not stated</option>
                                {options.severities.map((option) => (
                                    <option
                                        key={option.value}
                                        value={option.value}
                                    >
                                        {option.label}
                                    </option>
                                ))}
                            </select>
                        </Field>
                        <Field
                            label="Since (year)"
                            htmlFor="history-since"
                            error={form.errors.since_year}
                        >
                            <Input
                                id="history-since"
                                type="number"
                                inputMode="numeric"
                                min={1900}
                                max={new Date().getFullYear()}
                                placeholder="e.g. 2018"
                                value={form.data.since_year}
                                onChange={(event) =>
                                    form.setData(
                                        "since_year",
                                        event.target.value,
                                    )
                                }
                            />
                        </Field>
                    </div>

                    <Field
                        label="Notes (optional)"
                        htmlFor="history-notes"
                        error={form.errors.notes}
                    >
                        <Textarea
                            id="history-notes"
                            rows={3}
                            maxLength={1000}
                            placeholder="Treatment, reaction, control, anything doctors should know"
                            value={form.data.notes}
                            onChange={(event) =>
                                form.setData("notes", event.target.value)
                            }
                        />
                    </Field>

                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            onClick={onClose}
                        >
                            Cancel
                        </Button>
                        <Button
                            type="submit"
                            disabled={form.processing}
                            className="bg-[var(--btn-base-color)] hover:bg-[var(--btn-base-hover-color)]"
                        >
                            {form.processing
                                ? "Saving…"
                                : entry
                                  ? "Save changes"
                                  : "Add"}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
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
