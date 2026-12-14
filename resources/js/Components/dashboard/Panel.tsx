import { cn } from "@/lib/utils";
import { type PropsWithChildren, type ReactNode } from "react";

interface PanelProps {
    title?: ReactNode;
    actions?: ReactNode;
    className?: string;
    bodyClassName?: string;
}

/**
 * A titled surface for charts and tables on dashboard pages.
 */
export default function Panel({
    title,
    actions,
    className,
    bodyClassName,
    children,
}: PropsWithChildren<PanelProps>) {
    return (
        <section
            className={cn(
                "rounded-xl border border-border bg-card text-card-foreground shadow-[var(--shadow-card)]",
                className,
            )}
        >
            {(title || actions) && (
                <header className="flex items-center justify-between gap-3 border-b border-border px-5 py-3">
                    {title && (
                        <h2 className="text-base font-semibold text-foreground">
                            {title}
                        </h2>
                    )}
                    {actions}
                </header>
            )}
            <div className={cn("p-4 sm:p-5", bodyClassName)}>{children}</div>
        </section>
    );
}
