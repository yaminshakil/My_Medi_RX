import FlashBanner from "@/Components/hospital/FlashBanner";
import {
    Empty,
    Field,
    PageIntro,
    Panel,
    fieldClass,
} from "@/Components/patient/ui";
import { StatusTag, useDosageForm } from "@/Components/pharmacy/labels";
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
import { useWord } from "@/lib/words";
import { Head, router } from "@inertiajs/react";
import axios from "axios";
import { ClipboardList, Phone, Printer, Trash2 } from "lucide-react";
import { type FormEvent, useState } from "react";

type StockOption = {
    id: number;
    medicine_name: string;
    generic_name: string | null;
    strength: string | null;
    dosage_form: string | null;
    regular_price: string;
    discount_percentage: string;
    discount_min_quantity: number;
    discount_running: boolean;
    available: number;
    same_strength?: boolean;
};

type Medicine = {
    id: number;
    name: string | null;
    generic: string | null;
    type: string | null;
    strength: string | null;
    dosage: string | null;
    meal_time: string | null;
    duration: string | null;
    advice: string | null;
    stock: StockOption[];
};

type Order = {
    id: number;
    number: string;
    status: "received" | "processing" | "dispensed" | "cancelled";
    patient: string | null;
    phone: string | null;
    doctor: string | null;
    age: number | null;
    gender: string | null;
    received_at: string;
    processing_at: string | null;
    dispensed_at: string | null;
    cancelled_at: string | null;
    cancelled_by: "patient" | "pharmacy" | null;
    cancel_reason: string | null;
    issued_at: string | null;
    withdrawn: boolean;
    medicines: Medicine[];
    dispensed: { id: number; name: string; quantity: number }[];
};

type Line = { item: StockOption; quantity: string };

const unitPrice = (item: StockOption, quantity: number) => {
    const discount =
        item.discount_running && quantity >= item.discount_min_quantity
            ? Number(item.discount_percentage)
            : 0;

    return Math.round(Number(item.regular_price) * (100 - discount)) / 100;
};

/** Reason in English as the patient receives it, and in Bangla for the pharmacy. */
const CANCEL_REASONS: [string, string][] = [
    ["The medicine is out of stock", "ওষুধ স্টকে নেই"],
    ["The patient did not come", "রোগী আসেননি"],
    ["The prescription is not clear", "প্রেসক্রিপশন স্পষ্ট নয়"],
    ["The patient asked to cancel", "রোগী বাতিল করতে বলেছেন"],
    ["The pharmacy is closed", "ফার্মেসি বন্ধ"],
];

