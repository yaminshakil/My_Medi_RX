import AdherenceCalendar from "@/Components/patient/adherence-calendar";
import AlertsSwitch from "@/Components/patient/alerts-switch";
import DoseList, { type Dose } from "@/Components/patient/dose-list";
import MedicineForm from "@/Components/patient/medicine-form";
import MedicineRow, {
    type Medicine,
    runsLow,
} from "@/Components/patient/medicine-row";
import PhotoScan from "@/Components/patient/photo-scan";
import QrScan from "@/Components/patient/qr-scan";
import {
    Empty,
    Loading,
    type Message,
    Notice,
    PageIntro,
    Panel,
    ProfileNeeded,
} from "@/Components/patient/ui";
import { Button } from "@/Components/ui/button";
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from "@/Components/ui/dialog";
import AppLayout from "@/Layouts/app-layout";
import { useText } from "@/lib/bilingual";
import { patientData, problem, send } from "@/lib/patient-api";
import { Head } from "@inertiajs/react";
import { Camera, Keyboard, Pill, QrCode, TriangleAlert } from "lucide-react";
import { useCallback, useEffect, useState } from "react";

type Adding = "qr" | "photo" | "hand" | null;

type Props = {
    hasProfile: boolean;
    photoReading: boolean;
    pushKey: string | null;
};

const REFRESH_EVERY = 60_000;

