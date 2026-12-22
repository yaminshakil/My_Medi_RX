import { flagRules } from "@/Components/admin/monitor-text";
import {
    AdminPage,
    DataTable,
    Problem,
    StatusTag,
} from "@/Components/admin/ui";
import { Empty, Field, Panel, fieldClass } from "@/Components/patient/ui";
import { Button } from "@/Components/ui/button";
import { useText } from "@/lib/bilingual";
import { useForm } from "@inertiajs/react";
import { ShieldAlert } from "lucide-react";
import { type FormEvent } from "react";

type Flag = {
    id: number;
    rule: string;
    severity: string;
    reason: string;
    status: string;
    review_note: string | null;
    reviewer: string | null;
    reviewed_at: string | null;
};

type Props = {
    prescription: {
        id: number;
        number: string;
        status: string;
        created_at: string | null;
        diagnosis: string | null;
        patient: {
            name: string;
            patient_number: string;
            age: string | number | null;
            gender: string | null;
        } | null;
        doctor: {
            name: string;
            registration_no: string | null;
            approved: boolean;
        } | null;
        medicines: {
            id: number;
            name: string;
            generic: string | null;
            strength: string | null;
            dosage: string | null;
            duration: string | null;
        }[];
        flags: Flag[];
    };
    history: {
        key: string;
        action: string;
        person: string | null;
        fields: string[];
        at: string;
    }[];
};

const ACTIONS: Record<string, string> = {
    "Prescription written": "প্রেসক্রিপশন লেখা হয়েছে",
    "Prescription changed": "প্রেসক্রিপশন বদলানো হয়েছে",
    "Prescription deleted": "প্রেসক্রিপশন মুছে ফেলা হয়েছে",
    "QR scanned (link)": "QR স্ক্যান (লিংক)",
    "QR scanned (patient)": "QR স্ক্যান (রোগী)",
    "QR scanned (pharmacy)": "QR স্ক্যান (ফার্মেসি)",
};

function FlagReview({ flag }: { flag: Flag }) {
    const { t, dateTime } = useText();
    const form = useForm({ status: "", note: "" });
    const answer = (status: string) => {
        form.transform((data) => ({ ...data, status }));
        form.patch(route("admin.prescription-monitor.review", flag.id), {
            preserveScroll: true,
        });
    };

    return (
        <li className="space-y-2 py-4">
            <div className="flex flex-wrap items-center gap-2">
                <p className="font-medium text-foreground">
                    {t(...(flagRules[flag.rule] ?? flagRules.manual))}
                </p>
                <StatusTag status={flag.severity} />
                <StatusTag status={flag.status} />
            </div>
            <p className="text-sm text-muted-foreground">{flag.reason}</p>
            {flag.status === "open" ? (
                <>
                    <textarea
                        rows={2}
                        maxLength={1000}
                        className={fieldClass}
                        aria-label={t("Note", "নোট")}
                        placeholder={t(
                            "What did you find? (optional)",
                            "কী পেলেন? (ঐচ্ছিক)",
                        )}
                        value={form.data.note}
                        onChange={(event) =>
                            form.setData("note", event.target.value)
                        }
                    />
                    <Problem>{form.errors.note ?? form.errors.status}</Problem>
                    <div className="flex flex-wrap gap-2">
                        <Button
                            size="sm"
                            disabled={form.processing}
                            onClick={() => answer("resolved")}
                        >
                            {t("Resolved", "সমাধান হয়েছে")}
                        </Button>
                        <Button
                            size="sm"
                            variant="outline"
                            disabled={form.processing}
                            onClick={() => answer("dismissed")}
                        >
                            {t("No problem", "সমস্যা নেই")}
                        </Button>
                    </div>
                </>
            ) : (
                <>
                    <p className="text-sm text-foreground">
                        {flag.review_note}
                    </p>
                    <p className="text-xs text-muted-foreground">
                        {flag.reviewer}{" "}
                        {flag.reviewed_at && dateTime(flag.reviewed_at)}
                    </p>
                    <Button
                        size="sm"
                        variant="outline"
                        disabled={form.processing}
                        onClick={() => answer("open")}
                    >
                        {t("Check it again", "আবার দেখুন")}
                    </Button>
                </>
            )}
        </li>
    );
}

