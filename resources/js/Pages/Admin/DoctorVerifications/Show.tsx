import { documentTypes } from "@/Components/admin/document-types";
import { AdminPage, Problem, StatusTag } from "@/Components/admin/ui";
import { Empty, Field, Panel, fieldClass } from "@/Components/patient/ui";
import { Button } from "@/Components/ui/button";
import { useText } from "@/lib/bilingual";
import { useForm } from "@inertiajs/react";
import { BadgeCheck, FileText, TriangleAlert } from "lucide-react";

type Props = {
    doctor: {
        id: number;
        name: string;
        email: string;
        mobile: string | null;
        phone: string | null;
        registration_no: string | null;
        specialization: string | null;
        designation: string | null;
        qualification: string | null;
        working_institute: string | null;
        experience_years: number | null;
        verification_status: string;
        verification_note: string | null;
        verified_at: string | null;
        verified_by: string | null;
        joined: string | null;
        specialties: string[];
        chambers: {
            id: number;
            name: string;
            city: string | null;
            address: string | null;
        }[];
        educations: {
            id: number;
            degree: string;
            institute: string;
            year: string | null;
            country: string | null;
        }[];
        experiences: {
            id: number;
            position: string;
            hospital_name: string;
            from_year: string | null;
            to_year: string | null;
        }[];
        documents: {
            id: number;
            document_type: string;
            original_name: string;
            created_at: string;
        }[];
    };
    sameNumber: string[];
};

