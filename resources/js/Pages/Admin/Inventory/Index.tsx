import { FormEvent, useState } from "react";
import { Head, Link, router, useForm } from "@inertiajs/react";
import {
    AlertTriangle,
    ArrowDown,
    ArrowUp,
    Boxes,
    CalendarClock,
    ChevronLeft,
    ChevronRight,
    Download,
    Package,
    Pencil,
    Plus,
    Search,
    Trash2,
    Upload,
} from "lucide-react";

import { Alert, AlertDescription } from "@/Components/ui/alert";
import {
    AlertDialog,
    AlertDialogAction,
    AlertDialogCancel,
    AlertDialogContent,
    AlertDialogDescription,
    AlertDialogFooter,
    AlertDialogHeader,
    AlertDialogTitle,
} from "@/Components/ui/alert-dialog";
import { Badge } from "@/Components/ui/badge";
import { Button } from "@/Components/ui/button";
import { Card, CardContent } from "@/Components/ui/card";
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from "@/Components/ui/dialog";
import { Input } from "@/Components/ui/input";
import { Label } from "@/Components/ui/label";
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from "@/Components/ui/table";
import FlashBanner from "@/Components/hospital/FlashBanner";
import { DOSAGE_FORMS, useDosageForm } from "@/Components/pharmacy/labels";
import { AdjustStockForm } from "@/Components/pharmacy/stock-forms";
import AppLayout from "@/Layouts/app-layout";
import { useText } from "@/lib/bilingual";

type Pharmacy = {
    id: number;
    name: string;
};

type InventoryItem = {
    id: number;
    pharmacy_id: number;
    medicine_name: string;
    generic_name: string | null;
    strength: string | null;
    dosage_form: string | null;
    manufacturer: string | null;
    batch_count: number;
    batch_number: string | null;
    regular_price: string;
    discount_percentage: string;
    discount_min_quantity: number;
    discount_starts_on: string | null;
    discount_ends_on: string | null;
    discount_running: boolean;
    stock_quantity: number;
    reorder_level: number;
    expiry_date: string | null;
    pharmacy: Pharmacy;
};

type InventoryForm = {
    pharmacy_id?: string;
    medicine_name: string;
    generic_name: string;
    strength: string;
    dosage_form: string;
    manufacturer: string;
    batch_number: string;
    regular_price: string;
    discount_percentage: string;
    discount_min_quantity: string;
    discount_starts_on: string;
    discount_ends_on: string;
    stock_quantity: string;
    reorder_level: string;
    expiry_date: string;
};

interface InventoryIndexProps {
    inventory: {
        data: InventoryItem[];
        current_page: number;
        last_page: number;
        from: number | null;
        to: number | null;
        total: number;
    };
    isAdmin: boolean;
    pharmacies: Pharmacy[];
    stats: {
        totalItems: number;
        totalUnits: number;
        lowStockItems: number;
        outOfStockItems: number;
        expiringSoonItems: number;
        expiredItems: number;
    };
    currencySymbol: string;
    currencyCode: string;
    expiryDays: number;
    filters: {
        search: string;
        pharmacy_id: string;
        stock_status: string;
        per_page: number;
    };
}

const emptyForm: InventoryForm = {
    pharmacy_id: "",
    medicine_name: "",
    generic_name: "",
    strength: "",
    dosage_form: "",
    manufacturer: "",
    batch_number: "",
    regular_price: "0.00",
    discount_percentage: "0.00",
    discount_min_quantity: "1",
    discount_starts_on: "",
    discount_ends_on: "",
    stock_quantity: "0",
    reorder_level: "0",
    expiry_date: "",
};

const statCards = [
    { key: "totalItems", icon: Boxes },
    { key: "totalUnits", icon: Package },
    { key: "lowStockItems", icon: AlertTriangle },
    { key: "outOfStockItems", icon: ArrowDown },
    { key: "expiringSoonItems", icon: CalendarClock },
    { key: "expiredItems", icon: CalendarClock },
] as const;

function StockBadge({ item }: { item: InventoryItem }) {
    const { t } = useText();

    if (item.stock_quantity === 0) {
        return (
            <Badge variant="destructive">{t("Out of stock", "স্টক শেষ")}</Badge>
        );
    }

    if (item.stock_quantity <= item.reorder_level) {
        return <Badge variant="secondary">{t("Low stock", "স্টক কম")}</Badge>;
    }

    return <Badge variant="outline">{t("In stock", "স্টকে আছে")}</Badge>;
}

