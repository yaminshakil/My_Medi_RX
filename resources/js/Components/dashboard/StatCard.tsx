import { useText } from "@/lib/bilingual";
import { cn } from "@/lib/utils";
import { Link } from "@inertiajs/react";
import { type LucideIcon } from "lucide-react";
import { type ReactNode } from "react";

type Tone = "brand" | "teal" | "amber" | "violet" | "rose" | "emerald";

/** Icon chip colors per tone, with readable variants for dark mode. */
const toneClasses: Record<Tone, string> = {
    brand: "bg-blue-600/10 text-blue-700 dark:bg-blue-400/15 dark:text-blue-300",
    teal: "bg-teal-600/10 text-teal-700 dark:bg-teal-400/15 dark:text-teal-300",
    amber: "bg-amber-500/15 text-amber-700 dark:bg-amber-400/15 dark:text-amber-300",
    violet: "bg-violet-600/10 text-violet-700 dark:bg-violet-400/15 dark:text-violet-300",
    rose: "bg-rose-600/10 text-rose-700 dark:bg-rose-400/15 dark:text-rose-300",
    emerald:
        "bg-emerald-600/10 text-emerald-700 dark:bg-emerald-400/15 dark:text-emerald-300",
};

interface StatCardProps {
    label: string;
    value: ReactNode;
    icon: LucideIcon;
    tone?: Tone;
    href?: string;
    hint?: ReactNode;
    className?: string;
}

/**
 * A dashboard figure: label, large value and a tinted icon. Becomes a link when `href` is given.
 */
export default function StatCard({
    label,
    value,
    icon: Icon,
    tone = "brand",
    href,
    hint,
    className,
}: StatCardProps) {
    const { number } = useText();
    const shown = value ?? 0;
    const body = (
        <div className="flex items-start justify-between gap-3">
            <div className="min-w-0">
                <p className="text-sm leading-snug font-medium text-muted-foreground">
                    {label}
                </p>
                <p className="mt-2 text-3xl font-semibold tracking-tight text-foreground tabular-nums">
                    {typeof shown === "number" ? number(shown) : shown}
                </p>
                {hint && (
                    <p className="mt-1 text-xs text-muted-foreground">{hint}</p>
                )}
            </div>
            <span
                className={cn(
                    "flex h-11 w-11 shrink-0 items-center justify-center rounded-xl",
                    toneClasses[tone],
                )}
            >
                <Icon className="h-5 w-5" aria-hidden="true" />
            </span>
        </div>
    );

    const cardClasses = cn(
        "block rounded-xl border border-border bg-card p-5 text-card-foreground shadow-[var(--shadow-card)] transition",
        href &&
            "hover:-translate-y-0.5 hover:border-primary/40 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none",
        className,
    );

    return href ? (
        <Link href={href} className={cardClasses}>
            {body}
        </Link>
    ) : (
        <div className={cardClasses}>{body}</div>
    );
}