export default function Medicines({
    hasProfile,
    photoReading,
    pushKey,
}: Props) {
    const text = useText();
    const { t, number } = text;
    const [doses, setDoses] = useState<Dose[] | null>(null);
    const [medicines, setMedicines] = useState<Medicine[]>([]);
    const [adding, setAdding] = useState<Adding>(null);
    const [scanned, setScanned] = useState<string | null>(() =>
        new URLSearchParams(window.location.search).get("scan"),
    );
    const [busy, setBusy] = useState(false);
    const [message, setMessage] = useState<Message>(null);
    const [version, setVersion] = useState(0);

    const load = useCallback(async () => {
        const [dashboard, all] = await Promise.all([
            patientData<{ data: { today: Dose[] } }>("medicines"),
            patientData<{ data: Medicine[] }>("medicines/all", {
                params: { per_page: 100 },
            }),
        ]);
        setDoses(dashboard.data.today);
        setMedicines(all.data);
        setVersion((current) => current + 1);
    }, []);

    const [loadFailed, setLoadFailed] = useState(false);

    useEffect(() => {
        if (!hasProfile) {
            return;
        }

        const refresh = () =>
            load()
                .then(() => setLoadFailed(false))
                .catch(() => setLoadFailed(true));
        void refresh();
        const timer = setInterval(refresh, REFRESH_EVERY);
        // A dose answered on the lock screen shows as soon as the page is seen again.
        window.addEventListener("focus", refresh);

        return () => {
            clearInterval(timer);
            window.removeEventListener("focus", refresh);
        };
    }, [hasProfile, load]);

    const run = async (action: () => Promise<unknown>, done?: string) => {
        setBusy(true);
        setMessage(null);

        try {
            await action();
            await load();

            if (done) {
                setMessage({ kind: "good", text: done });
            }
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

    const prescriptionAdded = (added: number, needTimes: number) => {
        setAdding(null);
        setScanned(null);
        // Opening the page again must not ask about the same prescription.
        window.history.replaceState(
            window.history.state,
            "",
            window.location.pathname,
        );

        if (added === 0) {
            void run(
                async () => undefined,
                t(
                    "This prescription is already in your medicines.",
                    "এই প্রেসক্রিপশন আগেই যোগ করা আছে।",
                ),
            );
            return;
        }

        void run(
            async () => undefined,
            needTimes > 0
                ? t(
                      `Medicines added: ${added}. Set the times below for the ones without a time (${needTimes}).`,
                      `${number(added)}টি ওষুধ যোগ হয়েছে। নিচে ${number(needTimes)}টির সময় ঠিক করে দিন।`,
                  )
                : t(
                      `Medicines added with their times: ${added}.`,
                      `${number(added)}টি ওষুধ সময়সহ যোগ হয়েছে।`,
                  ),
        );
    };

    const addScanned = async () => {
        setBusy(true);

        try {
            const { data } = await send<{
                data: { added: number; needs_schedule: number[] };
            }>("scan/qr", { qr_token: scanned });
            prescriptionAdded(data.added, data.needs_schedule.length);
        } catch (error) {
            setBusy(false);
            setMessage({
                kind: "bad",
                text: problem(
                    error,
                    text,
                    t(
                        "This prescription could not be added.",
                        "এই প্রেসক্রিপশন যোগ করা যায়নি।",
                    ),
                ),
            });
        }
    };

    const isCurrent = ({ status }: Medicine) =>
        status === "active" || status === "paused";
    const current = medicines.filter(isCurrent);
    const past = medicines.filter((medicine) => !isCurrent(medicine));
    const low = current.filter(runsLow);
    const taken = doses?.filter(({ status }) => status === "taken").length ?? 0;
    const title = t("My medicines", "আমার ওষুধ");
    const ways = [
        {
            kind: "qr",
            icon: QrCode,
            name: t("Scan QR code", "QR কোড স্ক্যান"),
            hint: t("From a Medi RX doctor", "মেডি আরএক্স ডাক্তারের"),
        },
        {
            kind: "photo",
            icon: Camera,
            name: t("Photo of paper", "কাগজের ছবি"),
            hint: photoReading
                ? t("Printed or handwritten", "ছাপা বা হাতে লেখা")
                : t("Not available yet", "এখনো চালু হয়নি"),
        },
        {
            kind: "hand",
            icon: Keyboard,
            name: t("Type it in", "লিখে যোগ করুন"),
            hint: t("Any medicine", "যেকোনো ওষুধ"),
        },
    ] as const;

    return (
        <AppLayout breadcrumbs={[{ title, href: "/patient/medicines" }]}>
            <Head title={title} />
            <div className="flex flex-1 flex-col gap-6 p-4 md:p-6">
                <PageIntro icon={Pill} title={title}>
                    {t(
                        "Today’s doses, what is left in the box, and how regular you are.",
                        "আজকের ডোজ, কত ওষুধ বাকি আছে এবং আপনি কতটা নিয়মিত।",
                    )}
                </PageIntro>

                {!hasProfile ? (
                    <ProfileNeeded />
                ) : (
                    <>
                        <Notice message={message} />
                        {loadFailed && (
                            <Notice
                                message={{
                                    kind: "bad",
                                    text: t(
                                        "Your medicines could not be loaded. Check your internet connection.",
                                        "আপনার ওষুধ লোড করা যায়নি। ইন্টারনেট সংযোগ দেখুন।",
                                    ),
                                }}
                            />
                        )}

                        {scanned && (
                            <Panel
                                title={t(
                                    "Add this prescription?",
                                    "এই প্রেসক্রিপশনটি যোগ করবেন?",
                                )}
                                hint={t(
                                    "All its medicines are added with their times.",
                                    "এর সব ওষুধ সময়সহ যোগ হবে।",
                                )}
                            >
                                <div className="flex flex-wrap gap-2">
                                    <Button
                                        type="button"
                                        disabled={busy}
                                        onClick={addScanned}
                                    >
                                        {t(
                                            "Add to my medicines",
                                            "আমার ওষুধে যোগ করুন",
                                        )}
                                    </Button>
                                    <Button asChild variant="outline">
                                        <a
                                            href={`/prescriptions/qr/${encodeURIComponent(scanned)}/pdf`}
                                            target="_blank"
                                            rel="noopener noreferrer"
                                        >
                                            {t(
                                                "See the prescription",
                                                "প্রেসক্রিপশন দেখুন",
                                            )}
                                        </a>
                                    </Button>
                                </div>
                            </Panel>
                        )}

                        {low.length > 0 && (
                            <p
                                role="alert"
                                className="flex gap-2 rounded-lg border border-amber-300 bg-amber-50 p-3 text-sm text-amber-950 dark:border-amber-800 dark:bg-amber-950 dark:text-amber-100"
                            >
                                <TriangleAlert
                                    className="mt-0.5 size-4 shrink-0"
                                    aria-hidden="true"
                                />
                                <span>
                                    {t(
                                        "Running low, buy soon:",
                                        "ফুরিয়ে আসছে, কিনে নিন:",
                                    )}{" "}
                                    {low
                                        .map(
                                            (medicine) =>
                                                `${medicine.medicine_name} (${number(medicine.remaining_quantity ?? 0)})`,
                                        )
                                        .join(", ")}
                                </span>
                            </p>
                        )}

                        <div className="grid gap-6 xl:grid-cols-[minmax(0,1.4fr)_minmax(20rem,1fr)]">
                            <div className="grid min-w-0 content-start gap-6">
                                <Panel
                                    title={t("Today", "আজ")}
                                    hint={
                                        doses?.length
                                            ? t(
                                                  `${taken} of ${doses.length} taken`,
                                                  `${number(doses.length)}টির মধ্যে ${number(taken)}টি নেওয়া হয়েছে`,
                                              )
                                            : undefined
                                    }
                                >
                                    {doses === null ? (
                                        !loadFailed && <Loading />
                                    ) : doses.length === 0 ? (
                                        <Empty>
                                            {current.length > 0
                                                ? t(
                                                      "No more doses today.",
                                                      "আজ আর কোনো ডোজ নেই।",
                                                  )
                                                : t(
                                                      "No doses today. Add a medicine to get started.",
                                                      "আজ কোনো ডোজ নেই। শুরু করতে একটি ওষুধ যোগ করুন।",
                                                  )}
                                        </Empty>
                                    ) : (
                                        <DoseList
                                            doses={doses}
                                            busy={busy}
                                            run={run}
                                        />
                                    )}
                                </Panel>

                                <Panel
                                    title={t("Add a medicine", "ওষুধ যোগ করুন")}
                                >
                                    <div className="grid gap-3 sm:grid-cols-3">
                                        {ways.map((way) => (
                                            <button
                                                key={way.kind}
                                                type="button"
                                                disabled={
                                                    way.kind === "photo" &&
                                                    !photoReading
                                                }
                                                onClick={() =>
                                                    setAdding(way.kind)
                                                }
                                                className="flex items-center gap-3 rounded-lg border border-input p-3 text-left hover:border-primary disabled:cursor-not-allowed disabled:opacity-60 sm:flex-col sm:items-start"
                                            >
                                                <way.icon
                                                    className="size-6 shrink-0 text-primary"
                                                    aria-hidden="true"
                                                />
                                                <span>
                                                    <span className="block font-medium text-foreground">
                                                        {way.name}
                                                    </span>
                                                    <span className="text-xs text-muted-foreground">
                                                        {way.hint}
                                                    </span>
                                                </span>
                                            </button>
                                        ))}
                                    </div>
                                </Panel>

                                <Panel
                                    title={t(
                                        "Current medicines",
                                        "এখনকার ওষুধ",
                                    )}
                                >
                                    {current.length === 0 ? (
                                        <Empty>
                                            {t(
                                                "No medicines yet.",
                                                "এখনো কোনো ওষুধ নেই।",
                                            )}
                                        </Empty>
                                    ) : (
                                        <ul className="grid gap-3">
                                            {current.map((medicine) => (
                                                <MedicineRow
                                                    key={medicine.id}
                                                    medicine={medicine}
                                                    busy={busy}
                                                    run={run}
                                                />
                                            ))}
                                        </ul>
                                    )}
                                    {past.length > 0 && (
                                        <details className="mt-4 text-sm">
                                            <summary className="cursor-pointer text-muted-foreground">
                                                {t(
                                                    `Finished or stopped (${past.length})`,
                                                    `শেষ বা বন্ধ (${number(past.length)})`,
                                                )}
                                            </summary>
                                            <ul className="mt-2 grid gap-1 text-foreground">
                                                {past.map((medicine) => (
                                                    <li key={medicine.id}>
                                                        {medicine.medicine_name}{" "}
                                                        {medicine.strength} ·{" "}
                                                        {text.date(
                                                            medicine.start_date,
                                                        )}
                                                    </li>
                                                ))}
                                            </ul>
                                        </details>
                                    )}
                                </Panel>
                            </div>

                            <div className="grid min-w-0 content-start gap-6">
                                <AlertsSwitch pushKey={pushKey} />
                                <AdherenceCalendar version={version} />
                            </div>
                        </div>
                    </>
                )}
            </div>

            <Dialog
                open={adding !== null}
                onOpenChange={(open) => !open && setAdding(null)}
            >
                <DialogContent className="max-h-[92dvh] overflow-y-auto sm:max-w-xl">
                    <DialogHeader>
                        <DialogTitle>
                            {adding === "qr"
                                ? t(
                                      "Scan the prescription",
                                      "প্রেসক্রিপশন স্ক্যান",
                                  )
                                : adding === "photo"
                                  ? t(
                                        "Read a paper prescription",
                                        "কাগজের প্রেসক্রিপশন পড়ুন",
                                    )
                                  : t("Add a medicine", "ওষুধ যোগ করুন")}
                        </DialogTitle>
                        <DialogDescription className="sr-only">
                            {t(
                                "Add medicines to your list",
                                "আপনার তালিকায় ওষুধ যোগ করুন",
                            )}
                        </DialogDescription>
                    </DialogHeader>
                    {adding === "qr" && <QrScan onSaved={prescriptionAdded} />}
                    {adding === "photo" && (
                        <PhotoScan
                            onSaved={() => void load()}
                            onDone={() => setAdding(null)}
                        />
                    )}
                    {adding === "hand" && (
                        <MedicineForm
                            onSaved={() => {
                                setAdding(null);
                                void run(
                                    async () => undefined,
                                    t("Medicine added.", "ওষুধ যোগ হয়েছে।"),
                                );
                            }}
                            onCancel={() => setAdding(null)}
                        />
                    )}
                </DialogContent>
            </Dialog>
        </AppLayout>
    );
}