export default function Index({
    inventory,
    isAdmin,
    pharmacies,
    stats,
    filters,
    currencySymbol,
    currencyCode,
    expiryDays,
}: InventoryIndexProps) {
    const { t, number, date } = useText();
    const dosageForm = useDosageForm();
    const statLabels: Record<(typeof statCards)[number]["key"], string> = {
        totalItems: t("Medicines", "ওষুধ"),
        totalUnits: t("Units in stock", "স্টকে মোট ইউনিট"),
        lowStockItems: t("Low stock", "স্টক কম"),
        outOfStockItems: t("Out of stock", "স্টক শেষ"),
        expiringSoonItems: t(
            `Expiring in ${expiryDays} days`,
            `${number(expiryDays)} দিনে মেয়াদ শেষ`,
        ),
        expiredItems: t("Expired", "মেয়াদ শেষ"),
    };
    const [search, setSearch] = useState(filters.search);
    const [pharmacyId, setPharmacyId] = useState(filters.pharmacy_id);
    const [stockStatus, setStockStatus] = useState(filters.stock_status);
    const [itemDialogOpen, setItemDialogOpen] = useState(false);
    const [importDialogOpen, setImportDialogOpen] = useState(false);
    const [editingItem, setEditingItem] = useState<InventoryItem | null>(null);
    const [adjustingItem, setAdjustingItem] = useState<InventoryItem | null>(
        null,
    );
    const [deletingItem, setDeletingItem] = useState<InventoryItem | null>(
        null,
    );
    const [deleteError, setDeleteError] = useState<string | null>(null);

    const form = useForm<InventoryForm>(emptyForm);
    const importForm = useForm<{ file: File | null }>({ file: null });

    function applyFilters(page = 1) {
        router.get(
            route("admin.inventory.index"),
            {
                search: search || undefined,
                pharmacy_id: pharmacyId || undefined,
                stock_status: stockStatus,
                per_page: filters.per_page,
                page,
            },
            { preserveState: true, preserveScroll: true, replace: true },
        );
    }

    function openCreateDialog() {
        setEditingItem(null);
        form.clearErrors();
        form.setData({
            ...emptyForm,
            pharmacy_id:
                isAdmin && pharmacies[0] ? String(pharmacies[0].id) : "",
        });
        setItemDialogOpen(true);
    }

    function openEditDialog(item: InventoryItem) {
        setEditingItem(item);
        form.clearErrors();
        form.setData({
            pharmacy_id: String(item.pharmacy_id),
            medicine_name: item.medicine_name,
            generic_name: item.generic_name ?? "",
            strength: item.strength ?? "",
            dosage_form: item.dosage_form ?? "",
            manufacturer: item.manufacturer ?? "",
            batch_number: item.batch_number ?? "",
            regular_price: item.regular_price,
            discount_percentage: item.discount_percentage,
            discount_min_quantity: String(item.discount_min_quantity),
            discount_starts_on: item.discount_starts_on ?? "",
            discount_ends_on: item.discount_ends_on ?? "",
            stock_quantity: String(item.stock_quantity),
            reorder_level: String(item.reorder_level),
            expiry_date: item.expiry_date ?? "",
        });
        setItemDialogOpen(true);
    }

    function submitItem(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();

        const options = {
            preserveScroll: true,
            onSuccess: () => {
                setItemDialogOpen(false);
                setEditingItem(null);
                form.reset();
            },
        };

        if (editingItem) {
            form.transform((data) => ({
                medicine_name: data.medicine_name,
                generic_name: data.generic_name,
                strength: data.strength,
                dosage_form: data.dosage_form,
                manufacturer: data.manufacturer,
                regular_price: data.regular_price,
                discount_percentage: data.discount_percentage,
                discount_min_quantity: data.discount_min_quantity,
                discount_starts_on: data.discount_starts_on,
                discount_ends_on: data.discount_ends_on,
                reorder_level: data.reorder_level,
                // Several batches each keep their own number and date.
                ...((editingItem?.batch_count ?? 0) > 1
                    ? {}
                    : {
                          expiry_date: data.expiry_date,
                          batch_number: data.batch_number,
                      }),
            }));
            form.put(route("admin.inventory.update", editingItem.id), {
                ...options,
                onFinish: () => form.transform((data) => data),
            });
            return;
        }

        form.transform((data) => {
            const payload = { ...data };

            if (!isAdmin) {
                delete payload.pharmacy_id;
            }

            return payload;
        });
        form.post(route("admin.inventory.store"), {
            ...options,
            onFinish: () => form.transform((data) => data),
        });
    }

    function deleteItem() {
        if (!deletingItem) {
            return;
        }

        router.delete(route("admin.inventory.destroy", deletingItem.id), {
            preserveScroll: true,
            onSuccess: () => {
                setDeletingItem(null);
                setDeleteError(null);
            },
            onError: (errors) =>
                setDeleteError(
                    errors.inventoryItem ??
                        t(
                            "The inventory item could not be deleted.",
                            "ওষুধটি মোছা যায়নি।",
                        ),
                ),
        });
    }

    function openDeleteDialog(item: InventoryItem) {
        setDeleteError(null);
        setDeletingItem(item);
    }

    function itemFieldError(field: keyof InventoryForm) {
        const error = form.errors[field];

        return error ? (
            <p className="text-sm text-destructive">{error}</p>
        ) : null;
    }

    function formatMoney(amount: string) {
        return `${currencySymbol}${Number(amount).toFixed(2)}`;
    }

    function discountPrice(item: InventoryItem) {
        const regularPriceCents = Math.round(Number(item.regular_price) * 100);
        const discountBasisPoints = Math.round(
            (item.discount_running ? Number(item.discount_percentage) : 0) *
                100,
        );
        const discountPriceCents = Math.floor(
            (regularPriceCents * (10000 - discountBasisPoints) + 5000) / 10000,
        );

        return formatMoney((discountPriceCents / 100).toFixed(2));
    }

    function submitImport(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();

        if (
            !window.confirm(
                t(
                    "Import these inventory rows? Matching items will have their stock quantity replaced by the CSV quantity.",
                    "এই সারিগুলো আমদানি করবেন? মিলে যাওয়া ওষুধের স্টক CSV-র সংখ্যা দিয়ে বদলে যাবে।",
                ),
            )
        ) {
            return;
        }

        importForm.post(route("admin.inventory.import"), {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => {
                setImportDialogOpen(false);
                importForm.reset();
            },
        });
    }

    const hasPharmacies = pharmacies.length > 0;

    return (
        <AppLayout
            breadcrumbs={[
                {
                    title: t("Inventory & Stock", "ইনভেন্টরি ও স্টক"),
                    href: route("admin.inventory.index"),
                },
            ]}
        >
            <Head title={t("Inventory & Stock", "ইনভেন্টরি ও স্টক")} />
            <div className="flex flex-col gap-6 p-4 md:p-6">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <div>
                        <p className="text-sm font-medium text-primary">
                            {t("Pharmacy operations", "ফার্মেসির কাজ")}
                        </p>
                        <h1 className="mt-1 text-2xl font-semibold tracking-tight">
                            {t("Inventory & stock", "ইনভেন্টরি ও স্টক")}
                        </h1>
                        <p className="mt-1 text-sm text-muted-foreground">
                            {isAdmin
                                ? t(
                                      "Monitor medicine levels across pharmacies and adjust stock safely.",
                                      "সব ফার্মেসির ওষুধের স্টক দেখুন ও সমন্বয় করুন।",
                                  )
                                : t(
                                      "Manage your pharmacy's medicine levels and stock safely.",
                                      "আপনার ফার্মেসির ওষুধ ও স্টক দেখাশোনা করুন।",
                                  )}
                        </p>
                    </div>
                    <div className="flex flex-wrap gap-2">
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => setImportDialogOpen(true)}
                            disabled={!hasPharmacies}
                        >
                            <Upload className="size-4" />
                            {t("Import CSV", "CSV আমদানি")}
                        </Button>
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() =>
                                window.location.assign(
                                    route("admin.inventory.template"),
                                )
                            }
                        >
                            <Download className="size-4" />
                            {t("CSV template", "CSV নমুনা")}
                        </Button>
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() =>
                                window.location.assign(
                                    route("admin.inventory.export", {
                                        search: search || undefined,
                                        pharmacy_id: pharmacyId || undefined,
                                        stock_status: stockStatus,
                                    }),
                                )
                            }
                        >
                            <Download className="size-4" />
                            {t("Export CSV", "CSV ডাউনলোড")}
                        </Button>
                        <Button
                            onClick={openCreateDialog}
                            disabled={!hasPharmacies}
                        >
                            <Plus className="size-4" />
                            {t("Add inventory item", "ওষুধ যোগ করুন")}
                        </Button>
                    </div>
                </div>

                <FlashBanner />
                <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-3 2xl:grid-cols-6">
                    {statCards.map(({ key, icon: Icon }) => (
                        <Card key={key}>
                            <CardContent className="flex items-center justify-between gap-3 p-5">
                                <div>
                                    <p className="text-sm text-muted-foreground">
                                        {statLabels[key]}
                                    </p>
                                    <p className="mt-2 text-2xl font-semibold">
                                        {number(stats[key])}
                                    </p>
                                </div>
                                <span className="rounded-lg bg-primary/10 p-3 text-primary">
                                    <Icon className="size-5" />
                                </span>
                            </CardContent>
                        </Card>
                    ))}
                </div>

                {!hasPharmacies && (
                    <Alert>
                        <AlertTriangle className="size-4" />
                        <AlertDescription>
                            {t(
                                "Create a pharmacy before adding inventory.",
                                "স্টক যোগ করার আগে ফার্মেসি তৈরি করুন।",
                            )}
                        </AlertDescription>
                    </Alert>
                )}

                <Card>
                    <CardContent className="flex flex-col gap-4 p-4">
                        <form
                            className="flex flex-col gap-3 lg:flex-row"
                            onSubmit={(event) => {
                                event.preventDefault();
                                applyFilters();
                            }}
                        >
                            <div className="relative flex-1">
                                <Search className="absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground" />
                                <Input
                                    className="pl-9"
                                    value={search}
                                    onChange={(event) =>
                                        setSearch(event.target.value)
                                    }
                                    placeholder={
                                        isAdmin
                                            ? t(
                                                  "Search medicine or pharmacy",
                                                  "ওষুধ বা ফার্মেসি খুঁজুন",
                                              )
                                            : t(
                                                  "Search medicines",
                                                  "ওষুধ খুঁজুন",
                                              )
                                    }
                                />
                            </div>
                            {isAdmin && (
                                <select
                                    aria-label={t("Pharmacy", "ফার্মেসি")}
                                    className="h-9 rounded-md border bg-background px-3 text-sm"
                                    value={pharmacyId}
                                    onChange={(event) => {
                                        setPharmacyId(event.target.value);
                                        router.get(
                                            route("admin.inventory.index"),
                                            {
                                                search: search || undefined,
                                                pharmacy_id:
                                                    event.target.value ||
                                                    undefined,
                                                stock_status: stockStatus,
                                                per_page: filters.per_page,
                                            },
                                            {
                                                preserveState: true,
                                                preserveScroll: true,
                                                replace: true,
                                            },
                                        );
                                    }}
                                >
                                    <option value="">
                                        {t("All pharmacies", "সব ফার্মেসি")}
                                    </option>
                                    {pharmacies.map((pharmacy) => (
                                        <option
                                            key={pharmacy.id}
                                            value={pharmacy.id}
                                        >
                                            {pharmacy.name}
                                        </option>
                                    ))}
                                </select>
                            )}
                            <select
                                aria-label={t(
                                    "Stock or expiry",
                                    "স্টক বা মেয়াদ",
                                )}
                                className="h-9 rounded-md border bg-background px-3 text-sm"
                                value={stockStatus}
                                onChange={(event) => {
                                    setStockStatus(event.target.value);
                                    router.get(
                                        route("admin.inventory.index"),
                                        {
                                            search: search || undefined,
                                            pharmacy_id:
                                                pharmacyId || undefined,
                                            stock_status: event.target.value,
                                            per_page: filters.per_page,
                                        },
                                        {
                                            preserveState: true,
                                            preserveScroll: true,
                                            replace: true,
                                        },
                                    );
                                }}
                            >
                                <option value="all">
                                    {t("All stock", "সব স্টক")}
                                </option>
                                <option value="low">
                                    {t("Low stock", "স্টক কম")}
                                </option>
                                <option value="out">
                                    {t("Out of stock", "স্টক শেষ")}
                                </option>
                                <option value="expiring">
                                    {statLabels.expiringSoonItems}
                                </option>
                                <option value="expired">
                                    {t("Expired", "মেয়াদ শেষ")}
                                </option>
                            </select>
                            <Button type="submit" variant="secondary">
                                {t("Search", "খুঁজুন")}
                            </Button>
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() => {
                                    setSearch("");
                                    setPharmacyId("");
                                    setStockStatus("all");
                                    router.get(
                                        route("admin.inventory.index"),
                                        { per_page: filters.per_page },
                                        {
                                            preserveState: true,
                                            preserveScroll: true,
                                            replace: true,
                                        },
                                    );
                                }}
                            >
                                {t("Reset", "রিসেট")}
                            </Button>
                        </form>

                        <div className="overflow-x-auto rounded-md border">
                            <Table>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead>
                                            {t("Medicine", "ওষুধ")}
                                        </TableHead>
                                        <TableHead>
                                            {t("Pharmacy", "ফার্মেসি")}
                                        </TableHead>
                                        <TableHead>
                                            {t("MRP", "এমআরপি")}
                                        </TableHead>
                                        <TableHead>
                                            {t(
                                                "Discount price",
                                                "ছাড়ের পরে দাম",
                                            )}
                                        </TableHead>
                                        <TableHead>
                                            {t("Stock", "স্টক")}
                                        </TableHead>
                                        <TableHead>
                                            {t(
                                                "Low-stock level",
                                                "কম স্টকের সীমা",
                                            )}
                                        </TableHead>
                                        <TableHead>
                                            {t("Expiry", "মেয়াদ")}
                                        </TableHead>
                                        <TableHead className="text-right">
                                            {t("Actions", "কাজ")}
                                        </TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {inventory.data.length > 0 ? (
                                        inventory.data.map((item) => (
                                            <TableRow key={item.id}>
                                                <TableCell>
                                                    <Link
                                                        href={route(
                                                            "admin.inventory.show",
                                                            item.id,
                                                        )}
                                                        className="font-medium text-primary hover:underline"
                                                    >
                                                        {item.medicine_name}
                                                    </Link>
                                                    {(item.generic_name ||
                                                        item.strength ||
                                                        item.dosage_form ||
                                                        item.manufacturer) && (
                                                        <p className="mt-1 text-xs text-muted-foreground">
                                                            {[
                                                                item.generic_name,
                                                                item.strength,
                                                                dosageForm(
                                                                    item.dosage_form,
                                                                ),
                                                                item.manufacturer,
                                                            ]
                                                                .filter(Boolean)
                                                                .join(" · ")}
                                                        </p>
                                                    )}
                                                </TableCell>
                                                <TableCell>
                                                    {item.pharmacy.name}
                                                </TableCell>
                                                <TableCell>
                                                    {formatMoney(
                                                        item.regular_price,
                                                    )}
                                                </TableCell>
                                                <TableCell>
                                                    <p className="font-medium">
                                                        {discountPrice(item)}
                                                    </p>
                                                    <p className="text-xs text-muted-foreground">
                                                        {
                                                            item.discount_percentage
                                                        }
                                                        % {t("off", "ছাড়")}
                                                        {item.discount_min_quantity >
                                                            1 &&
                                                            ` · ${t("from", "কমপক্ষে")} ${number(item.discount_min_quantity)} ${t("units", "ইউনিট")}`}
                                                        {Number(
                                                            item.discount_percentage,
                                                        ) > 0 &&
                                                            !item.discount_running &&
                                                            ` · ${t("not running now", "এখন চালু নেই")}`}
                                                    </p>
                                                </TableCell>
                                                <TableCell>
                                                    <div className="flex flex-col items-start gap-1">
                                                        <span className="font-medium">
                                                            {number(
                                                                item.stock_quantity,
                                                            )}
                                                        </span>
                                                        <StockBadge
                                                            item={item}
                                                        />
                                                    </div>
                                                </TableCell>
                                                <TableCell>
                                                    {number(item.reorder_level)}
                                                </TableCell>
                                                <TableCell>
                                                    {item.expiry_date
                                                        ? date(item.expiry_date)
                                                        : "—"}
                                                    {item.batch_count > 1 && (
                                                        <p className="text-xs text-muted-foreground">
                                                            {number(
                                                                item.batch_count,
                                                            )}{" "}
                                                            {t(
                                                                "batches",
                                                                "টি ব্যাচ",
                                                            )}
                                                        </p>
                                                    )}
                                                </TableCell>
                                                <TableCell>
                                                    <div className="flex justify-end gap-1">
                                                        <Button
                                                            type="button"
                                                            size="sm"
                                                            variant="outline"
                                                            onClick={() =>
                                                                setAdjustingItem(
                                                                    item,
                                                                )
                                                            }
                                                        >
                                                            <ArrowUp className="size-4" />
                                                            {t(
                                                                "Adjust",
                                                                "সমন্বয়",
                                                            )}
                                                        </Button>
                                                        <Button
                                                            type="button"
                                                            size="icon"
                                                            variant="ghost"
                                                            aria-label={`${t("Edit", "সম্পাদনা")} ${item.medicine_name}`}
                                                            onClick={() =>
                                                                openEditDialog(
                                                                    item,
                                                                )
                                                            }
                                                        >
                                                            <Pencil className="size-4" />
                                                        </Button>
                                                        <Button
                                                            type="button"
                                                            size="icon"
                                                            variant="ghost"
                                                            aria-label={`${t("Delete", "মুছুন")} ${item.medicine_name}`}
                                                            onClick={() =>
                                                                openDeleteDialog(
                                                                    item,
                                                                )
                                                            }
                                                        >
                                                            <Trash2 className="size-4 text-destructive" />
                                                        </Button>
                                                    </div>
                                                </TableCell>
                                            </TableRow>
                                        ))
                                    ) : (
                                        <TableRow>
                                            <TableCell
                                                colSpan={8}
                                                className="h-24 text-center text-muted-foreground"
                                            >
                                                {t(
                                                    "No inventory items match these filters.",
                                                    "এই বাছাইয়ে কোনো ওষুধ নেই।",
                                                )}
                                            </TableCell>
                                        </TableRow>
                                    )}
                                </TableBody>
                            </Table>
                        </div>

                        <div className="flex flex-wrap items-center justify-between gap-3 text-sm text-muted-foreground">
                            <p>
                                {t("Showing", "দেখানো হচ্ছে")}{" "}
                                {number(inventory.from ?? 0)}–
                                {number(inventory.to ?? 0)} /{" "}
                                {number(inventory.total)}
                            </p>
                            <div className="flex items-center gap-2">
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    disabled={inventory.current_page <= 1}
                                    onClick={() =>
                                        applyFilters(inventory.current_page - 1)
                                    }
                                >
                                    <ChevronLeft className="size-4" />
                                    {t("Previous", "আগের")}
                                </Button>
                                <span>
                                    {t("Page", "পাতা")}{" "}
                                    {number(inventory.current_page)} /{" "}
                                    {number(inventory.last_page)}
                                </span>
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    disabled={
                                        inventory.current_page >=
                                        inventory.last_page
                                    }
                                    onClick={() =>
                                        applyFilters(inventory.current_page + 1)
                                    }
                                >
                                    {t("Next", "পরের")}
                                    <ChevronRight className="size-4" />
                                </Button>
                            </div>
                        </div>
                    </CardContent>
                </Card>
            </div>

            <Dialog open={itemDialogOpen} onOpenChange={setItemDialogOpen}>
                <DialogContent className="max-h-[90dvh] overflow-y-auto">
                    <DialogHeader>
                        <DialogTitle>
                            {editingItem
                                ? t(
                                      "Edit inventory item",
                                      "ওষুধের তথ্য সম্পাদনা",
                                  )
                                : t("Add inventory item", "ওষুধ যোগ করুন")}
                        </DialogTitle>
                        <DialogDescription>
                            {editingItem
                                ? t(
                                      "Update medicine details and reorder information. Use stock adjustment to change quantity.",
                                      "ওষুধের তথ্য ও কম স্টকের সীমা বদলান। স্টকের সংখ্যা বদলাতে সমন্বয় ব্যবহার করুন।",
                                  )
                                : isAdmin
                                  ? t(
                                        "Add a medicine to a pharmacy and enter its current quantity.",
                                        "ফার্মেসিতে ওষুধ যোগ করে এখনকার সংখ্যা লিখুন।",
                                    )
                                  : t(
                                        "Add a medicine to your pharmacy and enter its current quantity.",
                                        "আপনার ফার্মেসিতে ওষুধ যোগ করে এখনকার সংখ্যা লিখুন।",
                                    )}
                        </DialogDescription>
                    </DialogHeader>
                    <form onSubmit={submitItem} className="grid gap-4">
                        {!editingItem && isAdmin && (
                            <div className="grid gap-2">
                                <Label htmlFor="pharmacy_id">
                                    {t("Pharmacy", "ফার্মেসি")}
                                </Label>
                                <select
                                    id="pharmacy_id"
                                    className="h-9 rounded-md border bg-background px-3 text-sm"
                                    value={form.data.pharmacy_id ?? ""}
                                    onChange={(event) =>
                                        form.setData(
                                            "pharmacy_id",
                                            event.target.value,
                                        )
                                    }
                                    required
                                >
                                    <option value="">
                                        {t(
                                            "Select a pharmacy",
                                            "ফার্মেসি বাছুন",
                                        )}
                                    </option>
                                    {pharmacies.map((pharmacy) => (
                                        <option
                                            key={pharmacy.id}
                                            value={pharmacy.id}
                                        >
                                            {pharmacy.name}
                                        </option>
                                    ))}
                                </select>
                                {itemFieldError("pharmacy_id")}
                            </div>
                        )}
                        <div className="grid gap-2">
                            <Label htmlFor="medicine_name">
                                {t("Brand name", "ব্র্যান্ড নাম")}
                            </Label>
                            <Input
                                id="medicine_name"
                                value={form.data.medicine_name}
                                onChange={(event) =>
                                    form.setData(
                                        "medicine_name",
                                        event.target.value,
                                    )
                                }
                                required
                            />
                            {itemFieldError("medicine_name")}
                        </div>
                        <div className="grid gap-4 sm:grid-cols-2">
                            <div className="grid gap-2">
                                <Label htmlFor="generic_name">
                                    {t("Generic name", "জেনেরিক নাম")}
                                </Label>
                                <Input
                                    id="generic_name"
                                    value={form.data.generic_name}
                                    onChange={(event) =>
                                        form.setData(
                                            "generic_name",
                                            event.target.value,
                                        )
                                    }
                                />
                                {itemFieldError("generic_name")}
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="strength">
                                    {t("Strength", "শক্তি")}
                                </Label>
                                <Input
                                    id="strength"
                                    value={form.data.strength}
                                    onChange={(event) =>
                                        form.setData(
                                            "strength",
                                            event.target.value,
                                        )
                                    }
                                    placeholder={t(
                                        "e.g. 500 mg",
                                        "যেমন 500 mg",
                                    )}
                                />
                                {itemFieldError("strength")}
                            </div>
                        </div>
                        <div className="grid gap-4 sm:grid-cols-2">
                            <div className="grid gap-2">
                                <Label htmlFor="dosage_form">
                                    {t("Dosage form", "ধরন")}
                                </Label>
                                <select
                                    id="dosage_form"
                                    className="h-9 rounded-md border bg-background px-3 text-sm"
                                    value={form.data.dosage_form}
                                    onChange={(event) =>
                                        form.setData(
                                            "dosage_form",
                                            event.target.value,
                                        )
                                    }
                                >
                                    <option value="">
                                        {t("Not chosen", "বাছাই করা হয়নি")}
                                    </option>
                                    {form.data.dosage_form &&
                                        !DOSAGE_FORMS.some(
                                            ([key]) =>
                                                key === form.data.dosage_form,
                                        ) && (
                                            <option
                                                value={form.data.dosage_form}
                                            >
                                                {form.data.dosage_form}
                                            </option>
                                        )}
                                    {DOSAGE_FORMS.map(
                                        ([key, english, bangla]) => (
                                            <option key={key} value={key}>
                                                {t(english, bangla)}
                                            </option>
                                        ),
                                    )}
                                </select>
                                {itemFieldError("dosage_form")}
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="manufacturer">
                                    {t("Manufacturer", "প্রস্তুতকারক")}
                                </Label>
                                <Input
                                    id="manufacturer"
                                    value={form.data.manufacturer}
                                    onChange={(event) =>
                                        form.setData(
                                            "manufacturer",
                                            event.target.value,
                                        )
                                    }
                                />
                                {itemFieldError("manufacturer")}
                            </div>
                        </div>
                        <div className="grid gap-4 sm:grid-cols-2">
                            <div className="grid gap-2">
                                <Label htmlFor="regular_price">
                                    {t("MRP per unit", "প্রতি ইউনিটের এমআরপি")}{" "}
                                    ({currencyCode})
                                </Label>
                                <Input
                                    id="regular_price"
                                    type="number"
                                    min="0"
                                    max="99999999.99"
                                    step="0.01"
                                    value={form.data.regular_price}
                                    onChange={(event) =>
                                        form.setData(
                                            "regular_price",
                                            event.target.value,
                                        )
                                    }
                                    required
                                />
                                {itemFieldError("regular_price")}
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="discount_percentage">
                                    {t("Discount percentage", "ছাড়ের শতাংশ")}
                                </Label>
                                <Input
                                    id="discount_percentage"
                                    type="number"
                                    min="0"
                                    max="100"
                                    step="0.01"
                                    value={form.data.discount_percentage}
                                    onChange={(event) =>
                                        form.setData(
                                            "discount_percentage",
                                            event.target.value,
                                        )
                                    }
                                    required
                                />
                                {itemFieldError("discount_percentage")}
                            </div>
                        </div>
                        {Number(form.data.discount_percentage) > 0 && (
                            <fieldset className="grid gap-4 rounded-lg border p-3 sm:grid-cols-3">
                                <legend className="px-1 text-sm font-medium">
                                    {t("Discount rules", "ছাড়ের নিয়ম")}
                                </legend>
                                <div className="grid content-start gap-2">
                                    <Label htmlFor="discount_min_quantity">
                                        {t(
                                            "From how many units",
                                            "কমপক্ষে কত ইউনিট",
                                        )}
                                    </Label>
                                    <Input
                                        id="discount_min_quantity"
                                        type="number"
                                        min="1"
                                        max="10000000"
                                        required
                                        value={form.data.discount_min_quantity}
                                        onChange={(event) =>
                                            form.setData(
                                                "discount_min_quantity",
                                                event.target.value,
                                            )
                                        }
                                    />
                                    {itemFieldError("discount_min_quantity")}
                                </div>
                                <div className="grid content-start gap-2">
                                    <Label htmlFor="discount_starts_on">
                                        {t(
                                            "First day (optional)",
                                            "প্রথম দিন (ঐচ্ছিক)",
                                        )}
                                    </Label>
                                    <Input
                                        id="discount_starts_on"
                                        type="date"
                                        value={form.data.discount_starts_on}
                                        onChange={(event) =>
                                            form.setData(
                                                "discount_starts_on",
                                                event.target.value,
                                            )
                                        }
                                    />
                                    {itemFieldError("discount_starts_on")}
                                </div>
                                <div className="grid content-start gap-2">
                                    <Label htmlFor="discount_ends_on">
                                        {t(
                                            "Last day (optional)",
                                            "শেষ দিন (ঐচ্ছিক)",
                                        )}
                                    </Label>
                                    <Input
                                        id="discount_ends_on"
                                        type="date"
                                        min={
                                            form.data.discount_starts_on ||
                                            undefined
                                        }
                                        value={form.data.discount_ends_on}
                                        onChange={(event) =>
                                            form.setData(
                                                "discount_ends_on",
                                                event.target.value,
                                            )
                                        }
                                    />
                                    {itemFieldError("discount_ends_on")}
                                </div>
                            </fieldset>
                        )}
                        <div className="grid gap-4 sm:grid-cols-2">
                            {!editingItem && (
                                <div className="grid gap-2">
                                    <Label htmlFor="stock_quantity">
                                        {t(
                                            "Initial stock quantity",
                                            "এখনকার স্টক",
                                        )}
                                    </Label>
                                    <Input
                                        id="stock_quantity"
                                        type="number"
                                        min="0"
                                        max="10000000"
                                        value={form.data.stock_quantity}
                                        onChange={(event) =>
                                            form.setData(
                                                "stock_quantity",
                                                event.target.value,
                                            )
                                        }
                                        required
                                    />
                                    {itemFieldError("stock_quantity")}
                                </div>
                            )}
                            <div className="grid gap-2">
                                <Label htmlFor="reorder_level">
                                    {t("Low-stock level", "কম স্টকের সীমা")}
                                </Label>
                                <Input
                                    id="reorder_level"
                                    type="number"
                                    min="0"
                                    max="10000000"
                                    value={form.data.reorder_level}
                                    onChange={(event) =>
                                        form.setData(
                                            "reorder_level",
                                            event.target.value,
                                        )
                                    }
                                    required
                                />
                                {itemFieldError("reorder_level")}
                            </div>
                        </div>
                        {(editingItem?.batch_count ?? 0) > 1 ? (
                            <p className="text-sm text-muted-foreground">
                                {t(
                                    "This medicine has several batches. Open the medicine to change a batch number or expiry date.",
                                    "এই ওষুধের একাধিক ব্যাচ আছে। ব্যাচ নম্বর বা মেয়াদ বদলাতে ওষুধটি খুলুন।",
                                )}
                            </p>
                        ) : (
                            <div className="grid gap-4 sm:grid-cols-2">
                                <div className="grid gap-2">
                                    <Label htmlFor="batch_number">
                                        {t("Batch number", "ব্যাচ নম্বর")}
                                    </Label>
                                    <Input
                                        id="batch_number"
                                        maxLength={100}
                                        value={form.data.batch_number}
                                        onChange={(event) =>
                                            form.setData(
                                                "batch_number",
                                                event.target.value,
                                            )
                                        }
                                    />
                                    {itemFieldError("batch_number")}
                                </div>
                                <div className="grid gap-2">
                                    <Label htmlFor="expiry_date">
                                        {t("Expiry date", "মেয়াদ শেষের তারিখ")}
                                    </Label>
                                    <Input
                                        id="expiry_date"
                                        type="date"
                                        value={form.data.expiry_date}
                                        onChange={(event) =>
                                            form.setData(
                                                "expiry_date",
                                                event.target.value,
                                            )
                                        }
                                    />
                                    {itemFieldError("expiry_date")}
                                </div>
                            </div>
                        )}
                        <DialogFooter>
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() => setItemDialogOpen(false)}
                            >
                                {t("Cancel", "বাতিল")}
                            </Button>
                            <Button type="submit" disabled={form.processing}>
                                {form.processing
                                    ? t("Saving...", "সংরক্ষণ হচ্ছে…")
                                    : editingItem
                                      ? t("Save changes", "সংরক্ষণ করুন")
                                      : t("Add item", "যোগ করুন")}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            <Dialog
                open={importDialogOpen}
                onOpenChange={(open) => {
                    setImportDialogOpen(open);
                    if (!open) {
                        importForm.reset();
                        importForm.clearErrors();
                    }
                }}
            >
                <DialogContent className="max-h-[90dvh] overflow-y-auto">
                    <DialogHeader>
                        <DialogTitle>
                            {t("Import inventory CSV", "CSV থেকে স্টক আমদানি")}
                        </DialogTitle>
                        <DialogDescription>
                            {t(
                                "Use the CSV template. Include a pharmacy ID for each row. Matching items are identified by pharmacy, medicine name, generic name, and strength; their stock quantities are replaced by the CSV values.",
                                "CSV নমুনা ব্যবহার করুন। প্রতি সারিতে ফার্মেসির আইডি দিন। ফার্মেসি, ওষুধের নাম, জেনেরিক ও শক্তি মিললে স্টক CSV-র সংখ্যা দিয়ে বদলে যাবে।",
                            )}
                        </DialogDescription>
                    </DialogHeader>
                    <form onSubmit={submitImport} className="grid gap-4">
                        <div className="grid gap-2">
                            <Label htmlFor="inventory_csv">
                                {t("CSV file", "CSV ফাইল")}
                            </Label>
                            <Input
                                id="inventory_csv"
                                type="file"
                                accept=".csv,text/csv"
                                onChange={(event) =>
                                    importForm.setData(
                                        "file",
                                        event.target.files?.[0] ?? null,
                                    )
                                }
                                required
                            />
                            {importForm.errors.file && (
                                <p className="text-sm text-destructive">
                                    {importForm.errors.file}
                                </p>
                            )}
                        </div>
                        <p className="text-xs text-muted-foreground">
                            {t(
                                `Up to 2,000 rows and 5 MB. Prices are in ${currencyCode}; discount is 0 to 100. If any row is wrong, nothing is changed.`,
                                `সর্বোচ্চ ২,০০০ সারি ও ৫ MB। দাম ${currencyCode}-তে; ছাড় ০ থেকে ১০০। কোনো সারি ভুল হলে কিছুই বদলাবে না।`,
                            )}
                        </p>
                        <DialogFooter>
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() => setImportDialogOpen(false)}
                            >
                                {t("Cancel", "বাতিল")}
                            </Button>
                            <Button
                                type="submit"
                                disabled={
                                    importForm.processing ||
                                    !importForm.data.file
                                }
                            >
                                {importForm.processing
                                    ? t("Importing...", "আমদানি হচ্ছে…")
                                    : "Import CSV"}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            <Dialog
                open={adjustingItem !== null}
                onOpenChange={(open) => {
                    if (!open) {
                        setAdjustingItem(null);
                    }
                }}
            >
                <DialogContent className="max-h-[90dvh] overflow-y-auto">
                    <DialogHeader>
                        <DialogTitle>
                            {t("Adjust stock", "স্টক সমন্বয়")}
                        </DialogTitle>
                        <DialogDescription>
                            {adjustingItem
                                ? `${adjustingItem.medicine_name}: ${number(adjustingItem.stock_quantity)} ${t("units in stock", "ইউনিট স্টকে")}`
                                : ""}
                        </DialogDescription>
                    </DialogHeader>
                    {adjustingItem && (
                        <AdjustStockForm
                            itemId={adjustingItem.id}
                            onDone={() => setAdjustingItem(null)}
                        />
                    )}
                </DialogContent>
            </Dialog>

            <AlertDialog
                open={deletingItem !== null}
                onOpenChange={(open) => {
                    if (!open) {
                        setDeletingItem(null);
                    }
                }}
            >
                <AlertDialogContent>
                    <AlertDialogHeader>
                        <AlertDialogTitle>
                            {t("Delete inventory item?", "ওষুধটি মুছবেন?")}
                        </AlertDialogTitle>
                        <AlertDialogDescription>
                            {deletingItem
                                ? `${deletingItem.medicine_name} · ${deletingItem.pharmacy.name}. ${t("Medicines that were dispensed or bought from a supplier cannot be deleted.", "যে ওষুধ রোগীকে দেওয়া বা সরবরাহকারীর কাছ থেকে কেনা হয়েছে তা মোছা যায় না।")}`
                                : ""}
                            {deleteError && (
                                <span className="mt-2 block text-destructive">
                                    {deleteError}
                                </span>
                            )}
                        </AlertDialogDescription>
                    </AlertDialogHeader>
                    <AlertDialogFooter>
                        <AlertDialogCancel>
                            {t("Cancel", "বাতিল")}
                        </AlertDialogCancel>
                        <AlertDialogAction
                            className="bg-destructive text-white hover:bg-destructive/90"
                            onClick={deleteItem}
                        >
                            {t("Delete item", "মুছুন")}
                        </AlertDialogAction>
                    </AlertDialogFooter>
                </AlertDialogContent>
            </AlertDialog>
        </AppLayout>
    );
}
