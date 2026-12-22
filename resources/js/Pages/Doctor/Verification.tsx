import { documentTypes } from "@/Components/admin/document-types";
import { AdminPage, Problem, StatusTag } from "@/Components/admin/ui";
import {
    ConfirmButton,
    Empty,
    Field,
    Panel,
    fieldClass,
} from "@/Components/patient/ui";
import { Button } from "@/Components/ui/button";
import { useText } from "@/lib/bilingual";
import { Link, router, useForm } from "@inertiajs/react";
import { BadgeCheck, FileText } from "lucide-react";
import { type FormEvent, useRef } from "react";

type Props = {
    doctor: {
        registration_no: string | null;
        verification_status: string;
        verification_note: string | null;
        documents: {
            id: number;
            document_type: string;
            original_name: string;
            created_at: string;
        }[];
    };
    types: string[];
};

export default function Verification({ doctor, types }: Props) {
    const { t, date } = useText();
    const file = useRef<HTMLInputElement>(null);
    const form = useForm<{ document_type: string; document: File | null }>({
        document_type: types[0],
        document: null,
    });
    const isApproved = doctor.verification_status === "approved";
    const send = (event: FormEvent) => {
        event.preventDefault();
        form.post(route("doctor.verification.store"), {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => {
                form.reset("document");

                if (file.current) {
                    file.current.value = "";
                }
            },
        });
    };
    const explanation = {
        approved: t(
            "Your account is approved. You can use every part of the doctor panel.",
            "আপনার অ্যাকাউন্ট অনুমোদিত। ডাক্তার প্যানেলের সব সুবিধা ব্যবহার করতে পারবেন।",
        ),
        rejected: t(
            "Your account was not approved. Correct what the note says and send a document again.",
            "আপনার অ্যাকাউন্ট অনুমোদিত হয়নি। নোটে যা লেখা আছে তা ঠিক করে আবার কাগজ পাঠান।",
        ),
        pending: t(
            "An administrator is checking your account. Patients and prescriptions open after approval.",
            "একজন অ্যাডমিন আপনার অ্যাকাউন্ট যাচাই করছেন। অনুমোদনের পর রোগী ও প্রেসক্রিপশন খুলে যাবে।",
        ),
    }[doctor.verification_status];

    return (
        <AdminPage
            icon={BadgeCheck}
            title={t("Account approval", "অ্যাকাউন্ট অনুমোদন")}
            intro={t(
                "We check every doctor before they can treat patients here.",
                "এখানে রোগী দেখার আগে আমরা প্রতিটি ডাক্তারকে যাচাই করি।",
            )}
            href={route("doctor.verification.show")}
        >
            <Panel
                title={t("Status", "অবস্থা")}
                action={<StatusTag status={doctor.verification_status} />}
            >
                <p className="text-sm text-foreground">{explanation}</p>
                {doctor.verification_note && (
                    <p className="mt-3 rounded-lg bg-muted p-3 text-sm whitespace-pre-line text-foreground">
                        <strong>{t("Note: ", "নোট: ")}</strong>
                        {doctor.verification_note}
                    </p>
                )}
                <p className="mt-4 text-sm text-foreground">
                    {t("BMDC number: ", "BMDC নম্বর: ")}
                    <strong>
                        {doctor.registration_no ||
                            t("not given yet", "এখনো দেওয়া হয়নি")}
                    </strong>
                </p>
                <div className="mt-4 flex flex-wrap gap-2">
                    <Button asChild variant="outline">
                        <Link href={route("doctor.profile")}>
                            {t("Edit my profile", "প্রোফাইল সম্পাদনা")}
                        </Link>
                    </Button>
                    {isApproved && (
                        <Button asChild>
                            <Link href={route("dashboard")}>
                                {t("Go to dashboard", "ড্যাশবোর্ডে যান")}
                            </Link>
                        </Button>
                    )}
                </div>
            </Panel>
            <Panel
                title={t("My documents", "আমার কাগজপত্র")}
                hint={t(
                    "Only administrators and you can open them.",
                    "শুধু অ্যাডমিন ও আপনি এগুলো দেখতে পারবেন।",
                )}
            >
                {doctor.documents.length === 0 ? (
                    <Empty>
                        {t(
                            "Nothing sent yet. Start with your BMDC certificate.",
                            "এখনো কিছু পাঠানো হয়নি। BMDC সনদ দিয়ে শুরু করুন।",
                        )}
                    </Empty>
                ) : (
                    <ul className="divide-y">
                        {doctor.documents.map((item) => (
                            <li
                                key={item.id}
                                className="flex flex-wrap items-center gap-3 py-3"
                            >
                                <FileText
                                    className="size-5 text-primary"
                                    aria-hidden="true"
                                />
                                <div className="min-w-0 flex-1">
                                    <p className="text-sm font-medium text-foreground">
                                        {t(
                                            ...(documentTypes[
                                                item.document_type
                                            ] ?? documentTypes.other),
                                        )}
                                    </p>
                                    <p className="text-xs break-all text-muted-foreground">
                                        {item.original_name} ·{" "}
                                        {date(item.created_at)}
                                    </p>
                                </div>
                                <Button asChild size="sm" variant="outline">
                                    <a
                                        href={route(
                                            "doctor.verification.file",
                                            item.id,
                                        )}
                                        target="_blank"
                                        rel="noreferrer"
                                    >
                                        {t("Open", "খুলুন")}
                                    </a>
                                </Button>
                                {!isApproved && (
                                    <ConfirmButton
                                        question={t(
                                            "Delete it?",
                                            "মুছে ফেলবেন?",
                                        )}
                                        onConfirm={() =>
                                            router.delete(
                                                route(
                                                    "doctor.verification.destroy",
                                                    item.id,
                                                ),
                                                { preserveScroll: true },
                                            )
                                        }
                                    >
                                        {t("Delete", "মুছুন")}
                                    </ConfirmButton>
                                )}
                            </li>
                        ))}
                    </ul>
                )}
                <form
                    onSubmit={send}
                    className="mt-6 grid gap-4 border-t pt-6 sm:grid-cols-2"
                >
                    <Field label={t("Kind of document", "কাগজের ধরন")}>
                        <select
                            className={fieldClass}
                            value={form.data.document_type}
                            onChange={(event) =>
                                form.setData(
                                    "document_type",
                                    event.target.value,
                                )
                            }
                        >
                            {types.map((type) => (
                                <option key={type} value={type}>
                                    {t(
                                        ...(documentTypes[type] ??
                                            documentTypes.other),
                                    )}
                                </option>
                            ))}
                        </select>
                        <Problem>{form.errors.document_type}</Problem>
                    </Field>
                    <Field
                        label={t("File", "ফাইল")}
                        hint={t(
                            "Photo or PDF, up to 5 MB",
                            "ছবি বা PDF, সর্বোচ্চ ৫ MB",
                        )}
                    >
                        <input
                            ref={file}
                            type="file"
                            required
                            accept="image/jpeg,image/png,image/webp,application/pdf"
                            className={fieldClass}
                            onChange={(event) =>
                                form.setData(
                                    "document",
                                    event.target.files?.[0] ?? null,
                                )
                            }
                        />
                        <Problem>{form.errors.document}</Problem>
                    </Field>
                    <div className="sm:col-span-2">
                        <Button
                            type="submit"
                            disabled={form.processing || !form.data.document}
                        >
                            {form.processing
                                ? t("Sending…", "পাঠানো হচ্ছে…")
                                : t("Send document", "কাগজ পাঠান")}
                        </Button>
                    </div>
                </form>
            </Panel>
        </AdminPage>
    );
}
