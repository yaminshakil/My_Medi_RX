import FlashBanner from "@/Components/hospital/FlashBanner";
import { type Paginated } from "@/Components/hospital/page-header";
import { StatusTag, useDosageForm } from "@/Components/pharmacy/labels";
import MovementTable, {
    type Movement,
} from "@/Components/pharmacy/movement-table";
import {
    AdjustStockForm,
    type Batch,
    ReceiveStockForm,
    type SupplierOption,
} from "@/Components/pharmacy/stock-forms";
import {
    Empty,
    Field,
    PageIntro,
    Panel,
    fieldClass,
} from "@/Components/patient/ui";
import { Button } from "@/Components/ui/button";
import {
    Dialog,
    DialogContent,
    DialogHeader,
    DialogTitle,
} from "@/Components/ui/dialog";
import AppLayout from "@/Layouts/app-layout";
import { useText } from "@/lib/bilingual";
import { Head, router } from "@inertiajs/react";
import { Pill } from "lucide-react";
import { type FormEvent, useState } from "react";

type Item = {
    id: number;
    medicine_name: string;
    generic_name: string | null;
    strength: string | null;
    dosage_form: string | null;
    manufacturer: string | null;
    regular_price: string;
    discount_percentage: string;
    discount_min_quantity: number;
    discount_starts_on: string | null;
    discount_ends_on: string | null;
    stock_quantity: number;
    reorder_level: number;
    pharmacy: string;
};

