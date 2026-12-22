import InputError from "@/Components/input-error";
import { MOVEMENTS } from "@/Components/pharmacy/labels";
import { Field, fieldClass } from "@/Components/patient/ui";
import { Button } from "@/Components/ui/button";
import { today, useText } from "@/lib/bilingual";
import { useForm } from "@inertiajs/react";
import { type FormEvent } from "react";

export type Batch = {
    id: number;
    batch_number: string | null;
    expiry_date: string | null;
    quantity: number;
    state: "good" | "expiring" | "expired";
};
export type SupplierOption = { id: number; company_name: string };

const REASONS = {
    increase: ["correction", "customer_return"],
    decrease: ["correction", "damaged", "expired", "supplier_return"],
};

/** Records a delivery from a supplier. */
export function ReceiveStockForm({
    itemId,
    suppliers,
    onDone,
}: {
    itemId: number;
    suppliers: SupplierOption[];
    onDone: () => void;
}) {
    const { t } = useText();
    const { data, setData, post, processing, errors } = useForm({
        quantity: "",
        batch_number: "",
        expiry_date: "",
        supplier_id: "",
        invoice_number: "",
        unit_cost: "",
        note: "",
    });

    const submit = (event: FormEvent) => {
        event.preventDefault();
        post(route("admin.inventory.receive", itemId), {
            preserveScroll: true,
            onSuccess: onDone,
        });
    };

    return (
        <form onSubmit={submit} className="grid gap-4 sm:grid-cols-2">
            <Field label={t("Quantity received", "কত ইউনিট এসেছে")}>
                <input
                    type="number"
                    min={1}
                    max={10000000}
                    required
                    className={fieldClass}
                    value={data.quantity}
                    onChange={(event) =>
                        setData("quantity", event.target.value)
                    }
                />
                <InputError message={errors.quantity} />
            </Field>
            <Field
                label={t("Batch number", "ব্যাচ নম্বর")}
                hint={t("Printed on the pack.", "প্যাকেটে লেখা থাকে।")}
            >
                <input
                    required
                    maxLength={100}
                    className={fieldClass}
                    value={data.batch_number}
                    onChange={(event) =>
                        setData("batch_number", event.target.value)
                    }
                />
                <InputError message={errors.batch_number} />
            </Field>
            <Field label={t("Expiry date", "মেয়াদ শেষের তারিখ")}>
                <input
                    type="date"
                    required
                    min={today()}
                    className={fieldClass}
                    value={data.expiry_date}
                    onChange={(event) =>
                        setData("expiry_date", event.target.value)
                    }
                />
                <InputError message={errors.expiry_date} />
            </Field>
            <Field
                label={t("Supplier (optional)", "সরবরাহকারী (ঐচ্ছিক)")}
                hint={
                    suppliers.length === 0
                        ? t(
                              "Add companies on the Suppliers page.",
                              "সরবরাহকারী পাতায় কোম্পানি যোগ করুন।",
                          )
                        : undefined
                }
            >
                <select
                    className={fieldClass}
                    value={data.supplier_id}
                    onChange={(event) =>
                        setData("supplier_id", event.target.value)
                    }
                >
                    <option value="">
                        {t("Not chosen", "বাছাই করা হয়নি")}
                    </option>
                    {suppliers.map((supplier) => (
                        <option key={supplier.id} value={supplier.id}>
                            {supplier.company_name}
                        </option>
                    ))}
                </select>
                <InputError message={errors.supplier_id} />
            </Field>
            <Field
                label={t("Invoice number (optional)", "চালান নম্বর (ঐচ্ছিক)")}
            >
                <input
                    maxLength={100}
                    className={fieldClass}
                    value={data.invoice_number}
                    onChange={(event) =>
                        setData("invoice_number", event.target.value)
                    }
                />
                <InputError message={errors.invoice_number} />
            </Field>
            <Field
                label={t(
                    "Purchase price per unit (optional)",
                    "প্রতি ইউনিটের ক্রয়মূল্য (ঐচ্ছিক)",
                )}
            >
                <input
                    type="number"
                    min={0}
                    step="0.01"
                    className={fieldClass}
                    value={data.unit_cost}
                    onChange={(event) =>
                        setData("unit_cost", event.target.value)
                    }
                />
                <InputError message={errors.unit_cost} />
            </Field>
            <Field
                label={t("Note (optional)", "নোট (ঐচ্ছিক)")}
                className="sm:col-span-2"
            >
                <input
                    maxLength={500}
                    className={fieldClass}
                    value={data.note}
                    onChange={(event) => setData("note", event.target.value)}
                />
                <InputError message={errors.note} />
            </Field>
            <Button
                type="submit"
                disabled={processing}
                className="sm:col-span-2 sm:justify-self-end"
            >
                {t("Add to stock", "স্টকে যোগ করুন")}
            </Button>
        </form>
    );
}