export default function Show({ prescription, history }: Props) {
    const { t, dateTime } = useText();
    const form = useForm({ severity: "medium", reason: "" });
    const flag = (event: FormEvent) => {
        event.preventDefault();
        form.post(route("admin.prescription-monitor.flag", prescription.id), {
            preserveScroll: true,
            onSuccess: () => form.reset(),
        });
    };

    return (
        <AdminPage
            icon={ShieldAlert}
            title={prescription.number}
            intro={t(
                "Opening this page is recorded in the system log.",
                "এই পাতা খোলা সিস্টেম লগে লেখা থাকে।",
            )}
            href={route("admin.prescription-monitor.show", prescription.id)}
            parent={{
                title: t("Prescription monitoring", "প্রেসক্রিপশন পর্যবেক্ষণ"),
                href: route("admin.prescription-monitor.index"),
            }}
        >
            <div className="grid gap-6 lg:grid-cols-3">
                <div className="min-w-0 space-y-6 lg:col-span-2">
                    <Panel
                        title={t("Prescription", "প্রেসক্রিপশন")}
                        action={<StatusTag status={prescription.status} />}
                    >
                        <dl className="mb-4 grid gap-4 text-sm sm:grid-cols-2">
                            <div>
                                <dt className="text-xs text-muted-foreground">
                                    {t("Doctor", "ডাক্তার")}
                                </dt>
                                <dd className="font-medium text-foreground">
                                    {prescription.doctor?.name ?? "—"}
                                    <span className="block text-xs font-normal text-muted-foreground">
                                        BMDC{" "}
                                        {prescription.doctor?.registration_no ||
                                            "—"}{" "}
                                        ·{" "}
                                        {prescription.doctor?.approved
                                            ? t("Approved", "অনুমোদিত")
                                            : t("Not approved", "অনুমোদিত নন")}
                                    </span>
                                </dd>
                            </div>
                            <div>
                                <dt className="text-xs text-muted-foreground">
                                    {t("Patient", "রোগী")}
                                </dt>
                                <dd className="font-medium text-foreground">
                                    {prescription.patient?.name ?? "—"}
                                    <span className="block text-xs font-normal text-muted-foreground">
                                        {prescription.patient?.patient_number}
                                    </span>
                                </dd>
                            </div>
                            <div>
                                <dt className="text-xs text-muted-foreground">
                                    {t("Written", "লেখা হয়েছে")}
                                </dt>
                                <dd className="font-medium text-foreground">
                                    {prescription.created_at &&
                                        dateTime(prescription.created_at)}
                                </dd>
                            </div>
                            <div>
                                <dt className="text-xs text-muted-foreground">
                                    {t("Diagnosis", "রোগনির্ণয়")}
                                </dt>
                                <dd className="font-medium break-words text-foreground">
                                    {prescription.diagnosis || "—"}
                                </dd>
                            </div>
                        </dl>
                        {prescription.medicines.length === 0 ? (
                            <Empty>
                                {t(
                                    "No medicine written.",
                                    "কোনো ওষুধ লেখা নেই।",
                                )}
                            </Empty>
                        ) : (
                            <DataTable
                                heads={[
                                    t("Medicine", "ওষুধ"),
                                    t("Strength", "মাত্রা"),
                                    t("Dosage", "সেবনবিধি"),
                                    t("Duration", "সময়কাল"),
                                ]}
                            >
                                {prescription.medicines.map((item) => (
                                    <tr key={item.id}>
                                        <td>
                                            <p className="font-medium">
                                                {item.name}
                                            </p>
                                            <p className="text-xs text-muted-foreground">
                                                {item.generic}
                                            </p>
                                        </td>
                                        <td>{item.strength || "—"}</td>
                                        <td>{item.dosage || "—"}</td>
                                        <td>{item.duration || "—"}</td>
                                    </tr>
                                ))}
                            </DataTable>
                        )}
                    </Panel>
                    <Panel
                        title={t("Activity", "কার্যক্রম")}
                        hint={t(
                            "Kept from the day this feature was added.",
                            "এই সুবিধা যোগ হওয়ার দিন থেকে রাখা হয়।",
                        )}
                    >
                        {history.length === 0 ? (
                            <Empty>
                                {t(
                                    "Nothing recorded yet.",
                                    "এখনো কিছু লেখা নেই।",
                                )}
                            </Empty>
                        ) : (
                            <ol className="divide-y text-sm">
                                {history.map((item) => (
                                    <li
                                        key={item.key}
                                        className="flex flex-wrap justify-between gap-2 py-2"
                                    >
                                        <span className="min-w-0 text-foreground">
                                            {t(
                                                item.action,
                                                ACTIONS[item.action] ??
                                                    item.action,
                                            )}
                                            {item.fields.length > 0 && (
                                                <span className="block text-xs break-words text-muted-foreground">
                                                    {item.fields
                                                        .join(", ")
                                                        .replaceAll("_", " ")}
                                                </span>
                                            )}
                                        </span>
                                        <span className="text-xs text-muted-foreground">
                                            {item.person && `${item.person} · `}
                                            {dateTime(item.at)}
                                        </span>
                                    </li>
                                ))}
                            </ol>
                        )}
                    </Panel>
                </div>
                <div className="min-w-0 space-y-6">
                    <Panel title={t("Flags", "চিহ্ন")}>
                        {prescription.flags.length === 0 ? (
                            <Empty>
                                {t(
                                    "Nothing unusual was found.",
                                    "অস্বাভাবিক কিছু পাওয়া যায়নি।",
                                )}
                            </Empty>
                        ) : (
                            <ul className="divide-y">
                                {prescription.flags.map((item) => (
                                    <FlagReview
                                        key={`${item.id}-${item.status}`}
                                        flag={item}
                                    />
                                ))}
                            </ul>
                        )}
                    </Panel>
                    <Panel title={t("Flag it yourself", "নিজে চিহ্নিত করুন")}>
                        <form onSubmit={flag} className="grid gap-4">
                            <Field label={t("Importance", "গুরুত্ব")}>
                                <select
                                    className={fieldClass}
                                    value={form.data.severity}
                                    onChange={(event) =>
                                        form.setData(
                                            "severity",
                                            event.target.value,
                                        )
                                    }
                                >
                                    <option value="low">
                                        {t("Low", "কম")}
                                    </option>
                                    <option value="medium">
                                        {t("Medium", "মাঝারি")}
                                    </option>
                                    <option value="high">
                                        {t("High", "বেশি")}
                                    </option>
                                </select>
                            </Field>
                            <Field label={t("Reason", "কারণ")}>
                                <textarea
                                    required
                                    rows={3}
                                    maxLength={500}
                                    className={fieldClass}
                                    value={form.data.reason}
                                    onChange={(event) =>
                                        form.setData(
                                            "reason",
                                            event.target.value,
                                        )
                                    }
                                />
                                <Problem>{form.errors.reason}</Problem>
                            </Field>
                            <Button type="submit" disabled={form.processing}>
                                {t("Flag", "চিহ্নিত করুন")}
                            </Button>
                        </form>
                    </Panel>
                </div>
            </div>
        </AdminPage>
    );
}
