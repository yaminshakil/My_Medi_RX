import FlashBanner from "@/Components/hospital/FlashBanner";
import InputError from "@/Components/input-error";
import {
    ConfirmButton,
    Empty,
    Field,
    fieldClass,
    PageIntro,
    Panel,
} from "@/Components/patient/ui";
import { Button } from "@/Components/ui/button";
import AppLayout from "@/Layouts/app-layout";
import { useText } from "@/lib/bilingual";
import { cn } from "@/lib/utils";
import { Head, Link, router, useForm } from "@inertiajs/react";
import {
    BadgeCheck,
    Building2,
    CheckCircle2,
    Circle,
    ExternalLink,
    FileText,
    Pencil,
} from "lucide-react";
import { useState } from "react";
import VerificationDocumentUpload from "./VerificationDocumentUpload";

type VerificationDocument = {
    id: number;
    document_type: string;
    document_type_label: string;
    document_title: string | null;
    document_number: string | null;
    document_url: string;
    issued_at: string | null;
    expires_at: string | null;
    verification_status: string;
    rejection_reason: string | null;
};

type Props = {
    hospital: {
        id: number;
        uuid: string;
        hospital_name: string;
        email: string | null;
        mobile_number: string;
        address: string;
        latitude: string | number | null;
        longitude: string | number | null;
        verification_status: string;
        verification_note: string | null;
        hospital_type?: { id: number; name: string } | null;
        verification_documents: VerificationDocument[];
    };
    documentTypes: Record<string, string>;
    requiredTypes: string[];
    canReview: boolean;
};

const TONES: Record<string, string> = {
    approved:
        "border-emerald-300 bg-emerald-50 text-emerald-900 dark:border-emerald-700 dark:bg-emerald-950 dark:text-emerald-100",
    rejected:
        "border-rose-300 bg-rose-50 text-rose-900 dark:border-rose-700 dark:bg-rose-950 dark:text-rose-100",
    suspended:
        "border-rose-300 bg-rose-50 text-rose-900 dark:border-rose-700 dark:bg-rose-950 dark:text-rose-100",
};

