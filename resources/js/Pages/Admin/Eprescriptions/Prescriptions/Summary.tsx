import PatientInvitation, {
    type Invitation,
} from "@/Components/doctor/patient-invitation";
import { PageIntro, Panel } from "@/Components/patient/ui";
import { Button } from "@/Components/ui/button";
import AppLayout from "@/Layouts/app-layout";
import { useText } from "@/lib/bilingual";
import { howLong, mealTime } from "@/lib/prescription";
import { Head, Link } from "@inertiajs/react";
import { CircleCheck, PenLine, Plus, Printer } from "lucide-react";

type Props = {
    prescription: {
        uuid: string;
        number: string;
        status: string;
        issued_at: string;
        followup_date: string | null;
        diagnosis: string | null;
        instructions: string | null;
        follow_up_advice: string | null;
        investigations: string[];
        doctor: string | null;
        isSigned: boolean;
        medicines: {
            id: number;
            name: string | null;
            generic: string | null;
            type: string | null;
            strength: string | null;
            dosage: string | null;
            meal_time: string | null;
            duration: string | null;
            advice: string | null;
        }[];
    };
    patient: { id: number | null; name: string | null; number: string | null };
    qr: string | null;
    invitation: Invitation | null;
};

export default function Summary({
    prescription,
    patient,
    qr,
    invitation,
}: Props) {
    const { t, date, dateTime, isBangla } = useText();
    const title = t("Prescription ready", "প্রেসক্রিপশন তৈরি");
    const notes: [string, string | null][] = [
        [t("Diagnosis", "রোগ নির্ণয়"), prescription.diagnosis],
        [t("Tests", "পরীক্ষা"), prescription.investigations.join(", ") || null],
        [t("Advice", "পরামর্শ"), prescription.instructions],
        [
            t("Next visit", "পরবর্তী সাক্ষাৎ"),
            prescription.followup_date && date(prescription.followup_date),
        ],
        [
            t("Advice for the next visit", "পরবর্তী সাক্ষাতের পরামর্শ"),
            prescription.follow_up_advice,
        ],
    ];

    return (
        <AppLayout breadcrumbs={[{ title, href: "/admin/prescriptions" }]}>
            <Head title={title} />
            <div className="flex max-w-5xl flex-1 flex-col gap-6 p-4 md:p-6">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <PageIntro icon={CircleCheck} title={title}>
                        {patient.name} · {patient.number}
                        <br />
                        {prescription.number} ·{" "}
                        {dateTime(prescription.issued_at)}
                    </PageIntro>
                    <div className="flex flex-wrap gap-2">
                        <Button asChild>
                            <a
                                href={route(
                                    "eprescription.pdf",
                                    prescription.uuid,
                                )}
                                target="_blank"
                                rel="noreferrer"
                            >
                                <Printer
                                    className="size-4"
                                    aria-hidden="true"
                                />
                                {t("Print or save PDF", "প্রিন্ট বা পিডিএফ")}
                            </a>
                        </Button>
                        <Button variant="outline" asChild>
                            <Link href={route("prescriptions.saveandnew")}>
                                <Plus className="size-4" aria-hidden="true" />
                                {t("Next patient", "পরের রোগী")}
                            </Link>
                        </Button>
                    </div>
                </div>

                {!prescription.isSigned && (
                    <Panel
                        title={t(
                            "This prescription has no signature",
                            "এই প্রেসক্রিপশনে স্বাক্ষর নেই",
                        )}
                        hint={t(
                            "It prints with an empty line to sign by hand. Add your signature once and new prescriptions carry it.",
                            "হাতে স্বাক্ষরের জন্য খালি দাগ থাকবে। একবার স্বাক্ষর যোগ করলে নতুন প্রেসক্রিপশনে নিজে থেকেই আসবে।",
                        )}
                        action={
                            <Button variant="outline" size="sm" asChild>
                                <Link href={route("doctor.profile")}>
                                    <PenLine
                                        className="size-4"
                                        aria-hidden="true"
                                    />
                                    {t("Add signature", "স্বাক্ষর যোগ করুন")}
                                </Link>
                            </Button>
                        }
                    />
                )}

                <div className="grid items-start gap-6 lg:grid-cols-[minmax(0,1fr)_20rem]">
                    <Panel title={t("Medicines", "ওষুধ")}>
                        <ol className="divide-y divide-border">
                            {prescription.medicines.map((medicine) => (
                                <li key={medicine.id} className="py-3 text-sm">
                                    <p className="font-medium text-foreground">
                                        {medicine.name}{" "}
                                        <span className="font-normal text-muted-foreground">
                                            {[
                                                medicine.strength,
                                                medicine.type,
                                                medicine.generic,
                                            ]
                                                .filter(Boolean)
                                                .join(" · ")}
                                        </span>
                                    </p>
                                    <p className="text-foreground">
                                        {[
                                            medicine.dosage,
                                            mealTime(medicine.meal_time, t),
                                            howLong(
                                                medicine.duration,
                                                isBangla,
                                            ),
                                        ]
                                            .filter(Boolean)
                                            .join(" · ")}
                                    </p>
                                    {medicine.advice && (
                                        <p className="text-muted-foreground">
                                            {medicine.advice}
                                        </p>
                                    )}
                                </li>
                            ))}
                        </ol>
                        <dl className="mt-4 grid gap-3 border-t pt-4 text-sm">
                            {notes
                                .filter(([, text]) => text)
                                .map(([name, text]) => (
                                    <div key={name}>
                                        <dt className="text-muted-foreground">
                                            {name}
                                        </dt>
                                        <dd className="whitespace-pre-wrap text-foreground">
                                            {text}
                                        </dd>
                                    </div>
                                ))}
                        </dl>
                    </Panel>

                    {qr && (
                        <Panel
                            title={t(
                                "Patient scans this",
                                "রোগী এটি স্ক্যান করবেন",
                            )}
                            hint={t(
                                "It adds the prescription to their own account. One prescription belongs to one patient account at a time.",
                                "প্রেসক্রিপশনটি তাঁর নিজের অ্যাকাউন্টে যোগ হবে। একটি প্রেসক্রিপশন একসঙ্গে একটি রোগীর অ্যাকাউন্টেই থাকে।",
                            )}
                        >
                            <img
                                src={qr}
                                alt={t(
                                    "Prescription code",
                                    "প্রেসক্রিপশনের কোড",
                                )}
                                className="mx-auto size-56 rounded-md border bg-white p-2"
                            />
                        </Panel>
                    )}
                </div>

                {invitation && (
                    <Panel
                        title={t(
                            "First visit? Open the patient's account",
                            "প্রথমবার? রোগীর অ্যাকাউন্ট খুলুন",
                        )}
                    >
                        <PatientInvitation invitation={invitation} />
                    </Panel>
                )}
            </div>
        </AppLayout>
    );
}