export default function Show({ doctor, sameNumber }: Props) {
    const { t, date, number } = useText();
    const form = useForm({ status: "", note: doctor.verification_note ?? "" });
    const decide = (status: string) => {
        form.transform((data) => ({ ...data, status }));
        form.patch(route("admin.doctor-verifications.update", doctor.id), {
            preserveScroll: true,
        });
    };
    const facts: [string, string | null][] = [
        [t("BMDC number", "BMDC নম্বর"), doctor.registration_no],
        [t("Email", "ইমেইল"), doctor.email],
        [t("Phone", "ফোন"), doctor.phone || doctor.mobile],
        [
            t("Specialization", "বিশেষত্ব"),
            doctor.specialties.join(", ") || doctor.specialization,
        ],
        [t("Qualification", "যোগ্যতা"), doctor.qualification],
        [t("Designation", "পদবি"), doctor.designation],
        [t("Works at", "কর্মস্থল"), doctor.working_institute],
        [
            t("Experience", "অভিজ্ঞতা"),
            doctor.experience_years === null
                ? null
                : t(
                      `${number(doctor.experience_years)} years`,
                      `${number(doctor.experience_years)} বছর`,
                  ),
        ],
        [t("Joined", "যোগদান"), doctor.joined ? date(doctor.joined) : null],
    ];

    return (
        <AdminPage
            icon={BadgeCheck}
            title={doctor.name}
            intro={t(
                "Compare the documents with the BMDC register before you decide.",
                "সিদ্ধান্ত নেওয়ার আগে কাগজপত্র BMDC-র তালিকার সাথে মিলিয়ে দেখুন।",
            )}
            href={route("admin.doctor-verifications.show", doctor.id)}
            parent={{
                title: t("Account approval", "অ্যাকাউন্ট অনুমোদন"),
                href: route("admin.doctor-verifications.index"),
            }}
        >
            {sameNumber.length > 0 && (
                <p
                    role="alert"
                    className="flex gap-3 rounded-lg border border-amber-300 bg-amber-50 p-3 text-sm text-amber-900 dark:border-amber-800 dark:bg-amber-950 dark:text-amber-100"
                >
                    <TriangleAlert
                        className="size-5 shrink-0"
                        aria-hidden="true"
                    />
                    {t(
                        "Another account uses the same BMDC number: ",
                        "একই BMDC নম্বর আরেকটি অ্যাকাউন্টে আছে: ",
                    )}
                    {sameNumber.join(", ")}
                </p>
            )}
            <div className="grid gap-6 lg:grid-cols-3">
                <div className="min-w-0 space-y-6 lg:col-span-2">
                    <Panel
                        title={t("Details", "বিস্তারিত")}
                        action={
                            <StatusTag status={doctor.verification_status} />
                        }
                    >
                        <dl className="grid gap-4 sm:grid-cols-2">
                            {facts.map(([label, value]) => (
                                <div key={label} className="min-w-0">
                                    <dt className="text-xs text-muted-foreground">
                                        {label}
                                    </dt>
                                    <dd className="text-sm font-medium break-words text-foreground">
                                        {value ||
                                            t("Not given", "দেওয়া হয়নি")}
                                    </dd>
                                </div>
                            ))}
                        </dl>
                    </Panel>
                    <Panel title={t("Documents", "কাগজপত্র")}>
                        {doctor.documents.length === 0 ? (
                            <Empty>
                                {t(
                                    "The doctor has not sent any document yet.",
                                    "ডাক্তার এখনো কোনো কাগজ পাঠাননি।",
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
                                        <Button
                                            asChild
                                            size="sm"
                                            variant="outline"
                                        >
                                            <a
                                                href={route(
                                                    "admin.doctor-verifications.file",
                                                    item.id,
                                                )}
                                                target="_blank"
                                                rel="noreferrer"
                                            >
                                                {t("Open", "খুলুন")}
                                            </a>
                                        </Button>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </Panel>
                    <Panel title={t("Chambers", "চেম্বার")}>
                        {doctor.chambers.length === 0 ? (
                            <Empty>
                                {t("No chamber yet.", "এখনো চেম্বার নেই।")}
                            </Empty>
                        ) : (
                            <ul className="divide-y text-sm">
                                {doctor.chambers.map((chamber) => (
                                    <li key={chamber.id} className="py-2">
                                        <p className="font-medium text-foreground">
                                            {chamber.name}
                                        </p>
                                        <p className="text-muted-foreground">
                                            {[chamber.address, chamber.city]
                                                .filter(Boolean)
                                                .join(", ")}
                                        </p>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </Panel>
                    <Panel
                        title={t("Degrees and experience", "ডিগ্রি ও অভিজ্ঞতা")}
                    >
                        {doctor.educations.length +
                            doctor.experiences.length ===
                        0 ? (
                            <Empty>
                                {t("Not given yet.", "এখনো দেওয়া হয়নি।")}
                            </Empty>
                        ) : (
                            <ul className="divide-y text-sm">
                                {doctor.educations.map((item) => (
                                    <li key={`e${item.id}`} className="py-2">
                                        <p className="font-medium text-foreground">
                                            {item.degree}
                                        </p>
                                        <p className="text-muted-foreground">
                                            {[
                                                item.institute,
                                                item.country,
                                                item.year,
                                            ]
                                                .filter(Boolean)
                                                .join(", ")}
                                        </p>
                                    </li>
                                ))}
                                {doctor.experiences.map((item) => (
                                    <li key={`x${item.id}`} className="py-2">
                                        <p className="font-medium text-foreground">
                                            {item.position}
                                        </p>
                                        <p className="text-muted-foreground">
                                            {item.hospital_name}{" "}
                                            {[item.from_year, item.to_year]
                                                .filter(Boolean)
                                                .join(" – ")}
                                        </p>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </Panel>
                </div>
                <Panel
                    className="self-start"
                    title={t("Decision", "সিদ্ধান্ত")}
                    hint={
                        doctor.verified_at
                            ? t(
                                  `Last decided on ${date(doctor.verified_at)} by ${doctor.verified_by ?? "—"}`,
                                  `সর্বশেষ সিদ্ধান্ত ${date(doctor.verified_at)}, ${doctor.verified_by ?? "—"}`,
                              )
                            : undefined
                    }
                >
                    <Field
                        label={t("Note to the doctor", "ডাক্তারের জন্য নোট")}
                        hint={t(
                            "Needed when you reject. The doctor sees it.",
                            "বাতিল করলে লিখতেই হবে। ডাক্তার এটি দেখতে পাবেন।",
                        )}
                    >
                        <textarea
                            rows={4}
                            maxLength={1000}
                            className={fieldClass}
                            value={form.data.note}
                            onChange={(event) =>
                                form.setData("note", event.target.value)
                            }
                        />
                        <Problem>
                            {form.errors.note ?? form.errors.status}
                        </Problem>
                    </Field>
                    <div className="mt-4 flex flex-wrap gap-2">
                        <Button
                            disabled={form.processing}
                            onClick={() => decide("approved")}
                        >
                            {t("Approve", "অনুমোদন দিন")}
                        </Button>
                        <Button
                            variant="destructive"
                            disabled={form.processing}
                            onClick={() => decide("rejected")}
                        >
                            {t("Reject", "বাতিল করুন")}
                        </Button>
                    </div>
                </Panel>
            </div>
        </AdminPage>
    );
}