/** Chooses what is handed over. Each line takes stock from the shelf. */
function DispensePanel({
    order,
    currencySymbol,
}: {
    order: Order;
    currencySymbol: string;
}) {
    const { t, number } = useText();
    const dosageForm = useDosageForm();
    const [lines, setLines] = useState<Line[]>([]);
    const [search, setSearch] = useState("");
    const [found, setFound] = useState<StockOption[] | null>(null);
    const [problem, setProblem] = useState("");
    const [sending, setSending] = useState(false);
    const chosen = new Set(lines.map((line) => line.item.id));
    const total = lines.reduce(
        (sum, line) =>
            sum +
            unitPrice(line.item, Number(line.quantity)) * Number(line.quantity),
        0,
    );

    const add = (item: StockOption) =>
        !chosen.has(item.id) && setLines([...lines, { item, quantity: "" }]);
    const describe = (item: StockOption) =>
        [item.medicine_name, item.strength, dosageForm(item.dosage_form)]
            .filter(Boolean)
            .join(" · ");

    const find = async (event: FormEvent) => {
        event.preventDefault();
        setProblem("");

        try {
            const response = await axios.get<StockOption[]>(
                route("pharmacy.prescriptions.stock"),
                { params: { search } },
            );
            setFound(response.data);
        } catch {
            setProblem(
                t(
                    "The search did not work. Try again.",
                    "খোঁজা যায়নি। আবার চেষ্টা করুন।",
                ),
            );
        }
    };

    const dispense = (event: FormEvent) => {
        event.preventDefault();
        router.patch(
            route("pharmacy.prescriptions.dispense", order.id),
            {
                items: lines.map((line) => ({
                    inventory_item_id: line.item.id,
                    quantity: Number(line.quantity),
                })),
            },
            {
                preserveScroll: true,
                onStart: () => setSending(true),
                onFinish: () => setSending(false),
                onError: (errors) => setProblem(Object.values(errors)[0]),
            },
        );
    };

    const Option = ({ item }: { item: StockOption }) => (
        <Button
            type="button"
            size="sm"
            variant="outline"
            className="h-auto max-w-full justify-start py-1.5 text-left whitespace-normal"
            disabled={chosen.has(item.id) || item.available === 0}
            onClick={() => add(item)}
        >
            {describe(item)} (
            {item.available === 0
                ? t("expired", "মেয়াদ শেষ")
                : `${number(item.available)} ${t("in stock", "স্টকে")}`}
            )
        </Button>
    );

    return (
        <Panel
            title={t("Dispense medicines", "ওষুধ দিন")}
            hint={t(
                "Choose the medicine you hand over and count the units. Stock goes down by itself.",
                "যে ওষুধ দিচ্ছেন তা বেছে সংখ্যা লিখুন। স্টক নিজে থেকেই কমবে।",
            )}
        >
            <ul className="mb-5 grid gap-4">
                {order.medicines.map((medicine) => (
                    <li key={medicine.id}>
                        <p className="mb-1.5 text-sm font-medium">
                            {[medicine.name, medicine.strength]
                                .filter(Boolean)
                                .join(" ")}
                        </p>
                        {medicine.stock.length === 0 ? (
                            <p className="text-sm text-muted-foreground">
                                {t(
                                    "Not found in your stock. Search below for another brand.",
                                    "আপনার স্টকে নেই। অন্য ব্র্যান্ড নিচে খুঁজুন।",
                                )}
                            </p>
                        ) : (
                            <div className="flex flex-wrap gap-2">
                                {medicine.stock.map((item) => (
                                    <Option key={item.id} item={item} />
                                ))}
                            </div>
                        )}
                        {medicine.stock.length > 0 &&
                            medicine.strength &&
                            !medicine.stock.some(
                                (item) => item.same_strength,
                            ) && (
                                <p className="mt-1.5 text-sm text-amber-800 dark:text-amber-200">
                                    {t(
                                        "Check the strength: none of these is recorded with the prescribed strength.",
                                        "শক্তি মিলিয়ে নিন: প্রেসক্রিপশনের শক্তির সঙ্গে এগুলোর কোনোটি মেলে না।",
                                    )}
                                </p>
                            )}
                    </li>
                ))}
            </ul>
            <form onSubmit={find} className="mb-3 flex gap-2">
                <input
                    required
                    minLength={2}
                    className={fieldClass}
                    value={search}
                    onChange={(event) => setSearch(event.target.value)}
                    aria-label={t("Search your stock", "আপনার স্টকে খুঁজুন")}
                    placeholder={t(
                        "Search your stock by brand or generic",
                        "ব্র্যান্ড বা জেনেরিক দিয়ে স্টকে খুঁজুন",
                    )}
                />
                <Button type="submit" variant="outline">
                    {t("Search", "খুঁজুন")}
                </Button>
            </form>
            {found && (
                <div className="mb-5 flex flex-wrap gap-2">
                    {found.length === 0 ? (
                        <Empty>
                            {t("Nothing in stock.", "স্টকে কিছু নেই।")}
                        </Empty>
                    ) : (
                        found.map((item) => (
                            <Option key={item.id} item={item} />
                        ))
                    )}
                </div>
            )}
            <form onSubmit={dispense} className="grid gap-3 border-t pt-4">
                {lines.length === 0 && (
                    <Empty>
                        {t("Nothing chosen yet.", "এখনো কিছু বাছাই করা হয়নি।")}
                    </Empty>
                )}
                {lines.map((line, index) => (
                    <div
                        key={line.item.id}
                        className="flex flex-wrap items-center gap-3"
                    >
                        <span className="min-w-40 flex-1 text-sm font-medium">
                            {describe(line.item)}
                        </span>
                        <input
                            type="number"
                            required
                            min={1}
                            max={line.item.available}
                            className={cn(fieldClass, "w-28")}
                            aria-label={`${t("Units of", "ইউনিট:")} ${line.item.medicine_name}`}
                            placeholder={t("Units", "ইউনিট")}
                            value={line.quantity}
                            onChange={(event) =>
                                setLines(
                                    lines.map((other, position) =>
                                        position === index
                                            ? {
                                                  ...other,
                                                  quantity: event.target.value,
                                              }
                                            : other,
                                    ),
                                )
                            }
                        />
                        <span className="w-24 text-right text-sm tabular-nums">
                            {currencySymbol}
                            {(
                                unitPrice(line.item, Number(line.quantity)) *
                                Number(line.quantity)
                            ).toFixed(2)}
                        </span>
                        <Button
                            type="button"
                            size="icon"
                            variant="ghost"
                            aria-label={`${t("Remove", "সরান")} ${line.item.medicine_name}`}
                            onClick={() =>
                                setLines(
                                    lines.filter(
                                        (_, position) => position !== index,
                                    ),
                                )
                            }
                        >
                            <Trash2 className="size-4" />
                        </Button>
                    </div>
                ))}
                {problem && (
                    <p
                        role="alert"
                        className="text-sm text-red-700 dark:text-red-300"
                    >
                        {problem}
                    </p>
                )}
                {lines.length > 0 && (
                    <div className="flex flex-wrap items-center justify-between gap-3">
                        <p className="font-semibold">
                            {t("Total", "মোট")}: {currencySymbol}
                            {total.toFixed(2)}
                        </p>
                        <Button type="submit" disabled={sending}>
                            {t("Hand over and finish", "ওষুধ দিয়ে শেষ করুন")}
                        </Button>
                    </div>
                )}
            </form>
        </Panel>
    );
}

