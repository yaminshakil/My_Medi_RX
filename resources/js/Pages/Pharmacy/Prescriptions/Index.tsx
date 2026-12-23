import FlashBanner from "@/Components/hospital/FlashBanner";
import { type Paginated } from "@/Components/hospital/page-header";
import InputError from "@/Components/input-error";
import { Pagination } from "@/Components/pagination";
import {
    Empty,
    Field,
    PageIntro,
    Panel,
    fieldClass,
} from "@/Components/patient/ui";
import { StatusTag } from "@/Components/pharmacy/labels";
import QrCamera from "@/Components/qr-camera";
import { Button } from "@/Components/ui/button";
import {
    Dialog,
    DialogContent,
    DialogHeader,
    DialogTitle,
} from "@/Components/ui/dialog";
import AppLayout from "@/Layouts/app-layout";
import { useText } from "@/lib/bilingual";
import { cn } from "@/lib/utils";
import { Head, Link, router, useForm, usePoll } from "@inertiajs/react";
import { ClipboardList, QrCode } from "lucide-react";
import { type FormEvent, useEffect, useRef, useState } from "react";

type Order = {
    id: number;
    number: string | null;
    status: string;
    received_at: string;
    patient: string | null;
    phone: string | null;
    doctor: string | null;
};

const REFRESH_EVERY = 30_000;

function FindById() {
    const { t } = useText();
    const { data, setData, post, processing, errors } = useForm({
        number: "",
        mobile_digits: "",
    });

    const find = (event: FormEvent) => {
        event.preventDefault();
        post(route("pharmacy.prescriptions.lookup"), { preserveScroll: true });
    };

    return (
        <form onSubmit={find} className="grid gap-4 md:grid-cols-3">
            <Field label={t("Prescription ID", "প্রেসক্রিপশন আইডি")}>
                <input
                    required
                    className={fieldClass}
                    value={data.number}
                    onChange={(event) => setData("number", event.target.value)}
                    placeholder="PRS-20261222-0001"
                />
                <InputError message={errors.number} />
            </Field>
            <Field
                label={t(
                    "Last 4 digits of patient’s mobile",
                    "রোগীর মোবাইলের শেষ ৪ সংখ্যা",
                )}
                hint={t(
                    "Only needed if the patient has not sent it to you.",
                    "রোগী আপনাকে না পাঠিয়ে থাকলে তবেই লাগবে।",
                )}
            >
                <input
                    inputMode="numeric"
                    maxLength={4}
                    className={fieldClass}
                    value={data.mobile_digits}
                    onChange={(event) =>
                        setData("mobile_digits", event.target.value)
                    }
                />
                <InputError message={errors.mobile_digits} />
            </Field>
            <Button
                type="submit"
                disabled={processing}
                className="md:mt-6 md:justify-self-start"
            >
                {t("Open prescription", "প্রেসক্রিপশন খুলুন")}
            </Button>
        </form>
    );
}

/** Opens a prescription from the QR code printed on it. */
function ScanDialog({ onClose }: { onClose: () => void }) {
    const { t } = useText();
    const [code, setCode] = useState("");
    const [error, setError] = useState("");
    const busy = useRef(false);

    const open = (scanned: string) => {
        if (busy.current) {
            return;
        }

        busy.current = true;
        router.post(
            route("pharmacy.prescriptions.lookup"),
            { code: scanned },
            {
                onError: (errors) => {
                    setError(errors.code ?? Object.values(errors)[0]);
                    // A moment to move the camera away from the refused code.
                    setTimeout(() => (busy.current = false), 2500);
                },
            },
        );
    };

    return (
        <Dialog open onOpenChange={onClose}>
            <DialogContent
                className="max-h-[90dvh] overflow-y-auto"
                aria-describedby={undefined}
            >
                <DialogHeader>
                    <DialogTitle>
                        {t("Scan prescription", "প্রেসক্রিপশন স্ক্যান করুন")}
                    </DialogTitle>
                </DialogHeader>
                <QrCamera onFound={open} />
                <form
                    className="grid gap-3"
                    onSubmit={(event) => {
                        event.preventDefault();
                        open(code);
                    }}
                >
                    <Field label={t("Code or link", "কোড বা লিংক")}>
                        <input
                            required
                            className={fieldClass}
                            value={code}
                            onChange={(event) => setCode(event.target.value)}
                        />
                    </Field>
                    <InputError message={error} />
                    <Button type="submit" className="justify-self-end">
                        {t("Open prescription", "প্রেসক্রিপশন খুলুন")}
                    </Button>
                </form>
            </DialogContent>
        </Dialog>
    );
}

