import { MOVEMENTS } from "@/Components/pharmacy/labels";
import { type Paginated } from "@/Components/hospital/page-header";
import { Pagination } from "@/Components/pagination";
import { Empty } from "@/Components/patient/ui";
import { useText } from "@/lib/bilingual";
import { cn } from "@/lib/utils";
import { Link } from "@inertiajs/react";

export type Movement = {
    id: number;
    at: string;
    type: string;
    quantity: number;
    balance_after: number;
    item_id: number;
    medicine: string;
    batch_number: string | null;
    supplier: string | null;
    invoice_number: string | null;
    unit_cost: string | null;
    order_id: number | null;
    prescription: string | null;
    note: string | null;
    user: string | null;
};

/** The stock history: what changed, by how much, why and by whom. */
export default function MovementTable({
    movements,
    showMedicine = false,
}: {
    movements: Paginated<Movement>;
    showMedicine?: boolean;
}) {
    const { t, dateTime, number } = useText();

    if (movements.data.length === 0) {
        return (
            <Empty>
                {t(
                    "No stock changes found.",
                    "স্টকের কোনো পরিবর্তন পাওয়া যায়নি।",
                )}
            </Empty>
        );
    }

    return (
        <div className="overflow-x-auto">
            <table className="w-full min-w-3xl text-left text-sm">
                <thead className="border-b text-muted-foreground">
                    <tr>
                        <th className="p-2 font-medium">{t("When", "কখন")}</th>
                        {showMedicine && (
                            <th className="p-2 font-medium">
                                {t("Medicine", "ওষুধ")}
                            </th>
                        )}
                        <th className="p-2 font-medium">{t("What", "কী")}</th>
                        <th className="p-2 text-right font-medium">
                            {t("Change", "পরিবর্তন")}
                        </th>
                        <th className="p-2 text-right font-medium">
                            {t("Left", "বাকি")}
                        </th>
                        <th className="p-2 font-medium">
                            {t("Batch", "ব্যাচ")}
                        </th>
                        <th className="p-2 font-medium">
                            {t("Details", "বিস্তারিত")}
                        </th>
                        <th className="p-2 font-medium">{t("By", "কে")}</th>
                    </tr>
                </thead>
                <tbody className="divide-y">
                    {movements.data.map((movement) => (
                        <tr key={movement.id} className="align-top">
                            <td className="p-2 whitespace-nowrap">
                                {dateTime(movement.at)}
                            </td>
                            {showMedicine && (
                                <td className="p-2">
                                    <Link
                                        className="font-medium text-primary hover:underline"
                                        href={route(
                                            "admin.inventory.show",
                                            movement.item_id,
                                        )}
                                    >
                                        {movement.medicine}
                                    </Link>
                                </td>
                            )}
                            <td className="p-2">
                                {t(
                                    ...(MOVEMENTS[movement.type] ?? [
                                        movement.type,
                                        movement.type,
                                    ]),
                                )}
                            </td>
                            <td
                                className={cn(
                                    "p-2 text-right font-semibold tabular-nums",
                                    movement.quantity > 0
                                        ? "text-emerald-700 dark:text-emerald-300"
                                        : "text-red-700 dark:text-red-300",
                                )}
                            >
                                {movement.quantity > 0 ? "+" : ""}
                                {number(movement.quantity)}
                            </td>
                            <td className="p-2 text-right tabular-nums">
                                {number(movement.balance_after)}
                            </td>
                            <td className="p-2">
                                {movement.batch_number ?? "—"}
                            </td>
                            <td className="p-2">
                                {movement.supplier && (
                                    <p>{movement.supplier}</p>
                                )}
                                {movement.invoice_number && (
                                    <p>
                                        {t("Invoice", "চালান")}:{" "}
                                        {movement.invoice_number}
                                    </p>
                                )}
                                {movement.prescription && (
                                    <p>{movement.prescription}</p>
                                )}
                                {movement.note && (
                                    <p className="text-muted-foreground">
                                        {movement.note}
                                    </p>
                                )}
                            </td>
                            <td className="p-2">{movement.user ?? "—"}</td>
                        </tr>
                    ))}
                </tbody>
            </table>
            <div className="mt-4">
                <Pagination items={movements} />
            </div>
        </div>
    );
}
