import {
    ConfirmButton,
    Empty,
    Field,
    Loading,
    type Message,
    Notice,
    PageIntro,
    Panel,
    ProfileNeeded,
    fieldClass,
} from "@/Components/patient/ui";
import { Button } from "@/Components/ui/button";
import AppLayout from "@/Layouts/app-layout";
import { today, useText } from "@/lib/bilingual";
import { patientData, problem, send } from "@/lib/patient-api";
import { Head } from "@inertiajs/react";
import { CloudUpload, FileDown, FileText, Printer } from "lucide-react";
import { useCallback, useEffect, useState } from "react";

type Backup = {
    id: number;
    is_automatic: boolean;
    created_at: string;
    summary: {
        medicines: number;
        doses: number;
        vaccinations: number;
        prescriptions?: number;
    };
};

export default function Records({ hasProfile }: { hasProfile: boolean }) {
    const text = useText();
    const { t, number, dateTime } = text;
    const [from, setFrom] = useState("");
    const [to, setTo] = useState("");
    const [backups, setBackups] = useState<Backup[] | null>(null);
    const [busy, setBusy] = useState(false);
    const [message, setMessage] = useState<Message>(null);

    const load = useCallback(async () => {
        const { data } = await patientData<{ data: Backup[] }>("backups");
        setBackups(data);
    }, []);

    useEffect(() => {
        if (hasProfile) {
            load().catch(() => setBackups([]));
        }
    }, [hasProfile, load]);

    const run = async (action: () => Promise<string>) => {
        setBusy(true);
        setMessage(null);

        try {
            const done = await action();
            await load();
            setMessage({ kind: "good", text: done });
        } catch (error) {
            setMessage({
                kind: "bad",
                text: problem(
                    error,
                    text,
                    t(
                        "That did not work. Try again.",
                        "কাজটি হয়নি। আবার চেষ্টা করুন।",
                    ),
                ),
            });
        } finally {
            setBusy(false);
        }
    };

    const restore = (backup: Backup) =>
        run(async () => {
            const { data } = await send<{
                data: Record<
                    "medicines" | "doses" | "children" | "vaccinations",
                    number
                >;
            }>(`backups/${backup.id}/restore`);

            return t(
                `Restored. Brought back: ${data.medicines} medicines, ${data.doses} doses, ${data.vaccinations} vaccinations.`,
                `ফিরিয়ে আনা হয়েছে: ${number(data.medicines)}টি ওষুধ, ${number(data.doses)}টি ডোজ, ${number(data.vaccinations)}টি টিকা।`,
            );
        });

    const report = (format: "pdf" | "print") => {
        const query = new URLSearchParams({ format });

        if (from) {
            query.set("from", from);
        }

        if (to) {
            query.set("to", to);
        }

        return `/patient/data/report?${query}`;
    };

    const badDates = Boolean(from && to && from > to);
    const title = t("Reports & backup", "রিপোর্ট ও ব্যাকআপ");

    return (
        <AppLayout breadcrumbs={[{ title, href: "/patient/records" }]}>
            <Head title={title} />
            <div className="flex max-w-4xl flex-1 flex-col gap-6 p-4 md:p-6">
                <PageIntro icon={FileText} title={title}>
                    {t(
                        "Download your health history to show a doctor, and keep a safe copy of it.",
                        "ডাক্তারকে দেখাতে স্বাস্থ্যের ইতিহাস ডাউনলোড করুন এবং নিরাপদ কপি রাখুন।",
                    )}
                </PageIntro>

                {!hasProfile ? (
                    <ProfileNeeded />
                ) : (
                    <>
                        <Panel
                            title={t("Health report", "স্বাস্থ্য রিপোর্ট")}
                            hint={t(
                                "Prescriptions, medicines, every dose taken or missed, and vaccinations. Leave the dates empty for everything.",
                                "প্রেসক্রিপশন, ওষুধ, নেওয়া ও বাদ পড়া সব ডোজ এবং টিকা। সবকিছু পেতে তারিখ খালি রাখুন।",
                            )}
                        >
                            <div className="grid max-w-md gap-4 sm:grid-cols-2">
                                <Field label={t("From", "থেকে")}>
                                    <input
                                        type="date"
                                        className={fieldClass}
                                        value={from}
                                        max={today()}
                                        onChange={(event) =>
                                            setFrom(event.target.value)
                                        }
                                    />
                                </Field>
                                <Field label={t("To", "পর্যন্ত")}>
                                    <input
                                        type="date"
                                        className={fieldClass}
                                        value={to}
                                        max={today()}
                                        onChange={(event) =>
                                            setTo(event.target.value)
                                        }
                                    />
                                </Field>
                            </div>
                            {badDates ? (
                                <p
                                    role="alert"
                                    className="mt-4 text-sm text-destructive"
                                >
                                    {t(
                                        "The first date must come before the second.",
                                        "প্রথম তারিখ দ্বিতীয়টির আগে হতে হবে।",
                                    )}
                                </p>
                            ) : (
                                <div className="mt-4 flex flex-wrap gap-2">
                                    <Button asChild>
                                        <a href={report("pdf")}>
                                            <FileDown
                                                className="size-4"
                                                aria-hidden="true"
                                            />
                                            {t(
                                                "Download PDF",
                                                "পিডিএফ ডাউনলোড",
                                            )}
                                        </a>
                                    </Button>
                                    <Button asChild variant="outline">
                                        <a
                                            href={report("print")}
                                            target="_blank"
                                            rel="noopener noreferrer"
                                        >
                                            <Printer
                                                className="size-4"
                                                aria-hidden="true"
                                            />
                                            {t("Print", "প্রিন্ট করুন")}
                                        </a>
                                    </Button>
                                </div>
                            )}
                            <p className="mt-3 text-xs text-muted-foreground">
                                {t(
                                    "If names or advice are written in Bangla, use Print: the PDF shows English letters only.",
                                    "নাম বা পরামর্শ বাংলায় লেখা থাকলে প্রিন্ট ব্যবহার করুন। পিডিএফে শুধু ইংরেজি অক্ষর দেখা যায়।",
                                )}
                            </p>
                        </Panel>

                        <Panel
                            title={t("Backup", "ব্যাকআপ")}
                            hint={t(
                                "An encrypted copy of your profile, medicines, dose history and vaccinations, with a list of your prescriptions and documents. Sign in on any phone or computer to restore it. A copy is also made every week when something changed; the newest five are kept. They are kept on this website, so download one now and then and keep it somewhere safe.",
                                "আপনার প্রোফাইল, ওষুধ, ডোজের ইতিহাস ও টিকার এনক্রিপ্ট করা কপি, সাথে প্রেসক্রিপশন ও ডকুমেন্টের তালিকা। যেকোনো ফোন বা কম্পিউটারে লগইন করে ফিরিয়ে আনা যায়। কিছু বদলালে প্রতি সপ্তাহে নিজে থেকেও কপি হয়; সবচেয়ে নতুন পাঁচটি রাখা হয়। এগুলো এই ওয়েবসাইটেই থাকে, তাই মাঝে মাঝে একটি ডাউনলোড করে নিরাপদ জায়গায় রাখুন।",
                            )}
                            action={
                                <Button
                                    type="button"
                                    disabled={busy}
                                    onClick={() =>
                                        run(async () => {
                                            await send("backups");

                                            return t(
                                                "Backup saved.",
                                                "ব্যাকআপ সেভ হয়েছে।",
                                            );
                                        })
                                    }
                                >
                                    <CloudUpload
                                        className="size-4"
                                        aria-hidden="true"
                                    />
                                    {t("Back up now", "এখনই ব্যাকআপ নিন")}
                                </Button>
                            }
                        >
                            <Notice message={message} />
                            <div className="mt-3">
                                {backups === null ? (
                                    <Loading />
                                ) : backups.length === 0 ? (
                                    <Empty>
                                        {t(
                                            "No backup yet.",
                                            "এখনো কোনো ব্যাকআপ নেই।",
                                        )}
                                    </Empty>
                                ) : (
                                    <ul className="grid gap-3">
                                        {backups.map((backup) => (
                                            <li
                                                key={backup.id}
                                                className="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-sidebar-border/70 p-3 text-sm"
                                            >
                                                <span>
                                                    <span className="font-medium text-foreground">
                                                        {dateTime(
                                                            backup.created_at,
                                                        )}
                                                        {backup.is_automatic &&
                                                            ` · ${t("automatic", "স্বয়ংক্রিয়")}`}
                                                    </span>
                                                    <span className="block text-muted-foreground">
                                                        {t(
                                                            `${backup.summary.medicines} medicines, ${backup.summary.doses} doses, ${backup.summary.vaccinations} vaccinations, ${backup.summary.prescriptions ?? 0} prescriptions`,
                                                            `${number(backup.summary.medicines)}টি ওষুধ, ${number(backup.summary.doses)}টি ডোজ, ${number(backup.summary.vaccinations)}টি টিকা, ${number(backup.summary.prescriptions ?? 0)}টি প্রেসক্রিপশন`,
                                                        )}
                                                    </span>
                                                </span>
                                                <span className="flex flex-wrap gap-2">
                                                    <Button
                                                        asChild
                                                        size="sm"
                                                        variant="outline"
                                                    >
                                                        <a
                                                            href={`/patient/data/backups/${backup.id}/download`}
                                                        >
                                                            {t(
                                                                "Download",
                                                                "ডাউনলোড",
                                                            )}
                                                        </a>
                                                    </Button>
                                                    <ConfirmButton
                                                        question={t(
                                                            "Put medicines back to this day?",
                                                            "ওষুধ এই দিনের মতো করবেন?",
                                                        )}
                                                        disabled={busy}
                                                        onConfirm={() =>
                                                            restore(backup)
                                                        }
                                                    >
                                                        {t(
                                                            "Restore",
                                                            "ফিরিয়ে আনুন",
                                                        )}
                                                    </ConfirmButton>
                                                    <ConfirmButton
                                                        question={t(
                                                            "Delete for good?",
                                                            "একেবারে মুছবেন?",
                                                        )}
                                                        disabled={busy}
                                                        onConfirm={() =>
                                                            run(async () => {
                                                                await send(
                                                                    `backups/${backup.id}`,
                                                                    {},
                                                                    "delete",
                                                                );

                                                                return t(
                                                                    "Backup deleted.",
                                                                    "ব্যাকআপ মুছে ফেলা হয়েছে।",
                                                                );
                                                            })
                                                        }
                                                    >
                                                        {t("Delete", "মুছুন")}
                                                    </ConfirmButton>
                                                </span>
                                            </li>
                                        ))}
                                    </ul>
                                )}
                            </div>
                        </Panel>
                    </>
                )}
            </div>
        </AppLayout>
    );
}
