import { cn } from "@/lib/utils";
import { usePage } from "@inertiajs/react";
import { type ReactNode } from "react";

type PageProps = {
    errors: Record<string, string>;
    flash: { message: { success: string | null; error: string | null } };
};

export function Banner({
    tone,
    children,
}: {
    tone: "success" | "error";
    children: ReactNode;
}) {
    return (
        <div
            role={tone === "error" ? "alert" : "status"}
            className={cn(
                "rounded-lg border px-4 py-3 text-sm font-medium",
                tone === "success"
                    ? "border-emerald-200 bg-emerald-50 text-emerald-800 dark:border-emerald-400/30 dark:bg-emerald-400/10 dark:text-emerald-200"
                    : "border-red-200 bg-red-50 text-red-800 dark:border-red-400/30 dark:bg-red-400/10 dark:text-red-200",
            )}
        >
            {children}
        </div>
    );
}

/**
 * Shows the flashed success message, or the first of the given error keys
 * (errors that belong to no form field, such as a refused action).
 */
export default function FlashBanner({
    errorKeys = [],
}: {
    errorKeys?: string[];
}) {
    const { errors, flash } = usePage().props as unknown as PageProps;
    const error =
        errorKeys.map((key) => errors[key]).find(Boolean) ??
        flash.message.error;

    if (error) {
        return <Banner tone="error">{error}</Banner>;
    }

    return flash.message.success ? (
        <Banner tone="success">{flash.message.success}</Banner>
    ) : null;
}
