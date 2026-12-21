import { Button } from "@/Components/ui/button";
import { useText } from "@/lib/bilingual";
import { cn } from "@/lib/utils";
import { Link } from "@inertiajs/react";
import { type LucideIcon, LoaderCircle, UserRound } from "lucide-react";
import { type ReactNode, useEffect, useState } from "react";

export const fieldClass =
    "w-full rounded-md border border-input bg-background px-3 py-2 text-base text-foreground shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 disabled:opacity-60 md:text-sm";

export function PageIntro({
    icon: Icon,
    title,
    children,
}: {
    icon: LucideIcon;
    title: string;
    children: ReactNode;
}) {
    return (
        <header className="flex items-start gap-4">
            <span className="rounded-lg bg-primary/10 p-3 text-primary">
                <Icon className="size-6" aria-hidden="true" />
            </span>
            <div>
                <h1 className="text-2xl font-semibold text-foreground">
                    {title}
                </h1>
                <p className="mt-1 max-w-2xl text-sm text-muted-foreground">
                    {children}
                </p>
            </div>
        </header>
    );
}

export function Panel({
    title,
    hint,
    action,
    children,
    className,
}: {
    title?: string;
    hint?: ReactNode;
    action?: ReactNode;
    children?: ReactNode;
    className?: string;
}) {
    return (
        <section
            className={cn(
                "min-w-0 rounded-xl border border-sidebar-border/70 bg-card p-5 dark:border-sidebar-border",
                className,
            )}
        >
            {(title || action) && (
                <div className="mb-4 flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <h2 className="text-lg font-semibold text-foreground">
                            {title}
                        </h2>
                        {hint && (
                            <p className="mt-1 text-sm text-muted-foreground">
                                {hint}
                            </p>
                        )}
                    </div>
                    {action}
                </div>
            )}
            {children}
        </section>
    );
}

export function Field({
    label,
    hint,
    children,
    className,
}: {
    label: string;
    hint?: string;
    children: ReactNode;
    className?: string;
}) {
    return (
        <label
            className={cn(
                "grid content-start gap-1.5 text-sm font-medium text-foreground",
                className,
            )}
        >
            {label}
            {children}
            {hint && (
                <span className="text-xs font-normal text-muted-foreground">
                    {hint}
                </span>
            )}
        </label>
    );
}

export type Message = { kind: "good" | "bad"; text: string } | null;

export function Notice({ message }: { message: Message }) {
    if (!message) {
        return null;
    }

    return (
        <p
            role={message.kind === "bad" ? "alert" : "status"}
            className={cn(
                "rounded-lg border p-3 text-sm",
                message.kind === "bad"
                    ? "border-rose-300 bg-rose-50 text-rose-900 dark:border-rose-800 dark:bg-rose-950 dark:text-rose-100"
                    : "border-emerald-300 bg-emerald-50 text-emerald-900 dark:border-emerald-800 dark:bg-emerald-950 dark:text-emerald-100",
            )}
        >
            {message.text}
        </p>
    );
}

export function Loading() {
    const { t } = useText();

    return (
        <p
            role="status"
            className="flex items-center justify-center gap-2 py-8 text-sm text-muted-foreground"
        >
            <LoaderCircle className="size-4 animate-spin" aria-hidden="true" />
            {t("Loading…", "লোড হচ্ছে…")}
        </p>
    );
}

export function Empty({ children }: { children: ReactNode }) {
    return (
        <p className="rounded-lg bg-muted/50 p-4 text-sm text-muted-foreground">
            {children}
        </p>
    );
}

/** Asks once more on the button itself before doing something that cannot be undone. */
export function ConfirmButton({
    children,
    question,
    onConfirm,
    disabled,
}: {
    children: ReactNode;
    question: string;
    onConfirm: () => void;
    disabled?: boolean;
}) {
    const [asking, setAsking] = useState(false);

    useEffect(() => {
        if (!asking) {
            return;
        }

        const timer = setTimeout(() => setAsking(false), 5000);

        return () => clearTimeout(timer);
    }, [asking]);

    return (
        <Button
            type="button"
            size="sm"
            variant={asking ? "destructive" : "outline"}
            disabled={disabled}
            onClick={() => {
                if (asking) {
                    onConfirm();
                }

                setAsking(!asking);
            }}
        >
            {asking ? question : children}
        </Button>
    );
}

export function ProfileNeeded() {
    const { t } = useText();

    return (
        <Panel className="text-center">
            <UserRound
                className="mx-auto size-8 text-muted-foreground"
                aria-hidden="true"
            />
            <p className="mt-3 font-medium text-foreground">
                {t(
                    "Complete your patient profile first.",
                    "আগে আপনার রোগীর প্রোফাইল পূরণ করুন।",
                )}
            </p>
            <Button asChild className="mt-4">
                <Link href={route("patients.profile.create")}>
                    {t("Open my profile", "প্রোফাইল খুলুন")}
                </Link>
            </Button>
        </Panel>
    );
}