export default function Show({
    item,
    batches,
    movements,
    suppliers,
    currencySymbol,
}: {
    item: Item;
    batches: Batch[];
    movements: Paginated<Movement>;
    suppliers: SupplierOption[];
    currencySymbol: string;
}) {
    const { t, date, number } = useText();
    const dosageForm = useDosageForm();
    const [open, setOpen] = useState<"receive" | "adjust" | null>(null);
    const [batch, setBatch] = useState<Batch | null>(null);

    const facts: [string, string][] = [
        [t("Generic name", "জেনেরিক নাম"), item.generic_name ?? "—"],
        [t("Strength", "শক্তি"), item.strength ?? "—"],
        [t("Dosage form", "ধরন"), dosageForm(item.dosage_form) || "—"],
        [t("Manufacturer", "প্রস্তুতকারক"), item.manufacturer ?? "—"],
        [
            t("MRP per unit", "প্রতি ইউনিটের এমআরপি"),
            `${currencySymbol}${item.regular_price}`,
        ],
        [
            t("Discount", "ছাড়"),
            [
                `${item.discount_percentage}%`,
                item.discount_min_quantity > 1 &&
                    `${t("from", "কমপক্ষে")} ${number(item.discount_min_quantity)} ${t("units", "ইউনিট")}`,
                (item.discount_starts_on || item.discount_ends_on) &&
                    `${item.discount_starts_on ? date(item.discount_starts_on) : "…"} – ${item.discount_ends_on ? date(item.discount_ends_on) : "…"}`,
            ]
                .filter(Boolean)
                .join(" · "),
        ],
        [t("In stock", "স্টকে আছে"), number(item.stock_quantity)],
        [t("Low-stock level", "কম স্টকের সীমা"), number(item.reorder_level)],
    ];

    const saveBatch = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        router.put(
            route("admin.inventory.batches.update", [item.id, batch!.id]),
            Object.fromEntries(new FormData(event.currentTarget)),
            { preserveScroll: true, onSuccess: () => setBatch(null) },
        );
    };

    return (
        <AppLayout
            breadcrumbs={[
                {
                    title: t("Inventory & Stock", "ইনভেন্টরি ও স্টক"),
                    href: route("admin.inventory.index"),
                },
                {
                    title: item.medicine_name,
                    href: route("admin.inventory.show", item.id),
                },
            ]}
        >
            <Head title={item.medicine_name} />
            <div className="grid gap-6 p-4 md:p-6">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <PageIntro icon={Pill} title={item.medicine_name}>
                        {item.pharmacy}
                    </PageIntro>
                    <div className="flex flex-wrap gap-2">
                        <Button onClick={() => setOpen("receive")}>
                            {t("Receive stock", "স্টক গ্রহণ করুন")}
                        </Button>
                        <Button
                            variant="outline"
                            onClick={() => setOpen("adjust")}
                        >
                            {t("Adjust stock", "স্টক সমন্বয়")}
                        </Button>
                    </div>
                </div>
                <FlashBanner errorKeys={["batch_number", "expiry_date"]} />
                <Panel>
                    <dl className="grid grid-cols-2 gap-4 lg:grid-cols-4">
                        {facts.map(([label, value]) => (
                            <div key={label}>
                                <dt className="text-sm text-muted-foreground">
                                    {label}
                                </dt>
                                <dd className="font-medium break-words">
                                    {value}
                                </dd>
                            </div>
                        ))}
                    </dl>
                </Panel>
                <Panel
                    title={t("Batches on the shelf", "তাকে থাকা ব্যাচ")}
                    hint={t(
                        "Dispensing uses the batch that expires first. Expired batches are never dispensed.",
                        "যে ব্যাচের মেয়াদ আগে শেষ হবে সেটি আগে দেওয়া হয়। মেয়াদোত্তীর্ণ ব্যাচ কখনো দেওয়া হয় না।",
                    )}
                >
                    {batches.length === 0 ? (
                        <Empty>{t("No stock.", "স্টক নেই।")}</Empty>
                    ) : (
                        <ul className="divide-y">
                            {batches.map((entry) => (
                                <li
                                    key={entry.id}
                                    className="flex flex-wrap items-center gap-x-4 gap-y-2 py-3 text-sm"
                                >
                                    <span className="min-w-32 flex-1 font-medium">
                                        {entry.batch_number ??
                                            t(
                                                "No batch number",
                                                "ব্যাচ নম্বর নেই",
                                            )}
                                    </span>
                                    <span>
                                        {entry.expiry_date
                                            ? date(entry.expiry_date)
                                            : t(
                                                  "No expiry date",
                                                  "মেয়াদের তারিখ নেই",
                                              )}
                                    </span>
                                    <span className="tabular-nums">
                                        {number(entry.quantity)}{" "}
                                        {t("units", "ইউনিট")}
                                    </span>
                                    {entry.expiry_date && (
                                        <StatusTag status={entry.state} />
                                    )}
                                    <Button
                                        size="sm"
                                        variant="outline"
                                        onClick={() => setBatch(entry)}
                                    >
                                        {t("Edit", "সম্পাদনা")}
                                    </Button>
                                </li>
                            ))}
                        </ul>
                    )}
                </Panel>
                <Panel title={t("Stock history", "স্টকের ইতিহাস")}>
                    <MovementTable movements={movements} />
                </Panel>
            </div>

            <Dialog open={open !== null} onOpenChange={() => setOpen(null)}>
                <DialogContent
                    className="max-h-[90dvh] overflow-y-auto"
                    aria-describedby={undefined}
                >
                    <DialogHeader>
                        <DialogTitle>
                            {open === "receive"
                                ? t("Receive stock", "স্টক গ্রহণ করুন")
                                : t("Adjust stock", "স্টক সমন্বয়")}
                            {" · "}
                            {item.medicine_name}
                        </DialogTitle>
                    </DialogHeader>
                    {open === "receive" ? (
                        <ReceiveStockForm
                            itemId={item.id}
                            suppliers={suppliers}
                            onDone={() => setOpen(null)}
                        />
                    ) : (
                        <AdjustStockForm
                            itemId={item.id}
                            batches={batches}
                            suppliers={suppliers}
                            onDone={() => setOpen(null)}
                        />
                    )}
                </DialogContent>
            </Dialog>

            <Dialog open={batch !== null} onOpenChange={() => setBatch(null)}>
                <DialogContent aria-describedby={undefined}>
                    <DialogHeader>
                        <DialogTitle>
                            {t("Edit batch", "ব্যাচ সম্পাদনা")}
                        </DialogTitle>
                    </DialogHeader>
                    <form onSubmit={saveBatch} className="grid gap-4">
                        <Field label={t("Batch number", "ব্যাচ নম্বর")}>
                            <input
                                name="batch_number"
                                maxLength={100}
                                className={fieldClass}
                                defaultValue={batch?.batch_number ?? ""}
                            />
                        </Field>
                        <Field label={t("Expiry date", "মেয়াদ শেষের তারিখ")}>
                            <input
                                name="expiry_date"
                                type="date"
                                className={fieldClass}
                                defaultValue={batch?.expiry_date ?? ""}
                            />
                        </Field>
                        <Button type="submit" className="justify-self-end">
                            {t("Save", "সংরক্ষণ করুন")}
                        </Button>
                    </form>
                </DialogContent>
            </Dialog>
        </AppLayout>
    );
}