export default function Verification({
    hospital,
    documentTypes,
    requiredTypes,
    canReview,
}: Props) {
    const { t, date } = useText();
    const documents = hospital.verification_documents ?? [];
    const status = hospital.verification_status;
    const isApproved = status === "approved";
    const hasPlace = hospital.latitude !== null && hospital.longitude !== null;

    const labels: Record<string, string> = {
        pending: t("Waiting", "অপেক্ষমাণ"),
        under_review: t("Under review", "যাচাই চলছে"),
        approved: t("Approved", "অনুমোদিত"),
        rejected: t("Not accepted", "গৃহীত হয়নি"),
        suspended: t("Suspended", "স্থগিত"),
    };

    const explanation: Record<string, string> = {
        pending: t(
            "Upload the required documents. An administrator then reviews them.",
            "প্রয়োজনীয় নথিগুলো আপলোড করুন। এরপর একজন অ্যাডমিন যাচাই করবেন।",
        ),
        under_review: t(
            "Your documents are being reviewed. You will get an email and a notification with the result.",
            "আপনার নথি যাচাই করা হচ্ছে। ফলাফল ইমেইল ও নোটিফিকেশনে জানানো হবে।",
        ),
        approved: t(
            "The hospital is approved and all hospital tools are open.",
            "হাসপাতালটি অনুমোদিত এবং সব সুবিধা চালু আছে।",
        ),
        rejected: t(
            "Correct what is written below and upload the document again.",
            "নিচে লেখা বিষয়টি ঠিক করে নথিটি আবার আপলোড করুন।",
        ),
        suspended: t(
            "The hospital tools are closed for now. Please contact the administrator.",
            "হাসপাতালের সুবিধাগুলো আপাতত বন্ধ। অ্যাডমিনের সঙ্গে যোগাযোগ করুন।",
        ),
    };

    const post = (name: string, id: number | string) =>
        router.post(route(name, id), {}, { preserveScroll: true });

    return (
        <AppLayout>
            <Head title={t("Hospital verification", "হাসপাতাল যাচাই")} />
            <section className="mx-auto w-full max-w-5xl space-y-5 p-4 sm:p-6">
                <PageIntro
                    icon={BadgeCheck}
                    title={t("Hospital verification", "হাসপাতাল যাচাই")}
                >
                    {canReview
                        ? t(
                              "Open each document, then accept or refuse it.",
                              "প্রতিটি নথি দেখে গ্রহণ বা প্রত্যাখ্যান করুন।",
                          )
                        : explanation[status]}
                </PageIntro>

                <FlashBanner errorKeys={["verification"]} />

                <Panel
                    title={hospital.hospital_name}
                    action={
                        <div className="flex flex-wrap items-center gap-2">
                            <Badge status={status} label={labels[status]} />
                            <Button asChild size="sm" variant="outline">
                                <Link
                                    href={route("hospital.edit", hospital.uuid)}
                                >
                                    <Pencil />
                                    {t("Edit details", "তথ্য সম্পাদনা")}
                                </Link>
                            </Button>
                        </div>
                    }
                >
                    <dl className="grid gap-4 text-sm sm:grid-cols-2">
                        {[
                            [
                                t("Type", "ধরন"),
                                hospital.hospital_type?.name ?? "—",
                            ],
                            [t("Mobile", "মোবাইল"), hospital.mobile_number],
                            [t("Email", "ইমেইল"), hospital.email ?? "—"],
                            [t("Address", "ঠিকানা"), hospital.address],
                        ].map(([label, value]) => (
                            <div key={label}>
                                <dt className="text-muted-foreground">
                                    {label}
                                </dt>
                                <dd className="font-medium break-words text-foreground">
                                    {value}
                                </dd>
                            </div>
                        ))}
                    </dl>
                    {hasPlace && (
                        <a
                            className="mt-4 inline-flex items-center gap-1 text-sm font-medium text-primary underline"
                            href={`https://www.openstreetmap.org/?mlat=${Number(hospital.latitude)}&mlon=${Number(hospital.longitude)}#map=17/${Number(hospital.latitude)}/${Number(hospital.longitude)}`}
                            target="_blank"
                            rel="noreferrer"
                        >
                            <ExternalLink className="size-4" />
                            {t("See it on the map", "মানচিত্রে দেখুন")}
                        </a>
                    )}
                    {hospital.verification_note && !isApproved && (
                        <p className="mt-4 rounded-lg border border-rose-300 bg-rose-50 p-3 text-sm text-rose-900 dark:border-rose-800 dark:bg-rose-950 dark:text-rose-100">
                            {hospital.verification_note}
                        </p>
                    )}
                </Panel>

                <Panel title={t("Required documents", "প্রয়োজনীয় নথি")}>
                    <ul className="space-y-2 text-sm text-foreground">
                        {requiredTypes.map((type) => {
                            const own = documents.filter(
                                (document) => document.document_type === type,
                            );
                            const accepted = own.some(
                                (document) =>
                                    document.verification_status === "approved",
                            );

                            return (
                                <li
                                    key={type}
                                    className="flex items-center gap-2"
                                >
                                    {accepted ? (
                                        <CheckCircle2 className="size-5 shrink-0 text-emerald-600 dark:text-emerald-400" />
                                    ) : (
                                        <Circle className="size-5 shrink-0 text-muted-foreground" />
                                    )}
                                    {documentTypes[type] ?? type}
                                    <span className="text-muted-foreground">
                                        —{" "}
                                        {accepted
                                            ? labels.approved
                                            : own.length > 0
                                              ? labels[
                                                    own[0].verification_status
                                                ]
                                              : t(
                                                    "Not uploaded yet",
                                                    "এখনো আপলোড হয়নি",
                                                )}
                                    </span>
                                </li>
                            );
                        })}
                    </ul>
                </Panel>

                <Panel title={t("Uploaded documents", "আপলোড করা নথি")}>
                    {documents.length === 0 ? (
                        <Empty>
                            {t(
                                "Nothing uploaded yet.",
                                "এখনো কিছু আপলোড হয়নি।",
                            )}
                        </Empty>
                    ) : (
                        <ul className="space-y-3">
                            {documents.map((document) => (
                                <li
                                    key={document.id}
                                    className="space-y-3 rounded-lg border border-border p-4"
                                >
                                    <div className="flex flex-wrap items-start justify-between gap-3">
                                        <div className="flex min-w-0 gap-3">
                                            <FileText className="mt-0.5 size-5 shrink-0 text-muted-foreground" />
                                            <div className="text-sm text-muted-foreground">
                                                <p className="font-semibold text-foreground">
                                                    {
                                                        document.document_type_label
                                                    }
                                                </p>
                                                <p>
                                                    {[
                                                        document.document_title,
                                                        document.document_number,
                                                        document.issued_at &&
                                                            `${t("Issued", "ইস্যু")} ${date(document.issued_at.slice(0, 10))}`,
                                                        document.expires_at &&
                                                            `${t("Valid until", "মেয়াদ")} ${date(document.expires_at.slice(0, 10))}`,
                                                    ]
                                                        .filter(Boolean)
                                                        .join(" · ")}
                                                </p>
                                                {document.rejection_reason && (
                                                    <p className="mt-1 font-medium text-rose-700 dark:text-rose-300">
                                                        {
                                                            document.rejection_reason
                                                        }
                                                    </p>
                                                )}
                                            </div>
                                        </div>
                                        <Badge
                                            status={
                                                document.verification_status
                                            }
                                            label={
                                                labels[
                                                    document.verification_status
                                                ]
                                            }
                                        />
                                    </div>
                                    <div className="flex flex-wrap gap-2">
                                        <Button
                                            asChild
                                            size="sm"
                                            variant="outline"
                                        >
                                            <a
                                                href={document.document_url}
                                                target="_blank"
                                                rel="noreferrer"
                                            >
                                                <ExternalLink />
                                                {t("Open", "দেখুন")}
                                            </a>
                                        </Button>
                                        {canReview &&
                                            document.verification_status !==
                                                "approved" && (
                                                <Button
                                                    size="sm"
                                                    onClick={() =>
                                                        post(
                                                            "hospital.verification.documents.approve",
                                                            document.id,
                                                        )
                                                    }
                                                >
                                                    {t("Accept", "গ্রহণ করুন")}
                                                </Button>
                                            )}
                                        {!canReview &&
                                            document.verification_status !==
                                                "approved" && (
                                                <ConfirmButton
                                                    question={t(
                                                        "Delete? Press again",
                                                        "মুছবেন? আবার চাপুন",
                                                    )}
                                                    onConfirm={() =>
                                                        router.delete(
                                                            route(
                                                                "hospital.verification.documents.destroy",
                                                                document.id,
                                                            ),
                                                            {
                                                                preserveScroll: true,
                                                            },
                                                        )
                                                    }
                                                >
                                                    {t("Delete", "মুছুন")}
                                                </ConfirmButton>
                                            )}
                                        {canReview &&
                                            document.verification_status !==
                                                "rejected" && (
                                                <RefuseForm
                                                    label={t(
                                                        "Refuse",
                                                        "প্রত্যাখ্যান",
                                                    )}
                                                    url={route(
                                                        "hospital.verification.documents.reject",
                                                        document.id,
                                                    )}
                                                    field="rejection_reason"
                                                />
                                            )}
                                    </div>
                                </li>
                            ))}
                        </ul>
                    )}
                </Panel>

                <Panel title={t("Upload a document", "নথি আপলোড করুন")}>
                    <VerificationDocumentUpload
                        hospitalUuid={hospital.uuid}
                        documentTypes={documentTypes}
                    />
                </Panel>

                {canReview ? (
                    <Panel
                        title={t("Decision", "সিদ্ধান্ত")}
                        hint={t(
                            "The hospital can work only after approval. Its owner is told by email and notification.",
                            "অনুমোদনের পরেই হাসপাতাল কাজ শুরু করতে পারে। মালিককে ইমেইল ও নোটিফিকেশনে জানানো হয়।",
                        )}
                    >
                        <div className="flex flex-wrap gap-2">
                            {!isApproved && (
                                <Button
                                    onClick={() =>
                                        post(
                                            "hospital.verification.approve",
                                            hospital.uuid,
                                        )
                                    }
                                >
                                    <BadgeCheck />
                                    {t(
                                        "Approve hospital",
                                        "হাসপাতাল অনুমোদন করুন",
                                    )}
                                </Button>
                            )}
                            <RefuseForm
                                label={
                                    isApproved
                                        ? t("Suspend hospital", "স্থগিত করুন")
                                        : t(
                                              "Refuse hospital",
                                              "প্রত্যাখ্যান করুন",
                                          )
                                }
                                url={route(
                                    isApproved
                                        ? "hospital.verification.suspend"
                                        : "hospital.verification.reject",
                                    hospital.uuid,
                                )}
                                field="verification_note"
                            />
                        </div>
                    </Panel>
                ) : (
                    isApproved && (
                        <Button asChild>
                            <Link href="/admin/dashboard">
                                <Building2 />
                                {t("Open the dashboard", "ড্যাশবোর্ড খুলুন")}
                            </Link>
                        </Button>
                    )
                )}
            </section>
        </AppLayout>
    );
}