/** Corrects stock by hand: returns, damage, expiry or a wrong count. */
export function AdjustStockForm({
    itemId,
    batches = [],
    suppliers = [],
    onDone,
}: {
    itemId: number;
    batches?: Batch[];
    suppliers?: SupplierOption[];
    onDone: () => void;
}) {
    const { t, date } = useText();
    const { data, setData, patch, processing, errors } = useForm({
        direction: "decrease" as "increase" | "decrease",
        reason: "correction",
        quantity: "",
        batch_id: "",
        supplier_id: "",
        note: "",
    });

    const submit = (event: FormEvent) => {
        event.preventDefault();
        patch(route("admin.inventory.stock", itemId), {
            preserveScroll: true,
            onSuccess: onDone,
        });
    };

    return (
        <form onSubmit={submit} className="grid gap-4 sm:grid-cols-2">
            <Field label={t("Change", "পরিবর্তন")}>
                <select
                    className={fieldClass}
                    value={data.direction}
                    onChange={(event) =>
                        setData({
                            ...data,
                            direction: event.target.value as
                                "increase" | "decrease",
                            reason: "correction",
                        })
                    }
                >
                    <option value="decrease">
                        {t("Remove stock", "স্টক কমান")}
                    </option>
                    <option value="increase">
                        {t("Add stock", "স্টক বাড়ান")}
                    </option>
                </select>
                <InputError message={errors.direction} />
            </Field>
            <Field label={t("Reason", "কারণ")}>
                <select
                    className={fieldClass}
                    value={data.reason}
                    onChange={(event) => setData("reason", event.target.value)}
                >
                    {REASONS[data.direction].map((reason) => (
                        <option key={reason} value={reason}>
                            {t(...MOVEMENTS[reason])}
                        </option>
                    ))}
                </select>
                <InputError message={errors.reason} />
            </Field>
            <Field label={t("Quantity", "পরিমাণ")}>
                <input
                    type="number"
                    min={1}
                    max={10000000}
                    required
                    className={fieldClass}
                    value={data.quantity}
                    onChange={(event) =>
                        setData("quantity", event.target.value)
                    }
                />
                <InputError message={errors.quantity} />
            </Field>
            {batches.length > 0 && (
                <Field label={t("Batch", "ব্যাচ")}>
                    <select
                        className={fieldClass}
                        value={data.batch_id}
                        onChange={(event) =>
                            setData("batch_id", event.target.value)
                        }
                    >
                        <option value="">
                            {data.direction === "decrease"
                                ? t(
                                      "The batch that expires first",
                                      "যেটির মেয়াদ আগে শেষ হবে",
                                  )
                                : t("The newest batch", "সবচেয়ে নতুন ব্যাচ")}
                        </option>
                        {batches.map((batch) => (
                            <option key={batch.id} value={batch.id}>
                                {[
                                    batch.batch_number ??
                                        t("No number", "নম্বর নেই"),
                                    batch.expiry_date &&
                                        date(batch.expiry_date),
                                    `${batch.quantity} ${t("units", "ইউনিট")}`,
                                ]
                                    .filter(Boolean)
                                    .join(" · ")}
                            </option>
                        ))}
                    </select>
                    <InputError message={errors.batch_id} />
                </Field>
            )}
            {data.reason === "supplier_return" && suppliers.length > 0 && (
                <Field label={t("Supplier", "সরবরাহকারী")}>
                    <select
                        className={fieldClass}
                        value={data.supplier_id}
                        onChange={(event) =>
                            setData("supplier_id", event.target.value)
                        }
                    >
                        <option value="">
                            {t("Not chosen", "বাছাই করা হয়নি")}
                        </option>
                        {suppliers.map((supplier) => (
                            <option key={supplier.id} value={supplier.id}>
                                {supplier.company_name}
                            </option>
                        ))}
                    </select>
                    <InputError message={errors.supplier_id} />
                </Field>
            )}
            <Field
                label={t("Note (optional)", "নোট (ঐচ্ছিক)")}
                className="sm:col-span-2"
            >
                <input
                    maxLength={500}
                    className={fieldClass}
                    value={data.note}
                    onChange={(event) => setData("note", event.target.value)}
                />
                <InputError message={errors.note} />
            </Field>
            <Button
                type="submit"
                disabled={processing}
                className="sm:col-span-2 sm:justify-self-end"
            >
                {t("Update stock", "স্টক হালনাগাদ করুন")}
            </Button>
        </form>
    );
}