export default function Index({
    orders,
    counts,
    filters,
    scan,
}: {
    orders: Paginated<Order>;
    counts: Record<string, number>;
    filters: { status: string; search: string };
    scan: string | null;
}) {
    const { t, dateTime, number } = useText();
    const [scanning, setScanning] = useState(false);
    const url = route("pharmacy.prescriptions.index");
    const title = t("Prescription orders", "প্রেসক্রিপশন অর্ডার");
    const count = (...statuses: string[]) =>
        statuses.reduce((sum, status) => sum + Number(counts[status] ?? 0), 0);

    // The phone's own camera brought the code; it is used once, so going back does not reopen it.
    useEffect(() => {
        if (scan) {
            router.post(
                route("pharmacy.prescriptions.lookup"),
                { code: scan },
                { replace: true },
            );
        }
    }, [scan]);

    usePoll(REFRESH_EVERY, { only: ["orders", "counts"] });

    const tabs: [string, string, number][] = [
        ["open", t("To do", "করতে হবে"), count("received", "processing")],
        ["received", t("Pending", "অপেক্ষমাণ"), count("received")],
        ["processing", t("Processing", "প্রস্তুত হচ্ছে"), count("processing")],
        ["dispensed", t("Dispensed", "দেওয়া হয়েছে"), count("dispensed")],
        ["cancelled", t("Cancelled", "বাতিল"), count("cancelled")],
        ["all", t("All", "সব"), count(...Object.keys(counts))],
    ];
    const show = (status: string, search: string) =>
        router.get(url, {
            ...(status === "open" ? {} : { status }),
            ...(search ? { search } : {}),
        });

    return (
        <AppLayout breadcrumbs={[{ title, href: url }]}>
            <Head title={title} />
            <div className="grid gap-6 p-4 md:p-6">
                <PageIntro icon={ClipboardList} title={title}>
                    {t(
                        "Prescriptions patients sent to you, and those you open at the counter.",
                        "রোগীর পাঠানো ও কাউন্টারে খোলা প্রেসক্রিপশন।",
                    )}
                </PageIntro>
                <FlashBanner errorKeys={["code"]} />
                <Panel
                    title={t("Patient at the counter", "কাউন্টারে রোগী এসেছেন")}
                    action={
                        <Button onClick={() => setScanning(true)}>
                            <QrCode className="size-4" aria-hidden="true" />
                            {t("Scan QR code", "QR কোড স্ক্যান")}
                        </Button>
                    }
                >
                    <FindById />
                </Panel>
                <Panel>
                    <div className="mb-4 flex flex-wrap gap-2">
                        {tabs.map(([status, label, total]) => (
                            <button
                                key={status}
                                type="button"
                                aria-pressed={filters.status === status}
                                onClick={() => show(status, filters.search)}
                                className={cn(
                                    "rounded-full border px-3 py-1.5 text-sm",
                                    filters.status === status
                                        ? "border-primary bg-primary text-primary-foreground"
                                        : "hover:bg-muted",
                                )}
                            >
                                {label} ({number(total)})
                            </button>
                        ))}
                    </div>
                    <form
                        className="mb-4 flex gap-2"
                        onSubmit={(event) => {
                            event.preventDefault();
                            show(
                                filters.status,
                                String(
                                    new FormData(event.currentTarget).get(
                                        "search",
                                    ),
                                ),
                            );
                        }}
                    >
                        <input
                            name="search"
                            defaultValue={filters.search}
                            className={fieldClass}
                            aria-label={t("Search orders", "অর্ডার খুঁজুন")}
                            placeholder={t(
                                "Prescription ID, patient or mobile",
                                "প্রেসক্রিপশন আইডি, রোগী বা মোবাইল",
                            )}
                        />
                        <Button type="submit" variant="outline">
                            {t("Search", "খুঁজুন")}
                        </Button>
                    </form>
                    {orders.data.length === 0 ? (
                        <Empty>
                            {t(
                                "No prescriptions here.",
                                "এখানে কোনো প্রেসক্রিপশন নেই।",
                            )}
                        </Empty>
                    ) : (
                        <ul className="mb-4 divide-y">
                            {orders.data.map((order) => (
                                <li key={order.id}>
                                    <Link
                                        href={route(
                                            "pharmacy.prescriptions.show",
                                            order.id,
                                        )}
                                        className="flex flex-wrap items-center gap-x-4 gap-y-1 rounded-md px-2 py-3 hover:bg-muted"
                                    >
                                        <span className="min-w-48 flex-1">
                                            <span className="block font-medium">
                                                {order.patient ?? "—"}
                                            </span>
                                            <span className="block text-sm text-muted-foreground">
                                                {[order.number, order.doctor]
                                                    .filter(Boolean)
                                                    .join(" · ")}
                                            </span>
                                        </span>
                                        <span className="text-sm text-muted-foreground">
                                            {dateTime(order.received_at)}
                                        </span>
                                        <StatusTag status={order.status} />
                                    </Link>
                                </li>
                            ))}
                        </ul>
                    )}
                    <Pagination items={orders} />
                </Panel>
            </div>
            {scanning && <ScanDialog onClose={() => setScanning(false)} />}
        </AppLayout>
    );
}
