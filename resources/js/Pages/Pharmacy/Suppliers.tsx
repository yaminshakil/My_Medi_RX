import FlashBanner from "@/Components/hospital/FlashBanner";
import { type Paginated } from "@/Components/hospital/page-header";
import InputError from "@/Components/input-error";
import { Pagination } from "@/Components/pagination";
import {
    ConfirmButton,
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
import { Head, router, useForm } from "@inertiajs/react";
import { Plus, Truck } from "lucide-react";
import { type FormEvent, useState } from "react";

type Supplier = {
    id: number;
    company_name: string;
    agent_name: string | null;
    phone: string | null;
    email: string | null;
    address: string | null;
    notes: string | null;
    is_active: boolean;
    deliveries: number;
    invoices: { number: string; date: string }[];
};

function SupplierForm({
    supplier,
    onDone,
}: {
    supplier: Supplier | null;
    onDone: () => void;
}) {
    const { t } = useText();
    const { data, setData, submit, processing, errors } = useForm({
        company_name: supplier?.company_name ?? "",
        agent_name: supplier?.agent_name ?? "",
        phone: supplier?.phone ?? "",
        email: supplier?.email ?? "",
        address: supplier?.address ?? "",
        notes: supplier?.notes ?? "",
        is_active: supplier?.is_active ?? true,
    });
    const fields = [
        ["company_name", t("Company name", "কোম্পানির নাম")],
        ["agent_name", t("Agent’s name", "প্রতিনিধির নাম")],
        ["phone", t("Agent’s phone", "প্রতিনিধির ফোন")],
        ["email", t("Email", "ইমেইল")],
        ["address", t("Address", "ঠিকানা")],
        ["notes", t("Notes", "নোট")],
    ] as const;

    const save = (event: FormEvent) => {
        event.preventDefault();
        const options = { preserveScroll: true, onSuccess: onDone };

        if (supplier) {
            submit(
                "put",
                route("pharmacy.suppliers.update", supplier.id),
                options,
            );
        } else {
            submit("post", route("pharmacy.suppliers.store"), options);
        }
    };

    return (
        <form onSubmit={save} className="grid gap-4 sm:grid-cols-2">
            {fields.map(([name, label]) => (
                <Field key={name} label={label}>
                    <input
                        className={fieldClass}
                        type={
                            name === "email"
                                ? "email"
                                : name === "phone"
                                  ? "tel"
                                  : "text"
                        }
                        required={name === "company_name"}
                        value={data[name]}
                        onChange={(event) => setData(name, event.target.value)}
                    />
                    <InputError message={errors[name]} />
                </Field>
            ))}
            {supplier && (
                <label className="flex items-center gap-2 text-sm">
                    <input
                        type="checkbox"
                        checked={data.is_active}
                        onChange={(event) =>
                            setData("is_active", event.target.checked)
                        }
                    />
                    {t("We still buy from them", "এখনো এদের কাছ থেকে কিনি")}
                </label>
            )}
            <Button
                type="submit"
                disabled={processing}
                className="sm:col-span-2 sm:justify-self-end"
            >
                {t("Save supplier", "সরবরাহকারী সংরক্ষণ করুন")}
            </Button>
        </form>
    );
}

export default function Suppliers({
    suppliers,
    search,
}: {
    suppliers: Paginated<Supplier>;
    search: string;
}) {
    const { t, date, number } = useText();
    const [editing, setEditing] = useState<Supplier | "new" | null>(null);
    const title = t("Suppliers", "সরবরাহকারী");
    const url = route("pharmacy.suppliers.index");

    return (
        <AppLayout breadcrumbs={[{ title, href: url }]}>
            <Head title={title} />
            <div className="grid gap-6 p-4 md:p-6">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <PageIntro icon={Truck} title={title}>
                        {t(
                            "The companies you buy medicines from, their agents and invoices.",
                            "যেসব কোম্পানি থেকে ওষুধ কেনেন, তাদের প্রতিনিধি ও চালান।",
                        )}
                    </PageIntro>
                    <Button onClick={() => setEditing("new")}>
                        <Plus className="size-4" aria-hidden="true" />
                        {t("Add supplier", "সরবরাহকারী যোগ করুন")}
                    </Button>
                </div>
                <FlashBanner />
                <Panel>
                    <form
                        className="mb-4 flex gap-2"
                        onSubmit={(event) => {
                            event.preventDefault();
                            router.get(
                                url,
                                Object.fromEntries(
                                    new FormData(event.currentTarget),
                                ) as Record<string, string>,
                            );
                        }}
                    >
                        <input
                            name="search"
                            defaultValue={search}
                            className={fieldClass}
                            aria-label={t(
                                "Search suppliers",
                                "সরবরাহকারী খুঁজুন",
                            )}
                            placeholder={t(
                                "Company, agent or phone",
                                "কোম্পানি, প্রতিনিধি বা ফোন",
                            )}
                        />
                        <Button type="submit" variant="outline">
                            {t("Search", "খুঁজুন")}
                        </Button>
                    </form>
                    {suppliers.data.length === 0 ? (
                        <Empty>
                            {t(
                                "No suppliers found. Add the first one.",
                                "কোনো সরবরাহকারী নেই। প্রথমটি যোগ করুন।",
                            )}
                        </Empty>
                    ) : (
                        <ul className="divide-y">
                            {suppliers.data.map((supplier) => (
                                <li
                                    key={supplier.id}
                                    className="flex flex-wrap items-start justify-between gap-4 py-4"
                                >
                                    <div className="min-w-0 text-sm">
                                        <p className="text-base font-medium">
                                            {supplier.company_name}
                                            {!supplier.is_active && (
                                                <span className="ml-2 text-sm font-normal text-muted-foreground">
                                                    {t("Inactive", "বন্ধ")}
                                                </span>
                                            )}
                                        </p>
                                        <p className="break-words text-muted-foreground">
                                            {[
                                                supplier.agent_name,
                                                supplier.phone,
                                                supplier.email,
                                                supplier.address,
                                            ]
                                                .filter(Boolean)
                                                .join(" · ")}
                                        </p>
                                        {supplier.notes && (
                                            <p className="text-muted-foreground">
                                                {supplier.notes}
                                            </p>
                                        )}
                                        <p className="mt-1">
                                            {t("Deliveries", "আগমন")}:{" "}
                                            {number(supplier.deliveries)}
                                            {supplier.invoices.length > 0 && (
                                                <>
                                                    {" · "}
                                                    {t(
                                                        "Latest invoices",
                                                        "সর্বশেষ চালান",
                                                    )}
                                                    :{" "}
                                                    {supplier.invoices
                                                        .map(
                                                            (invoice) =>
                                                                `${invoice.number} (${date(invoice.date)})`,
                                                        )
                                                        .join(", ")}
                                                </>
                                            )}
                                        </p>
                                    </div>
                                    <div className="flex gap-2">
                                        <Button
                                            size="sm"
                                            variant="outline"
                                            onClick={() => setEditing(supplier)}
                                        >
                                            {t("Edit", "সম্পাদনা")}
                                        </Button>
                                        <ConfirmButton
                                            question={t(
                                                "Delete for good?",
                                                "স্থায়ীভাবে মুছবেন?",
                                            )}
                                            onConfirm={() =>
                                                router.delete(
                                                    route(
                                                        "pharmacy.suppliers.destroy",
                                                        supplier.id,
                                                    ),
                                                    { preserveScroll: true },
                                                )
                                            }
                                        >
                                            {t("Delete", "মুছুন")}
                                        </ConfirmButton>
                                    </div>
                                </li>
                            ))}
                        </ul>
                    )}
                    <Pagination items={suppliers} />
                </Panel>
            </div>
            <Dialog
                open={editing !== null}
                onOpenChange={() => setEditing(null)}
            >
                <DialogContent
                    className="max-h-[90dvh] overflow-y-auto"
                    aria-describedby={undefined}
                >
                    <DialogHeader>
                        <DialogTitle>
                            {editing === "new"
                                ? t("Add supplier", "সরবরাহকারী যোগ করুন")
                                : t("Edit supplier", "সরবরাহকারী সম্পাদনা")}
                        </DialogTitle>
                    </DialogHeader>
                    <SupplierForm
                        supplier={editing === "new" ? null : editing}
                        onDone={() => setEditing(null)}
                    />
                </DialogContent>
            </Dialog>
        </AppLayout>
    );
}
