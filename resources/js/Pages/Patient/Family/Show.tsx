import { Empty, PageIntro, Panel } from "@/Components/patient/ui";
import { Badge } from "@/Components/ui/badge";
import { Button } from "@/Components/ui/button";
import AppLayout from "@/Layouts/app-layout";
import { useText } from "@/lib/bilingual";
import { Head } from "@inertiajs/react";
import { FileText, HeartHandshake } from "lucide-react";

type Status = "Taken" | "Missed" | "Skipped" | "Upcoming" | "Pending";

type Props = {
    id: number;
    name: string;
    today: { name: string; dosage: string; time: string; status: Status }[];
    prescriptions: {
        uuid: string;
        number: string;
        doctor: string | null;
        issued_on: string;
        followup_date: string | null;
    }[];
    medicines: {
        id: number;
        name: string;
        dosage: string | null;
        instructions: string | null;
        end_date: string | null;
        times: string[];
    }[];
};

export default function SharedMedicines({
    id,
    name,
    today,
    prescriptions,
    medicines,
}: Props) {
    const { t, date, clock } = useText();
    const statusName: Record<Status, string> = {
        Taken: t("Taken", "নেওয়া হয়েছে"),
        Missed: t("Missed", "বাদ পড়েছে"),
        Skipped: t("Skipped", "নেওয়া হয়নি"),
        Upcoming: t("Upcoming", "সামনে আছে"),
        Pending: t("Waiting", "অপেক্ষায়"),
    };

    return (
        <AppLayout
            breadcrumbs={[
                {
                    title: t("Family access", "পরিবারের সঙ্গে শেয়ার"),
                    href: "/patient/family",
                },
                { title: name, href: `/patient/family/${id}` },
            ]}
        >
            <Head title={name} />
            <div className="flex max-w-4xl flex-1 flex-col gap-6 p-4 md:p-6">
                <PageIntro icon={HeartHandshake} title={name}>
                    {t(
                        "Shared with you to look at. Only the patient can change it.",
                        "আপনাকে শুধু দেখার জন্য দেওয়া হয়েছে। শুধু রোগী নিজে বদলাতে পারেন।",
                    )}
                </PageIntro>

                <Panel title={t("Today's doses", "আজকের ডোজ")}>
                    {today.length === 0 ? (
                        <Empty>
                            {t("No doses today.", "আজ কোনো ডোজ নেই।")}
                        </Empty>
                    ) : (
                        <ul className="divide-y divide-border">
                            {today.map((dose, index) => (
                                <li
                                    key={index}
                                    className="flex flex-wrap items-center justify-between gap-2 py-3 text-sm"
                                >
                                    <span>
                                        <span className="font-medium text-foreground">
                                            {dose.name} {dose.dosage}
                                        </span>
                                        <span className="block text-muted-foreground">
                                            {dose.time}
                                        </span>
                                    </span>
                                    <Badge
                                        variant={
                                            dose.status === "Missed"
                                                ? "destructive"
                                                : "outline"
                                        }
                                    >
                                        {statusName[dose.status]}
                                    </Badge>
                                </li>
                            ))}
                        </ul>
                    )}
                </Panel>

                <Panel title={t("Medicine times", "ওষুধের সময়")}>
                    {medicines.length === 0 ? (
                        <Empty>
                            {t("No active medicines.", "চলমান কোনো ওষুধ নেই।")}
                        </Empty>
                    ) : (
                        <ul className="divide-y divide-border">
                            {medicines.map((medicine) => (
                                <li key={medicine.id} className="py-3 text-sm">
                                    <p className="font-medium text-foreground">
                                        {medicine.name}
                                    </p>
                                    <p className="text-muted-foreground">
                                        {[
                                            medicine.dosage,
                                            medicine.times
                                                .map(clock)
                                                .join(", "),
                                            medicine.end_date &&
                                                `${t("until", "পর্যন্ত")} ${date(medicine.end_date)}`,
                                        ]
                                            .filter(Boolean)
                                            .join(" · ")}
                                    </p>
                                    {medicine.instructions && (
                                        <p className="text-muted-foreground">
                                            {medicine.instructions}
                                        </p>
                                    )}
                                </li>
                            ))}
                        </ul>
                    )}
                </Panel>

                <Panel title={t("Active prescriptions", "চলমান প্রেসক্রিপশন")}>
                    {prescriptions.length === 0 ? (
                        <Empty>
                            {t(
                                "No active prescriptions.",
                                "চলমান কোনো প্রেসক্রিপশন নেই।",
                            )}
                        </Empty>
                    ) : (
                        <ul className="divide-y divide-border">
                            {prescriptions.map((prescription) => (
                                <li
                                    key={prescription.uuid}
                                    className="flex flex-wrap items-center justify-between gap-3 py-3 text-sm"
                                >
                                    <span>
                                        <span className="font-medium text-foreground">
                                            {prescription.doctor ??
                                                prescription.number}
                                        </span>
                                        <span className="block text-muted-foreground">
                                            {date(prescription.issued_on)}
                                            {prescription.followup_date &&
                                                ` · ${t("next visit", "পরবর্তী সাক্ষাৎ")} ${date(prescription.followup_date)}`}
                                        </span>
                                    </span>
                                    <Button size="sm" variant="outline" asChild>
                                        <a
                                            href={route(
                                                "eprescription.pdf",
                                                prescription.uuid,
                                            )}
                                            target="_blank"
                                            rel="noreferrer"
                                        >
                                            <FileText
                                                className="size-4"
                                                aria-hidden="true"
                                            />
                                            {t("Open", "খুলুন")}
                                        </a>
                                    </Button>
                                </li>
                            ))}
                        </ul>
                    )}
                </Panel>
            </div>
        </AppLayout>
    );
}
