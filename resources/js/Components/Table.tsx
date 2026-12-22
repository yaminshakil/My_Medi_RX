import { Button } from "@/Components/ui/button";
import useFormatCurrency from "@/lib/utils";
import { router } from "@inertiajs/react";
import { Edit, Trash2 } from "lucide-react";
import { useText } from "@/lib/bilingual";
import { useWord } from "@/lib/words";

/**
 * Generic TableBody component
 * @param {Array} items - Array of data objects to render
 * @param {Array} columns - Array of column configs: [{ key: 'name', label: 'Name', render?: (item) => any }]
 * @param {Boolean} canEdit - Whether to show edit button
 * @param {Boolean} canDelete - Whether to show delete button
 * @param {Function} onEdit - Handler for edit button (item)
 * @param {Function} onDelete - Handler for delete button (item)
 * @param {String} emptyMessage - Message to show when no data
 */
export default function Table({
    items = [],
    columns = [],
    canEdit = false,
    canDelete = false,
    onEdit,
    onDelete,
    renderActions,
    actionHeadClass = "px-4 py-3 text-center",
    actionLabel = "Actions",
    emptyMessage = "No records found.",
}) {
    const { t } = useText();
    const word = useWord();
    const formatCurrency = useFormatCurrency();
    return (
        <table className="w-full text-left text-sm text-foreground rtl:text-right">
            <thead className="border-b border-border bg-muted text-xs font-semibold tracking-wide text-muted-foreground uppercase">
                <tr>
                    {columns.map((col) => (
                        <th
                            key={col.key}
                            className={`px-4 py-3 whitespace-nowrap ${col.className || "text-left"}`}
                        >
                            {col.label}
                        </th>
                    ))}
                    {(canEdit || canDelete) && (
                        <th className={actionHeadClass}>{word(actionLabel)}</th>
                    )}
                </tr>
            </thead>
            <tbody className="divide-y divide-border">
                {items.length > 0 ? (
                    items.map((item, index) => (
                        <tr
                            key={item.id || index}
                            className="transition-colors hover:bg-muted/60"
                        >
                            {columns.map((col) => (
                                <td
                                    key={col.key}
                                    className={`px-4 py-3 align-middle ${col.className || ""}`}
                                >
                                    {col.render
                                        ? col.render(item)
                                        : col.isCurrency &&
                                            typeof item[col.key] === "number"
                                          ? formatCurrency(item[col.key])
                                          : (item[col.key] ?? "—")}
                                </td>
                            ))}

                            {(canEdit || canDelete) && (
                                <td className="px-4 py-3 text-center align-middle">
                                    <div className="flex items-center justify-center gap-2">
                                        {canEdit && (
                                            <Button
                                                type="button"
                                                onClick={() =>
                                                    onEdit
                                                        ? onEdit(item)
                                                        : router.get(
                                                              route(
                                                                  "edit",
                                                                  item.id,
                                                              ),
                                                          )
                                                }
                                            >
                                                <Edit className="mr-1 h-4 w-4" />{" "}
                                                {t("Edit", "সম্পাদনা")}
                                            </Button>
                                        )}
                                        {canDelete && (
                                            <Button
                                                variant="destructive"
                                                type="button"
                                                className="cursor-pointer text-white md:ml-2"
                                                onClick={() =>
                                                    onDelete && onDelete(item)
                                                }
                                            >
                                                <Trash2 className="mr-1 h-4 w-4" />{" "}
                                                {t("Delete", "মুছুন")}
                                            </Button>
                                        )}
                                        {renderActions && renderActions(item)}{" "}
                                        {/* 👈 custom dropdown etc */}
                                    </div>
                                </td>
                            )}
                        </tr>
                    ))
                ) : (
                    <tr>
                        <td
                            colSpan={
                                columns.length + (canEdit || canDelete ? 1 : 0)
                            }
                            className="px-4 py-10 text-center text-muted-foreground"
                        >
                            {word(emptyMessage)}
                        </td>
                    </tr>
                )}
            </tbody>
        </table>
    );
}