function Badge({ status, label }: { status: string; label?: string }) {
    return (
        <span
            className={cn(
                "shrink-0 rounded-full border px-3 py-1 text-xs font-medium",
                TONES[status] ??
                    "border-amber-300 bg-amber-50 text-amber-900 dark:border-amber-700 dark:bg-amber-950 dark:text-amber-100",
            )}
        >
            {label ?? status}
        </span>
    );
}

/** A refusal always needs a reason the hospital can act on. */
function RefuseForm({
    label,
    url,
    field,
}: {
    label: string;
    url: string;
    field: "rejection_reason" | "verification_note";
}) {
    const { t } = useText();
    const [open, setOpen] = useState(false);
    const form = useForm<Record<string, string>>({ [field]: "" });

    if (!open) {
        return (
            <Button size="sm" variant="outline" onClick={() => setOpen(true)}>
                {label}
            </Button>
        );
    }

    return (
        <form
            className="w-full space-y-3"
            onSubmit={(event) => {
                event.preventDefault();
                form.post(url, {
                    preserveScroll: true,
                    onSuccess: () => {
                        form.reset();
                        setOpen(false);
                    },
                });
            }}
        >
            <Field
                label={t("Reason", "কারণ")}
                hint={t(
                    "The hospital reads this text.",
                    "হাসপাতাল এই লেখাটি দেখবে।",
                )}
            >
                <textarea
                    rows={2}
                    className={fieldClass}
                    value={form.data[field]}
                    onChange={(event) =>
                        form.setData(field, event.target.value)
                    }
                />
                <InputError message={form.errors[field]} />
            </Field>
            <div className="flex gap-2">
                <Button
                    type="submit"
                    size="sm"
                    variant="destructive"
                    disabled={form.processing}
                >
                    {label}
                </Button>
                <Button
                    type="button"
                    size="sm"
                    variant="outline"
                    onClick={() => setOpen(false)}
                >
                    {t("Cancel", "বাতিল")}
                </Button>
            </div>
        </form>
    );
}
