import InputError from "@/Components/input-error";
import { Field, fieldClass } from "@/Components/patient/ui";
import { Button } from "@/Components/ui/button";
import { useText } from "@/lib/bilingual";
import { useForm } from "@inertiajs/react";
import { Upload } from "lucide-react";
import { type FormEvent } from "react";

export default function VerificationDocumentUpload({
    hospitalUuid,
    documentTypes,
}: {
    hospitalUuid: string;
    documentTypes: Record<string, string>;
}) {
    const { t } = useText();
    const { data, setData, post, processing, errors, reset } = useForm({
        document_type: "",
        document_title: "",
        document_number: "",
        document: null as File | null,
        issued_at: "",
        expires_at: "",
    });

    const submit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        const form = event.currentTarget;

        post(route("hospital.verification.documents.store", hospitalUuid), {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => {
                reset();
                // The browser keeps the chosen file until the form itself is cleared.
                form.reset();
            },
        });
    };

    const input = (
        name: "document_title" | "document_number" | "issued_at" | "expires_at",
        label: string,
        type = "text",
    ) => (
        <Field label={label}>
            <input
                type={type}
                className={fieldClass}
                value={data[name]}
                onChange={(event) => setData(name, event.target.value)}
                aria-invalid={!!errors[name]}
            />
            <InputError message={errors[name]} />
        </Field>
    );

    return (
        <form onSubmit={submit} className="space-y-4" noValidate>
            <div className="grid gap-4 md:grid-cols-2">
                <Field label={`${t("Document", "নথি")} *`}>
                    <select
                        className={fieldClass}
                        value={data.document_type}
                        onChange={(event) =>
                            setData("document_type", event.target.value)
                        }
                        aria-invalid={!!errors.document_type}
                    >
                        <option value="">
                            {t("Choose the document", "নথি বেছে নিন")}
                        </option>
                        {Object.entries(documentTypes).map(([value, label]) => (
                            <option key={value} value={value}>
                                {label}
                            </option>
                        ))}
                    </select>
                    <InputError message={errors.document_type} />
                </Field>
                <Field
                    label={`${t("File", "ফাইল")} *`}
                    hint={t(
                        "PDF, JPG or PNG, up to 10 MB.",
                        "PDF, JPG বা PNG, সর্বোচ্চ ১০ এমবি।",
                    )}
                >
                    <input
                        type="file"
                        accept=".pdf,.jpg,.jpeg,.png"
                        className={fieldClass}
                        onChange={(event) =>
                            setData("document", event.target.files?.[0] ?? null)
                        }
                        aria-invalid={!!errors.document}
                    />
                    <InputError message={errors.document} />
                </Field>
                {input(
                    "document_number",
                    t("Licence number", "লাইসেন্স নম্বর"),
                )}
                {input(
                    "document_title",
                    t("Title (optional)", "শিরোনাম (ঐচ্ছিক)"),
                )}
                {input("issued_at", t("Issued on", "ইস্যুর তারিখ"), "date")}
                {input("expires_at", t("Valid until", "মেয়াদ শেষ"), "date")}
            </div>
            <Button type="submit" disabled={processing}>
                <Upload />
                {processing
                    ? t("Uploading…", "আপলোড হচ্ছে…")
                    : t("Upload document", "নথি আপলোড করুন")}
            </Button>
        </form>
    );
}