export default function Show({
    order,
    currencySymbol,
}: {
    order: Order;
    currencySymbol: string;
}) {
    const { t, dateTime, date, number } = useText();
    const word = useWord();
    const [cancelling, setCancelling] = useState(false);
    const [other, setOther] = useState(false);
    const open = order.status === "received" || order.status === "processing";
    const steps = [
        [t("Received", "এসেছে"), order.received_at],
        [t("Preparing since", "প্রস্তুত শুরু"), order.processing_at],
        [t("Dispensed", "দেওয়া হয়েছে"), order.dispensed_at],
        [t("Cancelled", "বাতিল"), order.cancelled_at],
    ] as const;

    const cancel = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        router.patch(
            route("pharmacy.prescriptions.cancel", order.id),
            Object.fromEntries(new FormData(event.currentTarget)),
            {
                preserveScroll: true,
                onFinish: () => setCancelling(false),
            },
        );
    };

    return (
        <AppLayout
            breadcrumbs={[
                {
                    title: t("Prescription orders", "প্রেসক্রিপশন অর্ডার"),
                    href: route("pharmacy.prescriptions.index"),
                },
                {
                    title: order.number,
                    href: route("pharmacy.prescriptions.show", order.id),
                },
            ]}
        >
            <Head title={order.number} />
            <div className="grid gap-6 p-4 md:p-6">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <PageIntro icon={ClipboardList} title={order.number}>
                        <StatusTag status={order.status} />
                    </PageIntro>
                    <div className="flex flex-wrap gap-2">
                        {order.status === "received" && (
                            <Button
                                onClick={() =>
                                    router.patch(
                                        route(
                                            "pharmacy.prescriptions.process",
                                            order.id,
                                        ),
                                        {},
                                        { preserveScroll: true },
                                    )
                                }
                            >
                                {t("Start preparing", "প্রস্তুত শুরু করুন")}
                            </Button>
                        )}
                        {open && (
                            <Button
                                variant="outline"
                                onClick={() => {
                                    setOther(false);
                                    setCancelling(true);
                                }}
                            >
                                {t("Cancel order", "অর্ডার বাতিল")}
                            </Button>
                        )}
                        {order.status === "dispensed" && (
                            <Button asChild variant="outline">
                                <a
                                    href={route(
                                        "pharmacy.prescriptions.bill",
                                        order.id,
                                    )}
                                    target="_blank"
                                    rel="noreferrer"
                                >
                                    <Printer
                                        className="size-4"
                                        aria-hidden="true"
                                    />
                                    {t("Open bill", "বিল খুলুন")}
                                </a>
                            </Button>
                        )}
                    </div>
                </div>
                <FlashBanner errorKeys={["order", "reason"]} />
                {order.withdrawn && (
                    <p
                        role="alert"
                        className="rounded-lg border border-amber-300 bg-amber-50 p-3 text-sm text-amber-900 dark:border-amber-800 dark:bg-amber-950 dark:text-amber-100"
                    >
                        {t(
                            "The doctor has removed this prescription. Ask the doctor before giving any medicine.",
                            "ডাক্তার এই প্রেসক্রিপশন সরিয়ে দিয়েছেন। ওষুধ দেওয়ার আগে ডাক্তারকে জিজ্ঞাসা করুন।",
                        )}
                    </p>
                )}
                {order.cancel_reason && (
                    <Panel title={t("Why it was cancelled", "বাতিলের কারণ")}>
                        <p>
                            {order.cancelled_by === "patient"
                                ? t(
                                      "Cancelled by the patient",
                                      "রোগী বাতিল করেছেন",
                                  )
                                : order.cancel_reason}
                        </p>
                    </Panel>
                )}
                <Panel>
                    <dl className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                        <div>
                            <dt className="text-sm text-muted-foreground">
                                {t("Patient", "রোগী")}
                            </dt>
                            <dd className="font-medium">
                                {order.patient ?? "—"}
                            </dd>
                            <dd className="text-sm">
                                {[
                                    order.age !== null &&
                                        `${number(order.age)} ${t("years", "বছর")}`,
                                    word(order.gender),
                                ]
                                    .filter(Boolean)
                                    .join(" · ")}
                            </dd>
                            {order.phone && (
                                <dd>
                                    <a
                                        href={`tel:${order.phone}`}
                                        className="inline-flex items-center gap-1 text-sm text-primary hover:underline"
                                    >
                                        <Phone
                                            className="size-3.5"
                                            aria-hidden="true"
                                        />
                                        {order.phone}
                                    </a>
                                </dd>
                            )}
                        </div>
                        <div>
                            <dt className="text-sm text-muted-foreground">
                                {t("Doctor", "ডাক্তার")}
                            </dt>
                            <dd className="font-medium">
                                {order.doctor ?? "—"}
                            </dd>
                            {order.issued_at && (
                                <dd className="text-sm">
                                    {t("Written on", "লেখার তারিখ")}{" "}
                                    {date(order.issued_at)}
                                </dd>
                            )}
                        </div>
                        {steps.map(
                            ([label, at]) =>
                                at && (
                                    <div key={label}>
                                        <dt className="text-sm text-muted-foreground">
                                            {label}
                                        </dt>
                                        <dd className="font-medium">
                                            {dateTime(at)}
                                        </dd>
                                    </div>
                                ),
                        )}
                    </dl>
                </Panel>
                <Panel title={t("Prescribed medicines", "প্রেসক্রিপশনের ওষুধ")}>
                    {order.medicines.length === 0 ? (
                        <Empty>
                            {t(
                                "This prescription lists no medicines.",
                                "এই প্রেসক্রিপশনে কোনো ওষুধ নেই।",
                            )}
                        </Empty>
                    ) : (
                        <ol className="divide-y">
                            {order.medicines.map((medicine) => (
                                <li key={medicine.id} className="py-3">
                                    <p className="font-semibold">
                                        {[
                                            medicine.type,
                                            medicine.name,
                                            medicine.strength,
                                        ]
                                            .filter(Boolean)
                                            .join(" ")}
                                    </p>
                                    {medicine.generic && (
                                        <p className="text-sm text-muted-foreground">
                                            {medicine.generic}
                                        </p>
                                    )}
                                    <p className="mt-1 text-sm">
                                        {[
                                            medicine.dosage,
                                            medicine.meal_time,
                                            medicine.duration,
                                        ]
                                            .filter(Boolean)
                                            .join(" · ")}
                                    </p>
                                    {medicine.advice && (
                                        <p className="text-sm">
                                            {medicine.advice}
                                        </p>
                                    )}
                                </li>
                            ))}
                        </ol>
                    )}
                </Panel>
                {order.status === "processing" && (
                    <DispensePanel
                        order={order}
                        currencySymbol={currencySymbol}
                    />
                )}
                {order.dispensed.length > 0 && (
                    <Panel
                        title={t("Medicines given", "যে ওষুধ দেওয়া হয়েছে")}
                    >
                        <ul className="divide-y text-sm">
                            {order.dispensed.map((line) => (
                                <li
                                    key={line.id}
                                    className="flex justify-between gap-4 py-2"
                                >
                                    <span>{line.name}</span>
                                    <span className="tabular-nums">
                                        {number(line.quantity)}{" "}
                                        {t("units", "ইউনিট")}
                                    </span>
                                </li>
                            ))}
                        </ul>
                    </Panel>
                )}
            </div>
            <Dialog open={cancelling} onOpenChange={setCancelling}>
                <DialogContent aria-describedby={undefined}>
                    <DialogHeader>
                        <DialogTitle>
                            {t("Cancel this order?", "অর্ডারটি বাতিল করবেন?")}
                        </DialogTitle>
                    </DialogHeader>
                    <form onSubmit={cancel} className="grid gap-4">
                        <Field
                            label={t("Reason", "কারণ")}
                            hint={t(
                                "The patient sees this and can choose another pharmacy.",
                                "রোগী এটি দেখবেন ও অন্য ফার্মেসি বেছে নিতে পারবেন।",
                            )}
                        >
                            <select
                                name={other ? undefined : "reason"}
                                required
                                className={fieldClass}
                                defaultValue=""
                                onChange={(event) =>
                                    setOther(event.target.value === "other")
                                }
                            >
                                <option value="" disabled>
                                    {t("Choose…", "বেছে নিন…")}
                                </option>
                                {CANCEL_REASONS.map(([english, bangla]) => (
                                    <option key={english} value={english}>
                                        {t(english, bangla)}
                                    </option>
                                ))}
                                <option value="other">
                                    {t("Another reason", "অন্য কারণ")}
                                </option>
                            </select>
                            {other && (
                                <textarea
                                    name="reason"
                                    required
                                    maxLength={500}
                                    rows={3}
                                    className={`${fieldClass} mt-2`}
                                    aria-label={t(
                                        "Write the reason",
                                        "কারণ লিখুন",
                                    )}
                                    placeholder={t(
                                        "Write the reason",
                                        "কারণ লিখুন",
                                    )}
                                />
                            )}
                        </Field>
                        <Button
                            type="submit"
                            variant="destructive"
                            className="justify-self-end"
                        >
                            {t("Cancel order", "অর্ডার বাতিল")}
                        </Button>
                    </form>
                </DialogContent>
            </Dialog>
        </AppLayout>
    );
}
